<?php

namespace App\Jobs;

use App\Jobs\Concerns\PropagatesTraceId;
use App\Models\DataImport;
use App\Services\Observability\FeatureToggle;
use App\Services\Pipeline\Connectors\ApiConnector;
use App\Services\Pipeline\Connectors\ConnectorContract;
use App\Services\Pipeline\Connectors\CsvConnector;
use App\Services\Pipeline\Connectors\DatabaseConnector;
use App\Services\Pipeline\ImportProcessor;
use App\Support\LogSanitizer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Queued ingestion. Accepts either a legacy CSV path or a connector spec:
 *   ['type' => 'csv',      'path' => ...]
 *   ['type' => 'database', 'connection' => ..., 'query' => ..., 'bindings' => [...], 'label' => ...]
 *   ['type' => 'api',      'endpoint' => ..., 'query' => [...], 'headers' => [...], 'rowsPath' => ..., 'nextCursorPath' => ...]
 *
 * Trace propagation: captures the X-Trace-Id of the dispatching HTTP request
 * and re-binds it during handle(), so all AuditLog / ConfigChange / log
 * records emitted from the pipeline share a single correlation id with the
 * originating request.
 */
class ImportDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, PropagatesTraceId;

    public function __construct(public int $importId, public string|array $spec)
    {
        $this->captureDispatchTrace();
    }

    public function handle(FeatureToggle $toggle): void
    {
        $this->bindTrace();

        if ($toggle->get('chaos.queue_paused')) {
            $this->release(30);
            return;
        }
        $latency = (int) $toggle->get('chaos.inject_latency_ms');
        if ($latency > 0) usleep($latency * 1000);

        $import = DataImport::withoutTenantScope()->findOrFail($this->importId);
        Log::info('job.import.start', LogSanitizer::scrub([
            'import_id' => $import->id,
            'source' => $import->source,
            'trace_id' => $this->traceId,
        ]));
        (new ImportProcessor($this->buildConnector(), $import))->run();
    }

    private function buildConnector(): ConnectorContract
    {
        // Legacy path-style
        if (is_string($this->spec)) {
            return new CsvConnector($this->spec);
        }
        return match ($this->spec['type'] ?? 'csv') {
            'csv' => new CsvConnector($this->spec['path']),
            'database' => new DatabaseConnector(
                connection: $this->spec['connection'],
                query: $this->spec['query'],
                bindings: $this->spec['bindings'] ?? [],
                label: $this->spec['label'] ?? null,
            ),
            'api' => new ApiConnector(
                endpoint: $this->spec['endpoint'],
                query: $this->spec['query'] ?? [],
                headers: $this->spec['headers'] ?? [],
                rowsPath: $this->spec['rowsPath'] ?? 'data',
                nextCursorPath: $this->spec['nextCursorPath'] ?? null,
            ),
            default => throw new \InvalidArgumentException('Unknown connector type: '.($this->spec['type'] ?? 'null')),
        };
    }
}
