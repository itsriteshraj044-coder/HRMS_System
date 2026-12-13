<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Permission catalogue entry (platform-level, seeded from database/data/permissions.php). */
class Permission extends Model
{
    public const GUARD_PLATFORM = 'platform';

    public const GUARD_TENANT = 'tenant';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['supports_scope' => 'boolean'];
    }

    public function scopeGuard(Builder $query, string $guard): Builder
    {
        return $query->where('guard', $guard);
    }
}
