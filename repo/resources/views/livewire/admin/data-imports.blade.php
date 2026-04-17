<div class="space-y-5">
  <header>
    <h1 class="text-2xl font-semibold">Data imports</h1>
    <p class="text-sm text-slate-500">CSV upload → dedup via content fingerprint, median imputation, z-score &gt; 3 flagged, 14-day decay weighting. 18-month retention.</p>
  </header>

  <div class="bg-white border border-slate-200 rounded p-4 space-y-3">
    <form wire:submit="submit" class="space-y-2">
      <input type="file" wire:model="csv" accept=".csv,.txt" class="text-sm">
      @error('csv')<div class="text-rose-600 text-sm">{{ $message }}</div>@enderror
      <div class="text-xs text-slate-500">Expected columns: <span class="font-mono">category,user_id,project_id,metric,event_at</span> (event_at ISO-8601, metric numeric).</div>
      <button class="bg-emerald-600 hover:bg-emerald-700 text-white rounded px-4 py-2 text-sm">Queue import</button>
    </form>
  </div>

  <div class="bg-white border border-slate-200 rounded divide-y">
    @forelse($imports as $im)
      <div class="p-4 text-sm flex flex-wrap justify-between gap-3">
        <div>
          <div class="font-medium">{{ $im->origin }} <span class="text-xs text-slate-400">{{ $im->version_tag }}</span></div>
          <div class="text-xs text-slate-500">fingerprint {{ substr($im->fingerprint, 0, 12) }}… · status {{ $im->status }} · retain until {{ $im->retained_until->toDateString() }}</div>
          @if($im->error)<div class="text-rose-700 text-xs">error: {{ $im->error }}</div>@endif
        </div>
        <div class="text-xs text-slate-600">
          rows {{ $im->rows_total }} · imported {{ $im->rows_imported }} · deduped {{ $im->rows_deduped }} · dropped {{ $im->rows_dropped }} · imputed {{ $im->rows_imputed }} · outliers {{ $im->rows_outliers }}
        </div>
      </div>
    @empty
      <div class="p-4 text-sm text-slate-500">No imports yet.</div>
    @endforelse
  </div>
</div>
