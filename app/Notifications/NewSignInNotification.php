<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/** Suspicious-activity alert: sign-in from a device not seen before. */
class NewSignInNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $workspace,
        public readonly string $ip,
        public readonly string $userAgent,
        public readonly Carbon $at,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail.new_sign_in.subject', ['workspace' => $this->workspace]))
            ->greeting(__('mail.greeting', ['name' => $notifiable->name]))
            ->line(__('mail.new_sign_in.line', ['workspace' => $this->workspace]))
            ->line(__('mail.new_sign_in.details', [
                'time' => $this->at->toDayDateTimeString().' UTC',
                'ip' => $this->ip,
                'device' => $this->userAgent ?: '—',
            ]))
            ->line(__('mail.new_sign_in.advice'));
    }
}
