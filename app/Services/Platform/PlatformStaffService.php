<?php

namespace App\Services\Platform;

use App\Models\Permission;
use App\Models\PlatformAdmin;
use App\Models\Role;
use App\Notifications\PlatformStaffInvitationNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\SessionManager;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Platform staff administration.
 *
 * New staff never receive a password: they get a set-password link (the
 * platform password broker, 24 h token) and must enrol in MFA on first
 * sign-in. Safeguards: nobody can change or deactivate themselves, and the
 * last active Master Super Admin can never be demoted or deactivated.
 */
class PlatformStaffService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SessionManager $sessions,
        private readonly TenantContext $context,
    ) {}

    public function roles()
    {
        return $this->context->bypass(fn () => Role::withoutTenancy()->where('guard', Permission::GUARD_PLATFORM)->orderBy('id')->get());
    }

    public function create(string $name, string $email, string $roleKey): PlatformAdmin
    {
        $email = Str::lower(trim($email));
        $role = $this->role($roleKey);

        if (PlatformAdmin::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => __('staff.errors.taken')]);
        }

        $admin = DB::transaction(function () use ($name, $email, $role) {
            $admin = new PlatformAdmin(['name' => $name, 'email' => $email]);
            $admin->password = Str::password(64); // unusable until set via link
            $admin->save();
            $admin->roles()->attach($role->getKey());

            return $admin;
        });

        $token = Password::broker('platform_admins')->createToken($admin);
        $admin->notify(new PlatformStaffInvitationNotification($token));
        $this->audit->log('platform_admin.created', $admin, new: ['email' => $email, 'role' => $role->key]);

        return $admin;
    }

    /** New set-password link (e.g. the first one expired). */
    public function resendInvitation(PlatformAdmin $admin): void
    {
        $token = Password::broker('platform_admins')->createToken($admin);
        $admin->notify(new PlatformStaffInvitationNotification($token));
        $this->audit->log('platform_admin.invitation_resent', $admin);
    }

    public function changeRole(PlatformAdmin $admin, string $roleKey, PlatformAdmin $actor): void
    {
        $this->assertNotSelf($admin, $actor);
        $role = $this->role($roleKey);
        $before = $admin->roles()->pluck('key')->all();

        if (in_array('super_admin', $before, true) && $role->key !== 'super_admin') {
            $this->assertNotLastSuperAdmin($admin);
        }

        $admin->roles()->sync([$role->getKey()]);
        $admin->flushPermissionCache();
        $this->audit->log('platform_admin.role_changed', $admin, old: ['roles' => $before], new: ['roles' => [$role->key]]);
    }

    public function deactivate(PlatformAdmin $admin, PlatformAdmin $actor): void
    {
        $this->assertNotSelf($admin, $actor);
        if ($admin->roles()->where('key', 'super_admin')->exists()) {
            $this->assertNotLastSuperAdmin($admin);
        }

        $admin->forceFill(['is_active' => false])->save();
        $this->sessions->revokeAll($admin);
        $this->audit->log('platform_admin.deactivated', $admin);
    }

    public function reactivate(PlatformAdmin $admin, PlatformAdmin $actor): void
    {
        $this->assertNotSelf($admin, $actor);
        $admin->forceFill(['is_active' => true, 'failed_login_attempts' => 0, 'locked_until' => null])->save();
        $this->audit->log('platform_admin.reactivated', $admin);
    }

    private function role(string $key): Role
    {
        $role = $this->roles()->firstWhere('key', $key);
        if (! $role) {
            throw ValidationException::withMessages(['role' => __('staff.errors.role')]);
        }

        return $role;
    }

    private function assertNotSelf(PlatformAdmin $admin, PlatformAdmin $actor): void
    {
        if ($admin->is($actor)) {
            throw ValidationException::withMessages(['staff' => __('staff.errors.self')]);
        }
    }

    private function assertNotLastSuperAdmin(PlatformAdmin $admin): void
    {
        $others = PlatformAdmin::query()
            ->where('is_active', true)
            ->whereKeyNot($admin->getKey())
            ->whereHas('roles', fn ($q) => $q->where('key', 'super_admin'))
            ->count();

        if ($others === 0) {
            throw ValidationException::withMessages(['staff' => __('staff.errors.last_super_admin')]);
        }
    }
}
