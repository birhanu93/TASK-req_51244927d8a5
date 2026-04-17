<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\ApiToken;
use App\Models\Project;
use Tests\TestCase;

/**
 * Real HTTP coverage for POST /api/projects and PUT /api/projects/{id}
 * (no mocking). Endpoints route through the shared ProjectWriter service,
 * so the assertions cover: RBAC gates, validation rules, the exact response
 * shape (`data.id/title/category/...`) and the persisted DB effect.
 */
class ProjectsWriteApiTest extends TestCase
{
    private function token($user): array
    {
        [$t, $plain] = ApiToken::issue($user, 'test', true);
        return ['Authorization' => "Bearer {$plain}"];
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Edge substation expansion',
            'category' => 'energy',
            'description' => 'Adds 12 MW of substation capacity to Phase 2.',
            'status' => 'open',
            'capacity' => 25,
        ], $overrides);
    }

    // --- POST /api/projects ---------------------------------------------------

    public function test_post_projects_requires_bearer(): void
    {
        $this->postJson('/api/projects', $this->validPayload())->assertStatus(401);
    }

    public function test_post_projects_rejects_member_role_with_403(): void
    {
        $member = $this->makeUser(Role::USER);
        $this->withHeaders($this->token($member))
            ->postJson('/api/projects', $this->validPayload())
            ->assertStatus(403);
    }

    public function test_post_projects_creates_project_and_returns_contract_payload(): void
    {
        $author = $this->makeUser(Role::AUTHOR);
        $payload = $this->validPayload([
            'title' => 'Grid resilience pilot',
            'category' => 'energy',
            'capacity' => 12,
        ]);

        $response = $this->withHeaders($this->token($author))
            ->postJson('/api/projects', $payload);

        $response->assertStatus(201);

        // Response contract: the exposed id, echoed fields, and owner_id
        // must be bound to the bearer's user — not the submitted body.
        $response->assertJsonStructure([
            'data' => ['id', 'title', 'category', 'description', 'status', 'capacity', 'owner_id'],
        ]);
        $response->assertJsonPath('data.title', $payload['title']);
        $response->assertJsonPath('data.category', $payload['category']);
        $response->assertJsonPath('data.description', $payload['description']);
        $response->assertJsonPath('data.status', 'open');
        $response->assertJsonPath('data.capacity', 12);
        $response->assertJsonPath('data.owner_id', $author->id);

        $newId = $response->json('data.id');
        $this->assertDatabaseHas('projects', [
            'id' => $newId,
            'owner_id' => $author->id,
            'tenant_id' => $author->tenant_id,
            'title' => $payload['title'],
            'status' => 'open',
            'capacity' => 12,
        ]);

        // Writer records an audit line with the resolved subject.
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'project.created',
            'subject_id' => $newId,
            'user_id' => $author->id,
        ]);
    }

    public function test_post_projects_rejects_missing_required_fields_with_422(): void
    {
        $author = $this->makeUser(Role::AUTHOR);

        $response = $this->withHeaders($this->token($author))
            ->postJson('/api/projects', [
                // `title`, `category`, `description`, `status` are all missing.
                'capacity' => 5,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['title', 'category', 'description', 'status']);
    }

    public function test_post_projects_rejects_unknown_status_value(): void
    {
        $author = $this->makeUser(Role::AUTHOR);

        $this->withHeaders($this->token($author))
            ->postJson('/api/projects', $this->validPayload(['status' => 'draft']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    }

    // --- PUT /api/projects/{id} ----------------------------------------------

    public function test_put_projects_updates_fields_and_returns_echoed_payload(): void
    {
        $author = $this->makeUser(Role::AUTHOR);
        $project = $this->makeProject($author, [
            'title' => 'Original',
            'status' => 'open',
            'capacity' => 5,
        ]);

        $response = $this->withHeaders($this->token($author))
            ->putJson("/api/projects/{$project->id}", $this->validPayload([
                'title' => 'Renamed after scope change',
                'status' => 'closed',
                'capacity' => 30,
            ]));

        $response->assertStatus(200);
        $response->assertJsonPath('data.id', $project->id);
        $response->assertJsonPath('data.title', 'Renamed after scope change');
        $response->assertJsonPath('data.status', 'closed');
        $response->assertJsonPath('data.capacity', 30);
        $response->assertJsonPath('data.owner_id', $author->id);

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'title' => 'Renamed after scope change',
            'status' => 'closed',
            'capacity' => 30,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'project.updated',
            'subject_id' => $project->id,
            'user_id' => $author->id,
        ]);
    }

    public function test_put_projects_403_for_non_owner_author(): void
    {
        $owner = $this->makeUser(Role::AUTHOR);
        $stranger = $this->makeUser(Role::AUTHOR);
        $project = $this->makeProject($owner, ['title' => 'Owned']);

        $this->withHeaders($this->token($stranger))
            ->putJson("/api/projects/{$project->id}", $this->validPayload([
                'title' => 'Attempted takeover',
            ]))
            ->assertStatus(403);

        // DB must be untouched.
        $this->assertDatabaseHas('projects', ['id' => $project->id, 'title' => 'Owned']);
    }

    public function test_put_projects_404_when_id_does_not_exist(): void
    {
        $author = $this->makeUser(Role::AUTHOR);
        $this->withHeaders($this->token($author))
            ->putJson('/api/projects/9999999', $this->validPayload())
            ->assertStatus(404);
    }
}
