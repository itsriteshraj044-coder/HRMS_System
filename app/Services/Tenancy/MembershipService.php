<?php

namespace App\Services\Tenancy;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Access\TenantAccess;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\Entitlements;
use App\Services\Auth\SessionManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Tenant member lifecycle: add (with an administrator-set password), reset
 * password, assign roles, suspend, reactivate.
 *
 * Rules:
 * - Roles must belong to this tenant (guard=tenant). The Owner role is never
 *   assignable here (ownership transfer is a separate, audited flow).
 * - The owner cannot be suspended and their Owner role cannot be removed.
 * - Nobody can suspend themselves.
 * - Suspending signs the person out everywhere.
 * - Admin-set passwords are temporary: the person must choose their own on
 *   first sign-in. An administrator can only reset the password of someone
 *   who belongs to this workspace alone (accounts are shared across
 *   workspaces), never their own and never the owner's.
 */
class MembershipService
{
    public function __construct(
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

    /**
     * Add a person to the workspace with an active membership. A new account
     * gets the administrator-chosen temporary password; an existing account
     * (the person already works with another workspace) keeps its password.
     *
     * @param  list<int>  $roleIds
     */
    public function add(Tenant $tenant, string $name, string $email, array $roleIds, #[\SensitiveParameter] ?string $password = null, ?User $addedBy = null): TenantMembership
    {
        $email = Str::lower(trim($email));
        $roles = $this->resolveAssignableRoles($tenant, $roleIds);
        if ($this->grantsAdminSeat($roles->pluck('key'))) {
            $this->entitlements->assertCanAdd($tenant, 'max_admins');
        }

        [$membership, $created] = DB::transaction(function () use ($tenant, $name, $email, $roles, $password) {
            $user = User::query()->where('email', $email)->first();

            if ($user && $user->membershipFor($tenant)) {
                throw ValidationException::withMessages(['email' => __('users.errors.already_member')]);
            }

            $created = false;
            if ($user === null) {
                if ($password === null || $password === '') {
                    throw ValidationException::withMessages(['password' => __('users.errors.password_required')]);
                }
                $user = new User(['name' => $name, 'email' => $email]);
                $user->password = $password; // temporary: password_changed_at stays empty
                $user->save();
                $created = true;
            }

            $membership = new TenantMembership([
                'user_id' => $user->getKey(),
                'status' => TenantMembership::STATUS_ACTIVE,
                'is_owner' => false,
                'invited_at' => now(),
                'joined_at' => now(),
            ]);
            $membership->tenant_id = $tenant->getKey();
            $membership->save();
            $membership->roles()->sync($roles->pluck('id')->all());

            return [$membership, $created];
        });

        $this->access->flush();
        $this->audit->log('membership.added', $membership, tenant: $tenant, new: [
            'email' => $email, 'roles' => $roles->pluck('key')->all(), 'new_account' => $created, 'by' => $addedBy?->email,
        ]);

        return $membership;
    }

    /** Whether this workspace's administrators may set this member's password. */
    public function canResetPassword(Tenant $tenant, TenantMembership $membership, User $actor): bool
    {
        return ! $membership->is_owner
            && $membership->user_id !== $actor->getKey()
            && ! $membership->user->memberships()->where('tenant_id', '!=', $tenant->getKey())->exists();
    }

    /** Set a new temporary password, unlock the account and sign it out everywhere. */
    public function resetPassword(Tenant $tenant, TenantMembership $membership, #[\SensitiveParameter] string $password, User $actor): void
    {
        if ($membership->is_owner) {
            throw ValidationException::withMessages(['membership' => __('users.errors.owner_password')]);
        }
        if ($membership->user_id === $actor->getKey()) {
            throw ValidationException::withMessages(['membership' => __('users.errors.self_password')]);
        }
        if (! $this->canResetPassword($tenant, $membership, $actor)) {
            throw ValidationException::withMessages(['membership' => __('users.errors.shared_account')]);
        }

        $user = $membership->user;
        $user->forceFill([
            'password' => $password,
            'password_changed_at' => null,
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ])->save();
        if ($membership->status === TenantMembership::STATUS_INVITED) {
            $membership->forceFill(['status' => TenantMembership::STATUS_ACTIVE, 'joined_at' => now()])->save();
            $this->access->flush();
        }
        $this->sessions->revokeAll($user);
        $this->audit->log('membership.password_reset', $membership, tenant: $tenant, new: ['email' => $user->email]);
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
