<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ApiToken;
use App\Models\Exposure;
use Tests\TestCase;

/**
 * Verifies the 3-per-user-per-project-per-day impression cap:
 *   - every API /recommendations response records an impression per row,
 *   - after 3 impressions in a day the project drops from the result set,
 *   - yesterday's exposures do not count against today's cap.
 */
class ImpressionCapEnforcementTest extends TestCase
{
    private function asToken($user): array
    {
        [$t, $plain] = ApiToken::issue($user, 'test', true);
        return ['Authorization' => "Bearer {$plain}"];
    }

    public function test_api_recommendations_records_impression_per_delivered_project(): void
    {
        $member = $this->makeUser(Role::USER);
        $owner = $this->makeUser(Role::AUTHOR);
        $project = $this->makeProject($owner, ['popularity_score' => 10]);

        $this->withHeaders($this->asToken($member))
            ->getJson('/api/recommendations')
            ->assertStatus(200);

        $exp = Exposure::where('user_id', $member->id)
            ->where('project_id', $project->id)
            ->whereDate('bucket_date', now()->toDateString())
            ->first();
        $this->assertNotNull($exp, 'expected an exposure row for the recommended project');
        $this->assertSame(1, (int) $exp->count);
        $this->assertSame($member->tenant_id, (int) $exp->tenant_id);
    }

    public function test_project_is_suppressed_after_three_impressions_in_same_day(): void
    {
        $member = $this->makeUser(Role::USER);
        $owner = $this->makeUser(Role::AUTHOR);
        $project = $this->makeProject($owner, ['popularity_score' => 10]);

        Exposure::create([
            'tenant_id' => $member->tenant_id,
            'user_id' => $member->id,
            'project_id' => $project->id,
            'bucket_date' => now()->toDateString(),
            'count' => 3,
        ]);

        $resp = $this->withHeaders($this->asToken($member))
            ->getJson('/api/recommendations')
            ->assertStatus(200);

        $ids = collect($resp->json('data'))->pluck('project_id')->all();
        $this->assertNotContains($project->id, $ids, 'project at exposure cap must not be recommended');

        // And no fourth impression was written.
        $this->assertSame(3, (int) Exposure::where('user_id', $member->id)
            ->where('project_id', $project->id)
            ->whereDate('bucket_date', now()->toDateString())
            ->value('count'));
    }

    public function test_yesterdays_exposures_do_not_cap_today(): void
    {
        $member = $this->makeUser(Role::USER);
        $owner = $this->makeUser(Role::AUTHOR);
        $project = $this->makeProject($owner, ['popularity_score' => 10]);

        Exposure::create([
            'tenant_id' => $member->tenant_id,
            'user_id' => $member->id,
            'project_id' => $project->id,
            'bucket_date' => now()->subDay()->toDateString(),
            'count' => 99,
        ]);

        $resp = $this->withHeaders($this->asToken($member))
            ->getJson('/api/recommendations')
            ->assertStatus(200);

        $ids = collect($resp->json('data'))->pluck('project_id')->all();
        $this->assertContains($project->id, $ids);
    }
}
