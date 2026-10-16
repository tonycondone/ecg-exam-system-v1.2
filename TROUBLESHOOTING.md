# TROUBLESHOOTING — setup mistakes found while installing & running this repo

Every entry below is a problem that actually occurred while running
`composer install`, `npm install`, the test suites, the dev servers and a full
end-to-end login flow on Windows. Entries #1–#14 happened on **2026-10-06**
during the original build; entries #15–#19 were found on **2026-10-16** during
a full audit of both apps. Each entry has: **symptom → cause → fix → how it
was verified**.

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

**Cause** — `php_fileinfo.dll` ships in the PHP `ext\` directory but the line
`;extension=fileinfo` was still commented out in `php.ini`. `ext-zip` was
disabled too (Composer needs it to extract dist packages).

**Fix**

- *Proper fix (needs admin):* uncomment `extension=fileinfo` and
  `extension=zip` in `php.ini`, restart the shell.
- *Fix used here (no admin rights on `C:\Program Files`):* a project-local
  override directory `tools/php-ini/zz-local-exts.ini` containing those two
  lines, loaded with:

  ```bash
  export PHP_INI_SCAN_DIR="$PWD/tools/php-ini"     # PowerShell: $env:PHP_INI_SCAN_DIR = "$PWD\tools\php-ini"
  ```

  Every PHP-invoking command (composer, artisan, pint, phpunit) should run
  with that variable set **on machines where the extensions are still
  disabled**. On the 2026-10-16 re-check both extensions are enabled in
  `php.ini` system-wide, so the variable is no longer needed here — keep the
  directory for fresh machines.

**Verified** — `php --ini` lists `zz-local-exts.ini`, `php -m` shows
`fileinfo` and `zip`, `composer install` exits 0 (the same install exits 2 with
`ext-fileinfo … missing` when the variable is unset on a disabled machine).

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

**Verified** — `composer config -g --list | grep -E 'disable-tls|secure-http'`.

---

## 3. `composer` / `mysql` are not on `PATH`

**Symptom** — `composer: command not found`, and no `mysql` client in `PATH`
even though MySQL 8.0.41 is installed.

**Fix used**

- Composer: official installer; later `C:\ProgramData\ComposerSetup\bin` was
  added to `PATH` (verified present on 2026-10-16).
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
`backend/app/Services/AuditLogService.php`. Every denied
`view`/`delete`/`approve`/`reject` therefore threw a fatal error instead of
returning 403.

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
`php artisan key:generate` had never been run, so `APP_KEY` was empty.
Encrypted cookies/sessions cannot boot without it.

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

**Fix (local development)** — set the values listed in
[`requirements.md` §4](requirements.md#4-runtime-configuration-requirements-local-development),
then:

```bash
touch backend/database/database.sqlite
php artisan migrate --seed          # 30 migrations + seeded it-admin user
```

**Alternatives** — keep MySQL by creating a real database/user and setting
`DB_*`; keep Redis by installing the phpredis extension **and** a Redis 7
server. For a throwaway local setup use `CACHE_STORE=file` +
`QUEUE_CONNECTION=sync`.

**Verified** — `php artisan migrate --seed` exit 0; `POST /api/v1/login`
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

**Impact here** — none: esbuild resolves its platform binary from an optional
dependency, and `vite build`/`vitest` both succeed. If a build ever fails with
an esbuild binary error, approve it explicitly:

```bash
npm install-scripts approve esbuild      # or: npm install-scripts ls
```

**Verified** — `npx esbuild --version`; `npm run build` exit 0.

---

## 10. README prerequisite drift (`redis` PHP extension, Laravel version)

**Symptom** — the README listed the PHP `redis` extension as a hard
prerequisite, but it is not required unless `CACHE_STORE=redis` is configured,
and no `php_redis.dll` ships with this PHP build. The README also said
"Laravel 11" while `composer.json` requires `laravel/framework: ^12.69`
(12.69.3 installed).

**Fix** — README prerequisites corrected (`redis` optional), and
[`requirements.md`](requirements.md) is the authoritative dependency list.

---

## 11. This project folder is not a Git repository

**Symptom (2026-10-06)** — `git status` / `git diff` showed nothing for
project files, and `git rev-parse --show-toplevel` returned the *home*
directory repo.

**Resolution** — the folder is now a proper repository (branch `v.2`,
`git status` shows project changes). No action needed anymore; listed here
because it blocked commits during the original build.

---

## 12. UI5 (SAPUI5) controls render unstyled, or fetch locale data from a CDN

**Symptom** — after adding `@ui5/webcomponents-react`, the controls appear
but have no Fiori theme (black/unstyled text, no colors), or the console warns
`[LocaleData] Falling back to loading "en" locale data from CDN.`

**Cause** — the library needs three things that are easy to miss:

1. the app root wrapped in `<ThemeProvider>` (the package documents this as
   *required* — it applies the theme, it sets `data-sap-theme`);
2. `import '@ui5/webcomponents/dist/Assets.js'` so theme parameters, i18n
   texts and icon collections load locally;
3. `import '@ui5/webcomponents-react/styles.css'` (then pass
   `staticCssInjected` to `ThemeProvider` so it doesn't inject them again).

**Fix** — all three are wired in `frontend/src/main.tsx` in this repo.

**Verified** — headless Chrome: UI5 elements upgraded, `data-sap-theme` set,
no console errors; `src/components/__tests__/Modal.test.tsx` and
`AppLayout.test.tsx` mount the same components in jsdom.

> Note: when Vitest runs component tests *without* going through `main.tsx`,
> the `[LocaleData] … CDN` line can still appear on stderr. It is a test-harness
> artifact, not the app behavior — the real app loads locale data locally.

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
`Schema::getConnection()->getDriverName()`.

**Lesson** — any migration with a hand-written SQL statement must be checked
against *both* engines the repo actually runs on (MySQL in dev/prod, SQLite in
tests), not just the one you are currently using.

---

## 14. A "working" page hides server-side field errors

**Symptom** — the backend returns `422` with `errors.scheduled_at = [...]`
but the form shows nothing; the user *thinks* the record was created, retries
with the same bad input, nothing changes.

**Cause** — the page mapped incoming 422 field errors via react-hook-form's
`setError('scheduled_at', …)` but the corresponding `<FormField>` never
received/renders `errors.scheduled_at?.message`, so the message was set into
state and rendered nowhere.

**Fix** — pass `error={errors.scheduled_at?.message}` to the `FormField`. The
mapping test now asserts the message is actually visible, and would fail
against the pre-fix code.

**Lesson** — calling `setError` without rendering the error is a silent
debug trap; every reactive `setError` target needs a matching visible sink.

---

## 15. Fresh clone: every request 500s with "Please provide a valid cache path"

*(Found 2026-10-16, full audit.)*

**Symptom** — on a clean clone (after `composer install`, `.env` set up,
migrations run), `GET /up` and all pages return HTTP 500 with an Ignition page
saying:

```
InvalidArgumentException: Please provide a valid cache path.
  in Illuminate\View\Compilers\Compiler.php on line 75
