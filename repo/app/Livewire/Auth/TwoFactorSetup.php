<?php

namespace App\Livewire\Auth;

use App\Models\AuditLog;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use PragmaRX\Google2FA\Google2FA;

#[Layout('layouts.app')]
class TwoFactorSetup extends Component
{
    public ?string $pendingSecret = null;
    public string $code = '';
    public ?array $recoveryCodes = null;
    public ?string $qrSvg = null;

    public function mount()
    {
        if (!Auth::check()) return redirect()->route('login');
    }

    public function start()
    {
        $g2fa = new Google2FA();
        $this->pendingSecret = $g2fa->generateSecretKey();
        $issuer = config('app.name');
        $label = Auth::user()->email;
        $uri = $g2fa->getQRCodeUrl($issuer, $label, $this->pendingSecret);
        $writer = new Writer(new ImageRenderer(new RendererStyle(220), new SvgImageBackEnd()));
        $this->qrSvg = $writer->writeString($uri);
    }

    public function confirm()
    {
        $this->validate(['code' => ['required', 'digits:6'], 'pendingSecret' => ['required']]);
        $g2fa = new Google2FA();
        if (!$g2fa->verifyKey($this->pendingSecret, $this->code, 1)) {
            throw ValidationException::withMessages(['code' => 'Invalid code.']);
        }
        $user = Auth::user();
        $user->totp_secret = $this->pendingSecret;
        // Recovery codes are no longer self-issued here. The user must request
        // a batch from an admin via the /admin/users/{id}/recovery-codes flow;
        // that preserves an auditable chain and stops users from silently
        // regenerating backup credentials outside of admin oversight.
        $user->recovery_codes = null;
        $user->save();
        $this->recoveryCodes = null;
        $this->pendingSecret = null;
        $this->qrSvg = null;
        AuditLog::record('2fa.enabled', $user);
    }

    public function disable()
    {
        $user = Auth::user();
        $user->totp_secret = null;
        $user->recovery_codes = null;
        // Revoke any still-live admin-issued codes so a future 2FA re-enrolment
        // starts from a clean slate.
        app(\App\Services\Auth\RecoveryCodeManager::class)
            ->revokeActive($user, $user, 'user_disabled_2fa');
        $user->save();
        session()->put('2fa_passed', true);
        AuditLog::record('2fa.disabled', $user);
    }

    public function render() { return view('livewire.auth.two-factor-setup'); }
}
