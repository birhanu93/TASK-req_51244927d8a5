<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable, BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'name', 'username', 'email', 'password', 'role', 'is_active',
        'totp_secret', 'recovery_codes', 'password_changed_at',
        'failed_login_count', 'locked_until', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token', 'totp_secret', 'recovery_codes'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'password_changed_at' => 'datetime',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'totp_secret' => 'encrypted',
            'recovery_codes' => 'encrypted:array',
        ];
    }

    public function isAdmin(): bool { return $this->role === Role::ADMIN; }
    public function isEditor(): bool { return $this->role === Role::EDITOR; }
    public function isAuthor(): bool { return $this->role === Role::AUTHOR; }
    public function canManageProjects(): bool { return in_array($this->role, [Role::ADMIN, Role::EDITOR, Role::AUTHOR], true); }
    public function isLocked(): bool { return $this->locked_until && $this->locked_until->isFuture(); }

    public function tenant(): BelongsTo { return $this->belongsTo(Tenant::class); }
    public function projects(): HasMany { return $this->hasMany(Project::class, 'owner_id'); }
    public function intents(): HasMany { return $this->hasMany(Intent::class); }
    public function favorites(): HasMany { return $this->hasMany(Favorite::class); }
    public function follows(): HasMany { return $this->hasMany(Follow::class); }
    public function outgoingBlocks(): HasMany { return $this->hasMany(UserBlock::class, 'blocker_id'); }
    public function incomingBlocks(): HasMany { return $this->hasMany(UserBlock::class, 'blocked_id'); }

    public function hasBlocked(int $otherUserId): bool
    {
        return UserBlock::where('blocker_id', $this->id)->where('blocked_id', $otherUserId)->exists();
    }

    public function isBlockedBy(int $otherUserId): bool
    {
        return UserBlock::where('blocker_id', $otherUserId)->where('blocked_id', $this->id)->exists();
    }

    public function isBlacklisted(): bool
    {
        return \App\Support\BlacklistGuard::isBlacklisted($this);
    }

    public function maskedEmail(): string
    {
        [$local, $domain] = array_pad(explode('@', (string) $this->email), 2, '');
        if (!$domain) return $this->email;
        $visible = substr($local, 0, 1);
        return $visible . str_repeat('*', max(1, strlen($local) - 1)) . '@' . $domain;
    }
}
