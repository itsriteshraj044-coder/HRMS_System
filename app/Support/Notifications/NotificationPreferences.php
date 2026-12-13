<?php

namespace App\Support\Notifications;

use App\Models\User;
use App\Models\UserPreference;
use App\Notifications\Hr\RequestDecidedNotification;
use App\Notifications\Hr\RequestSubmittedNotification;
use App\Notifications\InfoNotification;
use Illuminate\Notifications\Events\NotificationSending;

/**
 * Members can switch off EMAIL for three categories of workflow
 * notifications; in-app notifications are always kept. Security and account
 * emails (password reset, invitations, MFA, billing) are not affected.
 */
final class NotificationPreferences
{
    public const CATEGORIES = ['requests', 'decisions', 'updates'];

    public static function categoryOf(object $notification): ?string
    {
        return match (true) {
            $notification instanceof RequestSubmittedNotification => 'requests',
            $notification instanceof RequestDecidedNotification => 'decisions',
            $notification instanceof InfoNotification => 'updates',
            default => null,
        };
    }

    /** @return list<string> */
    public static function emailOff(User $user): array
    {
        $tenantId = app(\App\Support\Tenancy\TenantContext::class)->id();
        if ($tenantId === null) {
            return [];
        }
        $value = UserPreference::query()->where('user_id', $user->id)->where('key', 'notifications.email_off')->value('value');

        return array_values(array_intersect((array) $value, self::CATEGORIES));
    }

    /** Listener: cancel the mail channel when the member opted out of that category. */
    public static function handle(NotificationSending $event): bool
    {
        if ($event->channel !== 'mail' || ! $event->notifiable instanceof User) {
            return true;
        }
        $category = self::categoryOf($event->notification);
        if ($category === null) {
            return true;
        }
        $tenantId = $event->notification->tenantId ?? null;
        if ($tenantId === null) {
            return true;
        }
        $off = app(\App\Support\Tenancy\TenantContext::class)->bypass(fn () => UserPreference::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->where('user_id', $event->notifiable->id)
            ->where('key', 'notifications.email_off')->value('value'));

        return ! in_array($category, (array) $off, true);
    }
}
