# ECG Training Centre — Question Bank & Examination System

A platform for the ECG Training Centre to manage examination content: question
creation, review/approval, and generation of exam papers from a trusted,
approved question bank. Candidates take exams through a dedicated portal.

This repository is a monorepo with two independently deployable apps:

```
backend/   Laravel (PHP) REST API — auth, business logic, data, policies
frontend/  React + TypeScript SPA — admin portal and candidate exam portal
```

## Stack

- **Frontend:** React 18 + TypeScript, Vite, React Router, TanStack Query,
  React Hook Form + Zod, Tailwind CSS, Axios (Sanctum SPA auth),
  **SAPUI5 / OpenUI5 Web Components** (`@ui5/webcomponents-react`) for
  Fiori-styled controls (`Dialog`, `Panel`, `ObjectStatus`) rendered inside
  the React app.
- **Backend:** Laravel 12 (PHP 8.2+), Sanctum, Eloquent, MySQL, Redis
  (cache/queues).
- **CI/CD:** GitHub Actions workflows in `.github/workflows/` — backend tests
  + Pint, frontend lint/typecheck/test/build, and a combined full-CI pipeline.

## Quick start

### Prerequisites

Full, version-pinned dependency list: **[`requirements.md`](requirements.md)**
(prose + verification) and **[`requirements.txt`](requirements.txt)** (plain
`name==version` pins for tooling, Composer and npm packages).

- PHP 8.2+ with extensions: `mbstring`, `bcmath`, `openssl`, `pdo_mysql`,
  `curl`, `dom`, `fileinfo`, `xml`, `zip` — plus `pdo_sqlite`/`sqlite3` for
  the test suite. The `redis` extension is **optional** (only needed when
  `CACHE_STORE=redis`).
- Composer 2.x
- Node.js 18+ (20 LTS recommended) with npm 9+
- MySQL 8.0+ (or MariaDB 10.5+), **or** SQLite for a zero-install local run
- Redis 7+ (for cache and queues; optional for local development with
  `CACHE_STORE=file`/`array` and `QUEUE_CONNECTION=sync`/`database`)

> If `php.ini` needs admin rights to edit, load this repo's extension
> override instead: set `PHP_INI_SCAN_DIR=<repo>/tools/php-ini` before running
> any PHP/Composer/artisan command (see [`TROUBLESHOOTING.md`](TROUBLESHOOTING.md)).

### Backend setup

```powershell
cd backend
composer install
Copy-Item .env.example .env
# Edit .env: set DB_*, REDIS_*, APP_URL, SANCTUM_STATEFUL_DOMAINS,
# CORS_ALLOWED_ORIGINS to match your environment
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Default seeded credentials: `it-admin@ecg-exam.local` / `password`.

### Frontend setup (separate terminal)

```powershell
cd frontend
npm install
Copy-Item .env.example .env.local
# Edit .env.local: set VITE_API_BASE_URL to your backend URL (no trailing slash)
npm run dev
```

Frontend dev server runs on <http://localhost:3000> (configured in
`frontend/vite.config.ts`).

## Setup mistakes (quick reference)

Everything below was actually hit — full symptom/cause/fix write-ups with the
verification commands are in **[`TROUBLESHOOTING.md`](TROUBLESHOOTING.md)**.

| # | Mistake | Fix |
| --- | --- | --- |
| 1 | `composer install` died on `ext-fileinfo` (`ext-zip` disabled too) | Enable both in `php.ini`, or set `PHP_INI_SCAN_DIR=<repo>/tools/php-ini` (no admin needed) |
| 2 | Composer ran with TLS disabled (`disable-tls: true` in the global config) + `curl error 60` (self-signed cert on the network) | Re-enable TLS/`secure-http` globally and trust the corporate CA — otherwise installs only work from cache |
| 3 | `composer` and `mysql` not on `PATH` | Local `composer.phar`; full path to `mysql.exe` |
| 4 | Pint failed: unused `AuthorizationException` import in `QuestionPolicy` | `./vendor/bin/pint` → PASS (125 files) |
| 5 | **2 tests failed:** `Class "App\Policies\AuditLogService" not found` | Missing `use App\Services\AuditLogService;` in `QuestionPolicy` → 42/42 pass |
| 6 | Every backend request 500: *No application encryption key has been specified* | `php artisan key:generate` (step skipped after copying `.env.example`) |
| 7 | `.env` was the raw template: placeholder DB user, `APP_ENV=production`, `CACHE_STORE=redis` without phpredis/Redis | Local `.env` values (SQLite + `CACHE_STORE=file`), `migrate --seed` |
| 8 | Stray `backend/.env.local` silently overrode `.env` when `APP_ENV=local` | Renamed to `.env.local.bak-codebuff` — Laravel loads `.env.{APP_ENV}` |
| 9 | npm 11 blocked the `esbuild` postinstall script | Warning only — `npm install-scripts approve esbuild` if a build ever fails |
| 10 | README claimed Laravel 11 and a required `redis` PHP extension | Corrected here; see `requirements.md` |
| 11 | This folder is not a Git repository (`git toplevel` = home dir) | `git init`/clone before committing anything |

Verified end-to-end after the fixes: `composer install`, Pint, 42 backend
tests, ESLint + `tsc -b` + 8 frontend tests + production build, then
`POST /api/v1/login` → 200, `GET /api/v1/me` → 200, CORS preflight from
`http://localhost:3000` → 204. Versions and commands: [`requirements.md`](requirements.md).

### UI5 (SAPUI5) Web Components in the React app

The SPA mixes Tailwind with SAPUI5 controls. Three things are required for
UI5 to work, all already wired up:

