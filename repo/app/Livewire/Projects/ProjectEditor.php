<?php

namespace App\Livewire\Projects;

use App\Models\Project;
use App\Services\Projects\ProjectWriter;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class ProjectEditor extends Component
{
    public ?int $id = null;
    public string $title = '';
    public string $category = '';
    public string $description = '';
    public string $status = 'open';
    public int $capacity = 0;

    public function mount(?int $id = null)
    {
        if ($id) {
            $project = Project::findOrFail($id);
            $this->authorize('update', $project);
            $this->id = $project->id;
            $this->title = $project->title;
            $this->category = $project->category;
            $this->description = $project->description;
            $this->status = $project->status;
            $this->capacity = $project->capacity;
        } else {
            abort_unless(Auth::user()?->canManageProjects(), 403);
        }
    }

    public function save(ProjectWriter $writer)
    {
        $data = $this->validate([
            'title' => ['required', 'string', 'max:160'],
            'category' => ['required', 'string', 'max:64'],
            'description' => ['required', 'string', 'max:5000'],
            'status' => ['required', 'in:open,closed,archived'],
            'capacity' => ['integer', 'min:0', 'max:100000'],
        ]);

        // Livewire and REST both route through ProjectWriter — no server-only
        // fast path can mutate a project and skip the shared audit/authorization.
        if ($this->id) {
            $p = $writer->update(Auth::user(), Project::findOrFail($this->id), $data);
        } else {
            $p = $writer->create(Auth::user(), $data);
            $this->id = $p->id;
        }
        session()->flash('status', 'Project saved.');
        return redirect()->route('projects.show', $p->id);
    }

    public function render() { return view('livewire.projects.project-editor'); }
}
