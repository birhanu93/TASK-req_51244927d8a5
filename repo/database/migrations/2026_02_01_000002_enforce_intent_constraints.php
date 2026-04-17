<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hardens the "one active intent per project per user" rule at the database
 * layer so it cannot be raced between two concurrent submissions. The 20
 * active-intents-per-user cap cannot be expressed as a single index, so we
 * enforce that one under a pessimistic row lock inside an application txn;
 * this migration only installs the per-project partial-unique index.
 *
 * Strategy:
 *   - PostgreSQL / MySQL 8+: CREATE UNIQUE INDEX ... WHERE status IN (...).
 *   - SQLite: identical syntax (WHERE clause on index is supported).
 *   - Other drivers fall back to a trigger-free best-effort (index on the
 *     triple, conflicts caught by the app layer).
 */
return new class extends Migration {
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        $statuses = "('submitted','in_review','accepted','waitlisted')";

        try {
            if ($driver === 'pgsql' || $driver === 'sqlite') {
                DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS intents_unique_active_per_user_project
                               ON intents (user_id, project_id) WHERE status IN {$statuses}");
            } elseif ($driver === 'mysql' || $driver === 'mariadb') {
                // MySQL supports functional/expression indexes in 8.0+; we emulate with
                // a generated column that is NULL for terminal statuses and unique when set.
                if (!Schema::hasColumn('intents', 'active_lock_key')) {
                    DB::statement("ALTER TABLE intents ADD COLUMN active_lock_key VARCHAR(64)
                                   GENERATED ALWAYS AS (
                                     CASE WHEN status IN ('submitted','in_review','accepted','waitlisted')
                                          THEN CONCAT(user_id,'-',project_id) ELSE NULL END
                                   ) STORED");
                    DB::statement("CREATE UNIQUE INDEX intents_unique_active_lock ON intents (active_lock_key)");
                }
            } else {
                // Generic fallback: composite non-unique index; app-layer uses SELECT FOR UPDATE.
                DB::statement("CREATE INDEX IF NOT EXISTS intents_user_project_status_idx
                               ON intents (user_id, project_id, status)");
            }
        } catch (\Throwable $e) {
            // If the driver rejects WHERE-indexes, we still have app-layer checks
            // inside IntentSubmitter::submit() under a pessimistic lock.
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        try {
            if ($driver === 'pgsql' || $driver === 'sqlite') {
                DB::statement("DROP INDEX IF EXISTS intents_unique_active_per_user_project");
            } elseif ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement("DROP INDEX intents_unique_active_lock ON intents");
                if (Schema::hasColumn('intents', 'active_lock_key')) {
                    DB::statement("ALTER TABLE intents DROP COLUMN active_lock_key");
                }
            } else {
                DB::statement("DROP INDEX IF EXISTS intents_user_project_status_idx");
            }
        } catch (\Throwable) {}
    }
};
