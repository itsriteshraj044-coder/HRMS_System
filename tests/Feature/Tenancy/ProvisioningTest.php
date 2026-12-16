<?php

namespace Tests\Feature\Tenancy;

use App\Enums\TenantStatus;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\TenantBranding;
use App\Models\TenantMembership;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Modules\ModuleManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProvisioningTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public static function industries(): array
    {
        return [
            'software' => ['software_development', ['projects', 'timesheets', 'tasks']],
            'hospital' => ['hospitals', ['shifts', 'attendance', 'compliance']],
            'retail' => ['retail', ['shifts', 'payroll']],
        ];
    }

    #[DataProvider('industries')]
    public function test_provisions_a_complete_workspace_from_an_industry_template(string $industry, array $expectedModules): void
    {
        $result = $this->provision(['slug' => 'acme', 'industry_key' => $industry, 'owner_email' => 'Boss@Acme.test']);
        $tenant = $result->tenant;

        $this->assertSame(TenantStatus::Active, $tenant->status);
        $this->assertSame('acme', $tenant->slug);
        $this->assertNotEmpty($tenant->public_id);

        $modules = app(ModuleManager::class);
        foreach ($expectedModules as $key) {
            $this->assertTrue($modules->isEnabled($key, $tenant), "Expected module [$key] enabled for $industry");
        }
        // Dependencies were enabled transitively (e.g. timesheets -> projects -> tasks).
        foreach ($modules->enabledKeys($tenant) as $key) {
            foreach ($modules->dependencyClosure($key) as $dep) {
                $this->assertTrue($modules->isEnabled($dep, $tenant), "Dependency [$dep] of [$key] not enabled");
            }
        }

        $this->asTenant($tenant, function () use ($tenant, $industry, $result) {
            $roleKeys = Role::query()->pluck('key')->sort()->values()->all();
            $this->assertEqualsCanonicalizing(array_keys((require database_path('data/roles.php'))['tenant']), $roleKeys);

            $this->assertNotNull(TenantBranding::first());
            $snapshot = TenantSetting::where('group', 'industry')->where('key', 'template')->first()->value;
            $this->assertSame($industry, $snapshot['key']);

            $membership = TenantMembership::with('roles')->first();
            $this->assertTrue($membership->is_owner);
            $this->assertSame(TenantMembership::STATUS_ACTIVE, $membership->status);
            $this->assertSame(['owner'], $membership->roles->pluck('key')->all());

            $this->assertTrue(AuditLog::where('event', 'tenant.provisioned')->exists());
        });

        $this->assertSame('boss@acme.test', $result->owner->email);
    }

    public function test_owner_with_existing_identity_is_linked_not_duplicated(): void
    {
        $existing = User::factory()->create(['email' => 'shared@person.test', 'password' => 'Original-Pass-123!']);

        $this->provision(['slug' => 'first-co', 'owner_email' => 'shared@person.test']);
        $this->provision(['slug' => 'second-co', 'owner_email' => 'shared@person.test']);

        $this->assertSame(1, User::where('email', 'shared@person.test')->count());
        $this->assertTrue(Hash::check('Original-Pass-123!', $existing->fresh()->password));
        $this->assertSame(2, $existing->memberships()->count());
    }

    public function test_tenant_roles_never_receive_platform_permissions(): void
    {
        $tenant = $this->tenant();

        $this->asTenant($tenant, function () {
            $guards = Role::query()->with('permissions')->get()
                ->flatMap(fn ($r) => $r->permissions->pluck('guard'))->unique()->values()->all();
            $this->assertSame([Permission::GUARD_TENANT], $guards);
        });
    }

    public function test_trial_provisioning_sets_trial_status_and_expiry(): void
    {
        $tenant = $this->tenant(['trial_days' => 14]);

        $this->assertSame(TenantStatus::Trial, $tenant->status);
        $this->assertEqualsWithDelta(now()->addDays(14)->timestamp, $tenant->trial_ends_at->timestamp, 5);
    }

    public function test_explicit_module_selection_overrides_template(): void
    {
        $tenant = $this->tenant(['modules' => ['timesheets']]);
        $modules = app(ModuleManager::class);

        $this->assertTrue($modules->isEnabled('timesheets', $tenant));
        $this->assertTrue($modules->isEnabled('projects', $tenant));
        $this->assertTrue($modules->isEnabled('tasks', $tenant));
        $this->assertFalse($modules->isEnabled('payroll', $tenant));
    }

    public function test_reserved_invalid_and_duplicate_slugs_are_rejected(): void
    {
        $this->provision(['slug' => 'taken']);

        foreach (['admin', 'platform', 'Bad Slug', 'a', '-edge', 'double--hyphen', 'taken'] as $slug) {
            try {
                $this->provision(['slug' => $slug]);
                $this->fail("Slug [$slug] should have been rejected");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('slug', $e->errors());
            }
        }
    }

    public function test_failed_provisioning_rolls_back_completely(): void
    {
        try {
            $this->provision(['slug' => 'broken', 'branding' => ['primary_color' => 'red;}body{display:none']]);
            $this->fail('Invalid branding should abort provisioning');
        } catch (\InvalidArgumentException) {
        }

        $this->assertDatabaseMissing('tenants', ['slug' => 'broken']);
        $this->assertSame(0, Role::withoutTenancy()->where('guard', 'tenant')->count());
    }

    public function test_owner_gets_the_temporary_password_and_platform_can_reset_it(): void
    {
        $result = $this->provision(['slug' => 'acme', 'owner_password' => 'Owner-Temp-123!']);
        $owner = $result->owner->fresh();
        $this->assertTrue(Hash::check('Owner-Temp-123!', $owner->password));
        $this->assertTrue($owner->mustChangePassword());

        $this->post('/t/acme/login', ['email' => $owner->email, 'password' => 'Owner-Temp-123!'])->assertRedirect('/t/acme/dashboard');
        $this->get('/t/acme/dashboard')->assertRedirect('/t/acme/account/security');

        $admin = $this->platformAdmin();
        $this->actingAs($admin, 'platform')->get('/platform/tenants/acme')->assertOk()->assertSee(__('tenants.actions.reset_owner_password'));
        $this->put("/platform/tenants/{$result->tenant->slug}/owner-password", [
            'password' => 'Owner-Reset-456!', 'password_confirmation' => 'Owner-Reset-456!',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('Owner-Reset-456!', $owner->fresh()->password));
        $this->assertTrue($owner->fresh()->mustChangePassword());
    }
}
