<#
.SYNOPSIS
  Repo-wide verification: runs the same checks as CI, locally, and reports one
  pass/fail table. Exits 1 if anything failed.

.DESCRIPTION
  Backend  : Laravel Pint (--test, never writes) + PHPUnit via `php artisan test`
  Frontend : ESLint + `tsc -b` + Vitest + Vite production build + Playwright smoke

  The Playwright smoke suite starts the backend (:8000) and Vite (:3000)
  itself and signs in for real. It seeds/resets the four
  `user:create-test-users` accounts in the backend/.env database, so it needs
  Chrome, PHP and a migrated backend database, and it takes about a minute.

  Note: PHPUnit runs against the SQLite in-memory database from phpunit.xml,
  while CI runs against MySQL + Redis, so a green run here is not by itself
  proof CI will be green.

  Run it from anywhere; it locates the repository from its own path.

  Prerequisites (one-time setup from README.md "Quick start"):
    backend  : `composer install`, and a `.env` copied from `.env.example`
               with `php artisan key:generate` run once
    frontend : `npm install`

  Safe to rerun: no step modifies source files. Only build outputs (dist/,
  tsbuildinfo, caches) are written.

.PARAMETER BackendOnly
  Run only the backend checks (Pint + PHPUnit).

.PARAMETER FrontendOnly
  Run only the frontend checks (ESLint + tsc + Vitest + build + Playwright smoke).

.EXAMPLE
  ./tools/verify.ps1
.EXAMPLE
  ./tools/verify.ps1 -BackendOnly
#>
param(
    [switch]$BackendOnly,
    [switch]$FrontendOnly
)

$ErrorActionPreference = 'Stop'

$RepoRoot = Split-Path -Parent $PSScriptRoot
$BackendDir = Join-Path $RepoRoot 'backend'
$FrontendDir = Join-Path $RepoRoot 'frontend'
$overallStart = Get-Date
$results = New-Object System.Collections.ArrayList

function Add-Result {
    param([string]$Side, [string]$Step, [string]$Status, [double]$Seconds)
    [void]$results.Add([pscustomobject]@{
        Side    = $Side
        Step    = $Step
        Status  = $Status
        Seconds = [math]::Round($Seconds, 1)
    })
}

function Invoke-Step {
    param(
        [string]$Side,
        [string]$Step,
        [string]$WorkingDir,
        [string[]]$Command
    )

    Write-Host ''
    Write-Host ('=' * 72) -ForegroundColor DarkGray
    Write-Host (" $Side`t$Step") -ForegroundColor Cyan
    Write-Host (" $WorkingDir> $($Command -join ' ')") -ForegroundColor DarkGray
    Write-Host ('=' * 72) -ForegroundColor DarkGray

    $sw = [System.Diagnostics.Stopwatch]::StartNew()
    $ok = $false
    Push-Location $WorkingDir
    try {
        $exe = $Command[0]
        $exeArgs = @($Command | Select-Object -Skip 1)
        & $exe @exeArgs
        $ok = ($LASTEXITCODE -eq 0)
    } catch {
        Write-Host $_.Exception.Message -ForegroundColor Red
        $ok = $false
    } finally {
        Pop-Location
        $sw.Stop()
    }

    $status = if ($ok) { 'PASS' } else { 'FAIL' }
    $color = if ($ok) { 'Green' } else { 'Red' }
    Write-Host ("`n[{0}] {1} ({2:n1}s)" -f $status, $Step, $sw.Elapsed.TotalSeconds) -ForegroundColor $color
    Add-Result -Side $Side -Step $Step -Status $status -Seconds $sw.Elapsed.TotalSeconds
}

if ($BackendOnly -and $FrontendOnly) {
    Write-Host 'Choose at most one of -BackendOnly / -FrontendOnly.' -ForegroundColor Red
    exit 1
}

$runBackend = -not $FrontendOnly
$runFrontend = -not $BackendOnly

Write-Host ''
Write-Host 'ECG Question Bank - local verification' -ForegroundColor White
Write-Host "Repository: $RepoRoot" -ForegroundColor DarkGray
Write-Host "Started   : $(Get-Date -Format 'yyyy-MM-dd HH:mm:ss')" -ForegroundColor DarkGray

