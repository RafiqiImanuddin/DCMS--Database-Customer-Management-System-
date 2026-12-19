/**
 * DCMS Baileys Bot + Cloudflare Tunnel Supervisor
 * Menjalankan node index.js + cloudflared tunnel secara bersamaan,
 * melakukan auto-restart bila terhenti, dan menyinkronkan URL Quick Tunnel ke DCMS.
 */

const fs = require('fs');
const path = require('path');
const http = require('http');
const { spawn } = require('child_process');

require('dotenv').config({ path: path.join(__dirname, '.env') });

const axios = require('axios');

const PORT = Number(process.env.PORT || 3000);
const DCMS_WEBHOOK_URL = process.env.DCMS_WEBHOOK_URL || 'https://dcms-sosmed.my.id/api/fonnte-webhook';
const DCMS_SESSION_URL = process.env.DCMS_SESSION_URL ||
  (DCMS_WEBHOOK_URL.includes('fonnte-webhook')
    ? DCMS_WEBHOOK_URL.replace('fonnte-webhook', 'baileys-session')
    : 'https://dcms-sosmed.my.id/api/baileys-session');
const DCMS_API_KEY = process.env.DCMS_API_KEY || 'dcms2026';
const AUTO_SYNC_TUNNEL_URL = process.env.AUTO_SYNC_TUNNEL_URL !== 'false';
const TUNNEL_URL_FILE = path.join(__dirname, '.tunnel-url');

let botProc = null;
let tunnelProc = null;
let shuttingDown = false;
let currentTunnelUrl = '';

function resolveCloudflaredBin() {
  const candidates = [
    'C:\\Program Files (x86)\\cloudflared\\cloudflared.exe',
    'C:\\Program Files\\cloudflared\\cloudflared.exe',
    'cloudflared'
  ];
  for (const c of candidates) {
    if (c === 'cloudflared' || fs.existsSync(c)) {
      return c;
    }
  }
  return 'cloudflared';
}

function isLocalBotAlive() {
  return new Promise((resolve) => {
    const req = http.get(`http://127.0.0.1:${PORT}/health`, { timeout: 1500 }, (res) => {
      res.resume();
      resolve(res.statusCode === 200);
    });
    req.on('error', () => resolve(false));
    req.on('timeout', () => {
      req.destroy();
      resolve(false);
    });
  });
}

async function syncTunnelUrlToDCMS(tunnelUrl, attempt = 1) {
  if (!AUTO_SYNC_TUNNEL_URL || !tunnelUrl || tunnelUrl !== currentTunnelUrl) {
    return;
  }

  const sep = DCMS_SESSION_URL.includes('?') ? '&' : '?';
  const endpoint = `${DCMS_SESSION_URL}${sep}action=sync-tunnel-url`;

  try {
    const res = await axios.post(endpoint, {
      url: tunnelUrl,
      sync_broadcast: true
    }, {
      headers: {
        'X-Api-Key': DCMS_API_KEY,
        'Content-Type': 'application/json'
      },
      timeout: 12000
    });

    if (res.data && res.data.success) {
      console.log(`[DCMS Auto-Sync] ✅ URL Tunnel otomatis diperbarui di DCMS: ${tunnelUrl}`);
      return;
    }
  } catch (err) {
    const status = err.response?.status;
    console.warn(`[DCMS Auto-Sync] Percobaan ${attempt} gagal (${status || err.message}).`);
  }

  if (!shuttingDown && attempt < 6) {
    setTimeout(() => {
      syncTunnelUrlToDCMS(tunnelUrl, attempt + 1);
    }, 6000);
  }
}

function handleTunnelChunk(chunk) {
  const text = chunk.toString('utf8');
  process.stdout.write(text);

  const match = text.match(/https:\/\/[a-z0-9-]+\.trycloudflare\.com/i);
  if (match && match[0] && match[0] !== currentTunnelUrl) {
    currentTunnelUrl = match[0];
    try {
      fs.writeFileSync(TUNNEL_URL_FILE, currentTunnelUrl + '\n', 'utf8');
    } catch (_) {}
    console.log(`\n[Tunnel Aktif] 🌐 ${currentTunnelUrl}`);
    syncTunnelUrlToDCMS(currentTunnelUrl, 1);
  }
}

async function startBot() {
  if (shuttingDown) return;

  if (await isLocalBotAlive()) {
    console.log(`[Supervisor] Port ${PORT} sudah aktif (tidak menjalankan proses ganda).`);
    return;
  }

  console.log(`[Supervisor] Menyalakan Baileys Bot di port ${PORT}...`);
  botProc = spawn(process.execPath, [path.join(__dirname, 'index.js')], {
    cwd: __dirname,
    stdio: 'inherit'
  });

  botProc.on('exit', (code) => {
    botProc = null;
    if (!shuttingDown) {
      console.warn(`[Supervisor] Baileys Bot berhenti (code ${code}). Restart dalam 5 detik...`);
      setTimeout(startBot, 5000);
    }
  });
}

function startTunnel() {
  if (shuttingDown) return;

  const bin = resolveCloudflaredBin();
  console.log(`[Supervisor] Membuka Cloudflare Tunnel (${bin})...`);
  tunnelProc = spawn(bin, ['tunnel', '--no-autoupdate', '--url', `http://127.0.0.1:${PORT}`], {
    cwd: __dirname,
    stdio: ['ignore', 'pipe', 'pipe']
  });

  tunnelProc.stdout.on('data', handleTunnelChunk);
  tunnelProc.stderr.on('data', handleTunnelChunk);

  tunnelProc.on('exit', (code) => {
    tunnelProc = null;
    currentTunnelUrl = '';
    if (!shuttingDown) {
      console.warn(`[Supervisor] Cloudflare Tunnel berhenti (code ${code}). Restart dalam 5 detik...`);
      setTimeout(startTunnel, 5000);
    }
  });
}

function shutdown() {
  if (shuttingDown) return;
  shuttingDown = true;
  if (tunnelProc) {
    try { tunnelProc.kill(); } catch (_) {}
  }
  if (botProc) {
    try { botProc.kill(); } catch (_) {}
  }
  setTimeout(() => process.exit(0), 500);
}

process.on('SIGINT', shutdown);
process.on('SIGTERM', shutdown);

(async () => {
  await startBot();
  setTimeout(startTunnel, 2000);
})();
