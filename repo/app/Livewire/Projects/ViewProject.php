<?php

namespace App\Livewire\Projects;

use App\Models\Project;
use App\Models\RecFeedback;
use App\Services\Intents\IntentSubmitter;
use App\Services\Recommender\RecommenderService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class ViewProject extends Component
{
    public Project $project;
    public string $note = '';

    public function mount(int $id)
    {
        $this->project = Project::with('owner')->findOrFail($id);
        $this->authorize('view', $this->project);
        $user = Auth::user();
        RecFeedback::create([
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'project_id' => $this->project->id,
            'event' => 'click',
            'weight' => 1.0,
        ]);
        app(RecommenderService::class)->recordExposure($user, $this->project->id);
    }

    public function submitIntent(IntentSubmitter $submitter)
    {
        $this->validate(['note' => ['nullable', 'string', 'max:2000']]);
        $intent = $submitter->submit(Auth::user(), $this->project, $this->note);
        $this->note = '';
        session()->flash('status', 'Intent submitted. You can track status under My Intents.');
        return redirect()->route('intents.thread', $intent->id);
    }

    public function render()
    {
        $user = Auth::user();
        $myActive = \App\Models\Intent::where('user_id', $user->id)
            ->where('project_id', $this->project->id)
            ->whereIn('status', \App\Enums\IntentStatus::ACTIVE)
            ->first();

        return view('livewire.projects.view-project', [
            'myActive' => $myActive,
            'blocked' => \App\Models\UserBlock::pairBlocked($user->id, $this->project->owner_id),
        ]);
    }
}
