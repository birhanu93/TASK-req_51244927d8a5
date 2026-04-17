<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <div class="lg:col-span-2 space-y-4">
    <header class="bg-white border border-slate-200 rounded p-4">
      <div class="flex items-center justify-between">
        <div>
          <div class="text-xs text-slate-500">{{ $intent->project->category }}</div>
          <h1 class="text-xl font-semibold">{{ $intent->project->title }}</h1>
          <div class="text-sm text-slate-500">
            Status <span class="text-xs px-2 py-0.5 rounded {{ \App\Enums\IntentStatus::badgeClass($intent->status) }}">{{ \App\Enums\IntentStatus::label($intent->status) }}</span>
          </div>
        </div>
        @if($intent->user_id === auth()->id() && $intent->isActive())
          <button wire:click="withdraw" wire:confirm="Withdraw this intent?" class="text-sm text-rose-700 hover:underline">Withdraw</button>
        @endif
      </div>
    </header>

    <div class="bg-white border border-slate-200 rounded">
      <div class="p-4 space-y-3 max-h-[480px] overflow-y-auto">
        @forelse($messages as $m)
          @php $mine = $m->sender_id === auth()->id(); @endphp
          <div class="flex {{ $mine ? 'justify-end' : 'justify-start' }}">
            <div class="max-w-[75%] {{ $mine ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-800' }} rounded-lg px-3 py-2 text-sm">
              <div class="text-xs opacity-70 mb-1">{{ $m->sender->name }} · {{ $m->created_at->diffForHumans() }}</div>
              <div class="whitespace-pre-wrap">{{ $m->body }}</div>
              @if($mine)
                <div class="text-[10px] mt-1 opacity-80">
                  {{ $m->read_at ? 'read ' . $m->read_at->diffForHumans() : ($m->delivered_at ? 'delivered' : 'sending…') }}
                </div>
              @endif
            </div>
          </div>
        @empty
          <div class="text-sm text-slate-500 text-center py-6">No messages yet.</div>
        @endforelse
      </div>
      @if($canMessage)
        <form wire:submit="send" class="border-t border-slate-200 p-3 flex items-end gap-2">
          <textarea wire:model="body" rows="2" placeholder="Write a message…"
            class="flex-1 border border-slate-300 rounded px-3 py-2 text-sm"></textarea>
          <button class="bg-emerald-600 hover:bg-emerald-700 text-white rounded px-4 py-2 text-sm">Send</button>
        </form>
        @error('body')<div class="px-4 pb-3 text-rose-600 text-sm">{{ $message }}</div>@enderror
      @else
        <div class="border-t border-slate-200 p-3 text-sm text-slate-500">Messaging disabled (closed or blocked).</div>
      @endif
    </div>
  </div>

  <aside class="space-y-4">
    <div class="bg-white border border-slate-200 rounded p-4">
      <h2 class="font-semibold">Intent detail</h2>
      <dl class="mt-2 text-sm grid grid-cols-3 gap-y-1">
        <dt class="text-slate-500">Submitted</dt><dd class="col-span-2">{{ $intent->submitted_at?->toDayDateTimeString() }}</dd>
        <dt class="text-slate-500">First response</dt><dd class="col-span-2">{{ $intent->first_response_at?->diffForHumans() ?? '—' }}</dd>
        <dt class="text-slate-500">Closed</dt><dd class="col-span-2">{{ $intent->closed_at?->toDayDateTimeString() ?? '—' }}</dd>
        @if($intent->handling_time_seconds)
          <dt class="text-slate-500">Handling</dt><dd class="col-span-2">{{ gmdate('H:i:s', $intent->handling_time_seconds) }}</dd>
        @endif
      </dl>
      @if($intent->note)
        <div class="mt-3 text-sm bg-slate-50 border border-slate-200 rounded p-2 whitespace-pre-wrap">{{ $intent->note }}</div>
      @endif
      @if($intent->outcome_note)
        <div class="mt-3 text-sm bg-emerald-50 border border-emerald-200 rounded p-2">Outcome: {{ $intent->outcome_note }}</div>
      @endif
    </div>
    <div class="bg-white border border-slate-200 rounded p-4">
      <h2 class="font-semibold">Block counterparty</h2>
      <p class="text-xs text-slate-500 mb-2">Blocked users cannot view or message each other on any intent.</p>
      <input type="text" wire:model="blockReason" placeholder="Reason (optional)" class="w-full border border-slate-300 rounded px-2 py-1 text-sm">
      <button wire:click="block" wire:confirm="Block this counterparty?" class="mt-2 text-sm text-rose-700 hover:underline">Block</button>
    </div>
  </aside>
</div>
