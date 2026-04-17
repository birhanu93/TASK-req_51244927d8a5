<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Exposure extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id','user_id','project_id','bucket_date','count'];

    protected function casts(): array
    {
        return ['bucket_date' => 'date'];
    }
}
