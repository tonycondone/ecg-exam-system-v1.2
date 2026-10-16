# ECG Training Centre — Question Bank System

A platform for the ECG Training Centre to manage examination content:
question creation, review/approval, and generation of exam papers from a
trusted, approved question bank.

This repository is a monorepo with two independently deployable apps:

```
backend/   Laravel (PHP) REST API — auth, business logic, data, policies
frontend/  React + TypeScript SPA — admin console + author/reviewer workspace
```

> This release is a **question bank** — the exam-taking/candidate portal from
> the original spec was removed on purpose (migrations
> `2024_01_01_000027` / `000028`). Question sets are drawn from the bank and
> exported to Word; candidate exams/attempts no longer exist.
> See [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) for what that release changes.

## Stack

- **Frontend:** React 18 + TypeScript, Vite, React Router, TanStack Query,
  React Hook Form + Zod, Tailwind CSS, Axios (Sanctum SPA auth),
  **SAPUI5 / OpenUI5 Web Components** (`@ui5/webcomponents-react`) for
  Fiori-styled controls rendered inside the React app.
- **Backend:** Laravel 12 (PHP 8.2+), Sanctum, Eloquent, MySQL (SQLite for
  local dev and tests), Redis (cache/sessions in production).
- **CI/CD:** GitHub Actions workflows in `.github/workflows/` — backend tests
  + Pint, frontend lint/typecheck/test/build, and a combined full-CI pipeline.

## Quick start

### Prerequisites

Full, version-pinned dependency list: **[`requirements.md`](requirements.md)**
(prose + verification) and **[`requirements.txt`](requirements.txt)**
(plain `name==version` pins for tooling, Composer and npm packages).

- PHP 8.2+ with extensions: `mbstring`, `bcmath`, `openssl`, `pdo_mysql`,
  `curl`, `dom`, `fileinfo`, `xml`, `zip` — plus `pdo_sqlite`/`sqlite3` for
  the test suite. The `redis` extension is **optional** (only needed when
  `CACHE_STORE=redis`).
- Composer 2.x
- Node.js 18+ (20 LTS recommended) with npm 9+
- MySQL 8.0+ (or MariaDB 10.5+), **or** SQLite for a zero-install local run
- Redis 7+ (production cache + sessions; optional locally)

> If `php.ini` needs admin rights to edit, load this repo's extension
> override instead: set `PHP_INI_SCAN_DIR=<repo>/tools/php-ini` before running
> any PHP/Composer/artisan command (see [`TROUBLESHOOTING.md`](TROUBLESHOOTING.md)).

### Backend setup

```bash
cd backend
composer install
cp .env.example .env
# Edit .env for LOCAL development — the template is production-shaped:
#   APP_ENV=local, APP_DEBUG=true, APP_URL=http://localhost:8000
#   DB_CONNECTION=sqlite, DB_DATABASE=database/database.sqlite
#   CACHE_STORE=file, QUEUE_CONNECTION=sync, SESSION_DRIVER=file
#   SESSION_SECURE_COOKIE=false          # cookies over plain http://localhost
#   SANCTUM_STATEFUL_DOMAINS=localhost,localhost:3000,127.0.0.1,127.0.0.1:8000,::1
#   CORS_ALLOWED_ORIGINS=http://localhost:3000
#   PASSWORD_BREACH_CHECK=false          # offline-friendly
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve                        # http://127.0.0.1:8000
```

Default seeded credentials: `it-admin@ecg-exam.local` / `password`
(first sign-in must change the password and enrol an authenticator app;
demo data is seeded only in `local`/`testing` environments).

### Frontend setup (separate terminal)

```bash
cd frontend
npm ci
npm run dev                              # http://localhost:3000
```

The Vite dev server proxies `/api` and `/sanctum` to `127.0.0.1:8000`
(see `frontend/vite.config.ts`), so no `.env.local` is needed for the default
local flow. Port 3000 is `strictPort` on purpose — the backend only accepts
sign-in sessions from hosts listed in `SANCTUM_STATEFUL_DOMAINS`.

