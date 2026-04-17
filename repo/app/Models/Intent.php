<?php

namespace App\Models;

use App\Enums\IntentStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\EnforcesTenantReferences;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Intent extends Model
{
    use BelongsToTenant, EnforcesTenantReferences;

    public static array $tenantScopedRefs = [
        'user_id' => User::class,
        'project_id' => Project::class,
    ];

    protected $fillable = [
        'tenant_id','user_id','project_id','status','note','outcome_note',
        'submitted_at','first_response_at','closed_at','withdrawn_at','handling_time_seconds',
    ];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'first_response_at' => 'datetime',
            'closed_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
    public function messages(): HasMany { return $this->hasMany(IntentMessage::class); }

    public function isActive(): bool { return in_array($this->status, IntentStatus::ACTIVE, true); }
    public function isTerminal(): bool { return in_array($this->status, IntentStatus::TERMINAL, true); }

    public function markResponded(): void
    {
        if (!$this->first_response_at) {
            $this->first_response_at = now();
            $this->save();
        }
    }

    public function close(string $status, ?string $note = null): void
    {
        $this->status = $status;
        $this->outcome_note = $note;
        $this->closed_at = now();
        $this->handling_time_seconds = $this->submitted_at
            ? (int) $this->submitted_at->diffInSeconds(now())
            : null;
        $this->save();
    }
}
