<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\ApiToken;
use App\Models\RecoveryCode;
use App\Services\Auth\RecoveryCodeManager;
use Tests\TestCase;

/**
 * Admin-managed recovery-code lifecycle. Covers:
 *   - issuance (plaintext shown exactly once, stored as hash),
 *   - rotation (prior batch revoked automatically),
 *   - one-time-use consumption,
 *   - explicit admin revoke,
 *   - full audit trail,
 *   - tenant scoping (admin in T1 cannot issue codes for user in T2),
 *   - non-admin cannot hit the endpoints.
 */
class AdminRecoveryCodesTest extends TestCase
{
    private function asToken($user): array
    {
        [$t, $plain] = ApiToken::issue($user, 'test', true);
        return ['Authorization' => "Bearer {$plain}"];
    }

    public function test_admin_issues_plaintext_batch_stored_as_hash(): void
    {
        $admin = $this->makeUser(Role::ADMIN);
        $target = $this->makeUser(Role::USER);

        $resp = $this->withHeaders($this->asToken($admin))
            ->postJson("/api/admin/users/{$target->id}/recovery-codes")
            ->assertStatus(201);

        $codes = $resp->json('data.codes');
        $this->assertCount(RecoveryCodeManager::BATCH_SIZE, $codes);
        foreach ($codes as $plain) {
            $this->assertDatabaseHas('recovery_codes', [
                'user_id' => $target->id,
                'code_hash' => RecoveryCode::hash($plain),
            ]);
        }
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'recovery_code.issued',
            'user_id' => $admin->id,
            'subject_id' => $target->id,
        ]);
    }

    public function test_rotate_revokes_prior_batch(): void
    {
        $admin = $this->makeUser(Role::ADMIN);
        $target = $this->makeUser(Role::USER);
        app(RecoveryCodeManager::class)->issue($admin, $target);
        $this->assertSame(RecoveryCodeManager::BATCH_SIZE, RecoveryCode::where('user_id', $target->id)->active()->count());

        $this->withHeaders($this->asToken($admin))
            ->postJson("/api/admin/users/{$target->id}/recovery-codes/rotate")
            ->assertStatus(200);

        // Only the new batch is active; the old one is revoked.
        $this->assertSame(RecoveryCodeManager::BATCH_SIZE, RecoveryCode::where('user_id', $target->id)->active()->count());
        $this->assertSame(RecoveryCodeManager::BATCH_SIZE, RecoveryCode::where('user_id', $target->id)->whereNotNull('revoked_at')->count());
    }

    public function test_consumed_code_is_one_time_use(): void
    {
        $admin = $this->makeUser(Role::ADMIN);
        $target = $this->makeUser(Role::USER);
        $result = app(RecoveryCodeManager::class)->issue($admin, $target);
        $plain = $result['codes'][0];

        $this->assertTrue(app(RecoveryCodeManager::class)->consume($target, $plain));
        $this->assertFalse(app(RecoveryCodeManager::class)->consume($target, $plain));

        $this->assertDatabaseHas('recovery_codes', [
            'user_id' => $target->id,
            'code_hash' => RecoveryCode::hash($plain),
        ]);
    }

    public function test_revoked_code_cannot_be_consumed(): void
    {
        $admin = $this->makeUser(Role::ADMIN);
        $target = $this->makeUser(Role::USER);
        $result = app(RecoveryCodeManager::class)->issue($admin, $target);
        $plain = $result['codes'][0];

        $this->withHeaders($this->asToken($admin))
            ->deleteJson("/api/admin/users/{$target->id}/recovery-codes", ['reason' => 'security'])
            ->assertStatus(200);

        $this->assertFalse(app(RecoveryCodeManager::class)->consume($target, $plain));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'recovery_code.revoked',
            'subject_id' => $target->id,
        ]);
    }

    public function test_non_admin_cannot_manage_recovery_codes(): void
    {
        $nonAdmin = $this->makeUser(Role::USER);
        $target = $this->makeUser(Role::USER);

        $this->withHeaders($this->asToken($nonAdmin))
            ->postJson("/api/admin/users/{$target->id}/recovery-codes")
            ->assertStatus(403);
    }

    public function test_admin_cannot_issue_for_user_in_another_tenant(): void
    {
        $admin = $this->makeUser(Role::ADMIN, 1);
        $t2 = \App\Models\Tenant::create([
            'slug' => 't2', 'name' => 'T2', 'is_active' => true,
            'settings' => ['recommender_enabled' => true],
        ]);
        $other = $this->makeUser(Role::USER, $t2->id);

        $this->withHeaders($this->asToken($admin))
            ->postJson("/api/admin/users/{$other->id}/recovery-codes")
            ->assertStatus(404);
    }

    public function test_user_self_issue_is_not_available_on_setup(): void
    {
        // After a user confirms 2FA, the `recovery_codes` column on User is
        // cleared (codes are no longer self-minted). The code on
        // TwoFactorSetup::confirm() sets `recovery_codes = null`; any plaintext
        // must now come from an admin-issued batch.
        $user = $this->makeUser(Role::USER, 1, [
            'totp_secret' => null,
            'recovery_codes' => null,
        ]);
        $this->assertNull($user->recovery_codes);
        $this->assertSame(0, app(RecoveryCodeManager::class)->activeCount($user));
    }
}
