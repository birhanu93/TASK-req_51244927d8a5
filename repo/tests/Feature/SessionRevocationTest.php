<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Http\Middleware\ValidateDeviceSession;
use App\Models\DeviceSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class SessionRevocationTest extends TestCase
{
    public function test_revoked_device_session_forces_logout(): void
    {
        $user = $this->makeUser(Role::USER);
        Auth::login($user);
        $request = Request::create('/dashboard', 'GET');
        $request->setLaravelSession(app('session.store'));
        $request->setUserResolver(fn() => $user);
        $sid = $request->session()->getId();

        DeviceSession::create([
            'user_id' => $user->id,
            'session_id' => $sid,
            'ip' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'last_seen_at' => now(),
            'revoked' => true,
        ]);

        $next = fn($req) => response('ok');
        $response = (new ValidateDeviceSession())->handle($request, $next);
        $this->assertTrue($response->isRedirect(), 'expected redirect response from device-session middleware');
        $this->assertStringContainsString('/login', (string) $response->headers->get('Location'));
        $this->assertFalse(Auth::check());
    }

    public function test_non_revoked_session_passes_through(): void
    {
        $user = $this->makeUser(Role::USER);
        Auth::login($user);
        $request = Request::create('/dashboard', 'GET');
        $request->setLaravelSession(app('session.store'));
        $request->setUserResolver(fn() => $user);
        $sid = $request->session()->getId();

        DeviceSession::create([
            'user_id' => $user->id,
            'session_id' => $sid,
            'ip' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'last_seen_at' => now(),
            'revoked' => false,
        ]);

        $next = fn($req) => response('ok');
        $response = (new ValidateDeviceSession())->handle($request, $next);
        $this->assertSame('ok', $response->getContent());
        $this->assertTrue(Auth::check());
    }
}
