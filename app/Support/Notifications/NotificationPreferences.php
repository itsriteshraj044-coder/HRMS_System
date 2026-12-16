<?php

namespace App\Support\Notifications;

use App\Notifications\Hr\RequestDecidedNotification;
use App\Notifications\Hr\RequestSubmittedNotification;
use App\Notifications\InfoNotification;

/**
 * Categories of workflow notifications. In-app notifications are always
 * kept; members can mirror these categories to SMS / WhatsApp / push.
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
}
