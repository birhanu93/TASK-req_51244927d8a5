<div class="space-y-4">
  <h1 class="text-2xl font-semibold">Favorites</h1>
  <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
    @forelse($projects as $p)
      <div class="bg-white border border-slate-200 rounded p-4">
        <span class="text-xs uppercase text-slate-500">{{ $p->category }}</span>
        <h3 class="font-semibold mt-1"><a class="hover:underline" href="{{ route('projects.show', $p->id) }}">{{ $p->title }}</a></h3>
        <p class="text-sm text-slate-600 mt-1 line-clamp-3">{{ \Illuminate\Support\Str::limit($p->description, 140) }}</p>
        <button wire:click="remove({{ $p->id }})" class="mt-2 text-sm text-rose-700 hover:underline">Remove</button>
      </div>
    @empty
      <div class="text-sm text-slate-500">No favorites yet.</div>
    @endforelse
  </div>
</div>
