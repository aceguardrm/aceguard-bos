@echo off
cd /d "%~dp0"
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0tools\windows\Repair-BOS-PHP.ps1"
if errorlevel 1 pause
