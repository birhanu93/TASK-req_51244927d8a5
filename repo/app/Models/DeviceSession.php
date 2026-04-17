<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class DeviceSession extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id','user_id','session_id','ip','user_agent','last_seen_at','revoked'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime', 'revoked' => 'boolean'];
    }
}
