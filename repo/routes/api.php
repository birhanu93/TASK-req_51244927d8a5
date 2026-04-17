<?php

use App\Http\Controllers\Api\AdminQueueApiController;
use App\Http\Controllers\Api\AdminRecoveryCodesApiController;
use App\Http\Controllers\Api\AdminUsersApiController;
use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\FavoritesApiController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\IntentsApiController;
use App\Http\Controllers\Api\MessagesApiController;
use App\Http\Controllers\Api\ProjectsApiController;
use App\Http\Controllers\Api\ProjectsWriteApiController;
use App\Http\Controllers\Api\UserBlockApiController;
use Illuminate\Support\Facades\Route;

// Decoupled REST-style endpoints. Payloads are small and offline-friendly (JSON only).

Route::get('/health', HealthController::class);
Route::post('/auth/token', [AuthApiController::class, 'issue']);

// Authenticated API (token-based, blacklist + 2FA gate + tenant resolution).
Route::middleware(['api.auth', 'blacklist', 'api.2fa', 'tenant'])->group(function () {
    Route::post('/auth/revoke', [AuthApiController::class, 'revoke']);

    Route::get('/projects', [ProjectsApiController::class, 'index']);
    Route::get('/recommendations', [ProjectsApiController::class, 'recommendations']);

    Route::get('/intents', [IntentsApiController::class, 'index']);
    Route::post('/intents', [IntentsApiController::class, 'store']);
    Route::get('/intents/{id}', [IntentsApiController::class, 'show']);
    Route::post('/intents/{id}/withdraw', [IntentsApiController::class, 'withdraw']);

    Route::get('/intents/{id}/messages', [MessagesApiController::class, 'index']);
    Route::post('/intents/{id}/messages', [MessagesApiController::class, 'store']);

    Route::get('/favorites', [FavoritesApiController::class, 'index']);
    Route::post('/favorites', [FavoritesApiController::class, 'store']);
    Route::delete('/favorites/{projectId}', [FavoritesApiController::class, 'destroy']);

    Route::get('/follows', [FavoritesApiController::class, 'follows']);
    Route::post('/follows', [FavoritesApiController::class, 'follow']);
    Route::delete('/follows/{projectId}', [FavoritesApiController::class, 'unfollow']);

    // Project writes — REST parity with the Livewire editor so mobile/CLI
    // clients can drive the same workflow without a browser session.
    Route::post('/projects', [ProjectsWriteApiController::class, 'store']);
    Route::put('/projects/{id}', [ProjectsWriteApiController::class, 'update']);

    // User blocks — REST parity with the Livewire block button.
    Route::post('/users/{userId}/block', [UserBlockApiController::class, 'block']);
    Route::delete('/users/{userId}/block', [UserBlockApiController::class, 'unblock']);

    // Queue + admin actions
    Route::get('/queue/intents', [AdminQueueApiController::class, 'queue']);
    Route::post('/queue/intents/{id}/advance', [AdminQueueApiController::class, 'advance']);
    Route::post('/admin/blacklist', [AdminQueueApiController::class, 'blacklist']);
    Route::delete('/admin/blacklist/{userId}', [AdminQueueApiController::class, 'unblacklist']);

    // Admin user management (parity with the Livewire admin panel).
    Route::post('/admin/users/{userId}/role', [AdminUsersApiController::class, 'setRole']);
    Route::post('/admin/users/{userId}/active', [AdminUsersApiController::class, 'toggleActive']);

    // Admin-managed recovery-code lifecycle (issue / rotate / revoke).
    Route::get('/admin/users/{userId}/recovery-codes', [AdminRecoveryCodesApiController::class, 'index']);
    Route::post('/admin/users/{userId}/recovery-codes', [AdminRecoveryCodesApiController::class, 'issue']);
    Route::post('/admin/users/{userId}/recovery-codes/rotate', [AdminRecoveryCodesApiController::class, 'rotate']);
    Route::delete('/admin/users/{userId}/recovery-codes', [AdminRecoveryCodesApiController::class, 'revoke']);
});
