<?php

namespace App\Services\Billing\Gateways;

use App\Models\Invoice;
use App\Models\PaymentCheckout;
use App\Models\PaymentGatewayEvent;
use App\Services\Billing\InvoiceService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;

class GatewayRegistry
{
    public const KEYS = ['razorpay', 'stripe', 'paypal'];

    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly TenantContext $context,
    ) {}

    public function get(string $key): PaymentGateway
    {
        return match ($key) {
            'razorpay' => app(RazorpayGateway::class),
            'stripe' => app(StripeGateway::class),
            'paypal' => app(PayPalGateway::class),
            default => throw new \InvalidArgumentException("Unknown gateway [{$key}]."),
        };
    }

    /** @return list<PaymentGateway> */
    public function enabled(): array
    {
        return array_values(array_filter(array_map(fn ($k) => $this->get($k), self::KEYS), fn ($g) => $g->isEnabled()));
    }

    /**
     * Idempotent webhook processing. Returns the stored event status.
     */
    public function handle(PaymentGateway $gateway, GatewayEvent $event): string
    {
        try {
            $log = PaymentGatewayEvent::create([
                'gateway' => $gateway->key(),
                'event_id' => mb_substr($event->id, 0, 191),
                'type' => mb_substr($event->type, 0, 100),
                'payload' => $event->payload,
            ]);
        } catch (QueryException) {
            // Redelivery: only a previously failed event is processed again.
            $log = PaymentGatewayEvent::where('gateway', $gateway->key())->where('event_id', mb_substr($event->id, 0, 191))->first();
            if ($log === null || $log->status !== 'failed') {
                return 'duplicate';
            }
        }

        if (! $event->isPayment) {
            $log->update(['status' => 'ignored', 'processed_at' => now()]);

            return 'ignored';
        }

        try {
            $this->settle($gateway->key(), $event->checkoutId, $event->paymentId, $event->amountMinor, $event->currency);
            $log->update(['status' => 'processed', 'processed_at' => now()]);

            return 'processed';
        } catch (\Throwable $e) {
            $log->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000), 'processed_at' => now()]);
            report($e);

            return 'failed';
        }
    }

    /**
     * Apply a confirmed gateway payment to the invoice behind a checkout.
     * Amount and currency must match what the checkout asked for.
     */
    public function settle(string $gateway, ?string $checkoutId, ?string $paymentId, ?int $amount, ?string $currency): void
    {
        if ($checkoutId === null || $paymentId === null || $amount === null || $currency === null) {
            throw new \RuntimeException('Incomplete payment event.');
        }

        $checkout = $this->context->bypass(fn () => PaymentCheckout::withoutTenancy()
            ->where('gateway', $gateway)->where('external_id', $checkoutId)->first());
        if ($checkout === null) {
            throw new \RuntimeException('Unknown checkout.');
        }
        if ($checkout->currency !== strtoupper($currency) || $amount !== $checkout->amount_minor) {
            throw new \RuntimeException('Amount or currency mismatch.');
        }

        $invoice = $this->context->bypass(fn () => Invoice::withoutTenancy()->findOrFail($checkout->invoice_id));
        $this->invoices->recordPayment($invoice, [
            'method' => $gateway,
            'gateway' => $gateway,
            'gateway_payment_id' => $paymentId,
            // Gateway money has already moved: record what was actually paid.
            'amount_minor' => $amount,
            'currency' => $currency,
            'reference' => $checkoutId,
        ]);
        $this->context->bypass(fn () => $checkout->forceFill(['status' => 'completed'])->save());
    }
}
