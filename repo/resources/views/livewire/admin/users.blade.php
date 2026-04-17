<div class="space-y-4">
  <h1 class="text-2xl font-semibold">Users</h1>
  <input wire:model.live.debounce.300ms="q" placeholder="Search name, email, username" class="border border-slate-300 rounded px-3 py-2 w-full md:w-80">

  <div class="bg-white border border-slate-200 rounded divide-y">
    @foreach($users as $u)
      <div class="p-4 flex flex-wrap items-center justify-between gap-3">
        <div>
          <div class="font-medium">{{ $u->name }} <span class="text-xs text-slate-400">@ {{ $u->username }}</span></div>
          <div class="text-xs text-slate-500">{{ $u->maskedEmail() }} · last login {{ $u->last_login_at?->diffForHumans() ?? '—' }}</div>
          @if(in_array($u->id, $blacklistedIds, true))
            <span class="inline-block mt-1 text-xs px-2 py-0.5 rounded bg-rose-100 text-rose-800">blacklisted</span>
          @endif
          @if(!$u->is_active)
            <span class="inline-block mt-1 text-xs px-2 py-0.5 rounded bg-slate-200 text-slate-700">inactive</span>
          @endif
        </div>
        <div class="flex items-center gap-2 text-sm">
          <select wire:change="setRole({{ $u->id }}, $event.target.value)" class="border border-slate-300 rounded px-2 py-1 text-sm">
            @foreach($roles as $r)<option value="{{ $r }}" @selected($u->role===$r)>{{ $r }}</option>@endforeach
          </select>
          <button wire:click="toggleActive({{ $u->id }})" class="px-2 py-1 rounded border border-slate-300 hover:bg-slate-50">{{ $u->is_active ? 'Disable' : 'Enable' }}</button>
          @if(in_array($u->id, $blacklistedIds, true))
            <button wire:click="unblacklist({{ $u->id }})" class="px-2 py-1 rounded border border-emerald-300 text-emerald-800 hover:bg-emerald-50">Unblacklist</button>
          @else
            <button wire:click="blacklist({{ $u->id }})" wire:confirm="Blacklist this user?" class="px-2 py-1 rounded border border-rose-300 text-rose-700 hover:bg-rose-50">Blacklist</button>
          @endif
          <button wire:click="issueRecoveryCodes({{ $u->id }})" wire:confirm="Issue a new recovery code batch? Any previous batch will be revoked." class="px-2 py-1 rounded border border-sky-300 text-sky-700 hover:bg-sky-50">Issue codes</button>
          <button wire:click="rotateRecoveryCodes({{ $u->id }})" wire:confirm="Rotate recovery codes?" class="px-2 py-1 rounded border border-amber-300 text-amber-700 hover:bg-amber-50">Rotate</button>
          <button wire:click="revokeRecoveryCodes({{ $u->id }})" wire:confirm="Revoke all active recovery codes for this user?" class="px-2 py-1 rounded border border-rose-300 text-rose-700 hover:bg-rose-50">Revoke codes</button>
        </div>
      </div>
    @endforeach
  </div>

  @if($lastIssuedCodes)
    <div class="border border-amber-300 rounded bg-amber-50 p-4 text-sm">
      <div class="font-semibold mb-1">Recovery codes issued for user #{{ $lastIssuedForUserId }}</div>
      <p class="mb-2 text-slate-700">Give these codes to the user in person or over a secure channel. They are shown exactly once and will never be re-displayed.</p>
      <ul class="font-mono text-base grid grid-cols-2 md:grid-cols-4 gap-1">
        @foreach($lastIssuedCodes as $c)<li>{{ $c }}</li>@endforeach
      </ul>
    </div>
  @endif

  <div>
    <input wire:model="blacklistReason" placeholder="Blacklist reason (required before clicking Blacklist)" class="border border-slate-300 rounded px-3 py-2 w-full md:w-1/2">
    @error('blacklistReason')<div class="text-rose-600 text-sm mt-1">{{ $message }}</div>@enderror
  </div>
</div>
