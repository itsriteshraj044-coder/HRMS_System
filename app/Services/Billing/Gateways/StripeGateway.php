<?php

namespace App\Services\Billing\Gateways;

use App\Models\Invoice;
use App\Models\PaymentCheckout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Stripe Checkout Sessions. Webhooks are verified per Stripe's scheme:
 * Stripe-Signature "t=…,v1=…" where v1 = HMAC-SHA256("{t}.{raw body}"),
 * with a timestamp tolerance to stop replays.
 */
class StripeGateway extends Gateway
{
    protected array $required = ['secret_key', 'webhook_secret'];

    public function key(): string
    {
        return 'stripe';
    }

    public function createCheckout(Invoice $invoice, string $returnUrl): PaymentCheckout
    {
        try {
            $response = Http::withToken($this->config('secret_key'))->asForm()->timeout(20)
                ->post('https://api.stripe.com/v1/checkout/sessions', [
                    'mode' => 'payment',
                    'success_url' => $returnUrl,
                    'cancel_url' => $returnUrl,
                    'client_reference_id' => $invoice->public_id,
                    'metadata' => ['invoice' => $invoice->public_id],
                    'line_items' => [[
                        'quantity' => 1,
                        'price_data' => [
                            'currency' => strtolower($invoice->currency),
                            'unit_amount' => $invoice->balanceMinor(),
                            'product_data' => ['name' => __('billing.gateway.description', ['number' => $invoice->number])],
                        ],
                    ]],
                ])->throw()->json();
        } catch (\Throwable $e) {
            $this->fail($e);
        }

        return $this->storeCheckout($invoice, (string) $response['id'], (string) $response['url']);
    }

    public function parseWebhook(Request $request): GatewayEvent
    {
        $raw = $request->getContent();
        $header = (string) $request->header('Stripe-Signature');
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k === 't') {
                $timestamp = (int) $v;
            } elseif ($k === 'v1') {
                $signatures[] = $v;
            }
        }
        if ($timestamp === null || $signatures === [] || abs(time() - $timestamp) > (int) $this->config('tolerance')) {
            throw new InvalidWebhook('Missing or stale signature.');
        }
        $expected = hash_hmac('sha256', $timestamp.'.'.$raw, (string) $this->config('webhook_secret'));
        $valid = false;
        foreach ($signatures as $sig) {
            $valid = $valid || hash_equals($expected, $sig);
        }
        if (! $valid) {
            throw new InvalidWebhook('Signature mismatch.');
        }

        $data = $this->json($raw);
        $type = (string) ($data['type'] ?? '');
        $object = $data['data']['object'] ?? [];

        if ($type === 'checkout.session.completed' && ($object['payment_status'] ?? '') === 'paid') {
            return new GatewayEvent((string) $data['id'], $type, $data, true,
                checkoutId: $object['id'] ?? null,
                paymentId: $object['payment_intent'] ?? ($object['id'] ?? null),
                amountMinor: isset($object['amount_total']) ? (int) $object['amount_total'] : null,
                currency: isset($object['currency']) ? strtoupper($object['currency']) : null,
            );
        }

        return new GatewayEvent((string) ($data['id'] ?? hash('sha256', $raw)), $type, $data);
    }
}
