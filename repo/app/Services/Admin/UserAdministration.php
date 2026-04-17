<?php

namespace App\Services\Admin;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;

class UserAdministration
{
    public function setRole(User $admin, User $target, string $role): User
    {
        abort_unless(in_array($role, Role::ALL, true), 422);
        abort_unless($admin->isAdmin(), 403);
        abort_unless($admin->tenant_id === $target->tenant_id, 404);
        $target->update(['role' => $role]);
        AuditLog::record('user.role_changed', $target, ['role' => $role, 'admin_id' => $admin->id]);
        return $target;
    }

    public function toggleActive(User $admin, User $target): User
    {
        abort_unless($admin->isAdmin(), 403);
        abort_unless($admin->tenant_id === $target->tenant_id, 404);
        $target->update(['is_active' => !$target->is_active]);
        AuditLog::record('user.active_toggled', $target, ['is_active' => $target->is_active, 'admin_id' => $admin->id]);
        return $target;
    }
}
