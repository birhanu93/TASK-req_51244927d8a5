<?php

namespace App\Livewire\Projects;

use App\Models\Favorite;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Favorites extends Component
{
    public function remove(int $projectId)
    {
        Favorite::where('user_id', Auth::id())->where('project_id', $projectId)->delete();
    }

    public function render()
    {
        $favs = Favorite::with('project')->where('user_id', Auth::id())
            ->latest()->get()
            ->pluck('project')
            ->filter();
        return view('livewire.projects.favorites', ['projects' => $favs]);
    }
}
