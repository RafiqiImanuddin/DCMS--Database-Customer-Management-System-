@echo off
title DCMS Baileys Bot + Cloudflare Tunnel
cd /d "%~dp0"

echo ==================================================
echo   DCMS BAILEYS BOT + CLOUDFLARE TUNNEL LAUNCHER
echo ==================================================
echo.

if not exist "node_modules" (
    echo [1/3] Menginstall paket npm baileys-bot...
    call npm install --omit=dev
)

echo [2/3] Menjalankan Baileys Bot di port 3000...
start "DCMS Baileys Bot (Port 3000)" cmd /k "cd /d "%~dp0" && node index.js"

timeout /t 3 /nobreak >nul

echo [3/3] Membuka Cloudflare Tunnel (https://*.trycloudflare.com)...
echo.
echo   Salin URL https://....trycloudflare.com yang muncul di bawah ini
echo   lalu masukkan ke DCMS -> Pengaturan WhatsApp Gateway (URL Baileys).
echo   Biarkan kedua jendela terminal ini tetap terbuka selama dipakai.
echo ==================================================
echo.

if exist "C:\Program Files (x86)\cloudflared\cloudflared.exe" (
    "C:\Program Files (x86)\cloudflared\cloudflared.exe" tunnel --no-autoupdate --url http://127.0.0.1:3000
) else if exist "C:\Program Files\cloudflared\cloudflared.exe" (
    "C:\Program Files\cloudflared\cloudflared.exe" tunnel --no-autoupdate --url http://127.0.0.1:3000
) else (
    cloudflared tunnel --no-autoupdate --url http://127.0.0.1:3000
)
pause
