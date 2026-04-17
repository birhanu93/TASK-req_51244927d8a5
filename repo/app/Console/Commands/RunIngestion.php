<?php

namespace App\Console\Commands;

use App\Jobs\ImportDataJob;
use App\Models\DataImport;
use App\Services\Pipeline\Connectors\ApiConnector;
use App\Services\Pipeline\Connectors\DatabaseConnector;
use Illuminate\Console\Command;

/**
 * Kick off an ingestion run against an approved DB connection or internal API
 * endpoint. CSV uploads continue to flow through the admin UI.
 *
 *   ingest:run --source=database --connection=legacy --query="select ..." --label="mondial.v1"
 *   ingest:run --source=api --endpoint=https://internal.example.com/export --rows-path=data
 */
class RunIngestion extends Command
{
    protected $signature = 'ingest:run
        {--source=database : database|api}
        {--connection= : DB connection name (source=database)}
        {--query= : SQL SELECT statement (source=database)}
        {--label= : human-readable origin label}
        {--endpoint= : API endpoint URL (source=api)}
        {--rows-path=data : JSON path to row array (source=api)}
        {--tenant=1 : tenant to attribute the import to}';

    protected $description = 'Run an internal-DB or internal-API ingestion through the ETL pipeline';

    public function handle(): int
    {
        $source = $this->option('source');
        $tenantId = (int) $this->option('tenant');

        if ($source === 'database') {
            $connector = new DatabaseConnector(
                connection: (string) $this->option('connection'),
                query: (string) $this->option('query'),
                bindings: [],
                label: $this->option('label'),
            );
            $spec = ['type' => 'database', 'connection' => $this->option('connection'),
                     'query' => $this->option('query'), 'label' => $this->option('label')];
        } elseif ($source === 'api') {
            $connector = new ApiConnector(
                endpoint: (string) $this->option('endpoint'),
                rowsPath: (string) $this->option('rows-path'),
            );
            $spec = ['type' => 'api', 'endpoint' => $this->option('endpoint'),
                     'rowsPath' => $this->option('rows-path')];
        } else {
            $this->error("Unknown source: {$source} (expected database|api)");
            return self::FAILURE;
        }

        $fingerprint = $connector->fingerprint();
        $existing = DataImport::withoutTenantScope()->where('fingerprint', $fingerprint)->first();
        if ($existing) {
            $this->line("Already ingested ({$existing->version_tag}) — skipping.");
            return self::SUCCESS;
        }

        $import = DataImport::create([
            'tenant_id' => $tenantId,
            'user_id' => 1, // system user; CLI ingestion runs under the admin seed account.
            'source' => $connector->source(),
            'origin' => $connector->origin(),
            'fingerprint' => $fingerprint,
            'status' => 'pending',
            'version_tag' => 'v-' . now()->format('YmdHis'),
            'retained_until' => now()->addMonths(18),
        ]);

        ImportDataJob::dispatch($import->id, $spec);
        $this->info("Queued ingestion #{$import->id} ({$import->version_tag}).");
        return self::SUCCESS;
    }
}