## Setup mistakes (quick reference)

Everything below was actually hit — full symptom/cause/fix write-ups with the
verification commands are in **[`TROUBLESHOOTING.md`](TROUBLESHOOTING.md)**.

| #  | Mistake                                                                                 | Fix                                                                                                 |
| -- | --------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------- |
| 1  | `composer install` died on `ext-fileinfo` (`ext-zip` disabled too)                | Enable both in `php.ini`, or set `PHP_INI_SCAN_DIR=<repo>/tools/php-ini` (no admin needed)      |
| 2  | Composer ran with TLS disabled +`curl error 60` (self-signed cert on the network)     | Re-enable TLS/`secure-http` globally and trust the corporate CA                                   |
| 3  | `composer` and `mysql` not on `PATH`                                              | Add their `bin` directories to `PATH`                                                           |
| 4  | Pint failed on `QuestionPolicy` (unused import)                                       | `./vendor/bin/pint` → PASS                                                                       |
| 5  | **2 tests failed:** `Class "App\Policies\AuditLogService" not found`            | Missing `use` statement in `QuestionPolicy`                                                     |
| 6  | Every backend request 500:*No application encryption key has been specified*          | `php artisan key:generate`                                                                        |
| 7  | `.env` was the raw template (placeholder DB, production mode, Redis without phpredis) | Local `.env` values (SQLite + `CACHE_STORE=file`) — see Quick start above                      |
| 8  | Stray `backend/.env.local` silently overrode `.env` when `APP_ENV=local`          | Rename it away — Laravel loads `.env.{APP_ENV}`                                                  |
| 9  | npm 11 blocked the `esbuild` postinstall script                                       | Warning only —`npm install-scripts approve esbuild` if a build ever fails                        |
| 10 | README claimed Laravel 11 and a required `redis` PHP extension                        | Corrected; see `requirements.md`                                                                  |
| 11 | Folder was not a Git repository                                                         | Fixed — repo now on branch `v.2`                                                                 |
| 12 | UI5 controls unstyled / locale data from CDN                                            | `ThemeProvider` + `Assets.js` + `styles.css` wired in `main.tsx`                            |
| 13 | Migration used MySQL-only `NOW()`/`CONCAT()` → failed on SQLite tests              | Driver-aware backfills branching on `getDriverName()`                                             |
| 14 | Backend 422 field error `setError`'d but rendered nowhere                             | Every `setError` target gets a visible `<FormField error=…>` sink + test                       |
| 15 | **Fresh clone 500s everywhere:** *Please provide a valid cache path*            | Storage skeleton (`storage/framework/{sessions,views}`…) was untracked — placeholders committed |
| 16 | `php artisan test` exit 2: `tests/Unit` not found                                   | Stale Unit suite removed from `phpunit.xml`                                                       |
| 17 | All 156 tests reported as "warnings" (exit 0!) with a missing `.env`                  | Create `.env` like CI does; the warnings were masking real failures                               |
| 18 | `.env.example`'s `SANCTUM_STATEFUL_DOMAINS` broke 5 session tests (and CI)          | Pinned localhost domains in `phpunit.xml`                                                         |
| 19 | Pint failed on 145 files (CRLF line endings + docblock rules)                           | `./vendor/bin/pint` → PASS (145 files)                                                           |

Verified end-to-end after this audit (2026-10-16): `composer install`, Pint,
**156 backend tests**, `composer audit`, ESLint + `tsc -b --force` +
**51 frontend tests** + production build, then a live run: CSRF cookie →
login → TOTP 2FA → `/me` → password-change gate → CORS preflight, and the
same flow driven through the real UI in a headless browser (login → 2FA →
IT-admin dashboard, zero unexpected console errors). Versions and commands:
[`requirements.md`](requirements.md).

