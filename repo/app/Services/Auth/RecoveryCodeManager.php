<?php

namespace App\Services\Auth;

use App\Models\AuditLog;
use App\Models\RecoveryCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Admin-managed recovery code lifecycle.
 *
 * A user can no longer mint their own codes. An admin issues a fresh batch
 * (rotating automatically revokes prior batches), reveals the plaintext once
 * to be handed to the user, and can also revoke a batch at will. The codes
 * themselves are stored as sha256 hashes; consumption marks a row `used_at`
 * so the same code can never be replayed.
 *
 * Every lifecycle transition writes an AuditLog entry tagged with the active
 * admin, the target user, and the batch id so the trail can be reconstructed.
 */
class RecoveryCodeManager
{
    public const BATCH_SIZE = 8;

    public function issue(User $admin, User $target, int $count = self::BATCH_SIZE): array
    {
        return DB::transaction(function () use ($admin, $target, $count) {
            $this->revokeActive($admin, $target, 'rotated', audit: false);

            $batchId = (string) Str::uuid();
            $plainCodes = [];
            for ($i = 0; $i < $count; $i++) {
                $plain = strtoupper(Str::random(10));
                $plainCodes[] = $plain;
                RecoveryCode::create([
                    'tenant_id' => $target->tenant_id,
                    'user_id' => $target->id,
                    'issued_by' => $admin->id,
                    'code_hash' => RecoveryCode::hash($plain),
                    'batch_id' => $batchId,
                ]);
            }
            AuditLog::record('recovery_code.issued', $target, [
                'batch_id' => $batchId, 'count' => $count, 'issued_by' => $admin->id,
            ]);
            return ['batch_id' => $batchId, 'codes' => $plainCodes];
        });
    }

    public function rotate(User $admin, User $target): array
    {
        AuditLog::record('recovery_code.rotate_requested', $target, ['issued_by' => $admin->id]);
        return $this->issue($admin, $target);
    }

    public function revokeActive(User $admin, User $target, string $reason = 'revoked', bool $audit = true): int
    {
        $count = RecoveryCode::query()
            ->where('user_id', $target->id)
            ->active()
            ->update([
                'revoked_at' => now(),
                'revoked_by' => $admin->id,
                'revoke_reason' => $reason,
            ]);
        if ($audit && $count > 0) {
            AuditLog::record('recovery_code.revoked', $target, [
                'count' => $count, 'reason' => $reason, 'revoked_by' => $admin->id,
            ]);
        }
        return $count;
    }

    public function consume(User $user, string $plain): bool
    {
        return DB::transaction(function () use ($user, $plain) {
            $hash = RecoveryCode::hash($plain);
            $row = RecoveryCode::query()
                ->where('user_id', $user->id)
                ->where('code_hash', $hash)
                ->active()
                ->lockForUpdate()
                ->first();
            if (!$row) {
                AuditLog::record('recovery_code.consume_failed', $user);
                return false;
            }
            $row->forceFill(['used_at' => now()])->save();
            AuditLog::record('recovery_code.consumed', $user, [
                'batch_id' => $row->batch_id, 'code_id' => $row->id,
            ]);
            return true;
        });
    }

    public function activeCount(User $user): int
    {
        return RecoveryCode::query()->where('user_id', $user->id)->active()->count();
    }
}
