<?php

namespace App\Services\Intents;

use App\Enums\IntentStatus;
use App\Models\AuditLog;
use App\Models\Intent;
use App\Models\Project;
use App\Models\RecFeedback;
use App\Models\User;
use App\Models\UserBlock;
use App\Support\BlacklistGuard;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Single entry point for creating a new interest intent. Enforces:
 *   1. Blacklist guard (account-level block on all interactions).
 *   2. Block-pair check between submitter and project owner.
 *   3. 30-day cooldown after a previous withdrawal.
 *   4. One active intent per (user, project) — enforced at DB level via
 *      partial unique index; this code is the application-layer race cover.
 *   5. Max 20 active intents per user — held under a SELECT ... FOR UPDATE
 *      lock on the user row inside a DB transaction to close the gap where
 *      two parallel submissions could both count 19 and insert a 21st.
 */
class IntentSubmitter
{
    public const MAX_ACTIVE_PER_USER = 20;
    public const COOLDOWN_DAYS_AFTER_WITHDRAWN = 30;

    public function submit(User $user, Project $project, ?string $note = null): Intent
    {
        if (BlacklistGuard::isBlacklisted($user)) {
            throw ValidationException::withMessages(['note' => 'Your account cannot submit intents.']);
        }

        if (UserBlock::pairBlocked($user->id, $project->owner_id)) {
            throw ValidationException::withMessages(['note' => 'Cannot submit an intent on this project.']);
        }

        // Project eligibility: only `open` projects accept new intents. A
        // `closed` or `archived` project is ineligible regardless of capacity,
        // and `capacity > 0` projects are gated on their current active load.
        // Both callers (web Livewire + API controller) route through this
        // service so the rule cannot be skipped.
        if ($project->status !== 'open') {
            throw ValidationException::withMessages([
                'note' => 'This project is not accepting new intents.',
            ]);
        }
        if (!$project->hasCapacity()) {
            throw ValidationException::withMessages([
                'note' => 'This project is at capacity.',
            ]);
        }

        $lastWithdrawn = Intent::where('user_id', $user->id)
            ->where('project_id', $project->id)
            ->where('status', IntentStatus::WITHDRAWN)
            ->orderByDesc('withdrawn_at')->first();
        if ($lastWithdrawn && $lastWithdrawn->withdrawn_at
            && $lastWithdrawn->withdrawn_at->diffInDays(now()) < self::COOLDOWN_DAYS_AFTER_WITHDRAWN) {
            $daysLeft = self::COOLDOWN_DAYS_AFTER_WITHDRAWN - (int) $lastWithdrawn->withdrawn_at->diffInDays(now());
            throw ValidationException::withMessages(['note' => "Cooldown active — try again in {$daysLeft} day(s)."]);
        }

        try {
            return DB::transaction(function () use ($user, $project, $note) {
                // Pessimistic lock on the submitter's own row serialises concurrent submissions
                // from the same account long enough to count their active intents safely.
                DB::table('users')->where('id', $user->id)->lockForUpdate()->first(['id']);

                $activeCount = Intent::where('user_id', $user->id)
                    ->whereIn('status', IntentStatus::ACTIVE)
                    ->count();
                if ($activeCount >= self::MAX_ACTIVE_PER_USER) {
                    throw ValidationException::withMessages(['note' => 'You have reached the 20 active-intent limit.']);
                }

                $dupe = Intent::where('user_id', $user->id)
                    ->where('project_id', $project->id)
                    ->whereIn('status', IntentStatus::ACTIVE)
                    ->lockForUpdate()
                    ->exists();
                if ($dupe) {
                    throw ValidationException::withMessages(['note' => 'You already have an active intent on this project.']);
                }

                $intent = Intent::create([
                    'user_id' => $user->id,
                    'project_id' => $project->id,
                    'status' => IntentStatus::SUBMITTED,
                    'submitted_at' => now(),
                    'note' => $note,
                ]);

                $project->increment('popularity_score');
                RecFeedback::create([
                    'tenant_id' => $user->tenant_id,
                    'user_id' => $user->id,
                    'project_id' => $project->id,
                    'event' => 'intent',
                    'weight' => 3.0,
                ]);
                AuditLog::record('intent.submitted', $intent);
                return $intent;
            });
        } catch (QueryException $e) {
            // Partial-unique-index race: another txn beat us to an active intent.
            if ($this->isUniqueViolation($e)) {
                throw ValidationException::withMessages(['note' => 'You already have an active intent on this project.']);
            }
            throw $e;
        }
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        $msg = strtolower($e->getMessage());
        return str_contains($msg, 'unique')
            || str_contains($msg, 'duplicate entry')
            || str_contains($msg, 'sqlstate[23')
            || str_contains($msg, '1062');
    }
}
