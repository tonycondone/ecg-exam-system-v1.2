# backend/README.md

ECG Question Bank — Backend Installation and Setup

## Local Development

For a zero-install local run, `.env` must be local-shaped. The template is
production-shaped (MySQL placeholders, `CACHE_STORE=redis`, production-only
CORS/Sanctum domains), so the minimum local changes are:

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_CONNECTION=sqlite
DB_DATABASE=database/database.sqlite

CACHE_STORE=file
QUEUE_CONNECTION=sync
SESSION_DRIVER=file
SESSION_SECURE_COOKIE=false

SANCTUM_STATEFUL_DOMAINS=localhost,localhost:3000,127.0.0.1,127.0.0.1:8000,::1
CORS_ALLOWED_ORIGINS=http://localhost:3000

PASSWORD_BREACH_CHECK=false
```

Each field is required in local shape; see `.env.example` for the full key set and the production-shaped defaults.

## Production-shaped `.env`

The template `.env.example` is production-shaped with MySQL placeholders and
`CACHE_STORE=redis`. For production deployment, you should:

1. Set up a MySQL 8.0+ or MariaDB 10.5+ database
2. Install and configure Redis 7+ for cache and sessions
3. Update `SANCTUM_STATEFUL_DOMAINS` to include your production domains
4. Update `CORS_ALLOWED_ORIGINS` to your production frontend domain
5. Leave `PASSWORD_BREACH_CHECK=true` so new passwords are checked against
   Have I Been Pwned; set it to `false` only for offline local runs

## Personal-data retention

`php artisan privacy:prune` applies the periods in `config/privacy.php`: old
audit logs and failed jobs are deleted, and candidates and deleted staff are
anonymised without losing the results that reference them. The production
defaults are 730 days for candidates, 365 for audit logs, 90 for deleted staff
and 30 for failed jobs; `0` disables a category. The command is scheduled daily
at 02:30, but it only runs while the Laravel scheduler is running (cron calling
`php artisan schedule:run` every minute, or a `schedule:work` service). See
[../PRIVACY.md](../PRIVACY.md) for the user-facing retention table.

## Local seeder

The local seeder creates a Superadmin (IT) with the development-only credentials
`it-admin@ecg-exam.local` / `password`. The account is marked to require a
password change at sign-in and to enrol an authenticator app.

To bootstrap the first Superadmin (IT) in a deployed environment instead of seeding,
run `php artisan user:create-superadmin` in an authenticated deployment
console. It prompts for name, email and a confirmed temporary password without
putting the password in shell history, and asks before creating another Superadmin (IT)
when one already exists.

To populate one test user per assignable role, run `php artisan user:create-test-users`.
It creates active test accounts for Superadmin (IT), Exam Moderator, Examiner and
Invigilator with the password `password`, creating a directorate for the roles that
need one. Candidate is excluded on purpose: quiz candidates are not user accounts,
and the app does not allow accounts to be created as or changed into Candidate. If a
test user for a role already exists, it is skipped rather than duplicated.

## Migration notes

The backfills are driver-aware, branching on `getDriverName()`. If you add a new
migration that uses MySQL functions, branch on the driver name.

### Enabling PHP extensions

Enable both `ext-fileinfo` and `ext-zip` in `php.ini`, or avoid editing `php.ini`
altogether by setting `PHP_INI_SCAN_DIR=<repo>/tools/php-ini` before any
PHP/Composer/artisan command.

### TLS issues

If `composer` runs with TLS disabled + `curl error 60`, re-enable TLS/`secure-http`
globally and trust the corporate CA.

### Composer not on PATH

Add the `bin` directory of Composer to `PATH`.

## Production deployment

Do not use `php artisan serve` in production. For the full production runbook —
backups, Redis setup, migrations, frontend build, checks and rollback — see
[deploy/DEPLOYMENT.md](../deploy/DEPLOYMENT.md) and the repo root
[README.md](../README.md).

A production `.env` that matches the `deploy/` draft lives in
`deploy/env/ecg-exam.env.example`.

## Troubleshooting

### Fresh clone 500s everywhere — "Please provide a valid cache path"

The storage skeleton (`storage/framework/{sessions,views,testing}` and
`storage/app`) was untracked. The `.gitignore` placeholders for those directories
are now tracked, so a fresh clone gets them. If you still see this, make sure
`storage` and `bootstrap/cache` are writable by the account running the app.

### `php artisan test` exits 2 with "tests/Unit not found"

`phpunit.xml` previously declared a `tests/Unit` suite that no longer exists.
That stale suite was removed. If you still see this, check your local
`phpunit.xml` has only the `Feature` suite.

### All 156 tests report "warnings" with exit 0

This happens with a missing `backend/.env`. The warnings mask real failures —
the suite is not actually green. Create `.env` the way CI does
(`cp .env.example .env; php artisan key:generate`) and rerun.

### Session tests fail (5 failures in `SessionRevocationTest` and CI)

A production-shaped `.env.example` dropped localhost from Sanctum's stateful list.
The localhost dev hosts are now pinned in `phpunit.xml`, so session tests no
longer depend on the `.env` on disk. If they fail, make sure `phpunit.xml` still
contains:

```xml
<env name="SANCTUM_STATEFUL_DOMAINS" value="localhost,localhost:3000,127.0.0.1,127.0.0.1:8000,::1"/>
```

### `composer install` dies on `ext-fileinfo` (and `ext-zip`)

Enable both in `php.ini`, or avoid editing `php.ini` altogether by setting
`PHP_INI_SCAN_DIR=<repo>/tools/php-ini` before any PHP/Composer/artisan command.

### `composer` or `mysql` not on `PATH`

Add their `bin` directories to `PATH`.

### Pint fails on `QuestionPolicy`

An unused import was removed. Run `./vendor/bin/pint` to auto-fix; the codebase
is now clean on 145 files.

### Two tests failed: `Class "App\Policies\AuditLogService" not found`

A missing `use` statement in `QuestionPolicy` was added.

### Every backend request returns 500: "No application encryption key has been
specified"

Run `php artisan key:generate`.

### `.env` was the raw template (placeholder DB, production mode, Redis without
phpredis)

Use the local `.env` values (SQLite + `CACHE_STORE=file`).

### Stray `backend/.env.local` silently overrode `.env` when `APP_ENV=local`

Laravel loads `.env.{APP_ENV}`. Rename any stray `.env.local` away.

### npm 11 blocks the `esbuild` postinstall script

This is a warning only. If a build ever fails, run
`npm install-scripts approve esbuild`.

### README claimed Laravel 11 and a required `redis` PHP extension

Corrected. The `redis` PHP extension is optional — only needed when
`CACHE_STORE=redis`.

### Migration used MySQL-only `NOW()`/`CONCAT()` and failed on SQLite tests

The backfills are driver-aware, branching on `getDriverName()`. If you add a new
migration that uses MySQL functions, branch on the driver name.

### Backend 422 field error `setError`'d but rendered nowhere

Every `setError` target gets a visible `<FormField error=…>` sink, with a test.

### `requirements.md` or `TROUBLESHOOTING.md` referenced but missing

Those files were deleted in an earlier commit while 10+ files still linked to
them. Their content is now covered by the repo root `README.md`, `backend/README.md`,
the frontend docs and [deploy/DEPLOYMENT.md](../deploy/DEPLOYMENT.md). Search the
repo root `README.md` "Setup mistakes" section for the full list.

### No frontend dev server on port 3000

Start it: `cd frontend && npm run dev`. Port 3000 is `strictPort`, so if it
fails with "port already in use", something else is on 3000 — stop that process
or choose a different approach.

### Backend will not start on port 8000

Something is already on 8000, or the previous `artisan serve` did not shut down
cleanly. On the machine this file was written from, the official PHP built-in
server (`artisan serve`) occasionally hung the incoming connection on Windows
rather than refusing it — the symptom was a curl that connected but timed out
with 0 bytes received. In that case, kill the stale process (look for `artisan
serve` on port 8000) and restart. The health endpoint is the reliable check:

```bash
curl -s -m 5 -o /dev/null -w "%{http_code}" http://127.0.0.1:8000/up
```

Use a timeout (`-m 5`) so a hung server does not hang your shell.
