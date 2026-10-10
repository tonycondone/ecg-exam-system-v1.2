#!/usr/bin/env bash
# Local security scan orchestrator for the ECG Exam System monorepo.
#
# Runs four scan classes against the LOCAL working tree and lockfiles only:
#   1. Secret & dork scanning   (gitleaks + custom ripgrep "dork" patterns)
#   2. SAST                     (semgrep: registry p/php + p/security-audit +
#                                p/react + custom rules in semgrep-rules.yml)
#   3. Dependency audit         (composer audit, npm audit, osv-scanner)
#   4. Container audit          (trivy + dockle — only if Dockerfiles exist)
#
# Dynamic/black-box testing is intentionally NOT part of this script; it needs
# a running target and explicit authorization. Use scan-dast.sh for that.
#
# Usage: tools/security/scan-all.sh [--stage secrets|sast|deps|container|all]
# Env:   GITLEAKS_BIN, SEMGREP_BIN, OSV_BIN, TRIVY_BIN, DOCKLE_BIN overrides.
set -uo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$REPO_ROOT" || exit 1
OUT_DIR="$REPO_ROOT/security-reports"
mkdir -p "$OUT_DIR"

STAGE="all"
[[ "${1:-}" == "--stage" && -n "${2:-}" ]] && STAGE="$2"

FAIL=0
note()  { printf '\n\033[1;36m== %s ==\033[0m\n' "$1"; }
found() { printf '\033[1;31mFINDING:\033[0m %s\n' "$1"; FAIL=1; }
ok()    { printf '\033[1;32mOK:\033[0m %s\n' "$1"; }
skip()  { printf '\033[1;33mSKIP:\033[0m %s\n' "$1"; }

have() { command -v "$1" >/dev/null 2>&1; }

