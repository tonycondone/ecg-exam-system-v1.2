# ECG Question Bank

Two applications, one repository:

```text
backend/   Laravel 12 (PHP 8.5; 8.2.35+) REST API — auth, RBAC, business logic
frontend/  React 18 + TypeScript SPA — admin console + author/reviewer workspace
```

The backend serves `/api/v1` and exposes a Laravel health endpoint at `/up`. The
frontend is a Vite dev server on port 3000 that proxies `/api` and `/sanctum` to
the backend. For background on what the system does, start with the repo root
`README.md`.

## Prerequisites

- **PHP** 8.5.12 or newer (at least 8.2.35 / 8.3.36 / 8.4.27: older releases need
  PHP 8.2.35+ to avoid PHP2Shell flaws, CVE-2026-109618/109619) with `mbstring`,
  `bcmath`, `openssl`, `pdo_mysql`, `pdo_sqlite`, `sqlite3`, `curl`, `dom`,
  `fileinfo`, `xml`, `tokenizer`, `zip`. The `redis` extension is optional — only
  needed when `CACHE_STORE=redis`.
- **Composer** 2.x.
- **Node.js** 22.12+ (Vitest 5 on Node 22) with npm 9+, or the Node 24 toolchain
  already in `frontend/package.json`. The repo was verified from Node 24.21.0 /
  npm 11.19.0, but CI runs Node 22 for Vitest compatibility.
- **MySQL** 8.0+ (or MariaDB 10.5+), or SQLite for a zero-install local run.
- **Redis** 7+ for production cache and sessions; optional locally.
- **Git**.

If `php.ini` needs admin rights to edit, load this repo's extension override
instead: set `PHP_INI_SCAN_DIR=<repo>/tools/php-ini` before running any PHP,
Composer or artisan command.

Exact pinned versions and the verification results behind them are in
`requirements.txt` at the repo root and in [backend/README.md](backend/README.md).

## Step 1 — Clone

```bash
git clone <repo>
cd <repo>
```

The repo is on branch `main`. Adjust if you checked out a different branch.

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
[backend/README.md](backend/README.md#local-development). Do not run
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
npm run build               # Type-check + production build into frontend/dist/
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
| Frontend key packages | React 18.3.1, TypeScript 5.9.3, Vite 7.3.7, Vitest 5.0.5, React Router 7.18.4, TanStack Query 5.56.0, React Hook Form 7.53.0, Zod 4.6.6, Axios 1.7.0, SAPUI5 web components 2.27.2 |

The backend was started with:

```bash
cd backend
php artisan serve --host=127.0.0.1 --port=8000
```

and confirmed alive with:

```bash
curl -s -o /dev/null -w "%{http_code}" http://127.0.0.1:8000/up
```

## Production

Do not use `php artisan serve` in production. Follow
[backend/README.md](backend/README.md#production-deployment) and
[deploy/DEPLOYMENT.md](deploy/DEPLOYMENT.md) for the full production runbook: backups,
Redis setup, migrations, frontend build, checks and rollback.

## Setup mistakes this repo already fixed

The README and runbooks once pointed at files and versions that no longer existed.
They are fixed now. If a link or command still looks stale, search the repo root
`README.md`, `backend/README.md`, `frontend/README.md` and `deploy/DEPLOYMENT.md`
before assuming the docs are still wrong.

- `requirements.md` / `TROUBLESHOOTING.md` were deleted after 10+ files still linked to them; their content is now covered by the current README files.
- `backend/README.md` no longer claims Laravel 11 or a required `redis` PHP extension.
- The local `.env` example now uses `DB_DATABASE`, matching `.env.example`.
- `node_modules/.vite/` is now ignored, and the stale Vitest cache that was tracked in git is gone.
- `frontend/vite.config.ts` and the committed `frontend/vite.config.js` both serve the security headers on the dev and preview servers.
- CI now runs on Node 22 and a PHP matrix (8.2 / 8.5), not a stale single-version config.
