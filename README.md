# ECG Training Centre — Question Bank System

A platform for ECG Training Centre to manage examination content: authoring
questions, routing them through review and approval, and generating exam papers
from a trusted, approved question bank.

This repository is a monorepo with two independently deployable applications:

```
backend/   Laravel 12 (PHP 8.5; 8.2.35+) REST API — auth, RBAC, business logic
frontend/  React 18 + TypeScript SPA — admin console + author/reviewer workspace
```

> This release is a **question bank**. The exam-taking portal, candidates,
> cohorts and blueprints from the original spec were removed on purpose by
> migrations `2024_01_01_000027` / `000028`. Question sets are drawn from the
> approved bank and exported to Word; there are no online candidate attempts.
> What changed in that release is documented in [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

Recommended reading order:

1. This file — what the system is and how to run it
2. [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) — production deployment runbook
3. [docs/api-reference.md](docs/api-reference.md) — every `/api/v1` endpoint
4. `backend/README.md` — backend setup, auth and deployment detail
5. `frontend/README.md` — frontend structure, routes and security notes

## What the system does

Content lifecycle: questions are drafted, submitted to an approval queue,
approved or rejected with full versioning, then drawn into random question sets
(frozen version snapshots) and exported to Word as exam papers. Every state
change is audit-logged.

- **Auth** — Sanctum SPA cookie sessions with CSRF, plus bearer-token fallback
  for non-browser clients. Sign-in is two-step: password, then a TOTP code from
  an authenticator app (mandatory for every account). Login is throttled and
  repeated failures lock the account until an IT admin unlocks it. Temporary
  passwords must be replaced before anything else is reachable; password and
  2FA resets sign the user out on every other device.
- **RBAC** — roles are `it-admin`, `superadmin` and `admin`. Rules are enforced
  server-side in `backend/app/Policies/` and mirrored in the SPA route guards
  (`frontend/src/hooks/usePermissions.ts`). IT admins manage accounts and
  organisation data and never see question content.
- **Question bank** — draft → pending → approved/rejected with versioning.
  Every edit creates a new `question_versions` row. Archive/restore are
  admin controls. Questions can be bulk-imported from Word (preview → confirm
  → pending).
- **Question sets** — superadmins draw random sets from approved questions
  (a clear 422 when the pool is too small). Each drawn row freezes the
  `question_version_id` used at draw time, then the set exports to Word as a
  paper plus answer key.
- **Admin console** — dashboard with sign-in/activity series, audit-log feed,
  sign-in history and an organisation tree (directorates → job roles → subjects
  with counts only).
- **Taxonomy** — directorate → job role → subject, plus departments. Managed by
  IT admins; superadmins may add subjects and job roles within their own
  directorate.
- **UI** — Tailwind plus SAPUI5 / OpenUI5 web components for Fiori-styled
  controls (`Modal`, `AppLayout`). Dark mode is available to admins and
  superadmins.

## Repository layout

```
backend/
  app/             Models, controllers, policies, services, form requests
  database/        Migrations, seeders, factories
  routes/api.php   All /api/v1 endpoints
  tests/Feature    PHPUnit feature suite
  storage/         Runtime dirs (sessions, views, cache) — gitignored, placeholders tracked
  .env             Local config — gitignored; copy from .env.example
frontend/
  src/
    api/           Axios client + per-resource API modules
    components/    Reusable UI (Button, Table, Modal, Pager, AppLayout …)
    pages/         One component per route
    pages/admin/   IT-admin console pages
    features/      Domain hooks grouped by feature (questions/)
    hooks/         useAuth, usePermissions
    routes/        AppRoutes.tsx — central route table with role guards
    types/         TypeScript interfaces matching backend entities
  dist/            Production build output — gitignored
  node_modules/    npm dependencies — gitignored
docs/
  api-reference.md   Endpoint reference
  DEPLOYMENT.md      Production deployment runbook
  claude-dev-prompt.md  Archived original build prompt (read-only history)
test-files/        Sample Word documents for bulk upload and set export
tools/
  php-ini/        Extension override used when the system php.ini needs admin rights
  verify.ps1      Repo-wide local verification script (Pint + PHPUnit + ESLint + tsc + Vitest + build)
how-to-run.md      Step-by-step local run guide and troubleshooting
CHANGES.md         Summary of changes since the original exam system
```

## Prerequisites

Exact pinned versions and the verification results behind them are in
[docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) and `requirements.txt` at the repo root.

- **PHP** 8.5.12 or newer (at least 8.2.35 / 8.3.36 / 8.4.27: older releases are
  open to the PHP2Shell flaws, CVE-2026-109618/109619) with `mbstring`, `bcmath`, `openssl`, `pdo_mysql`, `pdo_sqlite`,
  `sqlite3`, `curl`, `dom`, `fileinfo`, `xml`, `tokenizer`, `zip`. The `redis`
  extension is optional — only needed when `CACHE_STORE=redis`.
- **Composer** 2.x.
- **Node.js** 18+ (20 LTS recommended) with npm 9+.
- **MySQL** 8.0+ (or MariaDB 10.5+), or SQLite for a zero-install local run.
- **Redis** 7+ for production cache and sessions; optional locally.
- **Git** to clone and update the repo.

> If `php.ini` needs admin rights to edit, load this repo's extension override
> instead: set `PHP_INI_SCAN_DIR=<repo>/tools/php-ini` before running any PHP,
> Composer or artisan command.

## Clone and install

```bash
git clone <repo>
cd <repo>
```

### Backend

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

For a zero-install local run, edit `.env` for local development. The template is
production-shaped (MySQL placeholders, `CACHE_STORE=redis`, production-only
CORS/Sanctum domains). The minimum local changes are:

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

For the full local `.env` table and why each value matters, see
[docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

> A missing `.env` breaks the test suite in a misleading way — all 156 tests
> report as "warnings" and exit 0 while masking real failures. Create `.env` as
> CI does before running tests. Full write-up in `backend/README.md`.

```bash
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

The local seeder creates demo directorates and an IT-admin account using the
development-only credentials `it-admin@ecg-exam.local` / `password`. The account
is marked to require a password change at sign-in and to enrol an authenticator
app. **The seeder skips all demo data outside `local` and `testing`. Never use
these credentials outside a local development environment.**

To bootstrap the first IT admin in a deployed environment, run
`php artisan user:create-first-it-admin` in an authenticated deployment console.
It prompts for name, email and a confirmed temporary password without putting the
password in shell history. The command refuses to create another IT admin when
one already exists.

### Frontend (separate terminal)

```bash
cd frontend
npm ci
npm run dev
```

The Vite dev server proxies `/api` and `/sanctum` to `127.0.0.1:8000`
(`frontend/vite.config.ts`), so no `.env.local` is needed for the default local
flow. Port 3000 is `strictPort` on purpose — the backend only accepts sign-in
sessions from hosts listed in `SANCTUM_STATEFUL_DOMAINS`.

To point the SPA at a different backend, create `.env.local` with
`VITE_API_BASE_URL=<backend-url>/api/v1` (no trailing slash).

## Run the system

Two processes should be running for the local development flow:

- **Backend** — `php artisan serve` on `http://127.0.0.1:8000`.
- **Frontend** — `npm run dev` on `http://localhost:3000`.

Open `http://localhost:3000`, sign in with the seeded IT-admin credentials, then
enter the six-digit TOTP code from your authenticator app. The IT-admin dashboard
opens next. First sign-in also forces a password change and 2FA enrolment.

## Verification

Run the checks that CI runs, locally, before pushing.

### Backend

```bash
cd backend

./vendor/bin/pint            # Auto-fix code style
./vendor/bin/pint --test     # Report issues without fixing (CI mode)

php artisan test             # PHPUnit feature suite (SQLite in-memory, see phpunit.xml)
composer audit               # Dependency audit
```

The feature suite is 156 tests / 683 assertions and uses in-memory SQLite as
configured in `phpunit.xml`. `phpunit.xml` also pins `SANCTUM_STATEFUL_DOMAINS`
to the localhost dev hosts so session tests do not depend on the `.env` on disk.

### Frontend

```bash
cd frontend

npm run lint                 # ESLint — fails on any warning (CI mode)
npx tsc -b                  # TypeScript type-checking only (no build)
npm run test                # Vitest — run once (CI mode)
npm run build               # Type-check + production build into frontend/dist
npm run preview             # Serve the built dist/ locally
```

### Both at once

```bash
cd tools
./verify.ps1
```

`verify.ps1` runs the same steps as CI — backend Pint + PHPUnit, frontend ESLint
+ `tsc -b` + Vitest + Vite production build — and prints a pass/fail table. It
exits 1 if anything failed. Run it from anywhere; it locates the repository from
its own path.

> `php artisan test` runs against the SQLite in-memory database from `phpunit.xml`.
> CI runs against MySQL + Redis service containers. A green local run is not by
> itself proof CI will be green.

## Setup mistakes (quick reference)

Everything below was actually hit during this project. Full symptom/cause/fix
write-ups with the verification commands are in `backend/README.md`.

| # | Mistake | Fix |
| --- | --- | --- |
| 1 | `composer install` died on `ext-fileinfo` (`ext-zip` disabled too) | Enable both in `php.ini`, or set `PHP_INI_SCAN_DIR=<repo>/tools/php-ini` |
| 2 | Composer ran with TLS disabled + `curl error 60` (self-signed cert on the network) | Re-enable TLS/`secure-http` globally and trust the corporate CA |
| 3 | `composer` and `mysql` not on `PATH` | Add their `bin` directories to `PATH` |
| 4 | Pint failed on `QuestionPolicy` (unused import) | `./vendor/bin/pint` → PASS |
| 5 | **2 tests failed:** `Class "App\Policies\AuditLogService" not found` | Missing `use` statement in `QuestionPolicy` |
| 6 | Every backend request 500: *No application encryption key has been specified* | `php artisan key:generate` |
| 7 | `.env` was the raw template (placeholder DB, production mode, Redis without phpredis) | Local `.env` values (SQLite + `CACHE_STORE=file`) — see Prerequisites |
| 8 | Stray `backend/.env.local` silently overrode `.env` when `APP_ENV=local` | Rename it away — Laravel loads `.env.{APP_ENV}` |
| 9 | npm 11 blocked the `esbuild` postinstall script | Warning only — `npm install-scripts approve esbuild` if a build ever fails |
| 10 | README claimed Laravel 11 and a required `redis` PHP extension | Corrected; see `backend/README.md` |
| 11 | Folder was not a Git repository | Fixed — repo is on branch `v.2` |
| 12 | UI5 controls unstyled / locale data fetched from CDN | `ThemeProvider` + `Assets.js` + `styles.css` wired in `main.tsx` |
| 13 | Migration used MySQL-only `NOW()`/`CONCAT()` → failed on SQLite tests | Driver-aware backfills branching on `getDriverName()` |
| 14 | Backend 422 field error `setError`'d but rendered nowhere | Every `setError` target gets a visible `<FormField error=…>` sink + test |
| 15 | **Fresh clone 500s everywhere:** *Please provide a valid cache path* | Storage skeleton was untracked — gitignore placeholders committed with `git add -f` |
| 16 | `php artisan test` exit 2: `tests/Unit` not found | Stale Unit suite removed from `phpunit.xml` |
| 17 | All 156 tests reported as "warnings" (exit 0!) with a missing `.env` | Create `.env` like CI does; the warnings were masking real failures |
| 18 | `.env.example`'s `SANCTUM_STATEFUL_DOMAINS` broke 5 session tests (and CI) | Pinned localhost domains in `phpunit.xml` |
| 19 | Pint failed on 145 files (CRLF line endings + docblock rules) | `./vendor/bin/pint` → PASS (145 files) |

After the 2026-10-16 audit the local checks were all green: `composer install`,
Pint, **156 backend tests**, `composer audit`, ESLint + `tsc -b --force` +
**51 frontend tests** + production build, then a live run: CSRF cookie → login
→ TOTP 2FA → `/me` → password-change gate → CORS preflight. The same flow was
driven through the real UI in a headless browser (login → 2FA → IT-admin
dashboard) with zero unexpected console errors.

## Branch and current state

- Branch: `v.2`
- Backend: Laravel 12.69.3 on PHP 8.5.11, SQLite at
  `backend/database/database.sqlite`, seeded for local dev.
- Frontend: React 18.3.1 / TypeScript 5.9.3 / Vite 5.4.21 / Vitest 2.1.9.

The backend was verified live on the machine this document was written from:

- `php artisan serve` on `http://127.0.0.1:8000` answered `GET /up` with
  `200` in roughly 30–60 ms per request after warm-up.
- `.env` is present and local-shaped (SQLite, `CACHE_STORE=file`).
- `backend/database/database.sqlite` exists and is seeded.
- Composer vendor is installed (`backend/vendor/autoload.php` present).
- No frontend dev server was running on port 3000 at the time of writing — start
  one with `npm run dev` if you need the SPA locally.

## Gitignore notes

Root, `backend/.gitignore` and `frontend/.gitignore` cover `vendor/`,
`node_modules/`, `dist/`, `.env` (+`.local`), SQLite databases, coverage output,
`*.bak-codebuff` backups and `composer.phar`. Storage runtime directories are
ignored by content, but their `.gitignore` placeholders are tracked so a fresh
clone still has the skeleton.

When committing, confirm with:

```bash
git status --ignored
```

and make sure `backend/.env`, `*.sqlite` and `composer.phar` are **not** tracked.
If a local `composer auth.json` exists, keep it ignored.

## Production hardening

> **Deploying this release?** Follow [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) end
> to end: backups, Redis setup, migrations, frontend build, checks and rollback.

Both apps ship with secure defaults. The following must be verified before going
live.

### Backend (`backend/.env`)

1. `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-domain.com`.
2. `APP_KEY` generated once and kept secret. Rotating it invalidates all
   encrypted cookies and sessions.
3. A strong, unique `DB_PASSWORD`. Never use the database root account.
4. `SESSION_ENCRYPT=true` (default) and `SESSION_SECURE_COOKIE=true`
   (auto-enabled in production).
5. `SESSION_DOMAIN=.your-domain.com` (leading dot) only when the frontend and
   backend are on different subdomains and must share the Sanctum cookie.
6. `CORS_ALLOWED_ORIGINS` — comma-separated exact origins, no wildcards, no
   `localhost`.
7. `SANCTUM_STATEFUL_DOMAINS` — only the frontend hostnames that should receive
   cookie auth. Mobile and API-token clients do not go here.
8. `TRUSTED_PROXIES` — CIDRs of your load balancer or reverse proxy so
   `Request::isSecure()` and `Request::ip()` report real client values.
9. `BCRYPT_ROUNDS=12` minimum; raise it if your production CPU can absorb it.
10. The deploy pipeline runs `php artisan config:cache`,
    `php artisan route:cache` and `php artisan view:cache`. Never commit the
    cached files.

Global security headers (`App\Http\Middleware\SecurityHeaders`, registered in
`bootstrap/app.php`): `X-Content-Type-Options: nosniff`,
`X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`,
`Permissions-Policy` (camera/mic/geolocation disabled),
`Cross-Origin-Opener-Policy: same-origin`, a maximally restrictive CSP (the
backend only serves JSON), and `Strict-Transport-Security` (max-age=1y +
includeSubDomains) on HTTPS responses.

### Frontend

The Vite dev and preview servers send these headers (`securityHeaders` in
`frontend/vite.config.ts`). **In production the built site is served by your
web server or CDN, which must send the same headers itself**; `index.html`
no longer carries them (see [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md), step 5):

- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: DENY`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `Permissions-Policy`: camera, mic, geolocation, payment, FLoC all disabled
- `Content-Security-Policy`: restrictive default (self + inline styles required
  by Tailwind; tighten further as needed)

The production build (`vite.config.ts`) turns sourcemaps off and chunks vendors
(react, tanstack-query, the form stack) for long-term caching.

## Architecture

### Question lifecycle and versioning

Questions move `draft` → `pending` → `approved` / `rejected`, with
`archived`/`restore` as admin controls that pull a question out of the active
pool without destroying history. Every edit — on a draft or on a previously
approved question — creates a new `question_versions` row; `questions.current_version_id`
points to the active one. Approving or rejecting a pending version writes an
`approvals` row with the reviewer and comment (comment required on reject) and
stamps `questions.approved_at` / `rejected_at`. Editing a rejected or approved
question resets the status back to `draft` so it re-enters the approval flow.
The full audit log lives in `audit_logs` — written on every CRUD, lifecycle
transition, auth event and question-set generation via `AuditLogService`.

Bulk authoring: `POST /api/v1/questions/import` reads a Word document (preview
first at `/questions/import/preview`, sample template at
`GET /questions/import/template`); imported questions go straight to `pending`.
The `/questions/pipeline` board returns counts and samples for all statuses in
one request.

### Frozen question-set snapshots

When a superadmin draws a question set (`POST /question-sets/generate`),
`generated_set_questions.question_version_id` stores the version that was active
at draw time. Later edits to a question never change an already-drawn set — that
is the point of the versioning design. Sets export to Word at
`GET /question-sets/{id}/export` (question paper plus answer key).

### Management console and authoring workspace

The SPA (`frontend/src/routes/AppRoutes.tsx`) splits by role:

- **it-admin** lands on the account console: users, directorates, job roles,
  departments, activity log, sign-in history, account settings. IT admins manage
  accounts and never see question content (the API returns 403).
- **admin / superadmin** get the authoring workspace: question list/editor, Word
  import, pipeline board. Superadmins additionally get the approval queue,
  question bank and question sets.
- **candidates** do not exist in this release (removed on purpose).

### RBAC

`users.role` enum: `it-admin` → `superadmin` → `admin`. Key policy rules
(from `backend/app/Policies/`, mirrored in `frontend/src/hooks/usePermissions.ts`):

| Action | it-admin | superadmin | admin |
| --- | :-: | :-: | :-: |
| Create/edit users, unlock, reset password/2FA | ✅ | ❌ | ❌ |
| View users list | ✅ | ✅ | ✅ |
| Create/edit directorates + job roles | ✅ | ✅ | ❌ |
| Delete directorates, job roles, subjects | ✅ | ❌ | ❌ |
| Create/edit subjects | ✅ | ✅ | ❌ |
| Create/edit questions | ❌ | ✅ (own dir.) | ✅ (own only) |
| Submit question for review | ❌ | ✅ | ✅ (own) |
| **Approve / reject / archive question** | ❌ | ✅ (own dir.) | ❌ |
| Draw question sets | ❌ | ✅ (own dir.) | ❌ |
| IT admin console (dashboard, logs, organisation) | ✅ | ❌ | ❌ |

Viewing lists of directorates, job roles and subjects is allowed to every
authenticated role (they feed dropdowns); mutation is restricted as above.

Authentication is **Laravel Sanctum SPA cookie auth** for the React frontend
(stateful, CSRF-protected, httpOnly cookies — nothing in `localStorage`), with
automatic fallback to bearer tokens for non-SPA clients that do not send a
session. Sign-in is two-step: password, then a TOTP authenticator code
(mandatory for every account). Repeated failures lock the account until an IT
admin unlocks it; password and authenticator resets bump `users.session_version`
so every other session is signed out on its next request; temporary passwords
force a change before anything else is reachable.

### Known design deviation from the original spec

The original plan's `roles` table was ambiguous: it conflated an
organisational/exam category (for example "Power Systems Engineer") with the
authentication/authorization role already present on `users.role` (admin,
superadmin, it-admin). This build renames that organisational table to `job_roles`
to remove the ambiguity. The public API route path stays at
`/directorates/{directorate}/roles` to match the spec's endpoint naming, even
though the underlying model and table are `JobRole` / `job_roles`.

## Documentation map

| File | What it covers |
| --- | --- |
| This file | Overview, runbook, setup mistakes, hardening, architecture |
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | Production deployment runbook with live-validated steps |
| [docs/api-reference.md](docs/api-reference.md) | Every `/api/v1` endpoint and response shape |
| `backend/README.md` | Backend setup, auth, deployment detail |
| `frontend/README.md` | Frontend structure, routes, security notes |
| `docs/claude-dev-prompt.md` | Original build prompt (archived spec — read-only history) |

## Known limitations

- No email service: password recovery is admin-driven (an IT admin issues a
  temporary password). Two-factor recovery is `php artisan user:reset-2fa`.
- Essay questions are authored but nothing is auto-marked. This release draws
  and exports sets; there is no online attempt marking.
- Direct database edits bypass the organisation cache. Run
  `php artisan cache:clear` after them.

## Ownership

Repo owner: ECG Training Centre IT. The seeded `it-admin@ecg-exam.local` account
is only for first login — replace it before go-live.
