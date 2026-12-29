param([string]$BackupPath)
$ErrorActionPreference = "Stop"
$root = Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
Set-Location -LiteralPath $root
$php = (Get-Command php -ErrorAction Stop).Source
$composer = (Get-Command composer -ErrorAction Stop).Source
$null = Get-Command git -ErrorAction Stop
$null = Get-Command tar.exe -ErrorAction Stop

if (!$BackupPath) {
    $latest = Get-ChildItem -LiteralPath (Join-Path $HOME "BOS-Local-Backups") -Directory |
        Where-Object { $_.Name -match '^backup-\d{8}T\d{6}Z-[a-f0-9]{8}$' } |
        Sort-Object Name -Descending | Select-Object -First 1
    if (!$latest) { throw "No completed laptop backup found." }
    $BackupPath = $latest.FullName
}
$BackupPath = (Resolve-Path -LiteralPath $BackupPath).Path
$files = @("database.sql.gz", "app-files.tar.gz", "commit.txt", "repository.bundle", "snapshot.json", "README.txt")
$seen = @()
$manifest = @(Get-Content -LiteralPath (Join-Path $BackupPath "SHA256SUMS"))
if ($manifest.Count -ne $files.Count) { throw "Unexpected backup checksum manifest." }
foreach ($line in $manifest) {
    if ($line -notmatch '^([a-fA-F0-9]{64})  (.+)$') { throw "Invalid backup checksum entry." }
    $expected = $Matches[1]
    $file = $Matches[2]
    if ($file -notin $files -or $file -in $seen) { throw "Unexpected or duplicate backup file." }
    if ((Get-FileHash -LiteralPath (Join-Path $BackupPath $file) -Algorithm SHA256).Hash -ne $expected) {
        throw "Backup checksum failed: $file"
    }
    $seen += $file
}
$commit = (Get-Content -LiteralPath (Join-Path $BackupPath "commit.txt") -Raw).Trim()
if ($commit -notmatch '^[a-f0-9]{40}$') { throw "Unexpected backup commit identifier." }

$clientCommand = Get-Command mariadb.exe -ErrorAction SilentlyContinue
if ($clientCommand) { $client = $clientCommand.Source } else {
    $client = Get-ChildItem -Path "$env:ProgramFiles\MariaDB*\bin\mariadb.exe" -File -ErrorAction SilentlyContinue |
        Sort-Object FullName -Descending | Select-Object -First 1 -ExpandProperty FullName
}
if (!$client) { throw "MariaDB client not found." }

$recoveryRoot = Join-Path $HOME "BOS-Restore-Checks"
New-Item -ItemType Directory -Force -Path $recoveryRoot | Out-Null
$work = Join-Path $recoveryRoot ("check-" + [guid]::NewGuid().ToString("N"))
New-Item -ItemType Directory -Path $work | Out-Null
$sid = [System.Security.Principal.WindowsIdentity]::GetCurrent().User.Value
& icacls.exe $work /inheritance:r /grant:r ("*{0}:(OI)(CI)F" -f $sid) "*S-1-5-18:(OI)(CI)F" | Out-Null
if ($LASTEXITCODE -ne 0) { throw "Could not restrict recovery folder access." }

$app = Join-Path $work "app"
$bundle = Join-Path $BackupPath "repository.bundle"
git clone --quiet --no-checkout -- $bundle $app
if ($LASTEXITCODE -ne 0) { throw "Code bundle clone failed." }
git -C $app checkout --quiet --detach $commit
if ($LASTEXITCODE -ne 0) { throw "Recovery commit checkout failed." }
$restoredCommit = git -C $app rev-parse HEAD
if ($LASTEXITCODE -ne 0 -or $restoredCommit.Trim() -ne $commit) { throw "Restored commit mismatch." }

