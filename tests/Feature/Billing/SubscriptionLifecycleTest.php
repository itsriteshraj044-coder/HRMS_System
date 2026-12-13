<?php

namespace Tests\Feature\Billing;

use App\Enums\TenantStatus;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Models\TaxRate;
use App\Notifications\Billing\InvoiceIssuedNotification;
use App\Notifications\Billing\SubscriptionNotice;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BillingHelpers;
use Tests\TestCase;

class SubscriptionLifecycleTest extends TestCase
{
    use BillingHelpers, RefreshDatabase;

    protected bool $seed = true;

    private function svc(): SubscriptionService
    {
        return app(SubscriptionService::class);
    }

    private function invoices($tenant)
    {
        return $this->context()->bypass(fn () => Invoice::withoutTenancy()->where('tenant_id', $tenant->id)->orderBy('id')->get());
    }

    public function test_trial_converts_to_paid_period_with_setup_fee_and_tax(): void
    {
        Notification::fake();
        TaxRate::create(['name' => 'GST', 'rate_bp' => 1800, 'country_code' => 'IN']);
        $result = $this->provision(['country_code' => 'IN']);
        $this->owner($result);
        $tenant = $result->tenant;
        $plan = $this->plan(['setup_fee_minor' => 50000]);

        $sub = $this->svc()->subscribe($tenant, $plan, ['trial' => true, 'trial_days' => 10]);
        $this->assertSame(Subscription::TRIALING, $sub->status);
        $this->assertSame(TenantStatus::Trial, $tenant->fresh()->status);
        $this->assertCount(0, $this->invoices($tenant));

        $this->travel(11)->days();
        $stats = $this->svc()->runLifecycle();
        $this->assertSame(1, $stats['converted']);

        $sub->refresh();
        $this->assertSame(Subscription::ACTIVE, $sub->status);
        $this->assertSame(TenantStatus::Active, $tenant->fresh()->status);
        $invoice = $this->invoices($tenant)->sole();
        $this->assertSame(Invoice::ISSUED, $invoice->status);
        $this->assertSame(150000, $invoice->subtotal_minor);
        $this->assertSame(27000, $invoice->tax_minor);
        $this->assertSame(177000, $invoice->total_minor);
        $this->assertMatchesRegularExpression('/^INV-\d{4}-000001$/', $invoice->number);
        Notification::assertSentTo($result->owner, InvoiceIssuedNotification::class);

        // Idempotent: a second run the same day does nothing more.
        $this->svc()->runLifecycle();
        $this->assertCount(1, $this->invoices($tenant));
    }

    public function test_unpaid_invoice_goes_past_due_then_expires_and_payment_reinstates(): void
    {
        Notification::fake();
        $result = $this->provision();
        $this->owner($result);
        $tenant = $result->tenant;
        $sub = $this->svc()->subscribe($tenant, $this->plan(['grace_days' => 5]));
        $invoice = $this->invoices($tenant)->sole();

        $this->travel(config('billing.due_days') + 1)->days();
        $this->assertSame(1, $this->svc()->runLifecycle()['past_due']);
        $this->assertSame(Subscription::PAST_DUE, $sub->fresh()->status);
        $this->assertSame(TenantStatus::Active, $tenant->fresh()->status, 'Past-due keeps full access during grace');
        Notification::assertSentTo($result->owner, SubscriptionNotice::class, fn ($n) => $n->type === 'past_due');

        $this->travel(6)->days();
        $this->assertSame(1, $this->svc()->runLifecycle()['expired']);
        $this->assertSame(Subscription::EXPIRED, $sub->fresh()->status);
        $this->assertSame(TenantStatus::Expired, $tenant->fresh()->status);
        Notification::assertSentTo($result->owner, SubscriptionNotice::class, fn ($n) => $n->type === 'expired');

        app(InvoiceService::class)->recordPayment($invoice, ['method' => 'bank_transfer', 'amount_minor' => $invoice->total_minor]);
        $this->assertSame(Subscription::ACTIVE, $sub->fresh()->status);
        $this->assertSame(TenantStatus::Active, $tenant->fresh()->status);
    }

    public function test_expired_workspace_is_read_only_but_billing_works_and_data_is_kept(): void
    {
        $result = $this->provision();
        $owner = $this->owner($result);
        $tenant = $result->tenant;
        $sub = $this->svc()->subscribe($tenant, $this->plan());
        $this->svc()->expire($sub);

        $this->actingAsMember($owner, $tenant);
        $this->get("/t/{$tenant->slug}/members")->assertOk()->assertSee(__('billing.expired.banner'));
        $this->post("/t/{$tenant->slug}/members", ['name' => 'X', 'email' => 'x@x.test', 'roles' => [1]])
            ->assertRedirect()->assertSessionHas('error', __('billing.expired.read_only'));
        $this->get("/t/{$tenant->slug}/billing")->assertOk();
        $this->post("/t/{$tenant->slug}/logout")->assertRedirect();

        config(['billing.expired_access' => 'billing_only']);
        $this->actingAsMember($owner, $tenant);
        $this->get("/t/{$tenant->slug}/members")->assertRedirect(route('tenant.billing.index', ['tenant' => $tenant->slug]));
    }

