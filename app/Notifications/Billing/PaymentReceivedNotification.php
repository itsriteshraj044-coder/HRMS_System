<?php

namespace App\Notifications\Billing;

use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentReceivedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Payment $payment, public readonly Invoice $invoice) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('billing.mail.payment_subject', ['receipt' => $this->payment->receipt_number]))
            ->greeting(__('mail.greeting', ['name' => $notifiable->name]))
            ->line(__('billing.mail.payment_line', [
                'amount' => Money::format($this->payment->amount_minor, $this->payment->currency),
                'number' => $this->invoice->number,
                'receipt' => $this->payment->receipt_number,
            ]));
    }
}
