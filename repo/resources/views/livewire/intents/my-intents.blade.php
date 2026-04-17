<div class="space-y-5">
  <header class="flex items-end justify-between">
    <div>
      <h1 class="text-2xl font-semibold">My intents</h1>
      <p class="text-sm text-slate-500">{{ $activeCount }} / 20 active intents used.</p>
    </div>
    <div class="flex gap-2 text-sm">
      @foreach(['active'=>'Active','terminal'=>'Closed/Withdrawn','all'=>'All'] as $k => $label)
        <button wire:click="$set('filter','{{ $k }}')"
          class="px-3 py-1.5 rounded border {{ $filter===$k ? 'bg-slate-900 text-white border-slate-900' : 'border-slate-300 text-slate-700 hover:bg-slate-50' }}">{{ $label }}</button>
      @endforeach
    </div>
  </header>
  <div class="bg-white border border-slate-200 rounded divide-y">
    @forelse($intents as $i)
      <div class="p-4 flex items-center justify-between">
        <div>
          <div class="font-medium">
            <a class="hover:underline" href="{{ route('intents.thread', $i->id) }}">{{ $i->project->title }}</a>
          </div>
          <div class="text-xs text-slate-500">{{ $i->project->category }} · submitted {{ $i->submitted_at?->diffForHumans() }}</div>
        </div>
        <div class="flex items-center gap-3">
          <span class="text-xs px-2 py-1 rounded {{ \App\Enums\IntentStatus::badgeClass($i->status) }}">{{ \App\Enums\IntentStatus::label($i->status) }}</span>
          @if($i->isActive())
            <button wire:click="withdraw({{ $i->id }})" wire:confirm="Withdraw this intent? A 30-day cooldown applies."
              class="text-sm text-rose-700 hover:underline">Withdraw</button>
          @endif
        </div>
      </div>
    @empty
      <div class="p-4 text-sm text-slate-500">No intents yet.</div>
    @endforelse
  </div>
</div>
