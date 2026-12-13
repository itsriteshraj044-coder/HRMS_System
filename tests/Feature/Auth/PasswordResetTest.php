<?php

namespace Tests\Feature\Auth;

use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_reset_link_goes_to_active_members_with_a_tenant_scoped_url(): void
    {
        Notification::fake();
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);

        $this->post('/t/acme/forgot-password', ['email' => $user->email])
            ->assertSessionHas('status', __('auth.reset_link_generic'));

        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($n) use ($user) {
            return str_starts_with($n->url($user), url('/t/acme/reset-password/'));
        });
    }

    public function test_response_is_identical_for_unknown_and_non_member_emails(): void
    {
        Notification::fake();
        $this->tenant(['slug' => 'acme']);
        $rival = $this->tenant(['slug' => 'rival']);
        $outsider = $this->member($rival);

        $this->post('/t/acme/forgot-password', ['email' => 'nobody@nowhere.test'])->assertSessionHas('status', __('auth.reset_link_generic'));
        $this->post('/t/acme/forgot-password', ['email' => $outsider->email])->assertSessionHas('status', __('auth.reset_link_generic'));

        Notification::assertNothingSent();
    }

    public function test_full_reset_flow_changes_password_and_clears_lockout(): void
    {
        Notification::fake();
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);
        $user->forceFill(['locked_until' => now()->addMinutes(10), 'failed_login_attempts' => 3])->save();

        $this->post('/t/acme/forgot-password', ['email' => $user->email]);
        $token = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->get("/t/acme/reset-password/{$token}?email={$user->email}")->assertOk();
        $this->post('/t/acme/reset-password', [
            'token' => $token, 'email' => $user->email,
            'password' => 'Fresh-Secret-77!', 'password_confirmation' => 'Fresh-Secret-77!',
        ])->assertRedirect('/t/acme/login');

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('Fresh-Secret-77!', $fresh->password));
        $this->assertNull($fresh->locked_until);

        $this->post('/t/acme/login', ['email' => $user->email, 'password' => 'Fresh-Secret-77!'])->assertRedirect('/t/acme/dashboard');
    }

    public function test_invalid_token_is_rejected(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);

        $this->post('/t/acme/reset-password', [
            'token' => 'bogus', 'email' => $user->email,
            'password' => 'Fresh-Secret-77!', 'password_confirmation' => 'Fresh-Secret-77!',
        ])->assertSessionHasErrors(['email' => __('auth.reset_invalid')]);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password));
    }

    public function test_platform_reset_uses_its_own_broker_and_url(): void
    {
        Notification::fake();
        $admin = $this->platformAdmin();
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);

        // A tenant user's email on the platform page never triggers anything.
        $this->post('/platform/forgot-password', ['email' => $user->email])->assertSessionHas('status');
        Notification::assertNothingSentTo($user);

        $this->post('/platform/forgot-password', ['email' => $admin->email]);
        Notification::assertSentTo($admin, ResetPasswordNotification::class, fn ($n) => str_starts_with($n->url($admin), url('/platform/reset-password/')));
        $this->assertDatabaseHas('platform_password_reset_tokens', ['email' => $admin->email]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $admin->email]);
    }
}
