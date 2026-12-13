<?php

namespace Tests;

use App\Models\PlatformAdmin;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Auth\AuthArea;
use App\Services\Auth\Totp;
use App\Services\Tenancy\ProvisionResult;
use App\Services\Tenancy\TenantProvisioner;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    public const PASSWORD = 'Member-Pass-123!';

    protected function provision(array $overrides = []): ProvisionResult
    {
        $slug = $overrides['slug'] ?? 'co-'.Str::lower(Str::random(8));

        return app(TenantProvisioner::class)->provision(array_merge([
            'name' => 'Company '.$slug,
            'slug' => $slug,
            'industry_key' => 'information_technology',
            'owner_name' => 'Owner '.$slug,
            'owner_email' => "owner@{$slug}.test",
        ], $overrides));
    }

    protected function tenant(array $overrides = []): Tenant
    {
        return $this->provision($overrides)->tenant;
    }

    protected function context(): TenantContext
    {
        return app(TenantContext::class);
    }

    /** Run assertions as if inside a request for the tenant. */
    protected function asTenant(Tenant $tenant, \Closure $callback): mixed
    {
        return $this->context()->runAs($tenant, $callback);
    }

    /**
     * Create a user with an ACTIVE membership in $tenant holding the given
     * system role keys, and a known password.
     *
     * @param  list<string>  $roles
     */
    protected function member(Tenant $tenant, array $roles = ['employee'], array $attributes = [], string $status = TenantMembership::STATUS_ACTIVE): User
    {
        $user = User::query()->where('email', $attributes['email'] ?? '')->first()
            ?? User::factory()->create(array_merge(['password' => self::PASSWORD], $attributes));
        $user->forceFill(['password_changed_at' => now()])->save();

        $this->context()->bypass(function () use ($tenant, $user, $roles, $status) {
            $membership = new TenantMembership([
                'user_id' => $user->id,
                'status' => $status,
                'joined_at' => now(),
            ]);
            $membership->tenant_id = $tenant->id;
            $membership->save();

            $ids = Role::withoutTenancy()->where('tenant_id', $tenant->id)->where('guard', 'tenant')->whereIn('key', $roles)->pluck('id');
            $membership->roles()->sync($ids);
        });

        return $user->fresh();
    }

    /** Owner of a provisioned tenant with an accepted invitation and known password. */
    protected function owner(ProvisionResult $result): User
    {
        $owner = $result->owner;
        $owner->forceFill(['password' => self::PASSWORD, 'password_changed_at' => now(), 'email_verified_at' => now()])->save();
        $this->context()->bypass(fn () => $result->ownerMembership->forceFill(['status' => 'active', 'joined_at' => now()])->save());

        return $owner->fresh();
    }

    /** Authenticate as a tenant user bound to $tenant (what a real login does). */
    protected function actingAsMember(User $user, Tenant $tenant): static
    {
        return $this->actingAs($user, 'web')->withSession([AuthArea::SESSION_TENANT_KEY => $tenant->id]);
    }

    protected function platformAdmin(string $role = 'super_admin', bool $withMfa = true): PlatformAdmin
    {
        $admin = PlatformAdmin::factory()->create(['password' => self::PASSWORD]);
        $admin->forceFill(['password_changed_at' => now()])->save();
        $roleId = $this->context()->bypass(fn () => Role::withoutTenancy()->where('guard', 'platform')->where('key', $role)->value('id'));
        $admin->roles()->attach($roleId);

        if ($withMfa) {
            $admin->forceFill(['mfa_secret' => app(Totp::class)->generateSecret(), 'mfa_enabled_at' => now()])->save();
        }

        return $admin->fresh();
    }

    /** Current valid TOTP for a secret, optionally offset by N steps. */
    protected function totp(string $secret, int $offset = 0): string
    {
        $totp = app(Totp::class);

        return $totp->codeAt($secret, $totp->timestep() + $offset);
    }

    protected function enableMfa(User|PlatformAdmin $account): string
    {
        $secret = app(Totp::class)->generateSecret();
        $account->forceFill(['mfa_secret' => $secret, 'mfa_enabled_at' => now(), 'mfa_last_used_step' => null])->save();

        return $secret;
    }
}
