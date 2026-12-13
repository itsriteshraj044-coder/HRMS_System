<?php

namespace Tests\Feature\Access;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function perm(string $key, string $guard = 'tenant'): Permission
    {
        return Permission::where('guard', $guard)->where('key', $key)->firstOrFail();
    }

    public function test_owner_creates_custom_role_through_the_permission_matrix(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $view = $this->perm('users.view');
        $audit = $this->perm('audit.view');

        $this->actingAsMember($owner, $result->tenant)->get('/t/acme/roles/create')->assertOk()->assertSee('users.view');

        $response = $this->post('/t/acme/roles', [
            'name' => 'People Ops Viewer',
            'description' => 'Read-only people access',
            'permissions' => [
                $view->id => ['enabled' => '1', 'scope' => 'all'],
                $audit->id => ['enabled' => '1'],
                $this->perm('users.invite')->id => ['enabled' => '0'],
            ],
        ]);

        $role = $this->asTenant($result->tenant, fn () => Role::where('name', 'People Ops Viewer')->with('permissions')->firstOrFail());
        $response->assertRedirect(route('tenant.roles.show', ['tenant' => 'acme', 'role' => $role->id]));
        $this->assertFalse($role->is_system);
        $this->assertStringStartsWith('custom_', $role->key);
        $this->assertEqualsCanonicalizing(['users.view', 'audit.view'], $role->permissions->pluck('key')->all());
        $this->assertTrue($this->asTenant($result->tenant, fn () => AuditLog::where('event', 'role.created')->exists()));
    }

    public function test_platform_permission_ids_cannot_be_injected_into_a_tenant_role(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $platformPerm = $this->perm('tenants.delete', 'platform');

        $this->actingAsMember($owner, $result->tenant)
            ->post('/t/acme/roles', ['name' => 'Sneaky', 'permissions' => [$platformPerm->id => ['enabled' => '1']]])
            ->assertSessionHasErrors('permissions');

        $this->assertFalse($this->asTenant($result->tenant, fn () => Role::where('name', 'Sneaky')->exists()));
    }

    public function test_invalid_scope_is_rejected(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $scoped = Permission::where('guard', 'tenant')->where('key', 'employees.view')->firstOrFail();

        $this->actingAsMember($owner, $result->tenant)
            ->post('/t/acme/roles', ['name' => 'Bad scope', 'permissions' => [$scoped->id => ['enabled' => '1', 'scope' => 'galaxy']]])
            ->assertSessionHasErrors('permissions.'.$scoped->id.'.scope');
    }

    public function test_owner_role_is_immutable_and_system_roles_cannot_be_deleted(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        [$ownerRole, $hrRole] = $this->asTenant($result->tenant, fn () => [Role::where('key', 'owner')->first(), Role::where('key', 'hr_admin')->first()]);
        $this->actingAsMember($owner, $result->tenant);

        $this->get("/t/acme/roles/{$ownerRole->id}/edit")->assertRedirect(route('tenant.roles.show', ['tenant' => 'acme', 'role' => $ownerRole->id]));
        $this->put("/t/acme/roles/{$ownerRole->id}", ['name' => 'Owner', 'permissions' => []])->assertForbidden();
        $this->delete("/t/acme/roles/{$hrRole->id}")->assertSessionHasErrors('role');

        $this->assertTrue($this->asTenant($result->tenant, fn () => Role::whereKey($hrRole->id)->exists()));
        $this->assertGreaterThan(0, $this->asTenant($result->tenant, fn () => $ownerRole->permissions()->count()));
    }

    public function test_system_role_permissions_can_be_adjusted(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $hrRole = $this->asTenant($result->tenant, fn () => Role::where('key', 'hr_admin')->first());

        $this->actingAsMember($owner, $result->tenant)->put("/t/acme/roles/{$hrRole->id}", [
            'name' => 'HR Administrator',
            'permissions' => [$this->perm('users.view')->id => ['enabled' => '1']],
        ])->assertRedirect();

        $this->assertSame(['users.view'], $this->asTenant($result->tenant, fn () => $hrRole->permissions()->pluck('key')->all()));
        $this->assertSame('hr_admin', $hrRole->fresh()->key);
    }

    public function test_custom_role_with_members_cannot_be_deleted_but_empty_one_can(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $this->actingAsMember($owner, $result->tenant);
        $this->post('/t/acme/roles', ['name' => 'Temp', 'permissions' => []]);
        $role = $this->asTenant($result->tenant, fn () => Role::where('name', 'Temp')->first());

        $member = $this->member($result->tenant, ['employee']);
        $membership = $member->membershipFor($result->tenant);
        $this->context()->bypass(fn () => $membership->roles()->attach($role->id));

        $this->delete("/t/acme/roles/{$role->id}")->assertSessionHasErrors('role');
        $this->context()->bypass(fn () => $membership->roles()->detach($role->id));
        $this->delete("/t/acme/roles/{$role->id}")->assertRedirect('/t/acme/roles');
        $this->assertFalse($this->asTenant($result->tenant, fn () => Role::whereKey($role->id)->exists()));
    }

    public function test_another_tenants_role_is_not_reachable(): void
    {
        $acme = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($acme);
        $rival = $this->tenant(['slug' => 'rival']);
        $rivalRole = $this->asTenant($rival, fn () => Role::where('key', 'hr_admin')->first());
        $platformRole = $this->context()->bypass(fn () => Role::withoutTenancy()->where('guard', 'platform')->first());

        $this->actingAsMember($owner, $acme->tenant);
        foreach ([$rivalRole->id, $platformRole->id] as $id) {
            $this->get("/t/acme/roles/{$id}")->assertNotFound();
            $this->put("/t/acme/roles/{$id}", ['name' => 'Hacked', 'permissions' => []])->assertNotFound();
            $this->delete("/t/acme/roles/{$id}")->assertNotFound();
        }
        $this->assertSame('HR Administrator', $rivalRole->fresh()->name);
    }

    public function test_role_names_are_unique_per_tenant_only(): void
    {
        $acme = $this->provision(['slug' => 'acme']);
        $rival = $this->provision(['slug' => 'rival']);
        $acmeOwner = $this->owner($acme);
        $rivalOwner = $this->owner($rival);

        $this->actingAsMember($acmeOwner, $acme->tenant)->post('/t/acme/roles', ['name' => 'Auditor X'])->assertRedirect();
        $this->post('/t/acme/roles', ['name' => 'Auditor X'])->assertSessionHasErrors('name');
        $this->actingAsMember($rivalOwner, $rival->tenant)->post('/t/rival/roles', ['name' => 'Auditor X'])->assertSessionDoesntHaveErrors();
    }
}
