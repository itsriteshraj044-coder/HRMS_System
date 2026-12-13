<?php

namespace App\Support\Theme;

use App\Models\Tenant;
use App\Models\TenantBranding;
use App\Services\Tenancy\BrandingService;

class BrandingAssets
{
    /** Public URL for a branding asset, or null when none is set. Cache-busted by path. */
    public static function url(Tenant $tenant, ?TenantBranding $branding, string $asset): ?string
    {
        $column = BrandingService::ASSETS[$asset][0] ?? null;
        $path = $column ? $branding?->{$column} : null;

        return $path
            ? route('branding.asset', ['tenant' => $tenant->public_id, 'asset' => $asset, 'v' => substr(md5($path), 0, 10)])
            : null;
    }

    /** Inline data URI (for PDFs, which cannot fetch authenticated URLs). Raster images only. */
    public static function dataUri(Tenant $tenant, ?TenantBranding $branding, string $asset): ?string
    {
        $column = BrandingService::ASSETS[$asset][0] ?? null;
        $path = $column ? $branding?->{$column} : null;
        $disk = \App\Support\Tenancy\TenantStorage::disk();
        if (! $path || ! \App\Support\Tenancy\TenantStorage::owns($tenant, $path) || ! $disk->exists($path)) {
            return null;
        }
        $mime = $disk->mimeType($path) ?: '';
        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($disk->get($path));
    }
}
