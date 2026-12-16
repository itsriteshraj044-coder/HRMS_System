<?php

namespace Tests\Feature\Billing;

use App\Models\Role;
use App\Services\Billing\Entitlements;
use App\Services\Billing\LimitExceeded;
use App\Services\Billing\SubscriptionService;
use App\Services\Modules\ModuleManager;
use App\Services\Tenancy\DomainService;
use App\Services\Tenancy\MembershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\BillingHelpers;
use Tests\TestCase;

class EntitlementsTest extends TestCase
{
    use BillingHelpers, RefreshDatabase;

    protected bool $seed = true;

    public function test_plan_modules_sync_and_manual_overrides_survive(): void
    {
        $tenant = $this->tenant(['modules' => ['recruitment']]);
        $modules = app(ModuleManager::class);
        $modules->enable($tenant, ['assets'], source: 'override');
        $this->assertTrue($modules->isEnabled('recruitment', $tenant));

        app(SubscriptionService::class)->subscribe($tenant, $this->plan(['modules' => ['payroll']]), ['trial' => true]);
        $modules->forget();

        $this->assertTrue($modules->isEnabled('payroll', $tenant));
        $this->assertTrue($modules->isEnabled('assets', $tenant), 'Override kept');
        $this->assertFalse($modules->isEnabled('recruitment', $tenant), 'Template module outside the plan is disabled');
        $this->assertTrue($modules->isEnabled('employees', $tenant), 'Core always on');
    }

    public function test_limits_resolve_tenant_override_then_plan(): void
    {
        $tenant = $this->tenant(['limits' => ['max_admins' => 3]]);
        app(SubscriptionService::class)->subscribe($tenant, $this->plan(['max_admins' => 10, 'max_employees' => 50]), ['trial' => true]);
        $e = app(Entitlements::class);

        $this->assertSame(3, $e->limit($tenant, 'max_admins'));
        $this->assertSame(50, $e->limit($tenant, 'max_employees'));
        $this->assertNull($e->limit($tenant, 'max_branches'));
    }

    public function test_admin_limit_blocks_extra_admin_invites_but_not_employees(): void
    {
        Notification::fake();
        $result = $this->provision(['limits' => ['max_admins' => 2]]);
        $tenant = $result->tenant;
        $this->member($tenant, ['hr_admin']); // owner + hr_admin = 2 admins
        $service = app(MembershipService::class);
        $roleId = fn ($key) => $this->context()->bypass(fn () => Role::withoutTenancy()->where('tenant_id', $tenant->id)->where('key', $key)->value('id'));

        $this->asTenant($tenant, function () use ($service, $tenant, $roleId) {
            $service->add($tenant, 'Emp', 'emp@x.test', [$roleId('employee')], 'Temporary-Pass-1!');
            try {
                $service->add($tenant, 'Admin', 'adm@x.test', [$roleId('hr_manager')], 'Temporary-Pass-1!');
                $this->fail('Admin limit not enforced');
            } catch (LimitExceeded $e) {
                $this->assertSame('max_admins', $e->limitKey);
            }
        });
    }

    public function test_admin_limit_shows_as_form_error_over_http(): void
    {
        Notification::fake();
        $result = $this->provision(['limits' => ['max_admins' => 1]]);
        $owner = $this->owner($result);
        $tenant = $result->tenant;
        $hrManager = $this->context()->bypass(fn () => Role::withoutTenancy()->where('tenant_id', $tenant->id)->where('key', 'hr_manager')->value('id'));

        $this->actingAsMember($owner, $tenant)
            ->post("/t/{$tenant->slug}/members", ['name' => 'A', 'email' => 'a@a.test', 'roles' => [$hrManager]])
            ->assertSessionHasErrors('limit');
    }

    public function test_custom_domain_requires_plan_feature(): void
    {
        $tenant = $this->tenant();
        app(SubscriptionService::class)->subscribe($tenant, $this->plan(['features' => ['custom_domain' => false]]), ['trial' => true]);

        $this->expectException(ValidationException::class);
        app(DomainService::class)->add($tenant, 'hr.example.com', 'custom');
    }

    public function test_white_label_branding_requires_plan_feature(): void
    {
        $result = $this->provision();
        $owner = $this->owner($result);
        $tenant = $result->tenant;
        app(SubscriptionService::class)->subscribe($tenant, $this->plan(['features' => ['white_label' => false]]), ['trial' => true]);

        $this->actingAsMember($owner, $tenant)
            ->put("/t/{$tenant->slug}/settings/branding", ['product_name' => 'X'])
            ->assertSessionHasErrors('branding');
    }

    public function test_unmanaged_workspace_has_all_features(): void
    {
        $tenant = $this->tenant();
        $this->assertTrue(app(Entitlements::class)->hasFeature($tenant, 'custom_domain'));
    }

    public function test_storage_limit_is_enforced_on_uploads(): void
    {
        $tenant = $this->tenant(['limits' => ['storage_limit_mb' => 1]]);
        $e = app(Entitlements::class);
        $e->assertStorageFor($tenant, 1024);

        $this->expectException(LimitExceeded::class);
        $e->assertStorageFor($tenant, 2 * 1048576);
    }
}
