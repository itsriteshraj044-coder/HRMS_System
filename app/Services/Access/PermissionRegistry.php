<?php

namespace App\Services\Access;

use App\Models\Permission;

/** Request-scoped lookup of which ability names are catalogue permissions. */
class PermissionRegistry
{
    /** @var array<string,array<string,bool>> */
    private array $keys = [];

    public function isPermission(string $guard, string $ability): bool
    {
        $this->keys[$guard] ??= Permission::query()->where('guard', $guard)->pluck('key')->flip()->map(fn () => true)->all();

        return isset($this->keys[$guard][$ability]);
    }

    public function flush(): void
    {
        $this->keys = [];
    }
}
