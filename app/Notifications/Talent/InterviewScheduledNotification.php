<?php

namespace App\Notifications\Talent;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

class InterviewScheduledNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public ?int $tenantId;

    public function __construct(
        public readonly string $candidate,
        public readonly string $job,
        public readonly Carbon $at,
        public readonly string $url,
    ) {
        $this->tenantId = app(\App\Support\Tenancy\TenantContext::class)->id();
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = ['candidate' => $this->candidate, 'job' => $this->job, 'at' => $this->at->toDayDateTimeString().' UTC'];

        return (new MailMessage)
            ->subject(__('recruitment.mail.interview_subject', $p))
            ->greeting(__('mail.greeting', ['name' => $notifiable->name]))
            ->line(__('recruitment.mail.interview_line', $p))
            ->action(__('hr_mail.view'), $this->url);
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => 'interview', 'title' => __('recruitment.mail.interview_subject', ['candidate' => $this->candidate, 'job' => $this->job, 'at' => $this->at->toDayDateTimeString()]), 'url' => $this->url];
    }
}
