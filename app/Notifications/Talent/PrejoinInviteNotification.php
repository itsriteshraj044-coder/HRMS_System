<?php

namespace App\Notifications\Talent;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/** Mail-only: sent to the candidate's email address (no user account yet). */
class PrejoinInviteNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public ?int $tenantId;

    public function __construct(
        public readonly string $company,
        public readonly string $job,
        #[\SensitiveParameter] public readonly string $url,
        public readonly Carbon $joiningDate,
    ) {
        $this->tenantId = app(\App\Support\Tenancy\TenantContext::class)->id();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = ['company' => $this->company, 'job' => $this->job, 'date' => $this->joiningDate->toFormattedDateString()];

        return (new MailMessage)
            ->subject(__('prejoin.mail.subject', $p))
            ->line(__('prejoin.mail.line', $p))
            ->action(__('prejoin.mail.action'), $this->url)
            ->line(__('prejoin.mail.private'));
    }
}
