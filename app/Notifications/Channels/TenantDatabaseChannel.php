<?php

namespace App\Notifications\Channels;

use App\Support\Tenancy\TenantContext;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;

/**
 * Database notifications stamped with the active tenant, so a person who
 * belongs to several workspaces only sees each workspace's notifications there.
 */
class TenantDatabaseChannel extends DatabaseChannel
{
    protected function buildPayload($notifiable, Notification $notification)
    {
        return parent::buildPayload($notifiable, $notification) + [
            // Queued notifications run without a request context: they carry the tenant themselves.
            'tenant_id' => $notification->tenantId ?? app(TenantContext::class)->id(),
        ];
    }
}
