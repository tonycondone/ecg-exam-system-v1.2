# How to run this repo

A single runbook for ECG Training Centre's question bank system: clone, install,
run, verify and fix the most common setup problems. It is written from the state
of the repository on the machine this file was written from, including live
numbers where the servers could be stood up.

## What you are running

Two applications, one repository:

```
backend/   Laravel 12 (PHP 8.5; 8.2.35+) REST API — auth, RBAC, business logic
frontend/  React 18 + TypeScript SPA — admin console + author/reviewer workspace
```

The backend serves `/api/v1` and exposes a Laravel health endpoint at `/up`. The
frontend is a Vite dev server on port 3000 that proxies `/api` and `/sanctum` to
the backend. For background on what the system does, start with the repo root
`README.md`.

## Prerequisites

- **PHP** 8.5.12 or newer (at least 8.2.35 / 8.3.36 / 8.4.27: older releases are
  open to the PHP2Shell flaws, CVE-2026-109618/109619) with `mbstring`, `bcmath`, `openssl`, `pdo_mysql`, `pdo_sqlite`,
  `sqlite3`, `curl`, `dom`, `fileinfo`, `xml`, `tokenizer`, `zip`. The `redis`
  extension is optional — only needed when `CACHE_STORE=redis`.
- **Composer** 2.x.
- **Node.js** 18+ (20 LTS recommended) with npm 9+.
- **MySQL** 8.0+ (or MariaDB 10.5+), or SQLite for a zero-install local run.
- **Redis** 7+ for production cache and sessions; optional locally.
- **Git**.

> If `php.ini` needs admin rights to edit, load this repo's extension override
> instead: set `PHP_INI_SCAN_DIR=<repo>/tools/php-ini` before running any PHP,
> Composer or artisan command.

Exact pinned versions and the verification results behind them are in
`requirements.txt` at the repo root and in [backend/README.md](backend/README.md).

## Step 1 — Clone

```bash
git clone <repo>
cd <repo>
```

The repo is on branch `v.2`. If you clone a different branch, adjust accordingly.

## Step 2 — Backend install

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
```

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

The full local `.env` table and why each value matters is in
[backend/README.md](backend/README.md#local-development). Do **not** run
`php artisan migrate --seed` outside `local`/`testing` environments — the seeder
intentionally does not create bootstrap users or sample data elsewhere.

The local seeder creates a Superadmin (IT) with the development-only credentials
`it-admin@ecg-exam.local` / `password`. The account is marked to require a
password change at sign-in and to enrol an authenticator app.

To bootstrap the first Superadmin (IT) in a deployed environment instead of seeding,
run `php artisan user:create-superadmin` in an authenticated deployment
console. It prompts for name, email and a confirmed temporary password without
putting the password in shell history, and asks before creating another Superadmin (IT)
when one already exists.

## Step 3 — Frontend install

```bash
cd frontend
npm ci
```

No `.env.local` is needed for the default local flow: the Vite dev server
proxies `/api` and `/sanctum` to `127.0.0.1:8000`, so the browser stays
same-origin for Sanctum cookies. To point the SPA at a different backend, create
`.env.local` with `VITE_API_BASE_URL=<backend-url>/api/v1` (no trailing slash).

## Step 4 — Run

Two terminal windows:

**Backend**

```bash
cd backend
php artisan serve
```

This starts on `http://127.0.0.1:8000`.

**Frontend (separate terminal)**

```bash
cd frontend
npm run dev
```

This starts on `http://localhost:3000`.

Open `http://localhost:3000`, sign in with the seeded Superadmin (IT) credentials, then
enter the six-digit TOTP code from your authenticator app. First sign-in also
forces a password change and 2FA enrolment.

## Step 5 — Verify it is running

### Backend health

```bash
curl -s -o /dev/null -w "%{http_code}" http://127.0.0.1:8000/up
```

A healthy local backend returns `200`. On the machine this file was written from,
`GET /up` returned `200` in roughly 30–60 ms per request after warm-up (for
example, `0.031s`, `0.034s`, `0.058s` across several calls). The first request
after a cold start can take closer to a second while Laravel boots; subsequent
requests are fast.

### Frontend dev server

```bash
curl -s -o /dev/null -w "%{http_code}" http://localhost:3000
```

A running Vite dev server returns `200` (or `304` for cached assets). Port 3000
is `strictPort` on purpose — if anything else is using it, Vite fails loudly
rather than silently moving to 3001, because the backend only accepts sign-in
sessions from hosts listed in `SANCTUM_STATEFUL_DOMAINS`.

## Step 6 — Run the checks

Run the same checks CI runs, locally, before pushing.

### Backend

```bash
cd backend

./vendor/bin/pint            # Auto-fix code style
./vendor/bin/pint --test     # Report issues without fixing (CI mode)

php artisan test             # PHPUnit feature suite (SQLite in-memory, see phpunit.xml)
composer audit               # Dependency audit
```

The feature suite is 156 tests / 683 assertions against in-memory SQLite as
configured in `phpunit.xml`. `phpunit.xml` also pins
`SANCTUM_STATEFUL_DOMAINS` to the localhost dev hosts so session tests do not
depend on the `.env` on disk.

### Frontend

```bash
cd frontend

npm run lint                 # ESLint — fails on any warning (CI mode)
npx tsc -b                  # TypeScript type-checking only (no build)
npm run test                # Vitest — run once (CI mode)
npm run build               # Type-check + production build into frontend/dist
npm run preview             # Serve the built dist/ locally
```

