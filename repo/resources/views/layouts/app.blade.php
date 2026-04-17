<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ config('app.name') }}</title>
@vite(['resources/css/app.css', 'resources/js/app.js'])
<style>[x-cloak]{display:none!important}</style>
@livewireStyles
</head>
<body class="h-full text-slate-800">
<nav class="bg-white border-b border-slate-200 sticky top-0 z-10">
  <div class="max-w-7xl mx-auto flex items-center justify-between h-14 px-4">
    <a href="{{ route('dashboard') }}" class="font-semibold text-slate-800 flex items-center gap-2">
      <span class="inline-block w-2 h-2 rounded-full bg-emerald-500"></span>
      DealFlow Insight Hub
    </a>
    @auth
      <div class="flex items-center gap-4 text-sm">
        <a href="{{ route('projects.index') }}" class="hover:text-slate-900">Projects</a>
        <a href="{{ route('intents.mine') }}" class="hover:text-slate-900">My Intents</a>
        <a href="{{ route('favorites') }}" class="hover:text-slate-900">Favorites</a>
        @can('triage-queue')
          <a href="{{ route('editor.queue') }}" class="hover:text-slate-900">Queue</a>
        @endcan
        @can('access-admin')
          <a href="{{ route('admin.dashboard') }}" class="hover:text-slate-900">Admin</a>
        @endcan
        <span class="text-slate-400">|</span>
        <span class="text-slate-600">{{ Auth::user()->name }} <span class="text-xs uppercase tracking-wide text-slate-400">{{ Auth::user()->role }}</span></span>
        <a href="{{ route('profile.sessions') }}" class="text-slate-500 hover:text-slate-900">Sessions</a>
        <a href="{{ route('profile.2fa') }}" class="text-slate-500 hover:text-slate-900">2FA</a>
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="text-rose-600 hover:text-rose-800">Logout</button></form>
      </div>
    @endauth
  </div>
</nav>
<main class="max-w-7xl mx-auto p-6">
  @if(session('status'))<div class="mb-4 p-3 bg-sky-50 border border-sky-200 text-sky-800 rounded">{{ session('status') }}</div>@endif
  {{ $slot ?? '' }}
  @yield('content')
</main>
@livewireScripts
</body>
</html>
