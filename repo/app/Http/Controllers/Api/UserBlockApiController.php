<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserBlocks\UserBlockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserBlockApiController extends Controller
{
    public function block(Request $request, int $userId, UserBlockService $svc): JsonResponse
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:255']])['reason'] ?? null;
        $target = User::findOrFail($userId);
        $svc->block($request->user(), $target, $reason);
        return response()->json(['data' => ['blocked' => true]], 201);
    }

    public function unblock(Request $request, int $userId, UserBlockService $svc): JsonResponse
    {
        $target = User::findOrFail($userId);
        $svc->unblock($request->user(), $target);
        return response()->json(['data' => ['blocked' => false]]);
    }
}
