<?php

namespace App\Jobs\Concerns;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Captures the trace ID at dispatch time and re-binds it into the container
 * when the job starts handling. This means any AuditLog, ConfigChange, or
 * Log::info call emitted from inside the job picks up the same trace_id as
 * the HTTP request that enqueued it — closing the gap where queue work used
 * to emit records with a null trace_id and no correlation back to the
 * originating request.
 *
 * Usage: use this trait from a job, and call `captureTrace()` once at the
 * start of handle(). Dispatch time capture happens automatically when the
 * job instance is created inside a request scope.
 */
trait PropagatesTraceId
{
    public ?string $traceId = null;

    /**
     * Called from job constructors. Captures the current request's trace ID
     * so the job serialises with it.
     */
    protected function captureDispatchTrace(): void
    {
        if ($this->traceId !== null) return;
        if (app()->bound('trace.id')) {
            $this->traceId = (string) app('trace.id');
            return;
        }
        $this->traceId = (string) Str::uuid();
    }

    /**
     * Called at the top of handle(). Re-binds the trace into the container
     * and log context for the duration of the job.
     */
    protected function bindTrace(): void
    {
        $traceId = $this->traceId ?: (string) Str::uuid();
        $this->traceId = $traceId;
        app()->instance('trace.id', $traceId);
        Log::shareContext(['trace_id' => $traceId, 'job' => static::class]);
    }
}
