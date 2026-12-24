/**
 * ==============================================================================
 * DCMS BAILEYS REACTION BOT - AUTO-CLAIM FORMAT KEEP (RENDER.COM / CLOUD PAAS)
 * ==============================================================================
 * Menggunakan @whiskeysockets/baileys untuk mendengarkan reaksi emoji (jempol 👍)
 * dari staf cabang di 18 grup WhatsApp Gadgetmart, dan secara otomatis
 * mengklaim transaksi Format Keep di sistem DCMS ("Siapa Cepat Dia Dapat").
 * ==============================================================================
 */

require('dotenv').config();
const express = require('express');
const axios = require('axios');
const qrcode = require('qrcode');
const path = require('path');
const fs = require('fs');
const crypto = require('crypto');
const pino = require('pino');

// Baileys v7+ menggunakan ESM, dimuat secara dinamis via import() saat startup
let makeWASocket;
let useMultiFileAuthState;
let DisconnectReason;
let fetchLatestWaWebVersion;
let Browsers;
let delay;
let proto;
let downloadMediaMessage;

async function loadBaileys() {
  if (makeWASocket) return;
  const baileys = await import('@whiskeysockets/baileys');
  makeWASocket = baileys.default || baileys.makeWASocket;
  useMultiFileAuthState = baileys.useMultiFileAuthState;
  DisconnectReason = baileys.DisconnectReason;
  fetchLatestWaWebVersion = baileys.fetchLatestWaWebVersion;
  Browsers = baileys.Browsers;
  delay = baileys.delay;
  proto = baileys.proto;
  downloadMediaMessage = baileys.downloadMediaMessage;
}

// ==============================================================================
// 1. KONFIGURASI APLIKASI
// ==============================================================================
const PORT = process.env.PORT || 3000;
const DCMS_WEBHOOK_URL = process.env.DCMS_WEBHOOK_URL || 'https://dcms-sosmed.my.id/api/fonnte-webhook';
const DCMS_INBOX_WEBHOOK_URL = process.env.DCMS_INBOX_WEBHOOK_URL || 
  (DCMS_WEBHOOK_URL.includes('fonnte-webhook') 
    ? DCMS_WEBHOOK_URL.replace('fonnte-webhook', 'watzap-webhook') 
    : 'https://dcms-sosmed.my.id/api/watzap-webhook');
const DCMS_SESSION_URL = process.env.DCMS_SESSION_URL || 
  (DCMS_WEBHOOK_URL.includes('fonnte-webhook') 
    ? DCMS_WEBHOOK_URL.replace('fonnte-webhook', 'baileys-session') 
    : 'https://dcms-sosmed.my.id/api/baileys-session');
const DCMS_API_KEY = process.env.DCMS_API_KEY || 'dcms2026';
const SESSION_KEY = (process.env.SESSION_KEY || 'default').trim() || 'default';
const ENABLE_KEEP_LISTENER = process.env.ENABLE_KEEP_LISTENER !== 'false';
const ENABLE_CRON = process.env.ENABLE_CRON !== 'false';
const RENDER_EXTERNAL_URL = process.env.RENDER_EXTERNAL_URL || '';
const ENABLE_EXTRA_SESSIONS = process.env.ENABLE_EXTRA_SESSIONS
  ? process.env.ENABLE_EXTRA_SESSIONS !== 'false'
  : (!RENDER_EXTERNAL_URL || SESSION_KEY !== 'default');
const DCMS_SESSION_ENDPOINT = SESSION_KEY === 'default'
  ? DCMS_SESSION_URL
  : `${DCMS_SESSION_URL}${DCMS_SESSION_URL.includes('?') ? '&' : '?'}session=${encodeURIComponent(SESSION_KEY)}`;
const DCMS_BASE_URL = process.env.DCMS_BASE_URL || (
  DCMS_WEBHOOK_URL.includes('/api/') 
    ? DCMS_WEBHOOK_URL.split('/api/')[0] 
    : 'https://dcms-sosmed.my.id'
);
const DCMS_CRON_URL = process.env.DCMS_CRON_URL || `${DCMS_BASE_URL}/system/cron-run?key=${DCMS_API_KEY}`;
const DCMS_FALLBACK_CRON_URL = `${DCMS_BASE_URL}/system/migrate?key=${DCMS_API_KEY}&action=auto-fu-h1`;
const TARGET_GROUPS = (process.env.TARGET_GROUPS || '')
  .split(',')
  .map(g => g.trim())
  .filter(Boolean);

const logger = pino({ level: 'info' });

// State Runtime Multi-Session Bot (Map<sessionKey, SessionContext>)
const sessions = new Map();

function normalizeSessionKey(rawKey) {
  const cleaned = String(rawKey || '')
    .trim()
    .toLowerCase()
    .replace(/[^a-z0-9_-]/g, '');
  return cleaned || SESSION_KEY;
}

function buildSessionEndpoint(sessionKey) {
  const sep = DCMS_SESSION_URL.includes('?') ? '&' : '?';
  return `${DCMS_SESSION_URL}${sep}session=${encodeURIComponent(sessionKey || 'default')}`;
}

function resolveSessionAuthDir(sessionKey) {
  if (sessionKey === SESSION_KEY) {
    return path.join(__dirname, 'auth_info');
  }
  return path.join(__dirname, 'auth_sessions', sessionKey);
}

function getOrCreateSession(rawKey) {
  const key = normalizeSessionKey(rawKey);
  if (!sessions.has(key)) {
    sessions.set(key, {
      key,
      authDir: resolveSessionAuthDir(key),
      dcmsSessionEndpoint: buildSessionEndpoint(key),
      sock: null,
      connectionState: 'DISCONNECTED',
      currentQR: null,
      currentPairingCode: null,
      connectedUser: null,
      isSessionRestoredFromDCMS: false,
      lastSessionPushedAt: null,
      lastSessionPushedMs: null,
      lastPushedFileHashes: new Map(),
      pushSessionTimeout: null,
      isPushingSession: false,
      isStartingSocket: false,
      reconnectTimer: null,
      isDestroyed: false,
    });
  }
  return sessions.get(key);
}

function getDefaultSession() {
  return getOrCreateSession(SESSION_KEY);
}

function getSessionFromRequest(req) {
  const raw = req?.body?.session || req?.query?.session || req?.headers?.['x-session-key'] || SESSION_KEY;
  return getOrCreateSession(raw);
}

function formatSessionStatusPayload(ctx) {
  const botPhone = ctx.connectedUser?.id ? ctx.connectedUser.id.split(':')[0].replace(/\D/g, '') : null;
  return {
    success: true,
    session: ctx.key,
    connected: ctx.connectionState === 'CONNECTED',
    state: ctx.connectionState,
    phone: botPhone,
    name: ctx.connectedUser?.name || (ctx.key === 'default' ? 'Bot DCMS' : `Bot ${ctx.key}`),
    hasQR: Boolean(ctx.currentQR),
    qr: ctx.currentQR,
    uptime: Math.round(process.uptime()),
    cloudAutoSave: {
      enabled: true,
      restoredFromDCMS: ctx.isSessionRestoredFromDCMS,
      lastPushedAt: ctx.lastSessionPushedAt
    },
    timestamp: new Date().toISOString()
  };
}

// Riwayat buffer in-memory + persisten untuk pesan keep (maksimal 1.000 pesan terakhir)
const MESSAGE_CACHE_FILE = path.join(__dirname, 'keep-message-cache.json');
const messageCache = new Map();
const MAX_CACHE = 1000;
const revokedMessageCache = new Set();
let saveMessageCacheTimer = null;

try {
  if (fs.existsSync(MESSAGE_CACHE_FILE)) {
    const savedEntries = JSON.parse(fs.readFileSync(MESSAGE_CACHE_FILE, 'utf8'));
    if (Array.isArray(savedEntries)) {
      savedEntries.slice(-MAX_CACHE).forEach(([k, v]) => {
        if (k && v) messageCache.set(k, v);
      });
    }
  }
} catch (e) {}

function schedulePersistMessageCache() {
  if (saveMessageCacheTimer) clearTimeout(saveMessageCacheTimer);
  saveMessageCacheTimer = setTimeout(() => {
    try {
      const entries = Array.from(messageCache.entries()).slice(-MAX_CACHE);
      fs.writeFile(MESSAGE_CACHE_FILE, JSON.stringify(entries), () => {});
    } catch (e) {}
  }, 1500);
}

// Pemetaan in-memory LID <-> nomor WhatsApp asli & pushName pengirim agar reaksi tetap akurat di Baileys v7
const lidPhoneMap = new Map();
const jidPushNameMap = new Map();
const recentReactionEvents = new Map();

function normalizePhoneDigits(raw) {
  let digits = String(raw || '').replace(/@.+$/, '').split(':')[0].replace(/\D/g, '');
  if (digits.startsWith('0') && digits.length >= 9) {
    digits = '62' + digits.substring(1);
  }
  return digits;
}

function isRealPhoneDigits(digits) {
  if (!digits) return false;
  // Nomor LID WhatsApp umumnya >= 14-15 digit dan tidak diawali kode telepon Indonesia 628/62
  if (digits.startsWith('628')) {
    return digits.length >= 10 && digits.length <= 14;
  }
  return digits.length >= 9 && digits.length <= 13;
}

function rememberJidIdentity(jidA, jidB, pushName = '') {
  const candidates = [jidA, jidB].filter(Boolean);
  let realPhone = '';
  for (const cand of candidates) {
    if (String(cand).includes('@s.whatsapp.net')) {
      const p = normalizePhoneDigits(cand);
      if (isRealPhoneDigits(p)) {
        realPhone = p;
        break;
      }
    }
  }
  if (realPhone) {
    for (const cand of candidates) {
      const s = String(cand);
      if (s.includes('@lid')) {
        const lidKey = s.replace(/@.+$/, '').split(':')[0];
        if (lidKey) {
          lidPhoneMap.set(s, realPhone);
          lidPhoneMap.set(lidKey, realPhone);
        }
      }
    }
  }
  const cleanName = String(pushName || '').trim();
  if (cleanName) {
    for (const cand of candidates) {
      const baseKey = String(cand).replace(/@.+$/, '').split(':')[0];
      if (baseKey) jidPushNameMap.set(baseKey, cleanName);
    }
    if (realPhone) jidPushNameMap.set(realPhone, cleanName);
  }
}

// Riwayat raw message store untuk merespon Signal Protocol retry receipts ("Waiting for this message")
const rawMessageStore = new Map();
const MAX_RAW_MESSAGES = 2000;

function saveRawMessage(id, message) {
  if (!id || !message) return;
  rawMessageStore.set(id, message);
  if (rawMessageStore.size > MAX_RAW_MESSAGES) {
    const first = rawMessageStore.keys().next().value;
    rawMessageStore.delete(first);
  }
}

// Riwayat log aktivitas reaksi (maksimal 40 log terakhir untuk tampilan dashboard)
const reactionLogs = [];
const MAX_LOGS = 40;

// Riwayat log runtime terpadu (Cron Scheduler, Reaksi, Pesan Keluar, Event Sistem)
const runtimeLogs = [];
const MAX_RUNTIME_LOGS = 120;

const cronStats = {
  interval: '5 Menit',
  total_runs: 0,
  successful_runs: 0,
  failed_runs: 0,
  last_run_time: null,
  last_status: 'INITIALIZING',
  last_message: 'Menunggu inisialisasi socket Baileys'
};

function addRuntimeLog(type, level, message, detail = null) {
  const entry = {
    id: Date.now() + Math.random().toString(36).substring(2, 6),
    time: new Date().toLocaleTimeString('id-ID', { timeZone: 'Asia/Makassar', hour12: false }) + ' WITA',
    timestamp: new Date().toISOString(),
    type,   // 'CRON', 'REACTION', 'SEND', 'SYSTEM', 'AUTH'
    level,  // 'SUCCESS', 'INFO', 'WARN', 'ERROR'
    message,
    detail
  };
  runtimeLogs.unshift(entry);
  if (runtimeLogs.length > MAX_RUNTIME_LOGS) {
    runtimeLogs.pop();
  }
}

function addReactionLog(log) {
  reactionLogs.unshift({
    id: Date.now() + Math.random().toString(36).substring(2, 6),
    time: new Date().toLocaleTimeString('id-ID', { timeZone: 'Asia/Makassar', hour12: false }) + ' WITA',
    ...log
  });
  if (reactionLogs.length > MAX_LOGS) {
    reactionLogs.pop();
  }

  // Rekam ke runtime log terpadu sesuai jenis event sebenarnya (bukan semuanya dilabeli REACTION)
  const evType = String(log.type || '').toUpperCase();
  const salesLabel = log.sales || log.salesName || 'PIC';
  const groupLabel = log.group || log.groupName || log.groupId || '-';
  const custLabel = log.customer || '-';
  const respLabel = log.response ? String(log.response).trim() : '-';

  if (evType === 'SYSTEM') {
    return; // Sudah dicatat oleh addRuntimeLog('AUTH', ...)
  }

  if (evType === 'CLAIM') {
    const level = log.status === 'BERHASIL' ? 'SUCCESS' : (log.status === 'DITOLAK_LATE' ? 'WARN' : 'ERROR');
    addRuntimeLog(
      'REACTION',
      level,
      `Format Keep di-claim oleh ${salesLabel} (${log.emoji || '👍'})`,
      `Grup: ${groupLabel} | Customer: ${custLabel} | Status: ${log.status || '-'} | Respon: ${respLabel}`
    );
  } else if (evType === 'UNCLAIM') {
    const level = log.status === 'BERHASIL' ? 'INFO' : 'WARN';
    addRuntimeLog(
      'REACTION',
      level,
      `Claim Format Keep dibatalkan oleh ${salesLabel} (${log.emoji || '❌'})`,
      `Grup: ${groupLabel} | Customer: ${custLabel} | Status: ${log.status || '-'} | Respon: ${respLabel}`
    );
  } else if (evType === 'INBOX_IN') {
    addRuntimeLog(
      'CHAT',
      'INFO',
      `Chat Masuk dari ${salesLabel} (${log.emoji || '💬'})`,
      `Nomor: ${custLabel} | Pesan: ${respLabel}`
    );
  } else if (evType === 'INBOX_OUT') {
    addRuntimeLog(
      'SEND',
      'SUCCESS',
      `Pesan WA Terkirim ke ${salesLabel} (${log.emoji || '📤'})`,
      `Tujuan: ${custLabel} | Status: ${log.status || 'TERKIRIM'} | Pesan: ${respLabel}`
    );
  } else {
    addRuntimeLog(
      'REACTION',
      'INFO',
      `Aktivitas ${evType || 'BOT'} oleh ${salesLabel} (${log.emoji || 'ℹ️'})`,
      `Grup: ${groupLabel} | Info: ${respLabel}`
    );
  }
}

