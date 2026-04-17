<div class="space-y-6">
  <a href="{{ route('projects.index') }}" class="text-sm text-slate-500 hover:underline">← Back to projects</a>

  <div class="bg-white border border-slate-200 rounded p-6">
    <div class="flex items-start justify-between gap-4">
      <div>
        <span class="text-xs uppercase tracking-wide text-slate-500">{{ $project->category }}</span>
        <h1 class="text-2xl font-semibold">{{ $project->title }}</h1>
        <p class="text-xs text-slate-500 mt-1">
          Owner: {{ $project->owner->name }} · status {{ $project->status }}
          · capacity {{ $project->capacity === 0 ? '∞' : $project->capacity }}
          · {{ $project->activeIntentCount() }} active intents
        </p>
      </div>
      @can('update', $project)
        <a href="{{ route('projects.edit', $project->id) }}" class="text-sm text-emerald-700 hover:underline">Edit</a>
      @endcan
    </div>
    <div class="prose prose-sm max-w-none mt-4 whitespace-pre-wrap">{{ $project->description }}</div>
  </div>

  @auth
    <div class="bg-white border border-slate-200 rounded p-6">
      <h2 class="font-semibold mb-3">Submit an interest intent</h2>
      @if($blocked)
        <p class="text-sm text-rose-700">You cannot submit an intent on this project due to a block.</p>
      @elseif($myActive)
        <div class="p-3 rounded bg-sky-50 border border-sky-200 text-sky-800 text-sm">
          You have an active intent (<span class="font-mono">{{ \App\Enums\IntentStatus::label($myActive->status) }}</span>)
          on this project.
          <a class="underline" href="{{ route('intents.thread', $myActive->id) }}">Open thread →</a>
        </div>
      @elseif($project->status !== 'open')
        <p class="text-sm text-slate-500">This project is not accepting new intents.</p>
      @else
        <form wire:submit="submitIntent" class="space-y-3">
          <textarea wire:model="note" rows="4" placeholder="Why is this a fit? (optional)"
            class="w-full border border-slate-300 rounded px-3 py-2"></textarea>
          @error('note')<div class="text-rose-600 text-sm">{{ $message }}</div>@enderror
          <button class="bg-emerald-600 hover:bg-emerald-700 text-white rounded px-4 py-2 text-sm">Submit intent</button>
          <p class="text-xs text-slate-400">Limits: 1 active per project, 20 active total, 30-day cooldown after withdrawal.</p>
        </form>
      @endif
    </div>
  @endauth
</div>
