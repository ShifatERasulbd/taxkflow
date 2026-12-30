@echo off
rem Starts the local AI engines (image engine :8100, Ollama :11434). Options: -Status, -Install, -Uninstall
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0start-engines.ps1" %*
pause
