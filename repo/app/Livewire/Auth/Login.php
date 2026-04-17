<?php

namespace App\Livewire\Auth;

use App\Models\AuditLog;
use App\Models\DeviceSession;
use App\Services\Auth\CredentialVerifier;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.guest')]
class Login extends Component
{
    public string $identifier = ''; // email or username
    public string $password = '';
    public bool $remember = false;

    public function submit(CredentialVerifier $verifier)
    {
        $this->validate([
            'identifier' => ['required', 'string', 'max:200'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        $user = $verifier->verifyForWeb($this->identifier, $this->password);

        Auth::login($user, $this->remember);
        session()->regenerate();
        session()->put('last_activity_at', time());

        DeviceSession::create([
            'tenant_id' => $user->tenant_id ?? 1,
            'user_id' => $user->id,
            'session_id' => session()->getId(),
            'ip' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 500),
            'last_seen_at' => now(),
        ]);

        if ($user->totp_secret) {
            session()->put('2fa_passed', false);
            AuditLog::record('auth.2fa_required', $user);
            return redirect()->route('2fa.challenge');
        }

        session()->put('2fa_passed', true);
        AuditLog::record('auth.login', $user);
        return redirect()->intended(route('dashboard'));
    }

    public function render() { return view('livewire.auth.login'); }
}
