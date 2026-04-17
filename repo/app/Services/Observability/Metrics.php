<?php

namespace App\Services\Observability;

use App\Models\Metric;

class Metrics
{
    public function record(string $name, float $value, array $tags = []): void
    {
        try {
            Metric::create([
                'name' => $name,
                'tags' => $tags ? json_encode($tags) : null,
                'value' => $value,
                'recorded_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // metrics must not break request path
        }
    }

    public function recordRequest(string $method, string $path, int $status, int $durationMs): void
    {
        $this->record('http.request.duration_ms', $durationMs, [
            'method' => $method,
            'route' => $path,
            'status' => $status,
        ]);
        if ($status >= 500) {
            $this->record('http.request.error', 1, ['route' => $path, 'status' => $status]);
        }
    }

    public function errorRateLast(int $minutes = 10): float
    {
        $since = now()->subMinutes($minutes);
        $total = Metric::where('name', 'http.request.duration_ms')->where('recorded_at', '>=', $since)->count();
        if ($total === 0) return 0.0;
        $errors = Metric::where('name', 'http.request.error')->where('recorded_at', '>=', $since)->count();
        return $errors / $total;
    }

    public function summary(int $minutes = 60): array
    {
        $since = now()->subMinutes($minutes);
        $rows = Metric::where('recorded_at', '>=', $since)->get();
        $result = [];
        foreach ($rows->groupBy('name') as $name => $group) {
            $values = $group->pluck('value')->all();
            sort($values);
            $count = count($values);
            $result[$name] = [
                'count' => $count,
                'avg' => $count ? array_sum($values) / $count : 0,
                'p95' => $count ? $values[(int) floor(0.95 * ($count - 1))] : 0,
                'max' => $count ? max($values) : 0,
            ];
        }
        return $result;
    }
}
