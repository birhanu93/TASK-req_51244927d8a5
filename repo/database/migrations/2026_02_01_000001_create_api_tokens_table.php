<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('api_tokens', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1)->index();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('name', 64);
            $t->string('token_hash', 64)->unique();
            $t->json('abilities')->nullable();
            $t->boolean('two_factor_verified')->default(false);
            $t->boolean('revoked')->default(false);
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
            $t->index(['user_id','revoked']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_tokens');
    }
};
