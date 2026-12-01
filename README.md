# ECG Question Bank & Examination System

<div align="center">

![Backend language](https://img.shields.io/badge/backend-PHP%208.5-777BB4?logo=php&logoColor=white)
![Frontend](https://img.shields.io/badge/frontend-React%2019%20%2B%20TypeScript-61DAFB?logo=react&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-12.x-FF2D20?logo=laravel&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-blue.svg)
![Status](https://img.shields.io/badge/status-stable-green)

</div>

A question bank and examination system for ECG Training Centre: authors write and
review questions, admins run quizzes for candidates, and candidates sit timed
exams through a browser.

![What this app looks like: the staff sign-in card on the left and a five-role overview on the right](docs/images/readme-login.png)

Two applications, one repository:

```text
backend/   Laravel 12 (PHP 8.5; 8.2.35+) REST API. Auth, RBAC, and business logic.
frontend/  React 19 + TypeScript SPA. Admin console and author/reviewer workspace.
```

The backend serves `/api/v1` and exposes a Laravel health endpoint at `/up`. The
frontend is a Vite dev server on port 3000 that proxies `/api` and `/sanctum` to
the backend.

### Sign-in screens

Staff sign in with their work email and password. Candidates sign in with an email
address and a six-digit access code sent to that address, and they never need an
account.

![Staff sign-in card: email, password, and Log in button](docs/images/screenshot-staff-signin.png)

![Candidate quiz sign-in: email, access code, and Sign in button](docs/images/screenshot-quiz-signin.png)

## Who does what

Five roles, each doing one piece of a recruitment test.

![The five roles in plain words: Superadmin (IT), Examiner, Exam Moderator, Invigilator, Candidate](docs/images/readme-roles.png)

| Role | Does | Sees |
|---|---|---|
| Superadmin (IT) | Creates staff accounts, sets up directorates, job roles and subjects, unlocks and resets accounts. | Organisation structure and account activity. Not test questions. |
| Examiner | Writes multiple-choice and true/false questions for job roles in their own directorate. | Their own questions; only the questions they wrote. |
| Exam Moderator | Reviews and approves questions, builds question sets, invites candidates, runs the directorate's tests. | Every question in their directorate. |
| Invigilator | Supervises the exam room on test day, helps anyone stuck, can give extra time. | The running test session for the candidates in the room. |
| Candidate | Sits the timed test on a computer and sees their mark at the end. | Their own test and result only. |

A directorate is one of ECG's main divisions, such as Customer Service or Information Technology. Each keeps its own questions and tests.

## Prerequisites

- **PHP** 8.5.12+ (8.2.35 / 8.3.36 / 8.4.27 minimum; older releases need 8.2.35+
  to avoid PHP2Shell flaws, CVE-2026-109618/109619) with `mbstring`, `bcmath`,
  `openssl`, `pdo_mysql`, `pdo_sqlite`, `sqlite3`, `curl`, `dom`, `fileinfo`,
  `xml`, `tokenizer`, `zip`. The `redis` extension is optional. Only needed when
  `CACHE_STORE=redis`.
- **Composer** 2.x.
- **Node.js** 22.12+ (Vitest 5 on Node 22) with npm 9+, or the Node 24 toolchain
  in `frontend/package.json`. CI runs Node 22 for Vitest compatibility.
- **MySQL** 8.0+ (or MariaDB 10.5+), or SQLite for a zero-install local run.
- **Redis** 7+ for production cache and sessions; optional locally.
- **Git**.

If `php.ini` needs admin rights to edit, set `PHP_INI_SCAN_DIR=<repo>/tools/php-ini`
before running any PHP, Composer or artisan command.

## Quick start

```bash
git clone https://github.com/tonycondone/ecg-exam-system-v1.2.git
cd ecg-exam-system-v1.2
```

### Backend

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
```

To get one ready-made account per role instead of creating them by hand, run
`php artisan user:create-test-users`. It creates active accounts for Superadmin (IT),
Exam Moderator, Examiner and Invigilator — `test-superadmin@ecg-exam.local`, etc. —
with the password `password`, and the directorates the roles that need one. Candidate is
excluded on purpose: quiz candidates sign in with an emailed code, not an account. Running
it again skips any test user that already exists, so it is safe to repeat.

### Frontend

```bash
cd frontend
npm ci
```

### Test accounts for each role

If you'd rather not create staff accounts by hand, run

```bash
cd backend

php artisan user:create-test-users
```

It creates one active staff account per role — Superadmin (IT), Exam Moderator, Examiner
and Invigilator — at `test-superadmin@ecg-exam.local`, `test-moderator@ecg-exam.local`,
`test-examiner@ecg-exam.local` and `test-invigilator@ecg-exam.local`, all with the
password `password`. It also creates the directorates those roles need and skips any
test user that already exists, so the command is safe to run again.

Candidate is excluded on purpose: quiz candidates sign in with an emailed access code,
not an account, and the app does not create or change accounts into Candidate.

### Run

Two terminal windows:

**Backend**

```bash
cd backend
php artisan serve
```

Starts on `http://127.0.0.1:8000`.

**Frontend (separate terminal)**

```bash
cd frontend
npm run dev
```

Starts on `http://localhost:3000`.

Open `http://localhost:3000`, sign in with the seeded Superadmin (IT) credentials
(`it-admin@ecg-exam.local` / `password`), then enter the six-digit TOTP code from
your authenticator app.First sign-in also forces a password change and 2FA enrolment.

## Inside the app

The Superadmin (IT) console the first time you sign in, showing every accountable
staff member and the recent sign-in activity.

![Admin dashboard: account counts, the sign-in activity chart and the latest account activity](docs/images/readme-dashboard.png)

![Users page: one tab per role, status filters and the full account list](docs/images/readme-users.png)

## Verify

### Backend health

```bash
curl -s -o /dev/null -w "%{http_code}" http://127.0.0.1:8000/up
```

A healthy local backend returns `200`.

### Frontend dev server

```bash
curl -s -o /dev/null -w "%{http_code}" http://localhost:3000
```

A running Vite dev server returns `200` (or `304` for cached assets). Port 3000
is `strictPort` on purpose. If anything else is using it, Vite fails loudly
rather than silently moving to 3001.

## Run the checks

Run the same checks CI runs, locally, before pushing.

### Backend

```bash
cd backend

./vendor/bin/pint            # Auto-fix code style
./vendor/bin/pint --test     # Report issues without fixing (CI mode)

php artisan test             # PHPUnit feature suite (SQLite in-memory, see phpunit.xml)
composer audit               # Dependency audit
```

277 tests / 1359 assertions against in-memory SQLite. `phpunit.xml` pins `SANCTUM_STATEFUL_DOMAINS` to the localhost dev hosts so session tests do not depend on the `.env` on disk.

### Frontend

```bash
cd frontend

npm run lint                 # ESLint — fails on any warning (CI mode)
npx tsc -b                  # TypeScript type-checking only (no build)
npm run test                # Vitest — run once (CI mode)
npm run build               # Type-check + production build into frontend/dist/
npm run preview             # Serve the built dist/ locally
```

### Both at once

```bash
cd tools
./verify.ps1
```

`verify.ps1` runs backend Pint + PHPUnit and frontend ESLint + `tsc -b` + Vitest
+ Vite production build, then the Playwright smoke suite, then prints a
pass/fail table and exits 1 if anything failed. The smoke step starts both dev
servers and needs Chrome plus a migrated backend database. Run it from
anywhere. It locates the repository from its own path.

> `php artisan test` runs against the SQLite in-memory database from `phpunit.xml`.
> CI runs against MySQL + Redis service containers. A green local run is not by
> itself proof CI will be green.

> `php artisan test` runs against the SQLite in-memory database from
> `phpunit.xml`. CI runs against MySQL + Redis service containers. A green local
> run is not by itself proof CI will be green.

## Local `.env` shape

For a zero-install local run, `.env` must be local-shaped:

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

Do not run `php artisan migrate --seed` outside `local`/`testing` environments.
The seeder intentionally does not create bootstrap users or sample data elsewhere.

`php artisan user:create-test-users` lives only in the backend and works with any
database driver (SQLite or MySQL). Use it for local and test setups; it is not a
production bootstrap command. The four test accounts it creates are identical to any
other staff account and can be given real roles or removed from the Users page.

See [backend/README.md](backend/README.md) for the full local `.env` value table
and why each value matters.

## Production

Do not use `php artisan serve` in production. Follow
[backend/README.md](backend/README.md#production-deployment) and
[deploy/DEPLOYMENT.md](deploy/DEPLOYMENT.md) for the full production runbook:
backups, Redis setup, migrations, frontend build, checks and rollback.

## Troubleshooting

Grouped by where things go wrong. Each entry is the symptom first, then the fix.

**No `.env` / wrong `.env` shape**

- **Fresh clone 500s everywhere. "Please provide a valid cache path"**:
  the storage skeleton placeholders are now tracked; make sure `storage` and
  `bootstrap/cache` are writable by the account running the app.
- **Every backend request returns 500: "No application encryption key has been specified"**:
  run `php artisan key:generate`.
- **`.env` was the raw template (placeholder DB, production mode, Redis without phpredis)**:
  use the local `.env` values (SQLite + `CACHE_STORE=file`).
- **Stray `backend/.env.local` silently overrode `.env` when `APP_ENV=local`**:
  Laravel loads `.env.{APP_ENV}`. Rename any stray `.env.local` away.
- **All tests report "warnings" with exit 0**:
  this happens with a missing `backend/.env`. The warnings mask real failures.
  The suite is not actually green. Create `.env` the way CI does
  (`cp .env.example .env; php artisan key:generate`) and rerun.

**Tests**

- **`php artisan test` exits 2 with "tests/Unit not found"**:
  `phpunit.xml` previously declared a `tests/Unit` suite that no longer exists;
  the stale suite was removed. If you still see this, check your local
  `phpunit.xml` has only the `Feature` suite.
- **Session tests fail**:
  the localhost dev hosts are now pinned in `phpunit.xml`, so session tests no
  longer depend on the `.env` on disk. If they fail, make sure `phpunit.xml` still
  contains:
  ```xml
  <env name="SANCTUM_STATEFUL_DOMAINS" value="localhost,localhost:3000,127.0.0.1,127.0.0.1:8000,::1"/>
  ```
- **Pint fails on `QuestionPolicy`**:
  an unused import was removed. Run `./vendor/bin/pint` to auto-fix; the codebase
  is now clean on 201 files.
- **Two tests failed: `Class "App\Policies\AuditLogService" not found`**:
  a missing `use` statement in `QuestionPolicy` was added.
- **Migration used MySQL-only `NOW()`/`CONCAT()` and failed on SQLite tests**:
  the backfills are driver-aware, branching on `getDriverName()`. If you add a new
  migration that uses MySQL functions, branch on the driver name.
- **Backend 422 field error `setError`'d but rendered nowhere**:
  every `setError` target gets a visible `<FormField error=…>` sink, with a test.

**Composer / PHP setup**

- **`composer install` dies on `ext-fileinfo` (and `ext-zip`)**:
  enable both in `php.ini`, or avoid editing `php.ini` altogether by setting
  `PHP_INI_SCAN_DIR=<repo>/tools/php-ini` before any PHP/Composer/artisan command.
- **`composer` or `mysql` not on `PATH`**:
  add their `bin` directories to `PATH`.

**Frontend**

- **No frontend dev server on port 3000**:
  start it: `cd frontend && npm run dev`. Port 3000 is `strictPort`, so if it
  fails with "port already in use", something else is on 3000. Stop that process
  or choose a different approach.
- **npm 11 blocks the `esbuild` postinstall script**:
  this is a warning only. If a build ever fails, run
  `npm install-scripts approve esbuild`.

**Backend server**

- **Backend will not start on port 8000**:
  something is already on 8000, or the previous `artisan serve` did not shut down
  cleanly. On the machine this file was written from, the official PHP built-in
  server (`artisan serve`) occasionally hung the incoming connection on Windows
  rather than refusing it. The symptom was a curl that connected but timed out
  with 0 bytes received. In that case, kill the stale process (look for `artisan
  serve` on port 8000) and restart. The health endpoint is the reliable check:
  ```bash
  curl -s -m 5 -o /dev/null -w "%{http_code}" http://127.0.0.1:8000/up
  ```
  Use a timeout (`-m 5`) so a hung server does not hang your shell.

**Docs**

- **`requirements.md` or `TROUBLESHOOTING.md` referenced but missing**:
  those files were deleted while 10+ files still linked to them; their content is
  now covered by the repo root `README.md`, `backend/README.md`,
  `frontend/README.md` and [deploy/DEPLOYMENT.md](deploy/DEPLOYMENT.md).
- **README claimed Laravel 11 and a required `redis` PHP extension**:
  corrected. The `redis` PHP extension is optional. Only needed when
  `CACHE_STORE=redis`.

## Docs

- [backend/README.md](backend/README.md): backend install, `.env` table,
  migrations, production deployment pointer.
- [deploy/DEPLOYMENT.md](deploy/DEPLOYMENT.md): production nginx + PHP-FPM
  sizing for ~500 concurrent candidates, setup order, pre-exam checklist.
- [deploy/README.md](deploy/README.md): what the deploy package adds and what
  is still unverified.
- [docs/api-reference.md](docs/api-reference.md): API overview. Run
  `php artisan route:list --path=api/v1` for the full route list.
- [SECURITY.md](SECURITY.md): RBAC roles, Sanctum, CSP headers, dependency
  security, vulnerability reporting.
- [PRIVACY.md](PRIVACY.md): what personal data the system collects, every
  third-party service it reaches, retention periods and data-subject rights.
- [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md): dependency and asset license
  inventory.
- [how-to-run.md](how-to-run.md): short pointer to this README.

## License

MIT. See [LICENSE](LICENSE). The ECG name, logo and ECG-supplied content are not
covered by the MIT license; see [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
