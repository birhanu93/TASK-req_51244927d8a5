<?php

namespace App\Http\Controllers\Api;

use App\Enums\IntentStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Intent;
use App\Models\Project;
use App\Policies\IntentPolicy;
use App\Services\Intents\IntentSubmitter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * REST-style endpoints for intents. Fully decoupled from Livewire so API
 * clients (mobile, CLI, partner scripts) can drive every core workflow
 * without going through a browser-rendered component.
 */
class IntentsApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $q = Intent::with(['project','user'])
            ->where(IntentPolicy::visibleQueryFilter($user))
            ->when($request->query('status'), fn($qq, $s) => $qq->where('status', $s))
            ->orderByDesc('submitted_at')
            ->limit(min((int) $request->query('limit', 50), 200));

        return response()->json([
            'data' => $q->get()->map(fn($i) => $this->format($i))->all(),
            'trace_id' => app('trace.id'),
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $intent = Intent::with(['project','user'])->findOrFail($id);
        if (!$request->user()->can('view', $intent)) {
            abort(403, 'Not allowed to view this intent.');
        }
        return response()->json(['data' => $this->format($intent)]);
    }

    public function store(Request $request, IntentSubmitter $submitter): JsonResponse
    {
        $data = $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $project = Project::findOrFail($data['project_id']);
        if (!$request->user()->can('view', $project)) abort(403);

        $intent = $submitter->submit($request->user(), $project, $data['note'] ?? null);
        return response()->json(['data' => $this->format($intent)], 201);
    }

    public function withdraw(Request $request, int $id): JsonResponse
    {
        $intent = Intent::findOrFail($id);
        if (!$request->user()->can('withdraw', $intent)) abort(403);
        $intent->update(['status' => IntentStatus::WITHDRAWN, 'withdrawn_at' => now()]);
        AuditLog::record('intent.withdrawn', $intent);
        return response()->json(['data' => $this->format($intent)]);
    }

    private function format(Intent $i): array
    {
        return [
            'id' => $i->id,
            'status' => $i->status,
            'submitted_at' => $i->submitted_at?->toIso8601String(),
            'first_response_at' => $i->first_response_at?->toIso8601String(),
            'closed_at' => $i->closed_at?->toIso8601String(),
            'project' => $i->project ? ['id' => $i->project->id, 'title' => $i->project->title, 'category' => $i->project->category] : null,
            'user' => $i->user ? ['id' => $i->user->id, 'name' => $i->user->name] : null,
        ];
    }
}
