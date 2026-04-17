<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureTwoFactor
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user && $user->totp_secret && !$request->session()->get('2fa_passed')) {
            return redirect()->route('2fa.challenge');
        }
        return $next($request);
    }
}
