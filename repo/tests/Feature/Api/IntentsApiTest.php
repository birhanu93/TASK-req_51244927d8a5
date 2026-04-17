<?php

namespace Tests\Feature\Api;

use App\Enums\IntentStatus;
use App\Enums\Role;
use App\Models\ApiToken;
use App\Models\Intent;
use App\Models\Project;
use App\Models\UserBlock;
use Tests\TestCase;

class IntentsApiTest extends TestCase
{
    private function asToken($user): array
    {
        [$token, $plain] = ApiToken::issue($user, 'test', true);
        return ['Authorization' => "Bearer {$plain}"];
    }

    public function test_create_intent_via_api_succeeds(): void
    {
        $owner = $this->makeUser(Role::AUTHOR);
        $member = $this->makeUser(Role::USER);
        $project = $this->makeProject($owner);

        $this->withHeaders($this->asToken($member))
            ->postJson('/api/intents', ['project_id' => $project->id])
            ->assertStatus(201)
            ->assertJsonPath('data.status', IntentStatus::SUBMITTED);

        $this->assertDatabaseHas('intents', [
            'user_id' => $member->id, 'project_id' => $project->id, 'status' => IntentStatus::SUBMITTED,
        ]);
    }

    public function test_duplicate_active_intent_is_rejected(): void
    {
        $owner = $this->makeUser(Role::AUTHOR);
        $member = $this->makeUser(Role::USER);
        $project = $this->makeProject($owner);
        Intent::create([
            'user_id' => $member->id, 'project_id' => $project->id,
            'status' => IntentStatus::SUBMITTED, 'submitted_at' => now(),
        ]);

        $this->withHeaders($this->asToken($member))
            ->postJson('/api/intents', ['project_id' => $project->id])
            ->assertStatus(422);
    }

    public function test_cannot_create_intent_when_blocked(): void
    {
        $owner = $this->makeUser(Role::AUTHOR);
        $member = $this->makeUser(Role::USER);
        $project = $this->makeProject($owner);
        UserBlock::create(['blocker_id' => $owner->id, 'blocked_id' => $member->id]);

        // The block fires first at the project view gate (403). Even if the
        // caller bypassed that, the IntentSubmitter would reject with 422.
        $this->withHeaders($this->asToken($member))
            ->postJson('/api/intents', ['project_id' => $project->id])
            ->assertStatus(403);
    }

    public function test_twenty_active_cap_enforced(): void
    {
        $member = $this->makeUser(Role::USER);
        // Pre-populate 20 active intents on distinct projects.
        for ($i = 0; $i < 20; $i++) {
            $owner = $this->makeUser(Role::AUTHOR);
            $project = $this->makeProject($owner);
            Intent::create([
                'user_id' => $member->id, 'project_id' => $project->id,
                'status' => IntentStatus::SUBMITTED, 'submitted_at' => now(),
            ]);
        }
        $extraOwner = $this->makeUser(Role::AUTHOR);
        $extraProject = $this->makeProject($extraOwner);

        $this->withHeaders($this->asToken($member))
            ->postJson('/api/intents', ['project_id' => $extraProject->id])
            ->assertStatus(422);
    }

    public function test_cross_user_object_authorization_forbids_view(): void
    {
        $owner = $this->makeUser(Role::AUTHOR);
        $a = $this->makeUser(Role::USER);
        $b = $this->makeUser(Role::USER); // unrelated
        $project = $this->makeProject($owner);
        $intent = Intent::create([
            'user_id' => $a->id, 'project_id' => $project->id,
            'status' => IntentStatus::SUBMITTED, 'submitted_at' => now(),
        ]);

        $this->withHeaders($this->asToken($b))
            ->getJson("/api/intents/{$intent->id}")
            ->assertStatus(403);
    }

    public function test_blocked_counterparty_cannot_view_intent_in_either_direction(): void
    {
        $owner = $this->makeUser(Role::AUTHOR);
        $member = $this->makeUser(Role::USER);
        $project = $this->makeProject($owner);
        $intent = Intent::create([
            'user_id' => $member->id, 'project_id' => $project->id,
            'status' => IntentStatus::SUBMITTED, 'submitted_at' => now(),
        ]);
        UserBlock::create(['blocker_id' => $owner->id, 'blocked_id' => $member->id]);

        // Owner cannot view.
        $this->withHeaders($this->asToken($owner))
            ->getJson("/api/intents/{$intent->id}")
            ->assertStatus(403);

        // Submitter cannot view either (policy-level, not just UI).
        $this->withHeaders($this->asToken($member))
            ->getJson("/api/intents/{$intent->id}")
            ->assertStatus(403);
    }

    public function test_blocked_pair_cannot_message(): void
    {
        $owner = $this->makeUser(Role::AUTHOR);
        $member = $this->makeUser(Role::USER);
        $project = $this->makeProject($owner);
        $intent = Intent::create([
            'user_id' => $member->id, 'project_id' => $project->id,
            'status' => IntentStatus::SUBMITTED, 'submitted_at' => now(),
        ]);
        UserBlock::create(['blocker_id' => $member->id, 'blocked_id' => $owner->id]);

        $this->withHeaders($this->asToken($owner))
            ->postJson("/api/intents/{$intent->id}/messages", ['body' => 'hello'])
            ->assertStatus(403);
    }

    public function test_messaging_marks_delivered_and_read(): void
    {
        $owner = $this->makeUser(Role::AUTHOR);
        $member = $this->makeUser(Role::USER);
        $project = $this->makeProject($owner);
        $intent = Intent::create([
            'user_id' => $member->id, 'project_id' => $project->id,
            'status' => IntentStatus::SUBMITTED, 'submitted_at' => now(),
        ]);
        $this->withHeaders($this->asToken($member))
            ->postJson("/api/intents/{$intent->id}/messages", ['body' => 'hi'])
            ->assertStatus(201);

        // Owner fetches → delivered/read marked from owner's perspective.
        $this->withHeaders($this->asToken($owner))
            ->getJson("/api/intents/{$intent->id}/messages")
            ->assertStatus(200)
            ->assertJsonPath('data.0.body', 'hi');

        $msg = \App\Models\IntentMessage::firstWhere('intent_id', $intent->id);
        $this->assertNotNull($msg->delivered_at);
        $this->assertNotNull($msg->read_at);
    }

    public function test_withdraw_is_owner_only(): void
    {
        $owner = $this->makeUser(Role::AUTHOR);
        $member = $this->makeUser(Role::USER);
        $other = $this->makeUser(Role::USER);
        $project = $this->makeProject($owner);
        $intent = Intent::create([
            'user_id' => $member->id, 'project_id' => $project->id,
            'status' => IntentStatus::SUBMITTED, 'submitted_at' => now(),
        ]);

        $this->withHeaders($this->asToken($other))
            ->postJson("/api/intents/{$intent->id}/withdraw")
            ->assertStatus(403);

        $this->withHeaders($this->asToken($member))
            ->postJson("/api/intents/{$intent->id}/withdraw")
            ->assertStatus(200);

        $this->assertDatabaseHas('intents', ['id' => $intent->id, 'status' => IntentStatus::WITHDRAWN]);
    }
}
