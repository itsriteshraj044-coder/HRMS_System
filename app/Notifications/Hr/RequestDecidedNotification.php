<?php

namespace App\Notifications\Hr;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the requester that their request was approved or rejected. */
class RequestDecidedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public ?int $tenantId;

    public function __construct(
        public readonly string $type,
        public readonly bool $approved,
        public readonly string $summary,
        public readonly ?string $note,
        public readonly string $url,
    ) {
        $this->tenantId = app(\App\Support\Tenancy\TenantContext::class)->id();
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function outcome(): string
    {
        return $this->approved ? __('hr_mail.approved') : __('hr_mail.rejected');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__('hr_mail.decided.subject', ['type' => __('hr_mail.types.'.$this->type), 'outcome' => $this->outcome()]))
            ->greeting(__('mail.greeting', ['name' => $notifiable->name]))
            ->line(__('hr_mail.decided.line', ['type' => __('hr_mail.types.'.$this->type), 'summary' => $this->summary, 'outcome' => $this->outcome()]));
        if ($this->note) {
            $mail->line(__('hr_mail.decided.note', ['note' => $this->note]));
        }

        return $mail->action(__('hr_mail.view'), $this->url);
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'decided', 'type' => $this->type, 'approved' => $this->approved,
            'title' => __('hr_mail.decided.subject', ['type' => __('hr_mail.types.'.$this->type), 'outcome' => $this->outcome()]),
            'url' => $this->url,
        ];
    }
}
