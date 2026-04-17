<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use App\Models\DeviceSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Enforces device/session revocation on every authenticated request. When a
 * user (or admin) revokes a DeviceSession row, the next request made on that
 * PHP session is forced through logout. Without this, revocation only hid the
 * entry in the UI — the session cookie stayed valid.
 */
class ValidateDeviceSession
{
    public function handle(Request $request, Closure $next)
    {
        if (!Auth::check()) {
            return $next($request);
        }

        $sid = $request->session()->getId();
        $record = DeviceSession::query()->withoutTenantScope()
            ->where('user_id', Auth::id())
            ->where('session_id', $sid)
            ->first();

        if ($record && $record->revoked) {
            AuditLog::record('session.revoked_enforced', $record);
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            if ($request->expectsJson()) {
                return response()->json(['error' => 'session_revoked'], 401);
            }
            return redirect()->route('login')->with('status', 'Your session was revoked. Please sign in again.');
        }

        if ($record) {
            $record->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
