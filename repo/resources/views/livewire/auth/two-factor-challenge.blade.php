<div>
  <h1 class="text-xl font-semibold mb-1">Two-factor verification</h1>
  <p class="text-sm text-slate-500 mb-4">Enter the 6-digit code from your authenticator app{{ $useRecovery ? ' or a recovery code' : '' }}.</p>
  <form wire:submit="submit" class="space-y-3">
    <input type="text" wire:model="code" autofocus inputmode="numeric"
      class="w-full border border-slate-300 rounded px-3 py-2 text-center tracking-widest text-lg focus:ring-2 focus:ring-emerald-500">
    @error('code')<div class="text-rose-600 text-sm">{{ $message }}</div>@enderror
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="useRecovery"> Use a recovery code</label>
    <button class="w-full bg-emerald-600 hover:bg-emerald-700 text-white rounded py-2 font-medium">Verify</button>
  </form>
</div>
