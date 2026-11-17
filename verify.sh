#!/usr/bin/env bash
set -euo pipefail

# ECG Question Bank - local verification script
# Runs the same checks as CI, locally, and reports one pass/fail table.
# Exits 1 if anything failed.
# The Playwright smoke suite starts the backend (:8000) and Vite (:3000)
# itself, seeds/resets the four `user:create-test-users` accounts in the
# backend/.env database, and drives real sign-ins, so it needs Chrome, PHP and
# a migrated backend database. It adds about a minute to the run.
# Optionally starts both frontend and backend dev servers.

# Resolve script location - SCRIPT_DIR is the repo root
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# Use SCRIPT_DIR directly as repo root (the script lives in the repo root)
REPO_ROOT="$SCRIPT_DIR"
BACKEND_DIR="$REPO_ROOT/backend"
FRONTEND_DIR="$REPO_ROOT/frontend"

# Initialize failure tracking at top level
BACKEND_PREREQS_FAIL=0
FRONTEND_PREREQS_FAIL=0

OVERALL_START=$(date +%s)
RESULTS=()

add_result() {
    side="$1"
    step="$2"
    status="$3"
    seconds="$4"
    RESULTS+=("$side|$step|$status|$seconds")
}

# Print summary at the end
print_summary() {
    elapsed=$(( $(date +%s) - OVERALL_START ))
    passed=0
    failed=0

    echo -e "\n=== Summary ==="
    echo "Elapsed time: ${elapsed}s"

    for result in "${RESULTS[@]}"; do
        IFS='|' read -r side step status seconds <<< "$result"
        if [ "$status" = "PASS" ]; then
            echo "  [PASS] $side: $step (${seconds}s)"
            passed=$((passed + 1))
        else
            echo "  [FAIL] $side: $step (${seconds}s)"
            failed=$((failed + 1))
        fi
    done

    echo -e "\nTotal: $passed passed, $failed failed"

    if [ "$failed" -gt 0 ]; then
        echo "VERIFICATION FAILED: $failed check(s) failed (${elapsed}s total)"
        exit 1
    else
        echo "ALL CHECKS PASSED: $passed steps (${elapsed}s total)"
        start_servers
    fi
}

# ---- Backend Checks ----

echo "ECG Question Bank - local verification"
echo "Repository: $REPO_ROOT"
echo "Started  : $(date '+%Y-%m-%d %H:%M:%S')"

echo -e "\n--- Backend Checks ---"

# Check backend prerequisites
if [ ! -f "$BACKEND_DIR/vendor/autoload.php" ]; then
    add_result "Backend" "Prerequisites (composer install)" "FAIL" 0
    echo "  backend/vendor is missing. Run this first:"
    echo "  cd backend; composer install"
    BACKEND_PREREQS_FAIL=1
fi

if [ ! -f "$BACKEND_DIR/.env" ]; then
    add_result "Backend" "Prerequisites (backend/.env)" "FAIL" 0
    echo "  backend/.env is missing. The test suite needs it (CI copies it too). Run:"
    echo "  cd backend; cp .env.example .env; php artisan key:generate"
    BACKEND_PREREQS_FAIL=1
fi

# Only run tests if prerequisites pass
if [ "$BACKEND_PREREQS_FAIL" -eq 0 ] || [ -z "$BACKEND_PREREQS_FAIL" ]; then
    echo "  Prerequisites met, running backend tests..."

    # Laravel Pint
    echo -e "\n  Laravel Pint (code style, --test)"
    start_ms=$(date +%s%3N)
    if cd "$BACKEND_DIR" && php vendor/bin/pint --test 2>&1; then
        end_ms=$(date +%s%3N)
        duration=$(( (end_ms - start_ms) / 1000 ))
        add_result "Backend" "Laravel Pint (code style, --test)" "PASS" "$duration"
        echo "    PASS (${duration}s)"
    else
        end_ms=$(date +%s%3N)
        duration=$(( (end_ms - start_ms) / 1000 ))
        add_result "Backend" "Laravel Pint (code style, --test)" "FAIL" "$duration"
        echo "    FAIL (${duration}s)"
    fi

    # PHPUnit
    echo -e "\n  PHPUnit (php artisan test)"
    start_ms=$(date +%s%3N)
    if cd "$BACKEND_DIR" && php artisan test 2>&1; then
        end_ms=$(date +%s%3N)
        duration=$(( (end_ms - start_ms) / 1000 ))
        add_result "Backend" "PHPUnit (php artisan test)" "PASS" "$duration"
        echo "    PASS (${duration}s)"
    else
        end_ms=$(date +%s%3N)
        duration=$(( (end_ms - start_ms) / 1000 ))
        add_result "Backend" "PHPUnit (php artisan test)" "FAIL" "$duration"
        echo "    FAIL (${duration}s)"
    fi
else
    echo "  Skipping backend tests (prerequisites failed)"
fi

# ---- Frontend Checks ----

echo -e "\n--- Frontend Checks ---"

