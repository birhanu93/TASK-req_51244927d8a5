<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\ApiToken;
use App\Models\AuditLog;
use Tests\TestCase;

/**
 * Real HTTP coverage for POST /api/auth/revoke (no mocking).
 *
 * The endpoint must (1) only be reachable with a valid bearer, (2) flip the
 * current token's `revoked` column to true, (3) return the `status=ok`
 * response contract, (4) cause any subsequent call with the same bearer to
 * 401, and (5) leave an audit trail.
 */
class AuthRevokeApiTest extends TestCase
{
    public function test_revoke_requires_bearer(): void
    {
        $this->postJson('/api/auth/revoke')->assertStatus(401);
    }

    public function test_revoke_marks_current_token_revoked_and_returns_status_ok(): void
    {
        $user = $this->makeUser(Role::USER);
        [$token, $plain] = ApiToken::issue($user, 'phone-client', true);

        $this->assertFalse((bool) $token->fresh()->revoked);

        $response = $this->withHeader('Authorization', "Bearer {$plain}")
            ->postJson('/api/auth/revoke');

        $response->assertStatus(200);
        $response->assertExactJson(['status' => 'ok']);

        // DB state: exact same row flipped — proves we revoked the caller's
        // token and not a different one by mistake.
        $this->assertDatabaseHas('api_tokens', [
            'id' => $token->id,
            'user_id' => $user->id,
            'revoked' => true,
        ]);

        // Audit trail must carry the revocation event against the right token.
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'api.token_revoked',
            'subject_id' => $token->id,
        ]);
    }

    public function test_revoked_token_cannot_call_protected_route_afterwards(): void
    {
        $user = $this->makeUser(Role::USER);
        [$token, $plain] = ApiToken::issue($user, 'phone-client', true);

        // Before revoke: protected endpoint is reachable.
        $this->withHeader('Authorization', "Bearer {$plain}")
            ->getJson('/api/intents')
            ->assertStatus(200);

        // Revoke.
        $this->withHeader('Authorization', "Bearer {$plain}")
            ->postJson('/api/auth/revoke')
            ->assertStatus(200);

        // After revoke: same bearer is now dead.
        $this->withHeader('Authorization', "Bearer {$plain}")
            ->getJson('/api/intents')
            ->assertStatus(401);
    }

    public function test_revoke_only_affects_the_caller_token_not_other_tokens(): void
    {
        $user = $this->makeUser(Role::USER);
        [$tokenA, $plainA] = ApiToken::issue($user, 'laptop', true);
        [$tokenB, $plainB] = ApiToken::issue($user, 'mobile', true);

        $this->withHeader('Authorization', "Bearer {$plainA}")
            ->postJson('/api/auth/revoke')
            ->assertStatus(200);

        // Caller's token is dead, sibling token still works.
        $this->assertTrue((bool) $tokenA->fresh()->revoked);
        $this->assertFalse((bool) $tokenB->fresh()->revoked);

        $this->withHeader('Authorization', "Bearer {$plainB}")
            ->getJson('/api/intents')
            ->assertStatus(200);
    }
}
