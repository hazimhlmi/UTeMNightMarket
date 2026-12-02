@echo off
setlocal
cd /d "%~dp0"

curl.exe --silent --fail --max-time 2 --output NUL http://127.0.0.1:8766/Frontend/index.html
if not errorlevel 1 (
    start "" "http://127.0.0.1:8766/"
    exit /b 0
)

where php.exe >nul 2>&1
if errorlevel 1 (
    echo PHP tidak ditemui. Pastikan PHP Laragon ada dalam PATH.
    pause
    exit /b 1
)

start "UTeMNightMarket PHP" php.exe -d session.name=UTEMNIGHTMARKETSESSID -S 127.0.0.1:8766 -t . router.php
curl.exe --silent --fail --retry 3 --retry-connrefused --retry-delay 1 --max-time 2 --output NUL http://127.0.0.1:8766/Frontend/index.html
if errorlevel 1 (
    echo Server gagal dibuka. Semak tetingkap UTeMNightMarket PHP.
    pause
    exit /b 1
)

start "" "http://127.0.0.1:8766/"
