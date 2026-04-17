<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\EnforcesTenantReferences;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserBlock extends Model
{
    use BelongsToTenant, EnforcesTenantReferences;

    public static array $tenantScopedRefs = [
        'blocker_id' => User::class,
        'blocked_id' => User::class,
    ];

    protected $fillable = ['tenant_id','blocker_id','blocked_id','reason'];

    public function blocker(): BelongsTo { return $this->belongsTo(User::class, 'blocker_id'); }
    public function blocked(): BelongsTo { return $this->belongsTo(User::class, 'blocked_id'); }

    public static function pairBlocked(int $a, int $b): bool
    {
        if ($a === $b) return false;
        return self::query()->withoutTenantScope()
            ->whereIn('blocker_id', [$a, $b])
            ->whereIn('blocked_id', [$a, $b])
            ->whereColumn('blocker_id', '!=', 'blocked_id')
            ->exists();
    }
}
