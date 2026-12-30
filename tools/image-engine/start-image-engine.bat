@echo off
cd /d "%~dp0"
call ".venv\Scripts\activate.bat"
set IMAGE_THREADS=0
uvicorn server:app --host 127.0.0.1 --port 8100
