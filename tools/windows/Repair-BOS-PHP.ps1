$ErrorActionPreference = "Stop"
$root = Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
Set-Location -LiteralPath $root
# Herd may expose only a php.bat shim on PATH. ProcessStartInfo needs the real EXE.
$command = Get-Command php -ErrorAction SilentlyContinue
$phpCandidates = @()
if ($command -and $command.Source -and $command.Source.EndsWith(".exe", [StringComparison]::OrdinalIgnoreCase)) {
    $phpCandidates += $command.Source
}
$exeCommand = Get-Command php.exe -ErrorAction SilentlyContinue
if ($exeCommand) { $phpCandidates += $exeCommand.Source }
$phpCandidates += @(
    (Join-Path $HOME ".config\herd\bin\php85\php.exe"),
    (Join-Path $HOME ".config\herd\bin\php84\php.exe"),
    (Join-Path $HOME ".config\herd\bin\php83\php.exe")
)
$php = $phpCandidates | Where-Object { Test-Path -LiteralPath $_ -PathType Leaf } | Select-Object -First 1
if (!$php) {
    throw "No PHP executable found in PATH or standard Herd locations. No configuration was changed."
}

# Capture startup warnings privately so they cannot prevent configuration discovery.
$info = New-Object System.Diagnostics.ProcessStartInfo
$info.FileName = $php
$info.Arguments = "--ini"
$info.UseShellExecute = $false
$info.CreateNoWindow = $true
$info.RedirectStandardOutput = $true
$info.RedirectStandardError = $true
$process = New-Object System.Diagnostics.Process
$process.StartInfo = $info
$null = $process.Start()
$stdoutTask = $process.StandardOutput.ReadToEndAsync()
$stderrTask = $process.StandardError.ReadToEndAsync()
$process.WaitForExit()
$output = $stdoutTask.GetAwaiter().GetResult()
$startupWarnings = $stderrTask.GetAwaiter().GetResult()
$process.Dispose()

$loaded = [regex]::Match($output, '(?m)^Loaded Configuration File:\s*([^\r\n]+)')
if (!$loaded.Success -or $loaded.Groups[1].Value.Trim() -eq "(none)") {
    throw "Could not identify the active php.ini. No configuration was changed."
}
$ini = $loaded.Groups[1].Value.Trim().Trim('"')
if (!(Test-Path -LiteralPath $ini -PathType Leaf)) {
    throw "The active php.ini could not be found. No configuration was changed."
}
$lines = [IO.File]::ReadAllLines($ini)
$changed = 0
for ($i = 0; $i -lt $lines.Length; $i++) {
    $match = [regex]::Match($lines[$i], '^\s*(extension|zend_extension|auto_prepend_file|auto_append_file)\s*=\s*(.+?)\s*$')
    if (!$match.Success) { continue }
    $value = ($match.Groups[2].Value -split ';', 2)[0].Trim()
    if ($value.Length -ge 2 -and
        (($value.StartsWith('"') -and $value.EndsWith('"')) -or
         ($value.StartsWith("'") -and $value.EndsWith("'")))) {
        $value = $value.Substring(1, $value.Length - 2)
    }
    $target = $value.Replace('\\', '\')
    # Only disable missing integrations under the known Herd installation.
    # Database drivers and all unrelated PHP settings are preserved.
    if ($target -match '(?i)^C:\\Program Files\\Herd\\resources\\app\.asar\.unpacked\\resources\\' -and
        $target -match '(?i)(php_redis-8\.5\.dll|php_mongodb-8\.5\.dll|php_herd-8\.5\.dll|dump-loader\.php)$' -and
        !(Test-Path -LiteralPath $target -PathType Leaf)) {
        $lines[$i] = "; BOS repair: referenced Herd file missing. " + $lines[$i]
        $changed++
    }
}
if ($changed -eq 0) {
    Write-Host "No matching missing Herd entries found. No configuration was changed."
} else {
    $backup = $ini + ".before-bos-repair-" + (Get-Date -Format "yyyyMMdd-HHmmss") + "-" + [guid]::NewGuid().ToString("N").Substring(0,8)
    [IO.File]::Copy($ini, $backup, $false)
    [IO.File]::WriteAllLines($ini, $lines, (New-Object System.Text.UTF8Encoding($false)))
    Write-Host "Configuration backup: $backup"
    Write-Host "Disabled missing Herd integrations: $changed"
}

# Run the existing application preflight as well, so startup-loader failures are caught.
& $php -v
if ($LASTEXITCODE -ne 0) { throw "PHP still cannot start. Keep the configuration backup." }
& $php (Join-Path $PSScriptRoot "check-local.php")
if ($LASTEXITCODE -ne 0) {
    throw "BOS preflight did not pass. Check MariaDB is running and send the output."
}
Write-Host "PHP AND BOS LOCAL CHECKS PASSED." -ForegroundColor Green
Write-Host "This repair changes the active PHP configuration; its original copy was retained."
