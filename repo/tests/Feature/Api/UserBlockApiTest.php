<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\ApiToken;
use App\Models\Tenant;
use App\Models\UserBlock;
use Tests\TestCase;

/**
 * Real HTTP coverage for POST /api/users/{userId}/block and
 * DELETE /api/users/{userId}/block (no mocking).
 *
 * Mirrors the Livewire block button: each request must create/delete the
 * exact (blocker_id, blocked_id, tenant_id) row, return the compact
 * `data.blocked` boolean contract, refuse self-block, and refuse cross-tenant
 * targets with 404 (tenant scope guard).
 */
class UserBlockApiTest extends TestCase
{
    private function token($user): array
    {
        [$t, $plain] = ApiToken::issue($user, 'test', true);
        return ['Authorization' => "Bearer {$plain}"];
    }

    public function test_block_requires_bearer(): void
    {
        $victim = $this->makeUser(Role::USER);
        $this->postJson("/api/users/{$victim->id}/block")->assertStatus(401);
    }

    public function test_block_creates_row_and_returns_blocked_true_contract(): void
    {
        $actor = $this->makeUser(Role::USER);
        $target = $this->makeUser(Role::USER);

        $response = $this->withHeaders($this->token($actor))
            ->postJson("/api/users/{$target->id}/block", ['reason' => 'harassment']);

        $response->assertStatus(201);
        $response->assertExactJson(['data' => ['blocked' => true]]);

        $this->assertDatabaseHas('user_blocks', [
            'blocker_id' => $actor->id,
            'blocked_id' => $target->id,
            'tenant_id' => $actor->tenant_id,
            'reason' => 'harassment',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.blocked',
            'user_id' => $actor->id,
        ]);
    }

    public function test_block_is_idempotent_on_repeat_call(): void
    {
        $actor = $this->makeUser(Role::USER);
        $target = $this->makeUser(Role::USER);

        $this->withHeaders($this->token($actor))
            ->postJson("/api/users/{$target->id}/block", ['reason' => 'spam'])
            ->assertStatus(201);
        $this->withHeaders($this->token($actor))
            ->postJson("/api/users/{$target->id}/block", ['reason' => 'still spam'])
            ->assertStatus(201)
            ->assertJson(['data' => ['blocked' => true]]);

        $this->assertSame(1, UserBlock::where('blocker_id', $actor->id)
            ->where('blocked_id', $target->id)->count());
    }

    public function test_self_block_rejected_with_422(): void
    {
        $actor = $this->makeUser(Role::USER);
        $this->withHeaders($this->token($actor))
            ->postJson("/api/users/{$actor->id}/block")
            ->assertStatus(422);
    }

    public function test_cross_tenant_target_is_hidden_as_404(): void
    {
        $actor = $this->makeUser(Role::USER, 1);
        $t2 = Tenant::create([
            'slug' => 'tenant-two', 'name' => 'T2', 'is_active' => true,
            'settings' => ['recommender_enabled' => true],
        ]);
        $crossTarget = $this->makeUser(Role::USER, $t2->id);

        $this->withHeaders($this->token($actor))
            ->postJson("/api/users/{$crossTarget->id}/block")
            ->assertStatus(404);

        $this->assertDatabaseMissing('user_blocks', [
            'blocker_id' => $actor->id,
            'blocked_id' => $crossTarget->id,
        ]);
    }

    public function test_unblock_removes_row_and_returns_blocked_false_contract(): void
    {
        $actor = $this->makeUser(Role::USER);
        $target = $this->makeUser(Role::USER);
        UserBlock::create([
            'tenant_id' => $actor->tenant_id,
            'blocker_id' => $actor->id,
            'blocked_id' => $target->id,
            'reason' => 'old reason',
        ]);

        $response = $this->withHeaders($this->token($actor))
            ->deleteJson("/api/users/{$target->id}/block");

        $response->assertStatus(200);
        $response->assertExactJson(['data' => ['blocked' => false]]);

        $this->assertDatabaseMissing('user_blocks', [
            'blocker_id' => $actor->id,
            'blocked_id' => $target->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.unblocked',
            'user_id' => $actor->id,
        ]);
    }

    public function test_unblock_of_nonexistent_pair_is_benign_ok(): void
    {
        // Unblocking when there was never a row is not a failure. It returns
        // the same shape and no audit log (because no row was removed).
        $actor = $this->makeUser(Role::USER);
        $target = $this->makeUser(Role::USER);

        $this->withHeaders($this->token($actor))
            ->deleteJson("/api/users/{$target->id}/block")
            ->assertStatus(200)
            ->assertExactJson(['data' => ['blocked' => false]]);

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'user.unblocked',
            'user_id' => $actor->id,
        ]);
    }
}
