<?php

namespace App\Notifications;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Invitation to join a workspace. Encrypted on the queue: it carries a raw token. */
class TenantInvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Tenant $tenant,
        #[\SensitiveParameter] public readonly string $token,
        public readonly ?string $invitedBy = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(): string
    {
        return route('tenant.invitation.show', ['tenant' => $this->tenant->slug, 'token' => $this->token]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $hours = config('hrms.invitation_ttl_hours');

        return (new MailMessage)
            ->subject(__('mail.invitation.subject', ['company' => $this->tenant->name]))
            ->greeting(__('mail.greeting', ['name' => $notifiable->name]))
            ->line($this->invitedBy
                ? __('mail.invitation.line_by', ['inviter' => $this->invitedBy, 'company' => $this->tenant->name])
                : __('mail.invitation.line', ['company' => $this->tenant->name]))
            ->action(__('mail.invitation.action'), $this->url())
            ->line(__('mail.invitation.expiry', ['hours' => $hours]))
            ->line(__('mail.ignore'));
    }
}
