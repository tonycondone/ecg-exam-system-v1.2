# TROUBLESHOOTING — setup mistakes found while installing & running this repo

Every entry below is a problem that actually occurred on **2026-10-06** while
running `composer install`, `npm install`, the test suites and both dev servers
on Windows. Each entry has: **symptom → cause → fix → how it was verified**.

Environment and exact versions: [`requirements.md`](requirements.md).
Quick reference table: [`README.md`](README.md#setup-mistakes-quick-reference).

---

## 1. `composer install` aborted: `ext-fileinfo` missing

**Symptom**

```
league/flysystem-local 3.35.3 requires ext-fileinfo * -> it is missing from your system.
league/mime-type-detection 1.17.0 requires ext-fileinfo * -> it is missing from your system.
Your lock file does not contain a compatible set of packages.
```

**Cause** — `php_fileinfo.dll` ships in `C:\Program Files\PHP\current\ext\`
but the line `;extension=fileinfo` was still commented out in `php.ini`.
`ext-zip` was disabled too (Composer needs it to extract dist packages).

**Fix**

- *Proper fix (needs admin):* uncomment `extension=fileinfo` and
  `extension=zip` in `php.ini`, restart the shell.
- *Fix used here (no admin rights on `C:\Program Files`):* a project-local
  override directory `tools/php-ini/zz-local-exts.ini` containing those two
  lines, loaded with:

  ```bash
  export PHP_INI_SCAN_DIR="$PWD/tools/php-ini"     # PowerShell: $env:PHP_INI_SCAN_DIR = "$PWD\tools\php-ini"
  ```

  Every PHP-invoking command (composer, artisan, pint, phpunit, the setup and
  start scripts) should run with that variable set.

  **Verified scope of the requirement (re-tested without the variable):**
  `composer install` fails outright (platform check on `ext-fileinfo`), while
  `./vendor/bin/pint --test`, `php artisan test` (42 passed) and
  `php artisan about` all still pass — `fileinfo`/`zip` are load-bearing for
  Composer, and for MIME-type detection at runtime (this app has no file-upload
  endpoints).

**Verified** — `php --ini` lists `zz-local-exts.ini`, `php -m` shows
`fileinfo` and `zip`, `composer install` exits 0 (the same install exits 2 with
`ext-fileinfo … missing` when the variable is unset).

---

## 2. Composer: "SSL/TLS protection disabled" + `curl error 60`

**Symptom**

```
You are running Composer with SSL/TLS protection disabled.
https://repo.packagist.org could not be fully loaded (curl error 60 while
downloading https://repo.packagist.org/packages.json: SSL certificate OpenSSL
verify result: self-signed certificate in certificate chain (19)),
package information was loaded from the local cache and may be out of date
```

**Cause** — two separate problems:

1. The **global** Composer config `%APPDATA%\Composer\config.json` contained
   `"disable-tls": true` and `"secure-http": false` (an insecure setting, also
   a security risk).
2. This network intercepts HTTPS with a **self-signed certificate**, so even
   with TLS enabled Composer would fail certificate verification unless the CA
   is trusted.

**Fix**

```bash
composer config -g -- unset disable-tls      # re-enable TLS
composer config -g -- unset secure-http      # require https again
composer config -g cafile "C:/path/to/corp-ca-bundle.pem"   # if a proxy signs certs
```

Install still succeeded here only because the packages were already in the
local Composer cache (`C:/Users/tonyc/AppData/Local/Composer`) — **on a fresh
machine this would have failed outright.**

**Verified** — `composer config -g --list | grep -E 'disable-tls|secure-http'`.

---

## 3. `composer` / `mysql` are not on `PATH`

**Symptom** — `composer: command not found`, and no `mysql` client in `PATH`
even though MySQL 8.0.41 is installed and listening on `:3306`.

**Fix used**

- Composer: downloaded the official installer and kept `composer.phar` at the
  repository root, invoked as `php composer.phar …` from `backend/`.
- MySQL: full path `"C:/Program Files/MySQL/MySQL Server 8.0/bin/mysql.exe"`.

**Proper fix** — add Composer's and MySQL's `bin` directories to `PATH` and
reopen the shell.

---

## 4. Laravel Pint style check failed (exit 1)

**Symptom**

```
FAIL  125 files, 1 style issue
⨯ app\Policies\QuestionPolicy.php  unary_operator_spaces, no_unused_imports,
                                   not_operator_with_successor_space
```

**Cause** — `app/Policies/QuestionPolicy.php` imported
`Illuminate\Auth\Access\AuthorizationException` without ever using it (plus the
spacing violations that followed from that edit).

**Fix** — `./vendor/bin/pint` (auto-fix), then re-check.

**Verified** — `./vendor/bin/pint --test` → `PASS … 125 files`, exit 0.

---

## 5. PHPUnit: `Class "App\Policies\AuditLogService" not found` (2 failures)

**Symptom**

```
Class "App\Policies\AuditLogService" not found
  at tests/Feature/QuestionWorkflowTest.php:222
