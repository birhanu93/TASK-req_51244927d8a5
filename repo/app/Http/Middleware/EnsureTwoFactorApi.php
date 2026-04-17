<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Mirror of EnsureTwoFactor for API tokens. If the authenticated user has TOTP
 * enrolled, the presenting API token must itself have been marked 2FA-verified
 * at issue time — otherwise we respond 401. This closes the gap where API
 * clients could bypass the web 2FA gate.
 */
class EnsureTwoFactorApi
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['error' => 'unauthenticated'], 401);
        }

        if ($user->totp_secret) {
            $token = $request->attributes->get(AuthenticateApiToken::ATTR);
            if (!$token || !$token->isTwoFactorVerified()) {
                return response()->json([
                    'error' => 'two_factor_required',
                    'message' => 'This token is not 2FA-verified.',
                ], 401);
            }
        }

        return $next($request);
    }
}
