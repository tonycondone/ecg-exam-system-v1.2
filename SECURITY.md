# Security

Security scanning for the ECG Training Centre Question Bank & Examination
System: what we scan, with what, what was found, and how to run it yourself.

## Authorization & scope

**You must have explicit written permission or ownership of any system you
scan.** This repository's tooling enforces that for dynamic testing:

| Surface | Authorization requirement |
| --- | --- |
| Static scans (SAST, secrets, dependencies) | Run against the local checkout only — no target needed, no network attack surface. |
| Dynamic scan (`tools/security/scan-dast.sh`) | **Enforced.** Refuses to run without `--i-am-authorized`. Non-loopback targets additionally require typing the host name to confirm. |
| DAST CI (`.github/workflows/dast.yml`) | **Enforced.** Manual dispatch only; the operator must select "yes, I am authorized" or the gate job fails (exit 3). The attestation, actor, target, and run URL are written to the job summary as an audit record. |

Scanning third-party or production systems without permission is illegal.
These tools do not make that decision for you — they only record and require
your assertion that permission exists.

Authorized targets for DAST: this system's own local/staging deployments
(e.g. `http://127.0.0.1:8000`).

## Pipeline overview

```
┌──────────────────────────────────────────────────────────────────────┐
│  CI: .github/workflows/security.yml  (push/PR + weekly + manual)     │
│  ├── secret-scan       gitleaks (custom .gitleaks.toml) + dork sweep │
│  ├── sast              semgrep: p/php, p/security-audit, p/react,    │
│  │                     + tools/security/semgrep-rules.yml            │
│  ├── dependency-audit  composer audit + npm audit + osv-scanner      │
│  ├── container-audit   trivy + dockle (only if Dockerfiles exist)    │
│  └── security-summary  combined pass/fail → GITHUB_STEP_SUMMARY      │
│                                                                      │
│  CI: .github/workflows/dast.yml  (manual, authorization-gated)       │
│  └── ZAP baseline/full scan against an attested target               │
│                                                                      │
│  Local: tools/security/scan-all.sh    (stages: secrets|sast|deps|    │
│                                        container|all)                │
│  Local: tools/security/scan-dast.sh   (ZAP, authorization-gated)     │
│                                                                      │
│  Continuous: .github/dependabot.yml   (weekly composer/npm/actions)  │
└──────────────────────────────────────────────────────────────────────┘
```

Reports are written to `security-reports/` (gitignored).

### Tool notes

- **Brakeman is not used** — it is Rails-specific; this is a Laravel
  backend. Semgrep (registry `p/php` + `p/security-audit`) plus custom
  rules provides the equivalent SAST coverage.
- **OWASP Dependency-Check is not used** — `composer audit`, `npm audit`,
  and OSV-Scanner cover the same lockfiles with far less setup and no
  multi-hundred-MB NVD database. OSV-Scanner also cross-checks transitive
  deps against the OSV database.
- **Dockle/Trivy run conditionally** — the repo currently has no
  Dockerfiles, so the container stage is a no-op that activates
  automatically once a `Dockerfile*` is added.

## Findings — scan run 2026-10-10