// ==============================================================================
// 2. HELPER EKSTRAKSI NOMOR CUSTOMER DARI FORMAT KEEP
// ==============================================================================
function extractCustomerPhone(text) {
  if (!text || typeof text !== 'string') return '';
  const cleanedText = text.replace(/[*_~]/g, '');
  const match = cleanedText.match(/(?:nomor\.?\s*wa|no\.?\s*wa|nomor|no\.?\s*hp|hp|telepon|no\.?\s*whatsapp)\s*[:=\-]\s*([+0-9\s\-]{8,})/i);
  if (match && match[1]) {
    let clean = match[1].replace(/\D/g, '');
    if (clean.startsWith('0')) {
      clean = '62' + clean.substring(1);
    }
    return clean;
  }
  return '';
}

/**
 * Ekstraksi teks dari berbagai tipe struktur pesan WhatsApp Baileys
 * (termasuk disappearing/ephemeralMessage, viewOnce, dan media caption).
 */
function getMessageText(message) {
  if (!message) return '';
  if (message.ephemeralMessage) {
    message = message.ephemeralMessage.message;
  }
  if (message.viewOnceMessage) {
    message = message.viewOnceMessage.message;
  }
  if (!message) return '';
  return message.conversation ||
    message.extendedTextMessage?.text ||
    message.imageMessage?.caption ||
    message.documentMessage?.caption ||
    message.videoMessage?.caption || '';
}

// ==============================================================================
// 3. AUTO-SAVE & SINKRONISASI SESI AUTH CLOUD (ANTI-LOGOUT DARI REDEPLOY RENDER)
// ==============================================================================
/**
 * Memulihkan sesi auth Baileys dari database DCMS saat bot boot di Render.com.
 * Ini memastikan bot tidak perlu scan QR ulang setiap kali Render rebuild/redeploy container.
 */
async function yieldToEventLoop() {
  await new Promise((resolve) => setImmediate(resolve));
}

async function pullSessionFromDCMS(ctx) {
  try {
    logger.info(`[Auto-Save:${ctx.key}] Memeriksa cadangan sesi di database DCMS (${ctx.dcmsSessionEndpoint})...`);
    const res = await axios.get(ctx.dcmsSessionEndpoint, {
      headers: {
        'X-Api-Key': DCMS_API_KEY
      },
      timeout: 25000
    });

    if (res.data && res.data.success && res.data.exists && res.data.session) {
      const sessionFiles = res.data.session;
      const fileNames = Object.keys(sessionFiles);

      if (fileNames.length > 0 && sessionFiles['creds.json']) {
        await fs.promises.mkdir(ctx.authDir, { recursive: true });
        if (!(ctx.lastPushedFileHashes instanceof Map)) {
          ctx.lastPushedFileHashes = new Map();
        }
        ctx.lastPushedFileHashes.clear();

        for (let i = 0; i < fileNames.length; i++) {
          const fileName = path.basename(fileNames[i]);
          const content = sessionFiles[fileNames[i]];
          if (typeof content === 'string') {
            await fs.promises.writeFile(path.join(ctx.authDir, fileName), content, 'utf8');
            ctx.lastPushedFileHashes.set(fileName, hashSessionContent(content));
          }
          if ((i + 1) % 100 === 0) {
            await yieldToEventLoop();
          }
        }

        ctx.isSessionRestoredFromDCMS = true;
        ctx.lastSessionPushedMs = Date.now();
        logger.info(`[Auto-Save:${ctx.key}] ✅ Berhasil memulihkan ${fileNames.length} file sesi dari DCMS!`);
        return true;
      }
    }
    logger.info(`[Auto-Save:${ctx.key}] Belum ada cadangan sesi di DCMS. Menunggu scan QR baru.`);
  } catch (err) {
    logger.warn(`[Auto-Save:${ctx.key}] Gagal memulihkan sesi dari DCMS: ${err.message}`);
  }
  return false;
}

const SESSION_PUSH_MIN_INTERVAL_MS = Math.max(60000, Number(process.env.SESSION_PUSH_MIN_INTERVAL_MS || 600000));
const MAX_INBOX_MEDIA_BYTES = Math.max(256 * 1024, Number(process.env.MAX_INBOX_MEDIA_BYTES || (1536 * 1024)));

function hashSessionContent(content) {
  return crypto.createHash('sha256').update(String(content)).digest('hex');
}

/**
 * Menyimpan perubahan file auth Baileys secara incremental (hemat bandwidth hingga ~90%) ke database DCMS.
 */
function schedulePushSessionToDCMS(ctx) {
  if (ctx.pushSessionTimeout) {
    clearTimeout(ctx.pushSessionTimeout);
  }

  const nowMs = Date.now();
  const isFirstPush = !ctx.lastSessionPushedMs || !(ctx.lastPushedFileHashes instanceof Map) || ctx.lastPushedFileHashes.size === 0;
  const elapsedMs = ctx.lastSessionPushedMs ? (nowMs - ctx.lastSessionPushedMs) : SESSION_PUSH_MIN_INTERVAL_MS;
  const delayMs = isFirstPush
    ? 3000
    : (elapsedMs < SESSION_PUSH_MIN_INTERVAL_MS
        ? Math.max(5000, SESSION_PUSH_MIN_INTERVAL_MS - elapsedMs)
        : 5000);

  ctx.pushSessionTimeout = setTimeout(async () => {
    if (ctx.isPushingSession || ctx.isDestroyed) return;
    ctx.isPushingSession = true;

    try {
      if (!fs.existsSync(ctx.authDir)) return;
      const credsPath = path.join(ctx.authDir, 'creds.json');
      if (!fs.existsSync(credsPath)) return;

      if (!(ctx.lastPushedFileHashes instanceof Map)) {
        ctx.lastPushedFileHashes = new Map();
      }

      const files = await fs.promises.readdir(ctx.authDir);
      const jsonFiles = files.filter((f) => f.endsWith('.json'));
      const jsonSet = new Set(jsonFiles);
      const useIncremental = ctx.lastPushedFileHashes.size > 0;

      const changedPayload = {};
      const nextHashes = new Map();

      for (let i = 0; i < jsonFiles.length; i++) {
        const file = jsonFiles[i];
        const filePath = path.join(ctx.authDir, file);
        const content = await fs.promises.readFile(filePath, 'utf8');
        const h = hashSessionContent(content);
        nextHashes.set(file, h);

        if (!useIncremental || ctx.lastPushedFileHashes.get(file) !== h) {
          changedPayload[file] = content;
        }
        if ((i + 1) % 100 === 0) {
          await yieldToEventLoop();
        }
      }

      const deletedFiles = useIncremental
        ? Array.from(ctx.lastPushedFileHashes.keys()).filter((oldFile) => !jsonSet.has(oldFile) && oldFile !== 'creds.json')
        : [];

      const changedCount = Object.keys(changedPayload).length;
      if (useIncremental && changedCount === 0 && deletedFiles.length === 0) {
        return;
      }
      if (!useIncremental && !changedPayload['creds.json']) return;

      const sendSnapshot = async (payloadObj, incrementalFlag, delList) => {
        return axios.post(ctx.dcmsSessionEndpoint, {
          session: payloadObj,
          incremental: incrementalFlag,
          deleted: delList
        }, {
          headers: {
            'X-Api-Key': DCMS_API_KEY,
            'Content-Type': 'application/json'
          },
          timeout: 25000,
          maxContentLength: 50 * 1024 * 1024,
          maxBodyLength: 50 * 1024 * 1024
        });
      };

      let res;
      try {
        res = await sendSnapshot(changedPayload, useIncremental, deletedFiles);
      } catch (postErr) {
        if (useIncremental && postErr.response?.status === 422 && postErr.response?.data?.full_sync_required) {
          const fullPayload = {};
          for (let i = 0; i < jsonFiles.length; i++) {
            const f = jsonFiles[i];
            fullPayload[f] = await fs.promises.readFile(path.join(ctx.authDir, f), 'utf8');
            if ((i + 1) % 100 === 0) await yieldToEventLoop();
          }
          res = await sendSnapshot(fullPayload, false, []);
        } else {
          throw postErr;
        }
      }

      if (res.data && res.data.success) {
        ctx.lastPushedFileHashes = nextHashes;
        ctx.lastSessionPushedMs = Date.now();
        ctx.lastSessionPushedAt = new Date().toISOString();
        const modeLabel = res.data.incremental ? `diff ${changedCount}/${res.data.count}` : `full ${res.data.count}`;
        logger.info(`[Auto-Save:${ctx.key}] ☁️ Sesi auth WhatsApp dicadangkan ke DCMS (${modeLabel} file).`);
      }
    } catch (err) {
      logger.warn(`[Auto-Save:${ctx.key}] Gagal mencadangkan sesi ke DCMS: ${err.message}`);
    } finally {
      ctx.isPushingSession = false;
    }
  }, delayMs);
}

/**
 * Menghapus sesi auth di database DCMS saat WhatsApp logout permanen / direset.
 */
async function clearSessionInDCMS(ctx) {
  try {
    logger.warn(`[Auto-Save:${ctx.key}] Menghapus sesi auth di database DCMS...`);
    await axios.delete(ctx.dcmsSessionEndpoint, {
      headers: {
        'X-Api-Key': DCMS_API_KEY
      },
      timeout: 10000
    });
    logger.info(`[Auto-Save:${ctx.key}] Sesi auth berhasil dibersihkan dari DCMS.`);
  } catch (err) {
    logger.warn(`[Auto-Save:${ctx.key}] Gagal menghapus sesi di DCMS: ${err.message}`);
  }
}

/**
 * Mereset seluruh sesi Baileys tertentu (dan opsional menghapusnya permanen tanpa reconnect).
 */
async function resetBaileysSession(ctx, reason = 'Reset manual diminta oleh pengguna', shouldDestroy = false) {
  logger.warn(`[Reset:${ctx.key}] Reset sesi Baileys (${reason}) | destroy=${shouldDestroy}`);

  if (ctx.pushSessionTimeout) {
    clearTimeout(ctx.pushSessionTimeout);
    ctx.pushSessionTimeout = null;
  }
  if (ctx.reconnectTimer) {
    clearTimeout(ctx.reconnectTimer);
    ctx.reconnectTimer = null;
  }
  if (shouldDestroy) {
    ctx.isDestroyed = true;
  }

  try {
    if (ctx.sock) {
      try { ctx.sock.ev.removeAllListeners(); } catch (e) {}
      try { ctx.sock.end(); } catch (e) {}
      try { ctx.sock.ws?.close(); } catch (e) {}
      ctx.sock = null;
    }
  } catch (err) {
    logger.warn(`[Reset:${ctx.key}] Error saat menutup socket lama: ` + err.message);
  }

  ctx.connectionState = 'DISCONNECTED';
  ctx.currentQR = null;
  ctx.currentPairingCode = null;
  ctx.connectedUser = null;
  ctx.isSessionRestoredFromDCMS = false;
  ctx.lastSessionPushedAt = null;

  await clearSessionInDCMS(ctx);

  try {
    if (fs.existsSync(ctx.authDir)) {
      fs.rmSync(ctx.authDir, { recursive: true, force: true });
      logger.info(`[Reset:${ctx.key}] Folder ${ctx.authDir} berhasil dihapus.`);
    }
  } catch (e) {
    logger.warn(`[Reset:${ctx.key}] Gagal menghapus folder auth: ` + e.message);
  }

  if (shouldDestroy) {
    sessions.delete(ctx.key);
    return true;
  }

  ctx.isDestroyed = false;
  setTimeout(() => {
    logger.info(`[Reset:${ctx.key}] Memulai socket fresh untuk scan QR code nomor baru...`);
    startBaileysSocket(ctx).catch(err => logger.error(`[Reset:${ctx.key}] Gagal start fresh socket:`, err));
  }, 1200);

  return true;
}

// ==============================================================================
// 4. INISIALISASI BAILEYS WHATSAPP CLIENT (PER SESSION)
// ==============================================================================
let cachedWaWebVersion = [2, 3000, 1057666814];

