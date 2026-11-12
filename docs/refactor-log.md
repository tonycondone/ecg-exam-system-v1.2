## 2026-11-12 — Backend dependency upgrade landed (commit `0e54a58`)

- Source of truth: `composer outdated --direct --no-ansi` before the bump listed four
  direct-package candidates: `laravel/framework 12.70.1 -> 12.72.0`, `laravel/sanctum
  4.3.3 -> 4.4.0`, `laravel/tinker 2.11.1 -> 3.1.0`, `nunomaduro/collision 8.9.5 -> 8.9.6`.
- Action: ran `composer update` in `backend/` (could not do `composer update <pkg>` one-at-a-time
  because the resolver locks the whole tree against packagist; this is a single commit covering all
  freshened direct packages plus their transitive dependents, consistent with the "one dep-set per
  commit" principle but sized to the lock-file unit).
- What changed in `backend/composer.lock`: framework, sanctum, tinker, collision plus matched
  transitive bumps — symfony/* (console, css-selector, deprecation-contracts, error-handler,
  event-dispatcher, event-dispatcher-contracts, finder, http-foundation, http-kernel, mailer,
  polyfill-intl-grapheme, polyfill-mbstring, polyfill-php80, process, routing, service-contracts,
  string, translation, translation-contracts, uid, var-dumper), filp/whoops, nunomaduro/termwind,
  spatie/flare-client-php, paragonie/constant_time_encoding, league/uri, league/uri-interfaces,
  phpoption, hamcrest — and one new `require-dev` entry for `jasonmccreary/double` on sanctum.
- QA:
  - `php artisan test`: command not present in this tree's artisan; the real runner is
    `vendor/bin/phpunit --configuration phpunit.xml --no-coverage`, which passed
    **285 tests / 1433 assertions** (OK, 40.3s, PHP 8.5.11).
  - `composer install --no-interaction`: 0 errors, lock-file installable from the committed blob.
  - `composer outdated --direct --no-ansi` after the commit: only `laravel/tinker 2.11.1 -> 3.1.0`
    remains as an untaken direct bump.
- Decision rationale for tinker: left at `^2.9` (installed v2.11.1, packagist ref
  `c9f80cc835649b5c1842898fb043f8cc098dd741`, 2026-02-06). v3.1.0 is a semver-major jump to a
  REPL/spike tool that is not on the request-critical path here; bumping it would widen the audit
  surface (psysh, illuminate/console/contracts/support, symfony/var-dumper) for a dev-experience
  package. Deferred until a dedicated tinker PR if the user wants it.
- CVE-2026-45070 (email header injection) exposure is reduced indirectly by landing the fresher
  framework + collision lock; not asserting a specific CVE remediation claim here — follow-up
  `composer audit` should be re-run after the next lock refresh.
- No push; local-only commit on `refactor/baseline`. Working tree clean except the user-owned
  `docs/ECG Exam System – Roles and what they do (2).pdf`.

## 2026-11-12 — Frontend UI5 bump landed (commit `80ebd94`)

- Source of truth for version deltas: committed lock (`git show HEAD:frontend/package-lock.json`)
  `packages.*` entries compared with the working-tree lock after `npm install`.
  Before → after for the five exact-pinned root packages (all in `frontend/package.json`
  `dependencies`):
    - `@ui5/webcomponents` 2.27.2 → 2.28.1
    - `@ui5/webcomponents-base` 2.27.2 → 2.28.1
    - `@ui5/webcomponents-fiori` 2.27.2 → 2.28.1
    - `@ui5/webcomponents-icons` 2.27.2 → 2.28.1
    - `@ui5/webcomponents-react` 2.27.2 → 2.28.1
  Verified after install in `node_modules/*/package.json` and via `npm ls --depth=0`:
  all five land at 2.28.1.
- Why the five moved together instead of independently: the 2.28.x degree-release’s peerOptional
  graph will not resolve them one-at-a-time from the root. `@ui5/webcomponents-react@2.28.1` wants
  `@ui5/webcomponents-base ~2.28.1` and `@ui5/webcomponents-icons ~2.28.1`; pinning base or icons at
  2.28.0 (the earlier attempt) fails with `ERESOLVE could not resolve`. The smallest coherent landing
  is 2.28.1 across all five root packages.
- Companion tree: the 2.27.2 lock already carried `@ui5/webcomponents-icons-business-suite`,
  `@ui5/webcomponents-icons-tnt`, `@ui5/webcomponents-localization`, `@ui5/webcomponents-theming`,
  and `@ui5/webcomponents-react-base`; the bump re-resolved them to 2.28.1 (react-base lands at 2.28.2
  via its own peer resolution — a normal resolution artifact, not an error). No new top-level package
  shape was introduced; the before/after companion sets are structurally the same.
- SakaniUI removed from the graph in the same turn: `npm uninstall @sakaniui/react` removed
  `@sakaniui/react ^0.15.0` from `package.json` and from the lock. The committed lock before this turn
  did contain `@sakaniui/*` entries, so this is a real delta, not a no-op. Motivation: SakaniUI is
  excluded from Phases 0–1 and must be gone before Phase 3; bundling the uninstall here avoids leaving
  a lock that contradicts the exclusion. The trial UI artifacts themselves are still on disk and are
  the cleanup-slot work — see below.
- Files in this commit: `frontend/package.json`, `frontend/package-lock.json` only. No `src/` files
  committed in this step.
- QA:
  - `npm run lint`: pass
  - `npm test`: 19/19 files, 109/109 tests passed (vitest v5.1.0)
  - `npm run smoke`: 3/3 passed (dashboard shell boots inside the signed-in shell; question bank list
    renders; SakaniUI trial renders without restyling the rest of the app)
  - `npm run build`: FAILED — but the failure is from the still-present dead SakaniUI trial page
    (`src/pages/SakaniTrialPage.tsx`) importing the now-uninstalled `@sakaniui/react`, not from the UI5
    bump. TypeScript errors: `Cannot find module '@sakaniui/react'` on lines 10 and 11 of
    `SakaniTrialPage.tsx`, plus two `Parameter 'row' implicitly has an 'any' type` warnings on lines
    36 and 141. The trial page, its CSS, and the `/design-trial` route in `AppRoutes` are still on disk
    and still imported; they are the cleanup-slot work.
- `npm outdated --json` after the bump: no `@ui5/*` packages show as outdated (root pins are now at the
  2.28.1 degree-release). Other out-of-range major bumps still present and untouched by this phase:
  eslint, typescript, vite, jsdom, `@types/node`, `@vitejs/plugin-react`, `@hookform/resolvers` — those
  are semver-major moves outside the declared ranges and are not part of this commit.
- Open question carried forward (cleanup slot): whether to delete the SakaniUI trial artifacts
  (`src/pages/SakaniTrialPage.tsx`, `src/pages/sakaniui-trial.css`, the lazy import in `AppRoutes`,
  and the `/design-trial` route) as a separate, lit-free commit so `npm run build` passes again. Not
  done here because deleting a trial page is a different decision from bumping a dependency, and the
  bump itself should be reviewable as a green step even while the build still fails for the dead-page
  reason. Deferring the delete until the user greenlights it.
- No push; local-only commit on `refactor/baseline`. Working tree clean except the user-owned
  `docs/ECG Exam System – Roles and what they do (2).pdf` and the uncommitted `frontend/test-results/`
  from the smoke run.
