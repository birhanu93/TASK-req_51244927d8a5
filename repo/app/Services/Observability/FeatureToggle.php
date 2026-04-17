<?php

namespace App\Services\Observability;

use App\Models\ConfigChange;
use Illuminate\Support\Facades\Cache;

class FeatureToggle
{
    private const KEYS = [
        'recommender.degraded' => false,      // one-click degradation to popularity fallback
        'chaos.queue_paused'   => false,      // chaos drill: pause queue
        'chaos.inject_latency_ms' => 0,       // chaos drill: artificial latency
    ];

    public function get(string $key): mixed
    {
        return Cache::rememberForever('toggle:' . $key, fn () => self::KEYS[$key] ?? null);
    }

    public function set(string $key, mixed $value, ?int $userId = null): void
    {
        $old = $this->get($key);
        Cache::forever('toggle:' . $key, $value);
        ConfigChange::create([
            'user_id' => $userId,
            'config_key' => $key,
            'old_value' => is_scalar($old) ? (string) $old : json_encode($old),
            'new_value' => is_scalar($value) ? (string) $value : json_encode($value),
            'trace_id' => app()->bound('trace.id') ? app('trace.id') : null,
        ]);
    }

    public function all(): array
    {
        $out = [];
        foreach (self::KEYS as $k => $_) $out[$k] = $this->get($k);
        return $out;
    }
}