async function startBaileysSocket(ctx) {
  await loadBaileys();
  if (!ctx || ctx.isDestroyed || ctx.isStartingSocket) return;
  ctx.isStartingSocket = true;
  if (ctx.reconnectTimer) {
    clearTimeout(ctx.reconnectTimer);
    ctx.reconnectTimer = null;
  }

  let saveCreds;
  let sock;

  try {
    if (!fs.existsSync(ctx.authDir)) {
      fs.mkdirSync(ctx.authDir, { recursive: true });
    }

    if (!fs.existsSync(path.join(ctx.authDir, 'creds.json'))) {
      await pullSessionFromDCMS(ctx);
    }

    const authState = await useMultiFileAuthState(ctx.authDir);
    const state = authState.state;
    saveCreds = authState.saveCreds;
    let version = cachedWaWebVersion;
    let isLatest = true;
    try {
      const waWeb = await fetchLatestWaWebVersion({});
      if (waWeb && waWeb.isLatest && Array.isArray(waWeb.version) && waWeb.version.length === 3 && waWeb.version[2] >= 1050000000) {
        version = waWeb.version;
        cachedWaWebVersion = waWeb.version;
        isLatest = true;
      }
    } catch (e) {
      logger.warn(`[${ctx.key}] Gagal fetchLatestWaWebVersion, menggunakan cachedWaWebVersion: ${cachedWaWebVersion.join('.')}`);
    }
    logger.info(`[${ctx.key}] Memulai Baileys v${version.join('.')} (Latest: ${isLatest})...`);
    addRuntimeLog('AUTH', 'INFO', `[${ctx.key}] Memulai socket Baileys WA Web v${version.join('.')}`);

    ctx.connectionState = 'CONNECTING';

    const msgRetryCounterCache = {
      _map: new Map(),
      get(key) { return this._map.get(key); },
      set(key, val) { this._map.set(key, val); return this; },
      del(key) { this._map.delete(key); },
      delete(key) { this._map.delete(key); }
    };

    sock = makeWASocket({
      version,
      auth: state,
      logger: pino({ level: 'silent' }),
      printQRInTerminal: ctx.key === SESSION_KEY,
      browser: Browsers.ubuntu('Chrome'),
      generateHighQualityLinkPreview: false,
      syncFullHistory: false,
      msgRetryCounterCache,
      retryRequestDelayMs: 250,
      getMessage: async (key) => {
        if (key && key.id) {
          if (rawMessageStore.has(key.id)) {
            return rawMessageStore.get(key.id);
          }
          if (messageCache.has(key.id)) {
            const cached = messageCache.get(key.id);
            return proto.Message.fromObject({
              conversation: cached.text || ''
            });
          }
        }
        return undefined;
      }
    });
    ctx.sock = sock;
  } finally {
    ctx.isStartingSocket = false;
  }

  if (!sock) return;

  // Simpan kredensial setiap kali diperbarui & cadangkan ke database DCMS
  sock.ev.on('creds.update', async () => {
    await saveCreds();
    schedulePushSessionToDCMS(ctx);
  });

  // Monitor Pembaruan Koneksi (QR, Status, Reconnect)
  sock.ev.on('connection.update', async (update) => {
    if (ctx.isDestroyed) return;
    const { connection, lastDisconnect, qr } = update;

    if (qr) {
      ctx.currentQR = await qrcode.toDataURL(qr, { margin: 2, scale: 7 });
      ctx.connectionState = 'WAITING_QR';
      logger.info(`[${ctx.key}] Kode QR baru dihasilkan, siap di-scan.`);
      addRuntimeLog('AUTH', 'INFO', `[${ctx.key}] Kode QR baru dihasilkan, siap di-scan.`);
    }

    if (connection === 'close') {
      ctx.currentQR = null;
      ctx.connectedUser = null;
      const statusCode = lastDisconnect?.error?.output?.statusCode;
      const isLoggedOut = statusCode === DisconnectReason.loggedOut;
      const isBannedOrForbidden = statusCode === 401 || statusCode === 403;
      const shouldResetAuth = isLoggedOut || isBannedOrForbidden;
      ctx.connectionState = 'DISCONNECTED';

      logger.warn(`[${ctx.key}] Koneksi terputus (Status: ${statusCode}). Reset Auth: ${shouldResetAuth}`);
      addRuntimeLog('AUTH', 'WARN', `[${ctx.key}] Koneksi terputus (Status: ${statusCode || 'Unknown'})`, `Reset Auth: ${shouldResetAuth ? 'YES' : 'NO'}`);

      if (shouldResetAuth) {
        logger.error(`[${ctx.key}] Logout / Disuspend (Status: ${statusCode}). Mereset sesi...`);
        await resetBaileysSession(ctx, `Akun terputus permanen (Status: ${statusCode})`);
      } else if (!ctx.isDestroyed) {
        const delayMs = statusCode === DisconnectReason.restartRequired || statusCode === 515
          ? 1500
          : (statusCode === 440 ? 15000 : (statusCode === 405 ? 10000 : 5000));
        logger.info(`[${ctx.key}] Reconnect dalam ${delayMs / 1000} detik...`);
        if (!ctx.reconnectTimer) {
          ctx.reconnectTimer = setTimeout(() => {
            ctx.reconnectTimer = null;
            startBaileysSocket(ctx).catch(err => logger.error(`[${ctx.key}] Gagal restart socket:`, err));
          }, delayMs);
        }
      }
    } else if (connection === 'open') {
      ctx.connectionState = 'CONNECTED';
      ctx.currentQR = null;
      ctx.currentPairingCode = null;
      ctx.connectedUser = sock.user;
      logger.info(`✅ [${ctx.key}] Baileys Terhubung! Akun: ${sock.user.id.split(':')[0]} (${sock.user.name || 'Bot'})`);
      addRuntimeLog('AUTH', 'SUCCESS', `[${ctx.key}] Terhubung: ${sock.user.id.split(':')[0]} (${sock.user.name || 'Bot'})`);
      addReactionLog({
        type: 'SYSTEM',
        group: ctx.key.toUpperCase(),
        sales: sock.user.id.split(':')[0],
        emoji: '🟢',
        status: 'ONLINE',
        response: `Sesi ${ctx.key} berhasil terhubung.`
      });
      schedulePushSessionToDCMS(ctx);
    }
  });

  // Simpan pemetaan kontak & participant saat sinkronisasi untuk resolusi LID yang presisi
  sock.ev.on('contacts.upsert', (contacts) => {
    if (!Array.isArray(contacts)) return;
    for (const c of contacts) {
      rememberJidIdentity(c.id || c.jid, c.lid || c.phoneNumber, c.notify || c.name || c.verifiedName || '');
    }
  });

  sock.ev.on('contacts.update', (contacts) => {
    if (!Array.isArray(contacts)) return;
    for (const c of contacts) {
      rememberJidIdentity(c.id || c.jid, c.lid || c.phoneNumber, c.notify || c.name || c.verifiedName || '');
    }
  });

  // Chat personal DM diteruskan ke Inbox & CRM dari semua sesi (termasuk QR per admin),
  // sedangkan event Grup (Format Keep & reaksi jempol) hanya diproses sesi utama agar tidak duplikat.
  const canProcessKeepGroup = ENABLE_KEEP_LISTENER && ctx.key === SESSION_KEY;

  const unwrapMessageContent = (rawMessage) => {
    let inner = rawMessage;
    for (let depth = 0; depth < 4 && inner && typeof inner === 'object'; depth++) {
      if (inner.ephemeralMessage?.message) {
        inner = inner.ephemeralMessage.message;
      } else if (inner.viewOnceMessage?.message) {
        inner = inner.viewOnceMessage.message;
      } else if (inner.viewOnceMessageV2?.message) {
        inner = inner.viewOnceMessageV2.message;
      } else if (inner.viewOnceMessageV2Extension?.message) {
        inner = inner.viewOnceMessageV2Extension.message;
      } else if (inner.documentWithCaptionMessage?.message) {
        inner = inner.documentWithCaptionMessage.message;
      } else {
        break;
      }
    }
    return inner;
  };

  const extractQuotedReplyMetadata = (contextInfo, myJid, contactLabel, fallbackFromMe) => {
    if (!contextInfo || typeof contextInfo !== 'object') return null;
    const stanzaId = String(contextInfo.stanzaId || '').trim();
    const quotedRaw = contextInfo.quotedMessage ? unwrapMessageContent(contextInfo.quotedMessage) : null;
    if (!stanzaId && !quotedRaw) return null;

    let quotedBody = '';
    if (quotedRaw) {
      quotedBody = (
        quotedRaw.conversation ||
        quotedRaw.extendedTextMessage?.text ||
        quotedRaw.imageMessage?.caption ||
        quotedRaw.videoMessage?.caption ||
        quotedRaw.documentMessage?.caption ||
        quotedRaw.buttonsMessage?.contentText ||
        quotedRaw.templateMessage?.hydratedTemplate?.hydratedContentText ||
        quotedRaw.listMessage?.description ||
        ''
      ).trim();

      if (!quotedBody) {
        if (quotedRaw.imageMessage) quotedBody = '[Foto/Gambar]';
        else if (quotedRaw.stickerMessage) quotedBody = '[Sticker]';
        else if (quotedRaw.documentMessage) {
          const fname = quotedRaw.documentMessage.fileName || quotedRaw.documentMessage.title || '';
          quotedBody = fname ? `[Dokumen: ${fname}]` : '[Dokumen]';
        } else if (quotedRaw.videoMessage) quotedBody = '[Video]';
        else if (quotedRaw.audioMessage) quotedBody = quotedRaw.audioMessage.ptt ? '[Voice Note]' : '[Audio]';
        else if (quotedRaw.locationMessage || quotedRaw.liveLocationMessage) quotedBody = '[Lokasi]';
        else if (quotedRaw.contactMessage || quotedRaw.contactsArrayMessage) quotedBody = '[Kontak]';
      }
    }

    if (!quotedBody && !stanzaId) return null;

    const myDigits = String(myJid || '').replace(/:.*@.*/, '').replace(/@.*/, '').replace(/\D/g, '');
    const participantDigits = String(contextInfo.participant || '').replace(/:.*@.*/, '').replace(/@.*/, '').replace(/\D/g, '');
    let quotedSenderName = fallbackFromMe ? (contactLabel || 'PIC') : 'Admin';
    if (participantDigits) {
      quotedSenderName = (myDigits && participantDigits === myDigits) ? 'Admin' : (contactLabel || 'PIC');
    }

    return {
      id: stanzaId,
      text: quotedBody || '[Pesan yang dibalas]',
      body: quotedBody || '[Pesan yang dibalas]',
      senderName: quotedSenderName
    };
  };

  // Ekstraksi konten DM personal yang valid — abaikan paket protokol/sinkronisasi enkripsi WhatsApp (senderKeyDistributionMessage, protocolMessage, dll)
  const extractPersonalDmContent = (msg) => {
    if (!msg || !msg.message || msg.messageStubType) return null;

    const inner = unwrapMessageContent(msg.message);

    if (
      inner.protocolMessage ||
      inner.senderKeyDistributionMessage ||
      inner.fastRatchetKeySenderKeyDistributionMessage ||
      inner.reactionMessage ||
      inner.encReactionMessage ||
      inner.keepInChatMessage ||
      inner.pinInChatMessage ||
      inner.pollUpdateMessage ||
      inner.messageHistoryBundle
    ) {
      return null;
    }

    const text = (
      inner.conversation ||
      inner.extendedTextMessage?.text ||
      inner.imageMessage?.caption ||
      inner.videoMessage?.caption ||
      inner.documentMessage?.caption ||
      inner.buttonsResponseMessage?.selectedDisplayText ||
      inner.listResponseMessage?.title ||
      inner.templateButtonReplyMessage?.selectedDisplayText ||
      ''
    ).trim();

    let mediaType = null;
    let fallbackTag = '';
    if (inner.imageMessage) {
      mediaType = 'image';
      fallbackTag = '[Foto/Gambar]';
    } else if (inner.documentMessage) {
      mediaType = 'document';
      fallbackTag = '[Dokumen]';
    } else if (inner.videoMessage) {
      mediaType = 'video';
      fallbackTag = '[Video]';
    } else if (inner.audioMessage) {
      mediaType = 'audio';
      fallbackTag = inner.audioMessage.ptt ? '[Voice Note]' : '[Audio]';
    } else if (inner.stickerMessage) {
      mediaType = 'sticker';
      fallbackTag = '[Sticker]';
    } else if (inner.locationMessage || inner.liveLocationMessage) {
      mediaType = 'location';
      fallbackTag = '[Lokasi]';
    } else if (inner.contactMessage || inner.contactsArrayMessage) {
      mediaType = 'contact';
      fallbackTag = '[Kontak]';
    }

    if (!text && !mediaType) {
      return null;
    }

    const contextInfo = inner.extendedTextMessage?.contextInfo ||
      inner.imageMessage?.contextInfo ||
      inner.videoMessage?.contextInfo ||
      inner.documentMessage?.contextInfo ||
      inner.stickerMessage?.contextInfo ||
      inner.audioMessage?.contextInfo ||
      inner.buttonsResponseMessage?.contextInfo ||
      inner.listResponseMessage?.contextInfo ||
      inner.templateButtonReplyMessage?.contextInfo ||
      inner.locationMessage?.contextInfo ||
      inner.contactMessage?.contextInfo ||
      msg.message?.messageContextInfo;

    return {
      text: text || fallbackTag,
      mediaType,
      contextInfo,
      mimetype: inner.imageMessage?.mimetype || inner.documentMessage?.mimetype || inner.videoMessage?.mimetype || inner.stickerMessage?.mimetype || '',
      filename: inner.documentMessage?.fileName || inner.documentMessage?.title || '',
    };
  };

  sock.ev.on('messages.upsert', async ({ messages, type }) => {
    if (!Array.isArray(messages)) return;

    for (const msg of messages) {
      if (!msg.key || !msg.message) continue;
      if (msg.key.id) {
        saveRawMessage(msg.key.id, msg.message);
      }
      const remoteJid = msg.key.remoteJid || '';

      // Abaikan status broadcast WhatsApp
      if (remoteJid === 'status@broadcast') continue;

      // ========================================================================
      // CABANG A: JALUR INBOX PERSONAL (DM TIM FOLLOW UP / STAF CABANG / CUSTOMER)
      // SINKRONISASI LENGKAP: INBOUND (MASUK) & OUTBOUND (BALASAN HP / WA WEB / DCMS)
      // ========================================================================
      if (!remoteJid.endsWith('@g.us')) {
        const isFromMe = Boolean(msg.key.fromMe);

        // Lewati history sync lama saat reconnect (append > 6 jam lalu) agar tidak dianggap balasan baru
        const msgTsSec = Number(msg.messageTimestamp || 0);
        if (type === 'append' && msgTsSec > 0 && (Math.floor(Date.now() / 1000) - msgTsSec) > 21600) {
          continue;
        }

        const dmContent = extractPersonalDmContent(msg);
        if (!dmContent) {
          continue;
        }

        const text = dmContent.text;
        const mediaType = dmContent.mediaType;

        // Berlangganan presence update agar menerima event 'sedang mengetik' dari kontak ini
        try {
          if (sock?.presenceSubscribe) {
            sock.presenceSubscribe(remoteJid).catch(() => {});
          }
        } catch (e) {}

        let contactPhone = remoteJid.replace(/@.+/, '').replace(/\D/g, '');
        let resolvedPhone = null;

        // Jika remoteJid adalah WhatsApp LID (Linked Identifier, format @lid), coba resolve ke nomor HP asli
        if (remoteJid.endsWith('@lid') || (contactPhone.length > 13 && !contactPhone.startsWith('628'))) {
          resolvedPhone = await resolveParticipantPhone(remoteJid, '', isFromMe ? '' : msg.pushName);
          if (resolvedPhone) {
            contactPhone = resolvedPhone;
            logger.info(`[LID Resolved] Berhasil memetakan LID ${remoteJid} ke nomor asli: ${resolvedPhone}`);
          }
        }

        const senderName = isFromMe ? 'Admin' : (msg.pushName || ('Staf ' + contactPhone));
        const messageId = msg.key.id;
        const myJid = sock.user?.id ? sock.user.id.replace(/:.*@/, '@') : '6285111426699@s.whatsapp.net';
        const contactJid = resolvedPhone ? (resolvedPhone + '@s.whatsapp.net') : remoteJid;

        // Ekstraksi Quoted Reply (mendukung teks, media tanpa caption, stiker, ephemeral, & stanzaId)
        const replyTo = extractQuotedReplyMetadata(
          dmContent.contextInfo,
          myJid,
          msg.pushName || ('Staf ' + contactPhone),
          isFromMe
        );

        logger.info(`[Inbox DM ${isFromMe ? 'Keluar (HP/Web/DCMS)' : 'Masuk'}] ${isFromMe ? 'Ke' : 'Dari'} ${senderName} (${contactPhone}): ${(text || '[' + (mediaType || 'Pesan') + ']').substring(0, 50)}`);

        let downloadedMedia = null;
        if (downloadMediaMessage && ['image', 'document', 'sticker'].includes(mediaType)) {
          try {
            const mediaBuf = await downloadMediaMessage(
              msg,
              'buffer',
              {},
              { logger, reuploadRequest: sock.updateMediaMessage }
            );
            if (Buffer.isBuffer(mediaBuf) && mediaBuf.length > 0 && mediaBuf.length <= MAX_INBOX_MEDIA_BYTES) {
              const fallbackMime = mediaType === 'document' ? 'application/octet-stream' : (mediaType === 'video' ? 'video/mp4' : 'image/jpeg');
              const resolvedMime = dmContent.mimetype || fallbackMime;
              const extFromMime = (resolvedMime.split('/')[1] || '').split(';')[0].replace(/[^a-z0-9]/gi, '') || (mediaType === 'document' ? 'bin' : 'jpg');
              const fallbackName = `${messageId || ('wa_' + Date.now())}.${extFromMime}`;
              downloadedMedia = {
                base64: mediaBuf.toString('base64'),
                mimetype: resolvedMime,
                filename: dmContent.filename || fallbackName,
                fileSize: mediaBuf.length,
              };
            }
          } catch (mediaErr) {
            logger.warn(`[Inbox Media] Gagal unduh media ${messageId}: ${mediaErr.message}`);
          }
        }

        // Forward aktivitas chat (inbound maupun outbound dari HP/Web) ke Webhook Inbox DCMS
        const inboxPayload = {
          event: 'message',
          payload: {
            id: messageId,
            from: isFromMe ? myJid : contactJid,
            to: isFromMe ? contactJid : myJid,
            fromMe: isFromMe,
            body: text || (mediaType ? `[${mediaType}]` : ''),
            pushname: senderName,
            timestamp: msg.messageTimestamp,
            hasMedia: Boolean(mediaType),
            mediaType: mediaType,
            media: downloadedMedia,
            replyTo: replyTo,
            session: ctx.key,
            source: 'BAILEYS_GATEWAY'
          }
        };

        sendToDCMSInbox(inboxPayload).catch(err => {
          logger.error('[DCMS Inbox Gagal]', err.message);
        });

        addReactionLog({
          type: isFromMe ? 'INBOX_OUT' : 'INBOX_IN',
          group: 'DM_PERSONAL',
          sales: isFromMe ? `Admin -> ${contactPhone}` : (contactPhone + (senderName ? ` (${senderName})` : '')),
          emoji: isFromMe ? '📤' : '💬',
          message_id: messageId,
          customer: contactPhone,
          status: 'DITERUSKAN',
          response: (text || `[${mediaType}]`).substring(0, 50)
        });

        continue;
      }

      // Rekam pasangan LID <-> Phone & pushName setiap peserta yang mengirim aktivitas di grup
      if (remoteJid.endsWith('@g.us')) {
        rememberJidIdentity(
          msg.key?.participant || msg.participant,
          msg.key?.participantAlt || msg.key?.participantPn,
          msg.pushName || ''
        );
      }

      // ========================================================================
      // CABANG B: JALUR GRUP (REAKSI EMOJI AUTO-CLAIM & FORMAT KEEP CACHING)
      // ========================================================================
      if (!canProcessKeepGroup) {
        continue;
      }

      // 1A. Deteksi reaksi emoji via messages.upsert (lengkap dengan pushName WhatsApp)
      const reactionMsg = msg.message?.reactionMessage || msg.message?.ephemeralMessage?.message?.reactionMessage;
      if (reactionMsg && reactionMsg.key) {
        const targetMessageId = reactionMsg.key.id;
        // Orang yang me-react adalah participant pengirim pesan reaksi ini (Tim Follow Up)
        const reactorJid = msg.key?.participantAlt ||
                           msg.key?.participantPn ||
                           msg.key?.participant ||
                           msg.participant ||
                           (msg.key?.fromMe ? (sock.user?.id || '') : '') || '';
        const emoji = (reactionMsg.text || '').trim();
        const pushName = msg.pushName || '';
        const reactionTsMs = toReactionTimestampMs(reactionMsg.senderTimestampMs ?? msg.messageTimestamp);
        logger.info(`[Event messages.upsert reaction] Target: ${targetMessageId}, By: ${reactorJid}, Emoji: "${emoji}", PushName: "${pushName}"`);
        await handleReactionEvent(targetMessageId, remoteJid, reactorJid, emoji, pushName, reactionTsMs);
        continue;
      }

      // 1A-2. Deteksi pencabutan/hapus pesan Format Keep di grup (Delete for Everyone / protocolMessage REVOKE)
      const protoMsg = msg.message?.protocolMessage || msg.message?.ephemeralMessage?.message?.protocolMessage;
      const isProtoRevoke = protoMsg && (protoMsg.type === 0 || String(protoMsg.type || '').toUpperCase() === 'REVOKE') && protoMsg.key?.id;
      if (isProtoRevoke) {
        const targetMessageId = protoMsg.key.id;
        const targetGroupJid = protoMsg.key.remoteJid || remoteJid;
        const actorJid = msg.key?.participantAlt ||
                         msg.key?.participantPn ||
                         msg.key?.participant ||
                         msg.participant ||
                         protoMsg.key?.participantAlt ||
                         protoMsg.key?.participant ||
                         (msg.key?.fromMe ? (sock.user?.id || '') : '') || '';
        await handleGroupMessageRevokeEvent(targetMessageId, targetGroupJid, actorJid, msg.pushName || '');
        continue;
      }

      // 1B. Ambil isi teks pesan format keep
      const text = getMessageText(msg.message);

      if (!text) continue;

      // Cek apakah format keep yang dikirimkan oleh Tim Admin Sosmed
      const isFormatKeep = /format\s*(?:keep|kredit|po|preorder)|barang\s*(?:keep|po|kredit)|remar?ks/i.test(text);
      if (isFormatKeep) {
        const custPhone = extractCustomerPhone(text);
        // Sender di sini adalah Admin Sosmed yang mengirimkan format keep ke grup
        const adminSosmedSender = normalizePhoneDigits(
          msg.key?.participantAlt || msg.key?.participantPn || msg.key?.participant || msg.participant || ''
        );

        const msgTsMs = toReactionTimestampMs(msg.messageTimestamp);
        const msgTsSec = Math.floor(msgTsMs / 1000);

        messageCache.set(msg.key.id, {
          id: msg.key.id,
          remoteJid,
          text,
          customerPhone: custPhone,
          adminSosmed: adminSosmedSender,
          timestamp: msgTsMs
        });

        // Batasi ukuran cache & simpan ke disk agar tetap aman saat bot restart
        if (messageCache.size > MAX_CACHE) {
          const firstKey = messageCache.keys().next().value;
          messageCache.delete(firstKey);
        }
        schedulePersistMessageCache();

        logger.info(`[Keep Masuk dari Admin Sosmed] ID: ${msg.key.id} di grup ${remoteJid} (Customer: ${custPhone || '-'}, Admin: ${adminSosmedSender}, WA TS: ${msgTsSec})`);

        // Forward juga format keep ke DCMS agar tersimpan di database MySQL dengan jam asli WhatsApp
        const keepPayload = {
          source: 'BAILEYS_BOT',
          message: text,
          sender: remoteJid,
          member: adminSosmedSender,
          isGroup: true,
          inboxid: msg.key.id,
          id: msg.key.id,
          name: msg.pushName || 'Admin Sosmed',
          timestamp: msgTsSec
        };
        sendToDCMS(keepPayload).then(() => {
          if (Array.isArray(msg.reactions) && msg.reactions.length > 0) {
            for (const rx of msg.reactions) {
              const rxKey = rx?.key || {};
              const rJid = rxKey.participantAlt || rxKey.participantPn || rxKey.participant || (rxKey.fromMe ? (sock.user?.id || '') : '') || '';
              const rEmoji = (rx?.text || '').trim();
              if (rJid && rEmoji !== '') {
                const rTsMs = toReactionTimestampMs(rx?.senderTimestampMs ?? msg.messageTimestamp);
                const rName = jidPushNameMap.get(String(rJid).replace(/@.+$/, '').split(':')[0]) || '';
                handleReactionEvent(msg.key.id, remoteJid, rJid, rEmoji, rName, rTsMs).catch(() => {});
              }
            }
          }
        }).catch(err => {
          logger.warn(`[Auto-Sync Keep ke DCMS] Gagal: ${err.message}`);
        });
      }
    }
  });

  // ----------------------------------------------------------------------------
  // LISTENER 2: REAKSI EMOJI WHATSAPP DARI TIM FOLLOW UP
  // ----------------------------------------------------------------------------
  // ----------------------------------------------------------------------------
  // LISTENER 3: PRESENCE UPDATE (STATUS SEDANG MENGETIK / COMPOSING / RECORDING)
  // ----------------------------------------------------------------------------
  sock.ev.on('presence.update', async ({ id, presences }) => {
    try {
      if (!id || !presences) return;
      if (id.includes('@g.us')) return; // Abaikan grup WhatsApp

      const pKeys = Object.keys(presences);
      for (const pKey of pKeys) {
        const pres = presences[pKey];
        const status = pres?.lastKnownPresence; // 'composing' | 'recording' | 'paused' | 'available' | 'unavailable'

        let targetPhone = id.replace(/@.*$/, '').replace(/\D/g, '');
        if (targetPhone.startsWith('0')) {
          targetPhone = '62' + targetPhone.substring(1);
        }

        if (id.endsWith('@lid') || (targetPhone.length > 13 && !targetPhone.startsWith('628'))) {
          const resolved = await resolveParticipantPhone(id, '', '');
          if (resolved) targetPhone = resolved;
        }

        logger.info(`[Presence Update] Kontak ${targetPhone} (${id}): ${status}`);

        sendToDCMSInbox({
          event: 'presence.update',
          payload: {
            id: targetPhone,
            phone: targetPhone,
            presence: status || 'paused',
            timestamp: Date.now()
          }
        }).catch(() => {});
      }
    } catch (err) {
      logger.warn(`[Presence Error] ${err.message}`);
    }
  });

  // Handler Event Delivery & Read Receipts (Centang 1, Centang 2 Abu, Centang 2 Biru)
  sock.ev.on('messages.update', async (updates) => {
    try {
      if (!Array.isArray(updates)) return;
      for (const item of updates) {
        if (!item.key || !item.update) continue;
        const msgId = item.key.id;
        const remoteJid = item.key.remoteJid;
        const fromMe = Boolean(item.key.fromMe);
        const statusNum = item.update.status;

        // Status mapping Baileys:
        // 2: SERVER_ACK -> 'sent' (centang 1 abu-abu)
        // 3: DELIVERY_ACK -> 'delivered' (centang 2 abu-abu)
        // 4: READ -> 'read' (centang 2 biru)
        // 5: PLAYED -> 'read' (centang 2 biru)
        let statusStr = null;
        if (statusNum === 2) statusStr = 'sent';
        else if (statusNum === 3) statusStr = 'delivered';
        else if (statusNum === 4 || statusNum === 5) statusStr = 'read';

        if (statusStr && fromMe && remoteJid && !remoteJid.endsWith('@g.us')) {
          let cleanPhone = remoteJid.replace(/@.*$/, '').replace(/\D/g, '');
          if (remoteJid.endsWith('@lid') || (cleanPhone.length > 13 && !cleanPhone.startsWith('628'))) {
            const resolved = await resolveParticipantPhone(remoteJid, '', '');
            if (resolved) cleanPhone = resolved;
          }
          sendToDCMSInbox({
            event: 'message.status_update',
            action: 'MESSAGE_STATUS_UPDATE',
            payload: {
              id: msgId,
              messageId: msgId,
              phone: cleanPhone,
              status: statusStr,
              remoteJid: remoteJid
            }
          }).catch(() => {});
        }

        // Deteksi pencabutan pesan grup via messages.update (messageStubType === 1 / REVOKE)
        if (ENABLE_KEEP_LISTENER && ctx.key === SESSION_KEY && remoteJid && remoteJid.endsWith('@g.us')) {
          const stubType = item.update?.messageStubType;
          const protoUpdate = item.update?.message?.protocolMessage;
          const isRevokedUpdate =
            stubType === 1 ||
            String(stubType || '').toUpperCase() === 'REVOKE' ||
            (protoUpdate && (protoUpdate.type === 0 || String(protoUpdate.type || '').toUpperCase() === 'REVOKE'));
          if (isRevokedUpdate) {
            const targetId = protoUpdate?.key?.id || msgId;
            const actorJid = item.key?.participantPn || item.key?.participant || protoUpdate?.key?.participant || '';
            if (targetId) {
              handleGroupMessageRevokeEvent(targetId, remoteJid, actorJid, '').catch(() => {});
            }
          }
        }
      }
    } catch (e) {
      logger.warn(`[Messages.update Error] ${e.message}`);
    }
  });

  // Handler Event Delivery & Read Receipts Spesifik (message-receipt.update)
  sock.ev.on('message-receipt.update', async (receipts) => {
    try {
      if (!Array.isArray(receipts)) return;
      for (const item of receipts) {
        if (!item.key || !item.key.id) continue;
        const msgId = item.key.id;
        const remoteJid = item.key.remoteJid;
        if (!remoteJid || remoteJid.endsWith('@g.us')) continue; // Khusus Inbox DM Personal

        let cleanPhone = remoteJid.replace(/@.*$/, '').replace(/\D/g, '');
        if (remoteJid.endsWith('@lid') || (cleanPhone.length > 13 && !cleanPhone.startsWith('628'))) {
          const resolved = await resolveParticipantPhone(remoteJid, '', '');
          if (resolved) cleanPhone = resolved;
        }
        let statusStr = 'delivered';
        const r = item.receipt;
        if (r) {
          if (r.readTimestamp || r.playedTimestamp) {
            statusStr = 'read';
          } else if (r.receiptTimestamp || r.deliveryTimestamp) {
            statusStr = 'delivered';
          }
        }

        sendToDCMSInbox({
          event: 'message.status_update',
          action: 'MESSAGE_STATUS_UPDATE',
          payload: {
            id: msgId,
            messageId: msgId,
            phone: cleanPhone,
            status: statusStr,
            remoteJid: remoteJid
          }
        }).catch(() => {});
      }
    } catch (err) {
      logger.warn(`[Message-receipt.update Error] ${err.message}`);
    }
  });

  sock.ev.on('messages.reaction', async (reactions) => {
    if (!canProcessKeepGroup) return;
    if (!Array.isArray(reactions)) return;

    for (const r of reactions) {
      try {
        logger.info(`[Event messages.reaction Raw] ${JSON.stringify(r)}`);
        const remoteJid = r.key?.remoteJid || '';
        const targetMessageId = r.key?.id;

        // PENTING (Baileys v6/v7): r.key adalah pengirim PESAN ASLI (Admin Sosmed / Bot),
        // sedangkan pelaku reaksi emoji berada di r.reaction.key!
        const rxKey = r.reaction?.key || {};
        const reactorJid = rxKey.participantAlt ||
                           rxKey.participantPn ||
                           rxKey.participant ||
                           r.participantAlt ||
                           r.participantPn ||
                           r.participant ||
                           (rxKey.fromMe ? (sock.user?.id || '') : '') || '';
        const emoji = (r.reaction?.text || '').trim();
        const reactionTsMs = toReactionTimestampMs(r.reaction?.senderTimestampMs);

        if (!reactorJid) {
          logger.warn(`[Event messages.reaction Ignored] Tidak ada JID pelaku di r.reaction.key untuk pesan ${targetMessageId}`);
          continue;
        }

        const cachedName = jidPushNameMap.get(String(reactorJid).replace(/@.+$/, '').split(':')[0]) || '';
        await handleReactionEvent(targetMessageId, remoteJid, reactorJid, emoji, cachedName, reactionTsMs);
      } catch (err) {
        logger.error('[Error Reaksi]', err.message);
      }
    }
  });

  sock.ev.on('messaging-history.set', async ({ messages: histMessages }) => {
    if (!canProcessKeepGroup || !Array.isArray(histMessages) || histMessages.length === 0) return;
    for (const msg of histMessages) {
      try {
        const remoteJid = msg?.key?.remoteJid || '';
        if (!remoteJid.endsWith('@g.us')) continue;
        if (TARGET_GROUPS.length > 0 && !TARGET_GROUPS.includes(remoteJid)) continue;
        const text = getMessageText(msg.message);
        if (!text || !/format\s*(?:keep|kredit|po|preorder)|barang\s*(?:keep|po|kredit)|remar?ks/i.test(text)) continue;

        const custPhone = extractCustomerPhone(text);
        const msgTsMs = toReactionTimestampMs(msg.messageTimestamp);
        if (msg.key?.id) {
          messageCache.set(msg.key.id, {
            id: msg.key.id,
            remoteJid,
            text,
            customerPhone: custPhone,
            adminSosmed: normalizePhoneDigits(msg.key?.participantAlt || msg.key?.participantPn || msg.key?.participant || ''),
            timestamp: msgTsMs
          });
        }

        if (Array.isArray(msg.reactions) && msg.reactions.length > 0 && msg.key?.id) {
          for (const rx of msg.reactions) {
            const rxKey = rx?.key || {};
            const rJid = rxKey.participantAlt || rxKey.participantPn || rxKey.participant || (rxKey.fromMe ? (sock.user?.id || '') : '') || '';
            const rEmoji = (rx?.text || '').trim();
            if (rJid && rEmoji !== '') {
              const rTsMs = toReactionTimestampMs(rx?.senderTimestampMs ?? msg.messageTimestamp);
              const rName = jidPushNameMap.get(String(rJid).replace(/@.+$/, '').split(':')[0]) || '';
              await handleReactionEvent(msg.key.id, remoteJid, rJid, rEmoji, rName, rTsMs);
            }
          }
        }
      } catch (e) {}
    }
    schedulePersistMessageCache();
  });

  // Cache Group Metadata in-memory untuk pemetaan cepat LID ke nomor WhatsApp (628xxx)
  const groupMetadataCache = new Map();

  async function getGroupMetadataCached(groupId) {
    if (!sock) return null;
    const cached = groupMetadataCache.get(groupId);
    if (cached && (Date.now() - cached.time) < 10 * 60 * 1000) {
      return cached.data;
    }
    try {
      const data = await sock.groupMetadata(groupId);
      if (data) {
        groupMetadataCache.set(groupId, { time: Date.now(), data });
      }
      return data;
    } catch (e) {
      return cached?.data || null;
    }
  }

  /**
   * Mengonversi JID participant grup WhatsApp (baik @s.whatsapp.net maupun @lid)
   * menjadi nomor telepon WhatsApp asli (format 628xxx).
   */
  async function resolveParticipantPhone(reactorJid, remoteJid, pushName = '') {
    if (!reactorJid) return '';

    const rawStr = String(reactorJid);
    const baseKey = rawStr.replace(/@.+$/, '').split(':')[0];

    // 1. Jika sudah mengandung @s.whatsapp.net (nomor HP standar WhatsApp)
    if (rawStr.includes('@s.whatsapp.net')) {
      const num = normalizePhoneDigits(rawStr);
      if (isRealPhoneDigits(num)) {
        rememberJidIdentity(rawStr, null, pushName);
        return num;
      }
    }

    // 1B. Cek cache in-memory lidPhoneMap terlebih dahulu
    const mappedCached = lidPhoneMap.get(rawStr) || lidPhoneMap.get(baseKey);
    if (mappedCached && isRealPhoneDigits(mappedCached)) {
      return mappedCached;
    }

    // 2. Jika merupakan @lid, gunakan internal signalRepository.lidMapping bawaan Baileys
    if (rawStr.endsWith('@lid') && sock?.signalRepository?.lidMapping?.getPNForLID) {
      try {
        const pn = await sock.signalRepository.lidMapping.getPNForLID(rawStr);
        if (pn && pn.includes('@s.whatsapp.net')) {
          const cleanPn = normalizePhoneDigits(pn);
          if (isRealPhoneDigits(cleanPn)) {
            logger.info(`[LID Resolved via signalRepo] ${rawStr} -> ${cleanPn}`);
            rememberJidIdentity(rawStr, pn, pushName);
            return cleanPn;
          }
        }
      } catch (e) {}
    }

    // 3. Cari dari groupMetadata participants (Baileys v7 menyimpan p.id, p.phoneNumber, p.pn, p.lid, p.jid)
    if (remoteJid && remoteJid.endsWith('@g.us')) {
      try {
        const meta = await getGroupMetadataCached(remoteJid);
        if (meta && Array.isArray(meta.participants)) {
          const matched = meta.participants.find(p =>
            p.lid === rawStr ||
            p.id === rawStr ||
            (p.lid && p.lid.replace(/@.+$/, '') === baseKey) ||
            (p.id && p.id.replace(/@.+$/, '') === baseKey)
          );
          if (matched) {
            const candidate = matched.phoneNumber || matched.pn || (matched.id && matched.id.includes('@s.whatsapp.net') ? matched.id : '') || matched.jid || '';
            if (candidate) {
              const cleanPn = normalizePhoneDigits(candidate);
              if (isRealPhoneDigits(cleanPn)) {
                logger.info(`[LID Resolved via groupMetadata] ${rawStr} -> ${cleanPn}`);
                rememberJidIdentity(rawStr, cleanPn + '@s.whatsapp.net', pushName);
                return cleanPn;
              }
            }
          }
        }
      } catch (e) {}
    }

    return normalizePhoneDigits(rawStr);
  }

  function toReactionTimestampMs(rawTs) {
    if (!rawTs) return Date.now();
    if (typeof rawTs === 'number' && Number.isFinite(rawTs)) {
      return rawTs > 1e12 ? rawTs : (rawTs > 1e9 ? rawTs * 1000 : Date.now());
    }
    if (typeof rawTs === 'string' && /^\d+$/.test(rawTs)) {
      const n = Number(rawTs);
      return n > 1e12 ? n : (n > 1e9 ? n * 1000 : Date.now());
    }
    if (typeof rawTs === 'object' && typeof rawTs.low === 'number' && typeof rawTs.high === 'number') {
      const val = (rawTs.high >>> 0) * 4294967296 + (rawTs.low >>> 0);
      return val > 1e12 ? val : (val > 1e9 ? val * 1000 : Date.now());
    }
    return Date.now();
  }

  // Helper pemrosesan reaksi emoji Tim Follow Up
  async function handleReactionEvent(targetMessageId, remoteJid, reactorJid, emoji, pushName = '', reactionTsMs = Date.now()) {
    if (!targetMessageId || !remoteJid) return;
    if (!remoteJid.endsWith('@g.us')) return;
    if (TARGET_GROUPS.length > 0 && !TARGET_GROUPS.includes(remoteJid)) return;

    // Nomor HP staf Tim Follow Up yang me-react format keep (resolusi LID -> 628xxx)
    const fuPhone = await resolveParticipantPhone(reactorJid, remoteJid, pushName);
    if (!fuPhone) return;

    const resolvedPushName = (pushName || '').trim() ||
      jidPushNameMap.get(fuPhone) ||
      jidPushNameMap.get(String(reactorJid).replace(/@.+$/, '').split(':')[0]) || '';

    // Deduplikasi cepat agar event ganda messages.upsert + messages.reaction dari Baileys tidak balapan
    const dedupKey = `${targetMessageId}|${fuPhone}|${emoji}`;
    const lastSeenAt = recentReactionEvents.get(dedupKey);
    if (lastSeenAt && (Date.now() - lastSeenAt) < 8000) {
      logger.info(`[Reaksi Dedup] Abaikan event duplikat ${dedupKey}`);
      return;
    }
    recentReactionEvents.set(dedupKey, Date.now());
    if (recentReactionEvents.size > 500) {
      const oldestKey = recentReactionEvents.keys().next().value;
      recentReactionEvents.delete(oldestKey);
    }

    const cachedKeep = messageCache.get(targetMessageId);
    const custPhone = cachedKeep ? cachedKeep.customerPhone : '';

    if (emoji !== '') {
      // =====================================================================
      // AKSI: TIM FOLLOW UP MENGKLAIM FORMAT KEEP (UPDATE_REACTION_FU)
      // =====================================================================
      logger.info(`[Reaksi Tim Follow Up] ${emoji} oleh ${fuPhone}${resolvedPushName ? ' (' + resolvedPushName + ')' : ''} pada pesan keep ${targetMessageId}`);

      const payload = {
        action: 'UPDATE_REACTION_FU',
        message_id: targetMessageId,
        customerPhone: custPhone,
        nomorFU: fuPhone,
        sales_name: resolvedPushName,
        emoji: emoji,
        reaction_timestamp_ms: reactionTsMs,
        group_id: remoteJid
      };

      const dcmsRes = await sendToDCMS(payload);
      const claimStatus = dcmsRes.claimed
        ? 'BERHASIL'
        : (dcmsRes.already_claimed
            ? (dcmsRes.queue_position ? `ANTRE #${dcmsRes.queue_position}` : 'DITOLAK_LATE')
            : 'GAGAL');

      addReactionLog({
        type: 'CLAIM',
        group: remoteJid.replace('@g.us', ''),
        sales: fuPhone + (resolvedPushName ? ` (${resolvedPushName})` : ''),
        emoji: emoji,
        message_id: targetMessageId,
        customer: custPhone,
        status: claimStatus,
        response: dcmsRes.message || JSON.stringify(dcmsRes)
      });
    } else {
      // =====================================================================
      // AKSI: TIM FOLLOW UP MEMBATALKAN REAKSI (CLEAR_REACTION_FU)
      // =====================================================================
      logger.info(`[Reaksi Tim Follow Up Batal] Reaksi dicabut oleh ${fuPhone} pada pesan keep ${targetMessageId}`);

      const payload = {
        action: 'CLEAR_REACTION_FU',
        message_id: targetMessageId,
        customerPhone: custPhone,
        nomorFU: fuPhone,
        sales_name: resolvedPushName,
        group_id: remoteJid
      };

      const dcmsRes = await sendToDCMS(payload);
      const unclaimStatus = dcmsRes.promoted
        ? 'DIALIHKAN'
        : (dcmsRes.removed_from_queue
            ? 'HAPUS ANTREAN'
            : (dcmsRes.unclaimed ? 'BERHASIL' : 'GAGAL'));

      addReactionLog({
        type: 'UNCLAIM',
        group: remoteJid.replace('@g.us', ''),
        sales: fuPhone + (resolvedPushName ? ` (${resolvedPushName})` : ''),
        emoji: dcmsRes.promoted ? '🔄 (Alih PIC)' : '❌ (Batal)',
        message_id: targetMessageId,
        customer: custPhone,
        status: unclaimStatus,
        response: dcmsRes.message || JSON.stringify(dcmsRes)
      });
    }
  }

  // Helper pemrosesan pesan Format Keep yang dihapus/ditarik dari grup WhatsApp
  async function handleGroupMessageRevokeEvent(targetMessageId, remoteJid, actorJid = '', pushName = '') {
    if (!targetMessageId || !remoteJid) return;
    if (!remoteJid.endsWith('@g.us')) return;
    if (TARGET_GROUPS.length > 0 && !TARGET_GROUPS.includes(remoteJid)) return;

    if (revokedMessageCache.has(targetMessageId)) return;
    revokedMessageCache.add(targetMessageId);
    if (revokedMessageCache.size > MAX_CACHE) {
      const firstRevoked = revokedMessageCache.values().next().value;
      revokedMessageCache.delete(firstRevoked);
    }

    const cachedKeep = messageCache.get(targetMessageId);
    const custPhone = cachedKeep ? cachedKeep.customerPhone : '';
    const resolvedActor = actorJid ? await resolveParticipantPhone(actorJid, remoteJid, pushName) : '';

    logger.info(`[Keep Ditarik dari Grup] ID: ${targetMessageId} di grup ${remoteJid} (Customer: ${custPhone || '-'}, Oleh: ${resolvedActor || actorJid || '-'})`);

    const payload = {
      action: 'MARK_KEEP_DELETED_IN_GROUP',
      message_id: targetMessageId,
      customerPhone: custPhone,
      group_id: remoteJid,
      deleted_by: resolvedActor || actorJid || '',
      deleted_by_name: pushName || ''
    };

    const dcmsRes = await sendToDCMS(payload);
    if (dcmsRes && (dcmsRes.marked_deleted_in_group || dcmsRes.already_marked)) {
      addReactionLog({
        type: 'KEEP_REVOKED',
        group: remoteJid.replace('@g.us', ''),
        sales: (resolvedActor || actorJid || 'Admin') + (pushName ? ` (${pushName})` : ''),
        emoji: '🗑️',
        message_id: targetMessageId,
        customer: custPhone || dcmsRes.customer || '-',
        status: 'DITANDAI HAPUS',
        response: dcmsRes.message || 'Format keep ditandai dihapus dari grup'
      });
    }
  }
}

