<div>
  <h1 class="text-xl font-semibold mb-1">Create account</h1>
  <p class="text-sm text-slate-500 mb-5">Passwords must be ≥12 chars with upper, lower, digit, and symbol.</p>
  <form wire:submit="submit" class="space-y-3">
    @foreach ([
      ['name', 'Full name', 'text'],
      ['username', 'Username', 'text'],
      ['email', 'Email', 'email'],
      ['password', 'Password', 'password'],
      ['password_confirmation', 'Confirm password', 'password'],
    ] as [$field, $label, $type])
      <div>
        <label class="block text-sm font-medium">{{ $label }}</label>
        <input type="{{ $type }}" wire:model="{{ $field }}"
               class="mt-1 w-full border border-slate-300 rounded px-3 py-2 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
        @error($field)<div class="text-rose-600 text-sm mt-1">{{ $message }}</div>@enderror
      </div>
    @endforeach
    <button class="w-full bg-emerald-600 hover:bg-emerald-700 text-white rounded py-2 font-medium">Create account</button>
  </form>
  <p class="text-sm text-slate-500 mt-4 text-center">
    Already have an account? <a href="{{ route('login') }}" class="text-emerald-700 hover:underline">Sign in</a>
  </p>
</div>
