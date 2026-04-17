<div>
  <h1 class="text-xl font-semibold mb-1">Sign in</h1>
  <p class="text-sm text-slate-500 mb-5">Offline LAN access to your DealFlow workspace.</p>
  <form wire:submit="submit" class="space-y-4">
    <div>
      <label class="block text-sm font-medium">Email or username</label>
      <input type="text" wire:model="identifier" autocomplete="username"
             class="mt-1 w-full border border-slate-300 rounded px-3 py-2 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
      @error('identifier')<div class="text-rose-600 text-sm mt-1">{{ $message }}</div>@enderror
    </div>
    <div>
      <label class="block text-sm font-medium">Password</label>
      <input type="password" wire:model="password" autocomplete="current-password"
             class="mt-1 w-full border border-slate-300 rounded px-3 py-2 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
      @error('password')<div class="text-rose-600 text-sm mt-1">{{ $message }}</div>@enderror
    </div>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="remember"> Remember this device</label>
    <button class="w-full bg-emerald-600 hover:bg-emerald-700 text-white rounded py-2 font-medium" wire:loading.attr="disabled">
      <span wire:loading.remove wire:target="submit">Sign in</span>
      <span wire:loading wire:target="submit">Signing in…</span>
    </button>
  </form>
  <p class="text-sm text-slate-500 mt-4 text-center">
    No account? <a href="{{ route('register') }}" class="text-emerald-700 hover:underline">Register</a>
  </p>
</div>