### UI5 (SAPUI5) Web Components in the React app

The SPA mixes Tailwind with SAPUI5 controls. Three things are required for
UI5 to work, all already wired up:

1. `npm install @ui5/webcomponents-react @ui5/webcomponents @ui5/webcomponents-base @ui5/webcomponents-fiori @ui5/webcomponents-icons`
   (pinned at 2.27.2 — the React package pins its peers to `~2.27.0`).
2. `src/main.tsx` imports `@ui5/webcomponents/dist/Assets.js` (theme
   parameters, i18n, icons — without it UI5 falls back to fetching locale
   data from a CDN) and `@ui5/webcomponents-react/styles.css`, then wraps
   `<App />` in `<ThemeProvider staticCssInjected>` (**required** — without
   the provider the controls have no theme; it sets `data-sap-theme`).
3. Use the components as React components:
   `import { Dialog, Panel, ObjectStatus } from '@ui5/webcomponents-react'`.

Current integration points: `src/components/Modal.tsx` (backed by
`ui5-dialog`, same props as before so no call site changed) and
`src/components/AppLayout.tsx` (UI5 shell controls in the app chrome).
Covered by `src/components/__tests__/Modal.test.tsx` and
`AppLayout.test.tsx`.

Note: UI5 adds ~420 kB raw / ~90 kB gzip to the main bundle plus lazy
locale/theme chunks — expect `dist/assets/index-*.js` to be large.

## Running checks locally

### Backend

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

### Frontend

```bash
cd frontend

# ESLint (fails on any warning — same as CI)
npm run lint

# TypeScript type-checking only (no build)
npx tsc -b

# Vitest unit tests
npm run test            # Run once (CI mode)
npm run test:watch      # Watch mode
npm run test -- --coverage   # With coverage report

# Production build (type-checks + Vite bundling)
npm run build
npm run preview         # Serve the built dist/ locally
```

### One-shot local CI

```bash
./tools/verify.ps1              # PowerShell: Pint + backend tests + lint/tsc/test/build
./tools/verify.ps1 -BackendOnly # backend checks only
```

It mirrors the GitHub Actions jobs, prints one pass/fail table and exits 1
if anything failed. (Like the test suite, it runs the backend against
in-memory SQLite — CI additionally covers MySQL + Redis.)

### Sample Word documents

`test-files/*.docx` are **generated, not hand-made**, and therefore not
tracked (see `.gitignore`). Regenerate them with:

```bash
cd backend
php examples/make-test-questions.php   # 10-question import fixture + parser check
php examples/sample-set-export.php     # sample question-set export
php examples/index-demo.php            # standalone .docx reader demo (no Laravel boot)
```

They double as the manual upload fixture for **Questions → Import** in the
SPA.

## Continuous Integration (GitHub Actions)

Three workflows ship with this repo:

| Workflow file                      | Trigger                                 | What it runs                                                                                                                                 |
| ---------------------------------- | --------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------- |
| `.github/workflows/backend.yml`  | Push/PR touching `backend/**`         | `composer install` → `cp .env.example .env` + `key:generate` → Laravel Pint (`--test`) → PHPUnit with coverage → Artifact upload |
| `.github/workflows/frontend.yml` | Push/PR touching `frontend/**`        | `npm ci` → ESLint (`--max-warnings 0`) → `tsc -b` → Vitest with coverage → `npm run build` → dist + coverage artifacts          |
| `.github/workflows/ci.yml`       | Push/PR to `main`, or manual dispatch | Runs both backend.yml + frontend.yml in parallel and reports a combined summary                                                              |

All workflows cache composer/npm dependencies respectively. Service
containers (MySQL 8 + Redis 7) are spun up for the backend job.

## Production hardening

> **Deploying this release?** Follow [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md):
> backups, Redis setup (sessions and cache), migrations, frontend build,
> checks and rollback, step by step.

Both apps ship with secure defaults; the following MUST be verified before
going live:

