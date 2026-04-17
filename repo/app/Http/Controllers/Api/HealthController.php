<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Observability\Metrics;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Public, unauthenticated liveness endpoint.
 *
 * The response is deliberately minimal: per-subsystem ok/degraded booleans
 * and a coarse error-rate number, nothing else. Full exception messages used
 * to leak driver names, table names, and host strings — we now route those
 * into the server log (trace-id correlated) and return only a generic status
 * to the caller. Operators debug via logs; anyone else sees "db: ok" or
 * "db: degraded" and cannot use this endpoint to probe internals.
 */
class HealthController extends Controller
{
    public function __invoke(Metrics $metrics)
    {
        $report = ['status' => 'ok', 'checks' => []];
        $ok = true;

        $ok = $this->check(
            'db',
            fn () => DB::select('select 1 as v'),
            $report,
        ) && $ok;

        $ok = $this->check(
            'queue',
            fn () => DB::table('jobs')->limit(1)->get(),
            $report,
        ) && $ok;

        $report['error_rate_10m'] = round($metrics->errorRateLast(10), 4);
        $report['status'] = $ok ? 'ok' : 'degraded';

        return response()->json($report, $ok ? 200 : 503);
    }

    /**
     * Runs a probe and records {ok, latency_ms} on success or {ok:false} on
     * failure. Full exception detail is written to the error log (with trace
     * id, if one is bound) and never placed on the wire.
     */
    private function check(string $name, callable $probe, array &$report): bool
    {
        $t0 = microtime(true);
        try {
            $probe();
            $report['checks'][$name] = [
                'ok' => true,
                'latency_ms' => (int) ((microtime(true) - $t0) * 1000),
            ];
            return true;
        } catch (\Throwable $e) {
            $traceId = app()->bound('trace.id') ? app('trace.id') : null;
            Log::error("health.check.{$name} failed", [
                'trace_id' => $traceId,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);
            $report['checks'][$name] = ['ok' => false];
            return false;
        }
    }
}
