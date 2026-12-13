<?php

namespace Tests\Feature\Billing;

use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\TaxRate;
use App\Services\Billing\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BillingHelpers;
use Tests\TestCase;

/** Every billing screen renders with realistic data for each role that may see it. */
class BillingPagesRenderTest extends TestCase
{
    use BillingHelpers, RefreshDatabase;

    protected bool $seed = true;

    public function test_all_billing_pages_render(): void
    {
        Notification::fake();
        TaxRate::create(['name' => 'VAT', 'rate_bp' => 2000, 'is_default' => true]);
        Coupon::create(['code' => 'HELLO', 'type' => 'fixed', 'value' => 1000, 'currency' => 'INR']);
        $result = $this->provision(['currency' => 'INR']);
        $owner = $this->owner($result);
        $tenant = $result->tenant;
        $plan = $this->plan(['billing_model' => 'module_based', 'module_prices' => ['payroll' => 5000]]);
        app(SubscriptionService::class)->subscribe($tenant, $plan, ['module_keys' => ['payroll']]);
        $invoice = $this->context()->bypass(fn () => Invoice::withoutTenancy()->where('tenant_id', $tenant->id)->firstOrFail());

        $this->actingAs($this->platformAdmin(), 'platform');
        foreach ([
            '/platform', '/platform/plans', '/platform/plans/create', "/platform/plans/{$plan->id}/edit",
            '/platform/billing/settings', '/platform/billing/events', '/platform/invoices', '/platform/invoices?status=overdue',
            "/platform/invoices/{$invoice->public_id}", "/platform/tenants/{$tenant->slug}/subscription",
            "/platform/tenants/{$tenant->slug}/invoices/create", '/platform/tenants/create/1',
        ] as $url) {
            $this->get($url)->assertOk();
        }

        $this->actingAsMember($owner, $tenant);
        $this->get("/t/{$tenant->slug}/billing")->assertOk()->assertSee($plan->name);
        $this->get("/t/{$tenant->slug}/billing/invoices/{$invoice->public_id}")->assertOk()->assertSee($invoice->number);
        $this->get("/t/{$tenant->slug}/dashboard")->assertOk()->assertSee(route('tenant.billing.index'), false);
    }
}
