<?php

namespace Tests\Feature\Observability;

use App\Models\AlertEvent;
use App\Models\Metric;
use Tests\TestCase;

class AlertEvaluationTest extends TestCase
{
    public function test_alert_fires_when_error_rate_exceeds_threshold(): void
    {
        // 50 requests, 5 errors → 10% > 2%, should emit an alert event.
        for ($i = 0; $i < 50; $i++) {
            Metric::create(['name' => 'http.request.duration_ms', 'value' => 100, 'recorded_at' => now()->subMinutes(2)]);
        }
        for ($i = 0; $i < 5; $i++) {
            Metric::create(['name' => 'http.request.error', 'value' => 1, 'recorded_at' => now()->subMinutes(1)]);
        }
        $this->artisan('obs:evaluate-alerts'); // do not assert exit code — alert emission returns FAILURE.
        $this->assertGreaterThan(0, AlertEvent::where('rule', 'error_rate_10m_gt_2pct')->count());
    }

    public function test_alert_silent_when_healthy(): void
    {
        for ($i = 0; $i < 50; $i++) {
            Metric::create(['name' => 'http.request.duration_ms', 'value' => 100, 'recorded_at' => now()->subMinutes(2)]);
        }
        $this->artisan('obs:evaluate-alerts')->assertSuccessful();
        $this->assertSame(0, AlertEvent::count());
    }

    public function test_log_sanitizer_redacts_sensitive_keys(): void
    {
        $scrubbed = \App\Support\LogSanitizer::scrub([
            'password' => 'hunter2',
            'token' => 'abc',
            'email' => 'x@y.com',
            'nested' => ['totp' => '123456', 'ok' => 'v'],
        ]);
        $this->assertSame('[REDACTED]', $scrubbed['password']);
        $this->assertSame('[REDACTED]', $scrubbed['token']);
        $this->assertSame('[REDACTED]', $scrubbed['nested']['totp']);
        $this->assertSame('v', $scrubbed['nested']['ok']);
    }
}