Tests: 2 failed, 40 passed (143 assertions)
```

**Cause** — `QuestionPolicy::auditFailed()` called `AuditLogService::…` with no
`use` statement, so PHP resolved it to the non-existent
`App\Policies\AuditLogService`. The real class is
`backend/app/Services/AuditLogService.php` (`App\Services\AuditLogService`).
Every denied `view`/`delete`/`approve`/`reject` therefore threw a fatal error
instead of returning 403.

**Fix** — added `use App\Services\AuditLogService;` to
`backend/app/Policies/QuestionPolicy.php` (and dropped the unused import,
which also resolved #4).

**Verified** — `php artisan test` → **42 passed (146 assertions)**.

---

## 6. Every backend request returned HTTP 500 (no `APP_KEY`)

**Symptom** — `/`, `/sanctum/csrf-cookie`, `/api/v1/login` … all `500`, empty
body; `storage/logs/laravel.log`:

```
production.ERROR: No application encryption key has been specified.
```

**Cause** — `backend/.env` was copied from `.env.example`, but
`php artisan key:generate` (step 2 of `setup-backend.ps1`) had never been run,
so `APP_KEY` was empty. Encrypted cookies/sessions cannot boot without it.

**Fix**

```bash
cd backend
php artisan key:generate --force
```

**Verified** — `grep '^APP_KEY=base64:' backend/.env` matches; login returns 200.

---

## 7. `.env` was still the untouched template (placeholder DB, production mode, Redis)

**Symptom** — after fixing #6, requests still failed: MySQL rejected the
credentials (`ERROR 1045: Access denied for user 'ecg_exam_user'@'localhost'`),
`APP_ENV=production` + `APP_DEBUG=false` hid the errors, and `CACHE_STORE=redis`
/ `REDIS_CLIENT=phpredis` cannot work because the **phpredis extension is not
installed** and no Redis server is listening.

**Cause** — `.env` was a byte-for-byte copy of `.env.example`
(`APP_URL=https://your-domain.com`, `DB_PASSWORD=CHANGE_ME_TO_A_STRONG_PASSWORD`,
`DB_USERNAME=ecg_exam_user` — none of which exist on this machine).

**Fix (local development)** — original backed up to `backend/.env.bak-codebuff`,
then:

| Key | New value |
| --- | --- |
| `APP_ENV` | `local` |
| `APP_DEBUG` | `true` |
| `APP_URL` | `http://localhost:8000` |
| `DB_CONNECTION` | `sqlite` |
| `DB_DATABASE` | `C:/Users/…/backend/database/database.sqlite` (forward slashes) |
| `CACHE_STORE` | `file` (instead of `redis`) |
| `SESSION_SECURE_COOKIE` | `false` (secure cookies are dropped over plain `http`) |
| `SANCTUM_STATEFUL_DOMAINS` | `localhost:3000,localhost:8000` |
| `CORS_ALLOWED_ORIGINS` | `http://localhost:3000` |

Then:

```bash
touch backend/database/database.sqlite
php artisan migrate --seed --force     # 20 migrations + seeded it-admin user
```

**Alternatives** — keep MySQL by creating a real database/user and setting
`DB_*`; keep Redis by installing the phpredis extension **and** a Redis 7
server. For a throwaway local setup the README already allows
`CACHE_STORE=array` + `QUEUE_CONNECTION=sync`.

**Verified** — `php artisan migrate --seed --force` exit 0; `POST /api/v1/login`
→ 200.

---

## 8. Stray `backend/.env.local` silently overrode `.env`

**Symptom** — right after `key:generate` and the config changes, requests went
back to `No application encryption key has been specified`, and `php artisan
about` still reported `Environment: production`, `Database: mysql`,
`Cache: redis` — i.e. **none** of the `.env` edits took effect.

**Cause** — Laravel loads `.env.{APP_ENV}` *in addition to* `.env` (bootstrap
`LoadEnvironmentVariables`). With `APP_ENV=local` it also loaded
`backend/.env.local`, a stray byte-identical copy of `.env.example`
(`APP_ENV=production`, `APP_KEY=` empty, MySQL/Redis settings) that overrode
everything. `.env.local` is a *Vite* convention; Laravel does not normally use
that file name, so it looks harmless — it is not.

**Fix** — verified identical first (`cmp .env.local .env.example`), then
renamed to `backend/.env.local.bak-codebuff`.

**Rule** — keep only `.env` (and `.env.example`) in `backend/`. If you do want
per-environment overrides, name them `.env.production`, `.env.testing`, … and
know that they win over `.env`.

**Verified** — `php artisan about` now shows `Environment: local`,
`Database: sqlite`, `Cache: file`; API returns 200.

---

## 9. npm 11 blocked the `esbuild` install script (warning only)

**Symptom**

```
npm warn install-scripts 1 package has install scripts not yet covered by allowScripts:
npm warn install-scripts   esbuild@0.21.5 (postinstall: node install.js)
```

**Cause** — npm 11 no longer runs package lifecycle scripts unless they are
approved.

**Impact here** — none: esbuild 0.21.5 resolves its platform binary from an
optional dependency, and `vite build`/`vitest` both succeeded. If a build ever
fails with an esbuild binary error, approve it explicitly:

