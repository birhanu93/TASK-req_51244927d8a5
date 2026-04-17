<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\ApiToken;
use App\Models\RecoveryCode;
use App\Models\Tenant;
use App\Services\Auth\RecoveryCodeManager;
use Tests\TestCase;

/**
 * Real HTTP coverage for GET /api/admin/users/{userId}/recovery-codes
 * (no mocking). The index endpoint returns the active code count plus a
 * history list of hash-only records — never plaintext. It must also enforce
 * admin-only access and single-tenant isolation.
 */
class AdminRecoveryCodesIndexTest extends TestCase
{
    private function token($user): array
    {
        [$t, $plain] = ApiToken::issue($user, 'test', true);
        return ['Authorization' => "Bearer {$plain}"];
    }

    public function test_index_requires_bearer(): void
    {
        $target = $this->makeUser(Role::USER);
        $this->getJson("/api/admin/users/{$target->id}/recovery-codes")
            ->assertStatus(401);
    }

    public function test_index_rejects_non_admin_caller_with_403(): void
    {
        $caller = $this->makeUser(Role::EDITOR);
        $target = $this->makeUser(Role::USER);

        $this->withHeaders($this->token($caller))
            ->getJson("/api/admin/users/{$target->id}/recovery-codes")
            ->assertStatus(403);
    }

    public function test_index_returns_active_count_and_history_without_plaintext(): void
    {
        $admin = $this->makeUser(Role::ADMIN);
        $target = $this->makeUser(Role::USER);

        $issued = app(RecoveryCodeManager::class)->issue($admin, $target);
        $this->assertCount(RecoveryCodeManager::BATCH_SIZE, $issued['codes']);

        $response = $this->withHeaders($this->token($admin))
            ->getJson("/api/admin/users/{$target->id}/recovery-codes");

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => [
                'user_id',
                'active_count',
                'history' => [
                    '*' => [
                        'id', 'batch_id', 'issued_by', 'used_at',
                        'revoked_at', 'revoked_by', 'revoke_reason', 'created_at',
                    ],
                ],
            ],
        ]);

        $response->assertJsonPath('data.user_id', $target->id);
        $response->assertJsonPath('data.active_count', RecoveryCodeManager::BATCH_SIZE);
        $history = $response->json('data.history');
        $this->assertCount(RecoveryCodeManager::BATCH_SIZE, $history);

        // No plaintext or code_hash in the response payload.
        $body = json_encode($response->json());
        foreach ($issued['codes'] as $plain) {
            $this->assertStringNotContainsString($plain, $body);
        }
        foreach ($history as $row) {
            $this->assertArrayNotHasKey('code_hash', $row);
            $this->assertSame($issued['batch_id'], $row['batch_id']);
            $this->assertSame($admin->id, $row['issued_by']);
            $this->assertNull($row['used_at']);
            $this->assertNull($row['revoked_at']);
        }
    }

    public function test_index_reflects_revoked_rows_in_history(): void
    {
        $admin = $this->makeUser(Role::ADMIN);
        $target = $this->makeUser(Role::USER);
        app(RecoveryCodeManager::class)->issue($admin, $target);
        app(RecoveryCodeManager::class)->revokeActive($admin, $target, 'security');

        $body = $this->withHeaders($this->token($admin))
            ->getJson("/api/admin/users/{$target->id}/recovery-codes")
            ->assertStatus(200)
            ->json();

        $this->assertSame(0, $body['data']['active_count']);
        $this->assertNotEmpty($body['data']['history']);
        foreach ($body['data']['history'] as $row) {
            $this->assertNotNull($row['revoked_at']);
            $this->assertSame($admin->id, $row['revoked_by']);
            $this->assertSame('security', $row['revoke_reason']);
        }

        // Confirm the active-count method and the DB agree.
        $this->assertSame(0, app(RecoveryCodeManager::class)->activeCount($target));
        $this->assertSame(RecoveryCodeManager::BATCH_SIZE,
            RecoveryCode::where('user_id', $target->id)->whereNotNull('revoked_at')->count());
    }

    public function test_index_cross_tenant_returns_404(): void
    {
        $admin = $this->makeUser(Role::ADMIN, 1);
        $t2 = Tenant::create([
            'slug' => 'rect2', 'name' => 'T2', 'is_active' => true,
            'settings' => ['recommender_enabled' => true],
        ]);
        $other = $this->makeUser(Role::USER, $t2->id);

        $this->withHeaders($this->token($admin))
            ->getJson("/api/admin/users/{$other->id}/recovery-codes")
            ->assertStatus(404);
    }

    public function test_index_on_user_without_codes_returns_zero_active_and_empty_history(): void
    {
        $admin = $this->makeUser(Role::ADMIN);
        $target = $this->makeUser(Role::USER);

        $this->withHeaders($this->token($admin))
            ->getJson("/api/admin/users/{$target->id}/recovery-codes")
            ->assertStatus(200)
            ->assertExactJson([
                'data' => [
                    'user_id' => $target->id,
                    'active_count' => 0,
                    'history' => [],
                ],
            ]);
    }
}