```

**Cause** — the repository never tracked the Laravel storage skeleton:
`backend/storage/framework/sessions`, `backend/storage/framework/views` and
`backend/storage/app` did not exist in a fresh checkout (only
`storage/logs/.gitignore` was tracked). Git cannot track empty directories, so
a clone simply lacks them — and the Blade compiler refuses to start without a
compiled-views directory. The test suite never caught this because
`phpunit.xml` uses `SESSION_DRIVER=array` and does not render views.

**Fix** — create the directories and commit the standard placeholders (the
root `.gitignore` already ignores their *contents*):

```
backend/storage/app/.gitignore
backend/storage/app/public/.gitignore
backend/storage/framework/cache/.gitignore
backend/storage/framework/cache/data/.gitignore
backend/storage/framework/sessions/.gitignore
backend/storage/framework/views/.gitignore
backend/storage/framework/testing/.gitignore
```

Each contains the usual `*` / `!.gitignore` pair. Because the root ignore
rules also match these placeholder files, they had to be added with
`git add -f`.

**Verified** — `GET /up` → 200 immediately after creating them; the full
login/2FA/session flow then ran against the same instance.

---

## 16. `php artisan test` exited 2: test directory `tests/Unit` not found

*(Found 2026-10-16, full audit.)*

**Symptom**

```
PHPUnit 11.5.57 by Sebastian Bergmann and contributors.
Test directory "C:\...\backend\tests/Unit" not found
TEST_EXIT=2
```

**Cause** — `backend/phpunit.xml` declared two suites, `Unit` and `Feature`,
but only `tests/Feature` exists (the Unit suite was emptied at some point and
the directory removed). PHPUnit treats a missing suite directory as a fatal
configuration error, so `php artisan test` — and CI — could not run at all.

**Fix** — drop the stale `<testsuite name="Unit">` block from `phpunit.xml`;
the Feature suite is the project's convention (33 feature test files).

**Verified** — `php artisan test` → 156 passed (683 assertions).

---

## 17. Tests reported "156 warnings" instead of results — missing `backend/.env`

*(Found 2026-10-16, full audit.)*

**Symptom** — `php artisan test` ended with

```
file_get_contents(C:\...\backend\.env): Failed to open stream
Tests: 156 warnings (683 assertions)
```

— every single test a "warning", exit code 0 (so CI would happily pass while
testing nothing), and after creating `.env` the *same* suite suddenly showed
5 real failures.

**Cause** — phpdotenv reads `.env` during application boot inside each test;
with the file absent, PHPUnit's error handler turns the PHP warning into a
per-test warning **and aborts the test at that point**, so no assertions run.
The warnings were masking genuine failures underneath.

**Fix** — create `backend/.env` the same way CI does
(`cp .env.example .env`, then adjust for local development — see
requirements.md §4). Tests should never depend on the file's absence.

**Verified** — with `.env` present: 156/156 results are real (5 real failures
surfaced, then fixed — see #18).

---

## 18. Production `.env.example` values broke session tests (5 failures)

*(Found 2026-10-16, full audit.)*

**Symptom**

```
FAIL Tests\Feature\SessionRevocationTest
  signing in stamps the session with the current version  → Failed asserting that null is identical to 0
  an it admin password reset signs the user out everywhere → Expected 401 but received 200
  ... (5 of 6 tests)
