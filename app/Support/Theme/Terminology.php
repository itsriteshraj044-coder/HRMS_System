<?php

namespace App\Support\Theme;

use App\Support\Tenancy\TenantContext;

/**
 * Tenant-configurable terminology ("Employee" -> "Associate", etc.).
 * Falls back to the translated default term.
 */
class Terminology
{
    public static function term(string $key): string
    {
        $tenant = app(TenantContext::class)->get();
        $custom = $tenant ? data_get($tenant->branding?->terminology, $key) : null;

        return is_string($custom) && $custom !== '' ? $custom : __('terms.'.$key);
    }
}