// ==============================================================================
// 4. FORWARDER HTTP KE WEBHOOK DCMS
// ==============================================================================
// 4A. Forwarder Reaksi Format Keep (Tab 4) dengan retry 1x untuk error/timeout sementara
async function sendToDCMS(payload) {
  for (let attempt = 1; attempt <= 2; attempt++) {
    try {
      const res = await axios.post(DCMS_WEBHOOK_URL, payload, {
        headers: {
          'Content-Type': 'application/json',
          'X-API-KEY': DCMS_API_KEY
        },
        timeout: 18000
      });
      return res.data || { success: true };
    } catch (err) {
      const status = err.response?.status;
      const retryable = !status || status >= 500 || status === 429;
      if (attempt < 2 && retryable) {
        await new Promise((r) => setTimeout(r, 1200));
        continue;
      }
      const errorMsg = err.response?.data?.message || err.message;
      logger.error(`[DCMS Webhook Gagal] ${errorMsg}`);
      return { success: false, message: `Koneksi DCMS Gagal: ${errorMsg}` };
    }
  }
}

// 4B. Forwarder Chat Personal Masuk (Inbox Tab 9) melalui antrean terbatas (anti-flood cPanel saat reconnect)
const INBOX_MAX_CONCURRENCY = 2;
const inboxPostQueue = [];
let inboxActiveWorkers = 0;

