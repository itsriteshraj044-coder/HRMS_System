<?php

namespace App\Services\Billing\Gateways;

use App\Models\Invoice;
use App\Models\PaymentCheckout;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * PayPal Orders v2. The buyer approves on PayPal and returns; the order is
 * captured server-side. Webhooks are verified by PayPal's
 * verify-webhook-signature API against the configured webhook id.
 */
class PayPalGateway extends Gateway
{
    protected array $required = ['client_id', 'client_secret', 'webhook_id'];

    public function key(): string
    {
        return 'paypal';
    }

    public function baseUrl(): string
    {
        return $this->config('mode') === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
    }

    private function token(): string
    {
        return (string) Http::withBasicAuth($this->config('client_id'), $this->config('client_secret'))
            ->asForm()->timeout(20)
            ->post($this->baseUrl().'/v1/oauth2/token', ['grant_type' => 'client_credentials'])
            ->throw()->json('access_token');
    }

    public function createCheckout(Invoice $invoice, string $returnUrl): PaymentCheckout
    {
        try {
            $response = Http::withToken($this->token())->acceptJson()->timeout(20)
                ->post($this->baseUrl().'/v2/checkout/orders', [
                    'intent' => 'CAPTURE',
                    'purchase_units' => [[
                        'reference_id' => $invoice->public_id,
                        'custom_id' => $invoice->public_id,
                        'description' => __('billing.gateway.description', ['number' => $invoice->number]),
                        'amount' => ['currency_code' => $invoice->currency, 'value' => Money::toDecimal($invoice->balanceMinor(), $invoice->currency)],
                    ]],
                    'application_context' => ['return_url' => $returnUrl, 'cancel_url' => $returnUrl, 'user_action' => 'PAY_NOW'],
                ])->throw()->json();
        } catch (\Throwable $e) {
            $this->fail($e);
        }

        $approve = collect($response['links'] ?? [])->firstWhere('rel', 'approve')['href']
            ?? collect($response['links'] ?? [])->firstWhere('rel', 'payer-action')['href']
            ?? null;
        if ($approve === null) {
            $this->fail(new \RuntimeException('PayPal returned no approval link.'));
        }

        return $this->storeCheckout($invoice, (string) $response['id'], (string) $approve);
    }

    /**
     * Capture an approved order on return.
     *
     * @return array{payment_id:string,amount_minor:int,currency:string}|null
     */
    public function capture(PaymentCheckout $checkout): ?array
    {
        try {
            $response = Http::withToken($this->token())->acceptJson()->timeout(20)
                ->withBody('{}', 'application/json')
                ->post($this->baseUrl().'/v2/checkout/orders/'.rawurlencode($checkout->external_id).'/capture')
                ->json();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        $capture = $response['purchase_units'][0]['payments']['captures'][0] ?? null;
        if (($response['status'] ?? '') !== 'COMPLETED' || $capture === null || ($capture['status'] ?? '') !== 'COMPLETED') {
            return null;
        }
        $currency = strtoupper($capture['amount']['currency_code']);

        return ['payment_id' => (string) $capture['id'], 'amount_minor' => Money::toMinor($capture['amount']['value'], $currency), 'currency' => $currency];
    }

    public function parseWebhook(Request $request): GatewayEvent
    {
        $raw = $request->getContent();
        $data = $this->json($raw);
        $headers = [
            'auth_algo' => $request->header('PAYPAL-AUTH-ALGO'),
            'cert_url' => $request->header('PAYPAL-CERT-URL'),
            'transmission_id' => $request->header('PAYPAL-TRANSMISSION-ID'),
            'transmission_sig' => $request->header('PAYPAL-TRANSMISSION-SIG'),
            'transmission_time' => $request->header('PAYPAL-TRANSMISSION-TIME'),
        ];
        if (in_array(null, $headers, true)) {
            throw new InvalidWebhook('Missing PayPal headers.');
        }

        try {
            $status = Http::withToken($this->token())->acceptJson()->timeout(20)
                ->post($this->baseUrl().'/v1/notifications/verify-webhook-signature', $headers + [
                    'webhook_id' => $this->config('webhook_id'),
                    'webhook_event' => $data,
                ])->throw()->json('verification_status');
        } catch (\Throwable $e) {
            report($e);
            throw new InvalidWebhook('Verification call failed.');
        }
        if ($status !== 'SUCCESS') {
            throw new InvalidWebhook('Signature mismatch.');
        }

        $type = (string) ($data['event_type'] ?? '');
        $resource = $data['resource'] ?? [];
        if ($type === 'PAYMENT.CAPTURE.COMPLETED') {
            $currency = strtoupper($resource['amount']['currency_code'] ?? '');

            return new GatewayEvent((string) $data['id'], $type, $data, true,
                checkoutId: $resource['supplementary_data']['related_ids']['order_id'] ?? null,
                paymentId: $resource['id'] ?? null,
                amountMinor: isset($resource['amount']['value']) ? Money::toMinor($resource['amount']['value'], $currency) : null,
                currency: $currency ?: null,
            );
        }

        return new GatewayEvent((string) ($data['id'] ?? hash('sha256', $raw)), $type, $data);
    }
}
