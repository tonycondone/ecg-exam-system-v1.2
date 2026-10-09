$env:PATH = 'C:\Users\tonyc\tools\nodejs;C:\Users\tonyc\tools\php;' + $env:PATH
Set-Location 'C:\Users\tonyc\ecg-exam-system\backend'
Write-Host '=== Backend Setup Script ===' -ForegroundColor Cyan

Write-Host '1/5 Copying .env if missing...'
if (-not (Test-Path '.env')) { Copy-Item .env.example .env ; Write-Host '  Copied .env.example -> .env' } else { Write-Host '  .env already exists' }

Write-Host '2/5 php artisan key:generate...' -ForegroundColor Cyan
& php artisan key:generate --force
Write-Host "  exit=$LASTEXITCODE"

Write-Host '3/5 php artisan optimize:clear...' -ForegroundColor Cyan
& php artisan optimize:clear
Write-Host "  exit=$LASTEXITCODE"

Write-Host '4/5 Laravel Pint DRY RUN (style check)...' -ForegroundColor Cyan
$pint = '.\vendor\bin\pint'
if (Test-Path $pint) {
    & $pint --test
    $pintExit = $LASTEXITCODE
    Write-Host "  Pint exit=$pintExit"
    if ($pintExit -ne 0) {
        Write-Host '4b/5 Auto-running Pint to fix style issues...' -ForegroundColor Magenta
        & $pint
        Write-Host "  After-fix exit=$LASTEXITCODE"
    }
} else {
    Write-Warning '  Pint not found, skipping'
}

Write-Host '5/5 Running PHPUnit TEST SUITE (SQLite in-memory)...' -ForegroundColor Cyan
& php artisan test
Write-Host "  TEST SUITE EXIT=$LASTEXITCODE" -ForegroundColor ($LASTEXITCODE -eq 0 ? 'Green' : 'Red')

Write-Host '=== Backend script done ===' -ForegroundColor Cyan
