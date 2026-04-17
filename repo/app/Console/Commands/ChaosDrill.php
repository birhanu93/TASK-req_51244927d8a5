<?php

namespace App\Console\Commands;

use App\Services\Observability\FeatureToggle;
use Illuminate\Console\Command;

class ChaosDrill extends Command
{
    protected $signature = 'obs:chaos {action : pause-queue|latency|clear} {--ms=500} {--duration=60}';
    protected $description = 'Run a controlled chaos drill (queue pause or injected latency) for a fixed window';

    public function handle(FeatureToggle $toggle): int
    {
        $action = $this->argument('action');
        $duration = (int) $this->option('duration');

        match ($action) {
            'pause-queue' => $toggle->set('chaos.queue_paused', true),
            'latency'     => $toggle->set('chaos.inject_latency_ms', (int) $this->option('ms')),
            'clear'       => (function () use ($toggle) {
                $toggle->set('chaos.queue_paused', false);
                $toggle->set('chaos.inject_latency_ms', 0);
            })(),
            default => $this->error('Unknown action'),
        };

        if ($action !== 'clear' && $duration > 0) {
            $this->info("Drill running for {$duration}s. Ctrl+C to interrupt.");
            sleep($duration);
            $toggle->set('chaos.queue_paused', false);
            $toggle->set('chaos.inject_latency_ms', 0);
            $this->info('Drill cleared.');
        }
        return self::SUCCESS;
    }
}
