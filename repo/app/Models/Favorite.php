<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\EnforcesTenantReferences;
use Illuminate\Database\Eloquent\Model;

class Favorite extends Model
{
    use BelongsToTenant, EnforcesTenantReferences;

    public static array $tenantScopedRefs = [
        'user_id' => User::class,
        'project_id' => Project::class,
    ];

    protected $fillable = ['tenant_id','user_id','project_id'];
}
