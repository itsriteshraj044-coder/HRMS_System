<?php

namespace Tests\Feature\Platform;

use App\Enums\TenantStatus;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Modules\ModuleManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OnboardingWizardTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function steps(): array
    {
        return [
            1 => ['name' => 'Globex Health', 'slug' => 'globex', 'legal_name' => 'Globex Health Pvt Ltd', 'email' => 'hr@globex.test', 'phone' => '+91 98765 43210', 'website' => 'https://globex.test', 'address' => 'Pune'],
            2 => ['industry_key' => 'hospitals'],
            3 => ['branding' => ['product_name' => 'Globex People', 'primary_color' => '#0f766e', 'login_heading' => '<b>Welcome</b> to Globex', 'show_powered_by' => '0']],
            4 => ['owner_name' => 'Hank Scorpio', 'owner_email' => 'Hank@Globex.test', 'owner_password' => 'Hank-Temp-Pass-1!', 'owner_password_confirmation' => 'Hank-Temp-Pass-1!'],
            5 => ['modules' => ['timesheets', 'payroll']],
            6 => ['status' => 'trial', 'trial_days' => '21', 'max_employees' => '250', 'max_admins' => '5'],
            7 => ['country_code' => 'IN', 'timezone' => 'Asia/Kolkata', 'locale' => 'en', 'currency' => 'INR', 'date_format' => 'd/m/Y', 'week_starts_on' => '1', 'financial_year_start_month' => '4'],
            8 => ['hr_policy' => ['template_key' => 'hospitals', 'apply' => ['departments', 'leave_categories', 'shift_structures']]],
            9 => ['domain_type' => 'custom', 'domain' => 'HR.Globex-Health.com'],
        ];
    }

    public function test_full_wizard_provisions_a_configured_workspace_with_the_owner_password(): void
    {
        $admin = $this->platformAdmin();
        $this->actingAs($admin, 'platform');

        $this->get('/platform/tenants/create')->assertRedirect(route('platform.onboarding.show', 1));
        foreach ($this->steps() as $step => $data) {
            $this->get("/platform/tenants/create/{$step}")->assertOk();
            $this->post("/platform/tenants/create/{$step}", $data)
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('platform.onboarding.show', $step + 1));
        }
        $this->get('/platform/tenants/create/10')->assertOk()->assertSee('Globex Health')->assertSee('hr.globex-health.com');

        $response = $this->post('/platform/tenants/create/10');
        $tenant = Tenant::where('slug', 'globex')->firstOrFail();
        $response->assertRedirect(route('platform.tenants.show', $tenant));

        $this->assertSame(TenantStatus::Trial, $tenant->status);
        $this->assertSame('Globex Health Pvt Ltd', $tenant->legal_name);
        $this->assertSame('Asia/Kolkata', $tenant->timezone);
        $this->assertSame('INR', $tenant->currency);
        $this->assertSame(4, $tenant->financial_year_start_month);
        $this->assertSame(250, $tenant->max_employees);
        $this->assertEqualsWithDelta(now()->addDays(21)->timestamp, $tenant->trial_ends_at->timestamp, 5);

        $modules = app(ModuleManager::class);
        foreach (['timesheets', 'projects', 'tasks', 'payroll', 'employees'] as $key) {
            $this->assertTrue($modules->isEnabled($key, $tenant), "$key should be enabled");
        }
        $this->assertFalse($modules->isEnabled('recruitment', $tenant));

        $this->asTenant($tenant, function () {
            $branding = $this->context()->get()->branding;
            $this->assertSame('#0F766E', $branding->primary_color);
            $this->assertSame('Welcome to Globex', $branding->login_heading);
            $this->assertFalse($branding->show_powered_by);

            $policy = TenantSetting::where('group', 'hr_policy')->where('key', 'defaults')->first()->value;
            $this->assertSame('hospitals', $policy['source']);
            $this->assertSame(['departments', 'leave_categories', 'shift_structures'], $policy['parts']);
            $this->assertArrayHasKey('leave_categories', $policy['config']);
            $this->assertArrayNotHasKey('designations', $policy['config']);

            $domain = TenantDomain::first();
            $this->assertSame('hr.globex-health.com', $domain->domain);
            $this->assertSame(TenantDomain::STATUS_VERIFIED, $domain->status);
            $this->assertTrue(AuditLog::where('event', 'tenant.provisioned')->where('actor_type', 'platform_admin')->exists());
        });

        $owner = User::where('email', 'hank@globex.test')->firstOrFail();
        $this->assertTrue(Hash::check('Hank-Temp-Pass-1!', $owner->password));
        $this->assertTrue($owner->mustChangePassword());
        $this->assertSame('active', $owner->membershipFor($tenant)->status);
        $this->assertNull(session('hrms.onboarding'));
    }

    public function test_steps_cannot_be_skipped(): void
    {
        $this->actingAs($this->platformAdmin(), 'platform');
        $this->post('/platform/tenants/create/1', $this->steps()[1]);

        $this->get('/platform/tenants/create/5')->assertRedirect(route('platform.onboarding.show', 2));
        $this->post('/platform/tenants/create/10')->assertRedirect(route('platform.onboarding.show', 2));
        $this->assertDatabaseMissing('tenants', ['slug' => 'globex']);
    }

    public function test_each_step_is_validated_server_side(): void
    {
        $this->actingAs($this->platformAdmin(), 'platform');
        $this->tenant(['slug' => 'taken']);

        $this->post('/platform/tenants/create/1', ['name' => 'X', 'slug' => 'admin'])->assertSessionHasErrors('slug');
        $this->post('/platform/tenants/create/1', ['name' => 'X', 'slug' => 'taken'])->assertSessionHasErrors('slug');
        $this->post('/platform/tenants/create/1', ['name' => 'X', 'slug' => 'ok-co', 'website' => 'javascript:alert(1)'])->assertSessionHasErrors('website');
        $this->post('/platform/tenants/create/1', $this->steps()[1])->assertSessionHasNoErrors();

        $this->post('/platform/tenants/create/2', ['industry_key' => 'not-real'])->assertSessionHasErrors('industry_key');
        $this->post('/platform/tenants/create/2', ['industry_key' => 'retail']);
        $this->post('/platform/tenants/create/3', ['branding' => ['primary_color' => 'red;}body{']])->assertSessionHasErrors('branding.primary_color');
        $this->post('/platform/tenants/create/3', ['branding' => []]);
        $this->post('/platform/tenants/create/4', ['owner_name' => 'A', 'owner_email' => 'nope'])->assertSessionHasErrors('owner_email');
        $this->post('/platform/tenants/create/4', ['owner_name' => 'A', 'owner_email' => 'a@b.test'])->assertSessionHasErrors('owner_password');
        $this->post('/platform/tenants/create/4', ['owner_name' => 'A', 'owner_email' => 'a@b.test', 'owner_password' => 'weak', 'owner_password_confirmation' => 'weak'])->assertSessionHasErrors('owner_password');
        $this->post('/platform/tenants/create/4', ['owner_name' => 'A', 'owner_email' => 'a@b.test', 'owner_password' => 'Strong-Pass-123!', 'owner_password_confirmation' => 'Strong-Pass-123!'])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('owner_password', session('hrms.onboarding'));
        $this->post('/platform/tenants/create/5', ['modules' => ['bogus']])->assertSessionHasErrors('modules.0');
        $this->post('/platform/tenants/create/5', ['modules' => []]);
        $this->post('/platform/tenants/create/6', ['status' => 'trial'])->assertSessionHasErrors('trial_days');
        $this->post('/platform/tenants/create/6', ['status' => 'active']);
        $this->post('/platform/tenants/create/7', array_merge($this->steps()[7], ['timezone' => 'Mars/Olympus']))->assertSessionHasErrors('timezone');
        $this->post('/platform/tenants/create/7', $this->steps()[7]);
        $this->post('/platform/tenants/create/8', ['hr_policy' => ['apply' => ['secret_sauce']]])->assertSessionHasErrors('hr_policy.apply.0');
        $this->post('/platform/tenants/create/8', ['hr_policy' => ['apply' => []]]);
        $this->post('/platform/tenants/create/9', ['domain_type' => 'custom', 'domain' => 'localhost'])->assertSessionHasErrors('domain');
        $this->post('/platform/tenants/create/9', ['domain_type' => 'custom', 'domain' => 'not a domain'])->assertSessionHasErrors('domain');
        $this->post('/platform/tenants/create/9', ['domain_type' => 'subdomain', 'domain' => 'x'])->assertSessionHasErrors('domain_type');
    }

    public function test_launch_revalidates_and_sends_back_to_the_failing_step(): void
    {
        $this->actingAs($this->platformAdmin(), 'platform');
        foreach ($this->steps() as $step => $data) {
            $this->post("/platform/tenants/create/{$step}", $data);
        }

        // Someone else takes the slug before launch.
        $this->tenant(['slug' => 'globex']);

        $this->post('/platform/tenants/create/10')
            ->assertRedirect(route('platform.onboarding.show', 1))
            ->assertSessionHasErrors('slug');
        $this->assertSame(1, Tenant::where('slug', 'globex')->count());
    }

    public function test_cancel_discards_the_draft(): void
    {
        $this->actingAs($this->platformAdmin(), 'platform');
        $this->post('/platform/tenants/create/1', $this->steps()[1]);

        $this->post('/platform/tenants/create-cancel')->assertRedirect('/platform/tenants');
        $this->assertNull(session('hrms.onboarding'));
        $this->get('/platform/tenants/create')->assertRedirect(route('platform.onboarding.show', 1));
    }

    public function test_changing_industry_resets_module_and_policy_selection(): void
    {
        $this->actingAs($this->platformAdmin(), 'platform');
        foreach ([1, 2, 3, 4, 5] as $s) {
            $this->post("/platform/tenants/create/{$s}", $this->steps()[$s]);
        }
        $this->assertNotEmpty(session('hrms.onboarding.modules'));

        $this->post('/platform/tenants/create/2', ['industry_key' => 'retail']);
        $this->assertNull(session('hrms.onboarding.modules'));
    }
}
