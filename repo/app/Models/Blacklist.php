<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Blacklist extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id','user_id','created_by','reason','expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function scopeActiveFor($q, int $userId)
    {
        return $q->where('user_id', $userId)
            ->where(fn($x) => $x->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
