<?php

namespace App\Models;

use App\Contracts\SecuredAccount;
use App\Models\Concerns\HasAccountSecurity;
use App\Notifications\ResetPasswordNotification;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

/**
 * Master Super Admin panel identity (auth guard "platform").
 * Stored in a separate table so no tenant-side action can create one.
 */
class PlatformAdmin extends Authenticatable implements SecuredAccount
{
    use HasAccountSecurity, HasFactory, HasUlids, Notifiable;

    protected $fillable = ['name', 'email', 'password'];

    /** @var Collection<int,string>|null */
    private ?Collection $permissionKeys = null;

    /** Mirror DB defaults so freshly created models behave like loaded ones. */
    protected $attributes = [
        'is_active' => true,
        'failed_login_attempts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function authGuard(): string
    {
        return 'platform';
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token, 'platform'));
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'platform_admin_roles')
            ->withoutGlobalScope(TenantScope::class)
            ->where('roles.guard', Permission::GUARD_PLATFORM);
    }

    /** @return Collection<int,string> */
    public function permissionKeys(): Collection
    {
        return $this->permissionKeys ??= app(TenantContext::class)->bypass(fn () => Permission::query()
            ->where('permissions.guard', Permission::GUARD_PLATFORM)
            ->whereIn('permissions.id', function ($q) {
                $q->select('role_permissions.permission_id')
                    ->from('role_permissions')
                    ->join('platform_admin_roles', 'platform_admin_roles.role_id', '=', 'role_permissions.role_id')
                    ->join('roles', 'roles.id', '=', 'role_permissions.role_id')
                    ->where('roles.guard', Permission::GUARD_PLATFORM)
                    ->where('platform_admin_roles.platform_admin_id', $this->getKey());
            })
            ->pluck('key'));
    }

    public function hasPlatformPermission(string $key): bool
    {
        return $this->is_active && $this->permissionKeys()->contains($key);
    }

    public function flushPermissionCache(): void
    {
        $this->permissionKeys = null;
    }
}
