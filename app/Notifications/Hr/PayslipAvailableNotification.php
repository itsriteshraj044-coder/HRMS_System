<?php

namespace App\Notifications\Hr;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The payslip is ready. The email carries a link only — never amounts. */
class PayslipAvailableNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public ?int $tenantId;

    public function __construct(public readonly string $period, public readonly string $url)
    {
        $this->tenantId = app(\App\Support\Tenancy\TenantContext::class)->id();
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('payroll.mail.subject', ['period' => $this->period]))
            ->greeting(__('mail.greeting', ['name' => $notifiable->name]))
            ->line(__('payroll.mail.line', ['period' => $this->period]))
            ->action(__('payroll.mail.action'), $this->url);
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => 'payslip', 'title' => __('payroll.mail.subject', ['period' => $this->period]), 'url' => $this->url];
    }
}