$archive = Join-Path $BackupPath "app-files.tar.gz"
$entries = @(& tar.exe -tzf $archive)
if ($LASTEXITCODE -ne 0) { throw "Cannot inspect application archive." }
foreach ($entry in $entries) {
    $entry = $entry.Replace('\', '/').TrimEnd('/')
    if ($entry -match '(^/|^[A-Za-z]:|(^|/)\.\.(/|$))' -or
        !($entry -eq ".env" -or $entry -eq "storage/app" -or $entry.StartsWith("storage/app/") -or
          $entry -eq "public/build" -or $entry.StartsWith("public/build/"))) {
        throw "Unexpected application archive entry."
    }
}
& tar.exe -xzf $archive -C $app
if ($LASTEXITCODE -ne 0) { throw "Application extraction failed." }
Copy-Item -LiteralPath (Join-Path $BackupPath "snapshot.json") -Destination (Join-Path $work "snapshot.json")

$inputStream = [IO.File]::OpenRead((Join-Path $BackupPath "database.sql.gz"))
try {
    $gzip = New-Object IO.Compression.GZipStream($inputStream, [IO.Compression.CompressionMode]::Decompress)
    try {
        $outputStream = [IO.File]::Create((Join-Path $work "database.sql"))
        try { $gzip.CopyTo($outputStream) } finally { $outputStream.Dispose() }
    } finally { $gzip.Dispose() }
} finally { $inputStream.Dispose() }

# Clear process-level overrides only temporarily. The working project's .env is never edited.
$keys = @("APP_ENV","APP_URL","APP_DEBUG","DB_CONNECTION","DB_HOST","DB_PORT","DB_DATABASE","DB_USERNAME","DB_PASSWORD","DB_URL","DB_SOCKET","MAIL_MAILER","QUEUE_CONNECTION","CACHE_STORE","SESSION_DRIVER","APP_KEY","BOS_VERIFY_ADMIN_PASSWORD")
$previous = @{}
try {
    foreach ($key in $keys) {
        $previous[$key] = [Environment]::GetEnvironmentVariable($key, "Process")
        [Environment]::SetEnvironmentVariable($key, $null, "Process")
    }
    Write-Host "Backup checksums passed. Recovery folder: $work"
    Write-Host "The root password creates only a NEW isolated database and limited account."
    $secret = Read-Host "Local MariaDB root password (not BOS or GitHub)" -AsSecureString
    $pointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secret)
    try {
        $env:BOS_VERIFY_ADMIN_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($pointer)
        & $php (Join-Path $PSScriptRoot "restore-local.php") import $work $client
        if ($LASTEXITCODE -ne 0) { throw "Isolated database import failed." }
    } finally {
        [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($pointer)
        $secret.Dispose()
        Remove-Item Env:BOS_VERIFY_ADMIN_PASSWORD -ErrorAction SilentlyContinue
    }
    Remove-Item -LiteralPath (Join-Path $work "database.sql")

    foreach ($folder in @("bootstrap/cache","storage/framework/cache/data","storage/framework/sessions","storage/framework/views","storage/logs")) {
        New-Item -ItemType Directory -Force -Path (Join-Path $app $folder) | Out-Null
    }
    Push-Location -LiteralPath $app
    try {
        & $composer install --no-interaction --prefer-dist --no-scripts --no-plugins
        if ($LASTEXITCODE -ne 0) { throw "Locked dependency installation failed." }
        & $php artisan package:discover
        if ($LASTEXITCODE -ne 0) { throw "Restored package discovery failed." }
    } finally { Pop-Location }

    & $php (Join-Path $PSScriptRoot "restore-local.php") verify $work $commit
    if ($LASTEXITCODE -ne 0) { throw "Restored application verification failed." }
    Write-Host "RESTORE VERIFIED: $work" -ForegroundColor Green
    Write-Host "The isolated database and restricted recovery folder are retained for review."
    Write-Host "No web server, queue worker, or migration was started."
} finally {
    foreach ($key in $previous.Keys) {
        [Environment]::SetEnvironmentVariable($key, $previous[$key], "Process")
    }
}
