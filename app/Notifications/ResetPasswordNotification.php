<?php

namespace App\Notifications;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Password reset link for the correct area: the tenant's own reset page
 * (tenant users) or the platform panel (platform admins).
 */
class ResetPasswordNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        #[\SensitiveParameter] public readonly string $token,
        public readonly string $area,
        public readonly ?Tenant $tenant = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(object $notifiable): string
    {
        $params = ['token' => $this->token, 'email' => $notifiable->email];

        return $this->area === 'tenant' && $this->tenant
            ? route('tenant.password.reset', ['tenant' => $this->tenant->slug] + $params)
            : route('platform.password.reset', $params);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $broker = $this->area === 'tenant' ? 'users' : 'platform_admins';

        return (new MailMessage)
            ->subject(__('mail.reset.subject'))
            ->greeting(__('mail.greeting', ['name' => $notifiable->name]))
            ->line(__('mail.reset.line'))
            ->action(__('mail.reset.action'), $this->url($notifiable))
            ->line(__('mail.reset.expiry', ['minutes' => config("auth.passwords.{$broker}.expire")]))
            ->line(__('mail.ignore'));
    }
}
