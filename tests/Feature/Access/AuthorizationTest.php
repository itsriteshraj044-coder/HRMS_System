<?php

namespace Tests\Feature\Access;

use App\Models\Permission;
use App\Models\Role;
use App\Models\TenantMembership;
use App\Services\Access\RoleTemplateSynchronizer;
use App\Services\Access\TenantAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_admin_pages_require_the_matching_permission(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $employee = $this->member($tenant, ['employee']);
        $hr = $this->member($tenant, ['hr_admin']);

        foreach (['/t/acme/members', '/t/acme/members/invite', '/t/acme/roles', '/t/acme/roles/create', '/t/acme/settings/security'] as $url) {
            $this->actingAsMember($employee, $tenant)->get($url)->assertForbidden();
        }

        $this->actingAsMember($hr, $tenant);
        $this->get('/t/acme/members')->assertOk();
        $this->get('/t/acme/members/invite')->assertOk();
        $this->get('/t/acme/roles')->assertOk();
        $this->get('/t/acme/roles/create')->assertForbidden(); // hr_admin: roles.view only
        $this->get('/t/acme/settings/security')->assertForbidden();
    }

    public function test_navigation_hides_items_the_user_cannot_access(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $employee = $this->member($tenant, ['employee']);

        $this->actingAsMember($employee, $tenant)->get('/t/acme/dashboard')
            ->assertOk()
            ->assertDontSee(route('tenant.members.index', ['tenant' => 'acme']))
            ->assertDontSee(route('tenant.roles.index', ['tenant' => 'acme']))
            ->assertSee(route('tenant.account.security', ['tenant' => 'acme']));
    }

    public function test_permissions_from_one_tenant_never_apply_in_another(): void
    {
        $acme = $this->tenant(['slug' => 'acme']);
        $rival = $this->tenant(['slug' => 'rival']);
        $user = $this->member($acme, ['owner']);
        $this->member($rival, ['employee'], ['email' => $user->email]);

        $access = app(TenantAccess::class);
        $this->assertTrue($access->allows($user, 'users.manage', $acme));
        $this->assertFalse($access->allows($user, 'users.manage', $rival));

        // Logged into Rival as an employee: Acme ownership grants nothing.
        $this->actingAsMember($user, $rival)->get('/t/rival/members')->assertForbidden();
    }

    public function test_foreign_role_pivot_rows_grant_nothing(): void
    {
        $acme = $this->tenant(['slug' => 'acme']);
        $rival = $this->tenant(['slug' => 'rival']);
        $user = $this->member($acme, ['employee']);

        // Simulate a corrupted / malicious pivot linking an Acme membership to Rival's Owner role.
        $membershipId = $this->context()->bypass(fn () => TenantMembership::withoutTenancy()->where('tenant_id', $acme->id)->where('user_id', $user->id)->value('id'));
        $rivalOwner = $this->context()->bypass(fn () => Role::withoutTenancy()->where('tenant_id', $rival->id)->where('key', 'owner')->value('id'));
        DB::table('membership_roles')->insert(['membership_id' => $membershipId, 'role_id' => $rivalOwner]);

        $this->assertFalse(app(TenantAccess::class)->allows($user, 'users.manage', $acme));
        $this->actingAsMember($user, $acme)->get('/t/acme/members')->assertForbidden();
    }

    public function test_widest_scope_wins_across_roles_and_inactive_membership_has_no_permissions(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);

        $user = $this->member($tenant, ['employee', 'department_head']);
        $access = app(TenantAccess::class);
        $this->assertSame('department', $access->scope($user, 'employees.view', $tenant));

        $this->context()->bypass(fn () => TenantMembership::withoutTenancy()->where('user_id', $user->id)->update(['status' => 'suspended']));
        $access->flush();
        $this->assertSame([], $access->permissions($user, $tenant));
    }

    public function test_gate_only_resolves_catalogue_permissions_for_the_right_identity(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $owner = $this->member($tenant, ['owner']);
        $admin = $this->platformAdmin('billing_admin');

        $this->asTenant($tenant, function () use ($owner, $admin) {
            $this->assertTrue(Gate::forUser($owner)->allows('users.manage'));
            // Tenant owners never hold platform permissions, even with a matching key.
            $this->assertFalse(Gate::forUser($owner)->allows('tenants.create'));
            $this->assertFalse(Gate::forUser($owner)->allows('billing.manage'));

            $this->assertTrue(Gate::forUser($admin)->allows('billing.manage'));
            $this->assertFalse(Gate::forUser($admin)->allows('tenants.delete'));
            // Platform admins hold no tenant permissions.
            $this->assertFalse(Gate::forUser($admin)->allows('users.manage'));
        });
    }
}
