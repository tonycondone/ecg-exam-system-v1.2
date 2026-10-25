# ECG Training Centre Question Bank API

Laravel 12 API for account administration, organisation taxonomy, question
authoring and approval, and question-set generation. It requires PHP 8.2 or
newer. The API is versioned under `/api/v1`; the Laravel health endpoint is
`/up`.

## Local development

Install Composer dependencies, copy `.env.example` to `.env`, adjust it for
local development, then generate a local application key:

```bash
composer install
cp .env.example .env
# The template is production-shaped (MySQL placeholders, CACHE_STORE=redis,
# APP_ENV=production, SESSION_SECURE_COOKIE=true, production-only CORS/Sanctum
# domains). For a zero-install local run, change at least:
#   APP_ENV=local, APP_DEBUG=true, APP_URL=http://localhost:8000
#   DB_CONNECTION=sqlite, DB_DATABASE=database/database.sqlite
#   CACHE_STORE=file, QUEUE_CONNECTION=sync, SESSION_DRIVER=file
#   SESSION_SECURE_COOKIE=false
#   SANCTUM_STATEFUL_DOMAINS=localhost,localhost:3000,127.0.0.1,127.0.0.1:8000,::1
#   CORS_ALLOWED_ORIGINS=http://localhost:3000
#   PASSWORD_BREACH_CHECK=false
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

The full local `.env` table and why each value matters is in
[../docs/DEPLOYMENT.md](../docs/DEPLOYMENT.md#3-update-backend-env). Running with
a missing `.env` breaks the test suite in a misleading way — see the mistakes table
below, entry 17.

The local seeder creates demo directorates and a Superadmin (IT) account using the
development-only credentials `it-admin@ecg-exam.local` / `password`. The account
is marked to require a password change at sign-in and to enrol an authenticator
app. **The seeder skips all demo data outside `local` and `testing`. Never use
these credentials outside a local development environment.**

To bootstrap the first Superadmin (IT) in a deployed environment, run
`php artisan user:create-superadmin` in an authenticated deployment console.
It prompts for the name, email and a confirmed temporary password without putting
the password in shell history. The account must change its password and enrol in
2FA at sign-in. If a Superadmin (IT) already exists, the command asks before
creating another; it is the only way to add one (the user console creates
examiners and exam moderators only).

The feature suite uses in-memory SQLite as configured in `phpunit.xml` (156 tests
/ 683 assertions as of the 2026-10-16 audit). `phpunit.xml` also pins
`SANCTUM_STATEFUL_DOMAINS` to the localhost dev hosts so session tests do not
depend on the `.env` that happens to be on disk:

```bash
php artisan test
vendor/bin/pint --test
composer audit
```

## Authentication and access

- First-party SPA authentication uses Sanctum stateful sessions, CSRF
  protection and encrypted session cookies. Password sign-in is followed by
  mandatory TOTP two-factor authentication by default.
- Non-stateful API clients can receive Sanctum bearer tokens. Tokens expire after
  eight hours by default; configure `SANCTUM_TOKEN_EXPIRATION` to change the
  lifetime.
- **Superadmin (IT)** manages accounts and organisation data; it is the
  top of the role hierarchy and never sees question content.
- **Examiner** authors questions for their one directorate and submits
  them for review.
- **Exam Moderator** reviews and writes questions for their one directorate,
  and draws random question sets from the approved bank.
- Login attempts are rate-limited and repeated failures lock the account until a
  **Superadmin (IT)** unlocks it.
- Temporary passwords force a change before anything else is reachable.
  Password and authenticator resets bump `users.session_version`, which signs
  every other session out on its next request.

## Running checks

```bash
cd backend

# Laravel Pint — PSR-12 + Laravel conventions
./vendor/bin/pint           # Auto-fix code style
./vendor/bin/pint --test    # Report issues without fixing (CI mode)

# PHPUnit feature suite (SQLite in-memory DB by default, see phpunit.xml)
php artisan test
# or
./vendor/bin/phpunit --coverage-html coverage/

