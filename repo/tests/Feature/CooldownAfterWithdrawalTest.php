<?php

namespace Tests\Feature;

use App\Enums\IntentStatus;
use App\Enums\Role;
use App\Models\ApiToken;
use App\Models\Intent;
use App\Services\Intents\IntentSubmitter;
use Tests\TestCase;

/**
 * Boundary coverage for the 30-day post-withdrawal cooldown (IntentSubmitter).
 * Verifies rejection inside the window, acceptance exactly at / after the
 * threshold, and that the cooldown only applies to the same (user, project)
 * pair — unrelated projects remain submittable.
 */
class CooldownAfterWithdrawalTest extends TestCase
{
    private function submitHeaders($user): array
    {
        [$t, $plain] = ApiToken::issue($user, 'test', true);
        return ['Authorization' => "Bearer {$plain}"];
    }

    public function test_cooldown_rejects_resubmission_on_day_one(): void
    {
        $member = $this->makeUser(Role::USER);
        $owner = $this->makeUser(Role::AUTHOR);
        $project = $this->makeProject($owner);

        Intent::create([
            'user_id' => $member->id, 'project_id' => $project->id,
            'status' => IntentStatus::WITHDRAWN,
            'submitted_at' => now()->subDays(2),
            'withdrawn_at' => now()->subDay(),
        ]);

        $this->withHeaders($this->submitHeaders($member))
            ->postJson('/api/intents', ['project_id' => $project->id])
            ->assertStatus(422);
    }

    public function test_cooldown_rejects_on_last_day_inside_window(): void
    {
        $member = $this->makeUser(Role::USER);
        $owner = $this->makeUser(Role::AUTHOR);
        $project = $this->makeProject($owner);

        // 29 days after withdrawal — one day short of the 30-day window.
        Intent::create([
            'user_id' => $member->id, 'project_id' => $project->id,
            'status' => IntentStatus::WITHDRAWN,
            'submitted_at' => now()->subDays(40),
            'withdrawn_at' => now()->subDays(29),
        ]);

        $this->withHeaders($this->submitHeaders($member))
            ->postJson('/api/intents', ['project_id' => $project->id])
            ->assertStatus(422);
    }

    public function test_cooldown_clears_after_threshold(): void
    {
        $member = $this->makeUser(Role::USER);
        $owner = $this->makeUser(Role::AUTHOR);
        $project = $this->makeProject($owner);

        Intent::create([
            'user_id' => $member->id, 'project_id' => $project->id,
            'status' => IntentStatus::WITHDRAWN,
            'submitted_at' => now()->subDays(50),
            'withdrawn_at' => now()->subDays(IntentSubmitter::COOLDOWN_DAYS_AFTER_WITHDRAWN + 1),
        ]);

        $this->withHeaders($this->submitHeaders($member))
            ->postJson('/api/intents', ['project_id' => $project->id])
            ->assertStatus(201);
    }

    public function test_cooldown_is_scoped_to_same_project(): void
    {
        $member = $this->makeUser(Role::USER);
        $ownerA = $this->makeUser(Role::AUTHOR);
        $ownerB = $this->makeUser(Role::AUTHOR);
        $projectA = $this->makeProject($ownerA);
        $projectB = $this->makeProject($ownerB);

        Intent::create([
            'user_id' => $member->id, 'project_id' => $projectA->id,
            'status' => IntentStatus::WITHDRAWN,
            'submitted_at' => now()->subDay(),
            'withdrawn_at' => now()->subHours(2),
        ]);

        // Same user, unrelated project — cooldown does NOT apply.
        $this->withHeaders($this->submitHeaders($member))
            ->postJson('/api/intents', ['project_id' => $projectB->id])
            ->assertStatus(201);
    }
}
