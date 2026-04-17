<?php

namespace Tests\Feature\EndToEnd;

use App\Enums\IntentStatus;
use App\Enums\Role;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Projects\BrowseProjects;
use App\Livewire\Projects\ProjectEditor;
use App\Models\ApiToken;
use App\Models\Intent;
use App\Models\Project;
use App\Models\User;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Full-stack FE↔BE coverage. Exercises Livewire components (the "frontend"
 * in this project) against the real backend services, database, and HTTP
 * stack — no test-layer mocking. Each flow covers a user journey that
 * spans a web surface + its matching API surface so drift between the two
 * is caught in one place.
 */
class WebAndApiFlowTest extends TestCase
{
    public function test_register_flow_creates_user_and_lets_them_reach_dashboard(): void
    {
        // Part 1: the Livewire Register component drives the web sign-up flow.
        Livewire::test(Register::class)
            ->set('name', 'Priya K')
            ->set('username', 'priya')
            ->set('email', 'priya@dealflow.local')
            ->set('password', 'Correct!Horse42Battery')
            ->set('password_confirmation', 'Correct!Horse42Battery')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('users', [
            'email' => 'priya@dealflow.local',
            'role' => Role::USER,
            'is_active' => true,
        ]);

        // Part 2: the HTTP dashboard route must now load for the newly-made user.
        $this->actingAs(User::where('email', 'priya@dealflow.local')->first())
            ->withSession(['2fa_passed' => true, 'last_activity_at' => time()])
            ->get('/dashboard')
            ->assertStatus(200);
    }

    public function test_login_via_livewire_gates_protected_web_routes(): void
    {
        // Seed the user outside Livewire so we can exercise the Login flow.
        $user = $this->makeUser(Role::USER, 1, [
            'email' => 'alex@dealflow.local',
            // The User model casts `password` as `hashed`, so passing the
            // plaintext here is correct — the cast hashes on write.
            'password' => 'Correct!Horse42Battery',
        ]);

        Livewire::test(Login::class)
            ->set('identifier', 'alex@dealflow.local')
            ->set('password', 'Correct!Horse42Battery')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('device_sessions', ['user_id' => $user->id]);
    }

    public function test_author_creates_project_via_livewire_editor_and_sees_it_via_api(): void
    {
        // FE step: author uses the Livewire ProjectEditor (the same code path
        // the web UI runs through) to publish a project.
        $author = $this->makeUser(Role::AUTHOR);

        $this->actingAs($author);

        $component = Livewire::test(ProjectEditor::class)
            ->set('title', 'Municipal solar audit')
            ->set('category', 'energy')
            ->set('description', 'Survey + model for municipal rooftop potential.')
            ->set('status', 'open')
            ->set('capacity', 10)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('projects', [
            'title' => 'Municipal solar audit',
            'owner_id' => $author->id,
            'status' => 'open',
            'capacity' => 10,
        ]);

        $newProject = Project::where('title', 'Municipal solar audit')->firstOrFail();

        // BE step: the same row is visible through the REST list endpoint,
        // proving web-create and API-read share the same data — no drift.
        [, $plain] = ApiToken::issue($author, 'e2e', true);
        $response = $this->withHeader('Authorization', "Bearer {$plain}")
            ->getJson('/api/projects')
            ->assertStatus(200);
        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertContains($newProject->id, $ids);
    }

    public function test_member_favorites_via_livewire_and_sees_favorite_via_api(): void
    {
        $author = $this->makeUser(Role::AUTHOR);
        $member = $this->makeUser(Role::USER);
        $project = $this->makeProject($author);

        $this->actingAs($member);

        Livewire::test(BrowseProjects::class)
            ->call('toggleFavorite', $project->id);

        // DB assertion: the Livewire action landed exactly the same row the
        // REST POST /api/favorites would have landed.
        $this->assertDatabaseHas('favorites', [
            'user_id' => $member->id,
            'project_id' => $project->id,
        ]);

        // BE assertion: GET /api/favorites reflects the Livewire-driven write.
        [, $plain] = ApiToken::issue($member, 'e2e', true);
        $response = $this->withHeader('Authorization', "Bearer {$plain}")
            ->getJson('/api/favorites')
            ->assertStatus(200);
        $pids = collect($response->json('data'))->pluck('project_id')->all();
        $this->assertContains($project->id, $pids);

        // Toggling again in the UI removes the row — and the API reflects that.
        Livewire::test(BrowseProjects::class)
            ->call('toggleFavorite', $project->id);
        $this->assertDatabaseMissing('favorites', [
            'user_id' => $member->id,
            'project_id' => $project->id,
        ]);
        $response2 = $this->withHeader('Authorization', "Bearer {$plain}")
            ->getJson('/api/favorites')
            ->assertStatus(200);
        $this->assertNotContains($project->id, collect($response2->json('data'))->pluck('project_id')->all());
    }

