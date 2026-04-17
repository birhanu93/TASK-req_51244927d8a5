<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 64)->unique();
            $t->string('name', 128);
            $t->boolean('is_active')->default(true);
            $t->json('settings')->nullable();
            $t->timestamps();
        });

        // Insert default tenant so existing rows can backfill to a valid FK.
        DB::table('tenants')->insert([
            'id' => 1,
            'slug' => 'default',
            'name' => 'Default Tenant',
            'is_active' => true,
            'settings' => json_encode(['recommender_enabled' => true]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['users','projects','intents','intent_messages','data_imports','data_records','favorites','follows','user_blocks','blacklists','device_sessions','audit_logs','rec_feedback','exposures'] as $table) {
            if (!Schema::hasTable($table)) continue;
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->unsignedBigInteger('tenant_id')->default(1)->after('id');
                $t->index('tenant_id');
            });
        }
    }

    public function down(): void
    {
        foreach (['users','projects','intents','intent_messages','data_imports','data_records','favorites','follows','user_blocks','blacklists','device_sessions','audit_logs','rec_feedback','exposures'] as $table) {
            if (!Schema::hasTable($table)) continue;
            Schema::table($table, function (Blueprint $t) {
                $t->dropIndex([$t->getTable().'_tenant_id_index']);
                $t->dropColumn('tenant_id');
            });
        }
        Schema::dropIfExists('tenants');
    }
};
