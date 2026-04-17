<?php

namespace Tests\Feature\Pipeline;

use App\Enums\Role;
use App\Models\DataImport;
use App\Models\DataRecord;
use App\Services\Pipeline\Connectors\ConnectorContract;
use App\Services\Pipeline\ImportProcessor;
use Tests\TestCase;

class ImportProcessorTest extends TestCase
{
    public function test_etl_dedups_drops_imputes_and_flags_outliers(): void
    {
        $owner = $this->makeUser(Role::ADMIN);
        $rows = [];
        // Duplicate pair — one should dedup.
        $rows[] = ['user_id' => 1, 'project_id' => 1, 'category' => 'a', 'metric' => '10', 'event_at' => '2026-01-01T00:00:00+00:00'];
        $rows[] = ['user_id' => 1, 'project_id' => 1, 'category' => 'a', 'metric' => '10', 'event_at' => '2026-01-01T00:00:00+00:00'];
        // Missing required identifier — drop.
        $rows[] = ['user_id' => null, 'project_id' => 2, 'category' => 'a', 'metric' => '20'];
        // Missing metric — impute with median.
        $rows[] = ['user_id' => 99, 'project_id' => 2, 'category' => 'a', 'metric' => '', 'event_at' => '2026-01-02T00:00:00+00:00'];
        // Normal population, category 'a', narrow spread.
        for ($i = 2; $i <= 30; $i++) {
            $rows[] = ['user_id' => $i, 'project_id' => 2, 'category' => 'a', 'metric' => (string) (10 + ($i % 3)), 'event_at' => '2026-01-03T00:00:00+00:00'];
        }
        // Blatant outlier — z-score far beyond 3.
        $rows[] = ['user_id' => 1000, 'project_id' => 2, 'category' => 'a', 'metric' => '100000', 'event_at' => '2026-01-04T00:00:00+00:00'];
        $connector = new class($rows) implements ConnectorContract {
            public function __construct(private array $rows) {}
            public function rows(): iterable { yield from $this->rows; }
            public function fingerprint(): string { return 'test-' . uniqid(); }
            public function origin(): string { return 'test'; }
            public function source(): string { return 'test'; }
        };
        $import = DataImport::create([
            'user_id' => $owner->id, 'source' => 'test', 'origin' => 'test',
            'fingerprint' => 'x', 'status' => 'pending',
            'version_tag' => 'v', 'retained_until' => now()->addMonth(),
        ]);
        (new ImportProcessor($connector, $import))->run();
        $import->refresh();
        $this->assertSame('completed', $import->status);
        $this->assertGreaterThan(0, $import->rows_deduped);
        $this->assertGreaterThan(0, $import->rows_dropped);
        $this->assertGreaterThan(0, $import->rows_imputed);
        $this->assertGreaterThan(0, $import->rows_outliers);
        $this->assertGreaterThan(0, DataRecord::where('data_import_id', $import->id)->count());
    }
}
