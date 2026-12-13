<?php

namespace App\Http\Controllers;

use App\Support\Tenancy\TenantContext;
use App\Support\Theme\BrandingAssets;
use Illuminate\Http\JsonResponse;

/** Per-workspace Web App Manifest so the branded portal installs as a PWA. */
class ManifestController extends Controller
{
    public function __invoke(TenantContext $context): JsonResponse
    {
        $tenant = $context->get()->loadMissing('branding');
        $branding = $tenant->branding;
        $name = $branding?->product_name ?? $tenant->name;
        $icon = BrandingAssets::url($tenant, $branding, 'favicon') ?? BrandingAssets::url($tenant, $branding, 'logo');
        $icons = [['src' => asset('icons/icon.svg'), 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any']];
        if ($icon) {
            array_unshift($icons, ['src' => $icon, 'sizes' => '192x192 512x512', 'purpose' => 'any']);
        }

        return response()->json([
            'name' => $name,
            'short_name' => mb_substr($name, 0, 12),
            'id' => route('tenant.home'),
            'start_url' => route('tenant.dashboard'),
            'scope' => url('/'.config('hrms.tenant_path_prefix').'/'.$tenant->slug.'/'),
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => $branding?->primary_color ?? '#4F46E5',
            'icons' => $icons,
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600']);
    }
}
