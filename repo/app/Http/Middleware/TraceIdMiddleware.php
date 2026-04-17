<?php

namespace App\Http\Middleware;

use App\Support\LogSanitizer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TraceIdMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $traceId = $request->header('X-Trace-Id') ?: (string) Str::uuid();
        app()->instance('trace.id', $traceId);
        Log::shareContext(['trace_id' => $traceId]);

        $start = microtime(true);
        $response = $next($request);
        $durationMs = (int) ((microtime(true) - $start) * 1000);

        $response->headers->set('X-Trace-Id', $traceId);

        app(\App\Services\Observability\Metrics::class)->recordRequest(
            $request->method(),
            $request->path(),
            $response->getStatusCode(),
            $durationMs
        );

        Log::info('request', LogSanitizer::scrub([
            'method' => $request->method(),
            'path' => $request->path(),
            'status' => $response->getStatusCode(),
            'duration_ms' => $durationMs,
            'ip' => $request->ip(),
            'user_id' => optional($request->user())->id,
        ]));

        return $response;
    }
}
