<div class="space-y-5">
  <header>
    <h1 class="text-2xl font-semibold">Intent queue</h1>
    <p class="text-sm text-slate-500">Triage member intents, record outcomes, and watch handling time.</p>
  </header>

  <div class="bg-white border border-slate-200 rounded p-3 flex flex-wrap gap-3">
    <select wire:model.live="status" class="border border-slate-300 rounded px-3 py-2 text-sm">
      @foreach($statuses as $s)<option value="{{ $s }}">{{ \App\Enums\IntentStatus::label($s) }}</option>@endforeach
      <option value="">All</option>
    </select>
    <select wire:model.live="category" class="border border-slate-300 rounded px-3 py-2 text-sm">
      <option value="">All categories</option>
      @foreach($categories as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
    </select>
  </div>

  <div class="bg-white border border-slate-200 rounded divide-y">
    @forelse($intents as $i)
      <div class="p-4 flex flex-wrap items-center justify-between gap-3">
        <div>
          <div class="font-medium"><a class="hover:underline" href="{{ route('intents.thread', $i->id) }}">{{ $i->project->title }}</a></div>
          <div class="text-xs text-slate-500">{{ $i->project->category }} · member {{ $i->user->name }} · submitted {{ $i->submitted_at?->diffForHumans() }}
            @if($i->handling_time_seconds) · handling {{ gmdate('H:i:s', $i->handling_time_seconds) }} @endif
          </div>
        </div>
        <div class="flex items-center gap-2 text-sm">
          <span class="text-xs px-2 py-1 rounded {{ \App\Enums\IntentStatus::badgeClass($i->status) }}">{{ \App\Enums\IntentStatus::label($i->status) }}</span>
          @if($i->status === \App\Enums\IntentStatus::SUBMITTED)
            <button wire:click="advance({{ $i->id }}, 'in_review')" class="px-2 py-1 rounded border border-amber-300 text-amber-800 hover:bg-amber-50">Start review</button>
          @endif
          <button wire:click="openTriage({{ $i->id }})" class="px-2 py-1 rounded border border-emerald-300 text-emerald-800 hover:bg-emerald-50">Record outcome</button>
        </div>
      </div>
    @empty
      <div class="p-4 text-sm text-slate-500">Queue is empty for this filter.</div>
    @endforelse
  </div>

  @if($triageId)
    <div class="fixed inset-0 bg-black/40 flex items-center justify-center p-4">
      <div class="bg-white rounded shadow-lg max-w-lg w-full p-6 space-y-3">
        <h2 class="text-lg font-semibold">Record outcome</h2>
        <select wire:model="outcomeStatus" class="w-full border border-slate-300 rounded px-3 py-2 text-sm">
          <option value="accepted">Accepted</option>
          <option value="waitlisted">Waitlisted</option>
          <option value="closed">Closed</option>
        </select>
        <textarea wire:model="outcomeNote" rows="4" placeholder="Outcome notes (visible to the member)"
          class="w-full border border-slate-300 rounded px-3 py-2 text-sm"></textarea>
        <div class="flex justify-end gap-2">
          <button wire:click="$set('triageId', null)" class="px-3 py-1.5 rounded border border-slate-300 text-sm">Cancel</button>
          <button wire:click="recordOutcome" class="px-3 py-1.5 rounded bg-emerald-600 hover:bg-emerald-700 text-white text-sm">Save outcome</button>
        </div>
      </div>
    </div>
  @endif
</div>
