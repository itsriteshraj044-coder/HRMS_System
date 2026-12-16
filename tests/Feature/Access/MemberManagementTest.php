<?php

namespace Tests\Feature\Access;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function roleId($tenant, string $key): int
    {
        return $this->asTenant($tenant, fn () => Role::where('key', $key)->value('id'));
    }

    public function test_admin_adds_a_member_with_a_temporary_password_they_must_change(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);

        $this->actingAsMember($owner, $result->tenant)->post('/t/acme/members', [
            'name' => 'Grace Hopper', 'email' => 'Grace@Acme.test', 'roles' => [$this->roleId($result->tenant, 'hr_manager')],
            'password' => 'Temporary-1952!', 'password_confirmation' => 'Temporary-1952!',
        ])->assertRedirect('/t/acme/members');

        $grace = User::where('email', 'grace@acme.test')->firstOrFail();
        $membership = $grace->membershipFor($result->tenant);
        $this->assertSame(TenantMembership::STATUS_ACTIVE, $membership->status);
        $this->assertTrue($grace->mustChangePassword());
        $this->assertSame(['hr_manager'], $this->context()->bypass(fn () => $membership->roles()->pluck('key')->all()));

        $this->post('/t/acme/logout');
        $this->post('/t/acme/login', ['email' => 'grace@acme.test', 'password' => 'Temporary-1952!'])->assertRedirect('/t/acme/dashboard');
        $this->assertAuthenticatedAs($grace->fresh(), 'web');
        $this->get('/t/acme/dashboard')->assertRedirect('/t/acme/account/security');
        $this->get('/t/acme/account/security')->assertOk();

        $this->put('/t/acme/account/password', ['current_password' => 'Temporary-1952!', 'password' => 'Compiler-1952!x', 'password_confirmation' => 'Compiler-1952!x'])
            ->assertSessionHasNoErrors();
        $this->assertFalse($grace->fresh()->mustChangePassword());
        $this->get('/t/acme/dashboard')->assertOk();
    }

    public function test_new_people_need_a_temporary_password_but_existing_accounts_keep_theirs(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $rival = $this->tenant(['slug' => 'rival']);
        $shared = $this->member($rival, attributes: ['email' => 'shared@example.test']);
        $this->actingAsMember($owner, $result->tenant);

        $this->post('/t/acme/members', ['name' => 'New', 'email' => 'new@acme.test', 'roles' => [$this->roleId($result->tenant, 'employee')]])
            ->assertSessionHasErrors('password');
        $this->assertNull(User::where('email', 'new@acme.test')->first());

        $this->post('/t/acme/members', ['name' => 'Shared', 'email' => 'shared@example.test', 'roles' => [$this->roleId($result->tenant, 'employee')]])
            ->assertSessionHasNoErrors();
        $this->assertSame('active', $shared->fresh()->membershipFor($result->tenant)->status);
        $this->assertFalse($shared->fresh()->mustChangePassword());
    }

    public function test_cannot_assign_owner_role_or_another_tenants_role(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $rival = $this->tenant(['slug' => 'rival']);
        $this->actingAsMember($owner, $result->tenant);

        $this->post('/t/acme/members', ['name' => 'X', 'email' => 'x@acme.test', 'roles' => [$this->roleId($result->tenant, 'owner')]])
            ->assertSessionHasErrors('roles');
        $this->post('/t/acme/members', ['name' => 'Y', 'email' => 'y@acme.test', 'roles' => [$this->roleId($rival, 'hr_admin')]])
            ->assertSessionHasErrors('roles');

        $this->assertNull(User::where('email', 'x@acme.test')->first());
        $this->assertNull(User::where('email', 'y@acme.test')->first());
    }

    public function test_duplicate_member_is_rejected(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $existing = $this->member($result->tenant);

        $this->actingAsMember($owner, $result->tenant)
            ->post('/t/acme/members', ['name' => 'Dup', 'email' => $existing->email, 'roles' => [$this->roleId($result->tenant, 'employee')]])
            ->assertSessionHasErrors('email');
    }

    public function test_owner_cannot_be_suspended_or_lose_owner_role_and_admin_cannot_suspend_self(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $admin = $this->member($result->tenant, ['company_admin']);
        $ownerMembership = $result->ownerMembership;
        $adminMembership = $admin->membershipFor($result->tenant);

        $this->actingAsMember($admin, $result->tenant);
        $this->post("/t/acme/members/{$ownerMembership->id}/suspend")->assertSessionHasErrors('membership');
        $this->post("/t/acme/members/{$adminMembership->id}/suspend")->assertSessionHasErrors('membership');

        $this->put("/t/acme/members/{$ownerMembership->id}/roles", ['roles' => [$this->roleId($result->tenant, 'employee')]])->assertRedirect();
        $keys = $this->context()->bypass(fn () => $ownerMembership->roles()->pluck('key')->sort()->values()->all());
        $this->assertSame(['employee', 'owner'], $keys);
        $this->assertSame('active', $ownerMembership->fresh()->status);
    }

    public function test_suspend_blocks_access_and_reactivate_restores_it(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $member = $this->member($result->tenant);
        $membership = $member->membershipFor($result->tenant);

        $this->actingAsMember($owner, $result->tenant)->post("/t/acme/members/{$membership->id}/suspend")->assertRedirect();
        $this->assertSame('suspended', $membership->fresh()->status);
        $this->assertTrue($this->asTenant($result->tenant, fn () => AuditLog::where('event', 'membership.suspended')->exists()));

        $this->post('/t/acme/logout');
        $this->post('/t/acme/login', ['email' => $member->email, 'password' => self::PASSWORD])->assertSessionHasErrors('email');

        $this->actingAsMember($owner, $result->tenant)->post("/t/acme/members/{$membership->id}/reactivate")->assertRedirect();
        $this->post('/t/acme/logout');
        $this->post('/t/acme/login', ['email' => $member->email, 'password' => self::PASSWORD])->assertRedirect('/t/acme/dashboard');
    }

    public function test_another_tenants_membership_is_not_reachable(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $rival = $this->tenant(['slug' => 'rival']);
        $victim = $this->member($rival);
        $victimMembership = $victim->membershipFor($rival);

        $this->actingAsMember($owner, $result->tenant);
        $this->get("/t/acme/members/{$victimMembership->id}/edit")->assertNotFound();
        $this->post("/t/acme/members/{$victimMembership->id}/suspend")->assertNotFound();
        $this->put("/t/acme/members/{$victimMembership->id}/roles", ['roles' => []])->assertNotFound();
        $this->assertSame('active', $victimMembership->fresh()->status);
    }

    public function test_member_list_shows_only_this_tenants_people_and_supports_search(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $this->member($result->tenant, attributes: ['name' => 'Alice Insider', 'email' => 'alice@acme.test']);
        $this->member($result->tenant, attributes: ['name' => 'Carol Colleague', 'email' => 'carol@acme.test']);
        $rival = $this->tenant(['slug' => 'rival']);
        $this->member($rival, attributes: ['name' => 'Bob Outsider', 'email' => 'bob@rival.test']);

        $this->actingAsMember($owner, $result->tenant)->get('/t/acme/members')
            ->assertOk()->assertSee('Alice Insider')->assertDontSee('Bob Outsider');
        $this->get('/t/acme/members?q=alice')->assertSee('Alice Insider')->assertDontSee('Carol Colleague');
        $this->get('/t/acme/members?status=invited')->assertDontSee('Alice Insider');
    }

    public function test_admin_resets_a_members_password_within_the_rules(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $admin = $this->member($result->tenant, ['company_admin']);
        $member = $this->member($result->tenant);
        $membership = $member->membershipFor($result->tenant);
        $shared = $this->member($result->tenant, attributes: ['email' => 'shared@example.test']);
        $this->member($this->tenant(['slug' => 'rival']), attributes: ['email' => 'shared@example.test']);
        $pw = ['password' => 'Reset-Pass-789!', 'password_confirmation' => 'Reset-Pass-789!'];

        $this->actingAsMember($admin, $result->tenant);
        $this->get("/t/acme/members/{$membership->id}/edit")->assertOk()->assertSee(__('users.reset_password_title'));
        $this->get("/t/acme/members/{$shared->membershipFor($result->tenant)->id}/edit")->assertOk()->assertDontSee(__('users.reset_password_title'));
        $this->get('/t/acme/members/create')->assertOk()->assertSee(__('users.temp_password'));
        $this->put("/t/acme/members/{$membership->id}/password", $pw)->assertSessionHasNoErrors();
        $this->assertTrue($member->fresh()->mustChangePassword());
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('Reset-Pass-789!', $member->fresh()->password));

        // Never the owner, never yourself, never an account shared with another workspace.
        $this->put("/t/acme/members/{$result->ownerMembership->id}/password", $pw)->assertSessionHasErrors('membership');
        $this->put("/t/acme/members/{$admin->membershipFor($result->tenant)->id}/password", $pw)->assertSessionHasErrors('membership');
        $this->put("/t/acme/members/{$shared->membershipFor($result->tenant)->id}/password", $pw)->assertSessionHasErrors('membership');
        $this->assertFalse($owner->fresh()->mustChangePassword());
        $this->assertFalse($shared->fresh()->mustChangePassword());
    }
}
