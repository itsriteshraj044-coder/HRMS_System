<?php

namespace Tests\Feature\Auth;

use App\Models\PlatformAdmin;
use App\Models\TenantDomain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformAuthTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_platform_admin_signs_in_with_password(): void
    {
        $admin = $this->platformAdmin();

        $this->post('/platform/login', ['email' => $admin->email, 'password' => self::PASSWORD])
            ->assertRedirect('/platform');
        $this->assertAuthenticatedAs($admin, 'platform');
        $this->get('/platform')->assertOk()->assertSee(__('account.security.title'));
    }

    public function test_platform_admin_with_temporary_password_must_change_it_first(): void
    {
        $admin = $this->platformAdmin();
        $admin->forceFill(['password_changed_at' => null])->save();

        $this->post('/platform/login', ['email' => $admin->email, 'password' => self::PASSWORD])->assertRedirect('/platform');
        $this->get('/platform')->assertRedirect('/platform/account/security');
        $this->get('/platform/tenants')->assertRedirect('/platform/account/security');
        $this->get('/platform/account/security')->assertOk()->assertSee(__('account.password.title'));

        $this->put('/platform/account/password', [
            'current_password' => self::PASSWORD,
            'password' => 'Brand-New-Pass-456!',
            'password_confirmation' => 'Brand-New-Pass-456!',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($admin->fresh()->mustChangePassword());
        $this->get('/platform')->assertOk();
    }

    public function test_tenant_user_credentials_do_not_work_on_the_platform(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);

        $this->post('/platform/login', ['email' => $owner->email, 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->assertGuest('platform');
    }

    public function test_company_owner_session_cannot_access_platform_routes(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);

        $this->actingAsMember($owner, $result->tenant)->get('/platform')->assertRedirect('/platform/login');
        $this->get('/platform/account/security')->assertRedirect('/platform/login');
    }

    public function test_platform_admin_session_grants_nothing_in_tenant_workspaces(): void
    {
        $this->tenant(['slug' => 'acme']);
        $admin = $this->platformAdmin();

        $this->actingAs($admin, 'platform')->get('/t/acme/dashboard')->assertRedirect('/t/acme/login');
        $this->get('/t/acme/members')->assertRedirect('/t/acme/login');
    }

    public function test_platform_panel_is_not_reachable_on_a_tenant_domain(): void
    {
        $tenant = $this->tenant(['slug' => 'acme']);
        $this->context()->bypass(function () use ($tenant) {
            $d = new TenantDomain(['domain' => 'hr.acme.test', 'type' => 'custom', 'status' => 'active', 'verified_at' => now()]);
            $d->tenant_id = $tenant->id;
            $d->save();
        });

        $this->get('http://hr.acme.test/platform/login')->assertNotFound();
        $this->get('http://hr.acme.test/login')->assertOk();
    }

    public function test_inactive_platform_admin_cannot_sign_in(): void
    {
        $admin = $this->platformAdmin();
        $admin->forceFill(['is_active' => false])->save();

        $this->post('/platform/login', ['email' => $admin->email, 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->assertFalse(PlatformAdmin::find($admin->id)->hasPlatformPermission('tenants.view'));
    }

    public function test_both_identities_can_coexist_and_log_out_independently(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $admin = $this->platformAdmin();

        $this->actingAsMember($owner, $result->tenant)->actingAs($admin, 'platform');
        $this->get('/t/acme/dashboard')->assertOk();
        $this->get('/platform')->assertOk();

        $this->post('/platform/logout')->assertRedirect('/platform/login');
        $this->assertGuest('platform');
        $this->assertAuthenticatedAs($owner, 'web');
    }
}
