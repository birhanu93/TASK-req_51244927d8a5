<?php

namespace App\Livewire\Admin;

use App\Enums\IntentStatus;
use App\Models\AlertEvent;
use App\Models\Intent;
use App\Models\Project;
use App\Models\User;
use App\Services\Observability\FeatureToggle;
use App\Services\Observability\Metrics;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Dashboard extends Component
{
    public function mount()
    {
        $this->authorize('access-admin');
    }

    public function toggleDegraded()
    {
        $toggle = app(FeatureToggle::class);
        $toggle->set('recommender.degraded', !$toggle->get('recommender.degraded'), auth()->id());
    }

    public function toggleQueuePause()
    {
        $toggle = app(FeatureToggle::class);
        $toggle->set('chaos.queue_paused', !$toggle->get('chaos.queue_paused'), auth()->id());
    }

    public function injectLatency(int $ms = 500)
    {
        app(FeatureToggle::class)->set('chaos.inject_latency_ms', $ms, auth()->id());
    }

    public function clearChaos()
    {
        $t = app(FeatureToggle::class);
        $t->set('chaos.queue_paused', false, auth()->id());
        $t->set('chaos.inject_latency_ms', 0, auth()->id());
    }

    public function render()
    {
        $now = now();
        $weekStart = $now->copy()->startOfWeek();

        // Project volume trend, last 8 weeks
        $weekly = DB::table('projects')
            ->selectRaw("strftime('%Y-%W', created_at) as wk, COUNT(*) as c")
            ->where('created_at', '>=', $now->copy()->subWeeks(8))
            ->groupBy('wk')->orderBy('wk')->get();
        if (DB::getDriverName() !== 'sqlite') {
            $weekly = DB::table('projects')
                ->selectRaw("to_char(created_at, 'IYYY-IW') as wk, COUNT(*) as c")
                ->where('created_at', '>=', $now->copy()->subWeeks(8))
                ->groupBy('wk')->orderBy('wk')->get();
        }

        $totalIntents = Intent::count();
        $claimed = Intent::whereIn('status', [IntentStatus::ACCEPTED, IntentStatus::WAITLISTED])->count();
        $claimRate = $totalIntents ? round($claimed / $totalIntents, 3) : 0;

        $avgHandling = Intent::whereNotNull('handling_time_seconds')->avg('handling_time_seconds') ?? 0;

        $metrics = app(Metrics::class);
        $toggles = app(FeatureToggle::class)->all();
        $errorRate = round($metrics->errorRateLast(10) * 100, 2);

        return view('livewire.admin.dashboard', [
            'users' => User::count(),
            'projects' => Project::count(),
            'intents' => $totalIntents,
            'active_intents' => Intent::whereIn('status', IntentStatus::ACTIVE)->count(),
            'weeklyVolume' => $weekly,
            'claimRate' => $claimRate,
            'avgHandlingSec' => (int) $avgHandling,
            'errorRate' => $errorRate,
            'toggles' => $toggles,
            'alerts' => AlertEvent::orderByDesc('triggered_at')->limit(10)->get(),
            'metricsSummary' => $metrics->summary(60),
        ]);
    }
}
