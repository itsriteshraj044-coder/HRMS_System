<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Generic informational notification (mail + in-app). Text comes from
 * lang/en/info_mail.php: `{kind}.subject` and `{kind}.line`, both
 * receiving $params. Used for "you were assigned …" style messages.
 */
class InfoNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public ?int $tenantId;

    /** @param array<string, string|int|null> $params */
    public function __construct(
        public readonly string $kind,
        public readonly array $params,
        public readonly string $url,
    ) {
        $this->tenantId = app(\App\Support\Tenancy\TenantContext::class)->id();
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function params(): array
    {
        return array_map(fn ($v) => (string) $v, $this->params);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('info_mail.'.$this->kind.'.subject', $this->params()))
            ->greeting(__('mail.greeting', ['name' => $notifiable->name ?? '']))
            ->line(__('info_mail.'.$this->kind.'.line', $this->params()))
            ->action(__('hr_mail.view'), $this->url);
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind, 'title' => __('info_mail.'.$this->kind.'.subject', $this->params()), 'url' => $this->url];
    }
}
