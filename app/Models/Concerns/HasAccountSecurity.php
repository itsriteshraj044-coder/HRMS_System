<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Shared lockout / password helpers for User and PlatformAdmin.
 *
 * @mixin Model
 */
trait HasAccountSecurity
{
    /** Hidden + cast definitions merged into the model. */
    protected function initializeHasAccountSecurity(): void
    {
        $this->mergeCasts([
            'is_active' => 'boolean',
            'locked_until' => 'datetime',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'failed_login_attempts' => 'integer',
        ]);
        $this->makeHidden(['password', 'remember_token']);
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    /**
     * Passwords set by an administrator (new account or admin reset) leave
     * password_changed_at empty; the person must choose their own before
     * using anything else.
     */
    public function mustChangePassword(): bool
    {
        return $this->password_changed_at === null;
    }
}
