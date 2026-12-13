<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Platform staff onboarding: a set-password link (platform reset broker). */
class PlatformStaffInvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(#[\SensitiveParameter] public readonly string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(object $notifiable): string
    {
        return route('platform.password.reset', ['token' => $this->token, 'email' => $notifiable->email]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail.staff.subject', ['product' => config('hrms.product_name')]))
            ->greeting(__('mail.greeting', ['name' => $notifiable->name]))
            ->line(__('mail.staff.line', ['product' => config('hrms.product_name')]))
            ->action(__('mail.staff.action'), $this->url($notifiable))
            ->line(__('mail.staff.mfa'))
            ->line(__('mail.staff.expiry', ['minutes' => config('auth.passwords.platform_admins.expire')]));
    }
}
