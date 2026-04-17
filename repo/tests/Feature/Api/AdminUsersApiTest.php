<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\ApiToken;
use App\Models\Tenant;
use Tests\TestCase;

/**
 * Real HTTP coverage for POST /api/admin/users/{userId}/role
 * and POST /api/admin/users/{userId}/active (no mocking).
 *
 * Both endpoints go through UserAdministration, which gates on (a) caller
 * is admin (else 403), (b) target lives in caller's tenant (else 404), and
 * (c) role values are drawn from the Role::ALL set (else 422). We assert
 * request validation, response contract, persisted DB state, and audit trail.
 */
class AdminUsersApiTest extends TestCase
{
    private function token($user): array
    {
        [$t, $plain] = ApiToken::issue($user, 'test', true);
        return ['Authorization' => "Bearer {$plain}"];
    }

    // --- POST /api/admin/users/{id}/role -------------------------------------

    public function test_set_role_requires_bearer(): void
    {
        $target = $this->makeUser(Role::USER);
        $this->postJson("/api/admin/users/{$target->id}/role", ['role' => Role::EDITOR])
            ->assertStatus(401);
    }

    public function test_set_role_rejects_non_admin_caller_with_403(): void
    {
        $editor = $this->makeUser(Role::EDITOR);
        $target = $this->makeUser(Role::USER);

        $this->withHeaders($this->token($editor))
            ->postJson("/api/admin/users/{$target->id}/role", ['role' => Role::AUTHOR])
            ->assertStatus(403);

        $this->assertDatabaseHas('users', ['id' => $target->id, 'role' => Role::USER]);
    }

    public function test_set_role_persists_change_and_returns_contract_payload(): void
    {
        $admin = $this->makeUser(Role::ADMIN);
        $target = $this->makeUser(Role::USER);

        $response = $this->withHeaders($this->token($admin))
            ->postJson("/api/admin/users/{$target->id}/role", ['role' => Role::EDITOR]);

        $response->assertStatus(200);
        $response->assertExactJson([
            'data' => ['id' => $target->id, 'role' => Role::EDITOR],
        ]);

        $this->assertDatabaseHas('users', ['id' => $target->id, 'role' => Role::EDITOR]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.role_changed',
            'subject_id' => $target->id,
            'user_id' => $admin->id,
        ]);
    }

    public function test_set_role_422_on_unknown_role_value(): void
    {
        $admin = $this->makeUser(Role::ADMIN);
        $target = $this->makeUser(Role::USER);

        $this->withHeaders($this->token($admin))
            ->postJson("/api/admin/users/{$target->id}/role", ['role' => 'superking'])
            ->assertStatus(422);

        $this->assertDatabaseHas('users', ['id' => $target->id, 'role' => Role::USER]);
    }

    public function test_set_role_422_on_missing_role_field(): void
    {
        $admin = $this->makeUser(Role::ADMIN);
        $target = $this->makeUser(Role::USER);

        $this->withHeaders($this->token($admin))
            ->postJson("/api/admin/users/{$target->id}/role", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['role']);
    }

    public function test_set_role_cross_tenant_returns_404(): void
    {
        $admin = $this->makeUser(Role::ADMIN, 1);
        $t2 = Tenant::create([
            'slug' => 'rolet2', 'name' => 'R2', 'is_active' => true,
            'settings' => ['recommender_enabled' => true],
        ]);
        $other = $this->makeUser(Role::USER, $t2->id);

        $this->withHeaders($this->token($admin))
            ->postJson("/api/admin/users/{$other->id}/role", ['role' => Role::EDITOR])
            ->assertStatus(404);
    }

    // --- POST /api/admin/users/{id}/active -----------------------------------

    public function test_toggle_active_flips_flag_and_returns_contract_payload(): void
    {
        $admin = $this->makeUser(Role::ADMIN);
        $target = $this->makeUser(Role::USER, 1, ['is_active' => true]);

        $first = $this->withHeaders($this->token($admin))
            ->postJson("/api/admin/users/{$target->id}/active")
            ->assertStatus(200);
        $first->assertExactJson([
            'data' => ['id' => $target->id, 'is_active' => false],
        ]);
        $this->assertDatabaseHas('users', ['id' => $target->id, 'is_active' => false]);

        // Second call re-activates — proves it is a true toggle, not a setter.
        $second = $this->withHeaders($this->token($admin))
            ->postJson("/api/admin/users/{$target->id}/active")
            ->assertStatus(200);
        $second->assertExactJson([
            'data' => ['id' => $target->id, 'is_active' => true],
        ]);
        $this->assertDatabaseHas('users', ['id' => $target->id, 'is_active' => true]);

        // Audit trail carries both transitions.
        $this->assertSame(2, \App\Models\AuditLog::where('action', 'user.active_toggled')
            ->where('subject_id', $target->id)->count());
    }

    public function test_toggle_active_rejects_non_admin_caller(): void
    {
        $author = $this->makeUser(Role::AUTHOR);
        $target = $this->makeUser(Role::USER);

        $this->withHeaders($this->token($author))
            ->postJson("/api/admin/users/{$target->id}/active")
            ->assertStatus(403);
    }

    public function test_toggle_active_cross_tenant_returns_404(): void
    {
        $admin = $this->makeUser(Role::ADMIN, 1);
        $t2 = Tenant::create([
            'slug' => 'actt2', 'name' => 'A2', 'is_active' => true,
            'settings' => ['recommender_enabled' => true],
        ]);
        $other = $this->makeUser(Role::USER, $t2->id);

        $this->withHeaders($this->token($admin))
            ->postJson("/api/admin/users/{$other->id}/active")
            ->assertStatus(404);
    }
}
