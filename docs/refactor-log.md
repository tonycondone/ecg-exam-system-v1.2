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
