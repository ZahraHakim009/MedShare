@echo off
title MedShare - Link Online
cd /d "%~dp0"
echo ==========================================================
echo   MedShare - membuat link online sementara
echo   Pastikan MySQL di XAMPP Control Panel sudah Start (hijau).
echo ==========================================================
echo.
if not exist "C:\xampp\php\php.exe" (
  echo PHP XAMPP tidak ditemukan di C:\xampp\php\php.exe
  pause
  exit /b
)
where cloudflared >nul 2>nul
if errorlevel 1 (
  echo Program cloudflared belum terpasang.
  echo Jalankan dulu perintah ini di Command Prompt, lalu buka file ini lagi:
  echo     winget install --id Cloudflare.cloudflared
  pause
  exit /b
)
rem Folder web = folder yang berisi index.php (folder ini, atau satu tingkat di atasnya)
set "WEB=%~dp0."
if not exist "%~dp0index.php" set "WEB=%~dp0.."
if not exist "%WEB%\index.php" (
  echo File index.php MedShare tidak ditemukan.
  echo Simpan file ini di folder medshare atau di subfolder di dalamnya.
  pause
  exit /b
)
start "MedShare server - JANGAN DITUTUP" "C:\xampp\php\php.exe" -S localhost:8000 -t "%WEB%" "%~dp0tunnel_router.php"
timeout /t 2 >nul
echo Cari baris berisi https://....trycloudflare.com di bawah ini.
echo Bagikan link itu. Untuk berhenti: tekan Ctrl+C, lalu tutup juga jendela "MedShare server".
echo.
cloudflared tunnel --url http://localhost:8000
pause
