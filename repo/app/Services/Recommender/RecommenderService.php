<?php

namespace App\Services\Recommender;

use App\Models\Exposure;
use App\Models\Favorite;
use App\Models\Follow;
use App\Models\Intent;
use App\Models\Project;
use App\Models\RecFeedback;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\Observability\FeatureToggle;

/**
 * Two-stage recommender:
 *   1. Recall  — candidate pool (category affinity + popularity + recency + followed owners)
 *   2. Rank    — blended score w/ explainability weights
 *                (category match 0.45, recency 0.30, popularity 0.25 by default)
 *                penalised by exposure-cap saturation, blocked counterparties removed.
 *
 *  When `recommender.degraded` toggle is on, falls back to pure popularity ordering.
 */
class RecommenderService
{
    private const EXPOSURE_CAP_PER_DAY = 3;
    private const W_CATEGORY = 0.45;
    private const W_RECENCY  = 0.30;
    private const W_POP      = 0.25;

    public function __construct(private FeatureToggle $toggle) {}

    public function recommend(User $user, int $limit = 20): array
    {
        // Per-tenant enablement: if the user's tenant has disabled the recommender,
        // return an empty list — no fallback, no exposure recorded.
        $tenant = \App\Models\Tenant::find($user->tenant_id ?? 1);
        if ($tenant && !$tenant->recommendationsEnabled()) {
            return [];
        }

        if ($this->toggle->get('recommender.degraded')) {
            return $this->popularityFallback($user, $limit);
        }

        $catAffinity = $this->categoryAffinity($user);
        $blocked = $this->blockedOwnerIds($user->id);

        // --- Recall: open projects from preferred categories + popular ---
        $preferred = array_slice(array_keys($catAffinity), 0, 6);
        $recall = Project::where('status', 'open')
            ->whereNotIn('owner_id', $blocked)
            ->where(function ($q) use ($preferred) {
                if ($preferred) $q->whereIn('category', $preferred);
                $q->orWhere('popularity_score', '>=', 1);
            })
            ->orderByDesc('popularity_score')
            ->orderByDesc('created_at')
            ->limit(200)
            ->get();

        $maxPop = max(1, $recall->max('popularity_score') ?? 1);
        // Note: `whereDate` normalises both sides to Y-m-d so the comparison
        // works regardless of whether the storage format includes a time
        // component (sqlite stores `date` casts as `Y-m-d H:i:s`).
        $todayExposures = Exposure::where('user_id', $user->id)
            ->whereDate('bucket_date', now()->toDateString())
            ->pluck('count', 'project_id');

        // --- De-dup: exclude projects with an active intent already ---
        $activeIntentPids = Intent::where('user_id', $user->id)
            ->whereIn('status', \App\Enums\IntentStatus::ACTIVE)
            ->pluck('project_id')->all();

        $ranked = [];
        foreach ($recall as $p) {
            if (in_array($p->id, $activeIntentPids, true)) continue;
            if (($todayExposures[$p->id] ?? 0) >= self::EXPOSURE_CAP_PER_DAY) continue;

            $catScore = $catAffinity[$p->category] ?? 0;
            $ageDays = max(0, ($p->created_at ?? now())->diffInDays(now()));
            $recency = 2 ** (-$ageDays / 14); // 14-day half-life
            $popularity = min(1.0, $p->popularity_score / $maxPop);

            $score = self::W_CATEGORY * $catScore
                   + self::W_RECENCY  * $recency
                   + self::W_POP      * $popularity;

            $ranked[] = [
                'project_id' => $p->id,
                'score' => $score,
                'reasons' => [
                    'category_match' => self::W_CATEGORY * $catScore,
                    'recency' => self::W_RECENCY * $recency,
                    'popularity' => self::W_POP * $popularity,
                ],
            ];
        }

        usort($ranked, fn ($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($ranked, 0, $limit);
    }

    private function popularityFallback(User $user, int $limit): array
    {
        $blocked = $this->blockedOwnerIds($user->id);
        $projects = Project::where('status', 'open')->whereNotIn('owner_id', $blocked)
            ->orderByDesc('popularity_score')->orderByDesc('created_at')->limit($limit)->get();

        return $projects->map(fn ($p) => [
            'project_id' => $p->id,
            'score' => (float) $p->popularity_score,
            'reasons' => ['popularity_fallback' => 1.0],
        ])->all();
    }

    private function categoryAffinity(User $user): array
    {
        // Weighted sum of recent feedback + favorites + follows per category.
        $catWeight = [];
        $feedback = RecFeedback::where('user_id', $user->id)
            ->where('created_at', '>=', now()->subDays(60))
            ->get();
        $favoriteProjectIds = Favorite::where('user_id', $user->id)->pluck('project_id');
        $followProjectIds = Follow::where('user_id', $user->id)->pluck('project_id');
        $allProjectIds = $feedback->pluck('project_id')
            ->merge($favoriteProjectIds)->merge($followProjectIds)->unique();
        $projectCats = Project::whereIn('id', $allProjectIds)->pluck('category', 'id');

        foreach ($feedback as $f) {
            $cat = $projectCats[$f->project_id] ?? null;
            if (!$cat) continue;
            $ageDays = max(0, (int) $f->created_at->diffInDays(now()));
            $decay = 2 ** (-$ageDays / 14);
            $catWeight[$cat] = ($catWeight[$cat] ?? 0) + $f->weight * $decay;
        }
        foreach ($favoriteProjectIds as $pid) {
            $cat = $projectCats[$pid] ?? null;
            if ($cat) $catWeight[$cat] = ($catWeight[$cat] ?? 0) + 2.0;
        }
        foreach ($followProjectIds as $pid) {
            $cat = $projectCats[$pid] ?? null;
            if ($cat) $catWeight[$cat] = ($catWeight[$cat] ?? 0) + 1.5;
        }
        // normalise to [0, 1]
        $max = max(1e-6, max($catWeight ?: [1e-6]));
        foreach ($catWeight as $k => $v) $catWeight[$k] = $v / $max;
        arsort($catWeight);
        return $catWeight;
    }

    public function recordExposure(User|int $user, int $projectId): void
    {
        $userId = $user instanceof User ? $user->id : $user;
        $tenantId = $user instanceof User
            ? ($user->tenant_id ?? 1)
            : (User::withoutTenantScope()->where('id', $userId)->value('tenant_id') ?? 1);

        $today = now()->toDateString();
        $exp = Exposure::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('project_id', $projectId)
            ->whereDate('bucket_date', $today)
            ->first();
        if (!$exp) {
            $exp = new Exposure([
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'project_id' => $projectId,
                'bucket_date' => $today,
            ]);
        }
        $exp->count = ($exp->count ?? 0) + 1;
        $exp->save();
    }

    /**
     * Records one impression per project for the user. Called when a ranked
     * recommendation list is actually delivered to a client (API response or
     * Livewire recommended mode) so the exposure cap suppresses items after
     * EXPOSURE_CAP_PER_DAY impressions per user/project/day.
     */
    public function recordImpressions(User $user, array $projectIds): void
    {
        foreach ($projectIds as $pid) {
            $this->recordExposure($user, (int) $pid);
        }
    }

    private function blockedOwnerIds(int $userId): array
    {
        return UserBlock::where('blocker_id', $userId)->pluck('blocked_id')
            ->merge(UserBlock::where('blocked_id', $userId)->pluck('blocker_id'))
            ->unique()->all();
    }
}
