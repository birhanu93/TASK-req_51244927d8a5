<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('intent_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('intent_id')->constrained('intents')->cascadeOnDelete();
            $t->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $t->text('body');
            $t->timestamp('delivered_at')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['intent_id','created_at']);
        });
    }

    public function down(): void { Schema::dropIfExists('intent_messages'); }
};
