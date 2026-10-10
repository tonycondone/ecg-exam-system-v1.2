# ECG Training Centre — Question Bank & Examination System

A full-stack examination platform for the ECG Training Centre. Subject-matter experts author questions, reviewers approve them, and exam papers are generated **only** from the approved question bank. Candidates sit exams through a dedicated portal with cohort-based access.

**Repository layout** — a monorepo with two independently deployable applications:

```
backend/    Laravel 12 REST API — authentication, authorization, business logic, data
frontend/   React 18 + TypeScript SPA — staff admin portal and candidate exam portal
docs/       API reference (docs/api-reference.md) and ERD (docs/erd.mmd)
```

---

## Table of contents

- [Key capabilities](#key-capabilities)
- [Tech stack](#tech-stack)
- [Prerequisites](#prerequisites)
- [Quick start](#quick-start)
- [Project structure](#project-structure)
- [Testing and code quality](#testing-and-code-quality)
- [Continuous integration](#continuous-integration)
- [Architecture](#architecture)
- [Role-based access control](#role-based-access-control)
- [Security](#security)
- [Production hardening](#production-hardening)
- [Troubleshooting](#troubleshooting)

---

## Key capabilities

- **Question authoring & versioning** — every edit creates an immutable `question_versions` snapshot; `questions.current_version_id` tracks the active one.
- **Review workflow** — `draft → pending → approved / rejected`, with a reviewer comment required on rejection and a full `audit_logs` trail.
- **Exam generation** — build exams and ad-hoc question sets from approved questions only, pinned to the exact version active at generation time.
- **Exam delivery** — candidates take exams in the SPA; attempts record per-question answers, scores, and pass/fail.
- **Cohort-based assignment** — exams are visible to candidates in an assigned cohort, or to everyone on the training program if unassigned.
- **Taxonomy management** — directorates, departments, job roles, training programs, subjects, and topics, scoped by directorate.
- **RBAC** — four roles (`it-admin`, `superadmin`, `admin`, `candidate`) enforced server-side by Laravel policies and mirrored in the frontend.
- **Security posture** — Sanctum cookie auth, restrictive security headers, CORS allow-list, and an audit log on every mutating action.

## Tech stack

| Layer | Technology |
| --- | --- |
| Backend | Laravel 12 (PHP 8.2+), Sanctum 4, Eloquent ORM |
| Database | MySQL 8.0+ (MariaDB 10.5+); SQLite supported for zero-install dev and tests |
| Cache / queues | Redis 7 (optional locally — `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`) |
| Frontend | React 18, TypeScript, Vite 5, React Router 6, TanStack Query 5 |
| Forms & validation | React Hook Form + Zod (`@hookform/resolvers`) |
| UI | Tailwind CSS 3 + SAPUI5 Web Components (`@ui5/webcomponents-react` 2.27) for Fiori-style controls |
| HTTP | Axios with Sanctum SPA cookie auth |
| Testing | PHPUnit / Pest-style Feature tests (backend), Vitest + Testing Library (frontend) |
| Tooling | Laravel Pint (PSR-12), ESLint, Prettier, `tsc -b` |

Pinned versions for every dependency: [`requirements.md`](requirements.md) (prose + verification commands) and [`requirements.txt`](requirements.txt) (plain `name==version` pins).

## Prerequisites

- **PHP 8.2+** with extensions: `mbstring`, `bcmath`, `openssl`, `pdo_mysql`, `curl`, `dom`, `fileinfo`, `xml`, `zip` — plus `pdo_sqlite`/`sqlite3` to run the test suite. The `redis` PHP extension is optional (only required when `CACHE_STORE=redis`).
- **Composer 2.x**
- **Node.js 20 LTS** (18+ minimum) with npm 9+
- **MySQL 8.0+** or MariaDB 10.5+, *or* SQLite for a zero-install run
- **Redis 7+** (optional for local development)

> **Windows note:** if editing `php.ini` needs admin rights, point `PHP_INI_SCAN_DIR` at this repo's bundled override (`tools/php-ini`) before running PHP/Composer/artisan — see [`TROUBLESHOOTING.md`](TROUBLESHOOTING.md).

## Quick start

### 1. Backend

```powershell
cd backend
composer install
Copy-Item .env.example .env
# Edit .env: DB_*, REDIS_*, APP_URL, SANCTUM_STATEFUL_DOMAINS,
#            CORS_ALLOWED_ORIGINS to match your environment
php artisan key:generate
php artisan migrate --seed
php artisan serve          # http://127.0.0.1:8000
```

Seeding is idempotent and creates the initial administrator:

```
it-admin@ecg-exam.local / password
```

### 2. Frontend

```powershell
cd frontend
npm install
Copy-Item .env.example .env.local
# Edit .env.local: set VITE_API_BASE_URL to your backend URL (no trailing slash)
npm run dev               # http://localhost:3000
```

| Variable | Purpose |
| --- | --- |
| `VITE_API_BASE_URL` | Backend API root, e.g. `http://127.0.0.1:8000/api/v1` |
| `VITE_APP_NAME` | Display name used in the UI header and browser tab |

The dev server runs on port **3000**; `npm run preview` serves the production build on **4173** (both configured in `frontend/vite.config.ts`).

### 3. Verify

```powershell
# Backend
cd backend; php artisan test

# Frontend
cd frontend; npm run lint; npx tsc -b; npm run test
```

## Project structure

```
backend/
├── app/
│   ├── Enums/            QuestionStatus, UserRole, Difficulty, …
│   ├── Http/Controllers/  14 API controllers (auth, questions, exams, cohorts, …)
│   ├── Http/Middleware/   RoleMiddleware, SecurityHeaders
│   ├── Models/            Eloquent models
│   ├── Policies/          9 policies (Question, Exam, User, Cohort, …)
│   └── Services/          AuditLogService, exam/set generation
├── database/
│   ├── migrations/        22 migrations (incl. job_roles, cohorts, audit_logs)
│   └── seeders/           DatabaseSeeder (idempotent)
├── routes/api.php         /api/v1/… route group
└── tests/Feature/         12 feature-test files

frontend/
├── src/
│   ├── components/        Reusable UI (Modal backed by ui5-dialog, …)
│   ├── hooks/             usePermissions (RBAC mirror), data hooks
│   ├── pages/             19 pages: Login, Dashboard, Question Bank pipeline,
│   │                      Approval Queue, Exams, Exam Taking, Users, Directorates, …
│   └── main.tsx           UI5 Assets + ThemeProvider(staticCssInjected) wiring
└── vite.config.ts         Port 3000, chunked vendor bundles, sourcemaps off
```

## Testing and code quality

### Backend

```powershell
cd backend

./vendor/bin/pint           # Fix code style (PSR-12 + Laravel conventions)
./vendor/bin/pint --test    # CI mode: report without fixing

php artisan test            # Feature suite — 75 tests / 259 assertions
```

Tests run against SQLite in-memory by default (see `backend/phpunit.xml`).

### Frontend

```powershell
cd frontend

npm run lint                # ESLint, --max-warnings 0
npx tsc -b                  # Type-check only
npm run test                # Vitest — 24 tests / 6 files
npm run test:watch          # Watch mode
npm run build               # tsc -b && vite production build
```

## Continuous integration

Three GitHub Actions workflows in `.github/workflows/`, all dependency-cached:

| Workflow | Trigger | Steps |
| --- | --- | --- |
| `backend.yml` | Push/PR touching `backend/**` | `composer install` → Pint (`--test`) → PHPUnit with coverage → artifact upload |
| `frontend.yml` | Push/PR touching `frontend/**` | `npm ci` → ESLint → `tsc -b` → Vitest with coverage → build → artifact upload |
| `ci.yml` | Push/PR to `main`, or manual dispatch | Runs both in parallel and publishes a combined summary |

The backend job provisions MySQL 8 and Redis 7 service containers.

## Architecture

### Question lifecycle and versioning

Questions move `draft → pending → approved / rejected`. Each edit — on a draft or an already-approved question — writes a new `question_versions` row, and `questions.current_version_id` points to the active version. Approving or rejecting records an `approvals` row (reviewer + comment; a comment is mandatory on rejection) and stamps `approved_at` / `rejected_at`. Editing an approved or rejected question resets it to `draft`, re-entering the review flow.

### Frozen exam snapshots

`exam_questions.question_version_id` and `generated_set_questions.question_version_id` pin the version that was active when the exam or set was generated. Later edits to a question never retroactively change a generated exam.

### Cohorts and candidate visibility

Candidate visibility is cohort-based (`cohorts`, `cohort_user`; migration `2024_01_01_000022`). `GET /api/v1/exams/mine` returns published exams that are either unassigned (open to everyone on the training program) or assigned to a cohort the candidate belongs to. Staff roles see all published exams regardless. A pre-existing integer `exams.cohort_id` is migrated into the table during `php artisan migrate`, preserving IDs. Covered by `backend/tests/Feature/CohortExamVisibilityTest.php`.

### Authentication

The SPA uses **Laravel Sanctum cookie auth** — stateful, CSRF-protected, httpOnly cookies; nothing sensitive is stored in `localStorage`. Non-SPA clients (mobile, third-party integrations) can authenticate with bearer tokens instead.

### UI5 Web Components

The SPA mixes Tailwind with SAPUI5 controls. Three requirements, all wired in `frontend/src/main.tsx`:

1. UI5 packages pinned at **2.27.2** (the React package pins its peers to `~2.27.0`).
2. Import `@ui5/webcomponents/dist/Assets.js` (theme parameters, i18n, icons — otherwise UI5 fetches locale data from a CDN) and wrap the app in `<ThemeProvider staticCssInjected>` (without it the controls have no theme).
3. Import components directly: `import { Dialog, Panel, ObjectStatus } from '@ui5/webcomponents-react'`.

Integration points: `src/components/Modal.tsx` (a `ui5-dialog` with the same props as the previous implementation) and `src/pages/DashboardPage.tsx` (`ui5-panel` + `ObjectStatus` cards). Covered by `src/components/__tests__/Modal.test.tsx`. UI5 adds roughly 420 kB raw / 90 kB gzip to the main bundle plus lazy locale/theme chunks.

## Role-based access control

`users.role` is an enum: `it-admin` → `superadmin` → `admin` → `candidate`. Policies in `backend/app/Policies/` enforce these rules server-side; `frontend/src/hooks/usePermissions.ts` mirrors them for UI gating.

| Action | it-admin | superadmin | admin | candidate |
| --- | :-: | :-: | :-: | :-: |
| Manage users and directorates | Yes | — | — | — |
| Create/edit questions | Yes* | Yes | Yes (own) | — |
| Submit question for review | — | Yes | Yes (own) | — |
| Approve / reject question | — | Yes (own directorate) | — | — |
| Manage exams and blueprints | Yes* | Yes | Yes | — |
| Manage cohorts and membership | Yes* | Yes | Yes | — |
| Take exams / view own results | — | — | — | Yes |

\* `it-admin` is organization-wide and has no directorate affiliation.

**Known deviation from the original spec:** the spec's `roles` table conflated an organizational category (e.g. "Power Systems Engineer") with the authentication role on `users.role`. This build renames the organizational table to `job_roles`; the public API path remains `/directorates/{directorate}/roles` to match the spec's endpoint naming, while the model/table is `JobRole` / `job_roles`.

## Security

**Backend**

- All API responses pass through `SecurityHeaders` middleware (registered in `bootstrap/app.php`): `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (camera/mic/geo disabled), `Cross-Origin-Opener-Policy: same-origin`, a restrictive CSP (the API serves JSON only), and HSTS (1 year, `includeSubDomains`) on HTTPS responses.
- CSRF-protected Sanctum session cookies; `SESSION_ENCRYPT=true` by default.
- Rate limiting on authentication endpoints (see `backend/tests/Feature/RateLimitingTest.php`).
- Every CRUD operation, lifecycle transition, auth event, and generation action is written to `audit_logs`.
- Dependency audit: `composer audit` reports **no known advisories**.

**Frontend**

- `frontend/index.html` sets meta-level headers: nosniff, `X-Frame-Options: DENY`, strict referrer policy, Permissions-Policy (camera, mic, geolocation, payment disabled), and a restrictive CSP. Add matching HTTP headers at your web server/CDN for defense in depth.
- Production builds ship with sourcemaps off and vendor chunking for long-term caching.
- `npm audit` currently reports advisories in the **development toolchain** (Vitest/Vite/esbuild tooling) plus a moderate advisory in `react-router` 6. None ship to end users in the runtime bundle except the router advisory; upgrading to React Router 7 is the fix and is tracked as a breaking-change upgrade.

## Production hardening

Verify all of the following before going live.

**Backend (`backend/.env`)**

1. `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-domain.com`
2. `APP_KEY` generated once and kept secret (rotation invalidates all encrypted cookies/sessions).
3. Strong, unique `DB_PASSWORD`; never `root`.
4. `SESSION_SECURE_COOKIE=true` (auto-enabled in production), `SESSION_ENCRYPT=true`.
5. `SESSION_DOMAIN=.your-domain.com` (leading dot) when frontend and backend are on different subdomains, so the Sanctum cookie is shared.
6. `CORS_ALLOWED_ORIGINS` — comma-separated exact origins; no wildcards, no `localhost`.
7. `SANCTUM_STATEFUL_DOMAINS` — only the frontend hostnames that should receive cookie auth (API-token clients do not belong here).
8. `TRUSTED_PROXIES` — CIDRs of your load balancer/reverse proxy so `Request::isSecure()` and `Request::ip()` report real client values.
9. `BCRYPT_ROUNDS=12` minimum.
10. Deploy pipeline runs `php artisan config:cache`, `route:cache`, `view:cache` (never commit the cached files).

**Frontend**

Serve the `dist/` build behind HTTPS with the same security headers as `index.html`, plus `Cache-Control` immutability on hashed assets.

## Troubleshooting

Real setup failures and their fixes — missing PHP extensions, TLS/cert problems, missing `APP_KEY`, stray `.env` overrides, and more — are documented with symptom/cause/fix and verification commands in [`TROUBLESHOOTING.md`](TROUBLESHOOTING.md).

Further documentation:

- [`docs/api-reference.md`](docs/api-reference.md) — REST API reference
- [`docs/erd.mmd`](docs/erd.mmd) — Mermaid entity-relationship diagram
- [`requirements.md`](requirements.md) / [`requirements.txt`](requirements.txt) — pinned dependency manifest
- [`PUBLISH.txt`](PUBLISH.txt) — publication notes
