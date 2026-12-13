<?php

namespace App\Models;

use App\Contracts\SecuredAccount;
use App\Models\Concerns\HasAccountSecurity;
use App\Notifications\ResetPasswordNotification;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantScope;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Global login identity for tenant-side people (company owners, HR,
 * managers, employees). Tenant access is granted only via memberships.
 */
class User extends Authenticatable implements SecuredAccount
{
    /** @use HasFactory<UserFactory> */
    use HasAccountSecurity, HasApiTokens, HasFactory, HasUlids, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'locale',
        'timezone',
    ];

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
        return 'web';
    }

    /** Memberships across all tenants — platform/identity code only. */
    public function memberships(): HasMany
    {
        return $this->hasMany(TenantMembership::class)->withoutGlobalScope(TenantScope::class);
    }

    /** Membership (any status) in the given tenant, or null. */
    public function membershipFor(Tenant $tenant): ?TenantMembership
    {
        return app(TenantContext::class)->bypass(fn () => TenantMembership::withoutTenancy()
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $this->getKey())
            ->first());
    }

    /**
     * Password reset links are sent by the tenant flow with the tenant slug;
     * see App\Http\Controllers\Auth\PasswordResetLinkController.
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token, 'tenant', app(TenantContext::class)->get()));
    }
}
