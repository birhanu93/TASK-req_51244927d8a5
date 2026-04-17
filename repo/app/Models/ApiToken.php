<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ApiToken extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id','user_id','name','token_hash','abilities',
        'two_factor_verified','revoked','last_used_at','expires_at',
    ];

    protected function casts(): array
    {
        return [
            'abilities' => 'array',
            'two_factor_verified' => 'boolean',
            'revoked' => 'boolean',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public static function issue(User $user, string $name, bool $twoFactorVerified, array $abilities = ['*'], ?\DateTimeInterface $expiresAt = null): array
    {
        $plain = Str::random(48);
        $token = self::create([
            'tenant_id' => $user->tenant_id ?? 1,
            'user_id' => $user->id,
            'name' => $name,
            'token_hash' => hash('sha256', $plain),
            'abilities' => $abilities,
            'two_factor_verified' => $twoFactorVerified,
            'expires_at' => $expiresAt,
        ]);
        return [$token, $plain];
    }

    public static function findByPlain(string $plain): ?self
    {
        if ($plain === '') return null;
        return self::query()->withoutTenantScope()
            ->where('token_hash', hash('sha256', $plain))
            ->where('revoked', false)
            ->where(fn($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();
    }

    public function isTwoFactorVerified(): bool
    {
        return $this->two_factor_verified;
    }
}
