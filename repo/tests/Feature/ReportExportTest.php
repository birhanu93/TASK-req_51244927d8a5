<?php

namespace Tests\Feature;

use App\Enums\IntentStatus;
use App\Enums\Role;
use App\Models\Intent;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    public function test_non_admin_cannot_export(): void
    {
        $user = $this->makeUser(Role::USER);
        $this->actingAs($user)
            ->withSession(['2fa_passed' => true, 'last_activity_at' => time()])
            ->get('/admin/reports/intents')
            ->assertStatus(403);
    }

    public function test_admin_csv_export_returns_intents(): void
    {
        $admin = $this->makeUser(Role::ADMIN);
        $owner = $this->makeUser(Role::AUTHOR);
        $member = $this->makeUser(Role::USER);
        $project = $this->makeProject($owner);
        Intent::create(['user_id' => $member->id, 'project_id' => $project->id, 'status' => IntentStatus::SUBMITTED, 'submitted_at' => now()]);

        $resp = $this->actingAs($admin)
            ->withSession(['2fa_passed' => true, 'last_activity_at' => time()])
            ->get('/admin/reports/intents');
        $resp->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $resp->headers->get('Content-Type'));
    }
}
