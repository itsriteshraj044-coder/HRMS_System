<?php

namespace Tests\Feature\Auth;

use App\Enums\TenantStatus;
use App\Models\LoginEvent;
use App\Models\TenantMembership;
use App\Notifications\NewSignInNotification;
use App\Services\Auth\AuthArea;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TenantLoginTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_login_page_is_branded_for_the_tenant(): void
    {
        $this->provision(['slug' => 'acme', 'name' => 'Acme Corp', 'branding' => ['primary_color' => '#0A7A55']]);

        $this->get('/t/acme/login')->assertOk()
            ->assertSee(__('auth.login.tenant_heading', ['company' => 'Acme Corp']))
            ->assertSee('--brand-primary:#0A7A55', false);
    }

    public function test_active_member_can_sign_in_and_reach_the_dashboard(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant, ['employee']);

        $this->post('/t/acme/login', ['email' => strtoupper($user->email), 'password' => self::PASSWORD])
            ->assertRedirect('/t/acme/dashboard');

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame($tenant->id, session(AuthArea::SESSION_TENANT_KEY));
        $this->get('/t/acme/dashboard')->assertOk()->assertSee($user->name);
        $this->assertTrue(LoginEvent::withoutTenancy()->where('event', 'login_succeeded')->where('tenant_id', $tenant->id)->exists());
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_wrong_password_and_unknown_email_get_the_same_generic_error(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);

        $this->from('/t/acme/login')->post('/t/acme/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertRedirect('/t/acme/login')->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->from('/t/acme/login')->post('/t/acme/login', ['email' => 'nobody@nowhere.test', 'password' => 'wrong'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);

        $this->assertGuest('web');
    }

    public function test_member_of_another_tenant_cannot_sign_in_here(): void
    {
        $this->tenant(['slug' => 'acme']);
        $rival = $this->tenant(['slug' => 'rival']);
        $outsider = $this->member($rival);

        $this->post('/t/acme/login', ['email' => $outsider->email, 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->assertGuest('web');
    }

    public function test_invited_suspended_and_deactivated_accounts_cannot_sign_in(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $invited = $this->member($tenant, status: TenantMembership::STATUS_INVITED);
        $suspended = $this->member($tenant, status: TenantMembership::STATUS_SUSPENDED);
        $inactive = $this->member($tenant);
        $inactive->forceFill(['is_active' => false])->save();

        foreach ([$invited, $suspended, $inactive] as $user) {
            $this->post('/t/acme/login', ['email' => $user->email, 'password' => self::PASSWORD])
                ->assertSessionHasErrors(['email' => __('auth.failed')]);
        }
        $this->assertGuest('web');
    }

    public function test_session_is_bound_to_the_tenant_it_was_created_in(): void
    {
        $acme = $this->tenant(['slug' => 'acme']);
        $rival = $this->tenant(['slug' => 'rival']);
        $user = $this->member($acme);
        $this->member($rival, attributes: ['email' => $user->email]); // same person, both tenants

        $this->post('/t/acme/login', ['email' => $user->email, 'password' => self::PASSWORD]);

        // Signed in to Acme does not grant a session in Rival.
        $this->get('/t/rival/dashboard')->assertRedirect('/t/rival/login');
        $this->get('/t/acme/dashboard')->assertOk();
    }

    public function test_guest_is_redirected_to_tenant_login_and_returned_afterwards(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant, ['owner']);

        $this->get('/t/acme/account/security')->assertRedirect('/t/acme/login');
        $this->post('/t/acme/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertRedirect(url('/t/acme/account/security'));
    }

    public function test_suspending_a_membership_ends_access_on_next_request(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);
        $this->actingAsMember($user, $tenant)->get('/t/acme/dashboard')->assertOk();

        $this->context()->bypass(fn () => TenantMembership::withoutTenancy()->where('user_id', $user->id)->update(['status' => 'suspended']));

        $this->get('/t/acme/dashboard')->assertRedirect('/t/acme/login');
        $this->assertGuest('web');
    }

    public function test_suspended_tenant_blocks_login_and_dashboard(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);
        $tenant->update(['status' => TenantStatus::Suspended]);

        $this->get('/t/acme/login')->assertForbidden();
        $this->post('/t/acme/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertForbidden();
        $this->actingAsMember($user, $tenant)->get('/t/acme/dashboard')->assertForbidden();
    }

    public function test_logout_ends_the_tenant_session(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);

        $this->actingAsMember($user, $tenant)->post('/t/acme/logout')->assertRedirect('/t/acme/login');
        $this->assertGuest('web');
        $this->get('/t/acme/dashboard')->assertRedirect('/t/acme/login');
    }

    public function test_signed_in_member_visiting_login_goes_to_dashboard(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);

        $this->actingAsMember($user, $tenant)->get('/t/acme/login')->assertRedirect('/t/acme/dashboard');
    }

    public function test_sign_in_from_a_new_device_sends_an_alert(): void
    {
        Notification::fake();
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);

        $this->withHeader('User-Agent', 'Laptop Browser')->post('/t/acme/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        Notification::assertNothingSentTo($user); // first ever sign-in is not "new"
        $this->post('/t/acme/logout');

        $this->withHeader('User-Agent', 'Laptop Browser')->post('/t/acme/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        Notification::assertNothingSentTo($user); // known device
        $this->post('/t/acme/logout');

        $this->withHeader('User-Agent', 'Unknown Phone')->post('/t/acme/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        Notification::assertSentTo($user, NewSignInNotification::class);
    }

    public function test_open_redirect_via_intended_url_is_ignored(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);

        $this->withSession(['url.intended' => 'https://evil.example/phish'])
            ->post('/t/acme/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertRedirect('/t/acme/dashboard');
    }
}
