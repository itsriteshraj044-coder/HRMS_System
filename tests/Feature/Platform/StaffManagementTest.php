<?php

namespace Tests\Feature\Platform;

use App\Models\PlatformAdmin;
use App\Notifications\PlatformStaffInvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_new_staff_set_their_own_password_and_must_enrol_mfa(): void
    {
        Notification::fake();
        $this->actingAs($this->platformAdmin(), 'platform')
            ->post('/platform/staff', ['name' => 'Sam Support', 'email' => 'Sam@Platform.test', 'role' => 'support_admin'])
            ->assertSessionHasNoErrors();

        $sam = PlatformAdmin::where('email', 'sam@platform.test')->firstOrFail();
        $this->assertTrue($sam->hasPlatformPermission('tenants.view'));
        $this->assertFalse($sam->hasPlatformPermission('tenants.create'));

        $token = null;
        Notification::assertSentTo($sam, PlatformStaffInvitationNotification::class, function ($n) use (&$token, $sam) {
            $token = $n->token;

            return str_contains($n->url($sam), '/platform/reset-password/');
        });

        $this->post('/platform/logout');
        $this->post('/platform/reset-password', ['token' => $token, 'email' => $sam->email, 'password' => 'Sam-Strong-Pass-1!', 'password_confirmation' => 'Sam-Strong-Pass-1!'])
            ->assertRedirect('/platform/login');
        $this->post('/platform/login', ['email' => $sam->email, 'password' => 'Sam-Strong-Pass-1!'])->assertRedirect('/platform');
        $this->get('/platform')->assertRedirect('/platform/account/mfa');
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
