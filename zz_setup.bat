@echo off
setlocal
cd /d "%~dp0"
set "PHP=C:\xampp\php\php.exe"
set "MYSQL=C:\xampp\mysql\bin\mysql.exe"
if not exist "%PHP%" (
  echo [X] PHP XAMPP tidak dijumpai di %PHP%
  pause & exit /b 1
)
echo [0] Pasang .env localhost (asal dari hosting disimpan sebagai .env.ASAL-DARI-HOSTING)...
pushd "fiestav2.my"
if exist "zz_localhost_env.txt" (
  if exist ".env" if not exist ".env.ASAL-DARI-HOSTING" ren ".env" ".env.ASAL-DARI-HOSTING"
  copy /y "zz_localhost_env.txt" ".env" >nul
  "%PHP%" "%~dp0jana_kunci.php" ".env"
)
popd
if not exist "%MYSQL%" (
  echo [X] MySQL XAMPP tidak dijumpai di %MYSQL%
  pause & exit /b 1
)
"%MYSQL%" -u root -e "SELECT 1" >nul 2>nul
if errorlevel 1 (
  echo [X] MySQL belum berjalan. Buka XAMPP Control Panel dan tekan Start pada MySQL.
  pause & exit /b 1
)
echo [1] Cipta semula pangkalan data zz_ffarena (data dummy sahaja)...
"%MYSQL%" -u root -e "DROP DATABASE IF EXISTS `zz_ffarena`; CREATE DATABASE `zz_ffarena` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
if errorlevel 1 ( echo [X] Gagal cipta DB & pause & exit /b 1 )
cd /d "%~dp0fiestav2.my"
echo [2] Buang cache config production lama (bootstrap\cache)...
del /q "bootstrap\cache\config.php" "bootstrap\cache\routes-v7.php" "bootstrap\cache\services.php" "bootstrap\cache\packages.php" 2>nul
if not exist "storage\app\zz-demo-vault\data" mkdir "storage\app\zz-demo-vault\data"
if not exist "storage\app\zz-demo-vault\documents" mkdir "storage\app\zz-demo-vault\documents"
echo [3] Cipta jadual + peranan + konfigurasi kejohanan...
"%PHP%" artisan migrate:fresh --seed --force
if errorlevel 1 ( echo [X] Migrate gagal - Laravel perlukan PHP 8.2+. & pause & exit /b 1 )
"%PHP%" artisan ffarena:vault-init
echo [4] Isi data dummy (akaun demo, sekolah, pasukan)...
"%PHP%" zz_demo_seed.php
if errorlevel 1 ( echo [X] Data dummy gagal & pause & exit /b 1 )
"%PHP%" artisan storage:link >nul 2>nul
cd /d "%~dp0"
echo.
echo SIAP. Maklumat log masuk: zz_LOGIN-INFO.txt  - seterusnya klik zz_start.bat
start "" notepad "%CD%\zz_LOGIN-INFO.txt"
pause
