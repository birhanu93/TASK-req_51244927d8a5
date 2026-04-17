<?php

namespace App\Livewire\Intents;

use App\Enums\IntentStatus;
use App\Models\AuditLog;
use App\Models\Intent;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class MyIntents extends Component
{
    public string $filter = 'active';

    public function withdraw(int $id)
    {
        $intent = Intent::where('user_id', Auth::id())->findOrFail($id);
        $this->authorize('withdraw', $intent);
        $intent->update([
            'status' => IntentStatus::WITHDRAWN,
            'withdrawn_at' => now(),
        ]);
        AuditLog::record('intent.withdrawn', $intent);
        session()->flash('status', 'Intent withdrawn. A 30-day cooldown applies before you can submit another on this project.');
    }

    public function render()
    {
        $q = Intent::where('user_id', Auth::id())->with('project');
        if ($this->filter === 'active') $q->whereIn('status', IntentStatus::ACTIVE);
        if ($this->filter === 'terminal') $q->whereIn('status', IntentStatus::TERMINAL);

        return view('livewire.intents.my-intents', [
            'intents' => $q->orderByDesc('created_at')->get(),
            'activeCount' => Intent::where('user_id', Auth::id())->whereIn('status', IntentStatus::ACTIVE)->count(),
        ]);
    }
}