1. `npm install @ui5/webcomponents-react @ui5/webcomponents
   @ui5/webcomponents-base @ui5/webcomponents-fiori @ui5/webcomponents-icons`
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
`src/pages/DashboardPage.tsx` (`ui5-panel` + `ObjectStatus` summary cards).
Covered by `src/components/__tests__/Modal.test.tsx`.

Note: UI5 adds ~420 kB raw / ~90 kB gzip to the main bundle plus lazy
locale/theme chunks — expect `dist/assets/index-*.js` to be much larger than
before the integration.

## Running checks locally

### Backend

```powershell
# Laravel Pint — PSR-12 + Laravel conventions
cd backend
./vendor/bin/pint           # Auto-fix code style
./vendor/bin/pint --test    # Report issues without fixing (CI mode)

# PHPUnit test suite (SQLite in-memory DB by default, see phpunit.xml)
php artisan test
# or
./vendor/bin/phpunit --coverage-html coverage/
```

### Frontend

```powershell
cd frontend

# ESLint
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

## Continuous Integration (GitHub Actions)

Three workflows ship with this repo:

| Workflow file | Trigger | What it runs |
| --- | --- | --- |
| `.github/workflows/backend.yml` | Push/PR touching `backend/**` | `composer install` → Laravel Pint (`--test`) → PHPUnit with coverage → Artifact upload |
| `.github/workflows/frontend.yml` | Push/PR touching `frontend/**` | `npm ci` → ESLint (`--max-warnings 0`) → `tsc -b` → Vitest with coverage → `npm run build` → dist + coverage artifacts |
| `.github/workflows/ci.yml` | Push/PR to `main`, or manual dispatch | Runs both backend.yml + frontend.yml in parallel and reports a combined summary |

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

Questions are `draft` → `pending` → `approved` / `rejected`. Every edit
(whether on draft or on a previously-approved question) creates a new
`question_versions` row; `questions.current_version_id` points to the
active one. Approving/rejecting a pending version writes an `approvals`
row with the reviewer + comment (comment required on reject) and stamps
`questions.approved_at` / `rejected_at`. Editing a rejected-or-approved
question resets the status back to `draft` so it re-enters the approval
flow. The full audit log is in `audit_logs` (writes on every CRUD,
lifecycle transition, auth event, and exam/set generation via
`AuditLogService`).

### Frozen exam snapshots

When an exam or ad-hoc question set is generated,
`exam_questions.question_version_id` and
`generated_set_questions.question_version_id` store the version that was
active at generation time. Future edits to a question never retroactively
change an already-generated exam (the whole point of the versioning
design).

### Exam management & candidate assignment (cohorts)

Exams are created on **Exams → New exam** (`/exams/new`, matching
`ExamController@store` validation: `training_program_id`, `name`,
`duration_minutes`, `pass_mark`, optional `scheduled_at`, optional
`cohort_id`) as drafts, then listed on `/exams` with per-row **Publish**
(publishing requires at least one attached question — the backend answers
422 otherwise) and a **Results** modal (`GET /exams/{id}/results` returns
`total_attempts/passed/failed/average_score/average_percentage`).

Candidate visibility is cohort-based via the `cohorts` and `cohort_user`
tables (migrations `2024_01_01_000022`): a candidate hitting
`GET /exams/mine` sees published exams that are either **unassigned** (no
cohort — open to everyone on the program) or assigned to a **cohort
they belong to**. Assign cohorts and members via
`POST /api/v1/cohorts`, `POST /api/v1/cohorts/{id}/users`
(`user_ids[]`, candidates only), `DELETE /api/v1/cohorts/{id}/users`.
Staff roles (it-admin/superadmin/admin) see all published exams either
way. A pre-existing exam `cohort_id` integer is migrated into the new
table during `php artisan migrate`, so ids keep matching.
Covered by `backend/tests/Feature/CohortExamVisibilityTest.php`.

### RBAC

`users.role` enum: `it-admin` → `superadmin` → `admin` → `candidate`. Key
policy rules (see `backend/app/Policies/` and mirrored in
`frontend/src/hooks/usePermissions.ts`):

| Action | it-admin | superadmin | admin | candidate |
| --- | :-: | :-: | :-: | :-: |
| Create/edit users + directorates | ✅ | ❌ | ❌ | ❌ |
| Create/edit questions (own dir) | ✅* | ✅ | ✅ (own only) | ❌ |
| Submit question for review | — | ✅ | ✅ (own only) | — |
| **Approve / reject question** | ❌ | ✅ (own dir) | ❌ | ❌ |
| Manage exams / blueprints | ✅* | ✅ | ✅ | ❌ |
| Manage cohorts + membership | ✅* | ✅ | ✅ | ❌ |
| Take exams / view own results | ❌ | ❌ | ❌ | ✅ |

*it-admin is organisation-wide (no directorate affiliation).

Authentication is **Laravel Sanctum SPA cookie auth** for the React
frontend (stateful, CSRF-protected, httpOnly cookies — nothing in
`localStorage`), with automatic fallback to bearer tokens for non-SPA
clients (mobile, third-party integrations) that don't send a session.

### Known design deviation from the original spec

The original plan's `roles` table was ambiguous: it conflated an
organizational/exam category (e.g. "Power Systems Engineer") with the
authentication/authorization role already present on `users.role` (admin,
superadmin, candidate, it-admin). This build renames that organizational
table to `job_roles` to remove the ambiguity. The public API route path
stays at `/directorates/{directorate}/roles` to match the spec's endpoint
naming, even though the underlying model/table is `JobRole` / `job_roles`.
