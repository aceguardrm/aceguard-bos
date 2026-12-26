$ErrorActionPreference = "Stop"
$root = Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
Set-Location -LiteralPath $root
$php = (Get-Command php -ErrorAction Stop).Source
$null = Get-Command git -ErrorAction Stop
$null = Get-Command tar.exe -ErrorAction Stop

$listeners = [System.Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties().GetActiveTcpListeners()
if (@($listeners | Where-Object { $_.Port -eq 8081 }).Count -gt 0) {
    throw "Stop BOS with Ctrl+C in its server window before backing up. Keep MariaDB running."
}
Write-Host "Keep BOS and any queue workers stopped until this backup finishes."

$status = @(git -C $root status --porcelain --untracked-files=normal)
if ($LASTEXITCODE -ne 0) { throw "Could not inspect Git status." }
if ($status.Count -gt 0) {
    throw "Commit or preserve outstanding project changes before creating a release backup."
}
$commit = git -C $root rev-parse HEAD
if ($LASTEXITCODE -ne 0) { throw "Could not read the current commit." }

$dumpCommand = Get-Command mariadb-dump.exe -ErrorAction SilentlyContinue
if ($dumpCommand) {
    $dump = $dumpCommand.Source
} else {
    $dump = Get-ChildItem -Path "$env:ProgramFiles\MariaDB*\bin\mariadb-dump.exe" -File -ErrorAction SilentlyContinue |
        Sort-Object FullName -Descending | Select-Object -First 1 -ExpandProperty FullName
}
if (!$dump) { throw "MariaDB dump executable not found under Program Files or PATH." }

$backupRoot = Join-Path $HOME "BOS-Local-Backups"
New-Item -ItemType Directory -Force -Path $backupRoot | Out-Null
$stamp = (Get-Date).ToUniversalTime().ToString("yyyyMMddTHHmmssZ")
$id = [guid]::NewGuid().ToString("N")
$work = Join-Path $backupRoot (".incomplete-" + $id)
$destination = Join-Path $backupRoot ("backup-" + $stamp + "-" + $id.Substring(0,8))
New-Item -ItemType Directory -Path $work | Out-Null

# Restrict the new folder before writing .env, credentials, or database contents.
$sid = [System.Security.Principal.WindowsIdentity]::GetCurrent().User.Value
& icacls.exe $work /inheritance:r /grant:r ("*{0}:(OI)(CI)F" -f $sid) "*S-1-5-18:(OI)(CI)F" | Out-Null
if ($LASTEXITCODE -ne 0) { throw "Could not restrict access to the backup folder." }

$utf8 = New-Object System.Text.UTF8Encoding($false)
try {
    & $php (Join-Path $PSScriptRoot "backup-local.php") $work $dump
    if ($LASTEXITCODE -ne 0) { throw "Database/document export failed." }

    $sql = Join-Path $work "database.sql"
    $compressed = Join-Path $work "database.sql.gz"
    $expectedSqlHash = (Get-FileHash -LiteralPath $sql -Algorithm SHA256).Hash
    $inputStream = [IO.File]::OpenRead($sql)
    try {
        $outputStream = [IO.File]::Create($compressed)
        try {
            $gzip = New-Object IO.Compression.GZipStream($outputStream, [IO.Compression.CompressionMode]::Compress)
            try { $inputStream.CopyTo($gzip) } finally { $gzip.Dispose() }
        } finally { $outputStream.Dispose() }
    } finally { $inputStream.Dispose() }

    $inputStream = [IO.File]::OpenRead($compressed)
    try {
        $gzip = New-Object IO.Compression.GZipStream($inputStream, [IO.Compression.CompressionMode]::Decompress)
        try {
            $sha = [Security.Cryptography.SHA256]::Create()
            try {
                $actualSqlHash = [BitConverter]::ToString($sha.ComputeHash($gzip)).Replace("-", "")
            } finally { $sha.Dispose() }
        } finally { $gzip.Dispose() }
    } finally { $inputStream.Dispose() }
    if ($actualSqlHash -ne $expectedSqlHash) { throw "Compressed database verification failed." }
    Remove-Item -LiteralPath $sql

    $archive = Join-Path $work "app-files.tar.gz"
    & tar.exe -czf $archive -C $root .env storage/app public/build
    if ($LASTEXITCODE -ne 0) { throw "Application archive failed." }
    & tar.exe -tzf $archive | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "Application archive validation failed." }

    # Check the actual archived document bytes against the source snapshot.
    $verify = Join-Path $work ".verify"
    New-Item -ItemType Directory -Path $verify | Out-Null
    & tar.exe -xzf $archive -C $verify
    if ($LASTEXITCODE -ne 0) { throw "Archive extraction check failed." }
    $snapshot = Get-Content -LiteralPath (Join-Path $work "snapshot.json") -Raw -Encoding UTF8 | ConvertFrom-Json
    $documentRoot = [IO.Path]::GetFullPath((Join-Path $verify "storage/app/workspace-documents"))
    $prefix = $documentRoot.TrimEnd('\') + '\'
    foreach ($document in @($snapshot.documents)) {
        $path = [IO.Path]::GetFullPath((Join-Path $documentRoot $document.path))
        if (!$path.StartsWith($prefix, [StringComparison]::OrdinalIgnoreCase) -or !(Test-Path -LiteralPath $path -PathType Leaf)) {
            throw "An archived document is missing or has an invalid path."
        }
        if ((Get-Item -LiteralPath $path).Length -ne $document.size -or
            (Get-FileHash -LiteralPath $path -Algorithm SHA256).Hash -ne $document.sha256) {
            throw "Archived document verification failed."
        }
    }
    if ((Get-FileHash -LiteralPath (Join-Path $verify ".env") -Algorithm SHA256).Hash -ne
        (Get-FileHash -LiteralPath (Join-Path $root ".env") -Algorithm SHA256).Hash) {
        throw "Archived configuration verification failed."
    }
    Remove-Item -LiteralPath $verify -Recurse -Force

    [IO.File]::WriteAllText((Join-Path $work "commit.txt"), $commit.Trim() + [Environment]::NewLine, $utf8)
    $bundle = Join-Path $work "repository.bundle"
    git -C $root bundle create $bundle --all
    if ($LASTEXITCODE -ne 0) { throw "Code bundle creation failed." }
    git -C $root bundle verify $bundle
    if ($LASTEXITCODE -ne 0) { throw "Code bundle verification failed." }

    $readme = @"
BOS laptop recovery point (UTC): $stamp
Database: bos_local
Commit: $($commit.Trim())

database.sql.gz: MariaDB dump.
app-files.tar.gz: original .env / APP_KEY, storage/app and public/build.
repository.bundle: committed code and Git history.
snapshot.json: row counts and document sizes / SHA256 hashes.
SHA256SUMS: checksums of these backup files.

Contains sensitive data and secrets. Keep private and copy securely off this laptop.
Dependency folders are not included. Restore matching locked dependencies separately.
Archive and document checks passed; a full isolated database restore is still required.
Do not import into bos_local merely to test recovery.
"@
    [IO.File]::WriteAllText((Join-Path $work "README.txt"), $readme, $utf8)

    foreach ($temporary in @(".dump-output.log", ".dump-error.log")) {
        $path = Join-Path $work $temporary
        if (Test-Path -LiteralPath $path) { Remove-Item -LiteralPath $path }
    }
    $files = @("database.sql.gz", "app-files.tar.gz", "commit.txt", "repository.bundle", "snapshot.json", "README.txt")
    $lines = foreach ($file in $files) {
        "{0}  {1}" -f (Get-FileHash -LiteralPath (Join-Path $work $file) -Algorithm SHA256).Hash.ToLowerInvariant(), $file
    }
    [IO.File]::WriteAllLines((Join-Path $work "SHA256SUMS"), [string[]]$lines, $utf8)
    foreach ($line in $lines) {
        $expected = $line.Substring(0,64)
        $file = $line.Substring(66)
        if ((Get-FileHash -LiteralPath (Join-Path $work $file) -Algorithm SHA256).Hash -ne $expected) {
            throw "Final checksum verification failed."
        }
    }
    Move-Item -LiteralPath $work -Destination $destination
    Write-Host "BACKUP CREATED AND FILES VERIFIED: $destination" -ForegroundColor Green
    Write-Host ("Archived document contents verified: " + @($snapshot.documents).Count)
    Write-Host "Full isolated database restore remains to be checked."
    Start-Process explorer.exe -ArgumentList ('"{0}"' -f $destination)
} catch {
    Write-Host "Backup incomplete; no complete recovery point was published." -ForegroundColor Red
    Write-Host "Restricted incomplete folder: $work"
    throw
}