### Backend (`backend/.env`)

1. `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-domain.com`
2. `APP_KEY` generated once and kept secret (rotate → invalidates all
   encrypted cookies/sessions).
3. Strong, unique `DB_PASSWORD`; never use `root` in production.
4. `SESSION_ENCRYPT=true` (default in this build),
   `SESSION_SECURE_COOKIE=true` (auto-enabled in production).
5. `SESSION_DOMAIN=.your-domain.com` (leading dot) if frontend and backend
   are on different subdomains so the Sanctum cookie is shared.
6. **`CORS_ALLOWED_ORIGINS`**: comma-separated list, exact match only, no
   wildcards, no `localhost`.
7. **`SANCTUM_STATEFUL_DOMAINS`**: list only the frontend hostnames that
   should receive cookie auth (mobile/API-token clients do NOT go here).
8. **`TRUSTED_PROXIES`**: CIDRs of your load balancer / reverse proxy so
   `Request::isSecure()`, `Request::ip()`, etc. report the real client
   values (e.g. Cloudflare IPs, AWS ALB CIDRs, internal Nginx).
9. `BCRYPT_ROUNDS=12` minimum (higher = safer, measure on your prod CPU).
10. Deploy pipeline runs: `php artisan config:cache`,
    `php artisan route:cache`, `php artisan view:cache` (never commit the
    cached files to Git).

Global security headers (`SecurityHeaders` middleware, registered in
`bootstrap/app.php`): X-Content-Type-Options: nosniff, X-Frame-Options:
DENY, Referrer-Policy: strict-origin-when-cross-origin,
Permissions-Policy (camera/mic/geo disabled), Cross-Origin-Opener-Policy:
same-origin, maximally restrictive CSP (backend only serves JSON), and
Strict-Transport-Security (max-age=1y + includeSubDomains) on HTTPS
responses.

### Frontend

`frontend/index.html` ships with the following `<meta>`-level security
headers (for the full SPA response; also add matching HTTP response
headers on your production web server / CDN for defense in depth):

- X-Content-Type-Options: nosniff
- X-Frame-Options: DENY
- Referrer-Policy: strict-origin-when-cross-origin
- Permissions-Policy: camera, mic, geolocation, payment, FLoC all disabled
- Content-Security-Policy: restrictive default (self + inline styles
  required by Tailwind; tighten further as needed)

Production build config in `vite.config.ts`: sourcemaps **off**, chunked
vendors (react, tanstack-query, form stack) for long-term caching.

## Architecture notes

### Question lifecycle & versioning

Questions are `draft` → `pending` → `approved` / `rejected`, with
`archived`/`restore` as admin controls that pull a question out of the
active pool without destroying history. Every edit (whether on a draft or on
a previously-approved question) creates a new `question_versions` row;
`questions.current_version_id` points to the active one. Approving/rejecting
a pending version writes an `approvals` row with the reviewer + comment
(comment required on reject) and stamps `questions.approved_at` /
`rejected_at`. Editing a rejected-or-approved question resets the status back
to `draft` so it re-enters the approval flow. The full audit log is in
`audit_logs` (writes on every CRUD, lifecycle transition, auth event, and
question-set generation via `AuditLogService`).

Bulk authoring: `POST /api/v1/questions/import` reads a Word document
(preview first at `/questions/import/preview`, sample template at
`GET /questions/import/template`); imported questions go straight to
`pending`. The `/questions/pipeline` board returns counts + samples for all
statuses in one request.

### Frozen question-set snapshots

When a superadmin draws a question set (`POST /question-sets/generate`),
`generated_set_questions.question_version_id` stores the version that was
active at draw time. Later edits to a question never change an already-drawn
set — the whole point of the versioning design. Sets export to Word
(`GET /question-sets/{id}/export`: question paper + answer key).

### Management console & authoring workspace

The SPA (`frontend/src/routes/AppRoutes.tsx`) splits by role:

