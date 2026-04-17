<?php

namespace App\Policies;

use App\Enums\IntentStatus;
use App\Models\Intent;
use App\Models\User;
use App\Models\UserBlock;

class IntentPolicy
{
    /**
     * Blocked counterparties cannot view or message each other on an intent in
     * any direction: the intent's submitter cannot view the thread if they have
     * a block pair with the project owner, and vice versa. Admin/editor bypass
     * remains for moderation, but does not extend messaging rights.
     */
    public function view(User $user, Intent $intent): bool
    {
        if ($user->isAdmin() || $user->isEditor()) return true;

        $ownerId = $intent->project?->owner_id;
        $submitterId = $intent->user_id;

        // Block check applies to BOTH sides: submitter and owner cannot view
        // the other's side once a pair block exists.
        if ($ownerId && UserBlock::pairBlocked($submitterId, $ownerId)) {
            return false;
        }

        if ($submitterId === $user->id) return true;
        if ($ownerId === $user->id) return true;
        return false;
    }

    public function message(User $user, Intent $intent): bool
    {
        if (!$this->view($user, $intent)) return false;

        // Admin/editor can read but not inject into a closed/withdrawn thread.
        if (in_array($intent->status, IntentStatus::TERMINAL, true)) return false;

        // Re-check block at message time against actual counterparty.
        $counterpartyId = $intent->user_id === $user->id
            ? $intent->project?->owner_id
            : $intent->user_id;
        if ($counterpartyId && UserBlock::pairBlocked($user->id, $counterpartyId)) {
            return false;
        }

        // Admins/editors can only moderate an active thread if they are a party
        // (otherwise messaging from a third-party would be odd).
        if ($user->id !== $intent->user_id && $user->id !== $intent->project?->owner_id) {
            return false;
        }
        return true;
    }

    public function withdraw(User $user, Intent $intent): bool
    {
        return $intent->user_id === $user->id && $intent->isActive();
    }

    public function triage(User $user, Intent $intent): bool
    {
        if ($user->isAdmin() || $user->isEditor()) return true;
        return $intent->project && $intent->project->owner_id === $user->id;
    }

    /**
     * Used by query builders to filter collections of intents to only those
     * the user is permitted to see. Returns a closure consumable as a
     * `whereHas` / where callback.
     */
    public static function visibleQueryFilter(User $user): \Closure
    {
        return function ($query) use ($user) {
            $blockedIds = UserBlock::query()->withoutTenantScope()
                ->where('blocker_id', $user->id)->pluck('blocked_id')
                ->merge(UserBlock::query()->withoutTenantScope()->where('blocked_id', $user->id)->pluck('blocker_id'))
                ->unique()->values();

            if ($user->isAdmin() || $user->isEditor()) {
                return;
            }
            $query->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                  ->orWhereHas('project', fn($pq) => $pq->where('owner_id', $user->id));
            });
            if ($blockedIds->isNotEmpty()) {
                $query->whereNotIn('user_id', $blockedIds)
                      ->whereHas('project', fn($pq) => $pq->whereNotIn('owner_id', $blockedIds));
            }
        };
    }
}
