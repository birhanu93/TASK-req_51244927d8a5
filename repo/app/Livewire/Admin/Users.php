<?php

namespace App\Livewire\Admin;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Blacklist;
use App\Models\User;
use App\Services\Admin\UserAdministration;
use App\Services\Auth\RecoveryCodeManager;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Users extends Component
{
    public string $q = '';
    public string $blacklistReason = '';
    public ?array $lastIssuedCodes = null;
    public ?int $lastIssuedForUserId = null;

    public function mount() { $this->authorize('access-admin'); }

    public function setRole(int $userId, string $role)
    {
        $u = User::findOrFail($userId);
        app(UserAdministration::class)->setRole(auth()->user(), $u, $role);
    }

    public function toggleActive(int $userId)
    {
        $u = User::findOrFail($userId);
        app(UserAdministration::class)->toggleActive(auth()->user(), $u);
    }

    public function blacklist(int $userId)
    {
        $this->validate(['blacklistReason' => ['required', 'string', 'min:3', 'max:255']]);
        $u = User::findOrFail($userId);
        Blacklist::create([
            'user_id' => $u->id,
            'created_by' => auth()->id(),
            'reason' => $this->blacklistReason,
        ]);
        AuditLog::record('user.blacklisted', $u, ['reason' => $this->blacklistReason]);
        $this->blacklistReason = '';
    }

    public function unblacklist(int $userId)
    {
        Blacklist::where('user_id', $userId)->delete();
        AuditLog::record('user.unblacklisted', User::find($userId));
    }

    public function issueRecoveryCodes(int $userId): void
    {
        $target = User::findOrFail($userId);
        $result = app(RecoveryCodeManager::class)->issue(auth()->user(), $target);
        $this->lastIssuedCodes = $result['codes'];
        $this->lastIssuedForUserId = $target->id;
    }

    public function rotateRecoveryCodes(int $userId): void
    {
        $target = User::findOrFail($userId);
        $result = app(RecoveryCodeManager::class)->rotate(auth()->user(), $target);
        $this->lastIssuedCodes = $result['codes'];
        $this->lastIssuedForUserId = $target->id;
    }

    public function revokeRecoveryCodes(int $userId): void
    {
        $target = User::findOrFail($userId);
        app(RecoveryCodeManager::class)->revokeActive(auth()->user(), $target, 'admin_revoke');
        if ($this->lastIssuedForUserId === $target->id) {
            $this->lastIssuedCodes = null;
            $this->lastIssuedForUserId = null;
        }
    }

    public function render()
    {
        $users = User::when($this->q, fn($q) => $q->where(fn($qq) =>
            $qq->where('name', 'like', '%'.$this->q.'%')
                ->orWhere('email', 'like', '%'.$this->q.'%')
                ->orWhere('username', 'like', '%'.$this->q.'%')))
            ->orderBy('id')->limit(100)->get();

        $blacklistedIds = Blacklist::pluck('user_id')->all();

        return view('livewire.admin.users', [
            'users' => $users,
            'blacklistedIds' => $blacklistedIds,
            'roles' => Role::ALL,
        ]);
    }
}