function runNextInboxPost() {
  while (inboxActiveWorkers < INBOX_MAX_CONCURRENCY && inboxPostQueue.length > 0) {
    const job = inboxPostQueue.shift();
    inboxActiveWorkers++;
    axios.post(DCMS_INBOX_WEBHOOK_URL, job.payload, {
      headers: {
        'Content-Type': 'application/json',
        'X-API-KEY': DCMS_API_KEY
      },
      timeout: 20000
    })
      .then((res) => job.resolve(res.data || { success: true }))
      .catch((err) => {
        const errorMsg = err.response?.data?.message || err.message;
        logger.error(`[DCMS Inbox Webhook Gagal] ${errorMsg}`);
        job.resolve({ success: false, message: `Koneksi DCMS Inbox Gagal: ${errorMsg}` });
      })
      .finally(() => {
        inboxActiveWorkers--;
        runNextInboxPost();
      });
  }
}

function sendToDCMSInbox(payload) {
  return new Promise((resolve) => {
    inboxPostQueue.push({ payload, resolve });
    runNextInboxPost();
  });
}

// ==============================================================================
// 5. SERVER EXPRESS WEB DASHBOARD & API GATEWAY (RENDER.COM COMPATIBLE)
// ==============================================================================
const app = express();
app.use(express.json({ limit: '20mb' }));
app.use(express.urlencoded({ extended: true, limit: '20mb' }));

