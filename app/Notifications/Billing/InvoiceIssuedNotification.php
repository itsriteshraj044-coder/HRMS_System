<?php

namespace App\Notifications\Billing;

use App\Models\Invoice;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvoiceIssuedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Invoice $invoice) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $tenant = $this->invoice->tenant()->withoutGlobalScopes()->first();

        return (new MailMessage)
            ->subject(__('billing.mail.invoice_subject', ['number' => $this->invoice->number]))
            ->greeting(__('mail.greeting', ['name' => $notifiable->name]))
            ->line(__('billing.mail.invoice_line', [
                'number' => $this->invoice->number,
                'amount' => Money::format($this->invoice->total_minor, $this->invoice->currency),
                'due' => $this->invoice->due_date?->toFormattedDateString(),
            ]))
            ->action(__('billing.mail.view_invoice'), route('tenant.billing.invoices.show', ['tenant' => $tenant->slug, 'invoice' => $this->invoice->public_id]));
    }
}
