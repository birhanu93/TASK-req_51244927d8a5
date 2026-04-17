<?php

namespace App\Livewire\Editor;

use App\Enums\IntentStatus;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Intent;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
class IntentQueue extends Component
{
    #[Url] public string $status = IntentStatus::SUBMITTED;
    #[Url] public string $category = '';
    public ?int $triageId = null;
    public string $outcomeStatus = IntentStatus::ACCEPTED;
    public string $outcomeNote = '';

    public function mount()
    {
        abort_unless(Auth::user()->isAdmin() || Auth::user()->isEditor() || Auth::user()->isAuthor(), 403);
    }

    public function openTriage(int $id)
    {
        $intent = Intent::findOrFail($id);
        $this->authorize('triage', $intent);
        $this->triageId = $id;
        $this->outcomeStatus = IntentStatus::ACCEPTED;
        $this->outcomeNote = '';
    }

    public function advance(int $id, string $to)
    {
        $intent = Intent::findOrFail($id);
        $this->authorize('triage', $intent);
        $allowed = [IntentStatus::IN_REVIEW, IntentStatus::ACCEPTED, IntentStatus::WAITLISTED, IntentStatus::CLOSED];
        abort_unless(in_array($to, $allowed, true), 422);
        if ($to === IntentStatus::IN_REVIEW) {
            $intent->update(['status' => $to, 'first_response_at' => $intent->first_response_at ?? now()]);
        } elseif ($to === IntentStatus::CLOSED) {
            $intent->close($to);
        } else {
            $intent->update(['status' => $to]);
        }
        AuditLog::record('intent.status_change', $intent, ['to' => $to]);
    }

    public function recordOutcome()
    {
        $this->validate([
            'outcomeStatus' => ['required', 'in:accepted,waitlisted,closed'],
            'outcomeNote' => ['nullable', 'string', 'max:2000'],
        ]);
        $intent = Intent::findOrFail($this->triageId);
        $this->authorize('triage', $intent);
        $intent->close($this->outcomeStatus, $this->outcomeNote);
        AuditLog::record('intent.outcome', $intent, ['status' => $this->outcomeStatus]);
        $this->triageId = null;
        $this->outcomeNote = '';
    }

    public function render()
    {
        $user = Auth::user();
        $query = Intent::with(['project', 'user'])
            ->when($this->status, fn($q) => $q->where('status', $this->status))
            ->when($this->category, fn($q) => $q->whereHas('project', fn($pq) => $pq->where('category', $this->category)))
            ->orderBy('submitted_at');

        if ($user->role === Role::AUTHOR) {
            $query->whereHas('project', fn($pq) => $pq->where('owner_id', $user->id));
        }

        $intents = $query->limit(100)->get();
        $categories = \App\Models\Project::query()->distinct()->orderBy('category')->pluck('category');

        return view('livewire.editor.intent-queue', [
            'intents' => $intents,
            'categories' => $categories,
            'statuses' => IntentStatus::ALL,
        ]);
    }
}
