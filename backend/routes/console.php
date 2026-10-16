<?php

use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Break-glass unlock for whoever runs the server - e.g. when the only
// it-admin has locked themselves out and nobody can use the in-app Unlock.
Artisan::command('user:unlock {email}', function (string $email) {
    $user = User::where('email', $email)->first();

    if (! $user) {
        $this->error("No user found with email {$email}.");

        return 1;
    }

    if (! $user->isLocked() && $user->failed_login_attempts === 0) {
        $this->info("{$email} is not locked.");

        return 0;
    }

    $user->clearFailedLogins();
    AuditLogService::log(null, 'user.unlocked', $user, null, ['via' => 'artisan']);

    $this->info("{$email} has been unlocked.");

    return 0;
})->purpose('Clear a login lockout for the user with the given email');

// Break-glass 2FA reset, e.g. the only it-admin lost their phone.
Artisan::command('user:reset-2fa {email}', function (string $email) {
    $user = User::where('email', $email)->first();

    if (! $user) {
        $this->error("No user found with email {$email}.");

        return 1;
    }

    $user->resetTwoFactor();
    AuditLogService::log(null, 'user.two_factor_reset', $user, null, ['via' => 'artisan']);

    $this->info("Two-factor authentication reset for {$email}. They will set it up again at next login.");

    return 0;
})->purpose('Remove a user\'s authenticator so they re-enrol at next login');
