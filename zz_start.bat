@echo off
setlocal
cd /d "%~dp0"
set "PHP=C:\xampp\php\php.exe"
set "MYSQL=C:\xampp\mysql\bin\mysql.exe"
if not exist "%PHP%" (
  echo [X] PHP XAMPP tidak dijumpai di %PHP%
  pause & exit /b 1
)
cd /d "%~dp0fiestav2.my"
echo FF ARENA (demo) di http://127.0.0.1:8002  - tutup tetingkap ini untuk berhenti.
start "" http://127.0.0.1:8002/
"%PHP%" artisan serve --host=127.0.0.1 --port=8002
pause
