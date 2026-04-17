<?php

namespace App\Livewire\Auth;

use App\Models\AuditLog;
use App\Services\Auth\RecoveryCodeManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use PragmaRX\Google2FA\Google2FA;

#[Layout('layouts.guest')]
class TwoFactorChallenge extends Component
{
    public string $code = '';
    public bool $useRecovery = false;

    public function mount()
    {
        if (!Auth::check()) return redirect()->route('login');
        if (session()->get('2fa_passed')) return redirect()->route('dashboard');
    }

    public function submit()
    {
        $this->validate(['code' => ['required', 'string', 'min:6', 'max:32']]);
        $user = Auth::user();

        if ($this->useRecovery) {
            // Admin-managed, one-time-use recovery codes. RecoveryCodeManager
            // locks the row, marks it consumed, and writes its own audit entry;
            // any reuse (or code from a revoked/rotated batch) fails here.
            $ok = app(RecoveryCodeManager::class)->consume($user, (string) $this->code);
            if (!$ok) {
                AuditLog::record('auth.2fa_failed', $user, ['kind' => 'recovery']);
                throw ValidationException::withMessages(['code' => 'Invalid recovery code.']);
            }
            session()->put('2fa_passed', true);
            AuditLog::record('auth.2fa_ok', $user, ['kind' => 'recovery']);
            return redirect()->route('dashboard');
        }

        $g2fa = new Google2FA();
        if (!$g2fa->verifyKey($user->totp_secret, $this->code, 1)) {
            AuditLog::record('auth.2fa_failed', $user, ['kind' => 'totp']);
            throw ValidationException::withMessages(['code' => 'Invalid code.']);
        }

        session()->put('2fa_passed', true);
        AuditLog::record('auth.2fa_ok', $user, ['kind' => 'totp']);
        return redirect()->route('dashboard');
    }

    public function render() { return view('livewire.auth.two-factor-challenge'); }
}
