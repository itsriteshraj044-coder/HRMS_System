<?php

/*
| The HRMS API uses personal access tokens only (Authorization: Bearer).
| No session/cookie ("stateful") authentication is accepted on the API.
*/
return [
    'stateful' => [],
    'guard' => [],
    'expiration' => null, // per-token expiry is set when the token is created
    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', 'hrms_'),
    'middleware' => [
        'authenticate_session' => Laravel\Sanctum\Http\Middleware\AuthenticateSession::class,
        'encrypt_cookies' => Illuminate\Cookie\Middleware\EncryptCookies::class,
        'validate_csrf_token' => Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    ],
];
