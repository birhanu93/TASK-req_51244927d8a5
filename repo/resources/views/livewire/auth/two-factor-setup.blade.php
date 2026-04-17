<div class="max-w-2xl space-y-6">
  <header>
    <h1 class="text-xl font-semibold">Two-factor authentication</h1>
    <p class="text-sm text-slate-500">Offline TOTP (e.g., Google Authenticator, Aegis). Email/SMS not used on offline deployments.</p>
  </header>

  @if(auth()->user()->totp_secret)
    <div class="p-4 rounded border border-emerald-200 bg-emerald-50">
      2FA is <b>enabled</b> on your account.
      <button wire:click="disable" class="ml-3 text-sm text-rose-700 hover:underline">Disable</button>
    </div>
    @if($recoveryCodes)
      <div class="p-4 rounded border border-amber-200 bg-amber-50">
        <p class="font-medium mb-2">Save these recovery codes now — they won't be shown again:</p>
        <div class="grid grid-cols-2 gap-2 font-mono text-sm">
          @foreach($recoveryCodes as $rc)<div class="bg-white rounded px-2 py-1">{{ $rc }}</div>@endforeach
        </div>
      </div>
    @endif
  @else
    @if(!$pendingSecret)
      <button wire:click="start" class="bg-emerald-600 hover:bg-emerald-700 text-white rounded px-4 py-2">Begin setup</button>
    @else
      <div class="p-4 rounded border border-slate-200 bg-white space-y-3">
        <p class="text-sm">Scan this QR code in your authenticator app, then enter the current 6-digit code.</p>
        <div class="inline-block bg-white p-2 rounded border">{!! $qrSvg !!}</div>
        <p class="text-xs text-slate-500">Manual key: <span class="font-mono">{{ $pendingSecret }}</span></p>
        <form wire:submit="confirm" class="flex items-center gap-2">
          <input type="text" wire:model="code" inputmode="numeric" maxlength="6"
            class="border rounded px-3 py-2 font-mono tracking-widest text-center w-40">
          <button class="bg-emerald-600 hover:bg-emerald-700 text-white rounded px-4 py-2">Confirm & enable</button>
        </form>
        @error('code')<div class="text-rose-600 text-sm">{{ $message }}</div>@enderror
      </div>
    @endif
  @endif
</div>
