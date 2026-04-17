<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    public function viewAny(User $user): bool { return true; }

    public function view(User $user, Project $project): bool
    {
        if ($user->isAdmin() || $user->isEditor()) return true;
        if ($project->owner_id === $user->id) return true;
        if (\App\Models\UserBlock::pairBlocked($user->id, $project->owner_id)) return false;
        return in_array($project->status, ['open','closed'], true);
    }

    public function create(User $user): bool
    {
        return in_array($user->role, [Role::ADMIN, Role::EDITOR, Role::AUTHOR], true);
    }

    public function update(User $user, Project $project): bool
    {
        if ($user->isAdmin() || $user->isEditor()) return true;
        return $project->owner_id === $user->id;
    }

    public function delete(User $user, Project $project): bool
    {
        return $user->isAdmin() || $project->owner_id === $user->id;
    }

    public function triageIntents(User $user, Project $project): bool
    {
        return $user->isAdmin() || $user->isEditor() || $project->owner_id === $user->id;
    }
}
