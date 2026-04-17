<?php

namespace Tests\Feature\Observability;

use App\Enums\Role;
use App\Jobs\ImportDataJob;
use App\Models\AuditLog;
use App\Models\ConfigChange;
use App\Models\DataImport;
use App\Services\Observability\FeatureToggle;
use App\Services\Pipeline\Connectors\ConnectorContract;
use Tests\TestCase;

class JobTracePropagationTest extends TestCase
{
    public function test_job_captures_dispatch_trace_and_binds_on_handle(): void
    {
        // Simulate an HTTP request that already bound a trace id.
        app()->instance('trace.id', 'trace-dispatch-123');

        $owner = $this->makeUser(Role::ADMIN);
        $import = DataImport::create([
            'user_id' => $owner->id, 'source' => 'test', 'origin' => 'test',
            'fingerprint' => 'fp-' . uniqid(), 'status' => 'pending',
            'version_tag' => 'v', 'retained_until' => now()->addMonth(),
        ]);

        $job = new ImportDataJob($import->id, ['type' => 'csv', 'path' => 'nope']);
        $this->assertSame('trace-dispatch-123', $job->traceId, 'job captures current trace at dispatch');

        // Forget the request-scope binding; the job must re-bind it.
        app()->forgetInstance('trace.id');

        // Re-bind via handle; the connector will fail but AuditLog::record
        // calls in the catch path use the re-bound trace id.
        try {
            $job->handle(app(FeatureToggle::class));
        } catch (\Throwable) {
            // Expected — fake path doesn't exist.
        }

        $this->assertTrue(app()->bound('trace.id'));
        $this->assertSame('trace-dispatch-123', app('trace.id'));
    }

    public function test_audit_records_written_inside_job_carry_same_trace(): void
    {
        app()->instance('trace.id', 'trace-audit-456');

        $owner = $this->makeUser(Role::ADMIN);
        $import = DataImport::create([
            'user_id' => $owner->id, 'source' => 'test', 'origin' => 'test',
            'fingerprint' => 'fp-audit-' . uniqid(), 'status' => 'pending',
            'version_tag' => 'v', 'retained_until' => now()->addMonth(),
        ]);

        // A connector that yields a couple of good rows so the pipeline
        // completes and AuditLog::record can fire from inside the import path.
        $rows = [
            ['user_id' => 1, 'project_id' => 1, 'category' => 'a', 'metric' => '10', 'event_at' => '2026-01-01T00:00:00+00:00'],
        ];
        $connector = new class($rows) implements ConnectorContract {
            public function __construct(private array $rows) {}
            public function rows(): iterable { yield from $this->rows; }
            public function fingerprint(): string { return 'fp-' . uniqid(); }
            public function origin(): string { return 'test'; }
            public function source(): string { return 'test'; }
        };

        // Force queue to NOT be paused
        app(FeatureToggle::class)->set('chaos.queue_paused', false);

        // Record a baseline to compare against; then trigger one from the
        // job-bound trace context directly.
        app()->forgetInstance('trace.id');
        app()->instance('trace.id', 'trace-audit-456');
        AuditLog::record('test.during_request', null, ['src' => 'request']);

        // Simulate job re-binding by calling bindTrace via a job instance,
        // then record — records during the job should share the same trace.
        $job = new ImportDataJob($import->id, ['type' => 'csv', 'path' => 'nope']);
        $reflect = new \ReflectionClass($job);
        $m = $reflect->getMethod('bindTrace');
        $m->setAccessible(true);
        app()->forgetInstance('trace.id'); // simulate fresh worker
        $m->invoke($job);
        AuditLog::record('test.during_job', null, ['src' => 'job']);

        $during = AuditLog::where('action', 'test.during_request')->first();
        $inJob = AuditLog::where('action', 'test.during_job')->first();
        $this->assertNotNull($during);
        $this->assertNotNull($inJob);
        $this->assertSame('trace-audit-456', $during->trace_id);
        $this->assertSame('trace-audit-456', $inJob->trace_id, 'job-context audit carries dispatching trace');
    }

    public function test_job_generates_trace_when_dispatched_without_one(): void
    {
        app()->forgetInstance('trace.id');
        $owner = $this->makeUser(Role::ADMIN);
        $import = DataImport::create([
            'user_id' => $owner->id, 'source' => 'test', 'origin' => 'test',
            'fingerprint' => 'fp-none-' . uniqid(), 'status' => 'pending',
            'version_tag' => 'v', 'retained_until' => now()->addMonth(),
        ]);
        $job = new ImportDataJob($import->id, ['type' => 'csv', 'path' => 'nope']);
        $this->assertNotEmpty($job->traceId, 'job synthesises trace id when request did not have one');
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/i', $job->traceId);
    }

    public function test_config_change_inside_job_carries_job_trace(): void
    {
        app()->forgetInstance('trace.id');
        app()->instance('trace.id', 'trace-cfg-789');

        $job = new ImportDataJob(1, ['type' => 'csv', 'path' => 'nope']);
        $reflect = new \ReflectionClass($job);
        $m = $reflect->getMethod('bindTrace');
        $m->setAccessible(true);
        app()->forgetInstance('trace.id');
        $m->invoke($job);

        $user = $this->makeUser(\App\Enums\Role::ADMIN);
        app(FeatureToggle::class)->set('recommender.degraded', true, $user->id);

        $row = ConfigChange::orderByDesc('id')->first();
        $this->assertNotNull($row);
        $this->assertSame('trace-cfg-789', $row->trace_id);
    }
}