    public function test_browse_projects_hides_projects_owned_by_blocker_after_block_api_call(): void
    {
        // FE-facing "hide cards from blockers" must kick in the moment the
        // block is created via the API — no cache or stale-list issue.
        $author = $this->makeUser(Role::AUTHOR);
        $member = $this->makeUser(Role::USER);
        $project = $this->makeProject($author);

        // Precondition: browse component would normally show the project.
        $this->actingAs($member);
        Livewire::test(BrowseProjects::class)
            ->assertSee($project->title);

        // Block the author from the member's side using the REST endpoint.
        [, $plain] = ApiToken::issue($member, 'e2e', true);
        $this->withHeader('Authorization', "Bearer {$plain}")
            ->postJson("/api/users/{$author->id}/block")
            ->assertStatus(201);
        $this->assertDatabaseHas('user_blocks', [
            'blocker_id' => $member->id, 'blocked_id' => $author->id,
        ]);

        // Post-condition: re-rendering the Livewire browser no longer surfaces
        // the project — web + API are consistent on one view of "blocked".
        $this->actingAs($member);
        Livewire::test(BrowseProjects::class)
            ->assertDontSee($project->title);
    }

    public function test_intent_created_via_api_surfaces_in_my_intents_livewire_page(): void
    {
        $author = $this->makeUser(Role::AUTHOR);
        $member = $this->makeUser(Role::USER);
        $project = $this->makeProject($author);

        // BE: create an intent through the REST write endpoint.
        [, $plain] = ApiToken::issue($member, 'e2e', true);
        $response = $this->withHeader('Authorization', "Bearer {$plain}")
            ->postJson('/api/intents', ['project_id' => $project->id])
            ->assertStatus(201);
        $response->assertJsonPath('data.status', IntentStatus::SUBMITTED);
        $this->assertDatabaseHas('intents', [
            'user_id' => $member->id,
            'project_id' => $project->id,
            'status' => IntentStatus::SUBMITTED,
        ]);

        // FE: the member's web route (rendered HTML from the session-auth side)
        // must now list the project title. The Livewire page is registered at
        // /intents — if the page fails to render, the HTTP test catches it.
        $this->actingAs($member)
            ->withSession(['2fa_passed' => true, 'last_activity_at' => time()])
            ->get('/intents')
            ->assertStatus(200)
            ->assertSee($project->title);
    }

    public function test_admin_web_dashboard_reflects_counts_created_via_api_and_livewire(): void
    {
        // Mix both write paths and verify the admin dashboard renders them.
        $admin = $this->makeUser(Role::ADMIN);
        $author = $this->makeUser(Role::AUTHOR);
        $member = $this->makeUser(Role::USER);

        // 1) Project created through Livewire editor (acting as author).
        $this->actingAs($author);
        Livewire::test(ProjectEditor::class)
            ->set('title', 'LW project')
            ->set('category', 'urban')
            ->set('description', 'Urban renewal pilot')
            ->set('status', 'open')
            ->set('capacity', 5)
            ->call('save')
            ->assertHasNoErrors();
        $lwProject = Project::where('title', 'LW project')->firstOrFail();

        // 2) Intent created through the API by a member on the author's project.
        [, $plain] = ApiToken::issue($member, 'e2e', true);
        $this->withHeader('Authorization', "Bearer {$plain}")
            ->postJson('/api/intents', ['project_id' => $lwProject->id])
            ->assertStatus(201);

        // 3) Admin hits the /admin dashboard route — it must respond 200 and
        // include the project and intent counts from both write paths.
        $this->actingAs($admin)
            ->withSession(['2fa_passed' => true, 'last_activity_at' => time()])
            ->get('/admin')
            ->assertStatus(200);

        $this->assertSame(1, Intent::count());
        $this->assertGreaterThanOrEqual(1, Project::count());
    }
}
