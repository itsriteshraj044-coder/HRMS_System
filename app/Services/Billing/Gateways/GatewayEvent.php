<?php

namespace App\Services\Billing\Gateways;

/** Normalised, signature-verified gateway event. */
final class GatewayEvent
{
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly array $payload,
        public readonly bool $isPayment = false,
        public readonly ?string $checkoutId = null,
        public readonly ?string $paymentId = null,
        public readonly ?int $amountMinor = null,
        public readonly ?string $currency = null,
    ) {}
}
