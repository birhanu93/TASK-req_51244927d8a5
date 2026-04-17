<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\ApiToken;
use Tests\TestCase;

class FavoritesApiTest extends TestCase
{
    private function asToken($user): array
    {
        [$token, $plain] = ApiToken::issue($user, 'test', true);
        return ['Authorization' => "Bearer {$plain}"];
    }

    public function test_favorite_follow_and_unfollow_lifecycle(): void
    {
        $owner = $this->makeUser(Role::AUTHOR);
        $me = $this->makeUser(Role::USER);
        $project = $this->makeProject($owner);

        $this->withHeaders($this->asToken($me))->postJson('/api/favorites', ['project_id' => $project->id])->assertStatus(201);
        $this->assertDatabaseHas('favorites', ['user_id' => $me->id, 'project_id' => $project->id]);

        $this->withHeaders($this->asToken($me))->deleteJson("/api/favorites/{$project->id}")->assertStatus(200);
        $this->assertDatabaseMissing('favorites', ['user_id' => $me->id, 'project_id' => $project->id]);

        $this->withHeaders($this->asToken($me))->postJson('/api/follows', ['project_id' => $project->id])->assertStatus(201);
        $this->assertDatabaseHas('follows', ['user_id' => $me->id, 'project_id' => $project->id]);

        $this->withHeaders($this->asToken($me))->deleteJson("/api/follows/{$project->id}")->assertStatus(200);
    }

    public function test_cannot_favorite_project_of_blocking_owner(): void
    {
        $owner = $this->makeUser(Role::AUTHOR);
        $me = $this->makeUser(Role::USER);
        $project = $this->makeProject($owner);
        \App\Models\UserBlock::create(['blocker_id' => $owner->id, 'blocked_id' => $me->id]);

        $this->withHeaders($this->asToken($me))
            ->postJson('/api/favorites', ['project_id' => $project->id])
            ->assertStatus(403);
    }
}
