<div class="space-y-6">
  <header>
    <h1 class="text-2xl font-semibold">Admin dashboard</h1>
    <p class="text-sm text-slate-500">KPIs, alerts, and operational toggles.</p>
  </header>

  <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
    @php $cards = [
      ['Users', $users], ['Projects', $projects], ['Intents', $intents],
      ['Active intents', $active_intents], ['Claim rate', number_format($claimRate*100, 1).'%'],
    ]; @endphp
    @foreach($cards as [$label, $value])
      <div class="bg-white border border-slate-200 rounded p-4">
        <div class="text-xs uppercase tracking-wide text-slate-500">{{ $label }}</div>
        <div class="text-2xl font-semibold mt-1">{{ $value }}</div>
      </div>
    @endforeach
  </div>

  <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
    <div class="md:col-span-2 bg-white border border-slate-200 rounded p-4">
      <h2 class="font-semibold mb-2">Weekly project volume (last 8 weeks)</h2>
      @php
        $max = $weeklyVolume->max('c') ?: 1;
      @endphp
      <div class="flex items-end gap-2 h-40">
        @forelse($weeklyVolume as $w)
          <div class="flex-1 flex flex-col items-center">
            <div class="w-full bg-emerald-200 rounded-t" style="height: {{ max(4, (int)($w->c / $max * 140)) }}px" title="{{ $w->c }}"></div>
            <div class="text-[10px] text-slate-500 mt-1">{{ $w->wk }}</div>
          </div>
        @empty
          <div class="text-sm text-slate-500">No project data yet.</div>
        @endforelse
      </div>
    </div>
    <div class="bg-white border border-slate-200 rounded p-4">
      <h2 class="font-semibold mb-2">Handling</h2>
      <div class="text-4xl font-semibold">{{ gmdate('H:i:s', $avgHandlingSec) }}</div>
      <div class="text-xs text-slate-500">avg handling time (closed intents)</div>
      <div class="mt-3 text-sm">Error rate (10 min): <span class="font-mono {{ $errorRate > 2 ? 'text-rose-700' : 'text-emerald-700' }}">{{ $errorRate }}%</span></div>
    </div>
  </div>

  <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
    <div class="bg-white border border-slate-200 rounded p-4">
      <h2 class="font-semibold mb-2">Reports</h2>
      <div class="flex flex-wrap gap-2 text-sm">
        <a href="{{ route('admin.reports.intents', ['format' => 'csv']) }}" class="px-3 py-1.5 rounded border border-slate-300 hover:bg-slate-50">Intents CSV</a>
        <a href="{{ route('admin.reports.intents', ['format' => 'xlsx']) }}" class="px-3 py-1.5 rounded border border-slate-300 hover:bg-slate-50">Intents XLSX</a>
        <a href="{{ route('admin.reports.projects', ['format' => 'csv']) }}" class="px-3 py-1.5 rounded border border-slate-300 hover:bg-slate-50">Projects CSV</a>
        <a href="{{ route('admin.reports.projects', ['format' => 'xlsx']) }}" class="px-3 py-1.5 rounded border border-slate-300 hover:bg-slate-50">Projects XLSX</a>
      </div>
      <h3 class="font-semibold mt-4 mb-1">Feature toggles</h3>
      <div class="text-sm space-y-2">
        <div class="flex justify-between items-center">
          <div>Recommender degraded → <span class="font-mono">{{ $toggles['recommender.degraded'] ? 'popularity fallback' : 'full' }}</span></div>
          <button wire:click="toggleDegraded" class="px-2 py-1 rounded border border-slate-300 hover:bg-slate-50 text-xs">Toggle</button>
        </div>
        <div class="flex justify-between items-center">
          <div>Queue paused → <span class="font-mono">{{ $toggles['chaos.queue_paused'] ? 'yes' : 'no' }}</span></div>
          <button wire:click="toggleQueuePause" class="px-2 py-1 rounded border border-slate-300 hover:bg-slate-50 text-xs">Toggle</button>
        </div>
        <div class="flex justify-between items-center">
          <div>Inject latency (ms) → <span class="font-mono">{{ $toggles['chaos.inject_latency_ms'] }}</span></div>
          <div class="flex gap-1">
            <button wire:click="injectLatency(500)" class="px-2 py-1 rounded border border-slate-300 text-xs">500ms</button>
            <button wire:click="clearChaos" class="px-2 py-1 rounded border border-slate-300 text-xs">Clear</button>
          </div>
        </div>
      </div>
    </div>

    <div class="bg-white border border-slate-200 rounded p-4">
      <h2 class="font-semibold mb-2">Recent alerts</h2>
      <div class="divide-y divide-slate-100">
        @forelse($alerts as $a)
          <div class="py-2 text-sm">
            <div class="flex justify-between"><span class="font-medium">{{ $a->rule }}</span>
              <span class="text-xs uppercase {{ $a->severity === 'critical' ? 'text-rose-700' : 'text-amber-700' }}">{{ $a->severity }}</span></div>
            <div class="text-slate-500 text-xs">{{ $a->triggered_at?->diffForHumans() }} — {{ $a->message }}</div>
          </div>
        @empty
          <div class="text-sm text-slate-500 py-2">No alerts.</div>
        @endforelse
      </div>
    </div>
  </div>

  <div class="bg-white border border-slate-200 rounded p-4">
    <h2 class="font-semibold mb-2">Metrics (last 60 min)</h2>
    <table class="w-full text-sm">
      <thead class="text-left text-slate-500"><tr><th>Name</th><th>Count</th><th>Avg</th><th>p95</th><th>Max</th></tr></thead>
      <tbody class="divide-y divide-slate-100">
        @foreach($metricsSummary as $name => $m)
          <tr><td class="font-mono">{{ $name }}</td><td>{{ $m['count'] }}</td>
            <td>{{ number_format($m['avg'], 2) }}</td><td>{{ number_format($m['p95'], 2) }}</td><td>{{ number_format($m['max'], 2) }}</td></tr>
        @endforeach
      </tbody>
    </table>
    <div class="mt-3 text-sm"><a href="{{ route('admin.imports') }}" class="text-emerald-700 hover:underline">Manage data imports →</a></div>
  </div>
</div>
