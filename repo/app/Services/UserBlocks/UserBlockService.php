<?php

namespace App\Services\UserBlocks;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserBlock;

class UserBlockService
{
    public function block(User $actor, User $target, ?string $reason = null): UserBlock
    {
        abort_if($actor->id === $target->id, 422, 'cannot block self');
        abort_unless($actor->tenant_id === $target->tenant_id, 404, 'user not found');

        $row = UserBlock::firstOrCreate(
            ['blocker_id' => $actor->id, 'blocked_id' => $target->id],
            ['tenant_id' => $actor->tenant_id, 'reason' => $reason]
        );
        AuditLog::record('user.blocked', null, ['blocked_id' => $target->id, 'reason' => $reason]);
        return $row;
    }

    public function unblock(User $actor, User $target): bool
    {
        $deleted = UserBlock::where('blocker_id', $actor->id)
            ->where('blocked_id', $target->id)
            ->delete();
        if ($deleted) {
            AuditLog::record('user.unblocked', null, ['blocked_id' => $target->id]);
        }
        return (bool) $deleted;
    }
}
