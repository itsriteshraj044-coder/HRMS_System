<?php

namespace App\Notifications\Hr;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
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
        return ['database'];
    }

    private function outcome(): string
    {
        return $this->approved ? __('hr_mail.approved') : __('hr_mail.rejected');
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
