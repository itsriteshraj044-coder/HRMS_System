<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Runs against the real database session driver. */
class SessionManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'database']);
    }

    private function fakeSession(string $id, ?int $userId, ?int $adminId = null): void
    {
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $userId, 'platform_admin_id' => $adminId,
            'ip_address' => '10.0.0.1', 'user_agent' => 'Other Device', 'payload' => base64_encode(serialize([])), 'last_activity' => time(),
        ]);
    }

    public function test_login_records_the_user_on_the_session_row(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);

        $this->post('/t/acme/login', ['email' => $user->email, 'password' => self::PASSWORD]);

        $this->assertTrue(DB::table('sessions')->where('user_id', $user->id)->whereNull('platform_admin_id')->exists());
    }

    public function test_user_sees_and_revokes_own_sessions_only(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);
        $other = $this->member($tenant);
        $this->fakeSession('mine-elsewhere', $user->id);
        $this->fakeSession('someone-else', $other->id);
        $this->fakeSession('admin-session', null, $user->id); // platform admin with the same numeric id

        $this->actingAsMember($user, $tenant)->get('/t/acme/account/security')
            ->assertOk()->assertSee('Other Device');

        $this->delete('/t/acme/account/sessions/someone-else')->assertNotFound();
        $this->delete('/t/acme/account/sessions/admin-session')->assertNotFound();
        $this->delete('/t/acme/account/sessions/mine-elsewhere')->assertRedirect();

        $this->assertFalse(DB::table('sessions')->where('id', 'mine-elsewhere')->exists());
        $this->assertTrue(DB::table('sessions')->where('id', 'someone-else')->exists());
        $this->assertTrue(DB::table('sessions')->where('id', 'admin-session')->exists());
    }

    public function test_sign_out_other_devices_requires_password(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);
        $this->fakeSession('a', $user->id);
        $this->fakeSession('b', $user->id);

        $this->actingAsMember($user, $tenant);
        $this->delete('/t/acme/account/sessions/others', ['password' => 'nope'])->assertSessionHasErrors('password');
        $this->assertSame(2, DB::table('sessions')->whereIn('id', ['a', 'b'])->count());

        $this->delete('/t/acme/account/sessions/others', ['password' => self::PASSWORD])->assertRedirect();
        $this->assertSame(0, DB::table('sessions')->whereIn('id', ['a', 'b'])->count());
    }

    public function test_password_change_revokes_other_sessions(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);
        $this->fakeSession('old-laptop', $user->id);

        $this->actingAsMember($user, $tenant)->put('/t/acme/account/password', [
            'current_password' => self::PASSWORD, 'password' => 'Another-Pass-456!', 'password_confirmation' => 'Another-Pass-456!',
        ])->assertSessionHas('status');

        $this->assertTrue(Hash::check('Another-Pass-456!', $user->fresh()->password));
        $this->assertFalse(DB::table('sessions')->where('id', 'old-laptop')->exists());
    }

    public function test_password_change_validates_current_password_and_policy(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);
        $this->actingAsMember($user, $tenant);

        $this->put('/t/acme/account/password', ['current_password' => 'wrong', 'password' => 'Another-Pass-456!', 'password_confirmation' => 'Another-Pass-456!'])
            ->assertSessionHasErrors('current_password');
        $this->put('/t/acme/account/password', ['current_password' => self::PASSWORD, 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
        $this->put('/t/acme/account/password', ['current_password' => self::PASSWORD, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])
            ->assertSessionHasErrors('password');
    }

    public function test_admin_with_sessions_manage_can_sign_out_a_member_everywhere(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $member = $this->member($result->tenant);
        $this->fakeSession('m1', $member->id);
        $this->fakeSession('m2', $member->id);

        $this->actingAsMember($owner, $result->tenant)
            ->delete('/t/acme/members/'.$member->membershipFor($result->tenant)->id.'/sessions')
            ->assertRedirect();
        $this->assertSame(0, DB::table('sessions')->where('user_id', $member->id)->count());
    }
}
