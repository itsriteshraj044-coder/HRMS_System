<?php

namespace App\Notifications\Billing;

use App\Models\Subscription;
use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * In-app lifecycle notices for the workspace owner: renewal_reminder, trial_ending, past_due, expired, renewed.
 */
class SubscriptionNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public const TYPES = ['renewal_reminder', 'trial_ending', 'past_due', 'expired', 'renewed'];

    public ?int $tenantId;

    public function __construct(
        public readonly Tenant $tenant,
        public readonly Subscription $subscription,
        public readonly string $type,
        public readonly ?int $days = null,
    ) {
        $this->tenantId = $tenant->getKey();
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $params = [
            'company' => $this->tenant->name,
            'plan' => $this->subscription->plan()->first()?->name,
            'days' => $this->days,
            'date' => ($this->type === 'trial_ending' ? $this->subscription->trial_ends_at : $this->subscription->current_period_end)?->toFormattedDateString(),
        ];

        return [
            'kind' => 'subscription_'.$this->type,
            'title' => __('billing.mail.'.$this->type.'.line', $params),
            'url' => route('tenant.billing.index', ['tenant' => $this->tenant->slug]),
        ];
    }
}