Scans were executed locally against this repository (full git history +
working tree + both lockfiles). All results below are reproducible with
the commands in [Running the scans](#running-the-scans-locally).

### 🔴 HIGH — Laravel APP_KEY committed to git history

- **Where:** `backend/.env.sqlite.bak`, introduced in commit `3bca03a`
  ("Add department management features…"), removed from the working tree
  in commit `c7f8351`.
- **Detected by:** custom gitleaks rules `laravel-app-key` and
  `laravel-env-file-with-secrets` (3 findings in the historical blob).
- **Why it matters:** the file contains a real base64 `APP_KEY` and a
  `DB_PASSWORD`. Anyone with read access to the repository history can
  decrypt cookies/sessions and data encrypted with that key. **The key is
  still present in git history** even though the file was deleted.
- **Remediation (in priority order):**
  1. **Rotate the key now:** `php artisan key:generate --force` on every
     deployed environment using the affected key. Rotation, not just
     deletion, is what closes the exposure.
  2. **Purge history** (optional but recommended for a public repo):
     `git filter-repo --path backend/.env.sqlite.bak --invert-paths`,
     then force-push and coordinate the rewrite with any clones.
  3. Already done: the file is untracked, `.gitignore` now covers
     `*.sqlite.bak` / `.env.*.bak`, and the custom gitleaks rules keep it
     from regressing (CI will fail if an `.env`-style secret is committed
     again).

### 🟠 MEDIUM — 13 known npm vulnerabilities (mostly dev toolchain)

Detected by both `npm audit` and OSV-Scanner against
`frontend/package-lock.json`. PHP/Composer dependencies: **clean**
(`composer audit` + OSV-Scanner report zero advisories).

| Package | Severity | Runtime? | Fix | Note |
| --- | --- | --- | --- | --- |
| `vitest` 2.1.9 | **Critical** (9.8) | No (dev) | ≥3.2.6 | Vitest UI server arbitrary file read/exec |
| `tinypool` 1.1.1 | **Critical** ×2 (9.5) | No (dev) | ≥2.1.2 | Prototype-pollution → RCE in worker options |
| `vite` 5.4.21 | High ×2 + Medium (8.2/6.3/5.5) | No (dev) | ≥6.4.3 | Path traversal in optimized-deps `.map`; dev-server request forwarding |
| `braces` 3.0.3 | High (8.7) | No (dev) | — (no fix yet) | Stack-exhaustion DoS via nested patterns |
| `react-router` 6.30.6 | Medium ×2 (6.1/5.1) | **Yes** | **7.x** | Open redirect via backslash in `<Link>`/`useNavigate`; `deserializeErrors()` constructor injection (SSR — not used here) |
| `esbuild` 0.21.5 | Medium (5.3) | No (dev) | ≥0.25.0 | Any website can send requests to the dev server |
| `postcss-selector-parser` 6.1.4 | Medium (5.9) | No (dev) | ≥7.1.6 | Quadratic-complexity CPU exhaustion |
| `@vitest/mocker` 2.1.9 | Medium (5.9) | No (dev) | ≥4.1.11 | Path traversal in redirect mock |

**Assessment:** 12 of 13 are dev-dependency-only — they never reach the
production bundle (`npm run build` tree-shakes them out) and only affect
developer machines/CI. The single production-relevant advisory is
`react-router` 6.x open-redirect (CVSS 6.1): an attacker can craft a link
on your origin that redirects to an arbitrary site — relevant for
phishing. It is not directly exploitable against exam integrity.

**Remediation:**
1. **Plan the React Router 6 → 7 upgrade** (the only runtime advisory).
   Breaking major; touches `createBrowserRouter`/loader APIs. Schedule it.
2. Dev-toolchain findings: `npm audit fix --force` would simultaneously
   bump Vite 5→8, Tailwind 3→4, Vitest 2→5 — too invasive to do blind.
   Preferred path: upgrade Vitest first (clears both criticals), then
   Vite, then reassess. Dependabot (now configured) will open grouped
   minor/patch PRs that clear several of these without breaking changes.
3. `braces` has no fixed release; the exposure is local DoS during
   builds — acceptable risk, re-check monthly.

### 🟢 LOW — findings that are informational

- `npm warn install-scripts`: esbuild's postinstall is not auto-approved
  under npm 11's `allowScripts`. Expected; approve explicitly on fresh
  installs (`npm install-scripts approve esbuild`).
- Frontend meta-tag security headers exist in `index.html` but real
  HTTP response headers must be added at the web server/CDN in
  production (see README → Production hardening).
- Seed credentials `it-admin@ecg-exam.local` / `password` are
  intentionally weak for dev. Ensure `DatabaseSeeder` is never run in
  production; the password must be rotated on first login in any shared
  environment.

### ✅ Clean

- **SAST:** semgrep (4 registry rulesets + 7 custom rules) — 0 findings
  across `backend/app` and `frontend/src`. Rules verified with a synthetic
  canary (flagged `shell_exec`/`eval`/`unserialize` with non-literal args;
  correctly did **not** flag parameterized `DB::select` with bindings).
- **Working-tree secrets:** dork-pattern sweep (AWS/GCP/GitHub/Slack/
  Stripe/Twilio/private keys/DB URIs/high-entropy assignments) — 0 matches.
- **PHP dependencies:** `composer audit` + OSV-Scanner — 0 advisories.
- **No Dockerfiles present** — container audit not applicable yet.

## Running the scans locally

```bash
# Everything (secrets + SAST + deps + container-if-present); exit 1 on findings
tools/security/scan-all.sh

# Individual stages
tools/security/scan-all.sh --stage secrets
tools/security/scan-all.sh --stage sast
tools/security/scan-all.sh --stage deps

# Dynamic scan — authorization is YOURS to assert. Refuses without the flag.
tools/security/scan-dast.sh --target http://127.0.0.1:8000 --i-am-authorized
```

Local tool prerequisites (CI installs these automatically):

| Tool | Purpose | Install |
| --- | --- | --- |
| gitleaks ≥8.28 | Secret scanning (history + tree) | https://github.com/gitleaks/gitleaks |
| semgrep | SAST | `pip install semgrep` |
| ripgrep | Dork-pattern sweep | https://github.com/BurntSushi/ripgrep |
| osv-scanner | Lockfile vulnerabilities | https://github.com/google/osv-scanner |
| Docker (daemon up) | ZAP baseline, container audits | Docker Desktop |

Binaries can be placed anywhere on `PATH`, or pointed to explicitly via
`GITLEAKS_BIN`, `SEMGREP_BIN`, `OSV_BIN`, `TRIVY_BIN`, `DOCKLE_BIN`.

### Rules & config files

| File | Purpose |
| --- | --- |
| `.gitleaks.toml` | Gitleaks rules: extends defaults + custom `laravel-app-key` / `laravel-env-file-with-secrets` rules (added because the default pack missed the committed APP_KEY — see findings). |
| `tools/security/dorks.txt` | Extra high-signal credential regexes (AWS, GCP, GitHub/GitLab, Slack, Stripe, Twilio, SendGrid, private keys, DB URIs, high-entropy secret assignments). |
| `tools/security/semgrep-rules.yml` | Custom SAST rules: raw-SQL non-literal args (CWE-89), command injection (CWE-78), unsafe `unserialize` (CWE-502), dynamic includes (CWE-98), React XSS sinks (CWE-79), `eval` (CWE-95). |

## Responsible disclosure

If you discover a vulnerability in this system, do not open a public issue.
Contact the maintainers privately with reproduction steps; allow reasonable
time for a fix before publication.
