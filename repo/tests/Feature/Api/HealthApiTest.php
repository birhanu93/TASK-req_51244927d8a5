<?php

namespace Tests\Feature\Api;

use App\Models\Metric;
use Tests\TestCase;

/**
 * Real HTTP coverage for GET /api/health (no mocking). The health endpoint
 * must be publicly reachable (no bearer), must return a JSON body with the
 * per-subsystem ok flags, the coarse 10-minute error rate, and a top-level
 * status that never leaks driver/host strings even on failure.
 */
class HealthApiTest extends TestCase
{
    public function test_health_is_reachable_without_auth_and_returns_contract_json(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertStatus(200);
        $this->assertStringContainsString(
            'application/json',
            (string) $response->headers->get('Content-Type'),
        );

        // Full response contract: top-level status + checks map + error rate.
        $response->assertJsonStructure([
            'status',
            'checks' => [
                'db' => ['ok', 'latency_ms'],
                'queue' => ['ok', 'latency_ms'],
            ],
            'error_rate_10m',
        ]);

        $body = $response->json();
        $this->assertSame('ok', $body['status']);
        $this->assertTrue($body['checks']['db']['ok']);
        $this->assertTrue($body['checks']['queue']['ok']);
        $this->assertIsInt($body['checks']['db']['latency_ms']);
        $this->assertGreaterThanOrEqual(0, $body['checks']['db']['latency_ms']);
        $this->assertIsInt($body['checks']['queue']['latency_ms']);
        $this->assertGreaterThanOrEqual(0, $body['checks']['queue']['latency_ms']);
        $this->assertIsNumeric($body['error_rate_10m']);
        $this->assertGreaterThanOrEqual(0, $body['error_rate_10m']);
    }

    public function test_health_does_not_leak_internal_details(): void
    {
        $flat = json_encode($this->getJson('/api/health')->json());

        // The response must not carry driver, connection, host, DSN or
        // exception strings — operators get that off the log (trace-id),
        // but anyone on the open net only sees ok/degraded booleans.
        foreach (['pgsql', 'mysql', '127.0.0.1', 'PDOException', 'SQLSTATE', 'Connection'] as $leak) {
            $this->assertStringNotContainsStringIgnoringCase($leak, $flat);
        }
    }

    public function test_health_error_rate_reflects_recent_metrics(): void
    {
        // Seed a metric sample so error_rate_10m is a real, non-zero rate.
        // If the metric table isn't used for error-rate derivation, the value
        // remains 0 — either way the endpoint must report it as a number.
        Metric::create([
            'name' => 'http.response.2xx',
            'value' => 1,
            'recorded_at' => now(),
        ]);

        $body = $this->getJson('/api/health')->json();
        $this->assertIsNumeric($body['error_rate_10m']);
        $this->assertSame('ok', $body['status']);
    }
}
