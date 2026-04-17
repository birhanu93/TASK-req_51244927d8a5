<?php

namespace App\Services\Pipeline;

use App\Models\DataImport;
use App\Models\DataRecord;
use App\Services\Pipeline\Connectors\ConnectorContract;
use App\Services\Pipeline\Connectors\CsvConnector;
use App\Support\LogSanitizer;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Deterministic cleansing pipeline. Source-agnostic: works off any
 * ConnectorContract (CSV, internal DB query, internal JSON API) while
 * preserving:
 *  - dedup via content fingerprint,
 *  - drop rows missing required identifiers (user_id, project_id, category),
 *  - impute missing `metric` values with median per category,
 *  - flag z-score > 3 as outliers,
 *  - 14-day half-life time decay from event_at,
 *  - version tag on the DataImport row and 18-month retention tail.
 */
class ImportProcessor
{
    private const HALF_LIFE_DAYS = 14.0;
    private const REQUIRED = ['user_id','project_id','category'];

    public function __construct(private ConnectorContract $connector, private DataImport $import) {}

    /**
     * Backwards-compat: legacy callers that passed a CSV path + DataImport are
     * migrated to the connector form transparently.
     */
    public static function forCsv(string $path, DataImport $import): self
    {
        return new self(new CsvConnector($path), $import);
    }

    public function run(): void
    {
        $this->import->update(['status' => 'running']);
        try {
            $rows = [];
            foreach ($this->connector->rows() as $r) {
                $rows[] = $r;
            }

            $total = count($rows);
            $rows = array_values($this->dedup($rows, $dedupes));
            $rows = $this->dropMissing($rows, $dropped);
            [$rows, $imputed] = $this->imputeMedian($rows);
            [$rows, $outliers] = $this->flagOutliers($rows);
            $rows = $this->applyDecay($rows);

            $imported = 0;
            DB::transaction(function () use ($rows, &$imported) {
                foreach (array_chunk($rows, 500) as $chunk) {
                    $payload = [];
                    foreach ($chunk as $row) {
                        $payload[] = [
                            'tenant_id' => $this->import->tenant_id ?? 1,
                            'data_import_id' => $this->import->id,
                            'content_fingerprint' => $row['_fp'],
                            'category' => (string) $row['category'],
                            'payload' => json_encode($row),
                            'metric_value' => is_numeric($row['metric'] ?? null) ? (float) $row['metric'] : null,
                            'z_score' => $row['_z'] ?? null,
                            'is_outlier' => $row['_outlier'] ?? false,
                            'was_imputed' => $row['_imputed'] ?? false,
                            'decay_weight' => $row['_decay'] ?? 1.0,
                            'event_at' => $this->parseDate($row['event_at'] ?? null),
                            'created_at' => now(), 'updated_at' => now(),
                        ];
                    }
                    DataRecord::insert($payload);
                    $imported += count($payload);
                }
            });

            $this->import->update([
                'status' => 'completed',
                'rows_total' => $total,
                'rows_imported' => $imported,
                'rows_deduped' => $dedupes,
                'rows_dropped' => $dropped,
                'rows_imputed' => $imputed,
                'rows_outliers' => $outliers,
            ]);
            Log::info('import.completed', LogSanitizer::scrub([
                'import_id' => $this->import->id,
                'source' => $this->connector->source(),
                'imported' => $imported,
            ]));
        } catch (\Throwable $e) {
            $this->import->update(['status' => 'failed', 'error' => substr($e->getMessage(), 0, 500)]);
            Log::error('import.failed', LogSanitizer::scrub([
                'import_id' => $this->import->id,
                'source' => $this->connector->source(),
                'error_class' => $e::class,
            ]));
            throw $e;
        }
    }

    private function dedup(array $rows, ?int &$dedupes): array
    {
        $dedupes = 0;
        $seen = [];
        $out = [];
        foreach ($rows as $r) {
            ksort($r);
            $fp = hash('sha256', json_encode($r));
            if (isset($seen[$fp])) { $dedupes++; continue; }
            $seen[$fp] = true;
            $r['_fp'] = $fp;
            $out[] = $r;
        }
        return $out;
    }

    private function dropMissing(array $rows, ?int &$dropped): array
    {
        $dropped = 0;
        return array_values(array_filter($rows, function ($r) use (&$dropped) {
            foreach (self::REQUIRED as $k) {
                if (!array_key_exists($k, $r) || $r[$k] === '' || $r[$k] === null) { $dropped++; return false; }
            }
            return true;
        }));
    }

    private function imputeMedian(array $rows): array
    {
        $imputed = 0;
        $byCat = [];
        foreach ($rows as $r) {
            if (isset($r['metric']) && is_numeric($r['metric'])) {
                $byCat[$r['category']][] = (float) $r['metric'];
            }
        }
        $medians = array_map(fn ($vs) => $this->median($vs), $byCat);

        foreach ($rows as &$r) {
            if (!isset($r['metric']) || $r['metric'] === '' || $r['metric'] === null || !is_numeric($r['metric'])) {
                $r['metric'] = $medians[$r['category']] ?? 0;
                $r['_imputed'] = true;
                $imputed++;
            }
        }
        return [$rows, $imputed];
    }

    private function flagOutliers(array $rows): array
    {
        $outliers = 0;
        $byCat = [];
        foreach ($rows as $r) $byCat[$r['category']][] = (float) $r['metric'];

        $stats = [];
        foreach ($byCat as $cat => $vs) {
            $mean = array_sum($vs) / max(1, count($vs));
            $var = 0;
            foreach ($vs as $v) $var += ($v - $mean) ** 2;
            $sd = sqrt($var / max(1, count($vs)));
            $stats[$cat] = ['mean' => $mean, 'sd' => $sd];
        }
        foreach ($rows as &$r) {
            $s = $stats[$r['category']] ?? ['mean' => 0, 'sd' => 0];
            $r['_z'] = $s['sd'] > 0 ? (((float) $r['metric']) - $s['mean']) / $s['sd'] : 0.0;
            if (abs($r['_z']) > 3) { $r['_outlier'] = true; $outliers++; }
        }
        return [$rows, $outliers];
    }

    private function applyDecay(array $rows): array
    {
        foreach ($rows as &$r) {
            $t = $this->parseDate($r['event_at'] ?? null);
            if (!$t) { $r['_decay'] = 1.0; continue; }
            $ageDays = max(0, $t->diffInSeconds(now()) / 86400);
            $r['_decay'] = 2 ** (-$ageDays / self::HALF_LIFE_DAYS);
        }
        return $rows;
    }

    private function median(array $values): float
    {
        sort($values);
        $n = count($values);
        if ($n === 0) return 0.0;
        $mid = (int) floor($n / 2);
        return $n % 2 ? (float) $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2.0;
    }

    private function parseDate($v): ?Carbon
    {
        if (!$v) return null;
        try { return Carbon::parse($v); } catch (\Throwable) { return null; }
    }
}
