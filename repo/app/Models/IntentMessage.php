<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\EnforcesTenantReferences;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntentMessage extends Model
{
    use BelongsToTenant, EnforcesTenantReferences;

    public static array $tenantScopedRefs = [
        'intent_id' => Intent::class,
        'sender_id' => User::class,
    ];

    protected $fillable = ['tenant_id','intent_id','sender_id','body','delivered_at','read_at'];

    protected function casts(): array
    {
        return [
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function intent(): BelongsTo { return $this->belongsTo(Intent::class); }
    public function sender(): BelongsTo { return $this->belongsTo(User::class, 'sender_id'); }
}
