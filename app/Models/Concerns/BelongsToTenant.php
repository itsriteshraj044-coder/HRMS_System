<?php

namespace App\Models\Concerns;

use App\Models\Tenant;
use App\Support\Tenancy\Exceptions\CrossTenantWrite;
use App\Support\Tenancy\Exceptions\TenantContextMissing;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Apply to every tenant-owned model.
 *
 * - Reads are automatically filtered to the active tenant (fail closed when
 *   no tenant is active and platform bypass is not engaged).
 * - Creates are stamped with the active tenant id; a mismatching tenant id
 *   is rejected.
 * - tenant_id can never be changed after creation.
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function ($model): void {
            $context = app(TenantContext::class);

            if ($context->isBypassed()) {
                // Platform code must set tenant_id explicitly; NOT NULL
                // constraints catch omissions on strictly tenant-owned tables.
                return;
            }

            if (! $context->check()) {
                throw TenantContextMissing::forModel($model::class);
            }

            if ($model->tenant_id === null) {
                $model->tenant_id = $context->id();
            } elseif ((int) $model->tenant_id !== $context->id()) {
                throw CrossTenantWrite::forModel($model::class);
            }
        });

        static::updating(function ($model): void {
            if ($model->isDirty('tenant_id')) {
                throw CrossTenantWrite::forModel($model::class);
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Explicitly unscoped query. Callers must be platform-level code and
     * must apply their own tenant filter where appropriate.
     */
    public static function withoutTenancy(): Builder
    {
        return static::withoutGlobalScope(TenantScope::class);
    }
}
