<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;

class SlugValidator
{
    public const PATTERN = '/^[a-z0-9](?:[a-z0-9-]{1,61}[a-z0-9])$/';

    /** Returns a translated error message, or null when the slug is usable. */
    public function error(string $slug, ?Tenant $ignore = null): ?string
    {
        if (! preg_match(self::PATTERN, $slug) || str_contains($slug, '--')) {
            return __('tenancy.slug.invalid');
        }

        if (in_array($slug, config('hrms.reserved_slugs'), true)) {
            return __('tenancy.slug.reserved');
        }

        $query = Tenant::query()->where('slug', $slug);
        if ($ignore) {
            $query->whereKeyNot($ignore->getKey());
        }

        return $query->exists() ? __('tenancy.slug.taken') : null;
    }
}
