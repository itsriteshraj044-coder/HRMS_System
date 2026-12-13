<?php

namespace App\Services\Tenancy;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Workspace status transitions.
 *
 * Members lose access on their very next request because IdentifyTenant
 * rejects non-accessible workspaces. Session rows are deliberately not
 * revoked: they are global and may serve the person's other workspaces.
 *
 * Data is never deleted by suspension, expiry or archiving. Permanent
 * deletion is only possible for a workspace archived for the configured
 * retention period, and requires slug confirmation (the controller also
 * requires password re-authentication).
 */
class TenantLifecycle
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function suspend(Tenant $tenant, string $reason): void
    {
        $this->assertTransition($tenant, [TenantStatus::Active, TenantStatus::Trial, TenantStatus::Expired, TenantStatus::Pending]);
        $old = $tenant->status->value;

        $tenant->forceFill([
            'status' => TenantStatus::Suspended,
            'suspended_at' => now(),
            'suspension_reason' => mb_substr(trim($reason), 0, 255),
        ])->save();

        $this->audit->log('tenant.suspended', $tenant, tenant: $tenant, old: ['status' => $old], new: ['status' => 'suspended', 'reason' => $tenant->suspension_reason]);
    }

    public function reactivate(Tenant $tenant): void
    {
        $this->assertTransition($tenant, [TenantStatus::Suspended, TenantStatus::Pending]);
        $old = $tenant->status->value;
        $status = $tenant->trial_ends_at && $tenant->trial_ends_at->isFuture() && ! $tenant->activated_at
            ? TenantStatus::Trial
            : TenantStatus::Active;

        $tenant->forceFill([
            'status' => $status,
            'suspended_at' => null,
            'suspension_reason' => null,
            'activated_at' => $tenant->activated_at ?? ($status === TenantStatus::Active ? now() : null),
        ])->save();

        $this->audit->log('tenant.reactivated', $tenant, tenant: $tenant, old: ['status' => $old], new: ['status' => $status->value]);
    }

    public function archive(Tenant $tenant): void
    {
        if ($tenant->status === TenantStatus::Archived) {
            throw ValidationException::withMessages(['status' => __('tenants.errors.transition')]);
        }
        $old = $tenant->status->value;

        $tenant->forceFill(['status' => TenantStatus::Archived, 'archived_at' => now()])->save();
        $this->audit->log('tenant.archived', $tenant, tenant: $tenant, old: ['status' => $old], new: ['status' => 'archived']);
    }

    /** Archived → suspended (reactivate separately once ready). */
    public function restore(Tenant $tenant): void
    {
        $this->assertTransition($tenant, [TenantStatus::Archived]);

        $tenant->forceFill([
            'status' => TenantStatus::Suspended,
            'archived_at' => null,
            'suspended_at' => now(),
            'suspension_reason' => __('tenants.restored_reason'),
        ])->save();
        $this->audit->log('tenant.restored', $tenant, tenant: $tenant, old: ['status' => 'archived'], new: ['status' => 'suspended']);
    }

    public function canBeDeleted(Tenant $tenant): bool
    {
        return $tenant->status === TenantStatus::Archived
            && $tenant->archived_at !== null
            && $tenant->archived_at->lte(now()->subDays($this->retentionDays()));
    }

    public function retentionDays(): int
    {
        return (int) config('hrms.deletion_retention_days', 30);
    }

    /**
     * Permanently delete all workspace data (DB rows cascade via FKs, files
     * removed from private storage). Global user identities are kept: people
     * may belong to other workspaces.
     */
    public function delete(Tenant $tenant, string $confirmSlug): void
    {
        if (! hash_equals($tenant->slug, trim($confirmSlug))) {
            throw ValidationException::withMessages(['confirm_slug' => __('tenants.errors.slug_mismatch')]);
        }
        if (! $this->canBeDeleted($tenant)) {
            throw ValidationException::withMessages(['confirm_slug' => __('tenants.errors.not_deletable', ['days' => $this->retentionDays()])]);
        }

        $snapshot = ['slug' => $tenant->slug, 'name' => $tenant->name, 'public_id' => $tenant->public_id];
        $directory = 'tenants/'.$tenant->public_id;

        DB::transaction(fn () => $tenant->delete());
        TenantStorage::disk()->deleteDirectory($directory);

        // Logged without tenant_id (the tenant no longer exists).
        $this->audit->log('tenant.deleted', null, metadata: $snapshot);
    }

    /** @param list<TenantStatus> $from */
    private function assertTransition(Tenant $tenant, array $from): void
    {
        if (! in_array($tenant->status, $from, true)) {
            throw ValidationException::withMessages(['status' => __('tenants.errors.transition')]);
        }
    }
}
