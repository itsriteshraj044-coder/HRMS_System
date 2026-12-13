<?php

namespace Tests\Feature\Access;

use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantAdministrationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_company_audit_log_is_tenant_scoped_and_hides_platform_staff_names(): void
    {
        $acme = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($acme);
        $rival = $this->provision(['slug' => 'rival']);
        app(AuditLogger::class)->log('rival.secret_event', $rival->tenant, tenant: $rival->tenant);

        $staff = $this->platformAdmin();
        $this->actingAs($staff, 'platform')->post('/platform/tenants/acme/suspend', ['reason' => 'Test']);
        $this->post('/platform/tenants/acme/reactivate');

        $this->actingAsMember($owner, $acme->tenant)->get('/t/acme/audit')
            ->assertOk()
            ->assertSee('tenant.provisioned')
            ->assertSee('tenant.suspended')
            ->assertSee(__('audit.platform_support'))
            ->assertDontSee('rival.secret_event')
            ->assertDontSee($staff->name);

        $this->get('/t/acme/audit?event=tenant.susp')->assertSee('tenant.suspended')->assertDontSee('tenant.provisioned');
    }

    public function test_only_the_actual_owner_can_transfer_ownership_with_password(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $admin = $this->member($result->tenant, ['company_admin']);
        $hr = $this->member($result->tenant, ['hr_admin']);
        $hrMembership = $hr->membershipFor($result->tenant);

        // company_admin's template excludes this permission; HR has neither.
        $this->actingAsMember($admin, $result->tenant)->get('/t/acme/settings/ownership')->assertForbidden();
        $this->actingAsMember($hr, $result->tenant)->get('/t/acme/settings/ownership')->assertForbidden();

        $this->actingAsMember($owner, $result->tenant)->get('/t/acme/settings/ownership')->assertOk()->assertSee($hr->email);
        $this->post('/t/acme/settings/ownership', ['membership_id' => $hrMembership->id, 'password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post('/t/acme/settings/ownership', ['membership_id' => $hrMembership->id, 'password' => self::PASSWORD])->assertRedirect('/t/acme/dashboard');

        $this->assertTrue($hrMembership->fresh()->is_owner);
        $this->assertFalse($result->ownerMembership->fresh()->is_owner);
        // The former owner keeps access as Company Admin but loses the transfer page.
        $this->get('/t/acme/members')->assertOk();
        $this->get('/t/acme/settings/ownership')->assertForbidden();
    }

    public function test_ownership_cannot_go_to_another_tenants_member(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $rival = $this->tenant(['slug' => 'rival']);
        $outsider = $this->member($rival)->membershipFor($rival);

        $this->actingAsMember($owner, $result->tenant)
            ->post('/t/acme/settings/ownership', ['membership_id' => $outsider->id, 'password' => self::PASSWORD])
            ->assertNotFound();
        $this->assertFalse($outsider->fresh()->is_owner);
    }

    public function test_navigation_shows_phase3_admin_items_by_permission(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $employee = $this->member($result->tenant, ['employee']);

        $this->actingAsMember($owner, $result->tenant)->get('/t/acme/dashboard')
            ->assertSee(route('tenant.audit.index'))
            ->assertSee(route('tenant.settings.branding'))
            ->assertSee(route('tenant.settings.ownership'));

        $this->actingAsMember($employee, $result->tenant)->get('/t/acme/dashboard')
            ->assertDontSee(route('tenant.audit.index', ['tenant' => 'acme']))
            ->assertDontSee(route('tenant.settings.branding', ['tenant' => 'acme']));
    }
}
