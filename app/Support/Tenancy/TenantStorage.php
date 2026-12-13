<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Tenant file storage on a PRIVATE disk (storage/app/private by default).
 * Files are partitioned by the tenant's opaque public id, and downloads must
 * go through an authorised controller — never a public URL.
 */
class TenantStorage
{
    public static function disk(): Filesystem
    {
        return Storage::disk(config('hrms.tenant_disk'));
    }

    public static function directory(Tenant $tenant, string $category): string
    {
        if (! preg_match('/^[a-z0-9_\/-]+$/', $category) || str_contains($category, '..')) {
            throw new InvalidArgumentException('Invalid storage category.');
        }

        return 'tenants/'.$tenant->public_id.'/'.trim($category, '/');
    }

    /** True when $path lives inside this tenant's partition. */
    public static function owns(Tenant $tenant, string $path): bool
    {
        $normalized = str_replace('\\', '/', $path);

        return ! str_contains($normalized, '..')
            && str_starts_with($normalized, 'tenants/'.$tenant->public_id.'/');
    }
}
