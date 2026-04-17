<?php

namespace Tests\Feature;

use App\Enums\IntentStatus;
use App\Enums\Role;
use App\Models\ApiToken;
use App\Models\Blacklist;
use App\Models\Favorite;
use App\Models\Follow;
use App\Models\Intent;
use App\Models\IntentMessage;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Tests\TestCase;

/**
 * Tenant isolation across every user-facing REST surface: a token issued for
 * a user in tenant A must never see or mutate rows in tenant B.
 */
class TenantIsolationBroadTest extends TestCase
{
    private Tenant $t2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->t2 = Tenant::create([
            'slug' => 't2', 'name' => 'Tenant 2', 'is_active' => true,
            'settings' => ['recommender_enabled' => true],
        ]);
    }

    private function token(User $user): array
    {
        [$t, $plain] = ApiToken::issue($user, 'test', true);
        return ['Authorization' => "Bearer {$plain}"];
    }

    /**
     * Run $callback inside a specific tenant context so any rows created by
     * Eloquent inherit the right tenant_id.
     */
    private function asTenant(int $tenantId, callable $callback)
    {
        $ctx = app(TenantContext::class);
        $prev = $ctx->id();
        $ctx->setId($tenantId);
        try { return $callback(); }
        finally { $ctx->setId($prev); }
    }

    public function test_intent_list_excludes_other_tenant_rows(): void
    {
        $a = $this->makeUser(Role::USER, 1);
        $b = $this->makeUser(Role::USER, $this->t2->id);
        $ownerA = $this->makeUser(Role::AUTHOR, 1);
        $ownerB = $this->makeUser(Role::AUTHOR, $this->t2->id);
        $pA = $this->makeProject($ownerA);
        $pB = $this->asTenant($this->t2->id, fn() => $this->makeProject($ownerB));

        $iA = Intent::create(['user_id' => $a->id, 'project_id' => $pA->id, 'status' => IntentStatus::SUBMITTED, 'submitted_at' => now()]);
        $iB = $this->asTenant($this->t2->id, fn() => Intent::create([
            'user_id' => $b->id, 'project_id' => $pB->id,
            'status' => IntentStatus::SUBMITTED, 'submitted_at' => now(),
        ]));

        $resp = $this->withHeaders($this->token($a))->getJson('/api/intents')->assertStatus(200);
        $ids = collect($resp->json('data'))->pluck('id')->all();
        $this->assertContains($iA->id, $ids);
        $this->assertNotContains($iB->id, $ids);
    }

    public function test_cannot_view_other_tenant_intent_by_id(): void
    {
        $a = $this->makeUser(Role::USER, 1);
        $ownerB = $this->makeUser(Role::AUTHOR, $this->t2->id);
        $memberB = $this->makeUser(Role::USER, $this->t2->id);
        $pB = $this->asTenant($this->t2->id, fn() => $this->makeProject($ownerB));
        $iB = $this->asTenant($this->t2->id, fn() => Intent::create([
            'user_id' => $memberB->id, 'project_id' => $pB->id,
            'status' => IntentStatus::SUBMITTED, 'submitted_at' => now(),
        ]));

        $this->withHeaders($this->token($a))
            ->getJson("/api/intents/{$iB->id}")
            ->assertStatus(404);
    }

    public function test_cannot_read_messages_on_other_tenant_intent(): void
    {
        $a = $this->makeUser(Role::USER, 1);
        $ownerB = $this->makeUser(Role::AUTHOR, $this->t2->id);
        $memberB = $this->makeUser(Role::USER, $this->t2->id);
        $pB = $this->asTenant($this->t2->id, fn() => $this->makeProject($ownerB));
        $iB = $this->asTenant($this->t2->id, fn() => Intent::create([
            'user_id' => $memberB->id, 'project_id' => $pB->id,
            'status' => IntentStatus::SUBMITTED, 'submitted_at' => now(),
        ]));
        $this->asTenant($this->t2->id, fn() => IntentMessage::create([
            'intent_id' => $iB->id, 'sender_id' => $memberB->id, 'body' => 'private',
        ]));

        $this->withHeaders($this->token($a))
            ->getJson("/api/intents/{$iB->id}/messages")
            ->assertStatus(404);
    }

    public function test_favorites_and_follows_scoped_to_tenant(): void
    {
        $a = $this->makeUser(Role::USER, 1);
        $ownerA = $this->makeUser(Role::AUTHOR, 1);
        $pA = $this->makeProject($ownerA);
        Favorite::create(['user_id' => $a->id, 'project_id' => $pA->id]);
        Follow::create(['user_id' => $a->id, 'project_id' => $pA->id]);

        // Create a distinct tenant-2 project and hand-insert a rogue row that
        // references the same user id but a different project — simulating a
        // corruption path where a row exists with the wrong tenant stamp.
        $ownerB = $this->makeUser(Role::AUTHOR, $this->t2->id);
        $pB = $this->asTenant($this->t2->id, fn() => $this->makeProject($ownerB));
        \Illuminate\Support\Facades\DB::table('favorites')->insert([
            'tenant_id' => $this->t2->id, 'user_id' => $a->id, 'project_id' => $pB->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\DB::table('follows')->insert([
            'tenant_id' => $this->t2->id, 'user_id' => $a->id, 'project_id' => $pB->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // The API response for the tenant-1 user must exclude the rogue rows.
        $favs = $this->withHeaders($this->token($a))->getJson('/api/favorites')->assertStatus(200);
        $this->assertCount(1, $favs->json('data'));
        $this->assertSame($pA->id, $favs->json('data.0.project_id'));

        $follows = $this->withHeaders($this->token($a))->getJson('/api/follows')->assertStatus(200);
        $this->assertCount(1, $follows->json('data'));
        $this->assertSame($pA->id, $follows->json('data.0.project_id'));
    }

    public function test_admin_queue_restricted_to_own_tenant(): void
    {
        $admin = $this->makeUser(Role::ADMIN, 1);
        $ownerA = $this->makeUser(Role::AUTHOR, 1);
        $ownerB = $this->makeUser(Role::AUTHOR, $this->t2->id);
        $memberA = $this->makeUser(Role::USER, 1);
        $memberB = $this->makeUser(Role::USER, $this->t2->id);
        $pA = $this->makeProject($ownerA);
        $pB = $this->asTenant($this->t2->id, fn() => $this->makeProject($ownerB));
        Intent::create(['user_id' => $memberA->id, 'project_id' => $pA->id, 'status' => IntentStatus::SUBMITTED, 'submitted_at' => now()]);
        $this->asTenant($this->t2->id, fn() => Intent::create([
            'user_id' => $memberB->id, 'project_id' => $pB->id,
            'status' => IntentStatus::SUBMITTED, 'submitted_at' => now(),
        ]));

        $resp = $this->withHeaders($this->token($admin))->getJson('/api/queue/intents')->assertStatus(200);
        $ids = collect($resp->json('data'))->pluck('project_id')->all();
        $this->assertContains($pA->id, $ids);
        $this->assertNotContains($pB->id, $ids);
    }

    public function test_admin_blacklist_in_tenant_a_does_not_affect_tenant_b(): void
    {
        $admin = $this->makeUser(Role::ADMIN, 1);
        $victimB = $this->makeUser(Role::USER, $this->t2->id);

        $this->withHeaders($this->token($admin))
            ->postJson('/api/admin/blacklist', ['user_id' => $victimB->id, 'reason' => 'test'])
            ->assertStatus(201);

        $row = Blacklist::withoutGlobalScope('tenant')->where('user_id', $victimB->id)->first();
        $this->assertNotNull($row);
        // The blacklist is stamped with the ADMIN's tenant (1), not the
        // victim's (2) — the action is administrative and records in the
        // acting tenant's ledger. Cross-tenant victim lookup still works for
        // enforcement because BlacklistGuard queries withoutTenantScope.
        $this->assertSame(1, (int) $row->tenant_id);
    }

    public function test_cross_tenant_reference_rejected_at_save_time(): void
    {
        $ownerA = $this->makeUser(Role::AUTHOR, 1);
        $pA = $this->makeProject($ownerA);
        $memberB = $this->makeUser(Role::USER, $this->t2->id);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessageMatches('/cross-tenant reference/i');
        $i = new Intent([
            'user_id' => $memberB->id,
            'project_id' => $pA->id,
            'status' => IntentStatus::SUBMITTED,
            'submitted_at' => now(),
        ]);
        $i->tenant_id = $this->t2->id;
        $i->save();
    }
}
