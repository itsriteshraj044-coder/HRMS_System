<?php

namespace App\Support\Tenancy\Exceptions;

use RuntimeException;

/**
 * Thrown when tenant-owned data is queried or written without a resolved
 * tenant and without explicit platform bypass. Failing closed is deliberate:
 * an unscoped query would otherwise return every tenant's rows.
 */
class TenantContextMissing extends RuntimeException
{
    public static function forModel(string $model): self
    {
        return new self("No tenant context is active while accessing tenant-owned model [{$model}].");
    }
}
