<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('intents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            // submitted | in_review | accepted | waitlisted | closed | withdrawn
            $t->string('status', 16)->default('submitted')->index();
            $t->text('note')->nullable();
            $t->text('outcome_note')->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('first_response_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamp('withdrawn_at')->nullable();
            $t->unsignedInteger('handling_time_seconds')->nullable();
            $t->timestamps();
            $t->index(['user_id','status']);
            $t->index(['project_id','status']);
        });
    }

    public function down(): void { Schema::dropIfExists('intents'); }
};
