# Refactor log

Working notes for the untangle/upgrade campaign. Keep this append-only: new
entries at the bottom, and record *why* a decision was made, not just what.

## Ground rules

- No pushes. Local commits on a branch only.
- Frozen unless explicitly reopened: `/api/v1` request/response shapes, DB
  schema and migrations, auth/2FA flows.
- `@sakaniui/react` and its trial screen are frozen and excluded from the
  audit until the dependency pass is done (see D4).
- Intended behaviour must match the pre-refactor baseline except for bugs a
  structural fix incidentally removes; every such removal gets an entry here.

## Phase 0 — baseline

- Branch: `refactor/baseline`, created from the pre-refactor snapshot commit
  `47acdb3` ("Upgrade to React 19 and add a SakaniUI trial screen"). The repo
  was on a detached HEAD, so that commit had no branch; it does now.
- Deliberately not committed: `docs/ECG Exam System — Roles and what they do (2).pdf`
  (untracked, not produced by this work).

| Check | Command | Result |
| --- | --- | --- |
| Types | `cd frontend && npx tsc -b` | exit 0 |
| Lint | `cd frontend && npm run lint` | exit 0, `--max-warnings 0` |
| Frontend tests | `cd frontend && npm run test` | 19 files, **109 tests**, exit 0 |
| Frontend build | `cd frontend && npm run build` | exit 0, main chunk 820.37 kB (212.87 kB gzip) |
| Backend tests | `cd backend && php artisan test` | **285 tests, 1433 assertions**, exit 0 |

Baseline size for reference: `frontend/src` 14,429 LOC (`pages/` 8,820,
`features/` 1,683, `components/` 1,189), `backend/app` 9,267 LOC,
`backend/tests` 6,235 LOC.

## Decisions

- **D1 — Baseline before structure.** Commit the working tree first so a bad
  structural change is one `git revert` away, and so "what did the refactor
  change" stays answerable.
- **D2 — Backend tests are environment-independent.** `backend/phpunit.xml`
  pins `DB_CONNECTION=sqlite` / `DB_DATABASE=:memory:`, so the 285 backend
  tests run regardless of the local MySQL state. Frontend tests use jsdom.
- **D3 — Browser smoke added, with a stubbed API.** The local MySQL at
  127.0.0.1:3306 rejects `ecg_exam_user` with the password in `backend/.env`,
  and `root` rejects empty/`root`/`password`, so the dev API cannot
  authenticate (`/sanctum/csrf-cookie` returns 500) and cannot be repaired from
  here. `frontend/e2e/app.smoke.ts` therefore answers every `/api/v1/*` call
  itself. `npm run smoke` covers `/dashboard`, `/questions` and
  `/design-trial` plus the no-font-leak rule, runs on the installed Chrome
  (channel, no browser download), and starts the dev server if needed.
  Test discovery is split by suffix: Vitest owns `**/*.test.*`
  (`include` pinned in both vite configs), Playwright owns `e2e/**/*.smoke.ts`.
  Limitation: the smoke proves "it mounts and renders", not "the data is
  right" — real API behaviour is still only covered by the backend tests.
- **D4 — SakaniUI trial frozen, not deleted.** Its dependency sits in
  `package.json` alongside the upgrades, so removal would muddy the dependency
  pass. It is excluded from the audit; the route, page, stylesheet and
  dependency come out before structural work if adoption stays undecided.

## Audit seeds (found while measuring the baseline; Phase 2 confirms or drops them)

- Duplicated CSP: `frontend/vite.config.js` **and** `frontend/vite.config.ts`
  both define it (only one is loaded), plus
  `deploy/nginx/ecg-exam-security-headers.conf` and
  `docker/production/security-headers.conf`.
- `frontend/src/pages/UsersPage.tsx:456` defines a private `Modal` while
  `frontend/src/components/Modal.tsx` exists with 5 importers.
- `frontend/src/pages/QuizzesPage.tsx` exports three pages (`QuizzesPage`,
  `QuizFormPage`, `QuizPage`, lines 60/179/588) with private `StatusBadge`,
  `Field`, `LEVELS`, `toLocalInput` — next to an existing `features/quizzes/`.
- `frontend/src/pages/admin/OrganisationFormPages.tsx` exports three form
  pages (lines 59/232/363); the router imports three symbols from one path.
- 76 inline `queryKey: [...]` literals across `src/` — no key vocabulary, so
  invalidation is coupled by string.
- Role vocabulary in four places on the frontend (`types/user.ts`,
  `hooks/usePermissions.ts`, `routes/AppRoutes.tsx`,
  `pages/UsersPage.tsx:32/40/80`) against `backend/app/Enums/UserRole.php`.
- Validation sits at the controller edge: 3,386 LOC of controllers against 8
  `FormRequest` classes.
- 16 suppressions, including `components/ListDropdown.tsx:94`
  (`react-hooks/exhaustive-deps`) and a file-level
  `react-refresh/only-export-components` in `context/AuthContext.tsx:1`.

## Open questions

1. **SakaniUI:** adoption is still parked, so D4 assumes removal before Phase 3.

## Phase 1 — dependency upgrades (in progress)

Order: measure with `npm outdated` first, then one dependency per commit, full
suite between each: UI5 2.27.x, the Vite 7.3.7 line, the 7 reported advisories
(`npm audit fix`, never `--force` without a written reason here). Laravel 12 /
PHP 8.5 are already the versions the repo targets.
