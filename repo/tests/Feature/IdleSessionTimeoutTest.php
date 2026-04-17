<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Http\Middleware\IdleTimeoutMiddleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * IdleTimeoutMiddleware: sessions older than 30 minutes are forced through
 * logout. Verifies both the expiry branch and the "recent activity" pass-through.
 */
class IdleSessionTimeoutTest extends TestCase
{
    public function test_idle_session_past_threshold_is_logged_out(): void
    {
        $user = $this->makeUser(Role::USER);
        Auth::login($user);

        $request = Request::create('/dashboard', 'GET');
        $request->setLaravelSession(app('session.store'));
        $request->setUserResolver(fn () => $user);
        $request->session()->put('last_activity_at', time() - 1801); // 30 minutes + 1s

        $response = (new IdleTimeoutMiddleware())->handle($request, fn () => response('ok'));

        $this->assertTrue($response->isRedirect(), 'expected redirect to login');
        $this->assertStringContainsString('/login', (string) $response->headers->get('Location'));
        $this->assertFalse(Auth::check());
    }

    public function test_recent_activity_passes_through(): void
    {
        $user = $this->makeUser(Role::USER);
        Auth::login($user);

        $request = Request::create('/dashboard', 'GET');
        $request->setLaravelSession(app('session.store'));
        $request->setUserResolver(fn () => $user);
        $request->session()->put('last_activity_at', time() - 60);

        $response = (new IdleTimeoutMiddleware())->handle($request, fn () => response('ok'));

        $this->assertSame('ok', $response->getContent());
        $this->assertTrue(Auth::check());
    }

    public function test_activity_is_stamped_on_each_request(): void
    {
        $user = $this->makeUser(Role::USER);
        Auth::login($user);

        $request = Request::create('/dashboard', 'GET');
        $request->setLaravelSession(app('session.store'));
        $request->setUserResolver(fn () => $user);

        (new IdleTimeoutMiddleware())->handle($request, fn () => response('ok'));

        $this->assertNotNull($request->session()->get('last_activity_at'));
    }
}
