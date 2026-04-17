<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DataImport extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id','user_id','source','origin','fingerprint','status','rows_total','rows_imported',
        'rows_deduped','rows_dropped','rows_imputed','rows_outliers','version_tag',
        'retained_until','error',
    ];

    protected function casts(): array
    {
        return ['retained_until' => 'datetime'];
    }

    public function records(): HasMany { return $this->hasMany(DataRecord::class); }
}
