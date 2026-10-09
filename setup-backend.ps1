<#
.SYNOPSIS
  Sets up the Laravel backend from a fresh clone: installs Composer
  dependencies, copies .env.example -> .env, generates an app key,
  runs migrations + seeders, then runs Pint (style check) and the
  PHPUnit test suite.

.DESCRIPTION
  Use this script ONCE after cloning the repository (or whenever you
  want to reset your local .env / DB state). It must be run from the
  REPOSITORY ROOT (the directory that contains backend\ and frontend\).

  Prerequisites (install first and restart your shell):
    - PHP 8.2+ with extensions: mbstring, bcmath, openssl, pdo_mysql,
      curl, dom, fileinfo, xml, redis
    - Composer 2.x        (https://getcomposer.org/download/)
    - MySQL 8.0+          (edit .env DB_* section after copy)
    - Redis 7+            (optional for local dev without cache/queues)

  If you get "The term 'php' / 'composer' is not recognized", install
  them first and add to your system PATH, then re-open PowerShell.
#>

[CmdletBinding()]
param(
    # Skip the "composer install" step if you already ran it.
    [switch]$SkipInstall,

    # Skip running migrations + seeders (e.g. if you haven't configured DB yet).
    [switch]$SkipMigrations,

    # Skip running Pint + PHPUnit at the end.
    [switch]$SkipTests
)

$ErrorActionPreference = 'Stop'

$RepoRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
$BackendDir = Join-Path $RepoRoot 'backend'

if (-not (Test-Path (Join-Path $BackendDir 'composer.json'))) {
    throw "Could not find backend\composer.json. Run this script from the REPOSITORY ROOT."
}

Write-Host "`n==> Backend setup started. Working directory: $BackendDir`n" -ForegroundColor Cyan

# --- 1. Composer install --------------------------------------------------
if (-not $SkipInstall) {
    Write-Host '[1/4] Installing Composer dependencies...' -ForegroundColor Green
    Push-Location $BackendDir
    try {
        & composer install --prefer-dist --no-interaction --no-progress --ansi
        if ($LASTEXITCODE -ne 0) { throw "'composer install' exited with code $LASTEXITCODE" }
    } finally { Pop-Location }
} else {
    Write-Host '[1/4] Skipping composer install (-SkipInstall was passed).' -ForegroundColor DarkGray
}

# --- 2. .env file + app key ----------------------------------------------
Write-Host '[2/4] Configuring .env and generating APP_KEY...' -ForegroundColor Green
Push-Location $BackendDir
try {
    $EnvExample = Join-Path $BackendDir '.env.example'
    $EnvFile    = Join-Path $BackendDir '.env'

    if (-not (Test-Path $EnvFile)) {
        Copy-Item $EnvExample $EnvFile -ErrorAction Stop
        Write-Host '    Copied .env.example -> .env' -ForegroundColor DarkGray
    } else {
        Write-Host '    .env already exists, skipping copy.' -ForegroundColor DarkGray
    }

    $AppKeyLine = Select-String -Path $EnvFile -Pattern '^APP_KEY=.$' -SimpleMatch
    if (-not $AppKeyLine -or $AppKeyLine.Line -match '^APP_KEY=\s*$') {
        & php artisan key:generate --ansi --force
        if ($LASTEXITCODE -ne 0) { throw "'php artisan key:generate' failed with code $LASTEXITCODE" }
    } else {
        Write-Host '    APP_KEY already set, skipping key generation.' -ForegroundColor DarkGray
    }
} finally { Pop-Location }

# --- 3. Migrations + seeders ---------------------------------------------
if (-not $SkipMigrations) {
    Write-Host '[3/4] Running migrations and seeders...' -ForegroundColor Green
    Push-Location $BackendDir
    try {
        & php artisan migrate:fresh --seed --ansi
        if ($LASTEXITCODE -ne 0) {
            Write-Warning @'
   Migrate/seed exited with a non-zero code.
   * Did you configure DB_HOST/DB_DATABASE/DB_USERNAME/DB_PASSWORD in backend\.env?
   * Is your MySQL server running?
   * To skip this step next time, re-run with -SkipMigrations.
'@
        }
    } finally { Pop-Location }
} else {
    Write-Host '[3/4] Skipping migrations (-SkipMigrations was passed).' -ForegroundColor DarkGray
}

# --- 4. Pint (dry-run) + PHPUnit -----------------------------------------
if (-not $SkipTests) {
    Write-Host '[4/4] Running Pint style check and PHPUnit tests...' -ForegroundColor Green
    Push-Location $BackendDir
    try {
        $PintBin = Join-Path $BackendDir 'vendor\bin\pint'
        if (Test-Path $PintBin) {
            Write-Host '    Laravel Pint (dry-run, reporting only):' -ForegroundColor Yellow
            & $PintBin --test --ansi
            Write-Host "    Pint exit code: $LASTEXITCODE" -ForegroundColor DarkGray
            if ($LASTEXITCODE -ne 0) {
                Write-Warning '    Pint found style issues. Run ".\vendor\bin\pint" in backend\ to auto-fix.'
            }
        } else {
            Write-Warning "    vendor\bin\pint not found — did composer install succeed?"
        }

        Write-Host "`n    PHPUnit test suite (SQLite in-memory):" -ForegroundColor Yellow
        & php artisan test --ansi
        if ($LASTEXITCODE -ne 0) {
            throw "Tests failed with exit code $LASTEXITCODE"
        }
    } finally { Pop-Location }
} else {
    Write-Host '[4/4] Skipping tests (-SkipTests was passed).' -ForegroundColor DarkGray
}

Write-Host "`n==> Backend setup complete. " -ForegroundColor Cyan -NoNewline
Write-Host "Run .\start-backend.ps1 next.`n" -ForegroundColor Green
