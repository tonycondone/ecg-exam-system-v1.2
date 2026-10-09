<#
.SYNOPSIS
  Sets up the React+TS frontend from a fresh clone: installs npm
  dependencies, copies .env.example -> .env.local, then runs lint,
  typecheck, unit tests, and a production build to verify everything.

.DESCRIPTION
  Use this script ONCE after cloning the repository. It must be run
  from the REPOSITORY ROOT (the directory that contains backend\ and
  frontend\). If Node.js / npm aren't installed yet, install them
  first from https://nodejs.org/ (LTS 20.x recommended), restart
  PowerShell, then re-run.

  After setup completes, run .\start-frontend.ps1 to start the Vite
  dev server.
#>

[CmdletBinding()]
param(
    # Skip npm install if you already ran it.
    [switch]$SkipInstall,

    # Skip ESLint / typecheck / unit tests / build.
    [switch]$SkipChecks
)

$ErrorActionPreference = 'Stop'

$RepoRoot   = Split-Path -Parent $MyInvocation.MyCommand.Path
$FrontendDir = Join-Path $RepoRoot 'frontend'

if (-not (Test-Path (Join-Path $FrontendDir 'package.json'))) {
    throw "Could not find frontend\package.json. Run this script from the REPOSITORY ROOT."
}

Write-Host "`n==> Frontend setup started. Working directory: $FrontendDir`n" -ForegroundColor Cyan

# --- 1. npm install -------------------------------------------------------
if (-not $SkipInstall) {
    Write-Host '[1/3] Installing npm dependencies (this may take a few minutes)...' -ForegroundColor Green
    Push-Location $FrontendDir
    try {
        & npm install --no-audit --no-fund --prefer-offline
        if ($LASTEXITCODE -ne 0) { throw "'npm install' exited with code $LASTEXITCODE" }
    } finally { Pop-Location }
} else {
    Write-Host '[1/3] Skipping npm install (-SkipInstall was passed).' -ForegroundColor DarkGray
}

# --- 2. .env.local --------------------------------------------------------
Write-Host '[2/3] Copying .env.example -> .env.local (if missing)...' -ForegroundColor Green
Push-Location $FrontendDir
try {
    $EnvExample = Join-Path $FrontendDir '.env.example'
    $EnvLocal    = Join-Path $FrontendDir '.env.local'
    if (-not (Test-Path $EnvLocal)) {
        Copy-Item $EnvExample $EnvLocal -ErrorAction Stop
        Write-Host @'
    Copied .env.example -> .env.local

    IMPORTANT: Edit .env.local and set VITE_API_BASE_URL to the URL of
    your backend WITHOUT a trailing slash. Examples:
        VITE_API_BASE_URL=http://localhost:8000/api/v1
        VITE_API_BASE_URL=https://api.your-domain.com/api/v1
'@ -ForegroundColor Yellow
    } else {
        Write-Host '    .env.local already exists, skipping copy.' -ForegroundColor DarkGray
    }
} finally { Pop-Location }

# --- 3. Lint, typecheck, test, build -------------------------------------
if (-not $SkipChecks) {
    Write-Host '[3/3] Running lint, typecheck, unit tests, and production build...' -ForegroundColor Green
    Push-Location $FrontendDir
    try {
        Write-Host "`n    ESLint:" -ForegroundColor Yellow
        & npm run lint -- --max-warnings 0
        if ($LASTEXITCODE -ne 0) { Write-Warning '    ESLint failed. Review the warnings/errors above.' }

        Write-Host "`n    TypeScript type-check:" -ForegroundColor Yellow
        & npx --no-install tsc -b --pretty false
        if ($LASTEXITCODE -ne 0) { throw "TypeScript type-check failed with exit code $LASTEXITCODE" }

        Write-Host "`n    Vitest (run once, CI mode):" -ForegroundColor Yellow
        & npm run test -- --reporter=verbose --run
        if ($LASTEXITCODE -ne 0) { throw "Vitest tests failed with exit code $LASTEXITCODE" }

        Write-Host "`n    Vite production build:" -ForegroundColor Yellow
        & npm run build
        if ($LASTEXITCODE -ne 0) { throw "Production build failed with exit code $LASTEXITCODE" }
    } finally { Pop-Location }
} else {
    Write-Host '[3/3] Skipping checks (-SkipChecks was passed).' -ForegroundColor DarkGray
}

Write-Host "`n==> Frontend setup complete. " -ForegroundColor Cyan -NoNewline
Write-Host "Run .\start-frontend.ps1 next.`n" -ForegroundColor Green
