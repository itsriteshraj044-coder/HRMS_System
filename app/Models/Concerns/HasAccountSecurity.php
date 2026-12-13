<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Shared MFA / lockout helpers for User and PlatformAdmin.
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
            'mfa_secret' => 'encrypted',
            'mfa_recovery_codes' => 'encrypted:array',
            'mfa_enabled_at' => 'datetime',
            'mfa_last_used_step' => 'integer',
            'locked_until' => 'datetime',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'failed_login_attempts' => 'integer',
        ]);
        $this->makeHidden(['password', 'remember_token', 'mfa_secret', 'mfa_recovery_codes']);
    }

    public function hasMfaEnabled(): bool
    {
        return $this->mfa_enabled_at !== null && $this->mfa_secret !== null;
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    /** Whether the person has ever chosen their own password (vs. an unusable placeholder). */
    public function hasChosenPassword(): bool
    {
        return $this->password_changed_at !== null;
    }
}
