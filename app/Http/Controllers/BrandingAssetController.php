<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\TenantBranding;
use App\Services\Tenancy\BrandingService;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantStorage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves a tenant's branding image (logos are needed on public login pages).
 *
 * Only the exact path recorded on that tenant's branding row is served, and
 * only if it lies inside the tenant's storage partition — so this endpoint
 * can never be used to read other files. Archived workspaces serve nothing.
 */
class BrandingAssetController extends Controller
{
    public function __invoke(string $tenant, string $asset): Response
    {
        abort_unless(isset(BrandingService::ASSETS[$asset]), 404);

        $model = Tenant::query()->where('public_id', strtolower($tenant))->first();
        abort_if($model === null || $model->status->isHidden(), 404);

        // Read-only lookup (public endpoint never writes).
        $column = BrandingService::ASSETS[$asset][0];
        $path = app(TenantContext::class)->bypass(fn () => TenantBranding::withoutTenancy()
            ->where('tenant_id', $model->getKey())
            ->value($column));
        $disk = TenantStorage::disk();

        abort_if(! $path || ! TenantStorage::owns($model, $path) || ! $disk->exists($path), 404);

        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'ico' => 'image/x-icon',
            default => abort(404),
        };

        return response($disk->get($path), 200, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
