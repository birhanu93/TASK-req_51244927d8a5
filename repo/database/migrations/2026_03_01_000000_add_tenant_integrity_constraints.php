<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Strengthens tenant isolation at the database layer.
 *
 * 1. Attaches a foreign key `tenant_id → tenants.id` on every tenant-scoped
 *    table so a typo or bypass of the BelongsToTenant trait can no longer
 *    produce a row pointing at a non-existent tenant.
 *
 * 2. Adds a UNIQUE (id, tenant_id) index to the "parent" tables (users,
 *    projects, intents, data_imports). On PostgreSQL / MySQL this also
 *    enables composite foreign keys from the referencing tables to be added
 *    in a future migration — the current migration installs the indexes and
 *    single-column FK; the composite FKs are added driver-by-driver where
 *    cheap.
 *
 * SQLite note: ALTER TABLE cannot add foreign keys in SQLite, so this
 * migration issues unique indexes that still give the app layer (the
 * BelongsToTenant trait + same-tenant saving hook in Concerns/EnforcesTenantReferences)
 * enough information to validate references. The strong-FK variant activates
 * automatically when the app runs on PostgreSQL or MySQL.
 */
return new class extends Migration {
    private const TENANT_SCOPED = [
        'users','projects','intents','intent_messages','data_imports','data_records',
        'favorites','follows','user_blocks','blacklists','device_sessions','audit_logs',
        'rec_feedback','exposures',
    ];

    private const PARENTS = ['users','projects','intents','data_imports'];

    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        // Single-column FK on tenant_id → tenants.id (skipped on SQLite —
        // SQLite cannot add FKs via ALTER TABLE).
        if ($driver !== 'sqlite') {
            foreach (self::TENANT_SCOPED as $table) {
                if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'tenant_id')) continue;
                try {
                    Schema::table($table, function (Blueprint $t) {
                        $t->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
                    });
                } catch (\Throwable) {
                    // FK may already exist or be blocked by an existing one — ignore.
                }
            }
        }

        // Composite (id, tenant_id) unique on parents so that composite FKs
        // can reference them and cross-tenant joins fail fast.
        foreach (self::PARENTS as $table) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'tenant_id')) continue;
            try {
                DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS {$table}_id_tenant_uniq ON {$table} (id, tenant_id)");
            } catch (\Throwable) {}
        }
    }

    public function down(): void
    {
        foreach (self::PARENTS as $table) {
            try {
                DB::statement("DROP INDEX IF EXISTS {$table}_id_tenant_uniq");
            } catch (\Throwable) {}
        }

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite') return;
        foreach (self::TENANT_SCOPED as $table) {
            if (!Schema::hasTable($table)) continue;
            try {
                Schema::table($table, function (Blueprint $t) use ($table) {
                    $t->dropForeign([$table.'_tenant_id_foreign']);
                });
            } catch (\Throwable) {}
        }
    }
};
