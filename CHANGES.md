# CHANGES

This file tracks changes to the ECG Question Bank system. See individual
component CHANGELOGs for detailed version history.

## v.2 (current branch)

Branch `v.2` contains the latest development state with the following notable
changes:

- Updated Laravel to v12.69.3
- Updated PHP requirement to 8.5.12+
- Updated Node.js to 24 LTS / npm to 11
- Updated Vitest to v5.0.5 / Vite to v7.3.7
- Updated all UI5 web components to 2.27.2
- Added `SANCTUM_STATEFUL_DOMAINS` to `phpunit.xml` for session tests
- Removed stale `tests/Unit` suite from `phpunit.xml`
- Fixed `QuestionPolicy` missing `use` statement
- Added local `.env` values documentation in README.md
- Updated `requirements.txt` with pinned dependency versions
- Added troubleshooting section for common issues

## Dependency updates

- `laravel/framework` updated to v12.69.3
- `laravel/sanctum` updated to v4.3.3
- `vitest` updated to v5.0.5
- `vite` updated to v7.3.7
- `typescript` updated to v5.5.0
- All `@ui5/webcomponents` packages updated to v2.27.2

## Known issues resolved

- Fixed `Class "App\Policies\AuditLogService" not found` by adding missing `use`
  statement in `QuestionPolicy`
- Removed stale `tests/Unit` suite declaration from `phpunit.xml`
- Added localhost dev hosts to `SANCTUM_STATEFUL_DOMAINS` in `phpunit.xml`
- Fixed composer install failures on systems without `ext-fileinfo` and `ext-zip`
- Corrected PHP extension requirements documentation
- Updated README with local development `.env` values

## Branch state

Current branch: `v.2`
Previous branch: `main` (pre-v.2 refactor)