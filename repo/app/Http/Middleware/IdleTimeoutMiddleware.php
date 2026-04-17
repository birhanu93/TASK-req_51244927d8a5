<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class IdleTimeoutMiddleware
{
    private const IDLE_SECONDS = 1800; // 30 minutes

    public function handle(Request $request, Closure $next)
    {
        if (Auth::check()) {
            $last = $request->session()->get('last_activity_at');
            $now = time();
            if ($last && ($now - (int) $last) > self::IDLE_SECONDS) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return redirect()->route('login')->with('status', 'Session expired after 30 minutes of inactivity.');
            }
            $request->session()->put('last_activity_at', $now);
        }

        return $next($request);
    }
}
