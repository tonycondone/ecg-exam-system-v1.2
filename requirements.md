# Requirements — ECG Training Centre Question Bank & Examination System

Everything below was captured from real installs + runs of this repository:
the original install on **2026-10-06** and a full re-verification on
**2026-10-16** (Windows 10 IoT Enterprise LTSC, build 10.0.19044, win32, Git
Bash). Use it to reproduce the same environment. Mistakes hit during setup and
their fixes are in [`TROUBLESHOOTING.md`](TROUBLESHOOTING.md).

> Looking for the plain-text pin list? See [`requirements.txt`](requirements.txt)
> (same versions, `name==version` format, grouped by the package manager that
> installs them — it is **not** a pip file).

---

## 1. Host tooling

| Tool | Required by README | Version verified here | Notes |
| --- | --- | --- | --- |
| PHP (CLI) | 8.2+ | **8.5.11** (NTS Visual C++ 2022 x64) | `C:\Program Files\PHP\8.5.11\nts\x64\php.exe` |
| Composer | 2.x | **2.10.3** | On `PATH` at `C:\ProgramData\ComposerSetup\bin` |
| Node.js | 18+ (20 LTS recommended) | **v24.21.0** | |
| npm | 9+ | **11.19.0** | npm 11 blocks package install scripts by default (TROUBLESHOOTING #9) |
| MySQL Server | 8.0+ (prod) | 8.0.41 present | **Not required for local dev** — the verified local run uses SQLite |
| Redis | 7+ (prod cache/sessions) | *not installed* | Optional — use `CACHE_STORE=file` and `SESSION_DRIVER=file` locally |
| Git | — | 2.54.0 | |

### Required PHP extensions

`composer install`, Laravel runtime and the test suite need:

| Extension | Required for | Status on this machine (2026-10-16) |
| --- | --- | --- |
| `mbstring`, `openssl`, `curl`, `dom`/`xml`, `bcmath` | Laravel framework | ✅ enabled |
| `pdo_mysql` | MySQL connections (prod) | ✅ enabled |
| `fileinfo` | `league/flysystem-local`, `league/mime-type-detection` (blocks `composer install`) | ✅ enabled |
| `zip` | Composer dist package extraction | ✅ enabled |
| `pdo_sqlite` + `sqlite3` | PHPUnit suite + the local SQLite database | ✅ enabled |
| `redis` (phpredis) | Only when `CACHE_STORE=redis` / Redis queue | ❌ not available → keep `CACHE_STORE=file` locally |

`fileinfo`/`zip` used to ship disabled in `php.ini`, which hard-failed
`composer install`. The repo keeps a project-local override for machines where
that is still true — no admin rights needed:

```bash
export PHP_INI_SCAN_DIR="$PWD/tools/php-ini"   # PowerShell: $env:PHP_INI_SCAN_DIR = "$PWD\tools\php-ini"
```

Cosmetic note: this machine's `php.ini` contains a stray `extension=unzip/7z`
line, so every PHP invocation prints `PHP Warning: Unable to load dynamic
library 'unzip/7z'`. It is harmless (no code depends on that extension) and
lives outside this repository. Details: TROUBLESHOOTING #1.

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
composer install --prefer-dist --no-interaction
```

`composer audit` → *No security vulnerability advisories found* (2026-10-16).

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

SAPUI5 / OpenUI5 Web Components (Fiori controls in the SPA shell):

| Package | Locked version |
| --- | --- |
| `@ui5/webcomponents-react` | 2.27.2 (peers pin the rest to `~2.27.0`) |
| `@ui5/webcomponents` | 2.27.2 |
| `@ui5/webcomponents-base` | 2.27.2 |
| `@ui5/webcomponents-fiori` | 2.27.2 |
| `@ui5/webcomponents-icons` | 2.27.2 |

Transitive UI5 packages that must resolve: `@ui5/webcomponents-theming`,
`@ui5/webcomponents-localization`, `@ui5/webcomponents-react-base`, `lit`.

Install:

```bash
cd frontend
npm ci          # or: npm install --no-audit --no-fund
```

`frontend/node_modules` and `backend/vendor` are both present in this
checkout; a clean machine only needs the two install commands above.

---

## 4. Runtime configuration requirements (local development)

`backend/.env` must not be left as the raw `.env.example` copy (the template
is production-shaped: MySQL placeholders, `CACHE_STORE=redis`,
`APP_ENV=production`, `SESSION_SECURE_COOKIE=true`). Verified local values:

| Key | Local value | Why |
| --- | --- | --- |
| `APP_KEY` | generated by `php artisan key:generate` | Missing key = **every request returns 500** |
| `APP_ENV` | `local` | Enables debug output; also enables the demo seeder |
| `APP_DEBUG` | `true` | Shows the actual exception locally |
| `APP_URL` | `http://localhost:8000` | Must match the dev server for Sanctum cookies |
| `DB_CONNECTION` | `sqlite` | Example MySQL credentials do not exist locally |
| `DB_DATABASE` | `database/database.sqlite` | `touch` the file before migrating |
| `CACHE_STORE` | `file` | `redis` needs the phpredis extension + a Redis server |
| `SESSION_DRIVER` | `file` (or `database`) | Works without Redis; needs no table with `file` |
| `QUEUE_CONNECTION` | `sync` | No queued jobs in this release |
| `SESSION_SECURE_COOKIE` | `false` | `true` drops cookies over plain `http://localhost` |
| `SANCTUM_STATEFUL_DOMAINS` | `localhost,localhost:3000,127.0.0.1,127.0.0.1:8000,::1` | SPA cookie auth (the `.env.example` value only lists production domains) |
| `CORS_ALLOWED_ORIGINS` | `http://localhost:3000` | Exact match, no wildcard — frontend origin only |
| `MAIL_MAILER` | `array` | No SMTP needed locally |
| `PASSWORD_BREACH_CHECK` | `false` | Avoids outbound calls to `api.pwnedpasswords.com` offline |

Frontend: `frontend/.env.local` → `VITE_API_BASE_URL=http://127.0.0.1:8000/api/v1`
(no trailing slash). Not needed when the Vite dev proxy is used (the repo's
`vite.config.ts` proxies `/api` and `/sanctum` to `127.0.0.1:8000`, so the
default relative `VITE_API_BASE_URL=/api/v1` works out of the box).

> ⚠️ Laravel loads `.env.{APP_ENV}` *after* `.env`. A stray
> `backend/.env.local` silently overrides `.env` whenever `APP_ENV=local`.
> Keep only `.env` (+ `.env.example`) in `backend/`. See TROUBLESHOOTING #8.

---

## 5. Verification results (all commands re-runnable)

Re-verified **2026-10-16** on a clean dependency install (branch `v.2`):

| Check | Command | Result |
| --- | --- | --- |
| Composer install | `composer install --prefer-dist --no-interaction` (in `backend/`) | ✅ exit 0 |
| Code style | `./vendor/bin/pint --test` (in `backend/`) | ✅ **PASS — 145 files** |
| Backend tests | `php artisan test` | ✅ **156 passed (683 assertions)** |
| Dependency audit | `composer audit` | ✅ no advisories |
| ESLint | `npm run lint` (`--max-warnings 0`) | ✅ exit 0, zero warnings |
| Type check | `npx tsc -b --force` | ✅ exit 0 |
| Unit tests | `npm run test` (Vitest) | ✅ **51 tests / 11 files passed** |
| Production build | `npm run build` | ✅ built in ~50 s |
| Migrations + seed | `php artisan migrate --seed` | ✅ 30 migrations, seeded `it-admin@ecg-exam.local` / `password` |
| Backend server | `php artisan serve --host=127.0.0.1 --port=8000` | ✅ `GET /up` → 200 |
| Frontend dev server | `npm run dev` (port 3000, strict) | ✅ HTTP 200 |
| CSRF + login | `GET /sanctum/csrf-cookie` → `POST /api/v1/login` | ✅ 204 → 200 + 2FA challenge |
| 2FA enrol + verify | `POST /login/two-factor/setup` → `POST /login/two-factor` (TOTP) | ✅ 200 → session |
| Session read | `GET /api/v1/me` (cookie session) | ✅ 200 |
| Temporary-password gate | `GET /api/v1/users` before/after `POST /me/password` | ✅ 403 `password_change_required` → 200 |
| RBAC | `GET /api/v1/questions` as it-admin | ✅ 403 (IT admins never see question content) |
| CORS preflight | `OPTIONS` from `http://localhost:3000` | ✅ 204, `Access-Control-Allow-Origin: http://localhost:3000`, `Allow-Credentials: true` |
| Full UI flow in a browser | headless Chromium on `http://localhost:3000` | ✅ login → 2FA code → IT-admin dashboard with live data; only expected pre-auth `/me` 401s in the console |

CI runs the same backend and frontend checks — see
`.github/workflows/{backend,frontend,ci}.yml`.

---

## 6. Repository notes

- Branch: `v.2`. The repository is its own Git repo (`git status` works).
- `backend/.env`, `backend/database/database.sqlite` and
  `frontend/.env.local` are local artifacts (git-ignored), not source files.
- `backend/storage/framework/{cache,sessions,views}` and `storage/app`
  directory placeholders are tracked so a fresh clone boots (they were missing
  until 2026-10-16 — see TROUBLESHOOTING #15).