// Endpoint Healthcheck untuk Render
app.get('/health', (req, res) => {
  const def = getDefaultSession();
  res.json({
    status: 'ok',
    connection: def.connectionState,
    active_sessions: sessions.size,
    uptime: Math.round(process.uptime()),
    timestamp: new Date().toISOString()
  });
});

// Endpoint Status Lengkap per Sesi (?session=...) untuk DCMS Backend / Dashboard
app.get('/api/status', (req, res) => {
  const ctx = getSessionFromRequest(req);
  if ((req.query.init === '1' || req.query.init === 'true') && ctx.connectionState === 'DISCONNECTED' && !ctx.isStartingSocket && !ctx.sock) {
    ctx.isDestroyed = false;
    startBaileysSocket(ctx).catch(err => logger.error(`[${ctx.key}] Gagal lazy-start socket:`, err));
  }
  res.json(formatSessionStatusPayload(ctx));
});

// Endpoint Daftar Seluruh Sesi Aktif di Server Ini
app.get('/api/sessions', (req, res) => {
  const apiKey = req.headers['x-api-key'] || req.query.api_key;
  if (DCMS_API_KEY && apiKey && apiKey !== DCMS_API_KEY) {
    return res.status(401).json({ success: false, message: 'Invalid API Key' });
  }

  const list = [];
  for (const ctx of sessions.values()) {
    list.push(formatSessionStatusPayload(ctx));
  }
  res.json({ success: true, sessions: list });
});

// Endpoint Live Logs untuk Tampilan Dashboard DCMS (Log Render Baileys)
app.get('/api/logs', (req, res) => {
  const ctx = getSessionFromRequest(req);
  const botPhone = ctx.connectedUser?.id ? ctx.connectedUser.id.split(':')[0].replace(/\D/g, '') : null;
  const uptimeSec = Math.round(process.uptime());
  const hours = Math.floor(uptimeSec / 3600);
  const minutes = Math.floor((uptimeSec % 3600) / 60);

  res.json({
    success: true,
    session: ctx.key,
    active_sessions: sessions.size,
    server_time: new Date().toISOString(),
    server_time_wita: new Date().toLocaleTimeString('id-ID', { timeZone: 'Asia/Makassar', hour12: false }) + ' WITA',
    uptime_seconds: uptimeSec,
    uptime_formatted: `${hours} jam ${minutes} menit`,
    connection_state: ctx.connectionState,
    bot_phone: botPhone,
    bot_name: ctx.connectedUser?.name || 'Bot Gadgetmart Sosmed',
    has_qr: Boolean(ctx.currentQR),
    cron_stats: cronStats,
    logs: runtimeLogs,
    reaction_logs: reactionLogs.slice(0, 30)
  });
});

// Endpoint Reset / Hapus Sesi (?session=... / body.session) & Request Fresh QR
app.post('/api/reset', async (req, res) => {
  const apiKey = req.headers['x-api-key'] || req.query.api_key || req.body?.api_key;
  if (DCMS_API_KEY && apiKey && apiKey !== DCMS_API_KEY) {
    return res.status(401).json({ success: false, message: 'Invalid API Key' });
  }

  const ctx = getSessionFromRequest(req);
  const shouldDestroy = Boolean(req.body?.destroy || req.query.destroy === '1');
  try {
    await resetBaileysSession(ctx, 'Permintaan Reset dari API / DCMS', shouldDestroy);
    res.json({
      success: true,
      session: ctx.key,
      destroyed: shouldDestroy,
      message: shouldDestroy
        ? `Sesi ${ctx.key} berhasil diputuskan dan dihapus.`
        : `Sesi WhatsApp (${ctx.key}) berhasil direset. Silakan tunggu beberapa detik untuk QR Code baru.`
    });
  } catch (err) {
    res.status(500).json({ success: false, message: err.message });
  }
});

// Alias Logout
app.post('/api/logout', async (req, res) => {
  const apiKey = req.headers['x-api-key'] || req.query.api_key || req.body?.api_key;
  if (DCMS_API_KEY && apiKey && apiKey !== DCMS_API_KEY) {
    return res.status(401).json({ success: false, message: 'Invalid API Key' });
  }

  const ctx = getSessionFromRequest(req);
  try {
    await resetBaileysSession(ctx, 'Permintaan Logout dari API / DCMS');
    res.json({
      success: true,
      session: ctx.key,
      message: `Sesi WhatsApp (${ctx.key}) berhasil dilogout & direset.`
    });
  } catch (err) {
    res.status(500).json({ success: false, message: err.message });
  }
});

// Endpoint API Kirim Pesan Outbound (mendukung multi-sesi via body.session / query.session)
app.post('/api/send-message', async (req, res) => {
  const apiKey = req.headers['x-api-key'] || req.query.api_key;
  if (DCMS_API_KEY && apiKey && apiKey !== DCMS_API_KEY) {
    return res.status(401).json({ success: false, message: 'Invalid API Key' });
  }

  const ctx = getSessionFromRequest(req);
  if (ctx.connectionState !== 'CONNECTED' || !ctx.sock) {
    return res.status(503).json({
      success: false,
      session: ctx.key,
      message: `WhatsApp Bot sesi "${ctx.key}" belum terhubung! Silakan scan QR atau pairing terlebih dahulu.`
    });
  }

  const sock = ctx.sock;
  let step = 'init';
  try {
    step = 'parse_phone';
    const rawPhone = req.body.phone || req.body.chatId || '';
    let cleanPhone = rawPhone.replace(/\D/g, '');
    if (cleanPhone.startsWith('0')) {
      cleanPhone = '62' + cleanPhone.substring(1);
    }
    if (!cleanPhone || cleanPhone.length < 9) {
      return res.status(400).json({ success: false, message: 'Nomor telepon tujuan tidak valid.' });
    }

    let jid = cleanPhone.includes('@') ? cleanPhone : `${cleanPhone}@s.whatsapp.net`;
    if (!rawPhone.includes('@g.us') && !rawPhone.includes('@lid')) {
      step = 'onWhatsApp';
      try {
        const [waCheck] = await sock.onWhatsApp(cleanPhone);
        if (!waCheck || !waCheck.exists) {
          return res.status(400).json({
            success: false,
            message: `Nomor ${cleanPhone} tidak terdaftar di WhatsApp.`
          });
        }
        jid = waCheck.jid;
      } catch (lookupErr) {
        logger.warn(`[onWhatsApp Check] Gagal cek ${cleanPhone}: ${lookupErr.message}`);
      }
    }

    const message = (req.body.message || req.body.text || '').trim();
    const mediaUrl = req.body.media_url || req.body.file_url || null;
    const fileBase64 = req.body.file_base64 || null;
    const mediaType = req.body.media_type || (mediaUrl && /\.(jpg|jpeg|png|webp|gif)/i.test(mediaUrl) ? 'image' : 'document');
    const replyToId = req.body.reply_to || req.body.replyToId || null;
    const replyText = req.body.reply_text || '';

    let quoteOptions = {};
    if (replyToId) {
      quoteOptions.quoted = {
        key: {
          remoteJid: jid,
          id: replyToId,
          fromMe: false
        },
        message: {
          conversation: replyText || 'Pesan'
        }
      };
    }

    let sentResult = null;

    if (fileBase64) {
      step = 'send_file_base64';
      const cleanBase64 = String(fileBase64).replace(/^data:[^;]+;base64,/, '');
      const buffer = Buffer.from(cleanBase64, 'base64');
      if (!buffer || buffer.length === 0) {
        return res.status(400).json({ success: false, message: 'Payload lampiran file_base64 kosong atau tidak valid.' });
      }
      const mimetype = req.body.mimetype || 'application/octet-stream';
      const filename = req.body.filename || `file_${Date.now()}`;
      const sendMediaPayload = async () => {
        if (mediaType === 'image' || mimetype.startsWith('image/')) {
          step = 'send_image_buffer';
          const imgMime = mimetype.startsWith('image/') ? mimetype : 'image/jpeg';
          return await sock.sendMessage(jid, { image: buffer, mimetype: imgMime, caption: message }, quoteOptions);
        }
        step = 'send_document_buffer';
        return await sock.sendMessage(jid, { document: buffer, mimetype, fileName: filename, caption: message }, quoteOptions);
      };

      try {
        sentResult = await sendMediaPayload();
      } catch (mediaErr) {
        if (String(mediaErr?.message || '').includes('bad-request') && typeof sock.refreshMediaConn === 'function') {
          logger.warn(`[Media Upload] Mendapat bad-request, mencoba refreshMediaConn dan kirim ulang ke ${jid}...`);
          await sock.refreshMediaConn(true);
          sentResult = await sendMediaPayload();
        } else {
          throw mediaErr;
        }
      }
    } else if (mediaUrl) {
      step = 'send_media_url';
      if (mediaType === 'image') {
        sentResult = await sock.sendMessage(jid, { image: { url: mediaUrl }, caption: message }, quoteOptions);
      } else {
        const filename = req.body.filename || path.basename(mediaUrl.split('?')[0]) || 'document.pdf';
        sentResult = await sock.sendMessage(jid, { document: { url: mediaUrl }, fileName: filename, caption: message }, quoteOptions);
      }
    } else {
      step = 'send_text';
      sentResult = await sock.sendMessage(jid, { text: message }, quoteOptions);
    }

    const sentId = sentResult?.key?.id || `out_${Date.now()}`;
    if (sentId && sentResult?.message) {
      saveRawMessage(sentId, sentResult.message);
    }
    logger.info(`[Outbound Chat Terkirim] ID: ${sentId} ke ${cleanPhone}`);

    addReactionLog({
      type: 'INBOX_OUT',
      group: 'DM_PERSONAL',
      sales: cleanPhone,
      emoji: '📤',
      message_id: sentId,
      customer: cleanPhone,
      status: 'TERKIRIM',
      response: message.substring(0, 50) || (mediaType ? `[${mediaType}]` : '-')
    });

    return res.json({
      success: true,
      message_id: sentId,
      messageId: sentId,
      status: '200',
      phone: cleanPhone,
      message: 'Pesan berhasil dikirim via Baileys WhatsApp Gateway'
    });
  } catch (err) {
    const boomPayload = err?.output?.payload ? JSON.stringify(err.output.payload) : '';
    const errData = err?.data !== undefined ? JSON.stringify(err.data) : '';
    const stackLine = (err?.stack || '').split('\n').slice(0, 3).join(' <- ');
    const errMsg = `[${step}] ${err.message || 'Gagal mengirim pesan via WhatsApp'}${errData ? ' | data=' + errData : ''}${boomPayload ? ' | ' + boomPayload : ''}`;
    logger.error(`[Outbound Gagal] ${errMsg} | ${stackLine}`, err);
    addRuntimeLog('SEND', 'ERROR', `Gagal kirim pesan (${step}): ${err.message}`, `data=${errData || '-'} | ${stackLine}`);
    return res.status(500).json({
      success: false,
      step,
      message: errMsg
    });
  }
});

