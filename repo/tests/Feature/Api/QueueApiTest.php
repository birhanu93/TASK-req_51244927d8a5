<?php

namespace Tests\Feature\Api;

use App\Enums\IntentStatus;
use App\Enums\Role;
use App\Models\ApiToken;
use App\Models\Blacklist;
use App\Models\Intent;
use Tests\TestCase;

class QueueApiTest extends TestCase
{
    private function token($user): array
    {
        [$t, $plain] = ApiToken::issue($user, 'test', true);
        return ['Authorization' => "Bearer {$plain}"];
    }

    public function test_regular_member_cannot_access_queue(): void
    {
        $me = $this->makeUser(Role::USER);
        $this->withHeaders($this->token($me))->getJson('/api/queue/intents')->assertStatus(403);
    }

    public function test_author_sees_only_their_projects(): void
    {
        $author = $this->makeUser(Role::AUTHOR);
        $other = $this->makeUser(Role::AUTHOR);
        $memberA = $this->makeUser(Role::USER);
        $memberB = $this->makeUser(Role::USER);
        $pA = $this->makeProject($author);
        $pB = $this->makeProject($other);
        Intent::create(['user_id' => $memberA->id, 'project_id' => $pA->id, 'status' => IntentStatus::SUBMITTED, 'submitted_at' => now()]);
        Intent::create(['user_id' => $memberB->id, 'project_id' => $pB->id, 'status' => IntentStatus::SUBMITTED, 'submitted_at' => now()]);

        $resp = $this->withHeaders($this->token($author))->getJson('/api/queue/intents')->assertStatus(200);
        $ids = collect($resp->json('data'))->pluck('project_id')->all();
        $this->assertContains($pA->id, $ids);
        $this->assertNotContains($pB->id, $ids);
    }

    public function test_admin_can_advance_intent(): void
    {
        $admin = $this->makeUser(Role::ADMIN);
        $owner = $this->makeUser(Role::AUTHOR);
        $member = $this->makeUser(Role::USER);
        $project = $this->makeProject($owner);
        $intent = Intent::create(['user_id' => $member->id, 'project_id' => $project->id, 'status' => IntentStatus::SUBMITTED, 'submitted_at' => now()]);

        $this->withHeaders($this->token($admin))
            ->postJson("/api/queue/intents/{$intent->id}/advance", ['status' => IntentStatus::IN_REVIEW])
            ->assertStatus(200);

        $this->assertDatabaseHas('intents', ['id' => $intent->id, 'status' => IntentStatus::IN_REVIEW]);
    }

    public function test_non_admin_cannot_blacklist(): void
    {
        $editor = $this->makeUser(Role::EDITOR);
        $victim = $this->makeUser(Role::USER);
        $this->withHeaders($this->token($editor))
            ->postJson('/api/admin/blacklist', ['user_id' => $victim->id, 'reason' => 'abuse'])
            ->assertStatus(403);
    }

    public function test_admin_can_blacklist_and_unblacklist(): void
    {
        $admin = $this->makeUser(Role::ADMIN);
        $victim = $this->makeUser(Role::USER);

        $this->withHeaders($this->token($admin))
            ->postJson('/api/admin/blacklist', ['user_id' => $victim->id, 'reason' => 'abuse'])
            ->assertStatus(201);
        $this->assertTrue(Blacklist::where('user_id', $victim->id)->exists());

        $this->withHeaders($this->token($admin))
            ->deleteJson("/api/admin/blacklist/{$victim->id}")
            ->assertStatus(200);
        $this->assertFalse(Blacklist::where('user_id', $victim->id)->exists());
    }
}
