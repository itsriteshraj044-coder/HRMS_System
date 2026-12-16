<?php

namespace App\Notifications\Hr;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Tells an approver that something needs a decision (leave, regularisation,
 * expense …). Types map to hr_mail.submitted.{type}.
 */
class RequestSubmittedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public ?int $tenantId;

    public function __construct(
        public readonly string $type,
        public readonly string $employeeName,
        public readonly string $summary,
        public readonly string $url,
    ) {
        $this->tenantId = app(\App\Support\Tenancy\TenantContext::class)->id();
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'submitted', 'type' => $this->type,
            'title' => __('hr_mail.submitted.'.$this->type.'.subject', ['name' => $this->employeeName, 'summary' => $this->summary]),
            'url' => $this->url,
        ];
    }
}
