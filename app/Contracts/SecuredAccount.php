<?php

namespace App\Contracts;

use Illuminate\Support\Carbon;

/**
 * An authenticatable account with lockout state
 * (implemented by User and PlatformAdmin).
 *
 * @property int $id
 * @property string $email
 * @property string $name
 * @property bool $is_active
 * @property ?Carbon $password_changed_at
 * @property int $failed_login_attempts
 * @property ?Carbon $locked_until
 */
interface SecuredAccount
{
    public function isLocked(): bool;

    /** True while the account still uses a password an administrator set for it. */
    public function mustChangePassword(): bool;

    /** Auth guard this account type authenticates with ("web" | "platform"). */
    public function authGuard(): string;
}
