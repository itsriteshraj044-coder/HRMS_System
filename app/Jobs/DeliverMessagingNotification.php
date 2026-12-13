<?php

namespace App\Jobs;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Notifications\MessagingChannels;
use App\Support\Notifications\NotificationPreferences;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Mirror an in-app notification to SMS / WhatsApp / push for members who opted in. */
class DeliverMessagingNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(public int $tenantId, public int $userId, public string $category, public string $text, public ?string $url) {}

    /** Listener: after the database channel stored a categorised notification, queue the mirror. */
    public static function fromEvent(NotificationSent $event): void
    {
        if ($event->channel !== 'database' || ! $event->notifiable instanceof User) {
            return;
        }
        $category = NotificationPreferences::categoryOf($event->notification);
        $tenantId = $event->notification->tenantId ?? null;
        if ($category === null || $tenantId === null) {
            return;
        }
        $data = method_exists($event->notification, 'toArray') ? (array) $event->notification->toArray($event->notifiable) : [];
        $text = (string) ($data['title'] ?? $data['summary'] ?? '');
        if ($text === '') {
            return;
        }
        self::dispatch((int) $tenantId, $event->notifiable->id, $category, $text, $data['url'] ?? null);
    }

    public function handle(TenantContext $context, MessagingChannels $channels): void
    {
        $tenant = $context->bypass(fn () => Tenant::query()->find($this->tenantId));
        $user = User::query()->find($this->userId);
        if (! $tenant || ! $user || ! in_array($tenant->status, [TenantStatus::Trial, TenantStatus::Active], true)) {
            return;
        }
        $context->runAs($tenant, function () use ($channels, $user) {
            if ($channels->enabled() !== [] && $user->membershipFor(app(TenantContext::class)->get())?->status === 'active') {
                $channels->deliver($user, $this->category, $this->text, $this->url);
            }
        });
    }
}
