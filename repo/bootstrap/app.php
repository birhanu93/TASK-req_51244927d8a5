<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(\App\Http\Middleware\TraceIdMiddleware::class);

        // Web: session-based guards + device-session enforcement + blacklist + tenant.
        $middleware->appendToGroup('web', \App\Http\Middleware\IdleTimeoutMiddleware::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\ValidateDeviceSession::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\EnforceBlacklist::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\ResolveTenant::class);

        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
            '2fa' => \App\Http\Middleware\EnsureTwoFactor::class,
            'api.auth' => \App\Http\Middleware\AuthenticateApiToken::class,
            'api.2fa' => \App\Http\Middleware\EnsureTwoFactorApi::class,
            'blacklist' => \App\Http\Middleware\EnforceBlacklist::class,
            'tenant' => \App\Http\Middleware\ResolveTenant::class,
            'device-session' => \App\Http\Middleware\ValidateDeviceSession::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
