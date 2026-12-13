<?php

namespace Tests\Feature\Platform;

use App\Models\AuditLog;
use App\Models\SupportAccessGrant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupportAccessTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function grant($tenant): SupportAccessGrant
    {
        return SupportAccessGrant::withoutTenancy()->where('tenant_id', $tenant->id)->latest('id')->firstOrFail();
    }

    public function test_full_flow_request_approve_view_expire(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $staff = $this->platformAdmin('support_admin');

        // Request.
        $this->actingAs($staff, 'platform')->post('/platform/tenants/acme/support-access', ['reason' => 'Ticket #4411: owner cannot invite users', 'duration_minutes' => 30])
            ->assertSessionHasNoErrors();
        $grant = $this->grant($result->tenant);
        $this->assertSame(SupportAccessGrant::PENDING, $grant->status);
        $this->get('/platform/tenants/acme/support')->assertForbidden();

        // Client approves inside their workspace.
        $this->actingAsMember($owner, $result->tenant)->get('/t/acme/settings/security')->assertOk()->assertSee('Ticket #4411');
        $this->post("/t/acme/settings/support-access/{$grant->id}/approve")->assertRedirect();
        $this->assertTrue($grant->fresh()->isActive());

        // Read-only view is available and every view is audited for the client.
        $this->actingAs($staff, 'platform')->get('/platform/tenants/acme/support')->assertOk()->assertSee($owner->email);
        $this->assertTrue(AuditLog::withoutTenancy()->where('tenant_id', $result->tenant->id)->where('event', 'support_access.viewed')->exists());

        // Expiry.
        $this->travel(31)->minutes();
        $this->get('/platform/tenants/acme/support')->assertForbidden();
        $this->assertSame('expired', $grant->fresh()->displayStatus());
    }

    public function test_client_can_deny_and_revoke(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $staff = $this->platformAdmin('support_admin');

        $this->actingAs($staff, 'platform')->post('/platform/tenants/acme/support-access', ['reason' => 'Investigating a login issue', 'duration_minutes' => 60]);
        $grant = $this->grant($result->tenant);
        $this->actingAsMember($owner, $result->tenant)->post("/t/acme/settings/support-access/{$grant->id}/deny")->assertRedirect();
        $this->assertSame(SupportAccessGrant::DENIED, $grant->fresh()->status);
        $this->post("/t/acme/settings/support-access/{$grant->id}/approve")->assertSessionHasErrors('grant');

        $this->actingAs($staff, 'platform')->post('/platform/tenants/acme/support-access', ['reason' => 'Second attempt after call', 'duration_minutes' => 60]);
        $second = $this->grant($result->tenant);
        $this->actingAsMember($owner, $result->tenant)->post("/t/acme/settings/support-access/{$second->id}/approve");
        $this->actingAs($staff, 'platform')->get('/platform/tenants/acme/support')->assertOk();

        $this->actingAsMember($owner, $result->tenant)->post("/t/acme/settings/support-access/{$second->id}/revoke")->assertRedirect();
        $this->actingAs($staff, 'platform')->get('/platform/tenants/acme/support')->assertForbidden();
    }

    public function test_requests_are_validated_and_not_duplicated(): void
    {
        $this->tenant(['slug' => 'acme']);
        $this->actingAs($this->platformAdmin('support_admin'), 'platform');

        $this->post('/platform/tenants/acme/support-access', ['reason' => 'short', 'duration_minutes' => 30])->assertSessionHasErrors('reason');
        $this->post('/platform/tenants/acme/support-access', ['reason' => 'A valid long reason', 'duration_minutes' => 600])->assertSessionHasErrors('duration_minutes');
        $this->post('/platform/tenants/acme/support-access', ['reason' => 'A valid long reason', 'duration_minutes' => 30])->assertSessionHasNoErrors();
        $this->post('/platform/tenants/acme/support-access', ['reason' => 'Another valid reason', 'duration_minutes' => 30])->assertSessionHasErrors('reason');
    }

    public function test_grants_are_tenant_scoped_and_need_admin_permission(): void
    {
        $acme = $this->provision(['slug' => 'acme']);
        $acmeOwner = $this->owner($acme);
        $rival = $this->provision(['slug' => 'rival']);
        $employee = $this->member($rival->tenant, ['employee']);
        $staff = $this->platformAdmin('support_admin');

        $this->actingAs($staff, 'platform')->post('/platform/tenants/rival/support-access', ['reason' => 'Rival needs help today', 'duration_minutes' => 30]);
        $rivalGrant = $this->grant($rival->tenant);

        // Another company's admin cannot approve it.
        $this->actingAsMember($acmeOwner, $acme->tenant)->post("/t/acme/settings/support-access/{$rivalGrant->id}/approve")->assertNotFound();
        // An employee of the right company cannot approve either.
        $this->actingAsMember($employee, $rival->tenant)->post("/t/rival/settings/support-access/{$rivalGrant->id}/approve")->assertForbidden();

        $this->assertSame(SupportAccessGrant::PENDING, $rivalGrant->fresh()->status);
    }

    public function test_billing_staff_cannot_request_support_access(): void
    {
        $this->tenant(['slug' => 'acme']);
        $this->actingAs($this->platformAdmin('billing_admin'), 'platform')
            ->post('/platform/tenants/acme/support-access', ['reason' => 'I would like to look', 'duration_minutes' => 30])
            ->assertForbidden();
    }
}
