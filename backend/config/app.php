<?php

return [

    'name' => env('APP_NAME', 'Laravel'),

    'env' => env('APP_ENV', 'production'),

    'debug' => (bool) env('APP_DEBUG', false),

    'url' => env('APP_URL', 'http://localhost'),

    'timezone' => env('APP_TIMEZONE', 'UTC'),

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', env('APP_PREVIOUS_KEYS', '')),
        ),
    ],

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

    /*
    |--------------------------------------------------------------------------
    | API rate limiting
    |--------------------------------------------------------------------------
    |
    | Read from config() (not env()) at runtime so the values keep working
    | after `php artisan config:cache` in production.
    |
    */

    'api_throttle_per_minute' => (int) env('API_THROTTLE_PER_MINUTE', 60),

    'login_throttle_per_minute' => (int) env('LOGIN_THROTTLE', 5),

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | Comma-separated CIDRs of the reverse proxies/load balancers in front of
    | this app. Empty/null means trust nobody: X-Forwarded-* headers from a
    | direct client are ignored, so client IPs (rate limiting, audit logs,
    | isSecure()) cannot be spoofed.
    |
    */

    'trusted_proxies' => env('TRUSTED_PROXIES'),

];
