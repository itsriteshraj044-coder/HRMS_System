<?php

namespace App\Services\Auth;

enum LoginResult: string
{
    case Success = 'success';
    case MfaRequired = 'mfa_required';
    /** Wrong credentials, unknown account, inactive account or no active membership — never distinguished to the client. */
    case Failed = 'failed';
    /** Rate limit or account lockout — also never distinguished. */
    case Throttled = 'throttled';
}
