<?php

namespace Tests\Feature\Auth;

use App\Models\TenantInvitation;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_owner_accepts_invitation_sets_password_and_lands_signed_in(): void
    {
        $result = $this->provision(['slug' => 'acme', 'name' => 'Acme Corp']);
        $url = "/t/acme/invitation/{$result->invitationToken}";

        $this->get($url)->assertOk()->assertSee($result->owner->email);

        $this->post($url, ['name' => 'Ada Owner', 'password' => 'Brand-New-Pass-9!', 'password_confirmation' => 'Brand-New-Pass-9!'])
            ->assertRedirect('/t/acme/dashboard');

        $owner = $result->owner->fresh();
        $this->assertAuthenticatedAs($owner, 'web');
        $this->assertSame('Ada Owner', $owner->name);
        $this->assertTrue(Hash::check('Brand-New-Pass-9!', $owner->password));
        $this->assertNotNull($owner->email_verified_at);
        $this->assertNotNull($owner->password_changed_at);
        $this->assertSame(TenantMembership::STATUS_ACTIVE, $owner->membershipFor($result->tenant)->status);
        $this->get('/t/acme/dashboard')->assertOk();
    }

    public function test_invitation_is_single_use(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $url = "/t/acme/invitation/{$result->invitationToken}";
        $this->post($url, ['name' => 'A', 'password' => 'Brand-New-Pass-9!', 'password_confirmation' => 'Brand-New-Pass-9!']);
        $this->post('/t/acme/logout');

        $this->get($url)->assertStatus(410);
        $this->post($url, ['name' => 'B', 'password' => 'Other-Pass-123!x', 'password_confirmation' => 'Other-Pass-123!x'])->assertStatus(410);
    }

    public function test_expired_invitation_is_rejected(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $this->travel(config('hrms.invitation_ttl_hours') + 1)->hours();

        $this->get("/t/acme/invitation/{$result->invitationToken}")->assertStatus(410);
    }

    public function test_token_cannot_be_used_on_another_tenant(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $this->tenant(['slug' => 'rival']);

        $this->get("/t/rival/invitation/{$result->invitationToken}")->assertStatus(410);
        $this->post("/t/rival/invitation/{$result->invitationToken}", ['name' => 'X', 'password' => 'Brand-New-Pass-9!', 'password_confirmation' => 'Brand-New-Pass-9!'])
            ->assertStatus(410);
        $this->assertGuest('web');
    }

    public function test_weak_password_is_rejected(): void
    {
        $result = $this->provision(['slug' => 'acme']);

        $this->post("/t/acme/invitation/{$result->invitationToken}", ['name' => 'A', 'password' => 'password', 'password_confirmation' => 'password'])
            ->assertSessionHasErrors('password');
        $this->assertTrue($this->asTenant($result->tenant, fn () => TenantInvitation::first()->isUsable()));
    }

    public function test_existing_account_must_confirm_with_current_password_and_keeps_it(): void
    {
        $other = $this->tenant(['slug' => 'other']);
        $existing = $this->member($other, attributes: ['email' => 'shared@person.test']);

        $result = $this->provision(['slug' => 'acme', 'owner_email' => 'shared@person.test']);
        $url = "/t/acme/invitation/{$result->invitationToken}";

        $this->get($url)->assertOk()->assertSee(__('auth.invitation.current_password'));
        $this->post($url, ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        // Attempt to overwrite the password through the new-user fields is ignored.
        $this->post($url, ['current_password' => self::PASSWORD, 'password' => 'Hijack-Pass-123!', 'password_confirmation' => 'Hijack-Pass-123!'])
            ->assertRedirect('/t/acme/dashboard');

        $this->assertTrue(Hash::check(self::PASSWORD, User::find($existing->id)->password));
        $this->assertSame(1, User::where('email', 'shared@person.test')->count());
    }

    public function test_unknown_token_shows_invalid_page(): void
    {
        $this->tenant(['slug' => 'acme']);
        $this->get('/t/acme/invitation/not-a-real-token')->assertStatus(410)->assertSee(__('auth.invitation.invalid_title'));
    }
}
