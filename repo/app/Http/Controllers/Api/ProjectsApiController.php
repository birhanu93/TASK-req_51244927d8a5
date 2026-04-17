<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\Recommender\RecommenderService;
use Illuminate\Http\Request;

class ProjectsApiController extends Controller
{
    public function index(Request $request)
    {
        $projects = Project::query()
            ->where('status', 'open')
            ->when($request->query('category'), fn ($q, $c) => $q->where('category', $c))
            ->when($request->query('q'), fn ($q, $s) => $q->where('title', 'like', "%{$s}%"))
            ->orderByDesc('popularity_score')
            ->limit(50)->get(['id','title','category','status','popularity_score','capacity','created_at']);

        return response()->json(['data' => $projects, 'trace_id' => app('trace.id')]);
    }

    public function recommendations(Request $request, RecommenderService $rec)
    {
        abort_unless($request->user(), 401);
        $user = $request->user();
        $recs = $rec->recommend($user, (int) $request->query('limit', 10));
        // Count the impression against the cap *when the list is delivered*, not
        // later on click. This ensures the API and Livewire paths both cap at
        // 3 per user/project/day regardless of whether the user engages.
        $rec->recordImpressions($user, array_column($recs, 'project_id'));
        return response()->json([
            'data' => $recs,
            'trace_id' => app('trace.id'),
        ]);
    }
}
