<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\EnforcesTenantReferences;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use BelongsToTenant, EnforcesTenantReferences;

    public static array $tenantScopedRefs = [
        'owner_id' => User::class,
    ];

    protected $fillable = [
        'tenant_id','owner_id','title','category','description','status','capacity',
        'popularity_score','published_at',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'capacity' => 'integer',
            'popularity_score' => 'integer',
        ];
    }

    public function owner(): BelongsTo { return $this->belongsTo(User::class, 'owner_id'); }
    public function intents(): HasMany { return $this->hasMany(Intent::class); }

    public function activeIntentCount(): int
    {
        return $this->intents()->whereIn('status', \App\Enums\IntentStatus::ACTIVE)->count();
    }

    public function hasCapacity(): bool
    {
        return $this->capacity === 0 || $this->activeIntentCount() < $this->capacity;
    }
}
