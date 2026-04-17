<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id','user_id','action','subject_type','subject_id','data','ip','trace_id'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public static function record(string $action, $subject = null, array $data = [], ?int $userId = null): self
    {
        $req = request();
        $user = $req?->user();
        $tenantId = app(TenantContext::class)->id()
            ?? ($user->tenant_id ?? null)
            ?? ($subject->tenant_id ?? null)
            ?? 1;

        return self::create([
            'tenant_id' => $tenantId,
            'user_id' => $userId ?? optional($user)->id,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->id,
            'data' => $data,
            'ip' => $req?->ip(),
            'trace_id' => app()->bound('trace.id') ? app('trace.id') : null,
        ]);
    }
}