```

Reproduced only when `backend/.env` existed and contained the line from
`.env.example`:

```
SANCTUM_STATEFUL_DOMAINS=your-domain.com,admin.your-domain.com
```

**Cause** — the tests simulate the SPA origin with a
`Referer: http://localhost` header. Sanctum only runs the stateful (cookie +
session) middleware chain for hosts listed in `sanctum.stateful`; with the
production template value loaded, `localhost` is not stateful, requests carry
no session at all, and `EnsureSessionIsCurrent` skips its stamping/revocation
checks. `phpunit.xml` did not pin the variable, so the tests' behaviour
depended on whatever `SANCTUM_STATEFUL_DOMAINS` happened to be in `.env` —
and CI (`cp .env.example .env` before the suite) hits exactly the same trap.

**Fix** — pin the stateful domains in `backend/phpunit.xml`:

```xml
<env name="SANCTUM_STATEFUL_DOMAINS" value="localhost,localhost:3000,127.0.0.1,127.0.0.1:8000,::1"/>
```

PHPUnit `<env>` values are applied before `.env` is loaded and phpdotenv is
immutable, so the pinned value always wins for the test process — locally and
in CI — without changing production configuration.

**Verified** — `.env` with the template line: 5/6 SessionRevocation tests
fail, both alone and combined with a `CORS_ALLOWED_ORIGINS` line; with the
phpunit.xml pin: **156/156 pass** with that same `.env` present.

---

## 19. Pint failed on 145 files: line endings + docblock rules

*(Found 2026-10-16, full audit.)*

**Symptom** — `./vendor/bin/pint --test` →
`FAIL 145 files, 145 style issues`, mostly
`line_ending` plus `align_multiline_comment`, `phpdoc_line_span`,
`phpdoc_summary`.

**Cause** — the working tree held CRLF line endings (Windows checkout without
`core.autocrlf` normalisation for these files) and docblocks that predate the
rules already configured in `pint.json`. CI runs `pint --test`, so this fails
the backend workflow.

**Fix** — `./vendor/bin/pint` (auto-fix; it rewrites files to LF and applies
the configured phpdoc rules), then re-check.

**Verified** — `./vendor/bin/pint --test` → `PASS … 145 files`, exit 0, and
the full test suite still passes afterwards (156/156).

---

## Re-running everything from scratch

```bash
# 1. PHP extensions for this repo (only if fileinfo/zip are disabled; see #1)
export PHP_INI_SCAN_DIR="$PWD/tools/php-ini"

# 2. Backend deps + env + DB
cd backend
composer install --prefer-dist --no-interaction
cp .env.example .env                      # then apply the local values from requirements.md §4
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=8000     # terminal 1

# 3. Frontend (terminal 2)
cd frontend
npm ci
npm run dev                               # http://localhost:3000, proxies /api to :8000

# 4. Full check pipeline (terminal 3)
cd backend && ./vendor/bin/pint --test && php artisan test
cd frontend && npm run lint && npx tsc -b && npm run test && npm run build
```

Login after the seed: `it-admin@ecg-exam.local` / `password`
(must change password + enrol the authenticator on first sign-in).
