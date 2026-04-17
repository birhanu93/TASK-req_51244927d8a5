<?php

namespace App\Livewire\Projects;

use App\Models\Favorite;
use App\Models\Follow;
use App\Models\Project;
use App\Models\RecFeedback;
use App\Models\UserBlock;
use App\Services\Recommender\RecommenderService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class BrowseProjects extends Component
{
    use WithPagination;

    #[Url] public string $q = '';
    #[Url] public string $category = '';
    #[Url] public string $status = 'open';
    #[Url] public bool $recommended = false;

    public function updatingQ() { $this->resetPage(); }
    public function updatingCategory() { $this->resetPage(); }
    public function updatingStatus() { $this->resetPage(); }
    public function updatingRecommended() { $this->resetPage(); }

    public function toggleFavorite(int $projectId): void
    {
        $user = Auth::user();
        $fav = Favorite::where('user_id', $user->id)->where('project_id', $projectId)->first();
        if ($fav) { $fav->delete(); return; }
        Favorite::create(['tenant_id' => $user->tenant_id, 'user_id' => $user->id, 'project_id' => $projectId]);
        RecFeedback::create([
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'project_id' => $projectId,
            'event' => 'favorite',
            'weight' => 2.0,
        ]);
    }

    public function toggleFollow(int $projectId): void
    {
        $user = Auth::user();
        $f = Follow::where('user_id', $user->id)->where('project_id', $projectId)->first();
        if ($f) { $f->delete(); return; }
        Follow::create(['tenant_id' => $user->tenant_id, 'user_id' => $user->id, 'project_id' => $projectId]);
    }

    public function render()
    {
        $userId = Auth::id();

        $blockedOwnerIds = UserBlock::where('blocker_id', $userId)->pluck('blocked_id')
            ->merge(UserBlock::where('blocked_id', $userId)->pluck('blocker_id'))
            ->unique()->all();

        if ($this->recommended) {
            $rec = app(RecommenderService::class);
            $recs = $rec->recommend(Auth::user(), 30);
            $ids = array_column($recs, 'project_id');
            $projects = Project::whereIn('id', $ids)
                ->whereNotIn('owner_id', $blockedOwnerIds)
                ->get()
                ->sortBy(fn ($p) => array_search($p->id, $ids))
                ->values();
            $explanations = collect($recs)->keyBy('project_id');
            $paginator = null;
            // Count one impression per rendered project so the 3/user/project/day
            // cap suppresses items across both API and web surfaces.
            $rec->recordImpressions(Auth::user(), $projects->pluck('id')->all());
        } else {
            $query = Project::query()
                ->whereNotIn('owner_id', $blockedOwnerIds)
                ->when($this->status, fn($q) => $q->where('status', $this->status))
                ->when($this->category, fn($q) => $q->where('category', $this->category))
                ->when($this->q, fn($q) => $q->where(fn($qq) => $qq->where('title', 'like', '%'.$this->q.'%')
                    ->orWhere('description', 'like', '%'.$this->q.'%')))
                ->orderByDesc('popularity_score')
                ->orderByDesc('created_at');
            $paginator = $query->paginate(9);
            $projects = $paginator->getCollection();
            $explanations = collect();
        }

        $favIds = Favorite::where('user_id', $userId)->pluck('project_id')->all();
        $followIds = Follow::where('user_id', $userId)->pluck('project_id')->all();
        $categories = Project::query()->distinct()->orderBy('category')->pluck('category');

        return view('livewire.projects.browse-projects', [
            'projects' => $projects,
            'paginator' => $paginator,
            'favIds' => $favIds,
            'followIds' => $followIds,
            'categories' => $categories,
            'explanations' => $explanations,
        ]);
    }
}
