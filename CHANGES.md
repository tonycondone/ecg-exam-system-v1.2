# CHANGES

This file tracks changes to the ECG Question Bank system. See individual
component CHANGELOGs for detailed version history.

## main branch state

The repository is on `main`. The checked-out code is the latest version in this
repo, with Laravel 12, PHP 8.5, Node 24 and Vitest 5 already in place.

- Laravel 12.69.3 (backend)
- PHP 8.5 target, 8.2.35+ minimum
- React 19.3.1, TypeScript 5.5, Vite 7.3.7, Vitest 5.0.5 (frontend)
- All `@ui5/webcomponents` packages at 2.27.2
- `SANCTUM_STATEFUL_DOMAINS` pinned in `phpunit.xml` for session tests
- Stale `tests/Unit` suite removed from `phpunit.xml`
- `QuestionPolicy` missing `use` statement added
- Local `.env` values documented in README and `backend/README.md`
- `requirements.txt` at the repo root with pinned dependency versions
- Vite dev/preview security headers restored in `vite.config.ts` and the committed
  `vite.config.js`
- `node_modules/.vite/` ignored, stale Vitest cache removed from git

## Docker setup and production images

- Added a Docker dev stack (`docker-compose.yml`): backend, queue worker,
  scheduler, MySQL 8, Redis 7 and Mailpit
- Added production images (`docker/production/Dockerfile`): nginx serving the
  built frontend, PHP-FPM app (also runs queue and scheduler), no `.env` baked
  in, runs as `www-data`
- Added `docker-compose.prod.yml` to run the production images on one PC or
  local network (`SITE_HOST`), with its own Mailpit
- Added `API_THROTTLE_PER_MINUTE=600` for exam halls sharing one IP address
- Load tested with 200 simultaneous candidates (0 errors) and an OWASP ZAP
  baseline scan (0 failures); built JS/CSS files now carry the security headers
- Question tables show each question on at most two lines and no longer wrap
  short columns word by word on phones
- Added `docs/docker.md`

## Dependency versions (verified from this machine)

- `laravel/framework` v12.69.3
- `laravel/sanctum` v4.3.3
- `vitest` v5.0.5
- `vite` v7.3.7
- `typescript` v5.5.0 (in `frontend/package.json` / `npx tsc`)
- All `@ui5/webcomponents` packages v2.27.2
- `react` 18.3.1, `react-dom` 18.3.1
- `react-router-dom` 7.18.4
- `@tanstack/react-query` 5.56.0
- `react-hook-form` 7.53.0
- `zod` 4.6.6
- `axios` 1.7.0
- Node 24.21.0, npm 11.19.0 (verified locally); CI runs Node 22

## Known issues resolved

- `Class "App\Policies\AuditLogService" not found` fixed by adding the missing
  `use` statement in `QuestionPolicy`
- Stale `tests/Unit` suite declaration removed from `phpunit.xml`
- Localhost dev hosts added to `SANCTUM_STATEFUL_DOMAINS` in `phpunit.xml`
- Composer install failures on systems without `ext-fileinfo` and `ext-zip`
  documented, with the `PHP_INI_SCAN_DIR` workaround in the READMEs
- PHP extension requirements documentation corrected
- README updated with the local development `.env` values

## Docs refactors

- `requirements.md` and `TROUBLESHOOTING.md` were deleted after becoming stale;
  their content is now covered by the current repo-root and component READMEs,
  `how-to-run.md`, `deploy/DEPLOYMENT.md` and `docs/DEPLOYMENT.md`.
- `docs/DEPLOYMENT.md` and `docs/claude-dev-prompt.md` are intentionally
  excluded from git (see `.gitignore`) because they are working notes rather than
  published repo docs.
- The production nginx + PHP-FPM draft lives in `deploy/`, with `deploy/README.md`
  and `deploy/DEPLOYMENT.md` as the entry points.

## Branch state

Current branch: `main`
