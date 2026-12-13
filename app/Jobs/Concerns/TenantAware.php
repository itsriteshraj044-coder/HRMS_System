<?php

namespace App\Jobs\Concerns;

use App\Jobs\Middleware\RestoreTenantContext;
use App\Support\Tenancy\TenantContext;

/**
 * Use on every queued job that touches tenant-owned data.
 *
 * The tenant id is captured from the active context when the job is
 * constructed (dispatch time) and restored by middleware when it runs, so
 * a job can never execute against the wrong tenant or without one.
 */
trait TenantAware
{
    public ?int $tenantId = null;

    public function captureTenant(?int $tenantId = null): static
    {
        $this->tenantId = $tenantId ?? app(TenantContext::class)->id();

        return $this;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new RestoreTenantContext];
    }
}
