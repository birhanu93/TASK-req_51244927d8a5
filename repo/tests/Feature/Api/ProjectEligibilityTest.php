<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\ApiToken;
use Tests\TestCase;

class ProjectEligibilityTest extends TestCase
{
    private function token($user): array
    {
        [$t, $plain] = ApiToken::issue($user, 'test', true);
        return ['Authorization' => "Bearer {$plain}"];
    }

    public function test_cannot_submit_intent_on_closed_project(): void
    {
        $owner = $this->makeUser(Role::AUTHOR);
        $member = $this->makeUser(Role::USER);
        // Closed is still viewable (policy whitelist), so the controller passes
        // the view gate and the IntentSubmitter is the layer that rejects.
        $project = $this->makeProject($owner, ['status' => 'closed']);

        $resp = $this->withHeaders($this->token($member))
            ->postJson('/api/intents', ['project_id' => $project->id])
            ->assertStatus(422);
        $resp->assertJsonValidationErrors(['note']);
        $this->assertStringContainsString(
            'not accepting new intents',
            $resp->json('errors.note.0')
        );
    }

    public function test_cannot_submit_intent_on_archived_project(): void
    {
        $owner = $this->makeUser(Role::AUTHOR);
        $member = $this->makeUser(Role::USER);
        // archived is outside the policy view whitelist → 403 at the view gate.
        $project = $this->makeProject($owner, ['status' => 'archived']);

        $this->withHeaders($this->token($member))
            ->postJson('/api/intents', ['project_id' => $project->id])
            ->assertStatus(403);
    }

    public function test_cannot_submit_intent_when_project_at_capacity(): void
    {
        $owner = $this->makeUser(Role::AUTHOR);
        $project = $this->makeProject($owner, ['capacity' => 1, 'status' => 'open']);

        // Fill capacity with a first intent from someone else.
        $filler = $this->makeUser(Role::USER);
        \App\Models\Intent::create([
            'user_id' => $filler->id, 'project_id' => $project->id,
            'status' => \App\Enums\IntentStatus::SUBMITTED, 'submitted_at' => now(),
        ]);

        $me = $this->makeUser(Role::USER);
        $resp = $this->withHeaders($this->token($me))
            ->postJson('/api/intents', ['project_id' => $project->id])
            ->assertStatus(422);
        $resp->assertJsonValidationErrors(['note']);
    }

    public function test_eligibility_error_matches_web_and_api(): void
    {
        // Closed project directly invokes submitter; both callers hit the same
        // ValidationException + message.
        $owner = $this->makeUser(Role::AUTHOR);
        $me = $this->makeUser(Role::USER);
        $project = $this->makeProject($owner, ['status' => 'closed']);

        $submitter = new \App\Services\Intents\IntentSubmitter();
        try {
            $submitter->submit($me, $project);
            $this->fail('expected ValidationException');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertStringContainsString(
                'not accepting new intents',
                $e->validator->errors()->first('note')
            );
        }
    }
}
