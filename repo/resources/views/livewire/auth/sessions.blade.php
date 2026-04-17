<div class="max-w-3xl">
  <h1 class="text-xl font-semibold mb-4">Active device sessions</h1>
  <div class="bg-white rounded border border-slate-200 divide-y">
    @forelse($sessions as $s)
      <div class="p-4 flex items-center justify-between">
        <div class="text-sm">
          <div class="font-medium">{{ $s->ip ?? 'unknown ip' }} <span class="text-xs text-slate-400 ml-1">{{ $s->session_id === $current ? '(this device)' : '' }}</span></div>
          <div class="text-slate-500 text-xs truncate max-w-xl">{{ $s->user_agent }}</div>
          <div class="text-xs text-slate-400">last seen {{ $s->last_seen_at?->diffForHumans() }}</div>
        </div>
        @if(!$s->revoked && $s->session_id !== $current)
          <button wire:click="revoke({{ $s->id }})" class="text-sm text-rose-700 hover:underline">Revoke</button>
        @elseif($s->revoked)
          <span class="text-xs text-slate-400">revoked</span>
        @endif
      </div>
    @empty
      <div class="p-4 text-sm text-slate-500">No sessions recorded yet.</div>
    @endforelse
  </div>
</div>
