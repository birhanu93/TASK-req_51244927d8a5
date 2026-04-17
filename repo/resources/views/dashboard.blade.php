@extends('layouts.app')
@section('content')
  <div class="space-y-6">
    <div>
      <h1 class="text-2xl font-semibold">Welcome, {{ $user->name }}</h1>
      <p class="text-sm text-slate-500">Role: {{ $user->role }} · Last login: {{ $user->last_login_at?->diffForHumans() ?? '—' }}</p>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
      @foreach ([
        ['Active intents', $active, route('intents.mine')],
        ['Favorites', $favorites, route('favorites')],
        ['Following', $followed, route('projects.index')],
        ['Owned projects', $ownedProjects, route('projects.index')],
      ] as [$label, $value, $link])
        <a href="{{ $link }}" class="bg-white border border-slate-200 rounded p-4 hover:border-emerald-400">
          <div class="text-xs uppercase text-slate-500">{{ $label }}</div>
          <div class="text-2xl font-semibold mt-1">{{ $value }}</div>
        </a>
      @endforeach
    </div>
    <div class="bg-white border border-slate-200 rounded p-4">
      <h2 class="font-semibold mb-2">Recent intents</h2>
      <div class="divide-y divide-slate-100">
        @forelse($recent as $i)
          <div class="py-2 flex justify-between text-sm">
            <a class="hover:underline" href="{{ route('intents.thread', $i->id) }}">{{ $i->project->title ?? 'Project' }}</a>
            <span class="text-xs px-2 py-0.5 rounded {{ \App\Enums\IntentStatus::badgeClass($i->status) }}">{{ \App\Enums\IntentStatus::label($i->status) }}</span>
          </div>
        @empty
          <div class="py-2 text-sm text-slate-500">No activity yet — <a class="text-emerald-700 hover:underline" href="{{ route('projects.index') }}">browse projects →</a></div>
        @endforelse
      </div>
    </div>
  </div>
@endsection
