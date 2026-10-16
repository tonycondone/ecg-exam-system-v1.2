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

Full table of local values and why each matters:
[`requirements.md` §4](../requirements.md#4-runtime-configuration-requirements-local-development).
Running with a missing `.env` breaks the test suite in a misleading way —
see `TROUBLESHOOTING.md` #17.

The local seeder creates demo directorates and an IT-admin account using the
development-only credentials `it-admin@ecg-exam.local` / `password`. The
account is marked to require a password change at sign-in. **The seeder skips
all demo data outside `local` and `testing`. Never use these credentials
outside a local development environment.**

To bootstrap the first IT-admin in a deployed environment, run
`php artisan user:create-first-it-admin` in an authenticated deployment
console. It prompts for the name, email, and a confirmed temporary password
without putting the password in shell history. The account must change its
password and enroll in 2FA at sign-in. The command refuses to create another
IT-admin when one already exists.

The feature suite uses in-memory SQLite as configured in `phpunit.xml`
(156 tests / 683 assertions as of 2026-10-16). `phpunit.xml` also pins
`SANCTUM_STATEFUL_DOMAINS` to the localhost dev hosts so session tests do not
depend on the `.env` that happens to be on disk (see `TROUBLESHOOTING.md` #18):

```bash
php artisan test
vendor/bin/pint --test
composer audit
```

## Authentication and access

- First-party SPA authentication uses Sanctum stateful sessions, CSRF
  protection, and encrypted session cookies. Password sign-in is followed by
  mandatory TOTP two-factor authentication by default.
- Non-stateful API clients can receive Sanctum bearer tokens. Tokens expire
  after eight hours by default; configure `SANCTUM_TOKEN_EXPIRATION` to change
  the lifetime.
- IT admins manage accounts and organisation data; admins author their own
  questions; superadmins review questions within their directorate.
- Login attempts are rate-limited and repeated failures lock the account
  until an IT admin unlocks it.

## Production deployment

1. Provision a supported PHP runtime, Composer, MySQL, Redis, and a TLS-enabled
   reverse proxy. Point the web server document root at `backend/public`;
   never expose the repository root or `.env`.
2. Configure a production-only `.env` outside source control:
   - `APP_ENV=production`, `APP_DEBUG=false`, the public HTTPS `APP_URL`, and
     one stable, secret `APP_KEY`.
   - A dedicated least-privilege MySQL account, Redis credentials, and
     production mail settings. Do not use placeholder credentials or the
     database root account.
   - `CORS_ALLOWED_ORIGINS` and `SANCTUM_STATEFUL_DOMAINS` containing only
     the real frontend origins/hosts. Set `SESSION_DOMAIN` only when the SPA
     and API need a shared cookie domain.
   - `TRUSTED_PROXIES` to the actual reverse-proxy/load-balancer IPs or CIDRs.
     Leave it empty when the application is not behind a proxy. Do not trust
     arbitrary client-supplied forwarded headers.
   - `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, and
     `BCRYPT_ROUNDS` appropriate for the production hardware.
3. Deploy dependencies without development packages, migrate without seeding,
   and cache configuration:

   ```powershell
   composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
   php artisan migrate --force
   php artisan optimize
   ```

   Do **not** run `php artisan migrate --seed` outside local/test environments.
   The seeder intentionally does not create bootstrap users or sample
   organisation data there. After migrations, provision the first IT-admin
   using the interactive command described above.
4. Keep `storage` and `bootstrap/cache` writable by the application user only.
   Serve the app exclusively over HTTPS, and configure the edge proxy to add
   HSTS only after all covered hosts support HTTPS.
5. Verify `/up`, login, TOTP setup/verification, cookie security attributes,
   API/CORS behavior, queue/cache/database connectivity, and configured
   response security headers in the deployed environment. Do not treat a
   successful local build as a substitute for deployment verification.

## Important configuration

See `.env.example` for the full environment variable list. In particular,
`PASSWORD_BREACH_CHECK` is enabled by default and checks proposed passwords
against the Have I Been Pwned range API using its k-anonymity protocol; set it
to `false` only when the production environment cannot make that request.
Queue connection defaults to the database and cache defaults to Redis. Ensure
the selected services and corresponding tables are provisioned before
deployment.

Security headers are applied to API responses by
`App\Http\Middleware\SecurityHeaders`. The frontend is a separate application
and must be deployed with its own TLS, security headers, and exact API origin
configuration.
