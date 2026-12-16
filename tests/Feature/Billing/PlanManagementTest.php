<?php

namespace Tests\Feature\Billing;

use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BillingHelpers;
use Tests\TestCase;

class PlanManagementTest extends TestCase
{
    use BillingHelpers, RefreshDatabase;

    protected bool $seed = true;

    private function form(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Growth', 'billing_model' => 'per_employee', 'billing_interval' => 'monthly', 'currency' => 'inr',
            'price' => '4999', 'per_employee_price' => '99.50', 'included_employees' => '25', 'setup_fee' => '10000',
            'trial_days' => '14', 'grace_days' => '5', 'max_employees' => '500', 'modules' => ['attendance', 'payroll'],
            'features' => ['custom_domain', 'white_label'], 'is_active' => '1', 'is_public' => '1',
        ], $overrides);
    }

    public function test_billing_admin_creates_and_edits_plans(): void
    {
        $this->actingAs($this->platformAdmin('billing_admin'), 'platform');
        $this->get('/platform/plans/create')->assertOk();
        $this->post('/platform/plans', $this->form())->assertRedirect('/platform/plans');

        $plan = Plan::where('name', 'Growth')->firstOrFail();
        $this->assertSame('growth', $plan->key);
        $this->assertSame('INR', $plan->currency);
        $this->assertSame(499900, $plan->price_minor);
        $this->assertSame(9950, $plan->per_employee_minor);
        $this->assertSame(1000000, $plan->setup_fee_minor);
        $this->assertTrue($plan->hasFeature('white_label'));
        $this->assertFalse($plan->hasFeature('api_access'));
        $this->assertNull($plan->max_admins);

        $this->get('/platform/plans')->assertOk()->assertSee('Growth');
        $this->put("/platform/plans/{$plan->id}", $this->form(['name' => 'Growth+', 'price' => '5999']))->assertRedirect();
        $this->assertSame(599900, $plan->fresh()->price_minor);
        $this->put("/platform/plans/{$plan->id}", $this->form(['key' => 'hack']))->assertSessionHasErrors('key');
    }

    public function test_validation_rules(): void
    {
        $this->actingAs($this->platformAdmin(), 'platform');
        $this->post('/platform/plans', $this->form(['billing_model' => 'lifetime']))->assertSessionHasErrors('billing_interval');
        $this->post('/platform/plans', $this->form(['billing_model' => 'module_based']))->assertSessionHasErrors('module_prices');
        $this->post('/platform/plans', $this->form(['price' => '12,99']))->assertSessionHasErrors('price');
        $this->post('/platform/plans', $this->form(['modules' => ['warp_drive']]))->assertSessionHasErrors('modules.0');
        $this->post('/platform/plans', $this->form(['billing_model' => 'module_based', 'module_prices' => ['payroll' => '1500']]))->assertSessionHasNoErrors();
        $this->assertSame(['payroll' => 150000], Plan::where('billing_model', 'module_based')->first()->module_prices);
    }

    public function test_plans_with_subscriptions_cannot_be_deleted_or_change_currency(): void
    {
        Notification::fake();
        $plan = $this->plan();
        app(\App\Services\Billing\SubscriptionService::class)->subscribe($this->tenant(), $plan, ['trial' => true]);
        $this->actingAs($this->platformAdmin(), 'platform');

        $this->delete("/platform/plans/{$plan->id}")->assertSessionHasErrors('plan');
        $this->put("/platform/plans/{$plan->id}", $this->form(['currency' => 'USD', 'billing_model' => 'fixed']))->assertSessionHasErrors('currency');
        $this->assertNotNull($plan->fresh());
    }

    public function test_support_admin_cannot_manage_plans(): void
    {
        $this->actingAs($this->platformAdmin('support_admin'), 'platform');
        $this->get('/platform/plans')->assertForbidden();
        $this->post('/platform/plans', $this->form())->assertForbidden();
    }

    public function test_onboarding_with_plan_starts_subscription_and_syncs_modules(): void
    {
        Notification::fake();
        $plan = $this->plan(['modules' => ['payroll'], 'max_employees' => 75]);
        $this->actingAs($this->platformAdmin(), 'platform');
        $steps = [
            1 => ['name' => 'Acme', 'slug' => 'acme-co'],
            2 => ['industry_key' => 'retail'],
            3 => ['branding' => []],
            4 => ['owner_name' => 'Ann', 'owner_email' => 'ann@acme.test', 'owner_password' => 'Owner-Temp-123!', 'owner_password_confirmation' => 'Owner-Temp-123!'],
            5 => ['modules' => []],
            6 => ['status' => 'trial', 'trial_days' => '21', 'plan_id' => $plan->id],
            7 => ['country_code' => 'IN', 'timezone' => 'Asia/Kolkata', 'locale' => 'en', 'currency' => 'INR', 'date_format' => 'd/m/Y', 'week_starts_on' => '1', 'financial_year_start_month' => '4'],
            8 => ['hr_policy' => ['apply' => []]],
            9 => ['domain_type' => 'none'],
        ];
        foreach ($steps as $s => $data) {
            $this->post("/platform/tenants/create/{$s}", $data)->assertSessionHasNoErrors();
        }
        $this->post('/platform/tenants/create/10')->assertRedirect();

        $tenant = \App\Models\Tenant::where('slug', 'acme-co')->firstOrFail();
        $e = app(\App\Services\Billing\Entitlements::class);
        $sub = $e->currentSubscription($tenant);
        $this->assertSame($plan->id, $sub->plan_id);
        $this->assertSame('trialing', $sub->status);
        $this->assertSame(75, $e->limit($tenant, 'max_employees'));
        $this->assertTrue(app(\App\Services\Modules\ModuleManager::class)->isEnabled('payroll', $tenant));

        $this->post('/platform/tenants/create/1', ['name' => 'P', 'slug' => 'pend-co']);
        foreach ([2, 3, 4, 5] as $s) {
            $this->post("/platform/tenants/create/{$s}", $steps[$s]);
        }
        $this->post('/platform/tenants/create/6', ['status' => 'pending', 'plan_id' => $plan->id])->assertSessionHasErrors('plan_id');
    }

    public function test_dashboard_shows_commercial_kpis(): void
    {
        Notification::fake();
        app(\App\Services\Billing\SubscriptionService::class)->subscribe($this->tenant(), $this->plan(['price_minor' => 1200000, 'billing_interval' => 'yearly']));
        $this->actingAs($this->platformAdmin(), 'platform')->get('/platform')->assertOk()->assertSee('₹1,000.00', false)->assertSee(__('billing.kpi.mrr'));
    }
}
