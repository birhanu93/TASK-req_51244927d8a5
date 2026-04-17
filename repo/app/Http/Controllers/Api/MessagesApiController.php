<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Intent;
use App\Models\IntentMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MessagesApiController extends Controller
{
    public function index(Request $request, int $intentId): JsonResponse
    {
        $intent = Intent::findOrFail($intentId);
        if (!$request->user()->can('view', $intent)) abort(403);

        $me = $request->user()->id;
        // Mark delivered/read from the caller's perspective.
        IntentMessage::where('intent_id', $intent->id)
            ->where('sender_id', '!=', $me)
            ->whereNull('delivered_at')->update(['delivered_at' => now()]);
        IntentMessage::where('intent_id', $intent->id)
            ->where('sender_id', '!=', $me)
            ->whereNull('read_at')->update(['read_at' => now()]);

        $messages = IntentMessage::with('sender:id,name')
            ->where('intent_id', $intent->id)->orderBy('created_at')->get()
            ->map(fn($m) => [
                'id' => $m->id,
                'body' => $m->body,
                'sender' => ['id' => $m->sender_id, 'name' => $m->sender?->name],
                'delivered_at' => $m->delivered_at?->toIso8601String(),
                'read_at' => $m->read_at?->toIso8601String(),
                'created_at' => $m->created_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $messages]);
    }

    public function store(Request $request, int $intentId): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        $intent = Intent::findOrFail($intentId);
        if (!$request->user()->can('message', $intent)) {
            abort(403, 'Messaging not allowed on this intent (blocked or closed).');
        }

        $msg = IntentMessage::create([
            'intent_id' => $intent->id,
            'sender_id' => $request->user()->id,
            'body' => $data['body'],
            'delivered_at' => now(),
        ]);
        if ($request->user()->id !== $intent->user_id) {
            $intent->markResponded();
        }
        AuditLog::record('intent.message_sent', $msg);

        return response()->json(['data' => [
            'id' => $msg->id,
            'body' => $msg->body,
            'delivered_at' => $msg->delivered_at?->toIso8601String(),
            'read_at' => $msg->read_at?->toIso8601String(),
        ]], 201);
    }
}
