<?php

return [

    'defaults' => [
        'guard' => 'web',
        'passwords' => 'users',
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],

        'sanctum' => [
            'driver' => 'sanctum',
            'provider' => 'users',
        ],
    ],

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', App\Models\User::class),
        ],
    ],

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => 'password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => 10800,

    // Reject passwords found in known data breaches (Have I Been Pwned range
    // API; see Password::defaults() in AppServiceProvider). Disabled in the
    // test suite (phpunit.xml) so tests never call the internet.
    'password_breach_check' => (bool) env('PASSWORD_BREACH_CHECK', true),

    // Two-factor authentication (TOTP - Microsoft Authenticator etc.),
    // required for every account. `challenge_ttl` is how many seconds the
    // user has, after a correct password, to enter their code.
    'two_factor' => [
        'enabled' => (bool) env('TWO_FACTOR_ENABLED', true),
        'challenge_ttl' => (int) env('TWO_FACTOR_CHALLENGE_TTL', 300),
    ],

];
