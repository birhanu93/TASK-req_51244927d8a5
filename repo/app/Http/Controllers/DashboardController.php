<?php

namespace App\Http\Controllers;

use App\Enums\IntentStatus;
use App\Models\Intent;
use App\Models\Project;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $active = Intent::where('user_id', $user->id)->whereIn('status', IntentStatus::ACTIVE)->count();
        $followed = \App\Models\Follow::where('user_id', $user->id)->count();
        $favorites = \App\Models\Favorite::where('user_id', $user->id)->count();
        $ownedProjects = Project::where('owner_id', $user->id)->count();
        $recent = Intent::where('user_id', $user->id)->with('project')->latest()->limit(5)->get();

        return view('dashboard', compact('user','active','followed','favorites','ownedProjects','recent'));
    }
}
