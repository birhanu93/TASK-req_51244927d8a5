<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Admin\UserAdministration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminUsersApiController extends Controller
{
    public function setRole(Request $request, int $userId, UserAdministration $admin): JsonResponse
    {
        $data = $request->validate(['role' => ['required', 'string']]);
        $target = User::findOrFail($userId);
        $admin->setRole($request->user(), $target, $data['role']);
        return response()->json(['data' => ['id' => $target->id, 'role' => $target->role]]);
    }

    public function toggleActive(Request $request, int $userId, UserAdministration $admin): JsonResponse
    {
        $target = User::findOrFail($userId);
        $admin->toggleActive($request->user(), $target);
        return response()->json(['data' => ['id' => $target->id, 'is_active' => $target->is_active]]);
    }
}
