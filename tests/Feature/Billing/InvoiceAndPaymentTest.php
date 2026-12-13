<?php

namespace Tests\Feature\Billing;

use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\BillingHelpers;
use Tests\TestCase;

class InvoiceAndPaymentTest extends TestCase
{
    use BillingHelpers, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function invoiceFor($tenant): Invoice
    {
        return $this->context()->bypass(fn () => Invoice::withoutTenancy()->where('tenant_id', $tenant->id)->latest('id')->firstOrFail());
    }

    public function test_platform_creates_manual_invoice_with_coupon_and_records_partial_then_full_payment(): void
    {
        $tenant = $this->tenant(['currency' => 'USD']);
        Coupon::create(['code' => 'launch10', 'type' => 'percent', 'value' => 1000]);
        $admin = $this->platformAdmin('billing_admin');
        $this->actingAs($admin, 'platform');

        $this->post("/platform/tenants/{$tenant->slug}/invoices", [
            'currency' => 'usd',
            'tax_rate_id' => 'none',
            'coupon' => 'LAUNCH10',
            'issue' => '1',
            'items' => [
                ['type' => 'setup', 'description' => 'Data migration', 'quantity' => 1, 'unit_price' => '250.00'],
                ['type' => 'maintenance', 'description' => 'Annual maintenance', 'quantity' => 2, 'unit_price' => '125.50'],
            ],
        ])->assertSessionHasNoErrors();

        $invoice = $this->invoiceFor($tenant);
        $this->assertSame(Invoice::ISSUED, $invoice->status);
        $this->assertSame(50100, $invoice->subtotal_minor);
        $this->assertSame(5010, $invoice->discount_minor);
        $this->assertSame(45090, $invoice->total_minor);
        $this->assertSame(1, Coupon::first()->redeemed_count);

        $this->get("/platform/invoices/{$invoice->public_id}")->assertOk()->assertSee('Data migration');

        $this->post("/platform/invoices/{$invoice->public_id}/payments", ['method' => 'bank_transfer', 'amount' => '500.00', 'paid_at' => now()->toDateString()])
            ->assertSessionHasErrors('amount');
        $this->post("/platform/invoices/{$invoice->public_id}/payments", ['method' => 'bank_transfer', 'amount' => '200.00', 'paid_at' => now()->toDateString(), 'reference' => 'UTR123'])
            ->assertSessionHasNoErrors();
        $this->assertSame(Invoice::PARTIALLY_PAID, $invoice->fresh()->status);

        $this->post("/platform/invoices/{$invoice->public_id}/payments", ['method' => 'cheque', 'amount' => '250.90', 'paid_at' => now()->toDateString()])
            ->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(Invoice::PAID, $invoice->status);
        $this->assertSame(0, $invoice->balanceMinor());
        $receipts = $this->context()->bypass(fn () => Payment::withoutTenancy()->pluck('receipt_number')->all());
        $this->assertCount(2, array_unique($receipts));
        $this->assertSame($admin->id, $this->context()->bypass(fn () => Payment::withoutTenancy()->first()->recorded_by_admin_id));
    }

    public function test_pdf_downloads_for_platform_and_owning_tenant_only(): void
    {
        $a = $this->provision(['currency' => 'INR']);
        $b = $this->provision();
        $ownerA = $this->owner($a);
        $ownerB = $this->owner($b);
        app(SubscriptionService::class)->subscribe($a->tenant, $this->plan());
        $invoice = $this->invoiceFor($a->tenant);

        $this->actingAs($this->platformAdmin('billing_admin'), 'platform')
            ->get("/platform/invoices/{$invoice->public_id}/pdf")
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->actingAsMember($ownerA, $a->tenant)->get("/t/{$a->tenant->slug}/billing")->assertOk()->assertSee($invoice->number);
        $pdf = $this->actingAsMember($ownerA, $a->tenant)->get("/t/{$a->tenant->slug}/billing/invoices/{$invoice->public_id}/pdf");
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        // Another tenant cannot reach it, even with the public id.
        $this->actingAsMember($ownerB, $b->tenant)->get("/t/{$b->tenant->slug}/billing/invoices/{$invoice->public_id}")->assertNotFound();
        $this->actingAsMember($ownerB, $b->tenant)->get("/t/{$b->tenant->slug}/billing/invoices/{$invoice->public_id}/pdf")->assertNotFound();
    }

    public function test_employees_cannot_see_billing(): void
    {
        $tenant = $this->tenant();
        $employee = $this->member($tenant, ['employee']);
        $this->actingAsMember($employee, $tenant)->get("/t/{$tenant->slug}/billing")->assertForbidden();
    }

    public function test_void_rules(): void
    {
        $tenant = $this->tenant();
        $service = app(InvoiceService::class);
        $inv = $service->create($tenant, [['type' => 'custom', 'description' => 'X', 'quantity' => 1, 'unit_minor' => 1000]]);
        $service->recordPayment($inv, ['method' => 'cash', 'amount_minor' => 500]);

        $this->expectException(ValidationException::class);
        $service->void($inv->fresh(), 'mistake');
    }

    public function test_coupon_rules(): void
    {
        $tenant = $this->tenant(['currency' => 'INR']);
        $service = app(InvoiceService::class);
        $expired = Coupon::create(['code' => 'OLD', 'type' => 'percent', 'value' => 500, 'valid_until' => now()->subDay()]);
        $usd = Coupon::create(['code' => 'USD5', 'type' => 'fixed', 'value' => 500, 'currency' => 'USD']);
        $once = Coupon::create(['code' => 'ONCE', 'type' => 'percent', 'value' => 500, 'max_redemptions' => 1]);
        $item = [['type' => 'custom', 'description' => 'X', 'quantity' => 1, 'unit_minor' => 1000]];

        foreach ([$expired, $usd] as $c) {
            try {
                $service->create($tenant, $item, ['coupon' => $c]);
                $this->fail("Coupon {$c->code} accepted");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $service->create($tenant, $item, ['coupon' => $once]);
        $this->expectException(ValidationException::class);
        $service->create($tenant, $item, ['coupon' => $once->fresh()]);
    }

    public function test_invoice_numbers_are_sequential_and_drafts_have_none(): void
    {
        $tenant = $this->tenant();
        $s = app(InvoiceService::class);
        $item = [['type' => 'custom', 'description' => 'X', 'quantity' => 1, 'unit_minor' => 1000]];
        $one = $s->create($tenant, $item);
        $draft = $s->create($tenant, $item, ['issue' => false]);
        $two = $s->create($tenant, $item);

        $this->assertNull($draft->number);
        $this->assertSame((int) substr($one->number, -6) + 1, (int) substr($two->number, -6));
        $s->issue($draft->fresh());
        $this->assertSame((int) substr($two->number, -6) + 1, (int) substr($draft->fresh()->number, -6));
    }

    public function test_support_admin_cannot_manage_billing(): void
    {
        $tenant = $this->tenant();
        $this->actingAs($this->platformAdmin('support_admin'), 'platform');
        $this->get('/platform/invoices')->assertForbidden();
        $this->get("/platform/tenants/{$tenant->slug}/subscription")->assertOk();
        $this->post("/platform/tenants/{$tenant->slug}/subscription", ['plan_id' => $this->plan()->id])->assertForbidden();
    }
}
