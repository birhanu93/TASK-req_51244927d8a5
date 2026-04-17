<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Services\Auth\CredentialVerifier;
use Tests\TestCase;

class LockoutLifecycleTest extends TestCase
{
    public function test_fifth_wrong_password_locks_account_for_fifteen_minutes(): void
    {
        $user = $this->makeUser(Role::USER);

        // 4 wrong attempts — each returns 401 but does not lock yet.
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/auth/token', [
                'identifier' => $user->email,
                'password' => 'wrong',
            ])->assertStatus(401);
        }

        // 5th wrong attempt — still 401 but triggers the lockout.
        $this->postJson('/api/auth/token', [
            'identifier' => $user->email,
            'password' => 'wrong',
        ])->assertStatus(401);

        $user->refresh();
        $this->assertNotNull($user->locked_until);
        $this->assertTrue($user->locked_until->isFuture());
        $this->assertSame(0, (int) $user->failed_login_count);

        // 6th attempt — even with the correct password — is rejected with 423.
        $resp = $this->postJson('/api/auth/token', [
            'identifier' => $user->email,
            'password' => 'password',
        ]);
        $resp->assertStatus(423)->assertJsonPath('error', 'account_locked');
    }

    public function test_successful_login_resets_fail_counter(): void
    {
        $user = $this->makeUser(Role::USER);
        $user->forceFill(['failed_login_count' => 3])->save();

        $this->postJson('/api/auth/token', [
            'identifier' => $user->email,
            'password' => 'password',
        ])->assertStatus(201);

        $user->refresh();
        $this->assertSame(0, (int) $user->failed_login_count);
        $this->assertNull($user->locked_until);
        $this->assertNotNull($user->last_login_at);
    }

    public function test_lockout_expires_and_user_can_log_in_again(): void
    {
        $user = $this->makeUser(Role::USER, attrs: [
            'locked_until' => now()->subMinute(),
            'failed_login_count' => 0,
        ]);

        $this->postJson('/api/auth/token', [
            'identifier' => $user->email,
            'password' => 'password',
        ])->assertStatus(201);
    }

    public function test_inactive_account_returns_403(): void
    {
        $user = $this->makeUser(Role::USER, attrs: ['is_active' => false]);
        $this->postJson('/api/auth/token', [
            'identifier' => $user->email,
            'password' => 'password',
        ])->assertStatus(403)->assertJsonPath('error', 'account_inactive');
    }

    public function test_verifier_returns_user_on_success_and_resets_counters(): void
    {
        $user = $this->makeUser(Role::USER);
        $user->forceFill(['failed_login_count' => 2])->save();

        $verifier = new CredentialVerifier();
        $result = $verifier->verify($user->email, 'password');

        $this->assertSame($user->id, $result->id);
        $this->assertSame(0, (int) $result->failed_login_count);
        $this->assertNull($result->locked_until);
    }
}
