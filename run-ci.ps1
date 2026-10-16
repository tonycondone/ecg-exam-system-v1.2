<#
.SYNOPSIS
  Runs the FULL CI pipeline locally, mimicking .github/workflows/ci.yml:
    1. Backend: Pint (dry-run) + PHPUnit
    2. Frontend: ESLint + tsc -b + Vitest + Vite production build
  Exits non-zero on the FIRST failing step so you can fix and re-run.

.DESCRIPTION
  Run this from the REPOSITORY ROOT. It must be used AFTER you have
  successfully run .\setup-backend.ps1 and .\setup-frontend.ps1 at
  least once (composer/npm dependencies must already be installed).

  Prerequisites (already verified by the setup scripts, but repeated
  here for clarity):
    - PHP 8.2+    with the extensions listed in setup-backend.ps1
    - Composer 2.x (in PATH)
    - Node.js 20 LTS + npm 9+ (in PATH)
    - For PHPUnit: SQLite3 PHP extension (or MySQL configured in
      phpunit.xml; the default phpunit.xml in this repo uses SQLite
      in-memory so no DB server is needed for tests)
#>

[CmdletBinding()]
param(
    # Skip the backend half and only run frontend checks.
    [switch]$FrontendOnly,

    # Skip the frontend half and only run backend checks.
    [switch]$BackendOnly
)

$ErrorActionPreference = 'Stop'

$RepoRoot    = Split-Path -Parent $MyInvocation.MyCommand.Path
$BackendDir  = Join-Path $RepoRoot 'backend'
$FrontendDir = Join-Path $RepoRoot 'frontend'

$overallStart = Get-Date
$exitCode = 0

function Invoke-Step {
    param(
        [Parameter(Mandatory)][string]$Title,
        [Parameter(Mandatory)][string]$WorkingDir,
        [Parameter(Mandatory)][string]$Command,
        [Parameter(Mandatory)][string[]]$CommandArgs
    )

    $sw = [System.Diagnostics.Stopwatch]::StartNew()
    Write-Host "`n============================================================" -ForegroundColor Cyan
    Write-Host " STEP: $Title" -ForegroundColor Cyan
    Write-Host " DIR : $WorkingDir" -ForegroundColor DarkGray
    Write-Host " CMD : $Command $($CommandArgs -join ' ')" -ForegroundColor DarkGray
    Write-Host "============================================================" -ForegroundColor Cyan

    Push-Location $WorkingDir
    try {
        & $Command @CommandArgs
        $code = $LASTEXITCODE
    } finally { Pop-Location }

    $sw.Stop()
    if ($code -eq 0) {
        Write-Host "`n[PASS] $Title ($($sw.Elapsed.ToString('s\.fff'))s)" -ForegroundColor Green
    } else {
        Write-Host "`n[FAIL] $Title (exit code $code, $($sw.Elapsed.ToString('s\.fff'))s)" -ForegroundColor Red
        throw "Step '$Title' failed - stopping pipeline."
    }
}

try {
    # ---------------------------- BACKEND ----------------------------
    if (-not $FrontendOnly) {
        Write-Host "`n############################################################" -ForegroundColor Magenta
        Write-Host "# BACKEND PIPELINE                                          #" -ForegroundColor Magenta
        Write-Host "############################################################" -ForegroundColor Magenta

        if (-not (Test-Path (Join-Path $BackendDir 'vendor\autoload.php'))) {
            throw "backend\vendor\autoload.php not found - run .\setup-backend.ps1 first."
        }

        Invoke-Step -Title 'Laravel Pint (code style, dry-run)' `
                    -WorkingDir $BackendDir `
                    -Command (Join-Path $BackendDir 'vendor\bin\pint') `
                    -CommandArgs @('--test', '--ansi')

        Invoke-Step -Title 'PHPUnit test suite' `
                    -WorkingDir $BackendDir `
                    -Command 'php' `
                    -CommandArgs @('artisan', 'test', '--ansi')
    }

    # ---------------------------- FRONTEND ----------------------------
    if (-not $BackendOnly) {
        Write-Host "`n############################################################" -ForegroundColor Magenta
        Write-Host "# FRONTEND PIPELINE                                         #" -ForegroundColor Magenta
        Write-Host "############################################################" -ForegroundColor Magenta

        if (-not (Test-Path (Join-Path $FrontendDir 'node_modules'))) {
            throw "frontend\node_modules not found - run .\setup-frontend.ps1 first."
        }

        Invoke-Step -Title 'ESLint (--max-warnings 0)' `
                    -WorkingDir $FrontendDir `
                    -Command 'npm' `
                    -CommandArgs @('run', 'lint', '--', '--max-warnings', '0')

        Invoke-Step -Title 'TypeScript: tsc -b (strict)' `
                    -WorkingDir $FrontendDir `
                    -Command 'npx' `
                    -CommandArgs @('--no-install', 'tsc', '-b', '--pretty', 'false')

        Invoke-Step -Title 'Vitest (run once, CI mode)' `
                    -WorkingDir $FrontendDir `
                    -Command 'npm' `
                    -CommandArgs @('run', 'test', '--', '--reporter=verbose', '--run')

        Invoke-Step -Title 'Vite production build (dist)' `
                    -WorkingDir $FrontendDir `
                    -Command 'npm' `
                    -CommandArgs @('run', 'build')
    }

    $elapsed = (Get-Date) - $overallStart
    Write-Host "`n============================================================" -ForegroundColor Green
    Write-Host "  ALL CHECKS PASSED - total time: $($elapsed.ToString('m\:ss'))"  -ForegroundColor Green
    Write-Host "============================================================" -ForegroundColor Green
    $exitCode = 0

} catch {
    Write-Host "`n============================================================" -ForegroundColor Red
    Write-Host "  CI PIPELINE ABORTED: $($_.Exception.Message)" -ForegroundColor Red
    Write-Host "============================================================" -ForegroundColor Red
    $exitCode = 1
}

exit $exitCode
