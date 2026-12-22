@echo off
setlocal
cd /d "%~dp0"
set "PHP=C:\xampp\php\php.exe"
REM Laravel 13 perlukan PHP 8.3+. XAMPP 8.2: letak PHP lebih baharu dalam C:\xampp\php86
if exist "C:\xampp\php86\php.exe" set "PHP=C:\xampp\php86\php.exe"
if exist "C:\xampp\php86\php.exe" set "PHPRC=%~dp0zz_php"
set "MYSQL=C:\xampp\mysql\bin\mysql.exe"
if not exist "%PHP%" (
  echo [X] PHP XAMPP tidak dijumpai di %PHP%
  pause & exit /b 1
)
"%PHP%" -r "exit(PHP_VERSION_ID >= 80300 ? (extension_loaded('pdo_mysql') ? 0 : 1) : 1);"
if errorlevel 1 (
  echo [X] Perlu PHP 8.3 ke atas dengan pdo_mysql. Yang dijumpai: %PHP%
  "%PHP%" --ini > zz_setup.log 2>&1
  "%PHP%" -m >> zz_setup.log 2>&1
  pause
  exit /b 1
)
cd /d "%~dp0laravel-app"
echo FF ARENA (demo) di http://127.0.0.1:8002  - tutup tetingkap ini untuk berhenti.
start "" http://127.0.0.1:8002/
cd public
"%PHP%" -S 127.0.0.1:8002 "..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php"
pause
