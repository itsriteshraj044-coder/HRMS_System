<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** Sign-in history / security events (append-only). */
class LoginEvent extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    public const LOGIN_SUCCEEDED = 'login_succeeded';

    public const LOGIN_FAILED = 'login_failed';

    public const ACCOUNT_LOCKED = 'account_locked';

    public const MFA_SUCCEEDED = 'mfa_succeeded';

    public const MFA_FAILED = 'mfa_failed';

    public const LOGOUT = 'logout';

    public const PASSWORD_RESET = 'password_reset';

    public const PASSWORD_CHANGED = 'password_changed';

    public const SESSION_REVOKED = 'session_revoked';

    public const NEW_DEVICE = 'new_device';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }
}
