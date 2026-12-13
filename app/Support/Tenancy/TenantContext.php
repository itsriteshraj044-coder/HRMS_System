<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use Closure;

/**
 * Holds the tenant resolved for the current request / job / command.
 *
 * The tenant is only ever set by trusted code (domain or route resolution
 * middleware, the tenant-aware job middleware, or explicit platform code).
 * Never set it from a browser-supplied tenant id.
 *
 * "Bypass" mode disables tenant scoping and must be entered explicitly by
 * platform-level code (super admin panel, provisioning, domain lookup).
 */
class TenantContext
{
    private ?Tenant $tenant = null;

    private int $bypassDepth = 0;

    public function set(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function forget(): void
    {
        $this->tenant = null;
    }

    public function get(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->getKey();
    }

    public function check(): bool
    {
        return $this->tenant !== null;
    }

    public function isBypassed(): bool
    {
        return $this->bypassDepth > 0;
    }

    /**
     * Run a callback with the given tenant as the active context, restoring
     * the previous context (and bypass state) afterwards.
     *
     * @template T
     *
     * @param  Closure(Tenant): T  $callback
     * @return T
     */
    public function runAs(Tenant $tenant, Closure $callback): mixed
    {
        $previousTenant = $this->tenant;
        $previousBypass = $this->bypassDepth;

        $this->tenant = $tenant;
        $this->bypassDepth = 0;

        try {
            return $callback($tenant);
        } finally {
            $this->tenant = $previousTenant;
            $this->bypassDepth = $previousBypass;
        }
    }

    /**
     * Run a callback with tenant scoping disabled (platform-level code only).
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function bypass(Closure $callback): mixed
    {
        $this->bypassDepth++;

        try {
            return $callback();
        } finally {
            $this->bypassDepth--;
        }
    }
}
