# Requirements — ECG Training Centre Question Bank & Examination System

Everything below was captured from a real install + run of this repository on
**2026-10-06** (Windows 10 IoT Enterprise LTSC, build 10.0.19044, win32, Git Bash). Use it to reproduce the same
environment. Mistakes hit during that run and their fixes are in
[`TROUBLESHOOTING.md`](TROUBLESHOOTING.md).

> Looking for the plain-text pin list? See [`requirements.txt`](requirements.txt)
> (same versions, `name==version` format, grouped by the package manager that
> installs them — it is **not** a pip file).

---

## 1. Host tooling

| Tool | Required by README | Version verified here | Notes |
| --- | --- | --- | --- |
| PHP (CLI) | 8.2+ | **8.5.11** (NTS Visual C++ 2022 x64) | `C:\Program Files\PHP\current\php.exe` |
| Composer | 2.x | **2.10.3** (2026-08-27) | Not on `PATH` here — run as `php composer.phar` from the repo root |
| Node.js | 18+ (20 LTS recommended) | **v24.21.0** | |
| npm | 9+ | **11.19.0** | npm 11 blocks package install scripts by default (see TROUBLESHOOTING #9) |
| MySQL Server | 8.0+ | **8.0.41** (listening on `127.0.0.1:3306`) | Optional for local dev if you use SQLite |
| Redis | 7+ | *not installed* | Optional — use `CACHE_STORE=file`/`array` and `QUEUE_CONNECTION=sync`/`database` |
| Git | — | **2.54.0.windows.1** | Only needed if Composer falls back to source installs |

### Required PHP extensions

`composer install`, Laravel runtime and the test suite need:

| Extension | Required for | Status on this machine |
| --- | --- | --- |
| `mbstring`, `openssl`, `curl`, `dom`/`xml`, `bcmath` | Laravel framework | ✅ enabled in `php.ini` |
| `pdo_mysql` | MySQL connections | ✅ enabled |
| **`fileinfo`** | `league/flysystem-local`, `league/mime-type-detection` (blocks `composer install`) | ⚠️ present but **disabled** — loaded via `tools/php-ini/zz-local-exts.ini` |
| **`zip`** | Composer dist package extraction | ⚠️ present but **disabled** — same workaround |
| `pdo_sqlite` + `sqlite3` | PHPUnit suite + the local SQLite database | ✅ enabled |
| `redis` (phpredis) | Only when `CACHE_STORE=redis` / Redis queue | ❌ not available on this PHP build → set `CACHE_STORE=file` |

Because `C:\Program Files\PHP\current\php.ini` needs admin rights to edit, the
repo ships a project-local override:

```bash
export PHP_INI_SCAN_DIR="$PWD/tools/php-ini"   # PowerShell: $env:PHP_INI_SCAN_DIR = "$PWD\tools\php-ini"
```

The variable is **required for `composer install`** (Composer hard-fails on
the missing platform package) and for any runtime code path that detects MIME
types — this app has no file-upload endpoints, so that path does not occur.
Re-checked without the variable: `pint --test`, `php artisan test` (42 passed)
and `php artisan about` all still pass, i.e. `fileinfo`/`zip` are only
load-bearing for Composer. Set it anyway (or enable the extensions
system-wide) so installs and any future MIME-using code keep working.
Details: TROUBLESHOOTING #1.

---

## 2. Backend dependencies (from `backend/composer.lock`)

Direct requirements:

| Package | Locked version |
| --- | --- |
| `laravel/framework` | 12.69.3 |
| `laravel/sanctum` | 4.3.3 |
| `laravel/tinker` | 2.11.1 |
| `phpunit/phpunit` (dev) | 11.5.57 |
| `laravel/pint` (dev) | 1.32.1 |
| `fakerphp/faker` (dev) | 1.24.1 |
| `mockery/mockery` (dev) | 1.6.15 |
| `nunomaduro/collision` (dev) | 8.9.5 |
| `spatie/laravel-ignition` (dev) | 2.12.0 |

Install:

```bash
cd backend
php ../composer.phar install --prefer-dist --no-interaction
```

---

## 3. Frontend dependencies (from `frontend/package-lock.json`)

Runtime:

| Package | Locked version |
| --- | --- |
| `react` / `react-dom` | 18.3.1 |
| `react-router-dom` | 6.30.6 |
| `@tanstack/react-query` | 5.104.1 |
| `react-hook-form` | 7.89.0 |
| `@hookform/resolvers` | 3.10.0 |
| `zod` | 3.25.76 |
| `axios` | 1.20.0 |

Toolchain:

| Package | Locked version |
| --- | --- |
| `typescript` | 5.9.3 |
| `vite` | 5.4.21 |
| `@vitejs/plugin-react` | 4.7.0 |
| `vitest` | 2.1.9 |
| `eslint` | 8.57.1 (+ `@typescript-eslint/*` 8.71.1) |
| `tailwindcss` | 3.4.19 (+ `autoprefixer` 10.6.1, `postcss` 8.5.29) |
| `jsdom` | 25.0.1 |
| `@testing-library/react` | 16.3.3 |

SAPUI5 / OpenUI5 Web Components (added for the Fiori controls):

| Package | Locked version |
| --- | --- |
| `@ui5/webcomponents-react` | 2.27.2 (peers pin the rest to `~2.27.0`) |
| `@ui5/webcomponents` | 2.27.2 |
| `@ui5/webcomponents-base` | 2.27.2 |
| `@ui5/webcomponents-fiori` | 2.27.2 |
| `@ui5/webcomponents-icons` | 2.27.2 |

Transitive UI5 packages that must resolve: `@ui5/webcomponents-theming`
(theme parameters), `@ui5/webcomponents-localization` (CLDR),
`@ui5/webcomponents-react-base`, `lit` (UI5's rendering runtime).

Install:

```bash
cd frontend
npm install --no-audit --no-fund
```

---

## 4. Runtime configuration requirements (local development)

`backend/.env` must not be left as the raw `.env.example` copy. Verified local
values (the original file is backed up as `backend/.env.bak-codebuff`):

| Key | Local value | Why |
| --- | --- | --- |
| `APP_KEY` | generated by `php artisan key:generate` | Missing key = **every request returns 500** |
| `APP_ENV` | `local` | Enables debug output + `.env.local`-style overrides |
| `APP_DEBUG` | `true` | Shows the actual exception locally |
| `APP_URL` | `http://localhost:8000` | Must match the dev server for Sanctum cookies |
| `DB_CONNECTION` | `sqlite` (or `mysql` + real credentials) | Example credentials (`ecg_exam_user` / `CHANGE_ME_…`) do not exist |
| `DB_DATABASE` | `C:/Users/…/backend/database/database.sqlite` | Windows path with **forward slashes** |
| `CACHE_STORE` | `file` | `redis` requires the missing phpredis extension + a Redis server |
| `SESSION_DRIVER` | `database` | Needs the migrated `sessions` table |
| `QUEUE_CONNECTION` | `database` | Needs the migrated `jobs` table |
| `SESSION_SECURE_COOKIE` | `false` | `true` breaks cookies over plain `http://localhost` |
| `SANCTUM_STATEFUL_DOMAINS` | `localhost:3000,localhost:8000` | SPA cookie auth |
| `CORS_ALLOWED_ORIGINS` | `http://localhost:3000` | Exact match, no wildcard — frontend origin only |

Frontend: `frontend/.env.local` → `VITE_API_BASE_URL=http://127.0.0.1:8000/api/v1`
(no trailing slash).

> ⚠️ Laravel loads `.env.{APP_ENV}` *after* `.env`. A leftover
> `backend/.env.local` (a byte-identical copy of `.env.example`) silently
> overrode every setting when `APP_ENV=local`. It is now
> `backend/.env.local.bak-codebuff`. See TROUBLESHOOTING #8.

---

## 5. Verification results (all commands re-runnable)

| Check | Command | Result |
| --- | --- | --- |
| Composer install | `php composer.phar install` (in `backend/`) | ✅ exit 0 |
| Code style | `./vendor/bin/pint --test` (in `backend/`) | ✅ PASS — 125 files |
| Backend tests | `php artisan test` | ✅ **75 passed** (259 assertions) — incl. `CohortExamVisibilityTest` (8 tests) |
| ESLint | `npm run lint -- --max-warnings 0` | ✅ exit 0 |
| Type check | `npx tsc -b` | ✅ exit 0 |
| Unit tests | `npm run test -- --run` | ✅ 24 tests / 6 files passed (incl. `ExamsPage` 6, `NewExamPage` 3) |
| Production build | `npm run build` | ✅ built in ~46 s (5 chunks) — last verified run 46.72 s |
| Migrations + seed | `php artisan migrate --seed --force` | ✅ 20 migrations, seeded `it-admin@ecg-exam.local` / `password` |
| Backend server | `php artisan serve --host=127.0.0.1 --port=8000` | ✅ running |
| Frontend dev server | `npm run dev -- --port=3000` | ✅ running, HTTP 200 |
| API login | `POST /api/v1/login` | ✅ 200 + token |
| API auth read | `GET /api/v1/me` (Bearer) | ✅ 200 |
| API collection | `GET /api/v1/questions` (Bearer) | ✅ 200 |
| CORS preflight | `OPTIONS /api/v1/questions` from `http://localhost:3000` | ✅ 204, `Access-Control-Allow-Origin: http://localhost:3000`, `Allow-Credentials: true` |
| UI5 in a real browser | headless Chrome on a probe page + on `/login` | ✅ `ui5-dialog`/`ui5-panel` upgraded, `data-sap-theme="sap_horizon"` set by `ThemeProvider`, zero console errors |

One-shot local CI (both apps):

```powershell
# from the repository root, PowerShell
$env:PHP_INI_SCAN_DIR = "$PWD\tools\php-ini"
.\run-ci.ps1
```

---

## 6. Repository notes

- The project directory is **not** its own Git repository on this machine
  (`git rev-parse --show-toplevel` resolves to `C:/Users/tonyc`), so `git status`
  will not show project changes.
- `composer.phar` (repo root) and `backend/.env.bak-codebuff`,
  `backend/.env.local.bak-codebuff` are local artifacts, not source files.
- `backend/database/database.sqlite` is the local database (git-ignored).
