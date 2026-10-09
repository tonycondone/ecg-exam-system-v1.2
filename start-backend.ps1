<#
.SYNOPSIS
  Starts the Laravel backend dev server on http://localhost:8000.

.DESCRIPTION
  Run this AFTER .\setup-backend.ps1 has completed successfully. The
  script stays in the foreground (HTTP server blocks) — press Ctrl+C
  to stop it. Open a second PowerShell window and run
  .\start-frontend.ps1 to start the React SPA dev server alongside it.
#>

[CmdletBinding()]
param(
    [int]$Port = 8000,
    [string]$Host = '127.0.0.1'
)

$ErrorActionPreference = 'Stop'

$RepoRoot  = Split-Path -Parent $MyInvocation.MyCommand.Path
$BackendDir = Join-Path $RepoRoot 'backend'

if (-not (Test-Path (Join-Path $BackendDir 'artisan'))) {
    throw "Could not find backend\artisan. Run this script from the REPOSITORY ROOT."
}

Push-Location $BackendDir
try {
    Write-Host "`n==> Starting Laravel dev server on http://${Host}:${Port}`n" -ForegroundColor Cyan
    & php artisan serve --host=$Host --port=$Port
} finally { Pop-Location }
