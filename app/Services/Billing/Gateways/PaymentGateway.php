<?php

namespace App\Services\Billing\Gateways;

use App\Models\Invoice;
use App\Models\PaymentCheckout;
use Illuminate\Http\Request;

interface PaymentGateway
{
    public function key(): string;

    /** Enabled in config AND all credentials present. */
    public function isEnabled(): bool;

    /** Create a hosted checkout / payment link for the invoice's balance. */
    public function createCheckout(Invoice $invoice, string $returnUrl): PaymentCheckout;

    /**
     * Verify the webhook signature and normalise the event.
     *
     * @throws InvalidWebhook when the signature or payload is invalid
     */
    public function parseWebhook(Request $request): GatewayEvent;
}
