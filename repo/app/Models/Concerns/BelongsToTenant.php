<?php

namespace App\Models\Concerns;

use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder) {
            $ctx = app(TenantContext::class);
            if ($ctx->id() !== null) {
                $builder->where($builder->getModel()->getTable() . '.tenant_id', $ctx->id());
            }
        });

        static::creating(function (Model $model) {
            if (empty($model->tenant_id)) {
                $ctx = app(TenantContext::class);
                $model->tenant_id = $ctx->id() ?? 1;
            }
        });
    }

    public function scopeWithoutTenantScope(Builder $q): Builder
    {
        return $q->withoutGlobalScope('tenant');
    }
}