# Dependency audit
composer audit
```

## Production deployment

1. Provision a supported PHP runtime, Composer, MySQL, Redis and a TLS-enabled
   reverse proxy. Point the web server document root at `backend/public`; never
   expose the repository root or `.env`.
2. Configure a production-only `.env` outside source control:
   - `APP_ENV=production`, `APP_DEBUG=false`, the public HTTPS `APP_URL` and one
     stable, secret `APP_KEY`.
   - A dedicated least-privilege MySQL account, Redis credentials and production
     mail settings. Do not use placeholder credentials or the database root
     account.
   - `CORS_ALLOWED_ORIGINS` and `SANCTUM_STATEFUL_DOMAINS` containing only the
     real frontend origins and hosts. Set `SESSION_DOMAIN` only when the SPA and
     API need a shared cookie domain.
   - `TRUSTED_PROXIES` to the actual reverse-proxy/load-balancer IPs or CIDRs.
     Leave it empty when the application is not behind a proxy. Do not trust
     arbitrary client-supplied forwarded headers.
   - `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true` and `BCRYPT_ROUNDS`
     appropriate for the production hardware.
3. Deploy dependencies without development packages, migrate without seeding and
   cache configuration:

   ```bash
   composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
   php artisan migrate --force
   php artisan optimize
   ```

   Do **not** run `php artisan migrate --seed` outside local/test environments.
   The seeder intentionally does not create bootstrap users or sample organisation
   data there. After migrations, provision the first Superadmin (IT) using the interactive
   command described above.
4. Keep `storage` and `bootstrap/cache` writable by the application user only.
   Serve the app exclusively over HTTPS, and configure the edge proxy to add HSTS
   only after all covered hosts support HTTPS.
5. Verify `/up`, login, TOTP setup/verification, cookie security attributes,
   API/CORS behaviour, queue/cache/database connectivity and configured response
   security headers in the deployed environment. Do not treat a successful local
   build as a substitute for deployment verification.

## Important configuration

See `.env.example` for the full environment variable list. In particular,
`PASSWORD_BREACH_CHECK` is enabled by default and checks proposed passwords
against the Have I Been Pwned range API using its k-anonymity protocol. Set it to
`false` only when the production environment cannot make that request.

Queue connection defaults to the database and cache defaults to Redis. Ensure the
selected services and corresponding tables are provisioned before deployment.

Security headers are applied to API responses by
`App\Http\Middleware\SecurityHeaders`. The frontend is a separate application and
must be deployed with its own TLS, security headers and exact API origin
configuration.

## Audit log and question versioning

Every CRUD operation, lifecycle transition, auth event and question-set generation
is written to `audit_logs` (actor, action, entity, before/after, IP, user agent)
via `AuditLogService`. Questions are versioned through `question_versions`: every
edit creates a new version row, and `questions.current_version_id` always points
to the active one. Approving or rejecting a pending version writes an `approvals`
row and stamps `approved_at`/`rejected_at`; editing an approved or rejected
question resets it to `draft`.

## Known mistakes and fixes

Everything below was actually hit during this project. They are also summarised in
the repo root `README.md`.

| # | Mistake | Fix |
| --- | --- | --- |
| 1 | `composer install` died on `ext-fileinfo` (`ext-zip` disabled too) | Enable both in `php.ini`, or set `PHP_INI_SCAN_DIR=<repo>/tools/php-ini` |
| 2 | Composer ran with TLS disabled + `curl error 60` (self-signed cert on the network) | Re-enable TLS/`secure-http` globally and trust the corporate CA |
| 3 | `composer` and `mysql` not on `PATH` | Add their `bin` directories to `PATH` |
| 4 | Pint failed on `QuestionPolicy` (unused import) | `./vendor/bin/pint` → PASS |
| 5 | **2 tests failed:** `Class "App\Policies\AuditLogService" not found` | Missing `use` statement in `QuestionPolicy` |
| 6 | Every backend request 500: *No application encryption key has been specified* | `php artisan key:generate` |
| 7 | `.env` was the raw template (placeholder DB, production mode, Redis without phpredis) | Local `.env` values (SQLite + `CACHE_STORE=file`) |
| 8 | Stray `backend/.env.local` silently overrode `.env` when `APP_ENV=local` | Rename it away — Laravel loads `.env.{APP_ENV}` |
| 9 | npm 11 blocked the `esbuild` postinstall script | Warning only — `npm install-scripts approve esbuild` if a build ever fails |
| 10 | README claimed Laravel 11 and a required `redis` PHP extension | Corrected |
| 11 | Folder was not a Git repository | Fixed — repo is on branch `v.2` |
| 12 | UI5 controls unstyled / locale data fetched from CDN | `ThemeProvider` + `Assets.js` + `styles.css` wired in `main.tsx` |
| 13 | Migration used MySQL-only `NOW()`/`CONCAT()` → failed on SQLite tests | Driver-aware backfills branching on `getDriverName()` |
| 14 | Backend 422 field error `setError`'d but rendered nowhere | Every `setError` target gets a visible `<FormField error=…>` sink + test |
| 15 | **Fresh clone 500s everywhere:** *Please provide a valid cache path* | Storage skeleton was untracked — gitignore placeholders committed with `git add -f` |
| 16 | `php artisan test` exit 2: `tests/Unit` not found | Stale Unit suite removed from `phpunit.xml` |
| 17 | All 156 tests reported as "warnings" (exit 0!) with a missing `.env` | Create `.env` like CI does; the warnings were masking real failures |
| 18 | `.env.example`'s `SANCTUM_STATEFUL_DOMAINS` broke 5 session tests (and CI) | Pinned localhost domains in `phpunit.xml` |
| 19 | Pint failed on 145 files (CRLF line endings + docblock rules) | `./vendor/bin/pint` → PASS (145 files) |

## Live state verified from this machine

- Backend served by `php artisan serve` on `http://127.0.0.1:8000`; `GET /up`
  returned `200` in roughly 30–60 ms per request after warm-up.
- `.env` present and local-shaped (SQLite, `CACHE_STORE=file`).
- `backend/database/database.sqlite` exists and is seeded.
- Composer vendor installed (`backend/vendor/autoload.php` present).
- PHP 8.5.11, Composer 2.10.3, Laravel framework v12.69.3.
- 21 test files under `tests/Feature`; `phpunit.xml` defines a single `Feature`
  suite against in-memory SQLite.

## Deployment detail

See [../docs/DEPLOYMENT.md](../docs/DEPLOYMENT.md) for the full production
runbook: backups, Redis setup (sessions and cache), migrations, frontend build,
checks and rollback, step by step.