- **it-admin** lands on the account console: users, directorates, job roles,
  departments, activity log, sign-in history, account settings. IT admins
  manage accounts and never see question content (403 from the API).
- **admin / superadmin** get the authoring workspace: questions list/editor,
  Word import,  pipeline board; superadmins additionally get the approval queue,
  question bank and question sets.
- **candidates** do not exist in this release (removed on purpose).

### RBAC

`users.role` enum: `it-admin` → `superadmin` → `admin`. Key policy rules
(from `backend/app/Policies/`, mirrored in `frontend/src/hooks/usePermissions.ts`):

| Action                                           | it-admin |  superadmin  |     admin     |
| ------------------------------------------------ | :------: | :-----------: | :-----------: |
| Create/edit users, unlock, reset password/2FA    |    ✅    |      ❌      |      ❌      |
| View users list                                  |    ✅    |      ✅      |      ✅      |
| Create/edit directorates + job roles             |    ✅    |      ✅      |      ❌      |
| Delete directorates, job roles, subjects         |    ✅    |      ❌      |      ❌      |
| Create/edit subjects                             |    ✅    |      ✅      |      ❌      |
| Create/edit questions                            |    ❌    | ✅ (own dir.) | ✅ (own only) |
| Submit question for review                       |    ❌    |      ✅      |   ✅ (own)   |
| **Approve / reject / archive question**    |    ❌    | ✅ (own dir.) |      ❌      |
| Draw question sets                               |    ❌    | ✅ (own dir.) |      ❌      |
| IT admin console (dashboard, logs, organisation) |    ✅    |      ❌      |      ❌      |

Viewing lists of directorates/job roles/subjects is allowed to every
authenticated role (they feed dropdowns); mutation is restricted as above.

Authentication is **Laravel Sanctum SPA cookie auth** for the React frontend
(stateful, CSRF-protected, httpOnly cookies — nothing in `localStorage`),
with automatic fallback to bearer tokens for non-SPA clients (mobile,
third-party integrations) that don't send a session. Sign-in is two-step:
password → TOTP authenticator code (mandatory for every account). Repeated
failures lock the account until an IT admin unlocks it, password/authenticator
resets bump `users.session_version` so every other session is signed out on
its next request, and temporary passwords force a change before anything else
is reachable.

### Known design deviation from the original spec

The original plan's `roles` table was ambiguous: it conflated an
organizational/exam category (e.g. "Power Systems Engineer") with the
authentication/authorization role already present on `users.role` (admin,
superadmin, it-admin). This build renames that organizational table to
`job_roles` to remove the ambiguity. The public API route path stays at
`/directorates/{directorate}/roles` to match the spec's endpoint naming,
even though the underlying model/table is `JobRole` / `job_roles`.

## Documentation map

| File                                                                        | What it covers                                |
| --------------------------------------------------------------------------- | --------------------------------------------- |
| [`PUBLISH.txt`](PUBLISH.txt)                                                 | Overview, current state, go-live checklist    |
| [`requirements.md`](requirements.md) / [`requirements.txt`](requirements.txt) | Pinned dependencies + verification results    |
| [`TROUBLESHOOTING.md`](TROUBLESHOOTING.md)                                   | 19 real mistakes hit in this repo, with fixes |
| [`backend/README.md`](backend/README.md)                                     | Backend setup, auth, deployment detail        |
| [`frontend/README.md`](frontend/README.md)                                   | Frontend structure, routes, security notes    |
| [`docs/api-reference.md`](docs/api-reference.md)                             | Every `/api/v1` endpoint + response shapes  |
| [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md)                                   | Step-by-step production deployment            |
| [`docs/claude-dev-prompt.md`](docs/claude-dev-prompt.md)                     | Original build prompt (archived spec)         |
| [`docs/erd.mmd`](docs/erd.mmd)                                               | Entity-relationship diagram (Mermaid)         |
