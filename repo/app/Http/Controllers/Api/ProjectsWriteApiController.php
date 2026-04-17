<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\Projects\ProjectWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * REST parity for project create/update. Mobile + CLI clients hit this
 * endpoint; the Livewire editor routes through the same ProjectWriter service,
 * so neither path can drift from the other.
 */
class ProjectsWriteApiController extends Controller
{
    private const RULES = [
        'title' => ['required', 'string', 'max:160'],
        'category' => ['required', 'string', 'max:64'],
        'description' => ['required', 'string', 'max:5000'],
        'status' => ['required', 'in:open,closed,archived'],
        'capacity' => ['integer', 'min:0', 'max:100000'],
    ];

    public function store(Request $request, ProjectWriter $writer): JsonResponse
    {
        $data = $request->validate(self::RULES);
        $project = $writer->create($request->user(), $data);
        return response()->json(['data' => $this->format($project)], 201);
    }

    public function update(Request $request, int $id, ProjectWriter $writer): JsonResponse
    {
        $data = $request->validate(self::RULES);
        $project = Project::findOrFail($id);
        $project = $writer->update($request->user(), $project, $data);
        return response()->json(['data' => $this->format($project)]);
    }

    private function format(Project $p): array
    {
        return [
            'id' => $p->id,
            'title' => $p->title,
            'category' => $p->category,
            'description' => $p->description,
            'status' => $p->status,
            'capacity' => $p->capacity,
            'owner_id' => $p->owner_id,
        ];
    }
}
