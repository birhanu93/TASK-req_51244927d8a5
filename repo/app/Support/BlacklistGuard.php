<?php

namespace App\Support;

use App\Models\Blacklist;
use App\Models\User;

/**
 * Single authoritative check for whether a user's account is currently
 * blacklisted. Used by the EnforceBlacklist middleware, login flow, and
 * policies so we never branch off a stale in-memory copy.
 */
class BlacklistGuard
{
    public static function isBlacklisted(?User $user): bool
    {
        if (!$user) return false;
        return Blacklist::query()->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where(fn($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();
    }
}
