<?php

namespace App\Enums;

enum TenantStatus: string
{
    case Pending = 'pending';
    case Trial = 'trial';
    case Active = 'active';
    case Suspended = 'suspended';
    case Expired = 'expired';
    case Archived = 'archived';

    public function label(): string
    {
        return __('tenancy.status.'.$this->value);
    }

    /**
     * Expired tenants remain reachable so the configurable post-expiry
     * restrictions (EnforceSubscriptionAccess) can be applied; data is never deleted.
     */
    public function allowsAccess(): bool
    {
        return in_array($this, [self::Trial, self::Active, self::Expired], true);
    }

    /** Archived workspaces are hidden entirely (404). */
    public function isHidden(): bool
    {
        return $this === self::Archived;
    }
}
