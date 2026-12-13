<?php

namespace Tests\Feature\Platform;

use App\Enums\TenantStatus;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Notifications\TenantInvitationNotification;
use App\Services\Tenancy\TenantExporter;
use App\Support\Tenancy\TenantStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TenantLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_suspend_requires_a_reason_and_blocks_the_workspace(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $this->actingAs($this->platformAdmin(), 'platform');

        $this->post('/platform/tenants/acme/suspend', [])->assertSessionHasErrors('reason');
        $this->post('/platform/tenants/acme/suspend', ['reason' => 'Unpaid invoice'])->assertRedirect();

        $tenant = $result->tenant->fresh();
        $this->assertSame(TenantStatus::Suspended, $tenant->status);
        $this->assertSame('Unpaid invoice', $tenant->suspension_reason);
        $this->actingAsMember($owner, $tenant)->get('/t/acme/dashboard')->assertForbidden();

        $this->actingAs($this->platformAdmin(), 'platform')->post('/platform/tenants/acme/reactivate')->assertRedirect();
        $this->assertSame(TenantStatus::Active, $tenant->fresh()->status);
        $this->actingAsMember($owner, $tenant)->get('/t/acme/dashboard')->assertOk();
    }

    public function test_archive_needs_slug_confirmation_hides_workspace_and_restore_leaves_it_suspended(): void
    {
        $this->tenant(['slug' => 'acme']);
        $this->actingAs($this->platformAdmin(), 'platform');

        $this->post('/platform/tenants/acme/archive', ['confirm_slug' => 'wrong'])->assertSessionHasErrors('confirm_slug');
        $this->post('/platform/tenants/acme/archive', ['confirm_slug' => 'acme'])->assertRedirect();
        $this->assertSame(TenantStatus::Archived, Tenant::where('slug', 'acme')->first()->status);
        $this->get('/t/acme/login')->assertNotFound();

        $this->post('/platform/tenants/acme/restore')->assertRedirect();
        $this->assertSame(TenantStatus::Suspended, Tenant::where('slug', 'acme')->first()->status);
    }

    public function test_permanent_deletion_requires_retention_password_and_slug(): void
    {
        Storage::fake('local');
        $result = $this->provision(['slug' => 'acme']);
        $other = $this->tenant(['slug' => 'other']);
        $tenant = $result->tenant;
        TenantStorage::disk()->put(TenantStorage::directory($tenant, 'branding').'/x.png', 'x');
        $admin = $this->platformAdmin();
        $this->actingAs($admin, 'platform');

        // Not archived yet.
        $this->delete('/platform/tenants/acme', ['confirm_slug' => 'acme', 'password' => self::PASSWORD])->assertSessionHasErrors('confirm_slug');

        $this->post('/platform/tenants/acme/archive', ['confirm_slug' => 'acme']);
        // Archived, but retention period not elapsed.
        $this->delete('/platform/tenants/acme', ['confirm_slug' => 'acme', 'password' => self::PASSWORD])->assertSessionHasErrors('confirm_slug');

        $this->travel(config('hrms.deletion_retention_days') + 1)->days();
        $this->delete('/platform/tenants/acme', ['confirm_slug' => 'acme', 'password' => 'wrong'])->assertSessionHasErrors('password');
        $this->delete('/platform/tenants/acme', ['confirm_slug' => 'acme', 'password' => self::PASSWORD])->assertRedirect('/platform/tenants');

        $this->assertNull(Tenant::find($tenant->id));
        $this->assertSame(0, TenantMembership::withoutTenancy()->where('tenant_id', $tenant->id)->count());
        $this->assertSame(0, Role::withoutTenancy()->where('tenant_id', $tenant->id)->count());
        $this->assertFalse(TenantStorage::disk()->exists('tenants/'.$tenant->public_id.'/branding/x.png'));
        $this->assertTrue(AuditLog::withoutTenancy()->where('event', 'tenant.deleted')->whereNull('tenant_id')->where('metadata->slug', 'acme')->exists());

        // Other tenants untouched.
        $this->assertNotNull(Tenant::find($other->id));
        $this->assertGreaterThan(0, Role::withoutTenancy()->where('tenant_id', $other->id)->count());
        // The person's global identity survives.
        $this->assertNotNull($result->owner->fresh());
    }

    public function test_export_contains_only_this_tenants_rows_and_no_secrets(): void
    {
        $acme = $this->provision(['slug' => 'acme']);
        $this->provision(['slug' => 'rival', 'name' => 'Rival Secret Corp']);

        $buffer = fopen('php://memory', 'w+b');
        app(TenantExporter::class)->write($acme->tenant, $buffer);
        rewind($buffer);
        $json = stream_get_contents($buffer);
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('acme', $data['meta']['tenant']['slug']);
        $this->assertArrayHasKey('roles', $data['tables']);
        $this->assertArrayHasKey('tenant_branding', $data['tables']);
        $this->assertArrayNotHasKey('tenant_invitations', $data['tables']);
        foreach ($data['tables'] as $rows) {
            foreach ($rows as $row) {
                $this->assertSame($acme->tenant->id, $row['tenant_id']);
            }
        }
        $this->assertStringNotContainsString('Rival Secret Corp', $json);
        $this->assertStringNotContainsString('token_hash', $json);
        $this->assertStringNotContainsString('verification_token', $json);
        $this->assertSame($acme->owner->email, $data['people'][0]['email']);
        $this->assertArrayNotHasKey('password', $data['people'][0]);
    }

    public function test_export_endpoint_streams_a_download_and_is_audited(): void
    {
        $this->tenant(['slug' => 'acme']);
        $response = $this->actingAs($this->platformAdmin(), 'platform')->get('/platform/tenants/acme/export');

        $response->assertOk()->assertHeader('Content-Type', 'application/json');
        $this->assertStringContainsString('attachment; filename=workspace-acme-', $response->headers->get('Content-Disposition'));
        $this->assertTrue(AuditLog::withoutTenancy()->where('event', 'tenant.exported')->exists());
    }

    public function test_platform_transfers_ownership_and_resends_owner_invitation(): void
    {
        Notification::fake();
        $result = $this->provision(['slug' => 'acme']);
        $this->actingAs($this->platformAdmin(), 'platform');

        $this->post('/platform/tenants/acme/owner-invitation')->assertRedirect();
        Notification::assertSentTo($result->owner, TenantInvitationNotification::class);

        // Transfer requires an active member.
        $member = $this->member($result->tenant, ['hr_admin']);
        $membership = $member->membershipFor($result->tenant);
        $this->post('/platform/tenants/acme/ownership', ['membership_id' => $result->ownerMembership->id])->assertSessionHasErrors('membership');
        $this->post('/platform/tenants/acme/ownership', ['membership_id' => $membership->id])->assertRedirect();

        $this->assertTrue($membership->fresh()->is_owner);
        $this->assertFalse($result->ownerMembership->fresh()->is_owner);
        $this->context()->bypass(function () use ($membership, $result) {
            $this->assertContains('owner', $membership->roles()->pluck('key')->all());
            $old = $result->ownerMembership->roles()->pluck('key')->all();
            $this->assertNotContains('owner', $old);
            $this->assertContains('company_admin', $old);
        });
    }

    public function test_membership_from_another_tenant_cannot_become_owner(): void
    {
        $this->tenant(['slug' => 'acme']);
        $rival = $this->tenant(['slug' => 'rival']);
        $outsider = $this->member($rival)->membershipFor($rival);

        $this->actingAs($this->platformAdmin(), 'platform')
            ->post('/platform/tenants/acme/ownership', ['membership_id' => $outsider->id])
            ->assertNotFound();
        $this->assertFalse($outsider->fresh()->is_owner);
    }

    public function test_details_update_keeps_the_slug_immutable(): void
    {
        $this->tenant(['slug' => 'acme']);
        $this->actingAs($this->platformAdmin(), 'platform')->put('/platform/tenants/acme', [
            'name' => 'Acme Renamed', 'slug' => 'hijack', 'timezone' => 'Europe/London', 'locale' => 'en', 'currency' => 'GBP',
            'date_format' => 'd/m/Y', 'week_starts_on' => 1, 'financial_year_start_month' => 4, 'max_employees' => 50,
        ])->assertRedirect('/platform/tenants/acme');

        $tenant = Tenant::where('slug', 'acme')->firstOrFail();
        $this->assertSame('Acme Renamed', $tenant->name);
        $this->assertSame(50, $tenant->max_employees);
        $this->assertNull(Tenant::where('slug', 'hijack')->first());
    }
}
