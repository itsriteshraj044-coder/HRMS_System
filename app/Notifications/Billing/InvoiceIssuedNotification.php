<?php

namespace App\Notifications\Billing;

use App\Models\Invoice;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class InvoiceIssuedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public ?int $tenantId;

    public function __construct(public readonly Invoice $invoice)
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
            'kind' => 'invoice',
            'title' => __('billing.mail.invoice_line', [
                'number' => $this->invoice->number,
                'amount' => Money::format($this->invoice->total_minor, $this->invoice->currency),
                'due' => $this->invoice->due_date?->toFormattedDateString(),
            ]),
            'url' => route('tenant.billing.invoices.show', ['tenant' => $tenant->slug, 'invoice' => $this->invoice->public_id]),
        ];
    }
}
