<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Http\Middleware\EnforceBlacklist;
use App\Models\Blacklist;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class BlacklistEnforcementTest extends TestCase
{
    public function test_blacklisted_user_is_logged_out(): void
    {
        $user = $this->makeUser(Role::USER);
        Auth::login($user);
        Blacklist::create(['user_id' => $user->id, 'created_by' => $user->id, 'reason' => 'test']);

        $request = Request::create('/dashboard', 'GET');
        $request->setLaravelSession(app('session.store'));
        $request->setUserResolver(fn() => $user);
        $next = fn($req) => response('ok');
        $response = (new EnforceBlacklist())->handle($request, $next);

        $this->assertTrue($response->isRedirect(), 'expected redirect response from blacklist middleware');
        $this->assertStringContainsString('/login', (string) $response->headers->get('Location'));
        $this->assertFalse(Auth::check());
    }

    public function test_expired_blacklist_does_not_apply(): void
    {
        $user = $this->makeUser(Role::USER);
        Blacklist::create(['user_id' => $user->id, 'created_by' => $user->id, 'reason' => 'expired', 'expires_at' => now()->subHour()]);
        $this->assertFalse($user->fresh()->isBlacklisted());
    }

    public function test_active_unexpired_blacklist_applies(): void
    {
        $user = $this->makeUser(Role::USER);
        Blacklist::create(['user_id' => $user->id, 'created_by' => $user->id, 'reason' => 'active', 'expires_at' => now()->addDays(7)]);
        $this->assertTrue($user->fresh()->isBlacklisted());
    }
}
