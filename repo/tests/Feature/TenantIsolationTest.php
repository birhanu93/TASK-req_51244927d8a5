<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ApiToken;
use App\Models\Tenant;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    public function test_query_scope_hides_other_tenant_rows(): void
    {
        $t2 = Tenant::create(['slug' => 't2', 'name' => 'Second Tenant', 'is_active' => true, 'settings' => ['recommender_enabled' => true]]);

        $ownerA = $this->makeUser(Role::AUTHOR, 1);
        $ownerB = $this->makeUser(Role::AUTHOR, $t2->id);
        $this->makeProject($ownerA, ['title' => 'Tenant 1 Project']);
        $this->makeProject($ownerB, ['title' => 'Tenant 2 Project']);

        $meA = $this->makeUser(Role::USER, 1);
        [$t, $plainA] = ApiToken::issue($meA, 'test', true);

        $resp = $this->withHeader('Authorization', "Bearer {$plainA}")
            ->getJson('/api/projects')
            ->assertStatus(200);
        $titles = collect($resp->json('data'))->pluck('title')->all();
        $this->assertContains('Tenant 1 Project', $titles);
        $this->assertNotContains('Tenant 2 Project', $titles);
    }

    public function test_recommender_can_be_disabled_per_tenant(): void
    {
        $t2 = Tenant::create(['slug' => 't2', 'name' => 'T2', 'is_active' => true, 'settings' => ['recommender_enabled' => false]]);
        $this->assertFalse($t2->recommendationsEnabled());

        $t1 = Tenant::find(1);
        $this->assertTrue($t1->recommendationsEnabled());
    }
}