if ($runBackend) {
    $backendReady = $true

    if (-not (Test-Path (Join-Path $BackendDir 'vendor\autoload.php'))) {
        Add-Result -Side 'Backend' -Step 'Prerequisites (composer install)' -Status 'FAIL' -Seconds 0
        Write-Host ''
        Write-Host 'backend\vendor is missing. Run this first:' -ForegroundColor Red
        Write-Host '  cd backend; composer install' -ForegroundColor Yellow
        $backendReady = $false
    } elseif (-not (Test-Path (Join-Path $BackendDir '.env'))) {
        Add-Result -Side 'Backend' -Step 'Prerequisites (backend\.env)' -Status 'FAIL' -Seconds 0
        Write-Host ''
        Write-Host 'backend\.env is missing. The test suite needs it (CI copies it too). Run:' -ForegroundColor Red
        Write-Host '  cd backend; Copy-Item .env.example .env; php artisan key:generate' -ForegroundColor Yellow
        $backendReady = $false
    }

    if ($backendReady) {
        $savedEap = $ErrorActionPreference
        $ErrorActionPreference = 'Continue'
        try {
            $loadedExtensions = @(& php -m 2>$null)
            if ($LASTEXITCODE -ne 0) { throw 'php -m exited with a failure.' }
            if (($loadedExtensions -notcontains 'fileinfo') -or ($loadedExtensions -notcontains 'zip')) {
                $env:PHP_INI_SCAN_DIR = Join-Path $RepoRoot 'tools\php-ini'
                Write-Host ''
                Write-Host 'PHP fileinfo/zip are not enabled; using tools\php-ini via PHP_INI_SCAN_DIR.' -ForegroundColor DarkYellow
            }
        } catch {
            Write-Host 'Cannot run `php -m`; PHP may not be on PATH.' -ForegroundColor DarkYellow
        } finally {
            $ErrorActionPreference = $savedEap
        }

        $pint = Join-Path $BackendDir 'vendor\bin\pint'
        if (Test-Path "$pint.bat") { $pint = "$pint.bat" }

        Invoke-Step -Side 'Backend' -Step 'Laravel Pint (code style, --test)' -WorkingDir $BackendDir -Command @($pint, '--test')
        Invoke-Step -Side 'Backend' -Step 'PHPUnit (php artisan test)' -WorkingDir $BackendDir -Command @('php', 'artisan', 'test')
    }
}

if ($runFrontend) {
    if (-not (Test-Path (Join-Path $FrontendDir 'node_modules'))) {
        Add-Result -Side 'Frontend' -Step 'Prerequisites (npm install)' -Status 'FAIL' -Seconds 0
        Write-Host ''
        Write-Host 'frontend\node_modules is missing. Run this first:' -ForegroundColor Red
        Write-Host '  cd frontend; npm install' -ForegroundColor Yellow
    } else {
        Invoke-Step -Side 'Frontend' -Step 'ESLint (--max-warnings 0)' -WorkingDir $FrontendDir -Command @('npm', 'run', 'lint')
        Invoke-Step -Side 'Frontend' -Step 'TypeScript (tsc -b)' -WorkingDir $FrontendDir -Command @('npx', '--no-install', 'tsc', '-b', '--pretty', 'false')
        Invoke-Step -Side 'Frontend' -Step 'Vitest (run once)' -WorkingDir $FrontendDir -Command @('npm', 'run', 'test')
        Invoke-Step -Side 'Frontend' -Step 'Vite production build' -WorkingDir $FrontendDir -Command @('npm', 'run', 'build')
        Invoke-Step -Side 'Frontend' -Step 'Playwright smoke (npm run smoke)' -WorkingDir $FrontendDir -Command @('npm', 'run', 'smoke')
    }
}

$elapsed = (Get-Date) - $overallStart
$failed = @($results | Where-Object { $_.Status -eq 'FAIL' })
$passed = @($results | Where-Object { $_.Status -eq 'PASS' })

Write-Host ''
Write-Host 'Summary' -ForegroundColor White
Write-Host ('=' * 72) -ForegroundColor DarkGray
$results | Format-Table -AutoSize | Out-Host
Write-Host ('=' * 72) -ForegroundColor DarkGray

if ($failed.Count -gt 0) {
    Write-Host ("VERIFICATION FAILED: {0} passed, {1} failed ({2:m\:ss} total)" -f $passed.Count, $failed.Count, $elapsed) -ForegroundColor Red
    foreach ($f in $failed) {
        Write-Host ("  FAIL  [{0}] {1}" -f $f.Side, $f.Step) -ForegroundColor Red
    }
    exit 1
}

Write-Host ("ALL CHECKS PASSED: {0} steps ({1:m\:ss} total)" -f $passed.Count, $elapsed) -ForegroundColor Green
exit 0
