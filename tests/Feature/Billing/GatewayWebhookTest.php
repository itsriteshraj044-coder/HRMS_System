<?php

namespace Tests\Feature\Billing;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentGatewayEvent;
use App\Services\Billing\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GatewayWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config([
            'billing.gateways.razorpay' => ['enabled' => true, 'key_id' => 'rzp_test', 'key_secret' => 'sk', 'webhook_secret' => 'whsec_rzp'],
            'billing.gateways.stripe' => ['enabled' => true, 'secret_key' => 'sk_test', 'webhook_secret' => 'whsec_stripe', 'tolerance' => 300],
            'billing.gateways.paypal' => ['enabled' => true, 'mode' => 'sandbox', 'client_id' => 'cid', 'client_secret' => 'cs', 'webhook_id' => 'WH-1'],
        ]);
    }

    /** @return array{0:\App\Models\Tenant,1:\App\Models\User,2:Invoice} */
    private function openInvoice(): array
    {
        $result = $this->provision(['currency' => 'INR']);
        $owner = $this->owner($result);
        $invoice = app(InvoiceService::class)->create($result->tenant, [['type' => 'custom', 'description' => 'Licence', 'quantity' => 1, 'unit_minor' => 250000]], ['no_tax' => true]);

        return [$result->tenant, $owner, $invoice];
    }

    private function razorpayCheckout(): array
    {
        [$tenant, $owner, $invoice] = $this->openInvoice();
        Http::fake(['api.razorpay.com/*' => Http::response(['id' => 'plink_123', 'short_url' => 'https://rzp.io/i/abc'])]);
        $this->actingAsMember($owner, $tenant)
            ->post("/t/{$tenant->slug}/billing/invoices/{$invoice->public_id}/checkout", ['gateway' => 'razorpay'])
            ->assertRedirect('https://rzp.io/i/abc');
        Http::assertSent(fn ($r) => $r['amount'] === 250000 && $r['currency'] === 'INR' && $r['notes']['invoice'] === $invoice->public_id);

        return [$tenant, $invoice];
    }

    private function razorpayPayload(int $amount = 250000, string $paymentId = 'pay_1'): string
    {
        return json_encode(['event' => 'payment_link.paid', 'payload' => [
            'payment_link' => ['entity' => ['id' => 'plink_123']],
            'payment' => ['entity' => ['id' => $paymentId, 'amount' => $amount, 'currency' => 'INR']],
        ]]);
    }

    private function postRaw(string $uri, string $body, array $headers)
    {
        $server = ['CONTENT_TYPE' => 'application/json'];
        foreach ($headers as $k => $v) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $k))] = $v;
        }

        return $this->call('POST', $uri, [], [], [], $server, $body);
    }

    public function test_razorpay_webhook_settles_invoice_exactly_once(): void
    {
        [, $invoice] = $this->razorpayCheckout();
        $body = $this->razorpayPayload();
        $sig = hash_hmac('sha256', $body, 'whsec_rzp');

        $this->postRaw('/webhooks/billing/razorpay', $body, ['X-Razorpay-Signature' => $sig, 'X-Razorpay-Event-Id' => 'evt_1'])
            ->assertOk()->assertJson(['status' => 'processed']);
        $this->postRaw('/webhooks/billing/razorpay', $body, ['X-Razorpay-Signature' => $sig, 'X-Razorpay-Event-Id' => 'evt_1'])
            ->assertOk()->assertJson(['status' => 'duplicate']);
        // Same payment re-sent as a different event id: still one payment.
        $this->postRaw('/webhooks/billing/razorpay', $body, ['X-Razorpay-Signature' => $sig, 'X-Razorpay-Event-Id' => 'evt_2'])->assertOk();

        $this->assertSame(Invoice::PAID, $this->context()->bypass(fn () => Invoice::withoutTenancy()->find($invoice->id))->status);
        $this->assertSame(1, $this->context()->bypass(fn () => Payment::withoutTenancy()->count()));
    }

    public function test_bad_signature_is_rejected_and_nothing_is_recorded(): void
    {
        $this->razorpayCheckout();
        $body = $this->razorpayPayload();
        $this->postRaw('/webhooks/billing/razorpay', $body, ['X-Razorpay-Signature' => hash_hmac('sha256', $body, 'wrong'), 'X-Razorpay-Event-Id' => 'e'])->assertStatus(400);
        $this->postRaw('/webhooks/billing/razorpay', $body, ['X-Razorpay-Event-Id' => 'e'])->assertStatus(400);
        $this->assertSame(0, PaymentGatewayEvent::count());
    }

    public function test_amount_mismatch_fails_and_is_logged(): void
    {
        $this->razorpayCheckout();
        $body = $this->razorpayPayload(100);
        $this->postRaw('/webhooks/billing/razorpay', $body, ['X-Razorpay-Signature' => hash_hmac('sha256', $body, 'whsec_rzp'), 'X-Razorpay-Event-Id' => 'evt_bad'])->assertStatus(500);
        $this->assertSame('failed', PaymentGatewayEvent::first()->status);
        $this->assertSame(0, $this->context()->bypass(fn () => Payment::withoutTenancy()->count()));
    }

    public function test_stripe_signature_with_timestamp_tolerance(): void
    {
        [$tenant, $owner, $invoice] = $this->openInvoice();
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1'])]);
        $this->actingAsMember($owner, $tenant)->post("/t/{$tenant->slug}/billing/invoices/{$invoice->public_id}/checkout", ['gateway' => 'stripe'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');

        $body = json_encode(['id' => 'evt_s1', 'type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_test_1', 'payment_intent' => 'pi_1', 'payment_status' => 'paid', 'amount_total' => 250000, 'currency' => 'inr',
        ]]]);
        $stale = time() - 1000;
        $this->postRaw('/webhooks/billing/stripe', $body, ['Stripe-Signature' => "t={$stale},v1=".hash_hmac('sha256', $stale.'.'.$body, 'whsec_stripe')])->assertStatus(400);

        $t = time();
        $this->postRaw('/webhooks/billing/stripe', $body, ['Stripe-Signature' => "t={$t},v1=".hash_hmac('sha256', $t.'.'.$body, 'whsec_stripe')])
            ->assertOk()->assertJson(['status' => 'processed']);
        $this->assertSame(Invoice::PAID, $this->context()->bypass(fn () => Invoice::withoutTenancy()->find($invoice->id))->status);
    }

    public function test_paypal_return_captures_and_webhook_is_verified_via_api(): void
    {
        [$tenant, $owner, $invoice] = $this->openInvoice();
        Http::fake([
            '*/v1/oauth2/token' => Http::response(['access_token' => 'tok']),
            '*/v2/checkout/orders' => Http::response(['id' => 'ORDER1', 'links' => [['rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=ORDER1']]]),
            '*/v2/checkout/orders/ORDER1/capture' => Http::response(['status' => 'COMPLETED', 'purchase_units' => [['payments' => ['captures' => [['id' => 'CAP1', 'status' => 'COMPLETED', 'amount' => ['currency_code' => 'INR', 'value' => '2500.00']]]]]]]),
            '*/v1/notifications/verify-webhook-signature' => Http::response(['verification_status' => 'SUCCESS']),
        ]);

        $this->actingAsMember($owner, $tenant)->post("/t/{$tenant->slug}/billing/invoices/{$invoice->public_id}/checkout", ['gateway' => 'paypal'])
            ->assertRedirect('https://www.sandbox.paypal.com/checkoutnow?token=ORDER1');
        $this->actingAsMember($owner, $tenant)->get("/t/{$tenant->slug}/billing/invoices/{$invoice->public_id}/return/paypal?token=ORDER1")
            ->assertRedirect()->assertSessionHas('status', __('billing.payment.thanks'));

        // The matching webhook arrives later: verified, but no double payment.
        $body = json_encode(['id' => 'WH-EVT-1', 'event_type' => 'PAYMENT.CAPTURE.COMPLETED', 'resource' => [
            'id' => 'CAP1', 'amount' => ['currency_code' => 'INR', 'value' => '2500.00'],
            'supplementary_data' => ['related_ids' => ['order_id' => 'ORDER1']],
        ]]);
        $headers = ['PAYPAL-AUTH-ALGO' => 'SHA256withRSA', 'PAYPAL-CERT-URL' => 'https://api.paypal.com/cert', 'PAYPAL-TRANSMISSION-ID' => 't1', 'PAYPAL-TRANSMISSION-SIG' => 'sig', 'PAYPAL-TRANSMISSION-TIME' => now()->toIso8601String()];
        $this->postRaw('/webhooks/billing/paypal', $body, $headers)->assertOk();
        $this->assertSame(1, $this->context()->bypass(fn () => Payment::withoutTenancy()->count()));
    }

    public function test_disabled_gateway_endpoint_is_not_found(): void
    {
        config(['billing.gateways.stripe.enabled' => false]);
        $this->postRaw('/webhooks/billing/stripe', '{}', [])->assertNotFound();
    }
}
