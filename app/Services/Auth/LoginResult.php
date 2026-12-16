<?php

namespace App\Services\Auth;

enum LoginResult: string
{
    case Success = 'success';
    /** Wrong credentials, unknown account, inactive account or no active membership — never distinguished to the client. */
    case Failed = 'failed';
    /** Rate limit or account lockout — also never distinguished. */
    case Throttled = 'throttled';
}
