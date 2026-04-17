<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\ApiToken;
use Tests\TestCase;

/**
 * Verifies that only `Authorization: Bearer <token>` is honoured. Tokens
 * smuggled via query string, form body, or alt headers must be rejected
 * outright — those channels bleed into logs/caches and historically leaked
 * credentials.
 */
class BearerTokenEnforcementTest extends TestCase
{
    public function test_query_string_token_is_rejected(): void
    {
        $user = $this->makeUser(Role::USER);
        [$t, $plain] = ApiToken::issue($user, 'test', true);

        $this->getJson('/api/intents?api_token=' . $plain)
            ->assertStatus(401)
            ->assertJson(['error' => 'token_not_in_bearer_header']);
    }

    public function test_access_token_query_string_is_rejected(): void
    {
        $user = $this->makeUser(Role::USER);
        [$t, $plain] = ApiToken::issue($user, 'test', true);

        $this->getJson('/api/intents?access_token=' . $plain)
            ->assertStatus(401)
            ->assertJson(['error' => 'token_not_in_bearer_header']);
    }

    public function test_form_body_token_is_rejected(): void
    {
        $user = $this->makeUser(Role::USER);
        [$t, $plain] = ApiToken::issue($user, 'test', true);

        $this->postJson('/api/intents', ['api_token' => $plain, 'project_id' => 1])
            ->assertStatus(401)
            ->assertJson(['error' => 'token_not_in_bearer_header']);
    }

    public function test_bearer_header_still_works(): void
    {
        $user = $this->makeUser(Role::USER);
        [$t, $plain] = ApiToken::issue($user, 'test', true);

        $this->withHeader('Authorization', "Bearer {$plain}")
            ->getJson('/api/intents')
            ->assertStatus(200);
    }

    public function test_missing_authorization_header_returns_generic_unauthenticated(): void
    {
        $this->getJson('/api/intents')
            ->assertStatus(401)
            ->assertJson(['error' => 'unauthenticated']);
    }
}
