<?php

use App\Enums\UserRole;
use App\Models\Directorate;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\PersonalDataPruner;
use App\Services\QuizMarker;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Creates the first Superadmin (IT) on a new server; later ones are normally
// added from the Users page, and here only after a confirmation.
$createSuperadmin = function () {
    if (User::withTrashed()->where('role', UserRole::Superadmin->value)->exists()
        && ! $this->confirm('A Superadmin (IT) account already exists. Create another?', false)) {
        $this->line('Nothing created.');

        return 1;
    }

    $name = $this->ask('Full name');
    $email = $this->ask('Work email');
    $input = ['name' => $name, 'email' => $email];
    $validator = Validator::make($input, [
        'name' => ['required', 'string', 'max:255'],
        'email' => ['required', 'email', 'max:255', 'unique:users,email'],
    ]);

    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    $password = $this->secret('Temporary password');
    $confirmation = $this->secret('Confirm temporary password');
    if ($password === false || $password === '' || $password !== $confirmation) {
        $this->error('Passwords must be provided and match.');

        return 1;
    }

    $passwordValidator = Validator::make(['password' => $password], [
        'password' => ['required', 'string', Password::defaults()],
    ]);
    if ($passwordValidator->fails()) {
        foreach ($passwordValidator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    $user = User::create([
        ...$input,
        'password' => $password,
        'role' => UserRole::Superadmin,
        'directorate_id' => null,
        'status' => 'active',
    ]);
    $user->forceFill(['must_change_password' => true])->save();

    AuditLogService::log(null, 'user.created', $user, null, [
        'role' => UserRole::Superadmin->value,
        'via' => 'artisan',
    ]);

    $this->info("Created a Superadmin (IT) account for {$user->email}. It must change its password and enroll in 2FA at sign-in.");

    return 0;
};

Artisan::command('user:create-superadmin', $createSuperadmin)
    ->purpose('Interactively create a Superadmin (IT) without exposing its password in shell history');

// The command's name before the roles were renamed (it-admin -> superadmin).
Artisan::command('user:create-first-it-admin', $createSuperadmin)
    ->purpose('Old name of user:create-superadmin');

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

// Submits every quiz attempt whose time has run out (candidates who closed
// the page or lost power). Scheduled every minute; needs the scheduler
// (`php artisan schedule:run` every minute from cron, or `schedule:work`).
Artisan::command('quiz:submit-expired', function (QuizMarker $marker) {
    $count = $marker->submitAllExpired();
    if ($count > 0) {
        $this->info("Submitted {$count} attempt(s) whose time ran out.");
    }

    return 0;
})->purpose('Submit and mark quiz attempts whose time has run out');

Schedule::command('quiz:submit-expired')->everyMinute()->withoutOverlapping();

// Applies the retention periods in config/privacy.php: old audit logs and
// failed jobs are deleted, and candidates/deleted staff are anonymised. Run
// daily so personal data does not stay in the database indefinitely.
Artisan::command('privacy:prune', function (PersonalDataPruner $pruner) {
    $result = $pruner->prune();

    $this->info('Personal-data retention run complete.');
    foreach ($result as $category => $count) {
        $this->line("  {$category}: {$count}");
    }

    return 0;
})->purpose('Delete or anonymise personal data older than the configured retention periods');

Schedule::command('privacy:prune')->dailyAt('02:30')->withoutOverlapping();

// Creates one active test user per assignable role, for local and test
// setups. Candidate is excluded on purpose: quiz candidates are not user
// accounts, and the app does not allow accounts to be created as or changed
// into Candidate.
Artisan::command('user:create-test-users', function () {
    $created = [];

    foreach (UserRole::assignableInConsole() as $roleValue) {
        $role = UserRole::from($roleValue);
        $email = "test-{$roleValue}@ecg-exam.local";

        $existing = User::where('email', $email)->first();
        if ($existing) {
            $created[$roleValue] = $existing;

            $this->line("Skipped {$role->label()}: {$email} already exists.");

            continue;
        }

        $directorateId = null;

        if ($role->needsDirectorate()) {
            // One shared directorate per role keeps the test users easy to
            // reason about (each directorate-bound role has exactly one
            // directorate). Reuse the same directorate name across roles so
            // they are easy to spot in the organisation tree.
            $directorateId = Directorate::firstOrCreate(
                ['name' => "Test {$role->label()}"],
            )->id;
        }

        $user = User::create([
            'name' => "Test {$role->label()}",
            'email' => $email,
            'staff_id' => 'TST-' . strtoupper(Str::random(6)),
            'password' => 'password',
            'role' => $role,
            'directorate_id' => $directorateId,
            'status' => 'active',
            'must_change_password' => false,
        ]);

        AuditLogService::log(null, 'user.created', $user, null, [
            'role' => $role->value,
            'via' => 'artisan',
        ]);

        $directorateName = $directorateId
            ? '/ ' . Directorate::find($directorateId)->name
            : '';

        $created[$roleValue] = $user;
        $this->info("Created {$role->label()}: {$user->email}{$directorateName} (password: password).");
    }

    $this->newLine();
    $this->info('Created or found ' . count($created) . ' test user(s).');

    return 0;
})->purpose('Create one test user for every assignable role');
