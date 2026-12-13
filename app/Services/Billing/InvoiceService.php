<?php

namespace App\Services\Billing;

use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PlatformAdmin;
use App\Models\Subscription;
use App\Models\TaxRate;
use App\Models\Tenant;
use App\Notifications\Billing\InvoiceIssuedNotification;
use App\Notifications\Billing\PaymentReceivedNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Support\NumberSequence;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Invoice lifecycle: draft → issued → (partially_paid →) paid, or void.
 * Issued invoices are immutable apart from payments and voiding.
 */
class InvoiceService
{
    public function __construct(
        private readonly Pricing $pricing,
        private readonly NumberSequence $sequence,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    /**
     * @param  list<array{type:string,description:string,quantity:int,unit_minor:int}>  $items
     * @param  array{kind?:string,subscription?:?Subscription,coupon?:?Coupon,tax_rate?:?TaxRate,no_tax?:bool,period_start?:mixed,period_end?:mixed,notes?:?string,due_days?:int,issue?:bool,currency?:string}  $options
     */
    public function create(Tenant $tenant, array $items, array $options = []): Invoice
    {
        $currency = strtoupper($options['currency'] ?? ($options['subscription'] ?? null)?->currency ?? $tenant->currency);
        $taxRate = ($options['no_tax'] ?? false) ? null : (array_key_exists('tax_rate', $options) ? $options['tax_rate'] : TaxRate::forCountry($tenant->country_code));
        $coupon = $options['coupon'] ?? null;

        if ($coupon !== null && ($reason = $coupon->unusableReason(($options['subscription'] ?? null)?->plan, $currency)) !== null) {
            throw ValidationException::withMessages(['coupon' => __($reason)]);
        }

        $invoice = DB::transaction(fn () => $this->context->bypass(function () use ($tenant, $items, $options, $currency, $taxRate, $coupon) {
            $invoice = new Invoice([
                'subscription_id' => ($options['subscription'] ?? null)?->id,
                'kind' => $options['kind'] ?? 'manual',
                'status' => Invoice::DRAFT,
                'currency' => $currency,
                'period_start' => $options['period_start'] ?? null,
                'period_end' => $options['period_end'] ?? null,
                'coupon_id' => $coupon?->id,
                'coupon_code' => $coupon?->code,
                'tax_name' => $taxRate?->name,
                'tax_rate_bp' => $taxRate?->rate_bp ?? 0,
                'tax_inclusive' => (bool) $taxRate?->is_inclusive,
                'notes' => $options['notes'] ?? null,
                'bill_to' => [
                    'name' => $tenant->legal_name ?: $tenant->name,
                    'email' => $tenant->email,
                    'phone' => $tenant->phone,
                    'address' => $tenant->address,
                    'country' => $tenant->country_code,
                ],
            ]);
            $invoice->tenant_id = $tenant->id;
            $invoice->save();

            foreach (array_values($items) as $i => $item) {
                $line = $invoice->items()->make([
                    'type' => $item['type'],
                    'description' => mb_substr($item['description'], 0, 255),
                    'quantity' => $item['quantity'],
                    'unit_minor' => $item['unit_minor'],
                    'amount_minor' => $item['quantity'] * $item['unit_minor'],
                    'sort_order' => $i,
                ]);
                $line->tenant_id = $tenant->id;
                $line->save();
            }

            $this->recalculate($invoice, $coupon);

            if ($coupon !== null) {
                $coupon->increment('redeemed_count');
            }

            return $invoice;
        }));

        $this->audit->log('invoice.created', $invoice, tenant: $tenant, new: ['kind' => $invoice->kind, 'total' => $invoice->total_minor, 'currency' => $currency]);

        if ($options['issue'] ?? true) {
            $this->issue($invoice, $options['due_days'] ?? null);
        }

        return $this->context->bypass(fn () => $invoice->fresh(['items']));
    }

    public function recalculate(Invoice $invoice, ?Coupon $coupon = null): void
    {
        $coupon ??= $invoice->coupon_id ? Coupon::find($invoice->coupon_id) : null;
        $items = $this->context->bypass(fn () => $invoice->items()->withoutGlobalScopes()->get(['amount_minor'])->toArray());
        $totals = $this->pricing->totals(
            $items,
            $coupon ? ['type' => $coupon->type, 'value' => $coupon->value] : null,
            $invoice->tax_rate_bp,
            $invoice->tax_inclusive,
        );

        $invoice->forceFill([
            'subtotal_minor' => $totals['subtotal'],
            'discount_minor' => $totals['discount'],
            'tax_minor' => $totals['tax'],
            'total_minor' => $totals['total'],
        ])->save();
    }

    public function issue(Invoice $invoice, ?int $dueDays = null): Invoice
    {
        if ($invoice->status !== Invoice::DRAFT) {
            throw ValidationException::withMessages(['invoice' => __('billing.invoice.not_draft')]);
        }

        DB::transaction(function () use ($invoice, $dueDays) {
            $invoice->forceFill([
                'number' => $this->sequence->formatted(config('billing.invoice_prefix'), 'invoice'),
                'status' => Invoice::ISSUED,
                'issue_date' => now()->toDateString(),
                'due_date' => now()->addDays($dueDays ?? config('billing.due_days'))->toDateString(),
            ])->save();

            // Zero-value invoices (100 % coupon, free plan) settle immediately.
            if ($invoice->total_minor <= 0) {
                $invoice->forceFill(['status' => Invoice::PAID, 'paid_at' => now()])->save();
            }
        });

        $this->audit->log('invoice.issued', $invoice, tenant: $invoice->tenant, new: ['number' => $invoice->number, 'total' => $invoice->total_minor]);
        $this->notifyOwner($invoice->tenant, new InvoiceIssuedNotification($invoice));

        return $invoice;
    }

    public function void(Invoice $invoice, string $reason): void
    {
        if (! in_array($invoice->status, [Invoice::DRAFT, Invoice::ISSUED], true) || $invoice->amount_paid_minor > 0) {
            throw ValidationException::withMessages(['invoice' => __('billing.invoice.cannot_void')]);
        }

        $invoice->forceFill(['status' => Invoice::VOID, 'voided_at' => now(), 'void_reason' => $reason])->save();
        if ($invoice->coupon_id) {
            Coupon::whereKey($invoice->coupon_id)->where('redeemed_count', '>', 0)->decrement('redeemed_count');
        }
        $this->audit->log('invoice.voided', $invoice, tenant: $invoice->tenant, new: ['reason' => $reason]);
    }

    /**
     * Record a payment. Idempotent for gateway payments via the unique
     * (gateway, gateway_payment_id) pair — a replay returns the existing row.
     *
     * @param  array{method:string,amount_minor:int,currency?:string,reference?:?string,paid_at?:mixed,notes?:?string,gateway?:?string,gateway_payment_id?:?string,admin?:?PlatformAdmin}  $data
     */
    public function recordPayment(Invoice $invoice, array $data): Payment
    {
        $gateway = $data['gateway'] ?? null;
        $gatewayId = $data['gateway_payment_id'] ?? null;

        $result = DB::transaction(fn () => $this->context->bypass(function () use ($invoice, $data, $gateway, $gatewayId) {
            $invoice = Invoice::withoutTenancy()->lockForUpdate()->findOrFail($invoice->id);

            if ($gateway !== null && $gatewayId !== null) {
                $existing = Payment::withoutTenancy()->where('gateway', $gateway)->where('gateway_payment_id', $gatewayId)->first();
                if ($existing !== null) {
                    return [$existing, false];
                }
            }

            if (! $invoice->isOpen()) {
                throw ValidationException::withMessages(['invoice' => __('billing.payment.not_open')]);
            }
            $currency = strtoupper($data['currency'] ?? $invoice->currency);
            if ($currency !== $invoice->currency) {
                throw ValidationException::withMessages(['amount' => __('billing.payment.currency_mismatch')]);
            }
            $amount = (int) $data['amount_minor'];
            if ($amount <= 0 || ($gateway === null && $amount > $invoice->balanceMinor())) {
                throw ValidationException::withMessages(['amount' => __('billing.payment.invalid_amount')]);
            }

            $payment = new Payment([
                'invoice_id' => $invoice->id,
                'receipt_number' => $this->sequence->formatted(config('billing.receipt_prefix'), 'receipt'),
                'method' => $data['method'],
                'gateway' => $gateway,
                'gateway_payment_id' => $gatewayId,
                'reference' => $data['reference'] ?? null,
                'amount_minor' => $amount,
                'currency' => $currency,
                'paid_at' => $data['paid_at'] ?? now(),
                'recorded_by_admin_id' => ($data['admin'] ?? null)?->id,
                'notes' => $data['notes'] ?? null,
            ]);
            $payment->tenant_id = $invoice->tenant_id;
            $payment->save();

            $paid = $invoice->amount_paid_minor + $amount;
            $invoice->forceFill([
                'amount_paid_minor' => $paid,
                'status' => $paid >= $invoice->total_minor ? Invoice::PAID : Invoice::PARTIALLY_PAID,
                'paid_at' => $paid >= $invoice->total_minor ? now() : null,
            ])->save();

            return [$payment, true];
        }));

        [$payment, $created] = $result;
        if ($created) {
            $invoice = $payment->invoice()->withoutGlobalScopes()->first();
            $this->audit->log('payment.recorded', $payment, tenant: $invoice->tenant, new: ['invoice' => $invoice->number, 'amount' => $payment->amount_minor, 'method' => $payment->method]);
            if ($invoice->status === Invoice::PAID) {
                app(SubscriptionService::class)->invoiceSettled($invoice);
            }
            $this->notifyOwner($invoice->tenant, new PaymentReceivedNotification($payment, $invoice));
        }

        return $payment;
    }

    private function notifyOwner(Tenant $tenant, $notification): void
    {
        $owner = $this->context->bypass(fn () => $tenant->memberships()->where('is_owner', true)->with('user')->first()?->user);
        $owner?->notify($notification);
    }
}
