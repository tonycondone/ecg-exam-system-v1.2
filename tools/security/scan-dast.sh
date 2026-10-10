#!/usr/bin/env bash
# Dynamic / black-box vulnerability scan (OWASP ZAP baseline) against a
# RUNNING target you own.
#
# AUTHORIZATION IS MANDATORY AND ENFORCED:
#   You must have explicit written permission or ownership of the target.
#   The script refuses to run unless BOTH are true:
#     1. --target URL       points at a host you are authorized to test
#     2. --i-am-authorized  explicit confirmation flag (no default, no env var
#                           shortcut — it must be typed on the command line)
#   Only http(s) URLs are accepted. Scanning third-party systems without
#   permission is illegal; this tool does not make that decision for you.
#
# Typical authorized targets:
#   - your own local/staging deployment  (e.g. http://127.0.0.1:8000)
#   - an internal staging env your team controls
#
# Usage:
#   tools/security/scan-dast.sh --target http://127.0.0.1:8000 --i-am-authorized
# Env:
#   ZAP_IMAGE  override ZAP docker image (default ghcr.io/zaproxy/zaproxy:stable)
set -euo pipefail

ZAP_IMAGE="${ZAP_IMAGE:-ghcr.io/zaproxy/zaproxy:stable}"
TARGET=""
CONFIRMED=0
REPORT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)/security-reports"
mkdir -p "$REPORT_DIR"

while [[ $# -gt 0 ]]; do
  case "$1" in
    --target)          TARGET="${2:-}"; shift 2 ;;
    --i-am-authorized) CONFIRMED=1; shift ;;
    -h|--help)         sed -n '2,25p' "$0"; exit 0 ;;
    *) echo "unknown argument: $1" >&2; exit 2 ;;
  esac
done

# ---- Authorization gate -----------------------------------------------------
if [[ $CONFIRMED -ne 1 ]]; then
  cat >&2 <<'EOF'
REFUSING TO RUN: missing --i-am-authorized.

Dynamic scanning sends real attack payloads to the target. You must have
explicit written permission or ownership of the target system before running
this scan. If you do, re-run with:

  tools/security/scan-dast.sh --target <URL> --i-am-authorized
EOF
  exit 3
fi

if [[ -z "$TARGET" ]]; then
  echo "REFUSING TO RUN: --target URL is required." >&2; exit 3
fi

if [[ ! "$TARGET" =~ ^https?:// ]]; then
  echo "REFUSING TO RUN: target must be an http(s) URL, got: $TARGET" >&2; exit 3
fi

# Soft guard: flag non-loopback targets for a second look. This does not
# block — authorization is the operator's assertion — but makes accidental
# scans of production/3rd-party hosts harder to do silently.
HOST="$(printf '%s' "$TARGET" | sed -E 's#^https?://([^/:]+).*#\1#')"
if [[ ! "$HOST" =~ ^(127\.0\.0\.1|localhost|::1)$ ]]; then
  echo "NOTE: target host '$HOST' is not loopback. Confirm in writing that you"
  echo "      are authorized to penetration-test this system before continuing."
  printf 'Type the host name to continue: '
  read -r CONFIRM_HOST
  [[ "$CONFIRM_HOST" == "$HOST" ]] || { echo "Host mismatch — aborting." >&2; exit 3; }
fi

# ---- Run --------------------------------------------------------------------
if ! command -v docker >/dev/null 2>&1 || ! docker info >/dev/null 2>&1; then
  echo "docker (with a running daemon) is required to run the ZAP baseline scan." >&2
  echo "Start Docker Desktop, then re-run this script." >&2
  exit 4
fi

echo "Running OWASP ZAP baseline scan against: $TARGET"
echo "Report: $REPORT_DIR/zap-baseline.md"

docker run --rm -v "$REPORT_DIR":/zap/wrk:rw \
  "$ZAP_IMAGE" zap-baseline.py -t "$TARGET" -r zap-baseline.md -I \
  || {
    echo "ZAP baseline completed with warnings/findings — review $REPORT_DIR/zap-baseline.md" >&2
    exit 1
  }
echo "ZAP baseline completed with no warnings."
