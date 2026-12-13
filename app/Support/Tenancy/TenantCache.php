<?php

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Support\Facades\Cache;

/** Cache helpers that always namespace keys by the active tenant. */
class TenantCache
{
    public static function key(string $key): string
    {
        $id = app(TenantContext::class)->id()
            ?? throw new Exceptions\TenantContextMissing('Tenant cache used without tenant context.');

        return "tenant:{$id}:{$key}";
    }

    public static function remember(string $key, \DateTimeInterface|\DateInterval|int $ttl, Closure $callback): mixed
    {
        return Cache::remember(self::key($key), $ttl, $callback);
    }

    public static function forget(string $key): bool
    {
        return Cache::forget(self::key($key));
    }
}
