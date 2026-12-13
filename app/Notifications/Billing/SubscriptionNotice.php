<?php

namespace App\Notifications\Billing;

use App\Models\Subscription;
use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Lifecycle notices: renewal_reminder, trial_ending, past_due, expired.
 */
class SubscriptionNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public const TYPES = ['renewal_reminder', 'trial_ending', 'past_due', 'expired', 'renewed'];

    public function __construct(
        public readonly Tenant $tenant,
        public readonly Subscription $subscription,
        public readonly string $type,
        public readonly ?int $days = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = [
            'company' => $this->tenant->name,
            'plan' => $this->subscription->plan()->first()?->name,
            'days' => $this->days,
            'date' => ($this->type === 'trial_ending' ? $this->subscription->trial_ends_at : $this->subscription->current_period_end)?->toFormattedDateString(),
        ];

        return (new MailMessage)
            ->subject(__('billing.mail.'.$this->type.'.subject', $params))
            ->greeting(__('mail.greeting', ['name' => $notifiable->name]))
            ->line(__('billing.mail.'.$this->type.'.line', $params))
            ->action(__('billing.mail.open_billing'), route('tenant.billing.index', ['tenant' => $this->tenant->slug]));
    }
}