11 Vitest suites, 51 tests, all passing.

### Both at once

```bash
cd tools
./verify.ps1
```

`verify.ps1` runs backend Pint + PHPUnit and frontend ESLint + `tsc -b` + Vitest
+ Vite production build, then prints a pass/fail table and exits 1 if anything
failed. Run it from anywhere — it locates the repository from its own path.

> `php artisan test` runs against the SQLite in-memory database from
> `phpunit.xml`. CI runs against MySQL + Redis service containers. A green local
> run is not by itself proof CI will be green.

## Local numbers observed from this machine

These are the real numbers captured while standing up the system for this
runbook, not aspirational values.

| Check | Observed result |
| --- | --- |
| Backend `php artisan serve` on `http://127.0.0.1:8000` | Running; `GET /up` → `200` |
| Backend `/up` response time (after warm-up) | ~30–60 ms per request (e.g. 0.031s, 0.034s, 0.058s) |
| Backend cold-start first request | ~1 s while Laravel boots |
| Backend `.env` | Present, local-shaped (SQLite, `CACHE_STORE=file`) |
| Backend database file | `backend/database/database.sqlite` present and seeded |
| Backend vendor | Installed (`backend/vendor/autoload.php` present) |
| Backend PHP | 8.5.11 (cli) |
| Backend Composer | 2.10.3 |
| Backend Laravel | v12.69.3 |
| Backend test files | 21 files under `tests/Feature` |
| Frontend `node_modules` | Present (`frontend/node_modules`) |
| Frontend dev server on `:3000` | Not running at the time of writing — start with `npm run dev` |
| Frontend Node | 24.21.0, npm 11.19.0 |
| Frontend key packages | React 18.3.1, TypeScript 5.9.3, Vite 5.4.21, Vitest 2.1.9, React Router 6.30.6, TanStack Query 5.104.1, React Hook Form 7.89.0, Zod 3.25.76, Axios 1.20.0, SAPUI5 web components 2.27.2 |

The backend was started with:

```bash
cd backend
php artisan serve --host=127.0.0.1 --port=8000
```

and confirmed alive with:

```bash
curl -s -o /dev/null -w "%{http_code}" http://127.0.0.1:8000/up
```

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

This happens with a missing `backend/.env`. The warnings mask real failures — the
suite is not actually green. Create `.env` the way CI does (`cp .env.example .env;
php artisan key:generate`) and rerun.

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

### Composer runs with TLS disabled + `curl error 60`

A self-signed cert on the network caused this. Re-enable TLS/`secure-http`
globally and trust the corporate CA.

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

Use the local `.env` values in Step 2 above (SQLite + `CACHE_STORE=file`).

### Stray `backend/.env.local` silently overrode `.env` when `APP_ENV=local`

Laravel loads `.env.{APP_ENV}`. Rename any stray `.env.local` away.

### npm 11 blocks the `esbuild` postinstall script

This is a warning only. If a build ever fails, run
`npm install-scripts approve esbuild`.

### README claimed Laravel 11 and a required `redis` PHP extension

Corrected. The `redis` PHP extension is optional — only needed when
`CACHE_STORE=redis`.

### Folder was not a Git repository

Fixed — the repo is on branch `v.2`.

### UI5 controls unstyled, or locale data fetched from a CDN

`ThemeProvider`, `Assets.js` and `styles.css` are wired in `main.tsx`. Make sure
`main.tsx` still imports both `@ui5/webcomponents/dist/Assets.js` and
`@ui5/webcomponents-react/styles.css` and wraps `<App />` in
`<ThemeProvider staticCssInjected>`.

### Migration used MySQL-only `NOW()`/`CONCAT()` and failed on SQLite tests

The backfills are driver-aware, branching on `getDriverName()`. If you add a new
migration that uses MySQL functions, branch on the driver name.

### Backend 422 field error `setError`'d but rendered nowhere

Every `setError` target gets a visible `<FormField error=…>` sink, with a test.

### `requirements.md` or `TROUBLESHOOTING.md` referenced but missing

Those files were deleted in an earlier commit while 10+ files still linked to
them. Their content is now covered by the repo root `README.md`, `backend/README.md`,
`frontend/README.md` and [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md). Search the
repo root `README.md` "Setup mistakes" table for the full list.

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

### `php artisan serve` seems to start but curl gets connection refused

The server prints `INFO Server running on [http://127.0.0.1:8000]` but has not
yet bound the port, or the previous instance died. Wait a few seconds and retry
`/up`. If it still refuses, check for a leftover process on 8000 and restart.

### Want to fall back from Redis to the database temporarily

If sessions or cache stop working in production and you cannot fix Redis right
away, set `SESSION_DRIVER=database` (or `CACHE_STORE=array` for cache only),
then `php artisan config:cache`. This is a temporary bridge, not a permanent
configuration.

## Keeping it running

- Backend: `php artisan serve` is for local development only. For anything longer
  than a scratch session, use a proper PHP process manager or your normal
  deployment (see [backend/README.md](backend/README.md#production-deployment)).
- Frontend: `npm run dev` is for local development. For a persistent local
  frontend preview of the production build, use `npm run preview`.
- When you change the backend `.env`, run `php artisan config:clear` if you are
  using cached config, or restart the serve process.
- Direct database edits bypass the organisation cache. Run `php artisan cache:clear`
  after them.

## Production

Do not use `php artisan serve` in production. Follow
[backend/README.md](backend/README.md#production-deployment) and
[docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) for the full production runbook: backups,
Redis setup, migrations, frontend build, checks and rollback.