# Check frontend prerequisites
if [ "$FRONTEND_PREREQS_FAIL" -ne 1 ] && [ -n "$FRONTEND_PREREQS_FAIL" ]; then
    :
elif [ ! -d "$FRONTEND_DIR/node_modules" ]; then
    add_result "Frontend" "Prerequisites (npm install)" "FAIL" 0
    echo "  frontend/node_modules is missing. Run this first:"
    echo "  cd frontend; npm install"
    FRONTEND_PREREQS_FAIL=1
fi

# Only run tests if prerequisites pass
if [ "$FRONTEND_PREREQS_FAIL" -ne 1 ] && [ -n "$FRONTEND_PREREQS_FAIL" ]; then
    echo "  Prerequisites met, running frontend tests..."

    # ESLint
    echo -e "\n  ESLint (--max-warnings 0)"
    start_ms=$(date +%s%3N)
    if cd "$FRONTEND_DIR" && npm run lint 2>&1; then
        end_ms=$(date +%s%3N)
        duration=$(( (end_ms - start_ms) / 1000 ))
        add_result "Frontend" "ESLint (--max-warnings 0)" "PASS" "$duration"
        echo "    PASS (${duration}s)"
    else
        end_ms=$(date +%s%3N)
        duration=$(( (end_ms - start_ms) / 1000 ))
        add_result "Frontend" "ESLint (--max-warnings 0)" "FAIL" "$duration"
        echo "    FAIL (${duration}s)"
    fi

    # TypeScript
    echo -e "\n  TypeScript (tsc -b)"
    start_ms=$(date +%s%3N)
    if cd "$FRONTEND_DIR" && npx --no-install tsc -b --pretty false 2>&1; then
        end_ms=$(date +%s%3N)
        duration=$(( (end_ms - start_ms) / 1000 ))
        add_result "Frontend" "TypeScript (tsc -b)" "PASS" "$duration"
        echo "    PASS (${duration}s)"
    else
        end_ms=$(date +%s%3N)
        duration=$(( (end_ms - start_ms) / 1000 ))
        add_result "Frontend" "TypeScript (tsc -b)" "FAIL" "$duration"
        echo "    FAIL (${duration}s)"
    fi

    # Vitest
    echo -e "\n  Vitest (run once)"
    start_ms=$(date +%s%3N)
    if cd "$FRONTEND_DIR" && npx vitest run 2>&1; then
        end_ms=$(date +%s%3N)
        duration=$(( (end_ms - start_ms) / 1000 ))
        add_result "Frontend" "Vitest (run once)" "PASS" "$duration"
        echo "    PASS (${duration}s)"
    else
        end_ms=$(date +%s%3N)
        duration=$(( (end_ms - start_ms) / 1000 ))
        add_result "Frontend" "Vitest (run once)" "FAIL" "$duration"
        echo "    FAIL (${duration}s)"
    fi

    # Playwright smoke suite: the real-API specs start both dev servers and
    # sign in as the artisan test logins. The stubbed app-shell specs need no
    # data; auth.smoke.ts seeds/resets its own accounts before each run.
    echo -e "\n  Playwright smoke (npm run smoke)"
    start_ms=$(date +%s%3N)
    if cd "$FRONTEND_DIR" && npm run smoke 2>&1; then
        end_ms=$(date +%s%3N)
        duration=$(( (end_ms - start_ms) / 1000 ))
        add_result "Frontend" "Playwright smoke (npm run smoke)" "PASS" "$duration"
        echo "    PASS (${duration}s)"
    else
        end_ms=$(date +%s%3N)
        duration=$(( (end_ms - start_ms) / 1000 ))
        add_result "Frontend" "Playwright smoke (npm run smoke)" "FAIL" "$duration"
        echo "    FAIL (${duration}s)"
    fi
else
    echo "  Skipping frontend tests (prerequisites failed)"
fi

# ---- Server Startup ----

start_servers() {
    echo -e "\n=== Starting Servers ==="
    echo "Backend: http://127.0.0.1:8000"
    echo "Frontend: http://localhost:3000"

    # Backend server
    echo -e "\nStarting backend (php artisan serve)..."
    cd "$BACKEND_DIR" && php artisan serve --host=127.0.0.1 --port=8000 &
    BACKEND_PID=$!
    echo "Backend PID: $BACKEND_PID"

    # Wait a moment for backend to start
    sleep 3

    # Frontend server
    echo -e "\nStarting frontend (npm run dev)..."
    cd "$FRONTEND_DIR" && npm run dev &
    FRONTEND_PID=$!
    echo "Frontend PID: $FRONTEND_PID"

    echo -e "\nBoth servers are running."
    echo -e "Backend: http://127.0.0.1:8000/up (health endpoint)"
    echo -e "Frontend: http://localhost:3000"
    echo -e "\nPress Ctrl+C to stop both servers and exit."

    # Wait for user to terminate
    trap 'echo "Stopping servers..."; kill $BACKEND_PID $FRONTEND_PID 2>/dev/null; exit 0' INT TERM
    wait
}

print_summary