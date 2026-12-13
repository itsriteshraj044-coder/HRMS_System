<?php

namespace App\Services\Tenancy;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Notifications\TenantInvitationNotification;
use App\Services\Access\TenantAccess;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\Entitlements;
use App\Services\Auth\SessionManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Tenant member lifecycle: invite, resend, assign roles, suspend, reactivate.
 *
 * Rules:
 * - Roles must belong to this tenant (guard=tenant). The Owner role is never
 *   assignable here (ownership transfer is a separate, audited flow).
 * - The owner cannot be suspended and their Owner role cannot be removed.
 * - Nobody can suspend themselves.
 * - Suspending signs the person out everywhere.
 */
class MembershipService
{
    public function __construct(
        private readonly TenantProvisioner $provisioner,
        private readonly AuditLogger $audit,
        private readonly TenantAccess $access,
        private readonly SessionManager $sessions,
        private readonly Entitlements $entitlements,
    ) {}

    /** Holding any role other than employee/intern/contractor counts as an administrator seat. */
    private function grantsAdminSeat(iterable $roleKeys): bool
    {
        foreach ($roleKeys as $key) {
            if (! in_array($key, Entitlements::NON_ADMIN_ROLES, true)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<int> $roleIds */
    public function invite(Tenant $tenant, string $name, string $email, array $roleIds, ?User $invitedBy = null): TenantMembership
    {
        $email = Str::lower(trim($email));
        $roles = $this->resolveAssignableRoles($tenant, $roleIds);
        if ($this->grantsAdminSeat($roles->pluck('key'))) {
            $this->entitlements->assertCanAdd($tenant, 'max_admins');
        }

        [$membership, $user, $raw] = DB::transaction(function () use ($tenant, $name, $email, $roles) {
            $user = User::query()->where('email', $email)->first();

            if ($user && $user->membershipFor($tenant)) {
                throw ValidationException::withMessages(['email' => __('users.errors.already_member')]);
            }

            if ($user === null) {
                $user = new User(['name' => $name, 'email' => $email]);
                $user->password = Str::password(64); // unusable until invitation is accepted
                $user->save();
            }

            $membership = new TenantMembership([
                'user_id' => $user->getKey(),
                'status' => TenantMembership::STATUS_INVITED,
                'is_owner' => false,
                'invited_at' => now(),
            ]);
            $membership->tenant_id = $tenant->getKey();
            $membership->save();
            $membership->roles()->sync($roles->pluck('id')->all());

            $raw = $this->provisioner->issueInvitation($tenant, $membership, $email);

            return [$membership, $user, $raw];
        });

        $user->notify(new TenantInvitationNotification($tenant, $raw, $invitedBy?->name));
        $this->audit->log('membership.invited', $membership, tenant: $tenant, new: [
            'email' => $email, 'roles' => $roles->pluck('key')->all(),
        ]);

        return $membership;
    }

    public function resendInvitation(Tenant $tenant, TenantMembership $membership, ?User $invitedBy = null): void
    {
        if ($membership->status !== TenantMembership::STATUS_INVITED) {
            throw ValidationException::withMessages(['membership' => __('users.errors.not_invited')]);
        }

        $user = $membership->user;
        $raw = $this->provisioner->issueInvitation($tenant, $membership, $user->email);
        $user->notify(new TenantInvitationNotification($tenant, $raw, $invitedBy?->name));
        $this->audit->log('membership.invitation_resent', $membership, tenant: $tenant, new: ['email' => $user->email]);
    }

    /** @param list<int> $roleIds */
    public function assignRoles(Tenant $tenant, TenantMembership $membership, array $roleIds): void
    {
        $roles = $this->resolveAssignableRoles($tenant, $roleIds);
        $before = $membership->roles()->pluck('key')->sort()->values()->all();
        if (! $membership->is_owner && ! $this->grantsAdminSeat($before) && $this->grantsAdminSeat($roles->pluck('key'))
            && in_array($membership->status, [TenantMembership::STATUS_ACTIVE, TenantMembership::STATUS_INVITED], true)) {
            $this->entitlements->assertCanAdd($tenant, 'max_admins');
        }

        $ids = $roles->pluck('id')->all();
        if ($membership->is_owner) {
            // The owner always keeps the Owner role.
            // Explicit tenant filter: this also runs from the platform panel (no tenant scope).
            $owner = Role::withoutTenancy()->where('tenant_id', $tenant->getKey())->where('key', 'owner')->where('guard', Permission::GUARD_TENANT)->firstOrFail();
            $ids[] = $owner->getKey();
        }

        $membership->roles()->sync(array_values(array_unique($ids)));
        $this->access->flush();

        $after = $membership->roles()->pluck('key')->sort()->values()->all();
        $this->audit->log('membership.roles_changed', $membership, tenant: $tenant, old: ['roles' => $before], new: ['roles' => $after]);
    }

    public function suspend(Tenant $tenant, TenantMembership $membership, User $actor): void
    {
        if ($membership->is_owner) {
            throw ValidationException::withMessages(['membership' => __('users.errors.owner_suspend')]);
        }
        if ($membership->user_id === $actor->getKey()) {
            throw ValidationException::withMessages(['membership' => __('users.errors.self_suspend')]);
        }

        $membership->forceFill(['status' => TenantMembership::STATUS_SUSPENDED])->save();
        $this->sessions->revokeAll($membership->user);
        $this->access->flush();
        $this->audit->log('membership.suspended', $membership, tenant: $tenant, new: ['status' => 'suspended']);
    }

    public function reactivate(Tenant $tenant, TenantMembership $membership): void
    {
        if ($membership->status !== TenantMembership::STATUS_SUSPENDED) {
            throw ValidationException::withMessages(['membership' => __('users.errors.not_suspended')]);
        }

        $membership->forceFill(['status' => TenantMembership::STATUS_ACTIVE])->save();
        $this->access->flush();
        $this->audit->log('membership.reactivated', $membership, tenant: $tenant, new: ['status' => 'active']);
    }

    /**
     * @param  list<int>  $roleIds
     * @return Collection<int,Role>
     */
    private function resolveAssignableRoles(Tenant $tenant, array $roleIds)
    {
        $roleIds = array_values(array_unique(array_map('intval', $roleIds)));

        // Tenant-scoped query: ids of other tenants' roles simply don't match.
        $roles = Role::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('guard', Permission::GUARD_TENANT)
            ->whereIn('id', $roleIds)
            ->get();

        if ($roles->count() !== count($roleIds)) {
            throw ValidationException::withMessages(['roles' => __('users.errors.invalid_role')]);
        }
        if ($roles->contains(fn ($r) => $r->key === 'owner')) {
            throw ValidationException::withMessages(['roles' => __('users.errors.owner_role')]);
        }

        return $roles;
    }
}
