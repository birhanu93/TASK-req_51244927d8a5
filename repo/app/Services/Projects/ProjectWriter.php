<?php

namespace App\Services\Projects;

use App\Models\AuditLog;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Single source of truth for project create/update. Both the Livewire editor
 * and the REST controller call through here so the validation, authorization,
 * and audit trail are identical — there is no "server-only" fast path that
 * skips a check.
 */
class ProjectWriter
{
    public function create(User $actor, array $data): Project
    {
        abort_unless($actor->canManageProjects(), 403);
        $data = $this->normalize($data);
        $project = Project::create(array_merge($data, [
            'tenant_id' => $actor->tenant_id,
            'owner_id' => $actor->id,
            'published_at' => now(),
            'popularity_score' => $data['popularity_score'] ?? 1,
        ]));
        AuditLog::record('project.created', $project, $data);
        return $project;
    }

    public function update(User $actor, Project $project, array $data): Project
    {
        if (Gate::forUser($actor)->denies('update', $project)) {
            abort(403);
        }
        $data = $this->normalize($data);
        $project->fill($data)->save();
        AuditLog::record('project.updated', $project, $data);
        return $project;
    }

    private function normalize(array $data): array
    {
        return array_intersect_key($data, array_flip([
            'title','category','description','status','capacity','popularity_score',
        ]));
    }
}
