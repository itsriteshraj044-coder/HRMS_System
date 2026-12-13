<?php

namespace Tests\Feature\Tenancy;

use App\Models\Permission;
use App\Models\Role;
use App\Services\Access\PermissionMatcher;
use App\Services\Access\RoleTemplateSynchronizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleTemplateTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_matcher_supports_wildcards_exclusions_and_widest_scope(): void
    {
        $keys = ['employees.view', 'employees.create', 'leave.view', 'leave.approve', 'company.ownership.transfer'];
        $m = new PermissionMatcher;

        $this->assertSame(['employees.create' => 'all', 'employees.view' => 'all'], $m->resolve([['employees.*', 'all']], $keys));
        $this->assertSame(['employees.view' => 'all', 'leave.view' => 'all'], $m->resolve([['*.view', 'all']], $keys));
        $this->assertArrayNotHasKey('company.ownership.transfer', $m->resolve([['*', 'all'], ['!company.ownership.transfer', null]], $keys));
        $this->assertSame(['employees.view' => 'branch'], $m->resolve([['employees.view', 'branch'], ['employees.view', 'own']], $keys));
        $this->assertSame([], $m->resolve([['employees.view.extra', 'all']], $keys));
    }

    public function test_owner_has_every_tenant_permission_and_admin_cannot_transfer_ownership(): void
    {
        $tenant = $this->tenant();
        $tenantPermissionCount = Permission::where('guard', 'tenant')->count();

        $this->asTenant($tenant, function () use ($tenantPermissionCount) {
            $owner = Role::where('key', 'owner')->with('permissions')->first();
            $admin = Role::where('key', 'company_admin')->with('permissions')->first();

            $this->assertCount($tenantPermissionCount, $owner->permissions);
            $this->assertContains('company.ownership.transfer', $owner->permissions->pluck('key'));
            $this->assertNotContains('company.ownership.transfer', $admin->permissions->pluck('key'));
            $this->assertCount($tenantPermissionCount - 1, $admin->permissions);
        });
    }

    public function test_platform_roles_are_global_and_super_admin_has_all_platform_permissions(): void
    {
        $roles = Role::withoutTenancy()->where('guard', 'platform')->with('permissions')->get()->keyBy('key');

        $this->assertEqualsCanonicalizing(['super_admin', 'support_admin', 'billing_admin'], $roles->keys()->all());
        $this->assertTrue($roles->every(fn ($r) => $r->tenant_id === null));
        $this->assertCount(Permission::where('guard', 'platform')->count(), $roles['super_admin']->permissions);
        $this->assertTrue($roles['billing_admin']->permissions->pluck('key')->contains('billing.manage'));
        $this->assertFalse($roles['billing_admin']->permissions->pluck('key')->contains('tenants.delete'));
    }

    public function test_resync_adds_new_permissions_but_preserves_tenant_customisations(): void
    {
        $tenant = $this->tenant();

        // Tenant admin revokes a permission from the HR Admin role.
        $this->asTenant($tenant, function () {
            $hr = Role::where('key', 'hr_admin')->first();
            $usersInvite = Permission::where('guard', 'tenant')->where('key', 'users.invite')->first();
            $hr->permissions()->detach($usersInvite->id);
        });

        // A later release adds new permissions matching the templates "attendance.*" (HR admin) and "ess.*" (employee, own).
        $this->travel(5)->seconds();
        Permission::create(['guard' => 'tenant', 'key' => 'attendance.zz_probe', 'group' => 'attendance', 'label' => 'Probe', 'module_key' => 'attendance', 'supports_scope' => true]);
        Permission::create(['guard' => 'tenant', 'key' => 'ess.zz_probe', 'group' => 'ess', 'label' => 'Probe', 'module_key' => 'ess', 'supports_scope' => true]);

        app(RoleTemplateSynchronizer::class)->syncTenantRoles($tenant);

        $this->asTenant($tenant, function () {
            $hr = Role::where('key', 'hr_admin')->with('permissions')->first();
            $employee = Role::where('key', 'employee')->with('permissions')->first();

            $this->assertContains('attendance.zz_probe', $hr->permissions->pluck('key'));
            $this->assertNotContains('users.invite', $hr->permissions->pluck('key'), 'Revoked permission must stay revoked');

            // Scoped permissions carry the template scope.
            $this->assertSame('own', $employee->permissions->firstWhere('key', 'ess.zz_probe')->pivot->scope);
        });
    }
}
