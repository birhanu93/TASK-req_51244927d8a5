<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\EnforcesTenantReferences;
use Illuminate\Database\Eloquent\Model;

class DataRecord extends Model
{
    use BelongsToTenant, EnforcesTenantReferences;

    public static array $tenantScopedRefs = [
        'data_import_id' => DataImport::class,
    ];

    protected $fillable = [
        'tenant_id','data_import_id','content_fingerprint','category','payload','metric_value',
        'z_score','is_outlier','was_imputed','decay_weight','event_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'is_outlier' => 'boolean',
            'was_imputed' => 'boolean',
            'event_at' => 'datetime',
        ];
    }
}
