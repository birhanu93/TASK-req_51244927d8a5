<?php

namespace App\Console\Commands;

use App\Models\AlertEvent;
use App\Services\Observability\Metrics;
use Illuminate\Console\Command;

class EvaluateAlerts extends Command
{
    protected $signature = 'obs:evaluate-alerts';
    protected $description = 'Evaluate alert rules against recent metrics and record events';

    public function handle(Metrics $metrics): int
    {
        $rate = $metrics->errorRateLast(10);
        if ($rate > 0.02) {
            AlertEvent::create([
                'rule' => 'error_rate_10m_gt_2pct',
                'severity' => 'critical',
                'message' => sprintf('Error rate %.2f%% over last 10 minutes exceeds 2%%', $rate * 100),
                'context' => ['rate' => $rate],
                'triggered_at' => now(),
            ]);
            $this->error('alert: error rate threshold breached');
            return self::FAILURE;
        }

        $this->info('alerts: all clear');
        return self::SUCCESS;
    }
}
