<?php

namespace App\Contracts;

use Illuminate\Support\Carbon;

/**
 * An authenticatable account with MFA + lockout state
 * (implemented by User and PlatformAdmin).
 *
 * @property int $id
 * @property string $email
 * @property string $name
 * @property bool $is_active
 * @property ?string $mfa_secret
 * @property ?array $mfa_recovery_codes
 * @property ?Carbon $mfa_enabled_at
 * @property ?int $mfa_last_used_step
 * @property int $failed_login_attempts
 * @property ?Carbon $locked_until
 */
interface SecuredAccount
{
    public function hasMfaEnabled(): bool;

    public function isLocked(): bool;

    /** Auth guard this account type authenticates with ("web" | "platform"). */
    public function authGuard(): string;
}
