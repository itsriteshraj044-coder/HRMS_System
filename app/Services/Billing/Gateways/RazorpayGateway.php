<?php

namespace App\Services\Billing\Gateways;

use App\Models\Invoice;
use App\Models\PaymentCheckout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Razorpay Payment Links. Webhooks are verified with
 * HMAC-SHA256(raw body, webhook secret) against X-Razorpay-Signature.
 */
class RazorpayGateway extends Gateway
{
    protected array $required = ['key_id', 'key_secret', 'webhook_secret'];

    public function key(): string
    {
        return 'razorpay';
    }

    public function createCheckout(Invoice $invoice, string $returnUrl): PaymentCheckout
    {
        try {
            $response = Http::withBasicAuth($this->config('key_id'), $this->config('key_secret'))
                ->acceptJson()->timeout(20)
                ->post('https://api.razorpay.com/v1/payment_links', [
                    'amount' => $invoice->balanceMinor(),
                    'currency' => $invoice->currency,
                    'description' => __('billing.gateway.description', ['number' => $invoice->number]),
                    'reference_id' => $invoice->public_id.'-'.now()->timestamp,
                    'callback_url' => $returnUrl,
                    'callback_method' => 'get',
                    'notes' => ['invoice' => $invoice->public_id],
                ])->throw()->json();
        } catch (\Throwable $e) {
            $this->fail($e);
        }

        return $this->storeCheckout($invoice, (string) $response['id'], (string) $response['short_url']);
    }

    public function parseWebhook(Request $request): GatewayEvent
    {
        $raw = $request->getContent();
        $expected = hash_hmac('sha256', $raw, (string) $this->config('webhook_secret'));
        $given = (string) $request->header('X-Razorpay-Signature');
        if ($given === '' || ! hash_equals($expected, $given)) {
            throw new InvalidWebhook('Signature mismatch.');
        }

        $data = $this->json($raw);
        $type = (string) ($data['event'] ?? '');
        $id = (string) ($request->header('X-Razorpay-Event-Id') ?: hash('sha256', $raw));

        if ($type === 'payment_link.paid') {
            $payment = $data['payload']['payment']['entity'] ?? [];

            return new GatewayEvent($id, $type, $data, true,
                checkoutId: $data['payload']['payment_link']['entity']['id'] ?? null,
                paymentId: $payment['id'] ?? null,
                amountMinor: isset($payment['amount']) ? (int) $payment['amount'] : null,
                currency: isset($payment['currency']) ? strtoupper($payment['currency']) : null,
            );
        }

        return new GatewayEvent($id, $type, $data);
    }
}
