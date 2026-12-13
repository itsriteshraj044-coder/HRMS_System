<?php

namespace Tests\Feature\Auth;

use App\Models\LoginEvent;
use App\Notifications\AccountLockedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LockoutTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_account_locks_after_max_failed_attempts_even_with_correct_password(): void
    {
        Notification::fake();
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);

        for ($i = 0; $i < 4; $i++) {
            $this->post('/t/acme/login', ['email' => $user->email, 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => __('auth.failed')]);
        }
        $this->post('/t/acme/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertSessionHasErrors(['email' => __('auth.throttle_generic')]);

        $this->assertTrue($user->fresh()->isLocked());
        Notification::assertSentTo($user, AccountLockedNotification::class);
        $this->assertTrue(LoginEvent::withoutTenancy()->where('event', 'account_locked')->where('account_id', $user->id)->exists());

        // Correct password is refused while locked.
        $this->post('/t/acme/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['email' => __('auth.throttle_generic')]);
        $this->assertGuest('web');
    }

    public function test_lock_expires_and_successful_login_resets_counter(): void
    {
        Notification::fake();
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);
        $user->forceFill(['locked_until' => now()->addMinutes(15)])->save();

        $this->travel(16)->minutes();

        $this->post('/t/acme/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertRedirect('/t/acme/dashboard');
        $fresh = $user->fresh();
        $this->assertNull($fresh->locked_until);
        $this->assertSame(0, $fresh->failed_login_attempts);
    }

    public function test_rate_limiter_blocks_rapid_attempts_against_unknown_accounts(): void
    {
        $this->tenant(['slug' => 'acme']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/t/acme/login', ['email' => 'ghost@nowhere.test', 'password' => 'x'])
                ->assertSessionHasErrors(['email' => __('auth.failed')]);
        }
        $this->post('/t/acme/login', ['email' => 'ghost@nowhere.test', 'password' => 'x'])
            ->assertSessionHasErrors(['email' => __('auth.throttle_generic')]);
    }

    public function test_route_level_throttle_caps_requests_per_ip(): void
    {
        $this->tenant(['slug' => 'acme']);

        for ($i = 0; $i < 20; $i++) {
            $this->post('/t/acme/login', ['email' => "u{$i}@nowhere.test", 'password' => 'x']);
        }
        $this->post('/t/acme/login', ['email' => 'last@nowhere.test', 'password' => 'x'])->assertStatus(429);
    }
}
