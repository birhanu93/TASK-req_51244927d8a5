<?php

namespace App\Http\Controllers\Api;

use App\Enums\IntentStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Blacklist;
use App\Models\Intent;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Queue triage + admin-action endpoints. All actions are policy-gated: role
 * checks run per-endpoint and the triage() policy method does the owner/editor
 * filtering so a mis-wired route cannot widen scope.
 */
class AdminQueueApiController extends Controller
{
    public function queue(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $user->isEditor() || $user->isAuthor(), 403);

        $query = Intent::with(['project','user'])
            ->when($request->query('status'), fn($qq, $s) => $qq->where('status', $s))
            ->when($request->query('category'), fn($qq, $c) => $qq->whereHas('project', fn($pq) => $pq->where('category', $c)))
            ->orderBy('submitted_at');
        if ($user->role === Role::AUTHOR) {
            $query->whereHas('project', fn($pq) => $pq->where('owner_id', $user->id));
        }
        return response()->json([
            'data' => $query->limit(min((int) $request->query('limit', 100), 500))->get(),
        ]);
    }

    public function advance(Request $request, int $intentId): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:in_review,accepted,waitlisted,closed'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $intent = Intent::findOrFail($intentId);
        if (!$request->user()->can('triage', $intent)) abort(403);

        if ($data['status'] === IntentStatus::CLOSED) {
            $intent->close($data['status'], $data['note'] ?? null);
        } elseif ($data['status'] === IntentStatus::IN_REVIEW) {
            $intent->update([
                'status' => $data['status'],
                'first_response_at' => $intent->first_response_at ?? now(),
            ]);
        } else {
            $intent->update(['status' => $data['status']]);
        }
        AuditLog::record('intent.status_change', $intent, ['to' => $data['status']]);
        return response()->json(['data' => $intent->fresh()]);
    }

    public function blacklist(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'reason' => ['required', 'string', 'max:255'],
            'expires_at' => ['nullable', 'date'],
        ]);
        $row = Blacklist::create([
            'user_id' => $data['user_id'],
            'created_by' => $request->user()->id,
            'reason' => $data['reason'],
            'expires_at' => $data['expires_at'] ?? null,
        ]);
        AuditLog::record('user.blacklisted', User::find($data['user_id']));
        return response()->json(['data' => $row], 201);
    }

    public function unblacklist(Request $request, int $userId): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        Blacklist::where('user_id', $userId)->delete();
        AuditLog::record('user.unblacklisted', User::find($userId));
        return response()->json(['status' => 'ok']);
    }
}
