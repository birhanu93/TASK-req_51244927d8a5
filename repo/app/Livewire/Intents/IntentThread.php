<?php

namespace App\Livewire\Intents;

use App\Enums\IntentStatus;
use App\Models\AuditLog;
use App\Models\Intent;
use App\Models\IntentMessage;
use App\Models\User;
use App\Services\UserBlocks\UserBlockService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;

#[Layout('layouts.app')]
class IntentThread extends Component
{
    public Intent $intent;
    public string $body = '';
    public ?string $blockReason = '';

    public function mount(int $id)
    {
        $this->intent = Intent::with(['project.owner','user','messages.sender'])->findOrFail($id);
        $this->authorize('view', $this->intent);
        $this->markDeliveredAndRead();
    }

    protected function markDeliveredAndRead(): void
    {
        $me = Auth::id();
        IntentMessage::where('intent_id', $this->intent->id)
            ->where('sender_id', '!=', $me)
            ->whereNull('delivered_at')
            ->update(['delivered_at' => now()]);
        IntentMessage::where('intent_id', $this->intent->id)
            ->where('sender_id', '!=', $me)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function send()
    {
        $this->validate(['body' => ['required', 'string', 'max:4000']]);

        if (!Auth::user()->can('message', $this->intent)) {
            throw ValidationException::withMessages(['body' => 'Messaging not allowed (closed or blocked).']);
        }

        $msg = IntentMessage::create([
            'intent_id' => $this->intent->id,
            'sender_id' => Auth::id(),
            'body' => $this->body,
            'delivered_at' => now(),
        ]);

        if (Auth::id() !== $this->intent->user_id) {
            $this->intent->markResponded();
        }

        AuditLog::record('intent.message_sent', $msg);
        $this->body = '';
        $this->intent->refresh()->load('messages.sender');
    }

    public function block(UserBlockService $blocks)
    {
        $counterId = $this->intent->user_id === Auth::id() ? $this->intent->project->owner_id : $this->intent->user_id;
        $target = User::findOrFail($counterId);
        // Delegates to the same service used by POST /api/users/{id}/block so
        // policy, tenant isolation, and audit trail stay in lockstep across
        // surfaces.
        $blocks->block(Auth::user(), $target, $this->blockReason ?: null);
        session()->flash('status', 'User blocked. You will no longer see or message them.');
        return redirect()->route('intents.mine');
    }

    public function withdraw()
    {
        $this->authorize('withdraw', $this->intent);
        $this->intent->update([
            'status' => IntentStatus::WITHDRAWN,
            'withdrawn_at' => now(),
        ]);
        AuditLog::record('intent.withdrawn', $this->intent);
        return redirect()->route('intents.mine');
    }

    public function render()
    {
        return view('livewire.intents.intent-thread', [
            'messages' => $this->intent->messages()->with('sender')->orderBy('created_at')->get(),
            'canMessage' => Auth::user()->can('message', $this->intent),
        ]);
    }
}
