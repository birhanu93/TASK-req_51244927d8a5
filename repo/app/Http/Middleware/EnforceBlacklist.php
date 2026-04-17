<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use App\Support\BlacklistGuard;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Drops any authenticated user whose account is currently blacklisted, in both
 * web and API contexts. Prevents the old pattern where individual controllers
 * had to remember to call $user->isBlacklisted(). Idempotent on logged-out
 * requests; safe to apply globally.
 */
class EnforceBlacklist
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user && BlacklistGuard::isBlacklisted($user)) {
            AuditLog::record('auth.blacklisted_blocked', $user);
            Auth::logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['error' => 'account_blacklisted'], 403);
            }
            return redirect()->route('login')->with('status', 'Your account is blacklisted.');
        }
        return $next($request);
    }
}
