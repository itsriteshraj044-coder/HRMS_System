<?php

namespace Tests\Feature\Platform;

use App\Models\PlatformAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_new_staff_get_a_temporary_password_they_must_change(): void
    {
        $this->actingAs($this->platformAdmin(), 'platform')
            ->post('/platform/staff', ['name' => 'Sam Support', 'email' => 'Sam@Platform.test', 'role' => 'support_admin',
                'password' => 'Sam-Temp-Pass-1!', 'password_confirmation' => 'Sam-Temp-Pass-1!'])
            ->assertSessionHasNoErrors();

        $sam = PlatformAdmin::where('email', 'sam@platform.test')->firstOrFail();
        $this->assertTrue($sam->hasPlatformPermission('tenants.view'));
        $this->assertFalse($sam->hasPlatformPermission('tenants.create'));
        $this->assertTrue($sam->mustChangePassword());

        $this->post('/platform/logout');
        $this->post('/platform/login', ['email' => $sam->email, 'password' => 'Sam-Temp-Pass-1!'])->assertRedirect('/platform');
        $this->get('/platform')->assertRedirect('/platform/account/security');
    }

    public function test_staff_password_reset_by_another_admin(): void
    {
        $me = $this->platformAdmin();
        $other = $this->platformAdmin('support_admin');
        $pw = ['password' => 'Reset-Temp-Pass-2!', 'password_confirmation' => 'Reset-Temp-Pass-2!'];

        $this->actingAs($me, 'platform');
        $this->get('/platform/staff')->assertOk()->assertSee(__('staff.reset_password'))->assertSee(__('staff.password_own'));
        $this->get('/platform/tenants')->assertOk();
        $this->put("/platform/staff/{$other->id}/password", $pw)->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('Reset-Temp-Pass-2!', $other->fresh()->password));
        $this->assertTrue($other->fresh()->mustChangePassword());

        $this->put("/platform/staff/{$me->id}/password", $pw)->assertSessionHasErrors('staff');
        $this->assertFalse($me->fresh()->mustChangePassword());
    }

    public function test_cannot_change_self_and_last_super_admin_is_protected(): void
    {
        $me = $this->platformAdmin();
        $this->actingAs($me, 'platform');

        $this->put("/platform/staff/{$me->id}/role", ['role' => 'support_admin'])->assertSessionHasErrors('staff');
        $this->post("/platform/staff/{$me->id}/deactivate")->assertSessionHasErrors('staff');

        // With a second super admin, I can demote them, but they can't then demote me if I'm the last one.
        $other = $this->platformAdmin();
        $this->put("/platform/staff/{$other->id}/role", ['role' => 'billing_admin'])->assertSessionHasNoErrors();
        $this->assertFalse($other->fresh()->hasPlatformPermission('tenants.create'));

        $this->put("/platform/staff/{$other->id}/role", ['role' => 'super_admin']);
        $this->actingAs($other->fresh(), 'platform');
        $this->post("/platform/staff/{$me->id}/deactivate")->assertSessionHasNoErrors();
        $this->assertFalse($me->fresh()->is_active);
        // Now $other is the only active super admin: nobody else exists to remove them, and self-changes are blocked.
        $this->post("/platform/staff/{$other->id}/deactivate")->assertSessionHasErrors('staff');
    }

    public function test_deactivated_staff_cannot_sign_in(): void
    {
        $admin = $this->platformAdmin();
        $target = $this->platformAdmin('support_admin');
        $this->actingAs($admin, 'platform')->post("/platform/staff/{$target->id}/deactivate")->assertRedirect();
        $this->post('/platform/logout');

        $this->post('/platform/login', ['email' => $target->email, 'password' => self::PASSWORD])->assertSessionHasErrors('email');
    }

    public function test_only_staff_managers_can_manage_staff(): void
    {
        $billing = $this->platformAdmin('billing_admin');
        $support = $this->platformAdmin('support_admin');

        $this->actingAs($billing, 'platform')->get('/platform/staff')->assertForbidden();
        $this->post('/platform/staff', ['name' => 'X', 'email' => 'x@p.test', 'role' => 'super_admin'])->assertForbidden();
        $this->put("/platform/staff/{$support->id}/role", ['role' => 'super_admin'])->assertForbidden();
        $this->assertNull(PlatformAdmin::where('email', 'x@p.test')->first());
    }
}
