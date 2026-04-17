<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('action', 64)->index();
            $t->string('subject_type', 64)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->json('data')->nullable();
            $t->string('ip', 64)->nullable();
            $t->string('trace_id', 64)->nullable()->index();
            $t->timestamps();
            $t->index(['subject_type','subject_id']);
        });

        Schema::create('data_imports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('source', 64); // csv | db | api
            $t->string('origin', 255); // filename / endpoint
            $t->string('fingerprint', 128)->index();
            $t->string('status', 16)->default('pending'); // pending|running|completed|failed
            $t->unsignedInteger('rows_total')->default(0);
            $t->unsignedInteger('rows_imported')->default(0);
            $t->unsignedInteger('rows_deduped')->default(0);
            $t->unsignedInteger('rows_dropped')->default(0);
            $t->unsignedInteger('rows_imputed')->default(0);
            $t->unsignedInteger('rows_outliers')->default(0);
            $t->string('version_tag', 32);
            $t->timestamp('retained_until');
            $t->text('error')->nullable();
            $t->timestamps();
        });

        Schema::create('data_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('data_import_id')->constrained('data_imports')->cascadeOnDelete();
            $t->string('content_fingerprint', 128)->index();
            $t->string('category', 64)->index();
            $t->json('payload');
            $t->float('metric_value')->nullable();
            $t->float('z_score')->nullable();
            $t->boolean('is_outlier')->default(false);
            $t->boolean('was_imputed')->default(false);
            $t->float('decay_weight')->default(1.0);
            $t->timestamp('event_at')->nullable();
            $t->timestamps();
        });

        Schema::create('exposures', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $t->date('bucket_date');
            $t->unsignedInteger('count')->default(0);
            $t->timestamps();
            $t->unique(['user_id','project_id','bucket_date']);
        });

        Schema::create('rec_feedback', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $t->string('event', 16); // click|favorite|intent|dismiss
            $t->float('weight')->default(1.0);
            $t->timestamps();
            $t->index(['user_id','created_at']);
        });

        Schema::create('metrics', function (Blueprint $t) {
            $t->id();
            $t->string('name', 64)->index();
            $t->string('tags', 255)->nullable();
            $t->double('value');
            $t->timestamp('recorded_at')->index();
            $t->timestamps();
        });

        Schema::create('alert_events', function (Blueprint $t) {
            $t->id();
            $t->string('rule', 64);
            $t->string('severity', 16);
            $t->text('message');
            $t->json('context')->nullable();
            $t->timestamp('triggered_at');
            $t->timestamps();
        });

        Schema::create('config_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('config_key', 64);
            $t->text('old_value')->nullable();
            $t->text('new_value')->nullable();
            $t->string('trace_id', 64)->nullable();
            $t->timestamps();
        });

        Schema::create('device_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('session_id', 64)->nullable()->index();
            $t->string('ip', 64)->nullable();
            $t->string('user_agent', 512)->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->boolean('revoked')->default(false);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_sessions');
        Schema::dropIfExists('config_changes');
        Schema::dropIfExists('alert_events');
        Schema::dropIfExists('metrics');
        Schema::dropIfExists('rec_feedback');
        Schema::dropIfExists('exposures');
        Schema::dropIfExists('data_records');
        Schema::dropIfExists('data_imports');
        Schema::dropIfExists('audit_logs');
    }
};
