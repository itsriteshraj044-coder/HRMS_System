<?php

namespace App\Models;

use App\Enums\TenantStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A client organisation (workspace). The tenants table itself is NOT
 * tenant-scoped; it is the root of scoping. Its child relations use the
 * BelongsToTenant trait, so accessing them requires an active context or
 * platform bypass.
 */
class Tenant extends Model
{
    use HasFactory, HasUlids;

    protected $guarded = ['id', 'public_id'];

    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'trial_ends_at' => 'datetime',
            'activated_at' => 'datetime',
            'suspended_at' => 'datetime',
            'archived_at' => 'datetime',
            'max_employees' => 'integer',
            'max_admins' => 'integer',
            'max_branches' => 'integer',
            'storage_limit_mb' => 'integer',
            'week_starts_on' => 'integer',
            'financial_year_start_month' => 'integer',
        ];
    }

    /** ULID goes into public_id; the integer id stays the primary key. */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function industry(): BelongsTo
    {
        return $this->belongsTo(Industry::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(TenantDomain::class);
    }

    public function settings(): HasMany
    {
        return $this->hasMany(TenantSetting::class);
    }

    public function branding(): HasOne
    {
        return $this->hasOne(TenantBranding::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(TenantMembership::class);
    }

    public function modules(): HasMany
    {
        return $this->hasMany(TenantModule::class);
    }

    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }

    /** Whether tenant users may sign in and use the workspace at all. */
    public function isAccessible(): bool
    {
        return $this->status->allowsAccess();
    }
}
