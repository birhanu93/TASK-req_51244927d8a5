<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $t->string('title');
            $t->string('category', 64)->index();
            $t->text('description');
            $t->string('status', 16)->default('open')->index(); // open|closed|archived
            $t->unsignedInteger('capacity')->default(0); // 0 = unlimited
            $t->unsignedInteger('popularity_score')->default(0)->index();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->index(['status','category']);
        });
    }

    public function down(): void { Schema::dropIfExists('projects'); }
};
