<?php

namespace App\Services\Auth;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\BlacklistGuard;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Single authoritative credential-verification service. Both the Livewire web
 * Login and the API `POST /api/auth/token` route call through this class so
 * the lockout policy, fail-count bookkeeping, inactive/blacklist guards, and
 * the reset-on-success behaviour cannot drift between the two surfaces.
 *
 * Policy:
 *   - 5 consecutive failed password checks → `locked_until = now + 15 minutes`.
 *   - Any attempt while `locked_until > now` is rejected without consuming a
 *     password attempt (so the clock cannot be wound back by spamming during
 *     the lockout window).
 *   - A successful password check clears both counters in the same atomic
 *     update as `last_login_at`.
 *   - Inactive (`is_active = false`) and blacklisted accounts are rejected
 *     before password verification so a valid password does not leak
 *     "exists but locked" information in the failure branches — both surfaces
 *     hit the same error path.
 */
class CredentialVerifier
{
    public const MAX_FAILED = 5;
    public const LOCK_MINUTES = 15;

    public const REASON_INVALID = 'invalid_credentials';
    public const REASON_INACTIVE = 'account_inactive';
    public const REASON_BLACKLISTED = 'account_blacklisted';
    public const REASON_LOCKED = 'account_locked';

    /**
     * Verify credentials. On success returns the fresh User model. On failure
     * throws a CredentialException with a stable reason code so the caller
     * can choose between a 401/403/JSON error and a Livewire validation
     * exception without duplicating branch logic.
     */
    public function verify(string $identifier, string $password): User
    {
        $user = User::query()->withoutTenantScope()
            ->where('email', $identifier)
            ->orWhere('username', $identifier)
            ->first();

        if (!$user) {
            AuditLog::record('auth.login_failed', null, ['identifier_hash' => hash('sha256', $identifier)]);
            throw new CredentialException(self::REASON_INVALID);
        }

        if (!$user->is_active) {
            AuditLog::record('auth.inactive_attempt', $user);
            throw new CredentialException(self::REASON_INACTIVE);
        }

        if (BlacklistGuard::isBlacklisted($user)) {
            AuditLog::record('auth.blacklisted_attempt', $user);
            throw new CredentialException(self::REASON_BLACKLISTED);
        }

        if ($user->isLocked()) {
            throw new CredentialException(self::REASON_LOCKED, [
                'locked_until' => $user->locked_until?->toIso8601String(),
            ]);
        }

        if (!Hash::check($password, $user->password)) {
            $user->failed_login_count = (int) $user->failed_login_count + 1;
            if ($user->failed_login_count >= self::MAX_FAILED) {
                $user->locked_until = now()->addMinutes(self::LOCK_MINUTES);
                $user->failed_login_count = 0;
                AuditLog::record('auth.account_locked', $user, ['lock_minutes' => self::LOCK_MINUTES]);
            }
            $user->save();
            AuditLog::record('auth.login_failed', $user, [
                'remaining' => max(0, self::MAX_FAILED - (int) $user->failed_login_count),
            ]);
            throw new CredentialException(self::REASON_INVALID);
        }

        // Success — reset counters atomically with last_login.
        $user->forceFill([
            'failed_login_count' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
        ])->save();

        return $user->refresh();
    }

    /**
     * Convenience wrapper that maps CredentialException to the Livewire-style
     * ValidationException used by the web Login component.
     */
    public function verifyForWeb(string $identifier, string $password): User
    {
        try {
            return $this->verify($identifier, $password);
        } catch (CredentialException $e) {
            $message = match ($e->reason) {
                self::REASON_INACTIVE => 'Account is disabled.',
                self::REASON_BLACKLISTED => 'Account is blacklisted.',
                self::REASON_LOCKED => 'Account locked until ' . (data_get($e->context, 'locked_until') ?? 'further notice') . '.',
                default => 'Invalid credentials.',
            };
            throw ValidationException::withMessages(['identifier' => $message]);
        }
    }
}
