<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Favorite;
use App\Models\Follow;
use App\Models\Project;
use App\Models\RecFeedback;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FavoritesApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $rows = Favorite::where('user_id', $request->user()->id)
            ->latest('id')->limit(200)->get();
        return response()->json(['data' => $rows]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['project_id' => ['required', 'integer', 'exists:projects,id']]);
        $project = Project::findOrFail($data['project_id']);
        if (!$request->user()->can('view', $project)) abort(403);

        $fav = Favorite::firstOrCreate([
            'user_id' => $request->user()->id,
            'project_id' => $project->id,
        ]);
        if ($fav->wasRecentlyCreated) {
            RecFeedback::create(['user_id' => $request->user()->id, 'project_id' => $project->id, 'event' => 'favorite', 'weight' => 2.0]);
        }
        return response()->json(['data' => $fav], 201);
    }

    public function destroy(Request $request, int $projectId): JsonResponse
    {
        Favorite::where('user_id', $request->user()->id)->where('project_id', $projectId)->delete();
        return response()->json(['status' => 'ok']);
    }

    public function follows(Request $request): JsonResponse
    {
        return response()->json(['data' => Follow::where('user_id', $request->user()->id)->latest('id')->limit(200)->get()]);
    }

    public function follow(Request $request): JsonResponse
    {
        $data = $request->validate(['project_id' => ['required', 'integer', 'exists:projects,id']]);
        $project = Project::findOrFail($data['project_id']);
        if (!$request->user()->can('view', $project)) abort(403);
        $row = Follow::firstOrCreate(['user_id' => $request->user()->id, 'project_id' => $project->id]);
        return response()->json(['data' => $row], 201);
    }

    public function unfollow(Request $request, int $projectId): JsonResponse
    {
        Follow::where('user_id', $request->user()->id)->where('project_id', $projectId)->delete();
        return response()->json(['status' => 'ok']);
    }
}
