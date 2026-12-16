<?php

namespace App\Notifications\Billing;

use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class PaymentReceivedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public ?int $tenantId;

    public function __construct(public readonly Payment $payment, public readonly Invoice $invoice)
    {
        $this->tenantId = $invoice->tenant_id;
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $tenant = $this->invoice->tenant()->withoutGlobalScopes()->first();

        return [
            'kind' => 'payment',
            'title' => __('billing.mail.payment_line', [
                'amount' => Money::format($this->payment->amount_minor, $this->payment->currency),
                'number' => $this->invoice->number,
                'receipt' => $this->payment->receipt_number,
            ]),
            'url' => route('tenant.billing.invoices.show', ['tenant' => $tenant->slug, 'invoice' => $this->invoice->public_id]),
        ];
    }
}
