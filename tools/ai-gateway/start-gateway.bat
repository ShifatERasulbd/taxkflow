@echo off
rem Chat Intelligence AI gateway (Windows): run this on the machine that has Ollama, and keep it running.
rem It makes the secret token on first start, then listens on http://127.0.0.1:11435 for the tunnel.
rem See docs\chat-intelligence-server.md

setlocal
cd /d "%~dp0"

set PHP=php
where php >nul 2>nul || set PHP=C:\xampp\php\php.exe

if not exist token.txt (
    "%PHP%" -r "file_put_contents('token.txt', bin2hex(random_bytes(32)));"
    echo A new token was made. Put this line in the website's .env:
    echo.
)
for /f "usebackq delims=" %%t in ("token.txt") do set TOKEN=%%t
echo     LOCAL_AI_TOKEN=%TOKEN%
echo.
echo Gateway running on http://127.0.0.1:11435  (close this window to stop it)
"%PHP%" -S 127.0.0.1:11435 gateway.php
