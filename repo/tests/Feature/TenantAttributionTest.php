<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Exposure;
use App\Models\RecFeedback;
use App\Models\Tenant;
use Tests\TestCase;

/**
 * Verifies that every tenant-owned record written by a request carries the
 * request's active tenant_id and that cross-tenant reads never leak rows.
 * Covers:
 *   - AuditLog rows from API writes (tenant_id == actor's tenant),
 *   - RecFeedback rows from intent submission,
 *   - Exposure rows from /api/recommendations,
 *   - Query scope hides rows from other tenants on read.
 */
class TenantAttributionTest extends TestCase
{
    private function asToken($user): array
    {
        [$t, $plain] = ApiToken::issue($user, 'test', true);
        return ['Authorization' => "Bearer {$plain}"];
    }

    public function test_api_write_stamps_audit_with_active_tenant(): void
    {
        $t2 = Tenant::create(['slug' => 't2', 'name' => 'T2', 'is_active' => true, 'settings' => ['recommender_enabled' => true]]);
        $admin2 = $this->makeUser(Role::ADMIN, $t2->id);
        $target2 = $this->makeUser(Role::USER, $t2->id);

        $this->withHeaders($this->asToken($admin2))
            ->postJson("/api/admin/users/{$target2->id}/recovery-codes")
            ->assertStatus(201);

        // The audit row must carry tenant_id = t2.id, not the default.
        $log = AuditLog::query()->withoutTenantScope()
            ->where('action', 'recovery_code.issued')
            ->where('subject_id', $target2->id)
            ->first();
        $this->assertNotNull($log);
        $this->assertSame($t2->id, (int) $log->tenant_id);
    }

    public function test_rec_feedback_records_carry_submitters_tenant(): void
    {
        $t2 = Tenant::create(['slug' => 't2b', 'name' => 'T2b', 'is_active' => true, 'settings' => ['recommender_enabled' => true]]);
        $member = $this->makeUser(Role::USER, $t2->id);
        $owner = $this->makeUser(Role::AUTHOR, $t2->id);
        $project = $this->makeProject($owner);

        $this->withHeaders($this->asToken($member))
            ->postJson('/api/intents', ['project_id' => $project->id])
            ->assertStatus(201);

        $fb = RecFeedback::query()->withoutTenantScope()
            ->where('user_id', $member->id)
            ->where('project_id', $project->id)
            ->first();
        $this->assertNotNull($fb);
        $this->assertSame($t2->id, (int) $fb->tenant_id);
    }

    public function test_exposure_records_carry_callers_tenant(): void
    {
        $t2 = Tenant::create(['slug' => 't2c', 'name' => 'T2c', 'is_active' => true, 'settings' => ['recommender_enabled' => true]]);
        $member = $this->makeUser(Role::USER, $t2->id);
        $owner = $this->makeUser(Role::AUTHOR, $t2->id);
        $this->makeProject($owner, ['popularity_score' => 10]);

        $this->withHeaders($this->asToken($member))
            ->getJson('/api/recommendations')
            ->assertStatus(200);

        $exp = Exposure::query()->withoutTenantScope()
            ->where('user_id', $member->id)
            ->first();
        $this->assertNotNull($exp);
        $this->assertSame($t2->id, (int) $exp->tenant_id);
    }

    public function test_tenant_scope_hides_audit_logs_of_other_tenants(): void
    {
        $t2 = Tenant::create(['slug' => 't2d', 'name' => 'T2d', 'is_active' => true, 'settings' => ['recommender_enabled' => true]]);
        $admin1 = $this->makeUser(Role::ADMIN, 1);
        $admin2 = $this->makeUser(Role::ADMIN, $t2->id);
        $target2 = $this->makeUser(Role::USER, $t2->id);
        $target1 = $this->makeUser(Role::USER, 1);

        // Write one audit in each tenant.
        $this->withHeaders($this->asToken($admin1))
            ->postJson("/api/admin/users/{$target1->id}/recovery-codes")->assertStatus(201);
        $this->withHeaders($this->asToken($admin2))
            ->postJson("/api/admin/users/{$target2->id}/recovery-codes")->assertStatus(201);

        // Reading audit logs with the T1 context only yields T1 rows.
        app(\App\Support\TenantContext::class)->setId(1);
        $actions = AuditLog::pluck('tenant_id')->unique()->values()->all();
        $this->assertSame([1], $actions);
    }

    public function test_exposure_reads_isolated_by_tenant(): void
    {
        // Create a project per tenant, record one exposure per tenant, then
        // prove each tenant context only ever reads its own row.
        $t2 = Tenant::create(['slug' => 't2e', 'name' => 'T2e', 'is_active' => true, 'settings' => ['recommender_enabled' => true]]);
        $owner1 = $this->makeUser(Role::AUTHOR, 1);
        $owner2 = $this->makeUser(Role::AUTHOR, $t2->id);
        $u1 = $this->makeUser(Role::USER, 1);
        $u2 = $this->makeUser(Role::USER, $t2->id);
        $p1 = $this->makeProject($owner1);
        $p2 = $this->makeProject($owner2);

        Exposure::create([
            'tenant_id' => 1, 'user_id' => $u1->id, 'project_id' => $p1->id,
            'bucket_date' => now()->toDateString(), 'count' => 1,
        ]);
        Exposure::create([
            'tenant_id' => $t2->id, 'user_id' => $u2->id, 'project_id' => $p2->id,
            'bucket_date' => now()->toDateString(), 'count' => 1,
        ]);

        app(\App\Support\TenantContext::class)->setId(1);
        $this->assertSame(1, Exposure::count());

        app(\App\Support\TenantContext::class)->setId($t2->id);
        $this->assertSame(1, Exposure::count());
    }
}
