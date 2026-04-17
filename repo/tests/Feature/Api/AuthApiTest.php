<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\ApiToken;
use App\Models\Blacklist;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    public function test_unauthenticated_protected_route_returns_401(): void
    {
        $this->getJson('/api/intents')->assertStatus(401);
    }

    public function test_invalid_bearer_returns_401(): void
    {
        $this->withHeader('Authorization', 'Bearer not-a-real-token')
            ->getJson('/api/intents')
            ->assertStatus(401);
    }

    public function test_token_issuance_returns_plain_token(): void
    {
        $user = $this->makeUser(Role::USER);
        $response = $this->postJson('/api/auth/token', [
            'identifier' => $user->email,
            'password' => 'password',
        ])->assertStatus(201);
        $response->assertJsonStructure(['token','two_factor_verified','expires_at']);
    }

    public function test_blacklisted_account_cannot_obtain_token(): void
    {
        $user = $this->makeUser(Role::USER);
        Blacklist::create([
            'user_id' => $user->id, 'created_by' => $user->id,
            'reason' => 'test', 'expires_at' => null,
        ]);
        $this->postJson('/api/auth/token', [
            'identifier' => $user->email, 'password' => 'password',
        ])->assertStatus(403);
    }

    public function test_blacklisted_account_is_logged_out_of_api_midflight(): void
    {
        $user = $this->makeUser(Role::USER);
        [$token, $plain] = ApiToken::issue($user, 'test', true);
        Blacklist::create([
            'user_id' => $user->id, 'created_by' => $user->id,
            'reason' => 'test', 'expires_at' => null,
        ]);
        $this->withHeader('Authorization', "Bearer {$plain}")
            ->getJson('/api/intents')
            ->assertStatus(403);
    }

    public function test_api_2fa_blocks_non_verified_tokens_when_user_has_totp(): void
    {
        $user = $this->makeUser(Role::USER, 1, ['totp_secret' => str_repeat('A', 16)]);
        [$token, $plain] = ApiToken::issue($user, 'test', twoFactorVerified: false);
        $this->withHeader('Authorization', "Bearer {$plain}")
            ->getJson('/api/intents')
            ->assertStatus(401)
            ->assertJson(['error' => 'two_factor_required']);
    }

    public function test_api_2fa_allows_verified_tokens(): void
    {
        $user = $this->makeUser(Role::USER, 1, ['totp_secret' => str_repeat('A', 16)]);
        [$token, $plain] = ApiToken::issue($user, 'test', twoFactorVerified: true);
        $this->withHeader('Authorization', "Bearer {$plain}")
            ->getJson('/api/intents')
            ->assertStatus(200);
    }

    public function test_revoked_token_cannot_call_api(): void
    {
        $user = $this->makeUser(Role::USER);
        [$token, $plain] = ApiToken::issue($user, 'test', true);
        $token->update(['revoked' => true]);
        $this->withHeader('Authorization', "Bearer {$plain}")
            ->getJson('/api/intents')
            ->assertStatus(401);
    }
}