// Endpoint Berlangganan Presence Update (Status Sedang Mengetik)
app.post('/api/subscribe-presence', async (req, res) => {
  try {
    const ctx = getSessionFromRequest(req);
    const rawPhone = req.body.phone || req.body.chatId || '';
    let cleanPhone = rawPhone.replace(/\D/g, '');
    if (cleanPhone.startsWith('0')) cleanPhone = '62' + cleanPhone.substring(1);
    const jid = cleanPhone.includes('@') ? cleanPhone : `${cleanPhone}@s.whatsapp.net`;
    if (ctx.sock && ctx.sock.presenceSubscribe) {
      await ctx.sock.presenceSubscribe(jid);
    }
    return res.json({ success: true, message: `Subscribed presence for ${cleanPhone}` });
  } catch (err) {
    return res.json({ success: false, message: err.message });
  }
});

// Endpoint Dapatkan URL Foto Profil WhatsApp Kontak
app.get('/api/profile-picture', async (req, res) => {
  try {
    const ctx = getSessionFromRequest(req);
    const rawPhone = req.query.phone || req.query.jid || '';
    let cleanPhone = rawPhone.replace(/\D/g, '');
    if (cleanPhone.startsWith('0')) cleanPhone = '62' + cleanPhone.substring(1);
    const jid = rawPhone.includes('@') ? rawPhone : `${cleanPhone}@s.whatsapp.net`;

    if (!ctx.sock || ctx.connectionState !== 'CONNECTED') {
      return res.json({ success: false, url: null, message: 'WhatsApp bot belum terhubung' });
    }

    let ppUrl = null;
    try {
      ppUrl = await ctx.sock.profilePictureUrl(jid, 'image');
    } catch (e1) {
      try {
        ppUrl = await ctx.sock.profilePictureUrl(jid, 'preview');
      } catch (e2) {}
    }

    if (ppUrl) {
      return res.json({ success: true, url: ppUrl });
    } else {
      return res.json({ success: false, url: null, message: 'Tidak ada foto profil atau disembunyikan' });
    }
  } catch (err) {
    return res.json({ success: false, url: null, message: err.message });
  }
});

// Endpoint Dapatkan Pairing Code (Alternatif Scan QR untuk Cloud Deployment)
app.post('/api/pair', async (req, res) => {
  const ctx = getSessionFromRequest(req);
  const phone = (req.body.phone || '').replace(/\D/g, '');
  if (!phone || phone.length < 10) {
    return res.status(400).json({ success: false, message: 'Format nomor tidak valid. Contoh: 628123456789' });
  }

  if (ctx.connectionState === 'CONNECTED') {
    return res.json({ success: false, message: 'WhatsApp sudah terhubung!' });
  }

  try {
    if (!ctx.sock) {
      ctx.isDestroyed = false;
      await startBaileysSocket(ctx);
      await delay(2000);
    }
    const code = await ctx.sock.requestPairingCode(phone);
    ctx.currentPairingCode = code;
    return res.json({ success: true, session: ctx.key, pairingCode: code });
  } catch (err) {
    logger.error(`[${ctx.key}] Pairing code error:`, err);
    return res.status(500).json({ success: false, message: err.message || 'Gagal meminta kode pairing' });
  }
});

// Endpoint Test Webhook Langsung ke DCMS
app.post('/api/test-webhook', async (req, res) => {
  const testPayload = {
    action: 'TEST_PING',
    source: 'BAILEYS_RENDER_BOT',
    time: new Date().toISOString()
  };
  const result = await sendToDCMS(testPayload);
  res.json(result);
});

// Dashboard Utama Web UI
app.get('/', (req, res) => {
  const defCtx = getDefaultSession();
  const connectionState = defCtx.connectionState;
  const connectedUser = defCtx.connectedUser;
  const currentQR = defCtx.currentQR;
  const statusColor = connectionState === 'CONNECTED' ? '#10b981' : (connectionState === 'WAITING_QR' ? '#f59e0b' : '#ef4444');
  const statusText = connectionState === 'CONNECTED'
    ? `🟢 TERHUBUNG (${connectedUser?.id?.split(':')[0] || 'Bot WhatsApp'})`
    : (connectionState === 'WAITING_QR' ? '🟡 MENUNGGU SCAN QR / PAIRING' : '🔴 TERPUTUS / RECONNECTING');

  const rows = reactionLogs.map((l, i) => {
    let typeBg = '#ecfdf5';
    let typeColor = '#047857';
    if (l.type === 'UNCLAIM') {
      typeBg = '#fef2f2';
      typeColor = '#b91c1c';
    } else if (l.type === 'INBOX_IN') {
      typeBg = '#eff6ff';
      typeColor = '#1d4ed8';
    } else if (l.type === 'INBOX_OUT') {
      typeBg = '#f5f3ff';
      typeColor = '#6d28d9';
    } else if (l.type === 'SYSTEM') {
      typeBg = '#f8fafc';
      typeColor = '#475569';
    }

    let statusBg = '#d1fae5';
    let statusColor = '#065f46';
    if (l.status === 'DITOLAK_LATE') {
      statusBg = '#fef3c7';
      statusColor = '#92400e';
    } else if (l.status === 'GAGAL') {
      statusBg = '#fee2e2';
      statusColor = '#991b1b';
    } else if (l.status === 'DITERUSKAN' || l.status === 'TERKIRIM') {
      statusBg = '#e0e7ff';
      statusColor = '#3730a3';
    }

    return `
    <tr style="border-bottom: 1px solid #f1f5f9; font-size: 12px;">
      <td style="padding: 10px; font-weight: bold; color: #475569;">${l.time}</td>
      <td style="padding: 10px;"><span style="background: ${typeBg}; color: ${typeColor}; padding: 2px 8px; border-radius: 6px; font-weight: bold; font-size: 11px;">${l.type}</span></td>
      <td style="padding: 10px; font-family: monospace;">${l.sales || '-'}</td>
      <td style="padding: 10px; font-size: 16px;">${l.emoji || '-'}</td>
      <td style="padding: 10px; font-family: monospace; color: #64748b;">${l.group || '-'}</td>
      <td style="padding: 10px;"><span style="background: ${statusBg}; color: ${statusColor}; padding: 3px 8px; border-radius: 6px; font-weight: bold;">${l.status}</span></td>
      <td style="padding: 10px; color: #334155;">${l.response || '-'}</td>
    </tr>
  `;
  }).join('');

  res.send(`
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>DCMS - Baileys Reaction Bot (Render.com)</title>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; }
    body { background-color: #f8fafc; color: #0f172a; padding: 24px; }
    .container { max-width: 1100px; margin: 0 auto; }
    .header { background: #ffffff; padding: 20px 24px; border-radius: 16px; border: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
    .status-badge { display: inline-flex; align-items: center; gap: 8px; padding: 6px 14px; border-radius: 9999px; font-size: 12px; font-weight: bold; background: #ffffff; border: 1.5px solid ${statusColor}; color: ${statusColor}; }
    .grid { display: grid; grid-template-columns: 1fr 1.6fr; gap: 24px; margin-bottom: 24px; }
    .card { background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
    .card-title { font-size: 14px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; color: #334155; margin-bottom: 14px; display: flex; align-items: center; justify-content: space-between; }
    .qr-box { display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 250px; background: #f8fafc; border: 2px dashed #cbd5e1; border-radius: 12px; padding: 16px; text-align: center; }
    .qr-box img { max-width: 220px; border-radius: 8px; border: 4px solid #ffffff; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1); }
    .btn { background: #059669; color: #ffffff; border: none; padding: 9px 16px; border-radius: 8px; font-size: 12px; font-weight: bold; cursor: pointer; transition: background 0.15s; }
    .btn:hover { background: #047857; }
    .input { border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 8px 12px; font-size: 13px; width: 100%; margin-bottom: 10px; }
    table { width: 100%; border-collapse: collapse; text-align: left; }
    th { padding: 10px; background: #f1f5f9; color: #475569; font-size: 11px; text-transform: uppercase; font-weight: 800; }
  </style>
</head>
<body>
  <div class="container">
    <div class="header">
      <div>
        <h1 style="font-size: 20px; font-weight: 900; color: #0f172a;">⚡ DCMS Baileys Reaction Bot</h1>
        <p style="font-size: 12px; color: #64748b; margin-top: 3px;">Auto-Claim Format Keep via WhatsApp Emoji Reactions (Render.com Cloud PaaS)</p>
      </div>
      <div class="status-badge">${statusText}</div>
    </div>

    <div class="grid">
      <!-- Kolom 1: Otentikasi WhatsApp (Scan QR atau Pairing Code) -->
      <div class="card">
        <div class="card-title">
          <span>Otentikasi WhatsApp</span>
          <div style="display: flex; gap: 6px;">
            <button class="btn" style="padding: 4px 10px; font-size: 11px; background: #dc2626;" onclick="resetSession()">🗑️ Reset Sesi (Ganti Nomor)</button>
            <button class="btn" style="padding: 4px 10px; font-size: 11px;" onclick="location.reload()">🔄 Refresh</button>
          </div>
        </div>

        ${connectionState === 'CONNECTED' ? `
          <div style="background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 12px; padding: 16px; text-align: center;">
            <div style="font-size: 32px; margin-bottom: 8px;">✅</div>
            <h3 style="color: #065f46; font-size: 15px; font-weight: bold;">WhatsApp Aktif & Siap!</h3>
            <p style="color: #047857; font-size: 12px; margin-top: 4px;">Akun: <strong>${connectedUser?.id?.split(':')[0]}</strong></p>
            <p style="color: #047857; font-size: 12px;">Nama: ${connectedUser?.name || 'Bot DCMS'}</p>
            <div style="margin-top: 12px; padding: 8px 12px; background: #ffffff; border-radius: 8px; border: 1px solid #6ee7b7; font-size: 11px; color: #047857; display: flex; align-items: center; justify-content: center; gap: 6px;">
              <span>☁️</span>
              <span><strong>Cloud Auto-Save Aktif:</strong> Sesi aman di database DCMS. Jika Render redeploy, bot langsung konek tanpa scan ulang.</span>
            </div>
          </div>
        ` : `
          <div class="qr-box">
            ${currentQR ? `
              <img id="whatsapp-qr" src="${currentQR}" alt="Scan QR Code WhatsApp" />
              <p id="qr-guidance" style="font-size: 12px; color: #475569; margin-top: 12px; font-weight: 600;">Scan QR ini dengan aplikasi WhatsApp di ponsel Anda</p>
              <p id="qr-expiry" style="font-size: 11px; color: #94a3b8; margin-top: 2px;">QR otomatis berganti tiap 20 detik</p>
            ` : `
              <p id="qr-status-message" style="font-size: 13px; color: #64748b;">Membuat sesi WhatsApp... Jika belum muncul, klik tombol Refresh di atas.</p>
            `}
          </div>

          <div style="margin-top: 16px; padding-top: 16px; border-top: 1px solid #e2e8f0;">
            <p style="font-size: 12px; font-weight: bold; color: #334155; margin-bottom: 6px;">Atau Tautkan via Pairing Code:</p>
            <input type="text" id="pairPhone" class="input" placeholder="Nomor WhatsApp (Contoh: 628123456789)" />
            <button class="btn" style="width: 100%;" onclick="requestPairing()">Dapatkan Kode Pairing (8 Digit)</button>
            <div id="pairResult" style="display: none; margin-top: 10px; padding: 10px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px; text-align: center; font-size: 18px; font-weight: 900; letter-spacing: 2px; color: #0f172a;"></div>
          </div>
        `}

        <div style="margin-top: 16px; padding-top: 16px; border-top: 1px solid #e2e8f0; font-size: 11px; color: #64748b; line-height: 1.6;">
          <strong>Target Webhook DCMS:</strong><br/>
          <code style="background: #f1f5f9; padding: 2px 6px; border-radius: 4px; word-break: break-all;">${DCMS_WEBHOOK_URL}</code>
        </div>
      </div>

      <!-- Kolom 2: Info & Statistik -->
      <div class="card">
        <div class="card-title">
          <span>Konfigurasi & Parameter Bot</span>
          <button class="btn" style="background: #3b82f6;" onclick="testWebhook()">⚡ Tes Webhook DCMS</button>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 16px;">
          <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px;">
            <span style="font-size: 11px; color: #64748b; text-transform: uppercase; font-weight: bold;">Logika Klaim</span>
            <div style="font-size: 14px; font-weight: 800; color: #0f172a; margin-top: 3px;">Siapa Cepat Dia Dapat</div>
            <span style="font-size: 10px; color: #10b981;">First-reaction lock aktif</span>
          </div>
          <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px;">
            <span style="font-size: 11px; color: #64748b; text-transform: uppercase; font-weight: bold;">Status Otomatis</span>
            <div style="font-size: 14px; font-weight: 800; color: #0f172a; margin-top: 3px;">ON PROGRESS</div>
            <span style="font-size: 10px; color: #3b82f6;">Auto-update status keep</span>
          </div>
          <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px;">
            <span style="font-size: 11px; color: #64748b; text-transform: uppercase; font-weight: bold;">Filter Grup</span>
            <div style="font-size: 14px; font-weight: 800; color: #0f172a; margin-top: 3px;">${TARGET_GROUPS.length > 0 ? TARGET_GROUPS.length + ' Grup Cabang' : 'Semua Grup Aktif'}</div>
            <span style="font-size: 10px; color: #64748b;">18 Grup WhatsApp Cabang</span>
          </div>
          <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px;">
            <span style="font-size: 11px; color: #64748b; text-transform: uppercase; font-weight: bold;">Keep-Alive Render</span>
            <div style="font-size: 14px; font-weight: 800; color: #0f172a; margin-top: 3px;">${RENDER_EXTERNAL_URL ? 'Aktif' : 'Standar'}</div>
            <span style="font-size: 10px; color: #64748b;">Anti-sleep interval 10m</span>
          </div>
        </div>

        <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; padding: 12px; font-size: 12px; color: #166534; line-height: 1.5;">
          💡 <strong>Cara Kerja:</strong> Ketika admin sosmed mengirim format keep di grup WhatsApp cabang, staf toko cukup memberi reaksi emoji (misal jempol 👍) pada pesan tersebut. Bot akan menangkap event dan mengunci transaksi atas nama sales tersebut di DCMS secara realtime!
        </div>
      </div>
    </div>

    <!-- Tabel Riwayat Reaksi Realtime -->
    <div class="card">
      <div class="card-title">
        <span>Riwayat Aktivitas Reaksi Realtime (Auto-Claim Stream)</span>
        <span style="font-size: 11px; color: #64748b; font-weight: normal;">Diperbarui otomatis</span>
      </div>

      <div style="overflow-x: auto;">
        <table>
          <thead>
            <tr>
              <th>Waktu</th>
              <th>Aksi</th>
              <th>Sales (PIC)</th>
              <th>Emoji</th>
              <th>Grup ID</th>
              <th>Status DCMS</th>
              <th>Respons API</th>
            </tr>
          </thead>
          <tbody>
            ${rows.length > 0 ? rows : '<tr><td colspan="7" style="padding: 24px; text-align: center; color: #94a3b8; font-size: 12px;">Belum ada aktivitas reaksi yang tercatat.</td></tr>'}
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <script>
    ${connectionState !== 'CONNECTED' ? `
    let qrRefreshInProgress = false;

    async function refreshQr() {
      if (qrRefreshInProgress) return;
      qrRefreshInProgress = true;

      try {
        const response = await fetch('/api/status', { cache: 'no-store' });
        if (!response.ok) {
          throw new Error('HTTP ' + response.status);
        }

        const status = await response.json();
        if (status.connected) {
          location.reload();
          return;
        }

        const qrBox = document.querySelector('.qr-box');
        let image = document.getElementById('whatsapp-qr');
        const statusMessage = document.getElementById('qr-status-message');

        if (status.qr) {
          if (!image) {
            image = document.createElement('img');
            image.id = 'whatsapp-qr';
            image.alt = 'Scan QR Code WhatsApp';
            qrBox.prepend(image);
          }

          if (image.src !== status.qr) {
            image.src = status.qr;
          }

          if (statusMessage) {
            statusMessage.remove();
          }

          if (!document.getElementById('qr-guidance')) {
            const guidance = document.createElement('p');
            guidance.id = 'qr-guidance';
            guidance.style.cssText = 'font-size: 12px; color: #475569; margin-top: 12px; font-weight: 600;';
            guidance.textContent = 'Scan QR ini dengan aplikasi WhatsApp di ponsel Anda';
            qrBox.append(guidance);

            const expiry = document.createElement('p');
            expiry.id = 'qr-expiry';
            expiry.style.cssText = 'font-size: 11px; color: #94a3b8; margin-top: 2px;';
            expiry.textContent = 'QR otomatis berganti tiap 20 detik';
            qrBox.append(expiry);
          }
        } else {
          if (image) {
            image.remove();
          }
          document.getElementById('qr-guidance')?.remove();
          document.getElementById('qr-expiry')?.remove();

          if (!statusMessage) {
            const message = document.createElement('p');
            message.id = 'qr-status-message';
            message.style.cssText = 'font-size: 13px; color: #64748b;';
            message.textContent = 'Membuat sesi WhatsApp... Jika belum muncul, klik tombol Refresh di atas.';
            qrBox.append(message);
          }
        }
      } catch (error) {
        console.warn('Gagal memperbarui QR WhatsApp:', error);
      } finally {
        qrRefreshInProgress = false;
      }
    }

    refreshQr();
    setInterval(refreshQr, 2500);
    ` : ''}

    async function resetSession() {
      if (!confirm('Yakin ingin mereset sesi WhatsApp? File autentikasi lama akan dihapus dan QR Code baru akan dibuat untuk menghubungkan nomor baru.')) return;
      try {
        const res = await fetch('/api/reset', { method: 'POST' });
        const data = await res.json();
        alert(data.message || 'Sesi WhatsApp berhasil direset.');
        setTimeout(() => location.reload(), 2000);
      } catch (e) {
        alert('Gagal mereset sesi: ' + e.message);
      }
    }

    async function requestPairing() {
      const phone = document.getElementById('pairPhone').value;
      const resDiv = document.getElementById('pairResult');
      if (!phone) { alert('Masukkan nomor WhatsApp terlebih dahulu!'); return; }

      resDiv.style.display = 'block';
      resDiv.innerHTML = 'Meminta kode...';

      try {
        const res = await fetch('/api/pair', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ phone })
        });
        const data = await res.json();
        if (data.success && data.pairingCode) {
          resDiv.innerHTML = '<span style="color:#059669;">Kode: ' + data.pairingCode + '</span><br><span style="font-size:11px; font-weight:normal; color:#64748b;">Masukkan kode ini pada WhatsApp > Perangkat Tertaut > Tautkan dengan nomor telepon</span>';
        } else {
          resDiv.innerHTML = '<span style="color:#e11d48; font-size:12px;">' + (data.message || 'Gagal meminta kode') + '</span>';
        }
      } catch (e) {
        resDiv.innerHTML = '<span style="color:#e11d48; font-size:12px;">Error: ' + e.message + '</span>';
      }
    }

    async function testWebhook() {
      try {
        const res = await fetch('/api/test-webhook', { method: 'POST' });
        const data = await res.json();
        alert('Respons DCMS Webhook:\\n' + JSON.stringify(data, null, 2));
      } catch (e) {
        alert('Gagal menghubungi DCMS:\\n' + e.message);
      }
    }
  </script>
</body>
</html>
  `);
});

