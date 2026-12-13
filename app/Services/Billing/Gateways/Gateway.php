<?php

namespace App\Services\Billing\Gateways;

use App\Models\Invoice;
use App\Models\PaymentCheckout;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Client\RequestException;
use Illuminate\Validation\ValidationException;

abstract class Gateway implements PaymentGateway
{
    /** @var list<string> config keys that must be non-empty */
    protected array $required = [];

    public function config(string $key): mixed
    {
        return config('billing.gateways.'.$this->key().'.'.$key);
    }

    public function isEnabled(): bool
    {
        if (! $this->config('enabled')) {
            return false;
        }
        foreach ($this->required as $key) {
            if (blank($this->config($key))) {
                return false;
            }
        }

        return true;
    }

    protected function storeCheckout(Invoice $invoice, string $externalId, string $url): PaymentCheckout
    {
        return app(TenantContext::class)->bypass(function () use ($invoice, $externalId, $url) {
            $checkout = new PaymentCheckout([
                'invoice_id' => $invoice->id,
                'gateway' => $this->key(),
                'external_id' => $externalId,
                'url' => $url,
                'amount_minor' => $invoice->balanceMinor(),
                'currency' => $invoice->currency,
            ]);
            $checkout->tenant_id = $invoice->tenant_id;
            $checkout->save();

            return $checkout;
        });
    }

    protected function fail(RequestException|\Throwable $e): never
    {
        report($e);

        throw ValidationException::withMessages(['gateway' => __('billing.gateway.unavailable')]);
    }

    protected function json(string $raw): array
    {
        $data = json_decode($raw, true);
        if (! is_array($data)) {
            throw new InvalidWebhook('Malformed payload.');
        }

        return $data;
    }
}
