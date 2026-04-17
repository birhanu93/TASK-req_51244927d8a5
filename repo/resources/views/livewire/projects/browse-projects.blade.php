<div class="space-y-5">
  <header class="flex flex-wrap items-end justify-between gap-3">
    <div>
      <h1 class="text-2xl font-semibold">Projects</h1>
      <p class="text-sm text-slate-500">Browse opportunities and submit your interest.</p>
    </div>
    @can('create', \App\Models\Project::class)
      <a href="{{ route('projects.new') }}" class="bg-emerald-600 hover:bg-emerald-700 text-white rounded px-4 py-2 text-sm">New project</a>
    @endcan
  </header>

  <div class="bg-white border border-slate-200 rounded p-4 grid grid-cols-1 md:grid-cols-4 gap-3">
    <input type="text" wire:model.live.debounce.300ms="q" placeholder="Search…" class="border border-slate-300 rounded px-3 py-2">
    <select wire:model.live="category" class="border border-slate-300 rounded px-3 py-2">
      <option value="">All categories</option>
      @foreach($categories as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
    </select>
    <select wire:model.live="status" class="border border-slate-300 rounded px-3 py-2">
      <option value="open">Open</option>
      <option value="closed">Closed</option>
      <option value="">Any</option>
    </select>
    <label class="flex items-center gap-2 text-sm text-slate-700">
      <input type="checkbox" wire:model.live="recommended"> Recommended for me
    </label>
  </div>

  <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
    @forelse($projects as $p)
      <div class="bg-white border border-slate-200 rounded p-4 flex flex-col">
        <div class="flex items-start justify-between">
          <div>
            <span class="inline-block text-xs uppercase tracking-wide text-slate-500">{{ $p->category }}</span>
            <h3 class="font-semibold text-slate-800 mt-1">
              <a href="{{ route('projects.show', $p->id) }}" class="hover:underline">{{ $p->title }}</a>
            </h3>
          </div>
          <button wire:click="toggleFavorite({{ $p->id }})" class="{{ in_array($p->id, $favIds) ? 'text-amber-500' : 'text-slate-300' }}" title="Favorite">★</button>
        </div>
        <p class="text-sm text-slate-600 mt-2 line-clamp-3">{{ \Illuminate\Support\Str::limit($p->description, 140) }}</p>
        @if($recommended && isset($explanations[$p->id]))
          <div class="mt-3 p-2 rounded bg-slate-50 text-xs text-slate-600 border border-slate-200">
            <div class="font-medium mb-1">Why this?</div>
            @foreach($explanations[$p->id]['reasons'] as $k => $v)
              <div class="flex justify-between"><span>{{ $k }}</span><span class="font-mono">{{ number_format($v, 2) }}</span></div>
            @endforeach
          </div>
        @endif
        <div class="mt-3 flex items-center justify-between">
          <span class="text-xs text-slate-500">popularity {{ $p->popularity_score }}</span>
          <div class="flex items-center gap-3 text-sm">
            <button wire:click="toggleFollow({{ $p->id }})" class="{{ in_array($p->id, $followIds) ? 'text-emerald-700' : 'text-slate-500' }} hover:underline">
              {{ in_array($p->id, $followIds) ? 'Following' : 'Follow' }}
            </button>
            <a class="text-emerald-700 hover:underline" href="{{ route('projects.show', $p->id) }}">View →</a>
          </div>
        </div>
      </div>
    @empty
      <div class="text-slate-500 text-sm">No projects match.</div>
    @endforelse
  </div>

  @if($paginator)
    <div>{{ $paginator->links() }}</div>
  @endif
</div>