// ==============================================================================
// 6. KEEP-ALIVE SELF-PING INTERVAL (ANTI-SLEEP DI RENDER FREE TIER)
// ==============================================================================
if (RENDER_EXTERNAL_URL) {
  setInterval(async () => {
    try {
      await axios.get(`${RENDER_EXTERNAL_URL}/health`, { timeout: 8000 });
      logger.info('Keep-alive ping sent to ' + RENDER_EXTERNAL_URL);
    } catch (e) {
      // Ignore keep-alive errors
    }
  }, 10 * 60 * 1000); // Setiap 10 menit
}

// ==============================================================================
// 7. AUTO CRON SCHEDULER UNTUK DCMS FOLLOW-UP H+1 STRICT 24 JAM
// ==============================================================================
let isCronRunning = false;

async function triggerDcmsAutoFuCron() {
  if (isCronRunning) return;
  isCronRunning = true;
  cronStats.total_runs++;
  cronStats.last_run_time = new Date().toISOString();

  let targetUrl = DCMS_CRON_URL;
  let isFallback = false;

  try {
    let res;
    try {
      res = await axios.get(targetUrl, { 
        timeout: 90000,
        headers: { 'Accept': 'application/json, text/html' }
      });
    } catch (primaryErr) {
      // Jika 404 (endpoint belum sync di cPanel) atau 500 timeout, coba fallback ke migrate endpoint
      const statusCode = primaryErr.response?.status;
      if (statusCode === 404 || statusCode === 500 || statusCode === 504) {
        logger.warn(`[Render Cron Scheduler] Endpoint utama ${targetUrl} respon ${statusCode}. Mencoba fallback ke ${DCMS_FALLBACK_CRON_URL}...`);
        targetUrl = DCMS_FALLBACK_CRON_URL;
        isFallback = true;
        res = await axios.get(targetUrl, { timeout: 60000 });
      } else {
        throw primaryErr;
      }
    }

    // Evaluasi respon (baik JSON maupun HTML)
    let isSuccess = false;
    let message = '';
    let outputDetail = '';

    if (res.data && typeof res.data === 'object') {
      isSuccess = !!res.data.success;
      message = res.data.message || (isSuccess ? 'Cron H+1 berhasil dieksekusi.' : 'Cron merespon tanpa status sukses.');
      outputDetail = res.data.output ? res.data.output.replace(/[\r\n]+/g, ' | ').trim() : '';
    } else if (typeof res.data === 'string') {
      if (res.data.includes('PROSES SELESAI DENGAN SUKSES') || res.data.includes('EKSEKUSI CRON AUTO FOLLOW-UP H+1')) {
        isSuccess = true;
        message = isFallback 
          ? 'Cron H+1 berhasil diproses via Fallback Engine (system/migrate).' 
          : 'Cron H+1 berhasil diproses.';
        const preMatch = res.data.match(/<pre[^>]*>([\s\S]*?)<\/pre>/i);
        outputDetail = preMatch ? preMatch[1].replace(/[\r\n]+/g, ' | ').trim().slice(0, 300) : 'Antrean berhasil diperiksa';
      } else {
        message = 'Respon HTML dari server cPanel tanpa konfirmasi sukses.';
        outputDetail = res.data.slice(0, 150);
      }
    }

    if (isSuccess) {
      cronStats.successful_runs++;
      cronStats.last_status = 'SUCCESS';
      cronStats.last_message = message;
      addRuntimeLog('CRON', 'SUCCESS', `Trigger Cron H+1 Sukses: ${message}`, `Target: ${targetUrl} | Detail: ${outputDetail || 'Antrean aman'}`);
      logger.info(`[Render Cron Scheduler] ${message}`);
    } else {
      cronStats.failed_runs++;
      cronStats.last_status = 'WARNING';
      cronStats.last_message = message;
      addRuntimeLog('CRON', 'WARN', `Trigger Cron H+1 Direspon: ${message}`, `Target: ${targetUrl} | Detail: ${outputDetail}`);
      logger.warn(`[Render Cron Scheduler] Respon DCMS: ${message}`);
    }
  } catch (err) {
    cronStats.failed_runs++;
    cronStats.last_status = 'ERROR';
    const statusText = err.response ? `HTTP ${err.response.status}` : err.message;
    cronStats.last_message = `Gagal: ${statusText}`;
    addRuntimeLog('CRON', 'ERROR', `Gagal Menghubungi DCMS Cron: ${statusText}`, `Target URL: ${targetUrl} (Error: ${err.message})`);
    logger.warn(`[Render Cron Scheduler] Gagal panggil cron DCMS (${targetUrl}): ${err.message}`);
  } finally {
    isCronRunning = false;
  }
}

// Jalankan pertama kali 30 detik setelah bot start, lalu berkala setiap 5 menit (jika ENABLE_CRON=true)
if (ENABLE_CRON) {
  setTimeout(triggerDcmsAutoFuCron, 30 * 1000);
  setInterval(triggerDcmsAutoFuCron, 5 * 60 * 1000);
} else {
  cronStats.last_status = 'DISABLED';
  cronStats.last_message = `Cron dinonaktifkan (SESSION_KEY=${SESSION_KEY})`;
}

async function bootExtraSessionsFromDCMS() {
  if (!ENABLE_EXTRA_SESSIONS) {
    return;
  }
  try {
    const sep = DCMS_SESSION_URL.includes('?') ? '&' : '?';
    const hostParam = RENDER_EXTERNAL_URL ? `&host=${encodeURIComponent(RENDER_EXTERNAL_URL)}` : '';
    const listUrl = `${DCMS_SESSION_URL}${sep}list=1${hostParam}`;
    const res = await axios.get(listUrl, {
      headers: { 'X-Api-Key': DCMS_API_KEY },
      timeout: 10000
    });
    const extraKeys = Array.isArray(res.data?.sessions) ? res.data.sessions : [];
    let idx = 0;
    for (const rawKey of extraKeys) {
      const k = normalizeSessionKey(rawKey);
      if (!k || k === SESSION_KEY || k === 'default') continue;
      idx++;
      setTimeout(() => {
        const ctx = getOrCreateSession(k);
        startBaileysSocket(ctx).catch(err => logger.error(`[AutoBoot:${k}] Gagal start socket:`, err));
      }, idx * 800);
    }
  } catch (err) {
    logger.warn(`[AutoBoot] Gagal memuat daftar sesi tambahan dari DCMS: ${err.message}`);
  }
}

// Start Server — bind 0.0.0.0 lebih dulu dan beri jeda singkat agar Render port scan lolos sebelum boot socket & restore 10rb+ file sesi
app.listen(PORT, '0.0.0.0', () => {
  logger.info(`🌐 Web Dashboard aktif di 0.0.0.0:${PORT} (Primary SESSION_KEY=${SESSION_KEY})`);
  setTimeout(() => {
    startBaileysSocket(getDefaultSession()).catch(err => logger.error('Gagal inisialisasi Baileys:', err));
    setTimeout(bootExtraSessionsFromDCMS, 1500);
  }, 2000);
});
