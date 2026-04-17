<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Belt & braces: at save time, verify that every tenant-scoped foreign key
 * the model carries references a row in the same tenant. This closes the
 * window on SQLite (where composite FKs cannot be added via ALTER TABLE) and
 * acts as defence-in-depth on PostgreSQL/MySQL where the equivalent is also
 * enforced by composite FKs.
 *
 * A per-model static property `$tenantScopedRefs` declares which columns
 * point at which tables: `[ 'user_id' => \App\Models\User::class, ... ]`.
 * Models without the property simply skip the check.
 */
trait EnforcesTenantReferences
{
    public static function bootEnforcesTenantReferences(): void
    {
        $check = function (Model $model) {
            $refs = property_exists($model, 'tenantScopedRefs')
                ? ($model::$tenantScopedRefs ?? [])
                : [];
            if (!$refs || empty($model->tenant_id)) return;

            foreach ($refs as $column => $relatedClass) {
                $value = $model->{$column} ?? null;
                if (!$value) continue;
                /** @var \Illuminate\Database\Eloquent\Model $relatedClass */
                $related = $relatedClass::query()->withoutTenantScope()
                    ->select(['id','tenant_id'])->find($value);
                if (!$related) continue; // FK integrity is the DB's job.
                if ((int) $related->tenant_id !== (int) $model->tenant_id) {
                    throw new \DomainException(sprintf(
                        'Cross-tenant reference rejected on %s.%s: row %d lives in tenant %d, this model is tenant %d.',
                        class_basename($model), $column, $value, $related->tenant_id, $model->tenant_id
                    ));
                }
            }
        };
        // `creating` / `updating` fire *after* the BelongsToTenant trait's
        // creating hook has populated tenant_id, so this check is never
        // skipped for empty tenant_id on newly-created rows.
        static::creating($check);
        static::updating($check);
    }
}
