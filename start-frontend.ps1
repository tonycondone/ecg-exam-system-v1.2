<#
.SYNOPSIS
  Starts the Vite dev server for the React SPA on http://localhost:3000.

.DESCRIPTION
  Run this AFTER .\setup-frontend.ps1 has completed successfully. The
  script stays in the foreground (HMR server blocks) — press Ctrl+C to
  stop it. Open a second PowerShell window and run .\start-backend.ps1
  to start the Laravel API alongside it.
#>

[CmdletBinding()]
param(
    [int]$Port = 3000,
    [switch]$Host  # If passed, listens on 0.0.0.0 so you can hit it from another device.
)

$ErrorActionPreference = 'Stop'

$RepoRoot   = Split-Path -Parent $MyInvocation.MyCommand.Path
$FrontendDir = Join-Path $RepoRoot 'frontend'

if (-not (Test-Path (Join-Path $FrontendDir 'package.json'))) {
    throw "Could not find frontend\package.json. Run this script from the REPOSITORY ROOT."
}

Push-Location $FrontendDir
try {
    $args = @('run', 'dev', '--', "--port=$Port")
    if ($Host) { $args += '--host' }

    $url = "http://localhost:$Port"
    Write-Host "`n==> Starting Vite dev server on $url`n" -ForegroundColor Cyan
    & npm @args
} finally { Pop-Location }