```bash
npm install-scripts approve esbuild      # or: npm install-scripts ls
```

**Verified** — `npx esbuild --version` → `0.21.5`; `npm run build` exit 0.

---

## 10. README prerequisite drift (`redis` PHP extension, Laravel version)

**Symptom** — the README lists the PHP `redis` extension as a hard
prerequisite, but it is not required unless `CACHE_STORE=redis` (or a Redis
queue/cache driver) is configured, and no `php_redis.dll` ships with this PHP
build. The README also says "Laravel 11" while `composer.json` requires
`laravel/framework: ^12.69` (12.69.3 installed).

**Fix** — README prerequisites updated: `redis` marked optional, and
[`requirements.md`](requirements.md) added as the authoritative dependency list.

---

## 11. This project folder is not a Git repository

**Symptom** — `git status` / `git diff` show nothing for project files, and
`git rev-parse --show-toplevel` returns `C:/Users/tonyc` (the *home* directory
repo, which tracks two unrelated files).

**Impact** — you cannot diff, stage or commit project changes here until the
folder is initialised (`git init`) or cloned properly. No commits were made
during this run for that reason.

---

## 12. UI5 (SAPUI5) controls render unstyled, or fetch locale data from a CDN

**Symptom** — after adding `@ui5/webcomponents-react`, the controls appear
but have no Fiori theme (black/unstyled text, no colors), or the console
warns `[LocaleData] Falling back to loading "en" locale data from CDN.`

**Cause** — the library needs three things that are easy to miss:

1. the app root wrapped in `<ThemeProvider>` (the package documents this as
   *required* — it applies the theme, it sets `data-sap-theme`);
2. `import '@ui5/webcomponents/dist/Assets.js'` so theme parameters, i18n
texts and icon collections load locally;
3. `import '@ui5/webcomponents-react/styles.css'` (then pass
   `staticCssInjected` to `ThemeProvider` so it doesn't inject them again).

**Fix** — all three are wired in `frontend/src/main.tsx` in this repo.

**Verified** — headless Chrome on a probe page: `<ui5-dialog open>` and
`<ui5-panel>` upgraded, `data-sap-theme="sap_horizon"` present, no console
errors; `src/components/__tests__/Modal.test.tsx` mounts the same components
in jsdom.

---

## Re-running everything from scratch

```bash
# 1. PHP extensions for this repo (no admin needed)
export PHP_INI_SCAN_DIR="$PWD/tools/php-ini"

# 2. Backend deps + env + DB
cd backend
php ../composer.phar install --prefer-dist --no-interaction
php artisan key:generate --force          # skip if APP_KEY is already set
touch database/database.sqlite
php artisan migrate --seed --force
php artisan serve --host=127.0.0.1 --port=8000

# 3. Frontend (second terminal)
cd frontend
npm install --no-audit --no-fund
cp .env.example .env.local                # set VITE_API_BASE_URL=http://127.0.0.1:8000/api/v1
npm run dev -- --port=3000

# 4. Full check pipeline (PowerShell, repo root)
$env:PHP_INI_SCAN_DIR = "$PWD\tools\php-ini"
.\run-ci.ps1
```

Login after the seed: `it-admin@ecg-exam.local` / `password`.

---

## 13. Migration fails on test runs: `no such function: NOW` (SQLite)

**Symptom** — PHPUnit (SQLite in-memory) fails during `migrate:fresh` with
`SQLSTATE[HY000]: General error: 1 no such function: NOW`, while the same
migration runs fine against MySQL.

**Cause** — a raw `DB::statement()` backfill inside a migration used the
MySQL-only `NOW()`/`CONCAT()` functions. SQLite (what `phpunit.xml` points
at) has neither; it exposes `CURRENT_TIMESTAMP` and string concatenation
via `||` instead.

**Fix** — write driver-aware backfills, branching on
`Schema::getConnection()->getDriverName()`. The cohorts data migration
(`2024_01_01_000022_create_cohorts_table.php`) carries both variants.

**Lesson** — any migration with a hand-written SQL statement must be
checked against *both* engines the repo actually runs on (MySQL in dev/prod,
SQLite in tests), not just the one you are currently using.

---

## 14. A "working" page hides server-side field errors

**Symptom** — the backend returns `422` with `errors.scheduled_at = [...]`
but the form shows nothing; Zhang *thinks* the exam was created, retries with
the same bad date, nothing changes.

**Cause** — `NewExamPage` mapped incoming 422 field errors via react-hook-form's
`setError('scheduled_at', …)` but the corresponding `<FormField>` for
`scheduled_at` never received/renders `errors.scheduled_at?.message`, so the
message was set into state and rendered nowhere.

**Fix** — pass `error={errors.scheduled_at?.message}` to the `FormField` for
`scheduled_at`. The mapping test
(`src/pages/__tests__/NewExamPage.test.tsx > "maps backend 422 field errors
back onto the form"`) now asserts the message is actually visible, and would
fail against the pre-fix code.

**Lesson** — calling `setError` without rendering the error is a silent
debug trap; every reactive `setError` target needs a matching visible sink.
