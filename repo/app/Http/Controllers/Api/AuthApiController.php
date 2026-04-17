<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Services\Auth\CredentialException;
use App\Services\Auth\CredentialVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PragmaRX\Google2FA\Google2FA;

/**
 * Issues API tokens through the same CredentialVerifier used by the web
 * Login component. The lockout policy, fail counter, locked_until window,
 * inactive/blacklist branches, and reset-on-success behaviour are therefore
 * identical across web and API.
 *
 * If the account has TOTP enrolled, the caller must also pass the current
 * `otp` value — the returned token is then flagged `two_factor_verified=true`
 * so EnsureTwoFactorApi lets it through protected endpoints. Without the OTP
 * the token is still issued but is rejected by EnsureTwoFactorApi for any
 * 2FA-guarded route.
 */
class AuthApiController extends Controller
{
    public function issue(Request $request, CredentialVerifier $verifier): JsonResponse
    {
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:200'],
            'password' => ['required', 'string', 'max:200'],
            'otp' => ['nullable', 'string', 'max:10'],
            'name' => ['nullable', 'string', 'max:64'],
        ]);

        try {
            $user = $verifier->verify($data['identifier'], $data['password']);
        } catch (CredentialException $e) {
            return $this->credentialErrorResponse($e);
        }

        $twoFactorOk = true;
        if ($user->totp_secret) {
            $twoFactorOk = false;
            if (!empty($data['otp'])) {
                $g = new Google2FA();
                $twoFactorOk = $g->verifyKey((string) $user->totp_secret, (string) $data['otp'], 1);
            }
        }

        [$record, $plain] = ApiToken::issue(
            user: $user,
            name: $data['name'] ?? 'api',
            twoFactorVerified: $twoFactorOk,
            abilities: ['*'],
            expiresAt: now()->addDays(30),
        );
        AuditLog::record('api.token_issued', $record, ['two_factor_verified' => $twoFactorOk]);

        return response()->json([
            'token' => $plain,
            'two_factor_verified' => $twoFactorOk,
            'expires_at' => $record->expires_at?->toIso8601String(),
        ], 201);
    }

    public function revoke(Request $request): JsonResponse
    {
        $token = $request->attributes->get(\App\Http\Middleware\AuthenticateApiToken::ATTR);
        if ($token) {
            $token->update(['revoked' => true]);
            AuditLog::record('api.token_revoked', $token);
        }
        return response()->json(['status' => 'ok']);
    }

    private function credentialErrorResponse(CredentialException $e): JsonResponse
    {
        return match ($e->reason) {
            CredentialVerifier::REASON_INACTIVE => response()->json(['error' => 'account_inactive'], 403),
            CredentialVerifier::REASON_BLACKLISTED => response()->json(['error' => 'account_blacklisted'], 403),
            CredentialVerifier::REASON_LOCKED => response()->json([
                'error' => 'account_locked',
                'locked_until' => data_get($e->context, 'locked_until'),
            ], 423),
            default => response()->json(['error' => 'invalid_credentials'], 401),
        };
    }
}
