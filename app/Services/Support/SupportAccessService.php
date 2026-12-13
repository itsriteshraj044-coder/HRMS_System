<?php

namespace App\Services\Support;

use App\Models\PlatformAdmin;
use App\Models\SupportAccessGrant;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;

/**
 * Time-boxed, client-approved, read-only support access.
 *
 * Flow: platform staff request (reason + duration) → a company administrator
 * approves or denies inside the workspace → access is active until
 * expires_at, revocable at any time by either side. While active, the staff
 * member can open a READ-ONLY support view of that workspace in the
 * platform panel. Every request, decision and view is audited. There is no
 * impersonation and no write access.
 */
class SupportAccessService
{
    public const MIN_MINUTES = 15;

    public const MAX_MINUTES = 240;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    public function request(Tenant $tenant, PlatformAdmin $admin, string $reason, int $minutes): SupportAccessGrant
    {
        if ($minutes < self::MIN_MINUTES || $minutes > self::MAX_MINUTES) {
            throw ValidationException::withMessages(['duration_minutes' => __('support.errors.duration', ['min' => self::MIN_MINUTES, 'max' => self::MAX_MINUTES])]);
        }

        return $this->context->bypass(function () use ($tenant, $admin, $reason, $minutes) {
            $open = SupportAccessGrant::withoutTenancy()
                ->where('tenant_id', $tenant->getKey())
                ->where('platform_admin_id', $admin->getKey())
                ->where(fn ($q) => $q->where('status', SupportAccessGrant::PENDING)
                    ->orWhere(fn ($q) => $q->where('status', SupportAccessGrant::APPROVED)->where('expires_at', '>', now())))
                ->exists();
            if ($open) {
                throw ValidationException::withMessages(['reason' => __('support.errors.open_request')]);
            }

            $grant = new SupportAccessGrant([
                'platform_admin_id' => $admin->getKey(),
                'reason' => mb_substr(trim($reason), 0, 500),
                'duration_minutes' => $minutes,
                'status' => SupportAccessGrant::PENDING,
            ]);
            $grant->tenant_id = $tenant->getKey();
            $grant->save();

            $this->audit->log('support_access.requested', $grant, tenant: $tenant, new: ['admin' => $admin->email, 'reason' => $grant->reason, 'minutes' => $minutes]);

            return $grant;
        });
    }

    public function approve(SupportAccessGrant $grant, User $by): void
    {
        $this->assertPending($grant);
        $grant->forceFill([
            'status' => SupportAccessGrant::APPROVED,
            'decided_by_user_id' => $by->getKey(),
            'decided_at' => now(),
            'expires_at' => now()->addMinutes($grant->duration_minutes),
        ])->save();
        $this->audit->log('support_access.approved', $grant, tenant: $this->tenantOf($grant), new: ['expires_at' => $grant->expires_at->toIso8601String()]);
    }

    public function deny(SupportAccessGrant $grant, User $by): void
    {
        $this->assertPending($grant);
        $grant->forceFill([
            'status' => SupportAccessGrant::DENIED,
            'decided_by_user_id' => $by->getKey(),
            'decided_at' => now(),
        ])->save();
        $this->audit->log('support_access.denied', $grant, tenant: $this->tenantOf($grant));
    }

    /** Either the company or the requesting staff member may revoke. */
    public function revoke(SupportAccessGrant $grant): void
    {
        if (! in_array($grant->status, [SupportAccessGrant::PENDING, SupportAccessGrant::APPROVED], true)) {
            throw ValidationException::withMessages(['grant' => __('support.errors.not_revocable')]);
        }
        $grant->forceFill(['status' => SupportAccessGrant::REVOKED, 'revoked_at' => now()])->save();
        $this->audit->log('support_access.revoked', $grant, tenant: $this->tenantOf($grant));
    }

    public function activeGrant(Tenant $tenant, PlatformAdmin $admin): ?SupportAccessGrant
    {
        return $this->context->bypass(fn () => SupportAccessGrant::withoutTenancy()
            ->where('tenant_id', $tenant->getKey())
            ->where('platform_admin_id', $admin->getKey())
            ->where('status', SupportAccessGrant::APPROVED)
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first());
    }

    public function recordView(SupportAccessGrant $grant, string $section): void
    {
        $this->audit->log('support_access.viewed', $grant, tenant: $this->tenantOf($grant), metadata: ['section' => $section]);
    }

    private function assertPending(SupportAccessGrant $grant): void
    {
        if ($grant->status !== SupportAccessGrant::PENDING) {
            throw ValidationException::withMessages(['grant' => __('support.errors.not_pending')]);
        }
    }

    private function tenantOf(SupportAccessGrant $grant): ?Tenant
    {
        return Tenant::query()->find($grant->tenant_id);
    }
}