    public function test_renewal_invoices_next_period_and_applies_scheduled_downgrade(): void
    {
        Notification::fake();
        $tenant = $this->tenant();
        $pro = $this->plan(['price_minor' => 200000]);
        $basic = $this->plan(['price_minor' => 80000]);
        $sub = $this->svc()->subscribe($tenant, $pro);
        $firstEnd = $sub->current_period_end->copy();

        $this->svc()->changePlan($sub, $basic);
        $sub->refresh();
        $this->assertSame($basic->id, $sub->scheduled_plan_id, 'Downgrade waits for period end');
        $this->assertSame($pro->id, $sub->plan_id);

        $this->travelTo($firstEnd->copy()->addHour());
        $this->assertSame(1, $this->svc()->runLifecycle()['renewed']);
        $sub->refresh();
        $this->assertSame($basic->id, $sub->plan_id);
        $this->assertNull($sub->scheduled_plan_id);
        $this->assertTrue($sub->current_period_start->equalTo($firstEnd));
        $renewal = $this->invoices($tenant)->last();
        $this->assertSame('renewal', $renewal->kind);
        $this->assertSame(80000, $renewal->total_minor);
    }

    public function test_upgrade_mid_period_creates_prorated_invoice(): void
    {
        Notification::fake();
        $tenant = $this->tenant();
        $basic = $this->plan(['price_minor' => 100000, 'billing_interval' => 'monthly']);
        $pro = $this->plan(['price_minor' => 300000, 'billing_interval' => 'monthly']);

        $this->travelTo(now()->startOfDay());
        $sub = $this->svc()->subscribe($tenant, $basic);
        $total = $sub->current_period_end->getTimestamp() - $sub->current_period_start->getTimestamp();

        $this->travel(intdiv($total, 2))->seconds();
        $this->svc()->changePlan($sub, $pro);

        $proration = $this->invoices($tenant)->last();
        $this->assertSame('proration', $proration->kind);
        $items = $this->context()->bypass(fn () => $proration->items()->get()->keyBy('type'));
        $this->assertSame(-50000, $items['proration_credit']->amount_minor);
        $this->assertSame(150000, $items['proration_charge']->amount_minor);
        $this->assertSame(100000, $proration->total_minor);
        $this->assertSame($pro->id, $sub->fresh()->plan_id);
    }

    public function test_cancel_at_period_end_stops_renewal_and_restricts_after(): void
    {
        Notification::fake();
        $tenant = $this->tenant();
        $sub = $this->svc()->subscribe($tenant, $this->plan());
        app(InvoiceService::class)->recordPayment($this->invoices($tenant)->sole(), ['method' => 'cash', 'amount_minor' => 100000]);

        $this->svc()->cancel($sub);
        $this->assertSame(TenantStatus::Active, $tenant->fresh()->status);

        $this->travelTo($sub->current_period_end->copy()->addMinute());
        $this->assertSame(1, $this->svc()->runLifecycle()['cancelled']);
        $this->assertSame(Subscription::CANCELLED, $sub->fresh()->status);
        $this->assertSame(TenantStatus::Expired, $tenant->fresh()->status);
        $this->assertCount(1, $this->invoices($tenant), 'No renewal invoice after cancellation');
    }

    public function test_reminders_are_sent_once_per_offset(): void
    {
        Notification::fake();
        $result = $this->provision();
        $this->owner($result);
        $sub = $this->svc()->subscribe($result->tenant, $this->plan(), ['trial' => true, 'trial_days' => 10]);

        $this->travel(7)->days(); // 3 days left
        $this->assertSame(1, $this->svc()->runLifecycle()['reminders']);
        $this->assertSame(0, $this->svc()->runLifecycle()['reminders']);
        $this->travel(2)->days(); // 1 day left
        $this->assertSame(1, $this->svc()->runLifecycle()['reminders']);
        Notification::assertSentToTimes($result->owner, SubscriptionNotice::class, 2);
        $this->assertSame(Subscription::TRIALING, $sub->fresh()->status);
    }

    public function test_suspended_workspace_is_not_reactivated_by_billing(): void
    {
        $tenant = $this->tenant();
        $tenant->forceFill(['status' => TenantStatus::Suspended])->save();
        $this->svc()->subscribe($tenant, $this->plan());
        $this->assertSame(TenantStatus::Suspended, $tenant->fresh()->status);
    }

    public function test_billing_run_command_is_scheduled_and_runs(): void
    {
        $this->artisan('hrms:billing-run')->assertSuccessful();
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->map->command->implode(' ');
        $this->assertStringContainsString('hrms:billing-run', $events);
    }
}
