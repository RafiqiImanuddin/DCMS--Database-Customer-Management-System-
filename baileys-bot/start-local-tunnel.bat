@echo off
title DCMS Baileys Bot + Cloudflare Tunnel
cd /d "%~dp0"

echo ==================================================
echo   DCMS BAILEYS BOT + CLOUDFLARE TUNNEL LAUNCHER
echo ==================================================
echo.

if not exist "node_modules" (
    echo [1/2] Menginstall paket npm baileys-bot...
    call npm install --omit=dev
)

echo [2/2] Menjalankan Bot (Port 3000) + Cloudflare Tunnel + Auto-Sync DCMS...
echo   Biarkan jendela ini tetap terbuka (boleh di-minimize).
echo ==================================================
echo.

node local-tunnel.js
pause
