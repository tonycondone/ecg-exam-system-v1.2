<?php

return [

    'name' => env('APP_NAME', 'Laravel'),

    'env' => env('APP_ENV', 'production'),

    'debug' => (bool) env('APP_DEBUG', false),

    'url' => env('APP_URL', 'http://localhost'),

    // Where people open the site (the React app), for links in emails. The
    // same as APP_URL when one server serves both.
    'frontend_url' => rtrim((string) env('FRONTEND_URL', env('APP_URL', 'http://localhost')), '/'),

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

    'login_throttle_per_minute' => (int) env('LOGIN_THROTTLE', 1000),

    // Second sign-in step (code or passkey): tries per sign-in attempt, and a
    // flood ceiling per IP that a whole office or exam hall can share.
    'two_factor_throttle_per_minute' => (int) env('TWO_FACTOR_THROTTLE', 10),

    'two_factor_ip_throttle_per_minute' => (int) env('TWO_FACTOR_IP_THROTTLE', 300),

    // Consecutive failed logins (from any IP, with no time-based reset)
    // before an account is locked. A successful login resets the count;
    // a locked account stays locked until an it-admin unlocks it.
    'login_max_attempts' => (int) env('LOGIN_MAX_ATTEMPTS', 3),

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

    /*
    |--------------------------------------------------------------------------
    | Passkeys (WebAuthn)
    |--------------------------------------------------------------------------
    |
    | The relying-party ID is the *domain only* - no scheme, no port. The
    | browser scopes passkeys to it, and the origin must match: use
    | "localhost" for local dev (http is allowed there), and the bare
    | production hostname (e.g. "exam.ecg.com.gh") once behind HTTPS.
    |
    */

    'webauthn_rp_id' => env('WEBAUTHN_RP_ID', 'localhost'),

    'webauthn_rp_name' => env('WEBAUTHN_RP_NAME', env('APP_NAME', 'ECG Exam System')),

];
