$ErrorActionPreference = "Stop"
$root = Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
Set-Location -LiteralPath $root

$php = (Get-Command php -ErrorAction Stop).Source
$router = Join-Path $root "vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"

foreach ($file in @(".env", "vendor/autoload.php", "public/build/manifest.json")) {
    if (!(Test-Path -LiteralPath (Join-Path $root $file))) {
        throw "Required file missing: $file. Restore or install the local project first."
    }
}
if (!(Test-Path -LiteralPath $router)) {
    throw "Laravel development router missing. Run composer install first."
}

& $php (Join-Path $PSScriptRoot "check-local.php")
if ($LASTEXITCODE -ne 0) { throw "Startup checks failed. Server was not started." }

$listener = New-Object System.Net.Sockets.TcpListener([System.Net.IPAddress]::Loopback, 8081)
try {
    $listener.Start()
} catch {
    throw "Port 8081 is already in use. Close the previous BOS server window and retry."
} finally {
    $listener.Stop()
}

# Run the web server directly so these PHP limits apply to web requests too.
# Artisan serve can spawn a child process that does not inherit command-line -d settings.
$previousWorkers = [Environment]::GetEnvironmentVariable("PHP_CLI_SERVER_WORKERS", "Process")
try {
    [Environment]::SetEnvironmentVariable("PHP_CLI_SERVER_WORKERS", $null, "Process")
    Write-Host "BOS: http://127.0.0.1:8081 - keep this window open. Ctrl+C stops BOS."
    Write-Host "Uploads: 10 MiB per file. Email delivery is disabled locally."
    Start-Process "http://127.0.0.1:8081/login"
    Set-Location -LiteralPath (Join-Path $root "public")
    & $php -d upload_max_filesize=10M -d post_max_size=12M -d display_errors=0 -S 127.0.0.1:8081 -t (Join-Path $root "public") $router
    if ($LASTEXITCODE -ne 0) { throw "BOS server stopped with an error." }
} finally {
    Set-Location -LiteralPath $root
    [Environment]::SetEnvironmentVariable("PHP_CLI_SERVER_WORKERS", $previousWorkers, "Process")
}
