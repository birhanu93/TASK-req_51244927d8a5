<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Bearer-token authentication for REST APIs. Loads the owning user, asserts
 * the token has not been revoked, and stashes the token so downstream
 * middleware (2FA enforcement, ability checks) can read it.
 *
 * Tokens MUST be passed via the `Authorization: Bearer <token>` header. Any
 * token supplied via query string, form body, or non-Authorization headers is
 * ignored — query strings leak into access logs, proxy caches, and browser
 * history, and historically gave us a credential-disclosure finding.
 */
class AuthenticateApiToken
{
    public const ATTR = 'api_token';

    public function handle(Request $request, Closure $next)
    {
        if ($this->hasNonBearerTokenSmuggling($request)) {
            return response()->json(['error' => 'token_not_in_bearer_header'], 401);
        }

        $plain = $this->extractBearer($request);
        if (!$plain) return $this->unauthenticated();

        $token = ApiToken::findByPlain($plain);
        if (!$token) return $this->unauthenticated();

        $user = User::withoutTenantScope()->find($token->user_id);
        if (!$user || !$user->is_active) return $this->unauthenticated();

        $token->forceFill(['last_used_at' => now()])->saveQuietly();
        Auth::setUser($user);
        $request->attributes->set(self::ATTR, $token);
        return $next($request);
    }

    private function extractBearer(Request $request): ?string
    {
        $auth = (string) $request->header('Authorization');
        if (stripos($auth, 'Bearer ') !== 0) return null;
        $plain = trim(substr($auth, 7));
        return $plain !== '' ? $plain : null;
    }

    private function hasNonBearerTokenSmuggling(Request $request): bool
    {
        foreach (['api_token', 'access_token', 'token'] as $key) {
            if ($request->query($key) !== null) return true;
            if ($request->post($key) !== null) return true;
        }
        return false;
    }

    private function unauthenticated(): JsonResponse
    {
        return response()->json(['error' => 'unauthenticated'], 401);
    }
}
