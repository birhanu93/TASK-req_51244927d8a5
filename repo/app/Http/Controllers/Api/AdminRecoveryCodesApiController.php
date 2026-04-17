<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\RecoveryCode;
use App\Models\User;
use App\Services\Auth\RecoveryCodeManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin-only endpoints for the 2FA recovery-code lifecycle. Issuing a batch
 * returns the plaintext codes exactly once (so the admin can hand them off);
 * everything else (rotate / revoke / summary) only ever returns hashes or
 * counts. All actions are tenant-scoped — the admin cannot touch a user in a
 * tenant other than their own.
 */
class AdminRecoveryCodesApiController extends Controller
{
    public function index(Request $request, int $userId): JsonResponse
    {
        $this->guardAdmin($request);
        $target = $this->resolveSameTenantUser($request, $userId);

        $rows = RecoveryCode::query()
            ->where('user_id', $target->id)
            ->orderByDesc('id')
            ->limit(64)
            ->get(['id','batch_id','issued_by','used_at','revoked_at','revoked_by','revoke_reason','created_at']);

        return response()->json([
            'data' => [
                'user_id' => $target->id,
                'active_count' => app(RecoveryCodeManager::class)->activeCount($target),
                'history' => $rows,
            ],
        ]);
    }

    public function issue(Request $request, int $userId): JsonResponse
    {
        $this->guardAdmin($request);
        $target = $this->resolveSameTenantUser($request, $userId);

        $result = app(RecoveryCodeManager::class)->issue($request->user(), $target);
        return response()->json(['data' => $result], 201);
    }

    public function rotate(Request $request, int $userId): JsonResponse
    {
        $this->guardAdmin($request);
        $target = $this->resolveSameTenantUser($request, $userId);

        $result = app(RecoveryCodeManager::class)->rotate($request->user(), $target);
        return response()->json(['data' => $result]);
    }

    public function revoke(Request $request, int $userId): JsonResponse
    {
        $this->guardAdmin($request);
        $target = $this->resolveSameTenantUser($request, $userId);
        $reason = (string) $request->input('reason', 'revoked');

        $count = app(RecoveryCodeManager::class)->revokeActive($request->user(), $target, $reason);
        return response()->json(['data' => ['revoked_count' => $count]]);
    }

    private function guardAdmin(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && $user->role === Role::ADMIN, 403, 'admin only');
    }

    private function resolveSameTenantUser(Request $request, int $userId): User
    {
        $admin = $request->user();
        $target = User::query()->where('id', $userId)->first();
        // Tenant global scope already enforces same-tenant; this is belt-and-braces.
        abort_unless($target && $target->tenant_id === $admin->tenant_id, 404, 'user not found');
        return $target;
    }
}
