<?php

namespace App\Livewire\Auth;

use App\Models\AuditLog;
use App\Models\DeviceSession;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Sessions extends Component
{
    public function revoke(int $id)
    {
        $sess = DeviceSession::where('user_id', Auth::id())->findOrFail($id);
        $sess->update(['revoked' => true]);
        AuditLog::record('session.revoked', $sess);
    }

    public function render()
    {
        return view('livewire.auth.sessions', [
            'sessions' => DeviceSession::where('user_id', Auth::id())->orderByDesc('last_seen_at')->limit(20)->get(),
            'current' => session()->getId(),
        ]);
    }
}
