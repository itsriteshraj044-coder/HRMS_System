<?php

namespace App\Notifications\Hr;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** The payslip is ready (in-app). Carries a link only — never amounts. */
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
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => 'payslip', 'title' => __('payroll.mail.subject', ['period' => $this->period]), 'url' => $this->url];
    }
}
