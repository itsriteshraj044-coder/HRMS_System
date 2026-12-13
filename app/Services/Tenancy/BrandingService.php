<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Models\TenantBranding;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * White-label branding updates.
 *
 * - Text/colour/URL fields pass through BrandingSanitizer (whitelist).
 * - Image assets: PNG/JPEG/WebP (+ ICO for favicons) only — never SVG
 *   (scriptable). Type is detected from file content, size/dimensions are
 *   capped, files are re-named and stored on the PRIVATE disk; they are
 *   served by BrandingAssetController, which only serves paths recorded on
 *   the tenant's own branding row.
 * - When $allowed is given (Company Admin editing), only those fields may
 *   change; a request touching any other field is rejected outright.
 */
class BrandingService
{
    /** asset key => [column, allowed mime types] */
    public const ASSETS = [
        'logo' => ['logo_path', ['image/png', 'image/jpeg', 'image/webp']],
        'logo_secondary' => ['logo_secondary_path', ['image/png', 'image/jpeg', 'image/webp']],
        'logo_dark' => ['logo_dark_path', ['image/png', 'image/jpeg', 'image/webp']],
        'favicon' => ['favicon_path', ['image/png', 'image/x-icon', 'image/vnd.microsoft.icon']],
        'login_background' => ['login_background_path', ['image/png', 'image/jpeg', 'image/webp']],
        'login_illustration' => ['login_illustration_path', ['image/png', 'image/jpeg', 'image/webp']],
    ];

    public const MAX_KB = 2048;

    /** Fields a Super Admin may delegate to the Company Admin. */
    public const DELEGABLE = [
        'product_name', 'primary_color', 'secondary_color', 'accent_color', 'sidebar_color',
        'login_heading', 'welcome_message', 'footer_text', 'copyright_text',
        'support_email', 'support_phone', 'support_url', 'social_links', 'terminology',
        'logo_path', 'logo_secondary_path', 'logo_dark_path', 'favicon_path', 'login_background_path', 'login_illustration_path',
    ];

    public function __construct(
        private readonly BrandingSanitizer $sanitizer,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    public function for(Tenant $tenant): TenantBranding
    {
        return $this->context->bypass(function () use ($tenant) {
            $branding = TenantBranding::withoutTenancy()->firstOrNew(['tenant_id' => $tenant->getKey()]);
            if (! $branding->exists) {
                $branding->tenant_id = $tenant->getKey();
                $branding->save();
                $branding->refresh();
            }

            return $branding;
        });
    }

    /**
     * @param  array<string,mixed>  $input
     * @param  array<string,UploadedFile|null>  $files  asset key => upload
     * @param  list<string>  $remove  asset keys to clear
     * @param  list<string>|null  $allowed  null = platform (all fields)
     */
    public function update(Tenant $tenant, array $input, array $files = [], array $remove = [], ?array $allowed = null, ?array $editableFields = null): TenantBranding
    {
        $branding = $this->for($tenant);

        try {
            $clean = $this->sanitizer->sanitize($input);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['branding' => $e->getMessage()]);
        }

        if (array_key_exists('show_powered_by', $input) && $allowed === null) {
            $clean['show_powered_by'] = (bool) $input['show_powered_by'];
        } else {
            unset($clean['show_powered_by']); // platform-only setting
        }

        if (is_array($input['module_labels'] ?? null) && $allowed === null) {
            $clean['module_labels'] = $this->moduleLabels($input['module_labels']);
        }

        $changes = $clean;
        foreach ($files as $asset => $file) {
            if ($file instanceof UploadedFile) {
                $changes[self::ASSETS[$asset][0]] = '__upload__:'.$asset;
            }
        }
        foreach ($remove as $asset) {
            if (isset(self::ASSETS[$asset])) {
                $changes[self::ASSETS[$asset][0]] = null;
            }
        }

        if ($allowed !== null) {
            $disallowed = array_diff(array_keys($changes), $allowed);
            if ($disallowed !== []) {
                throw ValidationException::withMessages(['branding' => __('branding.errors.not_editable')]);
            }
        }

        $old = $branding->only(array_keys($changes));

        $uploadBytes = array_sum(array_map(fn ($f) => $f instanceof UploadedFile ? (int) $f->getSize() : 0, $files));
        if ($uploadBytes > 0) {
            app(\App\Services\Billing\Entitlements::class)->assertStorageFor($tenant, $uploadBytes);
        }

        foreach ($files as $asset => $file) {
            if ($file instanceof UploadedFile) {
                $changes[self::ASSETS[$asset][0]] = $this->storeAsset($tenant, $asset, $file);
            }
        }

        $previousPaths = [];
        foreach (self::ASSETS as [$column]) {
            if (array_key_exists($column, $changes) && $branding->{$column} && $branding->{$column} !== $changes[$column]) {
                $previousPaths[] = $branding->{$column};
            }
        }

        if ($editableFields !== null && $allowed === null) {
            $changes['tenant_editable_fields'] = array_values(array_intersect($editableFields, self::DELEGABLE));
        }

        $branding->forceFill($changes)->save();

        foreach ($previousPaths as $path) {
            if (TenantStorage::owns($tenant, $path)) {
                TenantStorage::disk()->delete($path);
            }
        }

        $this->audit->log('branding.updated', $branding, tenant: $tenant, old: $old, new: $branding->only(array_keys($changes)), metadata: [
            'by' => $allowed === null ? 'platform' : 'company_admin',
        ]);

        return $branding;
    }

    private function storeAsset(Tenant $tenant, string $asset, UploadedFile $file): string
    {
        [, $mimes] = self::ASSETS[$asset];

        if (! $file->isValid() || $file->getSize() > self::MAX_KB * 1024) {
            throw ValidationException::withMessages([$asset => __('branding.errors.file', ['max' => self::MAX_KB])]);
        }

        // Content-based detection (finfo), not the client-supplied type/extension.
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()) ?: '';
        if (! in_array($mime, $mimes, true)) {
            throw ValidationException::withMessages([$asset => __('branding.errors.type')]);
        }

        if ($mime !== 'image/x-icon' && $mime !== 'image/vnd.microsoft.icon') {
            $size = @getimagesize($file->getRealPath());
            if ($size === false || $size[0] > 4000 || $size[1] > 4000) {
                throw ValidationException::withMessages([$asset => __('branding.errors.dimensions')]);
            }
        }

        $ext = match ($mime) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default => 'ico',
        };

        $path = TenantStorage::directory($tenant, 'branding').'/'.$asset.'-'.Str::lower(Str::random(16)).'.'.$ext;
        TenantStorage::disk()->put($path, file_get_contents($file->getRealPath()));

        return $path;
    }

    /** @param array<string,mixed> $labels */
    private function moduleLabels(array $labels): array
    {
        $out = [];
        $known = array_keys(require database_path('data/modules.php'));
        foreach ($labels as $key => $label) {
            if (in_array($key, $known, true) && is_string($label) && trim($label) !== '') {
                $out[$key] = mb_substr(trim(strip_tags($label)), 0, 60);
            }
        }

        return $out;
    }
}
