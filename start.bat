@echo off
cd /d "%~dp0"
where php >nul 2>nul || (echo Open Laragon Terminal in this folder and run start.bat & pause & exit /b 1)
php bin/install.php
if errorlevel 1 (pause & exit /b 1)
start "BidSphere live" php bin/live.php
echo Open http://127.0.0.1:8098 in your browser. Keep both terminals open.
php -S 127.0.0.1:8098 -t public
pause
