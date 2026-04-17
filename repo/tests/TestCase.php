<?php

namespace Tests;

use App\Enums\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Tenant::updateOrCreate(
            ['id' => 1],
            ['slug' => 'default', 'name' => 'Default', 'is_active' => true, 'settings' => ['recommender_enabled' => true]]
        );
        // Explicit id insert doesn't advance the Postgres sequence, so a
        // subsequent Tenant::create() without id would collide on id=1.
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("SELECT setval(pg_get_serial_sequence('tenants', 'id'), (SELECT MAX(id) FROM tenants))");
        }
    }

    protected function makeUser(string $role = Role::USER, ?int $tenantId = 1, array $attrs = []): User
    {
        return User::create(array_merge([
            'tenant_id' => $tenantId,
            'name' => 'U' . uniqid(),
            'email' => 'u' . uniqid() . '@test.local',
            'password' => 'password', // hashed cast handles this
            'role' => $role,
            'is_active' => true,
            'password_changed_at' => now(),
        ], $attrs));
    }

    protected function makeProject(User $owner, array $attrs = []): \App\Models\Project
    {
        return \App\Models\Project::create(array_merge([
            'tenant_id' => $owner->tenant_id ?? 1,
            'owner_id' => $owner->id,
            'title' => 'P-' . uniqid(),
            'category' => 'fintech',
            'description' => 'desc',
            'status' => 'open',
            'capacity' => 0,
            'popularity_score' => 1,
            'published_at' => now(),
        ], $attrs));
    }
}