# ---------------------------------------------------------------- secrets ---
scan_secrets() {
  note "1. Secret & dork scanning"
  local gitleaks="${GITLEAKS_BIN:-gitleaks}"

  if have "$gitleaks"; then
    # Full git history scan (v8 'git' subcommand; repo path is positional).
    if "$gitleaks" git . --config .gitleaks.toml \
         --redact --report-path "$OUT_DIR/gitleaks.json" \
         --report-format json 2>&1 | tee "$OUT_DIR/gitleaks.txt"; then
      ok "gitleaks: no secrets in working tree or history"
    else
      found "gitleaks reported secrets — see $OUT_DIR/gitleaks.json"
    fi
  else
    skip "gitleaks not installed (https://github.com/gitleaks/gitleaks)"
  fi

  # GitHub-dorks-style regex sweep over the working tree (excludes lockfiles,
  # vendored deps, reports). Complements gitleaks' rule pack.
  if have rg; then
    local dork_report="$OUT_DIR/dork-scan.txt"
    : > "$dork_report"
    while IFS= read -r pattern; do
      [[ -z "$pattern" || "$pattern" == \#* ]] && continue
      rg -n --no-heading -e "$pattern" \
           -g '!package-lock.json' -g '!composer.lock' \
           -g '!vendor' -g '!node_modules' -g '!security-reports' \
           -g '!coverage' -g '!dist' \
           . >> "$dork_report" 2>/dev/null
    done < tools/security/dorks.txt
    if [[ -s "$dork_report" ]]; then
      found "dork pattern matches — review $dork_report"
      cat "$dork_report"
    else
      ok "custom dork scan: no matches"
    fi
  else
    skip "ripgrep (rg) not installed — custom dork scan skipped"
  fi
}

# -------------------------------------------------------------------- sast ---
scan_sast() {
  note "2. Static analysis (SAST)"
  local semgrep="${SEMGREP_BIN:-semgrep}"

  if have "$semgrep"; then
    # Registry rulesets are pulled once and cached; --error makes semgrep
    # exit non-zero on findings so CI and local runs behave identically.
    if "$semgrep" scan --config p/php --config p/security-audit \
         --config p/react --config tools/security/semgrep-rules.yml \
         --metrics=off --quiet --error \
         --json --output "$OUT_DIR/semgrep.json" \
         backend/app frontend/src 2>&1 | tee "$OUT_DIR/semgrep.txt"; then
      ok "semgrep: no findings"
    else
      found "semgrep findings — see $OUT_DIR/semgrep.json"
    fi
  else
    skip "semgrep not installed (pip install semgrep)"
  fi
}

# -------------------------------------------------------------------- deps ---
scan_deps() {
  note "3. Dependency & lockfile audit"

  if have composer; then
    # composer.json lives in backend/ — run there, not the repo root.
    # Match Composer's exact clean-state phrase; anything else fails closed.
    (cd backend && composer audit --format=plain 2>&1) \
      | tee "$OUT_DIR/composer-audit.txt" \
      | grep -qF "No security vulnerability advisories found"
    _composer_pipe=(${PIPESTATUS[@]})
    if [[ ${_composer_pipe[0]} -eq 0 && ${_composer_pipe[2]} -eq 0 ]]; then
      ok "composer audit: no advisories"
    else
      found "composer audit advisories or errors — see $OUT_DIR/composer-audit.txt"
    fi
  else
    skip "composer not on PATH"
  fi

  if have npm; then
    (cd frontend && npm audit --json > "$OUT_DIR/npm-audit.json" 2>/dev/null)
    if (cd frontend && npm audit --audit-level=low >/dev/null 2>&1); then
      ok "npm audit: no advisories"
    else
      found "npm audit advisories — see $OUT_DIR/npm-audit.json"
    fi
  else
    skip "npm not on PATH"
  fi

  local osv="${OSV_BIN:-osv-scanner}"
  if have "$osv"; then
    # Scan every lockfile OSV recognizes (composer.lock, package-lock.json).
    # osv-scanner exits non-zero when vulnerabilities are found.
    if "$osv" scan -r \
         --output-file "$OUT_DIR/osv-scanner.txt" \
         backend/composer.lock frontend/package-lock.json \
         > /dev/null 2>&1; then
      ok "osv-scanner: no vulnerabilities in lockfiles"
    else
      found "osv-scanner vulnerabilities — see $OUT_DIR/osv-scanner.txt"
      tail -20 "$OUT_DIR/osv-scanner.txt" 2>/dev/null || true
    fi
  else
    skip "osv-scanner not installed (https://github.com/google/osv-scanner)"
  fi
}

# ---------------------------------------------------------------- container --
scan_container() {
  note "4. Container & image audit"
  # No Dockerfiles are committed today; keep the stage but make it a no-op
  # so the pipeline is ready the moment containers are introduced.
  local dockerfiles
  dockerfiles="$(find . -maxdepth 3 -name 'Dockerfile*' -not -path './node_modules/*' -not -path './vendor/*' 2>/dev/null)"
  if [[ -z "$dockerfiles" ]]; then
    skip "no Dockerfiles found — container scan not applicable yet"
    return 0
  fi

  local trivy="${TRIVY_BIN:-trivy}"
  local dockle="${DOCKLE_BIN:-dockle}"
  for df in $dockerfiles; do
    local img="ecg-scan-local:${df//\//_}"
    if have docker && docker info >/dev/null 2>&1; then
      docker build -t "$img" -f "$df" "$(dirname "$df")" >/dev/null || { found "docker build failed for $df"; continue; }
      if have "$trivy"; then
        "$trivy" image --severity HIGH,CRITICAL --exit-code 1 "$img" \
          2>&1 | tee "$OUT_DIR/trivy-${df//\//_}.txt" || found "trivy: HIGH/CRITICAL in $df"
      fi
    else
      skip "docker daemon unavailable — cannot build $df for scanning"
    fi
    if have "$dockle"; then
      "$dockle" -f json -o "$OUT_DIR/dockle-${df//\//_}.json" "$img" \
        || found "dockle: image best-practice violations for $df"
    fi
  done
}

case "$STAGE" in
  secrets)    scan_secrets ;;
  sast)       scan_sast ;;
  deps)       scan_deps ;;
  container)  scan_container ;;
  all)        scan_secrets; scan_sast; scan_deps; scan_container ;;
  *) echo "unknown stage: $STAGE (use secrets|sast|deps|container|all)" >&2; exit 2 ;;
esac

note "Summary"
if [[ $FAIL -eq 0 ]]; then
  ok "no findings requiring action (reports in security-reports/)"
  exit 0
else
  found "one or more stages reported findings — triage before merge"
  exit 1
fi
