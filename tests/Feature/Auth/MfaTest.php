<?php

namespace Tests\Feature\Auth;

use App\Services\Auth\Totp;
use App\Services\Tenancy\TenantSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MfaTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_enrolment_requires_a_valid_code_and_shows_recovery_codes_once(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);
        $this->actingAsMember($user, $tenant);

        $this->get('/t/acme/account/mfa')->assertOk()->assertSee('<svg', false);
        $secret = session('hrms.mfa_setup.web');
        $this->assertNotNull($secret);

        $this->post('/t/acme/account/mfa', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($user->fresh()->hasMfaEnabled());

        $this->post('/t/acme/account/mfa', ['code' => $this->totp($secret)])
            ->assertOk()->assertSee(__('account.mfa.codes_title'));

        $fresh = $user->fresh();
        $this->assertTrue($fresh->hasMfaEnabled());
        $this->assertCount(8, $fresh->mfa_recovery_codes);
        $this->assertNull(session('hrms.mfa_setup.web'));
        // Stored as hashes, never raw.
        $this->assertTrue(collect($fresh->mfa_recovery_codes)->every(fn ($h) => strlen($h) === 64));
    }

    public function test_login_with_mfa_requires_the_second_factor(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);
        $secret = $this->enableMfa($user);

        $this->post('/t/acme/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertRedirect('/t/acme/mfa');
        $this->assertGuest('web');
        $this->get('/t/acme/dashboard')->assertRedirect('/t/acme/login');

        $this->post('/t/acme/mfa', ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest('web');

        $this->post('/t/acme/mfa', ['code' => $this->totp($secret)])->assertRedirect('/t/acme/dashboard');
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_totp_code_cannot_be_replayed(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);
        $secret = $this->enableMfa($user);
        $code = $this->totp($secret);

        $this->post('/t/acme/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->post('/t/acme/mfa', ['code' => $code])->assertRedirect('/t/acme/dashboard');
        $this->post('/t/acme/logout');

        $this->post('/t/acme/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->post('/t/acme/mfa', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest('web');
    }

    public function test_recovery_code_works_exactly_once(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);
        $this->actingAsMember($user, $tenant)->get('/t/acme/account/mfa');
        $secret = session('hrms.mfa_setup.web');
        $html = $this->post('/t/acme/account/mfa', ['code' => $this->totp($secret)])->getContent();
        preg_match('/<li class="select-all">([a-z0-9]{5}-[a-z0-9]{5})<\/li>/i', $html, $m);
        $recovery = $m[1];
        $this->post('/t/acme/logout');

        $this->post('/t/acme/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->post('/t/acme/mfa', ['code' => strtoupper($recovery)])->assertRedirect('/t/acme/dashboard');
        $this->assertCount(7, $user->fresh()->mfa_recovery_codes);
        $this->post('/t/acme/logout');

        $this->post('/t/acme/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->post('/t/acme/mfa', ['code' => $recovery])->assertSessionHasErrors('code');
    }

    public function test_repeated_wrong_codes_end_the_pending_sign_in_and_lock(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);
        $this->enableMfa($user);

        $this->post('/t/acme/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        for ($i = 0; $i < 4; $i++) {
            $this->post('/t/acme/mfa', ['code' => '000000'])->assertSessionHasErrors('code');
        }
        $this->post('/t/acme/mfa', ['code' => '000000'])->assertRedirect('/t/acme/login');
        $this->assertTrue($user->fresh()->isLocked());
        $this->get('/t/acme/mfa')->assertRedirect('/t/acme/login');
    }

    public function test_mfa_challenge_from_one_tenant_cannot_complete_on_another(): void
    {
        $acme = $this->tenant(['slug' => 'acme']);
        $rival = $this->tenant(['slug' => 'rival']);
        $user = $this->member($acme);
        $this->member($rival, attributes: ['email' => $user->email]);
        $secret = $this->enableMfa($user);

        $this->post('/t/acme/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->get('/t/rival/mfa')->assertRedirect('/t/rival/login');
        $this->post('/t/rival/mfa', ['code' => $this->totp($secret)])->assertRedirect('/t/rival/login');
        $this->assertGuest('web');
    }

    public function test_disabling_requires_password_and_is_blocked_when_company_requires_mfa(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);
        $this->enableMfa($user);
        $this->actingAsMember($user, $tenant);

        $this->delete('/t/acme/account/mfa', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertTrue($user->fresh()->hasMfaEnabled());

        app(TenantSettings::class)->put($tenant, 'security', 'require_mfa', true);
        $this->delete('/t/acme/account/mfa', ['password' => self::PASSWORD])->assertSessionHasErrors('password');
        $this->assertTrue($user->fresh()->hasMfaEnabled());

        app(TenantSettings::class)->put($tenant, 'security', 'require_mfa', false);
        $this->delete('/t/acme/account/mfa', ['password' => self::PASSWORD])->assertRedirect('/t/acme/account/security');
        $this->assertFalse($user->fresh()->hasMfaEnabled());
    }

    public function test_company_mfa_policy_forces_enrolment_before_using_the_workspace(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);
        app(TenantSettings::class)->put($tenant, 'security', 'require_mfa', true);

        $this->actingAsMember($user, $tenant);
        $this->get('/t/acme/dashboard')->assertRedirect('/t/acme/account/mfa');
        $this->get('/t/acme/account/mfa')->assertOk();

        $this->enableMfa($user);
        $this->get('/t/acme/dashboard')->assertOk();
    }

    public function test_secret_is_stored_encrypted(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $user = $this->member($tenant);
        $secret = $this->enableMfa($user);

        $raw = \DB::table('users')->where('id', $user->id)->value('mfa_secret');
        $this->assertNotSame($secret, $raw);
        $this->assertStringNotContainsString($secret, $raw);
        $this->assertSame($secret, $user->fresh()->mfa_secret);
        $this->assertInstanceOf(Totp::class, app(Totp::class));
    }
}
