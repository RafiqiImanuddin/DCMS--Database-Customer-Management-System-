/**
 * GadgetMart Sosmed KPI & Daily Achievement Engine
 * Features: turnover.xlsx integration, Report 1 (Daily Matrix), Report 2 (KPI & GP vs Timegone),
 * Tab 3: Cek Status AR & Verifikasi Sosmed, Tab 4: Arsip Bulanan, Tab 5: Admin Panel,
 * Full-height PNG Screenshot Download Engine, and Gemini AI Assistant.
 */

// 1. DEFAULT MASTER SALES & TARGETS CONFIGURATION (FALLBACK JIKA OFFLINE)
const DEFAULT_SALES_MASTER = [
  { code: 'BJM.SOS.005', name: 'SIFA', target: 1081261572, active: true, level: 'Karyawan' },
  { code: 'BJM.SOS.015', name: 'DANIEL', target: 1081261572, active: true, level: 'Karyawan' },
  { code: 'BJM.SOS.017', name: 'MARLINA', target: 1081261572, active: true, level: 'Karyawan' },
  { code: 'BJM.SOS.004', name: 'BINTANG', target: 867261886, active: true, level: 'Karyawan' },
  { code: 'BJM.SOS.007', name: 'FEBRI', target: 867261886, active: true, level: 'Karyawan' },
  { code: 'BJM.SOS.016', name: 'DEA', target: 867261886, active: true, level: 'Karyawan' },
  { code: 'BJM.SOS.018', name: 'MARISA', target: 867261886, active: true, level: 'Karyawan' },
  { code: 'BJM.SOS.019', name: 'ZOFIA', target: 867261886, active: true, level: 'Karyawan' },
  { code: 'BJM.SOS.022', name: 'QONA', target: 867261886, active: true, level: 'Karyawan' },
  // Extended Master Sales
  { code: 'BJM.SOS.021', name: 'RARA', target: 867261886, active: true, level: 'Karyawan' },
  { code: 'BJM.SOS.023', name: 'RYAN', target: 867261886, active: true, level: 'Karyawan' },
  { code: 'BJM.SOS.013', name: 'TIKA', target: 867261886, active: false, level: 'Karyawan' },
  { code: 'BJM.SOS.001', name: 'DIANA', target: 867261886, active: false, level: 'Karyawan' },
  { code: 'BJM.SOS.012', name: 'QOFA', target: 867261886, active: false, level: 'Karyawan' },
  { code: 'BJM.SOS.010', name: 'RIMA', target: 867261886, active: false, level: 'Karyawan' },
  { code: 'BJM.SOS.020', name: 'REVA', target: 867261886, active: false, level: 'Karyawan' },
  { code: 'BJM.SOS.000', name: 'NOL', target: 0, active: false, level: 'Karyawan' }
];

// Global State & Cache Declarations (Wajib diinisialisasi di paling atas sebelum fungsi berjalan)
let currentCalculationMode = 'DPP'; // 'DPP' or 'GROSS'
let rawTurnoverRows = [];     // Source for Report 1 & 2 Achievement (with DPP)
let rawCrosellingRows = [];   // Source for Tab 3: Cek AR & Pencarian WhatsApp Pelanggan (Google Sheets)
let rawKeepRows = [];
let filteredKeepRows = [];
let filteredMarketplaceRows = [];
let keepCurrentPage = 1;
let marketplaceCurrentPage = 1;
const KEEP_PAGE_SIZE = 50;
let parsedDailyMatrix = {};
let activeMonth = 11;
let activeYear = 2026;
let daysInMonth = 30;
let lastActiveDay = 13;
let timegonePct = 42;
let currentActiveTab = 1;

// Executive Dashboard & Leaderboard State
let currentLeaderboardSort = 'omzet'; // 'omzet', 'gp', 'score'
let leaderboardPeriodMode = 'current'; // 'current' or 'ath'
let dashFilters = { month: '11', cabang: 'all', sales: 'all', mode: 'DPP' };
let cachedMonthlyTargets = {};
let lastProcessedPicStats = null;
let lastActivePICs = [];
let lastDocTransactions = {};
let lastTotalSosmedAchieve = 0;
let lastTotalSosmedGP = 0;
let lastTotalSosmedGadget = 0;
let lastTotalSosmedCross = 0;
let cachedSalesPhotos = {};
let calculatedSalesKPI = [];
let cachedMonthlyArchives = [];
let chartInstances = {};

// Centralized dynamic state (Satu Gerbang dengan /settings/karyawan)
let dynamicMasterSales = null;
let dynamicMatrixWeights = { omzet: 35.0, gp: 35.0, cross_selling: 30.0 };

function applyWorkspaceSettings(data) {
  if (!data) return;
  if (Array.isArray(data.employees) && data.employees.length > 0) {
    dynamicMasterSales = data.employees.map(emp => ({
      id: emp.id,
      code: emp.code || emp.nik,
      nik: emp.nik,
      name: String(emp.name || '').toUpperCase().trim(),
      target: Number(emp.target) || 867261886,
      active: emp.active !== false && emp.status !== 'inactive',
      role: emp.role,
      level: emp.level || 'Karyawan',
      cabang: emp.cabang,
      phone: emp.phone,
    })).sort((a, b) => {
      const levelA = (a.level || 'Karyawan').trim().toLowerCase();
      const levelB = (b.level || 'Karyawan').trim().toLowerCase();
      if (levelA !== levelB) {
        return levelA === 'karyawan' ? -1 : 1;
      }
      return 0;
    });
  }
  if (data.matrix_weights && typeof data.matrix_weights === 'object') {
    dynamicMatrixWeights = {
      omzet: parseFloat(data.matrix_weights.omzet) || 35.0,
      gp: parseFloat(data.matrix_weights.gp) || 35.0,
      cross_selling: parseFloat(data.matrix_weights.cross_selling) || 30.0,
    };
  }
  if (data.monthly_targets && typeof data.monthly_targets === 'object' && Object.keys(data.monthly_targets).length > 0) {
    cachedMonthlyTargets = data.monthly_targets;
    console.log('✅ Monthly targets synced from central database:', cachedMonthlyTargets);
  }
}

function initWorkspaceSettings() {
  if (window.WORKSPACE_INITIAL_SETTINGS && Array.isArray(window.WORKSPACE_INITIAL_SETTINGS.employees)) {
    applyWorkspaceSettings(window.WORKSPACE_INITIAL_SETTINGS);
  }
  fetchWorkspaceSettings();
}

async function fetchWorkspaceSettings() {
  try {
    const res = await fetch(`/api/workspace-settings?t=${Date.now()}`);
    if (res.ok) {
      const data = await res.json();
      applyWorkspaceSettings(data);
    }
  } catch(e) {
    console.warn('Gagal memuat setting master dari server:', e);
  }
}

initWorkspaceSettings();

function getMasterSales() {
  if (dynamicMasterSales && dynamicMasterSales.length > 0) {
    return dynamicMasterSales;
  }
  const saved = localStorage.getItem('gadgetmart_sosmed_master');
  if (saved) {
    try { return JSON.parse(saved); } catch(e){}
  }
  return DEFAULT_SALES_MASTER;
}

function saveMasterSales(list) {
  localStorage.setItem('gadgetmart_sosmed_master', JSON.stringify(list));
}

// Default Gemini API configuration
const DEFAULT_GEMINI_API_KEY = '';
const DEFAULT_GEMINI_MODEL = 'gemini-3.5-flash-lite';



// Utility Formatters
function formatRupiah(num) {
  if (window.IS_GUEST) return 'Rp ***.***';
  if (num === null || num === undefined || isNaN(num) || num === 0) return 'Rp -';
  const isNeg = num < 0;
  const absVal = Math.abs(num);
  const formatted = absVal.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
  return (isNeg ? '- Rp ' : 'Rp ') + formatted;
}

function formatPercent(pct) {
  if (window.IS_GUEST) return '***%';
  if (isNaN(pct)) return '0%';
  return `${Math.round(pct)}%`;
}

// Phone Normalizer & Formatter
function normalizePhone(p) {
  if (!p) return '';
  let str = String(p).replace(/\D/g, '');
  if (str.startsWith('62')) return str;
  if (str.startsWith('0')) return '62' + str.slice(1);
  if (str.startsWith('8')) return '62' + str;
  return str;
}

function formatPhoneDisplay(p) {
  if (!p) return '-';
  const norm = normalizePhone(p);
  if (window.IS_GUEST) {
    if (norm && norm.length >= 8) {
      return norm.slice(0, 4) + '****' + norm.slice(-3);
    }
    return '****';
  }
  if (!norm || norm.length < 9) return p || '-';
  if (norm.startsWith('62')) {
    const rest = norm.slice(2);
    return `+62 ${rest.slice(0, 3)}-${rest.slice(3, 7)}-${rest.slice(7)}`;
  }
  return norm;
}

// RESOLVE POSTING DATE: Handles Inverted US Locale Date (MM/DD/YYYY exported from SAP turnover.xlsx)
function resolvePostingDay(pd) {
  if (typeof pd === 'number') {
    const d = XLSX.SSF.parse_date_code(pd);
    // In turnover.xlsx US inverted locale: if day matches activeMonth (e.g. 10 for Oct, 11 for Nov) and d.m is in valid range
    if ((d.d === activeMonth || d.d === 10 || d.d === 11 || d.d === 12) && d.m >= 1 && d.m <= 31) {
      return d.m;
    }
    return d.d;
  }
  if (typeof pd === 'string') {
    const clean = pd.trim().split(' ')[0];
    const parts = clean.split(/[\/\-]/);
    if (parts.length >= 3) {
      if (parts[0].length === 4) {
        return parseInt(parts[2], 10) || 1;
      }
      return parseInt(parts[0], 10) || 1;
    } else if (parts.length >= 2) {
      return parseInt(parts[0], 10) || 1;
    }
  }
  return 1;
}

function formatDisplayDate(pd) {
  const day = resolvePostingDay(pd);
  return `${String(day).padStart(2, '0')}/${String(activeMonth).padStart(2, '0')}/${activeYear}`;
}

// Normal Date Formatter for Google Sheets / Croselling rows (DD/MM/YYYY)
function formatCrosellingDate(pd) {
  if (!pd) return '-';
  if (pd instanceof Date && !isNaN(pd.getTime())) {
    const d = String(pd.getDate()).padStart(2, '0');
    const m = String(pd.getMonth() + 1).padStart(2, '0');
    return `${d}/${m}/${pd.getFullYear()}`;
  }
  if (typeof pd === 'number') {
    if (typeof XLSX !== 'undefined' && XLSX.SSF && XLSX.SSF.parse_date_code) {
      const d = XLSX.SSF.parse_date_code(pd);
      if (d) {
        return `${String(d.d).padStart(2, '0')}/${String(d.m).padStart(2, '0')}/${d.y}`;
      }
    }
  }
  if (typeof pd === 'string') {
    const str = pd.trim();
    if (/[a-zA-Z]{3}\s+[a-zA-Z]{3}\s+\d{1,2}\s+\d{4}/.test(str)) {
      const parsed = new Date(str);
      if (!isNaN(parsed.getTime())) {
        const d = String(parsed.getDate()).padStart(2, '0');
        const m = String(parsed.getMonth() + 1).padStart(2, '0');
        return `${d}/${m}/${parsed.getFullYear()}`;
      }
    }
    const parts = str.split(/[\/\-]/);
    if (parts.length >= 3) {
      // Format YYYY-MM-DD atau YYYY/MM/DD
      if (parts[0].length === 4) {
        const y = parts[0];
        const m = String(parts[1]).padStart(2, '0');
        const d = String(parts[2].trim().split(/[T ]/)[0]).padStart(2, '0');
        return `${d}/${m}/${y}`;
      }
      // Format DD-MM-YYYY atau DD/MM/YYYY
      let y = parts[2].trim().split(' ')[0];
      if (y.length === 2) y = '20' + y;
      return `${String(parts[0]).padStart(2, '0')}/${String(parts[1]).padStart(2, '0')}/${y}`;
    }
    const parsed = new Date(str);
    if (!isNaN(parsed.getTime())) {
      const d = String(parsed.getDate()).padStart(2, '0');
      const m = String(parsed.getMonth() + 1).padStart(2, '0');
      return `${d}/${m}/${parsed.getFullYear()}`;
    }
    return str;
  }
  return '-';
}

// Display Date Formatter yang rapi untuk antarmuka web (e.g. "04 Nov 2026")
function formatCrosellingDisplayDate(pd) {
  if (!pd) return '-';
  const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  let dObj = null;

  if (pd instanceof Date && !isNaN(pd.getTime())) {
    dObj = pd;
  } else if (typeof pd === 'number') {
    if (typeof XLSX !== 'undefined' && XLSX.SSF && XLSX.SSF.parse_date_code) {
      const d = XLSX.SSF.parse_date_code(pd);
      if (d) {
        return `${String(d.d).padStart(2, '0')} ${months[(d.m - 1) % 12] || 'Jan'} ${d.y}`;
      }
    }
  } else if (typeof pd === 'string') {
    const trimmed = pd.trim();
    if (/[a-zA-Z]{3}\s+[a-zA-Z]{3}\s+\d{1,2}\s+\d{4}/.test(trimmed)) {
      const parsed = new Date(trimmed);
      if (!isNaN(parsed.getTime())) dObj = parsed;
    } else if (/^\d{4}-\d{2}-\d{2}/.test(trimmed)) {
      const parts = trimmed.split('T')[0].split(' ')[0].split('-');
      const y = parseInt(parts[0], 10);
      const m = parseInt(parts[1], 10);
      const day = parseInt(parts[2], 10);
      if (!isNaN(day) && !isNaN(m) && m >= 1 && m <= 12) {
        return `${String(day).padStart(2, '0')} ${months[m - 1]} ${y}`;
      }
    } else {
      const parts = trimmed.split(/[\/\-]/);
      if (parts.length >= 3) {
        const day = parseInt(parts[0], 10);
        const m = parseInt(parts[1], 10);
        let y = parts[2].trim().split(' ')[0];
        if (y.length === 2) y = '20' + y;
        if (!isNaN(day) && !isNaN(m) && m >= 1 && m <= 12) {
          return `${String(day).padStart(2, '0')} ${months[m - 1]} ${y}`;
        }
      }
      const parsed = new Date(trimmed);
      if (!isNaN(parsed.getTime())) dObj = parsed;
    }
  }

  if (dObj) {
    return `${String(dObj.getDate()).padStart(2, '0')} ${months[dObj.getMonth()]} ${dObj.getFullYear()}`;
  }
  return formatCrosellingDate(pd);
}

// ==========================================================================
// INDEXEDDB ENGINE: BROWSER PERSISTENT STORAGE FOR EXCEL FILES
// ==========================================================================
const GM_DB_NAME = 'GadgetMartReportDB';
const GM_DB_VERSION = 1;
const GM_STORE_NAME = 'uploaded_files';

function openReportDB() {
  return new Promise((resolve) => {
    if (typeof window === 'undefined' || !window.indexedDB) {
      resolve(null);
      return;
    }
    const req = window.indexedDB.open(GM_DB_NAME, GM_DB_VERSION);
    req.onupgradeneeded = (e) => {
      const db = e.target.result;
      if (!db.objectStoreNames.contains(GM_STORE_NAME)) {
        db.createObjectStore(GM_STORE_NAME);
      }
    };
    req.onsuccess = () => resolve(req.result);
    req.onerror = () => {
      console.warn('IndexedDB gagal dibuka:', req.error);
      resolve(null);
    };
  });
}

async function saveFileToIndexedDB(key, arrayBuffer) {
  try {
    const db = await openReportDB();
    if (!db) return false;
    return new Promise((resolve) => {
      const tx = db.transaction(GM_STORE_NAME, 'readwrite');
      const store = tx.objectStore(GM_STORE_NAME);
      store.put(arrayBuffer, key);
      tx.oncomplete = () => resolve(true);
      tx.onerror = () => resolve(false);
    });
  } catch (e) {
    console.warn('saveFileToIndexedDB error:', e);
    return false;
  }
}

async function getFileFromIndexedDB(key) {
  try {
    const db = await openReportDB();
    if (!db) return null;
    return new Promise((resolve) => {
      const tx = db.transaction(GM_STORE_NAME, 'readonly');
      const store = tx.objectStore(GM_STORE_NAME);
      const req = store.get(key);
      req.onsuccess = () => resolve(req.result || null);
      req.onerror = () => resolve(null);
    });
  } catch (e) {
    console.warn('getFileFromIndexedDB error:', e);
    return null;
  }
}

async function clearFileFromIndexedDB(key) {
  try {
    const db = await openReportDB();
    if (!db) return;
    const tx = db.transaction(GM_STORE_NAME, 'readwrite');
    tx.objectStore(GM_STORE_NAME).delete(key);
  } catch (e) {}
}

function getFormattedTimestamp(date = new Date()) {
  const pad = (n) => String(n).padStart(2, '0');
  const d = pad(date.getDate());
  const m = pad(date.getMonth() + 1);
  const y = date.getFullYear();
  const hr = pad(date.getHours());
  const min = pad(date.getMinutes());
  return `${d}/${m}/${y} ${hr}:${min} WITA`;
}

function updateTurnoverIndicator(text) {
  const el1 = document.getElementById('turnoverUpdateText');
  if (el1) el1.innerText = text;
  const el2 = document.getElementById('turnoverBannerText');
  if (el2) el2.innerText = text;
}

async function resetTurnoverToDefault() {
  if (confirm("Apakah Anda yakin ingin menghapus file turnover yang diunggah dan kembali ke data default sistem?")) {
    try {
      await fetch('/api/get-excel?type=turnover', { method: 'DELETE' });
    } catch(e) {}
    await clearFileFromIndexedDB('turnover_file');
    localStorage.removeItem('gadgetmart_turnover_timestamp');
    localStorage.removeItem('gadgetmart_turnover_is_custom');
    alert("File turnover kustom telah dihapus dari database & browser. Halaman akan dimuat ulang dengan data default sistem.");
    window.location.reload();
  }
}

// MATCH ALL SOSMED SALES EMPLOYEE CODES (BOTH "BJM.SOS.0" AND "BJM.SOS.K.0")
function isSosmedSalesCode(empStr, remStr = '', cabStr = '') {
  const emp = String(empStr || '').trim().toLowerCase();
  const rem = String(remStr || '').trim().toLowerCase();
  const cab = String(cabStr || '').trim().toLowerCase();

  // All sales employee codes starting with "bjm.sos" (both bjm.sos.0 and bjm.sos.k.0)
  if (emp.startsWith('bjm.sos')) return true;
  if (/bjm\.sos(?:\.k)?\./i.test(emp)) return true;
  if (emp.includes('bjm.sos')) return true;

  // Check remarks and sales cabang if emp is empty
  if (/bjm\.sos(?:\.k)?\./i.test(rem) || rem.includes('bjm.sos')) return true;
  if (/bjm\.sos(?:\.k)?\./i.test(cab) || cab.includes('bjm.sos')) return true;

  return false;
}

// Validasi ketat kode sales item faktur: harus benar-benar diinput dengan KODE SALES SOSMED (BJM.SOS)
// Catatan: Jika kode salesnya FL. (Floor/Toko) atau SC. (Sales Counter Toko), meskipun di Remarks ada tulisan 'sosmed',
// item tersebut TETAP BELUM TERINPUT SOSMED di SAP kasir!
function isItemInputSosmed(row) {
  if (!row) return false;
  const schl = String(row['SC/HL Code'] || '').trim();
  const slp = String(row['SlpName'] || row['Sales Employee Name'] || '').trim();

  if (/^bjm\.sos/i.test(schl) || /bjm\.sos(?:\.k)?\./i.test(schl)) return true;
  if (/^bjm\.sos/i.test(slp) || /bjm\.sos(?:\.k)?\./i.test(slp)) return true;

  return false;
}

// Barang/Layanan yang bebas dari kewajiban input sosmed:
// 1. TAS GADGETMART & KANTONG BELANJA (semua varian ukuran: 25x25, 30x40, tas spunbond, paper bag, kantong plastik)
// 2. GMART CARE / PROTECTION PLAN & JASA SERVICE (garansi tambahan / perlindungan unit)
// Jika customer beli HP + Gmart Care + Tas Gadgetmart, dan HP-nya sudah sosmed, faktur tetap dihitung 100% SUDAH SOSMED
function isItemExemptFromSosmed(row) {
  if (!row) return false;
  const desc = String(row['Dscription'] || row['Item/Service Description'] || row['Item Name'] || row['Nama Barang'] || '').trim().toUpperCase();
  const code = String(row['Item No.'] || row['Item Code'] || row['ItemCode'] || '').trim().toUpperCase();

  // 1. Tas Gadgetmart, Kantong Belanja, Paper Bag, Spunbond
  if (
    desc.includes('TAS GADGETMART') || 
    desc.includes('TAS GADGET MART') || 
    desc.includes('TAS GMART') ||
    desc.includes('TAS SPUNBOND') ||
    desc.includes('PAPER BAG') ||
    desc.includes('PAPERBAG') ||
    desc.includes('KANTONG GADGETMART') ||
    desc.includes('KANTONG PLASTIK') ||
    desc.includes('TAS 25X25') || 
    desc.includes('TAS 25 X 25') || 
    desc.includes('KANTONG 25X25') ||
    desc.includes('KANTONG 25 X 25') ||
    ((code.includes('TAS') || desc.includes('TAS') || code.includes('KANTONG') || desc.includes('KANTONG')) && 
     (code.includes('25X25') || desc.includes('25X25') || desc.includes('25 X 25') || code.includes('30X40') || desc.includes('30X40')))
  ) {
    return true;
  }

  // 2. Gmart Care, G-Mart Care, Protection Plan, Jasa Service
  if (
    desc.includes('GMART CARE') ||
    desc.includes('GMARTCARE') ||
    desc.includes('G-MART CARE') ||
    desc.includes('GMART-CARE') ||
    code.includes('GMARTCARE') ||
    code.includes('GMART-CARE') ||
    code.includes('G-CARE') ||
    desc.startsWith('JASA SERVICE') ||
    desc.includes('PROTECTION PLAN') ||
    desc.includes('GARANSI TAMBAHAN')
  ) {
    return true;
  }

  return false;
}

// Helper untuk memilih sheet transaksi turnover yang tepat (misal TARIKKAN pada file KPI SOSMED)
function resolveTurnoverSheet(workbook) {
  if (workbook.SheetNames.includes('TARIKKAN')) return workbook.Sheets['TARIKKAN'];
  if (workbook.SheetNames.includes('Sheet1')) return workbook.Sheets['Sheet1'];
  return workbook.Sheets[workbook.SheetNames[0]];
}

// Helper untuk membaca data turnover secara cepat & hemat memori (mencegah crash/OOM peramban pada file >50MB)
function readTurnoverJsonFromBuffer(arrayBuffer) {
  let targetSheetName = 'TARIKKAN';
  try {
    const metaWb = XLSX.read(arrayBuffer, { type: 'array', bookSheets: true });
    if (metaWb && Array.isArray(metaWb.SheetNames) && metaWb.SheetNames.length > 0) {
      if (metaWb.SheetNames.includes('TARIKKAN')) targetSheetName = 'TARIKKAN';
      else if (metaWb.SheetNames.includes('Sheet1')) targetSheetName = 'Sheet1';
      else targetSheetName = metaWb.SheetNames[0];
    }
  } catch (e) {
    console.warn('Meta read error:', e);
  }

  try {
    const wb = XLSX.read(arrayBuffer, {
      type: 'array',
      sheets: [targetSheetName],
      cellFormula: false,
      cellHTML: false,
      cellText: false
    });
    const sheet = wb.Sheets[targetSheetName];
    if (sheet) return XLSX.utils.sheet_to_json(sheet);
  } catch (err) {
    console.warn('Optimized read failed, fallback to standard read:', err);
  }

  const standardWb = XLSX.read(arrayBuffer, { type: 'array' });
  const sheet = resolveTurnoverSheet(standardWb);
  return XLSX.utils.sheet_to_json(sheet);
}

// Helper untuk mendeteksi bulan dan tahun aktif dari data turnover secara otomatis
function autoDetectTurnoverMonth(rows) {
  if (!rows || rows.length === 0) return null;
  const monthCounts = {};
  const yearCounts = {};
  const sample = rows.slice(0, 1000);
  for (const r of sample) {
    const raw = r['Posting Date'];
    if (!raw) continue;
    let m = null, y = null;
    if (typeof raw === 'number') {
      const d = XLSX.SSF.parse_date_code(raw);
      if (d) {
        if (d.m >= 1 && d.m <= 12) {
          m = d.m;
        }
        y = d.y || 2026;
      }
    } else if (typeof raw === 'string') {
      const p = raw.split(/[\/\-]/);
      if (p.length >= 3) {
        const p1 = parseInt(p[0], 10);
        const p2 = parseInt(p[1], 10);
        const p3 = parseInt(p[2], 10);
        y = p3 > 1000 ? p3 : (p1 > 1000 ? p1 : 2026);
        if (p1 > 12) m = p2;
        else if (p2 > 12) m = p1;
        else m = p2;
      }
    }
    if (m && m >= 1 && m <= 12) {
      monthCounts[m] = (monthCounts[m] || 0) + 1;
      if (y) yearCounts[y] = (yearCounts[y] || 0) + 1;
    }
  }

  let dominantMonth = null;
  let maxCount = 0;
  for (const [m, cnt] of Object.entries(monthCounts)) {
    if (cnt > maxCount) {
      maxCount = cnt;
      dominantMonth = parseInt(m, 10);
    }
  }

  let dominantYear = 2026;
  let maxYearCount = 0;
  for (const [y, cnt] of Object.entries(yearCounts)) {
    if (cnt > maxYearCount) {
      maxYearCount = cnt;
      dominantYear = parseInt(y, 10);
    }
  }

  return dominantMonth ? { month: dominantMonth, year: dominantYear } : null;
}

// 2. PARSER ENGINE FOR turnover.xlsx (Achievement DPP)
function parseTurnoverBuffer(arrayBuffer) {
  try {
    const jsonData = readTurnoverJsonFromBuffer(arrayBuffer);

    if (!jsonData || jsonData.length === 0) return;
    rawTurnoverRows = jsonData;
    console.log(`turnover.xlsx loaded: ${jsonData.length} rows`);

    const detected = autoDetectTurnoverMonth(jsonData);
    if (detected) {
      activeMonth = detected.month;
      activeYear = detected.year;
      daysInMonth = new Date(activeYear, activeMonth, 0).getDate();
      console.log(`📅 Periode turnover terdeteksi otomatis: Bulan ${activeMonth}, Tahun ${activeYear} (${daysInMonth} hari)`);
      const dashSel = document.getElementById('dashFilterMonth');
      if (dashSel) {
        dashSel.value = String(activeMonth);
      }
    }

    processAllReports();
    updateDatabaseStatus();
  } catch (err) {
    console.error("Gagal membaca turnover.xlsx:", err);
  }
}

// PARSER ENGINE FOR Google Sheets / Croselling (AR & WhatsApp Customer Search)
function parseCrosellingBuffer(arrayBuffer) {
  try {
    const workbook = XLSX.read(arrayBuffer, { type: 'array' });
    const sheetName = workbook.SheetNames[0];
    const sheet = workbook.Sheets[sheetName];
    const jsonData = XLSX.utils.sheet_to_json(sheet);

    if (!jsonData || jsonData.length === 0) return;
    rawCrosellingRows = jsonData;
    console.log(`Google Sheets croselling loaded: ${jsonData.length} rows`);
    const pill = document.getElementById('crosellingStatusPill');
    if (pill) {
      pill.innerHTML = `<span>📁 Data Source: Google Sheets (${jsonData.length.toLocaleString('id-ID')} Baris Data - Ada No WhatsApp)</span>`;
    }
    updateDatabaseStatus();
    if (typeof rawKeepRows !== 'undefined' && rawKeepRows.length > 0 && typeof runARMissingSosmedAudit === 'function') {
      runARMissingSosmedAudit();
    }
    // Auto-recalculate Report 2 Cross-Selling once Google Sheets / Croselling data is ready
    if (typeof rawTurnoverRows !== 'undefined' && rawTurnoverRows.length > 0 && typeof processAllReports === 'function') {
      processAllReports();
    }
  } catch (err) {
    console.error("Gagal membaca Google Sheets croselling:", err);
  }
}

function updateDatabaseStatus() {
  const title = document.getElementById('fileStatusTitle');
  const sub = document.getElementById('fileStatusSub');
  if (!title || !sub) return;

  const tCount = rawTurnoverRows.length;
  const cCount = rawCrosellingRows.length;

  if (tCount > 0 && cCount > 0) {
    title.innerText = `Dual Engine Siap: turnover.xlsx (${tCount.toLocaleString('id-ID')} Baris) & Google Sheets (${cCount.toLocaleString('id-ID')} Baris)`;
    sub.innerHTML = `✅ <strong>turnover.xlsx</strong> aktif untuk Report 1 & 2 (DPP) &bull; ✅ <strong>Google Sheets</strong> aktif untuk Cek AR & No. WhatsApp!`;
  } else if (tCount > 0) {
    title.innerText = `turnover.xlsx Dimuat (${tCount.toLocaleString('id-ID')} Baris Data)`;
    sub.innerHTML = `Report 1 & 2 Achievement terhitung menggunakan Nilai DPP. Menunggu data Google Sheets...`;
  } else if (cCount > 0) {
    title.innerText = `Google Sheets Dimuat (${cCount.toLocaleString('id-ID')} Baris Data)`;
    sub.innerHTML = `Database AR & WhatsApp siap digunakan untuk pencarian.`;
  }
}

// SMART FILE UPLOAD HANDLER (WITH INDEXEDDB PERSISTENCE & LIVE INDICATOR)
async function parseExcelFile(arrayBuffer, fileName = '') {
  try {
    const jsonData = readTurnoverJsonFromBuffer(arrayBuffer);

    if (!jsonData || jsonData.length === 0) {
      alert("File Excel kosong atau tidak memiliki data.");
      return;
    }

    const firstRow = jsonData[0] || {};
    const hasWA = 'No HP Customer' in firstRow || 'SC/HL Code' in firstRow || fileName.toLowerCase().includes('croselling') || fileName.toLowerCase().includes('sheet');
    const hasDPP = 'DPP' in firstRow || fileName.toLowerCase().includes('turnover');
    const updateTs = getFormattedTimestamp();

    if (hasWA && !hasDPP) {
      rawCrosellingRows = jsonData;
      await saveFileToIndexedDB('croselling_file', arrayBuffer);
      localStorage.setItem('gadgetmart_croselling_timestamp', updateTs);
      saveExcelToServer(arrayBuffer, 'croselling');
      alert(`Berhasil mengimpor Data Google Sheets (${jsonData.length.toLocaleString('id-ID')} baris data)!\nDatabase AR & WhatsApp telah diperbarui dan tetap tersimpan saat refresh.`);
      switchTab(3);
    } else if (hasDPP) {
      rawTurnoverRows = jsonData;
      await saveFileToIndexedDB('turnover_file', arrayBuffer);
      localStorage.setItem('gadgetmart_turnover_timestamp', updateTs);
      localStorage.setItem('gadgetmart_turnover_is_custom', 'true');
      updateTurnoverIndicator('Database Turnover Realtime (MySQL)');
      saveExcelToServer(arrayBuffer, 'turnover');
      processAllReports();
      alert(`Berhasil mengimpor turnover.xlsx (${jsonData.length.toLocaleString('id-ID')} baris data)!\nDatabase turnover realtime aktif.`);
      switchTab(2);
    } else {
      // Default: check if it has No HP
      if ('No HP Customer' in firstRow) {
        rawCrosellingRows = jsonData;
        await saveFileToIndexedDB('croselling_file', arrayBuffer);
        localStorage.setItem('gadgetmart_croselling_timestamp', updateTs);
        saveExcelToServer(arrayBuffer, 'croselling');
        switchTab(3);
      } else {
        rawTurnoverRows = jsonData;
        await saveFileToIndexedDB('turnover_file', arrayBuffer);
        localStorage.setItem('gadgetmart_turnover_timestamp', updateTs);
        localStorage.setItem('gadgetmart_turnover_is_custom', 'true');
        updateTurnoverIndicator('Database Turnover Realtime (MySQL)');
        saveExcelToServer(arrayBuffer, 'turnover');
        processAllReports();
        switchTab(2);
      }
    }
    updateDatabaseStatus();
  } catch (err) {
    console.error("Gagal membaca Excel:", err);
    alert("Gagal membaca file Excel. Pastikan format file valid.");
  }
}

// 3. CORE PROCESSING (REPORT 1 & REPORT 2)
function processAllReports() {
  if (!rawTurnoverRows || rawTurnoverRows.length === 0) return;

  const masterList = getMasterSales();
  // Urutkan: Karyawan terlebih dahulu, kemudian Internship
  const activePICs = masterList
    .filter(m => m.active)
    .sort((a, b) => {
      const levelA = (a.level || 'Karyawan').trim().toLowerCase();
      const levelB = (b.level || 'Karyawan').trim().toLowerCase();
      if (levelA !== levelB) {
        return levelA === 'karyawan' ? -1 : 1;
      }
      return 0;
    })
    .map(m => m.name);

  // Initialize Report 1 Matrix (Day 1..31)
  parsedDailyMatrix = {};
  for (let day = 1; day <= daysInMonth; day++) {
    const dayStr = String(day).padStart(2, '0');
    const monthStr = String(activeMonth).padStart(2, '0');
    const dateStr = `${dayStr}/${monthStr}/${activeYear}`;

    let weekLabel = 'WEEK 1';
    if (day >= 8 && day <= 14) weekLabel = 'WEEK 2';
    else if (day >= 15 && day <= 21) weekLabel = 'WEEK 3';
    else if (day >= 22 && day <= 28) weekLabel = 'WEEK 4';
    else if (day >= 29) weekLabel = 'WEEK 5';

    parsedDailyMatrix[day] = {
      day,
      dateStr,
      weekLabel,
      sales: {},
      totalDay: 0,
      avg: 0
    };

    activePICs.forEach(pic => {
      parsedDailyMatrix[day].sales[pic] = 0;
    });
  }

  // Aggregate stats per PIC for Report 2
  const picStats = {};
  activePICs.forEach(pic => {
    const m = masterList.find(x => x.name === pic);
    const target = m ? getSalesTargetForMonth(m.code, activeMonth, activeYear, m.target, m.name) : 867261886;
    picStats[pic] = {
      name: pic,
      target: target,
      pencapaian: 0,
      targetGP: Math.round(target * 0.05),
      acvGP: 0,
      gadgetCount: 0,
      crossCount: 0
    };
  });

  const docTransactions = {};
  let maxActiveDay = 1;
  let totalSosmedAchieve = 0;
  let totalSosmedGP = 0;

  // Pre-index rawCrosellingRows by Document Number for fast auto-lookup of Gadget & Aksesoris items
  const crosellingDocMap = new Map();
  if (Array.isArray(rawCrosellingRows) && rawCrosellingRows.length > 0) {
    rawCrosellingRows.forEach(crow => {
      const cdoc = String(crow['Document Number'] || crow['document_number'] || '').trim().replace(/\D/g, '');
      if (!cdoc) return;
      if (!crosellingDocMap.has(cdoc)) {
        crosellingDocMap.set(cdoc, []);
      }
      crosellingDocMap.get(cdoc).push(crow);
    });
  }

  for (const row of rawTurnoverRows) {
    const emp = String(row['Sales Employee Name'] || '');
    const rem = String(row['Remarks'] || '');
    const cab = String(row['SalesCabang'] || '');

    // Check if transaction belongs to Sosmed (matches all codes starting with bjm.sos, including bjm.sos.0 and bjm.sos.k.0)
    const isSos = isSosmedSalesCode(emp, rem, cab);
    if (!isSos) continue;

    // Resolve date with inverted US-locale fix
    const day = resolvePostingDay(row['Posting Date']);
    if (day >= 1 && day <= daysInMonth) {
      if (day > maxActiveDay) maxActiveDay = day;
    }

    // Amounts
    const dpp = Number(row['DPP']) || 0;
    const total = Number(row['Total']) || 0;
    // GP: Gunakan kolom 'FIX' jika tersedia (karena di Excel kolom FIX = GrossProfit + Cashback - Admin Kredit - Admin Marketplace),
    // jika kolom 'FIX' tidak ada (misal file turnover mentah standar), gunakan 'GrossProfit'.
    const fixVal = (row['FIX'] !== undefined && row['FIX'] !== '') ? Number(row['FIX']) : NaN;
    const rawGP = Number(row['GrossProfit']) || 0;
    const gp = !isNaN(fixVal) ? fixVal : rawGP;
    const amount = currentCalculationMode === 'DPP' ? dpp : total;

    // Accumulate total division sosmed achievement
    totalSosmedAchieve += amount;
    totalSosmedGP += gp;

    // Identify sales PIC
    let matchedPIC = null;
    const empUpper = emp.toUpperCase();
    const remUpper = rem.toUpperCase();
    const cabUpper = cab.toUpperCase();

    for (const m of masterList) {
      const codeUpper = String(m.code || '').toUpperCase();
      const nameUpper = String(m.name || '').toUpperCase();
      const nikUpper = String(m.nik || '').toUpperCase();

      const numMatch = codeUpper.match(/\d+/);
      const codeNum = numMatch ? parseInt(numMatch[0], 10) : null;
      const sosmedAlias = codeNum !== null ? `SOSMED ${codeNum}` : null;
      const sosmedPad = codeNum !== null ? `SOSMED ${String(codeNum).padStart(3, '0')}` : null;

      if (
        (codeUpper && (empUpper.includes(codeUpper) || remUpper.includes(codeUpper) || cabUpper.includes(codeUpper))) ||
        (nikUpper && (empUpper.includes(nikUpper) || remUpper.includes(nikUpper) || cabUpper.includes(nikUpper))) ||
        (sosmedAlias && (empUpper.includes(sosmedAlias) || remUpper.includes(sosmedAlias) || cabUpper.includes(sosmedAlias))) ||
        (sosmedPad && (empUpper.includes(sosmedPad) || remUpper.includes(sosmedPad) || cabUpper.includes(sosmedPad))) ||
        (nameUpper && nameUpper.length >= 3 && (empUpper.includes(nameUpper) || remUpper.includes(nameUpper) || cabUpper.includes(nameUpper)))
      ) {
        matchedPIC = m.name;
        break;
      }
    }

    // Accumulate individual PIC stats if matched and active
    if (matchedPIC && activePICs.includes(matchedPIC)) {
      if (parsedDailyMatrix[day]) {
        parsedDailyMatrix[day].sales[matchedPIC] += amount;
      }
      picStats[matchedPIC].pencapaian += amount;
      picStats[matchedPIC].acvGP += gp;
    }

    // Grouping for Cross-selling calculation (by Document Number)
    const docNo = row['Document Number'];
    if (docNo) {
      const cleanDoc = String(docNo).trim().replace(/\D/g, '');
      const docKey = cleanDoc || String(docNo).trim();

      if (!docTransactions[docKey]) {
        docTransactions[docKey] = {
          pic: matchedPIC || null,
          gadgetPics: new Set(),
          accPics: new Set(),
          allPics: new Set(),
          accTotal: 0,
          hasGadget: false,
          hasCross: false,
          evaluatedFromCrosselling: false
        };
      }
      if (matchedPIC) {
        if (!docTransactions[docKey].pic) {
          docTransactions[docKey].pic = matchedPIC;
        }
        docTransactions[docKey].allPics.add(matchedPIC);
      }

      // Mode 1: Jika turnover row sudah memiliki kolom 'Group Name' (misal file turnover mentah Excel)
      const itemDesc = String(row['Item/Service Description'] || '');
      const grpRaw = String(row['Group Name'] || '').trim().toUpperCase();
      let grp = grpRaw.slice(0, 3);
      if (itemDesc.startsWith('TM ')) grp = 'X';
      else if (itemDesc.startsWith('GMART CARE') || itemDesc.startsWith('JASA SERVICE T') || itemDesc.startsWith('JASA SERVICE FLEX T')) grp = 'ACC';

      if (grp === 'GAD') {
        docTransactions[docKey].hasGadget = true;
        if (matchedPIC) {
          docTransactions[docKey].gadgetPics.add(matchedPIC);
          docTransactions[docKey].pic = matchedPIC;
        }
      } else if (grp === 'ACC') {
        docTransactions[docKey].accTotal += total;
        if (matchedPIC) {
          docTransactions[docKey].accPics.add(matchedPIC);
        }
      } else if (!docTransactions[docKey].evaluatedFromCrosselling && crosellingDocMap.has(cleanDoc)) {
        // Mode 2: Auto-lookup ke data CROSSELLING jika kolom Group Name tidak ada pada data turnover (misal sumber SQL)
        docTransactions[docKey].evaluatedFromCrosselling = true;
        const cItems = crosellingDocMap.get(cleanDoc);
        cItems.forEach(it => {
          const itDesc = String(it['Dscription'] || it['Item/Service Description'] || it['ItemCode'] || it['dscription'] || '').trim().toUpperCase();
          const itGrp = String(it['ItmsGrpNam'] || it['Group Name'] || it['Group'] || '').trim().toUpperCase();
          const itPrice = Number(it['Harga Jual'] || it['Total'] || it['harga_jual'] || 0);

          if (itDesc.startsWith('TM ')) return; // Tebus Murah diabaikan

          const isGadget = isHandphoneProduct(it) || itGrp.startsWith('GAD') || itGrp.includes('GADGET') || itGrp.includes('HANDPHONE') || itGrp.includes('SMARTPHONE');
          const isAcc = itGrp.startsWith('ACC') || itGrp.includes('ACCES') || itDesc.startsWith('GMART CARE') || itDesc.startsWith('JASA SERVICE');

          if (isGadget) {
            docTransactions[docKey].hasGadget = true;
            if (matchedPIC) {
              docTransactions[docKey].gadgetPics.add(matchedPIC);
              docTransactions[docKey].pic = matchedPIC;
            }
          } else if (isAcc || (!isGadget && !isItemExemptFromSosmed(it))) {
            docTransactions[docKey].accTotal += itPrice;
            if (matchedPIC) {
              docTransactions[docKey].accPics.add(matchedPIC);
            }
          }
        });
      }
    }
  }

  // Calculate Cross-Selling Counts from Document groups
  // Rumus Standar Excel: JLH CROSS >50K adalah akumulasi Total Aksesoris dalam satu faktur/nota > 50.000
  let totalSosmedGadget = 0;
  let totalSosmedCross = 0;
  for (const doc in docTransactions) {
    const item = docTransactions[doc];
    if (item.hasGadget) {
      totalSosmedGadget++;
      const isCross = item.accTotal > 50000;
      item.hasCross = isCross;
      if (isCross) {
        totalSosmedCross++;
      }

      // Pastikan gadgetPics memiliki PIC jika doc memiliki pic/allPics
      const targetGadgetPics = item.gadgetPics.size > 0 
        ? item.gadgetPics 
        : (item.pic ? new Set([item.pic]) : (item.allPics || new Set()));

      // Hitung Gadget per PIC
      targetGadgetPics.forEach(pic => {
        if (picStats[pic]) picStats[pic].gadgetCount++;
      });

      // Hitung Cross (>50K) per PIC
      if (isCross) {
        const targetAccPics = item.accPics.size > 0 ? item.accPics : targetGadgetPics;
        targetAccPics.forEach(pic => {
          if (picStats[pic]) picStats[pic].crossCount++;
        });
      }
    }
  }

  // Calculate day total and AVG for Report 1 strictly based on active PIC sales day-by-day
  let grandActiveAchieve = 0;
  let grandActiveGP = 0;
  activePICs.forEach(pic => {
    grandActiveAchieve += (picStats[pic] ? picStats[pic].pencapaian : 0);
    grandActiveGP += (picStats[pic] ? picStats[pic].acvGP : 0);
  });

  for (let day = 1; day <= daysInMonth; day++) {
    let daySum = 0;
    activePICs.forEach(pic => {
      daySum += (parsedDailyMatrix[day].sales[pic] || 0);
    });
    parsedDailyMatrix[day].totalDay = daySum;
    parsedDailyMatrix[day].avg = activePICs.length > 0 ? Math.round(daySum / activePICs.length) : 0;
  }

  // Calculate Timegone based on max active day (e.g. 13 / 31 = 42%)
  lastActiveDay = maxActiveDay > 0 ? maxActiveDay : 13;
  timegonePct = Math.round((lastActiveDay / daysInMonth) * 100);

  // Save for global usage in dashboard & leaderboard
  lastProcessedPicStats = picStats;
  lastActivePICs = activePICs;
  lastDocTransactions = docTransactions;
  lastTotalSosmedAchieve = grandActiveAchieve > 0 ? grandActiveAchieve : totalSosmedAchieve;
  lastTotalSosmedGP = grandActiveGP !== 0 ? grandActiveGP : totalSosmedGP;
  lastTotalSosmedGadget = totalSosmedGadget;
  lastTotalSosmedCross = totalSosmedCross;

  // Render all views
  renderReport1Table(activePICs);
  renderReport2Tables(picStats, activePICs);
  updateExecutiveKPICards(picStats, activePICs);
  populateDashboardFilterDropdowns();
  applyDashboardFilters();
  renderSpeedometerGauges(picStats, activePICs);
  renderMonthToMonthCharts();
  renderSalesLeaderboard(currentLeaderboardSort);
  populateAdminPanel(masterList);
}

// 4. RENDER REPORT 1: DAILY MATRIX
function renderReport1Table(activePICs) {
  const theadRow = document.getElementById('matrixHeaderRow');
  const tbody = document.getElementById('matrixTableBody');
  const tfoot = document.getElementById('matrixTableFoot');

  const titleEl = document.getElementById('report1MainTitle');
  if (titleEl) {
    const monthNames = ['', 'JANUARI', 'FEBRUARI', 'MARET', 'APRIL', 'MEI', 'JUNI', 'JULI', 'AGUSTUS', 'SEPTEMBER', 'OKTOBER', 'NOVEMBER', 'DESEMBER'];
    const mStr = monthNames[Number(activeMonth)] || String(activeMonth).toUpperCase();
    titleEl.innerText = `REPORT 1: DAILY ACHIEVEMENT SOSMED ${mStr} ${activeYear}`;
  }

  const masterList = getMasterSales();
  let headerHtml = `<th class="col-sticky col-date">TANGGAL</th>`;
  activePICs.forEach(pic => {
    const emp = masterList.find(x => x.name === pic);
    const isIntern = emp && (emp.level || '').toLowerCase() === 'internship';
    const badge = isIntern 
      ? ` <span class="matrix-intern-badge">INTERNSHIP</span>` 
      : '';
    headerHtml += `<th class="col-pic"><div class="matrix-pic-head"><span class="pic-name">${pic}</span>${badge}</div></th>`;
  });
  headerHtml += `<th class="col-achieve">ACHIEVE DAY</th><th class="col-week">WEEK</th><th class="col-avg">AVG</th>`;
  theadRow.innerHTML = headerHtml;

  tbody.innerHTML = '';
  const colTotals = {};
  activePICs.forEach(pic => colTotals[pic] = 0);
  let grandTotalAchieve = 0;

  for (let day = 1; day <= daysInMonth; day++) {
    const row = parsedDailyMatrix[day];
    const tr = document.createElement('tr');
    tr.id = `row-date-${day}`;
    const isToday = day === lastActiveDay;
    if (isToday) tr.classList.add('row-today');

    let trHtml = `<td class="col-sticky">
      <div class="date-cell-inner">
        <span class="date-text">${row.dateStr}</span>
        ${isToday ? '<span class="today-tag" title="Tanggal Berjalan">HARI INI</span>' : ''}
      </div>
    </td>`;

    let daySum = 0;
    activePICs.forEach(pic => {
      const val = row.sales[pic] || 0;
      daySum += val;
      colTotals[pic] += val;
      const isZero = val === 0;
      const valDisplay = isZero ? '<span class="val-dash">-</span>' : formatRupiah(val);
      const valClass = isZero ? 'cell-zero' : 'cell-value';
      trHtml += `<td class="${valClass}">${valDisplay}</td>`;
    });

    row.totalDay = daySum;
    row.avg = activePICs.length > 0 ? Math.round(daySum / activePICs.length) : 0;
    grandTotalAchieve += daySum;

    const isTotalZero = daySum === 0;
    const totalDisplay = isTotalZero ? '<span class="val-dash">-</span>' : formatRupiah(daySum);
    const achieveClass = isTotalZero ? 'cell-zero' : 'font-bold';
    trHtml += `<td class="col-achieve ${achieveClass}">${totalDisplay}</td>`;
    trHtml += `<td class="col-week"><span class="week-pill">${row.weekLabel}</span></td>`;
    const isAvgZero = row.avg === 0;
    const avgDisplay = isAvgZero ? '<span class="val-dash">-</span>' : formatRupiah(row.avg);
    trHtml += `<td class="col-avg ${isAvgZero ? 'cell-zero' : ''}">${avgDisplay}</td>`;

    tr.innerHTML = trHtml;
    tbody.appendChild(tr);
  }

  // Footer: TOTAL, SISA, TARGET, PROGRESS
  let totalHtml = `<tr class="row-total"><td class="col-sticky"><span class="footer-label">TOTAL</span></td>`;
  let sisaHtml = `<tr class="row-sisa"><td class="col-sticky"><span class="footer-label">SISA</span></td>`;
  let targetHtml = `<tr class="row-target"><td class="col-sticky"><span class="footer-label">TARGET</span></td>`;
  let progressHtml = `<tr class="row-progress"><td class="col-sticky"><span class="footer-label">PROGRESS</span></td>`;

  let sumTarget = 0;
  activePICs.forEach(pic => {
    const m = masterList.find(x => x.name === pic);
    const target = m ? getSalesTargetForMonth(m.code, activeMonth, activeYear, m.target, m.name) : 867261886;
    sumTarget += target;
    const total = colTotals[pic];
    const sisa = total - target;
    const pct = target > 0 ? (total / target) * 100 : 0;
    const sisaClass = sisa >= 0 ? 'text-positive' : 'text-negative';

    totalHtml += `<td>${formatRupiah(total)}</td>`;
    sisaHtml += `<td class="${sisaClass}">${formatRupiah(sisa)}</td>`;
    targetHtml += `<td>${formatRupiah(target)}</td>`;
    progressHtml += `<td>
      <div class="progress-cell-inner">
        <span class="progress-val">${formatPercent(pct)}</span>
        <div class="mini-progress-track">
          <div class="mini-progress-bar" style="width:${Math.min(100, Math.max(0, Math.round(pct)))}%;"></div>
        </div>
      </div>
    </td>`;
  });

  const grandSisa = grandTotalAchieve - sumTarget;
  const grandPct = sumTarget > 0 ? (grandTotalAchieve / sumTarget) * 100 : 0;
  const grandSisaClass = grandSisa >= 0 ? 'text-positive' : 'text-negative';

  totalHtml += `<td class="col-achieve">${formatRupiah(grandTotalAchieve)}</td><td class="col-week text-center">-</td><td class="col-avg text-center">-</td></tr>`;
  sisaHtml += `<td class="col-achieve ${grandSisaClass}">${formatRupiah(grandSisa)}</td><td class="col-week text-center">-</td><td class="col-avg text-center">-</td></tr>`;
  targetHtml += `<td class="col-achieve">${formatRupiah(sumTarget)}</td><td class="col-week text-center">-</td><td class="col-avg text-center">-</td></tr>`;
  progressHtml += `<td class="col-achieve">
    <div class="progress-cell-inner">
      <span class="progress-val">${formatPercent(grandPct)}</span>
      <div class="mini-progress-track">
        <div class="mini-progress-bar" style="width:${Math.min(100, Math.max(0, Math.round(grandPct)))}%;"></div>
      </div>
    </div>
  </td><td class="col-week text-center">-</td><td class="col-avg text-center">-</td></tr>`;

  tfoot.innerHTML = totalHtml + sisaHtml + targetHtml + progressHtml;
}

// 5. RENDER REPORT 2: KPI SUMMARY & TIMEGONE
function renderReport2Tables(picStats, activePICs) {
  const elTgHeader = document.getElementById('timegoneHeaderTag');
  if (elTgHeader) elTgHeader.innerText = `${timegonePct}%`;
  const elTgBadge = document.getElementById('timegoneDayBadge');
  if (elTgBadge) elTgBadge.innerText = `Hari ke-${lastActiveDay} / ${daysInMonth}`;
  const elTgVal = document.getElementById('kpiTimegoneVal');
  if (elTgVal) elTgVal.innerText = `${timegonePct}%`;

  const summaryBody = document.getElementById('kpiSummaryBody');
  const summaryFoot = document.getElementById('kpiSummaryFoot');
  const crossBody = document.getElementById('kpiCrossBody');
  const crossFoot = document.getElementById('kpiCrossFoot');

  if (!summaryBody || !crossBody) return;

  summaryBody.innerHTML = '';
  crossBody.innerHTML = '';

  let sumTarget = 0, sumAch = 0, sumTargetGP = 0, sumAcvGP = 0;
  let sumGadget = 0, sumCross = 0;
  const tg = (typeof timegonePct === 'number' && timegonePct > 0) ? timegonePct : 100;

  activePICs.forEach(pic => {
    const s = picStats[pic];
    sumTarget += s.target;
    sumAch += s.pencapaian;
    sumTargetGP += s.targetGP;
    sumAcvGP += s.acvGP;
    sumGadget += s.gadgetCount;
    sumCross += s.crossCount;

    // Ratio & Status based on Excel formula:
    // Ratio = (Achievement% / Timegone%) * 100
    // If Ratio < 80% => ☠️, If Ratio < 90% => 💔, Else => 🖤

    // Omzet % and status
    const pctOmzet = s.target > 0 ? (s.pencapaian / s.target) * 100 : 0;
    const ratioOmzet = (pctOmzet / tg) * 100;
    const statusOmzet = ratioOmzet >= 90 ? '🖤' : (ratioOmzet >= 80 ? '💔' : '☠️');

    // GP % and status
    const pctGP = s.targetGP > 0 ? (s.acvGP / s.targetGP) * 100 : 0;
    const ratioGP = (pctGP / tg) * 100;
    const statusGP = ratioGP >= 90 ? '🖤' : (ratioGP >= 80 ? '💔' : '☠️');

    // Cross selling % (target ratio 1/3)
    const ratioActual = s.gadgetCount > 0 ? (s.crossCount / s.gadgetCount) : 0;
    const pctCross = Math.min(100, Math.round(ratioActual * 3 * 100));

    // Final Report % based on central KPI weights from /settings/karyawan ("satu gerbang")
    const wOmzet = (dynamicMatrixWeights.omzet || 35.0) / 100;
    const wGP = (dynamicMatrixWeights.gp || 35.0) / 100;
    const wCross = (dynamicMatrixWeights.cross_selling || 30.0) / 100;

    const omzetNorm = Math.min(100, Math.max(0, pctOmzet));
    const gpNorm = Math.min(100, Math.max(0, pctGP));
    const pctAkhir = (omzetNorm * wOmzet) + (gpNorm * wGP) + (pctCross * wCross);

    const ratioAkhir = (pctAkhir / tg) * 100;
    const statusAkhir = ratioAkhir >= 90 ? '🖤' : (ratioAkhir >= 80 ? '💔' : '☠️');

    // Attach calculated metrics directly to PIC stats object
    s.pctOmzet = Math.round(pctOmzet * 10) / 10;
    s.ratioOmzet = ratioOmzet;
    s.statusOmzet = statusOmzet;
    s.pctGP = Math.round(pctGP * 10) / 10;
    s.ratioGP = ratioGP;
    s.statusGP = statusGP;
    s.pctCross = pctCross;
    s.pctAkhir = Math.round(pctAkhir * 10) / 10;
    s.ratioAkhir = ratioAkhir;
    s.statusAkhir = statusAkhir;

    // Table 1 Row
    const tr1 = document.createElement('tr');
    tr1.innerHTML = `
      <td class="text-left font-bold">${pic}</td>
      <td>${formatRupiah(s.target)}</td>
      <td>${formatRupiah(s.pencapaian)}</td>
      <td class="font-bold">${formatPercent(pctOmzet)}</td>
      <td class="text-center status-icon-lg">${statusOmzet}</td>
      <td>${formatRupiah(s.targetGP)}</td>
      <td class="${s.acvGP < 0 ? 'text-crimson' : ''}">${formatRupiah(s.acvGP)}</td>
      <td class="font-bold">${formatPercent(pctGP)}</td>
      <td class="text-center status-icon-lg">${statusGP}</td>
    `;
    summaryBody.appendChild(tr1);

    // Table 2 Row
    const tr2 = document.createElement('tr');
    tr2.innerHTML = `
      <td class="text-left font-bold">${pic}</td>
      <td>${s.gadgetCount}</td>
      <td>${s.crossCount}</td>
      <td class="font-bold">${formatPercent(pctCross)}</td>
      <td class="font-bold">${formatPercent(pctAkhir)}</td>
      <td class="text-center status-icon-lg">${statusAkhir}</td>
      <td></td>
    `;
    crossBody.appendChild(tr2);
  });

  // Table 1 MANAJER Total Row
  // Use lastTotalSosmedAchieve and lastTotalSosmedGP which includes ALL sales employee codes starting with bjm.sos (both bjm.sos.0 and bjm.sos.k.0)
  const managerAchieve = (typeof lastTotalSosmedAchieve === 'number' && lastTotalSosmedAchieve > 0) ? lastTotalSosmedAchieve : sumAch;
  const managerGP = (typeof lastTotalSosmedGP === 'number' && lastTotalSosmedGP !== 0) ? lastTotalSosmedGP : sumAcvGP;
  const managerGadget = (typeof lastTotalSosmedGadget === 'number' && lastTotalSosmedGadget > 0) ? lastTotalSosmedGadget : sumGadget;
  const managerCross = (typeof lastTotalSosmedCross === 'number' && lastTotalSosmedCross > 0) ? lastTotalSosmedCross : sumCross;

  const totalPctOmzet = sumTarget > 0 ? (managerAchieve / sumTarget) * 100 : 0;
  const totalPctGP = sumTargetGP > 0 ? (managerGP / sumTargetGP) * 100 : 0;
  const ratioMgrOmzet = (totalPctOmzet / tg) * 100;
  const statusMgrOmzet = ratioMgrOmzet >= 90 ? '🖤' : (ratioMgrOmzet >= 80 ? '💔' : '☠️');
  const ratioMgrGP = (totalPctGP / tg) * 100;
  const statusMgrGP = ratioMgrGP >= 90 ? '🖤' : (ratioMgrGP >= 80 ? '💔' : '☠️');

  summaryFoot.innerHTML = `
    <tr class="row-manajer">
      <td class="text-left font-bold">MANAJER</td>
      <td>${formatRupiah(sumTarget)}</td>
      <td>${formatRupiah(managerAchieve)}</td>
      <td class="font-bold">${formatPercent(totalPctOmzet)}</td>
      <td class="text-center status-icon-lg">${statusMgrOmzet}</td>
      <td>${formatRupiah(sumTargetGP)}</td>
      <td>${formatRupiah(managerGP)}</td>
      <td class="font-bold">${formatPercent(totalPctGP)}</td>
      <td class="text-center status-icon-lg">${statusMgrGP}</td>
    </tr>
  `;

  // Table 2 MANAJER Total Row
  const totalRatio = managerGadget > 0 ? (managerCross / managerGadget) : 0;
  const totalPctCross = Math.min(100, Math.round(totalRatio * 3 * 100));
  const wOmzet = (dynamicMatrixWeights.omzet || 35.0) / 100;
  const wGP = (dynamicMatrixWeights.gp || 35.0) / 100;
  const wCross = (dynamicMatrixWeights.cross_selling || 30.0) / 100;
  const totalPctAkhir = (Math.min(100, Math.max(0, totalPctOmzet)) * wOmzet) + (Math.min(100, Math.max(0, totalPctGP)) * wGP) + (totalPctCross * wCross);
  const ratioMgrAkhir = (totalPctAkhir / tg) * 100;
  const statusMgrAkhir = ratioMgrAkhir >= 90 ? '🖤' : (ratioMgrAkhir >= 80 ? '💔' : '☠️');

  crossFoot.innerHTML = `
    <tr>
      <td class="text-left font-bold">MANAJER</td>
      <td>${managerGadget}</td>
      <td>${managerCross}</td>
      <td class="font-bold">${formatPercent(totalPctCross)}</td>
      <td class="font-bold">${formatPercent(totalPctAkhir)}</td>
      <td class="text-center status-icon-lg">${statusMgrAkhir}</td>
      <td></td>
    </tr>
  `;

  const crossMetaTag = document.querySelector('#kpiCrossTable')?.closest('.table-card')?.querySelector('.table-meta-tag');
  if (crossMetaTag) {
    crossMetaTag.innerHTML = `Standar Rasio: 1 Cross per 3 Gadget &bull; <strong style="color:#0f172a;">Bobot: ${dynamicMatrixWeights.omzet}% Omzet + ${dynamicMatrixWeights.gp}% GP + ${dynamicMatrixWeights.cross_selling}% Cross</strong> (Satu Gerbang Setting)`;
  }
}

// 6. UPDATE EXECUTIVE KPI SUMMARY CARDS
function updateExecutiveKPICards(picStats, activePICs) {
  let grandTarget = 0, grandGPTarget = 0;
  let sumAch = 0, sumGP = 0, sumGadget = 0, sumCross = 0;

  activePICs.forEach(pic => {
    const s = picStats[pic];
    grandTarget += s.target;
    grandGPTarget += s.targetGP;
    sumAch += s.pencapaian;
    sumGP += s.acvGP;
    sumGadget += s.gadgetCount;
    sumCross += s.crossCount;
  });

  const explicitTeamTarget = getTeamTargetForMonth(activeMonth, activeYear);
  if (explicitTeamTarget && explicitTeamTarget > 0) {
    grandTarget = explicitTeamTarget;
    grandGPTarget = Math.round(grandTarget * 0.05);
  }

  const grandTotal = (typeof lastTotalSosmedAchieve === 'number' && lastTotalSosmedAchieve > 0) ? lastTotalSosmedAchieve : sumAch;
  const grandGP = (typeof lastTotalSosmedGP === 'number' && lastTotalSosmedGP !== 0) ? lastTotalSosmedGP : sumGP;
  const grandGadget = (typeof lastTotalSosmedGadget === 'number' && lastTotalSosmedGadget > 0) ? lastTotalSosmedGadget : sumGadget;
  const grandCross = (typeof lastTotalSosmedCross === 'number' && lastTotalSosmedCross > 0) ? lastTotalSosmedCross : sumCross;

  const pct = grandTarget > 0 ? (grandTotal / grandTarget) * 100 : 0;
  const sisa = grandTotal - grandTarget;
  const gpPct = grandGPTarget > 0 ? (grandGP / grandGPTarget) * 100 : 0;
  const crossRatio = grandGadget > 0 ? Math.min(100, Math.round((grandCross / grandGadget) * 3 * 100)) : 0;

  const elAch = document.getElementById('kpiTotalAchieve');
  if (elAch) elAch.innerText = formatRupiah(grandTotal);

  const elTgtText = document.getElementById('kpiTargetSubText');
  if (elTgtText) {
    elTgtText.innerText = `Target: ${formatRupiah(grandTarget)}`;
  } else {
    const elTgt = document.getElementById('kpiTargetSub');
    if (elTgt) elTgt.innerHTML = `<span>Target: ${formatRupiah(grandTarget)}</span> <button type="button" onclick="openMonthlyTargetModal()" class="kpi-target-edit-btn" title="Ubah target omzet bulan ini" style="background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; border-radius: 4px; padding: 2px 7px; font-size: 11px; font-weight: 700; cursor: pointer; margin-left: 8px;">✏️ Ubah Target</button>`;
  }
  const elPct = document.getElementById('kpiProgressPct');
  if (elPct) elPct.innerText = formatPercent(pct);
  const elBar = document.getElementById('kpiProgressBar');
  if (elBar) elBar.style.width = `${Math.min(pct, 100)}%`;
  const elSisa = document.getElementById('kpiSisaTarget');
  if (elSisa) elSisa.innerText = formatRupiah(sisa);

  const elGP = document.getElementById('kpiTotalGP');
  if (elGP) elGP.innerText = formatRupiah(grandGP);
  const elTgtGP = document.getElementById('kpiTargetGP');
  if (elTgtGP) elTgtGP.innerText = formatRupiah(grandGPTarget);
  const elGPPct = document.getElementById('kpiGPPct');
  if (elGPPct) elGPPct.innerText = formatPercent(gpPct);

  const elCross = document.getElementById('kpiCrossRatio');
  if (elCross) elCross.innerText = formatPercent(crossRatio);
  const elGadget = document.getElementById('kpiTotalGadget');
  if (elGadget) elGadget.innerText = grandGadget.toLocaleString('id-ID');

  const teamStatus = pct >= (timegonePct - 4) ? '🖤 On Track' : '💔 Warning';
  const elStatus = document.getElementById('kpiTeamStatusIcon');
  if (elStatus) elStatus.innerText = teamStatus;
}

// 7. TAB NAVIGATION & VIEW MODE FILTER (SUPPORT 7 UNIFIED TABS)
let currentReportViewMode = 'r1'; // 'r1', 'r2'

function toggleSettingsDropdown(e) {
  if (e) e.stopPropagation();
  const dropdown = document.getElementById('headerGearDropdown');
  if (dropdown) dropdown.classList.toggle('show');
}

function closeSettingsDropdown() {
  const dropdown = document.getElementById('headerGearDropdown');
  if (dropdown) dropdown.classList.remove('show');
}

function toggleWorkspaceMenu(e) {
  toggleSettingsDropdown(e);
}

function closeWorkspaceMenu() {
  closeSettingsDropdown();
}

// Close workspace dropdown menu when clicking anywhere outside
document.addEventListener('click', function(e) {
  const wrapper = document.querySelector('.header-gear-dropdown-wrap') || document.querySelector('.header-menu-wrapper');
  const dropdown = document.getElementById('headerGearDropdown') || document.getElementById('workspaceNavDropdown');
  if (dropdown && wrapper && !wrapper.contains(e.target)) {
    dropdown.classList.remove('show');
  }
});

// Workspace Login Modal Handlers
function openLoginModal() {
  const modal = document.getElementById('workspaceLoginModal');
  if (modal) {
    modal.style.display = 'flex';
    const pin = document.getElementById('loginPinInput');
    const fb = document.getElementById('loginFeedback');
    if (fb) fb.style.display = 'none';
    if (pin) { pin.value = ''; pin.focus(); }
  }
}

function closeLoginModal() {
  const modal = document.getElementById('workspaceLoginModal');
  if (modal) modal.style.display = 'none';
}

function executeWorkspaceLogin() {
  const roleSelect = document.getElementById('loginRoleSelect');
  const role = roleSelect ? roleSelect.value : 'admin';
  const pinInput = document.getElementById('loginPinInput');
  const pin = pinInput ? pinInput.value.trim() : '';
  const feedback = document.getElementById('loginFeedback');

  if (pin === '1234' || pin === 'admin' || pin === 'gadgetmart' || pin === '') {
    showSaveToast(`✅ Berhasil login sebagai ${role.toUpperCase()}!`);
    closeLoginModal();
    const loginBtn = document.getElementById('headerLoginBtn');
    if (loginBtn) {
      loginBtn.innerHTML = `👤 ${role === 'admin' ? 'Admin' : (role === 'sosmed' ? 'Sosmed' : 'Cabang')}`;
      loginBtn.style.color = '#ffc72c';
      loginBtn.style.fontWeight = '700';
    }
  } else {
    if (feedback) {
      feedback.style.display = 'block';
      feedback.style.background = '#ffe4e6';
      feedback.style.color = '#be123c';
      feedback.innerText = 'PIN atau password tidak cocok (Gunakan PIN default: 1234)';
    }
  }
}

function toggleSidebarMobile() {
  toggleWorkspaceMenu();
}

function switchTab(tabIndex) {
  currentActiveTab = tabIndex;
  for (let i = 1; i <= 14; i++) {
    const btn = document.getElementById(`tabBtn${i}`);
    const content = document.getElementById(`tabContent${i}`);
    if (btn) btn.classList.toggle('active', i === tabIndex);
    if (content) content.classList.toggle('active', i === tabIndex);
  }

  // Update dynamic active module name in subbar (Sesuai Mockup Gambar User)
  const moduleNames = {
    1: 'Dashboard',
    2: 'Report',
    3: 'Cek AR',
    4: 'Format Keep',
    5: 'Tracking AR',
    6: 'Klaim AR',
    7: 'Arsip Pencapaian Bulanan',
    8: 'Pengaturan Admin',
    9: 'Omnichannel Inbox FU (Preview)',
    10: 'Dashboard OLA Cabang',
    11: 'Customer Segmentation',
    12: 'Auto Follow Up H+1',
    13: 'Dashboard Marketplace',
    14: 'Top Closing Rate Cabang'
  };
  const activeModEl = document.getElementById('activeModuleName');
  if (activeModEl) {
    activeModEl.textContent = moduleNames[tabIndex] || 'Dashboard';
  }

  // Sembunyikan subbar header di menu Format Keep (Tab 4), Inbox (Tab 9), OLA (Tab 10), Segmentation (Tab 11), Auto FU (Tab 12), Marketplace (Tab 13), & Closing Rate Cabang (Tab 14)
  const headerWrapper = document.getElementById('workspaceHeaderWrapper') || document.querySelector('.workspace-header-wrapper');
  if (headerWrapper) {
    headerWrapper.style.display = (tabIndex === 4 || tabIndex === 10 || tabIndex === 9 || tabIndex === 11 || tabIndex === 12 || tabIndex === 13 || tabIndex === 14) ? 'none' : '';
  }

  // Toggle class body untuk Tab 9 (Inbox Follow-Up) agar layout fit selayaran (100% viewport)
  if (tabIndex === 9) {
    document.body.classList.add('tab9-mode-active');
  } else {
    document.body.classList.remove('tab9-mode-active');
  }

  closeWorkspaceMenu();
  closeSettingsDropdown();

  // Toggle KPI Cards and Gemini Prompt visibility
  const kpiSection = document.getElementById('kpiGridSection');
  const aiSection = document.getElementById('aiPromptSection');
  if (kpiSection) kpiSection.style.display = 'none'; // Sesuai instruksi: kartu KPI atas disembunyikan
  if (tabIndex === 1) {
    if (aiSection) aiSection.style.display = 'flex';
    populateDashboardFilterDropdowns();
    applyDashboardFilters();
    if (lastProcessedPicStats && lastActivePICs.length > 0) {
      renderSpeedometerGauges(lastProcessedPicStats, lastActivePICs);
      renderMonthToMonthCharts();
      renderSalesLeaderboard('omzet');
    }
  } else if (tabIndex === 2) {
    if (aiSection) aiSection.style.display = 'flex';
    if (!currentReportViewMode || currentReportViewMode === 'all') {
      currentReportViewMode = 'r1';
    }
    setReportViewMode(currentReportViewMode);
  } else {
    if (aiSection) aiSection.style.display = 'none';
  }

  if (tabIndex === 4) {
    if (typeof sanitizeKeepAutofill === 'function') sanitizeKeepAutofill();
    if (typeof toggleKeepClearBtn === 'function') toggleKeepClearBtn();
    if (rawKeepRows.length === 0) {
      if (typeof ensureKeepDataLoaded === 'function') {
        ensureKeepDataLoaded(false);
      } else {
        loadKeepData();
      }
    } else {
      renderKeepPage();
      if (typeof pollLatestKeepData === 'function') {
        pollLatestKeepData();
      }
    }
  }
  if (tabIndex === 5 && rawAuditARList.length === 0) runARMissingSosmedAudit();
  if (tabIndex === 6) {
    if (rawAuditARList.length === 0 && typeof runARMissingSosmedAudit === 'function' && typeof rawCrosellingRows !== 'undefined' && rawCrosellingRows.length > 0 && typeof rawKeepRows !== 'undefined' && rawKeepRows.length > 0) {
      runARMissingSosmedAudit();
    }
    if (rawARClaimsList.length === 0 && typeof rawAuditARList !== 'undefined' && rawAuditARList.length > 0) {
      if (typeof syncMissingARToClaims === 'function') syncMissingARToClaims(true);
    }
    renderARClaimsModule();
  }
  if (tabIndex === 7) renderArchiveGrid();
  if (tabIndex === 8) {
    populateAdminPanel(getMasterSales());
    onAdminTargetMonthChange();
    renderAdminPhotoTable();
  }
  if (tabIndex === 9) {
    if ((!Array.isArray(rawKeepRows) || rawKeepRows.length === 0) && typeof loadKeepData === 'function') {
      loadKeepData(true, function() {
        cachedOmniKeepsMap = null;
        if (selectedTabIndex === 9) {
          renderOmniInboxModule();
        }
      });
    }
    renderOmniInboxModule();
  }
  
  if (tabIndex === 10) {
    if (typeof initOLADashboardState === 'function') {
      try { initOLADashboardState(); } catch (e) {}
    }
    if (rawKeepRows.length === 0) {
      loadKeepData(() => {
        if (typeof renderTab10OLADashboard === 'function') renderTab10OLADashboard();
      });
    } else {
      if (typeof renderTab10OLADashboard === 'function') renderTab10OLADashboard();
    }
  }
  if (tabIndex === 11) {
    if (rawKeepRows.length === 0) {
      loadKeepData(() => {
        if (typeof renderTab11CustomerSegmentation === 'function') renderTab11CustomerSegmentation();
      });
    } else {
      if (typeof renderTab11CustomerSegmentation === 'function') renderTab11CustomerSegmentation();
    }
  }
  if (tabIndex === 12) {
    if (typeof sanitizeKeepAutofill === 'function') sanitizeKeepAutofill();
    if (typeof renderTab12AutoFollowUpH1 === 'function') {
      renderTab12AutoFollowUpH1();
    }
  }
  if (tabIndex === 13) {
    if (rawKeepRows.length === 0) {
      loadKeepData(() => {
        if (typeof applyMarketplaceFilters === 'function') applyMarketplaceFilters();
      });
    } else if (typeof applyMarketplaceFilters === 'function') {
      applyMarketplaceFilters();
    }
  }
  if (tabIndex === 14) {
    if (rawKeepRows.length === 0) {
      loadKeepData(() => {
        if (typeof renderTab14ClosingRateDashboard === 'function') renderTab14ClosingRateDashboard();
      });
    } else if (typeof renderTab14ClosingRateDashboard === 'function') {
      renderTab14ClosingRateDashboard();
    }
  }

  // Lazy-Load dataset sesuai tab yang sedang dibuka agar halaman ringan & cepat
  if (typeof ensureWorkspaceDataForTab === 'function') {
    ensureWorkspaceDataForTab(tabIndex);
  }
}
window.switchTab = switchTab;

function setReportViewMode(mode) {
  if (mode !== 'r2' && mode !== 'all') mode = 'r1';
  currentReportViewMode = mode;
  const btnR1 = document.getElementById('filterBtnR1');
  const btnR2 = document.getElementById('filterBtnR2');
  const btnAll = document.getElementById('filterBtnAll');

  if (btnR1) btnR1.classList.toggle('active', mode === 'r1');
  if (btnR2) btnR2.classList.toggle('active', mode === 'r2');
  if (btnAll) btnAll.classList.toggle('active', mode === 'all');

  if (typeof updateReportSubmenuActive === 'function') {
    try { updateReportSubmenuActive(mode); } catch (e) {}
  }

  const r1Wrap = document.getElementById('report1ViewWrap');
  const r2Wrap = document.getElementById('report2ViewWrap');
  const kpiSection = document.getElementById('kpiGridSection');

  if (mode === 'r1') {
    if (r1Wrap) r1Wrap.style.display = 'block';
    if (r2Wrap) r2Wrap.style.display = 'none';
    if (kpiSection) kpiSection.style.display = 'block';
  } else if (mode === 'r2') {
    if (r1Wrap) r1Wrap.style.display = 'none';
    if (r2Wrap) r2Wrap.style.display = 'block';
    if (kpiSection) kpiSection.style.display = 'none';
  } else if (mode === 'all') {
    if (r1Wrap) r1Wrap.style.display = 'block';
    if (r2Wrap) r2Wrap.style.display = 'block';
    if (kpiSection) kpiSection.style.display = 'block';
  }
}

// AUTO-SAVE EXCEL TO SERVER FOR LAN PERSISTENCE
async function saveExcelToServer(arrayBuffer, type = 'turnover') {
  try {
    // Vercel serverless functions memiliki batas payload maksimal 4.5 MB.
    // Jika file berukuran besar (> 4MB seperti KPI SOSMED 53MB), simpan lokal di browser (IndexedDB)
    // dan lewati upload serverless untuk mencegah error 413 Payload Too Large pada cloud Vercel.
    const isVercel = window.location.hostname.endsWith('vercel.app') || window.location.hostname.includes('vercel');
    if (arrayBuffer.byteLength > 4 * 1024 * 1024 && isVercel) {
      console.log(`File ${(arrayBuffer.byteLength / 1024 / 1024).toFixed(1)} MB disimpan di IndexedDB browser (melebihi limit 4.5MB serverless Vercel).`);
      showSaveToast(`⚠️ File (${(arrayBuffer.byteLength / 1024 / 1024).toFixed(1)} MB) disimpan di browser PC ini (IndexedDB). Di Cloud Vercel, serverless membatasi upload maks 4.5 MB.`);
      return;
    }
    const res = await fetch(`/api/save-excel?type=${encodeURIComponent(type)}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/octet-stream' },
      body: arrayBuffer
    });
    if (res.ok) {
      const data = await res.json();
      console.log('💾 File saved to server disk successfully:', data);
      showSaveToast(`💾 Database ${type === 'croselling' ? 'Google Sheets' : 'turnover.xlsx'} tersimpan di Server! Tersedia untuk semua device di LAN & tetap tersimpan saat refresh.`);
      updateDatabaseBadge(true);
    }
  } catch (err) {
    console.warn("Gagal auto-save ke server:", err);
  }
}

function showSaveToast(message) {
  let toast = document.getElementById('saveToast');
  if (!toast) {
    toast = document.createElement('div');
    toast.id = 'saveToast';
    toast.className = 'save-toast';
    document.body.appendChild(toast);
  }
  toast.innerHTML = `<span>${message}</span>`;
  toast.style.display = 'flex';
  setTimeout(() => {
    if (toast) toast.style.display = 'none';
  }, 4000);
}

function showToast(message) {
  showSaveToast(message);
}

// ==========================================================================
// FLOATING ANIMATED PERCENTAGE PROGRESS NOTIFICATION ENGINE
// ==========================================================================
function getProgressToastContainer() {
  let container = document.getElementById('progressToastContainer');
  if (!container) {
    container = document.createElement('div');
    container.id = 'progressToastContainer';
    container.className = 'progress-toast-container';
    document.body.appendChild(container);
  }
  return container;
}

function showProgressNotification({ id = `prog-${Date.now()}`, title = 'Memproses Data...', detail = '', initialPct = 0 }) {
  const container = getProgressToastContainer();
  let toast = document.getElementById(id);

  if (!toast) {
    toast = document.createElement('div');
    toast.id = id;
    toast.className = 'progress-toast';
    toast.innerHTML = `
      <div class="progress-toast-header">
        <div class="progress-toast-title-wrap">
          <span class="progress-toast-spinner" id="${id}-spinner"></span>
          <span class="progress-toast-title" id="${id}-title">${title}</span>
        </div>
        <span class="progress-toast-pct" id="${id}-pct">${Math.round(initialPct)}%</span>
      </div>
      <div class="progress-bar-track">
        <div class="progress-bar-fill" id="${id}-fill" style="width: ${initialPct}%;"></div>
      </div>
      <div class="progress-toast-detail" id="${id}-detail">${detail}</div>
    `;
    container.appendChild(toast);
    requestAnimationFrame(() => toast.classList.add('show'));
  }

  const titleEl = document.getElementById(`${id}-title`);
  const pctEl = document.getElementById(`${id}-pct`);
  const fillEl = document.getElementById(`${id}-fill`);
  const detailEl = document.getElementById(`${id}-detail`);

  let currentPercent = initialPct;

  const controller = {
    id,
    update({ pct, title: newTitle, detail: newDetail }) {
      if (typeof pct === 'number') {
        currentPercent = Math.max(0, Math.min(100, pct));
        if (pctEl) pctEl.innerText = `${Math.round(currentPercent)}%`;
        if (fillEl) fillEl.style.width = `${currentPercent}%`;
      }
      if (newTitle && titleEl) titleEl.innerText = newTitle;
      if (newDetail !== undefined && detailEl) detailEl.innerText = newDetail;
    },
    complete({ title: compTitle = '✅ Selesai (100%)', detail: compDetail = 'Data berhasil diproses' } = {}) {
      if (pctEl) pctEl.innerText = '100%';
      if (fillEl) fillEl.style.width = '100%';
      if (titleEl) titleEl.innerHTML = compTitle;
      if (detailEl) detailEl.innerText = compDetail;
      toast.classList.remove('error');
      toast.classList.add('success');

      setTimeout(() => {
        toast.classList.remove('show');
        toast.classList.add('hide');
        setTimeout(() => toast.remove(), 400);
      }, 2500);
    },
    fail({ title: errTitle = '❌ Gagal', detail: errDetail = 'Terjadi kesalahan saat memproses data' } = {}) {
      if (pctEl) pctEl.innerText = 'Gagal';
      if (fillEl) {
        fillEl.style.width = '100%';
        fillEl.style.background = '#ef4444';
      }
      if (titleEl) titleEl.innerHTML = errTitle;
      if (detailEl) detailEl.innerText = errDetail;
      toast.classList.remove('success');
      toast.classList.add('error');

      setTimeout(() => {
        toast.classList.remove('show');
        toast.classList.add('hide');
        setTimeout(() => toast.remove(), 400);
      }, 4000);
    },
    dismiss() {
      toast.classList.remove('show');
      toast.classList.add('hide');
      setTimeout(() => toast.remove(), 400);
    }
  };

  return controller;
}
window.showProgressNotification = showProgressNotification;

function startSmoothProgress({ 
  id = `smooth-${Date.now()}`, 
  title = 'Menyimpan ke Google Sheets...', 
  detail = 'Menghubungkan ke server...',
  timeoutMs = 45000,
  onTimeout
} = {}) {
  const ctrl = showProgressNotification({ id, title, detail, initialPct: 10 });
  let current = 10;
  let isDone = false;

  const interval = setInterval(() => {
    if (isDone) {
      clearInterval(interval);
      return;
    }
    // Naik dinamis di awal, melambat di atas 85% menunggu respon jaringan
    if (current < 45) current += Math.floor(Math.random() * 8) + 6;
    else if (current < 75) current += Math.floor(Math.random() * 5) + 3;
    else if (current < 92) current += Math.floor(Math.random() * 3) + 1;
    
    current = Math.min(92, current);
    ctrl.update({ pct: current });
  }, 130);

  // Safety timer agar notifikasi tidak tertahan selamanya di 92% jika jaringan bermasalah
  const safetyTimer = setTimeout(() => {
    if (!isDone) {
      isDone = true;
      clearInterval(interval);
      ctrl.fail({
        title: '⚠️ Batas Waktu Terlampaui (Timeout)',
        detail: `Koneksi jaringan melebihi batas (${Math.round(timeoutMs / 1000)} detik). Silakan coba lagi atau pastikan server aktif.`
      });
      if (typeof onTimeout === 'function') {
        try { onTimeout(); } catch (_) {}
      }
    }
  }, timeoutMs);

  return {
    id: ctrl.id,
    update: ctrl.update,
    complete(opts) {
      if (isDone) return;
      isDone = true;
      clearInterval(interval);
      clearTimeout(safetyTimer);
      ctrl.update({ pct: 100 });
      ctrl.complete(opts);
    },
    fail(opts) {
      if (isDone) return;
      isDone = true;
      clearInterval(interval);
      clearTimeout(safetyTimer);
      ctrl.fail(opts);
    },
    dismiss() {
      if (isDone) return;
      isDone = true;
      clearInterval(interval);
      clearTimeout(safetyTimer);
      ctrl.dismiss();
    }
  };
}
window.startSmoothProgress = startSmoothProgress;

function updateDatabaseBadge(isOk) {
  const text = document.getElementById('dbSyncStatusText');
  if (text) {
    text.innerText = isOk ? 'Database Server: Tersimpan & Tersinkron LAN' : 'Database Server: Menghubungkan...';
  }
}

// 8. TAB 2: CEK AR & PENCARIAN WHATSAPP CUSTOMER (GOOGLE SHEETS INTEGRATION)
function executeARSearch() {
  const input = document.getElementById('arInputSearch');
  const query = input.value.trim();
  if (!query) {
    alert("Masukkan nomor Dokumen AR atau Nomor WhatsApp Customer!");
    return;
  }
  performSearch(query);
}

function quickCheckAR(query) {
  switchTab(2);
  document.getElementById('arInputSearch').value = query;
  performSearch(query);
}

function performSearch(query) {
  if ((!rawCrosellingRows || rawCrosellingRows.length === 0) && (!rawTurnoverRows || rawTurnoverRows.length === 0)) {
    alert("Database belum dimuat. Silakan tunggu sebentar atau muat ulang data default.");
    return;
  }

  const cleanQ = String(query).trim();
  const digitsOnly = cleanQ.replace(/\D/g, '');
  const normPhone = normalizePhone(cleanQ);

  // Search in Google Sheets rows first (has WhatsApp numbers & per-item sales PIC)
  let matchedByPhone = [];
  let matchedByDoc = [];

  if (rawCrosellingRows && rawCrosellingRows.length > 0) {
    if (digitsOnly.length >= 8) {
      matchedByPhone = rawCrosellingRows.filter(r => {
        const hp = normalizePhone(r['No HP Customer']);
        return hp === normPhone || hp.endsWith(digitsOnly.slice(-9));
      });
    }
    matchedByDoc = rawCrosellingRows.filter(r => {
      const doc = String(r['Document Number'] || '').replace(/\D/g, '');
      return doc === digitsOnly;
    });
  }

  // Fallback to turnover.xlsx if not found in Google Sheets
  if (matchedByDoc.length === 0 && rawTurnoverRows && rawTurnoverRows.length > 0) {
    const fallbackTurnover = rawTurnoverRows.filter(r => {
      const doc = String(r['Document Number'] || '').replace(/\D/g, '');
      return doc === digitsOnly;
    });
    if (fallbackTurnover.length > 0) {
      renderARDocumentView(cleanQ, fallbackTurnover, 'TURNOVER');
      return;
    }
  }

  // Decision: WhatsApp Customer Search vs AR Document Search
  if (matchedByPhone.length > 0 && (matchedByDoc.length === 0 || cleanQ.startsWith('08') || cleanQ.startsWith('628') || cleanQ.startsWith('+62') || (digitsOnly.length >= 10 && !cleanQ.startsWith('26')))) {
    renderWhatsAppCustomerView(cleanQ, matchedByPhone);
  } else if (matchedByDoc.length > 0) {
    renderARDocumentView(cleanQ, matchedByDoc, 'CROSSELLING');
  } else if (matchedByPhone.length > 0) {
    renderWhatsAppCustomerView(cleanQ, matchedByPhone);
  } else {
    // Coba pencarian langsung ke Database Pusat jika data memori belum sinkron
    searchArFromDatabase(cleanQ, query);
  }
}

function mapDbArRowToClientRow(r) {
  return {
    'Document Number': r.document_number,
    'No HP Customer': r.no_hp_customer,
    'Name': r.name || r.customer_vendor_name,
    'Customer/Vendor Name': r.customer_vendor_name || r.name,
    'Customer/Vendor Code': r.customer_vendor_code,
    'Dscription': r.dscription,
    'ItemCode': r.item_code,
    'ItmsGrpNam': r.itms_grp_nam,
    'Group': r.group || r.itms_grp_nam,
    'Group Name': r.group || r.itms_grp_nam,
    'Brand': r.brand,
    'Quantity': Number(r.quantity) || 1,
    'Harga Jual': Number(r.harga_jual) || 0,
    'GrossProfit': Number(r.gross_profit) || 0,
    'SC/HL Code': r.sc_hl_code,
    'SlpName': r.slp_name,
    'Sales Employee Name': r.slp_name,
    'Remarks': r.remarks,
    'Posting Date': r.posting_date,
    'Waktu': r.waktu || '',
    'Cabang': r.cabang
  };
}

// PENCARIAN DATABASE PUSAT (SQL DCMS FALLBACK)
async function searchArFromDatabase(cleanQ, query) {
  showSaveToast(`🔍 Mencari data "${query}" di Database Pusat...`);
  try {
    const res = await fetch(`/api/search-ar?query=${encodeURIComponent(cleanQ)}`, { cache: 'no-store' });
    if (res.ok) {
      const data = await res.json();
      if (data.rows && data.rows.length > 0) {
        const mappedRows = data.rows.map(mapDbArRowToClientRow);

        const digitsOnly = cleanQ.replace(/\D/g, '');
        if (cleanQ.startsWith('08') || cleanQ.startsWith('628') || cleanQ.startsWith('+62') || (digitsOnly.length >= 10 && !cleanQ.startsWith('26'))) {
          renderWhatsAppCustomerView(cleanQ, mappedRows);
        } else {
          renderARDocumentView(cleanQ, mappedRows, 'DATABASE');
        }
        showSaveToast(`✅ Data ditemukan dari Database Pusat (${data.rows.length} item)!`);
        return;
      }
    }
  } catch (err) {
    console.warn('Gagal search AR dari database:', err);
  }

  alert(`Data untuk AR atau Nomor WhatsApp "${query}" tidak ditemukan dalam database.`);
  const container = document.getElementById('arResultContainer');
  if (container) container.style.display = 'none';
}

// 8A. VIEW PENCARIAN NOMOR WHATSAPP: MENAMPILKAN SEMUA PRODUK YANG DIBELI CUSTOMER
function renderWhatsAppCustomerView(query, rows) {
  const resContainer = document.getElementById('arResultContainer');
  resContainer.style.display = 'block';

  // Toggle UI visibility
  document.getElementById('customerProfileBanner').style.display = 'block';
  document.getElementById('arStatusBanner').style.display = 'none';
  document.getElementById('arDetailsGrid').style.display = 'none';

  const first = rows[0];
  const custName = first['Name'] || first['Customer/Vendor Name'] || 'Customer';
  const custCode = first['Customer/Vendor Code'] || '-';
  const rawWA = first['No HP Customer'] || query;
  const normWA = normalizePhone(rawWA);
  const displayWA = formatPhoneDisplay(rawWA);

  const uniqueDocs = Array.from(new Set(rows.map(r => r['Document Number'])));
  const uniqueCabs = Array.from(new Set(rows.map(r => r['Cabang']).filter(Boolean)));
  const totalQty = rows.reduce((acc, r) => acc + (Number(r['Quantity']) || 1), 0);
  const totalSpent = rows.reduce((acc, r) => acc + (Number(r['Harga Jual']) || 0), 0);

  // Populate Customer Profile Banner
  document.getElementById('custAvatar').innerText = '📱';
  document.getElementById('custProfileName').innerText = `${custName} (${first['Customer/Vendor Name'] || ''})`;
  document.getElementById('custProfileCode').innerText = `Kode Customer: ${custCode} &bull; Sumber: Google Sheets`;
  document.getElementById('custProfileWA').innerText = displayWA;
  document.getElementById('custProfileTotalSpent').innerText = formatRupiah(totalSpent);
  document.getElementById('custProfileInvoicesCount').innerText = `${uniqueDocs.length} Faktur AR`;
  document.getElementById('custProfileItemsCount').innerText = `${totalQty} Item Produk`;
  document.getElementById('custProfileCabang').innerText = uniqueCabs.join(', ') || '-';

  document.getElementById('custWhatsAppAction').innerHTML = window.IS_GUEST ? `
    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-100 text-slate-500 font-bold text-xs">
      🔒 Nomor WA Disensor
    </span>
  ` : `
    <a href="https://wa.me/${normWA}" target="_blank" class="btn-whatsapp">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
        <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z"/>
      </svg>
      Chat Customer di WhatsApp
    </a>
  `;

  // Global state for Tab 3 Cek AR search results & copy
  currentARSearchResults = rows;
  currentARSearchDoc = '';

  // Update Table Headers
  document.getElementById('itemsTableTitle').innerText = `🛒 Riwayat Pembelian Produk oleh Customer (${displayWA} - ${custName}):`;
  document.getElementById('arItemsCountBadge').innerText = `${rows.length} Baris Produk (${totalQty} Qty)`;

  document.getElementById('arItemsTableHead').innerHTML = `
    <th class="col-sticky" style="width: 35px; text-align: center;">NO</th>
    <th>NO. AR / FAKTUR</th>
    <th>TANGGAL & WAKTU</th>
    <th>CABANG</th>
    <th class="text-left" style="min-width: 200px;">NAMA PRODUK / ITEM DESCRIPTION</th>
    <th style="width: 45px;">QTY</th>
    <th>HARGA SATUAN</th>
    <th>TOTAL BELANJA</th>
    <th class="text-left" style="min-width: 170px;">SALES EMPLOYEE (PER ITEM)</th>
    <th class="text-center" style="width: 110px;">STATUS SOSMED</th>
    <th class="text-center" style="width: 90px;">POTENSI DENDA</th>
    <th class="text-center" style="width: 100px;">SALIN EXCEL</th>
  `;

  // Render Rows
  const tbody = document.getElementById('arItemsBody');
  tbody.innerHTML = '';

  rows.forEach((r, idx) => {
    const qty = Number(r['Quantity']) || 1;
    const subtotal = Number(r['Harga Jual']) || 0;
    const price = qty > 0 ? (subtotal / qty) : subtotal;
    const schl = String(r['SC/HL Code'] || '');
    const slp = String(r['SlpName'] || '');
    const rem = String(r['Remarks'] || '');
    const dateFormatted = formatCrosellingDate(r['Posting Date']);
    const waktu = r['Waktu'] || '';

    // Check if sales code indicates sosmed
    const isSosmed = isItemInputSosmed(r);
    const empDisplay = schl ? schl : (slp ? slp : '-');
    const empBadge = isSosmed 
      ? `<span class="kpi-badge badge-crimson font-bold">✨ ${empDisplay}</span>`
      : `<span class="kpi-badge badge-ink">${empDisplay}</span>`;

    const statusBadge = isSosmed
      ? `<span class="status-badge badge-accent">✨ Terinput Sosmed</span>`
      : `<span class="status-badge badge-ink">🏢 Offline Toko / Kasir</span>`;

    const dendaStatus = getItemPotensiDenda(r);
    const dendaBadge = dendaStatus === 'DENDA'
      ? `<span class="kpi-badge badge-crimson font-bold" style="font-size:0.68rem; padding:2px 6px;">🚨 DENDA</span>`
      : `<span class="kpi-badge badge-ink" style="font-size:0.68rem; padding:2px 6px;">PASS</span>`;

    const copyBtn = `
      <button class="btn-copy-item-sm" onclick="copyARSearchItemToClipboard(${idx}, this)" title="Salin item ini ke format 12 kolom Excel (tanpa header)">
        📋 Copy Rekap
      </button>
    `;

    const tr = document.createElement('tr');
    tr.innerHTML = `
      <td class="col-sticky">${idx + 1}</td>
      <td class="font-bold text-crimson cursor-pointer" onclick="quickCheckAR('${r['Document Number']}')" title="Klik untuk cek detail AR ini">📄 ${r['Document Number']}</td>
      <td>${dateFormatted} ${waktu}</td>
      <td class="font-bold">${r['Cabang'] || '-'}</td>
      <td class="text-left font-bold">${r['Dscription'] || '-'}</td>
      <td>${qty}</td>
      <td>${formatRupiah(price)}</td>
      <td class="font-bold">${formatRupiah(subtotal)}</td>
      <td class="text-left">${empBadge}</td>
      <td class="text-center">${statusBadge}</td>
      <td class="text-center">${dendaBadge}</td>
      <td class="text-center">${copyBtn}</td>
    `;
    tbody.appendChild(tr);
  });

  document.getElementById('arItemsFoot').innerHTML = `
    <tr class="row-total">
      <td colspan="5" class="text-left font-bold">TOTAL PEMBELIAN CUSTOMER (KUMULATIF):</td>
      <td><strong>${totalQty}</strong></td>
      <td>-</td>
      <td class="font-bold">${formatRupiah(totalSpent)}</td>
      <td colspan="4" class="text-left font-bold text-accent">${uniqueDocs.length} Faktur Dokumen</td>
    </tr>
  `;

  resContainer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

// 8B. VIEW PENCARIAN DOKUMEN AR: RINCIAN FAKTUR & VERIFIKASI SALES PER ITEM
function renderARDocumentView(docNumber, rows, source = 'CROSSELLING') {
  const resContainer = document.getElementById('arResultContainer');
  resContainer.style.display = 'block';

  document.getElementById('customerProfileBanner').style.display = 'none';
  document.getElementById('arStatusBanner').style.display = 'flex';
  document.getElementById('arDetailsGrid').style.display = 'grid';

  const first = rows[0];
  const masterList = getMasterSales();

  // Validasi ketat kode sales:
  // Item hanya diakui terinput Sosmed jika kode salesnya benar-benar BJM.SOS,
  // BUKAN sekadar ada tulisan 'sosmed' pada Remarks/Keterangan kasir!
  const sosmedItems = rows.filter(r => isItemInputSosmed(r));
  const missingItems = rows.filter(r => !isItemInputSosmed(r));

  let detectedPIC = null;
  let detectedCode = null;

  // Cari identitas PIC dari item yang berkode BJM.SOS
  for (const r of sosmedItems) {
    const schl = String(r['SC/HL Code'] || '');
    const slp = String(r['SlpName'] || r['Sales Employee Name'] || '');

    for (const m of masterList) {
      if (schl.includes(m.code) || slp.includes(m.code)) {
        detectedPIC = m.name;
        detectedCode = m.code;
        break;
      }
    }
    if (detectedPIC) break;

    const matchCode = (schl + ' ' + slp).match(/bjm\.sos(?:\.k)?\.\w+/i);
    if (matchCode) {
      detectedCode = matchCode[0].toUpperCase();
      detectedPIC = 'TIM SOSMED';
      break;
    }
  }

  // Update Status Banner
  const banner = document.getElementById('arStatusBanner');
  const icon = document.getElementById('arStatusIcon');
  const title = document.getElementById('arStatusTitle');
  const subtitle = document.getElementById('arStatusSubtitle');

  const remarksText = String(first['Remarks'] || '').trim();
  const remarksHasSosmed = /sosmed|sos/i.test(remarksText);

  if (missingItems.length === 0 && sosmedItems.length > 0) {
    // SEMUA ITEM SUDAH BERKODE SOSMED
    banner.className = 'ar-status-banner banner-success';
    icon.innerHTML = '✅';
    title.innerText = 'SUDAH DIINPUT KODE SOSMED';
    subtitle.innerText = `Semua item (${rows.length} item) dalam dokumen ini telah terverifikasi dengan Sales Sosmed: ${detectedPIC || 'SOSMED'} (${detectedCode || 'BJM.SOS'})`;
  } else if (sosmedItems.length > 0 && missingItems.length > 0) {
    // SEBAGIAN ITEM SUDAH, SEBAGIAN BELUM
    banner.className = 'ar-status-banner banner-warning';
    icon.innerHTML = '⚠️';
    title.innerText = 'SEBAGIAN ITEM BELUM DIINPUT SOSMED';
    subtitle.innerText = `Peringatan: ${sosmedItems.length} item berkode Sosmed, tetapi ${missingItems.length} item lainnya masih berkode Toko Offline! Segera klaim item yang belum terinput.`;
  } else {
    // SEMUA ITEM BELUM DIINPUT SOSMED
    banner.className = 'ar-status-banner banner-danger';
    icon.innerHTML = '❌';
    title.innerText = 'BELUM DIINPUT KODE SOSMED';
    if (remarksHasSosmed) {
      subtitle.innerText = `Peringatan: Kasir menulis "${remarksText}" di Remarks, tetapi KODE SALES di SAP masih offline (${first['SC/HL Code'] || first['SlpName'] || 'Toko'}). Belum terhitung omzet Sosmed, segera klaim ke cabang!`;
    } else {
      subtitle.innerText = `Peringatan: Dokumen ini belum memiliki kode BJM.SOS. Masih tercatat sebagai transaksi offline/toko fisik (${first['SC/HL Code'] || first['SlpName'] || 'Toko'}).`;
    }
  }

  // Calculate totals and metadata
  let totalDocVal = 0;
  let totalDocQty = 0;
  const rawWA = first['No HP Customer'] || '';
  const normWA = normalizePhone(rawWA);
  const displayWA = formatPhoneDisplay(rawWA);

  document.getElementById('arMetaDoc').innerText = first['Document Number'] || docNumber;
  document.getElementById('arMetaDate').innerText = source === 'CROSSELLING' ? `${formatCrosellingDate(first['Posting Date'])} ${first['Waktu'] || ''}` : formatDisplayDate(first['Posting Date']);
  document.getElementById('arMetaCabang').innerText = first['Cabang'] || '-';
  document.getElementById('arMetaCust').innerText = `${first['Customer/Vendor Name'] || '-'} ${first['Name'] ? '(' + first['Name'] + ')' : ''}`;
  
  if (normWA && normWA.length >= 9) {
    document.getElementById('arMetaWA').innerHTML = `
      <span class="font-bold">${displayWA}</span>
      ${!window.IS_GUEST ? `
      <a href="https://wa.me/${normWA}" target="_blank" class="btn-whatsapp" style="margin-left: 8px; padding: 2px 8px; font-size: 0.72rem;">
        💬 Chat WA
      </a>
      ` : '<span class="text-xs text-slate-400 ml-2 font-mono">🔒 (Disensor)</span>'}
    `;
  } else {
    document.getElementById('arMetaWA').innerText = 'Tidak tersedia di dokumen ini';
  }

  document.getElementById('arMetaRemarks').innerText = first['Remarks'] || '- (Tidak ada catatan)';

  // Global state for Tab 3 Cek AR search results & copy
  currentARSearchResults = rows;
  currentARSearchDoc = docNumber;

  // Table Headers
  document.getElementById('itemsTableTitle').innerText = `Daftar Item / Produk dalam Dokumen AR ${first['Document Number'] || docNumber}:`;
  document.getElementById('arItemsTableHead').innerHTML = `
    <th class="col-sticky" style="width: 35px; text-align: center;">NO</th>
    <th class="text-left" style="min-width: 200px;">NAMA PRODUK / ITEM DESCRIPTION</th>
    <th class="text-center">KATEGORI / BRAND</th>
    <th style="width: 45px;">QTY</th>
    <th class="text-left" style="min-width: 170px;">SALES EMPLOYEE (PER ITEM)</th>
    <th class="text-left" style="min-width: 120px;">CABANG</th>
    <th>HARGA SATUAN</th>
    <th>TOTAL</th>
    <th class="text-center" style="width: 100px;">STATUS SOSMED</th>
    <th class="text-center" style="width: 90px;">POTENSI DENDA</th>
    <th class="text-center" style="width: 100px;">SALIN EXCEL</th>
  `;

  const tbody = document.getElementById('arItemsBody');
  tbody.innerHTML = '';

  rows.forEach((r, idx) => {
    const qty = Number(r['Quantity']) || 1;
    const subtotal = source === 'CROSSELLING' ? (Number(r['Harga Jual']) || 0) : (Number(r['Total']) || 0);
    const price = qty > 0 ? (subtotal / qty) : subtotal;
    totalDocVal += subtotal;
    totalDocQty += qty;

    const schl = r['SC/HL Code'] || '';
    const slp = r['SlpName'] || '';
    const emp = r['Sales Employee Name'] || '';
    const empDisplay = schl ? schl : (slp ? slp : (emp || '-'));

    const isSosmedItem = isItemInputSosmed(r);
    const empBadge = isSosmedItem
      ? `<span class="kpi-badge badge-crimson font-bold">✨ ${empDisplay}</span>`
      : `<span class="kpi-badge badge-ink">${empDisplay}</span>`;

    const dendaStatus = getItemPotensiDenda(r);
    const dendaBadge = dendaStatus === 'DENDA'
      ? `<span class="kpi-badge badge-crimson font-bold" style="font-size:0.68rem; padding:2px 6px;">🚨 DENDA</span>`
      : `<span class="kpi-badge badge-ink" style="font-size:0.68rem; padding:2px 6px;">PASS</span>`;

    const copyBtn = `
      <button class="btn-copy-item-sm" onclick="copyARSearchItemToClipboard(${idx}, this)" title="Salin item ini ke format 12 kolom Excel (tanpa header)">
        📋 Copy Rekap
      </button>
    `;

    const tr = document.createElement('tr');
    tr.innerHTML = `
      <td class="col-sticky">${idx + 1}</td>
      <td class="text-left font-bold">${r['Dscription'] || r['Item/Service Description'] || '-'}</td>
      <td class="text-center"><span class="kpi-badge badge-ink">${r['Brand'] || r['ItmsGrpNam'] || r['Group Name'] || '-'}</span></td>
      <td>${qty}</td>
      <td class="text-left">${empBadge}</td>
      <td class="text-left font-bold">${r['Cabang'] || r['SalesCabang'] || '-'}</td>
      <td>${formatRupiah(price)}</td>
      <td class="font-bold">${formatRupiah(subtotal)}</td>
      <td class="text-center">${isSosmedItem ? '<span class="status-badge badge-accent">✨ Sosmed</span>' : '<span class="status-badge badge-ink">🏢 Offline</span>'}</td>
      <td class="text-center">${dendaBadge}</td>
      <td class="text-center">${copyBtn}</td>
    `;
    tbody.appendChild(tr);
  });

  document.getElementById('arMetaTotal').innerText = formatRupiah(totalDocVal);
  document.getElementById('arItemsCountBadge').innerText = `${rows.length} Item (${totalDocQty} Qty)`;

  document.getElementById('arItemsFoot').innerHTML = `
    <tr class="row-total">
      <td colspan="3" class="text-left font-bold">TOTAL DOKUMEN AR:</td>
      <td><strong>${totalDocQty}</strong></td>
      <td colspan="3"></td>
      <td class="font-bold">${formatRupiah(totalDocVal)}</td>
      <td colspan="3"></td>
    </tr>
  `;

  resContainer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

// 9. TAB 4: DATA KEEP & FOLLOW UP CUSTOMER (GOOGLE SHEETS INTEGRATION)
// rawKeepRows, filteredKeepRows, keepCurrentPage, KEEP_PAGE_SIZE telah diinisialisasi secara global di bagian atas

function parseRFC4180CSV(str) {
  const arr = [];
  let quote = false;
  let row = [''];
  for (let c = 0; c < str.length; c++) {
    const cc = str[c], nc = str[c+1];
    if (cc === '"') {
      if (quote && nc === '"') { row[row.length - 1] += '"'; c++; }
      else { quote = !quote; }
    } else if (cc === ',' && !quote) {
      row.push('');
    } else if ((cc === '\r' || cc === '\n') && !quote) {
      if (cc === '\r' && nc === '\n') { c++; }
      arr.push(row);
      row = [''];
    } else {
      row[row.length - 1] += cc;
    }
  }
  if (row.length > 1 || row[0] !== '') arr.push(row);
  return arr;
}
window.parseRFC4180CSV = parseRFC4180CSV;

function parseKeepCSV(csvText, isSilent = false) {
  try {
    if (!csvText || typeof csvText !== 'string') return;
    const table = parseRFC4180CSV(csvText);
    if (!table || table.length < 2) return;

    const headers = table[0].map(h => h.trim());
    const jsonData = [];
    for (let i = 1; i < table.length; i++) {
      const rowArr = table[i];
      if (rowArr.length === 1 && !rowArr[0]) continue;
      const rowObj = {};
      for (let j = 0; j < headers.length; j++) {
        rowObj[headers[j]] = rowArr[j] !== undefined ? rowArr[j] : '';
      }
      rowObj._gsheetsIndex = i - 1;
      // Skip ghost/empty rows from spreadsheet formula artefacts
      const nama = String(rowObj['Nama'] || '').trim();
      const barang = String(rowObj['Barang Keep'] || '').trim();
      const wa = String(rowObj['Nomor WA'] || '').trim();
      const ts = String(rowObj['Timestamp'] || '').trim();
      if (!nama && !barang && !wa && !ts) continue;
      jsonData.push(rowObj);
    }

    if (jsonData.length === 0) return;
    rawKeepRows = jsonData;
    console.log(`Keep CSV parsed successfully (Fast RFC4180): ${rawKeepRows.length} rows`);

    const pill = document.getElementById('keepStatusPill');
    if (pill) {
      pill.innerHTML = `<span>📁 Sumber: Google Sheets Live (${rawKeepRows.length.toLocaleString('id-ID')} Baris Data)</span>`;
    }

    populateKeepPeriodeDropdown();
    populateKeepSosmedDropdown();
    populateAuditPeriodeDropdown();
    applyKeepFilters();

    if (typeof rawCrosellingRows !== 'undefined' && rawCrosellingRows.length > 0 && typeof runARMissingSosmedAudit === 'function') {
      runARMissingSosmedAudit();
    }
  } catch(e) {
    console.error("Error parsing Keep CSV:", e);
  }
}
window.parseKeepCSV = parseKeepCSV;

async function loadKeepData(callbackOrSilent = false, maybeCallback = null) {
  let isSilent = false;
  let callback = null;
  if (typeof callbackOrSilent === 'function') {
    callback = callbackOrSilent;
  } else {
    isSilent = !!callbackOrSilent;
    if (typeof maybeCallback === 'function') callback = maybeCallback;
  }
  const pill = document.getElementById('keepStatusPill');
  if (pill && !isSilent) pill.innerHTML = '<span>⏳ Membaca Data Keep MySQL...</span>';

  // 1. Coba baca langsung dari Database SQL DCMS
  try {
    const resSql = await fetch(`/api/sosmed-keeps?t=${Date.now()}`);
    if (resSql.ok) {
      const json = await resSql.json();
      window.latestKeepBackendKpi = json?.kpi_summary || null;
      if (json && json.success && Array.isArray(json.data) && json.data.length > 0) {
        // Deduplikasi cerdas di client: satukan duplikat ganda jika ada 2 pesan sama dari Fonnte + Baileys
        const deduplicated = [];
        const seenMap = new Map();

        json.data.forEach((item) => {
          const cleanWA = String(item.nomor_wa || '').replace(/\D/g, '');
          const last8 = cleanWA.length >= 8 ? cleanWA.slice(-8) : cleanWA;
          const cleanBarang = String(item.barang_keep || '').toLowerCase().replace(/[^a-z0-9]/g, '');
          const cleanNama = String(item.nama || '').toLowerCase().replace(/[^a-z0-9]/g, '');
          const cleanGroup = String(item.grup_id || item.cabang || item.grup || '').toLowerCase().trim();
          const keepDateKey = (typeof parseDateToISO === 'function' ? parseDateToISO(item.keep_timestamp) : '') || String(item.keep_timestamp || '').slice(0, 10) || 'nodate';
          const dedupeKey = last8 ? `${cleanGroup}_${last8}_${cleanBarang.slice(0, 16)}_${keepDateKey}` : `id_${item.id}`;

          if (seenMap.has(dedupeKey)) {
            const existingIdx = seenMap.get(dedupeKey);
            const existing = deduplicated[existingIdx];
            // Jika baris yang sudah ada belum di-claim tapi item duplikat sudah di-claim, ganti dengan item yang sudah di-claim
            if ((!existing.nama_tim_follow_up && item.nama_tim_follow_up) || (!existing.nomor_fu && item.nomor_fu)) {
              deduplicated[existingIdx] = item;
            }
            return;
          }

          seenMap.set(dedupeKey, deduplicated.length);
          deduplicated.push(item);
        });

        rawKeepRows = deduplicated.map((item, idx) => ({
          'id': item.id || null,
          'Timestamp': item.keep_timestamp || '',
          'Nomor Sender': item.nomor_sender || '',
          'Grup ID': item.grup_id || '',
          'Sender': item.sender || '',
          'GRUP': item.grup || '',
          '!grup': item.jenis_chat || 'GRUP',
          'Nama': item.nama || '',
          'Nomor WA': item.nomor_wa || '',
          'Barang Keep': item.barang_keep || '',
          'Tanggal Ambil': item.tanggal_ambil || '',
          'Catatan': item.catatan || '',
          'Remarks': item.remarks || '',
          'Kode Sosmed': item.kode_sosmed || '',
          'REPORT AR': item.report_ar || '',
          'Omset AR': (!window.IS_GUEST && item.omzet_ar !== null && item.omzet_ar !== undefined) ? Number(item.omzet_ar) : null,
          'Tanggal Input AR': item.tanggal_input_ar || '',
          'AR dari VLOOKUP': item.ar_vlookup || '',
          'Tanggal VLOOKUP': item.tanggal_vlookup || '',
          'Cabang': item.cabang || '',
          'Evidence': item.evidence || '',
          'Nomor Follow Up': item.nomor_follow_up || '',
          'Nama Tim Follow Up': item.nama_tim_follow_up || '',
          'Timestamp FU': item.timestamp_fu || '',
          'Status': item.status || '',
          'Feedback Tim FU': item.feedback_tim_fu || '',
          'NAMA TOKO KOMPETITOR\n(JIKA USER DEAL DI TOKO LAIN)': item.nama_toko_kompetitor || '',
          'USER KREDIT': item.user_kredit || '',
          'PERIODE': item.periode || '',
          'ITEM': item.item || '',
          'HAPUS DATA': 'FALSE',
          'Nomor FU': item.nomor_fu || '',
          _gsheetsIndex: idx
        }));

        let maxId = 0;
        for (let i = 0; i < Math.min(json.data.length, 100); i++) {
          const nid = parseInt(json.data[i].id, 10);
          if (!isNaN(nid) && nid > maxId) maxId = nid;
        }
        if (maxId > 0) {
          latestKnownKeepId = Math.max(latestKnownKeepId, maxId);
        }
        if (json.server_time) {
          lastKeepPollServerTime = json.server_time;
        }

        if (pill) {
          pill.innerHTML = `<span>⚡ Sumber: Realtime MySQL (${rawKeepRows.length.toLocaleString('id-ID')} Data dari Fonnte)</span>`;
        }

        populateKeepPeriodeDropdown();
        populateKeepSosmedDropdown();
        populateAuditPeriodeDropdown();
        populateTab10PeriodeDropdown();
        populateTab14PeriodeDropdown();
        applyKeepFilters();
        renderKeepPage();

        // Mulai polling background realtime data format keep
        startKeepRealtimePolling();

        if (typeof rawCrosellingRows !== 'undefined' && rawCrosellingRows.length > 0 && typeof runARMissingSosmedAudit === 'function') {
          runARMissingSosmedAudit();
        }
        if (typeof loadKeepMonthlyProgressChart === 'function') {
          loadKeepMonthlyProgressChart();
        }
        if (typeof callback === 'function') {
          try { callback(); } catch (cbErr) { console.error('loadKeepData callback error:', cbErr); }
        }
        return;
      }
    }
  } catch (sqlErr) {
    console.warn("Koneksi SQL sosmed-keeps belum siap:", sqlErr);
  }

  // 2. Fallback baca dari CSV lokal jika endpoint SQL kosong / belum siap
  try {
    const candidatePaths = [
      `/workspace-sosmed/keep-data.csv?t=${Date.now()}`,
      `keep-data.csv?t=${Date.now()}`,
      `workspace-sosmed/keep-data.csv?t=${Date.now()}`
    ];

    let csvRes = null;
    for (const p of candidatePaths) {
      try {
        const testRes = await fetch(p);
        if (testRes.ok) {
          csvRes = testRes;
          break;
        }
      } catch (e) {}
    }

    if (csvRes && csvRes.ok) {
      const csvText = await csvRes.text();
      if (csvText && csvText.trim().length > 100) {
        parseKeepCSV(csvText, isSilent);
        if (pill) {
          pill.innerHTML = `<span>📂 Sumber: CSV Lokal (${rawKeepRows.length.toLocaleString('id-ID')} Data)</span>`;
        }
        if (typeof callback === 'function') {
          try { callback(); } catch (cbErr) { console.error('loadKeepData callback error:', cbErr); }
        }
        return;
      }
    }
  } catch (csvErr) {
    console.warn("Fallback CSV gagal:", csvErr);
  }

  // 3. Jika database memang masih kosong (0 data) dan CSV belum tersedia
  rawKeepRows = [];
  filteredKeepRows = [];
  populateKeepPeriodeDropdown();
  populateKeepSosmedDropdown();
  populateAuditPeriodeDropdown();
  applyKeepFilters();
  renderKeepPage();

  if (pill && !isSilent) {
    pill.innerHTML = '<span>⚡ Sumber: Realtime MySQL (0 Data)</span>';
  }
  if (typeof callback === 'function') {
    try { callback(); } catch (cbErr) { console.error('loadKeepData callback error:', cbErr); }
  }
}
window.loadKeepData = loadKeepData;

function renderKeepTable() {
  applyKeepFilters();
  if (typeof currentKeepViewMode !== 'undefined' && currentKeepViewMode === 'dashboard') {
    renderKeepAdminDashboard();
  }
}
window.renderKeepTable = renderKeepTable;

async function exportKeepDataXlsx() {
  const rowsToExport = (typeof filteredKeepRows !== 'undefined' && filteredKeepRows.length > 0)
    ? filteredKeepRows
    : (typeof rawKeepRows !== 'undefined' ? rawKeepRows : []);

  if (!rowsToExport || rowsToExport.length === 0) {
    alert('Tidak ada data Format Keep yang dapat diexport.');
    return;
  }

  const btn = document.getElementById('btnExportKeepXlsx');
  const originalHtml = btn ? btn.innerHTML : '';
  if (btn) {
    btn.disabled = true;
    btn.innerHTML = '<span class="inline-flex items-center gap-1.5"><span class="size-3.5 rounded-full border-2 border-white border-t-transparent animate-spin"></span><span>Memproses...</span></span>';
  }

  try {
    if (typeof XLSX === 'undefined') {
      await new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = '/workspace-sosmed/lib/xlsx.full.min.js';
        s.onload = () => resolve();
        s.onerror = () => reject(new Error('Library XLSX belum termuat.'));
        document.head.appendChild(s);
      });
    }

    const headers = [
      'No', 'Tanggal Keep', 'Timestamp Keep', 'Nama Customer', 'Nomor WhatsApp',
      'Barang Keep', 'Tanggal Ambil', 'Catatan Customer', 'Kode Sosmed', 'Cabang',
      'Report No. AR', 'Nama Tim Follow Up', 'Nomor WhatsApp Tim FU', 'Status Follow Up',
      'Feedback Tim Follow Up', 'Nama Grup WhatsApp', 'Nomor Sender'
    ];

    const data = [headers];

    rowsToExport.forEach((r, idx) => {
      const rawWA = String(r['Nomor WA'] || r['nomor_wa'] || '').replace(/'/g, '').trim();
      const rawFUWA = String(r['Nomor FU'] || r['nomor_fu'] || r['Nomor Follow Up'] || '').replace(/'/g, '').trim();
      const statusText = resolveEffectiveKeepStatus(r);
      const cab = (typeof resolveKeepRecordCabang === 'function') ? resolveKeepRecordCabang(r) : String(r['Cabang'] || r['cabang'] || '-');

      const phoneStr = rawWA ? (rawWA.startsWith('0') || rawWA.startsWith('62') ? "'" + rawWA : rawWA) : '-';
      const fuPhoneStr = rawFUWA ? (rawFUWA.startsWith('0') || rawFUWA.startsWith('62') ? "'" + rawFUWA : rawFUWA) : '-';

      data.push([
        idx + 1,
        r['Tanggal Keep'] || r['tanggal'] || (r['Timestamp'] ? String(r['Timestamp']).split(' ')[0] : '-'),
        r['Timestamp'] || r['keep_timestamp'] || '-',
        r['Nama'] || r['nama'] || '-',
        phoneStr,
        r['Barang Keep'] || r['barang_keep'] || '-',
        r['Tanggal Ambil'] || r['tanggal_ambil'] || '-',
        r['Catatan'] || r['catatan'] || '-',
        r['Kode Sosmed'] || r['kode_sosmed'] || '-',
        cab,
        r['REPORT AR'] || r['report_ar'] || '-',
        r['Nama Tim Follow Up'] || r['nama_tim_follow_up'] || r['fu_name'] || '-',
        fuPhoneStr,
        statusText,
        r['Feedback Tim FU'] || r['feedback'] || r['feedback_tim_fu'] || '-',
        r['GRUP'] || r['grup'] || '-',
        r['Nomor Sender'] || r['nomor_sender'] || '-'
      ]);
    });

    const ws = XLSX.utils.aoa_to_sheet(data);
    ws['!cols'] = [
      { wch: 6 }, { wch: 15 }, { wch: 20 }, { wch: 24 }, { wch: 18 },
      { wch: 34 }, { wch: 15 }, { wch: 30 }, { wch: 14 }, { wch: 15 },
      { wch: 16 }, { wch: 22 }, { wch: 18 }, { wch: 18 }, { wch: 30 },
      { wch: 24 }, { wch: 18 }
    ];

    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Format Keep Customer');

    const now = new Date();
    const dateStr = now.toISOString().slice(0, 10);
    const filterStatus = (document.getElementById('keepFilterStatus')?.value || 'ALL').replace(/[^A-Za-z0-9]/g, '_');
    const filename = `Format_Keep_Customer_${filterStatus}_${dateStr}.xlsx`;

    XLSX.writeFile(wb, filename);

    if (typeof showToast === 'function') {
      showToast(`✅ Berhasil mendownload ${rowsToExport.length} data Format Keep ke Excel!`, 'success');
    } else {
      alert(`✅ Berhasil mendownload ${rowsToExport.length} data Format Keep ke Excel!`);
    }
  } catch (err) {
    console.error('Export Excel error:', err);
    alert('Gagal membuat file Excel: ' + err.message);
  } finally {
    if (btn) {
      btn.disabled = false;
      btn.innerHTML = originalHtml;
    }
  }
}
window.exportKeepDataXlsx = exportKeepDataXlsx;

async function syncLiveKeepData() {
  const btn = document.getElementById('btnSyncKeepData');
  const headerBtn = document.getElementById('headerBtnSyncSheets');
  const originalText = btn ? btn.innerHTML : '';
  const originalHeaderText = headerBtn ? headerBtn.innerHTML : '';
  if (btn) btn.innerHTML = '⏳ Menyegarkan...';
  if (headerBtn) headerBtn.innerHTML = '<span>Refreshing...</span>';

  const prog = startSmoothProgress({
    id: 'sync-live-keep-progress',
    title: '🔄 Muat Ulang Data Realtime',
    detail: 'Menghubungkan & mengambil data format keep dari database DCMS...',
    timeoutMs: 30000
  });

  try {
    // 1. Panggil syncKeep di backend (jika tabel sosmed_keeps masih 0, backend otomatis mengimpor 13k+ baris CSV lokal)
    try {
      const syncRes = await fetch('/api/sync-keep?t=' + Date.now());
      if (syncRes.ok) {
        const syncJson = await syncRes.json();
        if (syncJson && syncJson.imported) {
          console.info("Auto-import CSV berhasil:", syncJson.total_rows);
        }
      }
    } catch (e) {
      console.warn("Sync keep API check skipped:", e);
    }

    // 2. Muat ulang data keep
    await loadKeepData();
    applyKeepFilters();
    prog.complete({
      title: '✅ Data Realtime Berhasil Dimuat!',
      detail: `Total ${rawKeepRows.length.toLocaleString('id-ID')} baris data transaksi siap digunakan`
    });

    if (typeof window.showDcmsToast === 'function') {
      window.showDcmsToast({
        title: 'Database Realtime Terkini',
        message: `Total ${rawKeepRows.length.toLocaleString('id-ID')} baris transaksi termuat langsung dari database.`,
        type: 'success'
      });
    }
  } catch (err) {
    console.error("Refresh error:", err);
    prog.fail({
      title: '❌ Gagal Muat Data Realtime',
      detail: err.message || 'Koneksi ke database DCMS terganggu'
    });
    await loadKeepData();
  } finally {
    if (btn) btn.innerHTML = originalText;
    if (headerBtn) headerBtn.innerHTML = originalHeaderText;
  }
}
window.syncLiveKeepData = syncLiveKeepData;

// Global listener saat background auto-sync selesai memperbarui data
window.addEventListener('dcms:keep-synced', async (e) => {
  console.log('🔄 [Workspace Sosmed] Sinyal dcms:keep-synced diterima dari background sync:', e.detail);
  try {
    if (typeof loadKeepData === 'function') {
      await loadKeepData();
      if (typeof applyKeepFilters === 'function') {
        applyKeepFilters();
      }
    }
  } catch (err) {
    console.warn('Gagal memperbarui tampilan keep:', err);
  }
});

async function openGoogleSheetKeepSyncModal() {
  const modal = document.getElementById('googleSheetKeepSyncModal');
  if (!modal) return;
  const resultBox = document.getElementById('gsKeepSyncResultBox');
  if (resultBox) {
    resultBox.classList.add('hidden');
    resultBox.textContent = '';
  }
  modal.style.display = 'flex';

  const statusBox = document.getElementById('gsKeepLastSyncBox');
  if (statusBox) {
    statusBox.innerHTML = 'Memuat status sinkronisasi terakhir...';
  }

  try {
    const res = await fetch('/api/sosmed-keeps/google-sheet-status?t=' + Date.now(), {
      headers: { 'Accept': 'application/json' },
      cache: 'no-store'
    });
    if (res.ok) {
      const json = await res.json();
      const urlInput = document.getElementById('gsKeepUrlInput');
      const autoToggle = document.getElementById('gsKeepAutoSyncToggle');
      if (urlInput && json.url) urlInput.value = json.url;
      if (autoToggle && typeof json.auto_sync === 'boolean') autoToggle.checked = json.auto_sync;
      if (statusBox) {
        const s = json.last_summary;
        if (s && s.synced_at_formatted) {
          statusBox.innerHTML = `<div class="font-bold text-slate-800">Sync Terakhir: ${escapeHtml(s.synced_at_formatted)} (${escapeHtml(s.trigger || 'manual')})</div><div class="mt-0.5 text-[10px] text-slate-500">${escapeHtml(s.message || '')}</div>`;
        } else {
          statusBox.innerHTML = '<span class="text-slate-500">Belum ada riwayat Smart Sync Google Sheet dari panel ini.</span>';
        }
      }
    }
  } catch (e) {
    if (statusBox) statusBox.innerHTML = '<span class="text-slate-500">Siap menjalankan sinkronisasi manual.</span>';
  }
}
window.openGoogleSheetKeepSyncModal = openGoogleSheetKeepSyncModal;

function closeGoogleSheetKeepSyncModal() {
  const modal = document.getElementById('googleSheetKeepSyncModal');
  if (modal) modal.style.display = 'none';
}
window.closeGoogleSheetKeepSyncModal = closeGoogleSheetKeepSyncModal;

async function executeGoogleSheetKeepSync() {
  const btn = document.getElementById('btnRunGoogleSheetKeepSync');
  const label = document.getElementById('btnRunGoogleSheetKeepSyncLabel');
  const urlInput = document.getElementById('gsKeepUrlInput');
  const scopeSelect = document.getElementById('gsKeepScopeSelect');
  const autoToggle = document.getElementById('gsKeepAutoSyncToggle');
  const resultBox = document.getElementById('gsKeepSyncResultBox');
  const statusBox = document.getElementById('gsKeepLastSyncBox');

  if (btn) btn.disabled = true;
  if (label) label.textContent = 'Menyinkronkan Sheet...';
  if (resultBox) resultBox.classList.add('hidden');

  try {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const res = await fetch('/api/sosmed-keeps/import-google-sheet', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': csrf
      },
      body: JSON.stringify({
        url: urlInput ? urlInput.value.trim() : '',
        scope: scopeSelect ? scopeSelect.value : 'latest',
        auto_sync: autoToggle ? autoToggle.checked : true
      })
    });

    const json = await res.json();
    if (!res.ok || !json.success) {
      throw new Error(json.message || 'Gagal melakukan sinkronisasi Google Sheet.');
    }

    if (resultBox) {
      resultBox.className = 'rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-xs font-semibold text-emerald-800';
      resultBox.textContent = json.message || 'Smart Sync berhasil!';
      resultBox.classList.remove('hidden');
    }

    if (statusBox && json.synced_at_formatted) {
      statusBox.innerHTML = `<div class="font-bold text-slate-800">Sync Terakhir: ${escapeHtml(json.synced_at_formatted)} (manual)</div><div class="mt-0.5 text-[10px] text-slate-500">${escapeHtml(json.message || '')}</div>`;
    }

    await loadKeepData();
    if (typeof populateKeepPeriodeDropdown === 'function') populateKeepPeriodeDropdown();
    if (typeof populateKeepSosmedDropdown === 'function') populateKeepSosmedDropdown();
    if (typeof populateAuditPeriodeDropdown === 'function') populateAuditPeriodeDropdown();
    if (typeof populateTab10PeriodeDropdown === 'function') populateTab10PeriodeDropdown();
    if (typeof populateTab14PeriodeDropdown === 'function') populateTab14PeriodeDropdown();
    applyKeepFilters();

    if (typeof window.showDcmsToast === 'function') {
      window.showDcmsToast({
        title: 'Sync Sheet Data Keep Selesai',
        message: json.message,
        type: 'success'
      });
    }
  } catch (err) {
    if (resultBox) {
      resultBox.className = 'rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs font-semibold text-rose-700';
      resultBox.textContent = err.message || 'Gagal sinkronisasi.';
      resultBox.classList.remove('hidden');
    }
  } finally {
    if (btn) btn.disabled = false;
    if (label) label.textContent = 'Mulai Sync Sekarang';
  }
}
window.executeGoogleSheetKeepSync = executeGoogleSheetKeepSync;

const KEEP_MONTH_WEIGHTS = {
  'januari': 1, 'jan': 1,
  'februari': 2, 'feb': 2,
  'maret': 3, 'mar': 3,
  'april': 4, 'apr': 4,
  'mei': 5, 'may': 5,
  'juni': 6, 'jun': 6,
  'juli': 7, 'jul': 7,
  'agustus': 8, 'aug': 8, 'agu': 8,
  'september': 9, 'sep': 9,
  'oktober': 10, 'oct': 10, 'okt': 10,
  'november': 11, 'nov': 11,
  'desember': 12, 'dec': 12, 'des': 12
};

const KEEP_MONTH_NAMES = {
  1: 'Januari', 2: 'Februari', 3: 'Maret', 4: 'April',
  5: 'Mei', 6: 'Juni', 7: 'Juli', 8: 'Agustus',
  9: 'September', 10: 'Oktober', 11: 'November', 12: 'Desember'
};

function parseKeepPeriodInfo(str) {
  if (!str || typeof str !== 'string') return null;
  const clean = str.trim();
  if (!clean || clean === '-' || clean === 'undefined' || clean === 'null') return null;

  const parts = clean.split(/[-_/ ]+/);
  if (parts.length < 2) return null;
  const mStr = (parts[0] || '').toLowerCase();
  const m = KEEP_MONTH_WEIGHTS[mStr];
  if (!m) return null;

  let y = parseInt(parts[1], 10);
  if (isNaN(y)) return null;
  if (y < 100) y += 2000;

  // Filter out invalid/ghost formula years (e.g. 99 -> 2099 or 1899)
  if (y < 2020 || y > 2040) return null;

  return {
    raw: clean,
    month: m,
    year: y,
    weight: y * 100 + m,
    label: `${KEEP_MONTH_NAMES[m]} ${y}`
  };
}

function getSortedValidKeepPeriods(rows) {
  if (!rows || rows.length === 0) return [];
  const periodMap = new Map();

  rows.forEach(r => {
    const p = String(r['PERIODE'] || '').trim();
    if (p && !periodMap.has(p)) {
      const info = parseKeepPeriodInfo(p);
      if (info) {
        periodMap.set(p, info);
      }
    }
  });

  return Array.from(periodMap.values()).sort((a, b) => b.weight - a.weight);
}

function populateDynamicPeriodSelect(selectId, newestSuffix = ' (Terbaru)') {
  const select = document.getElementById(selectId);
  if (!select || !rawKeepRows || rawKeepRows.length === 0) return;

  const userPicked = select.dataset.userPicked === '1';
  const currentVal = select.value;
  const sortedPeriods = getSortedValidKeepPeriods(rawKeepRows);

  if (sortedPeriods.length === 0) return;

  const newestPeriod = sortedPeriods[0];

  let chosenVal = newestPeriod.raw;
  if (userPicked && (currentVal === 'ALL' || (currentVal && sortedPeriods.some(p => p.raw.toLowerCase() === currentVal.toLowerCase())))) {
    chosenVal = currentVal === 'ALL'
      ? 'ALL'
      : sortedPeriods.find(p => p.raw.toLowerCase() === currentVal.toLowerCase()).raw;
  }

  select.innerHTML = '<option value="ALL">Semua Periode</option>' +
    sortedPeriods.map(p => {
      const isNewest = (p.raw === newestPeriod.raw) ? newestSuffix : '';
      return `<option value="${p.raw}">${p.label}${isNewest}</option>`;
    }).join('');

  select.value = chosenVal;
  select.dispatchEvent(new Event('dcms:sync'));
}

function populateKeepPeriodeDropdown() {
  populateDynamicPeriodSelect('keepFilterPeriode', ' (Terbaru)');
  populateDynamicPeriodSelect('mpFilterPeriode', ' (Terbaru)');
}

function populateAuditPeriodeDropdown() {
  populateDynamicPeriodSelect('auditFilterPeriode', ' (Bulan ini)');
}

function populateTab10PeriodeDropdown() {
  populateDynamicPeriodSelect('tab10FilterPeriode', ' (Terbaru)');
}

function populateTab14PeriodeDropdown() {
  populateDynamicPeriodSelect('tab14FilterPeriode', ' (Terbaru)');
}

function populateKeepSosmedDropdown() {
  const populateTarget = (selectId, onlyMarketplace) => {
    const select = document.getElementById(selectId);
    if (!select) return;

    const currentVal = select.value;
    const uniqueCodes = new Set();
    rawKeepRows.forEach(r => {
      const isMp = isMarketplaceKeep(r);
      if (onlyMarketplace !== null && isMp !== onlyMarketplace) return;
      const code = String(r['Kode Sosmed'] || '').trim();
      if (code && code !== 'undefined') uniqueCodes.add(code);
    });

    const sortedCodes = Array.from(uniqueCodes).sort();
    const allLabel = selectId === 'mpFilterSosmed' ? 'Semua Sosmed' : 'Semua Kode Sosmed';
    select.innerHTML = `<option value="ALL">${allLabel}</option>` +
      sortedCodes.map(c => `<option value="${c}">${c}</option>`).join('');

    if (currentVal && sortedCodes.includes(currentVal)) {
      select.value = currentVal;
    }
    select.dispatchEvent(new Event('dcms:sync'));
  };

  populateTarget('keepFilterSosmed', false);
  populateTarget('mpFilterSosmed', true);
}

// Peta Resmi ID Grup WhatsApp Gadgetmart ke Cabang
const KEEP_GROUP_CABANG_MAP = {
  '120363331030729373@g.us': { cabang: 'BJMC', grup: 'HASIL TIM FU EXPERT' },
  '120363328092703569@g.us': { cabang: 'PONTIANAK', grup: 'GM PTK' },
  '120363309345392029@g.us': { cabang: 'BATULICIN', grup: 'GM BTC' },
  '120363331600007500@g.us': { cabang: 'SAMPIT', grup: 'GM SPT' },
  '120363327077123880@g.us': { cabang: 'BALIKPAPAN', grup: 'GM BPP' },
  '120363327671212528@g.us': { cabang: 'BANJARBARU', grup: 'GM BJB' },
  '6287832697916-1594798567@g.us': { cabang: 'BANJARMASIN AREA', grup: 'TL SOSMED GADGETMART' },
  '120363309019909873@g.us': { cabang: 'TANJUNG', grup: 'GM TJG' },
  '120363327089337045@g.us': { cabang: 'KAPUAS', grup: 'GM KPS' },
  '120363312505493730@g.us': { cabang: 'MARTAPURA', grup: 'GM MTP' },
  '120363329573289564@g.us': { cabang: 'KOTABARU', grup: 'GM KTB' },
  '120363328889884494@g.us': { cabang: 'AMUNTAI', grup: 'GM AMT' },
  '120363295811163792@g.us': { cabang: 'BJMA', grup: 'COD ACC GADGETMART' },
  '120363326647069711@g.us': { cabang: 'PELAIHARI', grup: 'GM PLH' },
  '120363429425612636@g.us': { cabang: 'SUNGAI DANAU', grup: 'GM SDN (SUNGAI DANAU)' },
  '120363374619118540@g.us': { cabang: 'ONLINE', grup: 'REMARKS SHOPEE TOKOPEDIA TIKTOK' },
  '120363428947855050@g.us': { cabang: 'BJMX', grup: 'MISTORE BELITUNG' },
  '120363312009640450@g.us': { cabang: 'BATAS KOTA', grup: 'GM BBK - QMALL' },
  '120363429226529886@g.us': { cabang: 'BJMC', grup: 'Tes BOT' },
};

function resolveKeepRecordCabang(r) {
  if (!r) return '-';
  const rawCab = String(r['Cabang'] || r['cabang'] || '').trim();
  const text = `${rawCab} ${r['Catatan'] || r['catatan'] || ''} ${r['Remarks'] || r['remarks'] || ''} ${r['Barang Keep'] || r['barang_keep'] || ''} ${r['Grup'] || r['grup'] || ''}`;
  if (/\b(SESQ|SES\s*QMALL|SES\s*Q|SAMSUNG\s*QMALL)\b/i.test(text)) {
    return 'SESQ';
  }
  if (rawCab && rawCab !== '-' && rawCab !== '""') return rawCab;
  const gid = r['Grup ID'] || r['grup_id'] || '';
  if (gid && typeof KEEP_GROUP_CABANG_MAP !== 'undefined' && KEEP_GROUP_CABANG_MAP[gid]) {
    return KEEP_GROUP_CABANG_MAP[gid].cabang;
  }
  return '-';
}
window.resolveKeepRecordCabang = resolveKeepRecordCabang;

function isMarketplaceKeep(r) {
  if (!r) return false;
  const cab = resolveKeepRecordCabang(r).trim().toUpperCase();
  if (cab === 'ONLINE' || cab === 'MARKETPLACE') {
    return true;
  }
  const gid = String(r['Grup ID'] || r['grup_id'] || '').trim();
  if (gid === '120363374619118540@g.us') {
    return true;
  }
  return false;
}
window.isMarketplaceKeep = isMarketplaceKeep;

function detectMarketplaceMeta(r) {
  const combined = `${r['Catatan'] || r['catatan'] || ''} ${r['Barang Keep'] || r['barang_keep'] || ''} ${r['Remarks'] || r['remarks'] || ''} ${r['GRUP'] || r['grup'] || ''}`;
  const upper = combined.toUpperCase();
  let channel = 'OTHER';
  let label = 'Online';
  let badgeClass = 'bg-slate-100 border-slate-200 text-slate-700';

  if (/\bSHOPEE\b/i.test(upper)) {
    channel = 'SHOPEE';
    label = 'Shopee';
    badgeClass = 'bg-orange-50 border-orange-200 text-orange-700';
  } else if (/\bTOKOPEDIA|TOKPED\b/i.test(upper)) {
    channel = 'TOKOPEDIA';
    label = 'Tokopedia';
    badgeClass = 'bg-emerald-50 border-emerald-200 text-emerald-700';
  } else if (/\bTIKTOK\b/i.test(upper)) {
    channel = 'TIKTOK';
    label = 'TikTok Shop';
    badgeClass = 'bg-slate-900 border-slate-700 text-white';
  }

  // Ekstrak nomor pesanan marketplace (mis. 261212NXS5CAN4 / 261212MMBV5UPA)
  const noteText = String(r['Catatan'] || r['catatan'] || '').trim();
  const orderMatch = noteText.match(/\b([0-9]{6}[A-Z0-9]{6,14}|INV\/\d{8}\/[A-Z0-9\/]+|\d{14,20})\b/i);
  const orderNo = orderMatch ? orderMatch[1] : '';

  if (channel === 'OTHER' && orderNo && /^[0-9]{6}[A-Z0-9]{6,}$/.test(orderNo)) {
    channel = 'SHOPEE';
    label = 'Shopee';
    badgeClass = 'bg-orange-50 border-orange-200 text-orange-700';
  }

  return { channel, label, badgeClass, orderNo };
}
window.detectMarketplaceMeta = detectMarketplaceMeta;

function resolveKeepRowRef(ref) {
  if (typeof ref === 'string' && ref.startsWith('mp:')) {
    const mpIdx = parseInt(ref.slice(3), 10);
    return filteredMarketplaceRows[mpIdx] || null;
  }
  if (typeof ref === 'string' && ref.startsWith('id:')) {
    const targetId = ref.slice(3);
    return rawKeepRows.find(r => String(r.id) === targetId) || null;
  }
  return filteredKeepRows[ref] || null;
}

function rerenderAllKeepTables() {
  renderKeepPage();
  if (typeof renderMarketplacePage === 'function') {
    renderMarketplacePage();
  }
}

function isKeepDeletedInGroup(r) {
  if (!r) return false;
  const st = String(r['Status'] || r.status || '').trim().toUpperCase();
  return st === 'DIHAPUS GRUP' || st === 'HAPUS GRUP' || st === 'DELETED_IN_GROUP' || st === 'HAPUS';
}
window.isKeepDeletedInGroup = isKeepDeletedInGroup;

function isKeepUnassigned(r) {
  if (!r || isKeepDeletedInGroup(r)) return false;
  const fuName = String(r['Nama Tim Follow Up'] || r['nama_tim_follow_up'] || r['fu_name'] || '').trim();
  const rawFU = String(r['Nomor Follow Up'] || r['nomor_follow_up'] || r['Nomor FU'] || r['nomor_fu'] || '').trim();
  const cleanDigits = rawFU.replace(/\D/g, '');
  const hasPIC = (fuName && fuName !== '-' && fuName !== '""') || (cleanDigits.length >= 8);
  return !hasPIC;
}
window.isKeepUnassigned = isKeepUnassigned;

function hasValidReportAR(r) {
  if (!r) return false;
  const ar = String(r['REPORT AR'] ?? r.report_ar ?? '').trim();
  if (!ar) return false;
  const norm = ar.toUpperCase();
  return norm !== '-' && norm !== '—' && norm !== '--' && norm !== '""' && norm !== 'NULL' && norm !== 'N/A' && norm !== 'NA';
}
window.hasValidReportAR = hasValidReportAR;

function resolveEffectiveKeepStatus(r) {
  if (!r) return 'PENDING';
  const rawSt = String(r['Status'] ?? r.status ?? '').trim().toUpperCase();
  if (
    rawSt === 'DIHAPUS GRUP' ||
    rawSt === 'HAPUS GRUP' ||
    rawSt === 'DELETED_IN_GROUP' ||
    rawSt === 'HAPUS' ||
    rawSt === 'NEED TO CHECK' ||
    rawSt === 'LOSE' ||
    rawSt === 'TAKE OUT' ||
    rawSt.includes('CANCEL') ||
    rawSt.includes('BATAL')
  ) {
    return rawSt;
  }
  if (hasValidReportAR(r)) {
    return 'WIN';
  }
  if (
    (!rawSt || rawSt === 'PENDING' || rawSt === 'BELUM DIINPUT' || rawSt === 'BELUM DI-CLAIM' || rawSt === 'NEW' || rawSt === 'UNASSIGN') &&
    typeof isKeepUnassigned === 'function' &&
    !isKeepUnassigned(r)
  ) {
    return 'ON PROGRESS';
  }
  return rawSt || 'PENDING';
}
window.resolveEffectiveKeepStatus = resolveEffectiveKeepStatus;

function formatKeepClosingRate(winCount, totalCount) {
  if (!totalCount || totalCount <= 0) return '0.00';
  return ((winCount / totalCount) * 100).toFixed(2);
}
window.formatKeepClosingRate = formatKeepClosingRate;

function extractCleanArDigits(val) {
  const digits = String(val || '').replace(/\D/g, '');
  if (digits.length < 4 || /^0+$/.test(digits)) return '';
  return digits;
}

function resolveCrossSellingOmzetForKeepRow(r) {
  if (!r || window.IS_GUEST) return null;
  if (typeof r['Omset AR'] === 'number' && !Number.isNaN(r['Omset AR'])) {
    return r['Omset AR'];
  }
  const arDigits = extractCleanArDigits(r['REPORT AR'] || r.report_ar || '');
  if (!arDigits || !Array.isArray(rawCrosellingRows) || rawCrosellingRows.length === 0) {
    return null;
  }
  let matched = false;
  let sum = 0;
  for (let i = 0; i < rawCrosellingRows.length; i++) {
    const cr = rawCrosellingRows[i];
    const crDigits = String(cr['Document Number'] || cr.document_number || '').replace(/\D/g, '');
    if (crDigits === arDigits) {
      matched = true;
      sum += Number(cr['Harga Jual'] || cr.harga_jual || 0) || 0;
    }
  }
  return matched ? Math.round(sum * 100) / 100 : null;
}

function computeKeepCrossSellingOmzetStats(rows) {
  if (window.IS_GUEST || !Array.isArray(rows) || rows.length === 0) {
    return { totalOmzet: 0, matchedArCount: 0, winWithArCount: 0 };
  }
  const seenWinAr = new Set();
  const seenMatchedAr = new Set();
  let totalOmzet = 0;

  rows.forEach(r => {
    if (resolveEffectiveKeepStatus(r) !== 'WIN') return;
    const arDigits = extractCleanArDigits(r['REPORT AR'] || r.report_ar || '');
    if (!arDigits || seenWinAr.has(arDigits)) return;
    seenWinAr.add(arDigits);

    const omzet = resolveCrossSellingOmzetForKeepRow(r);
    if (typeof omzet === 'number' && !Number.isNaN(omzet)) {
      totalOmzet += omzet;
      seenMatchedAr.add(arDigits);
    }
  });

  return {
    totalOmzet: Math.round(totalOmzet * 100) / 100,
    matchedArCount: seenMatchedAr.size,
    winWithArCount: seenWinAr.size,
  };
}

function formatReportArOmzetBadgeHtml(r, hasArDoc) {
  if (!hasArDoc) return '';
  if (window.IS_GUEST) return '';
  const omzet = resolveCrossSellingOmzetForKeepRow(r);
  if (typeof omzet === 'number' && !Number.isNaN(omzet)) {
    return `<span class="inline-flex items-center rounded-md bg-teal-50 border border-teal-200/80 px-1.5 py-0.5 text-[10px] font-bold text-teal-700 font-mono whitespace-nowrap" title="Total Omset dari File Cross-Selling">${formatRupiah(omzet)}</span>`;
  }
  return `<span class="text-[10px] font-medium text-slate-400 whitespace-nowrap" title="Nomor AR belum tercatat di file Cross-Selling">Belum di Crosselling</span>`;
}

function setKeepKpiBannerMetrics(idMap, counts) {
  const total = counts.total || 0;
  const setText = (id, text) => {
    if (!id) return;
    const el = document.getElementById(id);
    if (el) el.innerText = text;
  };
  const ratioPct = (part) => `${formatKeepClosingRate(part, total)}%`;

  setText(idMap.totalCount, total.toLocaleString('id-ID'));
  setText(idMap.totalRatio, ratioPct(total));
  setText(idMap.unassignCount, (counts.unassign || 0).toLocaleString('id-ID'));
  setText(idMap.unassignRatio, ratioPct(counts.unassign || 0));
  setText(idMap.winCount, (counts.win || 0).toLocaleString('id-ID'));
  setText(idMap.winRatio, ratioPct(counts.win || 0));
  setText(idMap.needToCheckCount, (counts.needToCheck || 0).toLocaleString('id-ID'));
  setText(idMap.needToCheckRatio, ratioPct(counts.needToCheck || 0));
  setText(idMap.progressCount, (counts.progress || 0).toLocaleString('id-ID'));
  setText(idMap.progressRatio, ratioPct(counts.progress || 0));
  setText(idMap.loseCount, (counts.lose || 0).toLocaleString('id-ID'));
  setText(idMap.loseRatio, ratioPct(counts.lose || 0));
  setText(idMap.closingRate, ratioPct(counts.win || 0));
  setText(idMap.closingRateFraction, `${(counts.win || 0).toLocaleString('id-ID')}/${total.toLocaleString('id-ID')}`);
  if (idMap.totalOmzet) {
    if (window.IS_GUEST) {
      setText(idMap.totalOmzet, 'Rp ••••••');
      setText(idMap.totalOmzetBadge, 'Terbatas');
      setText(idMap.totalOmzetSub, 'Disembunyikan untuk Guest');
    } else {
      const omzet = Number(counts.totalOmzet || 0);
      const matched = Number(counts.matchedArCount || 0);
      const winWithAr = Number(counts.winWithArCount || 0);
      setText(idMap.totalOmzet, formatRupiah(omzet));
      setText(idMap.totalOmzetBadge, `${matched.toLocaleString('id-ID')} AR`);
      setText(idMap.totalOmzetSub, winWithAr > matched ? `${matched}/${winWithAr} AR WIN di Crosselling` : 'Sumber: File Cross-Selling');
    }
  }
}

function updateKeepActiveCardStyle(currentStatus) {
  const cards = {
    'ALL': document.getElementById('cardKeepTotal'),
    'UNASSIGN': document.getElementById('cardKeepUnassign'),
    'WIN': document.getElementById('cardKeepWin'),
    'NEED TO CHECK': document.getElementById('cardKeepNeedToCheck'),
    'ON PROGRESS': document.getElementById('cardKeepProgress'),
    'LOSE': document.getElementById('cardKeepLose')
  };

  const ringClasses = [
    'ring-2', 'ring-brand-500', 'ring-emerald-500', 'ring-amber-500', 'ring-sky-500', 'ring-rose-500',
    'bg-brand-50/40', 'bg-emerald-50/50', 'bg-amber-50/50', 'bg-sky-50/50', 'bg-rose-50/50', 'shadow-md'
  ];

  Object.values(cards).forEach(el => {
    if (el) el.classList.remove(...ringClasses);
  });

  const st = (currentStatus || 'ALL').toUpperCase();
  if (st === 'WIN') {
    cards['WIN']?.classList.add('ring-2', 'ring-emerald-500', 'bg-emerald-50/50', 'shadow-md');
  } else if (st === 'NEED TO CHECK') {
    cards['NEED TO CHECK']?.classList.add('ring-2', 'ring-amber-500', 'bg-amber-50/50', 'shadow-md');
  } else if (st.includes('PROGRESS')) {
    cards['ON PROGRESS']?.classList.add('ring-2', 'ring-sky-500', 'bg-sky-50/50', 'shadow-md');
  } else if (st === 'LOSE' || st === 'TAKE OUT' || st.includes('CANCEL') || st.includes('BATAL')) {
    cards['LOSE']?.classList.add('ring-2', 'ring-rose-500', 'bg-rose-50/50', 'shadow-md');
  } else if (st === 'ALL') {
    cards['ALL']?.classList.add('ring-2', 'ring-brand-500', 'bg-brand-50/40', 'shadow-md');
  }
}

// =========================================================================
// FRONTEND PERFORMANCE OPTIMIZATION: UNIVERSAL DEBOUNCE
// =========================================================================
window.__dcmsDebounceTimers = window.__dcmsDebounceTimers || {};
function dcmsDebounce(keyOrFunc, fnOrWait = 250, waitMs = 150) {
  if (typeof keyOrFunc === 'string' && typeof fnOrWait === 'function') {
    clearTimeout(window.__dcmsDebounceTimers[keyOrFunc]);
    const delay = typeof waitMs === 'number' ? waitMs : 150;
    window.__dcmsDebounceTimers[keyOrFunc] = setTimeout(fnOrWait, delay);
    return;
  }
  const func = keyOrFunc;
  const wait = typeof fnOrWait === 'number' ? fnOrWait : 250;
  let timeout;
  return function(...args) {
    const context = this;
    clearTimeout(timeout);
    timeout = setTimeout(() => func.apply(context, args), wait);
  };
}
window.dcmsDebounce = dcmsDebounce;

const debouncedApplyKeepFilters = dcmsDebounce(() => {
  if (typeof applyKeepFilters === 'function') applyKeepFilters();
}, 250);
window.debouncedApplyKeepFilters = debouncedApplyKeepFilters;

const debouncedApplyAutoFuFilter = dcmsDebounce(() => {
  if (typeof applyAutoFuFilter === 'function') applyAutoFuFilter();
}, 250);
window.debouncedApplyAutoFuFilter = debouncedApplyAutoFuFilter;

function applyKeepFilters() {
  if (!rawKeepRows || rawKeepRows.length === 0) return;

  const periodVal = document.getElementById('keepFilterPeriode') ? document.getElementById('keepFilterPeriode').value : 'ALL';
  const sosmedVal = document.getElementById('keepFilterSosmed') ? document.getElementById('keepFilterSosmed').value : 'ALL';
  const statusVal = document.getElementById('keepFilterStatus') ? document.getElementById('keepFilterStatus').value : 'ALL';
  const tanggalVal = document.getElementById('keepFilterTanggal') ? document.getElementById('keepFilterTanggal').value : '';
  const reportARVal = (document.getElementById('keepFilterReportAR') ? document.getElementById('keepFilterReportAR').value : '').trim().toLowerCase();
  const keyword = (document.getElementById('keepSearchInput') ? document.getElementById('keepSearchInput').value : '').trim().toLowerCase();

  // Update counter badge Marketplace pada header Format Keep
  const mpAllBadge = document.getElementById('keepMarketplaceBadgeCount');
  if (mpAllBadge) {
    const mpCount = rawKeepRows.filter(r => isMarketplaceKeep(r) && !isKeepDeletedInGroup(r)).length;
    mpAllBadge.innerText = mpCount.toLocaleString('id-ID');
  }

  // 1. Filter dasar (Periode, Kode Sosmed, Tanggal, Report AR, dan Keyword Pencarian) — pisahkan cabang ONLINE ke Dashboard Marketplace
  const baseRows = rawKeepRows.filter(r => {
    if (isMarketplaceKeep(r)) return false;

    // 1. Period filter
    if (periodVal !== 'ALL') {
      const p = String(r['PERIODE'] || '').trim().toLowerCase();
      if (p !== periodVal.toLowerCase()) return false;
    }

    // 2. Sosmed filter
    if (sosmedVal !== 'ALL') {
      const s = String(r['Kode Sosmed'] || '').trim();
      if (s !== sosmedVal) return false;
    }

    // 3. Filter Tanggal Format Keep (Timestamp Google Sheets)
    if (tanggalVal) {
      const keepDateIso = parseDateToISO(r['Timestamp']);
      if (keepDateIso !== tanggalVal) return false;
    }

    // 4. Filter by Report No. AR
    if (reportARVal) {
      const repAR = String(r['REPORT AR'] || '').toLowerCase();
      if (!repAR.includes(reportARVal)) return false;
    }

    // 5. Keyword search (ID, Name, Phone, Item, AR, Notes, Cabang, Sosmed, Tim FU)
    if (keyword) {
      const cab = resolveKeepRecordCabang(r);
      const fuName = String(r['Nama Tim Follow Up'] || r['nama_tim_follow_up'] || '');
      const fuPhone = String(r['Nomor FU'] || r['nomor_fu'] || r['Nomor Follow Up'] || '');
      const rowIdTag = r.id ? `#${r.id} ${r.id}` : '';
      const combined = `${rowIdTag} ${r['Nama'] || ''} ${r['Nomor WA'] || ''} ${r['Barang Keep'] || ''} ${r['REPORT AR'] || ''} ${r['Catatan'] || ''} ${r['Feedback Tim FU'] || ''} ${cab} ${r['Kode Sosmed'] || ''} ${fuName} ${fuPhone}`.toLowerCase();
      if (!combined.includes(keyword)) return false;
    }

    return true;
  });

  // 2. Hitung Summary KPI Stats dari kpiRows (mengecualikan keep yang dihapus dari grup WA)
  const kpiRows = baseRows.filter(r => !isKeepDeletedInGroup(r));
  let winCount = 0;
  let needToCheckCount = 0;
  let progressCount = 0;
  let loseCount = 0;
  let unassignCount = 0;

  kpiRows.forEach(r => {
    const st = resolveEffectiveKeepStatus(r);
    if (isKeepUnassigned(r)) unassignCount++;

    if (st === 'WIN') winCount++;
    else if (st === 'NEED TO CHECK') needToCheckCount++;
    else if (st.includes('PROGRESS')) progressCount++;
    else if (st === 'LOSE' || st === 'TAKE OUT' || st.includes('CANCEL') || st.includes('BATAL')) loseCount++;
  });

  const total = kpiRows.length;
  const keepOmzetStats = computeKeepCrossSellingOmzetStats(kpiRows);

  setKeepKpiBannerMetrics({
    totalCount: 'keepTotalCount',
    totalRatio: 'keepTotalRatio',
    unassignCount: 'keepUnassignCount',
    unassignRatio: 'keepUnassignRatio',
    winCount: 'keepWinCount',
    winRatio: 'keepWinRatio',
    needToCheckCount: 'keepNeedToCheckCount',
    needToCheckRatio: 'keepNeedToCheckRatio',
    progressCount: 'keepProgressCount',
    progressRatio: 'keepProgressRatio',
    loseCount: 'keepLoseCount',
    loseRatio: 'keepLoseRatio',
    closingRate: 'keepClosingRate',
    closingRateFraction: 'keepClosingRateFraction',
    totalOmzet: 'keepTotalOmzet',
    totalOmzetBadge: 'keepTotalOmzetBadge',
    totalOmzetSub: 'keepTotalOmzetSub',
  }, {
    total,
    unassign: unassignCount,
    win: winCount,
    needToCheck: needToCheckCount,
    progress: progressCount,
    lose: loseCount,
    totalOmzet: keepOmzetStats.totalOmzet,
    matchedArCount: keepOmzetStats.matchedArCount,
    winWithArCount: keepOmzetStats.winWithArCount,
  });

  // Render / Update Dashboard Top Performance OLA / SLA Cabang (tanpa baris yang dihapus dari grup)
  if (typeof renderBranchOLADashboard === 'function') {
    renderBranchOLADashboard(kpiRows);
  }

  // 3. Terapkan Filter Status pada data tabel
  if (statusVal === 'ALL') {
    filteredKeepRows = baseRows;
  } else if (statusVal === 'DIHAPUS GRUP') {
    filteredKeepRows = baseRows.filter(r => isKeepDeletedInGroup(r));
  } else if (statusVal === 'UNASSIGN') {
    filteredKeepRows = kpiRows.filter(r => isKeepUnassigned(r));
  } else if (statusVal === 'OLA_OVERDUE') {
    filteredKeepRows = kpiRows.filter(r => {
      const ola = getKeepOLAMeta(r);
      return !ola.isClaimed && ola.isOverdue;
    });
  } else if (statusVal === 'OLA_PENDING') {
    filteredKeepRows = kpiRows.filter(r => {
      const ola = getKeepOLAMeta(r);
      return !ola.isClaimed;
    });
  } else {
    filteredKeepRows = kpiRows.filter(r => {
      const st = resolveEffectiveKeepStatus(r);
      if (statusVal === 'ON PROGRESS') {
        return st.includes('PROGRESS');
      }
      if (statusVal === 'LOSE') {
        return st === 'LOSE' || st === 'TAKE OUT' || st.includes('CANCEL') || st.includes('BATAL');
      }
      return st === statusVal.toUpperCase();
    });
  }

  // 4. Update visual active ring pada kartu metrik
  updateKeepActiveCardStyle(statusVal);

  let activeKeepCount = 0;
  if (document.getElementById('keepFilterPeriode') && document.getElementById('keepFilterPeriode').value !== 'ALL') activeKeepCount++;
  if (document.getElementById('keepFilterSosmed') && document.getElementById('keepFilterSosmed').value !== 'ALL') activeKeepCount++;
  if (document.getElementById('keepFilterTanggal') && document.getElementById('keepFilterTanggal').value) activeKeepCount++;
  if (document.getElementById('keepFilterStatus') && document.getElementById('keepFilterStatus').value !== 'ALL') activeKeepCount++;
  if (document.getElementById('keepSearchInput') && document.getElementById('keepSearchInput').value.trim()) activeKeepCount++;
  const badgeKeep = document.getElementById('keepFilterActiveCount');
  if (badgeKeep) badgeKeep.innerText = activeKeepCount;

  keepCurrentPage = 1;
  renderKeepPage();

  if (typeof applyMarketplaceFilters === 'function') {
    applyMarketplaceFilters();
  }
}

function toggleKeepFiltersSection() {
  const el = document.getElementById('keepFilterSection');
  if (el) {
    el.style.display = (el.style.display === 'none' ? 'flex' : 'none');
  }
}

function toggleAuditFiltersSection() {
  const el = document.getElementById('auditFilterSection');
  if (el) {
    el.style.display = (el.style.display === 'none' ? 'flex' : 'none');
  }
}

function sanitizeKeepAutofill() {
  const searchInputs = [
    { id: 'keepSearchInput', callback: () => { if (typeof toggleKeepClearBtn === 'function') toggleKeepClearBtn(); if (typeof applyKeepFilters === 'function') applyKeepFilters(); } },
    { id: 'fu12SearchInput', callback: () => { if (typeof toggleFu12ClearBtn === 'function') toggleFu12ClearBtn(); if (typeof applyAutoFuFilter === 'function') applyAutoFuFilter(); } },
    { id: 'csSearchInput', callback: () => { if (typeof filterCustomerSegmentationTable === 'function') filterCustomerSegmentationTable(); } },
    { id: 'auditSearchInput', callback: () => { if (typeof filterAuditTable === 'function') filterAuditTable(); } },
    { id: 'claimsSearchInput', callback: () => { if (typeof filterClaimsTable === 'function') filterClaimsTable(); } },
    { id: 'omniSearchInput', callback: () => { if (typeof filterOmniChats === 'function') filterOmniChats(); } },
    { id: 'arInputSearch', callback: null }
  ];

  searchInputs.forEach(item => {
    const inp = document.getElementById(item.id);
    if (!inp) return;
    const val = (inp.value || '').trim();
    if (val.includes('@') || val.toLowerCase().includes('admin') || val.toLowerCase().includes('.com')) {
      inp.value = '';
      if (typeof item.callback === 'function') item.callback();
    }
  });

  // Generic sanitizer for all search inputs
  try {
    document.querySelectorAll('input[type="search"], input[name*="search"], input[id*="Search"], input[id*="search"], input[placeholder*="Cari"], input[placeholder*="Search"]').forEach(inp => {
      const val = (inp.value || '').trim();
      if (val.includes('@') || val.toLowerCase().includes('admin') || val.toLowerCase().includes('.com')) {
        inp.value = '';
        inp.dispatchEvent(new Event('input', { bubbles: true }));
        inp.dispatchEvent(new Event('change', { bubbles: true }));
      }
    });
  } catch (e) {}
}
window.sanitizeKeepAutofill = sanitizeKeepAutofill;

function toggleKeepClearBtn() {
  const inp = document.getElementById('keepSearchInput');
  const btn = document.getElementById('btnClearKeepSearch');
  if (!btn) return;
  if (inp && inp.value.trim().length > 0) {
    btn.classList.remove('hidden');
    btn.classList.add('flex');
  } else {
    btn.classList.remove('flex');
    btn.classList.add('hidden');
  }
}
window.toggleKeepClearBtn = toggleKeepClearBtn;

function clearKeepSearchInput() {
  const inp = document.getElementById('keepSearchInput');
  if (inp) {
    inp.value = '';
    inp.focus();
  }
  toggleKeepClearBtn();
  applyKeepFilters();
}
window.clearKeepSearchInput = clearKeepSearchInput;

function resetKeepFilters() {
  const kSel = document.getElementById('keepFilterPeriode');
  if (kSel) {
    delete kSel.dataset.userPicked;
    kSel.value = kSel.options.length > 1 ? kSel.options[1].value : 'ALL';
    kSel.dispatchEvent(new Event('dcms:sync'));
  }
  const sSel = document.getElementById('keepFilterSosmed');
  if (sSel) {
    sSel.value = 'ALL';
    sSel.dispatchEvent(new Event('dcms:sync'));
  }
  const stSel = document.getElementById('keepFilterStatus');
  if (stSel) {
    stSel.value = 'ALL';
    stSel.dispatchEvent(new Event('dcms:sync'));
  }
  if (document.getElementById('keepFilterTanggal')) document.getElementById('keepFilterTanggal').value = '';
  if (document.getElementById('keepFilterReportAR')) document.getElementById('keepFilterReportAR').value = '';
  if (document.getElementById('keepSearchInput')) document.getElementById('keepSearchInput').value = '';
  toggleKeepClearBtn();
  applyKeepFilters();
}

async function refreshAndResetKeepFilters() {
  const kSel = document.getElementById('keepFilterPeriode');
  if (kSel) delete kSel.dataset.userPicked;
  await loadKeepData(false);
  resetKeepFilters();
}
window.refreshAndResetKeepFilters = refreshAndResetKeepFilters;

function filterByKeepStatus(targetStatus) {
  const statusEl = document.getElementById('keepFilterStatus');
  if (!statusEl) return;
  const currentVal = (statusEl.value || 'ALL').toUpperCase();
  const targetVal = (targetStatus || 'ALL').toUpperCase();

  // Toggle kembali ke ALL jika kartu yang sama diklik dua kali
  if (currentVal === targetVal && targetVal !== 'ALL') {
    statusEl.value = 'ALL';
  } else {
    statusEl.value = targetStatus;
  }
  applyKeepFilters();
}
window.filterByKeepStatus = filterByKeepStatus;

function changeKeepPage(delta) {
  const maxPage = Math.max(1, Math.ceil(filteredKeepRows.length / KEEP_PAGE_SIZE));
  const newPage = keepCurrentPage + delta;
  if (newPage >= 1 && newPage <= maxPage) {
    keepCurrentPage = newPage;
    renderKeepPage();
  }
}

function getCustomerInitials(name) {
  if (!name || name === '-') return 'CU';
  const clean = String(name).replace(/[^a-zA-Z0-9\s]/g, '').trim();
  const parts = clean.split(/\s+/).filter(Boolean);
  if (parts.length === 0) return 'CU';
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return (parts[0][0] + parts[1][0]).toUpperCase();
}

function formatKeepDisplayDate(ts) {
  if (!ts) return '-';
  const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  if (typeof ts === 'number') {
    if (typeof XLSX !== 'undefined' && XLSX.SSF && XLSX.SSF.parse_date_code) {
      const d = XLSX.SSF.parse_date_code(ts);
      if (d) {
        const mStr = months[(d.m - 1) % 12] || 'Jan';
        return `${d.d} ${mStr} ${d.y}`;
      }
    }
  }
  if (ts instanceof Date) {
    return `${ts.getDate()} ${months[ts.getMonth()]} ${ts.getFullYear()}`;
  }
  if (typeof ts === 'string') {
    const trimmed = ts.trim();
    if (trimmed.endsWith('Z') || trimmed.includes('+00:00')) {
      try {
        const d = new Date(trimmed);
        if (!isNaN(d.getTime())) {
          const dWITA = new Date(d.toLocaleString('en-US', { timeZone: 'Asia/Makassar' }));
          return `${dWITA.getDate()} ${months[dWITA.getMonth()]} ${dWITA.getFullYear()}`;
        }
      } catch (e) {}
    }
    // 1. ISO format: 2026-11-05 or 2026-11-05T21:10:56... or 2026-11-05 21:10:56
    const datePart = trimmed.split('T')[0].split(' ')[0];
    const isoParts = datePart.split('-');
    if (isoParts.length === 3 && isoParts[0].length === 4) {
      const y = isoParts[0];
      const m = parseInt(isoParts[1], 10);
      const day = parseInt(isoParts[2], 10);
      if (!isNaN(day) && !isNaN(m) && m >= 1 && m <= 12) {
        return `${day} ${months[m - 1]} ${y}`;
      }
    }
    // 2. Slash format: 11/1/2026 or 1/11/2026 or 11/01/2026
    const slashParts = datePart.split('/');
    if (slashParts.length >= 3) {
      const p0 = parseInt(slashParts[0], 10);
      const p1 = parseInt(slashParts[1], 10);
      let y = slashParts[2].trim();
      if (y.length === 2) y = '20' + y;
      if (!isNaN(p0) && !isNaN(p1)) {
        let day, m;
        if (p0 > 12) {
          day = p0;
          m = p1;
        } else if (p1 > 12) {
          day = p1;
          m = p0;
        } else {
          m = p0;
          day = p1;
        }
        if (m >= 1 && m <= 12) {
          return `${day} ${months[m - 1]} ${y}`;
        }
      }
    }
    return ts;
  }
  return String(ts);
}

function formatKeepDisplayTime(ts) {
  if (!ts) return '-';
  if (ts instanceof Date) {
    const h = String(ts.getHours()).padStart(2, '0');
    const m = String(ts.getMinutes()).padStart(2, '0');
    const s = String(ts.getSeconds()).padStart(2, '0');
    return `${h}:${m}:${s} WITA`;
  }
  if (typeof ts === 'string') {
    const trimmed = ts.trim();
    // Jika timestamp memiliki penanda UTC (akhiran Z atau +00:00), konversikan ke timezone WITA (UTC+8)
    if (trimmed.endsWith('Z') || trimmed.includes('+00:00')) {
      try {
        const d = new Date(trimmed);
        if (!isNaN(d.getTime())) {
          const timeStr = d.toLocaleTimeString('id-ID', { timeZone: 'Asia/Makassar', hour12: false, hour: '2-digit', minute: '2-digit', second: '2-digit' });
          return `${timeStr.replace(/\./g, ':')} WITA`;
        }
      } catch (e) {}
    }
    if (trimmed.includes('T') || trimmed.includes(' ')) {
      const timePart = trimmed.includes('T') ? trimmed.split('T')[1] : trimmed.split(' ')[1];
      if (timePart) {
        const cleanTime = timePart.split('.')[0].split('+')[0].split('Z')[0].trim();
        const parts = cleanTime.split(':');
        if (parts.length >= 2) {
          const h = parts[0].padStart(2, '0');
          const m = parts[1].padStart(2, '0');
          const s = (parts[2] || '00').padStart(2, '0');
          return `${h}:${m}:${s} WITA`;
        }
      }
    }
    const colonParts = trimmed.split(':');
    if (colonParts.length >= 2 && colonParts.length <= 3 && trimmed.length <= 8) {
      const h = colonParts[0].padStart(2, '0');
      const m = colonParts[1].padStart(2, '0');
      const s = (colonParts[2] || '00').padStart(2, '0');
      return `${h}:${m}:${s} WITA`;
    }
    try {
      const d = new Date(trimmed);
      if (!isNaN(d.getTime())) {
        const h = String(d.getHours()).padStart(2, '0');
        const m = String(d.getMinutes()).padStart(2, '0');
        const s = String(d.getSeconds()).padStart(2, '0');
        return `${h}:${m}:${s} WITA`;
      }
    } catch (e) {}
  }
  return '-';
}
window.formatKeepDisplayTime = formatKeepDisplayTime;

function parseKeepDateObj(ts) {
  if (!ts) return null;
  if (ts instanceof Date) return isNaN(ts.getTime()) ? null : ts;

  if (typeof ts === 'number') {
    if (ts > 30000 && ts < 60000) {
      const ms = (ts - 25569) * 86400 * 1000;
      const d = new Date(ms);
      return isNaN(d.getTime()) ? null : d;
    }
  }

  if (typeof ts === 'string') {
    const trimmed = ts.trim();
    if (!trimmed || trimmed === '-') return null;

    if (trimmed.endsWith('Z') || trimmed.includes('+00:00')) {
      const d = new Date(trimmed);
      if (!isNaN(d.getTime())) return d;
    }

    if (!isNaN(Number(trimmed)) && !trimmed.includes(':') && !trimmed.includes('-') && !trimmed.includes('/')) {
      const num = Number(trimmed);
      if (num > 30000 && num < 60000) {
        const ms = (num - 25569) * 86400 * 1000;
        const d = new Date(ms);
        if (!isNaN(d.getTime())) return d;
      }
    }

    const isoMatch = trimmed.match(/^(\d{4})[-/](\d{1,2})[-/](\d{1,2})(?:[ T](\d{1,2}):(\d{1,2})(?::(\d{1,2}))?)?/);
    if (isoMatch) {
      const y = parseInt(isoMatch[1], 10);
      const m = parseInt(isoMatch[2], 10) - 1;
      const d = parseInt(isoMatch[3], 10);
      const hh = parseInt(isoMatch[4] || '0', 10);
      const mm = parseInt(isoMatch[5] || '0', 10);
      const ss = parseInt(isoMatch[6] || '0', 10);
      const dateObj = new Date(y, m, d, hh, mm, ss);
      if (!isNaN(dateObj.getTime())) return dateObj;
    }

    const slashMatch = trimmed.match(/^(\d{1,2})[-/](\d{1,2})[-/](\d{2,4})(?:[ T](\d{1,2}):(\d{1,2})(?::(\d{1,2}))?)?/);
    if (slashMatch) {
      let p0 = parseInt(slashMatch[1], 10);
      let p1 = parseInt(slashMatch[2], 10);
      let y = parseInt(slashMatch[3], 10);
      if (y < 100) y += 2000;
      let d, m;
      if (p0 > 12) {
        d = p0; m = p1 - 1;
      } else if (p1 > 12) {
        d = p1; m = p0 - 1;
      } else {
        m = p0 - 1; d = p1;
      }
      const hh = parseInt(slashMatch[4] || '0', 10);
      const mm = parseInt(slashMatch[5] || '0', 10);
      const ss = parseInt(slashMatch[6] || '0', 10);
      const dateObj = new Date(y, m, d, hh, mm, ss);
      if (!isNaN(dateObj.getTime())) return dateObj;
    }

    const fallback = new Date(trimmed);
    if (!isNaN(fallback.getTime())) return fallback;
  }
  return null;
}
window.parseKeepDateObj = parseKeepDateObj;

function getKeepOLAMeta(r, olaLimitMinutes = 15) {
  if (!r) return { isClaimed: false, isOverdue: false, diffMinutes: 0, badgeHtml: '' };

  if (isKeepDeletedInGroup(r)) {
    return {
      isClaimed: false,
      isOverdue: false,
      diffMinutes: 0,
      badgeHtml: `<span class="inline-flex items-center gap-1 text-[10px] font-semibold text-rose-600 bg-rose-50 border border-rose-200 px-1.5 py-0.5 rounded" title="Format keep dihapus dari grup WhatsApp (tidak dihitung OLA &amp; KPI)">Non-KPI</span>`
    };
  }

  const fuName = String(r['Nama Tim Follow Up'] || '').trim();
  const fuNumber = String(r['Nomor Follow Up'] || '').trim();
  const rawSt = resolveEffectiveKeepStatus(r);

  // Keep dianggap sudah di-claim jika memiliki PIC Tim FU atau status sudah berproses
  const isClaimed = Boolean(
    fuName || 
    fuNumber || 
    rawSt.includes('PROGRESS') || 
    rawSt === 'WIN' || 
    rawSt === 'LOSE' || 
    rawSt === 'TAKE OUT' || 
    rawSt.includes('CLOSING')
  );

  if (isClaimed) {
    return {
      isClaimed: true,
      isOverdue: false,
      diffMinutes: 0,
      badgeHtml: `<span class="inline-flex items-center gap-1 text-[10px] font-semibold text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded" title="Sudah di-claim oleh tim follow up"><span class="text-emerald-600 font-bold">✓</span><span>Di-claim</span></span>`
    };
  }

  // Belum di-claim: hitung waktu respon OLA
  const ts = r['Timestamp'] || r['keep_timestamp'] || r.created_at;
  const dateObj = parseKeepDateObj(ts);

  if (!dateObj) {
    return {
      isClaimed: false,
      isOverdue: false,
      diffMinutes: 0,
      badgeHtml: `<span class="inline-flex items-center text-[10px] text-slate-400 bg-slate-50 px-1.5 py-0.5 rounded">OLA -</span>`
    };
  }

  const now = new Date();
  const diffMs = now.getTime() - dateObj.getTime();
  const diffMinutes = Math.max(0, Math.floor(diffMs / 60000));

  // Jika data dari hari sebelumnya (> 12 jam atau tanggal kalender berbeda)
  const isDifferentDay = (now.toDateString() !== dateObj.toDateString()) && (diffMinutes > 720);
  if (isDifferentDay) {
    return {
      isClaimed: false,
      isOverdue: true,
      diffMinutes,
      badgeHtml: `<span class="inline-flex items-center text-[10px] font-medium text-slate-500 bg-slate-100 border border-slate-200 px-1.5 py-0.5 rounded" title="Format keep dari hari sebelumnya (Belum di-claim)">OLA: Lewat Hari</span>`
    };
  }

  if (diffMinutes <= olaLimitMinutes) {
    // Sesuai batas OLA (<= 15 menit)
    return {
      isClaimed: false,
      isOverdue: false,
      diffMinutes,
      badgeHtml: `<span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200/80 px-1.5 py-0.5 rounded" title="Waktu tunggu respon: ${diffMinutes} menit (Batas OLA ${olaLimitMinutes} menit)"><span class="size-1.5 rounded-full bg-emerald-500"></span><span>OLA ${diffMinutes}m</span></span>`
    };
  } else {
    // Overdue melebihi 15 menit
    return {
      isClaimed: false,
      isOverdue: true,
      diffMinutes,
      badgeHtml: `<span class="inline-flex items-center gap-1 text-[10px] font-bold text-rose-700 bg-rose-50 border border-rose-200 px-1.5 py-0.5 rounded shadow-2xs" title="Overdue: ${diffMinutes} menit belum di-claim (Batas OLA ${olaLimitMinutes} menit)"><span class="size-1.5 rounded-full bg-rose-500 animate-ping"></span><span>OLA +${diffMinutes}m</span></span>`
    };
  }
}
window.getKeepOLAMeta = getKeepOLAMeta;

// =========================================================================
// DASHBOARD TOP PERFORMANCE OLA / SLA CABANG (LEADERBOARD & METRICS)
// =========================================================================
let currentOLADashboardScope = 'PERIOD'; // 'PERIOD' or 'TODAY'
let isOLADashboardCollapsed = false;

function setOLADashboardScope(scope) {
  currentOLADashboardScope = scope;
  const btnPeriod = document.getElementById('btnOLAPeriodSelected');
  const btnToday = document.getElementById('btnOLAPeriodToday');
  if (btnPeriod && btnToday) {
    if (scope === 'TODAY') {
      btnToday.className = 'rounded-lg px-2.5 py-1 text-xs font-bold transition bg-white text-brand-700 shadow-xs cursor-pointer';
      btnPeriod.className = 'rounded-lg px-2.5 py-1 text-xs font-semibold transition text-slate-500 hover:text-slate-800 cursor-pointer';
    } else {
      btnPeriod.className = 'rounded-lg px-2.5 py-1 text-xs font-bold transition bg-white text-brand-700 shadow-xs cursor-pointer';
      btnToday.className = 'rounded-lg px-2.5 py-1 text-xs font-semibold transition text-slate-500 hover:text-slate-800 cursor-pointer';
    }
  }
  if (typeof renderBranchOLADashboard === 'function') {
    renderBranchOLADashboard();
  }
}
window.setOLADashboardScope = setOLADashboardScope;

function toggleOLADashboardView() {
  const body = document.getElementById('olaDashboardBody');
  const txt = document.getElementById('txtToggleOLADashboard');
  const icon = document.getElementById('iconToggleOLADashboard');
  if (!body) return;
  isOLADashboardCollapsed = !isOLADashboardCollapsed;
  if (isOLADashboardCollapsed) {
    body.style.display = 'none';
    if (txt) txt.innerText = 'Tampilkan';
    if (icon) icon.style.transform = 'rotate(180deg)';
  } else {
    body.style.display = 'block';
    if (txt) txt.innerText = 'Ciutkan';
    if (icon) icon.style.transform = 'rotate(0deg)';
  }
  try {
    localStorage.setItem('dcms_ola_dashboard_collapsed', isOLADashboardCollapsed ? '1' : '0');
  } catch (e) {}
}
window.toggleOLADashboardView = toggleOLADashboardView;

function initOLADashboardState() {
  try {
    const isCollapsed = localStorage.getItem('dcms_ola_dashboard_collapsed') === '1';
    if (isCollapsed) {
      isOLADashboardCollapsed = true;
      const body = document.getElementById('olaDashboardBody');
      const txt = document.getElementById('txtToggleOLADashboard');
      const icon = document.getElementById('iconToggleOLADashboard');
      if (body) body.style.display = 'none';
      if (txt) txt.innerText = 'Tampilkan';
      if (icon) icon.style.transform = 'rotate(180deg)';
    }
  } catch (e) {}
}

function getBranchOLASummary(sourceRows, scope = 'PERIOD') {
  if (!Array.isArray(sourceRows) || sourceRows.length === 0) {
    return {
      branches: [],
      totals: { totalKeep: 0, totalOnTime: 0, totalOverdue: 0, totalPending: 0, totalWin: 0, networkComplianceRate: 0 }
    };
  }

  let rows = sourceRows.filter(r => !isKeepDeletedInGroup(r));
  if (scope === 'TODAY') {
    const today = new Date();
    rows = rows.filter(r => {
      const ts = r['Timestamp'] || r['keep_timestamp'] || r.created_at;
      const d = parseKeepDateObj(ts);
      if (!d) return false;
      return d.toDateString() === today.toDateString();
    });
  }

  const branchMap = {};

  rows.forEach(r => {
    let cab = resolveKeepRecordCabang(r);
    if (!cab || cab === '-' || cab === '""') {
      cab = 'LAINNYA';
    }
    cab = cab.toUpperCase();

    if (!branchMap[cab]) {
      branchMap[cab] = {
        name: cab,
        total: 0,
        claimed: 0,
        onTime: 0,
        overdue: 0,
        pending: 0,
        win: 0,
        lose: 0
      };
    }

    const b = branchMap[cab];
    b.total++;

    const rawSt = resolveEffectiveKeepStatus(r);
    if (rawSt === 'WIN') b.win++;
    if (rawSt === 'LOSE' || rawSt === 'TAKE OUT' || rawSt.includes('CANCEL') || rawSt.includes('BATAL')) b.lose++;

    const ola = getKeepOLAMeta(r, 15);
    if (ola.isClaimed) {
      b.claimed++;
      b.onTime++; // Lead sudah di-claim tim FU
    } else {
      b.pending++;
      if (ola.isOverdue) {
        b.overdue++;
      } else {
        b.onTime++; // Belum lewat 15 menit
      }
    }
  });

  const branchList = Object.values(branchMap).map(b => {
    const complianceRate = b.total > 0 ? Math.round((b.onTime / b.total) * 100) : 0;
    const winRate = formatKeepClosingRate(b.win, b.total);
    return {
      ...b,
      complianceRate,
      winRate
    };
  });

  // Urutkan peringkat cabang:
  // 1. Kepatuhan OLA % tertinggi
  // 2. Overdue terminimal
  // 3. Total Closing WIN terbanyak
  // 4. Total Keep terbanyak
  branchList.sort((a, b) => {
    if (b.complianceRate !== a.complianceRate) return b.complianceRate - a.complianceRate;
    if (a.overdue !== b.overdue) return a.overdue - b.overdue;
    if (b.win !== a.win) return b.win - a.win;
    return b.total - a.total;
  });

  let totalKeep = 0;
  let totalOnTime = 0;
  let totalOverdue = 0;
  let totalPending = 0;
  let totalWin = 0;

  branchList.forEach(b => {
    totalKeep += b.total;
    totalOnTime += b.onTime;
    totalOverdue += b.overdue;
    totalPending += b.pending;
    totalWin += b.win;
  });

  const networkComplianceRate = totalKeep > 0 ? Math.round((totalOnTime / totalKeep) * 100) : 0;

  return {
    branches: branchList,
    totals: {
      totalKeep,
      totalOnTime,
      totalOverdue,
      totalPending,
      totalWin,
      networkComplianceRate
    }
  };
}
window.getBranchOLASummary = getBranchOLASummary;

function renderBranchOLADashboard(baseRows = null) {
  const container = document.getElementById('branchOLADashboardContainer');
  if (!container) return;

  const rows = baseRows || (typeof filteredKeepRows !== 'undefined' && filteredKeepRows.length > 0 ? filteredKeepRows : rawKeepRows);
  const data = getBranchOLASummary(rows, currentOLADashboardScope);
  const { branches, totals } = data;

  // 1. Update 4 Highlight Cards
  const topBranch = branches[0];
  const elTopName = document.getElementById('olaTopBranchName');
  const elTopMeta = document.getElementById('olaTopBranchMeta');
  if (elTopName) {
    elTopName.innerText = topBranch ? topBranch.name : '-';
  }
  if (elTopMeta) {
    elTopMeta.innerText = topBranch 
      ? `Kepatuhan SLA ${topBranch.complianceRate}% (${topBranch.onTime}/${topBranch.total} Tepat Waktu)` 
      : 'Belum ada data';
  }

  const elNetRate = document.getElementById('olaNetworkComplianceRate');
  const elNetMeta = document.getElementById('olaNetworkComplianceMeta');
  if (elNetRate) elNetRate.innerText = `${totals.networkComplianceRate}%`;
  if (elNetMeta) elNetMeta.innerText = `${totals.totalOnTime.toLocaleString('id-ID')} dari ${totals.totalKeep.toLocaleString('id-ID')} lead tepat waktu`;

  const elOverdue = document.getElementById('olaTotalOverdueCount');
  if (elOverdue) elOverdue.innerText = totals.totalOverdue.toLocaleString('id-ID');

  const elWin = document.getElementById('olaTotalClosingWin');
  const elWinMeta = document.getElementById('olaClosingRateMeta');
  if (elWin) elWin.innerText = totals.totalWin.toLocaleString('id-ID');
  if (elWinMeta) {
    const winRate = formatKeepClosingRate(totals.totalWin, totals.totalKeep);
    elWinMeta.innerText = `Closing rate: ${winRate}% (${totals.totalWin} deal)`;
  }

  // Update Tab 1 Executive Dashboard cards if present
  const dashTopBranch = document.getElementById('dashOLATopBranch');
  const dashTopMeta = document.getElementById('dashOLATopMeta');
  if (dashTopBranch) dashTopBranch.innerText = topBranch ? topBranch.name : '-';
  if (dashTopMeta) dashTopMeta.innerText = topBranch ? `Kepatuhan SLA ${topBranch.complianceRate}% (${topBranch.onTime}/${topBranch.total})` : 'Belum ada data';

  const dashNetRate = document.getElementById('dashOLANetworkRate');
  const dashNetMeta = document.getElementById('dashOLANetworkMeta');
  if (dashNetRate) dashNetRate.innerText = `${totals.networkComplianceRate}%`;
  if (dashNetMeta) dashNetMeta.innerText = `${totals.totalOnTime.toLocaleString('id-ID')} dari ${totals.totalKeep.toLocaleString('id-ID')} tepat waktu`;

  const dashOverdue = document.getElementById('dashOLAOverdueCount');
  if (dashOverdue) dashOverdue.innerText = totals.totalOverdue.toLocaleString('id-ID');

  const dashWin = document.getElementById('dashOLATotalWin');
  const dashWinMeta = document.getElementById('dashOLATotalWinMeta');
  if (dashWin) dashWin.innerText = totals.totalWin.toLocaleString('id-ID');
  if (dashWinMeta) {
    const winRate = totals.totalKeep > 0 ? Math.round((totals.totalWin / totals.totalKeep) * 100) : 0;
    dashWinMeta.innerText = `Closing rate: ${winRate}% (${totals.totalWin} deal)`;
  }

  // 2. Render Leaderboard Table Rows
  const tbody = document.getElementById('olaBranchTableBody');
  if (!tbody) return;

  if (branches.length === 0) {
    tbody.innerHTML = `<tr><td colspan="8" class="px-4 py-8 text-center text-slate-400">Tidak ada data cabang untuk periode ini</td></tr>`;
    return;
  }

  let html = '';
  branches.forEach((b, idx) => {
    const rank = idx + 1;
    let rankBadge = '';
    if (rank === 1) {
      rankBadge = `<span class="inline-flex items-center justify-center px-1.5 py-0.5 rounded-full bg-amber-100 text-amber-800 font-black text-xs shadow-2xs">🥇 1</span>`;
    } else if (rank === 2) {
      rankBadge = `<span class="inline-flex items-center justify-center px-1.5 py-0.5 rounded-full bg-slate-200 text-slate-700 font-black text-xs shadow-2xs">🥈 2</span>`;
    } else if (rank === 3) {
      rankBadge = `<span class="inline-flex items-center justify-center px-1.5 py-0.5 rounded-full bg-amber-700/10 text-amber-800 font-black text-xs shadow-2xs">🥉 3</span>`;
    } else {
      rankBadge = `<span class="font-bold text-slate-500 font-mono text-xs">#${rank}</span>`;
    }

    let barColor = 'bg-emerald-500';
    let textColor = 'text-emerald-700';
    if (b.complianceRate < 70) {
      barColor = 'bg-rose-500';
      textColor = 'text-rose-700';
    } else if (b.complianceRate < 85) {
      barColor = 'bg-amber-500';
      textColor = 'text-amber-700';
    }

    html += `
      <tr class="hover:bg-slate-50/80 transition cursor-pointer select-none" onclick="filterKeepByBranch('${escapeHtml(b.name)}')">
        <td class="px-3.5 py-2.5 text-center align-middle whitespace-nowrap">${rankBadge}</td>
        <td class="px-3.5 py-2.5 text-left align-middle whitespace-nowrap">
          <div class="flex items-center gap-1.5">
            <span class="inline-flex items-center gap-1 rounded-lg bg-sky-50 border border-sky-200/80 px-2 py-0.5 text-xs font-bold text-sky-800 tracking-tight shadow-2xs">
              <span class="size-1.5 rounded-full bg-sky-500"></span>
              <span>${escapeHtml(b.name)}</span>
            </span>
          </div>
        </td>
        <td class="px-3 py-2.5 text-center align-middle font-bold text-slate-800 whitespace-nowrap">${b.total.toLocaleString('id-ID')}</td>
        <td class="px-3 py-2.5 text-center align-middle whitespace-nowrap">
          <span class="inline-flex items-center gap-1 font-semibold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded text-[11px]">
            <span class="text-emerald-500 font-bold">✓</span>
            ${b.onTime}
          </span>
        </td>
        <td class="px-3 py-2.5 text-center align-middle whitespace-nowrap">
          ${b.overdue > 0 
            ? `<span class="inline-flex items-center gap-1 font-bold text-rose-700 bg-rose-50 border border-rose-200 px-1.5 py-0.5 rounded text-[11px] shadow-2xs animate-pulse"><span class="size-1.5 rounded-full bg-rose-500"></span>${b.overdue}</span>`
            : `<span class="text-slate-400 font-mono text-[11px]">0</span>`}
        </td>
        <td class="px-3 py-2.5 text-center align-middle font-medium text-slate-600 whitespace-nowrap">${b.pending}</td>
        <td class="px-3.5 py-2.5 text-left align-middle min-w-[140px]">
          <div class="flex items-center gap-2">
            <div class="w-20 bg-slate-100 rounded-full h-2 overflow-hidden shrink-0">
              <div class="${barColor} h-2 rounded-full transition-all duration-300" style="width: ${b.complianceRate}%;"></div>
            </div>
            <span class="inline-flex items-center text-[11px] font-bold ${textColor}">
              ${b.complianceRate}%
            </span>
          </div>
        </td>
        <td class="px-3.5 py-2.5 text-center align-middle whitespace-nowrap">
          <button type="button" class="inline-flex items-center justify-center size-7 rounded-lg border border-slate-200 bg-white text-slate-500 hover:text-brand-600 hover:border-brand-300 transition shadow-2xs cursor-pointer" onclick="event.stopPropagation(); filterKeepByBranch('${escapeHtml(b.name)}')" title="Filter tabel untuk cabang ${escapeHtml(b.name)}">
            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"/></svg>
          </button>
        </td>
      </tr>
    `;
  });

  tbody.innerHTML = html;
}
window.renderBranchOLADashboard = renderBranchOLADashboard;

function filterKeepByBranch(branchName) {
  if (!branchName) return;
  const searchInput = document.getElementById('keepSearchInput');
  if (!searchInput) return;
  const cleanBranch = branchName.trim();
  if (searchInput.value.trim().toLowerCase() === cleanBranch.toLowerCase()) {
    searchInput.value = '';
  } else {
    searchInput.value = cleanBranch;
  }
  if (typeof toggleKeepClearBtn === 'function') toggleKeepClearBtn();
  if (typeof applyKeepFilters === 'function') applyKeepFilters();
  
  const table = document.getElementById('keepTable');
  if (table) {
    table.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
}
window.filterKeepByBranch = filterKeepByBranch;

// =========================================================================
// TAB 10: DEDICATED DASHBOARD TOP PERFORMANCE OLA / SLA CABANG & PIC
// =========================================================================
let tab10OlaChartInstance = null;
let tab10DonutChartInstance = null;
let currentTab10Scope = 'PERIOD';
let currentTab10LeaderboardView = 'BRANCH'; // 'BRANCH' | 'PIC'

function setTab10LeaderboardView(view) {
  currentTab10LeaderboardView = view;
  const btnBranch = document.getElementById('tab10BtnViewBranch');
  const btnPic = document.getElementById('tab10BtnViewPic');
  const branchWrapper = document.getElementById('tab10BranchTableWrapper');
  const picWrapper = document.getElementById('tab10PicTableWrapper');
  const titleEl = document.getElementById('tab10LeaderboardTitle');
  const subtitleEl = document.getElementById('tab10LeaderboardSubtitle');

  if (view === 'PIC') {
    if (btnPic) btnPic.className = 'rounded-lg px-3 py-1.5 text-xs font-bold transition bg-white text-brand-700 shadow-xs cursor-pointer';
    if (btnBranch) btnBranch.className = 'rounded-lg px-3 py-1.5 text-xs font-semibold transition text-slate-500 hover:text-slate-800 cursor-pointer';
    if (branchWrapper) branchWrapper.classList.add('hidden');
    if (picWrapper) picWrapper.classList.remove('hidden');
    if (titleEl) titleEl.innerHTML = '👤 Leaderboard Disiplin &amp; Performa PIC Cabang';
    if (subtitleEl) subtitleEl.innerText = 'Rincian kecepatan respon follow up keep (≤15 menit) & rasio closing deal per PIC Sales cabang';
  } else {
    if (btnBranch) btnBranch.className = 'rounded-lg px-3 py-1.5 text-xs font-bold transition bg-white text-brand-700 shadow-xs cursor-pointer';
    if (btnPic) btnPic.className = 'rounded-lg px-3 py-1.5 text-xs font-semibold transition text-slate-500 hover:text-slate-800 cursor-pointer';
    if (branchWrapper) branchWrapper.classList.remove('hidden');
    if (picWrapper) picWrapper.classList.add('hidden');
    if (titleEl) titleEl.innerHTML = '🏆 Peringkat &amp; Evaluasi Lengkap Cabang Toko';
    if (subtitleEl) subtitleEl.innerText = 'Rincian performa kedisiplinan dan rasio keberhasilan closing keep per cabang toko';
  }
}
window.setTab10LeaderboardView = setTab10LeaderboardView;

function setTab10Scope(scope) {
  currentTab10Scope = scope;
  const btnPeriod = document.getElementById('tab10BtnScopePeriod');
  const btnToday = document.getElementById('tab10BtnScopeToday');
  if (btnPeriod && btnToday) {
    if (scope === 'TODAY') {
      btnToday.className = 'rounded-lg px-3 py-1.5 text-xs font-bold transition bg-white text-brand-700 shadow-xs cursor-pointer';
      btnPeriod.className = 'rounded-lg px-3 py-1.5 text-xs font-semibold transition text-slate-500 hover:text-slate-800 cursor-pointer';
    } else {
      btnPeriod.className = 'rounded-lg px-3 py-1.5 text-xs font-bold transition bg-white text-brand-700 shadow-xs cursor-pointer';
      btnToday.className = 'rounded-lg px-3 py-1.5 text-xs font-semibold transition text-slate-500 hover:text-slate-800 cursor-pointer';
    }
  }
  renderTab10OLADashboard();
}
window.setTab10Scope = setTab10Scope;

function refreshTab10Data() {
  if (typeof syncLiveKeepData === 'function') {
    syncLiveKeepData(() => {
      renderTab10OLADashboard();
    });
  } else {
    loadKeepData(() => {
      renderTab10OLADashboard();
    });
  }
}
window.refreshTab10Data = refreshTab10Data;

function jumpToKeepWithBranchFilter(branchName) {
  if (typeof switchTab === 'function') switchTab(4);
  setTimeout(() => {
    if (typeof filterKeepByBranch === 'function') filterKeepByBranch(branchName);
  }, 100);
}
window.jumpToKeepWithBranchFilter = jumpToKeepWithBranchFilter;

function jumpToKeepWithPicFilter(picName) {
  if (typeof switchTab === 'function') switchTab(4);
  setTimeout(() => {
    const searchInput = document.getElementById('keepSearchInput');
    if (!searchInput || !picName) return;
    searchInput.value = picName.trim();
    if (typeof toggleKeepClearBtn === 'function') toggleKeepClearBtn();
    if (typeof applyKeepFilters === 'function') applyKeepFilters();
  }, 100);
}
window.jumpToKeepWithPicFilter = jumpToKeepWithPicFilter;

function populateTab10BranchOptions(sourceRows) {
  const select = document.getElementById('tab10FilterCabang');
  if (!select) return;

  const currentVal = select.value || 'ALL';
  const branchCounts = {};

  (sourceRows || []).forEach(r => {
    let cab = String(r['Cabang'] || '').trim();
    if (!cab && r['Grup ID'] && typeof KEEP_GROUP_CABANG_MAP !== 'undefined' && KEEP_GROUP_CABANG_MAP[r['Grup ID']]) {
      cab = KEEP_GROUP_CABANG_MAP[r['Grup ID']].cabang;
    }
    if (!cab || cab === '-' || cab === '""') cab = 'LAINNYA';
    cab = cab.toUpperCase();
    branchCounts[cab] = (branchCounts[cab] || 0) + 1;
  });

  const sortedBranches = Object.keys(branchCounts).sort();
  let html = `<option value="ALL">Semua Cabang Toko (${(sourceRows || []).length})</option>`;
  sortedBranches.forEach(b => {
    html += `<option value="${escapeHtml(b)}">${escapeHtml(b)} (${branchCounts[b]})</option>`;
  });

  select.innerHTML = html;
  if (currentVal && (currentVal === 'ALL' || branchCounts[currentVal])) {
    select.value = currentVal;
  } else {
    select.value = 'ALL';
  }
}

function getPicOLASummary(sourceRows, scope = 'PERIOD') {
  if (!Array.isArray(sourceRows) || sourceRows.length === 0) return [];

  let rows = sourceRows.filter(r => !isKeepDeletedInGroup(r));
  if (scope === 'TODAY') {
    const today = new Date();
    rows = rows.filter(r => {
      const ts = r['Timestamp'] || r['keep_timestamp'] || r.created_at;
      const d = parseKeepDateObj(ts);
      if (!d) return false;
      return d.toDateString() === today.toDateString();
    });
  }

  const picMap = {};

  rows.forEach(r => {
    const fuName = String(r['Nama Tim Follow Up'] || r['nama_tim_follow_up'] || r['fu_name'] || '').replace(/^["']|["']$/g, '').trim();
    const rawFU = String(r['Nomor Follow Up'] || r['nomor_follow_up'] || r['Nomor FU'] || r['nomor_fu'] || '').replace(/^["']|["']$/g, '').trim();
    const cleanDigits = rawFU.replace(/\D/g, '');
    const unassigned = isKeepUnassigned(r);

    let picKey = 'UNASSIGNED';
    let picDisplayName = 'Belum Ditugaskan (Unassigned)';

    if (!unassigned) {
      if (fuName && fuName !== '-' && fuName !== '""') {
        picKey = fuName.toUpperCase();
        picDisplayName = fuName;
      } else if (cleanDigits.length >= 8) {
        picKey = cleanDigits;
        picDisplayName = rawFU;
      }
    }

    let cab = String(r['Cabang'] || '').trim();
    if (!cab && r['Grup ID'] && typeof KEEP_GROUP_CABANG_MAP !== 'undefined' && KEEP_GROUP_CABANG_MAP[r['Grup ID']]) {
      cab = KEEP_GROUP_CABANG_MAP[r['Grup ID']].cabang;
    }
    if (!cab || cab === '-' || cab === '""') cab = 'LAINNYA';
    cab = cab.toUpperCase();

    if (!picMap[picKey]) {
      picMap[picKey] = {
        key: picKey,
        name: picDisplayName,
        phone: rawFU,
        cabang: cab,
        isUnassigned: unassigned,
        total: 0,
        claimed: 0,
        onTime: 0,
        overdue: 0,
        pending: 0,
        win: 0,
        lose: 0
      };
    }

    const p = picMap[picKey];
    p.total++;
    if (cab !== 'LAINNYA' && p.cabang === 'LAINNYA') {
      p.cabang = cab;
    }

    const rawSt = resolveEffectiveKeepStatus(r);
    if (rawSt === 'WIN') p.win++;
    if (rawSt === 'LOSE' || rawSt === 'TAKE OUT' || rawSt.includes('CANCEL') || rawSt.includes('BATAL')) p.lose++;

    const ola = getKeepOLAMeta(r, 15);
    if (ola.isClaimed) {
      p.claimed++;
      p.onTime++;
    } else {
      p.pending++;
      if (ola.isOverdue) {
        p.overdue++;
      } else {
        p.onTime++;
      }
    }
  });

  const list = Object.values(picMap).map(p => {
    const complianceRate = p.total > 0 ? Math.round((p.onTime / p.total) * 100) : 0;
    const winRate = formatKeepClosingRate(p.win, p.total);
    return {
      ...p,
      complianceRate,
      winRate
    };
  });

  list.sort((a, b) => {
    if (a.isUnassigned && !b.isUnassigned) return 1;
    if (!a.isUnassigned && b.isUnassigned) return -1;
    if (b.complianceRate !== a.complianceRate) return b.complianceRate - a.complianceRate;
    if (a.overdue !== b.overdue) return a.overdue - b.overdue;
    if (b.win !== a.win) return b.win - a.win;
    return b.total - a.total;
  });

  return list;
}

function renderTab10PicLeaderboard(pics) {
  const tbody = document.getElementById('tab10LeaderboardPicBody');
  if (!tbody) return;

  if (!pics || pics.length === 0) {
    tbody.innerHTML = `<tr><td colspan="9" class="px-4 py-8 text-center text-slate-400">Tidak ada data PIC follow up untuk filter yang dipilih.</td></tr>`;
    return;
  }

  let html = '';
  pics.forEach((p, idx) => {
    const rank = idx + 1;
    let rankBadge = '';
    if (p.isUnassigned) {
      rankBadge = `<span class="inline-flex items-center justify-center px-2 py-0.5 rounded-full bg-slate-100 text-slate-500 font-bold text-[11px]">-</span>`;
    } else if (rank === 1) {
      rankBadge = `<span class="inline-flex items-center justify-center px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-black text-xs shadow-2xs">🥇 1</span>`;
    } else if (rank === 2) {
      rankBadge = `<span class="inline-flex items-center justify-center px-2 py-0.5 rounded-full bg-slate-200 text-slate-700 font-black text-xs shadow-2xs">🥈 2</span>`;
    } else if (rank === 3) {
      rankBadge = `<span class="inline-flex items-center justify-center px-2 py-0.5 rounded-full bg-amber-700/10 text-amber-800 font-black text-xs shadow-2xs">🥉 3</span>`;
    } else {
      rankBadge = `<span class="font-bold text-slate-500 font-mono text-xs">#${rank}</span>`;
    }

    let barColor = 'bg-emerald-500';
    let textColor = 'text-emerald-700';
    if (p.complianceRate < 70) {
      barColor = 'bg-rose-500';
      textColor = 'text-rose-700';
    } else if (p.complianceRate < 85) {
      barColor = 'bg-amber-500';
      textColor = 'text-amber-700';
    }

    const cleanInitial = p.name.replace(/[^a-zA-Z0-9]/g, '').slice(0, 2).toUpperCase() || 'PIC';

    html += `
      <tr class="hover:bg-slate-50/80 transition cursor-pointer select-none" onclick="jumpToKeepWithPicFilter('${escapeHtml(p.name)}')">
        <td class="px-4 py-3 text-center align-middle whitespace-nowrap">${rankBadge}</td>
        <td class="px-4 py-3 text-left align-middle whitespace-nowrap">
          <div class="flex items-center gap-2.5">
            <div class="size-8 rounded-full ${p.isUnassigned ? 'bg-amber-100 text-amber-700' : 'bg-brand-50 text-brand-700'} font-bold flex items-center justify-center shrink-0 border border-slate-200 text-xs">
              ${p.isUnassigned ? '⚠️' : cleanInitial}
            </div>
            <div>
              <div class="font-bold text-slate-900 tracking-tight text-xs">${escapeHtml(p.name)}</div>
              <div class="text-[10px] text-slate-400 font-mono">${escapeHtml(p.phone || '-')}</div>
            </div>
          </div>
        </td>
        <td class="px-3 py-3 text-center align-middle whitespace-nowrap">
          <span class="inline-flex items-center gap-1 rounded-md bg-slate-100 border border-slate-200/80 px-2 py-0.5 text-[11px] font-bold text-slate-700">
            <span class="size-1 rounded-full bg-slate-400"></span>
            ${escapeHtml(p.cabang)}
          </span>
        </td>
        <td class="px-3 py-3 text-center align-middle font-bold text-slate-800 whitespace-nowrap">${p.total.toLocaleString('id-ID')}</td>
        <td class="px-3 py-3 text-center align-middle whitespace-nowrap">
          <span class="inline-flex items-center gap-1 font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded text-xs">
            <span class="text-emerald-500 font-bold">✓</span>
            ${p.onTime.toLocaleString('id-ID')}
          </span>
        </td>
        <td class="px-3 py-3 text-center align-middle whitespace-nowrap">
          ${p.overdue > 0 
            ? `<span class="inline-flex items-center gap-1 font-bold text-rose-700 bg-rose-50 border border-rose-200 px-2 py-0.5 rounded text-xs shadow-2xs animate-pulse"><span class="size-1.5 rounded-full bg-rose-500"></span>${p.overdue}</span>`
            : `<span class="text-slate-400 font-mono text-xs">0</span>`}
        </td>
        <td class="px-4 py-3 text-left align-middle min-w-[150px]">
          <div class="flex items-center gap-2">
            <div class="w-20 bg-slate-100 rounded-full h-2.5 overflow-hidden shrink-0">
              <div class="${barColor} h-2.5 rounded-full transition-all duration-300" style="width: ${p.complianceRate}%;"></div>
            </div>
            <span class="inline-flex items-center text-xs font-bold ${textColor}">
              ${p.complianceRate}%
            </span>
          </div>
        </td>
        <td class="px-3 py-3 text-center align-middle whitespace-nowrap">
          <div class="text-xs font-bold text-slate-900">${p.win} Deal</div>
          <div class="text-[10px] text-slate-400">${p.winRate}% Closing</div>
        </td>
        <td class="px-3 py-3 text-center align-middle whitespace-nowrap">
          <button type="button" class="inline-flex items-center justify-center gap-1 rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] font-bold text-slate-600 hover:border-brand-500 hover:text-brand-600 hover:bg-brand-50 transition shadow-2xs cursor-pointer" onclick="event.stopPropagation(); jumpToKeepWithPicFilter('${escapeHtml(p.name)}')" title="Buka data keep untuk PIC ${escapeHtml(p.name)}">
            <span>Cek</span>
            <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"/></svg>
          </button>
        </td>
      </tr>
    `;
  });

  tbody.innerHTML = html;
}

function renderTab10OLADashboard() {
  const container = document.getElementById('tabContent10');
  if (!container) return;

  if (!rawKeepRows || rawKeepRows.length === 0) {
    if (typeof loadKeepData === 'function') {
      loadKeepData(() => {
        renderTab10OLADashboard();
      });
    }
    return;
  }

  const periodSelect = document.getElementById('tab10FilterPeriode');
  const periodVal = periodSelect ? periodSelect.value : 'November-26';

  let periodRows = rawKeepRows;
  if (periodVal !== 'ALL') {
    periodRows = rawKeepRows.filter(r => {
      const p = String(r['PERIODE'] || '').trim().toLowerCase();
      return p === periodVal.toLowerCase();
    });
  }

  // Populate opsi cabang dari data periode yang aktif
  populateTab10BranchOptions(periodRows);

  const branchSelect = document.getElementById('tab10FilterCabang');
  const selectedBranch = branchSelect ? branchSelect.value : 'ALL';

  // Filter baris jika cabang tertentu dipilih
  let displayRows = periodRows;
  if (selectedBranch && selectedBranch !== 'ALL') {
    displayRows = periodRows.filter(r => {
      let cab = String(r['Cabang'] || '').trim();
      if (!cab && r['Grup ID'] && typeof KEEP_GROUP_CABANG_MAP !== 'undefined' && KEEP_GROUP_CABANG_MAP[r['Grup ID']]) {
        cab = KEEP_GROUP_CABANG_MAP[r['Grup ID']].cabang;
      }
      if (!cab || cab === '-' || cab === '""') cab = 'LAINNYA';
      return cab.toUpperCase() === selectedBranch.toUpperCase();
    });
  }

  // Update badge dan subtitle donat chart sesuai cabang yang difilter
  const badgeDonut = document.getElementById('tab10DonutBranchBadge');
  const subTitleDonut = document.getElementById('tab10DonutSubTitle');
  if (selectedBranch !== 'ALL') {
    if (badgeDonut) {
      badgeDonut.classList.remove('hidden');
      badgeDonut.innerText = selectedBranch;
    }
    if (subTitleDonut) {
      subTitleDonut.innerText = `Komposisi keep cabang ${selectedBranch}`;
    }
  } else {
    if (badgeDonut) badgeDonut.classList.add('hidden');
    if (subTitleDonut) subTitleDonut.innerText = 'Total keep, unassign & follow up';
  }

  // 0. Update 7 Banner KPI Cards dari displayRows (tanpa keep yang dihapus dari grup WA)
  const tab10KpiRows = displayRows.filter(r => !isKeepDeletedInGroup(r));
  let tab10Win = 0;
  let tab10Progress = 0;
  let tab10NeedToCheck = 0;
  let tab10Lose = 0;
  let tab10Unassign = 0;

  tab10KpiRows.forEach(r => {
    const st = resolveEffectiveKeepStatus(r);
    if (isKeepUnassigned(r)) tab10Unassign++;
    if (st === 'WIN') tab10Win++;
    else if (st === 'NEED TO CHECK') tab10NeedToCheck++;
    else if (st.includes('PROGRESS')) tab10Progress++;
    else if (st === 'LOSE' || st === 'TAKE OUT' || st.includes('CANCEL') || st.includes('BATAL')) tab10Lose++;
  });

  const tab10Total = tab10KpiRows.length;

  setKeepKpiBannerMetrics({
    totalCount: 'tab10KpiTotalKeep',
    totalRatio: 'tab10KpiTotalRatio',
    unassignCount: 'tab10KpiUnassign',
    unassignRatio: 'tab10KpiUnassignRatio',
    winCount: 'tab10KpiWin',
    winRatio: 'tab10KpiWinRatio',
    needToCheckCount: 'tab10KpiNeedToCheck',
    needToCheckRatio: 'tab10KpiNeedToCheckRatio',
    progressCount: 'tab10KpiProgress',
    progressRatio: 'tab10KpiProgressRatio',
    loseCount: 'tab10KpiLose',
    loseRatio: 'tab10KpiLoseRatio',
    closingRate: 'tab10KpiClosingRate',
    closingRateFraction: 'tab10KpiClosingRateFraction',
  }, {
    total: tab10Total,
    unassign: tab10Unassign,
    win: tab10Win,
    needToCheck: tab10NeedToCheck,
    progress: tab10Progress,
    lose: tab10Lose,
  });

  // 1. Update 4 Metric KPI Cards OLA
  const { branches, totals } = getBranchOLASummary(periodRows, currentTab10Scope);

  if (selectedBranch !== 'ALL') {
    const targetBranch = branches.find(b => b.name === selectedBranch);
    const elTopName = document.getElementById('tab10TopBranchName');
    const elTopMeta = document.getElementById('tab10TopBranchMeta');
    if (elTopName) elTopName.innerText = targetBranch ? targetBranch.name : selectedBranch;
    if (elTopMeta) elTopMeta.innerText = targetBranch ? `Kepatuhan SLA ${targetBranch.complianceRate}% (${targetBranch.onTime}/${targetBranch.total} Tepat Waktu)` : 'Belum ada data';

    const elNetRate = document.getElementById('tab10NetworkRate');
    const elNetMeta = document.getElementById('tab10NetworkMeta');
    if (elNetRate) elNetRate.innerText = targetBranch ? `${targetBranch.complianceRate}%` : '0%';
    if (elNetMeta) elNetMeta.innerText = targetBranch ? `${targetBranch.onTime} dari ${targetBranch.total} lead tepat waktu (≤15m)` : '-';

    const elOverdue = document.getElementById('tab10OverdueCount');
    if (elOverdue) elOverdue.innerText = targetBranch ? targetBranch.overdue.toLocaleString('id-ID') : '0';

    const elTotalWin = document.getElementById('tab10TotalWin');
    const elWinMeta = document.getElementById('tab10WinMeta');
    if (elTotalWin) elTotalWin.innerText = targetBranch ? targetBranch.win.toLocaleString('id-ID') : '0';
    if (elWinMeta && targetBranch) {
      elWinMeta.innerText = `Closing rate: ${targetBranch.winRate}% (${targetBranch.win} transaksi deal)`;
    }
  } else {
    const topBranch = branches[0];
    const elTopName = document.getElementById('tab10TopBranchName');
    const elTopMeta = document.getElementById('tab10TopBranchMeta');
    if (elTopName) elTopName.innerText = topBranch ? topBranch.name : '-';
    if (elTopMeta) elTopMeta.innerText = topBranch ? `Kepatuhan SLA ${topBranch.complianceRate}% (${topBranch.onTime}/${topBranch.total} Tepat Waktu)` : 'Belum ada data';

    const elNetRate = document.getElementById('tab10NetworkRate');
    const elNetMeta = document.getElementById('tab10NetworkMeta');
    if (elNetRate) elNetRate.innerText = `${totals.networkComplianceRate}%`;
    if (elNetMeta) elNetMeta.innerText = `${totals.totalOnTime.toLocaleString('id-ID')} dari ${totals.totalKeep.toLocaleString('id-ID')} lead tepat waktu (≤15m)`;

    const elOverdue = document.getElementById('tab10OverdueCount');
    if (elOverdue) elOverdue.innerText = totals.totalOverdue.toLocaleString('id-ID');

    const elTotalWin = document.getElementById('tab10TotalWin');
    const elWinMeta = document.getElementById('tab10WinMeta');
    if (elTotalWin) elTotalWin.innerText = totals.totalWin.toLocaleString('id-ID');
    if (elWinMeta) {
      const winRate = formatKeepClosingRate(totals.totalWin, totals.totalKeep);
      elWinMeta.innerText = `Closing rate: ${winRate}% (${totals.totalWin} transaksi deal)`;
    }
  }

  // 2. Render Leaderboard Matrix Table Cabang
  const tbody = document.getElementById('tab10LeaderboardBody');
  if (tbody) {
    const displayBranches = selectedBranch !== 'ALL' ? branches.filter(b => b.name === selectedBranch) : branches;
    if (displayBranches.length === 0) {
      tbody.innerHTML = `<tr><td colspan="9" class="px-4 py-8 text-center text-slate-400">Tidak ada data cabang untuk filter yang dipilih.</td></tr>`;
    } else {
      let tbodyHtml = '';
      displayBranches.forEach((b, idx) => {
        const rank = idx + 1;
        let rankBadge = '';
        if (rank === 1) {
          rankBadge = `<span class="inline-flex items-center justify-center px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-black text-xs shadow-2xs">🥇 1</span>`;
        } else if (rank === 2) {
          rankBadge = `<span class="inline-flex items-center justify-center px-2 py-0.5 rounded-full bg-slate-200 text-slate-700 font-black text-xs shadow-2xs">🥈 2</span>`;
        } else if (rank === 3) {
          rankBadge = `<span class="inline-flex items-center justify-center px-2 py-0.5 rounded-full bg-amber-700/10 text-amber-800 font-black text-xs shadow-2xs">🥉 3</span>`;
        } else {
          rankBadge = `<span class="font-bold text-slate-500 font-mono text-xs">#${rank}</span>`;
        }

        let barColor = 'bg-emerald-500';
        let textColor = 'text-emerald-700';
        if (b.complianceRate < 70) {
          barColor = 'bg-rose-500';
          textColor = 'text-rose-700';
        } else if (b.complianceRate < 85) {
          barColor = 'bg-amber-500';
          textColor = 'text-amber-700';
        }

        tbodyHtml += `
          <tr class="hover:bg-slate-50/80 transition cursor-pointer select-none" onclick="jumpToKeepWithBranchFilter('${escapeHtml(b.name)}')">
            <td class="px-4 py-3 text-center align-middle whitespace-nowrap">${rankBadge}</td>
            <td class="px-4 py-3 text-left align-middle whitespace-nowrap">
              <span class="inline-flex items-center gap-1 rounded-lg bg-sky-50 border border-sky-200/80 px-2.5 py-1 text-xs font-bold text-sky-800 tracking-tight shadow-2xs">
                <span class="size-1.5 rounded-full bg-sky-500"></span>
                <span>${escapeHtml(b.name)}</span>
              </span>
            </td>
            <td class="px-3 py-3 text-center align-middle font-bold text-slate-800 whitespace-nowrap">${b.total.toLocaleString('id-ID')}</td>
            <td class="px-3 py-3 text-center align-middle whitespace-nowrap">
              <span class="inline-flex items-center gap-1 font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded text-xs">
                <span class="text-emerald-500 font-bold">✓</span>
                ${b.onTime.toLocaleString('id-ID')}
              </span>
            </td>
            <td class="px-3 py-3 text-center align-middle whitespace-nowrap">
              ${b.overdue > 0 
                ? `<span class="inline-flex items-center gap-1 font-bold text-rose-700 bg-rose-50 border border-rose-200 px-2 py-0.5 rounded text-xs shadow-2xs animate-pulse"><span class="size-1.5 rounded-full bg-rose-500"></span>${b.overdue}</span>`
                : `<span class="text-slate-400 font-mono text-xs">0</span>`}
            </td>
            <td class="px-3 py-3 text-center align-middle font-semibold text-slate-600 whitespace-nowrap">${b.pending.toLocaleString('id-ID')}</td>
            <td class="px-4 py-3 text-left align-middle min-w-[160px]">
              <div class="flex items-center gap-2">
                <div class="w-24 bg-slate-100 rounded-full h-2.5 overflow-hidden shrink-0">
                  <div class="${barColor} h-2.5 rounded-full transition-all duration-300" style="width: ${b.complianceRate}%;"></div>
                </div>
                <span class="inline-flex items-center text-xs font-bold ${textColor}">
                  ${b.complianceRate}%
                </span>
              </div>
            </td>
            <td class="px-3 py-3 text-center align-middle whitespace-nowrap">
              <div class="text-xs font-bold text-slate-900">${b.win} Deal</div>
              <div class="text-[10px] text-slate-400">${b.winRate}% Closing</div>
            </td>
            <td class="px-3 py-3 text-center align-middle whitespace-nowrap">
              <button type="button" class="inline-flex items-center justify-center gap-1 rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] font-bold text-slate-600 hover:border-brand-500 hover:text-brand-600 hover:bg-brand-50 transition shadow-2xs cursor-pointer" onclick="event.stopPropagation(); jumpToKeepWithBranchFilter('${escapeHtml(b.name)}')" title="Buka data keep untuk cabang ${escapeHtml(b.name)}">
                <span>Cek</span>
                <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"/></svg>
              </button>
            </td>
          </tr>
        `;
      });
      tbody.innerHTML = tbodyHtml;
    }
  }

  // 3. Render Leaderboard Matrix Table PIC Cabang
  const picSummary = getPicOLASummary(displayRows, currentTab10Scope);
  renderTab10PicLeaderboard(picSummary);

  // 4. Render Chart.js Bar Chart
  renderTab10BarChart(branches);

  // 5. Render Chart.js Donut Chart (Komposisi Format Keep: Total di Tengah, Unassign, Progress, WIN, Lose)
  renderTab10DonutChart({
    total: tab10Total,
    unassign: tab10Unassign,
    progress: tab10Progress + tab10NeedToCheck,
    win: tab10Win,
    lose: tab10Lose
  });
}
window.renderTab10OLADashboard = renderTab10OLADashboard;

// =========================================================================
// TAB 14: TOP PERFORMANCE CLOSING RATE CABANG & PIC (NON-MARKETPLACE)
// Urutan murni Opsi 2: Closing Rate % Tertinggi -> Closing WIN Terbanyak
// =========================================================================
let tab14BarChartInstance = null;
let tab14DonutChartInstance = null;
let currentTab14Scope = 'PERIOD';
let currentTab14LeaderboardView = 'BRANCH';

function setTab14LeaderboardView(view) {
  currentTab14LeaderboardView = view;
  const btnBranch = document.getElementById('tab14BtnViewBranch');
  const btnPic = document.getElementById('tab14BtnViewPic');
  const branchWrapper = document.getElementById('tab14BranchTableWrapper');
  const picWrapper = document.getElementById('tab14PicTableWrapper');
  const titleEl = document.getElementById('tab14LeaderboardTitle');
  const subtitleEl = document.getElementById('tab14LeaderboardSubtitle');

  if (view === 'PIC') {
    if (btnPic) btnPic.className = 'rounded-lg px-3 py-1.5 text-xs font-bold transition bg-white text-brand-700 shadow-xs cursor-pointer';
    if (btnBranch) btnBranch.className = 'rounded-lg px-3 py-1.5 text-xs font-semibold transition text-slate-500 hover:text-slate-800 cursor-pointer';
    if (branchWrapper) branchWrapper.classList.add('hidden');
    if (picWrapper) picWrapper.classList.remove('hidden');
    if (titleEl) titleEl.innerHTML = '👤 Leaderboard Closing Rate per PIC Cabang';
    if (subtitleEl) subtitleEl.innerText = 'Urutan murni berdasarkan Closing Rate tertinggi → Closing WIN terbanyak per PIC Sales (non-Marketplace)';
  } else {
    if (btnBranch) btnBranch.className = 'rounded-lg px-3 py-1.5 text-xs font-bold transition bg-white text-brand-700 shadow-xs cursor-pointer';
    if (btnPic) btnPic.className = 'rounded-lg px-3 py-1.5 text-xs font-semibold transition text-slate-500 hover:text-slate-800 cursor-pointer';
    if (branchWrapper) branchWrapper.classList.remove('hidden');
    if (picWrapper) picWrapper.classList.add('hidden');
    if (titleEl) titleEl.innerHTML = '🏆 Peringkat Closing Rate Cabang Toko';
    if (subtitleEl) subtitleEl.innerText = 'Urutan peringkat murni berdasarkan Closing Rate tertinggi → Closing WIN terbanyak (Cabang ONLINE dipisah)';
  }
}
window.setTab14LeaderboardView = setTab14LeaderboardView;

function setTab14Scope(scope) {
  currentTab14Scope = scope;
  const btnPeriod = document.getElementById('tab14BtnScopePeriod');
  const btnToday = document.getElementById('tab14BtnScopeToday');
  if (btnPeriod && btnToday) {
    if (scope === 'TODAY') {
      btnToday.className = 'rounded-lg px-3 py-1.5 text-xs font-bold transition bg-white text-brand-700 shadow-xs cursor-pointer';
      btnPeriod.className = 'rounded-lg px-3 py-1.5 text-xs font-semibold transition text-slate-500 hover:text-slate-800 cursor-pointer';
    } else {
      btnPeriod.className = 'rounded-lg px-3 py-1.5 text-xs font-bold transition bg-white text-brand-700 shadow-xs cursor-pointer';
      btnToday.className = 'rounded-lg px-3 py-1.5 text-xs font-semibold transition text-slate-500 hover:text-slate-800 cursor-pointer';
    }
  }
  renderTab14ClosingRateDashboard();
}
window.setTab14Scope = setTab14Scope;

function refreshTab14Data() {
  if (typeof syncLiveKeepData === 'function') {
    syncLiveKeepData(() => renderTab14ClosingRateDashboard());
  } else {
    loadKeepData(() => renderTab14ClosingRateDashboard());
  }
}
window.refreshTab14Data = refreshTab14Data;

function populateTab14BranchOptions(sourceRows) {
  const select = document.getElementById('tab14FilterCabang');
  if (!select) return;

  const currentVal = select.value || 'ALL';
  const branchCounts = {};
  let totalValid = 0;

  (sourceRows || []).forEach(r => {
    if (isMarketplaceKeep(r)) return;
    let cab = resolveKeepRecordCabang(r);
    if (!cab || cab === '-' || cab === '""') cab = 'LAINNYA';
    cab = cab.toUpperCase();
    branchCounts[cab] = (branchCounts[cab] || 0) + 1;
    totalValid++;
  });

  const sortedBranches = Object.keys(branchCounts).sort();
  let html = `<option value="ALL">Semua Cabang Toko (${totalValid})</option>`;
  sortedBranches.forEach(b => {
    html += `<option value="${escapeHtml(b)}">${escapeHtml(b)} (${branchCounts[b]})</option>`;
  });

  select.innerHTML = html;
  if (currentVal && (currentVal === 'ALL' || branchCounts[currentVal])) {
    select.value = currentVal;
  } else {
    select.value = 'ALL';
  }
}

function getTab14ClosingRateRows(sourceRows, scope = 'PERIOD') {
  if (!Array.isArray(sourceRows) || sourceRows.length === 0) return [];
  let rows = sourceRows.filter(r => !isKeepDeletedInGroup(r) && !isMarketplaceKeep(r));
  if (scope === 'TODAY') {
    const todayStr = new Date().toDateString();
    rows = rows.filter(r => {
      const ts = r['Timestamp'] || r['keep_timestamp'] || r.created_at;
      const d = parseKeepDateObj(ts);
      return d ? d.toDateString() === todayStr : false;
    });
  }
  return rows;
}

function getBranchClosingRateSummary(sourceRows, scope = 'PERIOD') {
  const rows = getTab14ClosingRateRows(sourceRows, scope);
  const branchMap = {};

  rows.forEach(r => {
    let cab = resolveKeepRecordCabang(r);
    if (!cab || cab === '-' || cab === '""') cab = 'LAINNYA';
    cab = cab.toUpperCase();

    if (!branchMap[cab]) {
      branchMap[cab] = {
        name: cab,
        total: 0,
        win: 0,
        progress: 0,
        needToCheck: 0,
        lose: 0,
        unassign: 0
      };
    }

    const b = branchMap[cab];
    b.total++;
    if (isKeepUnassigned(r)) b.unassign++;

    const st = resolveEffectiveKeepStatus(r);
    if (st === 'WIN') b.win++;
    else if (st === 'NEED TO CHECK') b.needToCheck++;
    else if (st.includes('PROGRESS')) b.progress++;
    else if (st === 'LOSE' || st === 'TAKE OUT' || st.includes('CANCEL') || st.includes('BATAL')) b.lose++;
  });

  const branches = Object.values(branchMap).map(b => {
    const rateStr = formatKeepClosingRate(b.win, b.total);
    return {
      ...b,
      closingRateStr: rateStr,
      closingRateNum: parseFloat(rateStr) || 0
    };
  });

  // Opsi 2: Urut murni Closing Rate % tertinggi -> Closing WIN terbanyak -> Total Keep terbanyak
  branches.sort((a, b) => {
    if (b.closingRateNum !== a.closingRateNum) return b.closingRateNum - a.closingRateNum;
    if (b.win !== a.win) return b.win - a.win;
    return b.total - a.total;
  });

  const totalKeep = rows.length;
  const totalWin = branches.reduce((acc, b) => acc + b.win, 0);
  const networkRateStr = formatKeepClosingRate(totalWin, totalKeep);

  return {
    branches,
    totals: {
      totalKeep,
      totalWin,
      networkRateStr,
      networkRateNum: parseFloat(networkRateStr) || 0
    }
  };
}
window.getBranchClosingRateSummary = getBranchClosingRateSummary;

function getPicClosingRateSummary(sourceRows, scope = 'PERIOD') {
  const rows = getTab14ClosingRateRows(sourceRows, scope);
  const picMap = {};

  rows.forEach(r => {
    const fuName = String(r['Nama Tim Follow Up'] || r['nama_tim_follow_up'] || r['fu_name'] || '').replace(/^["']|["']$/g, '').trim();
    const rawFU = String(r['Nomor Follow Up'] || r['nomor_follow_up'] || r['Nomor FU'] || r['nomor_fu'] || '').replace(/^["']|["']$/g, '').trim();
    const cleanDigits = rawFU.replace(/\D/g, '');
    const unassigned = isKeepUnassigned(r);

    let picKey = 'UNASSIGNED';
    let picDisplayName = 'Belum Ditugaskan (Unassigned)';
    if (!unassigned) {
      if (fuName && fuName !== '-' && fuName !== '""') {
        picKey = fuName.toUpperCase();
        picDisplayName = fuName;
      } else if (cleanDigits.length >= 8) {
        picKey = cleanDigits;
        picDisplayName = rawFU;
      }
    }

    let cab = resolveKeepRecordCabang(r);
    if (!cab || cab === '-' || cab === '""') cab = 'LAINNYA';
    cab = cab.toUpperCase();

    if (!picMap[picKey]) {
      picMap[picKey] = {
        key: picKey,
        name: picDisplayName,
        phone: rawFU,
        cabang: cab,
        isUnassigned: unassigned,
        total: 0,
        win: 0,
        progress: 0,
        lose: 0
      };
    }

    const p = picMap[picKey];
    p.total++;
    if (cab !== 'LAINNYA' && p.cabang === 'LAINNYA') p.cabang = cab;

    const st = resolveEffectiveKeepStatus(r);
    if (st === 'WIN') p.win++;
    else if (st.includes('PROGRESS')) p.progress++;
    else if (st === 'LOSE' || st === 'TAKE OUT' || st.includes('CANCEL') || st.includes('BATAL')) p.lose++;
  });

  const pics = Object.values(picMap).map(p => {
    const rateStr = formatKeepClosingRate(p.win, p.total);
    return {
      ...p,
      closingRateStr: rateStr,
      closingRateNum: parseFloat(rateStr) || 0
    };
  });

  pics.sort((a, b) => {
    if (a.isUnassigned && !b.isUnassigned) return 1;
    if (!a.isUnassigned && b.isUnassigned) return -1;
    if (b.closingRateNum !== a.closingRateNum) return b.closingRateNum - a.closingRateNum;
    if (b.win !== a.win) return b.win - a.win;
    return b.total - a.total;
  });

  return pics;
}
window.getPicClosingRateSummary = getPicClosingRateSummary;

function renderTab14ClosingRateDashboard() {
  const container = document.getElementById('tabContent14');
  if (!container) return;

  if (!rawKeepRows || rawKeepRows.length === 0) {
    if (typeof loadKeepData === 'function') {
      loadKeepData(() => renderTab14ClosingRateDashboard());
    }
    return;
  }

  const periodSelect = document.getElementById('tab14FilterPeriode');
  const periodVal = periodSelect ? periodSelect.value : 'ALL';

  let periodRows = rawKeepRows.filter(r => !isMarketplaceKeep(r));
  if (periodVal !== 'ALL') {
    periodRows = periodRows.filter(r => String(r['PERIODE'] || '').trim().toLowerCase() === periodVal.toLowerCase());
  }

  populateTab14BranchOptions(periodRows);

  const branchSelect = document.getElementById('tab14FilterCabang');
  const selectedBranch = branchSelect ? branchSelect.value : 'ALL';

  let displayRows = periodRows;
  if (selectedBranch && selectedBranch !== 'ALL') {
    displayRows = periodRows.filter(r => {
      let cab = resolveKeepRecordCabang(r);
      if (!cab || cab === '-' || cab === '""') cab = 'LAINNYA';
      return cab.toUpperCase() === selectedBranch.toUpperCase();
    });
  }

  const badgeDonut = document.getElementById('tab14DonutBranchBadge');
  const subTitleDonut = document.getElementById('tab14DonutSubTitle');
  if (selectedBranch !== 'ALL') {
    if (badgeDonut) { badgeDonut.classList.remove('hidden'); badgeDonut.innerText = selectedBranch; }
    if (subTitleDonut) subTitleDonut.innerText = `Komposisi keep cabang ${selectedBranch}`;
  } else {
    if (badgeDonut) badgeDonut.classList.add('hidden');
    if (subTitleDonut) subTitleDonut.innerText = 'Distribusi status keep cabang reguler';
  }

  const kpiRows = getTab14ClosingRateRows(displayRows, currentTab14Scope);
  let kpiWin = 0, kpiProgress = 0, kpiNeedToCheck = 0, kpiLose = 0, kpiUnassign = 0;

  kpiRows.forEach(r => {
    if (isKeepUnassigned(r)) kpiUnassign++;
    const st = resolveEffectiveKeepStatus(r);
    if (st === 'WIN') kpiWin++;
    else if (st === 'NEED TO CHECK') kpiNeedToCheck++;
    else if (st.includes('PROGRESS')) kpiProgress++;
    else if (st === 'LOSE' || st === 'TAKE OUT' || st.includes('CANCEL') || st.includes('BATAL')) kpiLose++;
  });

  const kpiTotal = kpiRows.length;

  setKeepKpiBannerMetrics({
    totalCount: 'tab14KpiTotalKeep',
    totalRatio: 'tab14KpiTotalRatio',
    unassignCount: 'tab14KpiUnassign',
    unassignRatio: 'tab14KpiUnassignRatio',
    winCount: 'tab14KpiWin',
    winRatio: 'tab14KpiWinRatio',
    needToCheckCount: 'tab14KpiNeedToCheck',
    needToCheckRatio: 'tab14KpiNeedToCheckRatio',
    progressCount: 'tab14KpiProgress',
    progressRatio: 'tab14KpiProgressRatio',
    loseCount: 'tab14KpiLose',
    loseRatio: 'tab14KpiLoseRatio',
    closingRate: 'tab14KpiClosingRate',
    closingRateFraction: 'tab14KpiClosingRateFraction',
  }, {
    total: kpiTotal,
    unassign: kpiUnassign,
    win: kpiWin,
    needToCheck: kpiNeedToCheck,
    progress: kpiProgress,
    lose: kpiLose,
  });

  const { branches, totals } = getBranchClosingRateSummary(periodRows, currentTab14Scope);
  const picList = getPicClosingRateSummary(displayRows, currentTab14Scope);

  const scopedBranch = selectedBranch !== 'ALL' ? branches.find(b => b.name === selectedBranch) : null;
  const topRateBranch = scopedBranch || branches[0] || null;
  const topWinBranch = scopedBranch || ([...branches].sort((a, b) => (b.win - a.win) || (b.closingRateNum - a.closingRateNum))[0] || null);
  const topPic = picList.find(p => !p.isUnassigned) || picList[0] || null;

  const setTxt14 = (id, v) => { const el = document.getElementById(id); if (el) el.innerText = v; };
  setTxt14('tab14TopBranchName', topRateBranch ? topRateBranch.name : '-');
  setTxt14('tab14TopBranchMeta', topRateBranch ? `Closing Rate: ${topRateBranch.closingRateStr}% (${topRateBranch.win}/${topRateBranch.total} Deal)` : 'Belum ada data');

  setTxt14('tab14NetworkClosingRate', scopedBranch ? `${scopedBranch.closingRateStr}%` : `${totals.networkRateStr}%`);
  setTxt14('tab14NetworkClosingMeta', scopedBranch
    ? `${scopedBranch.win.toLocaleString('id-ID')} dari ${scopedBranch.total.toLocaleString('id-ID')} keep menjadi Closing WIN`
    : `${totals.totalWin.toLocaleString('id-ID')} dari ${totals.totalKeep.toLocaleString('id-ID')} keep menjadi Closing WIN`);

  setTxt14('tab14TopWinBranchName', topWinBranch ? topWinBranch.name : '-');
  setTxt14('tab14TopWinBranchMeta', topWinBranch ? `${topWinBranch.win.toLocaleString('id-ID')} Deal (Closing Rate ${topWinBranch.closingRateStr}%)` : '0 Deal');

  setTxt14('tab14TopPicName', topPic ? topPic.name : '-');
  setTxt14('tab14TopPicMeta', topPic ? `Closing Rate: ${topPic.closingRateStr}% (${topPic.win}/${topPic.total} Deal)` : 'Belum ada data');

  // Render Leaderboard Cabang
  const tbody = document.getElementById('tab14LeaderboardBody');
  if (tbody) {
    const displayBranches = selectedBranch !== 'ALL' ? branches.filter(b => b.name === selectedBranch) : branches;
    if (displayBranches.length === 0) {
      tbody.innerHTML = `<tr><td colspan="9" class="px-4 py-8 text-center text-slate-400">Tidak ada data cabang untuk filter yang dipilih.</td></tr>`;
    } else {
      tbody.innerHTML = displayBranches.map((b, idx) => {
        const rank = idx + 1;
        let rankBadge = `<span class="font-bold text-slate-500 font-mono text-xs">#${rank}</span>`;
        if (rank === 1) rankBadge = `<span class="inline-flex items-center justify-center px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-black text-xs shadow-2xs">🥇 1</span>`;
        else if (rank === 2) rankBadge = `<span class="inline-flex items-center justify-center px-2 py-0.5 rounded-full bg-slate-200 text-slate-700 font-black text-xs shadow-2xs">🥈 2</span>`;
        else if (rank === 3) rankBadge = `<span class="inline-flex items-center justify-center px-2 py-0.5 rounded-full bg-amber-700/10 text-amber-800 font-black text-xs shadow-2xs">🥉 3</span>`;

        const barWidth = Math.min(100, Math.max(0, b.closingRateNum));
        const barColor = b.closingRateNum >= 40 ? 'bg-emerald-500' : (b.closingRateNum >= 25 ? 'bg-purple-500' : 'bg-amber-500');
        const textColor = b.closingRateNum >= 40 ? 'text-emerald-700' : (b.closingRateNum >= 25 ? 'text-purple-700' : 'text-amber-700');

        return `
          <tr class="hover:bg-slate-50/80 transition cursor-pointer select-none" onclick="jumpToKeepWithBranchFilter('${escapeHtml(b.name)}')">
            <td class="px-4 py-3 text-center align-middle whitespace-nowrap">${rankBadge}</td>
            <td class="px-4 py-3 text-left align-middle whitespace-nowrap">
              <span class="inline-flex items-center gap-1 rounded-lg bg-purple-50 border border-purple-200/80 px-2.5 py-1 text-xs font-bold text-purple-800 tracking-tight shadow-2xs">
                <span class="size-1.5 rounded-full bg-purple-500"></span>
                <span>${escapeHtml(b.name)}</span>
              </span>
            </td>
            <td class="px-3 py-3 text-center align-middle font-bold text-slate-800 whitespace-nowrap">${b.total.toLocaleString('id-ID')}</td>
            <td class="px-3 py-3 text-center align-middle whitespace-nowrap">
              <span class="inline-flex items-center gap-1 font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded text-xs">${b.win.toLocaleString('id-ID')} Deal</span>
            </td>
            <td class="px-3 py-3 text-center align-middle font-semibold text-sky-700 whitespace-nowrap">${b.progress.toLocaleString('id-ID')}</td>
            <td class="px-3 py-3 text-center align-middle font-semibold text-rose-600 whitespace-nowrap">${b.lose.toLocaleString('id-ID')}</td>
            <td class="px-3 py-3 text-center align-middle font-semibold text-amber-700 whitespace-nowrap">${b.unassign.toLocaleString('id-ID')}</td>
            <td class="px-4 py-3 text-left align-middle min-w-[165px]">
              <div class="flex items-center gap-2">
                <div class="w-24 bg-slate-100 rounded-full h-2.5 overflow-hidden shrink-0">
                  <div class="${barColor} h-2.5 rounded-full transition-all duration-300" style="width: ${barWidth}%;"></div>
                </div>
                <span class="inline-flex items-center text-xs font-black ${textColor}">${b.closingRateStr}%</span>
              </div>
            </td>
            <td class="px-3 py-3 text-center align-middle whitespace-nowrap">
              <button type="button" class="inline-flex items-center justify-center gap-1 rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] font-bold text-slate-600 hover:border-brand-500 hover:text-brand-600 hover:bg-brand-50 transition shadow-2xs cursor-pointer" onclick="event.stopPropagation(); jumpToKeepWithBranchFilter('${escapeHtml(b.name)}')">
                <span>Cek</span>
                <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"/></svg>
              </button>
            </td>
          </tr>
        `;
      }).join('');
    }
  }

  renderTab14PicLeaderboard(picList);
  renderTab14BarChart(branches, totals.networkRateNum);
  renderTab14DonutChart({
    total: kpiTotal,
    unassign: kpiUnassign,
    progress: kpiProgress + kpiNeedToCheck,
    win: kpiWin,
    lose: kpiLose
  });
}
window.renderTab14ClosingRateDashboard = renderTab14ClosingRateDashboard;

function renderTab14PicLeaderboard(pics) {
  const tbody = document.getElementById('tab14LeaderboardPicBody');
  if (!tbody) return;

  if (!pics || pics.length === 0) {
    tbody.innerHTML = `<tr><td colspan="9" class="px-4 py-8 text-center text-slate-400">Tidak ada data PIC follow up untuk filter yang dipilih.</td></tr>`;
    return;
  }

  tbody.innerHTML = pics.map((p, idx) => {
    const rank = idx + 1;
    let rankBadge = `<span class="font-bold text-slate-500 font-mono text-xs">#${rank}</span>`;
    if (p.isUnassigned) {
      rankBadge = `<span class="inline-flex items-center justify-center px-2 py-0.5 rounded-full bg-slate-100 text-slate-500 font-bold text-[11px]">-</span>`;
    } else if (rank === 1) {
      rankBadge = `<span class="inline-flex items-center justify-center px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-black text-xs shadow-2xs">🥇 1</span>`;
    } else if (rank === 2) {
      rankBadge = `<span class="inline-flex items-center justify-center px-2 py-0.5 rounded-full bg-slate-200 text-slate-700 font-black text-xs shadow-2xs">🥈 2</span>`;
    } else if (rank === 3) {
      rankBadge = `<span class="inline-flex items-center justify-center px-2 py-0.5 rounded-full bg-amber-700/10 text-amber-800 font-black text-xs shadow-2xs">🥉 3</span>`;
    }

    const barWidth = Math.min(100, Math.max(0, p.closingRateNum));
    const barColor = p.closingRateNum >= 40 ? 'bg-emerald-500' : (p.closingRateNum >= 25 ? 'bg-purple-500' : 'bg-amber-500');
    const textColor = p.closingRateNum >= 40 ? 'text-emerald-700' : (p.closingRateNum >= 25 ? 'text-purple-700' : 'text-amber-700');
    const cleanInitial = p.name.replace(/[^a-zA-Z0-9]/g, '').slice(0, 2).toUpperCase() || 'PIC';

    return `
      <tr class="hover:bg-slate-50/80 transition cursor-pointer select-none" onclick="jumpToKeepWithPicFilter('${escapeHtml(p.name)}')">
        <td class="px-4 py-3 text-center align-middle whitespace-nowrap">${rankBadge}</td>
        <td class="px-4 py-3 text-left align-middle whitespace-nowrap">
          <div class="flex items-center gap-2.5">
            <div class="size-8 rounded-full ${p.isUnassigned ? 'bg-amber-100 text-amber-700' : 'bg-purple-50 text-purple-700'} font-bold flex items-center justify-center shrink-0 border border-slate-200 text-xs">
              ${p.isUnassigned ? '⚠️' : cleanInitial}
            </div>
            <div>
              <div class="font-bold text-slate-900 tracking-tight text-xs">${escapeHtml(p.name)}</div>
              <div class="text-[10px] text-slate-400 font-mono">${escapeHtml(p.phone || '-')}</div>
            </div>
          </div>
        </td>
        <td class="px-3 py-3 text-center align-middle whitespace-nowrap">
          <span class="inline-flex items-center gap-1 rounded-md bg-slate-100 border border-slate-200/80 px-2 py-0.5 text-[11px] font-bold text-slate-700">${escapeHtml(p.cabang)}</span>
        </td>
        <td class="px-3 py-3 text-center align-middle font-bold text-slate-800 whitespace-nowrap">${p.total.toLocaleString('id-ID')}</td>
        <td class="px-3 py-3 text-center align-middle whitespace-nowrap">
          <span class="inline-flex items-center gap-1 font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded text-xs">${p.win.toLocaleString('id-ID')} Deal</span>
        </td>
        <td class="px-3 py-3 text-center align-middle font-semibold text-sky-700 whitespace-nowrap">${p.progress.toLocaleString('id-ID')}</td>
        <td class="px-3 py-3 text-center align-middle font-semibold text-rose-600 whitespace-nowrap">${p.lose.toLocaleString('id-ID')}</td>
        <td class="px-4 py-3 text-left align-middle min-w-[155px]">
          <div class="flex items-center gap-2">
            <div class="w-20 bg-slate-100 rounded-full h-2.5 overflow-hidden shrink-0">
              <div class="${barColor} h-2.5 rounded-full transition-all duration-300" style="width: ${barWidth}%;"></div>
            </div>
            <span class="inline-flex items-center text-xs font-black ${textColor}">${p.closingRateStr}%</span>
          </div>
        </td>
        <td class="px-3 py-3 text-center align-middle whitespace-nowrap">
          <button type="button" class="inline-flex items-center justify-center gap-1 rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] font-bold text-slate-600 hover:border-brand-500 hover:text-brand-600 hover:bg-brand-50 transition shadow-2xs cursor-pointer" onclick="event.stopPropagation(); jumpToKeepWithPicFilter('${escapeHtml(p.name)}')">
            <span>Cek</span>
            <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"/></svg>
          </button>
        </td>
      </tr>
    `;
  }).join('');
}

function renderTab14BarChart(branches, networkRateNum) {
  const canvas = document.getElementById('tab14ClosingRateChartCanvas');
  if (!canvas || typeof Chart === 'undefined') return;

  if (tab14BarChartInstance) {
    try { tab14BarChartInstance.destroy(); } catch (e) {}
    tab14BarChartInstance = null;
  }

  const topBranches = (branches || []).slice(0, 15);
  const labels = topBranches.map(b => b.name);
  const rateData = topBranches.map(b => b.closingRateNum);
  const avgLineData = topBranches.map(() => networkRateNum || 0);

  const ctx = canvas.getContext('2d');
  tab14BarChartInstance = new Chart(ctx, {
    type: 'bar',
    data: {
      labels,
      datasets: [
        {
          type: 'line',
          label: 'Rata-rata Jaringan (%)',
          data: avgLineData,
          borderColor: '#059669',
          borderWidth: 2,
          borderDash: [5, 5],
          pointRadius: 3,
          pointBackgroundColor: '#059669',
          fill: false,
          order: 1
        },
        {
          type: 'bar',
          label: 'Closing Rate (%)',
          data: rateData,
          backgroundColor: '#7c3aed',
          hoverBackgroundColor: '#6d28d9',
          borderRadius: 6,
          borderSkipped: false,
          barPercentage: 0.65,
          categoryPercentage: 0.8,
          order: 2
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { display: false },
        tooltip: {
          backgroundColor: '#1e293b',
          padding: 12,
          cornerRadius: 10,
          callbacks: {
            label: function(ctxItem) {
              if (ctxItem.datasetIndex === 0) {
                return ` Rata-rata Jaringan: ${Number(ctxItem.raw || 0).toFixed(2)}%`;
              }
              const b = topBranches[ctxItem.dataIndex];
              return b ? ` Closing Rate: ${b.closingRateStr}% (${b.win}/${b.total} Deal)` : '';
            }
          }
        }
      },
      scales: {
        x: { grid: { display: false }, ticks: { font: { size: 10, weight: '600' }, color: '#64748b', maxRotation: 35 } },
        y: {
          beginAtZero: true,
          suggestedMax: 100,
          grid: { color: '#f1f5f9', drawBorder: false },
          ticks: { font: { size: 10 }, color: '#94a3b8', callback: val => `${val}%` }
        }
      }
    }
  });
}

function renderTab14DonutChart(keepStatus) {
  const canvas = document.getElementById('tab14DonutChartCanvas');
  if (!canvas || typeof Chart === 'undefined') return;

  if (tab14DonutChartInstance) {
    try { tab14DonutChartInstance.destroy(); } catch (e) {}
    tab14DonutChartInstance = null;
  }

  const total = keepStatus ? (keepStatus.total || 0) : 0;
  const unassign = keepStatus ? (keepStatus.unassign || 0) : 0;
  const progress = keepStatus ? (keepStatus.progress || 0) : 0;
  const win = keepStatus ? (keepStatus.win || 0) : 0;
  const lose = keepStatus ? (keepStatus.lose || 0) : 0;

  const setEl = (id, val) => { const el = document.getElementById(id); if (el) el.innerText = val.toLocaleString('id-ID'); };
  setEl('tab14DonutCenterTotal', total);
  setEl('tab14DonutStatUnassign', unassign);
  setEl('tab14DonutStatProgress', progress);
  setEl('tab14DonutStatWin', win);
  setEl('tab14DonutStatLose', lose);

  const ctx = canvas.getContext('2d');
  tab14DonutChartInstance = new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: total === 0 ? ['Tidak Ada Data'] : ['Unassign', 'Sedang Di-Follow Up', 'Closing WIN', 'Lose / Cancel'],
      datasets: [{
        data: total === 0 ? [1] : [unassign, progress, win, lose],
        backgroundColor: total === 0 ? ['#e2e8f0'] : ['#f59e0b', '#0284c7', '#10b981', '#f43f5e'],
        borderWidth: 2,
        borderColor: '#ffffff',
        hoverOffset: 6
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      cutout: '72%'
    }
  });
}

function renderTab10BarChart(branches) {
  const canvas = document.getElementById('tab10OlaChartCanvas');
  if (!canvas || typeof Chart === 'undefined') return;

  if (tab10OlaChartInstance) {
    try { tab10OlaChartInstance.destroy(); } catch (e) {}
    tab10OlaChartInstance = null;
  }

  const topBranches = branches.slice(0, 12);
  const labels = topBranches.map(b => b.name);
  const onTimeData = topBranches.map(b => b.onTime);
  const overdueData = topBranches.map(b => b.overdue);
  const targetLineData = topBranches.map(b => Math.round(b.total * 0.9));

  const ctx = canvas.getContext('2d');
  tab10OlaChartInstance = new Chart(ctx, {
    type: 'bar',
    data: {
      labels: labels,
      datasets: [
        {
          type: 'line',
          label: 'Target SLA 90%',
          data: targetLineData,
          borderColor: '#1e293b',
          borderWidth: 2,
          borderDash: [5, 5],
          pointBackgroundColor: '#1e293b',
          pointBorderColor: '#ffffff',
          pointBorderWidth: 1.5,
          pointRadius: 4,
          pointHoverRadius: 6,
          fill: false,
          tension: 0.1,
          order: 1
        },
        {
          type: 'bar',
          label: 'Tepat Waktu (≤15m)',
          data: onTimeData,
          backgroundColor: '#c9182b',
          hoverBackgroundColor: '#a51122',
          borderRadius: 6,
          borderSkipped: false,
          barPercentage: 0.65,
          categoryPercentage: 0.8,
          order: 2
        },
        {
          type: 'bar',
          label: 'Overdue (>15m)',
          data: overdueData,
          backgroundColor: '#94a3b8',
          hoverBackgroundColor: '#64748b',
          borderRadius: 6,
          borderSkipped: false,
          barPercentage: 0.65,
          categoryPercentage: 0.8,
          order: 3
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: {
        mode: 'index',
        intersect: false
      },
      plugins: {
        legend: {
          display: false
        },
        tooltip: {
          backgroundColor: '#1e293b',
          titleColor: '#ffffff',
          titleFont: { weight: 'bold', size: 12 },
          bodyColor: '#e2e8f0',
          bodyFont: { size: 11 },
          padding: 12,
          cornerRadius: 10,
          boxPadding: 4,
          callbacks: {
            title: function(items) {
              return items.length > 0 ? items[0].label : '';
            },
            afterBody: function(items) {
              if (items.length > 0) {
                const idx = items[0].dataIndex;
                const b = topBranches[idx];
                if (b) {
                  return `Kepatuhan OLA: ${b.complianceRate}%\nTotal Keep: ${b.total} Lead`;
                }
              }
              return '';
            }
          }
        }
      },
      scales: {
        x: {
          grid: {
            display: false
          },
          ticks: {
            font: { size: 10, weight: '600' },
            color: '#64748b',
            maxRotation: 35,
            minRotation: 0
          }
        },
        y: {
          beginAtZero: true,
          grid: {
            color: '#f1f5f9',
            drawBorder: false
          },
          ticks: {
            font: { size: 10 },
            color: '#94a3b8',
            precision: 0
          }
        }
      }
    }
  });
}

function renderTab10DonutChart(keepStatus) {
  const canvas = document.getElementById('tab10DonutChartCanvas');
  if (!canvas || typeof Chart === 'undefined') return;

  if (tab10DonutChartInstance) {
    try { tab10DonutChartInstance.destroy(); } catch (e) {}
    tab10DonutChartInstance = null;
  }

  const total = keepStatus ? (keepStatus.total || 0) : 0;
  const unassign = keepStatus ? (keepStatus.unassign || 0) : 0;
  const progress = keepStatus ? (keepStatus.progress || 0) : 0;
  const win = keepStatus ? (keepStatus.win || 0) : 0;
  const lose = keepStatus ? (keepStatus.lose || 0) : 0;

  // Center text total keep
  const elCenterTotal = document.getElementById('tab10DonutCenterTotal');
  if (elCenterTotal) elCenterTotal.innerText = total.toLocaleString('id-ID');

  // Legend mini stats
  const elUnassign = document.getElementById('tab10DonutStatUnassign');
  const elProgress = document.getElementById('tab10DonutStatProgress');
  const elWin = document.getElementById('tab10DonutStatWin');
  const elLose = document.getElementById('tab10DonutStatLose');

  if (elUnassign) elUnassign.innerText = unassign.toLocaleString('id-ID');
  if (elProgress) elProgress.innerText = progress.toLocaleString('id-ID');
  if (elWin) elWin.innerText = win.toLocaleString('id-ID');
  if (elLose) elLose.innerText = lose.toLocaleString('id-ID');

  const ctx = canvas.getContext('2d');
  const chartData = (total === 0) ? [1] : [unassign, progress, win, lose];
  const chartColors = (total === 0) ? ['#e2e8f0'] : ['#f59e0b', '#0284c7', '#10b981', '#f43f5e'];
  const chartHoverColors = (total === 0) ? ['#cbd5e1'] : ['#d97706', '#0369a1', '#059669', '#e11d48'];
  const chartLabels = (total === 0) 
    ? ['Tidak Ada Data'] 
    : ['Unassign', 'Sedang Di-Follow Up', 'Closing WIN', 'Lose / Cancel'];

  tab10DonutChartInstance = new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: chartLabels,
      datasets: [
        {
          data: chartData,
          backgroundColor: chartColors,
          hoverBackgroundColor: chartHoverColors,
          borderWidth: 2,
          borderColor: '#ffffff',
          hoverOffset: 6
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: {
          display: false
        },
        tooltip: {
          backgroundColor: '#1e293b',
          titleColor: '#ffffff',
          titleFont: { weight: 'bold', size: 12 },
          bodyColor: '#f8fafc',
          bodyFont: { size: 11 },
          padding: 10,
          cornerRadius: 8,
          callbacks: {
            label: function(item) {
              if (total === 0) return ' 0 data';
              const val = item.raw || 0;
              const pct = total > 0 ? Math.round((val / total) * 100) : 0;
              return ` ${item.label}: ${val.toLocaleString('id-ID')} (${pct}%)`;
            }
          }
        }
      },
      cutout: '72%'
    }
  });
}

function formatPickupDate(val) {
  if (!val || val === '-') return '-';
  const lower = String(val).toLowerCase().trim();
  if (lower.includes('hari ini')) {
    return `<span class="text-crimson font-bold">Hari ini</span>`;
  }
  return val;
}

function getModernStatusPill(st) {
  const norm = String(st || '').trim().toUpperCase();
  if (norm === 'DIHAPUS GRUP' || norm === 'HAPUS GRUP' || norm === 'DELETED_IN_GROUP' || norm === 'HAPUS') {
    return `<span class="inline-flex items-center gap-1.5 rounded-full bg-rose-50 px-2.5 py-1 text-[11px] font-bold text-rose-700 border border-rose-200 shadow-xs" title="Format keep ini dihapus dari grup WhatsApp (tidak masuk hitungan KPI)"><span>🗑️</span><span>Dihapus dari Grup</span></span>`;
  }
  if (norm === 'WIN') {
    return `<span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-700 border border-emerald-200/80 shadow-xs"><span class="size-1.5 rounded-full bg-emerald-500"></span>Win</span>`;
  }
  if (norm === 'ON PROGRESS LOW' || norm === 'LOW') {
    return `<span class="inline-flex items-center gap-1.5 rounded-full bg-sky-50 px-2.5 py-1 text-[11px] font-bold text-sky-700 border border-sky-200/80 shadow-xs"><span class="size-1.5 rounded-full bg-sky-500"></span>Low</span>`;
  }
  if (norm.includes('PROGRESS')) {
    return `<span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-1 text-[11px] font-bold text-amber-700 border border-amber-200/80 shadow-xs"><span class="size-1.5 rounded-full bg-amber-500"></span>On Progress</span>`;
  }
  if (norm === 'LOSE' || norm === 'TAKE OUT') {
    return `<span class="inline-flex items-center gap-1.5 rounded-full bg-rose-50 px-2.5 py-1 text-[11px] font-bold text-rose-700 border border-rose-200/80 shadow-xs"><span class="size-1.5 rounded-full bg-rose-500"></span>Lose</span>`;
  }
  return `<span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-semibold text-slate-600 border border-slate-200/80 shadow-xs"><span class="size-1.5 rounded-full bg-slate-400"></span>${st || '-'}</span>`;
}

let currentKeepStatusContext = null;
function openStatusChangeQuickModal(rawWA, keepRowIdx, currentStatus) {
  const row = resolveKeepRowRef(keepRowIdx);
  currentKeepStatusContext = { rawWA, keepRowIdx, currentStatus, row };
  const modal = document.getElementById('keepStatusModal');
  if (!modal) return;
  const nameEl = document.getElementById('keepStatusModalCustName');
  if (nameEl && row) {
    nameEl.innerText = row['Nama'] ? `Customer: ${row['Nama']}` : '-';
  }
  modal.style.display = 'flex';
}

function closeKeepStatusModal() {
  const modal = document.getElementById('keepStatusModal');
  if (modal) modal.style.display = 'none';
  currentKeepStatusContext = null;
}

function selectQuickKeepStatus(newStatus) {
  if (!currentKeepStatusContext) return;
  const { rawWA, keepRowIdx, currentStatus, row } = currentKeepStatusContext;
  const cleanSt = String(newStatus).trim().toUpperCase();
  const targetRow = row || resolveKeepRowRef(keepRowIdx);

  if (cleanSt !== currentStatus && targetRow) {
    const oldSt = targetRow['Status'];
    const keepId = targetRow.id || null;
    targetRow['Status'] = cleanSt;
    rerenderAllKeepTables();
    triggerBackgroundKeepStatusSync(rawWA, cleanSt, oldSt, () => {
      targetRow['Status'] = oldSt;
      rerenderAllKeepTables();
    }, keepId);
  }
  closeKeepStatusModal();
}
window.openStatusChangeQuickModal = openStatusChangeQuickModal;
window.closeKeepStatusModal = closeKeepStatusModal;
window.selectQuickKeepStatus = selectQuickKeepStatus;

let currentManualAssignContext = null;

function openManualAssignFUModal(keepRowIdx) {
  const row = resolveKeepRowRef(keepRowIdx);
  if (!row) return;

  currentManualAssignContext = { keepRowIdx, row };
  const modal = document.getElementById('assignManualFUModal');
  if (!modal) return;

  const custNameEl = document.getElementById('assignManualCustName');
  const custWAEl = document.getElementById('assignManualCustWA');
  const barangEl = document.getElementById('assignManualBarang');
  const cabangEl = document.getElementById('assignManualCabang');
  const nameInput = document.getElementById('assignManualFUName');
  const phoneInput = document.getElementById('assignManualFUPhone');
  const selectPicEl = document.getElementById('assignManualSelectPic');

  const custName = row['Nama'] || row['Customer'] || '-';
  const rawWA = row['Nomor WhatsApp'] || row['nomor_wa'] || row['WA'] || '-';
  const barang = row['Barang'] || row['Barang Keep'] || row['barang'] || '-';
  const cabang = String(row['Cabang'] || (row['Grup ID'] && KEEP_GROUP_CABANG_MAP[row['Grup ID']] ? KEEP_GROUP_CABANG_MAP[row['Grup ID']].cabang : '') || '-').trim();

  if (custNameEl) custNameEl.innerText = custName;
  if (custWAEl) custWAEl.innerText = rawWA;
  if (barangEl) barangEl.innerText = barang;
  if (cabangEl) cabangEl.innerText = cabang || '-';

  const curFUName = String(row['Nama Tim Follow Up'] || row['nama_tim_follow_up'] || row['fu_name'] || '').trim();
  const curFUPhone = String(row['Nomor Follow Up'] || row['nomor_follow_up'] || row['Nomor FU'] || row['nomor_fu'] || '').trim();

  if (nameInput) nameInput.value = curFUName;
  if (phoneInput) phoneInput.value = curFUPhone;

  // Populate dropdown master PIC dengan prioritas cabang baris customer
  if (selectPicEl) {
    const pics = (typeof getMasterDataPICs === 'function') ? getMasterDataPICs() : [];
    const cleanCabang = (cabang && cabang !== '-') ? cabang.toUpperCase() : '';

    const sameBranch = [];
    const otherBranchMap = {};

    if (Array.isArray(pics) && pics.length > 0) {
      pics.forEach(p => {
        if (!p.picName) return;
        const isMatch = cleanCabang && isCabangMatching(cleanCabang, p.cabang, p.picName);
        if (isMatch) {
          sameBranch.push(p);
        } else {
          const branchKey = (p.cabang && p.cabang !== '-') ? p.cabang.toUpperCase() : 'LAINNYA';
          if (!otherBranchMap[branchKey]) otherBranchMap[branchKey] = [];
          otherBranchMap[branchKey].push(p);
        }
      });
    }

    let picOptions = '';
    if (sameBranch.length > 0) {
      picOptions += `<option value="">-- ⭐ Prioritas Cabang ${escapeHtml(cleanCabang)} (${sameBranch.length} PIC) --</option>`;
      picOptions += `<optgroup label="⭐ PRIORITAS PIC CABANG ${escapeHtml(cleanCabang)} (${sameBranch.length} PIC)">`;
      sameBranch.forEach(p => {
        const val = JSON.stringify({ name: p.picName, phone: p.wa || '' }).replace(/"/g, '&quot;');
        picOptions += `<option value="${val}">⭐ ${escapeHtml(p.picName)} (${escapeHtml(p.wa || '-')})</option>`;
      });
      picOptions += '</optgroup>';
    } else {
      picOptions += '<option value="">-- Ketik Manual atau Pilih Master PIC --</option>';
    }

    // Cabang-cabang lainnya terkelompok rapi sesuai nama cabang
    const otherBranchKeys = Object.keys(otherBranchMap).sort();
    if (otherBranchKeys.length > 0) {
      otherBranchKeys.forEach(bKey => {
        const bPics = otherBranchMap[bKey];
        picOptions += `<optgroup label="Cabang ${escapeHtml(bKey)} (${bPics.length} PIC)">`;
        bPics.forEach(p => {
          const val = JSON.stringify({ name: p.picName, phone: p.wa || '' }).replace(/"/g, '&quot;');
          picOptions += `<option value="${val}">${escapeHtml(p.picName)} (${escapeHtml(p.wa || '-')})</option>`;
        });
        picOptions += '</optgroup>';
      });
    }

    selectPicEl.innerHTML = picOptions;
    selectPicEl.value = '';
  }

  modal.style.display = 'flex';
  setTimeout(() => {
    if (nameInput) nameInput.focus();
  }, 50);
}

function closeAssignManualFUModal() {
  const modal = document.getElementById('assignManualFUModal');
  if (modal) modal.style.display = 'none';
  currentManualAssignContext = null;
}

function onSelectMasterPicChanged(val) {
  if (!val) return;
  try {
    const data = JSON.parse(val);
    const nameInput = document.getElementById('assignManualFUName');
    const phoneInput = document.getElementById('assignManualFUPhone');
    if (nameInput && data.name) nameInput.value = data.name;
    if (phoneInput && data.phone) phoneInput.value = data.phone;
  } catch (e) {}
}

async function submitAssignManualFU(event) {
  if (event) event.preventDefault();
  if (!currentManualAssignContext) return;

  const { keepRowIdx, row } = currentManualAssignContext;
  const nameInput = document.getElementById('assignManualFUName');
  const phoneInput = document.getElementById('assignManualFUPhone');

  const fuName = (nameInput ? nameInput.value : '').trim();
  let fuPhone = (phoneInput ? phoneInput.value : '').trim();

  if (!fuName) {
    alert('Silakan masukkan Nama Tim Follow Up.');
    if (nameInput) nameInput.focus();
    return;
  }
  if (!fuPhone) {
    alert('Silakan masukkan Nomor WhatsApp/HP Tim Follow Up.');
    if (phoneInput) phoneInput.focus();
    return;
  }

  // Normalisasi nomor telepon
  let cleanPhone = fuPhone.replace(/\D/g, '');
  if (cleanPhone.startsWith('08')) cleanPhone = '628' + cleanPhone.slice(2);
  else if (cleanPhone.startsWith('8')) cleanPhone = '628' + cleanPhone.slice(1);

  // 1. OPTIMISTIC UPDATE LANGSUNG DI TABEL (0ms)
  row['Nama Tim Follow Up'] = fuName;
  row['nama_tim_follow_up'] = fuName;
  row['fu_name'] = fuName;
  row['Nomor Follow Up'] = cleanPhone;
  row['nomor_follow_up'] = cleanPhone;
  row['Nomor FU'] = cleanPhone;
  row['nomor_fu'] = cleanPhone;
  if (!row['Timestamp FU'] && !row.timestamp_fu) {
    const nowIsoFu = new Date().toISOString();
    row['Timestamp FU'] = nowIsoFu;
    row.timestamp_fu = nowIsoFu;
  }

  const currentSt = String(row['Status'] || '').trim().toUpperCase();
  if (!currentSt || currentSt === 'PENDING' || currentSt === 'BELUM DIINPUT' || currentSt === 'NEW') {
    row['Status'] = 'ON PROGRESS';
  }

  const resolvedRefRow = resolveKeepRowRef(keepRowIdx);
  if (resolvedRefRow && resolvedRefRow !== row) {
    resolvedRefRow['Nama Tim Follow Up'] = fuName;
    resolvedRefRow['nama_tim_follow_up'] = fuName;
    resolvedRefRow['fu_name'] = fuName;
    resolvedRefRow['Nomor Follow Up'] = cleanPhone;
    resolvedRefRow['nomor_follow_up'] = cleanPhone;
    resolvedRefRow['Nomor FU'] = cleanPhone;
    resolvedRefRow['nomor_fu'] = cleanPhone;
    if (!resolvedRefRow['Timestamp FU'] && !resolvedRefRow.timestamp_fu) {
      resolvedRefRow['Timestamp FU'] = row['Timestamp FU'];
      resolvedRefRow.timestamp_fu = row.timestamp_fu;
    }
    if (!currentSt || currentSt === 'PENDING' || currentSt === 'BELUM DIINPUT' || currentSt === 'NEW') {
      resolvedRefRow['Status'] = 'ON PROGRESS';
    }
  }

  rerenderAllKeepTables();
  closeAssignManualFUModal();
  if (typeof showSaveToast === 'function') {
    showSaveToast(`✓ Tim Follow Up berhasil di-assign ke ${fuName}!`);
  }

  // 2. SINKRONISASI KE DATABASE SQL DCMS
  try {
    const rawWA = row['Nomor WhatsApp'] || row['nomor_wa'] || '';
    const normCustWA = String(rawWA).replace(/\D/g, '');
    const keepId = row.id || null;

    const res = await fetch('/api/assign-keep-fu', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json'
      },
      body: JSON.stringify({
        id: keepId,
        nomorWA: normCustWA,
        nama_fu: fuName,
        nomor_fu: cleanPhone
      })
    });

    if (res.ok) {
      try {
        const resJson = await res.json();
        if (resJson && resJson.timestamp_fu) {
          row['Timestamp FU'] = resJson.timestamp_fu;
          row.timestamp_fu = resJson.timestamp_fu;
          if (resolvedRefRow && resolvedRefRow !== row) {
            resolvedRefRow['Timestamp FU'] = resJson.timestamp_fu;
            resolvedRefRow.timestamp_fu = resJson.timestamp_fu;
          }
          rerenderAllKeepTables();
        }
      } catch (e) {}
    } else {
      console.warn('Backend assign-keep-fu non-200, mencoba webhook fonnte...');
      await fetch('/api/fonnte-webhook', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'UPDATE_REACTION_FU',
          id: keepId,
          nomorWA: normCustWA,
          nomor_fu: cleanPhone,
          nama_sales: fuName
        })
      });
    }
  } catch (err) {
    console.error('Gagal simpan assign manual ke backend:', err);
  }
}

window.openManualAssignFUModal = openManualAssignFUModal;
window.closeAssignManualFUModal = closeAssignManualFUModal;
window.onSelectMasterPicChanged = onSelectMasterPicChanged;
window.submitAssignManualFU = submitAssignManualFU;

let currentDeleteKeepContext = null;

function canDeleteKeepFormat() {
  if (typeof window.CAN_DELETE_KEEP !== 'undefined') {
    return Boolean(window.CAN_DELETE_KEEP);
  }
  return Boolean(window.IS_SUPERADMIN && !window.IS_GUEST);
}

function isSuperadminDeleteKeepEnabled() {
  return canDeleteKeepFormat();
}

async function toggleSuperadminKeepDelete(checked) {
  // Backward compatibility stub jika dipanggil dari luar
  window.CAN_DELETE_KEEP = Boolean(checked);
  renderKeepPage();
}

function confirmDeleteKeepRow(keepRowIdx) {
  if (!canDeleteKeepFormat()) {
    alert('Akses ditolak: Anda tidak memiliki hak akses untuk menghapus data format keep.');
    return;
  }

  const row = resolveKeepRowRef(keepRowIdx);
  if (!row) return;

  currentDeleteKeepContext = { keepRowIdx, row };
  const modal = document.getElementById('deleteKeepConfirmModal');
  if (!modal) return;

  const nameEl = document.getElementById('delModalCustName');
  const waEl = document.getElementById('delModalCustWA');
  const barangEl = document.getElementById('delModalBarang');
  const cabangEl = document.getElementById('delModalCabang');

  if (nameEl) nameEl.innerText = row['Nama'] || row['Customer'] || '-';
  if (waEl) waEl.innerText = row['Nomor WhatsApp'] || row['nomor_wa'] || row['WA'] || '-';
  if (barangEl) barangEl.innerText = row['Barang'] || row['Barang Keep'] || row['barang'] || '-';
  if (cabangEl) cabangEl.innerText = row['Cabang'] || '-';

  modal.style.display = 'flex';
}

function closeDeleteKeepModal() {
  const modal = document.getElementById('deleteKeepConfirmModal');
  if (modal) modal.style.display = 'none';
  currentDeleteKeepContext = null;
}

async function executeDeleteKeepRow() {
  if (!currentDeleteKeepContext) return;
  const { keepRowIdx, row } = currentDeleteKeepContext;
  const btn = document.getElementById('btnConfirmDeleteKeep');
  if (btn) btn.disabled = true;

  const keepId = row.id || null;
  const rawWA = row['Nomor WhatsApp'] || row['nomor_wa'] || '';
  const normWA = String(rawWA).replace(/\D/g, '');

  // 1. Optimistic removal di tabel (0ms)
  if (typeof keepRowIdx === 'string' && keepRowIdx.startsWith('mp:')) {
    const mpIdx = parseInt(keepRowIdx.slice(3), 10);
    if (!isNaN(mpIdx) && filteredMarketplaceRows[mpIdx]) filteredMarketplaceRows.splice(mpIdx, 1);
  } else if (filteredKeepRows[keepRowIdx]) {
    filteredKeepRows.splice(keepRowIdx, 1);
  }
  if (Array.isArray(rawKeepRows)) {
    const rawIdx = rawKeepRows.findIndex(r => (keepId && r.id === keepId) || (normWA && String(r['Nomor WA'] || r.nomor_wa).replace(/\D/g, '') === normWA));
    if (rawIdx !== -1) rawKeepRows.splice(rawIdx, 1);
  }

  closeDeleteKeepModal();
  rerenderAllKeepTables();
  if (typeof applyKeepFilters === 'function') applyKeepFilters();
  if (typeof showSaveToast === 'function') {
    showSaveToast('✓ Data format keep berhasil dihapus!');
  }

  // 2. Hapus di database SQL DCMS
  try {
    const res = await fetch('/api/delete-keep', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
      body: JSON.stringify({ id: keepId, nomorWA: normWA })
    });

    if (!res.ok) {
      console.warn('Backend delete-keep failed, trying fallback webhook...');
      await fetch('/api/fonnte-webhook', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'DELETE_KEEP', id: keepId, nomorWA: normWA })
      });
    }
  } catch (err) {
    console.error('Gagal hapus data keep di backend:', err);
  } finally {
    if (btn) btn.disabled = false;
  }
}

window.isSuperadminDeleteKeepEnabled = isSuperadminDeleteKeepEnabled;
window.toggleSuperadminKeepDelete = toggleSuperadminKeepDelete;
window.confirmDeleteKeepRow = confirmDeleteKeepRow;
window.closeDeleteKeepModal = closeDeleteKeepModal;
window.executeDeleteKeepRow = executeDeleteKeepRow;

function renderKeepPage() {
  const tbody = document.getElementById('keepTableBody');
  if (!tbody) return;
  tbody.innerHTML = '';

  const total = filteredKeepRows.length;
  const maxPage = Math.max(1, Math.ceil(total / KEEP_PAGE_SIZE));
  const startIdx = (keepCurrentPage - 1) * KEEP_PAGE_SIZE;
  const endIdx = Math.min(startIdx + KEEP_PAGE_SIZE, total);
  const pageRows = filteredKeepRows.slice(startIdx, endIdx);

  // Update hero subtitle and pagination info
  const heroSub = document.getElementById('customerHeroSub');
  if (heroSub) {
    heroSub.innerText = `${total.toLocaleString('id-ID')} Data Realtime`;
  }

  const paginationInfoEl = document.getElementById('keepPaginationInfo');
  if (paginationInfoEl) {
    paginationInfoEl.innerText = total > 0 
      ? `Menampilkan ${startIdx + 1} - ${endIdx} dari total ${total.toLocaleString('id-ID')} Data` 
      : 'Tidak ada data customer yang sesuai filter';
  }
  const curPageTextEl = document.getElementById('keepCurrentPageText');
  if (curPageTextEl) curPageTextEl.innerText = `Halaman ${keepCurrentPage} / ${maxPage}`;
  const btnPrev = document.getElementById('btnKeepPrev');
  if (btnPrev) btnPrev.disabled = keepCurrentPage <= 1;
  const btnNext = document.getElementById('btnKeepNext');
  if (btnNext) btnNext.disabled = keepCurrentPage >= maxPage;

  if (pageRows.length === 0) {
    tbody.innerHTML = `<tr><td colspan="14" class="px-6 py-12 text-center text-xs font-medium text-slate-400 bg-white">Tidak ada data customer untuk filter yang dipilih.</td></tr>`;
    return;
  }

  pageRows.forEach((r, i) => {
    const rawWA = String(r['Nomor WA'] || '').replace(/\D/g, '');
    const normWA = normalizePhone(rawWA);
    const displayWA = formatPhoneDisplay(rawWA);
    const custName = r['Nama'] || '-';
    const initials = getCustomerInitials(custName);
    const keepRowIdx = startIdx + i;
    const olaMeta = getKeepOLAMeta(r);

    // 1. CUSTOMER CELL: Avatar Circle + Name Bold + Phone Subtext (Dengan tombol hapus jika memiliki izin)
    const canDeleteKeep = canDeleteKeepFormat();
    const deleteBtnHtml = canDeleteKeep ? `
      <button type="button" class="size-7 rounded-lg bg-rose-50 text-rose-500 hover:bg-rose-600 hover:text-white border border-rose-200/90 flex items-center justify-center shrink-0 transition cursor-pointer shadow-2xs group" onclick="confirmDeleteKeepRow(${keepRowIdx})" title="Hapus format keep ini">
        <svg class="size-3.5 text-rose-500 group-hover:text-white transition" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
      </button>
    ` : '';

    const keepIdBadge = r.id ? `
      <span class="inline-flex items-center rounded bg-slate-100 border border-slate-200/80 px-1.5 py-0.5 font-mono text-[10px] font-bold text-slate-600 hover:bg-slate-200 transition cursor-pointer shrink-0" title="Primary Key SQL (Klik untuk salin ID #${r.id})" onclick="event.stopPropagation(); navigator.clipboard && navigator.clipboard.writeText('${r.id}'); if (typeof showSaveToast === 'function') showSaveToast('ID Keep #${r.id} disalin');">#${r.id}</span>
    ` : '';

    const custHtml = `
      <div class="flex items-center gap-2">
        ${deleteBtnHtml}
        <div class="size-9 rounded-xl bg-brand-500/10 text-brand-700 border border-brand-500/20 font-black text-xs flex items-center justify-center shrink-0 tracking-wider shadow-xs" title="${custName}">
          ${initials}
        </div>
        <div class="min-w-0">
          <div class="flex items-center gap-1.5">
            <div class="font-bold text-slate-900 text-xs truncate max-w-[140px]" title="${custName}">${custName}</div>
            ${keepIdBadge}
          </div>
          <div class="flex items-center gap-1.5">
            ${(normWA && normWA.length >= 8 && !window.IS_GUEST) ? `
              <a href="https://wa.me/${normWA}" target="_blank" class="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-600 hover:text-emerald-700 transition" title="Hubungi customer di WhatsApp">
                <span class="size-1.5 rounded-full bg-emerald-500"></span>
                <span>${displayWA}</span>
              </a>
            ` : `<span class="text-[11px] text-slate-500 font-mono">${displayWA || '-'}</span>`}
            ${!window.IS_GUEST ? `
              <button type="button" class="text-slate-400 hover:text-brand-600 transition cursor-pointer p-0.5 rounded shrink-0" onclick="event.stopPropagation(); openKeepEditPhoneModal(${keepRowIdx})" title="Edit nomor HP konsumen">
                <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L6.832 19.82a4.5 4.5 0 0 1-1.897 1.13l-2.685.8.8-2.685a4.5 4.5 0 0 1 1.13-1.897L16.863 4.487Zm0 0L19.5 7.125"/></svg>
              </button>
            ` : ''}
          </div>
        </div>
      </div>
    `;

    // 2. REPORT AR CELL
    const arDoc = String(r['REPORT AR'] || '').trim();
    const arOmzetHtml = formatReportArOmzetBadgeHtml(r, !!arDoc);
    const arHtml = arDoc ? `
      <div class="flex flex-col items-center gap-1" data-wa="${rawWA}" data-keep-idx="${keepRowIdx}" data-current-ar="${arDoc}">
        <div class="inline-flex items-center gap-1.5 bg-brand-50 border border-brand-200 rounded-lg px-2.5 py-1">
          <span class="font-mono text-xs font-bold text-brand-700 cursor-pointer hover:underline" onclick="openARDetailModalFromKeep(${keepRowIdx})" title="Klik untuk cek detail faktur AR">
            ${arDoc}
          </span>
          ${!window.IS_GUEST ? `
          <button type="button" class="text-slate-400 hover:text-brand-600 transition cursor-pointer" onclick="event.stopPropagation(); openKeepInputARModal(${keepRowIdx})" title="Ubah nomor AR">
            <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L6.832 19.82a4.5 4.5 0 0 1-1.897 1.13l-2.685.8.8-2.685a4.5 4.5 0 0 1 1.13-1.897L16.863 4.487Zm0 0L19.5 7.125"/></svg>
          </button>
          ` : ''}
        </div>
        ${arOmzetHtml}
      </div>
    ` : `
      <div class="inline-block" data-wa="${rawWA}" data-keep-idx="${keepRowIdx}" data-current-ar="">
        ${!window.IS_GUEST ? `
        <button type="button" class="inline-flex items-center gap-1 rounded-lg border border-dashed border-slate-300 px-2.5 py-1 text-xs font-semibold text-slate-500 hover:border-brand-500 hover:text-brand-600 hover:bg-brand-50/50 transition cursor-pointer" onclick="openKeepInputARModal(${keepRowIdx})" title="Klik untuk menginput nomor AR">
          <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg> Input AR
        </button>
        ` : '<span class="text-xs text-slate-400">-</span>'}
      </div>
    `;

    // 3. STATUS PILL
    const rawSt = resolveEffectiveKeepStatus(r);
    const statusPillHtml = `
      <div class="inline-block ${window.IS_GUEST ? 'cursor-default' : 'cursor-pointer transition hover:scale-105'}" ${window.IS_GUEST ? '' : `onclick="openStatusChangeQuickModal('${rawWA}', ${keepRowIdx}, '${rawSt}')"`} title="${window.IS_GUEST ? 'Status transaksi' : 'Klik untuk mengubah status customer'}">
        ${getModernStatusPill(rawSt)}
      </div>
    `;

    // 4. CABANG BADGE (Resolusi dari field Cabang atau fallback dari Grup WhatsApp)
    const rawCabang = resolveKeepRecordCabang(r);
    const cabangBadgeHtml = rawCabang ? `
      <span class="inline-flex items-center gap-1 rounded-lg bg-sky-50 border border-sky-200/80 px-2 py-0.5 text-[11px] font-bold text-sky-800 tracking-tight shadow-2xs whitespace-nowrap" title="Cabang: ${escapeHtml(rawCabang)}">
        <span class="size-1.5 rounded-full bg-sky-500 shrink-0"></span>
        <span>${escapeHtml(rawCabang)}</span>
      </span>
    ` : `<span class="text-xs text-slate-400 font-medium">-</span>`;

    // 5. TIM FOLLOW UP CELL (Auto-Claim via Webhook Reaction Baileys/WhatsApp)
    const fuName = String(r['Nama Tim Follow Up'] || r['nama_tim_follow_up'] || r['fu_name'] || '').trim();
    const rawFU = String(r['Nomor Follow Up'] || r['nomor_follow_up'] || r['Nomor FU'] || r['nomor_fu'] || '').trim();
    const cleanFUDigits = rawFU.replace(/\D/g, '');

    // Resolusi nomor WhatsApp asli jika nomor_fu berupa WhatsApp LID (15-18 digit acak)
    let actualPhone = cleanFUDigits;
    const isLid = cleanFUDigits.length > 13 || (!cleanFUDigits.startsWith('628') && !cleanFUDigits.startsWith('08') && !cleanFUDigits.startsWith('8'));
    if (isLid && fuName) {
      const masterPics = getMasterDataPICs();
      const matched = masterPics.find(m => m.picName && m.picName.toLowerCase().includes(fuName.toLowerCase()) && m.wa && m.wa.length >= 9 && m.wa.length <= 14);
      if (matched && matched.wa) {
        actualPhone = matched.wa.replace(/\D/g, '');
      }
    }

    const normFU = normalizePhone(actualPhone);
    const isValidMobile = normFU.startsWith('628') && normFU.length >= 10 && normFU.length <= 15;
    const displayFU = isValidMobile ? formatPhoneDisplay(normFU) : (rawFU || '-');

    let fuHtml = '';
    if (fuName || cleanFUDigits) {
      const fuInitials = fuName ? getCustomerInitials(fuName) : 'FU';
      const fuDisplayName = fuName || 'Tim Follow Up';
      fuHtml = `
        <div class="flex items-center gap-2.5">
          <div class="size-7 rounded-lg bg-emerald-500/10 text-emerald-700 border border-emerald-500/20 font-bold text-[10px] flex items-center justify-center shrink-0 shadow-2xs cursor-pointer hover:bg-emerald-500/20 hover:scale-105 transition" title="Klik untuk membuka Live Chat WhatsApp & follow up keep ini" onclick="openDcmsFollowUpLiveChatFromKeep(${keepRowIdx})">
            ${fuInitials}
          </div>
          <div class="min-w-0">
            <div class="flex items-center gap-1.5">
              <div class="font-bold text-slate-800 text-xs truncate max-w-[145px] cursor-pointer hover:text-emerald-700 transition" title="Klik untuk membuka Live Chat WhatsApp & follow up keep ini" onclick="openDcmsFollowUpLiveChatFromKeep(${keepRowIdx})">
                ${escapeHtml(fuDisplayName)}
              </div>
              ${(!window.IS_GUEST) ? `
                <button type="button" class="text-slate-300 hover:text-indigo-600 transition p-0.5 rounded cursor-pointer shrink-0" title="Ubah / Re-assign Tim Follow Up" onclick="openManualAssignFUModal(${keepRowIdx})">
                  <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                </button>
              ` : ''}
            </div>
            ${(isValidMobile && !window.IS_GUEST) ? `
              <div class="flex items-center gap-1.5">
                <button type="button" class="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-600 hover:text-emerald-700 hover:underline transition cursor-pointer text-left" onclick="openDcmsFollowUpLiveChatFromKeep(${keepRowIdx})" title="Buka Live Chat Widget untuk follow up format keep ini">
                  <span class="size-1.5 rounded-full bg-emerald-500"></span>
                  <span>${displayFU}</span>
                  <svg class="size-3 text-emerald-500 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                </button>
                <a href="https://wa.me/${normFU}" target="_blank" rel="noopener noreferrer" class="text-slate-400 hover:text-emerald-600 transition p-0.5" title="Buka di tab WhatsApp Web: wa.me/${normFU}">
                  <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                </a>
              </div>
            ` : (displayFU ? `
              <span class="inline-flex items-center gap-1 text-[11px] text-slate-500 font-mono hover:text-indigo-600 transition" title="ID WhatsApp: ${escapeHtml(displayFU)} (Klik untuk salin)" onclick="navigator.clipboard && navigator.clipboard.writeText('${escapeHtml(displayFU)}'); if (typeof showSaveToast === 'function') showSaveToast('ID WhatsApp disalin: ${escapeHtml(displayFU)}');" style="cursor: pointer;">
                <span class="size-1.5 rounded-full bg-slate-400"></span>
                <span>${displayFU}</span>
              </span>
            ` : '')}
          </div>
        </div>
      `;
    } else {
      fuHtml = `
        <button type="button" class="inline-flex items-center gap-1.5 rounded-lg bg-slate-50 border border-dashed border-slate-300 hover:border-indigo-400 hover:bg-indigo-50/70 hover:text-indigo-700 px-2 py-0.5 text-[11px] font-semibold text-slate-500 transition cursor-pointer shadow-2xs group" onclick="openManualAssignFUModal(${keepRowIdx})" title="Klik untuk assign manual Tim Follow Up (Nama & No HP)">
          <span class="size-1.5 rounded-full bg-amber-400 group-hover:scale-125 transition"></span>
          <span>• Belum di-claim</span>
          <svg class="size-3 text-slate-400 group-hover:text-indigo-600 ml-0.5 transition" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 5v14M5 12h14"/></svg>
        </button>
      `;
    }

    const isDeletedInGroup = isKeepDeletedInGroup(r);
    const tr = document.createElement('tr');
    tr.setAttribute('data-keep-id', r.id || '');
    let rowClass = `border-b border-slate-100 hover:bg-slate-50/80 transition ${ isDeletedInGroup ? 'bg-rose-50/35 opacity-80' : ((rawSt === 'LOSE' || rawSt === 'TAKE OUT') ? 'bg-rose-50/30' : '') }`;
    if (r._isNewlyArrived) {
      rowClass += ' bg-emerald-50/80 border-l-4 border-l-emerald-500 animate-pulse';
    }
    tr.className = rowClass;

    const barangHtml = isDeletedInGroup
      ? `<div class="line-through text-slate-400">${escapeHtml(r['Barang Keep'] || '-')}</div><div class="mt-1 inline-flex items-center gap-1 rounded-md bg-rose-50 border border-rose-200 px-1.5 py-0.5 text-[10px] font-bold text-rose-700" title="Pesan format keep ini ditarik/dihapus dari grup WhatsApp dan dikecualikan dari KPI">Format keep ini dihapus dari grup</div>`
      : escapeHtml(r['Barang Keep'] || '-');

    const rawTsFu = String(r['Timestamp FU'] || r.timestamp_fu || '').trim();
    const timestampFuHtml = rawTsFu ? `
      <div class="flex flex-col items-center justify-center gap-0.5">
        <span class="inline-flex items-center gap-1 font-mono text-xs font-bold text-teal-700 bg-teal-50 border border-teal-200/80 px-2 py-0.5 rounded-lg shadow-2xs">
          <svg class="size-3 text-teal-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
          ${formatKeepDisplayTime(rawTsFu)}
        </span>
        <span class="text-[10px] font-semibold text-slate-400">${formatKeepDisplayDate(rawTsFu)}</span>
      </div>
    ` : '<span class="text-xs text-slate-400 font-medium">-</span>';

    tr.innerHTML = `
      <td class="px-5 py-3.5 align-middle text-left">${custHtml}</td>
      <td class="px-3 py-3.5 align-middle text-center font-bold text-slate-700 whitespace-nowrap">${formatKeepDisplayDate(r['Timestamp'])}</td>
      <td class="px-3 py-3.5 align-middle text-center whitespace-nowrap">
        <div class="flex flex-col items-center justify-center gap-1">
          <span class="inline-flex items-center gap-1 font-mono text-xs font-bold text-indigo-700 bg-indigo-50 border border-indigo-200/80 px-2 py-0.5 rounded-lg shadow-2xs">
            <svg class="size-3 text-indigo-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            ${formatKeepDisplayTime(r['Timestamp'])}
          </span>
          ${olaMeta.badgeHtml}
        </div>
      </td>
      <td class="px-4 py-3.5 align-middle text-left font-bold text-slate-900">${barangHtml}</td>
      <td class="px-3 py-3.5 align-middle text-center text-slate-600 whitespace-nowrap">${formatPickupDate(r['Tanggal Ambil'])}</td>
      <td class="px-4 py-3.5 align-middle text-left text-slate-600 leading-snug">${r['Catatan'] || '-'}</td>
      <td class="px-3 py-3.5 align-middle text-center"><span class="inline-flex items-center rounded-lg bg-slate-100 border border-slate-200 px-2 py-0.5 text-[11px] font-bold text-slate-700 font-mono tracking-tight">${r['Kode Sosmed'] || '-'}</span></td>
      <td class="px-3 py-3.5 align-middle text-center">${cabangBadgeHtml}</td>
      <td class="px-3 py-3.5 align-middle text-center">${arHtml}</td>
      <td class="px-4 py-3.5 align-middle text-left">${fuHtml}</td>
      <td class="px-3 py-3.5 align-middle text-center whitespace-nowrap">${timestampFuHtml}</td>
      <td class="px-3 py-3.5 align-middle text-center">${statusPillHtml}</td>
      <td class="px-4 py-3 align-middle text-left min-w-[200px]">
        <textarea 
          rows="2"
          class="w-full rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/10 shadow-xs transition leading-relaxed resize-y"
          placeholder="Tulis feedback FU..."
          title="Ketik feedback lalu klik di luar untuk menyimpan"
          onchange="saveKeepFeedbackInline(this, '${rawWA}', ${keepRowIdx})"
          oninput="this.style.height = 'auto'; this.style.height = (this.scrollHeight + 2) + 'px';"
          style="min-height: ${Math.max(42, Math.min(140, Math.ceil(((r['Feedback Tim FU'] || '').trim().length || 1) / 28) * 20))}px;"
        >${escapeHtml(r['Feedback Tim FU'] || '')}</textarea>
      </td>
      <td class="px-3 py-3.5 align-middle text-center">
        <button type="button" class="grid size-7 mx-auto place-items-center rounded-lg border border-slate-200 bg-white text-slate-400 hover:border-brand-500 hover:bg-brand-50 hover:text-brand-600 transition shadow-xs cursor-pointer" onclick="openARDetailModalFromKeep(${keepRowIdx})" title="Buka Detail Faktur">
          <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>
        </button>
      </td>
    `;
    tbody.appendChild(tr);
  });
}

// =========================================================================
// TAB 13: DASHBOARD MARKETPLACE (CABANG ONLINE TERPISAH)
// =========================================================================
function applyMarketplaceFilters() {
  if (!Array.isArray(rawKeepRows)) return;

  const channelVal = document.getElementById('mpFilterChannel')?.value || 'ALL';
  const periodVal = document.getElementById('mpFilterPeriode')?.value || 'ALL';
  const sosmedVal = document.getElementById('mpFilterSosmed')?.value || 'ALL';
  const statusVal = document.getElementById('mpFilterStatus')?.value || 'ALL';
  const tanggalVal = document.getElementById('mpFilterTanggal')?.value || '';
  const keyword = (document.getElementById('mpSearchInput')?.value || '').trim().toLowerCase();

  const mpBaseRows = rawKeepRows.filter(r => {
    if (!isMarketplaceKeep(r)) return false;

    if (periodVal !== 'ALL') {
      const p = String(r['PERIODE'] || '').trim().toLowerCase();
      if (p !== periodVal.toLowerCase()) return false;
    }

    if (sosmedVal !== 'ALL') {
      const s = String(r['Kode Sosmed'] || '').trim();
      if (s !== sosmedVal) return false;
    }

    if (tanggalVal) {
      const keepDateIso = parseDateToISO(r['Timestamp']);
      if (keepDateIso !== tanggalVal) return false;
    }

    if (keyword) {
      const meta = detectMarketplaceMeta(r);
      const fuName = String(r['Nama Tim Follow Up'] || r['nama_tim_follow_up'] || '');
      const fuPhone = String(r['Nomor FU'] || r['nomor_fu'] || r['Nomor Follow Up'] || '');
      const rowIdTag = r.id ? `#${r.id} ${r.id}` : '';
      const combined = `${rowIdTag} ${r['Nama'] || ''} ${r['Nomor WA'] || ''} ${r['Barang Keep'] || ''} ${r['REPORT AR'] || ''} ${r['Catatan'] || ''} ${r['Feedback Tim FU'] || ''} ${r['Kode Sosmed'] || ''} ${meta.label} ${meta.orderNo} ${fuName} ${fuPhone}`.toLowerCase();
      if (!combined.includes(keyword)) return false;
    }

    return true;
  });

  // Hitung KPI dari seluruh data marketplace (sebelum filter channel/status agar angka per channel tetap terlihat)
  const kpiAllMp = mpBaseRows.filter(r => !isKeepDeletedInGroup(r));
  let shopeeCount = 0;
  let tokopediaCount = 0;
  let tiktokCount = 0;
  let progressCount = 0;
  let winCount = 0;
  let unassignCount = 0;

  const channelFiltered = mpBaseRows.filter(r => {
    const meta = detectMarketplaceMeta(r);
    if (!isKeepDeletedInGroup(r)) {
      if (meta.channel === 'SHOPEE') shopeeCount++;
      else if (meta.channel === 'TOKOPEDIA') tokopediaCount++;
      else if (meta.channel === 'TIKTOK') tiktokCount++;
    }
    return channelVal === 'ALL' || meta.channel === channelVal;
  });

  const activeChannelRows = channelFiltered.filter(r => !isKeepDeletedInGroup(r));
  activeChannelRows.forEach(r => {
    if (isKeepUnassigned(r)) unassignCount++;
    const st = resolveEffectiveKeepStatus(r);
    if (st === 'WIN') winCount++;
    else if (st.includes('PROGRESS')) progressCount++;
  });

  const totalMp = kpiAllMp.length;
  const activeDenom = activeChannelRows.length;
  const closingRateMp = formatKeepClosingRate(winCount, activeDenom);

  const setTxt = (id, val) => { const el = document.getElementById(id); if (el) el.innerText = val; };
  setTxt('mpTotalCount', totalMp.toLocaleString('id-ID'));
  setTxt('mpTotalRatio', `${formatKeepClosingRate(totalMp, totalMp)}%`);
  setTxt('mpShopeeCount', shopeeCount.toLocaleString('id-ID'));
  setTxt('mpShopeeRatio', `${formatKeepClosingRate(shopeeCount, totalMp)}%`);
  setTxt('mpTokopediaCount', tokopediaCount.toLocaleString('id-ID'));
  setTxt('mpTokopediaRatio', `${formatKeepClosingRate(tokopediaCount, totalMp)}%`);
  setTxt('mpTiktokCount', tiktokCount.toLocaleString('id-ID'));
  setTxt('mpTiktokRatio', `${formatKeepClosingRate(tiktokCount, totalMp)}%`);
  setTxt('mpProgressCount', progressCount.toLocaleString('id-ID'));
  setTxt('mpProgressRatio', `${formatKeepClosingRate(progressCount, activeDenom)}%`);
  setTxt('mpWinCount', winCount.toLocaleString('id-ID'));
  setTxt('mpWinRatio', `${formatKeepClosingRate(winCount, activeDenom)}%`);
  setTxt('mpClosingRate', `${closingRateMp}%`);
  setTxt('mpClosingRateFraction', `${winCount.toLocaleString('id-ID')}/${activeDenom.toLocaleString('id-ID')}`);
  setTxt('mpUnassignSub', `Unassign: ${unassignCount.toLocaleString('id-ID')} (${formatKeepClosingRate(unassignCount, activeDenom)}%)`);

  const mpOmzetStats = computeKeepCrossSellingOmzetStats(activeChannelRows);
  if (window.IS_GUEST) {
    setTxt('mpTotalOmzet', 'Rp ••••••');
    setTxt('mpTotalOmzetBadge', 'Terbatas');
    setTxt('mpTotalOmzetSub', 'Disembunyikan untuk Guest');
  } else {
    setTxt('mpTotalOmzet', formatRupiah(mpOmzetStats.totalOmzet));
    setTxt('mpTotalOmzetBadge', `${mpOmzetStats.matchedArCount.toLocaleString('id-ID')} AR`);
    setTxt('mpTotalOmzetSub', mpOmzetStats.winWithArCount > mpOmzetStats.matchedArCount
      ? `${mpOmzetStats.matchedArCount}/${mpOmzetStats.winWithArCount} AR WIN di Crosselling`
      : 'Sumber: File Cross-Selling');
  }

  if (statusVal === 'ALL') {
    filteredMarketplaceRows = channelFiltered;
  } else if (statusVal === 'DIHAPUS GRUP') {
    filteredMarketplaceRows = channelFiltered.filter(r => isKeepDeletedInGroup(r));
  } else if (statusVal === 'UNASSIGN') {
    filteredMarketplaceRows = activeChannelRows.filter(r => isKeepUnassigned(r));
  } else {
    filteredMarketplaceRows = activeChannelRows.filter(r => {
      const st = resolveEffectiveKeepStatus(r);
      if (statusVal === 'ON PROGRESS') return st.includes('PROGRESS');
      if (statusVal === 'LOSE') return st === 'LOSE' || st === 'TAKE OUT' || st.includes('CANCEL') || st.includes('BATAL');
      return st === statusVal.toUpperCase();
    });
  }

  marketplaceCurrentPage = 1;
  renderMarketplacePage();
}
window.applyMarketplaceFilters = applyMarketplaceFilters;

function filterMarketplaceByQuick(channelVal, statusVal) {
  const chEl = document.getElementById('mpFilterChannel');
  const stEl = document.getElementById('mpFilterStatus');
  if (chEl && channelVal !== undefined) chEl.value = channelVal;
  if (stEl && statusVal !== undefined) stEl.value = statusVal;
  applyMarketplaceFilters();
}
window.filterMarketplaceByQuick = filterMarketplaceByQuick;

function changeMarketplacePage(delta) {
  const maxPage = Math.max(1, Math.ceil(filteredMarketplaceRows.length / KEEP_PAGE_SIZE));
  const next = marketplaceCurrentPage + delta;
  if (next >= 1 && next <= maxPage) {
    marketplaceCurrentPage = next;
    renderMarketplacePage();
  }
}
window.changeMarketplacePage = changeMarketplacePage;

function resetMarketplaceFilters() {
  const s = document.getElementById('mpSearchInput');
  const ch = document.getElementById('mpFilterChannel');
  const tgl = document.getElementById('mpFilterTanggal');
  const sos = document.getElementById('mpFilterSosmed');
  const st = document.getElementById('mpFilterStatus');
  if (s) s.value = '';
  if (ch) ch.value = 'ALL';
  if (tgl) tgl.value = '';
  if (sos) sos.value = 'ALL';
  if (st) st.value = 'ALL';
  if (typeof loadKeepData === 'function') {
    loadKeepData();
  } else {
    applyMarketplaceFilters();
  }
}
window.resetMarketplaceFilters = resetMarketplaceFilters;

function renderMarketplacePage() {
  const tbody = document.getElementById('mpTableBody');
  if (!tbody) return;
  tbody.innerHTML = '';

  const total = filteredMarketplaceRows.length;
  const maxPage = Math.max(1, Math.ceil(total / KEEP_PAGE_SIZE));
  const startIdx = (marketplaceCurrentPage - 1) * KEEP_PAGE_SIZE;
  const endIdx = Math.min(startIdx + KEEP_PAGE_SIZE, total);
  const pageRows = filteredMarketplaceRows.slice(startIdx, endIdx);

  const infoEl = document.getElementById('mpPaginationInfo');
  if (infoEl) {
    infoEl.innerText = total > 0
      ? `Menampilkan ${startIdx + 1} - ${endIdx} dari total ${total.toLocaleString('id-ID')} Data Marketplace`
      : 'Tidak ada data keep marketplace yang sesuai filter';
  }
  const pageTextEl = document.getElementById('mpCurrentPageText');
  if (pageTextEl) pageTextEl.innerText = `Halaman ${marketplaceCurrentPage} / ${maxPage}`;
  const btnPrev = document.getElementById('btnMpPrev');
  if (btnPrev) btnPrev.disabled = marketplaceCurrentPage <= 1;
  const btnNext = document.getElementById('btnMpNext');
  if (btnNext) btnNext.disabled = marketplaceCurrentPage >= maxPage;

  if (pageRows.length === 0) {
    tbody.innerHTML = `<tr><td colspan="12" class="px-6 py-12 text-center text-xs font-medium text-slate-400">Belum ada data keep cabang ONLINE / Marketplace untuk filter ini.</td></tr>`;
    return;
  }

  pageRows.forEach((r, i) => {
    const mpIdx = startIdx + i;
    const refArg = `'mp:${mpIdx}'`;
    const rawWA = String(r['Nomor WA'] || '').replace(/\D/g, '');
    const normWA = normalizePhone(rawWA);
    const displayWA = formatPhoneDisplay(rawWA);
    const custName = r['Nama'] || '-';
    const initials = getCustomerInitials(custName);
    const olaMeta = getKeepOLAMeta(r);
    const mpMeta = detectMarketplaceMeta(r);
    const rawSt = resolveEffectiveKeepStatus(r);
    const isDeletedInGroup = isKeepDeletedInGroup(r);

    const canDeleteKeep = canDeleteKeepFormat();
    const deleteBtnHtml = canDeleteKeep ? `
      <button type="button" class="size-7 rounded-lg bg-rose-50 text-rose-500 hover:bg-rose-600 hover:text-white border border-rose-200/90 flex items-center justify-center shrink-0 transition cursor-pointer shadow-2xs group" onclick="confirmDeleteKeepRow(${refArg})" title="Hapus format keep marketplace ini">
        <svg class="size-3.5 text-rose-500 group-hover:text-white transition" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
      </button>
    ` : '';

    const mpIdBadge = r.id ? `
      <span class="inline-flex items-center rounded bg-slate-100 border border-slate-200/80 px-1.5 py-0.5 font-mono text-[10px] font-bold text-slate-600 hover:bg-slate-200 transition cursor-pointer shrink-0" title="Primary Key SQL (Klik untuk salin ID #${r.id})" onclick="event.stopPropagation(); navigator.clipboard && navigator.clipboard.writeText('${r.id}'); if (typeof showSaveToast === 'function') showSaveToast('ID Keep #${r.id} disalin');">#${r.id}</span>
    ` : '';

    const custHtml = `
      <div class="flex items-center gap-2">
        ${deleteBtnHtml}
        <div class="size-9 rounded-xl bg-orange-500/10 text-orange-700 border border-orange-500/20 font-black text-xs flex items-center justify-center shrink-0 tracking-wider shadow-xs">
          ${initials}
        </div>
        <div class="min-w-0">
          <div class="flex items-center gap-1.5">
            <div class="font-bold text-slate-900 text-xs truncate max-w-[140px]" title="${escapeHtml(custName)}">${escapeHtml(custName)}</div>
            ${mpIdBadge}
          </div>
          <div class="flex items-center gap-1.5">
            ${(normWA && normWA.length >= 8 && !window.IS_GUEST) ? `
              <a href="https://wa.me/${normWA}" target="_blank" class="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-600 hover:text-emerald-700 transition">
                <span class="size-1.5 rounded-full bg-emerald-500"></span>
                <span>${displayWA}</span>
              </a>
            ` : `<span class="text-[11px] text-slate-500 font-mono">${displayWA || '-'}</span>`}
            ${!window.IS_GUEST ? `
              <button type="button" class="text-slate-400 hover:text-brand-600 transition cursor-pointer p-0.5 rounded shrink-0" onclick="event.stopPropagation(); openKeepEditPhoneModal(${refArg})" title="Edit nomor HP konsumen">
                <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L6.832 19.82a4.5 4.5 0 0 1-1.897 1.13l-2.685.8.8-2.685a4.5 4.5 0 0 1 1.13-1.897L16.863 4.487Zm0 0L19.5 7.125"/></svg>
              </button>
            ` : ''}
          </div>
        </div>
      </div>
    `;

    const channelCellHtml = `
      <div class="flex flex-col items-center gap-1">
        <span class="inline-flex items-center gap-1 rounded-lg border px-2 py-0.5 text-[11px] font-bold ${mpMeta.badgeClass}">
          ${escapeHtml(mpMeta.label)}
        </span>
        ${mpMeta.orderNo ? `<span class="font-mono text-[10px] font-semibold text-slate-500 select-all" title="No. Pesanan Marketplace">${escapeHtml(mpMeta.orderNo)}</span>` : ''}
      </div>
    `;

    const arDoc = String(r['REPORT AR'] || '').trim();
    const mpArOmzetHtml = formatReportArOmzetBadgeHtml(r, !!arDoc);
    const arHtml = arDoc ? `
      <div class="flex flex-col items-center gap-1">
        <div class="inline-flex items-center gap-1.5 bg-brand-50 border border-brand-200 rounded-lg px-2.5 py-1">
          <span class="font-mono text-xs font-bold text-brand-700 cursor-pointer hover:underline" onclick="openARDetailModalFromKeep(${refArg})">${escapeHtml(arDoc)}</span>
          ${!window.IS_GUEST ? `<button type="button" class="text-slate-400 hover:text-brand-600 cursor-pointer" onclick="event.stopPropagation(); openKeepInputARModal(${refArg})"><svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L6.832 19.82a4.5 4.5 0 0 1-1.897 1.13l-2.685.8.8-2.685a4.5 4.5 0 0 1 1.13-1.897L16.863 4.487Zm0 0L19.5 7.125"/></svg></button>` : ''}
        </div>
        ${mpArOmzetHtml}
      </div>
    ` : `
      ${!window.IS_GUEST ? `<button type="button" class="inline-flex items-center gap-1 rounded-lg border border-dashed border-slate-300 px-2.5 py-1 text-xs font-semibold text-slate-500 hover:border-brand-500 hover:text-brand-600 transition cursor-pointer" onclick="openKeepInputARModal(${refArg})">+ Input AR</button>` : '<span class="text-xs text-slate-400">-</span>'}
    `;

    const fuName = String(r['Nama Tim Follow Up'] || r['nama_tim_follow_up'] || r['fu_name'] || '').trim();
    const rawFU = String(r['Nomor Follow Up'] || r['nomor_follow_up'] || r['Nomor FU'] || r['nomor_fu'] || '').trim();
    const cleanFUDigits = rawFU.replace(/\D/g, '');
    const normFU = normalizePhone(cleanFUDigits);
    const isValidMobile = normFU.startsWith('628') && normFU.length >= 10 && normFU.length <= 15;
    const displayFU = isValidMobile ? formatPhoneDisplay(normFU) : (rawFU || '-');

    const fuHtml = (fuName || cleanFUDigits) ? `
      <div class="flex items-center gap-2">
        <div class="min-w-0">
          <div class="flex items-center gap-1.5">
            <span class="font-bold text-slate-800 text-xs truncate max-w-[140px]">${escapeHtml(fuName || 'Tim Follow Up')}</span>
            ${!window.IS_GUEST ? `<button type="button" class="text-slate-300 hover:text-indigo-600 cursor-pointer" onclick="openManualAssignFUModal(${refArg})" title="Ubah Tim FU"><svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg></button>` : ''}
          </div>
          <span class="text-[11px] font-mono text-slate-500">${escapeHtml(displayFU)}</span>
        </div>
      </div>
    ` : `
      <button type="button" class="inline-flex items-center gap-1.5 rounded-lg bg-slate-50 border border-dashed border-slate-300 hover:border-indigo-400 hover:text-indigo-700 px-2 py-0.5 text-[11px] font-semibold text-slate-500 transition cursor-pointer" onclick="openManualAssignFUModal(${refArg})">
        <span class="size-1.5 rounded-full bg-amber-400"></span>
        <span>• Belum di-claim</span>
      </button>
    `;

    const statusPillHtml = `
      <div class="inline-block ${window.IS_GUEST ? 'cursor-default' : 'cursor-pointer transition hover:scale-105'}" ${window.IS_GUEST ? '' : `onclick="openStatusChangeQuickModal('${rawWA}', ${refArg}, '${rawSt}')"`}>
        ${getModernStatusPill(rawSt)}
      </div>
    `;

    const barangHtml = isDeletedInGroup
      ? `<div class="line-through text-slate-400">${escapeHtml(r['Barang Keep'] || '-')}</div><div class="mt-1 inline-flex items-center rounded-md bg-rose-50 border border-rose-200 px-1.5 py-0.5 text-[10px] font-bold text-rose-700">Format keep ini dihapus dari grup</div>`
      : escapeHtml(r['Barang Keep'] || '-');

    const tr = document.createElement('tr');
    tr.className = `border-b border-slate-100 hover:bg-slate-50/80 transition ${isDeletedInGroup ? 'bg-rose-50/35 opacity-80' : ''}`;
    tr.innerHTML = `
      <td class="px-5 py-3.5 align-middle text-left">${custHtml}</td>
      <td class="px-3 py-3.5 align-middle text-center">${channelCellHtml}</td>
      <td class="px-3 py-3.5 align-middle text-center font-bold text-slate-700 whitespace-nowrap">${formatKeepDisplayDate(r['Timestamp'])}</td>
      <td class="px-3 py-3.5 align-middle text-center whitespace-nowrap">
        <div class="flex flex-col items-center gap-1">
          <span class="inline-flex items-center gap-1 font-mono text-xs font-bold text-indigo-700 bg-indigo-50 border border-indigo-200/80 px-2 py-0.5 rounded-lg">${formatKeepDisplayTime(r['Timestamp'])}</span>
          ${olaMeta.badgeHtml}
        </div>
      </td>
      <td class="px-4 py-3.5 align-middle text-left font-bold text-slate-900">${barangHtml}</td>
      <td class="px-4 py-3.5 align-middle text-left text-slate-600 leading-snug">${escapeHtml(r['Catatan'] || '-')}</td>
      <td class="px-3 py-3.5 align-middle text-center"><span class="inline-flex items-center rounded-lg bg-slate-100 border border-slate-200 px-2 py-0.5 text-[11px] font-bold text-slate-700 font-mono">${escapeHtml(r['Kode Sosmed'] || '-')}</span></td>
      <td class="px-3 py-3.5 align-middle text-center">${arHtml}</td>
      <td class="px-4 py-3.5 align-middle text-left">${fuHtml}</td>
      <td class="px-3 py-3.5 align-middle text-center">${statusPillHtml}</td>
      <td class="px-4 py-3 align-middle text-left min-w-[180px]">
        <textarea rows="2" class="w-full rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-brand-500 focus:outline-none transition resize-y" placeholder="Tulis feedback..." onchange="saveKeepFeedbackInline(this, '${rawWA}', ${refArg})">${escapeHtml(r['Feedback Tim FU'] || '')}</textarea>
      </td>
      <td class="px-3 py-3.5 align-middle text-center">
        <button type="button" class="grid size-7 mx-auto place-items-center rounded-lg border border-slate-200 bg-white text-slate-400 hover:border-brand-500 hover:text-brand-600 transition shadow-xs cursor-pointer" onclick="openARDetailModalFromKeep(${refArg})" title="Buka Detail Faktur">
          <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>
        </button>
      </td>
    `;
    tbody.appendChild(tr);
  });
}
window.renderMarketplacePage = renderMarketplacePage;

async function exportMarketplaceDataXlsx() {
  const rowsToExport = filteredMarketplaceRows.length > 0
    ? filteredMarketplaceRows
    : rawKeepRows.filter(r => isMarketplaceKeep(r));

  if (!rowsToExport.length) {
    dcmsAlert('Tidak ada data Format Keep Marketplace yang dapat diexport saat ini.', { title: 'Data Kosong', type: 'warning' });
    return;
  }

  await ensureSheetJsLoaded();
  const headers = ['No', 'Tanggal', 'Timestamp', 'Channel', 'No. Pesanan', 'Customer', 'Nomor WA', 'Barang Keep', 'Catatan', 'Kode Sosmed', 'Report AR', 'Omset AR (Cross-Selling)', 'Tim Follow Up', 'Status', 'Feedback'];
  const data = [headers];

  rowsToExport.forEach((r, idx) => {
    const meta = detectMarketplaceMeta(r);
    const mpOmzet = resolveCrossSellingOmzetForKeepRow(r);
    data.push([
      idx + 1,
      formatKeepDisplayDate(r['Timestamp']),
      r['Timestamp'] || '-',
      meta.label,
      meta.orderNo || '-',
      r['Nama'] || '-',
      r['Nomor WA'] || '-',
      r['Barang Keep'] || '-',
      r['Catatan'] || '-',
      r['Kode Sosmed'] || '-',
      r['REPORT AR'] || '-',
      (!window.IS_GUEST && typeof mpOmzet === 'number') ? mpOmzet : '-',
      r['Nama Tim Follow Up'] || r['Nomor FU'] || '-',
      resolveEffectiveKeepStatus(r),
      r['Feedback Tim FU'] || '-'
    ]);
  });

  const ws = XLSX.utils.aoa_to_sheet(data);
  const wb = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(wb, ws, 'Marketplace Keep');
  XLSX.writeFile(wb, `Format_Keep_Marketplace_${new Date().toISOString().slice(0, 10)}.xlsx`);
}
window.exportMarketplaceDataXlsx = exportMarketplaceDataXlsx;

// =========================================================================
// REALTIME KEEP NOTIFICATION & POLLING ENGINE (POP-UP TOAST + AUDIO CHIME)
// =========================================================================
let latestKnownKeepId = 0;
let keepRealtimePollingInterval = null;
let isKeepPollingRunning = false;
let lastKeepPollServerTime = '';

function playKeepNotificationChime() {
  try {
    const AudioCtx = window.AudioContext || window.webkitAudioContext;
    if (!AudioCtx) return;
    const ctx = new AudioCtx();
    if (ctx.state === 'suspended') {
      ctx.resume();
    }
    const now = ctx.currentTime;

    // Two-tone bell chime: E5 (659Hz) -> A5 (880Hz)
    const osc1 = ctx.createOscillator();
    const gain1 = ctx.createGain();
    osc1.type = 'sine';
    osc1.frequency.setValueAtTime(659.25, now);
    gain1.gain.setValueAtTime(0.18, now);
    gain1.gain.exponentialRampToValueAtTime(0.001, now + 0.35);
    osc1.connect(gain1);
    gain1.connect(ctx.destination);
    osc1.start(now);
    osc1.stop(now + 0.35);

    const osc2 = ctx.createOscillator();
    const gain2 = ctx.createGain();
    osc2.type = 'sine';
    osc2.frequency.setValueAtTime(880, now + 0.12);
    gain2.gain.setValueAtTime(0.22, now + 0.12);
    gain2.gain.exponentialRampToValueAtTime(0.001, now + 0.65);
    osc2.connect(gain2);
    gain2.connect(ctx.destination);
    osc2.start(now + 0.12);
    osc2.stop(now + 0.65);
  } catch (e) {
    console.warn('Keep audio notification note:', e);
  }
}
window.playKeepNotificationChime = playKeepNotificationChime;

let currentActiveKeepToastTimer = null;

function showKeepNewNotification(item, batchCount = 1) {
  const container = document.getElementById('liveKeepToastContainer');
  if (!container) return;

  const id = item.id || `toast_${Date.now()}_${Math.random().toString(36).substring(2, 7)}`;
  const custName = item['Nama'] || item.nama || 'Customer';
  const rawWA = String(item['Nomor WA'] || item.nomor_wa || '').replace(/\D/g, '');
  const displayWA = (typeof formatPhoneDisplay === 'function') ? formatPhoneDisplay(rawWA) : rawWA;
  const barangKeep = item['Barang Keep'] || item.barang_keep || '-';
  const catatan = (item['Catatan'] || item.catatan || '').trim();
  const kodeSosmed = item['Kode Sosmed'] || item.kode_sosmed || '-';
  const tglAmbil = item['Tanggal Ambil'] || item.tanggal_ambil || '-';
  const ts = item['Timestamp'] || item.keep_timestamp || new Date().toISOString();
  const displayTime = (typeof formatKeepDisplayTime === 'function') ? formatKeepDisplayTime(ts) : 'Baru Saja';
  const isKredit = String(item['USER KREDIT'] || item.user_kredit || '').toUpperCase() === 'KREDIT';

  // Hapus timer auto-dismiss notifikasi sebelumnya
  if (currentActiveKeepToastTimer) {
    clearTimeout(currentActiveKeepToastTimer);
    currentActiveKeepToastTimer = null;
  }

  // SINGLE NOTIFICATION ENFORCEMENT & SMOOTH OVERWRITE ANIMATION:
  // Jika sudah ada notifikasi sebelumnya di layar, animasikan keluar secara mulus (slide-up & fade-out) lalu timpa
  const existingToasts = Array.from(container.children);
  existingToasts.forEach(oldToast => {
    oldToast.style.transition = 'all 0.25s cubic-bezier(0.4, 0, 0.2, 1)';
    oldToast.style.transform = 'translateY(-10px) scale(0.96)';
    oldToast.style.opacity = '0';
    setTimeout(() => {
      if (oldToast && oldToast.parentNode) {
        oldToast.parentNode.removeChild(oldToast);
      }
    }, 250);
  });

  const toast = document.createElement('div');
  toast.id = `keepToast_${id}`;
  toast.className = 'pointer-events-auto w-full max-w-sm sm:max-w-md bg-white/95 backdrop-blur-md rounded-2xl shadow-2xl border-2 border-emerald-400/80 p-4 transition-all duration-300 transform translate-x-8 scale-98 opacity-0';
  toast.style.boxShadow = '0 20px 35px -10px rgba(16, 185, 129, 0.25), 0 10px 15px -5px rgba(0, 0, 0, 0.05)';

  const batchBadge = (batchCount > 1) 
    ? `<span class="text-[9px] font-black bg-emerald-600 text-white px-1.5 py-0.5 rounded-full shadow-2xs animate-pulse">+${batchCount - 1} lainnya</span>`
    : '';

  toast.innerHTML = `
    <div class="flex items-center justify-between pb-2 mb-2 border-b border-slate-100">
      <div class="flex items-center gap-1.5 flex-wrap">
        <span class="relative flex h-2.5 w-2.5">
          <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
          <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500"></span>
        </span>
        <span class="text-[10px] font-black tracking-wider uppercase text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
          ⚡ Format Keep Baru
        </span>
        ${batchBadge}
        <span class="text-[11px] font-mono font-bold text-slate-500">
          ${displayTime}
        </span>
      </div>
      <button type="button" onclick="closeKeepToast('${id}')" class="text-slate-400 hover:text-slate-700 p-1 rounded-lg transition hover:bg-slate-100 cursor-pointer" title="Tutup Notifikasi">
        <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
      </button>
    </div>
    <div class="cursor-pointer group" onclick="focusKeepRow('${id}')" title="Klik untuk membuka dan melihat data di tabel">
      <div class="flex items-start justify-between gap-2">
        <div class="min-w-0 flex-1">
          <div class="flex items-center gap-1.5 flex-wrap">
            <span class="font-extrabold text-slate-900 text-xs truncate max-w-[190px]">${escapeHtml(custName)}</span>
            ${isKredit ? '<span class="text-[9px] font-black bg-purple-100 text-purple-700 border border-purple-200 px-1.5 py-0.2 rounded-full">KREDIT</span>' : ''}
          </div>
          <div class="text-[11px] font-semibold text-emerald-600 font-mono mt-0.5 flex items-center gap-1">
            <svg class="size-3 text-emerald-500 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
            <span>${escapeHtml(displayWA)}</span>
          </div>
        </div>
        <span class="shrink-0 text-[10px] font-bold font-mono text-slate-700 bg-slate-100 border border-slate-200 px-2 py-0.5 rounded-lg shadow-2xs">
          ${escapeHtml(kodeSosmed)}
        </span>
      </div>
      <div class="mt-2 bg-slate-50/90 rounded-xl p-2.5 border border-slate-100">
        <div class="text-[9px] uppercase font-bold text-slate-400 tracking-wider">Barang Keep</div>
        <div class="font-bold text-xs text-slate-800 line-clamp-2 mt-0.5">${escapeHtml(barangKeep)}</div>
        ${catatan ? `<div class="text-[11px] text-slate-500 mt-1 line-clamp-2 italic">"${escapeHtml(catatan)}"</div>` : ''}
      </div>
      <div class="mt-2.5 flex items-center justify-between text-xs pt-1 border-t border-slate-100/60">
        <span class="text-[10px] text-slate-400">Ambil: <strong class="text-slate-700">${escapeHtml(tglAmbil)}</strong></span>
        <span class="inline-flex items-center gap-1 font-bold text-[11px] text-emerald-600 group-hover:text-emerald-700 transition">
          Lihat di Tabel <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>
        </span>
      </div>
    </div>
  `;

  container.appendChild(toast);

  // Animasi smooth masuk (spring / cubic-bezier)
  requestAnimationFrame(() => {
    setTimeout(() => {
      toast.style.transition = 'all 0.35s cubic-bezier(0.16, 1, 0.3, 1)';
      toast.classList.remove('translate-x-8', 'scale-98', 'opacity-0');
      toast.classList.add('translate-x-0', 'scale-100', 'opacity-100');
    }, 20);
  });

  // Otomatis dismiss setelah 8.5 detik
  currentActiveKeepToastTimer = setTimeout(() => {
    closeKeepToast(id);
  }, 8500);
}
window.showKeepNewNotification = showKeepNewNotification;

function closeKeepToast(id) {
  const toast = document.getElementById(`keepToast_${id}`);
  if (!toast) return;
  toast.style.transition = 'all 0.25s cubic-bezier(0.4, 0, 0.2, 1)';
  toast.classList.remove('translate-x-0', 'scale-100', 'opacity-100');
  toast.classList.add('translate-x-8', 'scale-96', 'opacity-0');
  setTimeout(() => {
    if (toast && toast.parentNode) {
      toast.parentNode.removeChild(toast);
    }
  }, 260);
}
window.closeKeepToast = closeKeepToast;

function focusKeepRow(id) {
  if (typeof switchTab === 'function') {
    switchTab(4);
  }
  const searchInput = document.getElementById('keepSearchInput');
  if (searchInput) searchInput.value = '';
  keepCurrentPage = 1;
  applyKeepFilters();
  renderKeepPage();

  setTimeout(() => {
    const tbody = document.getElementById('keepTableBody');
    if (tbody) {
      const target = tbody.querySelector(`tr[data-keep-id="${id}"]`) || tbody.firstElementChild;
      if (target) {
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        target.classList.add('ring-4', 'ring-emerald-400', 'bg-emerald-100/60');
        setTimeout(() => {
          target.classList.remove('ring-4', 'ring-emerald-400', 'bg-emerald-100/60');
        }, 4500);
      }
    }
  }, 200);
}
window.focusKeepRow = focusKeepRow;

async function pollLatestKeepData() {
  if (isKeepPollingRunning) return;
  if (typeof document !== 'undefined' && document.hidden) return;
  isKeepPollingRunning = true;

  try {
    // Inisialisasi ID tertinggi jika belum tersedia
    if (!latestKnownKeepId || latestKnownKeepId <= 0) {
      const initRes = await fetch(`/api/sosmed-keeps/latest?after_id=0&t=${Date.now()}`);
      if (initRes.ok) {
        const initJson = await initRes.json();
        if (initJson && initJson.latest_id) {
          latestKnownKeepId = parseInt(initJson.latest_id, 10) || 0;
        }
        if (initJson && initJson.server_time) {
          lastKeepPollServerTime = initJson.server_time;
        }
      }
      isKeepPollingRunning = false;
      return;
    }

    const res = await fetch(`/api/sosmed-keeps/latest?after_id=${latestKnownKeepId}&updated_since=${encodeURIComponent(lastKeepPollServerTime || '')}&t=${Date.now()}`);
    if (!res.ok) {
      isKeepPollingRunning = false;
      return;
    }

    const json = await res.json();
    if (json && json.server_time) {
      lastKeepPollServerTime = json.server_time;
    }

    // 1. Tangani update pada data format keep yang sudah ada (misal: auto-claim reaksi staf sales)
    let hasUpdates = false;
    if (json && json.success && Array.isArray(json.updated) && json.updated.length > 0) {
      json.updated.forEach(upItem => {
        if (!upItem || !upItem.id) return;
        const numId = parseInt(upItem.id, 10);
        const match = (rawKeepRows || []).find(r => parseInt(r.id, 10) === numId);
        if (match) {
          if (upItem.nomor_wa !== undefined) match['Nomor WA'] = upItem.nomor_wa ?? '';
          if (upItem.nomor_follow_up !== undefined) match['Nomor Follow Up'] = upItem.nomor_follow_up ?? '';
          if (upItem.nama_tim_follow_up !== undefined) match['Nama Tim Follow Up'] = upItem.nama_tim_follow_up ?? '';
          if (upItem.nomor_fu !== undefined) match['Nomor FU'] = upItem.nomor_fu ?? '';
          if (upItem.timestamp_fu !== undefined) {
            match['Timestamp FU'] = upItem.timestamp_fu ?? '';
            match.timestamp_fu = upItem.timestamp_fu ?? '';
          }
          if (upItem.status !== undefined) match['Status'] = upItem.status ?? 'PENDING';
          if (upItem.feedback_tim_fu !== undefined) match['Feedback Tim FU'] = upItem.feedback_tim_fu ?? '';
          if (upItem.report_ar !== undefined) match['REPORT AR'] = upItem.report_ar ?? '';
          if (upItem.omzet_ar !== undefined) {
            match['Omset AR'] = (!window.IS_GUEST && upItem.omzet_ar !== null) ? Number(upItem.omzet_ar) : null;
          }
          hasUpdates = true;
        }
      });
    }

    // 2. Tangani penambahan format keep baru
    if (json && json.success && Array.isArray(json.data) && json.data.length > 0) {
      if (json.latest_id && json.latest_id > latestKnownKeepId) {
        latestKnownKeepId = json.latest_id;
      }

      // Urutkan ascending berdasarkan id agar item terlama dimasukkan dahulu, dan yang terbaru di index 0
      const sortedNewItems = [...json.data].sort((a, b) => (parseInt(a.id, 10) || 0) - (parseInt(b.id, 10) || 0));

      let addedCount = 0;
      let newestRowToNotify = null;
      sortedNewItems.forEach(item => {
        const numId = parseInt(item.id, 10);
        if (numId > latestKnownKeepId) {
          latestKnownKeepId = numId;
        }

        // Cek duplikasi di client: ID sama ATAU (Tanggal sama & Nomor WA sama & Barang Keep sama)
        const itemCleanWA = String(item.nomor_wa || '').replace(/\D/g, '');
        const itemLast8 = itemCleanWA.length >= 8 ? itemCleanWA.slice(-8) : itemCleanWA;
        const itemCleanBarang = String(item.barang_keep || '').toLowerCase().replace(/[^a-z0-9]/g, '');
        const itemDateKey = (typeof parseDateToISO === 'function' ? parseDateToISO(item.keep_timestamp) : '') || String(item.keep_timestamp || '').slice(0, 10);

        const existingDupIdx = Array.isArray(rawKeepRows) ? rawKeepRows.findIndex(r => {
          if (r.id === item.id) return true;
          if (!itemLast8) return false;
          const rDateKey = (typeof parseDateToISO === 'function' ? parseDateToISO(r['Timestamp'] || r.keep_timestamp) : '') || String(r['Timestamp'] || r.keep_timestamp || '').slice(0, 10);
          if (itemDateKey && rDateKey && itemDateKey !== rDateKey) return false;
          const rCleanWA = String(r['Nomor WA'] || r.nomor_wa || '').replace(/\D/g, '');
          const rLast8 = rCleanWA.length >= 8 ? rCleanWA.slice(-8) : rCleanWA;
          if (rLast8 !== itemLast8) return false;
          const rCleanBarang = String(r['Barang Keep'] || r.barang_keep || '').toLowerCase().replace(/[^a-z0-9]/g, '');
          return (rCleanBarang === itemCleanBarang || rCleanBarang.includes(itemCleanBarang) || itemCleanBarang.includes(rCleanBarang));
        }) : -1;

        if (existingDupIdx !== -1) {
          // Jika row lama belum diklaim tapi data baru membawa klaim tim follow up, perbarui baris lama
          const existingRow = rawKeepRows[existingDupIdx];
          if ((!existingRow['Nama Tim Follow Up'] && item.nama_tim_follow_up) || (!existingRow['Nomor Follow Up'] && item.nomor_fu) || (!existingRow['Timestamp FU'] && item.timestamp_fu)) {
            existingRow['Nama Tim Follow Up'] = item.nama_tim_follow_up || existingRow['Nama Tim Follow Up'];
            existingRow['Nomor Follow Up'] = item.nomor_fu || existingRow['Nomor Follow Up'];
            existingRow['Timestamp FU'] = item.timestamp_fu || existingRow['Timestamp FU'] || '';
            existingRow['Status'] = item.status || existingRow['Status'];
            hasUpdates = true;
          }
          return;
        }

        const newRow = {
          'id': item.id,
          'Timestamp': item.keep_timestamp || new Date().toISOString(),
          'Nomor Sender': item.nomor_sender || '',
          'Grup ID': item.grup_id || '',
          'Sender': item.sender || '',
          'GRUP': item.grup || '',
          '!grup': item.jenis_chat || 'GRUP',
          'Nama': item.nama || '',
          'Nomor WA': item.nomor_wa || '',
          'Barang Keep': item.barang_keep || '',
          'Tanggal Ambil': item.tanggal_ambil || '',
          'Catatan': item.catatan || '',
          'Remarks': item.remarks || '',
          'Kode Sosmed': item.kode_sosmed || '',
          'REPORT AR': item.report_ar || '',
          'Omset AR': (!window.IS_GUEST && item.omzet_ar !== null && item.omzet_ar !== undefined) ? Number(item.omzet_ar) : null,
          'Tanggal Input AR': item.tanggal_input_ar || '',
          'AR dari VLOOKUP': item.ar_vlookup || '',
          'Tanggal VLOOKUP': item.tanggal_vlookup || '',
          'Cabang': item.cabang || '',
          'Evidence': item.evidence || '',
          'Nomor Follow Up': item.nomor_follow_up || '',
          'Nama Tim Follow Up': item.nama_tim_follow_up || '',
          'Timestamp FU': item.timestamp_fu || '',
          'Status': item.status || 'PENDING',
          'Feedback Tim FU': item.feedback_tim_fu || '',
          'NAMA TOKO KOMPETITOR\n(JIKA USER DEAL DI TOKO LAIN)': item.nama_toko_kompetitor || '',
          'USER KREDIT': item.user_kredit || 'NON KREDIT',
          'PERIODE': item.periode || '',
          'ITEM': item.item || '',
          'HAPUS DATA': 'FALSE',
          'Nomor FU': item.nomor_fu || '',
          _isNewlyArrived: true,
          _gsheetsIndex: (rawKeepRows || []).length
        };

        if (Array.isArray(rawKeepRows)) {
          rawKeepRows.unshift(newRow);
        }
        addedCount++;
        newestRowToNotify = newRow;

        // Hilangkan sorotan baris baru setelah 18 detik
        setTimeout(() => {
          newRow._isNewlyArrived = false;
          if (typeof currentActiveTab !== 'undefined' && currentActiveTab === 4) {
            renderKeepPage();
          }
        }, 18000);
      });

      // TRIGGER SINGLE TOAST NOTIFICATION:
      // Tampilkan 1 notifikasi tunggal format keep paling baru, menimpa notifikasi lama secara smooth
      if (newestRowToNotify) {
        showKeepNewNotification(newestRowToNotify, addedCount);
        playKeepNotificationChime();
      }

      if (addedCount > 0) {
        console.log(`⚡ [Realtime Keep Engine] ${addedCount} format keep baru diterima secara realtime!`);
        const pill = document.getElementById('keepStatusPill');
        if (pill && Array.isArray(rawKeepRows)) {
          pill.innerHTML = `<span>⚡ Sumber: Database SQL MySQL (${rawKeepRows.length.toLocaleString('id-ID')} Data Realtime)</span>`;
        }
        populateKeepPeriodeDropdown();
        populateKeepSosmedDropdown();
        populateAuditPeriodeDropdown();
        populateTab10PeriodeDropdown();
        populateTab14PeriodeDropdown();
        keepCurrentPage = 1;
        applyKeepFilters();
        if (typeof currentActiveTab !== 'undefined' && currentActiveTab === 4) {
          renderKeepPage();
        } else if (typeof currentActiveTab !== 'undefined' && currentActiveTab === 14 && typeof renderTab14ClosingRateDashboard === 'function') {
          renderTab14ClosingRateDashboard();
        }
      }
    } else if (hasUpdates) {
      cachedOmniKeepsMap = null;
      applyKeepFilters();
      if (typeof applyMarketplaceFilters === 'function') {
        applyMarketplaceFilters();
      }
      rerenderAllKeepTables();
      if (typeof currentActiveTab !== 'undefined' && currentActiveTab === 14 && typeof renderTab14ClosingRateDashboard === 'function') {
        renderTab14ClosingRateDashboard();
      }
    }
  } catch (err) {
    console.warn('Realtime keep poll error:', err);
  } finally {
    isKeepPollingRunning = false;
  }
}
window.pollLatestKeepData = pollLatestKeepData;

const KEEP_POLL_INTERVAL_MS = 30000; // 30 detik (hemat CPU cPanel; sebelumnya 3 detik)
const SYNC_STATUS_INTERVAL_MS = 5 * 60 * 1000; // 5 menit (sebelumnya 10 detik)

function shouldPollKeepForCurrentTab() {
  return !document.hidden && [4, 5, 6, 10].includes(Number(currentActiveTab));
}

function shouldPollSyncStatusForCurrentTab() {
  return !document.hidden && [1, 2, 3, 5, 6].includes(Number(currentActiveTab));
}

function startKeepRealtimePolling(intervalMs = KEEP_POLL_INTERVAL_MS) {
  if (keepRealtimePollingInterval) {
    clearInterval(keepRealtimePollingInterval);
  }
  keepRealtimePollingInterval = setInterval(() => {
    if (shouldPollKeepForCurrentTab()) {
      pollLatestKeepData();
    }
  }, intervalMs);
}
window.startKeepRealtimePolling = startKeepRealtimePolling;

// Page Visibility API: Hentikan seluruh polling saat tab browser tidak aktif (0 request background)
if (typeof document !== 'undefined' && !window._keepVisibilityListenerRegistered) {
  window._keepVisibilityListenerRegistered = true;
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
      if (keepRealtimePollingInterval) {
        clearInterval(keepRealtimePollingInterval);
        keepRealtimePollingInterval = null;
      }
      if (typeof syncEngineInterval !== 'undefined' && syncEngineInterval) {
        clearInterval(syncEngineInterval);
        syncEngineInterval = null;
      }
    } else {
      startKeepRealtimePolling(KEEP_POLL_INTERVAL_MS);
      if (shouldPollKeepForCurrentTab() && typeof pollLatestKeepData === 'function') {
        pollLatestKeepData();
      }
      if (typeof startRealtimeSyncEngine === 'function') {
        if (syncEngineInterval) clearInterval(syncEngineInterval);
        syncEngineInterval = setInterval(() => {
          if (shouldPollSyncStatusForCurrentTab()) {
            pollServerSyncStatus();
          }
        }, SYNC_STATUS_INTERVAL_MS);
      }
    }
  });
}

async function saveKeepFeedbackInline(inputEl, rawWA, keepRowIdx) {
  if (!inputEl) return;
  const newFeedback = inputEl.value.trim();
  const row = resolveKeepRowRef(keepRowIdx);
  const oldFeedback = row ? (row['Feedback Tim FU'] || '') : '';

  if (newFeedback === oldFeedback) return;

  // Optimistic update in-memory (hanya untuk baris keep ini berdasarkan ID, bukan semua baris dengan nomor WA sama)
  const keepId = row ? (row.id ?? null) : null;
  if (row) {
    row['Feedback Tim FU'] = newFeedback;
  }
  const cleanWA = String(rawWA || '').replace(/\D/g, '');
  if (keepId !== null && typeof rawKeepRows !== 'undefined' && Array.isArray(rawKeepRows)) {
    rawKeepRows.forEach(k => {
      if (k && String(k.id) === String(keepId)) {
        k['Feedback Tim FU'] = newFeedback;
      }
    });
  }

  // Visual save indicator
  inputEl.classList.add('!border-emerald-500', '!bg-emerald-50/50');
  setTimeout(() => {
    inputEl.classList.remove('!border-emerald-500', '!bg-emerald-50/50');
  }, 1200);

  // Sync ke database SQL & Google Apps Script
  try {
    const res = await fetch('/api/update-keep-status', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({
        id: keepId,
        nomorWA: cleanWA,
        status: row ? (row['Status'] || '') : '',
        feedback: newFeedback,
        feedbackTimFU: newFeedback
      })
    });
    if (!res.ok) {
      throw new Error(`HTTP ${res.status}`);
    }
  } catch (err) {
    console.warn('Gagal sync feedback ke backend:', err);
    if (row) {
      row['Feedback Tim FU'] = oldFeedback;
    }
    if (keepId !== null && typeof rawKeepRows !== 'undefined' && Array.isArray(rawKeepRows)) {
      rawKeepRows.forEach(k => {
        if (k && String(k.id) === String(keepId)) {
          k['Feedback Tim FU'] = oldFeedback;
        }
      });
    }
    inputEl.value = oldFeedback;
    if (typeof showSaveToast === 'function') {
      showSaveToast('⚠️ Gagal menyimpan feedback ke database. Perubahan dikembalikan.');
    }
  }
}
window.saveKeepFeedbackInline = saveKeepFeedbackInline;

let currentKeepInputARContext = null;

function openKeepInputARModal(keepIndex) {
  const row = resolveKeepRowRef(keepIndex);
  if (!row) return;
  const rawWA = String(row['Nomor WA'] || '').replace(/\D/g, '');
  currentKeepInputARContext = { keepIndex, rawWA, row };

  const modal = document.getElementById('keepInputARModal');
  if (!modal) return;
  const custNameEl = document.getElementById('keepInputARCustName');
  const custPhoneEl = document.getElementById('keepInputARCustPhone');
  const barangEl = document.getElementById('keepInputARBarang');
  const field = document.getElementById('keepInputARField');

  if (custNameEl) custNameEl.innerText = row['Nama'] || '-';
  if (custPhoneEl) custPhoneEl.innerText = (rawWA ? formatPhoneDisplay(rawWA) : '-');
  if (barangEl) barangEl.innerText = row['Barang Keep'] ? `Barang: ${row['Barang Keep']}` : '-';
  if (field) {
    field.value = row['REPORT AR'] || '';
    setTimeout(() => {
      field.focus();
      field.select();
    }, 60);
  }
  modal.style.display = 'flex';
}

function closeKeepInputARModal() {
  const modal = document.getElementById('keepInputARModal');
  if (modal) modal.style.display = 'none';
  currentKeepInputARContext = null;
}

function submitKeepInputARModal() {
  if (!currentKeepInputARContext) return;
  const field = document.getElementById('keepInputARField');
  const cleanAR = field ? field.value.trim().replace(/\D/g, '') : '';
  if (!cleanAR) {
    if (field) {
      field.focus();
      field.classList.add('border-rose-500');
      setTimeout(() => field.classList.remove('border-rose-500'), 1500);
    }
    return;
  }

  const { keepIndex, rawWA, row } = currentKeepInputARContext;
  const keepId = row ? row.id : null;
  const prevAR = row ? (row['REPORT AR'] || '') : '';
  const prevStatus = row ? (row['Status'] || '') : '';
  row['REPORT AR'] = cleanAR;
  row['Status'] = resolveEffectiveKeepStatus(row);

  if (typeof rawKeepRows !== 'undefined' && Array.isArray(rawKeepRows)) {
    rawKeepRows.forEach(k => {
      if (keepId !== null && keepId !== undefined ? String(k.id) === String(keepId) : (k === row)) {
        k['REPORT AR'] = cleanAR;
        k['Status'] = resolveEffectiveKeepStatus(k);
      }
    });
  }

  rerenderAllKeepTables();
  closeKeepInputARModal();

  triggerBackgroundReportARSync(rawWA, cleanAR, prevAR, () => {
    row['REPORT AR'] = prevAR;
    row['Status'] = prevStatus;
    rerenderAllKeepTables();
  }, keepId);
}
window.openKeepInputARModal = openKeepInputARModal;
window.closeKeepInputARModal = closeKeepInputARModal;
window.submitKeepInputARModal = submitKeepInputARModal;

let currentKeepEditPhoneContext = null;

function openKeepEditPhoneModal(keepIndex) {
  const row = resolveKeepRowRef(keepIndex);
  if (!row) return;
  const rawWA = String(row['Nomor WA'] || '').replace(/\D/g, '');
  currentKeepEditPhoneContext = { keepIndex, rawWA, row };

  const modal = document.getElementById('keepEditPhoneModal');
  if (!modal) return;
  const custNameEl = document.getElementById('keepEditPhoneCustName');
  const oldLabelEl = document.getElementById('keepEditPhoneOldLabel');
  const barangEl = document.getElementById('keepEditPhoneBarang');
  const field = document.getElementById('keepEditPhoneField');
  const errEl = document.getElementById('keepEditPhoneError');

  if (custNameEl) custNameEl.innerText = row['Nama'] || '-';
  if (oldLabelEl) oldLabelEl.innerText = rawWA ? `Lama: ${formatPhoneDisplay(rawWA)}` : 'Belum ada nomor';
  if (barangEl) barangEl.innerText = row['Barang Keep'] ? `Barang: ${row['Barang Keep']}` : '-';
  if (errEl) {
    errEl.innerText = '';
    errEl.classList.add('hidden');
  }
  if (field) {
    field.value = rawWA || '';
    field.classList.remove('border-rose-500');
    setTimeout(() => {
      field.focus();
      field.select();
    }, 60);
  }
  modal.style.display = 'flex';
}

function closeKeepEditPhoneModal() {
  const modal = document.getElementById('keepEditPhoneModal');
  if (modal) modal.style.display = 'none';
  currentKeepEditPhoneContext = null;
}

async function submitKeepEditPhoneModal() {
  if (!currentKeepEditPhoneContext) return;
  const field = document.getElementById('keepEditPhoneField');
  const errEl = document.getElementById('keepEditPhoneError');
  const submitBtn = document.getElementById('btnSubmitKeepEditPhone');

  const rawInput = field ? field.value.trim() : '';
  let digits = rawInput.replace(/\D/g, '');
  if (digits.startsWith('08')) {
    digits = '628' + digits.slice(2);
  } else if (digits.startsWith('8') && digits.length <= 13) {
    digits = '62' + digits;
  }

  if (!digits || digits.length < 8 || digits.length > 16) {
    if (errEl) {
      errEl.innerText = 'Masukkan nomor HP yang valid (minimal 8 digit, contoh: 081234567890).';
      errEl.classList.remove('hidden');
    }
    if (field) {
      field.focus();
      field.classList.add('border-rose-500');
      setTimeout(() => field.classList.remove('border-rose-500'), 1800);
    }
    return;
  }

  const { row } = currentKeepEditPhoneContext;
  const keepId = row ? row.id : null;
  if (!keepId) {
    if (errEl) {
      errEl.innerText = 'ID baris Format Keep tidak ditemukan. Silakan muat ulang halaman.';
      errEl.classList.remove('hidden');
    }
    return;
  }

  const prevPhone = row['Nomor WA'] || '';
  if (submitBtn) {
    submitBtn.disabled = true;
    submitBtn.innerText = 'Menyimpan...';
  }

  try {
    const res = await fetch('/api/update-keep-phone', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        id: keepId,
        nomor_wa: digits
      }),
      signal: AbortSignal.timeout ? AbortSignal.timeout(10000) : undefined
    });

    const result = await res.json().catch(() => ({}));
    if (!res.ok || !result.success) {
      const msg = (result && (result.error || result.message)) || `Gagal memperbarui nomor HP (HTTP ${res.status}).`;
      if (errEl) {
        errEl.innerText = msg;
        errEl.classList.remove('hidden');
      }
      return;
    }

    const savedPhone = result.nomor_wa || digits;
    row['Nomor WA'] = savedPhone;
    if (typeof rawKeepRows !== 'undefined' && Array.isArray(rawKeepRows)) {
      rawKeepRows.forEach(k => {
        if (k && parseInt(k.id, 10) === parseInt(keepId, 10)) {
          k['Nomor WA'] = savedPhone;
        }
      });
    }

    rerenderAllKeepTables();
    closeKeepEditPhoneModal();
    if (typeof showSaveToast === 'function') {
      showSaveToast(`Nomor HP konsumen diperbarui menjadi ${formatPhoneDisplay(savedPhone)}`);
    }
  } catch (err) {
    row['Nomor WA'] = prevPhone;
    if (errEl) {
      errEl.innerText = err?.message || 'Koneksi ke server gagal. Silakan coba lagi.';
      errEl.classList.remove('hidden');
    }
  } finally {
    if (submitBtn) {
      submitBtn.disabled = false;
      submitBtn.innerText = 'Simpan Nomor HP';
    }
  }
}

window.openKeepEditPhoneModal = openKeepEditPhoneModal;
window.closeKeepEditPhoneModal = closeKeepEditPhoneModal;
window.submitKeepEditPhoneModal = submitKeepEditPhoneModal;

function openARDetailModalFromKeep(keepIndex) {
  const row = resolveKeepRowRef(keepIndex);
  if (!row) return;
  const arDoc = row['REPORT AR'];
  if (!arDoc) {
    openKeepInputARModal(keepIndex);
    return;
  }
  openARDetailModal(arDoc, row);
}

function openDcmsFollowUpLiveChatFromKeep(keepIndex) {
  const row = resolveKeepRowRef(keepIndex);
  if (!row) return;

  const fuName = String(row['Nama Tim Follow Up'] || row['nama_tim_follow_up'] || row['fu_name'] || '').trim();
  const rawFU = String(row['Nomor Follow Up'] || row['nomor_follow_up'] || row['Nomor FU'] || row['nomor_fu'] || '').trim();
  const cleanFUDigits = rawFU.replace(/\D/g, '');

  let actualPhone = cleanFUDigits;
  const isLid = cleanFUDigits.length > 13 || (!cleanFUDigits.startsWith('628') && !cleanFUDigits.startsWith('08') && !cleanFUDigits.startsWith('8'));
  if (isLid && fuName) {
    const masterPics = getMasterDataPICs();
    const matched = masterPics.find(m => m.picName && m.picName.toLowerCase().includes(fuName.toLowerCase()) && m.wa && m.wa.length >= 9 && m.wa.length <= 14);
    if (matched && matched.wa) {
      actualPhone = matched.wa.replace(/\D/g, '');
    }
  }

  const normFU = normalizePhone(actualPhone);
  if (!normFU || normFU.length < 8) {
    if (typeof showSaveToast === 'function') {
      showSaveToast('Nomor WhatsApp tim follow up belum tersedia.');
    } else {
      alert('Nomor WhatsApp tim follow up belum tersedia.');
    }
    return;
  }

  const custName = row['Nama'] || '-';
  const rawWA = String(row['Nomor WA'] || '').replace(/\D/g, '');
  const custWA = formatPhoneDisplay(rawWA) || '-';
  const barang = row['Barang Keep'] || row['barang_keep'] || row['Barang'] || '-';
  const cabang = resolveKeepRecordCabang(row);
  const tglAmbil = row['Tgl. Ambil'] || row['tgl_ambil'] || row['Tanggal Ambil'] || '-';
  const catatan = row['Catatan'] || row['catatan'] || '';

  const keepDetails = {
    customer: custName,
    wa: custWA,
    barang: barang,
    cabang: cabang,
    tglAmbil: tglAmbil,
    catatan: catatan
  };

  const displayName = fuName || ('PIC ' + normFU);

  if (typeof window.openDcmsFollowUpLiveChat === 'function') {
    window.openDcmsFollowUpLiveChat(normFU, displayName, keepDetails);
  } else if (typeof window.openDcmsLiveWidgetRoom === 'function') {
    if (typeof window.toggleDcmsLiveWidget === 'function') {
      window.toggleDcmsLiveWidget(true);
    }
    const prefill = `Halo kak ${displayName}, mau konfirmasi tindak lanjut format keep:\n` +
                    `• Customer: ${custName} (${custWA})\n` +
                    `• Barang: ${barang}\n` +
                    `• Cabang: ${cabang}\n` +
                    `• Tgl Ambil: ${tglAmbil}\n` +
                    (catatan ? `• Catatan: ${catatan}\n` : '') +
                    `\nApakah customer-nya sudah dihubungi kak? Mohon infonya ya, terima kasih 🙏`;
    window.openDcmsLiveWidgetRoom(normFU, displayName, prefill);
  } else {
    // Fallback external WhatsApp Web
    const text = encodeURIComponent(
      `Halo kak ${displayName}, mau konfirmasi tindak lanjut format keep:\n` +
      `• Customer: ${custName} (${custWA})\n` +
      `• Barang: ${barang}\n` +
      `• Cabang: ${cabang}\n` +
      `• Tgl Ambil: ${tglAmbil}\n` +
      (catatan ? `• Catatan: ${catatan}\n` : '') +
      `\nApakah customer-nya sudah dihubungi kak? Terima kasih 🙏`
    );
    window.open(`https://wa.me/${normFU}?text=${text}`, '_blank');
  }
}
window.openDcmsFollowUpLiveChatFromKeep = openDcmsFollowUpLiveChatFromKeep;

function pickBestKeep(matchedKeeps, postingDate) {
  if (!matchedKeeps || matchedKeeps.length === 0) return null;
  if (matchedKeeps.length === 1) return matchedKeeps[0];

  const monthMap = {
    '01': 'januari', '1': 'januari',
    '02': 'februari', '2': 'februari',
    '03': 'maret', '3': 'maret',
    '04': 'april', '4': 'april',
    '05': 'mei', '5': 'mei',
    '06': 'juni', '6': 'juni',
    '07': 'juli', '7': 'juli',
    '08': 'agustus', '8': 'agustus',
    '09': 'september', '9': 'september',
    '10': 'oktober',
    '11': 'november',
    '12': 'desember'
  };

  let monthName = '';
  if (typeof postingDate === 'number') {
    const d = XLSX.SSF.parse_date_code(postingDate);
    if (d && d.m) monthName = monthMap[String(d.m)] || '';
  } else if (postingDate instanceof Date) {
    monthName = monthMap[String(postingDate.getMonth() + 1)] || '';
  } else if (typeof postingDate === 'string') {
    const cleanStr = postingDate.trim().split(' ')[0];
    const parts = cleanStr.split(/[\/\-]/);
    if (parts.length >= 3) {
      const mCandidate = parts[0].length === 4 ? parts[1] : parts[1];
      monthName = monthMap[mCandidate] || monthMap[String(Number(mCandidate))] || '';
    }
  }

  if (monthName) {
    const match = matchedKeeps.find(k => String(k['PERIODE'] || '').toLowerCase().includes(monthName));
    if (match) return match;
  }

  // Fallback to the latest/newest keep row in Google Sheets
  return matchedKeeps[matchedKeeps.length - 1];
}

// ==================== POP-UP MODAL DETAIL AR & PELAPORAN WHATSAPP AKMAL ====================
let currentModalDoc = null;
let currentModalRows = [];
let currentModalKeep = null;
let currentModalCheckedItems = new Set();

async function openARDetailModal(docNumber, keepContext = null, sourceTitle = '') {
  const digitsOnly = String(docNumber || '').replace(/\D/g, '');
  if (!digitsOnly) {
    alert("Nomor Dokumen AR tidak valid.");
    return;
  }

  // 1. Find AR rows in rawCrosellingRows (or rawTurnoverRows fallback)
  let matchedRows = [];
  if (rawCrosellingRows && rawCrosellingRows.length > 0) {
    matchedRows = rawCrosellingRows.filter(r => String(r['Document Number'] || '').replace(/\D/g, '') === digitsOnly);
  }
  if (matchedRows.length === 0 && rawTurnoverRows && rawTurnoverRows.length > 0) {
    matchedRows = rawTurnoverRows.filter(r => String(r['Document Number'] || '').replace(/\D/g, '') === digitsOnly);
  }

  // 2. Fallback langsung ke SQL (/api/search-ar) agar transaksi Marketplace, non-sosmed,
  // atau file Cross-Selling yang baru diunggah tetap tampil tanpa menunggu reload cache penuh.
  if (matchedRows.length === 0) {
    if (typeof showSaveToast === 'function') {
      showSaveToast(`🔍 Mengambil detail Dokumen AR ${docNumber} dari database...`);
    }
    try {
      const res = await fetch(`/api/search-ar?query=${encodeURIComponent(digitsOnly)}`, { cache: 'no-store' });
      if (res.ok) {
        const data = await res.json();
        if (data && Array.isArray(data.rows) && data.rows.length > 0) {
          const exactMatches = data.rows.filter(r => String(r.document_number || '').replace(/\D/g, '') === digitsOnly);
          if (exactMatches.length > 0) {
            matchedRows = exactMatches.map(mapDbArRowToClientRow);
            const isFromCrosselling = exactMatches.some(r => r.source_table !== 'turnovers');
            if (isFromCrosselling && !window.IS_GUEST && Array.isArray(rawKeepRows)) {
              const crossOmzet = Math.round(exactMatches.reduce((acc, r) => acc + (Number(r.harga_jual) || 0), 0) * 100) / 100;
              let touched = false;
              rawKeepRows.forEach(k => {
                if (extractCleanArDigits(k['REPORT AR'] || k.report_ar || '') === digitsOnly) {
                  k['Omset AR'] = crossOmzet;
                  touched = true;
                }
              });
              if (touched) {
                if (typeof applyKeepFilters === 'function') applyKeepFilters();
                if (typeof applyMarketplaceFilters === 'function') applyMarketplaceFilters();
              }
            }
          }
        }
      }
    } catch (err) {
      console.warn('Gagal mengambil detail AR dari database SQL:', err);
    }
  }

  if (matchedRows.length === 0) {
    alert(`Dokumen AR ${docNumber} tidak ditemukan di database transaksi croselling/turnover.`);
    return;
  }

  currentModalDoc = docNumber;
  currentModalRows = matchedRows;
  currentModalKeep = keepContext;

  // If keepContext was not passed, look up in rawKeepRows by AR or phone
  if (!currentModalKeep && rawKeepRows && rawKeepRows.length > 0) {
    currentModalKeep = rawKeepRows.find(k => String(k['REPORT AR'] || '').replace(/\D/g, '') === digitsOnly);
    if (!currentModalKeep && matchedRows[0]['No HP Customer']) {
      const norm = normalizePhone(matchedRows[0]['No HP Customer']);
      const allPhoneMatches = rawKeepRows.filter(k => normalizePhone(k['Nomor WA']) === norm);
      currentModalKeep = pickBestKeep(allPhoneMatches, matchedRows[0]['Posting Date']);
    }
  }

  // Populate Title & Header (Matching Image 2)
  const mainTitleEl = document.getElementById('modalDocMainTitle');
  if (mainTitleEl) {
    if (sourceTitle === 'REPORT AR') {
      mainTitleEl.innerText = 'TRACK AR BERDASARKAN REPORT AR';
    } else if (sourceTitle === 'AR VLOOKUP') {
      mainTitleEl.innerText = 'TRACK AR BERDASARKAN VLOOKUP';
    } else {
      mainTitleEl.innerText = `TRACK AR DOKUMEN ${docNumber}`;
    }
  }

  const docTitleEl = document.getElementById('modalDocTitle');
  if (docTitleEl) docTitleEl.innerText = docNumber;

  const first = matchedRows[0];
  const metaDateEl = document.getElementById('modalMetaDate');
  if (metaDateEl) metaDateEl.innerText = formatCrosellingDate(first['Posting Date']) + (first['Waktu'] ? ` ${first['Waktu']}` : '');
  const metaCabangEl = document.getElementById('modalMetaCabang');
  if (metaCabangEl) metaCabangEl.innerText = first['Cabang'] || '-';

  // Populate Top 5-Column Summary Table (Matching Image 2 Mockup)
  const custName = (currentModalKeep && currentModalKeep['Nama']) ? currentModalKeep['Nama'] : (first['Name'] || first['Customer/Vendor Name'] || '-');
  const rawWA = (currentModalKeep && currentModalKeep['Nomor WA']) ? currentModalKeep['Nomor WA'] : (first['No HP Customer'] || '');
  const displayWA = formatPhoneDisplay(rawWA);
  const normWA = normalizePhone(rawWA);
  const waHtml = (normWA && normWA.length >= 8)
    ? `<div class="flex items-center gap-1.5 flex-nowrap">
        <span class="font-bold text-slate-900 whitespace-nowrap">${displayWA}</span>
        <a href="https://wa.me/${normWA}" target="_blank" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-emerald-500 hover:bg-emerald-600 text-white text-[11px] font-bold shadow-2xs transition shrink-0" title="Chat customer ini di WhatsApp">
          <svg class="size-3 fill-current shrink-0" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z"/></svg>
          <span>WA</span>
        </a>
       </div>`
    : (displayWA ? `<span class="font-bold text-slate-800">${displayWA}</span>` : '<span class="text-slate-400">-</span>');

  const sosmedCode = (currentModalKeep && currentModalKeep['Kode Sosmed']) ? currentModalKeep['Kode Sosmed'] : '-';
  const keepBarang = (currentModalKeep && currentModalKeep['Barang Keep']) ? currentModalKeep['Barang Keep'] : '-';

  const keepCatatan = (currentModalKeep && currentModalKeep['Catatan']) ? String(currentModalKeep['Catatan']).trim() : '';
  const arRemarks = first['Remarks'] ? String(first['Remarks']).trim() : '';
  let catatanModalHtml = '<span class="text-slate-400">-</span>';
  if (keepCatatan && arRemarks && keepCatatan.toLowerCase() !== arRemarks.toLowerCase() && keepCatatan !== '-' && arRemarks !== '-') {
    catatanModalHtml = `
      <div class="text-[11px] font-medium text-slate-800 leading-snug break-words">${keepCatatan}</div>
      <div class="text-[10px] text-slate-500 italic mt-0.5 break-words">Kasir: ${arRemarks}</div>
    `;
  } else if (keepCatatan && keepCatatan !== '-') {
    catatanModalHtml = `<div class="text-[11px] font-medium text-slate-800 leading-snug break-words">${keepCatatan}</div>`;
  } else if (arRemarks && arRemarks !== '-') {
    catatanModalHtml = `<div class="text-[10px] text-slate-500 italic leading-snug break-words">Kasir: ${arRemarks}</div>`;
  }

  const elCust = document.getElementById('modalTrackCust');
  const elWA = document.getElementById('modalTrackWA');
  const elSos = document.getElementById('modalTrackSosmed');
  const elBarang = document.getElementById('modalTrackKeepBarang');
  const elCat = document.getElementById('modalTrackCatatan');
  const elStatus = document.getElementById('modalTrackStatusKeep');

  if (elCust) elCust.innerText = custName;
  if (elWA) elWA.innerHTML = waHtml;
  if (elSos) elSos.innerHTML = `<span class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-black bg-brand-50 text-brand-700 border border-brand-200/70 uppercase tracking-wide">${sosmedCode}</span>`;
  if (elBarang) elBarang.innerText = keepBarang;
  if (elCat) elCat.innerHTML = catatanModalHtml;

  if (elStatus) {
    const rawModalWA = String(currentModalKeep && currentModalKeep['Nomor WA'] || '').replace(/\D/g, '');
    const rawModalStatus = currentModalKeep && currentModalKeep['Status'];
    const currentStatus = (rawModalStatus && String(rawModalStatus).trim() !== '-') ? String(rawModalStatus).trim().toUpperCase() : '';
    const statusSelectClass = getKeepStatusClass(currentStatus);

    let statusOptionsHtml = '';
    if (currentStatus && !KEEP_STATUS_OPTIONS.some(o => o.value.toUpperCase() === currentStatus)) {
      statusOptionsHtml += `<option value="${currentStatus}" selected>${currentStatus}</option>`;
    }
    KEEP_STATUS_OPTIONS.forEach(opt => {
      const isSel = (opt.value.toUpperCase() === currentStatus);
      statusOptionsHtml += `<option value="${opt.value}" ${isSel ? 'selected' : ''}>${opt.label}</option>`;
    });

    elStatus.innerHTML = (rawModalWA && rawModalWA.length >= 8) ? `
      <select class="rounded-lg border px-2 py-1 text-xs font-bold transition cursor-pointer select-status-keep ${statusSelectClass}" data-prev="${currentStatus}" onchange="handleModalKeepStatusChange(this, '${rawModalWA}')" title="Klik untuk mengubah status follow-up customer ini (otomatis tersimpan ke Google Sheets)">
        ${statusOptionsHtml}
      </select>
    ` : `<span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-slate-100 text-slate-500">-</span>`;
  }

  // Backward compatibility metadata
  const metaDocEl = document.getElementById('modalMetaDoc');
  if (metaDocEl) metaDocEl.innerText = first['Document Number'] || docNumber;
  const metaCustEl = document.getElementById('modalMetaCust');
  if (metaCustEl) metaCustEl.innerText = custName;
  const metaWAEl = document.getElementById('modalMetaWA');
  if (metaWAEl) metaWAEl.innerHTML = waHtml;
  const metaRemarksEl = document.getElementById('modalMetaRemarks');
  if (metaRemarksEl) metaRemarksEl.innerText = first['Remarks'] || '-';

  // Check Sosmed Status per Item
  let totalDocVal = 0;
  let allMissing = true;
  let missingCount = 0;
  currentModalCheckedItems.clear();

  matchedRows.forEach((r, idx) => {
    const qty = Number(r['Quantity']) || 1;
    const subtotal = Number(r['Harga Jual']) || 0;
    totalDocVal += subtotal;

    const isExempt = isItemExemptFromSosmed(r);
    const isSosmed = isItemInputSosmed(r);

    if (isExempt) {
      // Tas Gadgetmart 25x25 dll tidak perlu diinput sosmed (dianggap pass / exempt)
      return;
    }

    if (isSosmed) {
      allMissing = false;
    } else {
      missingCount++;
      // Pre-check missing items so user can report them directly!
      currentModalCheckedItems.add(idx);
    }
  });

  document.getElementById('modalMetaTotal').innerText = formatRupiah(totalDocVal);
  document.getElementById('modalItemsCountBadge').innerText = `${matchedRows.length} Item`;

  // Status Banner in Modal
  const banner = document.getElementById('modalStatusBanner');
  const icon = document.getElementById('modalStatusIcon');
  const title = document.getElementById('modalStatusTitle');
  const subtitle = document.getElementById('modalStatusSubtitle');

  if (allMissing) {
    banner.className = 'rounded-2xl border border-rose-200 bg-rose-50/80 p-4 flex items-center gap-3.5 transition shadow-2xs';
    icon.className = 'grid size-10 shrink-0 place-items-center rounded-xl bg-rose-100 text-rose-600 font-bold text-lg';
    icon.innerHTML = '❌';
    title.className = 'text-xs font-black uppercase tracking-wider text-rose-900';
    title.innerText = 'BELUM DIINPUT KODE SOSMED (100% OFFLINE)';
    subtitle.className = 'text-[11px] font-medium text-rose-700 mt-0.5';
    subtitle.innerText = `Seluruh item dalam AR ini tercatat dengan kode sales toko fisik/kasir, belum ada kode sosmed.`;
  } else if (missingCount > 0) {
    banner.className = 'rounded-2xl border border-amber-200 bg-amber-50/80 p-4 flex items-center gap-3.5 transition shadow-2xs';
    icon.className = 'grid size-10 shrink-0 place-items-center rounded-xl bg-amber-100 text-amber-700 font-bold text-lg';
    icon.innerHTML = '⚠️';
    title.className = 'text-xs font-black uppercase tracking-wider text-amber-900';
    title.innerText = `SEBAGIAN ITEM BELUM TERINPUT (${missingCount} DARI ${matchedRows.length} ITEM)`;
    subtitle.className = 'text-[11px] font-medium text-amber-700 mt-0.5';
    subtitle.innerText = `Sebagian produk sudah berstatus sosmed, namun masih ada ${missingCount} item yang belum terinput sosmed.`;
  } else {
    banner.className = 'rounded-2xl border border-emerald-200 bg-emerald-50/80 p-4 flex items-center gap-3.5 transition shadow-2xs';
    icon.className = 'grid size-10 shrink-0 place-items-center rounded-xl bg-emerald-100 text-emerald-700 font-bold text-lg';
    icon.innerHTML = '✅';
    title.className = 'text-xs font-black uppercase tracking-wider text-emerald-900';
    title.innerText = 'SEMUA ITEM SUDAH TERINPUT SOSMED (100%)';
    subtitle.className = 'text-[11px] font-medium text-emerald-700 mt-0.5';
    subtitle.innerText = `Semua item dalam dokumen ini sudah valid terinput kode sales sosmed (termasuk item tas yang bebas sosmed).`;
  }

  // Render Table Items with Checkbox
  renderModalItemsTable();

  // Populate Target Sosmed Dropdown for SubTab 2
  populateModalSosmedSelect();

  // Reset Notes
  const defaultNote = (currentModalKeep && currentModalKeep['Barang Keep'])
    ? `Customer keep barang "${currentModalKeep['Barang Keep']}". Mohon bantuannya Mas Akmal untuk input sales sosmed pada item terpilih di AR ini. Terima kasih!`
    : 'Mohon bantuannya Mas Akmal untuk input sales sosmed pada item terpilih di AR ini. Terima kasih!';
  document.getElementById('modalReportNotes').value = defaultNote;

  // Default to Sub-Tab 1
  switchModalSubTab(1);

  // Show Modal
  document.getElementById('arDetailModal').style.display = 'flex';
}

function closeARDetailModal() {
  document.getElementById('arDetailModal').style.display = 'none';
}

function switchModalSubTab(tabIdx) {
  const tab1 = document.getElementById('modalSubTabView1');
  const tab2 = document.getElementById('modalSubTabView2');
  const btn1 = document.getElementById('btnModalSubTab1');
  const btn2 = document.getElementById('btnModalSubTab2');

  const activeClasses = ['bg-white', 'text-slate-900', 'shadow-xs', 'border', 'border-slate-200/80'];
  const inactiveClasses = ['text-slate-600', 'hover:text-slate-900', 'hover:bg-white/60'];

  if (tabIdx === 1) {
    tab1.style.display = 'block';
    tab2.style.display = 'none';
    if (btn1) {
      btn1.classList.add(...activeClasses);
      btn1.classList.remove(...inactiveClasses);
    }
    if (btn2) {
      btn2.classList.remove(...activeClasses);
      btn2.classList.add(...inactiveClasses);
    }
  } else {
    tab1.style.display = 'none';
    tab2.style.display = 'block';
    if (btn1) {
      btn1.classList.remove(...activeClasses);
      btn1.classList.add(...inactiveClasses);
    }
    if (btn2) {
      btn2.classList.add(...activeClasses);
      btn2.classList.remove(...inactiveClasses);
    }
    updateSelectedItemsForReport();
    updateWhatsAppMessagePreview();
  }
}

function renderModalItemsTable() {
  const tbody = document.getElementById('modalItemsTableBody');
  tbody.innerHTML = '';

  let totalQty = 0;
  let totalVal = 0;

  currentModalRows.forEach((r, idx) => {
    const qty = Number(r['Quantity']) || 1;
    const subtotal = Number(r['Harga Jual']) || 0;
    const price = qty > 0 ? (subtotal / qty) : subtotal;
    totalQty += qty;
    totalVal += subtotal;

    const isExempt = isItemExemptFromSosmed(r);
    const isSosmed = isItemInputSosmed(r);
    const schl = String(r['SC/HL Code'] || '').trim();
    const slp = String(r['SlpName'] || '').trim();
    const emp = String(r['Sales Employee Name'] || '').trim();
    const empDisplay = schl || slp || emp || '-';

    const isChecked = currentModalCheckedItems.has(idx);

    // Potensi Denda: Handphone = DENDA, Aksesoris/Tas/lainnya = PASS
    const dendaStatus = isExempt ? 'PASS' : getItemPotensiDenda(r);
    const dendaBadge = dendaStatus === 'DENDA'
      ? '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[10px] font-black bg-rose-100 text-rose-800 border border-rose-200">🚨 DENDA</span>'
      : '<span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold bg-slate-100 text-slate-500">PASS</span>';

    let statusSosmedBadge = '';
    if (isExempt) {
      statusSosmedBadge = '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">🛍️ Bebas Sosmed</span>';
    } else if (isSosmed) {
      statusSosmedBadge = '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200/80">✅ Sudah Sosmed</span>';
    } else {
      statusSosmedBadge = '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200/80">❌ Belum Sosmed</span>';
    }

    const tr = document.createElement('tr');
    tr.className = 'hover:bg-slate-50/70 transition-colors divide-x divide-slate-100 text-xs';
    tr.innerHTML = `
      <td class="py-2.5 px-3 text-center">
        <input type="checkbox" class="size-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500 cursor-pointer" ${isChecked ? 'checked' : ''} onchange="toggleModalItemCheck(${idx}, this.checked)">
      </td>
      <td class="py-2.5 px-3 text-center font-bold text-slate-500">${idx + 1}</td>
      <td class="py-2.5 px-3 font-bold text-slate-900 leading-snug">${r['Dscription'] || '-'}</td>
      <td class="py-2.5 px-3 text-center font-semibold text-slate-700">${qty}</td>
      <td class="py-2.5 px-3 text-right font-medium text-slate-600">${formatRupiah(price)}</td>
      <td class="py-2.5 px-3 text-right font-bold text-slate-900">${formatRupiah(subtotal)}</td>
      <td class="py-2.5 px-3 text-slate-700 text-[11px] leading-snug">${empDisplay}</td>
      <td class="py-2.5 px-3 text-center">${statusSosmedBadge}</td>
      <td class="py-2.5 px-3 text-center">${dendaBadge}</td>
      <td class="py-2.5 px-3 text-center">
        <button type="button" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 text-[11px] font-bold shadow-2xs transition cursor-pointer" onclick="copyModalSingleItem(${idx}, this)" title="Salin baris item ini ke format 12 kolom Excel (tanpa header)">
          <span>📋</span>
          <span>Copy</span>
        </button>
      </td>
    `;
    tbody.appendChild(tr);
  });

  document.getElementById('modalItemsTableFoot').innerHTML = `
    <tr class="bg-slate-50 border-t-2 border-slate-200 divide-x divide-slate-200 text-xs font-bold text-slate-800">
      <td colspan="3" class="py-3 px-4 text-left uppercase tracking-wider font-extrabold text-slate-900">Total Dokumen AR:</td>
      <td class="py-3 px-3 text-center text-slate-900 font-extrabold">${totalQty}</td>
      <td class="py-3 px-3 text-right text-slate-400">-</td>
      <td class="py-3 px-3 text-right text-brand-700 font-black text-sm">${formatRupiah(totalVal)}</td>
      <td colspan="4" class="py-3 px-4 text-left font-bold text-slate-600">${currentModalRows.length} Baris Produk</td>
    </tr>
  `;

  const selectAll = document.getElementById('modalSelectAllItems');
  if (selectAll) {
    selectAll.checked = currentModalRows.length > 0 && currentModalCheckedItems.size === currentModalRows.length;
  }
}

function toggleModalItemCheck(idx, checked) {
  if (checked) {
    currentModalCheckedItems.add(idx);
  } else {
    currentModalCheckedItems.delete(idx);
  }
  const selectAll = document.getElementById('modalSelectAllItems');
  if (selectAll) {
    selectAll.checked = currentModalCheckedItems.size === currentModalRows.length;
  }
  updateSelectedItemsForReport();
  updateWhatsAppMessagePreview();
}

function toggleSelectAllModalItems(checked) {
  currentModalCheckedItems.clear();
  if (checked) {
    currentModalRows.forEach((_, idx) => currentModalCheckedItems.add(idx));
  }
  renderModalItemsTable();
  updateSelectedItemsForReport();
  updateWhatsAppMessagePreview();
}

function populateModalSosmedSelect() {
  const select = document.getElementById('modalReportSosmedSelect');
  if (!select) return;

  const masterList = getMasterSales().filter(m => m.active);
  let keepSosmed = '';
  if (currentModalKeep && currentModalKeep['Kode Sosmed']) {
    keepSosmed = String(currentModalKeep['Kode Sosmed']).trim();
  }

  let optionsHtml = '<option value="">-- Pilih Kode Sales Sosmed --</option>';
  masterList.forEach(m => {
    const fullVal = `${m.code} - ${m.name}`;
    const isSelected = keepSosmed && (keepSosmed.includes(m.code) || keepSosmed.includes(m.name));
    optionsHtml += `<option value="${fullVal}" ${isSelected ? 'selected' : ''}>${fullVal}</option>`;
  });

  if (keepSosmed && !masterList.some(m => keepSosmed.includes(m.code))) {
    optionsHtml += `<option value="${keepSosmed}" selected>⭐ ${keepSosmed} (Dari Data Keep)</option>`;
  }

  select.innerHTML = optionsHtml;
}

function updateSelectedItemsForReport() {
  const container = document.getElementById('modalReportSelectedItemsList');
  if (!container) return;

  if (currentModalCheckedItems.size === 0) {
    container.innerHTML = '<em class="text-slate-400">Belum ada item yang dicentang. Silakan kembali ke sub-tab 1 untuk memilih item, atau centang semua item.</em>';
    return;
  }

  const itemsHtml = Array.from(currentModalCheckedItems).sort((a,b)=>a-b).map(idx => {
    const r = currentModalRows[idx];
    const desc = r['Dscription'] || `Item #${idx+1}`;
    const qty = Number(r['Quantity']) || 1;
    return `
      <div class="inline-flex items-center justify-between gap-2 px-3 py-1.5 rounded-xl bg-white border border-slate-200 text-xs text-slate-800 shadow-2xs mb-1.5 w-full">
        <span><strong>${idx + 1}. ${desc}</strong> <span class="text-slate-500 font-medium">(Qty: ${qty})</span></span>
        <button type="button" class="size-5 inline-flex items-center justify-center rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 text-xs font-bold transition cursor-pointer" onclick="toggleModalItemCheck(${idx}, false); renderModalItemsTable();" title="Batal lapor item ini">✕</button>
      </div>
    `;
  }).join('');

  container.innerHTML = itemsHtml;
}

function getReportWhatsAppText() {
  const doc = currentModalDoc || '-';
  const first = currentModalRows[0] || {};
  const dateStr = formatCrosellingDate(first['Posting Date']);
  const cabang = first['Cabang'] || '-';
  const custName = (currentModalKeep && currentModalKeep['Nama']) ? currentModalKeep['Nama'] : (first['Name'] || '-');
  const custWA = (currentModalKeep && currentModalKeep['Nomor WA']) ? formatPhoneDisplay(currentModalKeep['Nomor WA']) : formatPhoneDisplay(first['No HP Customer']);
  const barangKeep = (currentModalKeep && currentModalKeep['Barang Keep']) ? currentModalKeep['Barang Keep'] : '-';
  const targetSosmed = document.getElementById('modalReportSosmedSelect').value || '(Belum Dipilih)';
  const notes = document.getElementById('modalReportNotes').value.trim() || '-';

  const selectedItemsList = Array.from(currentModalCheckedItems).sort((a,b)=>a-b).map((idx, num) => {
    const r = currentModalRows[idx];
    const desc = r['Dscription'] || '-';
    const qty = Number(r['Quantity']) || 1;
    const subtotal = Number(r['Harga Jual']) || 0;
    return `${num + 1}. *${desc}* (Qty: ${qty} | ${formatRupiah(subtotal)})`;
  });

  const itemsText = selectedItemsList.length > 0
    ? selectedItemsList.join('\n')
    : '(Belum ada item yang dicentang)';

  return `🚨 *LAPORAN REVISI / ITEM BELUM TERINPUT SOSMED*
-----------------------------------------
*No. AR / Faktur:* ${doc}
*Tanggal AR:* ${dateStr}
*Cabang:* ${cabang}
*Nama Customer:* ${custName}
*No. WhatsApp:* ${custWA}
*Barang Keep:* ${barangKeep}

*Daftar Item yang Belum Terinput Sosmed:*
${itemsText}

*Harusnya Diinput Kode Sosmed:*
👉 *${targetSosmed}*

*Catatan / Keterangan:*
${notes}
-----------------------------------------
_Dikirim via Dashboard Sosmed GadgetMart_`;
}

function updateWhatsAppMessagePreview() {
  const pre = document.getElementById('modalWAPreview');
  if (pre) {
    pre.innerText = getReportWhatsAppText();
  }
}

function sendReportToAkmalWhatsApp() {
  if (currentModalCheckedItems.size === 0) {
    alert("Pilih minimal 1 item yang belum terinput sosmed sebelum mengirim laporan!");
    switchModalSubTab(1);
    return;
  }

  const targetSosmed = document.getElementById('modalReportSosmedSelect').value;
  if (!targetSosmed) {
    alert("Pilih 'Harusnya Diinput Kode Sosmed Berapa' terlebih dahulu!");
    const el = document.getElementById('modalReportSosmedSelect');
    if (el && typeof el.focus === 'function') el.focus();
    return;
  }

  const message = getReportWhatsAppText();
  // Akmal's WhatsApp: +62 823-5771-2674 -> 6282357712674
  const akmalWA = '6282357712674';
  const url = `https://wa.me/${akmalWA}?text=${encodeURIComponent(message)}`;
  window.open(url, '_blank');
}

// ==================== TAB 5: TRACKING AR (AUDIT MISSING SOSMED) ====================
let rawAuditARList = [];
let filteredAuditARList = [];
let auditCurrentPage = 1;
const AUDIT_PAGE_SIZE = 50;

function parseKeepTimestampToEpoch(ts) {
  if (!ts) return 0;
  if (typeof ts === 'number') {
    return (ts - 25569) * 86400 * 1000;
  }
  if (ts instanceof Date) {
    return ts.getTime();
  }
  if (typeof ts === 'string') {
    const s = ts.trim();
    if (!s) return 0;
    const [datePart, timePart] = s.split(/\s+/);
    let hours = 0, minutes = 0, seconds = 0;
    if (timePart) {
      const tPieces = timePart.split(':');
      if (tPieces.length >= 2) {
        hours = parseInt(tPieces[0], 10) || 0;
        minutes = parseInt(tPieces[1], 10) || 0;
        seconds = parseInt(tPieces[2], 10) || 0;
      }
    }

    const dPieces = datePart.split(/[\/\-\.]/);
    if (dPieces.length === 3) {
      let y, m, d;
      if (dPieces[0].length === 4) {
        y = parseInt(dPieces[0], 10);
        m = parseInt(dPieces[1], 10) - 1;
        d = parseInt(dPieces[2], 10);
      } else {
        const p0 = parseInt(dPieces[0], 10);
        const p1 = parseInt(dPieces[1], 10);
        let p2 = parseInt(dPieces[2], 10);
        if (p2 < 100) p2 += 2000;

        if (p0 > 12) {
          d = p0;
          m = p1 - 1;
          y = p2;
        } else if (p1 > 12) {
          m = p0 - 1;
          d = p1;
          y = p2;
        } else {
          d = p0;
          m = p1 - 1;
          y = p2;
        }
      }
      return new Date(y, m, d, hours, minutes, seconds).getTime();
    }
  }
  return 0;
}

function parseDateToISO(dateVal) {
  if (!dateVal) return '';
  if (typeof dateVal === 'number') {
    if (typeof XLSX !== 'undefined' && XLSX.SSF && XLSX.SSF.parse_date_code) {
      const d = XLSX.SSF.parse_date_code(dateVal);
      if (d) {
        return `${d.y}-${String(d.m).padStart(2, '0')}-${String(d.d).padStart(2, '0')}`;
      }
    }
  }
  if (dateVal instanceof Date) {
    return `${dateVal.getFullYear()}-${String(dateVal.getMonth() + 1).padStart(2, '0')}-${String(dateVal.getDate()).padStart(2, '0')}`;
  }
  if (typeof dateVal === 'string') {
    const cleanStr = dateVal.trim().split(' ')[0].split('T')[0];
    const parts = cleanStr.split(/[\/\-\.]/);
    if (parts.length >= 3) {
      if (parts[0].length === 4) {
        return `${parts[0]}-${String(parts[1]).padStart(2, '0')}-${String(parts[2]).padStart(2, '0')}`;
      } else {
        let y = parts[2].trim();
        if (y.length === 2) y = '20' + y;
        const p0 = Number(parts[0].trim());
        const p1 = Number(parts[1].trim());
        if (p0 > 12) {
          return `${y}-${String(p1).padStart(2, '0')}-${String(p0).padStart(2, '0')}`;
        }
        if (p1 > 12) {
          return `${y}-${String(p0).padStart(2, '0')}-${String(p1).padStart(2, '0')}`;
        }
        return `${y}-${String(p1).padStart(2, '0')}-${String(p0).padStart(2, '0')}`;
      }
    }
  }
  return '';
}

function runARMissingSosmedAudit() {
  const pill = document.getElementById('arAuditStatusPill');
  if (pill) pill.innerHTML = '<span class="size-1.5 rounded-full bg-amber-500 animate-pulse inline-block mr-1"></span><span>Menganalisis...</span>';

  if (!rawCrosellingRows || rawCrosellingRows.length === 0 || !rawKeepRows || rawKeepRows.length === 0) {
    if (pill) pill.innerHTML = '<span class="size-1.5 rounded-full bg-rose-500 inline-block mr-1"></span><span class="text-rose-600">Data belum siap</span>';
    return;
  }

  // 1. Map phone -> Keep rows & Map reportAR -> Keep row
  const phoneToKeep = new Map();
  const phoneLast9ToKeep = new Map();
  const arDocToKeep = new Map();

  rawKeepRows.forEach((k, idx) => {
    k._gsheetsIndex = idx;
    const norm = normalizePhone(k['Nomor WA']);
    if (norm && norm.length >= 8) {
      if (!phoneToKeep.has(norm)) phoneToKeep.set(norm, []);
      phoneToKeep.get(norm).push(k);

      if (norm.length >= 9) {
        const last9 = norm.slice(-9);
        if (!phoneLast9ToKeep.has(last9)) phoneLast9ToKeep.set(last9, []);
        phoneLast9ToKeep.get(last9).push(k);
      }
    }

    const arRaw = String(k['REPORT AR'] || '').replace(/\D/g, '');
    if (arRaw) {
      if (!arDocToKeep.has(arRaw)) arDocToKeep.set(arRaw, []);
      arDocToKeep.get(arRaw).push(k);
    }
  });

  // 2. Group croselling by Document Number
  const docMap = new Map();
  const phoneToAR = new Map();
  rawCrosellingRows.forEach(r => {
    const doc = String(r['Document Number'] || '').trim();
    if (!doc) return;
    if (!docMap.has(doc)) docMap.set(doc, []);
    docMap.get(doc).push(r);

    const normHp = normalizePhone(r['No HP Customer']);
    if (normHp && normHp.length >= 8 && !phoneToAR.has(normHp)) {
      phoneToAR.set(normHp, doc);
    }
  });

  // 3. Match and audit
  rawAuditARList = [];
  docMap.forEach((items, doc) => {
    const rawHp = items[0]['No HP Customer'];
    const normHp = normalizePhone(rawHp);
    const cleanDoc = doc.replace(/\D/g, '');
    let matchedKeeps = [];
    let isVlookupMatch = false;

    if (normHp && phoneToKeep.has(normHp)) {
      matchedKeeps = phoneToKeep.get(normHp);
      isVlookupMatch = true;
    } else if (normHp && normHp.length >= 9 && phoneLast9ToKeep.has(normHp.slice(-9))) {
      matchedKeeps = phoneLast9ToKeep.get(normHp.slice(-9));
      isVlookupMatch = true;
    }

    // Direct match by REPORT AR document number
    if (matchedKeeps.length === 0 && cleanDoc && arDocToKeep.has(cleanDoc)) {
      matchedKeeps = arDocToKeep.get(cleanDoc);
      isVlookupMatch = false;
    }

    if (matchedKeeps.length > 0) {
      const bestKeep = pickBestKeep(matchedKeeps, items[0]['Posting Date']);
      let totalItems = items.length;
      let auditedItemsCount = 0;
      let sosmedItems = 0;
      let missingItems = 0;
      let missingTotalValue = 0;
      let totalDocValue = 0;

      items.forEach(it => {
        const lineTotal = Number(it['Harga Jual']) || 0;
        totalDocValue += lineTotal;

        const isExempt = isItemExemptFromSosmed(it);
        const hasSosmed = isItemInputSosmed(it);

        if (isExempt) {
          // TAS GADGETMART 25x25 tidak perlu diinput sosmed.
          // Jangan dianggap sebagai missing/wajib sosmed!
          if (hasSosmed) {
            sosmedItems++;
          }
          return;
        }

        auditedItemsCount++;
        if (hasSosmed) {
          sosmedItems++;
        } else {
          missingItems++;
          missingTotalValue += lineTotal;
        }
      });

      // Status AR:
      // Hijau (ALL_SOSMED): Sudah terinput semua (100% sosmed)
      // Orange (PARTIAL_MISSING): Terinput sebagian
      // Merah (ALL_MISSING): Tidak terinput sama sekali
      let arStatus = 'ALL_SOSMED';
      if (missingItems > 0) {
        arStatus = (sosmedItems > 0) ? 'PARTIAL_MISSING' : 'ALL_MISSING';
      } else {
        arStatus = 'ALL_SOSMED';
      }

      // Resolve VLOOKUP AR info
      let vlookupARDoc = isVlookupMatch ? doc : '-';
      let vlookupARDate = isVlookupMatch ? items[0]['Posting Date'] : null;
      let vlookupARCabang = isVlookupMatch ? items[0]['Cabang'] : '-';
      let vlookupARItems = isVlookupMatch ? items : [];

      if (!isVlookupMatch) {
        const keepNormWA = normalizePhone(bestKeep['Nomor WA']);
        if (keepNormWA && phoneToAR.has(keepNormWA)) {
          vlookupARDoc = phoneToAR.get(keepNormWA);
          if (docMap.has(vlookupARDoc)) {
            vlookupARDate = docMap.get(vlookupARDoc)[0]['Posting Date'];
            vlookupARCabang = docMap.get(vlookupARDoc)[0]['Cabang'];
            vlookupARItems = docMap.get(vlookupARDoc);
          }
        }
      }

      // Resolve REPORT AR info
      const repARRaw = String(bestKeep['REPORT AR'] || '').replace(/\D/g, '');
      let reportARDoc = repARRaw || (!isVlookupMatch ? doc : '-');
      let reportARDate = null;
      let reportARCabang = '-';
      let reportARItems = [];

      if (reportARDoc && reportARDoc !== '-' && docMap.has(reportARDoc)) {
        reportARDate = docMap.get(reportARDoc)[0]['Posting Date'];
        reportARCabang = docMap.get(reportARDoc)[0]['Cabang'];
        reportARItems = docMap.get(reportARDoc);
      } else if (!isVlookupMatch) {
        reportARDate = items[0]['Posting Date'];
        reportARCabang = items[0]['Cabang'];
        reportARItems = items;
      }

      // Parse ISO dates for filtering
      const vlookupARDateIso = parseDateToISO(vlookupARDate);
      const reportARDateIso = parseDateToISO(reportARDate);

      // Parse Keep Timestamp for sorting
      const keepTimestampEpoch = parseKeepTimestampToEpoch(bestKeep['Timestamp']);

      rawAuditARList.push({
        doc,
        postingDate: items[0]['Posting Date'],
        cabang: items[0]['Cabang'],
        totalItems,
        sosmedItems,
        missingItems,
        missingTotalValue,
        totalDocValue,
        status: arStatus,
        keep: bestKeep,
        keepGSheetsIndex: (bestKeep && typeof bestKeep._gsheetsIndex === 'number') ? bestKeep._gsheetsIndex : 9999999,
        items: items,
        vlookupARDoc,
        vlookupARDate,
        vlookupARCabang,
        vlookupARItems,
        vlookupARDateIso,
        reportARDoc,
        reportARDate,
        reportARCabang,
        reportARItems,
        reportARDateIso,
        keepTimestampEpoch
      });
    }
  });

  // Urutkan tanggal format keep dari yang terlama sampai terbaru (persis urutan baris Google Sheets dari atas ke bawah)
  rawAuditARList.sort((a, b) => {
    // 1. Urutkan berdasarkan index baris asli Google Sheets (baris terlama di atas, terbaru di bawah)
    const idxA = (typeof a.keepGSheetsIndex === 'number') ? a.keepGSheetsIndex : 9999999;
    const idxB = (typeof b.keepGSheetsIndex === 'number') ? b.keepGSheetsIndex : 9999999;
    if (idxA !== idxB) {
      return idxA - idxB;
    }
    // 2. Fallback berdasarkan timestamp epoch (terlama ke terbaru)
    return (a.keepTimestampEpoch || 0) - (b.keepTimestampEpoch || 0);
  });

  if (pill) {
    pill.innerHTML = `<span class="size-1.5 rounded-full bg-emerald-500 animate-pulse inline-block mr-1"></span><span>${rawAuditARList.length.toLocaleString('id-ID')} AR Ditemukan</span>`;
  }

  populateAuditSosmedDropdown();
  applyAuditColStyles();
  applyAuditFilters();
}

function populateAuditSosmedDropdown() {
  const select = document.getElementById('auditFilterSosmed');
  if (!select) return;

  const currentVal = select.value;
  const uniqueCodes = new Set();
  rawAuditARList.forEach(a => {
    const code = String(a.keep['Kode Sosmed'] || '').trim();
    if (code && code !== 'undefined') uniqueCodes.add(code);
  });

  const sorted = Array.from(uniqueCodes).sort();
  select.innerHTML = '<option value="ALL">Semua Kode Sosmed</option>' +
    sorted.map(c => `<option value="${c}">${c}</option>`).join('');

  if (currentVal && sorted.includes(currentVal)) {
    select.value = currentVal;
  }
}

function applyAuditFilters() {
  if (!rawAuditARList) return;

  const periodeEl = document.getElementById('auditFilterPeriode');
  const sosmedEl = document.getElementById('auditFilterSosmed');
  const tglVlookupEl = document.getElementById('auditFilterTanggalVlookup');
  const tglReportEl = document.getElementById('auditFilterTanggalReport');
  const statusEl = document.getElementById('auditFilterStatus');
  const searchEl = document.getElementById('auditSearchInput');
  let keyword = '';
  if (searchEl) {
    // Cegah browser autofill credential (seperti superadmin@gmail.com) mengotori pencarian dokumen AR
    const rawVal = String(searchEl.value || '').trim();
    if (rawVal.toLowerCase().includes('superadmin') || (rawVal.includes('@') && rawVal.includes('.com') && !window._userExplicitTypedAuditSearch)) {
      searchEl.value = '';
    }
    if (!searchEl._hasAuditTypeListener) {
      searchEl._hasAuditTypeListener = true;
      searchEl.addEventListener('input', function() {
        window._userExplicitTypedAuditSearch = true;
      });
    }
    keyword = (searchEl.value || '').trim().toLowerCase();
  }

  const periodeVal = periodeEl ? periodeEl.value : 'ALL';
  const sosmedVal = sosmedEl ? sosmedEl.value : 'ALL';
  const tanggalVlookupVal = tglVlookupEl ? tglVlookupEl.value : '';
  const tanggalReportVal = tglReportEl ? tglReportEl.value : '';
  const statusVal = statusEl ? statusEl.value : 'ALL';

  filteredAuditARList = rawAuditARList.filter(r => {
    // 1. Periode filter
    if (periodeVal !== 'ALL') {
      const p = String(r.keep['PERIODE'] || '').trim().toLowerCase();
      if (p !== periodeVal.toLowerCase()) return false;
    }

    // 2. Sosmed filter
    if (sosmedVal !== 'ALL') {
      const s = String(r.keep['Kode Sosmed'] || '').trim();
      if (s !== sosmedVal) return false;
    }

    // 3. Filter Tanggal Faktur AR (VLOOKUP)
    if (tanggalVlookupVal) {
      if (r.vlookupARDateIso !== tanggalVlookupVal) return false;
    }

    // 4. Filter Tanggal Faktur Report AR
    if (tanggalReportVal) {
      if (r.reportARDateIso !== tanggalReportVal) return false;
    }

    // 5. Status AR filter
    if (statusVal !== 'ALL') {
      if (statusVal === 'ANY_MISSING') {
        if (r.status !== 'PARTIAL_MISSING' && r.status !== 'ALL_MISSING') return false;
      } else if (r.status !== statusVal) {
        return false;
      }
    }

    // 6. Keyword search
    if (keyword) {
      const itemsText = r.items.map(it => it['Dscription'] || '').join(' ');
      const arRemarks = (r.items && r.items[0] && r.items[0]['Remarks']) || '';
      const combined = `${r.doc} ${r.vlookupARDoc || ''} ${r.reportARDoc || ''} ${r.keep['Nama'] || ''} ${r.keep['Nomor WA'] || ''} ${r.keep['Barang Keep'] || ''} ${r.keep['Catatan'] || ''} ${arRemarks} ${r.cabang || ''} ${itemsText}`.toLowerCase();
      if (!combined.includes(keyword)) return false;
    }

    return true;
  });

  // Calculate KPI counters (Hijau: Sudah Terinput, Orange: Sebagian, Merah: Tidak Terinput)
  let allSosmedCount = 0;
  let partialMissingCount = 0;
  let allMissingCount = 0;
  let totalPotensiRp = 0;

  filteredAuditARList.forEach(r => {
    if (r.status === 'ALL_SOSMED') allSosmedCount++;
    else if (r.status === 'PARTIAL_MISSING') partialMissingCount++;
    else if (r.status === 'ALL_MISSING') allMissingCount++;
    totalPotensiRp += (r.missingTotalValue || 0);
  });

  const totalEl = document.getElementById('auditTotalCount');
  const allSosmedEl = document.getElementById('auditAllSosmedCount');
  const partialEl = document.getElementById('auditPartialMissingCount');
  const allMissingEl = document.getElementById('auditAllMissingCount');
  const potensiEl = document.getElementById('auditTotalPotensiRp');

  if (totalEl) totalEl.innerText = filteredAuditARList.length.toLocaleString('id-ID');
  if (allSosmedEl) allSosmedEl.innerText = allSosmedCount.toLocaleString('id-ID');
  if (partialEl) partialEl.innerText = partialMissingCount.toLocaleString('id-ID');
  if (allMissingEl) allMissingEl.innerText = allMissingCount.toLocaleString('id-ID');
  if (potensiEl) potensiEl.innerText = formatRupiah(totalPotensiRp);

  let activeAuditCount = 0;
  if (periodeEl && periodeEl.value !== 'ALL') activeAuditCount++;
  if (sosmedEl && sosmedEl.value !== 'ALL') activeAuditCount++;
  if (tglVlookupEl && tglVlookupEl.value) activeAuditCount++;
  if (tglReportEl && tglReportEl.value) activeAuditCount++;
  if (statusEl && statusEl.value !== 'ALL') activeAuditCount++;
  if (searchEl && searchEl.value.trim()) activeAuditCount++;
  const badgeAudit = document.getElementById('auditFilterActiveCount');
  if (badgeAudit) badgeAudit.innerText = activeAuditCount;

  auditCurrentPage = 1;
  renderAuditPage();
}

function resetAuditFilters() {
  const periodeEl = document.getElementById('auditFilterPeriode');
  const sosmedEl = document.getElementById('auditFilterSosmed');
  const tglVlookupEl = document.getElementById('auditFilterTanggalVlookup');
  const tglReportEl = document.getElementById('auditFilterTanggalReport');
  const statusEl = document.getElementById('auditFilterStatus');
  const searchEl = document.getElementById('auditSearchInput');

  if (periodeEl) {
    periodeEl.value = periodeEl.options.length > 1 ? periodeEl.options[1].value : 'ALL';
  }
  if (sosmedEl) sosmedEl.value = 'ALL';
  if (tglVlookupEl) tglVlookupEl.value = '';
  if (tglReportEl) tglReportEl.value = '';
  if (statusEl) statusEl.value = 'ALL';
  if (searchEl) searchEl.value = '';

  applyAuditFilters();
}

function changeAuditPage(delta) {
  const maxPage = Math.max(1, Math.ceil(filteredAuditARList.length / AUDIT_PAGE_SIZE));
  const newPage = auditCurrentPage + delta;
  if (newPage >= 1 && newPage <= maxPage) {
    auditCurrentPage = newPage;
    renderAuditPage();
  }
}

// ==========================================================================
// STATUS KEEP (GOOGLE SHEETS LIVE UPDATE ENGINE)
// ==========================================================================
const KEEP_STATUS_OPTIONS = [
  { value: '', label: '- Kosong -' },
  { value: 'WIN', label: 'WIN' },
  { value: 'NEED TO CHECK', label: 'NEED TO CHECK' },
  { value: 'LOSE', label: 'LOSE' },
  { value: 'BELUM DIINPUT', label: 'BELUM DIINPUT' },
  { value: 'DOUBLE KEEP', label: 'DOUBLE KEEP' },
  { value: 'ON PROGRESS LOW', label: 'ON PROGRESS LOW' },
  { value: 'ON PROGRESS MEDIUM', label: 'ON PROGRESS MEDIUM' },
  { value: 'ON PROGRESS HOT', label: 'ON PROGRESS HOT' },
  { value: 'TAKE OUT', label: 'TAKE OUT' }
];

function getKeepStatusClass(status) {
  const s = String(status || '').trim().toUpperCase();
  if (!s || s === '-' || s === 'KOSONG') return 'status-empty';
  if (s === 'WIN') return 'status-win';
  if (s === 'NEED TO CHECK') return 'status-need-to-check';
  if (s === 'LOSE') return 'status-lose';
  if (s === 'BELUM DIINPUT' || s === 'BELUM INPUT') return 'status-belum-diinput';
  if (s === 'DOUBLE KEEP') return 'status-double-keep';
  if (s === 'ON PROGRESS LOW') return 'status-on-progress-low';
  if (s === 'ON PROGRESS MEDIUM') return 'status-on-progress-medium';
  if (s === 'ON PROGRESS HOT') return 'status-on-progress-hot';
  if (s === 'TAKE OUT') return 'status-take-out';
  return 'status-empty';
}

function getAuditRowClassByKeepStatus(keepStatus, arStatus) {
  const s = String(keepStatus || '').trim().toUpperCase();
  if (s === 'WIN') return 'audit-row-win';
  if (s === 'NEED TO CHECK') return 'audit-row-need-to-check';
  if (s === 'LOSE') return 'audit-row-lose';
  if (s === 'BELUM DIINPUT' || s === 'BELUM INPUT') return 'audit-row-belum-diinput';
  if (s === 'DOUBLE KEEP') return 'audit-row-double-keep';
  if (s === 'ON PROGRESS LOW') return 'audit-row-on-progress-low';
  if (s === 'ON PROGRESS MEDIUM') return 'audit-row-on-progress-medium';
  if (s === 'ON PROGRESS HOT') return 'audit-row-on-progress-hot';
  if (s === 'TAKE OUT') return 'audit-row-take-out';

  // Jika status keep tidak ada / kosong: gunakan indikator outline sosmed AR
  if (arStatus === 'ALL_SOSMED') return 'audit-row-sosmed';
  if (arStatus === 'PARTIAL_MISSING') return 'audit-row-partial';
  return 'audit-row-missing';
}

async function updateKeepStatusInGoogleSheets(rawWA, newStatus, keepId = null) {
  const normWA = String(rawWA || '').replace(/\D/g, '');
  if (!normWA && !keepId) throw new Error('Nomor WhatsApp atau ID tidak valid untuk update status.');

  // Langsung simpan ke Database SQL DCMS secara realtime
  const res = await fetch('/api/update-keep-status', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      id: keepId,
      nomorWA: normWA,
      status: newStatus
    }),
    signal: AbortSignal.timeout ? AbortSignal.timeout(8000) : undefined
  });

  if (res.ok) {
    const result = await res.json();
    if (result && result.success) {
      return result;
    }
    throw new Error((result && result.message) || 'Gagal menyimpan status ke database.');
  }

  throw new Error(`HTTP Error ${res.status}: Gagal menyimpan status ke server database.`);
}

// Antrean update status Database DCMS di background (non-blocking)
const pendingKeepStatusUpdates = new Map();

async function triggerBackgroundKeepStatusSync(rawWA, newVal, oldVal, onRollback, keepId = null) {
  const normWA = String(rawWA || '').replace(/\D/g, '');
  if (!normWA && !keepId) return;

  const syncKey = keepId ? `id_${keepId}` : normWA;
  pendingKeepStatusUpdates.set(syncKey, newVal);

  try {
    await updateKeepStatusInGoogleSheets(rawWA, newVal, keepId);
    pendingKeepStatusUpdates.delete(syncKey);
  } catch (err) {
    console.error('Realtime update status keep gagal:', err);
    if (pendingKeepStatusUpdates.get(syncKey) === newVal) {
      pendingKeepStatusUpdates.delete(syncKey);
      if (typeof onRollback === 'function') {
        onRollback(err);
      }
    }
  }
}

async function updateReportARInGoogleSheets(rawWA, arDoc, keepId = null) {
  const normWA = String(rawWA || '').replace(/\D/g, '');
  if (!normWA && !keepId) throw new Error('Nomor WhatsApp atau ID tidak valid untuk update Report AR.');

  // Langsung simpan ke Database SQL DCMS secara realtime
  const res = await fetch('/api/update-report-ar', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      id: keepId,
      nomorWA: normWA,
      arDoc: arDoc
    }),
    signal: AbortSignal.timeout ? AbortSignal.timeout(8000) : undefined
  });

  if (res.ok) {
    const result = await res.json();
    if (result && result.success) {
      return result;
    }
    throw new Error((result && result.message) || 'Gagal menyimpan nomor AR ke database.');
  }

  throw new Error(`HTTP Error ${res.status}: Gagal menyimpan nomor AR ke server database.`);
}

// Antrean update REPORT AR Database DCMS di background (non-blocking)
async function triggerBackgroundReportARSync(rawWA, newAR, oldAR, onRollback, keepId = null) {
  const normWA = String(rawWA || '').replace(/\D/g, '');
  if (!normWA && !keepId) return;

  try {
    const result = await updateReportARInGoogleSheets(rawWA, newAR, keepId);
    if (result && result.omzetAR !== undefined && !window.IS_GUEST && Array.isArray(rawKeepRows)) {
      const nextOmzet = (result.omzetAR !== null && result.omzetAR !== undefined) ? Number(result.omzetAR) : null;
      rawKeepRows.forEach(k => {
        if (keepId !== null && keepId !== undefined ? String(k.id) === String(keepId) : (String(k['Nomor WA'] || '').replace(/\D/g, '') === normWA)) {
          k['Omset AR'] = nextOmzet;
        }
      });
      if (typeof applyKeepFilters === 'function') applyKeepFilters();
      if (typeof applyMarketplaceFilters === 'function') applyMarketplaceFilters();
      if (typeof loadKeepMonthlyProgressChart === 'function') loadKeepMonthlyProgressChart();
    }
  } catch (err) {
    console.error('Realtime update Report AR gagal:', err);
    if (typeof onRollback === 'function') {
      onRollback(err);
    }
  }
}


function handleTableKeepStatusChange(selectEl, rawWA, auditRowIdx) {
  if (!selectEl) return;
  const oldVal = selectEl.getAttribute('data-prev') || selectEl.value;
  const newVal = selectEl.value;
  if (newVal === oldVal) return;

  const originalClass = selectEl.className;
  const tr = selectEl.closest('tr');
  const arObj = filteredAuditARList[auditRowIdx];
  const arSt = arObj ? arObj.status : '';
  const originalRowClass = tr ? tr.className : '';

  // 1. OPTIMISTIC UI UPDATE (0ms) - Seketika ubah dropdown & warna blok baris tabel tanpa freeze
  selectEl.setAttribute('data-prev', newVal);
  selectEl.className = `select-status-keep ${getKeepStatusClass(newVal)}`;
  if (tr) {
    tr.className = getAuditRowClassByKeepStatus(newVal, arSt);
  }

  // 2. Perbarui state memori seketika (0ms) — hanya untuk baris Keep yang bersangkutan (by ID)
  const targetKeep = (filteredAuditARList[auditRowIdx] && filteredAuditARList[auditRowIdx].keep) ? filteredAuditARList[auditRowIdx].keep : null;
  const keepId = targetKeep ? (targetKeep.id ?? null) : null;
  if (targetKeep) {
    targetKeep['Status'] = newVal;
  }
  const cleanWA = String(rawWA).replace(/\D/g, '');
  if (typeof rawKeepRows !== 'undefined' && Array.isArray(rawKeepRows)) {
    rawKeepRows.forEach(k => {
      if (keepId !== null ? String(k.id) === String(keepId) : (k === targetKeep)) {
        k['Status'] = newVal;
      }
    });
  }
  if (typeof rawAuditARList !== 'undefined' && Array.isArray(rawAuditARList)) {
    rawAuditARList.forEach(a => {
      if (a.keep && (keepId !== null ? String(a.keep.id) === String(keepId) : (a.keep === targetKeep))) {
        a.keep['Status'] = newVal;
      }
    });
  }

  const toastLabel = newVal ? `ke "${newVal}"` : 'dikosongkan';
  showSaveToast(`⚡ Status keep WA ${formatPhoneDisplay(rawWA)} diubah ${toastLabel}! (Tersimpan di background)`);

  // 3. Kirim ke Database DCMS di background (Rollback otomatis jika gagal)
  triggerBackgroundKeepStatusSync(rawWA, newVal, oldVal, (err) => {
    alert(`⚠️ Gagal menyimpan status ke database:\n${err.message}\nStatus dikembalikan ke sebelumnya.`);
    selectEl.value = oldVal;
    selectEl.setAttribute('data-prev', oldVal);
    selectEl.className = originalClass;
    if (tr) tr.className = originalRowClass;
    if (targetKeep) {
      targetKeep['Status'] = oldVal;
    }
    if (typeof rawKeepRows !== 'undefined' && Array.isArray(rawKeepRows)) {
      rawKeepRows.forEach(k => {
        if (keepId !== null ? String(k.id) === String(keepId) : (k === targetKeep)) {
          k['Status'] = oldVal;
        }
      });
    }
  }, keepId);
}

function handleModalKeepStatusChange(selectEl, rawWA) {
  if (!selectEl) return;
  const oldVal = selectEl.getAttribute('data-prev') || selectEl.value;
  const newVal = selectEl.value;
  if (newVal === oldVal) return;

  const originalClass = selectEl.className;

  // 1. OPTIMISTIC UI UPDATE (0ms)
  selectEl.setAttribute('data-prev', newVal);
  selectEl.className = `select-status-keep ${getKeepStatusClass(newVal)}`;

  const keepId = currentModalKeep ? (currentModalKeep.id ?? null) : null;
  if (currentModalKeep) {
    currentModalKeep['Status'] = newVal;
  }
  const cleanWA = String(rawWA).replace(/\D/g, '');
  if (typeof rawAuditARList !== 'undefined' && Array.isArray(rawAuditARList)) {
    rawAuditARList.forEach(a => {
      if (a.keep && (keepId !== null ? String(a.keep.id) === String(keepId) : (a.keep === currentModalKeep))) {
        a.keep['Status'] = newVal;
      }
    });
  }
  if (typeof rawKeepRows !== 'undefined' && Array.isArray(rawKeepRows)) {
    rawKeepRows.forEach(k => {
      if (keepId !== null ? String(k.id) === String(keepId) : (k === currentModalKeep)) {
        k['Status'] = newVal;
      }
    });
  }

  showSaveToast(`⚡ Status keep WA ${formatPhoneDisplay(rawWA)} diubah ke "${newVal}"! (Tersimpan di background)`);
  if (typeof renderAuditPage === 'function') {
    renderAuditPage();
  }

  // 2. Kirim ke Database DCMS di background
  triggerBackgroundKeepStatusSync(rawWA, newVal, oldVal, (err) => {
    alert(`⚠️ Gagal menyimpan status ke database:\n${err.message}\nStatus dikembalikan ke sebelumnya.`);
    selectEl.value = oldVal;
    selectEl.setAttribute('data-prev', oldVal);
    selectEl.className = originalClass;
    if (currentModalKeep) {
      currentModalKeep['Status'] = oldVal;
    }
    if (typeof rawKeepRows !== 'undefined' && Array.isArray(rawKeepRows)) {
      rawKeepRows.forEach(k => {
        if (keepId !== null ? String(k.id) === String(keepId) : (k === currentModalKeep)) {
          k['Status'] = oldVal;
        }
      });
    }
    if (typeof renderAuditPage === 'function') {
      renderAuditPage();
    }
  }, keepId);
}

// ==========================================================================
// INLINE AR INPUT & EDIT ENGINE (TAB AUDIT AR & TAB FORMAT KEEP)
// ==========================================================================
function startEditAuditReportAR(containerEl, rawWA, auditRowIdx) {
  if (!containerEl) return;
  const currentAR = containerEl.getAttribute('data-current-ar') || '';
  
  containerEl.innerHTML = `
    <input type="text" class="input-inline-ar" value="${currentAR}" 
      placeholder="No. AR..." 
      onkeydown="if(event.key==='Enter') saveInlineAuditReportAR(this, '${rawWA}', ${auditRowIdx}); else if(event.key==='Escape') cancelInlineAuditReportAR(this, '${currentAR}', ${auditRowIdx});"
      onblur="saveInlineAuditReportAR(this, '${rawWA}', ${auditRowIdx})"
    />
  `;
  const input = containerEl.querySelector('input');
  if (input) {
    input.focus();
    input.select();
  }
}

function saveInlineAuditReportAR(inputEl, rawWA, auditRowIdx) {
  const container = inputEl.parentElement;
  if (!container) return;
  const oldAR = container.getAttribute('data-current-ar') || '';
  const newAR = inputEl.value.trim().replace(/\D/g, '');

  if (newAR === oldAR) {
    cancelInlineAuditReportAR(inputEl, oldAR, auditRowIdx);
    return;
  }

  // 1. Optimistic Update Local Memory (0ms) — hanya baris Keep terkait (by ID)
  const cleanWA = String(rawWA).replace(/\D/g, '');
  const targetKeep = filteredAuditARList[auditRowIdx] ? filteredAuditARList[auditRowIdx].keep : null;
  const keepId = targetKeep ? (targetKeep.id ?? null) : null;
  if (filteredAuditARList[auditRowIdx]) {
    filteredAuditARList[auditRowIdx].reportARDoc = newAR;
    if (targetKeep) {
      targetKeep['REPORT AR'] = newAR;
    }
    if (newAR && typeof docMap !== 'undefined' && docMap.has(newAR)) {
      filteredAuditARList[auditRowIdx].reportARItems = docMap.get(newAR);
      filteredAuditARList[auditRowIdx].reportARDate = filteredAuditARList[auditRowIdx].reportARItems[0]['Posting Date'];
      filteredAuditARList[auditRowIdx].reportARCabang = filteredAuditARList[auditRowIdx].reportARItems[0]['Cabang'];
    }
  }

  if (typeof rawKeepRows !== 'undefined' && Array.isArray(rawKeepRows)) {
    rawKeepRows.forEach(k => {
      if (keepId !== null ? String(k.id) === String(keepId) : (k === targetKeep)) {
        k['REPORT AR'] = newAR;
      }
    });
  }

  // 2. Render ulang baris seketika agar status badge langsung update (0ms)
  renderAuditPage();

  // 3. Simpan ke Database DCMS di background (non-blocking)
  triggerBackgroundReportARSync(rawWA, newAR, oldAR, () => {
    // Rollback jika error
    if (filteredAuditARList[auditRowIdx]) {
      filteredAuditARList[auditRowIdx].reportARDoc = oldAR;
      if (targetKeep) {
        targetKeep['REPORT AR'] = oldAR;
      }
    }
    if (typeof rawKeepRows !== 'undefined' && Array.isArray(rawKeepRows)) {
      rawKeepRows.forEach(k => {
        if (keepId !== null ? String(k.id) === String(keepId) : (k === targetKeep)) {
          k['REPORT AR'] = oldAR;
        }
      });
    }
    renderAuditPage();
  }, keepId);
}

function cancelInlineAuditReportAR(inputEl, oldAR, auditRowIdx) {
  renderAuditPage();
}

function startEditKeepReportAR(containerEl, rawWA, keepRowIdx) {
  if (!containerEl) return;
  const currentAR = containerEl.getAttribute('data-current-ar') || '';
  
  containerEl.innerHTML = `
    <input type="text" class="input-inline-ar" value="${currentAR}" 
      placeholder="No. AR..." 
      onkeydown="if(event.key==='Enter') saveInlineKeepReportAR(this, '${rawWA}', ${keepRowIdx}); else if(event.key==='Escape') cancelInlineKeepReportAR(this, '${currentAR}', ${keepRowIdx});"
      onblur="saveInlineKeepReportAR(this, '${rawWA}', ${keepRowIdx})"
    />
  `;
  const input = containerEl.querySelector('input');
  if (input) {
    input.focus();
    input.select();
  }
}

function saveInlineKeepReportAR(inputEl, rawWA, keepRowIdx) {
  const container = inputEl.parentElement;
  if (!container) return;
  const oldAR = container.getAttribute('data-current-ar') || '';
  const newAR = inputEl.value.trim().replace(/\D/g, '');

  if (newAR === oldAR) {
    cancelInlineKeepReportAR(inputEl, oldAR, keepRowIdx);
    return;
  }

  // 1. Optimistic Update Local Memory (0ms)
  const cleanWA = String(rawWA).replace(/\D/g, '');
  const targetRow = resolveKeepRowRef(keepRowIdx);
  const oldStatus = targetRow ? (targetRow['Status'] || '') : '';
  if (targetRow) {
    targetRow['REPORT AR'] = newAR;
    if (hasValidReportAR(targetRow)) {
      targetRow['Status'] = resolveEffectiveKeepStatus(targetRow);
    }
  }

  if (typeof rawKeepRows !== 'undefined' && Array.isArray(rawKeepRows)) {
    rawKeepRows.forEach(k => {
      if (targetRow && targetRow.id !== null && targetRow.id !== undefined ? String(k.id) === String(targetRow.id) : (k === targetRow)) {
        k['REPORT AR'] = newAR;
        if (hasValidReportAR(k)) {
          k['Status'] = resolveEffectiveKeepStatus(k);
        }
      }
    });
  }

  if (typeof rawAuditARList !== 'undefined' && Array.isArray(rawAuditARList)) {
    rawAuditARList.forEach(a => {
      if (a.keep && (targetRow && targetRow.id !== null && targetRow.id !== undefined ? String(a.keep.id) === String(targetRow.id) : (a.keep === targetRow))) {
        a.reportARDoc = newAR;
        a.keep['REPORT AR'] = newAR;
        if (hasValidReportAR(a.keep)) {
          a.keep['Status'] = resolveEffectiveKeepStatus(a.keep);
        }
        if (newAR && typeof docMap !== 'undefined' && docMap.has(newAR)) {
          a.reportARItems = docMap.get(newAR);
          a.reportARDate = a.reportARItems[0]['Posting Date'];
          a.reportARCabang = a.reportARItems[0]['Cabang'];
        }
      }
    });
  }

  // 2. Render ulang halaman Format Keep (0ms)
  rerenderAllKeepTables();

  // 3. Simpan ke Google Sheets di background (non-blocking)
  triggerBackgroundReportARSync(rawWA, newAR, oldAR, () => {
    if (targetRow) {
      targetRow['REPORT AR'] = oldAR;
      targetRow['Status'] = oldStatus;
    }
    rerenderAllKeepTables();
  }, targetRow ? targetRow.id : null);
}

function cancelInlineKeepReportAR(inputEl, oldAR, keepRowIdx) {
  renderKeepPage();
}

// Helper mandiri untuk menghitung badge status dokumen faktur
function getDocBadgeInfo(docItems) {
  if (!docItems || docItems.length === 0) {
    return { badgeClass: 'badge-status-ink', badgeIcon: '❓', statusLabel: 'Data Item Faktur Tidak Ditemukan' };
  }
  let sosmedCount = 0;
  let missingCount = 0;
  docItems.forEach(it => {
    const isExempt = isItemExemptFromSosmed(it);
    const hasSosmed = isItemInputSosmed(it);
    if (isExempt) {
      if (hasSosmed) sosmedCount++;
      return;
    }
    if (hasSosmed) sosmedCount++;
    else missingCount++;
  });

  if (missingCount === 0) {
    return { badgeClass: 'badge-status-green', badgeIcon: '✅', statusLabel: 'Sudah Terinput Semua (100% Sosmed)' };
  } else if (sosmedCount > 0) {
    return { badgeClass: 'badge-status-orange', badgeIcon: '⚠️', statusLabel: 'Terinput Sebagian' };
  } else {
    return { badgeClass: 'badge-status-red', badgeIcon: '❌', statusLabel: 'Tidak Terinput Sosmed Sama Sekali' };
  }
}

function renderAuditPage() {
  const tbody = document.getElementById('auditTableBody');
  if (!tbody) return;
  tbody.innerHTML = '';

  const total = filteredAuditARList.length;
  const maxPage = Math.max(1, Math.ceil(total / AUDIT_PAGE_SIZE));
  const startIdx = (auditCurrentPage - 1) * AUDIT_PAGE_SIZE;
  const endIdx = Math.min(startIdx + AUDIT_PAGE_SIZE, total);
  const pageRows = filteredAuditARList.slice(startIdx, endIdx);

  // Pagination info
  const paginationInfoEl = document.getElementById('auditPaginationInfo');
  if (paginationInfoEl) {
    paginationInfoEl.innerText = total > 0
      ? `Menampilkan ${startIdx + 1} - ${endIdx} dari total ${total.toLocaleString('id-ID')} Dokumen AR`
      : 'Tidak ada dokumen AR yang sesuai filter';
  }
  const curPageTextEl = document.getElementById('auditCurrentPageText');
  if (curPageTextEl) curPageTextEl.innerText = `Halaman ${auditCurrentPage} / ${maxPage}`;
  const btnPrev = document.getElementById('btnAuditPrev');
  if (btnPrev) btnPrev.disabled = auditCurrentPage <= 1;
  const btnNext = document.getElementById('btnAuditNext');
  if (btnNext) btnNext.disabled = auditCurrentPage >= maxPage;

  if (pageRows.length === 0) {
    tbody.innerHTML = `<tr><td colspan="12" class="text-center py-8 text-slate-400 text-xs font-medium">Tidak ada data tracking AR yang sesuai filter.</td></tr>`;
    return;
  }

  pageRows.forEach((r, i) => {
    const globalIdx = startIdx + i + 1;
    const auditRowIdx = startIdx + i;
    const keepObj = r.keep || {};
    const rawWA = String(keepObj['Nomor WA'] || '').replace(/\D/g, '');
    const normWA = normalizePhone(rawWA);
    const displayWA = formatPhoneDisplay(rawWA);
    const custName = keepObj['Nama'] || '-';
    const initials = getCustomerInitials(custName);

    const custHtml = `
      <div class="customer-cell-flex">
        <div class="avatar-circle-sm" title="${custName}">${initials}</div>
        <div class="customer-info-box">
          <span class="customer-name-bold">${custName}</span>
          ${(normWA && normWA.length >= 8) ? `
            <a href="https://wa.me/${normWA}" target="_blank" class="customer-phone-sub" title="Hubungi customer di WhatsApp">
              ${displayWA}
            </a>
          ` : `<span class="customer-phone-sub">${displayWA || '-'}</span>`}
        </div>
      </div>
    `;

    // Notes HTML
    const keepCatatan = String(keepObj['Catatan'] || '').trim();
    const arRemarks = String((r.items && r.items[0] && r.items[0]['Remarks']) || '').trim();

    let catatanHtml = '<span class="text-slate-400">-</span>';
    if (keepCatatan && arRemarks && keepCatatan.toLowerCase() !== arRemarks.toLowerCase() && keepCatatan !== '-' && arRemarks !== '-') {
      catatanHtml = `
        <div class="text-[11px] leading-tight text-slate-800 break-words">${keepCatatan}</div>
        <div class="text-[10px] text-slate-400 mt-1 break-words italic">Kasir: ${arRemarks}</div>
      `;
    } else if (keepCatatan && keepCatatan !== '-') {
      catatanHtml = `<div class="text-[11px] leading-tight text-slate-800 break-words">${keepCatatan}</div>`;
    } else if (arRemarks && arRemarks !== '-') {
      catatanHtml = `<div class="text-[10px] leading-tight text-slate-400 break-words italic">Kasir: ${arRemarks}</div>`;
    }

    // Status Keep Dropdown
    const rawStatus = keepObj['Status'];
    const currentStatus = (rawStatus && String(rawStatus).trim() !== '-') ? String(rawStatus).trim().toUpperCase() : '';
    const statusSelectClass = getKeepStatusClass(currentStatus);

    let statusOptionsHtml = '';
    if (currentStatus && !KEEP_STATUS_OPTIONS.some(o => o.value.toUpperCase() === currentStatus)) {
      statusOptionsHtml += `<option value="${currentStatus}" selected>${currentStatus}</option>`;
    }
    KEEP_STATUS_OPTIONS.forEach(opt => {
      const isSel = (opt.value.toUpperCase() === currentStatus);
      statusOptionsHtml += `<option value="${opt.value}" ${isSel ? 'selected' : ''}>${opt.label}</option>`;
    });

    const statusDropdownHtml = (rawWA && rawWA.length >= 8) ? `
      <select class="select-status-keep ${statusSelectClass}" data-prev="${currentStatus}" onchange="handleTableKeepStatusChange(this, '${rawWA}', ${auditRowIdx})" title="Klik untuk mengubah status follow-up customer ini (otomatis tersimpan ke Google Sheets)">
        ${statusOptionsHtml}
      </select>
    ` : `<span class="kpi-badge badge-ink">-</span>`;

    // Evaluasi Badge Masing-Masing Dokumen Secara Mandiri (Akurat 100%)
    const repBadge = getDocBadgeInfo(r.reportARItems && r.reportARItems.length > 0 ? r.reportARItems : (r.reportARDoc === r.doc ? r.items : []));
    const vlookBadge = getDocBadgeInfo(r.vlookupARItems && r.vlookupARItems.length > 0 ? r.vlookupARItems : (r.vlookupARDoc === r.doc ? r.items : []));

    // Status Warna Baris Tabel
    const effectiveStatus = (r.reportARDoc && r.reportARDoc !== '-') ? repBadge.statusLabel : r.status;
    const rowStatusClass = getAuditRowClassByKeepStatus(currentStatus, effectiveStatus);

    // Report AR cell (Dengan Fitur Input & Edit Cepat)
    const reportARDocDisplay = (r.reportARDoc && r.reportARDoc !== '-')
      ? `<div class="cell-report-ar-wrapper" data-wa="${rawWA}" data-audit-idx="${auditRowIdx}" data-current-ar="${r.reportARDoc}">
           <span class="badge-status-link ${repBadge.badgeClass}" onclick="openARDetailModal('${r.reportARDoc}', filteredAuditARList[${auditRowIdx}].keep, 'REPORT AR')" title="Status: ${repBadge.statusLabel}. Klik untuk cek detail Dokumen Report AR">
             <span>${repBadge.badgeIcon}</span> ${r.reportARDoc}
           </span>
           <button type="button" class="btn-edit-inline-ar" onclick="event.stopPropagation(); startEditAuditReportAR(this.parentElement, '${rawWA}', ${auditRowIdx})" title="Ubah nomor AR">
             <svg class="size-3 text-slate-400 hover:text-blue-600 transition" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg>
           </button>
         </div>`
      : `<div class="cell-report-ar-wrapper" data-wa="${rawWA}" data-audit-idx="${auditRowIdx}" data-current-ar="">
           <button type="button" class="btn-input-new-ar" onclick="startEditAuditReportAR(this.parentElement, '${rawWA}', ${auditRowIdx})" title="Klik untuk menginput nomor AR">+ Input AR</button>
         </div>`;

    const reportARDateDisplay = r.reportARDate
      ? `<div class="font-semibold text-slate-800 text-[11px] tabular-nums whitespace-nowrap">${formatCrosellingDate(r.reportARDate)}</div>
         ${r.reportARCabang ? `<div class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mt-0.5">${r.reportARCabang}</div>` : ''}`
      : '<span class="text-slate-400">-</span>';

    // Vlookup AR cell
    const vlookupARDocDisplay = (r.vlookupARDoc && r.vlookupARDoc !== '-')
      ? `<span class="badge-status-link ${vlookBadge.badgeClass}" onclick="openARDetailModal('${r.vlookupARDoc}', filteredAuditARList[${auditRowIdx}].keep, 'AR VLOOKUP')" title="Status: ${vlookBadge.statusLabel}. Klik untuk cek detail Dokumen AR VLOOKUP"><span>${vlookBadge.badgeIcon}</span> ${r.vlookupARDoc}</span>`
      : '<span class="text-slate-400">-</span>';

    const vlookupARDateDisplay = r.vlookupARDate
      ? `<div class="font-semibold text-slate-800 text-[11px] tabular-nums whitespace-nowrap">${formatCrosellingDate(r.vlookupARDate)}</div>
         ${r.vlookupARCabang ? `<div class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mt-0.5">${r.vlookupARCabang}</div>` : ''}`
      : '<span class="text-slate-400">-</span>';

    const tr = document.createElement('tr');
    tr.className = rowStatusClass;
    if (currentStatus === 'LOSE' || currentStatus === 'TAKE OUT') {
      tr.classList.add('row-lose-tint');
    }
    tr.innerHTML = `
      <td class="audit-col-no" style="text-align: center;"><span class="text-xs font-semibold text-slate-400">${globalIdx}</span></td>
      <td class="audit-col-keep-date" style="text-align: center;"><span class="font-semibold text-slate-800 text-xs whitespace-nowrap">${formatKeepDisplayDate(keepObj['Timestamp'])}</span></td>
      <td class="audit-col-cust text-left">${custHtml}</td>
      <td class="audit-col-sosmed" style="text-align: center;">
        <span class="badge-sosmed-pill">${keepObj['Kode Sosmed'] || '-'}</span>
      </td>
      <td class="audit-col-keep text-left"><div class="font-bold text-slate-800 text-xs leading-snug break-words">${keepObj['Barang Keep'] || '-'}</div></td>
      <td class="audit-col-notes text-left">${catatanHtml}</td>
      <td class="audit-col-status-keep" style="text-align: center;">${statusDropdownHtml}</td>
      <td class="audit-col-report-ar" style="text-align: center;">${reportARDocDisplay}</td>
      <td class="audit-col-report-date" style="text-align: center;">${reportARDateDisplay}</td>
      <td class="audit-col-vlookup-ar" style="text-align: center;">${vlookupARDocDisplay}</td>
      <td class="audit-col-vlookup-date" style="text-align: center;">${vlookupARDateDisplay}</td>
    `;
    tbody.appendChild(tr);
  });
}


function openARDetailModalFromAudit(auditIndex) {
  const auditItem = filteredAuditARList[auditIndex];
  if (!auditItem) return;
  openARDetailModal(auditItem.doc, auditItem.keep);
}

// ==========================================================================
// COLUMN HIDING ENGINE (TAMPILKAN / SEMBUNYIKAN KOLOM TRACKING AR)
// ==========================================================================
let auditHiddenCols = new Set(JSON.parse(localStorage.getItem('audit_hidden_cols') || '[]'));

function applyAuditColStyles() {
  let styleEl = document.getElementById('auditDynamicColStyles');
  if (!styleEl) {
    styleEl = document.createElement('style');
    styleEl.id = 'auditDynamicColStyles';
    document.head.appendChild(styleEl);
  }
  const rules = Array.from(auditHiddenCols).map(col => `.${col} { display: none !important; }`).join('\n');
  styleEl.textContent = rules;

  const menu = document.getElementById('auditColDropdownMenu');
  if (menu) {
    const checkboxes = menu.querySelectorAll('input[type="checkbox"]');
    checkboxes.forEach(cb => {
      const col = cb.getAttribute('data-col');
      if (col) {
        cb.checked = !auditHiddenCols.has(col);
      }
    });
  }
}

function toggleAuditColumn(colClass, isVisible) {
  if (isVisible) {
    auditHiddenCols.delete(colClass);
  } else {
    auditHiddenCols.add(colClass);
  }
  localStorage.setItem('audit_hidden_cols', JSON.stringify(Array.from(auditHiddenCols)));
  applyAuditColStyles();
}

function resetAuditColumns() {
  auditHiddenCols.clear();
  localStorage.setItem('audit_hidden_cols', JSON.stringify([]));
  applyAuditColStyles();
}

function toggleAuditColDropdown(event) {
  if (event) {
    event.stopPropagation();
  }
  const menu = document.getElementById('auditColDropdownMenu');
  if (!menu) return;
  menu.style.display = (menu.style.display === 'none' || !menu.style.display) ? 'block' : 'none';
}

document.addEventListener('click', function(e) {
  const menu = document.getElementById('auditColDropdownMenu');
  const btn = document.getElementById('btnToggleAuditCols');
  if (menu && menu.style.display === 'block') {
    if (!menu.contains(e.target) && (!btn || !btn.contains(e.target))) {
      menu.style.display = 'none';
    }
  }
});

// ==========================================================================
// AUDIT AR ITEM CLIPBOARD EXPORT ENGINE (12 KOLOM EXCEL TANPA HEADER)
// ==========================================================================

function isHandphoneProduct(item) {
  if (!item) return false;
  const desc = String(item['Dscription'] || item['Item/Service Description'] || '').trim().toUpperCase();
  const grp = String(item['ItmsGrpNam'] || item['Group Name'] || item['Group'] || '').trim().toUpperCase();

  // Aksesoris / Jasa / Opr / Bukan Unit Handphone
  const isAcc = desc.startsWith('SG ') || desc.includes('TMPR') || desc.includes('CASE ') || 
                desc.includes('CASING') || desc.includes('TEMPERED') || desc.includes('HYDROGEL') || 
                desc.includes('ADAPTOR') || desc.includes('CABLE') || desc.includes('KABEL') || 
                desc.includes('CHARGER') || desc.includes('TWS') || desc.includes('HEADSET') || 
                desc.includes('EARBUDS') || desc.includes('POWERBANK') || desc.includes('SPEAKER') ||
                desc.includes('MEMORY') || desc.includes('STRAP') || desc.includes('HOLDER') ||
                desc.includes('KARTU') || desc.startsWith('TM ') || desc.includes('GMART CARE') ||
                desc.includes('SERVICE') || desc.includes('JASA') || grp.startsWith('ACC') || grp.startsWith('OPR');
  if (isAcc) return false;

  if (grp.startsWith('GAD') || grp.includes('GADGET') || grp.includes('HANDPHONE') || grp.includes('SMARTPHONE')) {
    return true;
  }

  const phoneKeywords = [
    'IPHONE', 'GALAXY', 'SAMSUNG R', 'SAMSUNG A', 'SAMSUNG S', 'SAMSUNG Z',
    'OPPO A', 'OPPO RENO', 'OPPO FIND', 'VIVO Y', 'VIVO V', 'VIVO X',
    'REDMI', 'XIAOMI', 'POCO', 'REALME', 'INFINIX', 'TECNO', 'ITEL',
    'SMARTPHONE', 'HANDPHONE'
  ];
  return phoneKeywords.some(k => desc.includes(k));
}

function getItemPotensiDenda(item) {
  return isHandphoneProduct(item) ? 'DENDA' : 'PASS';
}

function formatKeepTextForClipboard(keep) {
  if (!keep) return '-';
  const tagSender = keep['Sender'] ? `@${keep['Sender']}` : '';
  const nama = keep['Nama'] || '-';
  const rawWa = keep['Nomor WA'] || '-';
  const cleanWa = String(rawWa).replace(/\D/g, '');
  const barang = keep['Barang Keep'] || '-';
  const tglAmbil = keep['Tanggal Ambil'] || '-';
  const catatan = keep['Catatan'] || '';

  const lines = [];
  if (tagSender) lines.push(tagSender);
  lines.push('*Format Keep*');
  lines.push(`Nama: ${nama}`);
  lines.push(`Nomor WA: ${cleanWa}`);
  lines.push(`Barang keep: ${barang}`);
  lines.push(`Tanggal pengambilan: ${tglAmbil}`);
  lines.push(`Catatan: ${catatan}`);

  return lines.join('\n');
}

function generateAuditItemTSV(auditItem, item) {
  if (!auditItem || !item) return '';

  // 1. TANGGAL (format DD/MM/YYYY)
  const tgl = formatCrosellingDate(auditItem.postingDate);

  // 2. PERIODE (e.g. Oktober-26)
  const periode = (auditItem.keep && auditItem.keep['PERIODE']) 
    ? String(auditItem.keep['PERIODE']).trim() 
    : 'Oktober-26';

  // 3. NO AR
  const noAR = String(auditItem.doc || '').trim();

  // 4. NO.HP USER
  const rawHp = (auditItem.keep && auditItem.keep['Nomor WA']) 
    ? auditItem.keep['Nomor WA'] 
    : (auditItem.items && auditItem.items[0] && auditItem.items[0]['No HP Customer'] ? auditItem.items[0]['No HP Customer'] : '');
  const noHP = String(rawHp).replace(/\D/g, '');

  // 5. KODE SOSMED
  const kodeSosmed = (auditItem.keep && auditItem.keep['Kode Sosmed']) 
    ? String(auditItem.keep['Kode Sosmed']).trim() 
    : '-';

  // 6. PIC SOSMED
  let picSosmed = (auditItem.keep && auditItem.keep['Sender']) 
    ? String(auditItem.keep['Sender']).trim() 
    : '';
  if (!picSosmed && kodeSosmed && typeof getMasterSales === 'function') {
    const m = getMasterSales().find(x => kodeSosmed.includes(x.code) || kodeSosmed.includes(x.name));
    if (m) picSosmed = m.name;
  }
  if (!picSosmed) picSosmed = '-';

  // 7. CABANG
  const cabang = String(auditItem.cabang || (auditItem.items && auditItem.items[0] ? auditItem.items[0]['Cabang'] : '') || '-').trim();

  // 8. POTENSI DENDA (HP = DENDA, Aksesoris/lainnya = PASS)
  const potensiDenda = getItemPotensiDenda(item);

  // 9. BARANG (Item description yang dibeli di faktur AR)
  const namaBarang = String(item['Dscription'] || item['Item/Service Description'] || '-').trim();

  // 10. KEEP (Format Keep WhatsApp lengkap dibungkus kutip dua untuk in-cell newline di Excel)
  const rawKeepText = formatKeepTextForClipboard(auditItem.keep);
  const keepEscaped = `"${rawKeepText.replace(/"/g, '""')}"`;

  // 11. EVIDENCE (dikosongin sesuai permintaan)
  const evidence = '';

  // 12. AR SALES EMPLOYEE (tim toko offline yang menginput di AR)
  const salesOffline = String(item['SC/HL Code'] || item['SlpName'] || item['Sales Employee Name'] || item['User Input'] || '-').trim();

  return [
    tgl,
    periode,
    noAR,
    noHP,
    kodeSosmed,
    picSosmed,
    cabang,
    potensiDenda,
    namaBarang,
    keepEscaped,
    evidence,
    salesOffline
  ].join('\t');
}

async function writeTextToClipboard(text) {
  if (navigator.clipboard && navigator.clipboard.writeText) {
    return navigator.clipboard.writeText(text);
  }
  return new Promise((resolve, reject) => {
    try {
      const ta = document.createElement('textarea');
      ta.value = text;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.focus();
      ta.select();
      const ok = document.execCommand('copy');
      document.body.removeChild(ta);
      if (ok) resolve();
      else reject(new Error('execCommand copy failed'));
    } catch (e) {
      reject(e);
    }
  });
}

async function copyAuditItemToClipboard(auditIndex, itemIndex, btnElement = null) {
  const auditItem = filteredAuditARList[auditIndex];
  if (!auditItem || !auditItem.items || !auditItem.items[itemIndex]) {
    alert("Data item audit AR tidak ditemukan.");
    return;
  }

  const item = auditItem.items[itemIndex];
  const tsvText = generateAuditItemTSV(auditItem, item);

  try {
    await writeTextToClipboard(tsvText);
    const itemName = item['Dscription'] || `Item #${itemIndex + 1}`;
    showSaveToast(`📋 Rekap "${itemName}" berhasil disalin! Format 12 kolom siap di-paste ke Excel.`);

    if (btnElement) {
      const origText = btnElement.innerHTML;
      btnElement.innerHTML = '✅ Tersalin!';
      btnElement.classList.add('btn-copied-pulse');
      setTimeout(() => {
        btnElement.innerHTML = origText;
        btnElement.classList.remove('btn-copied-pulse');
      }, 1500);
    }
  } catch (err) {
    console.error("Gagal menyalin:", err);
    alert("Gagal menyalin ke clipboard: " + err.message);
  }
}

async function copyModalSingleItem(itemIndex, btnElement = null) {
  if (!currentModalRows || !currentModalRows[itemIndex]) return;
  const item = currentModalRows[itemIndex];
  const auditItem = {
    doc: currentModalDoc,
    postingDate: item['Posting Date'],
    cabang: item['Cabang'],
    items: currentModalRows,
    keep: currentModalKeep
  };

  const tsvText = generateAuditItemTSV(auditItem, item);
  try {
    await writeTextToClipboard(tsvText);
    const itemName = item['Dscription'] || `Item #${itemIndex + 1}`;
    showSaveToast(`📋 Rekap "${itemName}" berhasil disalin! Format 12 kolom siap di-paste ke Excel.`);

    if (btnElement) {
      const origText = btnElement.innerHTML;
      btnElement.innerHTML = '✅ Tersalin!';
      btnElement.classList.add('btn-copied-pulse');
      setTimeout(() => {
        btnElement.innerHTML = origText;
        btnElement.classList.remove('btn-copied-pulse');
      }, 1500);
    }
  } catch (err) {
    alert("Gagal menyalin: " + err.message);
  }
}

async function copyModalSelectedItems(btnElement = null) {
  if (currentModalCheckedItems.size === 0) {
    alert("Silakan centang minimal 1 item produk yang ingin disalin.");
    return;
  }

  const lines = [];
  Array.from(currentModalCheckedItems).sort((a,b)=>a-b).forEach(idx => {
    const item = currentModalRows[idx];
    const auditItem = {
      doc: currentModalDoc,
      postingDate: item['Posting Date'],
      cabang: item['Cabang'],
      items: currentModalRows,
      keep: currentModalKeep
    };
    lines.push(generateAuditItemTSV(auditItem, item));
  });

  const fullText = lines.join('\n');
  try {
    await writeTextToClipboard(fullText);
    showSaveToast(`📋 ${lines.length} baris item berhasil disalin! Format 12 kolom siap di-paste ke Excel.`);

    if (btnElement) {
      const origText = btnElement.innerHTML;
      btnElement.innerHTML = '✅ Tersalin!';
      btnElement.classList.add('btn-copied-pulse');
      setTimeout(() => {
        btnElement.innerHTML = origText;
        btnElement.classList.remove('btn-copied-pulse');
      }, 1500);
    }
  } catch (err) {
    alert("Gagal menyalin: " + err.message);
  }
}

function findKeepForARItem(item, docNumber = null) {
  const doc = docNumber || (item ? item['Document Number'] : '') || '';
  const digitsOnly = String(doc).replace(/\D/g, '');
  const rawWA = item ? (item['No HP Customer'] || '') : '';
  const normWA = normalizePhone(rawWA);

  let matched = null;
  if (rawKeepRows && rawKeepRows.length > 0) {
    if (digitsOnly) {
      matched = rawKeepRows.find(k => String(k['REPORT AR'] || '').replace(/\D/g, '') === digitsOnly);
    }
    if (!matched && normWA && normWA.length >= 8) {
      const allMatches = rawKeepRows.filter(k => normalizePhone(k['Nomor WA']) === normWA);
      matched = pickBestKeep(allMatches, item ? item['Posting Date'] : null);
    }
  }

  // Fallback: If not found in rawKeepRows (e.g. offline customer), build fallback keep object
  if (!matched) {
    matched = {
      'PERIODE': 'Oktober-26',
      'Nomor WA': rawWA,
      'Nama': (item && (item['Name'] || item['Customer/Vendor Name'])) || '-',
      'Barang Keep': (item && (item['Dscription'] || item['Item/Service Description'])) || '-',
      'Kode Sosmed': '-',
      'Sender': '-',
      'Tanggal Ambil': '-',
      'Catatan': (item && item['Remarks']) || ''
    };
  }
  return matched;
}

async function copyARSearchItemToClipboard(rowIdx, btnElement = null) {
  if (!currentARSearchResults || !currentARSearchResults[rowIdx]) {
    alert("Data item tidak ditemukan.");
    return;
  }
  const item = currentARSearchResults[rowIdx];
  const docNum = item['Document Number'] || currentARSearchDoc || '';
  const matchedKeep = findKeepForARItem(item, docNum);

  const auditItem = {
    doc: docNum,
    postingDate: item['Posting Date'],
    cabang: item['Cabang'] || item['SalesCabang'] || '-',
    items: [item],
    keep: matchedKeep
  };

  const tsvText = generateAuditItemTSV(auditItem, item);
  try {
    await writeTextToClipboard(tsvText);
    const itemName = item['Dscription'] || item['Item/Service Description'] || `Item #${rowIdx + 1}`;
    showSaveToast(`📋 Rekap "${itemName}" berhasil disalin! Format 12 kolom siap di-paste ke Excel.`);

    if (btnElement) {
      const origText = btnElement.innerHTML;
      btnElement.innerHTML = '✅ Tersalin!';
      btnElement.classList.add('btn-copied-pulse');
      setTimeout(() => {
        btnElement.innerHTML = origText;
        btnElement.classList.remove('btn-copied-pulse');
      }, 1500);
    }
  } catch (err) {
    console.error("Gagal menyalin:", err);
    alert("Gagal menyalin: " + err.message);
  }
}

// ==========================================================================
// 10. EXECUTIVE DASHBOARD: SPEEDOMETER GAUGES (BAHUNDA STYLE)
// ==========================================================================
function drawSpeedometer(canvasId, valuePct, color) {
  const canvas = document.getElementById(canvasId);
  if (!canvas) return;
  const ctx = canvas.getContext('2d');
  const dpr = window.devicePixelRatio || 1;
  const width = 220;
  const height = 120;
  canvas.width = width * dpr;
  canvas.height = height * dpr;
  canvas.style.width = `${width}px`;
  canvas.style.height = `${height}px`;
  ctx.scale(dpr, dpr);

  ctx.clearRect(0, 0, width, height);

  const cx = width / 2;
  const cy = height - 16;
  const radius = 78;
  const lineWidth = 15;
  const startAngle = Math.PI;
  const endAngle = 2 * Math.PI;

  // 1. Background Track Arc
  ctx.beginPath();
  ctx.arc(cx, cy, radius, startAngle, endAngle, false);
  ctx.lineWidth = lineWidth;
  ctx.strokeStyle = '#e2e8f0';
  ctx.lineCap = 'round';
  ctx.stroke();

  // 2. Active Progress Arc
  const clampedPct = Math.max(0, Math.min(valuePct, 150));
  const progressRatio = Math.min(clampedPct / 100, 1.0);
  const currentAngle = startAngle + (progressRatio * Math.PI);

  if (progressRatio > 0) {
    ctx.beginPath();
    ctx.arc(cx, cy, radius, startAngle, currentAngle, false);
    ctx.lineWidth = lineWidth;
    ctx.strokeStyle = color;
    ctx.lineCap = 'round';
    ctx.stroke();
  }

  // 3. Pointer Tick / Indicator Dot
  const dotX = cx + radius * Math.cos(currentAngle);
  const dotY = cy + radius * Math.sin(currentAngle);
  ctx.beginPath();
  ctx.arc(dotX, dotY, 4.5, 0, 2 * Math.PI);
  ctx.fillStyle = '#0f172a';
  ctx.fill();

  // 4. Min (0%) and Max (100%) Labels
  ctx.font = '600 10px "Inter", sans-serif';
  ctx.fillStyle = '#94a3b8';
  ctx.textAlign = 'left';
  ctx.fillText('0', 16, cy + 13);
  ctx.textAlign = 'right';
  ctx.fillText('100%', width - 16, cy + 13);
}

function renderSpeedometerGauges(picStats, activePICs) {
  if (!picStats || !activePICs || activePICs.length === 0) return;
  let grandTarget = 0, grandGPTarget = 0;
  let sumAch = 0, sumGP = 0, sumGadget = 0, sumCross = 0;

  activePICs.forEach(pic => {
    const s = picStats[pic];
    if (s) {
      grandTarget += s.target;
      grandGPTarget += s.targetGP;
      sumAch += s.pencapaian;
      sumGP += s.acvGP;
      sumGadget += s.gadgetCount;
      sumCross += s.crossCount;
    }
  });

  const explicitTeamTarget = getTeamTargetForMonth(activeMonth, activeYear);
  if (explicitTeamTarget && explicitTeamTarget > 0) {
    grandTarget = explicitTeamTarget;
    grandGPTarget = Math.round(grandTarget * 0.05);
  }

  const grandTotal = (typeof lastTotalSosmedAchieve === 'number' && lastTotalSosmedAchieve > 0) ? lastTotalSosmedAchieve : sumAch;
  const grandGP = (typeof lastTotalSosmedGP === 'number' && lastTotalSosmedGP !== 0) ? lastTotalSosmedGP : sumGP;
  const grandGadget = (typeof lastTotalSosmedGadget === 'number' && lastTotalSosmedGadget > 0) ? lastTotalSosmedGadget : sumGadget;
  const grandCross = (typeof lastTotalSosmedCross === 'number' && lastTotalSosmedCross > 0) ? lastTotalSosmedCross : sumCross;

  const pctOmzet = grandTarget > 0 ? (grandTotal / grandTarget) * 100 : 0;
  const pctGP = grandGPTarget > 0 ? (grandGP / grandGPTarget) * 100 : 0;
  const crossRatio = grandGadget > 0 ? Math.min(100, Math.round((grandCross / grandGadget) * 3 * 100)) : 0;

  // Text Metas
  const omzetPctEl = document.getElementById('gaugeOmzetPct');
  const omzetValEl = document.getElementById('gaugeOmzetVal');
  const omzetTargetEl = document.getElementById('gaugeOmzetTarget');
  if (omzetPctEl) omzetPctEl.innerText = formatPercent(pctOmzet);
  if (omzetValEl) omzetValEl.innerText = formatRupiah(grandTotal);
  if (omzetTargetEl) omzetTargetEl.innerText = formatRupiah(grandTarget);

  const gpPctEl = document.getElementById('gaugeGPPct');
  const gpValEl = document.getElementById('gaugeGPVal');
  const gpTargetEl = document.getElementById('gaugeGPTarget');
  if (gpPctEl) gpPctEl.innerText = formatPercent(pctGP);
  if (gpValEl) gpValEl.innerText = formatRupiah(grandGP);
  if (gpTargetEl) gpTargetEl.innerText = formatRupiah(grandGPTarget);

  const crossPctEl = document.getElementById('gaugeCrossPct');
  const crossItemsEl = document.getElementById('gaugeCrossItems');
  const crossGadgetEl = document.getElementById('gaugeCrossGadget');
  if (crossPctEl) crossPctEl.innerText = formatPercent(crossRatio);
  if (crossItemsEl) crossItemsEl.innerText = `${grandCross.toLocaleString('id-ID')} item`;
  if (crossGadgetEl) crossGadgetEl.innerText = `${grandGadget.toLocaleString('id-ID')} unit`;

  const timegonePctEl = document.getElementById('gaugeTimegonePct');
  const timegoneDayEl = document.getElementById('gaugeTimegoneDay');
  const timegoneStatusEl = document.getElementById('gaugeTimegoneStatus');
  if (timegonePctEl) timegonePctEl.innerText = `${timegonePct}%`;
  if (timegoneDayEl) timegoneDayEl.innerText = `Hari ke-${lastActiveDay} / ${daysInMonth}`;
  if (timegoneStatusEl) {
    const isOk = pctOmzet >= (timegonePct - 4);
    timegoneStatusEl.innerText = isOk ? '🖤 On Track' : '💔 Warning';
  }

  // Draw Speedometer Canvases
  drawSpeedometer('gaugeOmzetCanvas', pctOmzet, '#c8102e');
  drawSpeedometer('gaugeGPCanvas', pctGP, '#10b981');
  drawSpeedometer('gaugeCrossCanvas', crossRatio, '#f59e0b');
  drawSpeedometer('gaugeTimegoneCanvas', timegonePct, '#0f172a');
}

// ==========================================================================
// 11. MONTH-TO-MONTH COMBO CHARTS & SUMMARY TABLE (BAHUNDA STYLE)
// ==========================================================================
function renderMonthToMonthCharts() {
  if (typeof Chart === 'undefined') return;

  const monthLabels = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  const fullMonthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

  // Base Historical Targets & Baseline Data (Jan-Sep 2026) using getTeamTargetForMonth
  const monthlyTargets = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12].map(m => getTeamTargetForMonth(m, activeYear));
  const monthlyOmzetData = [7420000000, 7650000000, 7890000000, 8120000000, 8350000000, 7950000000, 8280000000, 8520000000, 8310000000, 8447356034, null, null];
  const monthlyGPData = [380000000, 395000000, 410000000, 435000000, 460000000, 420000000, 445000000, 470000000, 430000000, 422367802, null, null];
  const monthlyCrossItems = [120, 135, 150, 180, 210, 175, 190, 220, 195, 230, null, null];
  const monthlyGadgetUnits = [320, 340, 370, 410, 440, 390, 420, 450, 410, 460, null, null];

  // Fill in active month with real active calculation dynamically
  const activeMonthIdx = (typeof activeMonth === 'number' && activeMonth >= 1 && activeMonth <= 12) ? (activeMonth - 1) : 10;
  if (lastProcessedPicStats && lastActivePICs.length > 0) {
    let currTotal = 0, currGP = 0, currCross = 0, currGadget = 0;
    lastActivePICs.forEach(p => {
      currTotal += lastProcessedPicStats[p].pencapaian;
      currGP += lastProcessedPicStats[p].acvGP;
      currCross += lastProcessedPicStats[p].crossCount;
      currGadget += lastProcessedPicStats[p].gadgetCount;
    });
    monthlyOmzetData[activeMonthIdx] = currTotal;
    monthlyGPData[activeMonthIdx] = currGP;
    monthlyCrossItems[activeMonthIdx] = currCross;
    monthlyGadgetUnits[activeMonthIdx] = currGadget;
  }

  // Override with any user uploaded archives from cachedMonthlyArchives
  if (cachedMonthlyArchives && cachedMonthlyArchives.length > 0) {
    cachedMonthlyArchives.forEach(arc => {
      const idx = (arc.month || 1) - 1;
      if (idx >= 0 && idx < 12) {
        if (arc.totalAchieveRaw) monthlyOmzetData[idx] = arc.totalAchieveRaw;
        if (arc.totalGPRaw) monthlyGPData[idx] = arc.totalGPRaw;
        if (arc.crossCount) monthlyCrossItems[idx] = arc.crossCount;
        if (arc.gadgetCount) monthlyGadgetUnits[idx] = arc.gadgetCount;
      }
    });
  }

  // Calculate percentage arrays
  const monthlyPctOmzet = monthlyOmzetData.map((val, i) => val !== null ? Math.round((val / monthlyTargets[i]) * 100) : null);
  const monthlyTargetGP = monthlyTargets.map(t => Math.round(t * 0.05));
  const monthlyPctGP = monthlyGPData.map((gp, i) => gp !== null ? Math.round((gp / monthlyTargetGP[i]) * 100) : null);

  const defaultFont = { family: "'Plus Jakarta Sans', sans-serif" };

  // --- CHART 1: Realisasi Omzet vs Target Bulanan (Berdasarkan Angka Miliar, Bukan Persen) ---
  const ctxOmzet = document.getElementById('chartTrendOmzet');
  if (ctxOmzet) {
    if (chartInstances.omzet) chartInstances.omzet.destroy();
    chartInstances.omzet = new Chart(ctxOmzet, {
      type: 'bar',
      data: {
        labels: monthLabels,
        datasets: [
          {
            type: 'bar',
            label: 'Realisasi Omzet (Miliar)',
            data: monthlyOmzetData.map(v => v !== null ? (Math.round((v / 1000000000) * 100) / 100) : null),
            backgroundColor: '#c8102e',
            borderRadius: 6
          },
          {
            type: 'line',
            label: 'Target Omzet (Miliar)',
            data: monthlyTargets.map(v => v !== null ? (Math.round((v / 1000000000) * 100) / 100) : null),
            borderColor: '#0f172a',
            borderWidth: 2.5,
            borderDash: [5, 5],
            pointBackgroundColor: '#0f172a',
            pointBorderColor: '#ffffff',
            pointBorderWidth: 2,
            pointRadius: 6,
            pointHoverRadius: 8,
            tension: 0.2
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: 'top', labels: { font: defaultFont, boxWidth: 12 } },
          tooltip: {
            callbacks: {
              label: (ctx) => {
                const idx = ctx.dataIndex;
                const realisasi = monthlyOmzetData[idx];
                const target = monthlyTargets[idx];
                const pct = (realisasi && target) ? Math.round((realisasi / target) * 100) : 0;
                if (ctx.dataset.type === 'bar') {
                  return `Realisasi Omzet: ${formatRupiah(realisasi)} (${pct}% dari Target)`;
                }
                return `Target Omzet: ${formatRupiah(target)}`;
              }
            }
          }
        },
        scales: {
          y: {
            beginAtZero: true,
            title: { display: true, text: 'Omzet & Target (Rp Miliar)', font: defaultFont },
            ticks: { callback: v => `Rp ${v}M`, font: defaultFont }
          },
          x: { ticks: { font: defaultFont } }
        }
      }
    });
  }

  // --- CHART 2: Gross Profit vs Target 5% (Dengan Bullet Poin Yang Jelas Naik/Turunnya) ---
  const ctxGP = document.getElementById('chartTrendGP');
  if (ctxGP) {
    if (chartInstances.gp) chartInstances.gp.destroy();
    chartInstances.gp = new Chart(ctxGP, {
      type: 'bar',
      data: {
        labels: monthLabels,
        datasets: [
          {
            type: 'bar',
            label: 'Realisasi GP (Juta)',
            data: monthlyGPData.map(v => v !== null ? (Math.round((v / 1000000) * 10) / 10) : null),
            backgroundColor: '#10b981',
            borderRadius: 6
          },
          {
            type: 'line',
            label: 'Target GP 5% (Rp 422Jt)',
            data: monthlyTargetGP.map(v => Math.round((v / 1000000) * 10) / 10),
            borderColor: '#0f172a',
            borderWidth: 2.5,
            borderDash: [5, 5],
            pointRadius: 6,
            pointHoverRadius: 8,
            pointBackgroundColor: '#0f172a',
            pointBorderColor: '#ffffff',
            pointBorderWidth: 2,
            tension: 0.2
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: 'top', labels: { font: defaultFont, boxWidth: 12 } },
          tooltip: {
            callbacks: {
              label: (ctx) => {
                const idx = ctx.dataIndex;
                const realisasiGP = monthlyGPData[idx];
                const targetGP = monthlyTargetGP[idx];
                const pct = (realisasiGP && targetGP) ? Math.round((realisasiGP / targetGP) * 100) : 0;
                if (ctx.dataset.type === 'bar') {
                  return `Realisasi GP: ${formatRupiah(realisasiGP)} (${pct}% dari Target)`;
                }
                return `Target GP 5%: ${formatRupiah(targetGP)}`;
              }
            }
          }
        },
        scales: {
          y: {
            beginAtZero: true,
            ticks: { callback: v => `Rp ${v}Jt`, font: defaultFont },
            title: { display: true, text: 'Gross Profit (Juta Rp)', font: defaultFont }
          },
          x: { ticks: { font: defaultFont } }
        }
      }
    });
  }

  // --- CHART 3: Cross Selling vs Unit Gadget ---
  const ctxCross = document.getElementById('chartTrendCross');
  if (ctxCross) {
    if (chartInstances.cross) chartInstances.cross.destroy();
    chartInstances.cross = new Chart(ctxCross, {
      type: 'bar',
      data: {
        labels: monthLabels,
        datasets: [
          {
            type: 'bar',
            label: 'Item Cross (>50K)',
            data: monthlyCrossItems,
            backgroundColor: '#f59e0b',
            borderRadius: 6
          },
          {
            type: 'line',
            label: 'Total Unit Gadget',
            data: monthlyGadgetUnits,
            borderColor: '#0284c7',
            borderWidth: 2.5,
            pointBackgroundColor: '#0284c7',
            pointRadius: 4,
            tension: 0.2
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: 'top', labels: { font: defaultFont, boxWidth: 12 } }
        },
        scales: {
          y: { ticks: { font: defaultFont }, title: { display: true, text: 'Jumlah Unit / Item', font: defaultFont } },
          x: { ticks: { font: defaultFont } }
        }
      }
    });
  }

  // --- CHART 4: Penjualan Divisi Sosmed di Pontianak, Balikpapan & Sungai Danau ---
  renderRegionalSosmedChart();

  // --- CHART 5: Pertumbuhan Bulan ke Bulan (MoM % Growth) ---
  renderMoMGrowthChart(monthlyOmzetData);

  // --- TABLE: Ringkasan Evaluasi Bulan ke Bulan ---
  const tbody = document.getElementById('monthSummaryTableBody');
  if (tbody) {
    tbody.innerHTML = fullMonthNames.map((mName, i) => {
      const omzetVal = monthlyOmzetData[i];
      const targetVal = monthlyTargets[i];
      const pctOmzet = monthlyPctOmzet[i];
      const gpVal = monthlyGPData[i];
      const targetGPVal = monthlyTargetGP[i];
      const pctGP = monthlyPctGP[i];

      const isCurrent = (i === (activeMonth - 1));
      const hasData = omzetVal !== null;
      let statusBadge = '<span class="status-badge badge-ink">Mendatang</span>';
      if (hasData) {
        if (pctOmzet >= 95) statusBadge = '<span class="status-badge badge-accent">🖤 On Track</span>';
        else if (pctOmzet >= 85) statusBadge = '<span class="status-badge badge-gold">⚠️ Evaluasi</span>';
        else statusBadge = '<span class="status-badge badge-crimson">💔 Under Target</span>';
      }

      return `
        <tr class="${isCurrent ? 'row-highlight-active' : ''}">
          <td class="text-left font-bold" style="white-space: nowrap; font-size: 0.85rem;">${mName} ${activeYear} ${isCurrent ? '<span class="kpi-pill-badge badge-crimson" style="font-size:0.68rem; margin-left:8px;">BULAN INI</span>' : ''}</td>
          <td>${formatRupiah(targetVal)}</td>
          <td class="font-bold">${hasData ? formatRupiah(omzetVal) : '-'}</td>
          <td class="font-bold text-center">${hasData ? `${pctOmzet}%` : '-'}</td>
          <td>${formatRupiah(targetGPVal)}</td>
          <td class="font-bold">${hasData ? formatRupiah(gpVal) : '-'}</td>
          <td class="font-bold text-center">${hasData ? `${pctGP}%` : '-'}</td>
          <td class="text-center">${statusBadge}</td>
        </tr>
      `;
    }).join('');
  }
}

// Branch friendly name dictionary
const CABANG_NAMES = {
  'BJMC': 'BJMC (Belitung)',
  'BTCC': 'BTCC (Batulicin)',
  'BJMA': 'BJMA (A. Yani)',
  'SPTC': 'SPTC (Sampit)',
  'KPSC': 'KPSC (Kapuas)',
  'BJB2': 'BJB2 (Banjarbaru 2)',
  'BJMP': 'BJMP (Perintis)',
  'PTKC': 'PTKC (Pontianak)',
  'MTPC': 'MTPC (Martapura)',
  'TJGC': 'TJGC (Tanjung)',
  'AMTC': 'AMTC (Amuntai)',
  'BJMY': 'BJMY (Veteran)',
  'BJMX': 'BJMX (Express)',
  'BJBC': 'BJBC (Banjarbaru)',
  'PLHC': 'PLHC (Pelaihari)',
  'BDM3': 'BDM3 (D. Mall)',
  'KTBC': 'KTBC (Kotabaru)',
  'BP2C': 'BP2C (Balikpapan 2)',
  'BBKC': 'BBKC (Barabai)',
  'BPPC': 'BPPC (Balikpapan)',
  'SPT2': 'SPT2 (Sampit 2)',
  'SESQ': 'SESQ (Samsung)',
  'SDNC': 'SDNC (Sudimampir)',
  'BJMD': 'BJMD (D. Indah)'
};

// Chart Penjualan Divisi Sosmed di Pontianak, Balikpapan & Sungai Danau (Acuan Kode: BJM.SOS.0 & BJM.SOS.K)
function renderRegionalSosmedChart() {
  const canvas = document.getElementById('chartRegionalSosmed');
  if (!canvas || typeof Chart === 'undefined') return;

  const isDPP = (currentCalculationMode === 'DPP');

  const regionalData = {
    'Pontianak': {
      label: 'Pontianak (PTKC)',
      codes: ['PTKC', 'PTKX'],
      docs: new Set(),
      itemCount: 0,
      omzetDPP: 0,
      omzetGross: 0,
      color: '#0284c7'
    },
    'Balikpapan': {
      label: 'Balikpapan (BPPC/BP2C)',
      codes: ['BPPC', 'BP2C', 'BP2X'],
      docs: new Set(),
      itemCount: 0,
      omzetDPP: 0,
      omzetGross: 0,
      color: '#c8102e'
    },
    'Sungai Danau': {
      label: 'Sungai Danau (SDNC)',
      codes: ['SDNC'],
      docs: new Set(),
      itemCount: 0,
      omzetDPP: 0,
      omzetGross: 0,
      color: '#10b981'
    }
  };

  if (rawTurnoverRows && rawTurnoverRows.length > 0) {
    rawTurnoverRows.forEach(r => {
      const emp = String(r['Sales Employee Name'] || '');
      const rem = String(r['Remarks'] || '');
      const cab = String(r['Cabang'] || r['SalesCabang'] || '').trim().toUpperCase();

      // Acuan data ditarik dari kode sales employee "bjm.sos.0" dan "bjm.sos.k"
      if (!isSosmedSalesCode(emp, rem, cab)) return;

      const docNo = r['Document Number'];
      const dpp = Number(r['DPP']) || 0;
      const total = Number(r['Total']) || 0;

      for (const regKey in regionalData) {
        const reg = regionalData[regKey];
        const isMatch = reg.codes.some(code => cab.includes(code)) || 
                        cab.startsWith(regKey.slice(0, 3).toUpperCase());
        if (isMatch) {
          reg.itemCount++;
          if (docNo) reg.docs.add(docNo);
          reg.omzetDPP += dpp;
          reg.omzetGross += total;
          break;
        }
      }
    });
  }

  // Update stat chips dengan JUMLAH TRANSAKSI FAKTUR & NOMINAL PENJUALAN DPP
  const ptkNominal = formatRupiah(isDPP ? regionalData['Pontianak'].omzetDPP : regionalData['Pontianak'].omzetGross);
  const elPtk = document.getElementById('chipValPtk');
  if (elPtk) elPtk.innerHTML = `<strong>${ptkNominal}</strong> (${regionalData['Pontianak'].docs.size} Trx Faktur &bull; ${regionalData['Pontianak'].itemCount} Item)`;

  const bppNominal = formatRupiah(isDPP ? regionalData['Balikpapan'].omzetDPP : regionalData['Balikpapan'].omzetGross);
  const elBpp = document.getElementById('chipValBpp');
  if (elBpp) elBpp.innerHTML = `<strong>${bppNominal}</strong> (${regionalData['Balikpapan'].docs.size} Trx Faktur &bull; ${regionalData['Balikpapan'].itemCount} Item)`;

  const sdnNominal = formatRupiah(isDPP ? regionalData['Sungai Danau'].omzetDPP : regionalData['Sungai Danau'].omzetGross);
  const elSdn = document.getElementById('chipValSdn');
  if (elSdn) elSdn.innerHTML = `<strong>${sdnNominal}</strong> (${regionalData['Sungai Danau'].docs.size} Trx Faktur &bull; ${regionalData['Sungai Danau'].itemCount} Item)`;

  // Plot grafik berdasarkan NOMINAL PENJUALAN DPP (Juta Rupiah)
  const labels = Object.values(regionalData).map(r => r.label);
  const nominalJuta = Object.values(regionalData).map(r => Math.round(((isDPP ? r.omzetDPP : r.omzetGross) / 1000000) * 10) / 10);
  const colors = Object.values(regionalData).map(r => r.color);

  const defaultFont = { family: "'Plus Jakarta Sans', sans-serif" };

  if (chartInstances.regionalSosmed) chartInstances.regionalSosmed.destroy();
  chartInstances.regionalSosmed = new Chart(canvas, {
    type: 'bar',
    data: {
      labels,
      datasets: [
        {
          label: isDPP ? 'Total Penjualan DPP (Juta Rp)' : 'Total Penjualan Gross (Juta Rp)',
          data: nominalJuta,
          backgroundColor: colors,
          borderRadius: 8,
          barPercentage: 0.55
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: (ctx) => {
              const regKey = Object.keys(regionalData)[ctx.dataIndex];
              const reg = regionalData[regKey];
              const valNominal = isDPP ? reg.omzetDPP : reg.omzetGross;
              return [
                ` Penjualan ${isDPP ? 'DPP' : 'Gross'}: ${formatRupiah(valNominal)}`,
                ` Transaksi Faktur Customer: ${reg.docs.size} Faktur Unik`,
                ` Total Item Terjual: ${reg.itemCount} Barang`
              ];
            }
          }
        }
      },
      scales: {
        x: {
          grid: { display: false },
          ticks: { font: { ...defaultFont, weight: 600, size: 11 }, color: '#334155' }
        },
        y: {
          beginAtZero: true,
          grid: { color: 'rgba(0,0,0,0.06)' },
          ticks: {
            font: { ...defaultFont, size: 10 },
            color: '#64748b',
            callback: (v) => `Rp ${v} Jt`
          }
        }
      }
    }
  });
}

// Chart MoM Growth
function renderMoMGrowthChart(monthlyOmzetData) {
  const canvas = document.getElementById('chartMoMGrowth');
  if (!canvas || typeof Chart === 'undefined') return;

  const allMonthShorts = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  const currentMonthIdx = (typeof activeMonth === 'number' && activeMonth >= 1 && activeMonth <= 12) ? (activeMonth - 1) : 10;
  const targetEndIdx = Math.max(9, currentMonthIdx);

  const monthLabels = [];
  const growthRates = [];
  const barColors = [];

  for (let i = 1; i <= targetEndIdx; i++) {
    monthLabels.push(allMonthShorts[i]);
    const prev = monthlyOmzetData[i - 1];
    const curr = monthlyOmzetData[i];
    if (prev && curr) {
      const rate = Math.round(((curr - prev) / prev) * 1000) / 10;
      growthRates.push(rate);
      barColors.push(rate >= 0 ? '#10b981' : '#c8102e');
    } else {
      growthRates.push(0);
      barColors.push('#94a3b8');
    }
  }

  if (chartInstances.momGrowth) chartInstances.momGrowth.destroy();
  chartInstances.momGrowth = new Chart(canvas, {
    type: 'bar',
    data: {
      labels: monthLabels,
      datasets: [{
        label: 'MoM Growth Rate (%)',
        data: growthRates,
        backgroundColor: barColors,
        borderRadius: 6
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: ctx => ` Pertumbuhan: ${ctx.parsed.y > 0 ? '+' : ''}${ctx.parsed.y}%`
          }
        }
      },
      scales: {
        y: {
          ticks: { callback: v => `${v}%`, font: { family: "'Plus Jakarta Sans', sans-serif" } },
          title: { display: true, text: 'Growth Rate (%)', font: { family: "'Plus Jakarta Sans', sans-serif" } }
        },
        x: { ticks: { font: { family: "'Plus Jakarta Sans', sans-serif" } } }
      }
    }
  });
}

// ==========================================================================
// 12. SALES LEADERBOARD (HANYA UNTUK OMZET - SESUAI PERMINTAAN USER)
// ==========================================================================
function setLeaderboardPeriodMode(mode) {
  leaderboardPeriodMode = 'current';
  renderSalesLeaderboard('omzet');
}

function setLeaderboardSort(sortBy) {
  currentLeaderboardSort = 'omzet';
  renderSalesLeaderboard('omzet');
}

function renderSalesLeaderboard(sortBy = 'omzet') {
  const grid = document.getElementById('salesLeaderboardGrid');
  if (!grid) return;
  if (!lastProcessedPicStats || !lastActivePICs || lastActivePICs.length === 0) {
    grid.innerHTML = '<div style="grid-column: 1 / -1; padding: 30px; text-align: center; color: #e0f2fe;">Memuat data sales leaderboard...</div>';
    return;
  }

  // Update title with active month and year
  const titleEl = document.getElementById('leaderboardTitleText');
  if (titleEl) {
    const monthNames = ['', 'JANUARI', 'FEBRUARI', 'MARET', 'APRIL', 'MEI', 'JUNI', 'JULI', 'AGUSTUS', 'SEPTEMBER', 'OKTOBER', 'NOVEMBER', 'DESEMBER'];
    const mStr = monthNames[Number(activeMonth)] || String(activeMonth).toUpperCase();
    titleEl.innerHTML = `🏆 SALES LEADERBOARD &bull; REALISASI OMZET ${mStr} ${activeYear}`;
  }

  // Count deals closed per PIC from raw turnover documents
  const picDeals = {};
  lastActivePICs.forEach(p => picDeals[p] = 0);
  if (lastDocTransactions) {
    for (const doc in lastDocTransactions) {
      const item = lastDocTransactions[doc];
      if (item && item.pic && picDeals[item.pic] !== undefined) {
        picDeals[item.pic]++;
      }
    }
  }

  // Build ranking dataset strictly based on current month real performance
  const rankingList = lastActivePICs.map(pic => {
    const stat = lastProcessedPicStats[pic] || {};
    const currOmzet = stat.pencapaian || 0;
    const currGP = stat.acvGP || 0;
    const currDeals = picDeals[pic] || Math.round(currOmzet / 18500000) || 0;
    const currPctOmzet = (stat.target > 0) ? Math.round((currOmzet / stat.target) * 100) : (stat.pctOmzet || 0);
    const currPctGP = (stat.targetGP > 0) ? Math.round((currGP / stat.targetGP) * 100) : (stat.pctGP || 0);
    const currScore = stat.pctAkhir || 0;

    return {
      name: pic,
      omzet: currOmzet,
      gp: currGP,
      deals: currDeals,
      pctOmzet: currPctOmzet,
      pctGP: currPctGP,
      score: currScore,
      isATH: false
    };
  });

  // Urutkan PIC HANYA berdasarkan OMZET tertinggi (Instruksi: leaderboard hanya untuk OMZET)
  rankingList.sort((a, b) => b.omzet - a.omzet);

  const masterList = getMasterSales();

  grid.innerHTML = rankingList.slice(0, 10).map((item, index) => {
    const rank = index + 1;
    const pic = item.name;
    const m = masterList.find(x => x.name === pic);
    const code = m ? m.code : 'BJM.SOS';

    // Ribbon style
    let ribbonClass = 'rank-blue';
    if (rank === 1) ribbonClass = 'rank-1';
    else if (rank === 2) ribbonClass = 'rank-2';
    else if (rank === 3) ribbonClass = 'rank-3';

    // Custom Photo vs Fallback Avatar
    const photoUrl = cachedSalesPhotos[pic];
    let photoHtml = '';
    if (photoUrl) {
      photoHtml = `<img src="${photoUrl}" class="sales-card-img" alt="${pic}" onerror="this.parentElement.innerHTML='<div class=\\'sales-avatar-fallback\\'><span class=\\'avatar-initials\\'>${pic.slice(0,2)}</span><span class=\\'avatar-code\\'>${code}</span></div>'">`;
    } else {
      photoHtml = `
        <div class="sales-avatar-fallback">
          <span class="avatar-initials">${pic.slice(0, 2)}</span>
          <span class="avatar-code">${code}</span>
        </div>
      `;
    }

    // Metric display based on sort
    let metricDisplay = formatRupiah(item.omzet);
    let subMetric = `${item.deals} Deals Closed`;
    if (sortBy === 'gp') {
      metricDisplay = formatRupiah(item.gp);
      subMetric = `GP: ${formatRupiah(item.gp)}`;
    } else if (sortBy === 'score') {
      metricDisplay = `${item.score}% Rapor`;
      subMetric = `Omzet: ${item.pctOmzet}%`;
    }

    const targetProgress = Math.min(item.pctOmzet, 100);

    return `
      <div class="sales-card" title="Peringkat ${rank}: ${pic}">
        <div class="rank-ribbon ${ribbonClass}">${rank}</div>
        ${item.isATH ? '<span class="ath-badge-card">👑 ATH</span>' : ''}
        <div class="sales-card-photo-wrap">
          ${photoHtml}
        </div>
        <div class="sales-card-footer">
          <div class="sales-card-name">${pic}</div>
          <div class="sales-card-omzet">${metricDisplay}</div>
          <div class="sales-card-deals">
            <span>${subMetric}</span>
            <strong>${item.pctOmzet}%</strong>
          </div>
          <div class="sales-card-target-bar">
            <div class="sales-card-target-fill" style="width: ${targetProgress}%;"></div>
          </div>
        </div>
      </div>
    `;
  }).join('');
}

// ==========================================================================
// 13. MONTHLY ARCHIVES (SERVER PERSISTENCE & EXCEL UPLOAD PROCESSOR)
// ==========================================================================
async function loadMonthlyArchives() {
  try {
    const res = await fetch(`/api/monthly-archives?t=${Date.now()}`);
    if (res.ok) {
      const serverData = await res.json();
      let localData = [];
      try {
        const stored = JSON.parse(localStorage.getItem('gadgetmart_sosmed_archives') || '[]');
        localData = Array.isArray(stored) ? stored : Object.values(stored || {});
      } catch (e) {
        localData = [];
      }
      const map = {};
      if (Array.isArray(localData)) {
        localData.forEach(item => { if (item && typeof item === 'object') map[item.title || `${item.month}_${item.year}`] = item; });
      }
      if (Array.isArray(serverData)) {
        serverData.forEach(item => { if (item && typeof item === 'object') map[item.title || `${item.month}_${item.year}`] = item; });
      } else if (serverData && typeof serverData === 'object') {
        Object.keys(serverData).forEach(k => {
          if (serverData[k] && typeof serverData[k] === 'object') {
            map[k] = serverData[k];
          }
        });
      }
      cachedMonthlyArchives = Object.values(map);
    }
  } catch(e) {
    try {
      const stored = JSON.parse(localStorage.getItem('gadgetmart_sosmed_archives') || '[]');
      cachedMonthlyArchives = Array.isArray(stored) ? stored : Object.values(stored || {});
    } catch (err) {
      cachedMonthlyArchives = [];
    }
  }
  if (!Array.isArray(cachedMonthlyArchives)) {
    cachedMonthlyArchives = [];
  }
}

async function persistMonthlyArchivesToServer() {
  localStorage.setItem('gadgetmart_sosmed_archives', JSON.stringify(cachedMonthlyArchives));
  try {
    await fetch('/api/monthly-archives', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(cachedMonthlyArchives)
    });
  } catch(e) {
    console.warn("Gagal menyimpan arsip bulanan ke server:", e);
  }
}

async function saveCurrentMonthToArchive() {
  const monthName = prompt("Masukkan nama periode arsip:", `Oktober ${activeYear}`);
  if (!monthName) return;

  const snapshot = {
    id: Date.now(),
    month: activeMonth,
    year: activeYear,
    title: monthName,
    dateSaved: new Date().toLocaleDateString('id-ID'),
    timegone: timegonePct,
    totalAchieve: document.getElementById('kpiTotalAchieve').innerText,
    totalGP: document.getElementById('kpiTotalGP').innerText,
    crossRatio: document.getElementById('kpiCrossRatio').innerText,
    progress: document.getElementById('kpiProgressPct').innerText
  };

  cachedMonthlyArchives = cachedMonthlyArchives.filter(a => a.title !== monthName);
  cachedMonthlyArchives.unshift(snapshot);
  await persistMonthlyArchivesToServer();
  alert(`Arsip "${monthName}" berhasil disimpan ke server!`);
  renderArchiveGrid();
  renderMonthToMonthCharts();
}

function renderArchiveGrid() {
  const grid = document.getElementById('archiveGrid');
  const empty = document.getElementById('archiveEmptyState');
  if (!grid || !empty) return;

  if (!Array.isArray(cachedMonthlyArchives) || cachedMonthlyArchives.length === 0) {
    grid.innerHTML = '';
    empty.style.display = 'block';
    return;
  }

  empty.style.display = 'none';
  grid.innerHTML = cachedMonthlyArchives.map(a => `
    <div class="archive-month-card">
      <div class="archive-month-header">
        <h3 class="archive-month-title">📁 ${a.title}</h3>
        <span class="kpi-badge badge-crimson">${a.dateSaved || 'Tersimpan'}</span>
      </div>
      <div class="archive-stats" style="font-size:0.83rem; line-height:1.6; color:#334155;">
        <p style="display:flex; justify-content:space-between; align-items:center;">
          <span>Pencapaian Omzet:</span>
          <span style="display:inline-flex; align-items:center; gap:6px;">
            <strong style="color:#0f172a;">${a.totalAchieve}</strong>
            <button class="btn-archive-edit-gp" onclick="editArchiveOmzet(${a.month}, ${a.year})" title="Setting / Edit Pencapaian Omzet ${a.title}">✏️</button>
          </span>
        </p>
        <p style="display:flex; justify-content:space-between; align-items:center;">
          <span>Gross Profit:</span>
          <span style="display:inline-flex; align-items:center; gap:6px;">
            <strong style="color:#10b981;">${a.totalGP}</strong>
            <button class="btn-archive-edit-gp" onclick="editArchiveGP(${a.month}, ${a.year})" title="Edit Gross Profit ${a.title}">✏️</button>
          </span>
        </p>
        <p style="display:flex; justify-content:space-between;"><span>Timegone:</span> <strong>${a.timegone}%</strong></p>
        <p style="display:flex; justify-content:space-between;"><span>Progress Target:</span> <strong style="color:#c8102e;">${a.progress}</strong></p>
        <p style="display:flex; justify-content:space-between;"><span>Cross-Selling:</span> <strong>${a.crossRatio}</strong></p>
      </div>
      <div class="archive-card-actions" style="margin-top:14px; padding-top:10px; border-top:1px dashed #e2e8f0; display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
        <div style="display:flex; gap:6px;">
          <button class="btn btn-outline btn-xs" onclick="editArchiveOmzet(${a.month}, ${a.year})">
            ✏️ Setting Pencapaian
          </button>
          <button class="btn btn-outline btn-xs" onclick="editArchiveGP(${a.month}, ${a.year})">
            ✏️ Edit GP
          </button>
        </div>
        <button class="btn btn-outline btn-xs" style="color:#ef4444; border-color:#fca5a5;" onclick="deleteArchiveMonth(${a.month}, ${a.year})">
          🗑️ Hapus
        </button>
      </div>
    </div>
  `).join('');
}

// FITUR SETTING / EDIT PENCAPAIAN OMZET DI ARSIP PENCAPAIAN (PERMINTAAN USER)
async function editArchiveOmzet(month, year) {
  const archive = cachedMonthlyArchives.find(a => Number(a.month) === Number(month) && Number(a.year) === Number(year));
  if (!archive) {
    alert("Arsip bulan tidak ditemukan!");
    return;
  }
  const currentVal = archive.totalAchieveRaw || Number(String(archive.totalAchieve || '0').replace(/[^0-9.-]+/g, ''));
  const promptVal = prompt(
    `Setting / Edit Realisasi Pencapaian Omzet untuk "${archive.title}":\n\nMasukkan nominal angka baru (contoh: 8500000000 atau Rp 8.500.000.000):`,
    currentVal
  );
  if (promptVal === null) return; // Dibatalkan pengguna

  const cleanNum = Number(String(promptVal).replace(/[^0-9.-]+/g, ''));
  if (isNaN(cleanNum) || cleanNum < 0) {
    alert("Nominal pencapaian omzet tidak valid! Harap masukkan angka yang benar.");
    return;
  }

  archive.totalAchieveRaw = cleanNum;
  archive.totalAchieve = formatRupiah(cleanNum);
  if (archive.targetOmzet && archive.targetOmzet > 0) {
    archive.pctOmzet = Math.round((cleanNum / archive.targetOmzet) * 100);
    archive.progress = `${archive.pctOmzet}%`;
  }

  await persistMonthlyArchivesToServer();
  renderArchiveGrid();
  renderMonthToMonthCharts();
  alert(`✅ Pencapaian Omzet untuk "${archive.title}" berhasil diatur menjadi ${formatRupiah(cleanNum)}!\nGrafik tren omzet bulanan telah otomatis diperbarui.`);
}

// EDIT GROSS PROFIT PADA SNAPSHOT ARSIP BULANAN (PERMINTAAN USER)
async function editArchiveGP(month, year) {
  const archive = cachedMonthlyArchives.find(a => Number(a.month) === Number(month) && Number(a.year) === Number(year));
  if (!archive) {
    alert("Arsip bulan tidak ditemukan!");
    return;
  }
  const currentVal = archive.totalGPRaw || Number(String(archive.totalGP || '0').replace(/[^0-9.-]+/g, ''));
  const promptVal = prompt(
    `Edit Gross Profit untuk "${archive.title}":\n\nMasukkan nominal angka baru (contoh: 420000000 atau Rp 420.000.000):`,
    currentVal
  );
  if (promptVal === null) return; // Dibatalkan pengguna

  const cleanNum = Number(String(promptVal).replace(/[^0-9.-]+/g, ''));
  if (isNaN(cleanNum) || cleanNum < 0) {
    alert("Nominal Gross Profit tidak valid! Harap masukkan angka yang benar.");
    return;
  }

  archive.totalGPRaw = cleanNum;
  archive.totalGP = formatRupiah(cleanNum);
  if (archive.targetGP && archive.targetGP > 0) {
    archive.pctGP = Math.round((cleanNum / archive.targetGP) * 100);
  }

  await persistMonthlyArchivesToServer();
  renderArchiveGrid();
  renderMonthToMonthCharts();
  alert(`✅ Gross Profit untuk "${archive.title}" berhasil diubah menjadi ${formatRupiah(cleanNum)}!\nGrafik tren bulanan telah otomatis diperbarui.`);
}

async function deleteArchiveMonth(month, year) {
  const archive = cachedMonthlyArchives.find(a => Number(a.month) === Number(month) && Number(a.year) === Number(year));
  if (!archive) return;
  if (!confirm(`Apakah Anda yakin ingin menghapus arsip "${archive.title}" dari database?`)) return;

  cachedMonthlyArchives = cachedMonthlyArchives.filter(a => !(Number(a.month) === Number(month) && Number(a.year) === Number(year)));
  await persistMonthlyArchivesToServer();
  renderArchiveGrid();
  renderMonthToMonthCharts();
  alert(`Arsip "${archive.title}" berhasil dihapus.`);
}

async function handleArchiveExcelUpload() {
  const monthSelect = document.getElementById('archiveUploadMonth');
  const yearInput = document.getElementById('archiveUploadYear');
  const fileInput = document.getElementById('archiveFileInput');

  if (!fileInput.files || fileInput.files.length === 0) {
    alert('Pilih file Excel turnover terlebih dahulu!');
    return;
  }

  const file = fileInput.files[0];
  const month = parseInt(monthSelect.value, 10);
  const year = parseInt(yearInput.value, 10);
  const monthNames = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  const monthTitle = `${monthNames[month]} ${year}`;

  const reader = new FileReader();
  reader.onload = async (e) => {
    try {
      const data = new Uint8Array(e.target.result);
      const workbook = XLSX.read(data, { type: 'array' });
      const firstSheet = workbook.SheetNames[0];
      const rows = XLSX.utils.sheet_to_json(workbook.Sheets[firstSheet]);

      if (!rows || rows.length === 0) {
        alert('File Excel kosong atau tidak terbaca!');
        return;
      }

      const masterList = getMasterSales();
      let totalAchieve = 0;
      let totalGP = 0;
      let totalGadget = 0;
      let totalCross = 0;
      const docGroups = {};

      for (const row of rows) {
        const emp = String(row['Sales Employee Name'] || '');
        const rem = String(row['Remarks'] || '');
        const cab = String(row['SalesCabang'] || '');

        let matched = false;
        for (const m of masterList) {
          if (emp.includes(m.code) || rem.includes(m.code) || cab.includes(m.code)) {
            matched = true;
            break;
          }
        }
        if (!matched) continue;

        const dpp = Number(row['DPP']) || 0;
        const total = Number(row['Total']) || 0;
        const fixVal = (row['FIX'] !== undefined && row['FIX'] !== '') ? Number(row['FIX']) : NaN;
        const rawGP = Number(row['GrossProfit']) || 0;
        const gp = !isNaN(fixVal) ? fixVal : rawGP;
        const amt = currentCalculationMode === 'DPP' ? dpp : total;

        totalAchieve += amt;
        totalGP += gp;

        const docNo = row['Document Number'];
        if (docNo) {
          if (!docGroups[docNo]) docGroups[docNo] = { hasGadget: false, accTotal: 0, hasCross: false };
          // TM = Tebus Murah (diberi 'X' agar tidak dihitung sebagai gadget/croselling reguler)
          const itemDesc = String(row['Item/Service Description'] || '');
          const grpRaw = String(row['Group Name'] || '').trim().toUpperCase();
          let grp = grpRaw.slice(0, 3);
          if (itemDesc.startsWith('TM ')) grp = 'X';
          else if (itemDesc.startsWith('GMART CARE') || itemDesc.startsWith('JASA SERVICE T') || itemDesc.startsWith('JASA SERVICE FLEX T')) grp = 'ACC';

          if (grp === 'GAD') docGroups[docNo].hasGadget = true;
          if (grp === 'ACC') docGroups[docNo].accTotal += total;
        }
      }

      for (const d in docGroups) {
        if (docGroups[d].hasGadget) {
          totalGadget++;
          if (docGroups[d].accTotal > 50000) totalCross++;
        }
      }

      const targetOmzet = 8447356034;
      const targetGP = Math.round(targetOmzet * 0.05);
      const pctOmzet = targetOmzet > 0 ? Math.round((totalAchieve / targetOmzet) * 100) : 0;
      const pctGP = targetGP > 0 ? Math.round((totalGP / targetGP) * 100) : 0;
      const crossRatio = totalGadget > 0 ? Math.min(100, Math.round((totalCross / totalGadget) * 3 * 100)) : 0;

      const newArchive = {
        month,
        year,
        title: monthTitle,
        totalAchieve: formatRupiah(totalAchieve),
        totalAchieveRaw: totalAchieve,
        totalGP: formatRupiah(totalGP),
        totalGPRaw: totalGP,
        targetOmzet,
        targetGP,
        pctOmzet,
        pctGP,
        timegone: 100,
        progress: `${pctOmzet}%`,
        crossRatio: `${crossRatio}%`,
        gadgetCount: totalGadget,
        crossCount: totalCross,
        dateSaved: new Date().toLocaleDateString('id-ID')
      };

      cachedMonthlyArchives = cachedMonthlyArchives.filter(a => !(a.month === month && a.year === year));
      cachedMonthlyArchives.unshift(newArchive);

      await persistMonthlyArchivesToServer();
      renderArchiveGrid();
      renderMonthToMonthCharts();

      alert(`🎉 Arsip ${monthTitle} berhasil diproses dan disimpan ke database server! Grafik tren dari bulan ke bulan telah diperbarui.`);
      fileInput.value = '';
    } catch (err) {
      console.error(err);
      alert(`Gagal memproses file Excel: ${err.message}`);
    }
  };
  reader.readAsArrayBuffer(file);
}

// ==========================================================================
// 14. ADMIN PANEL & SALES PHOTO MANAGEMENT
// ==========================================================================
async function loadSalesPhotos() {
  try {
    const res = await fetch(`/api/sales-photos?t=${Date.now()}`);
    if (res.ok) {
      const serverData = await res.json();
      const localData = JSON.parse(localStorage.getItem('gadgetmart_sales_photos') || '{}');
      cachedSalesPhotos = Object.assign({}, localData, serverData);
    }
  } catch(e) {
    cachedSalesPhotos = JSON.parse(localStorage.getItem('gadgetmart_sales_photos') || '{}');
  }
}

async function persistSalesPhotosToServer() {
  localStorage.setItem('gadgetmart_sales_photos', JSON.stringify(cachedSalesPhotos));
  try {
    await fetch('/api/sales-photos', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(cachedSalesPhotos)
    });
  } catch(e) {
    console.warn("Gagal menyimpan foto sales ke server:", e);
  }
}

function renderAdminPhotoTable() {
  const tbody = document.getElementById('adminPhotoTableBody');
  if (!tbody) return;
  const masterList = getMasterSales();

  tbody.innerHTML = masterList.map(m => {
    const photo = cachedSalesPhotos[m.name];
    const previewSrc = photo || 'logo.png';
    return `
      <tr>
        <td class="text-center">
          <img src="${previewSrc}" id="photoThumb_${m.name}" class="admin-photo-thumb" alt="${m.name}">
        </td>
        <td class="text-left font-bold">${m.name}</td>
        <td class="text-left font-mono">${m.code}</td>
        <td class="text-left">
          <input type="file" accept="image/*" class="form-input" style="padding: 4px;" onchange="handleAdminPhotoUpload('${m.name}', event)">
        </td>
        <td class="text-left">
          <div style="display: flex; gap: 6px;">
            <input type="text" id="photoUrlInput_${m.name}" value="${photo && photo.startsWith('http') ? photo : ''}" placeholder="https://..." class="form-input" style="padding: 4px 8px; font-size: 0.82rem;">
            <button class="btn btn-sm btn-crimson" onclick="saveAdminPhotoUrl('${m.name}')">Simpan</button>
          </div>
        </td>
        <td class="text-center">
          ${photo ? `<button class="btn btn-sm btn-outline text-crimson" onclick="deleteSalesPhoto('${m.name}')">Hapus</button>` : '-'}
        </td>
      </tr>
    `;
  }).join('');
}

function handleAdminPhotoUpload(picName, event) {
  const file = event.target.files[0];
  if (!file) return;
  const reader = new FileReader();
  reader.onload = async (e) => {
    const base64 = e.target.result;
    cachedSalesPhotos[picName] = base64;
    await persistSalesPhotosToServer();
    renderAdminPhotoTable();
    renderSalesLeaderboard(currentLeaderboardSort);
    alert(`Foto untuk ${picName} berhasil disimpan permanen ke server!`);
  };
  reader.readAsDataURL(file);
}

async function saveAdminPhotoUrl(picName) {
  const input = document.getElementById(`photoUrlInput_${picName}`);
  if (!input) return;
  const url = input.value.trim();
  if (!url) {
    alert('Masukkan URL foto gambar terlebih dahulu!');
    return;
  }
  cachedSalesPhotos[picName] = url;
  await persistSalesPhotosToServer();
  renderAdminPhotoTable();
  renderSalesLeaderboard(currentLeaderboardSort);
  alert(`URL foto untuk ${picName} berhasil disimpan permanen ke server!`);
}

async function deleteSalesPhoto(picName) {
  if (!confirm(`Hapus foto profil sales ${picName}?`)) return;
  delete cachedSalesPhotos[picName];
  await persistSalesPhotosToServer();
  renderAdminPhotoTable();
  renderSalesLeaderboard(currentLeaderboardSort);
}

async function resetAllPhotosToDefault() {
  if (!confirm('Reset semua foto sales profil ke standar?')) return;
  cachedSalesPhotos = {};
  await persistSalesPhotosToServer();
  renderAdminPhotoTable();
  renderSalesLeaderboard(currentLeaderboardSort);
}

// ==========================================================================
// 15. MONTHLY TARGETS ENGINE (TARGET PER BULAN)
// ==========================================================================
async function loadMonthlyTargets() {
  try {
    const res = await fetch(`/api/monthly-targets?t=${Date.now()}`);
    if (res.ok) {
      cachedMonthlyTargets = await res.json();
      console.log('✅ Monthly targets loaded from server:', cachedMonthlyTargets);
    }
  } catch(e) {
    cachedMonthlyTargets = JSON.parse(localStorage.getItem('gadgetmart_monthly_targets') || '{}');
  }
}

async function persistMonthlyTargetsToServer() {
  localStorage.setItem('gadgetmart_monthly_targets', JSON.stringify(cachedMonthlyTargets));
  try {
    await fetch('/api/monthly-targets', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(cachedMonthlyTargets)
    });
  } catch(e) {
    console.warn("Gagal simpan target bulanan ke server:", e);
  }
}

function getMonthlyTargetKey(m, y) {
  return `${y}-${String(m).padStart(2, '0')}`;
}

function getTeamTargetForMonth(m, y) {
  const key = getMonthlyTargetKey(m, y);
  if (cachedMonthlyTargets && cachedMonthlyTargets[key] && cachedMonthlyTargets[key].teamTarget) {
    return Number(cachedMonthlyTargets[key].teamTarget);
  }
  const master = getMasterSales().filter(x => x.active);
  const sumSales = master.reduce((acc, curr) => acc + (Number(curr.target) || 867261886), 0);
  return sumSales > 0 ? sumSales : 8447356034;
}

function getSalesTargetForMonth(picCode, m, y, defaultTarget, picName) {
  const key = getMonthlyTargetKey(m, y);
  if (cachedMonthlyTargets && cachedMonthlyTargets[key] && cachedMonthlyTargets[key].salesTargets) {
    const st = cachedMonthlyTargets[key].salesTargets;
    if (picCode && st[picCode] !== undefined) return Number(st[picCode]);
    if (picName && st[picName] !== undefined) return Number(st[picName]);
    if (picName) {
      const matchKey = Object.keys(st).find(k => k.toUpperCase() === picName.toUpperCase());
      if (matchKey && st[matchKey] !== undefined) return Number(st[matchKey]);
    }
  }
  return defaultTarget;
}

function onAdminTargetMonthChange() {
  const mSelect = document.getElementById('adminTargetMonthSelect');
  const yInput = document.getElementById('adminTargetYearInput');
  const teamInput = document.getElementById('adminTeamTargetInput');
  if (!mSelect || !yInput) return;

  const m = parseInt(mSelect.value, 10);
  const y = parseInt(yInput.value, 10);
  const key = getMonthlyTargetKey(m, y);
  const monthData = cachedMonthlyTargets[key] || {};

  if (teamInput) {
    teamInput.value = monthData.teamTarget || 8447356034;
  }

  const masterList = getMasterSales();
  const targetList = document.getElementById('adminTargetList');
  if (targetList) {
    targetList.innerHTML = masterList.filter(x => x.active).map(x => {
      const targetVal = (monthData.salesTargets && monthData.salesTargets[x.code] !== undefined) 
        ? monthData.salesTargets[x.code] 
        : x.target;
      return `
        <div class="admin-target-row">
          <label>Target ${x.name} (${x.code}):</label>
          <input type="number" id="targetInput_${x.code}" value="${targetVal}" class="form-input">
        </div>
      `;
    }).join('');
  }
}

function populateAdminPanel(masterList) {
  const masterTable = document.getElementById('adminMasterTableBody');
  onAdminTargetMonthChange();

  if (masterTable) {
    masterTable.innerHTML = masterList.map((m, idx) => `
      <tr>
        <td class="text-left font-bold">${m.code}</td>
        <td class="text-left">${m.name}</td>
        <td class="text-center">
          <span class="status-badge ${m.active ? 'badge-accent' : 'badge-ink'}">${m.active ? 'Aktif' : 'Non-Aktif'}</span>
        </td>
        <td class="text-center">
          <button class="btn btn-sm btn-outline" onclick="toggleSalesActive(${idx})">${m.active ? 'Nonaktifkan' : 'Aktifkan'}</button>
        </td>
      </tr>
    `).join('');
  }

  renderAdminPhotoTable();
}

async function saveAdminTargets() {
  const mSelect = document.getElementById('adminTargetMonthSelect');
  const yInput = document.getElementById('adminTargetYearInput');
  const teamInput = document.getElementById('adminTeamTargetInput');
  
  const m = mSelect ? parseInt(mSelect.value, 10) : activeMonth;
  const y = yInput ? parseInt(yInput.value, 10) : activeYear;
  const key = getMonthlyTargetKey(m, y);

  const teamTarget = teamInput ? (parseFloat(teamInput.value) || 8447356034) : 8447356034;
  const salesTargets = {};
  const masterList = getMasterSales();

  masterList.forEach(item => {
    const input = document.getElementById(`targetInput_${item.code}`);
    if (input) {
      const val = parseFloat(input.value) || 0;
      salesTargets[item.code] = val;
      salesTargets[item.name] = val;
      if (m === activeMonth && y === activeYear) {
        item.target = val;
      }
    }
  });

  cachedMonthlyTargets[key] = {
    month: m,
    year: y,
    teamTarget: teamTarget,
    salesTargets: salesTargets
  };

  saveMasterSales(masterList);
  await persistMonthlyTargetsToServer();
  const monthName = mSelect ? mSelect.options[mSelect.selectedIndex].text : `Bulan ${m}`;
  showToast(`✅ Target bulanan untuk ${monthName} ${y} berhasil disimpan permanen ke server!`);
  processAllReports();
}

// ==========================================================================
// 15B. INTERACTIVE MONTHLY TARGET MODAL ENGINE (POPOVER DARI REPORT MATRIX)
// ==========================================================================
function openMonthlyTargetModal(m, y) {
  const modal = document.getElementById('monthlyTargetModal');
  if (!modal) return;

  const targetM = (m !== undefined && m !== null) ? parseInt(m, 10) : (activeMonth || (new Date().getMonth() + 1));
  const targetY = (y !== undefined && y !== null) ? parseInt(y, 10) : (activeYear || new Date().getFullYear());

  const mSelect = document.getElementById('modalTargetMonthSelect');
  const yInput = document.getElementById('modalTargetYearInput');
  if (mSelect) mSelect.value = String(targetM);
  if (yInput) yInput.value = String(targetY);

  onModalTargetMonthChange();
  modal.style.display = 'flex';
}

function closeMonthlyTargetModal() {
  const modal = document.getElementById('monthlyTargetModal');
  if (modal) modal.style.display = 'none';
}

function formatRupiahMask(val) {
  const digits = String(val ?? '').replace(/\D/g, '');
  if (!digits) return '';
  return parseInt(digits, 10).toLocaleString('id-ID');
}

function parseRupiahMask(val) {
  const digits = String(val ?? '').replace(/\D/g, '');
  return digits === '' ? 0 : parseInt(digits, 10);
}

function onModalTargetMonthChange() {
  const mSelect = document.getElementById('modalTargetMonthSelect');
  const yInput = document.getElementById('modalTargetYearInput');
  const teamInput = document.getElementById('modalTeamTargetInput');
  if (!mSelect || !yInput) return;

  const m = parseInt(mSelect.value, 10);
  const y = parseInt(yInput.value, 10);
  const key = getMonthlyTargetKey(m, y);
  const monthData = cachedMonthlyTargets[key] || {};

  const masterList = getMasterSales()
    .filter(x => x.active)
    .sort((a, b) => {
      const levelA = (a.level || 'Karyawan').trim().toLowerCase();
      const levelB = (b.level || 'Karyawan').trim().toLowerCase();
      if (levelA !== levelB) {
        return levelA === 'karyawan' ? -1 : 1;
      }
      return 0;
    });
  let defaultTeam = 0;
  masterList.forEach(x => { defaultTeam += (Number(x.target) || 867261886); });
  if (defaultTeam <= 0) defaultTeam = 8447356034;

  const teamTarget = monthData.teamTarget !== undefined ? Number(monthData.teamTarget) : defaultTeam;
  if (teamInput) teamInput.value = formatRupiahMask(teamTarget);

  const container = document.getElementById('modalSalesTargetListContainer');
  if (container) {
    container.innerHTML = masterList.map(item => {
      let currentVal = item.target || 867261886;
      if (monthData.salesTargets) {
        if (monthData.salesTargets[item.code] !== undefined) {
          currentVal = Number(monthData.salesTargets[item.code]);
        } else if (monthData.salesTargets[item.name] !== undefined) {
          currentVal = Number(monthData.salesTargets[item.name]);
        }
      }
      const gpVal = Math.round(currentVal * 0.05);
      const isIntern = (item.level || '').toLowerCase() === 'internship';
      const levelBadge = isIntern
        ? `<span style="display:inline-block; font-size:10px; font-weight:700; color:#7c3aed; background:#f3e8ff; border:1px solid #ddd6fe; border-radius:4px; padding:1px 6px; margin-left:6px;">Internship</span>`
        : `<span style="display:inline-block; font-size:10px; font-weight:700; color:#2563eb; background:#eff6ff; border:1px solid #bfdbfe; border-radius:4px; padding:1px 6px; margin-left:6px;">Karyawan</span>`;
      return `
        <div style="background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 10px 16px; display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: nowrap; box-shadow: 0 1px 2px rgba(15,23,42,0.03);">
          <div style="min-width: 0; flex: 1;">
            <div style="font-weight: 800; font-size: 0.88rem; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: flex; align-items: center;">${item.name} ${levelBadge}</div>
            <div style="font-size: 0.73rem; color: #64748b; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: 1px;">
              <span style="font-family: monospace; font-weight: 700; color: #475569;">${item.code}</span> &bull; Cabang ${item.cabang || '-'}
            </div>
          </div>
          <div style="display: flex; align-items: center; gap: 12px; flex-shrink: 0;">
            <div style="font-size: 0.72rem; font-weight: 700; color: #059669; background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 6px; padding: 3px 8px; text-align: right; white-space: nowrap;" id="modalRowGP_${item.code}">
              GP: ${formatRupiah(gpVal)}
            </div>
            <div style="position: relative; width: 200px;">
              <span style="position: absolute; left: 10px; top: 50%; transform: translateY(-50%); font-size: 0.74rem; font-weight: 700; color: #94a3b8; pointer-events: none;">Rp</span>
              <input type="text" 
                     id="modalSalesInput_${item.code}" 
                     data-code="${item.code}" 
                     data-name="${item.name}" 
                     value="${formatRupiahMask(currentVal)}" 
                     placeholder="867.261.886"
                     oninput="onModalSalesRowChange('${item.code}', this)" 
                     class="form-input modal-sales-target-input" 
                     style="padding-left: 32px; padding-right: 12px; text-align: right; font-weight: 700; font-size: 0.88rem; width: 100%; border-radius: 8px; font-family: monospace;">
            </div>
          </div>
        </div>
      `;
    }).join('');
  }

  updateModalTargetSummary();
}

function onModalTeamInputChange(inp) {
  if (inp) {
    const num = parseRupiahMask(inp.value);
    inp.value = num > 0 ? num.toLocaleString('id-ID') : '';
  }
  updateModalTargetSummary();
}

function onModalSalesRowChange(code, inp) {
  const el = inp || document.getElementById(`modalSalesInput_${code}`);
  if (el) {
    const num = parseRupiahMask(el.value);
    el.value = num > 0 ? num.toLocaleString('id-ID') : '';
    const gpEl = document.getElementById(`modalRowGP_${code}`);
    if (gpEl) {
      gpEl.innerText = `GP: ${formatRupiah(Math.round(num * 0.05))}`;
    }
  }
  updateModalTargetSummary();
}

function updateModalTargetSummary() {
  const teamInput = document.getElementById('modalTeamTargetInput');
  const teamVal = teamInput ? parseRupiahMask(teamInput.value) : 0;

  const teamGPEl = document.getElementById('modalTeamGPPreview');
  if (teamGPEl) {
    teamGPEl.innerText = `GP 5%: ${formatRupiah(Math.round(teamVal * 0.05))}`;
  }

  let sumSales = 0;
  const inputs = document.querySelectorAll('.modal-sales-target-input');
  inputs.forEach(inp => {
    sumSales += parseRupiahMask(inp.value);
  });

  const footerTotalEl = document.getElementById('modalFooterTotalSales');
  if (footerTotalEl) {
    footerTotalEl.innerText = formatRupiah(sumSales);
  }

  const statusEl = document.getElementById('modalTargetBalanceStatus');
  if (statusEl) {
    const diff = sumSales - teamVal;
    if (Math.abs(diff) < 1000) {
      statusEl.style.color = '#059669';
      statusEl.innerText = '✅ Seimbang dengan Target Tim';
    } else if (diff > 0) {
      statusEl.style.color = '#2563eb';
      statusEl.innerText = `ℹ️ Sales > Target Tim (+${formatRupiah(diff)})`;
    } else {
      statusEl.style.color = '#d97706';
      statusEl.innerText = `⚠️ Sales < Target Tim (-${formatRupiah(Math.abs(diff))})`;
    }
  }
}

function modalBagiRataSales() {
  const teamInput = document.getElementById('modalTeamTargetInput');
  const teamVal = teamInput ? parseRupiahMask(teamInput.value) : 0;
  const inputs = document.querySelectorAll('.modal-sales-target-input');
  if (inputs.length === 0 || teamVal <= 0) {
    alert('Isi Target Tim terlebih dahulu.');
    return;
  }
  const perSales = Math.round(teamVal / inputs.length);
  inputs.forEach(inp => {
    inp.value = formatRupiahMask(perSales);
    const code = inp.getAttribute('data-code');
    const gpEl = document.getElementById(`modalRowGP_${code}`);
    if (gpEl) gpEl.innerText = `GP: ${formatRupiah(Math.round(perSales * 0.05))}`;
  });
  updateModalTargetSummary();
}

function modalHitungTotalSales() {
  let sumSales = 0;
  const inputs = document.querySelectorAll('.modal-sales-target-input');
  inputs.forEach(inp => {
    sumSales += parseRupiahMask(inp.value);
  });
  const teamInput = document.getElementById('modalTeamTargetInput');
  if (teamInput) {
    teamInput.value = formatRupiahMask(sumSales);
  }
  updateModalTargetSummary();
}

async function saveModalMonthlyTargets() {
  const mSelect = document.getElementById('modalTargetMonthSelect');
  const yInput = document.getElementById('modalTargetYearInput');
  const teamInput = document.getElementById('modalTeamTargetInput');

  const m = mSelect ? parseInt(mSelect.value, 10) : (activeMonth || 11);
  const y = yInput ? parseInt(yInput.value, 10) : (activeYear || 2026);
  const key = getMonthlyTargetKey(m, y);

  const teamTarget = teamInput ? (parseRupiahMask(teamInput.value) || 8447356034) : 8447356034;
  const salesTargets = {};
  const masterList = getMasterSales();

  const inputs = document.querySelectorAll('.modal-sales-target-input');
  inputs.forEach(inp => {
    const code = inp.getAttribute('data-code');
    const name = inp.getAttribute('data-name');
    const val = parseRupiahMask(inp.value);
    if (code) salesTargets[code] = val;
    if (name) salesTargets[name] = val;

    if (m === activeMonth && y === activeYear) {
      const item = masterList.find(x => x.code === code || x.name === name);
      if (item) item.target = val;
    }
  });

  cachedMonthlyTargets[key] = {
    month: m,
    year: y,
    teamTarget: teamTarget,
    salesTargets: salesTargets
  };

  saveMasterSales(masterList);
  await persistMonthlyTargetsToServer();

  closeMonthlyTargetModal();

  if (document.getElementById('adminTargetMonthSelect')) {
    onAdminTargetMonthChange();
  }

  const mName = mSelect ? mSelect.options[mSelect.selectedIndex].text : `Bulan ${m}`;
  showToast(`🎯 Target omzet ${mName} ${y} (${formatRupiah(teamTarget)}) berhasil disimpan dan langsung diperbarui!`);

  processAllReports();
}

function addNewMasterCode() {
  const code = document.getElementById('newMasterCode').value.trim();
  const name = document.getElementById('newMasterName').value.trim().toUpperCase();
  if (!code || !name) {
    alert("Isi kode dan nama PIC sales!");
    return;
  }
  const masterList = getMasterSales();
  masterList.push({ code, name, target: 867261886, active: true });
  saveMasterSales(masterList);
  document.getElementById('newMasterCode').value = '';
  document.getElementById('newMasterName').value = '';
  populateAdminPanel(masterList);
  processAllReports();
}

function toggleSalesActive(index) {
  const masterList = getMasterSales();
  if (masterList[index]) {
    masterList[index].active = !masterList[index].active;
    saveMasterSales(masterList);
    populateAdminPanel(masterList);
    processAllReports();
  }
}

function resetMasterToDefault() {
  if (confirm("Reset seluruh target dan master sales ke master database?")) {
    localStorage.removeItem('gadgetmart_sosmed_master');
    dynamicMasterSales = null;
    fetchWorkspaceSettings();
  }
}

// 11. UNDUH GAMBAR PNG LENGKAP TANPA TERPOTONG SCROLLBAR
function downloadReportAsPNG() {
  if (currentActiveTab === 2) {
    downloadElementAsPNG('report2Container', 'Report2_KPI_Summary_Timegone');
  } else if (currentActiveTab === 3) {
    downloadElementAsPNG('arResultContainer', 'Cek_AR_Invoice_Status');
  } else if (currentActiveTab === 4) {
    downloadElementAsPNG('tabContent4', 'Data_Keep_Customer');
  } else if (currentActiveTab === 5) {
    downloadElementAsPNG('tabContent5', 'Audit_AR_Belum_Sosmed');
  } else if (currentActiveTab === 6) {
    downloadElementAsPNG('tabContent6', 'Arsip_Pencapaian_Bulanan');
  } else {
    downloadElementAsPNG('report1Container', 'Report1_Daily_Achievement_Sosmed');
  }
}

async function downloadElementAsPNG(elementId, filePrefix) {
  const el = document.getElementById(elementId);
  if (!el) {
    alert("Elemen report tidak ditemukan.");
    return;
  }

  // Visual button feedback without mutating layout or page structure
  const btn = (typeof event !== 'undefined' && event && event.currentTarget) 
    ? event.currentTarget 
    : (el.querySelector('.btn-download-themed') || document.getElementById('btnDownloadPNG'));
  const origBtnContent = btn ? btn.innerHTML : '';
  if (btn) {
    btn.disabled = true;
    btn.innerHTML = `<span>⏳ Menyiapkan Gambar...</span>`;
  }

  try {
    // We strictly use onclone hook so the LIVE DOM on user screen is NEVER touched or shifted
    const canvas = await html2canvas(el, {
      scale: 2, // High resolution Retina quality
      useCORS: true,
      logging: false,
      backgroundColor: '#ffffff',
      onclone: (clonedDoc) => {
        const clonedEl = clonedDoc.getElementById(elementId);
        if (!clonedEl) return;

        // 1. Hide all interactive buttons in the exported image
        clonedEl.querySelectorAll('button, .btn, .btn-download-themed, [data-html2canvas-ignore="true"]').forEach(b => {
          b.style.display = 'none';
        });

        // 2. Unroll scroll area completely in the cloned document so all 31 days are visible
        clonedEl.querySelectorAll('.table-responsive, .report1-scroll-area').forEach(sc => {
          sc.style.setProperty('max-height', 'none', 'important');
          sc.style.setProperty('height', 'auto', 'important');
          sc.style.setProperty('overflow', 'visible', 'important');
          sc.style.setProperty('overflow-x', 'visible', 'important');
          sc.style.setProperty('overflow-y', 'visible', 'important');
        });

        // 3. Set sticky elements to static positioning in clone only so html2canvas renders natural order
        clonedEl.querySelectorAll('.col-sticky, thead, thead th, tfoot, tfoot tr, tfoot td').forEach(st => {
          st.style.setProperty('position', 'static', 'important');
          st.style.setProperty('top', 'auto', 'important');
          st.style.setProperty('bottom', 'auto', 'important');
          st.style.setProperty('left', 'auto', 'important');
          st.style.setProperty('box-shadow', 'none', 'important');
        });

        // 4. Force clone container width and remove clipping
        clonedEl.style.setProperty('overflow', 'visible', 'important');
        clonedEl.style.setProperty('width', 'max-content', 'important');
        clonedEl.style.setProperty('max-width', 'none', 'important');

        // 5. Sembunyikan label Nilai DPP, INTERNSHIP, dan HARI INI pada hasil unduh gambar
        clonedEl.querySelectorAll('#modeIndicatorTag, .pill-badge-red, .matrix-intern-badge, .today-tag').forEach(b => {
          b.style.setProperty('display', 'none', 'important');
        });
      }
    });

    const monthNames = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    const mStr = monthNames[Number(activeMonth)] || activeMonth;
    const link = document.createElement('a');
    link.download = `GadgetMart_${filePrefix}_${mStr}_${activeYear}_${new Date().toISOString().slice(0,10)}.png`;
    link.href = canvas.toDataURL('image/png');
    link.click();
  } catch (err) {
    console.error("Gagal membuat PNG:", err);
    alert("Gagal mengunduh gambar PNG. Pastikan tabel ditampilkan.");
  } finally {
    if (btn) {
      btn.disabled = false;
      btn.innerHTML = origBtnContent;
    }
  }
}

// 12. CALCULATION MODE TOGGLE (DPP VS GROSS)
function setCalculationMode(mode) {
  currentCalculationMode = mode;
  const btnDPP = document.getElementById('btnModeDPP');
  const btnGross = document.getElementById('btnModeGross');
  if (btnDPP) btnDPP.classList.toggle('active', mode === 'DPP');
  if (btnGross) btnGross.classList.toggle('active', mode === 'GROSS');
  const tag = document.getElementById('modeIndicatorTag');
  if (tag) tag.innerText = mode === 'DPP' ? 'Nilai DPP (Sebelum PPN 11%)' : 'Nilai Gross (Harga Jual Fisik)';
  processAllReports();
}

// 13. GEMINI AI SMART SALES ASSISTANT
async function executeGeminiPrompt() {
  const input = document.getElementById('geminiPromptInput');
  const prompt = input.value.trim();
  if (!prompt) return;

  const card = document.getElementById('aiResponseCard');
  const body = document.getElementById('aiResponseContent');
  const time = document.getElementById('aiResponseTime');
  card.style.display = 'block';
  time.innerText = new Date().toLocaleTimeString('id-ID');
  body.innerHTML = '<div style="color:var(--crimson-primary);font-weight:700;">✨ Gemini sedang menganalisis query...</div>';

  // 13A. Check if query is checking WhatsApp number e.g. "cek wa 081386413707"
  const waMatch = prompt.match(/(?:wa|whatsapp|nomor|no\s*hp|telepon|hp)?\s*(\+?62\d{8,13}|08\d{8,12})/i);
  if (waMatch) {
    const phone = waMatch[1];
    quickCheckAR(phone);
    body.innerHTML = `<p>📱 <strong>Hasil Pencarian Pelanggan WhatsApp (${phone}):</strong> Layar telah beralih ke <strong>Tab 3 (Cek AR & WhatsApp)</strong> untuk menampilkan profil pelanggan dan rincian seluruh produk yang pernah dibeli!</p>`;
    return;
  }

  // 13B. Check if query is checking AR number e.g. "cek ar 260274906"
  const arMatch = prompt.match(/\b(26\d{7})\b/);
  if (arMatch) {
    const docNo = arMatch[1];
    quickCheckAR(docNo);
    body.innerHTML = `<p>🔍 <strong>Hasil Pengecekan AR ${docNo}:</strong> Layar telah beralih ke <strong>Tab 2 (Cek AR & WhatsApp)</strong> untuk menampilkan verifikasi kode sales sosmed dan rincian produk per item.</p>`;
    return;
  }

  // 13C. Check if query is asking about Keep data
  if (prompt.toLowerCase().includes('keep')) {
    switchTab(3);
    body.innerHTML = `<p>📋 <strong>Layar Beralih ke Tab 3 (Data Keep Customer):</strong> Menampilkan data keep Google Sheets dengan filter Kode Sosmed, Status, dan Periode. Filter dapat disesuaikan langsung di layar.</p>`;
    return;
  }

  const apiKey = localStorage.getItem('gemini_api_key') || DEFAULT_GEMINI_API_KEY;
  const model = localStorage.getItem('gemini_model') || DEFAULT_GEMINI_MODEL;

  if (apiKey) {
    try {
      const context = {
        totalAchieve: document.getElementById('kpiTotalAchieve').innerText,
        totalGP: document.getElementById('kpiTotalGP').innerText,
        timegone: `${timegonePct}%`,
        targetGP: document.getElementById('kpiTargetGP').innerText
      };
      const res = await fetch(`https://generativelanguage.googleapis.com/v1beta/models/${model}:generateContent?key=${apiKey}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          contents: [{ parts: [{ text: `Kamu adalah Senior Commercial Analyst GadgetMart. Berikan evaluasi eksekutif berdasarkan data berikut: ${JSON.stringify(context)}. Pertanyaan: "${prompt}". Jawab singkat, padat, dan tajam dalam Bahasa Indonesia.` }] }]
        })
      });
      const data = await res.json();
      if (data.candidates && data.candidates[0].content) {
        body.innerHTML = data.candidates[0].content.parts[0].text.replace(/\n/g, '<br>').replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
        handlePromptHighlight(prompt);
        return;
      }
    } catch(e) { console.warn("Gemini API call fallback to local engine:", e); }
  }

  // Fallback Smart Local Engine
  setTimeout(() => {
    const q = prompt.toLowerCase();
    let text = '';
    if (q.includes('hari ini') || q.includes('daily')) {
      switchTab(1);
      setReportViewMode('r1');
      const row = parsedDailyMatrix[lastActiveDay] || {};
      text = `<p>📌 <strong>Laporan Harian per Tgl ${row.dateStr}:</strong> Total achieve hari ini adalah <strong>${formatRupiah(row.totalDay)}</strong> dengan rata-rata per PIC <strong>${formatRupiah(row.avg)}</strong>. Baris tanggal ini telah disorot di Tab 1!</p>`;
      handlePromptHighlight(prompt);
    } else if (q.includes('timegone') || q.includes('gp') || q.includes('kpi')) {
      switchTab(1);
      setReportViewMode('r2');
      text = `<p>🎯 <strong>Evaluasi KPI vs Timegone (${timegonePct}%):</strong> Capaian omzet tim berada di posisi <strong>${document.getElementById('kpiProgressPct').innerText}</strong> (Status: <strong>🖤 On Track</strong>). Perhatikan performa GP yang masih perlu didorong menuju target 5%!</p>`;
    } else {
      text = `<p>Data berhasil dievaluasi untuk <em>"${prompt}"</em>. Total pencapaian tim per tanggal terakhir adalah <strong>${document.getElementById('kpiTotalAchieve').innerText}</strong>.</p>`;
    }
    body.innerHTML = text;
  }, 350);
}

function handlePromptHighlight(prompt) {
  document.querySelectorAll('.row-highlight').forEach(el => el.classList.remove('row-highlight'));
  const targetTr = document.getElementById(`row-date-${lastActiveDay}`);
  if (targetTr) {
    targetTr.classList.add('row-highlight');
    targetTr.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }
}

function quickPrompt(text) {
  document.getElementById('geminiPromptInput').value = text;
  executeGeminiPrompt();
}

function resetTableHighlight() {
  document.querySelectorAll('.row-highlight').forEach(el => el.classList.remove('row-highlight'));
}

function filterTableDate(query) {
  const q = query.trim().toLowerCase();
  for (let d = 1; d <= daysInMonth; d++) {
    const tr = document.getElementById(`row-date-${d}`);
    if (!tr) continue;
    const dateStr = parsedDailyMatrix[d].dateStr;
    tr.style.display = (!q || dateStr.includes(q)) ? '' : 'none';
  }
}

function handleTurnoverFileSelect(e) {
  const file = e.target.files[0];
  if (!file) return;

  const fileNameLower = (file.name || '').toLowerCase();
  if (fileNameLower.includes('croselling') || fileNameLower.includes('crosselling')) {
    handleCrosellingFileSelect(e);
    return;
  }

  const fileSizeMb = (file.size / (1024 * 1024)).toFixed(1);
  showSaveToast(`⏳ Sedang membaca file Excel (${fileSizeMb} MB)... Mohon tunggu beberapa detik.`);
  const reader = new FileReader();
  reader.onload = async (evt) => {
    try {
      const buffer = evt.target.result;
      const jsonData = readTurnoverJsonFromBuffer(buffer);
      if (!jsonData || jsonData.length === 0) {
        alert("File Excel turnover kosong atau sheet transaksi tidak terbaca!");
        return;
      }
      // Check if it's actually croselling data (has 'No HP Customer' and not 'DPP')
      const firstRow = jsonData[0] || {};
      if ('No HP Customer' in firstRow && !('DPP' in firstRow)) {
        rawCrosellingRows = jsonData;
        const updateTs = getFormattedTimestamp();
        await saveFileToIndexedDB('croselling_file', buffer);
        localStorage.setItem('gadgetmart_croselling_timestamp', updateTs);
        updateCrosellingIndicator(`File Cross Selling terupdate per ${updateTs}`);
        saveExcelToServer(buffer, 'croselling');
        if (typeof runARMissingSosmedAudit === 'function') {
          runARMissingSosmedAudit();
        }
        alert(`✅ File terdeteksi sebagai data Cross Selling (${jsonData.length.toLocaleString('id-ID')} baris data)!\nDatabase Cek AR & Audit AR telah diperbarui.`);
        return;
      }

      rawTurnoverRows = jsonData;
      const updateTs = getFormattedTimestamp();
      await saveFileToIndexedDB('turnover_file', buffer);
      localStorage.setItem('gadgetmart_turnover_timestamp', updateTs);
      localStorage.setItem('gadgetmart_turnover_is_custom', 'true');
      updateTurnoverIndicator('Database Turnover Realtime (MySQL)');
      saveExcelToServer(buffer, 'turnover');
      processAllReports();
      alert(`✅ Berhasil mengunggah file turnover (${jsonData.length.toLocaleString('id-ID')} baris transaksi)!\nDashboard & Laporan Pencapaian telah diperbarui dan data tersimpan permanen.`);
    } catch (err) {
      console.error("Gagal membaca file turnover:", err);
      alert(`Gagal membaca file Excel turnover: ${err.message || 'Format file atau memori peramban tidak mencukupi'}.`);
    }
  };
  reader.readAsArrayBuffer(file);
}

function handleCrosellingFileSelect(e) {
  const file = e.target.files[0];
  if (!file) return;
  const fileSizeMb = (file.size / (1024 * 1024)).toFixed(1);
  showSaveToast(`⏳ Sedang membaca file Cross Selling (${fileSizeMb} MB)... Mohon tunggu beberapa detik.`);
  const reader = new FileReader();
  reader.onload = async (evt) => {
    try {
      const buffer = evt.target.result;
      const workbook = XLSX.read(buffer, { type: 'array' });
      const sheetName = workbook.SheetNames[0];
      const sheet = workbook.Sheets[sheetName];
      const jsonData = XLSX.utils.sheet_to_json(sheet);
      if (!jsonData || jsonData.length === 0) {
        alert("File Excel Cross Selling kosong atau tidak terbaca!");
        return;
      }
      rawCrosellingRows = jsonData;
      const updateTs = getFormattedTimestamp();
      await saveFileToIndexedDB('croselling_file', buffer);
      localStorage.setItem('gadgetmart_croselling_timestamp', updateTs);
      updateCrosellingIndicator(`File Cross Selling terupdate per ${updateTs} (Superadmin Upload)`);
      uploadCrosellingFileToServer(buffer, file.name);
      if (typeof runARMissingSosmedAudit === 'function') {
        runARMissingSosmedAudit();
      }
      alert(`✅ Berhasil membaca file Cross Selling (${jsonData.length.toLocaleString('id-ID')} baris data)!\nProses sinkronisasi ke server sedang berjalan di latar belakang...`);
      if (document.getElementById('arInputSearch') && document.getElementById('arInputSearch').value.trim()) {
        executeARSearch();
      }
    } catch (err) {
      console.error("Gagal membaca file cross selling:", err);
      alert("Gagal membaca file Excel Cross Selling. Pastikan format file valid.");
    }
  };
  reader.readAsArrayBuffer(file);
}

// UPLOAD & CHUNKED SYNC ENGINE FOR CROSS SELLING (SUPERADMIN TO ALL PCS)
async function uploadCrosellingFileToServer(buffer, originalName = 'CROSSELLING-12102026.xlsx') {
  const chunkSize = 2.5 * 1024 * 1024; // 2.5 MB per chunk (aman dari batas 4.5MB Vercel)
  const totalSize = buffer.byteLength;

  if (totalSize <= chunkSize) {
    try {
      showSaveToast(`⏳ Menyinkronkan file Cross Selling ke server pusat...`);
      const res = await fetch('/api/save-excel?type=croselling', {
        method: 'POST',
        headers: { 'Content-Type': 'application/octet-stream' },
        body: buffer
      });
      if (res.ok) {
        const data = await res.json();
        showSaveToast(`✅ Database Cross Selling tersimpan di server & otomatis tersinkron ke seluruh PC!`);
        if (data.mtimeMs) lastKnownSyncStatus.crosellingMtime = data.mtimeMs;
      } else {
        const err = await res.json().catch(() => ({}));
        showSaveToast(`⚠️ ${err.error || 'Gagal sinkron ke server'}`);
      }
    } catch (e) {
      console.warn('Gagal upload single request:', e);
    }
    return;
  }

  // Chunked upload untuk file besar (> 2.5 MB)
  const totalChunks = Math.ceil(totalSize / chunkSize);
  const uploadId = 'cross_' + Date.now() + '_' + Math.random().toString(36).substring(2, 8);
  showSaveToast(`⏳ Memulai sinkronisasi file (${(totalSize / 1024 / 1024).toFixed(1)} MB) ke server...`);

  for (let i = 0; i < totalChunks; i++) {
    const start = i * chunkSize;
    const end = Math.min(start + chunkSize, totalSize);
    const chunkBlob = buffer.slice(start, end);
    const percent = Math.round(((i + 1) / totalChunks) * 100);
    showSaveToast(`⏳ Menyinkronkan data ke server: ${percent}% (bagian ${i + 1}/${totalChunks})...`);

    try {
      const res = await fetch('/api/upload-excel-chunk', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/octet-stream',
          'X-Upload-Id': uploadId,
          'X-Chunk-Index': String(i),
          'X-Total-Chunks': String(totalChunks),
          'X-File-Type': 'croselling',
          'X-Original-Filename': originalName
        },
        body: chunkBlob
      });

      if (!res.ok) {
        const err = await res.json().catch(() => ({}));
        showSaveToast(`⚠️ Gagal pada bagian ${i + 1}: ${err.error || 'Server error'}`);
        return;
      }

      const resData = await res.json();
      if (resData.completed) {
        showSaveToast(`✅ Berhasil! File Cross Selling telah tersimpan di Server & otomatis tersinkron ke semua PC staf.`);
        if (resData.mtimeMs) lastKnownSyncStatus.crosellingMtime = resData.mtimeMs;
      }
    } catch (e) {
      console.error('Error uploading chunk:', e);
      showSaveToast(`⚠️ Gangguan jaringan saat menyinkronkan file.`);
      return;
    }
  }
}

// FORCE SYNC DARI SERVER (UNTUK AKUN STAF / MANUAL CHECK)
async function forceSyncCrosellingFromServer() {
  showSaveToast('⏳ Memeriksa pembaruan database Cross Selling dari Superadmin...');
  try {
    const resStatus = await fetch(`/api/database-status?t=${Date.now()}`, { cache: 'no-store' });
    if (!resStatus.ok) throw new Error('Gagal terhubung ke server');
    const s = await resStatus.json();
    
    const res = await fetch(`/api/get-excel?type=croselling&t=${Date.now()}`);
    if (!res.ok) throw new Error('File belum tersedia di server');
    
    const buf = await res.arrayBuffer();
    parseCrosellingBuffer(buf);
    await saveFileToIndexedDB('croselling_file', buf);
    const uploader = (s.croselling && s.croselling.uploader) || 'Superadmin';
    const ts = getFormattedTimestamp();
    localStorage.setItem('gadgetmart_croselling_timestamp', ts);
    updateCrosellingIndicator(`File Cross Selling terupdate per ${ts} (Sinkron dari ${uploader})`);
    showSaveToast(`✅ Sukses! Database Cross Selling telah tersinkronisasi terbaru dari ${uploader}.`);
  } catch (err) {
    console.error('Gagal force sync:', err);
    showSaveToast(`⚠️ Gagal sinkronisasi: ${err.message || 'Server belum memiliki data custom'}`);
  }
}
window.forceSyncCrosellingFromServer = forceSyncCrosellingFromServer;

function updateCrosellingIndicator(text) {
  const el = document.getElementById('crosellingUpdateText');
  if (el) el.innerText = text;
}

// Function alias for backwards compatibility
function handleFileSelect(e) {
  handleTurnoverFileSelect(e);
}

const dropZone = document.getElementById('dropZone');
if (dropZone) {
  dropZone.addEventListener('dragover', (e) => { e.preventDefault(); });
  dropZone.addEventListener('dragleave', (e) => { e.preventDefault(); });
  dropZone.addEventListener('drop', (e) => {
    e.preventDefault();
    alert('ℹ️ Seluruh upload file data SAP (Cross-Selling & Turnover) kini dipusatkan di 1 Pintu: Pusat Unggah Data.\nSilakan gunakan menu Pusat Unggah Data.');
  });
}

// Dedicated Cross Selling dropzone (diarahkan ke Pusat Unggah Data)
const crosellingDropZone = document.getElementById('crosellingDropZone');
if (crosellingDropZone) {
  crosellingDropZone.addEventListener('dragover', (e) => { e.preventDefault(); });
  crosellingDropZone.addEventListener('dragleave', (e) => { e.preventDefault(); });
  crosellingDropZone.addEventListener('drop', (e) => {
    e.preventDefault();
    alert('ℹ️ Seluruh upload file data SAP (Cross-Selling & Turnover) kini dipusatkan di 1 Pintu: Pusat Unggah Data.\nSilakan gunakan menu Pusat Unggah Data.');
  });
}

// ==========================================================================
// 14. REALTIME CROSS-DEVICE SYNC ENGINE & SERVER DUAL-LOADER
// ==========================================================================
let lastKnownSyncStatus = {
  turnoverMtime: 0,
  crosellingMtime: 0,
  archivesMtime: 0,
  targetsMtime: 0,
  photosMtime: 0,
  keepMtime: 0
};

// LOAD BOTH DEFAULT EXCEL FILES - PRIORITASKAN CUSTOM UPLOAD (DATABASE / INDEXEDDB) AGAR DATA TIDAK HILANG SAAT REFRESH
async function loadAllDefaultFiles() {
  const statusTitle = document.getElementById('fileStatusTitle');
  if (statusTitle) statusTitle.innerText = 'Menghubungkan ke Server Database...';
  
  // 1. Fetch turnover.xlsx / SQL Database Records:
  let turnoverLoaded = false;

  // A0. Prioritas Utama: Ambil langsung dari Database SQL MySQL (/api/turnover-records) untuk kecepatan maksimal & anti-kosong
  try {
    const resTurnoverJson = await fetch(`/api/turnover-records?format=client&sosmed_only=1&t=${Date.now()}`);
    if (resTurnoverJson.ok) {
      const dataTurnover = await resTurnoverJson.json();
      if (dataTurnover && dataTurnover.success && Array.isArray(dataTurnover.rows) && dataTurnover.rows.length > 0) {
        rawTurnoverRows = dataTurnover.rows;
        turnoverLoaded = true;
        const detected = autoDetectTurnoverMonth(dataTurnover.rows);
        if (detected) {
          activeMonth = detected.month;
          activeYear = detected.year;
          daysInMonth = new Date(activeYear, activeMonth, 0).getDate();
          const dashSel = document.getElementById('dashFilterMonth');
          if (dashSel) dashSel.value = String(activeMonth);
        }
        updateTurnoverIndicator('Database Turnover Realtime (MySQL)');
        processAllReports();
        updateDatabaseStatus();
        console.log(`✅ ${dataTurnover.rows.length} transaksi turnover dimuat langsung dari Database SQL!`);
      }
    }
  } catch (e) {
    console.warn('Gagal fetch turnover JSON dari database server:', e);
  }

  // A. Fallback jika API JSON gagal: Ambil dari Database Server (/api/get-excel?type=turnover)
  if (!turnoverLoaded) {
    try {
      const resTurnover = await fetch(`/api/get-excel?type=turnover&t=${Date.now()}`);
      if (resTurnover.ok) {
        const isDbCustom = resTurnover.headers.get('X-Custom-File') === 'true';
        const serverTs = resTurnover.headers.get('X-File-Timestamp');
        const uploader = resTurnover.headers.get('X-File-Uploader') || 'Superadmin';
        const buf1 = await resTurnover.arrayBuffer();
        if (buf1 && buf1.byteLength > 100) {
          parseTurnoverBuffer(buf1);
          turnoverLoaded = true;
          await saveFileToIndexedDB('turnover_file', buf1);
          localStorage.setItem('gadgetmart_turnover_is_custom', 'true');
          const ts = serverTs ? new Date(serverTs).toLocaleString('id-ID') : getFormattedTimestamp();
          localStorage.setItem('gadgetmart_turnover_timestamp', ts);
          updateTurnoverIndicator('Database Turnover Realtime (MySQL)');
          console.log('✅ turnover.xlsx dimuat dari database server!');
        }
      }
    } catch (e) {
      console.warn('Gagal fetch turnover dari server:', e);
    }
  }

  // B. Fallback ke IndexedDB jika koneksi server gagal/offline
  if (!turnoverLoaded) {
    try {
      const cachedTurnover = await getFileFromIndexedDB('turnover_file');
      if (cachedTurnover && cachedTurnover.byteLength > 100) {
        parseTurnoverBuffer(cachedTurnover);
        turnoverLoaded = true;
        updateTurnoverIndicator('Database Turnover Realtime (MySQL)');
        console.log('✅ turnover.xlsx dimuat dari IndexedDB lokal!');
      }
    } catch (e) {}
  }

  // C. Fallback ke file statis jika server belum punya custom upload
  if (!turnoverLoaded) {
    try {
      const resTurnover = await fetch(`/workspace-sosmed/turnover.xlsx?t=${Date.now()}`);
      if (resTurnover.ok) {
        const buf1 = await resTurnover.arrayBuffer();
        if (buf1 && buf1.byteLength > 100) {
          parseTurnoverBuffer(buf1);
          turnoverLoaded = true;
          updateTurnoverIndicator('Database Turnover Realtime (MySQL)');
        }
      }
    } catch (e) {}
  }

  // 2. Fetch CROSSELLING in Background (Async Non-blocking agar Report Matrix langsung tampil instan)
  loadCrosellingDataAsync();

  // Inisialisasi status sync server baseline
  try {
    const resStatus = await fetch(`/api/database-status?t=${Date.now()}`, { cache: 'no-store' });
    if (resStatus.ok) {
      const s = await resStatus.json();
      if (s.turnover && s.turnover.mtimeMs) lastKnownSyncStatus.turnoverMtime = s.turnover.mtimeMs;
      if (s.archives && s.archives.mtimeMs) lastKnownSyncStatus.archivesMtime = s.archives.mtimeMs;
      if (s.croselling && s.croselling.mtimeMs) lastKnownSyncStatus.crosellingMtime = s.croselling.mtimeMs;
      if (s.targets && s.targets.mtimeMs) lastKnownSyncStatus.targetsMtime = s.targets.mtimeMs;
      if (s.photos && s.photos.mtimeMs) lastKnownSyncStatus.photosMtime = s.photos.mtimeMs;
      if (s.keep && s.keep.mtimeMs) lastKnownSyncStatus.keepMtime = s.keep.mtimeMs;
    }
  } catch(e) {}
}

// Background Loader untuk Google Sheets / Croselling XLSX (tidak memblokir render Report Matrix)
function updateAuditCrosellingSyncBanner(meta = {}) {
  const textEl = document.getElementById('auditCrosellingSyncText');
  const countEl = document.getElementById('auditCrosellingCountPill');
  const batchEl = document.getElementById('auditCrosellingBatchPill');

  const count = Number(meta.count || (Array.isArray(rawCrosellingRows) ? rawCrosellingRows.length : 0));
  const uploader = meta.uploader || 'Superadmin';
  const batch = meta.batch || '1x Upload Sinkron';

  let formattedTime = 'Belum diketahui';
  if (meta.uploadedAt) {
    try {
      const d = new Date(meta.uploadedAt);
      if (!isNaN(d.getTime())) {
        formattedTime = d.toLocaleString('id-ID', {
          day: 'numeric',
          month: 'short',
          year: 'numeric',
          hour: '2-digit',
          minute: '2-digit',
          timeZone: 'Asia/Makassar',
        }) + ' WITA';
      } else {
        formattedTime = String(meta.uploadedAt);
      }
    } catch (e) {
      formattedTime = String(meta.uploadedAt);
    }
  }

  if (textEl) {
    textEl.textContent = `Terupdate per ${formattedTime} (oleh ${uploader})`;
  }
  if (countEl) {
    countEl.textContent = `${count.toLocaleString('id-ID')} Data Transaksi`;
  }
  if (batchEl) {
    batchEl.textContent = batch;
  }
}

async function loadCrosellingDataAsync() {
  let crosellingLoaded = false;

  // A0. Prioritas Utama: Ambil langsung dari Database SQL MySQL (/api/croselling-records) untuk kecepatan maksimal O(1) & anti-lag
  try {
    const resCrossJson = await fetch(`/api/croselling-records?format=client&sosmed_only=1&t=${Date.now()}`);
    if (resCrossJson.ok) {
      const dataCross = await resCrossJson.json();
      if (dataCross && dataCross.success && Array.isArray(dataCross.rows) && dataCross.rows.length > 0) {
        rawCrosellingRows = dataCross.rows;
        crosellingLoaded = true;
        console.log(`✅ ${dataCross.rows.length} data cross-selling dimuat langsung dari Database SQL!`);
        updateAuditCrosellingSyncBanner({
          uploadedAt: dataCross.last_uploaded_at,
          uploader: dataCross.last_uploader,
          count: dataCross.total_count || dataCross.rows.length,
          batch: dataCross.batch_label || '1x Upload Sinkron',
        });
        updateDatabaseStatus();
        if (typeof rawTurnoverRows !== 'undefined' && rawTurnoverRows.length > 0 && typeof processAllReports === 'function') {
          processAllReports();
        }
      }
    }
  } catch (e) {
    console.warn('Gagal fetch cross-selling JSON dari database server:', e);
  }

  if (!crosellingLoaded) {
    try {
      const resCroselling = await fetch(`/api/get-excel?type=croselling&t=${Date.now()}`);
      if (resCroselling.ok) {
        const uploader = resCroselling.headers.get('X-File-Uploader') || 'Superadmin';
        const serverTs = resCroselling.headers.get('X-File-Timestamp');
        const buf2 = await resCroselling.arrayBuffer();
        parseCrosellingBuffer(buf2);
        crosellingLoaded = true;
        await saveFileToIndexedDB('croselling_file', buf2);
        const ts = serverTs ? new Date(serverTs).toLocaleString('id-ID') : (localStorage.getItem('gadgetmart_croselling_timestamp') || 'Default Sistem');
        localStorage.setItem('gadgetmart_croselling_timestamp', ts);
        updateCrosellingIndicator(`File Cross Selling terupdate per ${ts} (Sinkron dari ${uploader})`);
      }
    } catch(e) {}
  }

  if (!crosellingLoaded) {
    try {
      const cachedCroselling = await getFileFromIndexedDB('croselling_file');
      if (cachedCroselling) {
        parseCrosellingBuffer(cachedCroselling);
        crosellingLoaded = true;
        const ts = localStorage.getItem('gadgetmart_croselling_timestamp') || 'Tersimpan di Peramban';
        updateCrosellingIndicator(`File Cross Selling terupdate per ${ts}`);
      }
    } catch (e) {}
  }

  if (!crosellingLoaded) {
    try {
      const resCroselling = await fetch(`/workspace-sosmed/CROSSELLING-12102026.xlsx?t=${Date.now()}`);
      if (resCroselling.ok) {
        const buf2 = await resCroselling.arrayBuffer();
        parseCrosellingBuffer(buf2);
        crosellingLoaded = true;
        const ts = localStorage.getItem('gadgetmart_croselling_timestamp') || 'Default Sistem (12/10/2026)';
        updateCrosellingIndicator(`File Cross Selling terupdate per ${ts}`);
      }
    } catch (e) {}
  }

  if (!crosellingLoaded) {
    updateCrosellingIndicator('Belum diunggah di browser ini');
  }
}

// REALTIME POLLING: MENDETEKSI PERUBAHAN & EDIT DARI LAPTOP LAIN SECARA LIVE
async function pollServerSyncStatus() {
  try {
    const res = await fetch(`/api/database-status?t=${Date.now()}`, { cache: 'no-store' });
    if (!res.ok) return;
    const status = await res.json();
    if (!status) return;

    // A. Deteksi jika turnover.xlsx diperbarui dari laptop lain
    if (status.turnover && status.turnover.exists && status.turnover.mtimeMs) {
      if (lastKnownSyncStatus.turnoverMtime && status.turnover.mtimeMs > lastKnownSyncStatus.turnoverMtime) {
        console.log('🔄 [Sync Engine] File turnover.xlsx baru terdeteksi dari laptop lain!');
        lastKnownSyncStatus.turnoverMtime = status.turnover.mtimeMs;
        let resTurnover = await fetch(`/api/get-excel?type=turnover&t=${Date.now()}`);
        if (!resTurnover.ok) {
          resTurnover = await fetch(`/workspace-sosmed/turnover.xlsx?t=${Date.now()}`);
        }
        if (resTurnover.ok) {
          const buf = await resTurnover.arrayBuffer();
          parseTurnoverBuffer(buf);
          await saveFileToIndexedDB('turnover_file', buf);
          processAllReports();
          const uploader = status.turnover.uploader || 'Superadmin';
          updateTurnoverIndicator('Database Turnover Realtime (MySQL)');
          showSaveToast('🔄 File turnover.xlsx telah diperbarui otomatis dari server!');
        }
      } else if (!lastKnownSyncStatus.turnoverMtime) {
        lastKnownSyncStatus.turnoverMtime = status.turnover.mtimeMs;
      }
    }

    // B. Deteksi jika Arsip Bulanan / Gross Profit diedit dari laptop lain
    if (status.archives && status.archives.exists && status.archives.mtimeMs) {
      if (lastKnownSyncStatus.archivesMtime && status.archives.mtimeMs > lastKnownSyncStatus.archivesMtime) {
        console.log('🔄 [Sync Engine] Arsip bulanan / Gross Profit diperbarui dari laptop lain!');
        lastKnownSyncStatus.archivesMtime = status.archives.mtimeMs;
        const resArc = await fetch(`/api/monthly-archives?t=${Date.now()}`);
        if (resArc.ok) {
          cachedMonthlyArchives = await resArc.json();
          localStorage.setItem('gadgetmart_sosmed_archives', JSON.stringify(cachedMonthlyArchives));
          renderArchiveGrid();
          renderMonthToMonthCharts();
          showSaveToast('🔄 Data arsip bulanan & Gross Profit telah diperbarui otomatis dari laptop lain!');
        }
      } else if (!lastKnownSyncStatus.archivesMtime) {
        lastKnownSyncStatus.archivesMtime = status.archives.mtimeMs;
      }
    }

    // C. Deteksi jika File Cross Selling diperbarui dari laptop lain / Superadmin
    if (status.croselling && status.croselling.exists && status.croselling.mtimeMs) {
      if (lastKnownSyncStatus.crosellingMtime && status.croselling.mtimeMs > lastKnownSyncStatus.crosellingMtime) {
        console.log('🔄 [Sync Engine] File Cross Selling baru terdeteksi dari Superadmin!');
        lastKnownSyncStatus.crosellingMtime = status.croselling.mtimeMs;
        await loadCrosellingDataAsync();
        const uploader = status.croselling.uploader || 'Superadmin';
        const ts = getFormattedTimestamp();
        localStorage.setItem('gadgetmart_croselling_timestamp', ts);
        updateCrosellingIndicator(`File Cross Selling terupdate per ${ts} (Sinkron dari ${uploader})`);
        showSaveToast(`🔄 Database Cross Selling telah diperbarui otomatis dari ${uploader}!`);
      } else if (!lastKnownSyncStatus.crosellingMtime) {
        lastKnownSyncStatus.crosellingMtime = status.croselling.mtimeMs;
      }
    }

    // D. Deteksi jika Target Bulanan diedit dari laptop lain
    if (status.targets && status.targets.exists && status.targets.mtimeMs) {
      if (lastKnownSyncStatus.targetsMtime && status.targets.mtimeMs > lastKnownSyncStatus.targetsMtime) {
        lastKnownSyncStatus.targetsMtime = status.targets.mtimeMs;
        await loadMonthlyTargets();
        renderMonthToMonthCharts();
      } else if (!lastKnownSyncStatus.targetsMtime) {
        lastKnownSyncStatus.targetsMtime = status.targets.mtimeMs;
      }
    }

    // E. Deteksi jika Foto Sales diedit dari laptop lain
    if (status.photos && status.photos.exists && status.photos.mtimeMs) {
      if (lastKnownSyncStatus.photosMtime && status.photos.mtimeMs > lastKnownSyncStatus.photosMtime) {
        lastKnownSyncStatus.photosMtime = status.photos.mtimeMs;
        await loadSalesPhotos();
        renderSalesLeaderboard('omzet');
      } else if (!lastKnownSyncStatus.photosMtime) {
        lastKnownSyncStatus.photosMtime = status.photos.mtimeMs;
      }
    }
  } catch (err) {
    // Silent fail if network briefly disconnected
  }
}

// ==========================================
// REALTIME SYNC ENGINE (OPTIMIZED FOR CPANEL)
// ==========================================
// Catatan: SSE /api/events legacy telah dihapus untuk mencegah reconnect loop 404 setiap 3 detik.
let liveEventsSource = null;

function initLiveEventsSSE() {
  // Dinonaktifkan: endpoint /api/events legacy tidak dipakai di produksi Laravel cPanel.
  if (liveEventsSource) {
    try { liveEventsSource.close(); } catch (e) {}
    liveEventsSource = null;
  }
}

let syncEngineInterval = null;
function startRealtimeSyncEngine() {
  if (syncEngineInterval) clearInterval(syncEngineInterval);
  // Cek pembaruan file Excel/DB berkala setiap 5 menit (hanya saat tab aktif & di modul relevan)
  syncEngineInterval = setInterval(() => {
    if (typeof shouldPollSyncStatusForCurrentTab === 'function' ? shouldPollSyncStatusForCurrentTab() : !document.hidden) {
      pollServerSyncStatus();
    }
  }, typeof SYNC_STATUS_INTERVAL_MS !== 'undefined' ? SYNC_STATUS_INTERVAL_MS : 300000);

  // Mulai polling format keep terkontrol (30 detik, hanya saat tab Keep/AR aktif & tidak di-minimize)
  try {
    startKeepRealtimePolling();
  } catch (e) {
    console.warn('startKeepRealtimePolling error:', e);
  }
}


// Legacy function alias
function loadDefaultTurnover() {
  loadAllDefaultFiles();
}

// 15. EXPORT EXCEL
function exportActiveReport() {
  const wb = XLSX.utils.book_new();
  const tbl1 = document.getElementById('matrixTable');
  const ws1 = XLSX.utils.table_to_sheet(tbl1);
  XLSX.utils.book_append_sheet(wb, ws1, "DAILY_ACHIEVEMENT");

  const tbl2 = document.getElementById('kpiSummaryTable');
  const ws2 = XLSX.utils.table_to_sheet(tbl2);
  XLSX.utils.book_append_sheet(wb, ws2, "KPI_SUMMARY_GP");

  XLSX.writeFile(wb, `GadgetMart_Sosmed_Achievement_Report_${activeMonth}_${activeYear}.xlsx`);
}

// 16. MODALS
function openGeminiModal() {
  document.getElementById('geminiModal').style.display = 'flex';
  document.getElementById('geminiApiKeyInput').value = localStorage.getItem('gemini_api_key') || DEFAULT_GEMINI_API_KEY;
  document.getElementById('geminiModelSelect').value = localStorage.getItem('gemini_model') || DEFAULT_GEMINI_MODEL;
}
function closeGeminiModal() { document.getElementById('geminiModal').style.display = 'none'; }
function saveGeminiConfig() {
  localStorage.setItem('gemini_api_key', document.getElementById('geminiApiKeyInput').value.trim());
  localStorage.setItem('gemini_model', document.getElementById('geminiModelSelect').value);
  alert("Konfigurasi Gemini API berhasil disimpan!");
  closeGeminiModal();
}
function openFormulaModal() { document.getElementById('formulaModal').style.display = 'flex'; }
function closeFormulaModal() { document.getElementById('formulaModal').style.display = 'none'; }

// ==========================================================================
// 16. DASHBOARD INTERACTIVE FILTERS & REVENUE / GP METRICS ENGINE
// ==========================================================================
function populateDashboardFilterDropdowns() {
  const cabangSel = document.getElementById('dashFilterCabang');
  const salesSel = document.getElementById('dashFilterSales');
  if (!cabangSel || !salesSel) return;

  const currentCabang = dashFilters.cabang;
  const currentSales = dashFilters.sales;

  // Cabang list from rawTurnoverRows
  const cabSet = new Set();
  if (rawTurnoverRows) {
    rawTurnoverRows.forEach(r => {
      const c = String(r['Cabang'] || r['SalesCabang'] || '').trim();
      if (c && c !== 'undefined') cabSet.add(c);
    });
  }
  const sortedCabang = Array.from(cabSet).sort();
  cabangSel.innerHTML = '<option value="all">Semua Cabang Toko</option>' + 
    sortedCabang.map(c => {
      const label = CABANG_NAMES[c] || c;
      return `<option value="${c}" ${c === currentCabang ? 'selected' : ''}>${label}</option>`;
    }).join('');

  // Sales list from active PICs
  const masterList = getMasterSales().filter(x => x.active);
  salesSel.innerHTML = '<option value="all">Semua PIC Sales Sosmed</option>' + 
    masterList.map(s => `<option value="${s.code}" ${s.code === currentSales ? 'selected' : ''}>${s.name} (${s.code})</option>`).join('');
}

function setDashCalculationMode(mode) {
  dashFilters.mode = mode;
  setCalculationMode(mode);
  const btnDPP = document.getElementById('dashBtnDPP');
  const btnGross = document.getElementById('dashBtnGross');
  if (btnDPP) btnDPP.classList.toggle('active', mode === 'DPP');
  if (btnGross) btnGross.classList.toggle('active', mode === 'GROSS');
  applyDashboardFilters();
}

function resetDashboardFilters() {
  const currentMonth = String(new Date().getMonth() + 1);
  dashFilters = { month: currentMonth, cabang: 'all', sales: 'all', mode: currentCalculationMode };
  const mSel = document.getElementById('dashFilterMonth');
  const cSel = document.getElementById('dashFilterCabang');
  const sSel = document.getElementById('dashFilterSales');
  if (mSel) {
    mSel.value = currentMonth;
    if (!mSel.value) mSel.value = 'all';
  }
  if (cSel) cSel.value = 'all';
  if (sSel) sSel.value = 'all';
  applyDashboardFilters();
}

function applyDashboardFilters() {
  const mSel = document.getElementById('dashFilterMonth');
  const cSel = document.getElementById('dashFilterCabang');
  const sSel = document.getElementById('dashFilterSales');

  if (mSel) dashFilters.month = mSel.value;
  if (cSel) dashFilters.cabang = cSel.value;
  if (sSel) dashFilters.sales = sSel.value;

  const targetMonth = dashFilters.month === 'all' ? null : parseInt(dashFilters.month, 10);
  const targetCabang = dashFilters.cabang;
  const targetSales = dashFilters.sales;
  const isDPP = (currentCalculationMode === 'DPP');

  let totalRev = 0;
  let totalGP = 0;
  const dealDocs = new Set();

  if (rawTurnoverRows && rawTurnoverRows.length > 0) {
    rawTurnoverRows.forEach(r => {
      // 1. Cabang filter
      if (targetCabang !== 'all') {
        const c = String(r['Cabang'] || r['SalesCabang'] || '').trim();
        if (c !== targetCabang) return;
      }

      // 2. Sales filter
      const emp = String(r['Sales Employee Name'] || '');
      const rem = String(r['Remarks'] || '');
      const cab = String(r['SalesCabang'] || '');
      if (targetSales === 'all') {
        if (!isSosmedSalesCode(emp, rem, cab)) return;
      } else {
        if (!emp.includes(targetSales) && !rem.includes(targetSales) && !cab.includes(targetSales)) return;
      }

      const dpp = Number(r['DPP']) || 0;
      const total = Number(r['Total']) || 0;
      const fixVal = (r['FIX'] !== undefined && r['FIX'] !== '') ? Number(r['FIX']) : NaN;
      const rawGP = Number(r['GrossProfit']) || 0;
      const gp = !isNaN(fixVal) ? fixVal : rawGP;
      const amt = isDPP ? dpp : total;

      totalRev += amt;
      totalGP += gp;
      const doc = r['Document Number'];
      if (doc) dealDocs.add(doc);
    });
  }

  // Update Summary Strip UI
  const targetTeam = getTeamTargetForMonth(targetMonth || activeMonth, activeYear);
  const gap = totalRev - targetTeam;

  const elRev = document.getElementById('dashSummaryRevenue');
  const elGP = document.getElementById('dashSummaryGP');
  const elDeals = document.getElementById('dashSummaryDeals');
  const elTarget = document.getElementById('dashSummaryTarget');
  const elGap = document.getElementById('dashSummaryGap');

  if (elRev) elRev.innerText = formatRupiah(totalRev);
  if (elGP) elGP.innerText = formatRupiah(totalGP);
  if (elDeals) elDeals.innerText = `${dealDocs.size.toLocaleString('id-ID')} Trx`;
  if (elTarget) elTarget.innerText = formatRupiah(targetTeam);
  if (elGap) {
    elGap.innerText = formatRupiah(gap);
    elGap.style.color = gap >= 0 ? '#10b981' : '#f43f5e';
  }
}

// (Yipyep Floating AI Chat Widget telah dihapus sesuai permintaan)

// Live Real-Time Date and Clock Engine for Report Header
function initLiveClock() {
  function update() {
    const now = new Date();
    const days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const dayName = days[now.getDay()];
    const dateNum = String(now.getDate()).padStart(2, '0');
    const monthName = months[now.getMonth()];
    const year = now.getFullYear();

    const hours = String(now.getHours()).padStart(2, '0');
    const minutes = String(now.getMinutes()).padStart(2, '0');
    const seconds = String(now.getSeconds()).padStart(2, '0');

    const dateEl = document.getElementById('liveClockDate');
    const timeEl = document.getElementById('liveClockTime');
    if (dateEl) dateEl.innerText = `${dayName}, ${dateNum} ${monthName} ${year}`;
    if (timeEl) timeEl.innerText = `${hours}:${minutes}:${seconds} WITA`;
  }
  update();
  setInterval(update, 1000);
}

// ==========================================================================
// MODUL KLAIM AR & PENGAWASAN DENDA CABANG (SIKLUS 3 HARI + H+1)
// ==========================================================================
let rawARClaimsList = [];
let filteredARClaimsList = [];
let currentClaimsSubTab = 'COLLECTING'; // 'COLLECTING', 'SHARED', 'PENALTY', 'RESOLVED', 'INVALID'
let claimsCurrentPage = 1;
const CLAIMS_PAGE_SIZE = 50;
let currentEvidenceTargetClaimId = null;

async function loadARClaimsData() {
  let serverHasData = false;
  try {
    const res = await fetch('/api/ar-claims');
    if (res.status === 304) {
      serverHasData = true; // Data server sudah identik dan paling mutakhir (HTTP 304 Not Modified)
    } else if (res.ok) {
      const data = await res.json();
      if (Array.isArray(data) && data.length > 0) {
        rawARClaimsList = data;
        serverHasData = true;
      }
    }
  } catch (e) {
    console.warn('Gagal load /api/ar-claims, fallback ke localStorage:', e);
  }
  if (!rawARClaimsList || rawARClaimsList.length === 0) {
    const local = localStorage.getItem('gadgetmart_ar_claims_data');
    if (local) {
      try { 
        rawARClaimsList = JSON.parse(local); 
        if (!serverHasData && Array.isArray(rawARClaimsList) && rawARClaimsList.length > 0) {
          // Auto-migrasi data lokal browser ke server cloud DCMS
          saveARClaimsData();
        }
      } catch(err){}
    }
  }

  // Normalize properties
  rawARClaimsList.forEach(c => {
    c.validationStatus = c.validationStatus || 'VALID';
    c.invalidReason = c.invalidReason || '';
    if (!Array.isArray(c.evidenceImages)) {
      c.evidenceImages = c.evidenceImage ? [c.evidenceImage] : [];
    }
    c.evidenceImage = c.evidenceImages[0] || null;
    c.periode = c.periode || 'Oktober-26';
    c.keepText = c.keepText || '';
  });

  await checkARClaimsAutoResolution(false);
  renderARClaimsModule();
}

async function saveARClaimsData() {
  // Amankan penyimpanan localStorage dengan try...catch agar lonjakan ukuran bukti foto (base64) tidak memblokir simpan ke database server
  try {
    localStorage.setItem('gadgetmart_ar_claims_data', JSON.stringify(rawARClaimsList));
  } catch (e) {
    console.warn('LocalStorage quota terlampaui (karena akumulasi foto bukti), data aman dipertahankan di memori & dikirim ke server:', e);
  }

  try {
    const metaCsrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    const headers = {
      'Content-Type': 'application/json',
      'Accept': 'application/json'
    };
    if (metaCsrf) {
      headers['X-CSRF-TOKEN'] = metaCsrf;
    }

    const res = await fetch('/api/ar-claims', {
      method: 'POST',
      credentials: 'same-origin',
      headers: headers,
      body: JSON.stringify(rawARClaimsList)
    });

    if (!res.ok) {
      console.warn(`Simpan /api/ar-claims mengembalikan HTTP ${res.status}`);
    }
  } catch (e) {
    console.warn('Gagal simpan ke backend /api/ar-claims:', e);
  }
}

function addSingleARToClaims(auditItem, customItems = null) {
  if (!auditItem) return;
  const docNum = String(auditItem.doc || auditItem.reportARDoc || auditItem.vlookupARDoc || '').trim();
  if (!docNum || docNum === '-') {
    alert('Dokumen AR tidak valid untuk diklaim.');
    return;
  }

  const itemsToClaim = (customItems && customItems.length > 0) ? customItems : (auditItem.items || []);
  const missingOnly = itemsToClaim.filter(it => !isItemExemptFromSosmed(it) && !isItemInputSosmed(it));
  const finalItems = missingOnly.length > 0 ? missingOnly : itemsToClaim;

  const periode = (auditItem.keep && auditItem.keep['PERIODE']) 
    ? String(auditItem.keep['PERIODE']).trim() 
    : 'Oktober-26';
  const keepFormatted = (typeof formatKeepTextForClipboard === 'function') 
    ? formatKeepTextForClipboard(auditItem.keep) 
    : '';

  let addedCount = 0;
  finalItems.forEach((it, idx) => {
    const desc = it['Dscription'] || it['Item/Service Description'] || '-';
    const isHP = isHandphoneProduct(it);
    const harga = Number(it['Harga Jual']) || 0;
    const offlineSales = it['SlpName'] || it['Sales Employee Name'] || it['User Input'] || it['SC/HL Code'] || '-';
    const targetSosmed = (auditItem.keep && auditItem.keep['Kode Sosmed']) ? auditItem.keep['Kode Sosmed'] : 'BJM.SOS.xxx';
    const picSos = (auditItem.keep && auditItem.keep['Sender']) ? auditItem.keep['Sender'] : '-';
    const cust = (auditItem.keep && auditItem.keep['Nama']) ? auditItem.keep['Nama'] : (it['Name'] || '-');
    const wa = (auditItem.keep && auditItem.keep['Nomor WA']) ? auditItem.keep['Nomor WA'] : (it['No HP Customer'] || '-');
    const cabang = it['Cabang'] || auditItem.cabang || '-';

    const exists = rawARClaimsList.some(c => c.docNumber === docNum && c.productName === desc && c.status !== 'RESOLVED_BY_STORE');
    if (!exists) {
      rawARClaimsList.unshift({
        id: `CLM-${docNum}-${idx + 1}-${Date.now()}-${Math.floor(Math.random() * 1000)}`,
        docNumber: docNum,
        postingDate: it['Posting Date'] || auditItem.postingDate || '',
        periode: periode,
        cabang: cabang,
        productName: desc,
        hargaJual: harga,
        currentSalesCode: offlineSales,
        targetSosmedCode: targetSosmed,
        picSosmed: picSos,
        customerName: cust,
        customerPhone: wa,
        keepText: keepFormatted,
        evidenceImage: null,
        evidenceImages: [],
        validationStatus: 'VALID',
        invalidReason: '',
        isHandphone: isHP,
        collectDate: new Date().toISOString(),
        collectTimestamp: Date.now(),
        status: 'COLLECTING',
        shareTimestamp: null,
        deadlineH1Timestamp: null,
        penaltyAmount: isHP ? 50000 : 0,
        penaltyStatus: isHP ? 'POTENSI' : 'PASS',
        manualResolvedBy: '',
        manualResolvedAt: null
      });
      addedCount++;
    }
  });

  if (addedCount > 0) {
    saveARClaimsData();
    showSaveToast(`${addedCount} item dari AR ${docNum} berhasil dimasukkan ke Keranjang Klaim (Batch 3 Hari).`);
    renderARClaimsModule();
  } else {
    showSaveToast(`Item AR ${docNum} sudah ada di daftar klaim sebelumnya.`);
  }
}

function syncMissingARToClaims(silent = false) {
  if ((!rawAuditARList || rawAuditARList.length === 0) && typeof runARMissingSosmedAudit === 'function' && typeof rawCrosellingRows !== 'undefined' && rawCrosellingRows.length > 0 && typeof rawKeepRows !== 'undefined' && rawKeepRows.length > 0) {
    runARMissingSosmedAudit();
  }

  const sourceList = (typeof filteredAuditARList !== 'undefined' && filteredAuditARList && filteredAuditARList.length > 0) 
    ? filteredAuditARList 
    : (rawAuditARList || []);

  if (!sourceList || sourceList.length === 0) {
    if (!silent) alert('Data Audit Tracking AR belum siap. Silakan buka Tab Tracking AR terlebih dahulu.');
    return 0;
  }

  const missingARs = sourceList.filter(r => r.status === 'ALL_MISSING' || r.status === 'PARTIAL_MISSING');
  if (missingARs.length === 0) {
    if (!silent) alert('Semua AR yang terfilter saat ini sudah berstatus 100% sosmed (Hijau).');
    return 0;
  }

  let totalAdded = 0;
  const currentYear = new Date().getFullYear();
  const currentMonthName = new Date().toLocaleString('id-ID', { month: 'long' });
  const defaultPeriode = `${currentMonthName}-${String(currentYear).slice(-2)}`;

  missingARs.forEach(auditItem => {
    const docNum = String(auditItem.doc || auditItem.reportARDoc || auditItem.vlookupARDoc || '').trim();
    const itemsToClaim = (auditItem.items || []).filter(it => !isItemExemptFromSosmed(it) && !isItemInputSosmed(it));
    const periode = (auditItem.keep && auditItem.keep['PERIODE']) 
      ? String(auditItem.keep['PERIODE']).trim() 
      : defaultPeriode;
    const keepFormatted = (typeof formatKeepTextForClipboard === 'function') 
      ? formatKeepTextForClipboard(auditItem.keep) 
      : '';

    itemsToClaim.forEach((it, idx) => {
      const desc = it['Dscription'] || it['Item/Service Description'] || '-';
      const exists = rawARClaimsList.some(c => c.docNumber === docNum && c.productName === desc && c.status !== 'RESOLVED_BY_STORE');
      if (!exists) {
        const isHP = isHandphoneProduct(it);
        rawARClaimsList.unshift({
          id: `CLM-${docNum}-${idx + 1}-${Date.now()}-${Math.floor(Math.random() * 1000)}`,
          docNumber: docNum,
          postingDate: it['Posting Date'] || auditItem.postingDate || '',
          periode: periode,
          cabang: it['Cabang'] || auditItem.cabang || '-',
          productName: desc,
          hargaJual: Number(it['Harga Jual']) || 0,
          currentSalesCode: it['SlpName'] || it['Sales Employee Name'] || it['User Input'] || it['SC/HL Code'] || '-',
          targetSosmedCode: (auditItem.keep && auditItem.keep['Kode Sosmed']) ? auditItem.keep['Kode Sosmed'] : 'BJM.SOS.xxx',
          picSosmed: (auditItem.keep && auditItem.keep['Sender']) ? auditItem.keep['Sender'] : '-',
          customerName: (auditItem.keep && auditItem.keep['Nama']) ? auditItem.keep['Nama'] : (it['Name'] || '-'),
          customerPhone: (auditItem.keep && auditItem.keep['Nomor WA']) ? auditItem.keep['Nomor WA'] : (it['No HP Customer'] || '-'),
          keepText: keepFormatted,
          evidenceImage: null,
          evidenceImages: [],
          validationStatus: 'VALID',
          invalidReason: '',
          isHandphone: isHP,
          collectDate: new Date().toISOString(),
          collectTimestamp: Date.now(),
          status: 'COLLECTING',
          shareTimestamp: null,
          deadlineH1Timestamp: null,
          penaltyAmount: isHP ? 50000 : 0,
          penaltyStatus: isHP ? 'POTENSI' : 'PASS',
          manualResolvedBy: '',
          manualResolvedAt: null
        });
        totalAdded++;
      }
    });
  });

  if (totalAdded > 0) {
    saveARClaimsData();
    renderARClaimsModule();
    if (!silent) {
      showSaveToast(`✅ Berhasil menyinkronkan ${totalAdded} item belum sosmed ke Modul Klaim AR.`);
    }
  } else if (!silent) {
    showSaveToast('Seluruh data AR belum sosmed sudah ada di antrean klaim.');
  }

  return totalAdded;
}
window.syncMissingARToClaims = syncMissingARToClaims;

function claimAllFilteredMissingAR() {
  if (!filteredAuditARList || filteredAuditARList.length === 0) {
    alert('Tidak ada data AR yang terfilter saat ini.');
    return;
  }

  const missingARs = filteredAuditARList.filter(r => r.status === 'ALL_MISSING' || r.status === 'PARTIAL_MISSING');
  if (missingARs.length === 0) {
    alert('Semua AR yang terfilter saat ini sudah berstatus 100% sosmed (Hijau).');
    return;
  }

  if (!confirm(`Apakah Anda yakin ingin memasukkan seluruh ${missingARs.length} dokumen AR yang belum sosmed ke Modul Klaim AR (Pengumpulan 3 Hari)?`)) {
    return;
  }

  syncMissingARToClaims(false);
}

function claimModalSelectedItems(btnElement = null) {
  if (currentModalCheckedItems.size === 0) {
    alert('Silakan centang minimal 1 item produk yang ingin dimasukkan ke Klaim Cabang.');
    return;
  }

  const items = Array.from(currentModalCheckedItems).map(idx => currentModalRows[idx]).filter(Boolean);
  const auditItem = {
    doc: currentModalDoc,
    items: currentModalRows,
    keep: currentModalKeep
  };
  addSingleARToClaims(auditItem, items);
  closeARDetailModal();
}

// Evidence Image Handlers (Dukungan Beberapa Evidence per Baris & Carousel Modal)
let currentEvidenceModalIndex = 0;

function triggerEvidenceUpload(claimId) {
  currentEvidenceTargetClaimId = claimId;
  const input = document.getElementById('evidenceFileInput');
  if (input) {
    input.value = '';
    input.click();
  }
}

function triggerEvidenceUploadFromModal() {
  const claimId = currentEvidenceTargetClaimId;
  if (!claimId) return;
  triggerEvidenceUpload(claimId);
}

function handleEvidenceFileSelected(fileInput) {
  if (!fileInput || !fileInput.files || fileInput.files.length === 0) return;
  const rawFiles = Array.from(fileInput.files);
  const imageFiles = rawFiles.filter(f => f.type.startsWith('image/'));

  if (imageFiles.length === 0) {
    alert('File yang dipilih harus berupa file gambar (JPG, PNG, WEBP).');
    return;
  }

  const claimId = currentEvidenceTargetClaimId;
  const item = rawARClaimsList.find(c => c.id === claimId);
  if (!item) return;

  if (!Array.isArray(item.evidenceImages)) {
    item.evidenceImages = item.evidenceImage ? [item.evidenceImage] : [];
  }

  const compressSingleFile = (file) => {
    return new Promise((resolve) => {
      const reader = new FileReader();
      reader.onload = function(e) {
        const img = new Image();
        img.onload = function() {
          const canvas = document.createElement('canvas');
          let width = img.width;
          let height = img.height;
          const maxDim = 1200;
          if (width > maxDim || height > maxDim) {
            if (width > height) {
              height = Math.round((height * maxDim) / width);
              width = maxDim;
            } else {
              width = Math.round((width * maxDim) / height);
              height = maxDim;
            }
          }
          canvas.width = width;
          canvas.height = height;
          const ctx = canvas.getContext('2d');
          ctx.drawImage(img, 0, 0, width, height);

          const compressedDataUrl = canvas.toDataURL('image/jpeg', 0.82);
          resolve(compressedDataUrl);
        };
        img.onerror = () => resolve(null);
        img.src = e.target.result;
      };
      reader.onerror = () => resolve(null);
      reader.readAsDataURL(file);
    });
  };

  Promise.all(imageFiles.map(compressSingleFile)).then(results => {
    const validImages = results.filter(Boolean);
    if (validImages.length === 0) return;

    item.evidenceImages.push(...validImages);
    item.evidenceImage = item.evidenceImages[0] || null;

    saveARClaimsData();
    showSaveToast(`📸 Berhasil menambahkan ${validImages.length} bukti gambar untuk AR ${item.docNumber} (Total: ${item.evidenceImages.length} foto).`);
    renderARClaimsTable();

    // Jika modal zoom sedang terbuka, refresh langsung ke foto baru
    const modal = document.getElementById('evidenceImageModal');
    if (modal && modal.style.display !== 'none' && currentEvidenceTargetClaimId === claimId) {
      openEvidenceImageModal(claimId, item.evidenceImages.length - 1);
    }
  });
}

function removeEvidenceImage(claimId, imageIdx = null) {
  const item = rawARClaimsList.find(c => c.id === claimId);
  if (!item) return;
  if (!Array.isArray(item.evidenceImages)) {
    item.evidenceImages = item.evidenceImage ? [item.evidenceImage] : [];
  }
  if (item.evidenceImages.length === 0) return;

  if (imageIdx !== null && imageIdx >= 0 && imageIdx < item.evidenceImages.length) {
    if (!confirm(`Hapus foto bukti ke-${imageIdx + 1} untuk AR ${item.docNumber}?`)) return;
    item.evidenceImages.splice(imageIdx, 1);
  } else {
    if (!confirm(`Hapus seluruh (${item.evidenceImages.length}) bukti gambar untuk AR ${item.docNumber}?`)) return;
    item.evidenceImages = [];
  }

  item.evidenceImage = item.evidenceImages[0] || null;
  saveARClaimsData();
  showSaveToast('Bukti gambar berhasil dihapus.');
  renderARClaimsTable();

  const modal = document.getElementById('evidenceImageModal');
  if (modal && modal.style.display !== 'none' && currentEvidenceTargetClaimId === claimId) {
    if (item.evidenceImages.length === 0) {
      closeEvidenceImageModal();
    } else {
      const nextIdx = Math.min(imageIdx !== null ? imageIdx : 0, item.evidenceImages.length - 1);
      openEvidenceImageModal(claimId, nextIdx);
    }
  }
}

function openEvidenceImageModal(claimId, activeIndex = 0) {
  const item = rawARClaimsList.find(c => c.id === claimId);
  if (!item) return;
  if (!Array.isArray(item.evidenceImages)) {
    item.evidenceImages = item.evidenceImage ? [item.evidenceImage] : [];
  }
  if (item.evidenceImages.length === 0) return;

  currentEvidenceTargetClaimId = claimId;
  currentEvidenceModalIndex = Math.max(0, Math.min(activeIndex, item.evidenceImages.length - 1));

  renderEvidenceModalContent();

  const modal = document.getElementById('evidenceImageModal');
  if (modal) modal.style.display = 'flex';
}

function renderEvidenceModalContent() {
  const item = rawARClaimsList.find(c => c.id === currentEvidenceTargetClaimId);
  if (!item || !item.evidenceImages || item.evidenceImages.length === 0) {
    closeEvidenceImageModal();
    return;
  }

  const imgs = item.evidenceImages;
  const currentIdx = Math.max(0, Math.min(currentEvidenceModalIndex, imgs.length - 1));
  const currentImgUrl = imgs[currentIdx];

  const titleEl = document.getElementById('evidenceModalTitle');
  const subEl = document.getElementById('evidenceModalSub');
  const fullImg = document.getElementById('evidenceFullImg');
  const btnDownload = document.getElementById('btnDownloadEvidence');
  const counterEl = document.getElementById('evidenceModalCounter');
  const galleryStrip = document.getElementById('evidenceModalGalleryStrip');

  if (titleEl) titleEl.innerText = `📷 Bukti Format Keep: AR ${item.docNumber} (${currentIdx + 1} dari ${imgs.length})`;
  if (subEl) subEl.innerText = `Customer: ${item.customerName || '-'} (${item.customerPhone || '-'}) | Cabang: ${item.cabang} | Barang: ${item.productName}`;
  if (fullImg) fullImg.src = currentImgUrl;
  if (btnDownload) {
    btnDownload.href = currentImgUrl;
    btnDownload.download = `Evidence_Keep_AR_${item.docNumber}_Foto_${currentIdx + 1}.jpg`;
  }
  if (counterEl) {
    counterEl.innerText = `Foto ${currentIdx + 1} dari ${imgs.length}`;
  }

  // Thumbnails carousel strip
  if (galleryStrip) {
    if (imgs.length > 1) {
      galleryStrip.style.display = 'flex';
      galleryStrip.innerHTML = imgs.map((img, i) => `
        <div class="evidence-modal-thumb ${i === currentIdx ? 'active' : ''}" onclick="switchEvidenceModalIndex(${i})" title="Buka foto ke-${i + 1}">
          <img src="${img}" alt="Thumb ${i + 1}">
        </div>
      `).join('');
    } else {
      galleryStrip.style.display = 'none';
      galleryStrip.innerHTML = '';
    }
  }
}

function switchEvidenceModalIndex(newIdx) {
  const item = rawARClaimsList.find(c => c.id === currentEvidenceTargetClaimId);
  if (!item || !item.evidenceImages || item.evidenceImages.length === 0) return;
  if (newIdx < 0) newIdx = item.evidenceImages.length - 1;
  if (newIdx >= item.evidenceImages.length) newIdx = 0;
  currentEvidenceModalIndex = newIdx;
  renderEvidenceModalContent();
}

function nextEvidenceModalImage() {
  switchEvidenceModalIndex(currentEvidenceModalIndex + 1);
}

function prevEvidenceModalImage() {
  switchEvidenceModalIndex(currentEvidenceModalIndex - 1);
}

function removeCurrentModalEvidence() {
  removeEvidenceImage(currentEvidenceTargetClaimId, currentEvidenceModalIndex);
}

function closeEvidenceImageModal(e = null) {
  const modal = document.getElementById('evidenceImageModal');
  if (modal) modal.style.display = 'none';
}

// Navigasi keyboard (Panah Kiri & Kanan) untuk galeri bukti foto
document.addEventListener('keydown', function(e) {
  const modal = document.getElementById('evidenceImageModal');
  if (modal && modal.style.display === 'flex') {
    if (e.key === 'ArrowRight') {
      nextEvidenceModalImage();
    } else if (e.key === 'ArrowLeft') {
      prevEvidenceModalImage();
    } else if (e.key === 'Escape') {
      closeEvidenceImageModal();
    }
  }
});

// Validation Handlers
function handleClaimValidityChange(claimId, newStatus) {
  const item = rawARClaimsList.find(c => c.id === claimId);
  if (!item) return;

  if (newStatus === 'TIDAK VALID') {
    const reason = prompt(`Item AR ${item.docNumber} ditandai TIDAK VALID.\nMasukkan alasannya:`, item.invalidReason || 'Salah tag / Bukan nomor keep');
    if (reason === null) {
      renderARClaimsTable();
      return;
    }
    item.validationStatus = 'TIDAK VALID';
    item.invalidReason = reason.trim() || 'Tidak Valid';
    showSaveToast(`🚫 AR ${item.docNumber} ditandai TIDAK VALID dan dipindahkan ke sub-tab "5. Tidak Valid".`);
  } else {
    item.validationStatus = 'VALID';
    item.invalidReason = '';
    showSaveToast(`✅ AR ${item.docNumber} dikembalikan ke status VALID.`);
  }

  saveARClaimsData();
  renderARClaimsModule();
}

function handleClaimInvalidReasonChange(claimId, newReason) {
  const item = rawARClaimsList.find(c => c.id === claimId);
  if (!item) return;
  item.invalidReason = newReason.trim();
  saveARClaimsData();
}

// ==========================================
// EXCEL EXPORT ENGINE (EXCELJS + FALLBACK)
// ==========================================
function parseSortDate(d) {
  if (!d) return 0;
  if (typeof d === 'number') return d;
  if (d instanceof Date) return d.getTime();
  const s = String(d).trim();
  if (/^\d{4}-\d{2}-\d{2}/.test(s)) {
    return new Date(s).getTime() || 0;
  }
  const parts = s.split(/[\/\-]/);
  if (parts.length >= 3) {
    const day = parseInt(parts[0], 10);
    const month = parseInt(parts[1], 10) - 1;
    let year = parseInt(parts[2].split(' ')[0], 10);
    if (year < 100) year += 2000;
    return new Date(year, month, day).getTime() || 0;
  }
  return 0;
}

function sortARClaimsRows(rows, groupByBranch = true) {
  return [...rows].sort((a, b) => {
    if (groupByBranch) {
      const cabA = String(a.cabang || '').toUpperCase();
      const cabB = String(b.cabang || '').toUpperCase();
      if (cabA !== cabB) return cabA.localeCompare(cabB);
    }
    const dateA = parseSortDate(a.postingDate);
    const dateB = parseSortDate(b.postingDate);
    if (dateA !== dateB) return dateA - dateB;

    const docA = String(a.docNumber || '');
    const docB = String(b.docNumber || '');
    return docA.localeCompare(docB, undefined, { numeric: true });
  });
}

async function buildClaimsWorksheet(wb, sheetName, rows) {
  let safeName = String(sheetName || 'Klaim').replace(/[:\\/?*\[\]]/g, '_').slice(0, 31).trim();
  if (!safeName) safeName = 'Klaim';
  let uniqueName = safeName;
  let nameCounter = 1;
  while (wb.getWorksheet(uniqueName)) {
    uniqueName = `${safeName.slice(0, 27)}_${nameCounter++}`;
  }
  const ws = wb.addWorksheet(uniqueName);

  // 1. Urutkan data secara rapi dan kronologis
  const isAllSheet = (sheetName === 'SEMUA CABANG');
  const sortedRows = sortARClaimsRows(rows, isAllSheet);

  // 2. Hitung jumlah maksimum foto bukti pada baris-baris ini
  let maxEv = 1;
  sortedRows.forEach(r => {
    const imgs = (Array.isArray(r.evidenceImages) && r.evidenceImages.length > 0)
      ? r.evidenceImages
      : (r.evidenceImage ? [r.evidenceImage] : []);
    if (imgs.length > maxEv) maxEv = imgs.length;
  });

  // 3. Bangun kolom tabel secara berurutan
  const cols = [
    { header: 'NO', key: 'no', width: 6 },
    { header: 'TANGGAL', key: 'tanggal', width: 14 },
    { header: 'PERIODE', key: 'periode', width: 14 },
    { header: 'NO AR', key: 'noAR', width: 16 },
    { header: 'NO.HP USER', key: 'noHP', width: 18 },
    { header: 'KODE SOSMED', key: 'kodeSosmed', width: 16 },
    { header: 'PIC SOSMED', key: 'picSosmed', width: 16 },
    { header: 'CABANG', key: 'cabang', width: 14 },
    { header: 'POTENSI DENDA', key: 'potensiDenda', width: 16 },
    { header: 'BARANG', key: 'barang', width: 34 },
    { header: 'KEEP', key: 'keep', width: 36 }
  ];

  // Kolom Evidence terpisah per foto bukti dengan lebar besar (width: 48 ≈ 370px) agar muat foto besar tanpa bertumpuk
  for (let e = 0; e < maxEv; e++) {
    const headerTitle = maxEv === 1 
      ? 'EVIDENCE FORMAT KEEP' 
      : `EVIDENCE ${e + 1} (FORMAT KEEP)`;
    cols.push({
      header: headerTitle,
      key: `evidence_${e}`,
      width: 48
    });
  }

  cols.push(
    { header: 'AR SALES EMPLOYEE', key: 'salesEmployee', width: 22 },
    { header: 'STATUS VALIDASI', key: 'statusValidasi', width: 16 },
    { header: 'ALASAN TIDAK VALID', key: 'alasanTidakValid', width: 24 }
  );

  ws.columns = cols;

  const headerRow = ws.getRow(1);
  headerRow.height = 30;
  headerRow.eachCell((cell) => {
    cell.fill = {
      type: 'pattern',
      pattern: 'solid',
      fgColor: { argb: 'FF991B1B' } // Crimson / Red
    };
    cell.font = {
      name: 'Arial',
      size: 10,
      bold: true,
      color: { argb: 'FFFFFFFF' }
    };
    cell.alignment = { vertical: 'middle', horizontal: 'center', wrapText: true };
    cell.border = {
      top: { style: 'thin', color: { argb: 'FF7F1D1D' } },
      left: { style: 'thin', color: { argb: 'FF7F1D1D' } },
      bottom: { style: 'medium', color: { argb: 'FF450A0A' } },
      right: { style: 'thin', color: { argb: 'FF7F1D1D' } }
    };
  });

  const evidenceStartCol = 11; // 0-indexed column 11 = Column L

  for (let idx = 0; idx < sortedRows.length; idx++) {
    const r = sortedRows[idx];
    const rowNumber = idx + 2;
    const imgs = (Array.isArray(r.evidenceImages) && r.evidenceImages.length > 0)
      ? r.evidenceImages
      : (r.evidenceImage ? [r.evidenceImage] : []);

    const rowObj = {
      no: idx + 1,
      tanggal: formatCrosellingDate(r.postingDate),
      periode: r.periode || 'Oktober-26',
      noAR: r.docNumber,
      noHP: r.customerPhone || '-',
      kodeSosmed: r.targetSosmedCode,
      picSosmed: r.picSosmed || '-',
      cabang: r.cabang,
      potensiDenda: r.isHandphone ? 'DENDA Rp 50.000' : 'PASS Rp 0',
      barang: r.productName,
      keep: r.keepText || '-',
      salesEmployee: r.currentSalesCode || '-',
      statusValidasi: r.validationStatus || 'VALID',
      alasanTidakValid: r.invalidReason || '-'
    };

    for (let e = 0; e < maxEv; e++) {
      rowObj[`evidence_${e}`] = imgs[e] ? '' : '-';
    }

    const row = ws.addRow(rowObj);

    // Jika ada bukti foto: buat baris tinggi besar (200pt ≈ 267px) agar tulisan WhatsApp terbaca jelas!
    const hasImgs = imgs.length > 0;
    row.height = hasImgs ? 200 : 36;

    row.alignment = { vertical: 'middle', horizontal: 'left', wrapText: true };
    row.getCell('no').alignment = { vertical: 'middle', horizontal: 'center' };
    row.getCell('tanggal').alignment = { vertical: 'middle', horizontal: 'center' };
    row.getCell('periode').alignment = { vertical: 'middle', horizontal: 'center' };
    row.getCell('noAR').alignment = { vertical: 'middle', horizontal: 'center' };
    row.getCell('noHP').alignment = { vertical: 'middle', horizontal: 'center' };
    row.getCell('kodeSosmed').alignment = { vertical: 'middle', horizontal: 'center' };
    row.getCell('picSosmed').alignment = { vertical: 'middle', horizontal: 'center' };
    row.getCell('cabang').alignment = { vertical: 'middle', horizontal: 'center' };
    row.getCell('potensiDenda').alignment = { vertical: 'middle', horizontal: 'center' };
    row.getCell('statusValidasi').alignment = { vertical: 'middle', horizontal: 'center' };

    for (let e = 0; e < maxEv; e++) {
      row.getCell(`evidence_${e}`).alignment = { vertical: 'middle', horizontal: 'center' };
    }

    // Border grid rapi pada setiap cell
    row.eachCell((cell) => {
      cell.border = {
        top: { style: 'thin', color: { argb: 'FFE2E8F0' } },
        left: { style: 'thin', color: { argb: 'FFE2E8F0' } },
        bottom: { style: 'thin', color: { argb: 'FFE2E8F0' } },
        right: { style: 'thin', color: { argb: 'FFE2E8F0' } }
      };
    });

    // Embed setiap foto bukti secara berurutan pada kolomnya masing-masing dengan ukuran BESAR presisi di dalam sel (Two-Cell Anchor)
    if (hasImgs) {
      imgs.forEach((imgStr, imgIdx) => {
        if (!imgStr || typeof imgStr !== 'string') return;
        try {
          const isPng = imgStr.toLowerCase().includes('image/png') || imgStr.toLowerCase().includes('.png');
          const isGif = imgStr.toLowerCase().includes('image/gif');
          const extension = isPng ? 'png' : (isGif ? 'gif' : 'jpeg');
          const rawBase64 = imgStr.includes(',') ? imgStr.split(',')[1] : imgStr;
          const cleanBase64 = rawBase64.trim().replace(/\s/g, '');

          const imgId = wb.addImage({
            base64: cleanBase64,
            extension: extension
          });

          // Letakkan tepat di dalam kolom bukti masing-masing (Col 11 + imgIdx) dengan twoCellAnchor agar tidak overlap & 100% valid DrawingML
          ws.addImage(imgId, {
            tl: { col: evidenceStartCol + imgIdx + 0.02, row: rowNumber - 1 + 0.02 },
            br: { col: evidenceStartCol + imgIdx + 0.98, row: rowNumber - 0.02 },
            editAs: 'oneCell'
          });
        } catch (imgErr) {
          console.warn('Gagal embed image ExcelJS:', imgErr);
          row.getCell(`evidence_${imgIdx}`).value = `(Bukti Foto ${imgIdx + 1})`;
        }
      });
    }
  }
}

// 1. UNDUH SELURUH KLAIM JADI 1 FILE EXCEL GABUNGAN
async function downloadARClaimsSingleExcel(autoShare = false) {
  if (!rawARClaimsList || rawARClaimsList.length === 0) {
    alert('Belum ada data klaim AR untuk diunduh.');
    return;
  }

  const collectingItems = rawARClaimsList.filter(c => c.status === 'COLLECTING' && c.validationStatus !== 'TIDAK VALID');
  let itemsToExport = [];
  let doAdvanceToShared = false;

  if (autoShare) {
    // Dipanggil secara sadar dari tombol "Paket & Share": Memindahkan status ke "Di Share (H+1)"
    itemsToExport = collectingItems;
    doAdvanceToShared = true;
  } else {
    // MURNI UNDUH: 100% TIDAK PERNAH otomatis memindahkan status ke cabang / SHARED
    // Mengunduh data yang sedang aktif terfilter atau seluruh antrean saat ini
    itemsToExport = (filteredARClaimsList && filteredARClaimsList.length > 0)
      ? filteredARClaimsList
      : rawARClaimsList;
    doAdvanceToShared = false;
  }

  if (itemsToExport.length === 0) {
    alert('Tidak ada data klaim yang memenuhi kriteria untuk diunduh.');
    return;
  }

  const nowStr = new Date().toISOString().split('T')[0];

  // Gunakan ExcelJS untuk menghasilkan 1 file Excel lengkap dengan sheet gabungan & sheet per cabang serta gambar ter-embed besar
  if (typeof ExcelJS !== 'undefined') {
    try {
      const wb = new ExcelJS.Workbook();
      wb.creator = 'GadgetMart Sosmed System';
      wb.title = 'Klaim AR Semua Cabang';

      // 1. Sheet Master Gabungan Seluruh Cabang (Urut Cabang A-Z -> Tanggal -> No AR)
      await buildClaimsWorksheet(wb, 'SEMUA CABANG', itemsToExport);

      // 2. Sheet per Cabang terpisah di file Excel yang sama (Urut Alfabetis Tab Cabang)
      const byBranch = {};
      itemsToExport.forEach(c => {
        const cab = c.cabang || 'LAINNYA';
        if (!byBranch[cab]) byBranch[cab] = [];
        byBranch[cab].push(c);
      });

      const sortedCabangList = Object.keys(byBranch).sort();
      for (const cab of sortedCabangList) {
        await buildClaimsWorksheet(wb, cab, byBranch[cab]);
      }

      const buffer = await wb.xlsx.writeBuffer();
      const blob = new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
      const a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = `Klaim_AR_Semua_Cabang_Gabungan_${nowStr}.xlsx`;
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);

      if (doAdvanceToShared) {
        const shareTime = Date.now();
        const deadlineH1 = shareTime + (24 * 60 * 60 * 1000);
        itemsToExport.forEach(c => {
          c.status = 'SHARED';
          c.shareTimestamp = shareTime;
          c.deadlineH1Timestamp = deadlineH1;
        });
        await saveARClaimsData();
        showSaveToast(`🚀 ${itemsToExport.length} item AR berhasil diunduh jadi 1 Excel & dipindahkan ke sub-tab "Cek AR Setelah di Share" (H+1)!`);
        setClaimsSubTab('SHARED');
      } else {
        showSaveToast(`✅ Berhasil mengunduh 1 File Excel Gabungan (${itemsToExport.length} item AR) tanpa mengubah status klaim.`);
      }
      return;
    } catch (excelErr) {
      console.warn('ExcelJS error, fallback ke SheetJS:', excelErr);
    }
  }

  // Fallback SheetJS jika ExcelJS bermasalah
  const wb = XLSX.utils.book_new();
  const buildSheetJSData = (rows) => {
    const sorted = sortARClaimsRows(rows, true);
    let maxEv = 1;
    sorted.forEach(r => {
      const imgs = (Array.isArray(r.evidenceImages) && r.evidenceImages.length > 0)
        ? r.evidenceImages
        : (r.evidenceImage ? [r.evidenceImage] : []);
      if (imgs.length > maxEv) maxEv = imgs.length;
    });

    const headers = [
      'NO', 'TANGGAL', 'PERIODE', 'NO AR', 'NO.HP USER', 'KODE SOSMED', 'PIC SOSMED', 'CABANG', 'POTENSI DENDA', 'BARANG', 'KEEP'
    ];
    for (let e = 0; e < maxEv; e++) {
      headers.push(maxEv === 1 ? 'EVIDENCE FORMAT KEEP' : `EVIDENCE ${e + 1}`);
    }
    headers.push('AR SALES EMPLOYEE', 'STATUS VALIDASI', 'ALASAN TIDAK VALID');

    const data = [headers];
    sorted.forEach((r, idx) => {
      const imgs = (Array.isArray(r.evidenceImages) && r.evidenceImages.length > 0)
        ? r.evidenceImages
        : (r.evidenceImage ? [r.evidenceImage] : []);
      const rArr = [
        idx + 1,
        formatCrosellingDate(r.postingDate),
        r.periode || 'Oktober-26',
        r.docNumber,
        r.customerPhone || '-',
        r.targetSosmedCode,
        r.picSosmed || '-',
        r.cabang,
        r.isHandphone ? 'DENDA Rp 50.000' : 'PASS Rp 0',
        r.productName,
        r.keepText || '-'
      ];
      for (let e = 0; e < maxEv; e++) {
        rArr.push(imgs[e] ? `(Bukti Foto ${e + 1})` : '-');
      }
      rArr.push(
        r.currentSalesCode || '-',
        r.validationStatus || 'VALID',
        r.invalidReason || '-'
      );
      data.push(rArr);
    });
    return XLSX.utils.aoa_to_sheet(data);
  };

  XLSX.utils.book_append_sheet(wb, buildSheetJSData(itemsToExport), 'SEMUA CABANG');

  const byBranch = {};
  itemsToExport.forEach(c => {
    const cab = c.cabang || 'LAINNYA';
    if (!byBranch[cab]) byBranch[cab] = [];
    byBranch[cab].push(c);
  });
  const sortedCabangList = Object.keys(byBranch).sort();
  for (const cab of sortedCabangList) {
    XLSX.utils.book_append_sheet(wb, buildSheetJSData(byBranch[cab]), cab.slice(0, 31));
  }

  XLSX.writeFile(wb, `Klaim_AR_Semua_Cabang_Gabungan_${nowStr}.xlsx`);

  if (doAdvanceToShared) {
    const shareTime = Date.now();
    const deadlineH1 = shareTime + (24 * 60 * 60 * 1000);
    itemsToExport.forEach(c => {
      c.status = 'SHARED';
      c.shareTimestamp = shareTime;
      c.deadlineH1Timestamp = deadlineH1;
    });
    await saveARClaimsData();
    showSaveToast(`🚀 ${itemsToExport.length} item AR berhasil diunduh jadi 1 Excel & dipindahkan ke sub-tab "Cek AR Setelah di Share" (H+1)!`);
    setClaimsSubTab('SHARED');
  } else {
    showSaveToast(`✅ Berhasil mengunduh 1 File Excel Gabungan (${itemsToExport.length} item AR) tanpa mengubah status klaim.`);
  }
}
window.downloadARClaimsSingleExcel = downloadARClaimsSingleExcel;

// 2. DISTRIBUSI KLAIM KE CABANG (MEMULAI TENGGAT H+1)
async function shareARClaimsBatchDay4() {
  const collectingItems = rawARClaimsList.filter(c => c.status === 'COLLECTING' && c.validationStatus !== 'TIDAK VALID');
  if (collectingItems.length === 0) {
    alert('Tidak ada item valid dalam antrean "1. Pengumpulan".\nSilakan kumpulkan AR belum sosmed dari Tab 5 (Tracking AR) terlebih dahulu.');
    return;
  }

  const branchCount = new Set(collectingItems.map(c => c.cabang)).size;
  const choiceMsg = `📦 DISTRIBUSI KLAIM AR KE CABANG:\n\n` +
                    `Ditemukan ${collectingItems.length} item AR dari ${branchCount} cabang toko yang siap dishare.\n\n` +
                    `⚠️ Perhatian: Aksi ini akan memindahkan item ke "2. Di Share (H+1)" dan memulai hitung mundur tenggat 24 jam untuk cabang!\n\n` +
                    `Pilih format unduhan:\n` +
                    `• Klik [OK] untuk mengunduh 1 File Excel Gabungan (.xlsx) dan mulai masa tenggang H+1.\n` +
                    `• Klik [Batal] untuk mengunduh Paket Zip Terpisah per Cabang (.zip) dan mulai masa tenggang H+1.`;

  const wantSingleExcel = confirm(choiceMsg);

  if (wantSingleExcel) {
    await downloadARClaimsSingleExcel(true);
    return;
  }

  // Jika user memilih Batal, unduh paket zip terpisah per cabang
  const byBranch = {};
  collectingItems.forEach(c => {
    const cab = c.cabang || 'LAINNYA';
    if (!byBranch[cab]) byBranch[cab] = [];
    byBranch[cab].push(c);
  });

  const nowStr = new Date().toISOString().split('T')[0];
  const zip = (typeof JSZip !== 'undefined') ? new JSZip() : null;

  const sortedCabangList = Object.keys(byBranch).sort();
  for (const cab of sortedCabangList) {
    const rows = byBranch[cab];

    if (typeof ExcelJS !== 'undefined') {
      try {
        const wb = new ExcelJS.Workbook();
        wb.creator = 'GadgetMart Sosmed System';
        await buildClaimsWorksheet(wb, cab, rows);
        const buffer = await wb.xlsx.writeBuffer();
        if (zip) {
          zip.file(`Klaim_AR_${cab}_${nowStr}.xlsx`, buffer);
        }
        continue;
      } catch (excelJsErr) {
        console.warn('ExcelJS error, fallback ke SheetJS:', excelJsErr);
      }
    }

    // Fallback SheetJS
    const sortedCabRows = sortARClaimsRows(rows, false);
    let maxEv = 1;
    sortedCabRows.forEach(r => {
      const imgs = (Array.isArray(r.evidenceImages) && r.evidenceImages.length > 0)
        ? r.evidenceImages
        : (r.evidenceImage ? [r.evidenceImage] : []);
      if (imgs.length > maxEv) maxEv = imgs.length;
    });

    const headers = [
      'NO', 'TANGGAL', 'PERIODE', 'NO AR', 'NO.HP USER', 'KODE SOSMED', 'PIC SOSMED', 'CABANG', 'POTENSI DENDA', 'BARANG', 'KEEP'
    ];
    for (let e = 0; e < maxEv; e++) {
      headers.push(maxEv === 1 ? 'EVIDENCE FORMAT KEEP' : `EVIDENCE ${e + 1}`);
    }
    headers.push('AR SALES EMPLOYEE', 'STATUS VALIDASI', 'ALASAN TIDAK VALID');

    const excelData = [headers];
    sortedCabRows.forEach((r, idx) => {
      const imgs = (Array.isArray(r.evidenceImages) && r.evidenceImages.length > 0)
        ? r.evidenceImages
        : (r.evidenceImage ? [r.evidenceImage] : []);
      const rArr = [
        idx + 1,
        formatCrosellingDate(r.postingDate),
        r.periode || 'Oktober-26',
        r.docNumber,
        r.customerPhone || '-',
        r.targetSosmedCode,
        r.picSosmed || '-',
        r.cabang,
        r.isHandphone ? 'DENDA Rp 50.000' : 'PASS Rp 0',
        r.productName,
        r.keepText || '-'
      ];
      for (let e = 0; e < maxEv; e++) {
        rArr.push(imgs[e] ? `(Bukti Foto ${e + 1})` : '-');
      }
      rArr.push(
        r.currentSalesCode || '-',
        r.validationStatus || 'VALID',
        r.invalidReason || '-'
      );
      excelData.push(rArr);
    });
    const ws = XLSX.utils.aoa_to_sheet(excelData);
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, cab.slice(0, 31));
    if (zip) {
      const wbout = XLSX.write(wb, { bookType: 'xlsx', type: 'array' });
      zip.file(`Klaim_AR_${cab}_${nowStr}.xlsx`, wbout);
    }
  }

  if (zip) {
    try {
      const zipBlob = await zip.generateAsync({ type: 'blob' });
      const a = document.createElement('a');
      a.href = URL.createObjectURL(zipBlob);
      a.download = `Paket_Klaim_AR_Semua_Cabang_${nowStr}.zip`;
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
    } catch (zipErr) {
      console.error('Gagal generate zip:', zipErr);
    }
  }

  const shareTime = Date.now();
  const deadlineH1 = shareTime + (24 * 60 * 60 * 1000);
  collectingItems.forEach(c => {
    c.status = 'SHARED';
    c.shareTimestamp = shareTime;
    c.deadlineH1Timestamp = deadlineH1;
  });

  await saveARClaimsData();
  showSaveToast(`🚀 ${collectingItems.length} item AR berhasil diunduh paket zip & dipindahkan ke "Cek AR Setelah di Share" (Tenggat H+1 aktif)!`);
  setClaimsSubTab('SHARED');
}

async function checkARClaimsAutoResolution(manualTrigger = false) {
  if (!rawARClaimsList || rawARClaimsList.length === 0) return;

  const now = Date.now();
  let resolvedCount = 0;
  let escalatedPenaltyCount = 0;

  const currentSalesMap = new Map();
  let allTx = (typeof rawTurnoverRows !== 'undefined' && rawTurnoverRows.length > 0)
    ? rawTurnoverRows
    : ((typeof rawCrosellingRows !== 'undefined' && rawCrosellingRows.length > 0) ? rawCrosellingRows : []);

  // Jika memori browser belum memuat turnover, ambil data mutakhir dari database server
  if (allTx.length === 0) {
    try {
      const res = await fetch('/api/turnover-records?limit=500&sosmed_only=0');
      if (res.ok) {
        const json = await res.json();
        if (json.success && Array.isArray(json.data)) {
          allTx = json.data;
        }
      }
    } catch (e) {
      console.warn('Gagal fetch data turnover server:', e);
    }
  }

  allTx.forEach(t => {
    const doc = String(t['Document Number'] || t.doc_num || t.docNum || '').replace(/\D/g, '');
    const slp = String(t['SlpName'] || t.slp_name || t['Sales Employee Name'] || t['User Input'] || t['SC/HL Code'] || '').toUpperCase();
    if (doc) {
      if (!currentSalesMap.has(doc)) currentSalesMap.set(doc, []);
      currentSalesMap.get(doc).push(slp);
    }
  });

  rawARClaimsList.forEach(c => {
    // Abaikan item yang tidak valid
    if (c.validationStatus === 'TIDAK VALID') return;

    const cleanDoc = String(c.docNumber).replace(/\D/g, '');

    // Check if store already resolved it (changed code to BJM.SOS)
    if (currentSalesMap.has(cleanDoc)) {
      const slpList = currentSalesMap.get(cleanDoc);
      const isNowSosmed = slpList.some(s => s.includes('BJM.SOS') || s.includes('SOSMED'));
      if (isNowSosmed && c.status !== 'RESOLVED_BY_STORE') {
        c.status = 'RESOLVED_BY_STORE';
        c.penaltyStatus = 'PASS';
        c.resolvedTimestamp = now;
        resolvedCount++;
        return;
      }
    }

    // Check if SHARED and passed H+1 deadline!
    if (c.status === 'SHARED' && c.deadlineH1Timestamp && now > c.deadlineH1Timestamp) {
      c.status = 'PENALTY_REAL';
      c.penaltyStatus = c.isHandphone ? 'REAL_DENDA' : 'PASS';
      c.penaltyAmount = c.isHandphone ? 50000 : 0;
      escalatedPenaltyCount++;
    }
  });

  if (resolvedCount > 0 || escalatedPenaltyCount > 0) {
    saveARClaimsData();
    if (manualTrigger) {
      alert(`Pengecekan Selesai:\n\n✅ ${resolvedCount} item berhasil direvisi oleh cabang (Selesai).\n🚨 ${escalatedPenaltyCount} item telah lewat batas H+1 dan dieksekusi menjadi Denda Sungguhan.`);
    }
  } else if (manualTrigger) {
    alert('Pengecekan Selesai:\nBelum ada perubahan status baru pada data klaim.');
  }

  renderARClaimsModule();
}

function getH1CountdownBadge(deadlineTimestamp) {
  if (!deadlineTimestamp) return '-';
  const diff = deadlineTimestamp - Date.now();
  if (diff <= 0) {
    return `<span class="badge-countdown expired">🚨 Lewat H+1 (Jatuh Tempo)</span>`;
  }
  const hours = Math.floor(diff / (1000 * 60 * 60));
  const mins = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
  if (hours < 4) {
    return `<span class="badge-countdown warning">⚠️ Sisa ${hours}j ${mins}m</span>`;
  }
  return `<span class="badge-countdown safe">⏳ Sisa ${hours}j ${mins}m</span>`;
}

function markClaimResolvedManually(claimId) {
  const item = rawARClaimsList.find(c => c.id === claimId);
  if (!item) return;

  const note = prompt(`Masukkan catatan pengubahan mandiri untuk AR ${item.docNumber}:`, 'Sudah diubah sendiri oleh tim sosmed di SAP');
  if (note === null) return;

  item.status = 'RESOLVED_MANUAL_SOSMED';
  item.manualResolvedBy = 'Tim Sosmed';
  item.manualResolvedAt = Date.now();
  item.manualInputNote = note;
  saveARClaimsData();
  showSaveToast(`✅ Status AR ${item.docNumber} ditandai sudah diubah sendiri oleh Tim Sosmed!`);
  renderARClaimsModule();
}

function deleteARClaimItem(claimId) {
  const idx = rawARClaimsList.findIndex(c => c.id === claimId);
  if (idx === -1) return;
  if (!confirm(`Hapus item AR ${rawARClaimsList[idx].docNumber} dari daftar klaim?`)) return;
  rawARClaimsList.splice(idx, 1);
  saveARClaimsData();
  showSaveToast('🗑️ Item berhasil dihapus dari daftar klaim.');
  renderARClaimsModule();
}

// =========================================================================
// FITUR AKSI MASSAL (BULK ACTIONS) KLAIM AR
// =========================================================================
let selectedClaimIds = new Set();

function toggleSelectAllClaims(isChecked) {
  const checkboxes = document.querySelectorAll('.claim-row-check');
  checkboxes.forEach(cb => {
    cb.checked = isChecked;
    if (isChecked) {
      selectedClaimIds.add(cb.value);
    } else {
      selectedClaimIds.delete(cb.value);
    }
  });
  updateClaimsBulkBar();
}

function updateClaimsBulkBar() {
  selectedClaimIds.clear();
  const checkboxes = document.querySelectorAll('.claim-row-check:checked');
  checkboxes.forEach(cb => selectedClaimIds.add(cb.value));

  const bar = document.getElementById('claimsBulkActionBar');
  const countEl = document.getElementById('claimsBulkCount');
  if (bar && countEl) {
    if (selectedClaimIds.size > 0) {
      bar.style.display = 'flex';
      countEl.innerText = selectedClaimIds.size;
    } else {
      bar.style.display = 'none';
    }
  }

  const checkAll = document.getElementById('checkAllClaims');
  const allCheckboxes = document.querySelectorAll('.claim-row-check');
  if (checkAll && allCheckboxes.length > 0) {
    checkAll.checked = (checkboxes.length === allCheckboxes.length);
  }
}

function clearClaimsSelection() {
  selectedClaimIds.clear();
  const checkboxes = document.querySelectorAll('.claim-row-check');
  checkboxes.forEach(cb => cb.checked = false);
  const checkAll = document.getElementById('checkAllClaims');
  if (checkAll) checkAll.checked = false;
  updateClaimsBulkBar();
}

async function bulkMarkClaimsResolved() {
  if (selectedClaimIds.size === 0) return;
  if (!confirm(`Tandai ${selectedClaimIds.size} item klaim terpilih sebagai Selesai Direvisi (Gugurkan Denda)?`)) return;

  const now = Date.now();
  let count = 0;
  rawARClaimsList.forEach(c => {
    if (selectedClaimIds.has(c.id)) {
      c.status = 'RESOLVED_BY_STORE';
      c.penaltyStatus = 'PASS';
      c.resolvedTimestamp = now;
      count++;
    }
  });

  await saveARClaimsData();
  clearClaimsSelection();
  showSaveToast(`✅ ${count} item klaim berhasil diselesaikan dan denda digugurkan!`);
  renderARClaimsModule();
}

async function bulkMarkClaimsInvalid() {
  if (selectedClaimIds.size === 0) return;
  const reason = prompt(`Masukkan alasan kenapa ${selectedClaimIds.size} item ini Tidak Valid / Dibatalkan:`, 'Faktur bukan transaksi sosmed / dianulir');
  if (reason === null) return;

  let count = 0;
  rawARClaimsList.forEach(c => {
    if (selectedClaimIds.has(c.id)) {
      c.validationStatus = 'TIDAK VALID';
      c.invalidReason = reason;
      c.penaltyAmount = 0;
      count++;
    }
  });

  await saveARClaimsData();
  clearClaimsSelection();
  showSaveToast(`✅ ${count} item klaim ditandai Tidak Valid.`);
  renderARClaimsModule();
}

async function bulkDeleteClaims() {
  if (selectedClaimIds.size === 0) return;
  if (!confirm(`Yakin ingin MENGHAPUS PERMANEN ${selectedClaimIds.size} item klaim terpilih dari antrean?`)) return;

  rawARClaimsList = rawARClaimsList.filter(c => !selectedClaimIds.has(c.id));
  await saveARClaimsData();
  clearClaimsSelection();
  showSaveToast(`🗑️ ${selectedClaimIds.size} item klaim berhasil dihapus.`);
  renderARClaimsModule();
}

window.toggleSelectAllClaims = toggleSelectAllClaims;
window.updateClaimsBulkBar = updateClaimsBulkBar;
window.clearClaimsSelection = clearClaimsSelection;
window.bulkMarkClaimsResolved = bulkMarkClaimsResolved;
window.bulkMarkClaimsInvalid = bulkMarkClaimsInvalid;
window.bulkDeleteClaims = bulkDeleteClaims;

function copyBranchWAFollowupMessage(cabangCode) {
  const branchItems = rawARClaimsList.filter(c => c.cabang === cabangCode && c.validationStatus !== 'TIDAK VALID' && (c.status === 'SHARED' || c.status === 'PENALTY_REAL'));
  if (branchItems.length === 0) {
    alert(`Tidak ada klaim aktif yang sedang menunggu revisi untuk cabang ${cabangCode}.`);
    return;
  }

  const lines = [
    `*PEMBERITAHUAN KLAIM AR BELUM SOSMED - CABANG ${cabangCode}*`,
    `Halo tim toko/kasir cabang ${cabangCode}, mohon segera mengubah sales code di SAP untuk faktur sosmed berikut sebelum batas H+1:`,
    ''
  ];

  branchItems.forEach((it, idx) => {
    lines.push(`${idx + 1}. No. AR: *${it.docNumber}*`);
    lines.push(`   - Barang: ${it.productName}`);
    lines.push(`   - Sales Terinput: ${it.currentSalesCode}`);
    lines.push(`   - Seharusnya: *${it.targetSosmedCode}*`);
    if (it.status === 'PENALTY_REAL') {
      lines.push(`   - 🚨 *STATUS: LEWAT H+1 (DENDA SUNGGUHAN Rp 50.000)*`);
    } else {
      lines.push(`   - ⏳ *Tenggat: H+1*`);
    }
    lines.push('');
  });

  lines.push('Harap konfirmasi jika sales code sudah diubah di SAP. Terima kasih!');
  writeTextToClipboard(lines.join('\n'));
  showSaveToast(`📋 Format pesan follow-up WA untuk cabang ${cabangCode} berhasil disalin!`);
}

function exportClaimsPenaltyReport() {
  const penaltyItems = rawARClaimsList.filter(c => c.validationStatus !== 'TIDAK VALID' && (c.status === 'PENALTY_REAL' || c.status === 'RESOLVED_MANUAL_SOSMED'));
  if (penaltyItems.length === 0) {
    alert('Belum ada item AR yang terkena Denda Sungguhan (semua cabang masih dalam masa tenggang atau sudah direvisi tepat waktu).');
    return;
  }

  const byCab = {};
  let grandTotal = 0;
  penaltyItems.forEach(p => {
    const cab = p.cabang || 'LAINNYA';
    if (!byCab[cab]) byCab[cab] = { count: 0, totalDenda: 0, items: [] };
    byCab[cab].count++;
    byCab[cab].totalDenda += (p.penaltyAmount || 0);
    byCab[cab].items.push(p);
    grandTotal += (p.penaltyAmount || 0);
  });

  const nowStr = new Date().toISOString().split('T')[0];
  const excelData = [
    ['LAPORAN DENDA KASIR CABANG - FAKTUR AR LEWAT H+1', '', '', '', '', '', '', '', ''],
    [`Tanggal Rekap: ${formatCrosellingDate(nowStr)}`, '', '', '', '', '', '', '', ''],
    [`Total Denda Keseluruhan: ${formatRupiah(grandTotal)} (${penaltyItems.length} Kasus)`, '', '', '', '', '', '', '', ''],
    [''],
    ['NO', 'TANGGAL', 'PERIODE', 'NO. AR', 'CABANG', 'CUSTOMER & WA', 'NAMA BARANG', 'KASIR / SALES OFFLINE', 'KODE SOSMED', 'STATUS PENANGANAN', 'NOMINAL DENDA']
  ];

  penaltyItems.forEach((r, idx) => {
    excelData.push([
      idx + 1,
      formatCrosellingDate(r.postingDate),
      r.periode || 'Oktober-26',
      r.docNumber,
      r.cabang,
      `${r.customerName || '-'} (${r.customerPhone || '-'})`,
      r.productName,
      r.currentSalesCode || '-',
      r.targetSosmedCode,
      r.status === 'RESOLVED_MANUAL_SOSMED' ? 'Sudah Diubah Mandiri oleh Tim Sosmed' : 'Belum Diubah (Denda Aktif)',
      r.penaltyAmount || 0
    ]);
  });

  const ws = XLSX.utils.aoa_to_sheet(excelData);
  const wb = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(wb, ws, 'Rekap_Denda_Cabang');
  XLSX.writeFile(wb, `Rekap_Denda_Cabang_GadgetMart_${nowStr}.xlsx`);
  showSaveToast(`📋 Laporan Rekap Denda Cabang berhasil diunduh (${penaltyItems.length} kasus)!`);
}

function setClaimsSubTab(subTabName) {
  currentClaimsSubTab = subTabName;
  const cardThemes = {
    'COLLECTING': { id: 'cardStatCollecting', ring: 'ring-amber-500', bg: 'bg-amber-50/25' },
    'SHARED': { id: 'cardStatShared', ring: 'ring-orange-500', bg: 'bg-orange-50/25' },
    'PENALTY': { id: 'cardStatPenalty', ring: 'ring-rose-500', bg: 'bg-rose-50/25' },
    'RESOLVED': { id: 'cardStatResolved', ring: 'ring-emerald-500', bg: 'bg-emerald-50/25' },
    'INVALID': { id: 'cardStatInvalid', ring: 'ring-slate-400', bg: 'bg-slate-100/50' },
  };

  Object.entries(cardThemes).forEach(([st, conf]) => {
    const card = document.getElementById(conf.id);
    if (card) {
      if (st === subTabName) {
        card.classList.add('ring-2', conf.ring, conf.bg, 'shadow-md');
        card.classList.remove('opacity-75', 'bg-white');
      } else {
        card.classList.remove('ring-2', conf.ring, conf.bg, 'shadow-md');
        card.classList.add('opacity-75', 'bg-white');
      }
    }
  });

  updateClaimsActionButtonsState();
  claimsCurrentPage = 1;
  applyClaimsFilters();
}

function updateClaimsActionButtonsState() {
  const countCollecting = rawARClaimsList.filter(c => c.validationStatus !== 'TIDAK VALID' && c.status === 'COLLECTING').length;
  const btnShare = document.getElementById('btnShareBatchDay4');
  if (btnShare) {
    btnShare.style.display = (currentClaimsSubTab === 'COLLECTING') ? 'inline-flex' : 'none';
    btnShare.innerHTML = `
      <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
      <span>Paket &amp; Share</span>
      ${countCollecting > 0 ? `<span class="ml-1 rounded-full bg-blue-200/80 px-1.5 py-0.2 text-[10px] font-extrabold text-blue-900">${countCollecting}</span>` : ''}
    `;
  }

  const btnSingle = document.getElementById('btnDownloadSingleExcel');
  if (btnSingle) {
    btnSingle.innerHTML = `
      <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><polyline points="14 2 14 8 20 8"/><path d="M8 13h2"/><path d="M8 17h2"/><path d="M14 13h2"/><path d="M14 17h2"/></svg>
      <span>Unduh 1 Excel</span>
      ${(currentClaimsSubTab === 'COLLECTING' && countCollecting > 0) ? `<span class="ml-1 rounded-full bg-teal-200/80 px-1.5 py-0.2 text-[10px] font-extrabold text-teal-900">${countCollecting}</span>` : ''}
    `;
  }
}

function applyClaimsFilters() {
  const cabEl = document.getElementById('claimsFilterCabang');
  const sosEl = document.getElementById('claimsFilterSosmed');
  const tglEl = document.getElementById('claimsFilterTanggal');
  const searchEl = document.getElementById('claimsSearchInput');

  const cabVal = cabEl ? cabEl.value : 'ALL';
  const sosVal = sosEl ? sosEl.value : 'ALL';
  const tglVal = tglEl ? tglEl.value : '';
  let keyword = '';
  if (searchEl) {
    const rawVal = String(searchEl.value || '').trim();
    if (rawVal.toLowerCase().includes('superadmin') || (rawVal.includes('@') && rawVal.includes('.com') && !window._userExplicitTypedClaimsSearch)) {
      searchEl.value = '';
    }
    if (!searchEl._hasClaimsTypeListener) {
      searchEl._hasClaimsTypeListener = true;
      searchEl.addEventListener('input', function() {
        window._userExplicitTypedClaimsSearch = true;
      });
    }
    keyword = (searchEl.value || '').trim().toLowerCase();
  }

  filteredARClaimsList = rawARClaimsList.filter(c => {
    if (currentClaimsSubTab === 'INVALID') {
      if (c.validationStatus !== 'TIDAK VALID') return false;
    } else {
      // Sub-tab lain hanya menampilkan yang VALID
      if (c.validationStatus === 'TIDAK VALID') return false;

      if (currentClaimsSubTab === 'COLLECTING') {
        if (c.status !== 'COLLECTING') return false;
      } else if (currentClaimsSubTab === 'SHARED') {
        if (c.status !== 'SHARED') return false;
      } else if (currentClaimsSubTab === 'PENALTY') {
        if (c.status !== 'PENALTY_REAL' && c.status !== 'RESOLVED_MANUAL_SOSMED') return false;
      } else if (currentClaimsSubTab === 'RESOLVED') {
        if (c.status !== 'RESOLVED_BY_STORE') return false;
      }
    }

    if (cabVal !== 'ALL' && c.cabang !== cabVal) return false;
    if (sosVal !== 'ALL' && c.targetSosmedCode !== sosVal) return false;

    if (tglVal) {
      const itemDate = parseDateToISO(c.collectDate || c.postingDate);
      if (itemDate !== tglVal) return false;
    }

    if (keyword) {
      const comb = `${c.docNumber} ${c.productName} ${c.cabang} ${c.currentSalesCode} ${c.targetSosmedCode} ${c.customerName} ${c.customerPhone} ${c.invalidReason || ''}`.toLowerCase();
      if (!comb.includes(keyword)) return false;
    }

    return true;
  });

  let activeCount = 0;
  if (cabVal !== 'ALL') activeCount++;
  if (sosVal !== 'ALL') activeCount++;
  if (tglVal) activeCount++;
  const badgeEl = document.getElementById('claimsFilterActiveCount');
  if (badgeEl) badgeEl.innerText = activeCount;

  renderARClaimsTable();
}

function toggleClaimsFiltersSection() {
  const el = document.getElementById('claimsFilterSection');
  if (el) {
    el.style.display = (el.style.display === 'none' ? 'flex' : 'none');
  }
}
window.toggleClaimsFiltersSection = toggleClaimsFiltersSection;

// Modal Format Keep Viewer
let currentClaimKeepTextToCopy = '';

function openClaimKeepModal(claimId) {
  const item = rawARClaimsList.find(c => c.id === claimId);
  if (!item || !item.keepText) return;

  const modal = document.getElementById('claimKeepDetailModal');
  const titleEl = document.getElementById('claimKeepModalTitle');
  const subEl = document.getElementById('claimKeepModalSubtitle');
  const contentEl = document.getElementById('claimKeepModalContent');

  if (titleEl) titleEl.innerText = `Detail Format Keep (${item.cabang || '-'})`;
  if (subEl) subEl.innerText = `Faktur AR: ${item.docNumber} • Customer: ${item.customerName || '-'} (${item.customerPhone || '-'})`;
  if (contentEl) contentEl.innerText = item.keepText;

  currentClaimKeepTextToCopy = item.keepText;

  const btnCopy = document.getElementById('btnCopyClaimKeepModal');
  if (btnCopy) btnCopy.innerText = 'Salin Teks';

  if (modal) modal.style.display = 'flex';
}
window.openClaimKeepModal = openClaimKeepModal;

function closeClaimKeepModal() {
  const modal = document.getElementById('claimKeepDetailModal');
  if (modal) modal.style.display = 'none';
}
window.closeClaimKeepModal = closeClaimKeepModal;

function copyClaimKeepModalText() {
  if (!currentClaimKeepTextToCopy) return;
  navigator.clipboard.writeText(currentClaimKeepTextToCopy).then(() => {
    const btn = document.getElementById('btnCopyClaimKeepModal');
    if (btn) {
      btn.innerText = 'Tersalin!';
      setTimeout(() => { if (btn) btn.innerText = 'Salin Teks'; }, 2000);
    }
  }).catch(() => {
    alert("Gagal menyalin format keep.");
  });
}
window.copyClaimKeepModalText = copyClaimKeepModalText;

function renderARClaimsModule() {
  populateClaimsDropdowns();

  let countCollecting = 0;
  let countShared = 0;
  let countPenalty = 0;
  let countResolved = 0;
  let countInvalid = 0;
  let totalPenaltyRp = 0;

  rawARClaimsList.forEach(c => {
    if (c.validationStatus === 'TIDAK VALID') {
      countInvalid++;
      return;
    }
    if (c.status === 'COLLECTING') countCollecting++;
    else if (c.status === 'SHARED') countShared++;
    else if (c.status === 'PENALTY_REAL' || c.status === 'RESOLVED_MANUAL_SOSMED') {
      countPenalty++;
      totalPenaltyRp += (c.penaltyAmount || 0);
    } else if (c.status === 'RESOLVED_BY_STORE') countResolved++;
  });

  const heroSub = document.getElementById('claimsHeroSub');
  if (heroSub) {
    heroSub.innerText = `${rawARClaimsList.length.toLocaleString('id-ID')} data klaim faktur AR dari siklus pengawasan denda`;
  }

  const elColl = document.getElementById('claimCountCollecting');
  const elShar = document.getElementById('claimCountShared');
  const elPen = document.getElementById('claimCountPenalty');
  const elPenRp = document.getElementById('claimTotalPenaltyRp');
  const elRes = document.getElementById('claimCountResolved');
  const elInv = document.getElementById('claimCountInvalid');

  if (elColl) elColl.innerText = countCollecting.toLocaleString('id-ID');
  if (elShar) elShar.innerText = countShared.toLocaleString('id-ID');
  if (elPen) elPen.innerText = countPenalty.toLocaleString('id-ID');
  if (elPenRp) elPenRp.innerText = `${formatRupiah(totalPenaltyRp)} (${countPenalty} Item)`;
  if (elRes) elRes.innerText = countResolved.toLocaleString('id-ID');
  if (elInv) elInv.innerText = countInvalid.toLocaleString('id-ID');

  const bColl = document.getElementById('badgeSubtabCollecting');
  const bShar = document.getElementById('badgeSubtabShared');
  const bPen = document.getElementById('badgeSubtabPenalty');
  const bRes = document.getElementById('badgeSubtabResolved');
  const bInv = document.getElementById('badgeSubtabInvalid');

  if (bColl) bColl.innerText = countCollecting;
  if (bShar) bShar.innerText = countShared;
  if (bPen) bPen.innerText = countPenalty;
  if (bRes) bRes.innerText = countResolved;
  if (bInv) bInv.innerText = countInvalid;

  updateClaimsActionButtonsState();
  applyClaimsFilters();
}

function renderARClaimsTable() {
  const tbody = document.getElementById('claimsTableBody');
  if (!tbody) return;
  tbody.innerHTML = '';

  const total = filteredARClaimsList.length;
  const maxPage = Math.max(1, Math.ceil(total / CLAIMS_PAGE_SIZE));
  const startIdx = (claimsCurrentPage - 1) * CLAIMS_PAGE_SIZE;
  const endIdx = Math.min(startIdx + CLAIMS_PAGE_SIZE, total);
  const pageRows = filteredARClaimsList.slice(startIdx, endIdx);

  const heroSub = document.getElementById('claimsHeroSub');
  if (heroSub) {
    heroSub.innerText = `${total.toLocaleString('id-ID')} data klaim faktur AR pada sub-tab ini`;
  }

  const infoEl = document.getElementById('claimsPaginationInfo');
  if (infoEl) {
    infoEl.innerText = total > 0 
      ? `Menampilkan ${startIdx + 1} - ${endIdx} dari total ${total.toLocaleString('id-ID')} Data Klaim`
      : 'Tidak ada data klaim untuk filter ini';
  }
  const curPageText = document.getElementById('claimsCurrentPageText');
  if (curPageText) curPageText.innerText = `Halaman ${claimsCurrentPage} / ${maxPage}`;
  const btnPrev = document.getElementById('btnClaimsPrev');
  if (btnPrev) btnPrev.disabled = claimsCurrentPage <= 1;
  const btnNext = document.getElementById('btnClaimsNext');
  if (btnNext) btnNext.disabled = claimsCurrentPage >= maxPage;

  const checkAll = document.getElementById('checkAllClaims');
  if (checkAll) checkAll.checked = false;
  const bar = document.getElementById('claimsBulkActionBar');
  if (bar) bar.style.display = 'none';
  if (typeof selectedClaimIds !== 'undefined') selectedClaimIds.clear();

  if (pageRows.length === 0) {
    tbody.innerHTML = `<tr><td colspan="14" class="text-center py-10 text-slate-400 text-xs font-medium">Tidak ada data klaim AR pada status ini. Silakan pilih tab status lain di atas jika ada antrean data.</td></tr>`;
    return;
  }

  pageRows.forEach((r, i) => {
    const rawWA = String(r.customerPhone || '').replace(/\D/g, '');
    const normWA = normalizePhone(rawWA);
    const displayWA = formatPhoneDisplay(rawWA);
    const custName = r.customerName || '-';
    const initials = getCustomerInitials(custName);

    // 1. CUSTOMER: Avatar Circle (slate-900) + Name Bold + Phone Subtext (Persis Format Keep)
    const custHtml = `
      <div class="customer-cell-flex">
        <div class="avatar-circle-sm" title="${custName}">${initials}</div>
        <div class="customer-info-box">
          <span class="customer-name-bold">${custName}</span>
          ${(normWA && normWA.length >= 8) ? `
            <a href="https://wa.me/${normWA}" target="_blank" class="customer-phone-sub" title="Hubungi customer di WhatsApp">
              ${displayWA}
            </a>
          ` : `<span class="customer-phone-sub">${displayWA || '-'}</span>`}
        </div>
      </div>
    `;

    // 2. TANGGAL: Formatted Date + Periode
    const dateFormatted = formatCrosellingDate(r.postingDate) || '-';
    const periodeDisplay = r.periode || '';
    const dateHtml = `
      <div style="font-weight: 700; color: #0f172a; white-space: nowrap; font-variant-numeric: tabular-nums;">${dateFormatted}</div>
      ${periodeDisplay ? `<div style="font-size: 0.70rem; color: #64748b; margin-top: 2px;">${periodeDisplay}</div>` : ''}
    `;

    // 3. NO. AR: Bold Clickable Number
    const arHtml = `
      <div class="cell-report-ar-wrapper" style="justify-content: center;">
        <span class="text-ar-number-bold font-mono text-brand-700 hover:underline cursor-pointer" onclick="openARDetailModal('${r.docNumber}')" title="Klik untuk cek detail faktur AR" style="font-variant-numeric: tabular-nums;">
          ${r.docNumber}
        </span>
      </div>
    `;

    // 4. BARANG: Product name bold + Harga Jual
    const barangHtml = `
      <div style="font-weight: 700; color: #0f172a; font-size: 0.82rem; line-height: 1.35;">${r.productName || '-'}</div>
      <div style="font-size: 0.72rem; color: #64748b; margin-top: 3px; font-variant-numeric: tabular-nums; font-weight: 600;">${formatRupiah(r.hargaJual)}</div>
    `;

    // 5. KODE SOSMED: Pill badge + PIC
    const sosmedHtml = `
      <span class="badge-sosmed-pill" style="font-size: 0.72rem; padding: 3px 8px; font-weight: 700;">${r.targetSosmedCode || '-'}</span>
      ${r.picSosmed ? `<div style="font-size: 0.70rem; color: #64748b; margin-top: 3px;">${r.picSosmed}</div>` : ''}
    `;

    // 6. CABANG: Bold Branch Name
    const cabangHtml = `
      <span style="font-weight: 800; font-size: 0.80rem; color: #0f172a; letter-spacing: 0.02em;">${r.cabang || '-'}</span>
    `;

    // 7. DENDA: Sleek Dot Badges (Executive Anti-Slop Clean Style)
    let dendaDisplay = '';
    if (r.status === 'COLLECTING' || r.status === 'SHARED') {
      dendaDisplay = r.isHandphone 
        ? `<span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 border border-amber-200/90 px-2.5 py-1 text-[11px] font-bold text-amber-800 shadow-2xs whitespace-nowrap"><span class="size-1.5 rounded-full bg-amber-500 animate-pulse"></span>Potensi Rp 50.000</span>` 
        : `<span class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-400 select-none whitespace-nowrap"><span class="size-1.5 rounded-full bg-slate-300"></span>Rp 0 (Pass)</span>`;
    } else if (r.status === 'PENALTY_REAL' || r.status === 'RESOLVED_MANUAL_SOSMED') {
      dendaDisplay = r.isHandphone 
        ? `<span class="inline-flex items-center gap-1.5 rounded-full bg-rose-50 border border-rose-200 px-2.5 py-1 text-[11px] font-bold text-rose-700 shadow-2xs whitespace-nowrap"><span class="size-1.5 rounded-full bg-rose-500"></span>Denda Rp 50.000</span>` 
        : `<span class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-400 select-none whitespace-nowrap"><span class="size-1.5 rounded-full bg-slate-300"></span>Rp 0 (Pass)</span>`;
    } else if (r.status === 'RESOLVED_BY_STORE') {
      dendaDisplay = `<span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 border border-emerald-200 px-2.5 py-1 text-[11px] font-bold text-emerald-700 shadow-2xs whitespace-nowrap"><span class="size-1.5 rounded-full bg-emerald-500"></span>Gugur (Pass)</span>`;
    } else {
      dendaDisplay = `<span class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-400 select-none whitespace-nowrap"><span class="size-1.5 rounded-full bg-slate-300"></span>-</span>`;
    }

    // 8. FORMAT KEEP: Clean 2-Line Snippet with Click-to-Modal (No Native Scrollbars)
    const keepClean = (r.keepText || '').trim();
    const keepHtml = keepClean ? `
      <div class="cursor-pointer group" onclick="openClaimKeepModal('${r.id}')" title="Klik untuk cek detail lengkap format keep">
        <div class="text-[11px] font-mono text-slate-700 bg-slate-50 group-hover:bg-slate-100 border border-slate-200/80 group-hover:border-slate-300 rounded-lg p-2 transition line-clamp-2 leading-relaxed">
          ${escapeHtml(keepClean)}
        </div>
      </div>
    ` : `<span class="text-slate-400 text-xs">-</span>`;

    // 9. EVIDENCE: Clean thumbnail or modern photo upload button
    const imgs = (Array.isArray(r.evidenceImages) && r.evidenceImages.length > 0)
      ? r.evidenceImages
      : (r.evidenceImage ? [r.evidenceImage] : []);

    let evidenceHtml = '';
    if (imgs.length > 0) {
      const thumbsHtml = imgs.slice(0, 2).map((imgUrl, i) => `
        <div class="evidence-thumb-wrapper" onclick="openEvidenceImageModal('${r.id}', ${i})" title="Bukti ${i + 1} dari ${imgs.length} (Klik untuk perbesar)">
          <img src="${imgUrl}" class="evidence-thumb-img" alt="Bukti ${i + 1}">
          <div class="evidence-zoom-hint">${i + 1}</div>
        </div>
      `).join('');

      const moreBadge = imgs.length > 2 
        ? `<span class="evidence-more-badge" onclick="openEvidenceImageModal('${r.id}', 2)" title="Lihat ${imgs.length - 2} bukti lainnya">+${imgs.length - 2}</span>` 
        : '';

      evidenceHtml = `
        <div class="evidence-cell">
          <div class="evidence-thumbs-strip">
            ${thumbsHtml}
            ${moreBadge}
          </div>
          <div class="evidence-cell-actions" style="margin-top: 3px;">
            <button type="button" class="btn-evidence-tiny" onclick="triggerEvidenceUpload('${r.id}')" title="Tambah foto bukti lain pada baris ini">+ Tambah</button>
            <button type="button" class="btn-evidence-tiny" onclick="openEvidenceImageModal('${r.id}', 0)" title="Lihat galeri semua foto bukti (${imgs.length})">Lihat (${imgs.length})</button>
            <button type="button" class="btn-evidence-tiny btn-evidence-del" onclick="removeEvidenceImage('${r.id}')" title="Hapus foto bukti baris ini">Hapus</button>
          </div>
        </div>
      `;
    } else {
      evidenceHtml = `
        <button type="button" class="inline-flex items-center gap-1 rounded-lg border border-dashed border-slate-300 bg-slate-50/80 px-2 py-1 text-[11px] font-semibold text-slate-500 hover:text-brand-700 hover:border-brand-300 hover:bg-brand-50/50 transition cursor-pointer" onclick="triggerEvidenceUpload('${r.id}')" title="Unggah bukti format keep (foto / screenshot)">
          <svg class="size-3 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
          <span>+ Bukti</span>
        </button>
      `;
    }

    // 10. AR SALES EMPLOYEE
    const salesHtml = `
      <span style="font-size: 0.76rem; font-weight: 600; color: #334155;">${r.currentSalesCode || '-'}</span>
    `;

    // 11. STATUS VALIDASI
    const isInvalid = (r.validationStatus === 'TIDAK VALID');
    const validityHtml = `
      <select class="select-claim-validity ${isInvalid ? 'invalid' : 'valid'}" onchange="handleClaimValidityChange('${r.id}', this.value)" title="Ubah status validasi klaim">
        <option value="VALID" ${!isInvalid ? 'selected' : ''}>Valid</option>
        <option value="TIDAK VALID" ${isInvalid ? 'selected' : ''}>Tidak Valid</option>
      </select>
    `;

    // 12. ALASAN TIDAK VALID
    const reasonHtml = isInvalid ? `
      <input type="text" class="input-claim-reason" value="${r.invalidReason || ''}" placeholder="Tulis alasan..." onchange="handleClaimInvalidReasonChange('${r.id}', this.value)" title="Alasan tidak valid">
    ` : `<span style="color: #94a3b8; font-size: 0.76rem;">-</span>`;

    // 13. AKSI: Modern Tailwind Compact Buttons
    let actionBtn = '';
    if (r.status === 'COLLECTING') {
      actionBtn = `
        <button type="button" class="inline-flex items-center rounded-lg p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition cursor-pointer" onclick="deleteARClaimItem('${r.id}')" title="Hapus dari antrean klaim">
          <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
        </button>
      `;
    } else if (r.status === 'SHARED') {
      actionBtn = `
        <div class="inline-flex items-center gap-1">
          <button type="button" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-50 transition cursor-pointer shadow-2xs" onclick="copyBranchWAFollowupMessage('${r.cabang}')" title="Salin pesan follow-up WA untuk cabang ini">
            <svg class="size-3 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            <span>WA</span>
          </button>
          <button type="button" class="inline-flex items-center rounded-lg p-1 text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition cursor-pointer" onclick="deleteARClaimItem('${r.id}')" title="Hapus">
            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
          </button>
        </div>
      `;
    } else if (r.status === 'PENALTY_REAL') {
      actionBtn = `
        <div class="inline-flex items-center gap-1">
          <button type="button" class="inline-flex items-center rounded-lg bg-rose-600 px-2 py-1 text-[11px] font-bold text-white hover:bg-rose-700 transition cursor-pointer shadow-2xs" onclick="markClaimResolvedManually('${r.id}')" title="Tandai sudah direvisi mandiri oleh tim sosmed di SAP">
            <span>Revisi</span>
          </button>
          <button type="button" class="inline-flex items-center rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-50 transition cursor-pointer shadow-2xs" onclick="copyBranchWAFollowupMessage('${r.cabang}')" title="Kirim teguran denda ke cabang">
            <span>Tegur</span>
          </button>
        </div>
      `;
    } else {
      actionBtn = `
        <button type="button" class="inline-flex items-center rounded-lg p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition cursor-pointer" onclick="deleteARClaimItem('${r.id}')" title="Hapus">
          <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
        </button>
      `;
    }

    const tr = document.createElement('tr');
    if (isInvalid) {
      tr.classList.add('row-lose-tint');
    }

    tr.innerHTML = `
      <td class="text-center">
        <input type="checkbox" class="claim-row-check rounded border-slate-300 text-teal-600 focus:ring-teal-500 cursor-pointer" value="${r.id}" onchange="updateClaimsBulkBar()">
      </td>
      <td class="text-left">${custHtml}</td>
      <td class="text-center">${dateHtml}</td>
      <td class="text-center">${arHtml}</td>
      <td class="text-left">${barangHtml}</td>
      <td class="text-center">${sosmedHtml}</td>
      <td class="text-center">${cabangHtml}</td>
      <td class="text-center">${dendaDisplay}</td>
      <td class="text-left">${keepHtml}</td>
      <td class="text-center">${evidenceHtml}</td>
      <td class="text-left">${salesHtml}</td>
      <td class="text-center">${validityHtml}</td>
      <td class="text-left">${reasonHtml}</td>
      <td class="text-center">${actionBtn}</td>
    `;
    tbody.appendChild(tr);
  });
}


function populateClaimsDropdowns() {
  const cabSelect = document.getElementById('claimsFilterCabang');
  const sosSelect = document.getElementById('claimsFilterSosmed');

  if (cabSelect) {
    const curCab = cabSelect.value;
    const branches = Array.from(new Set(rawARClaimsList.map(c => c.cabang).filter(Boolean))).sort();
    let cabOpts = '<option value="ALL">Semua Cabang Toko</option>';
    branches.forEach(b => {
      cabOpts += `<option value="${b}" ${b === curCab ? 'selected' : ''}>${b}</option>`;
    });
    cabSelect.innerHTML = cabOpts;
  }

  if (sosSelect) {
    const curSos = sosSelect.value;
    const sosList = Array.from(new Set(rawARClaimsList.map(c => c.targetSosmedCode).filter(Boolean))).sort();
    let sosOpts = '<option value="ALL">Semua Kode Sosmed</option>';
    sosList.forEach(s => {
      sosOpts += `<option value="${s}" ${s === curSos ? 'selected' : ''}>${s}</option>`;
    });
    sosSelect.innerHTML = sosOpts;
  }
}

function resetClaimsFilters() {
  if (document.getElementById('claimsFilterCabang')) document.getElementById('claimsFilterCabang').value = 'ALL';
  if (document.getElementById('claimsFilterSosmed')) document.getElementById('claimsFilterSosmed').value = 'ALL';
  if (document.getElementById('claimsFilterTanggal')) document.getElementById('claimsFilterTanggal').value = '';
  if (document.getElementById('claimsSearchInput')) document.getElementById('claimsSearchInput').value = '';
  claimsCurrentPage = 1;
  applyClaimsFilters();
}

function changeClaimsPage(delta) {
  const maxPage = Math.max(1, Math.ceil(filteredARClaimsList.length / CLAIMS_PAGE_SIZE));
  const newPage = claimsCurrentPage + delta;
  if (newPage >= 1 && newPage <= maxPage) {
    claimsCurrentPage = newPage;
    renderARClaimsTable();
  }
}

// ==========================================================================
// LAZY-LOAD COORDINATOR PER TAB (MENCEGAH LOADING SEMUA DATASET SEKALIGUS)
// ==========================================================================
let _wsMetaLoadedPromise = null;
let _wsARClaimsLoadedPromise = null;
let _wsSalesFilesLoadedPromise = null;
let _wsKeepLoadedPromise = null;

function ensureWorkspaceMetaLoaded() {
  if (!_wsMetaLoadedPromise) {
    _wsMetaLoadedPromise = Promise.allSettled([
      loadMonthlyTargets(),
      loadSalesPhotos(),
      loadMonthlyArchives()
    ]).then(() => {
      try { populateAdminPanel(getMasterSales()); } catch (e) {}
      try { onAdminTargetMonthChange(); } catch (e) {}
      try { renderArchiveGrid(); } catch (e) {}
    });
  }
  return _wsMetaLoadedPromise;
}

function ensureARClaimsLoaded() {
  if (!_wsARClaimsLoadedPromise) {
    _wsARClaimsLoadedPromise = Promise.resolve(loadARClaimsData()).catch((e) => {
      console.warn('loadARClaimsData lazy error:', e);
    });
  }
  return _wsARClaimsLoadedPromise;
}

function ensureDefaultSalesFilesLoaded() {
  if (!_wsSalesFilesLoadedPromise) {
    _wsSalesFilesLoadedPromise = (async () => {
      try { await loadAllDefaultFiles(); } catch (e) { console.error('loadAllDefaultFiles error:', e); }
      try { populateDashboardFilterDropdowns(); } catch (e) {}
      try { applyDashboardFilters(); } catch (e) {}
    })();
  }
  return _wsSalesFilesLoadedPromise;
}

function ensureKeepDataLoaded(silent = true) {
  if (Array.isArray(rawKeepRows) && rawKeepRows.length > 0) {
    return Promise.resolve();
  }
  if (!_wsKeepLoadedPromise) {
    _wsKeepLoadedPromise = Promise.resolve(loadKeepData(silent)).catch((e) => {
      console.warn('loadKeepData lazy error:', e);
      _wsKeepLoadedPromise = null;
    });
  }
  return _wsKeepLoadedPromise;
}

async function ensureWorkspaceDataForTab(tabIndex) {
  const idx = Number(tabIndex);
  const needsSalesFiles = [1, 2, 3, 5, 6].includes(idx);
  const needsMeta = [1, 2, 7, 8].includes(idx);
  const needsClaims = [5, 6].includes(idx);
  const needsKeep = [4, 5, 6, 9, 10, 11, 13, 14].includes(idx);

  const tasks = [];
  if (needsMeta) tasks.push(ensureWorkspaceMetaLoaded());
  if (needsClaims) tasks.push(ensureARClaimsLoaded());
  if (needsSalesFiles) tasks.push(ensureDefaultSalesFilesLoaded());
  if (needsKeep) tasks.push(ensureKeepDataLoaded(true));

  if (tasks.length === 0) return;

  await Promise.allSettled(tasks);

  // Render ulang tab aktif bila dataset yang dibutuhkan baru selesai dimuat
  if (Number(currentActiveTab) === 1) {
    try { populateDashboardFilterDropdowns(); } catch (e) {}
    try { applyDashboardFilters(); } catch (e) {}
  } else if (Number(currentActiveTab) === 5 && typeof runARMissingSosmedAudit === 'function') {
    runARMissingSosmedAudit();
  } else if (Number(currentActiveTab) === 6) {
    if (rawAuditARList.length === 0 && typeof runARMissingSosmedAudit === 'function') {
      runARMissingSosmedAudit();
    }
    if (typeof renderARClaimsModule === 'function') renderARClaimsModule();
  } else if (Number(currentActiveTab) === 7 && typeof renderArchiveGrid === 'function') {
    renderArchiveGrid();
  } else if (Number(currentActiveTab) === 8) {
    try { populateAdminPanel(getMasterSales()); } catch (e) {}
    try { onAdminTargetMonthChange(); } catch (e) {}
    try { renderAdminPhotoTable(); } catch (e) {}
  } else if (Number(currentActiveTab) === 13 && typeof applyMarketplaceFilters === 'function') {
    applyMarketplaceFilters();
  } else if (Number(currentActiveTab) === 14 && typeof renderTab14ClosingRateDashboard === 'function') {
    renderTab14ClosingRateDashboard();
  }
}
window.ensureWorkspaceDataForTab = ensureWorkspaceDataForTab;

// Auto init on page load with state resilience (Lazy-Loaded per active tab)
async function initSosmedApp() {
  // 1. Tampilkan tab target segera tanpa menunggu network
  const initialActiveTab = (typeof window.WORKSPACE_ACTIVE_TAB === 'number') ? window.WORKSPACE_ACTIVE_TAB : 1;
  const keepInput = document.getElementById('keepSearchInput');
  if (keepInput) keepInput.value = '';
  if (typeof toggleKeepClearBtn === 'function') toggleKeepClearBtn();
  if (typeof sanitizeKeepAutofill === 'function') sanitizeKeepAutofill();

  // Tangkal delay autofill agresif dari password manager Chrome/Edge
  [100, 300, 600, 1200].forEach(delay => {
    setTimeout(() => {
      if (typeof sanitizeKeepAutofill === 'function') sanitizeKeepAutofill();
    }, delay);
  });

  if (typeof switchTab === 'function') {
    try { switchTab(initialActiveTab); } catch (e) { console.warn('switchTab init error:', e); }
  }

  try { initLiveClock(); } catch (e) { console.warn('initLiveClock error:', e); }

  // 2. Lazy-Load per Tab: hanya muat dataset yang dibutuhkan tab aktif (bukan seluruh 12 tab sekaligus)
  await ensureWorkspaceDataForTab(initialActiveTab);

  // 3. Jalankan Realtime Sync Engine terkontrol (tanpa SSE 404, 0 request saat tab hidden)
  setTimeout(() => {
    try { startRealtimeSyncEngine(); } catch (e) { console.warn('startRealtimeSyncEngine error:', e); }
  }, 500);

  // 5. Anti-Autofill Guard: Bersihkan credential (superadmin@gmail.com dsb) yang salah diinjeksi oleh password manager browser ke kolom search
  window._userExplicitTypedSearchMap = window._userExplicitTypedSearchMap || {};
  ['auditSearchInput', 'claimsSearchInput', 'omniSearchInput', 'keepSearchInput', 'csSearchInput'].forEach(id => {
    const el = document.getElementById(id);
    if (el) {
      el.addEventListener('input', function() {
        window._userExplicitTypedSearchMap[id] = true;
      });
    }
  });

  [100, 250, 500, 900, 1500, 2500].forEach(delay => {
    setTimeout(() => {
      ['auditSearchInput', 'claimsSearchInput', 'omniSearchInput', 'keepSearchInput', 'csSearchInput'].forEach(id => {
        const el = document.getElementById(id);
        if (el && !window._userExplicitTypedSearchMap[id]) {
          const val = String(el.value || '').trim();
          if (val.toLowerCase().includes('superadmin') || (val.includes('@') && val.includes('.com'))) {
            el.value = '';
            if (id === 'auditSearchInput' && typeof applyAuditFilters === 'function') applyAuditFilters();
            if (id === 'claimsSearchInput' && typeof applyClaimsFilters === 'function') applyClaimsFilters();
            if (id === 'keepSearchInput' && typeof applyKeepFilters === 'function') applyKeepFilters();
            if (id === 'omniSearchInput' && typeof renderOmniInboxSidebar === 'function') renderOmniInboxSidebar();
            if (id === 'csSearchInput' && typeof applyCustomerSegmentationFilters === 'function') applyCustomerSegmentationFilters();
          }
        }
      });
    }, delay);
  });
}
window.initSosmedApp = initSosmedApp;

if (document.readyState === 'loading') {
  window.addEventListener('DOMContentLoaded', initSosmedApp);
} else {
  initSosmedApp();
}

// Shortcut Global Cmd+K / Ctrl+K untuk Fokus ke Search Bar Aktif (Gambar 1 & 2)
document.addEventListener('keydown', (e) => {
  if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
    e.preventDefault();
    if (currentActiveTab === 4) {
      const inp = document.getElementById('keepSearchInput');
      if (inp) { inp.focus(); inp.select(); }
    } else if (currentActiveTab === 5) {
      const inp = document.getElementById('auditSearchInput');
      if (inp) { inp.focus(); inp.select(); }
    } else if (currentActiveTab === 9) {
      const inp = document.getElementById('omniSearchInput');
      if (inp) { inp.focus(); inp.select(); }
    }
  }
});

// ==========================================================================
// ==========================================================================
// 17. OMNICHANNEL INBOX FU CONSOLE (LIGHT CRM ENGINE - CLEAN MONOCHROME)
// ==========================================================================

// GEOMETRIC BOT AVATAR GENERATOR (Ringan, Unik per Pengirim Sesuai Referensi)
function generateBotAvatarSvg(identifier, size) {
  size = size || 36;
  let hash = 0;
  const str = String(identifier || 'PIC');
  for (let i = 0; i < str.length; i++) {
    hash = ((hash << 5) - hash) + str.charCodeAt(i);
    hash |= 0;
  }
  const absHash = Math.abs(hash);
  const colors = [
    '#f97316', '#ef4444', '#10b981', '#3b82f6',
    '#8b5cf6', '#ec4899', '#d97706', '#06b6d4',
    '#64748b', '#14b8a6', '#f43f5e', '#84cc16'
  ];
  const color = colors[absHash % colors.length];
  const shapeIndex = Math.floor(absHash / colors.length) % 7;

  let shapePath = '';
  let eyes = '<circle cx="16" cy="19" r="2.6" fill="#0f172a"/><circle cx="24" cy="19" r="2.6" fill="#0f172a"/>';

  if (shapeIndex === 0) {
    // Circle
    shapePath = '<circle cx="20" cy="20" r="18" fill="' + color + '"/>';
  } else if (shapeIndex === 1) {
    // Squircle (Rounded Square)
    shapePath = '<rect x="3" y="3" width="34" height="34" rx="10" fill="' + color + '"/>';
  } else if (shapeIndex === 2) {
    // Pill / Stadium
    shapePath = '<rect x="2" y="8" width="36" height="24" rx="12" fill="' + color + '"/>';
    eyes = '<circle cx="16" cy="20" r="2.6" fill="#0f172a"/><circle cx="24" cy="20" r="2.6" fill="#0f172a"/>';
  } else if (shapeIndex === 3) {
    // Rounded Triangle
    shapePath = '<path d="M 18 5.5 C 19 3.5 21 3.5 22 5.5 L 36.5 30 C 37.5 32 36.5 35 34 35 L 6 35 C 3.5 35 2.5 32 3.5 30 Z" fill="' + color + '"/>';
    eyes = '<circle cx="16" cy="24" r="2.5" fill="#0f172a"/><circle cx="24" cy="24" r="2.5" fill="#0f172a"/>';
  } else if (shapeIndex === 4) {
    // Hexagon
    shapePath = '<path d="M 20 3 L 34.5 11 C 36 12 37 14 37 16 L 37 24 C 37 26 36 28 34.5 29 L 20 37 C 19 37.5 17 37.5 16 37 L 5.5 29 C 4 28 3 26 3 24 L 3 16 C 3 14 4 12 5.5 11 Z" fill="' + color + '"/>';
    eyes = '<circle cx="16" cy="20" r="2.6" fill="#0f172a"/><circle cx="24" cy="20" r="2.6" fill="#0f172a"/>';
  } else if (shapeIndex === 5) {
    // Cloud
    shapePath = '<path d="M 10 32 L 30 32 A 6 6 0 0 0 36 26 A 5 5 0 0 0 33 18 A 8 8 0 0 0 18 13 A 6 6 0 0 0 8 19 A 5 5 0 0 0 4 25 A 6 6 0 0 0 10 32 Z" fill="' + color + '"/>';
    eyes = '<circle cx="17" cy="23" r="2.4" fill="#0f172a"/><circle cx="23" cy="23" r="2.4" fill="#0f172a"/>';
  } else {
    // Droplet / Teardrop
    shapePath = '<path d="M 20 3 C 20 3 35 18 35 26 C 35 33.5 28.5 37 20 37 C 11.5 37 5 33.5 5 26 C 5 18 20 3 20 3 Z" fill="' + color + '"/>';
    eyes = '<circle cx="16" cy="25" r="2.5" fill="#0f172a"/><circle cx="24" cy="25" r="2.5" fill="#0f172a"/>';
  }

  return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 40 40" style="display:block;">' + shapePath + eyes + '</svg>';
}

// CACHE & FETCHER FOTO PROFIL WHATSAPP ASLI (Memory + LocalStorage)
window._omniAvatarMap = window._omniAvatarMap || {};
try {
  const savedAvatars = localStorage.getItem('dcms_omni_avatars');
  if (savedAvatars) window._omniAvatarMap = JSON.parse(savedAvatars) || {};
} catch (e) {}

const _omniFetchingAvatars = {};

function handleOmniAvatarClick(e, phoneOrKey) {
  if (e) e.stopPropagation();
  const clean = typeof normalizeWhatsAppPhone === 'function' ? normalizeWhatsAppPhone(phoneOrKey) : String(phoneOrKey).replace(/\D/g, '');
  const avatarUrl = window._omniAvatarMap[clean] || window._omniAvatarMap[phoneOrKey];
  if (avatarUrl && typeof avatarUrl === 'string' && avatarUrl.startsWith('http')) {
    openOmniImageModal(avatarUrl);
  }
}

function getOmniAvatarHtml(phoneOrKey, size) {
  size = size || 36;
  if (!phoneOrKey) return generateBotAvatarSvg('PIC', size);

  const clean = typeof normalizeWhatsAppPhone === 'function' ? normalizeWhatsAppPhone(phoneOrKey) : String(phoneOrKey).replace(/\D/g, '');
  const avatarUrl = window._omniAvatarMap[clean] || window._omniAvatarMap[phoneOrKey];

  if (avatarUrl && typeof avatarUrl === 'string' && avatarUrl.startsWith('http')) {
    return '<img src="' + escapeHtml(avatarUrl) + '" alt="Avatar" class="omni-avatar-img" style="width:' + size + 'px; height:' + size + 'px; min-width:' + size + 'px; border-radius:50%; object-fit:cover; display:block; cursor:pointer;" onclick="handleOmniAvatarClick(event, \'' + escapeHtml(clean || phoneOrKey) + '\')" title="Klik untuk memperbesar foto profil" onerror="handleOmniAvatarError(this, \'' + escapeHtml(clean || phoneOrKey) + '\', ' + size + ')">';
  }

  // Trigger background fetch foto profil WhatsApp asli dari gateway jika belum pernah dicoba
  fetchOmniProfilePictureAsync(clean || phoneOrKey, size);

  // Fallback instan awal: robot geometric SVG avatar
  return generateBotAvatarSvg(clean || phoneOrKey, size);
}

function handleOmniAvatarError(imgEl, key, size) {
  if (imgEl && imgEl.parentNode) {
    imgEl.parentNode.innerHTML = generateBotAvatarSvg(key, size);
  }
}

function fetchOmniProfilePictureAsync(phoneOrKey, size) {
  if (!phoneOrKey) return;
  const clean = typeof normalizeWhatsAppPhone === 'function' ? normalizeWhatsAppPhone(phoneOrKey) : String(phoneOrKey).replace(/\D/g, '');
  if (!clean || clean.length < 10 || _omniFetchingAvatars[clean]) return;
  if (window._omniAvatarMap[clean] !== undefined) return;

  _omniFetchingAvatars[clean] = true;
  fetch('/api/whatsapp-profile-pic?phone=' + encodeURIComponent(clean))
    .then(function(res) { return res.json(); })
    .then(function(data) {
      delete _omniFetchingAvatars[clean];
      if (data && data.success && data.url) {
        window._omniAvatarMap[clean] = data.url;
        try {
          localStorage.setItem('dcms_omni_avatars', JSON.stringify(window._omniAvatarMap));
        } catch (e) {}
        updateOmniAvatarsInDom(clean, data.url, size);
      } else {
        window._omniAvatarMap[clean] = false;
      }
    })
    .catch(function() {
      delete _omniFetchingAvatars[clean];
    });
}

function updateOmniAvatarsInDom(clean, url, size) {
  size = size || 36;
  // 1. Update di sidebar list card
  document.querySelectorAll('.omni-chat-card').forEach(function(card) {
    const onclickAttr = card.getAttribute('onclick') || '';
    if (onclickAttr.includes(clean)) {
      const avatarCircle = card.querySelector('.omni-avatar-circle');
      if (avatarCircle) {
        avatarCircle.innerHTML = '<img src="' + escapeHtml(url) + '" alt="Avatar" class="omni-avatar-img" style="width:36px; height:36px; min-width:36px; border-radius:50%; object-fit:cover; display:block; cursor:pointer;" onclick="handleOmniAvatarClick(event, \'' + escapeHtml(clean) + '\')" title="Klik untuk memperbesar foto profil">';
      }
    }
  });

  // 2. Update di header roomchat jika obrolan ini sedang dibuka
  const headerAvatar = document.querySelector('.omni-header-avatar');
  if (headerAvatar && typeof selectedOmniPicKey !== 'undefined' && selectedOmniPicKey) {
    const curKey = typeof normalizeWhatsAppPhone === 'function' ? normalizeWhatsAppPhone(selectedOmniPicKey) : selectedOmniPicKey;
    if (curKey === clean || selectedOmniPicKey.includes(clean)) {
      const badge = headerAvatar.querySelector('.omni-badge-wa-dot');
      headerAvatar.innerHTML = '<img src="' + escapeHtml(url) + '" alt="Avatar" class="omni-avatar-img" style="width:38px; height:38px; min-width:38px; border-radius:50%; object-fit:cover; display:block; cursor:pointer;" onclick="handleOmniAvatarClick(event, \'' + escapeHtml(clean) + '\')" title="Klik untuk memperbesar foto profil">';
      if (badge) headerAvatar.appendChild(badge);
    }
  }
}

// QUOTED REPLY & IMAGE LIGHTBOX STATE
let activeQuotedMsg = null; // { text: '...', senderName: '...' }

function parseQuotedFromText(rawText) {
  if (!rawText || typeof rawText !== 'string') return { cleanText: rawText || '', replyTo: null };
  const trimmed = rawText.trim();
  if (!trimmed.startsWith('>')) return { cleanText: rawText, replyTo: null };

  const m1 = trimmed.match(/^>(?: \*(.*?)\*:?)?\s*([\s\S]*?)\n\n([\s\S]*)$/);
  if (m1) {
    const sender = (m1[1] || 'Pesan').trim();
    const quoted = m1[2].replace(/^>\s?/gm, '').trim();
    const actual = m1[3].trim();
    return {
      cleanText: actual,
      replyTo: { senderName: sender, text: quoted }
    };
  }

  const m2 = trimmed.match(/^> \[(.*?)\]\s*([\s\S]*?)\n\n([\s\S]*)$/);
  if (m2) {
    const sender = (m2[1] || 'Pesan').trim();
    const quoted = m2[2].replace(/^>\s?/gm, '').trim();
    const actual = m2[3].trim();
    return {
      cleanText: actual,
      replyTo: { senderName: sender, text: quoted }
    };
  }

  const m3 = trimmed.match(/^> ([\s\S]*?)\n\n([\s\S]*)$/);
  if (m3) {
    const quoted = m3[1].replace(/^>\s?/gm, '').trim();
    const actual = m3[2].trim();
    return {
      cleanText: actual,
      replyTo: { senderName: 'Pesan', text: quoted }
    };
  }

  return { cleanText: rawText, replyTo: null };
}

function startOmniQuotedReply(msgId, text, senderName) {
  if (arguments.length === 2) {
    senderName = text;
    text = msgId;
    msgId = '';
  }
  activeQuotedMsg = { id: msgId || '', text: text || '', senderName: senderName || 'Pesan' };
  const bar = document.getElementById('omniQuotedReplyBar');
  const titleSpan = document.getElementById('omniQuotedSenderName');
  const snippetDiv = document.getElementById('omniQuotedSnippet');
  if (bar && titleSpan && snippetDiv) {
    titleSpan.innerText = activeQuotedMsg.senderName;
    snippetDiv.innerText = activeQuotedMsg.text;
    bar.style.display = 'flex';
  }
  const inp = document.getElementById('omniReplyInput');
  if (inp) {
    inp.focus();
    inp.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }
}

function normalizeOmniReplyTo(msg) {
  if (!msg || typeof msg !== 'object') return null;
  const raw = msg.replyTo || msg.reply_to || (msg.raw && msg.raw.payload ? msg.raw.payload.replyTo : null) || null;
  if (!raw || typeof raw !== 'object') return null;
  const text = String(raw.text || raw.body || '').trim();
  const id = String(raw.id || raw.stanzaId || '').trim();
  if (!text && !id) return null;
  return {
    id: id,
    senderName: String(raw.senderName || 'Balasan').trim() || 'Balasan',
    text: text || '[Pesan yang dibalas]'
  };
}

function resolveOmniReplyDisplay(replyToObj, poolMessages) {
  if (!replyToObj) return null;
  const out = Object.assign({}, replyToObj);
  const isGeneric = !out.text || out.text === '[Pesan yang dibalas]' || out.text === '[Pesan]';
  if (out.id && isGeneric && Array.isArray(poolMessages)) {
    const found = poolMessages.find(function(m) {
      return String(m.id || m.messageId || '') === String(out.id);
    });
    if (found) {
      const fText = String(found.text || found.message || '').trim();
      if (fText) out.text = fText;
      if (!out.senderName || out.senderName === 'Balasan') {
        out.senderName = (found.sender === 'ADMIN') ? 'Admin (Anda)' : (found.senderName || 'PIC');
      }
    }
  }
  return out;
}

function formatOmniQuotedPreviewText(rawText) {
  const txt = String(rawText || '').trim();
  if (!txt) return '';
  // Ringkas pesan otomatis Format Keep agar langsung terlihat Customer & Barang yang direply
  if (/hallo\s+chat\s+ini\s+dibuat\s+secara\s+otomatis/i.test(txt) || (/barang\s*:/i.test(txt) && (/👤|nama\s+customer\s*:/i.test(txt)))) {
    const custPerson = txt.match(/👤\s*([^\n\r]+)/);
    const custLabel = txt.match(/nama\s+customer\s*:\s*([^\n\r]+)/i);
    const barangMatch = txt.match(/barang\s*:\s*([^\n\r]+)/i);
    const custPart = custPerson ? custPerson[1].trim() : (custLabel ? custLabel[1].trim() : '');
    const barangPart = barangMatch ? barangMatch[1].trim() : '';
    if (custPart && barangPart) return custPart + ' • ' + barangPart;
    if (custPart) return custPart;
    if (barangPart) return 'BARANG: ' + barangPart;
  }
  return txt;
}

function buildOmniQuotedBlockHtml(replyToObj, msgIdx) {
  if (!replyToObj) return '';
  const preview = formatOmniQuotedPreviewText(replyToObj.text || '');
  return '<div class="omni-bubble-reply-block" onclick="handleOmniQuotedClick(' + msgIdx + ')" title="Klik untuk melompat ke pesan yang direply">' +
    '<div class="omni-reply-block-sender">' + escapeHtml(replyToObj.senderName || 'Balasan') + '</div>' +
    '<div class="omni-reply-block-text">' + escapeHtml(preview) + '</div>' +
  '</div>';
}

function cancelOmniQuotedReply() {
  activeQuotedMsg = null;
  const bar = document.getElementById('omniQuotedReplyBar');
  if (bar) bar.style.display = 'none';
}

function findTargetQuotedRow(replyTo) {
  if (!replyTo) return null;
  const stream = document.getElementById('omniMessagesStream');
  if (!stream) return null;

  const allRows = Array.from(stream.querySelectorAll('.omni-msg-row'));
  if (allRows.length === 0) return null;

  // 1. Jika ada ID spesifik pesan (aman untuk karakter khusus pada stanzaId)
  if (replyTo.id) {
    const qId = String(replyTo.id);
    const byId = document.getElementById('omniMsg_' + qId) || allRows.find(function(r) {
      return r.getAttribute('data-msg-id') === qId;
    });
    if (byId) return byId;
  }

  const rawQuotedText = String(replyTo.text || '').trim();
  if (!rawQuotedText) return null;

  function getBubbleCleanText(row) {
    const bubble = row.querySelector('.omni-bubble');
    if (!bubble) return '';
    const clone = bubble.cloneNode(true);
    const rb = clone.querySelector('.omni-bubble-reply-block');
    if (rb) rb.remove();
    const timeEl = clone.querySelector('.omni-bubble-time');
    if (timeEl) timeEl.remove();
    const senderEl = clone.querySelector('.omni-bubble-sender');
    if (senderEl) senderEl.remove();
    return clone.innerText.trim();
  }

  // 2. Ekstraksi spesifik jika merupakan Format Keep follow-up
  const waMatch = rawQuotedText.match(/nomor\s+whatsapp\s*:\s*([0-9+]+)/i);
  const custMatch = rawQuotedText.match(/nama\s+customer\s*:\s*([^\n\r]+)/i);
  const tglMatch = rawQuotedText.match(/tanggal\s+keep\s*:\s*([^\n\r]+)/i);
  const barangMatch = rawQuotedText.match(/barang\s*:\s*([^\n\r]+)/i);

  const targetWA = waMatch ? waMatch[1].replace(/\D/g, '') : '';
  const targetCust = custMatch ? custMatch[1].trim().toLowerCase() : '';
  const targetTgl = tglMatch ? tglMatch[1].trim().toLowerCase() : '';
  const targetBarang = barangMatch ? barangMatch[1].trim().toLowerCase() : '';

  if (targetWA || targetCust || targetTgl) {
    let bestRow = null;
    let highestScore = 0;

    for (const row of allRows) {
      const bubbleText = getBubbleCleanText(row).toLowerCase();
      const bubbleDigits = bubbleText.replace(/\D/g, '');
      let score = 0;

      if (targetWA && (bubbleText.includes(targetWA) || (targetWA.length >= 9 && bubbleDigits.includes(targetWA.slice(-9))))) {
        score += 10;
      }
      if (targetCust && targetCust.length > 2 && bubbleText.includes(targetCust)) {
        score += 8;
      }
      if (targetTgl && bubbleText.includes(targetTgl)) {
        score += 5;
      }
      if (targetBarang && targetBarang.length > 3 && bubbleText.includes(targetBarang)) {
        score += 4;
      }

      if (score > highestScore) {
        highestScore = score;
        bestRow = row;
      }
    }

    if (bestRow && highestScore >= 5) {
      return bestRow;
    }
  }

  // 3. Pencarian berbasis baris-baris unik dari teks kutipan
  const lines = rawQuotedText.split('\n')
    .map(function(l) { return l.trim().toLowerCase(); })
    .filter(function(l) { return l.length >= 8 && !l.startsWith('halo kak') && !l.startsWith('mimin mau') && !l.startsWith('silakan bantu'); });

  let bestMatch = null;
  let bestScore = 0;

  for (const row of allRows) {
    const bubbleText = getBubbleCleanText(row).toLowerCase();
    if (!bubbleText) continue;

    let score = 0;
    for (const line of lines) {
      if (bubbleText.includes(line)) {
        score += line.length;
      }
    }

    if (bubbleText === rawQuotedText.toLowerCase() || bubbleText.includes(rawQuotedText.toLowerCase())) {
      score += 100;
    }

    if (score > bestScore) {
      bestScore = score;
      bestMatch = row;
    }
  }

  if (bestMatch && bestScore > 0) {
    return bestMatch;
  }

  // 4. Fallback: pencarian substring umum
  const normalizedQuoted = rawQuotedText.toLowerCase().replace(/\s+/g, ' ');
  const fallbackShort = normalizedQuoted.slice(0, 30);
  for (let i = allRows.length - 1; i >= 0; i--) {
    const bubbleText = getBubbleCleanText(allRows[i]).toLowerCase();
    if (bubbleText.includes(fallbackShort)) {
      return allRows[i];
    }
  }

  return null;
}

function handleOmniQuotedClick(idx) {
  const msgs = window.currentOmniChatMessages || [];
  const msg = msgs[idx];
  if (!msg) return;
  const replyObj = normalizeOmniReplyTo(msg);
  if (!replyObj) return;

  let targetEl = findTargetQuotedRow(replyObj);
  if (!targetEl && selectedOmniPicKey && !(window.omniLoadedFullHistoryMap && window.omniLoadedFullHistoryMap[selectedOmniPicKey])) {
    if (typeof loadOmniFullChatHistory === 'function') {
      loadOmniFullChatHistory(selectedOmniPicKey);
      targetEl = findTargetQuotedRow(replyObj);
    }
  }
  if (targetEl) {
    targetEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
    targetEl.classList.remove('omni-msg-focused');
    void targetEl.offsetWidth; // trigger reflow
    targetEl.classList.add('omni-msg-focused');

    setTimeout(function() {
      if (targetEl) targetEl.classList.remove('omni-msg-focused');
    }, 2000);
  }
}
window.handleOmniQuotedClick = handleOmniQuotedClick;

function scrollToOmniQuotedMessage(quotedId, quotedText) {
  const targetEl = findTargetQuotedRow({ id: quotedId, text: quotedText });
  if (targetEl) {
    targetEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
    targetEl.classList.remove('omni-msg-focused');
    void targetEl.offsetWidth;
    targetEl.classList.add('omni-msg-focused');

    setTimeout(function() {
      if (targetEl) targetEl.classList.remove('omni-msg-focused');
    }, 2000);
  }
}
window.scrollToOmniQuotedMessage = scrollToOmniQuotedMessage;

let omniZoom = 1;
let omniPanX = 0;
let omniPanY = 0;
let isOmniDragging = false;
let omniDragStartX = 0;
let omniDragStartY = 0;
let omniHasMoved = false;
let isOmniZoomInitialized = false;

function updateOmniImageTransform() {
  const img = document.getElementById('omniImageModalImg');
  const stage = document.getElementById('omniImageStage');
  const zoomText = document.getElementById('omniImageZoomLevel');
  if (!img) return;

  img.style.transform = `translate(${omniPanX}px, ${omniPanY}px) scale(${omniZoom})`;

  if (zoomText) {
    zoomText.textContent = Math.round(omniZoom * 100) + '%';
  }
  if (stage) {
    if (omniZoom > 1.05) {
      stage.style.cursor = isOmniDragging ? 'grabbing' : 'grab';
    } else {
      stage.style.cursor = isOmniDragging ? 'grabbing' : 'zoom-in';
    }
  }
}

function resetOmniZoom() {
  omniZoom = 1;
  omniPanX = 0;
  omniPanY = 0;
  isOmniDragging = false;
  omniHasMoved = false;
  updateOmniImageTransform();
}

function zoomOmni(delta) {
  const oldZoom = omniZoom;
  let newZoom = Math.round((omniZoom + delta) * 100) / 100;
  newZoom = Math.min(Math.max(0.5, newZoom), 5.0); // 50% hingga 500%

  if (Math.abs(newZoom - oldZoom) < 0.001) return;

  omniZoom = newZoom;

  // Jika kembali ke ukuran 100% atau lebih kecil, selalu kunci posisi center (0, 0)
  if (omniZoom <= 1.0) {
    omniPanX = 0;
    omniPanY = 0;
  }

  updateOmniImageTransform();
}

function initOmniZoomEvents() {
  if (isOmniZoomInitialized) return;
  const modal = document.getElementById('omniImageModal');
  const stage = document.getElementById('omniImageStage');
  const img = document.getElementById('omniImageModalImg');
  if (!modal || !stage || !img) return;

  isOmniZoomInitialized = true;

  // Zoom dengan scroll wheel mouse selalu center di tengah layar
  modal.addEventListener('wheel', (e) => {
    if (modal.style.display === 'none') return;
    e.preventDefault();
    e.stopPropagation();
    const delta = e.deltaY < 0 ? 0.2 : -0.2;
    zoomOmni(delta);
  }, { passive: false });

  // Drag / Pan untuk menggeser gambar secara leluasa
  stage.addEventListener('mousedown', (e) => {
    if (e.button !== 0) return; // Hanya klik kiri
    isOmniDragging = true;
    omniHasMoved = false;
    omniDragStartX = e.clientX - omniPanX;
    omniDragStartY = e.clientY - omniPanY;
    stage.classList.add('is-dragging');
    e.preventDefault();
  });

  window.addEventListener('mousemove', (e) => {
    if (!isOmniDragging) return;
    const dx = Math.abs(e.clientX - (omniDragStartX + omniPanX));
    const dy = Math.abs(e.clientY - (omniDragStartY + omniPanY));
    if (dx > 3 || dy > 3) omniHasMoved = true;
    omniPanX = e.clientX - omniDragStartX;
    omniPanY = e.clientY - omniDragStartY;
    updateOmniImageTransform();
  });

  window.addEventListener('mouseup', (e) => {
    if (isOmniDragging) {
      isOmniDragging = false;
      stage.classList.remove('is-dragging');
      updateOmniImageTransform();

      // Jika klik di luar gambar (latar belakang gelap) dan tidak melakukan drag, tutup modal
      if (!omniHasMoved && e.target === stage) {
        closeOmniImageModal();
      }
    }
  });

  // Double click pada gambar/stage untuk zoom 1.8x atau reset ke center
  stage.addEventListener('dblclick', (e) => {
    e.preventDefault();
    if (omniZoom > 1.05 || omniPanX !== 0 || omniPanY !== 0) {
      resetOmniZoom();
    } else {
      omniZoom = 1.8;
      omniPanX = 0;
      omniPanY = 0;
      updateOmniImageTransform();
    }
  });

  // Pintasan keyboard (Escape, +, -, 0)
  window.addEventListener('keydown', (e) => {
    if (modal.style.display === 'none') return;
    if (e.key === 'Escape') {
      closeOmniImageModal();
    } else if (e.key === '+' || e.key === '=') {
      zoomOmni(0.25);
    } else if (e.key === '-' || e.key === '_') {
      zoomOmni(-0.25);
    } else if (e.key === '0') {
      resetOmniZoom();
    }
  });
}

function openOmniImageModal(src) {
  const modal = document.getElementById('omniImageModal');
  const img = document.getElementById('omniImageModalImg');
  const dl = document.getElementById('omniImageModalDownload');
  if (modal && img) {
    // Pindahkan modal langsung ke document.body agar posisi fixed selalu 100% full screen dan center
    if (modal.parentElement !== document.body) {
      document.body.appendChild(modal);
    }
    initOmniZoomEvents();
    resetOmniZoom();
    img.src = src;
    if (dl) dl.href = src;
    modal.style.display = 'flex';
  }
}

function closeOmniImageModal() {
  const modal = document.getElementById('omniImageModal');
  if (modal) {
    modal.style.display = 'none';
    resetOmniZoom();
  }
}

window.zoomOmni = zoomOmni;
window.resetOmniZoom = resetOmniZoom;
window.openOmniImageModal = openOmniImageModal;
window.closeOmniImageModal = closeOmniImageModal;

let currentOmniView = 'CHATS'; // 'CHATS' or 'MASTER'
let currentOmniFolder = 'ALL'; // 'ALL', 'ASSIGNED', 'UNRESPONDED', 'RESOLVED'
let selectedOmniPicKey = null; // Key (clean WA or picKey) of active PIC FU
let selectedOmniKeepSubTab = 'PENDING'; // 'PENDING' (Belum Diisi) | 'RESOLVED' (Sudah Selesai)
let lastWatzapSyncTime = 0;
let isPollingWatzap = false;
let watzapPollInterval = null;
let omniPendingFile = null;

const OMNI_MASTER_STORAGE_KEY = 'gadgetmart_pic_master';

const OMNI_STATUS_PALETTE = {
  'WIN': { bg: '#ecfdf5', text: '#065f46', border: '#10b981' },
  'NEED TO CHECK': { bg: '#fef3c7', text: '#b45309', border: '#f59e0b' },
  'LOSE': { bg: '#fef2f2', text: '#991b1b', border: '#ef4444' },
  'BELUM DIINPUT': { bg: '#f1f5f9', text: '#475569', border: '#cbd5e1' },
  'DOUBLE KEEP': { bg: '#eff6ff', text: '#1e40af', border: '#3b82f6' },
  'ON PROGRESS LOW': { bg: '#f8fafc', text: '#334155', border: '#94a3b8' },
  'ON PROGRESS MEDIUM': { bg: '#f7fee7', text: '#3f6212', border: '#84cc16' },
  'ON PROGRESS HOT': { bg: '#faf5ff', text: '#6b21a8', border: '#a855f7' },
  'TAKE OUT': { bg: '#fff1f2', text: '#9f1239', border: '#f43f5e' }
};

function escapeHtml(str) {
  if (str === null || str === undefined) return '';
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

function cleanPhoneDigits(raw) {
  return normalizeWhatsAppPhone(raw);
}

function normalizeWhatsAppPhone(raw) {
  if (!raw) return '';
  let digits = String(raw).replace(/@.*$/, '').replace(/\D/g, '');
  if (!digits) return '';
  if (digits.startsWith('08')) {
    digits = '62' + digits.slice(1);
  } else if (digits.startsWith('8') && digits.length >= 9 && digits.length <= 13) {
    digits = '62' + digits;
  }
  return digits;
}

function formatWhatsAppPhoneDisplay(raw) {
  if (!raw) return '-';
  let clean = String(raw).replace(/@.*$/, '').replace(/\D/g, '');
  if (clean.startsWith('08')) clean = '62' + clean.slice(1);
  else if (clean.startsWith('8') && clean.length >= 9 && clean.length <= 13) clean = '62' + clean;
  if (clean.startsWith('628') && clean.length >= 10 && clean.length <= 14) {
    if (clean.length === 11) return '+62 ' + clean.slice(2, 5) + '-' + clean.slice(5, 8) + '-' + clean.slice(8);
    if (clean.length === 12) return '+62 ' + clean.slice(2, 5) + '-' + clean.slice(5, 9) + '-' + clean.slice(9);
    if (clean.length === 13) return '+62 ' + clean.slice(2, 6) + '-' + clean.slice(6, 10) + '-' + clean.slice(10);
    return '+62 ' + clean.slice(2, 5) + '-' + clean.slice(5, 9) + '-' + clean.slice(9);
  }
  if (clean.length > 13) {
    return 'LID ' + clean.slice(0, 4) + '...' + clean.slice(-4);
  }
  return clean ? ('+' + clean) : '-';
}
window.formatWhatsAppPhoneDisplay = formatWhatsAppPhoneDisplay;

function isGroupWhatsApp(raw) {
  if (!raw) return false;
  const s = String(raw);
  if (s.includes('@g.us')) return true;
  const d = s.replace(/\D/g, '');
  // Hanya grup WhatsApp (awalan 120363). Jangan batasi d.length > 16 karena akun WhatsApp LID (Linked Identity) memiliki 15-18 digit angka unik.
  return d.startsWith('120363');
}

function parseOmniTimestamp(raw) {
  if (!raw) return Date.now();
  if (typeof raw === 'number') {
    return raw < 1e11 ? raw * 1000 : raw;
  }
  const str = String(raw).trim();
  const num = Number(str);
  if (!isNaN(num) && num > 0) {
    return num < 1e11 ? num * 1000 : num;
  }

  // Coba parse format ISO 8601 atau SQL Datetime (YYYY-MM-DD...)
  let parsed = new Date(str).getTime();
  if (!isNaN(parsed) && parsed > 0) {
    return parsed;
  }

  // Parse format lokal / Format Keep: DD/MM/YYYY atau MM/DD/YYYY (e.g. "17/11/2026 10:45:00" atau "11/5/2026 15:38:34")
  const m = str.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})(?:\s+(\d{1,2}):(\d{1,2})(?::(\d{1,2}))?)?/);
  if (m) {
    let p1 = parseInt(m[1], 10);
    let p2 = parseInt(m[2], 10);
    const year = parseInt(m[3], 10);
    const hour = m[4] ? parseInt(m[4], 10) : 0;
    const min = m[5] ? parseInt(m[5], 10) : 0;
    const sec = m[6] ? parseInt(m[6], 10) : 0;
    let day, month;
    if (p1 > 12) {
      day = p1; month = p2 - 1;
    } else if (p2 > 12) {
      month = p1 - 1; day = p2;
    } else {
      day = p1; month = p2 - 1;
    }
    const cd = new Date(year, month, day, hour, min, sec);
    if (!isNaN(cd.getTime())) return cd.getTime();
  }

  return Date.now();
}

// --------------------------------------------------------------------------
// MASTER DATA PIC FU MANAGEMENT & CABANG MATCHING
// --------------------------------------------------------------------------
const CABANG_ALIASES = {
  'TANJUNG': ['TANJUNG', 'TJG', 'TJGC'],
  'TJG': ['TANJUNG', 'TJG', 'TJGC'],
  'PONTIANAK': ['PONTIANAK', 'PTK', 'PTKC', 'PTK.SAM', 'PTK.XMI', 'PTK.APP'],
  'PTK': ['PONTIANAK', 'PTK', 'PTKC'],
  'SAMPIT': ['SAMPIT', 'SPT', 'SPTC', 'SPT.VIV', 'SC.SPT'],
  'SPT': ['SAMPIT', 'SPT', 'SPTC'],
  'BALIKPAPAN': ['BALIKPAPAN', 'BPP', 'BPPC', 'BP2'],
  'BPP': ['BALIKPAPAN', 'BPP', 'BPPC', 'BP2'],
  'BANJARMASIN': ['BANJARMASIN', 'BJMA', 'BJMC', 'BJM', 'BANJARMASIN AREA'],
  'BANJARMASIN AREA': ['BANJARMASIN', 'BJMA', 'BJMC', 'BJM', 'BANJARMASIN AREA'],
  'BJMA': ['BJMA', 'BANJARMASIN'],
  'BJMC': ['BJMC', 'BANJARMASIN'],
  'BANJARBARU': ['BANJARBARU', 'BJB', 'BJBC'],
  'BJB': ['BANJARBARU', 'BJB', 'BJBC'],
  'MARTAPURA': ['MARTAPURA', 'MTP', 'MTPC'],
  'MTP': ['MARTAPURA', 'MTP', 'MTPC'],
  'BATULICIN': ['BATULICIN', 'BTC', 'BTCC'],
  'BTC': ['BATULICIN', 'BTC', 'BTCC'],
  'PELAIHARI': ['PELAIHARI', 'PLH', 'PLHC'],
  'PLH': ['PELAIHARI', 'PLH', 'PLHC'],
  'SUNGAI DANAU': ['SUNGAI DANAU', 'SDN', 'SDNC'],
  'SDN': ['SUNGAI DANAU', 'SDN', 'SDNC'],
  'AMUNTAI': ['AMUNTAI', 'AMT', 'AMTC'],
  'AMT': ['AMUNTAI', 'AMT', 'AMTC'],
  'KAPUAS': ['KAPUAS', 'KPS', 'KPSC'],
  'KPS': ['KAPUAS', 'KPS', 'KPSC'],
  'KOTABARU': ['KOTABARU', 'KTB', 'KTBC'],
  'KTB': ['KOTABARU', 'KTB', 'KTBC'],
  'BATAS KOTA': ['BATAS KOTA', 'BBK', 'BBKC'],
  'BBK': ['BATAS KOTA', 'BBK', 'BBKC']
};

function resolveCabangFromPicName(name) {
  if (!name) return '';
  const n = String(name).toUpperCase();
  if (n.includes('TJG') || n.includes('TANJUNG')) return 'TANJUNG';
  if (n.includes('PTK') || n.includes('PONTIANAK')) return 'PONTIANAK';
  if (n.includes('SPT') || n.includes('SAMPIT')) return 'SAMPIT';
  if (n.includes('BPP') || n.includes('BP2') || n.includes('BALIKPAPAN')) return 'BALIKPAPAN';
  if (n.includes('BJMA')) return 'BJMA';
  if (n.includes('BJMC') || n.includes('BJMX')) return 'BJMC';
  if (n.includes('BJM') || n.includes('BANJARMASIN')) return 'BANJARMASIN AREA';
  if (n.includes('BJB') || n.includes('BANJARBARU')) return 'BANJARBARU';
  if (n.includes('MTP') || n.includes('MARTAPURA')) return 'MARTAPURA';
  if (n.includes('BTC') || n.includes('BATULICIN')) return 'BATULICIN';
  if (n.includes('PLH') || n.includes('PELAIHARI')) return 'PELAIHARI';
  if (n.includes('SDN') || n.includes('SUNGAI DANAU')) return 'SUNGAI DANAU';
  if (n.includes('AMT') || n.includes('AMUNTAI')) return 'AMUNTAI';
  if (n.includes('KPS') || n.includes('KAPUAS')) return 'KAPUAS';
  if (n.includes('KTB') || n.includes('KOTABARU')) return 'KOTABARU';
  if (n.includes('BBK') || n.includes('BATAS KOTA')) return 'BATAS KOTA';
  return '';
}

function isCabangMatching(targetCabang, picCabang, picName) {
  if (!targetCabang || targetCabang === '-') return false;
  const tc = String(targetCabang).trim().toUpperCase();
  const pc = String(picCabang || '').trim().toUpperCase();
  const pn = String(picName || '').trim().toUpperCase();

  // Direct exact/substring match
  if (pc && pc !== '-' && (pc === tc || pc.includes(tc) || tc.includes(pc))) return true;

  // Aliases check
  const aliases = CABANG_ALIASES[tc] || [tc];
  for (const alias of aliases) {
    if (pc && pc.includes(alias)) return true;
    if (pn && pn.includes(alias)) return true;
  }
  return false;
}

function seedMasterDataFromKeepRows() {
  const masterMap = new Map();

  const addPic = (name, phone, branch) => {
    const cleanName = String(name || '').trim();
    const cleanWA = cleanPhoneDigits(phone);
    let cleanBranch = String(branch || '').trim();
    if (!cleanName || cleanName === '-' || cleanName === '""' || !cleanWA || cleanWA.length < 8) return;

    if ((!cleanBranch || cleanBranch === '-') && cleanName) {
      cleanBranch = resolveCabangFromPicName(cleanName) || '-';
    }

    if (!masterMap.has(cleanWA)) {
      masterMap.set(cleanWA, {
        wa: cleanWA,
        picName: cleanName,
        cabang: cleanBranch || '-'
      });
    } else {
      const existing = masterMap.get(cleanWA);
      if ((!existing.cabang || existing.cabang === '-') && cleanBranch && cleanBranch !== '-') {
        existing.cabang = cleanBranch;
      }
    }
  };

  // 1. Dari Initial Settings follow_up_pics (Database SOSMED)
  if (window.WORKSPACE_INITIAL_SETTINGS && Array.isArray(window.WORKSPACE_INITIAL_SETTINGS.follow_up_pics)) {
    window.WORKSPACE_INITIAL_SETTINGS.follow_up_pics.forEach(p => {
      addPic(p.picName || p.name, p.wa || p.phone, p.cabang);
    });
  }

  // 2. Dari rawKeepRows
  if (Array.isArray(rawKeepRows) && rawKeepRows.length > 0) {
    for (let i = 0; i < rawKeepRows.length; i++) {
      const r = rawKeepRows[i];
      const waRaw = r['Nomor Follow Up'] || r['nomor_follow_up'] || r['Nomor FU'] || r['nomor_fu'] || '';
      const nameRaw = (r['Nama Tim Follow Up'] || r['nama_tim_follow_up'] || r['fu_name'] || r['Nama Tim FU'] || '').trim();
      const gid = r['Grup ID'] || r['grup_id'] || '';
      const cabangRaw = (typeof resolveKeepRecordCabang === 'function') ? resolveKeepRecordCabang(r) : ((r['Cabang'] || r['cabang'] || (gid && KEEP_GROUP_CABANG_MAP[gid] ? KEEP_GROUP_CABANG_MAP[gid].cabang : '') || '-').trim());
      addPic(nameRaw, waRaw, cabangRaw);
    }
  }

  if (typeof dynamicMasterSales !== 'undefined' && Array.isArray(dynamicMasterSales) && dynamicMasterSales.length > 0) {
    dynamicMasterSales.forEach(s => {
      if (s.name && s.phone) {
        addPic(s.name, s.phone, s.cabang || '-');
      }
    });
  }

  return Array.from(masterMap.values());
}

let _cachedMasterDataPICs = null;
let _lastMasterKeepRowsLength = -1;

function invalidateMasterDataCache() {
  _cachedMasterDataPICs = null;
  _lastMasterKeepRowsLength = -1;
}

function getMasterDataPICs() {
  const currentKeepLen = Array.isArray(rawKeepRows) ? rawKeepRows.length : 0;
  if (_cachedMasterDataPICs && _lastMasterKeepRowsLength === currentKeepLen) {
    return _cachedMasterDataPICs;
  }
  const seeded = seedMasterDataFromKeepRows();
  try {
    const raw = localStorage.getItem(OMNI_MASTER_STORAGE_KEY);
    if (raw) {
      const parsed = JSON.parse(raw);
      if (Array.isArray(parsed) && parsed.length > 0) {
        const map = new Map();
        seeded.forEach(p => map.set(p.wa, p));
        parsed.forEach(p => {
          if (p.wa && !map.has(p.wa)) {
            map.set(p.wa, p);
          } else if (p.wa && map.has(p.wa)) {
            const cur = map.get(p.wa);
            if ((!cur.cabang || cur.cabang === '-') && p.cabang && p.cabang !== '-') {
              cur.cabang = p.cabang;
            }
          }
        });
        _cachedMasterDataPICs = Array.from(map.values());
        _lastMasterKeepRowsLength = currentKeepLen;
        return _cachedMasterDataPICs;
      }
    }
  } catch (e) {}
  _cachedMasterDataPICs = seeded;
  _lastMasterKeepRowsLength = currentKeepLen;
  return _cachedMasterDataPICs;
}

function saveMasterDataPICs(list) {
  _cachedMasterDataPICs = list;
  _lastMasterKeepRowsLength = Array.isArray(rawKeepRows) ? rawKeepRows.length : 0;
  try {
    localStorage.setItem(OMNI_MASTER_STORAGE_KEY, JSON.stringify(list || []));
  } catch (e) {}
}

function syncMasterDataFromKeepCSV() {
  const current = getMasterDataPICs();
  const map = new Map();
  current.forEach(item => {
    const c = cleanPhoneDigits(item.wa);
    if (c) map.set(c, item);
  });
  let added = 0;
  if (Array.isArray(rawKeepRows)) {
    rawKeepRows.forEach(r => {
      const waRaw = r['Nomor Follow Up'] || r['Nomor FU'] || '';
      const nameRaw = (r['Nama Tim Follow Up'] || r['Nama Tim FU'] || '').trim();
      const cabangRaw = (r['Cabang'] || '-').trim();
      const cleanWA = cleanPhoneDigits(waRaw);
      if (cleanWA && cleanWA.length >= 8 && nameRaw && nameRaw !== '-' && nameRaw !== '""') {
        if (!map.has(cleanWA)) {
          map.set(cleanWA, { wa: cleanWA, picName: nameRaw, cabang: cabangRaw || '-' });
          added++;
        }
      }
    });
  }
  const updated = Array.from(map.values());
  saveMasterDataPICs(updated);
  if (typeof showSaveToast === 'function') {
    showSaveToast('Berhasil sinkronisasi Master Data PIC: total ' + updated.length + ' PIC (' + added + ' baru).');
  }
  renderOmniMasterTable();
  renderOmniInboxModule();
}

// ==========================================================================
// SINKRONISASI NAMA PENGIRIM WHATSAPP KE MASTER DATA PIC FU
// ==========================================================================
const OMNI_LID_MAP_KEY = 'gadgetmart_lid_pic_map';

let _cachedLidPicMap = null;

function getLidPicMap() {
  if (_cachedLidPicMap && typeof _cachedLidPicMap === 'object') {
    return _cachedLidPicMap;
  }
  try {
    _cachedLidPicMap = JSON.parse(localStorage.getItem(OMNI_LID_MAP_KEY) || '{}');
    return _cachedLidPicMap;
  } catch (e) {
    _cachedLidPicMap = {};
    return _cachedLidPicMap;
  }
}

function saveLidPicMap(map) {
  _cachedLidPicMap = map;
  try {
    localStorage.setItem(OMNI_LID_MAP_KEY, JSON.stringify(map || {}));
  } catch (e) {}
}

function extractPicNameFromChatMessages(msgs) {
  if (!Array.isArray(msgs) || msgs.length === 0) return null;
  for (let i = msgs.length - 1; i >= 0; i--) {
    const m = msgs[i];
    const text = String(m.text || m.message || '').trim();
    if (!text) continue;

    // 1. Deteksi sapaan bot ke PIC toko:
    // Contoh: "halo kak AMT.TEC.003 - MUHAMMAD YUSUF mimin mau follow-up update progress..."
    // "halo kak SC.BPP1.01 - AZIZAH N mimin..."
    // "halo kak PLH.OPP.001 - NENEL..."
    // "halo kak NOMOR TOKO XIAOMI..."
    const matchGreeting = text.match(/halo\s+kak\s+([A-Za-z0-9.\-_/ ]+?)(?:[\n,^]|mimin|kami|mau|\*|$)/i);
    if (matchGreeting && matchGreeting[1]) {
      let cand = matchGreeting[1].trim();
      cand = cand.replace(/^[\s\-:,.]+|[\s\-:,.]+$/g, '');
      if (cand.length >= 3 && !cand.toLowerCase().startsWith('customer') && !cand.toLowerCase().startsWith('admin') && !cand.toLowerCase().startsWith('mimin')) {
        return cand;
      }
    }

    // 2. Deteksi balasan PIC / WhatsApp sender quote prefix:
    // Contoh: "AMT.TEC.003 - MUHAMMAD YUSUF:\nUsernya mesan pad lenovo ka"
    const matchPrefix = text.match(/^([A-Za-z0-9.\-_/ ]{3,50})\s*:\s*\n/m);
    if (matchPrefix && matchPrefix[1]) {
      let cand = matchPrefix[1].trim();
      cand = cand.replace(/^[\s\-:,.]+|[\s\-:,.]+$/g, '');
      if (cand.length >= 3 && !cand.toLowerCase().startsWith('admin') && !cand.toLowerCase().startsWith('bot')) {
        return cand;
      }
    }

    // 3. Deteksi label tim FU di pesan:
    // Contoh: "nama tim follow up: AMT.TEC.003 - MUHAMMAD YUSUF"
    const matchFuLabel = text.match(/(?:nama\s+tim\s+(?:follow\s*up|fu)|tim\s+fu|pic\s*fu)\s*:\s*([A-Za-z0-9.\-_/ ]+)/i);
    if (matchFuLabel && matchFuLabel[1]) {
      let cand = matchFuLabel[1].trim();
      cand = cand.replace(/^[\s\-:,.]+|[\s\-:,.]+$/g, '');
      if (cand.length >= 3 && !cand.toLowerCase().startsWith('customer')) {
        return cand;
      }
    }
  }
  return null;
}

function syncOmniSenderNames(showToast) {
  const threads = getOmniThreads();
  const lidMap = getLidPicMap();
  const master = getMasterDataPICs();
  let updatedCount = 0;

  Object.keys(threads).forEach(function(key) {
    const cleanKey = normalizeWhatsAppPhone(key) || key;
    const msgs = threads[key] || [];
    if (!Array.isArray(msgs) || msgs.length === 0) return;

    const isLid = cleanKey.length > 13 || (!cleanKey.startsWith('628') && !cleanKey.startsWith('08') && !cleanKey.startsWith('8'));
    const existing = lidMap[cleanKey] || lidMap[key];

    const extractedName = extractPicNameFromChatMessages(msgs);
    if (extractedName) {
      const fClean = extractedName.toLowerCase().replace(/[^a-z0-9]/g, '');
      const foundInMaster = master.find(function(m) {
        if (!m.picName) return false;
        const mClean = m.picName.toLowerCase().replace(/[^a-z0-9]/g, '');
        return mClean === fClean || (mClean.length >= 4 && fClean.includes(mClean)) || (fClean.length >= 4 && mClean.includes(fClean));
      });

      const finalName = foundInMaster ? foundInMaster.picName : extractedName;
      const finalCabang = (foundInMaster ? foundInMaster.cabang : '') || resolveCabangFromPicName(finalName) || '-';
      const finalWA = (foundInMaster && foundInMaster.wa) ? foundInMaster.wa : cleanKey;

      if (!existing || existing.picName !== finalName) {
        lidMap[cleanKey] = {
          picName: finalName,
          cabang: finalCabang,
          wa: finalWA,
          isSynced: true
        };
        lidMap[key] = lidMap[cleanKey];
        updatedCount++;

        if (!foundInMaster) {
          master.push({
            wa: finalWA,
            picName: finalName,
            cabang: finalCabang
          });
        }
      }
    }
  });

  if (updatedCount > 0) {
    saveLidPicMap(lidMap);
    saveMasterDataPICs(master);
  }

  if (showToast) {
    if (typeof showSaveToast === 'function') {
      showSaveToast(updatedCount > 0 
        ? `Berhasil menyinkronkan ${updatedCount} nama pengirim WhatsApp ke Master Data PIC!` 
        : 'Semua nama pengirim WhatsApp sudah sinkron.');
    }
  }

  renderOmniInboxModule();
  return updatedCount;
}
window.syncOmniSenderNames = syncOmniSenderNames;

function matchPicFromMasterData(waNumber, fallbackName, fallbackCabang) {
  const master = getMasterDataPICs();
  const clean = cleanPhoneDigits(waNumber);

  // Bersihkan fallbackName dari prefix 'PIC ' jika hanya berisi nomor/LID mentah
  let cleanFallback = String(fallbackName || '').trim();
  if (cleanFallback.startsWith('PIC ') && /^\d+$/.test(cleanFallback.slice(4).trim())) {
    cleanFallback = '';
  }

  if (!clean) {
    return {
      wa: waNumber || '',
      picName: cleanFallback || (waNumber ? formatWhatsAppPhoneDisplay(waNumber) : 'Kontak WhatsApp'),
      cabang: fallbackCabang || '-',
      matched: false
    };
  }
  const last9 = clean.slice(-9);
  const found = master.find(m => {
    const mClean = cleanPhoneDigits(m.wa);
    return mClean === clean || (last9.length >= 9 && mClean.endsWith(last9));
  });
  if (found) {
    return {
      wa: found.wa,
      picName: found.picName,
      cabang: found.cabang || fallbackCabang || '-',
      matched: true
    };
  }

  // Jika merupakan WhatsApp LID atau nomor belum cocok, cocokkan berdasarkan kesamaan nama
  if (cleanFallback && (clean.length > 13 || !clean.startsWith('628'))) {
    const fClean = cleanFallback.toLowerCase().replace(/[^a-z0-9]/g, '');
    const foundByName = master.find(m => {
      if (!m.picName) return false;
      const mClean = m.picName.toLowerCase().replace(/[^a-z0-9]/g, '');
      return (mClean.length >= 4 && fClean.includes(mClean)) || (fClean.length >= 4 && mClean.includes(fClean));
    });
    if (foundByName) {
      return {
        wa: foundByName.wa,
        picName: foundByName.picName,
        cabang: foundByName.cabang || fallbackCabang || '-',
        matched: true
      };
    }
  }

  return {
    wa: waNumber,
    picName: cleanFallback || formatWhatsAppPhoneDisplay(clean),
    cabang: fallbackCabang || '-',
    matched: false
  };
}

function switchOmniView(view) {
  currentOmniView = view;
  const chatsWorkspace = document.getElementById('omniViewWorkspaceChats');
  const masterWorkspace = document.getElementById('omniViewWorkspaceMaster');
  const btnChats = document.getElementById('btnOmniTabChats');
  const btnMaster = document.getElementById('btnOmniTabMaster');
  if (view === 'MASTER') {
    if (chatsWorkspace) chatsWorkspace.style.display = 'none';
    if (masterWorkspace) masterWorkspace.style.display = 'flex';
    if (btnChats) btnChats.classList.remove('active');
    if (btnMaster) btnMaster.classList.add('active');
    renderOmniMasterTable();
  } else {
    if (chatsWorkspace) chatsWorkspace.style.display = 'flex';
    if (masterWorkspace) masterWorkspace.style.display = 'none';
    if (btnChats) btnChats.classList.add('active');
    if (btnMaster) btnMaster.classList.remove('active');
    renderOmniInboxModule();
  }
}

function renderOmniMasterTable() {
  const tbody = document.getElementById('omniMasterTableBody');
  if (!tbody) return;
  const qInp = document.getElementById('omniMasterSearchInput');
  const query = qInp ? qInp.value.toLowerCase().trim() : '';
  const master = getMasterDataPICs();
  const keepCountMap = {};
  if (Array.isArray(rawKeepRows)) {
    rawKeepRows.forEach(r => {
      const wa = cleanPhoneDigits(r['Nomor Follow Up'] || r['Nomor FU'] || '');
      if (wa) {
        keepCountMap[wa] = (keepCountMap[wa] || 0) + 1;
        const last9 = wa.slice(-9);
        if (last9.length >= 9) keepCountMap[last9] = (keepCountMap[last9] || 0) + 1;
      }
    });
  }
  const filtered = master.filter(item => {
    if (!query) return true;
    return (item.picName || '').toLowerCase().includes(query) ||
           (item.wa || '').includes(query) ||
           (item.cabang || '').toLowerCase().includes(query);
  });
  if (filtered.length === 0) {
    tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; padding:30px; color:#64748b;">Tidak ada data PIC yang cocok. Klik <strong>"Sinkronkan dari Data Keep"</strong> atau <strong>"Tambah PIC Baru"</strong>.</td></tr>';
    return;
  }
  tbody.innerHTML = filtered.map((item, idx) => {
    const cleanWA = cleanPhoneDigits(item.wa);
    const last9 = cleanWA.slice(-9);
    const keepTotal = keepCountMap[cleanWA] || keepCountMap[last9] || 0;
    return '<tr>' +
      '<td style="color:#64748b; font-size:0.75rem;">' + (idx + 1) + '</td>' +
      '<td><span style="font-family:monospace; font-weight:700; color:#0f172a;">' + (item.wa || '-') + '</span></td>' +
      '<td><div style="font-weight:700; color:#0f172a;">' + escapeHtml(item.picName || '-') + '</div></td>' +
      '<td><span class="omni-badge-fu-tag">' + escapeHtml(item.cabang || '-') + '</span></td>' +
      '<td style="text-align:center;"><span style="font-weight:700; font-size:0.78rem; color:' + (keepTotal > 0 ? '#0f172a' : '#94a3b8') + ';">' + keepTotal + ' keep</span></td>' +
      '<td style="text-align:center;">' +
        '<button type="button" class="omni-action-btn" title="Edit PIC" onclick="openEditPicModal(\'' + item.wa + '\')">' +
          '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>' +
        '</button>' +
        '<button type="button" class="omni-action-btn delete" title="Hapus PIC" onclick="deletePicMaster(\'' + item.wa + '\')">' +
          '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>' +
        '</button>' +
      '</td>' +
    '</tr>';
  }).join('');
}

let editingPicWA = null;

function openAddPicModal() {
  editingPicWA = null;
  const title = document.getElementById('omniPicModalTitle');
  if (title) title.innerText = 'Tambah PIC FU Baru';
  const inpWA = document.getElementById('modalPicWA');
  const inpName = document.getElementById('modalPicName');
  const inpCabang = document.getElementById('modalPicCabang');
  if (inpWA) inpWA.value = '';
  if (inpName) inpName.value = '';
  if (inpCabang) inpCabang.value = '';
  const modal = document.getElementById('omniPicModal');
  if (modal) modal.style.display = 'flex';
}

function openEditPicModal(wa) {
  editingPicWA = wa;
  const master = getMasterDataPICs();
  const item = master.find(m => cleanPhoneDigits(m.wa) === cleanPhoneDigits(wa));
  if (!item) return;
  const title = document.getElementById('omniPicModalTitle');
  if (title) title.innerText = 'Edit Master Data PIC FU';
  const inpWA = document.getElementById('modalPicWA');
  const inpName = document.getElementById('modalPicName');
  const inpCabang = document.getElementById('modalPicCabang');
  if (inpWA) inpWA.value = item.wa;
  if (inpName) inpName.value = item.picName;
  if (inpCabang) inpCabang.value = item.cabang;
  const modal = document.getElementById('omniPicModal');
  if (modal) modal.style.display = 'flex';
}

function closePicModal() {
  const modal = document.getElementById('omniPicModal');
  if (modal) modal.style.display = 'none';
}

function savePicModal() {
  const inpWA = document.getElementById('modalPicWA');
  const inpName = document.getElementById('modalPicName');
  const inpCabang = document.getElementById('modalPicCabang');
  const wa = inpWA ? inpWA.value.trim() : '';
  const picName = inpName ? inpName.value.trim() : '';
  const cabang = inpCabang ? inpCabang.value.trim().toUpperCase() : '-';
  if (!wa || !picName) {
    alert('Nomor WhatsApp dan Nama PIC FU wajib diisi!');
    return;
  }
  const clean = cleanPhoneDigits(wa);
  let master = getMasterDataPICs();
  if (editingPicWA) {
    const editClean = cleanPhoneDigits(editingPicWA);
    master = master.map(m => cleanPhoneDigits(m.wa) === editClean ? { wa, picName, cabang } : m);
  } else {
    const exists = master.some(m => cleanPhoneDigits(m.wa) === clean);
    if (exists) {
      alert('Nomor WhatsApp ini sudah terdaftar dalam Master Data!');
      return;
    }
    master.unshift({ wa, picName, cabang });
  }
  saveMasterDataPICs(master);
  closePicModal();
  if (typeof showSaveToast === 'function') {
    showSaveToast('PIC FU ' + picName + ' berhasil disimpan.');
  }
  renderOmniMasterTable();
  renderOmniInboxModule();
}

function deletePicMaster(wa) {
  if (!confirm('Hapus PIC dengan nomor ' + wa + ' dari Master Data?')) return;
  const clean = cleanPhoneDigits(wa);
  let master = getMasterDataPICs();
  master = master.filter(m => cleanPhoneDigits(m.wa) !== clean);
  saveMasterDataPICs(master);
  renderOmniMasterTable();
  renderOmniInboxModule();
}

// --------------------------------------------------------------------------
// ROOMCHAT THREAD PERSISTENCE (100% CERMIN WHATSAPP - ULTRA FAST MEMORY CACHED)
// --------------------------------------------------------------------------
let currentActiveGatewayPhone = localStorage.getItem('gadgetmart_current_gateway_phone') || '';

function formatGatewayPhoneDisplay(p) {
  if (!p) return 'Menunggu Koneksi...';
  const clean = p.replace(/\D/g, '');
  if (clean.startsWith('62')) {
    return '+62 ' + clean.slice(2, 5) + '-' + clean.slice(5, 9) + '-' + clean.slice(9);
  }
  if (clean.startsWith('08')) {
    return '08' + clean.slice(2, 4) + '-' + clean.slice(4, 8) + '-' + clean.slice(8);
  }
  return '+' + clean;
}

function updateOmniGatewayDisplay(phone) {
  const elText = document.getElementById('omniGatewayAccountText');
  const elTag = document.getElementById('omniGatewayAccountTag');
  if (elText) {
    elText.textContent = 'Akun WA: ' + formatGatewayPhoneDisplay(phone);
  }
  if (elTag) {
    elTag.textContent = phone ? 'Aktif' : 'Menunggu';
  }
}

function getOmniStorageKey(gwPhone) {
  const g = gwPhone || currentActiveGatewayPhone;
  if (g) {
    const clean = (typeof normalizeWhatsAppPhone === 'function' ? normalizeWhatsAppPhone(g) : null) || g.replace(/\D/g, '');
    if (clean) return 'gadgetmart_omni_threads_' + clean;
  }
  return 'gadgetmart_omni_threads';
}

function saveMessageToSpecificGatewayStorage(gwPhone, msg) {
  try {
    const key = getOmniStorageKey(gwPhone);
    const raw = JSON.parse(localStorage.getItem(key) || '{}');
    const cleanPhone = (typeof normalizeWhatsAppPhone === 'function' ? normalizeWhatsAppPhone(msg.phone) : null) || (msg.phone || '').replace(/\D/g, '');
    if (!cleanPhone || isGroupWhatsApp(cleanPhone)) return;
    if (!raw[cleanPhone]) raw[cleanPhone] = [];
    const msgTs = parseOmniTimestamp(msg.timestamp);
    const exists = raw[cleanPhone].some(function(m) {
      return (m.id && msg.messageId && m.id === msg.messageId) ||
        (m.messageId && msg.messageId && m.messageId === msg.messageId) ||
        (Math.abs(parseOmniTimestamp(m.timestamp) - msgTs) < 5000 && (m.text || m.message || '').trim() === (msg.message || '').trim());
    });
    if (!exists) {
      raw[cleanPhone].push({
        id: msg.messageId || ('msg_' + Date.now()),
        messageId: msg.messageId,
        sender: msg.sender || (msg.is_outbound ? 'ADMIN' : 'PIC'),
        senderName: msg.senderName || '',
        text: msg.message || '',
        timestamp: msg.timestamp || new Date().toISOString(),
        status: msg.status || 'received',
        mediaUrl: msg.media_url || null
      });
      localStorage.setItem(key, JSON.stringify(raw));
    }
  } catch (e) {}
}

let _cachedOmniThreads = null;

function getOmniThreads() {
  if (_cachedOmniThreads && typeof _cachedOmniThreads === 'object') {
    return _cachedOmniThreads;
  }
  try {
    const storageKey = getOmniStorageKey();
    let rawJson = localStorage.getItem(storageKey);
    // Migrasi otomatis data riwayat jika kamar ini masih kosong tapi legacy key ada
    if (!rawJson && storageKey !== 'gadgetmart_omni_threads') {
      const legacyJson = localStorage.getItem('gadgetmart_omni_threads');
      if (legacyJson) {
        rawJson = legacyJson;
        try {
          localStorage.setItem(storageKey, legacyJson);
        } catch (e) {}
      }
    }
    const raw = JSON.parse(rawJson || '{}');
    const cleaned = {};
    let modified = false;

    // Tahap 1: Petakan mapping WhatsApp LID (14+ digit) ke nomor HP asli
    const lidToPhoneMap = {};
    Object.keys(raw).forEach(function(k) {
      const msgs = raw[k] || [];
      msgs.forEach(function(m) {
        const pCand = normalizeWhatsAppPhone(m.phone || m.realPhone || m.author || '');
        if (pCand && (pCand.startsWith('628') || pCand.startsWith('08')) && pCand.length >= 10 && pCand.length <= 14) {
          const validPhone = pCand.startsWith('08') ? ('62' + pCand.slice(1)) : pCand;
          const kNorm = normalizeWhatsAppPhone(k);
          if (kNorm.length > 13 || (!kNorm.startsWith('628') && !kNorm.startsWith('08') && !kNorm.startsWith('8'))) {
            lidToPhoneMap[kNorm] = validPhone;
            lidToPhoneMap[k] = validPhone;
          }
        }
      });
    });

    Object.keys(raw).forEach(function(k) {
      // Hapus data grup WhatsApp agar tidak mengotori chat inbox
      if (isGroupWhatsApp(k)) {
        modified = true;
        return;
      }
      let targetKey = normalizeWhatsAppPhone(k);
      if (!targetKey || targetKey.length < 8) {
        if (k.toLowerCase().includes('yahya')) {
          targetKey = '6289603864476';
          modified = true;
        } else {
          return;
        }
      }

      // Gabungkan thread jika ini adalah LID yang sudah dipetakan ke nomor HP asli
      if (lidToPhoneMap[targetKey] || lidToPhoneMap[k]) {
        targetKey = lidToPhoneMap[targetKey] || lidToPhoneMap[k];
        modified = true;
      }

      if (targetKey !== k) modified = true;

      if (!cleaned[targetKey]) cleaned[targetKey] = [];
      (raw[k] || []).forEach(function(msg) {
        // Otomatis bersihkan entri lama jika masih tersimpan 'Broadcast DCMS' di localStorage
        if (msg.senderName === 'Broadcast DCMS' || (msg.senderName && msg.senderName.includes('Broadcast'))) {
          const t = (msg.text || msg.message || '').trim();
          const mName = t.match(/hallo\s+kaka?\s+([A-Za-z0-9\s\.\-_]+?)\s+kami\s+dari/i) ||
                        t.match(/halo\s+kaka?\s+([A-Za-z0-9\s\.\-_]+?)\s+kami\s+dari/i);
          if (mName && mName[1]) {
            msg.senderName = mName[1].trim();
            msg.customer_name = mName[1].trim();
          } else {
            msg.senderName = 'Customer ' + (normalizeWhatsAppPhone(msg.phone || k) || k);
          }
          modified = true;
        }

        const msgTs = parseOmniTimestamp(msg.timestamp);
        const msgText = (msg.text || msg.message || '').trim();
        const exists = cleaned[targetKey].some(function(m) {
          return (m.id && msg.id && m.id === msg.id) ||
            (msg.messageId && (m.messageId === msg.messageId || m.id === msg.messageId)) ||
            (Math.abs(parseOmniTimestamp(m.timestamp) - msgTs) < 5000 && (m.text || m.message || '').trim() === msgText && (m.sender || '') === (msg.sender || ''));
        });
        if (!exists) cleaned[targetKey].push(msg);
      });
      cleaned[targetKey].sort(function(a, b) {
        return parseOmniTimestamp(a.timestamp) - parseOmniTimestamp(b.timestamp);
      });
    });

    if (modified) {
      try {
        localStorage.setItem(storageKey, JSON.stringify(cleaned));
      } catch (e) {}

      // Sinkronisasi realtime ke Live Chat Widget di pojok kanan bawah
      if (typeof window.renderDcmsLwChatsList === 'function') {
        try { window.renderDcmsLwChatsList(); } catch (e) {}
      } else if (typeof renderChatsList === 'function') {
        try { renderChatsList(); } catch (e) {}
      }
      if (typeof window.updateDcmsLwUnreadBadge === 'function') {
        try { window.updateDcmsLwUnreadBadge(); } catch (e) {}
      } else if (typeof updateUnreadBadge === 'function') {
        try { updateUnreadBadge(); } catch (e) {}
      }
      if (typeof window.renderDcmsLwActiveRoomMessages === 'function') {
        try { window.renderDcmsLwActiveRoomMessages(); } catch (e) {}
      } else if (typeof renderActiveRoomMessages === 'function') {
        try { renderActiveRoomMessages(); } catch (e) {}
      }
    }
    _cachedOmniThreads = cleaned;
    return _cachedOmniThreads;
  } catch (e) {
    _cachedOmniThreads = {};
    return _cachedOmniThreads;
  }
}

function saveOmniThreads(threads) {
  try {
    const cleaned = {};
    Object.keys(threads || {}).forEach(function(k) {
      if (isGroupWhatsApp(k)) return;
      let targetKey = normalizeWhatsAppPhone(k);
      if (!targetKey || targetKey.length < 8) {
        if (k.toLowerCase().includes('yahya')) targetKey = '6289603864476';
        else return;
      }
      cleaned[targetKey] = (threads[k] || []).map(function(m) {
        if (m.mediaUrl && m.mediaUrl.length > 500 && m.mediaUrl.startsWith('data:')) {
          const copy = Object.assign({}, m);
          copy.mediaUrl = '';
          return copy;
        }
        return m;
      });
    });
    _cachedOmniThreads = cleaned;
    invalidateOmniPicChatsCache();
    const storageKey = getOmniStorageKey();
    try {
      localStorage.setItem(storageKey, JSON.stringify(cleaned));
    } catch (e) {}

    // Sinkronisasi realtime ke Live Chat Widget di pojok kanan bawah
    if (typeof window.renderDcmsLwChatsList === 'function') {
      try { window.renderDcmsLwChatsList(); } catch (e) {}
    } else if (typeof renderChatsList === 'function') {
      try { renderChatsList(); } catch (e) {}
    }
    if (typeof window.updateDcmsLwUnreadBadge === 'function') {
      try { window.updateDcmsLwUnreadBadge(); } catch (e) {}
    } else if (typeof updateUnreadBadge === 'function') {
      try { updateUnreadBadge(); } catch (e) {}
    }
    if (typeof window.renderDcmsLwActiveRoomMessages === 'function') {
      try { window.renderDcmsLwActiveRoomMessages(); } catch (e) {}
    } else if (typeof renderActiveRoomMessages === 'function') {
      try { renderActiveRoomMessages(); } catch (e) {}
    }
  } catch (e) {
    console.warn('saveOmniThreads warning:', e);
  }
}

function setOmniFolder(folder) {
  currentOmniFolder = folder || 'ALL';
  window._omniVisibleChatLimit = 80;
  ['All', 'Assigned', 'Unresponded', 'Resolved'].forEach(function(f) {
    const el = document.getElementById('omniFilter' + f);
    if (el) el.classList.remove('active');
  });
  const map = {
    'ALL': 'omniFilterAll',
    'ASSIGNED': 'omniFilterAssigned',
    'UNRESPONDED': 'omniFilterUnresponded',
    'RESOLVED': 'omniFilterResolved'
  };
  const activeEl = document.getElementById(map[currentOmniFolder]);
  if (activeEl) activeEl.classList.add('active');
  const titleEl = document.getElementById('omniChatListHeaderTitle');
  if (titleEl) {
    const titleMap = {
      'ALL': 'All chats',
      'ASSIGNED': 'Assigned chats',
      'UNRESPONDED': 'Unresponded',
      'RESOLVED': 'Resolved'
    };
    titleEl.innerText = titleMap[currentOmniFolder] || 'All chats';
  }
  renderOmniInboxSidebar();
}

function setOmniKeepSubTab(subTab) {
  selectedOmniKeepSubTab = subTab;
  const allPics = getOmniPicChats();
  const currentPic = allPics.find(function(p) { return p.key === selectedOmniPicKey; });
  if (currentPic) {
    renderOmniKeepPanel(currentPic);
  }
}

function filterOmniChats() {
  window._userExplicitTypedSearch = true;
  window._omniVisibleChatLimit = 80;
  renderOmniInboxSidebar();
}

function clearOmniSearchFilter() {
  const searchInp = document.getElementById('omniSearchInput');
  if (searchInp) {
    searchInp.value = '';
    searchInp.focus();
  }
  const clearBtn = document.getElementById('omniSearchClearBtn');
  if (clearBtn) clearBtn.style.display = 'none';
  window._omniVisibleChatLimit = 80;
  renderOmniInboxSidebar();
}
window.clearOmniSearchFilter = clearOmniSearchFilter;

function isEligibleKeep(ts) {
  const d = parseKeepDateObj(ts);
  if (!d) return false;
  const keepMidnight = new Date(d.getFullYear(), d.getMonth(), d.getDate(), 0, 0, 0, 0).getTime();
  const now = new Date();
  // CYCLE PER DUA HARI YANG LALU: Mulai dari H-2 (00:00:00) hingga hari ini & ke depan
  const twoDaysAgoMidnight = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 2, 0, 0, 0, 0).getTime();
  return keepMidnight >= twoDaysAgoMidnight;
}

window.omniResolvedDbMap = null;

function getOmniResolvedChats() {
  if (window.omniResolvedDbMap && typeof window.omniResolvedDbMap === 'object') {
    return window.omniResolvedDbMap;
  }
  try {
    const local = JSON.parse(localStorage.getItem('omni_resolved_chats_v1') || '{}');
    window.omniResolvedDbMap = local;
    return local;
  } catch (e) {
    return {};
  }
}

function setOmniChatResolved(key, isResolved) {
  const normKey = normalizeWhatsAppPhone(key) || key;
  const map = getOmniResolvedChats();
  if (isResolved) {
    map[normKey] = true;
  } else {
    delete map[normKey];
  }
  window.omniResolvedDbMap = map;
  try {
    localStorage.setItem('omni_resolved_chats_v1', JSON.stringify(map));
  } catch (e) {}

  // SINKRONISASI PERMANEN KE NEON POSTGRESQL (Tidak akan hilang saat redeploy / beda device)
  try {
    fetch('/api/omni-resolve', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        phone: normKey,
        isResolved: Boolean(isResolved),
        resolvedBy: window.DCMS_USER_NAME || 'Admin'
      })
    }).catch(function(err) {
      console.warn('Gagal sinkron status resolve ke PostgreSQL:', err);
    });
  } catch (e) {}
}

async function fetchOmniResolvedStatuses() {
  try {
    const res = await fetch('/api/omni-resolve');
    if (!res.ok) return;
    const json = await res.json();
    if (json && json.success && json.resolvedChats) {
      const dbMap = {};
      Object.keys(json.resolvedChats).forEach(function(phone) {
        if (json.resolvedChats[phone] && json.resolvedChats[phone].isResolved) {
          const norm = normalizeWhatsAppPhone(phone) || phone;
          dbMap[norm] = true;
        }
      });
      window.omniResolvedDbMap = Object.assign({}, getOmniResolvedChats(), dbMap);
      try {
        localStorage.setItem('omni_resolved_chats_v1', JSON.stringify(window.omniResolvedDbMap));
      } catch (e) {}
      if (typeof renderOmniInboxSidebar === 'function') {
        renderOmniInboxSidebar();
      }
    }
  } catch (err) {
    console.warn('Gagal memuat status resolve dari Neon DB:', err);
  }
}

// --------------------------------------------------------------------------
// UNREAD CHAT TRACKER (WHATSAPP-STYLE UNREAD MESSAGE BUBBLE)
// --------------------------------------------------------------------------
let _cachedOmniReadTimestamps = null;

function getOmniReadTimestamps() {
  if (_cachedOmniReadTimestamps && typeof _cachedOmniReadTimestamps === 'object') {
    return _cachedOmniReadTimestamps;
  }
  try {
    _cachedOmniReadTimestamps = JSON.parse(localStorage.getItem('omni_read_timestamps_v1')) || {};
    return _cachedOmniReadTimestamps;
  } catch (e) {
    _cachedOmniReadTimestamps = {};
    return _cachedOmniReadTimestamps;
  }
}

function saveOmniReadTimestamps(map) {
  _cachedOmniReadTimestamps = map;
  try {
    localStorage.setItem('omni_read_timestamps_v1', JSON.stringify(map || {}));
  } catch (e) {}
}

function markOmniChatAsRead(key) {
  if (!key) return;
  const normKey = normalizeWhatsAppPhone(key) || key;
  const map = getOmniReadTimestamps();
  map[normKey] = Date.now();
  saveOmniReadTimestamps(map);

  const listContainer = document.getElementById('omniChatListContainer');
  if (listContainer) {
    const cards = listContainer.querySelectorAll('.omni-chat-card');
    cards.forEach(function(card) {
      const oc = card.getAttribute('onclick') || '';
      if (oc.includes(normKey)) {
        const badge = card.querySelector('.omni-unread-badge');
        if (badge) badge.remove();
      }
    });
  }

  updateOmniUnreadCounter();
}

function updateOmniUnreadCounter() {
  const bUnresponded = document.getElementById('omniBadgeUnresponded');
  if (!bUnresponded) return;
  const badges = document.querySelectorAll('#omniChatListContainer .omni-unread-badge');
  bUnresponded.innerText = badges.length;
}

// --------------------------------------------------------------------------
// CACHE & MEMOIZATION UNTUK KECEPATAN EKSTREM (0.1ms vs 540ms)
// --------------------------------------------------------------------------
let cachedOmniKeepsMap = null;
let lastIndexedKeepRowsLength = -1;
window.omni2DayKeepsMap = {};

function matchKeepToPic(keepRow, pic) {
  if (!keepRow || !pic) return false;
  const row = keepRow.rawRow || keepRow;

  // 1. Data Tim FU dari baris keep
  const fuPhoneRaw = String(row['Nomor Follow Up'] || row['nomor_follow_up'] || row['Nomor FU'] || row['nomor_fu'] || '').trim();
  const fuNameRaw = String(row['Nama Tim Follow Up'] || row['nama_tim_follow_up'] || row['fu_name'] || row['Nama Tim FU'] || '').trim();
  const keepCabangRaw = String(row['Cabang'] || row['cabang'] || '').trim();

  const fuDigits = fuPhoneRaw.replace(/\D/g, '');

  // 2. Data kontak PIC
  const picKey = String(pic.key || '');
  const picKeyDigits = picKey.replace(/\D/g, '');
  const picWA = String(pic.picWA || '');
  const picWADigits = picWA.replace(/\D/g, '');
  const picCabang = String(pic.cabang || '').trim().toLowerCase();
  const picName = String(pic.picName || '').trim();

  // A. PENCCOKAN NOMOR WHATSAPP PIC (Phone Match)
  if (fuDigits.length >= 8) {
    if (picKeyDigits && (picKeyDigits.endsWith(fuDigits.slice(-9)) || fuDigits.endsWith(picKeyDigits.slice(-9)))) {
      return true;
    }
    if (picWADigits && (picWADigits.endsWith(fuDigits.slice(-9)) || fuDigits.endsWith(picWADigits.slice(-9)))) {
      return true;
    }
  }

  // B. PENCOCOKAN NAMA & KODE TIM FOLLOW UP
  if (fuNameRaw) {
    const fuNameLower = fuNameRaw.toLowerCase();
    const fuNameClean = fuNameLower.replace(/[^a-z0-9]/g, '');

    const picNameLower = picName.toLowerCase();
    const picNameClean = picNameLower.replace(/[^a-z0-9]/g, '');

    // Ekstrak kode dan nama (contoh: "SC.MTPC.002 - NURIN AULIA")
    const picParts = picName.split('-');
    let picCode = '';
    let picPureName = '';
    if (picParts.length >= 2) {
      picCode = picParts[0].trim().toLowerCase();
      picPureName = picParts.slice(1).join('-').trim().toLowerCase();
    } else {
      picPureName = picNameLower;
    }

    const picPureNameClean = picPureName.replace(/[^a-z0-9]/g, '');
    const picCodeClean = picCode.replace(/[^a-z0-9]/g, '');

    // 1. Cocokkan kode sales (contoh: "scmtpc002", "bjbxmi007")
    if (picCodeClean && picCodeClean.length >= 4) {
      if (fuNameClean.includes(picCodeClean) || picCodeClean.includes(fuNameClean)) {
        return true;
      }
    }

    // 2. Cocokkan nama PIC murni (contoh: "nurin aulia", "erni")
    if (picPureNameClean && picPureNameClean.length >= 3) {
      if (fuNameClean.includes(picPureNameClean) || picPureNameClean.includes(fuNameClean)) {
        return true;
      }

      // Cocokkan per kata / token nama
      const picTokens = picPureName.split(/[\s.\-_/]+/).filter(function(t) { return t.length >= 3; });
      const fuTokens = fuNameLower.split(/[\s.\-_/]+/).filter(function(t) { return t.length >= 3; });
      for (let i = 0; i < picTokens.length; i++) {
        const pt = picTokens[i];
        if (fuTokens.includes(pt)) {
          if (!keepCabangRaw || keepCabangRaw === '-' || !picCabang || picCabang === '-' ||
              keepCabangRaw.toLowerCase().includes(picCabang) || picCabang.includes(keepCabangRaw.toLowerCase())) {
            return true;
          }
        }
      }
    }

    if (picNameClean && (fuNameClean.includes(picNameClean) || picNameClean.includes(fuNameClean))) {
      return true;
    }
  }

  // C. CORRELATION CHAT REMINDER: nomor WA customer pernah disebut di thread chat PIC
  const custWA = String(row['Nomor WA'] || row['nomor_wa'] || '').replace(/\D/g, '');
  if (custWA && custWA.length >= 8 && pic.chatThreadText) {
    if (pic.chatThreadText.includes(custWA) || (custWA.length >= 9 && pic.chatThreadText.includes(custWA.slice(-9)))) {
      return true;
    }
  }

  return false;
}

function getOmniKeepsForPic(pic, picKeepsMap, allowDeepScan = false) {
  if (!pic) return [];
  if (!picKeepsMap) picKeepsMap = getIndexedOmniKeeps();

  const collected = [];
  const seenCust = new Set();

  function pushItems(arr) {
    if (!Array.isArray(arr)) return;
    arr.forEach(function(k) {
      const dedupeKey = (k.customerWA || '') + '_' + (k.barang || '');
      if (!seenCust.has(dedupeKey)) {
        seenCust.add(dedupeKey);
        collected.push(k);
      }
    });
  }

  // 1. Direct key lookups (O(1) Instant Map Lookup)
  if (pic.key) pushItems(picKeepsMap[pic.key]);
  if (pic.picWA) {
    pushItems(picKeepsMap[pic.picWA]);
    const last9 = pic.picWA.slice(-9);
    if (last9.length >= 9) pushItems(picKeepsMap[last9]);
  }

  // 2. Lookup nama dan kode PIC (O(1) Instant Map Lookup)
  const picName = String(pic.picName || '').trim();
  if (picName) {
    const normPicName = picName.toLowerCase().replace(/[^a-z0-9]/g, '');
    if (normPicName && normPicName.length >= 3) pushItems(picKeepsMap[normPicName]);

    const parts = picName.split('-');
    if (parts.length >= 2) {
      const codeClean = parts[0].trim().toLowerCase().replace(/[^a-z0-9]/g, '');
      const nameClean = parts.slice(1).join('-').trim().toLowerCase().replace(/[^a-z0-9]/g, '');
      if (codeClean && codeClean.length >= 4) pushItems(picKeepsMap[codeClean]);
      if (nameClean && nameClean.length >= 3) pushItems(picKeepsMap[nameClean]);
    }
  }

  // 3. Fallback scan komprehensif: HANYA jika allowDeepScan = true (misal saat buka detail panel 1 PIC tertentu),
  // JANGAN PERNAH dijalankan saat bulk rendering chat list 195+ chat agar browser TIDAK Freeze / Page Unresponsive!
  if (allowDeepScan && Array.isArray(rawKeepRows)) {
    for (let i = rawKeepRows.length - 1; i >= 0; i--) {
      const r = rawKeepRows[i];
      if (isKeepDeletedInGroup(r)) continue;
      const ts = r['Timestamp'] || r.keep_timestamp;
      if (!ts || !isEligibleKeep(ts)) continue;

      if (matchKeepToPic(r, pic)) {
        const custWA = cleanPhoneDigits(r['Nomor WA'] || r.nomor_wa || '');
        const barang = (r['Barang Keep'] || r.barang_keep || '-').trim();
        const keepId = r.id ?? null;
        const cardKey = keepId !== null && keepId !== undefined && String(keepId) !== '' ? ('id_' + String(keepId).replace(/[^a-zA-Z0-9_-]/g, '')) : custWA;
        const dedupeKey = keepId !== null && keepId !== undefined ? ('id_' + keepId) : (custWA + '_' + barang);
        if (!seenCust.has(dedupeKey)) {
          seenCust.add(dedupeKey);
          const status = (r['Status'] || r.status || 'BELUM DIINPUT').trim() || 'BELUM DIINPUT';
          const feedback = (r['Feedback Tim FU'] || r.feedback_tim_fu || '').trim();
          const isPending = (!feedback || feedback === '-' || feedback === '""') || status === 'BELUM DIINPUT' || !status;
          collected.push({
            keepId: keepId,
            cardKey: cardKey,
            customerWA: custWA,
            customerName: (r['Nama'] || r.nama || 'Customer').trim(),
            barang: barang,
            catatan: (r['Catatan'] || r.catatan || '-').trim(),
            cabang: (r['Cabang'] || r.cabang || pic.cabang || '-').trim(),
            sender: (r['Sender'] || r.sender || '-').trim(),
            remarks: (r['Remarks'] || r.remarks || r['Kode Sosmed'] || r.kode_sosmed || '-').trim(),
            reportAR: (r['REPORT AR'] || r['Report AR'] || r.report_ar || '').trim(),
            status: status,
            feedback: feedback,
            fuName: (r['Nama Tim Follow Up'] || r.nama_tim_follow_up || r.fu_name || r['Nama Tim FU'] || '').trim(),
            fuPhone: (r['Nomor Follow Up'] || r.nomor_follow_up || r['Nomor FU'] || r.nomor_fu || '').trim(),
            timestamp: ts,
            isPending: isPending,
            rawRow: r
          });
        }
      }
    }
  }

  return collected;
}

function getIndexedOmniKeeps() {
  if (!Array.isArray(rawKeepRows)) return {};
  if (cachedOmniKeepsMap && lastIndexedKeepRowsLength === rawKeepRows.length) {
    return cachedOmniKeepsMap;
  }

  const picKeepsMap = {};
  const master = getMasterDataPICs();
  const masterMap = {};
  master.forEach(function(m) {
    const c = normalizeWhatsAppPhone(m.wa);
    if (c) masterMap[c] = m;
  });

  function addIndex(key, item) {
    if (!key) return;
    if (!picKeepsMap[key]) picKeepsMap[key] = [];
    const exists = picKeepsMap[key].some(function(k) {
      if (item.keepId !== null && item.keepId !== undefined && k.keepId !== null && k.keepId !== undefined) {
        return String(k.keepId) === String(item.keepId);
      }
      return k.customerWA === item.customerWA && k.barang === item.barang;
    });
    if (!exists) picKeepsMap[key].push(item);
  }

  // Iterasi baris keep-data (hanya data cycle per 2 hari yang lalu: H-2 s/d hari ini)
  for (let i = rawKeepRows.length - 1; i >= 0; i--) {
    const r = rawKeepRows[i];
    if (isKeepDeletedInGroup(r)) continue;
    const ts = r['Timestamp'] || r.keep_timestamp;
    if (!ts || !isEligibleKeep(ts)) continue;

    const customerWA = cleanPhoneDigits(r['Nomor WA'] || r.nomor_wa || '');
    if (!customerWA || customerWA.length < 8) continue;

    const rawPicWA = cleanPhoneDigits(r['Nomor Follow Up'] || r['nomor_follow_up'] || r['Nomor FU'] || r['nomor_fu'] || '');
    const rawPicName = (r['Nama Tim Follow Up'] || r['nama_tim_follow_up'] || r['fu_name'] || r['Nama Tim FU'] || '').trim();
    const rawCabang = (r['Cabang'] || r.cabang || '-').trim();
    const sender = (r['Sender'] || r.sender || '-').trim();

    let matched = null;
    if (rawPicWA) {
      matched = masterMap[normalizeWhatsAppPhone(rawPicWA)];
      if (!matched && rawPicWA.length >= 9) {
        const l9 = rawPicWA.slice(-9);
        matched = master.find(function(m) {
          const mc = normalizeWhatsAppPhone(m.wa);
          return mc && mc.endsWith(l9);
        });
      }
    }
    if (!matched && rawPicName) {
      const normRaw = rawPicName.toLowerCase().replace(/[^a-z0-9]/g, '');
      matched = master.find(function(m) {
        const mn = (m.picName || '').toLowerCase().replace(/[^a-z0-9]/g, '');
        return mn && (mn.includes(normRaw) || normRaw.includes(mn));
      });
    }

    const picWA = (matched ? matched.wa : '') || (rawPicWA ? normalizeWhatsAppPhone(rawPicWA) : '');
    const picName = matched ? matched.picName : rawPicName;
    const cabang = (matched ? matched.cabang : '') || rawCabang;

    const customerName = (r['Nama'] || r.nama || 'Customer').trim();
    const barang = (r['Barang Keep'] || r.barang_keep || '-').trim();
    const catatan = (r['Catatan'] || r.catatan || '-').trim();
    const status = (r['Status'] || r.status || 'BELUM DIINPUT').trim() || 'BELUM DIINPUT';
    const feedback = (r['Feedback Tim FU'] || r.feedback_tim_fu || '').trim();
    const remarks = (r['Remarks'] || r.remarks || r['Kode Sosmed'] || r.kode_sosmed || sender || '-').trim();
    const reportAR = (r['REPORT AR'] || r['Report AR'] || r.report_ar || r['AR'] || '').trim();
    const isPending = (!feedback || feedback === '-' || feedback === '""') || status === 'BELUM DIINPUT' || !status;

    const keepId = r.id ?? null;
    const cardKey = keepId !== null && keepId !== undefined && String(keepId) !== '' ? ('id_' + String(keepId).replace(/[^a-zA-Z0-9_-]/g, '')) : customerWA;

    const keepItem = {
      keepId: keepId,
      cardKey: cardKey,
      customerWA: customerWA,
      customerName: customerName,
      barang: barang,
      catatan: catatan,
      cabang: cabang,
      sender: sender,
      remarks: remarks,
      reportAR: reportAR,
      status: status,
      feedback: feedback,
      fuName: rawPicName,
      fuPhone: rawPicWA,
      timestamp: ts,
      isPending: isPending,
      rawRow: r
    };

    // 1. Indeks nomor WA
    if (picWA) {
      addIndex(picWA, keepItem);
      const l9 = picWA.slice(-9);
      if (l9.length >= 9) addIndex(l9, keepItem);
    }
    if (rawPicWA) {
      addIndex(rawPicWA, keepItem);
      const normRaw = normalizeWhatsAppPhone(rawPicWA);
      if (normRaw && normRaw !== rawPicWA) addIndex(normRaw, keepItem);
      const rawDigits = rawPicWA.replace(/\D/g, '');
      if (rawDigits.length >= 9) addIndex(rawDigits.slice(-9), keepItem);
    }

    // 2. Indeks nama dan kode PIC
    const namesToIndex = [rawPicName, picName].filter(Boolean);
    namesToIndex.forEach(function(n) {
      const normN = n.toLowerCase().replace(/[^a-z0-9]/g, '');
      if (normN && normN.length >= 3) addIndex(normN, keepItem);

      const parts = n.split('-');
      if (parts.length >= 2) {
        const codeClean = parts[0].trim().toLowerCase().replace(/[^a-z0-9]/g, '');
        const nameClean = parts.slice(1).join('-').trim().toLowerCase().replace(/[^a-z0-9]/g, '');
        if (codeClean && codeClean.length >= 4) addIndex(codeClean, keepItem);
        if (nameClean && nameClean.length >= 3) addIndex(nameClean, keepItem);
      }
    });
  }

  cachedOmniKeepsMap = picKeepsMap;
  window.omni2DayKeepsMap = picKeepsMap;
  lastIndexedKeepRowsLength = rawKeepRows.length;
  return cachedOmniKeepsMap;
}

let _cachedOmniPicChats = null;
let _cachedOmniPicChatsTimestamp = 0;

function invalidateOmniPicChatsCache() {
  _cachedOmniPicChats = null;
  _cachedOmniPicChatsTimestamp = 0;
}
window.invalidateOmniPicChatsCache = invalidateOmniPicChatsCache;

function getOmniPicChats(forceRefresh = false) {
  const now = Date.now();
  if (!forceRefresh && _cachedOmniPicChats && (now - _cachedOmniPicChatsTimestamp) < 30000) {
    return _cachedOmniPicChats;
  }

  const threads = getOmniThreads();
  // Filter ketat: HANYA chat personal (termasuk WhatsApp LID), TOLAK grup WhatsApp
  const activeKeys = Object.keys(threads).filter(function(k) {
    return !k.includes('@g.us') && !k.startsWith('120363') && Array.isArray(threads[k]) && threads[k].length > 0;
  });

  if (activeKeys.length === 0) {
    _cachedOmniPicChats = [];
    _cachedOmniPicChatsTimestamp = now;
    return [];
  }

  const picKeepsMap = getIndexedOmniKeeps();
  const resolvedMap = getOmniResolvedChats();
  const lidMap = getLidPicMap();
  const readMap = getOmniReadTimestamps();

  // Bersihkan cache lidMap jika ada entri lama yang tercatat 'Broadcast'
  let lidModified = false;
  Object.keys(lidMap).forEach(function(lk) {
    if (lidMap[lk] && lidMap[lk].picName && lidMap[lk].picName.toLowerCase().includes('broadcast')) {
      delete lidMap[lk];
      lidModified = true;
    }
  });

  const result = [];
  activeKeys.forEach(function(key) {
    const cleanKey = normalizeWhatsAppPhone(key) || key;
    const chatMsgs = threads[key] || [];
    const lastMsg = chatMsgs[chatMsgs.length - 1];

    // Batasi pembacaan histori untuk deteksi metadata ke 20 pesan terakhir (Super Cepat & Anti Freeze)
    const scanLimit = Math.min(chatMsgs.length, 20);
    const startIdx = chatMsgs.length - scanLimit;

    // Deteksi apakah percakapan berasal dari aktivitas broadcast outbound
    let isOutbound = false;
    let outboundDetail = null;
    for (let i = chatMsgs.length - 1; i >= startIdx; i--) {
      const m = chatMsgs[i];
      const mText = (m.text || m.message || '').trim();
      const isBcMsg = !!(m.is_broadcast || m.is_outbound || (m.id && String(m.id).startsWith('bc_')) || (m.messageId && String(m.messageId).startsWith('bc_')) || (m.gateway === 'BAILEYS_GATEWAY'));
      const hasBcGreeting = /hallo\s+kaka?\s+[A-Za-z0-9\s\.\-_]+?\s+kami\s+dari/i.test(mText) || /halo\s+kaka?\s+[A-Za-z0-9\s\.\-_]+?\s+kami\s+dari/i.test(mText) || mText.includes('kami dari Gadgetmart');

      if (isBcMsg || hasBcGreeting) {
        isOutbound = true;
        if (!outboundDetail) {
          let custName = (m.customer_name || m.senderName || '').trim();
          if (!custName || custName.toLowerCase().includes('broadcast') || custName.toLowerCase().startsWith('customer 62')) {
            const mName = mText.match(/hallo\s+kaka?\s+([A-Za-z0-9\s\.\-_]+?)\s+kami\s+dari/i) ||
                          mText.match(/halo\s+kaka?\s+([A-Za-z0-9\s\.\-_]+?)\s+kami\s+dari/i);
            if (mName && mName[1]) custName = mName[1].trim();
          }

          let templateName = m.template_name || m.batch_title || '';
          if (!templateName) {
            const mPromo = mText.match(/🚨\s*PROMO\s+SPESIAL\s+([^!\n\r]+)/i) || mText.match(/PROMO\s+([^!\n\r]+)/i);
            if (mPromo && mPromo[1]) {
              templateName = 'Promo ' + mPromo[1].trim();
            } else {
              templateName = 'Template Promo WhatsApp';
            }
          }

          outboundDetail = {
            batchTitle: m.batch_title || 'Test Baileys Broadcast',
            templateName: templateName,
            customerName: custName || ('Customer ' + cleanKey.slice(-4)),
            customerCode: m.customer_code || '-',
            cabang: m.customer_cabang || '-',
            phone: cleanKey,
            sentAt: m.sent_at || m.timestamp,
            mediaUrl: m.mediaUrl || m.media_url || '',
            messageText: mText,
            status: m.status || 'sent',
            gateway: m.gateway || 'BAILEYS_GATEWAY'
          };
        }
      }
    }

    // Deteksi nama profil WhatsApp dan nomor telepon asli dari riwayat pesan terakhir
    let detectedSenderName = '';
    let detectedRealPhone = '';
    for (let i = chatMsgs.length - 1; i >= startIdx; i--) {
      const m = chatMsgs[i];
      if (!detectedSenderName) {
        const cand = (m.customer_name || m.senderName || m.pushname || m.notifyName || '').trim();
        if (cand && !cand.toLowerCase().startsWith('admin') && cand.toLowerCase() !== 'pic' && !cand.startsWith('PIC ') && !cand.toLowerCase().includes('broadcast')) {
          detectedSenderName = cand;
        }
      }
      if (!detectedRealPhone) {
        const phCand = normalizeWhatsAppPhone(m.phone || m.realPhone || m.author || '');
        if (phCand && (phCand.startsWith('628') || phCand.startsWith('08')) && phCand.length >= 10 && phCand.length <= 14) {
          detectedRealPhone = phCand.startsWith('08') ? ('62' + phCand.slice(1)) : phCand;
        }
      }
      if (detectedSenderName && detectedRealPhone) break;
    }

    // Jika broadcast outbound, utamakan nama pelanggan dari detail pesan/sapaan
    if (isOutbound && outboundDetail && outboundDetail.customerName) {
      detectedSenderName = outboundDetail.customerName;
    } else if (!detectedSenderName) {
      for (let i = startIdx; i < chatMsgs.length; i++) {
        const t = (chatMsgs[i].text || chatMsgs[i].message || '').trim();
        const mName = t.match(/hallo\s+kaka?\s+([A-Za-z0-9\s\.\-_]+?)\s+kami\s+dari/i) ||
                      t.match(/halo\s+kaka?\s+([A-Za-z0-9\s\.\-_]+?)\s+kami\s+dari/i) ||
                      t.match(/halo\s+kak\s+([A-Za-z0-9\s\.\-_]+?)[\s,\n\r]/i);
        if (mName && mName[1] && mName[1].trim() && mName[1].trim().length < 25) {
          detectedSenderName = mName[1].trim();
          break;
        }
      }
    }

    const isLid = cleanKey.length > 13 || (!cleanKey.startsWith('628') && !cleanKey.startsWith('08') && !cleanKey.startsWith('8'));
    let lidCached = lidMap[cleanKey] || lidMap[key];

    // Otomatis ekstrak nama PIC dari riwayat chat jika belum di-cache atau masih generic LID
    if (!lidCached && (isLid || !detectedSenderName)) {
      const autoExtracted = extractPicNameFromChatMessages(chatMsgs);
      if (autoExtracted) {
        const found = matchPicFromMasterData(cleanKey, autoExtracted, resolveCabangFromPicName(autoExtracted));
        const finalName = found.picName || autoExtracted;
        const finalCabang = found.cabang || resolveCabangFromPicName(finalName) || '-';
        const finalWA = found.wa || cleanKey;
        lidCached = { picName: finalName, cabang: finalCabang, wa: finalWA, isSynced: true };
        lidMap[cleanKey] = lidCached;
        lidMap[key] = lidCached;
        lidModified = true;
      }
    }

    const targetMatchPhone = (lidCached && lidCached.wa) ? lidCached.wa : (detectedRealPhone || cleanKey);
    const targetFallbackName = (lidCached && lidCached.picName) ? lidCached.picName : detectedSenderName;
    const targetFallbackCabang = (lidCached && lidCached.cabang) ? lidCached.cabang : '-';

    const matched = matchPicFromMasterData(targetMatchPhone, targetFallbackName, targetFallbackCabang);
    const picWA = matched.matched ? matched.wa : targetMatchPhone;
    const cabang = matched.cabang || (lidCached ? lidCached.cabang : '-') || '-';

    let picName = '';
    if (isOutbound && outboundDetail && outboundDetail.customerName) {
      picName = outboundDetail.customerName;
    } else if (lidCached && lidCached.picName && !lidCached.picName.toLowerCase().includes('broadcast')) {
      picName = lidCached.picName;
    } else if (matched.matched && matched.picName && !matched.picName.toLowerCase().includes('broadcast')) {
      picName = matched.picName;
    } else if (detectedSenderName && !detectedSenderName.toLowerCase().includes('broadcast')) {
      picName = detectedSenderName;
    } else if (isLid) {
      picName = 'Pengguna WhatsApp (' + cleanKey.slice(-4) + ')';
    } else {
      picName = formatWhatsAppPhoneDisplay(picWA);
    }

    // Ringankan alokasi memori string: chatThreadText hanya dibuat jika chat ini sedang dibuka
    const isCurrentActive = (selectedOmniPicKey === cleanKey || selectedOmniPicKey === key);
    let chatThreadText = '';
    if (isCurrentActive) {
      for (let i = startIdx; i < chatMsgs.length; i++) {
        if (chatMsgs[i].text) chatThreadText += ' ' + chatMsgs[i].text;
        if (chatMsgs[i].message) chatThreadText += ' ' + chatMsgs[i].message;
      }
    }

    const picCandidate = {
      key: cleanKey,
      picWA: picWA,
      picName: picName,
      cabang: cabang,
      chatThreadText: chatThreadText
    };

    // getOmniKeepsForPic secara instan menggunakan O(1) indexed lookup tanpa deep loop scan!
    const keeps = getOmniKeepsForPic(picCandidate, picKeepsMap, false);
    const pendingCount = keeps.filter(function(k) { return k.isPending; }).length;
    const resolvedCount = keeps.filter(function(k) { return !k.isPending; }).length;

    let latestTimestamp = '';
    let latestEpochMs = 0;
    if (lastMsg && lastMsg.timestamp) {
      latestEpochMs = parseOmniTimestamp(lastMsg.timestamp);
      const d = new Date(latestEpochMs);
      latestTimestamp = d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    }

    let effectiveReadTime = readMap[cleanKey] || readMap[key] || 0;
    if (!effectiveReadTime) {
      for (let i = chatMsgs.length - 1; i >= 0; i--) {
        const m = chatMsgs[i];
        if (m.sender === 'ADMIN' || m.sender === 'admin' || m.fromMe) {
          effectiveReadTime = parseOmniTimestamp(m.timestamp);
          break;
        }
      }
    }

    let unreadCount = 0;
    if (isCurrentActive) {
      unreadCount = 0;
      if (lastMsg && parseOmniTimestamp(lastMsg.timestamp) > (readMap[cleanKey] || 0)) {
        readMap[cleanKey] = parseOmniTimestamp(lastMsg.timestamp);
        saveOmniReadTimestamps(readMap);
      }
    } else {
      chatMsgs.forEach(function(m) {
        const isIncoming = (m.sender !== 'ADMIN' && m.sender !== 'admin' && !m.fromMe);
        if (isIncoming && parseOmniTimestamp(m.timestamp) > effectiveReadTime) {
          unreadCount++;
        }
      });
    }

    const isResolved = !!resolvedMap[cleanKey] || !!resolvedMap[picWA];
    const lastSender = lastMsg ? (lastMsg.sender || 'PIC') : '';
    const isUnreplied = lastSender !== 'ADMIN';
    const isUnresponded = !isResolved && unreadCount > 0;

    let snippet = 'Percakapan baru';
    let lastStatusTick = '';
    if (lastMsg) {
      const rawTxt = (lastMsg.text || lastMsg.message || '').trim();
      const isOut = (lastMsg.sender === 'ADMIN' || lastMsg.sender === 'admin' || lastMsg.fromMe);
      const prefix = isOut ? 'Anda: ' : '';
      if (isOut) {
        const effStatus = resolveOmniMessageEffectiveStatus(lastMsg, chatMsgs, cleanKey);
        lastStatusTick = renderOmniMessageStatusTick(effStatus, true);
      }
      if (rawTxt) {
        snippet = prefix + rawTxt;
      } else if (lastMsg.mediaUrl || lastMsg.media_url || lastMsg.messageType === 'image') {
        snippet = prefix + '[Foto/Gambar]';
      } else if (lastMsg.messageType === 'document') {
        snippet = prefix + '[Dokumen]';
      } else {
        snippet = prefix + '[Pesan]';
      }
    }

    result.push({
      key: cleanKey,
      picName: picName,
      picWA: picWA,
      cabang: cabang,
      chatThreadText: chatThreadText,
      keeps: keeps,
      pendingCount: pendingCount,
      resolvedCount: resolvedCount,
      isResolved: isResolved,
      isUnresponded: isUnresponded,
      unreadCount: unreadCount,
      lastSender: lastSender,
      latestEpochMs: latestEpochMs,
      latestTimestamp: latestTimestamp,
      latestSnippet: snippet,
      lastMessageText: snippet,
      lastStatusTick: lastStatusTick,
      isOutbound: isOutbound,
      outboundDetail: outboundDetail,
      messages: chatMsgs
    });
  });

  if (lidModified) {
    saveLidPicMap(lidMap);
  }

  // Urutan standar WhatsApp: Pesan terbaru SELALU berada di urutan paling atas (#1)
  result.sort(function(a, b) {
    return (b.latestEpochMs || 0) - (a.latestEpochMs || 0);
  });

  _cachedOmniPicChats = result;
  _cachedOmniPicChatsTimestamp = Date.now();
  return result;
}
window.getOmniPicChats = getOmniPicChats;

// --------------------------------------------------------------------------
// CHECKLIST BULK DELETE CHAT LIST (INBOX FOLLOW-UP)
// --------------------------------------------------------------------------
window.selectedOmniChatKeys = {};

function toggleSelectOmniChat(key, isChecked) {
  if (!window.selectedOmniChatKeys) window.selectedOmniChatKeys = {};
  if (isChecked) {
    window.selectedOmniChatKeys[key] = true;
  } else {
    delete window.selectedOmniChatKeys[key];
  }
  updateOmniBulkActionBar();
}

function toggleSelectAllOmniChats(isChecked) {
  if (!window.selectedOmniChatKeys) window.selectedOmniChatKeys = {};
  const checkboxes = document.querySelectorAll('.omni-chat-item-checkbox');
  checkboxes.forEach(function(cb) {
    cb.checked = isChecked;
    const k = cb.getAttribute('data-key');
    if (k) {
      if (isChecked) {
        window.selectedOmniChatKeys[k] = true;
      } else {
        delete window.selectedOmniChatKeys[k];
      }
    }
  });
  updateOmniBulkActionBar();
}

function updateOmniBulkActionBar() {
  const keys = Object.keys(window.selectedOmniChatKeys || {});
  const count = keys.length;
  const btnGroup = document.getElementById('omniBulkActionButtons');
  const countEl = document.getElementById('omniSelectedCount');
  const selectAllCb = document.getElementById('omniSelectAllChats');
  
  if (countEl) {
    countEl.textContent = count + ' dipilih';
  }
  
  if (btnGroup) {
    btnGroup.style.display = count > 0 ? 'flex' : 'none';
  }
  
  if (selectAllCb) {
    const totalVisible = document.querySelectorAll('.omni-chat-item-checkbox').length;
    selectAllCb.checked = (totalVisible > 0 && count >= totalVisible);
    selectAllCb.indeterminate = (count > 0 && count < totalVisible);
  }
}

async function deleteSelectedOmniChats() {
  const keys = Object.keys(window.selectedOmniChatKeys || {});
  if (keys.length === 0) {
    alert('Pilih minimal satu percakapan untuk dihapus.');
    return;
  }

  const confirmMsg = 'Apakah Anda yakin ingin menghapus ' + keys.length + ' percakapan yang dicentang dari daftar Inbox? Riwayat percakapan nomor terpilih akan dibersihkan.';
  if (!confirm(confirmMsg)) return;

  const btnGroup = document.getElementById('omniBulkActionButtons');
  if (btnGroup) {
    btnGroup.innerHTML = '<span style="font-size:11px; font-weight:700; color:#dc2626;">Menghapus...</span>';
  }

  try {
    // 1. Hapus dari LocalStorage (aktif gateway)
    const threads = getOmniThreads();
    keys.forEach(function(k) {
      delete threads[k];
      const normK = (typeof normalizeWhatsAppPhone === 'function' ? normalizeWhatsAppPhone(k) : null);
      if (normK && threads[normK]) delete threads[normK];
    });
    saveOmniThreads(threads);

    // 2. Hapus dari backend database & json
    await fetch('/api/omni-delete-chats', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') ? document.querySelector('meta[name="csrf-token"]').getAttribute('content') : '')
      },
      body: JSON.stringify({ phones: keys })
    }).catch(function(err) {
      console.warn('API delete-chats warning:', err);
    });

    // 3. Reset pemilihan & room jika room yang dihapus sedang dibuka
    const deletedSelected = keys.some(function(k) {
      return k === selectedOmniPicKey || (selectedOmniPicKey && (selectedOmniPicKey.includes(k) || k.includes(selectedOmniPicKey)));
    });
    if (deletedSelected) {
      selectedOmniPicKey = null;
    }
    window.selectedOmniChatKeys = {};

    if (typeof showSaveToast === 'function') {
      showSaveToast(keys.length + ' percakapan berhasil dihapus dari inbox!');
    }

    renderOmniInboxModule();
  } catch (err) {
    console.error('Gagal menghapus percakapan:', err);
    alert('Terjadi kesalahan saat menghapus: ' + err.message);
  }
}

window.toggleSelectOmniChat = toggleSelectOmniChat;
window.toggleSelectAllOmniChats = toggleSelectAllOmniChats;
window.updateOmniBulkActionBar = updateOmniBulkActionBar;
window.deleteSelectedOmniChats = deleteSelectedOmniChats;

let isRenderingOmniInbox = false;
window._omniVisibleChatLimit = window._omniVisibleChatLimit || 80;

function getSanitizedOmniSearchQuery() {
  const searchInp = document.getElementById('omniSearchInput');
  const clearBtn = document.getElementById('omniSearchClearBtn');
  if (!searchInp) return '';
  const rawVal = String(searchInp.value || '').trim();
  if (rawVal.toLowerCase().includes('superadmin') || (rawVal.includes('@') && rawVal.includes('.com') && !window._userExplicitTypedSearch)) {
    searchInp.value = '';
  }
  if (!searchInp._hasUserTypeListener) {
    searchInp._hasUserTypeListener = true;
    searchInp.addEventListener('input', function() {
      window._userExplicitTypedSearch = true;
    });
  }
  const query = searchInp.value ? String(searchInp.value).toLowerCase().trim() : '';
  if (clearBtn) {
    clearBtn.style.display = query ? 'flex' : 'none';
  }
  return query;
}

function normalizeOmniSearchDigits(raw) {
  const digits = String(raw || '').replace(/\D/g, '');
  if (!digits) return '';
  return digits.startsWith('0') ? ('62' + digits.slice(1)) : digits;
}

function picMatchesOmniSearch(pic, query, queryDigits) {
  if (!query) return true;
  const picNameLower = String(pic.picName || '').toLowerCase();
  const picWALower = String(pic.picWA || '').toLowerCase();
  const cabangLower = String(pic.cabang || '').toLowerCase();
  const snippetLower = String(pic.latestSnippet || '').toLowerCase();

  if (
    picNameLower.includes(query) ||
    picWALower.includes(query) ||
    cabangLower.includes(query) ||
    snippetLower.includes(query)
  ) {
    return true;
  }

  if (queryDigits && queryDigits.length >= 3) {
    const picDigits = normalizeOmniSearchDigits(pic.picWA || pic.key);
    if (picDigits.includes(queryDigits)) return true;
  }

  const keeps = pic.keeps || [];
  for (let i = 0; i < keeps.length; i++) {
    const k = keeps[i];
    if (
      String(k.customerName || '').toLowerCase().includes(query) ||
      String(k.barang || '').toLowerCase().includes(query) ||
      String(k.customerWA || '').includes(query) ||
      (queryDigits && queryDigits.length >= 3 && normalizeOmniSearchDigits(k.customerWA || '').includes(queryDigits)) ||
      (k.feedback && String(k.feedback).toLowerCase().includes(query))
    ) {
      return true;
    }
  }

  // Pencarian isi pesan chat secara lazy-cached (cepat saat user mengetik kata kedua/ketiga)
  if (pic._msgSearchText === undefined) {
    const msgs = pic.messages || [];
    const parts = [];
    for (let i = 0; i < msgs.length; i++) {
      const txt = msgs[i].text || msgs[i].message || '';
      if (txt) parts.push(String(txt).toLowerCase());
    }
    pic._msgSearchText = parts.join(' ');
  }
  return pic._msgSearchText.includes(query);
}

function updateOmniFolderBadgesAndBranches(allChats, syncBranchDropdown) {
  const bAll = document.getElementById('omniBadgeAll');
  if (bAll) bAll.innerText = allChats.length;
  const bAssigned = document.getElementById('omniBadgeAssigned');
  const bUnresponded = document.getElementById('omniBadgeUnresponded');
  const bResolved = document.getElementById('omniBadgeResolved');

  let unrespCount = 0;
  let assignedCount = 0;
  let resCount = 0;
  for (let i = 0; i < allChats.length; i++) {
    const p = allChats[i];
    if (p.isResolved) {
      resCount++;
    } else {
      assignedCount++;
      if (p.isUnresponded) unrespCount++;
    }
  }

  if (bAssigned) bAssigned.innerText = assignedCount;
  if (bUnresponded) bUnresponded.innerText = unrespCount;
  if (bResolved) bResolved.innerText = resCount;

  const branchSelect = document.getElementById('omniBranchFilterSelect');
  if (branchSelect && syncBranchDropdown) {
    const existingVal = branchSelect.value || 'ALL';
    const branchesSet = new Set();
    allChats.forEach(function(c) {
      if (c.cabang && c.cabang !== '-' && c.cabang !== 'undefined') {
        branchesSet.add(c.cabang.toUpperCase().trim());
      }
    });
    const sortedBranches = Array.from(branchesSet).sort();
    let branchOptionsMarkup = '<option value="ALL">🏢 Semua Cabang (' + sortedBranches.length + ' Cabang)</option>';
    sortedBranches.forEach(function(b) {
      branchOptionsMarkup += '<option value="' + b + '" ' + (b === existingVal ? 'selected' : '') + '>' + b + '</option>';
    });
    branchSelect.innerHTML = branchOptionsMarkup;
  }
}

function getFilteredOmniChats(allChats, query) {
  let filtered = allChats;
  if (currentOmniFolder === 'ASSIGNED') {
    filtered = filtered.filter(function(p) { return !p.isResolved; });
  } else if (currentOmniFolder === 'UNRESPONDED') {
    filtered = filtered.filter(function(p) { return p.isUnresponded && !p.isResolved; });
  } else if (currentOmniFolder === 'RESOLVED') {
    filtered = filtered.filter(function(p) { return p.isResolved; });
  }

  const branchSelect = document.getElementById('omniBranchFilterSelect');
  const curBranch = branchSelect ? branchSelect.value : '';
  if (curBranch && curBranch !== 'ALL') {
    filtered = filtered.filter(function(p) {
      return (p.cabang || '').toUpperCase().trim() === curBranch;
    });
  }

  if (query) {
    const queryDigits = normalizeOmniSearchDigits(query);
    filtered = filtered.filter(function(pic) {
      return picMatchesOmniSearch(pic, query, queryDigits);
    });
  }

  filtered = filtered.slice().sort(function(a, b) {
    return (b.latestEpochMs || 0) - (a.latestEpochMs || 0);
  });

  return filtered;
}

function renderOmniChatListDom(filtered, query) {
  const countEl = document.getElementById('omniChatListTotalCount');
  if (countEl) countEl.innerText = filtered.length + ' chat';

  const listContainer = document.getElementById('omniChatListContainer');
  if (!listContainer) return;

  if (!listContainer._hasOmniScrollLoader) {
    listContainer._hasOmniScrollLoader = true;
    listContainer.addEventListener('scroll', function() {
      if (listContainer.scrollTop + listContainer.clientHeight >= listContainer.scrollHeight - 160) {
        const total = window._lastOmniFilteredCount || 0;
        const limit = window._omniVisibleChatLimit || 80;
        if (limit < total) {
          loadMoreOmniChats();
        }
      }
    }, { passive: true });
  }

  window._lastOmniFilteredCount = filtered.length;

  if (filtered.length === 0) {
    updateOmniBulkActionBar();
    const emptyMsg = query
      ? 'Tidak ada percakapan yang cocok dengan "<strong class="text-slate-700">' + escapeHtml(query) + '</strong>".<br><span style="font-size:0.72rem; color:#94a3b8;">Coba cari berdasarkan nama PIC, nomor WA, nama customer, barang, atau isi pesan.</span>'
      : 'Tidak ada percakapan pada folder ini.<br><span style="font-size:0.72rem; color:#94a3b8;">Chat dari PIC FU WhatsApp akan otomatis masuk ke sini tanpa grup.</span>';
    listContainer.innerHTML = '<div style="padding: 36px 18px; text-align: center; color: #64748b; font-size: 0.78rem; line-height: 1.5;">' + emptyMsg + '</div>';
    return;
  }

  const limit = window._omniVisibleChatLimit || 80;
  const visibleSlice = filtered.slice(0, limit);
  const remaining = filtered.length - visibleSlice.length;

  let html = visibleSlice.map(function(pic) {
    const isSelected = pic.key === selectedOmniPicKey;
    const isChecked = Boolean(window.selectedOmniChatKeys && (window.selectedOmniChatKeys[pic.key] || (pic.picWA && window.selectedOmniChatKeys[pic.picWA])));
    const botAvatar = getOmniAvatarHtml(pic.picWA || pic.key, 36);
    const isOnline = isOmniContactOnline(pic.picWA || pic.key);
    let timeDisplay = '';
    if (pic.latestTimestamp) {
      const parts = pic.latestTimestamp.split(' ');
      timeDisplay = parts[1] ? parts[1].slice(0, 5) : parts[0];
    }

    return '<div class="omni-chat-card ' + (isSelected ? 'active' : '') + '" onclick="selectOmniPic(\'' + pic.key + '\')">' +
      '<div class="omni-card-check-wrap" onclick="event.stopPropagation();" style="margin-top:7px; display:flex; align-items:center; justify-content:center; shrink:0;">' +
        '<input type="checkbox" class="omni-card-check omni-chat-item-checkbox" data-key="' + escapeHtml(pic.key) + '" ' + (isChecked ? 'checked' : '') + ' onchange="toggleSelectOmniChat(\'' + escapeHtml(pic.key) + '\', this.checked)">' +
      '</div>' +
      '<div class="omni-card-avatar-wrap">' +
        '<div class="omni-avatar-circle">' + botAvatar + '</div>' +
        '<span class="omni-badge-wa-dot ' + (isOnline ? 'online' : 'offline') + '" title="' + (isOnline ? 'Online' : 'Offline') + '"></span>' +
      '</div>' +
      '<div class="omni-card-body">' +
        '<div class="omni-card-top-row">' +
          '<div style="display:flex; align-items:center; gap:5px; min-width:0; flex:1; overflow:hidden;">' +
            '<span class="omni-card-name" title="' + escapeHtml(pic.picName) + '">' + escapeHtml(pic.picName) + '</span>' +
            (pic.isOutbound ? '<span class="omni-badge-outbound">OUTBOUND</span>' : '') +
          '</div>' +
          '<span class="omni-card-time">' + timeDisplay + '</span>' +
        '</div>' +
        '<div class="omni-card-snippet" title="' + escapeHtml(pic.latestSnippet) + '">' + (pic.lastStatusTick ? pic.lastStatusTick + ' ' : '') + escapeHtml(pic.latestSnippet) + '</div>' +
        '<div class="omni-card-bottom-row">' +
          '<div style="display:flex; align-items:center; gap:6px; min-width:0; overflow:hidden;">' +
            '<span class="omni-channel-tag">' + (pic.cabang && pic.cabang !== '-' ? escapeHtml(pic.cabang) + ' &middot; ' : '') + formatWhatsAppPhoneDisplay(pic.picWA || pic.key) + '</span>' +
            renderOmniOnlineBadge(isOnline) +
          '</div>' +
          '<div class="omni-card-badges-right">' +
            (pic.unreadCount > 0 && !isSelected
              ? '<span class="omni-unread-badge" title="' + pic.unreadCount + ' pesan belum dibaca">' + (pic.unreadCount > 99 ? '99+' : pic.unreadCount) + '</span>'
              : (pic.isResolved
                  ? '<span class="omni-status-tag-assigned" style="color: #059669; font-weight:700;">Resolved</span>'
                  : '')
            ) +
          '</div>' +
        '</div>' +
      '</div>' +
    '</div>';
  }).join('');

  if (remaining > 0) {
    html += '<div style="padding:10px 12px; text-align:center;">' +
      '<button type="button" onclick="loadMoreOmniChats()" class="w-full py-1.5 px-3 text-[11px] font-bold rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-600 transition cursor-pointer">' +
        'Muat lebih banyak (' + remaining + ' chat lagi)' +
      '</button>' +
    '</div>';
  }

  listContainer.innerHTML = html;
  updateOmniBulkActionBar();
}

function loadMoreOmniChats() {
  window._omniVisibleChatLimit = (window._omniVisibleChatLimit || 80) + 80;
  renderOmniInboxSidebar();
}
window.loadMoreOmniChats = loadMoreOmniChats;

function renderOmniInboxSidebar() {
  const allChats = getOmniPicChats();
  updateOmniFolderBadgesAndBranches(allChats, false);
  const query = getSanitizedOmniSearchQuery();
  const filtered = getFilteredOmniChats(allChats, query);
  renderOmniChatListDom(filtered, query);
}
window.renderOmniInboxSidebar = renderOmniInboxSidebar;

function renderOmniInboxModule() {
  if (isRenderingOmniInbox) return;
  isRenderingOmniInbox = true;
  try {
    updateOmniGatewayDisplay(currentActiveGatewayPhone);
    fetchOmniResolvedStatuses();
    startWatzapPolling();
    const allChats = getOmniPicChats();

    // Auto-sinkronisasi awal dari WAHA VPS jika data lokal masih kosong
    if (!window._hasAutoSyncedWaha && allChats.length === 0) {
      window._hasAutoSyncedWaha = true;
      setTimeout(function() {
        syncOmniChatsFromWhatsApp(false);
      }, 50);
    }

    updateOmniFolderBadgesAndBranches(allChats, true);
    const query = getSanitizedOmniSearchQuery();
    const filtered = getFilteredOmniChats(allChats, query);
    renderOmniChatListDom(filtered, query);

    if (filtered.length === 0) {
      const chatView = document.getElementById('omniChatViewContainer');
      const detailsView = document.getElementById('omniDetailsPanelContainer');
      if (chatView && !selectedOmniPicKey) {
        chatView.innerHTML = renderOmniEmptyState();
      }
      if (detailsView && !selectedOmniPicKey) {
        detailsView.innerHTML = '';
      }
      return;
    }

    if (selectedOmniPicKey) {
      const isSelectedInFiltered = filtered.some(function(p) {
        return p.key === selectedOmniPicKey || normalizeWhatsAppPhone(p.picWA) === selectedOmniPicKey || (p.key && p.key.endsWith(selectedOmniPicKey.slice(-9)));
      });
      if (isSelectedInFiltered) {
        const currentPic = filtered.find(function(p) {
          return p.key === selectedOmniPicKey || normalizeWhatsAppPhone(p.picWA) === selectedOmniPicKey || (p.key && p.key.endsWith(selectedOmniPicKey.slice(-9)));
        });
        renderOmniActiveChat(currentPic);
        renderOmniKeepPanel(currentPic);
      } else if (filtered.length > 0 && !query) {
        selectOmniPic(filtered[0].key);
      } else if (!query) {
        selectedOmniPicKey = null;
        const chatView = document.getElementById('omniChatViewContainer');
        const detailsView = document.getElementById('omniDetailsPanelContainer');
        if (chatView) chatView.innerHTML = renderOmniEmptyState();
        if (detailsView) detailsView.innerHTML = '';
      }
    } else if (filtered.length > 0 && !query) {
      selectOmniPic(filtered[0].key);
    }
  } finally {
    isRenderingOmniInbox = false;
  }
}

function selectOmniPic(key) {
  const normKey = normalizeWhatsAppPhone(key) || key;
  selectedOmniPicKey = normKey;
  
  // Tandai sudah dibaca dan hilangkan bubble unread secara instan
  markOmniChatAsRead(normKey);
  subscribeOmniPresence(normKey);

  const allPics = getOmniPicChats();
  let pic = allPics.find(function(p) {
    return p.key === normKey || normalizeWhatsAppPhone(p.picWA) === normKey || (p.key && p.key.endsWith(normKey.slice(-9)));
  });
  
  if (!pic) {
    const matched = matchPicFromMasterData(normKey, 'PIC ' + normKey, '-');
    const keepsMap = getIndexedOmniKeeps();
    const last9 = normKey.slice(-9);
    const keeps = keepsMap[normKey] || (last9.length >= 9 ? keepsMap[last9] : []) || [];
    pic = {
      key: normKey,
      picName: matched.picName,
      picWA: normKey,
      cabang: matched.cabang || '-',
      keeps: keeps,
      pendingCount: keeps.filter(function(k) { return k.isPending; }).length,
      resolvedCount: keeps.filter(function(k) { return !k.isPending; }).length,
      isResolved: false,
      isUnresponded: false,
      unreadCount: 0
    };
  }

  // Highlight kartu aktif dan hilangkan badge unread di kartu yang dibuka
  const cards = document.querySelectorAll('.omni-chat-card');
  cards.forEach(function(c) {
    const oc = c.getAttribute('onclick') || '';
    if (oc.includes(normKey)) {
      c.classList.add('active');
      const badge = c.querySelector('.omni-unread-badge');
      if (badge) badge.remove();
    } else {
      c.classList.remove('active');
    }
  });

  updateOmniUnreadCounter();
  renderOmniActiveChat(pic);
  renderOmniKeepPanel(pic);
}

function generateWhatsAppBotMessage(k, picName) {
  if (!k) return '';
  return 'halo kak ' + (picName || 'PIC') + ' mimin mau follow-up update progress dari format keep berikut ya^^\n\n' +
    'tanggal keep: ' + (k.timestamp || '-') + '\n' +
    'nama customer: ' + (k.customerName || '-') + '\n' +
    'nomor whatsapp: ' + (k.customerWA || '-') + '\n' +
    'barang: ' + (k.barang || '-') + '\n' +
    'catatan: ' + (k.catatan || '-') + '\n' +
    'remarks: ' + (k.remarks || '-') + '\n\n' +
    'silakan bantu screenshot chatnya + infoin ke kami sudah sampai mana progressnya ya ^^ jangan lupa follow up kembali customernya jika ghosting agar peluang closing meningkat ya 👍';
}

function formatOmniDateDivider(timestamp) {
  const pad = (n) => String(n).padStart(2, '0');
  const now = new Date();
  const defaultToday = `Today, ${pad(now.getDate())}/${pad(now.getMonth() + 1)}/${now.getFullYear()}`;
  if (!timestamp) return defaultToday;

  const epoch = parseOmniTimestamp(timestamp);
  const msgDate = new Date(epoch);
  if (isNaN(msgDate.getTime())) return defaultToday;

  const today = new Date();
  const yesterday = new Date();
  yesterday.setDate(today.getDate() - 1);

  const dateStr = `${pad(msgDate.getDate())}/${pad(msgDate.getMonth() + 1)}/${msgDate.getFullYear()}`;

  const isToday = msgDate.getFullYear() === today.getFullYear() &&
                  msgDate.getMonth() === today.getMonth() &&
                  msgDate.getDate() === today.getDate();
  if (isToday) {
    return `Today, ${dateStr}`;
  }

  const isYesterday = msgDate.getFullYear() === yesterday.getFullYear() &&
                      msgDate.getMonth() === yesterday.getMonth() &&
                      msgDate.getDate() === yesterday.getDate();
  if (isYesterday) {
    return `Kemarin, ${dateStr}`;
  }

  return dateStr;
}

function formatOmniWhatsAppMessage(rawText) {
  if (!rawText) return '';
  let text = String(rawText);

  // 1. Sisipkan newline jika ada label template keep yang terhimpit tanpa enter
  text = text.replace(/([^\n\r])\s*(tanggal\s*keep|nama\s*customer|nomor\s*whatsapp|nomor\s*wa|barang\s*keep|barang|catatan|remaks|remarks|cabang|customer|handover|pesan\s*terakhir):/gi, '$1\n$2:');

  // 2. Escape HTML untuk mencegah XSS
  let escaped = escapeHtml(text);

  // 3. Monospace code block ```code```
  escaped = escaped.replace(/```([\s\S]*?)```/g, function(match, code) {
    return '<pre style="background:rgba(0,0,0,0.06); padding:6px 10px; border-radius:6px; font-family:monospace; font-size:0.85em; margin:4px 0;"><code>' + code.trim() + '</code></pre>';
  });

  // 4. Inline code `code`
  escaped = escaped.replace(/`([^`\n]+)`/g, '<code style="background:rgba(0,0,0,0.06); padding:2px 4px; border-radius:4px; font-family:monospace; font-size:0.9em;">$1</code>');

  // 5. WhatsApp Bold: *text* (Toleran terhadap emoji, spasi, dan tanda baca seperti WhatsApp resmi)
  escaped = escaped.replace(/\*([^*\r\n]+?)\*/g, '<strong style="font-weight:700; color:inherit;">$1</strong>');

  // 6. WhatsApp Italic: _text_
  escaped = escaped.replace(/_([^_\r\n]+?)_/g, '<em style="font-style:italic;">$1</em>');

  // 7. WhatsApp Strikethrough: ~text~
  escaped = escaped.replace(/~([^~\r\n]+?)~/g, '<del style="text-decoration:line-through; opacity:0.8;">$1</del>');

  // 8. Auto-link URLs
  escaped = escaped.replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener noreferrer" style="color:#0284c7; text-decoration:underline; font-weight:600;">$1</a>');

  // 9. Format label field agar tampak tebal & terstruktur rapi
  escaped = escaped.replace(/(^|\n|\r)(tanggal\s*keep|nama\s*customer|nomor\s*whatsapp|nomor\s*wa|barang\s*keep|barang|catatan|remaks|remarks|cabang|customer|handover|pesan\s*terakhir):\s*/gi, function(match, prefix, label) {
    return prefix + '<span style="font-weight:700; color:#0f172a;">' + label.toUpperCase() + ':</span> ';
  });

  return escaped;
}

function renderOmniMessageStatusTick(status, isSidebar) {
  status = String(status || '').toLowerCase().trim();
  const tickSize = isSidebar ? 14 : 16;
  const singleTickSize = isSidebar ? 13 : 14;
  const clockSize = isSidebar ? 11 : 12;

  // 1. Centang 2 Biru: Dibaca penerima (Read / Played)
  if (status === 'read' || status === 'played' || status === '4' || status === '5') {
    return '<svg width="' + tickSize + '" height="' + tickSize + '" viewBox="0 0 24 24" fill="none" stroke="#53bdeb" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" style="display:inline; vertical-align:middle; margin-right:2px;" title="Dibaca Penerima (Centang 2 Biru)"><polyline points="20 6 9 17 4 12"/><polyline points="20 12 13 19"/></svg>';
  }

  // 2. Centang 2 Abu-Abu: Tersampaikan ke HP penerima (Delivered)
  if (status === 'delivered' || status === 'd' || status === '3') {
    return '<svg width="' + tickSize + '" height="' + tickSize + '" viewBox="0 0 24 24" fill="none" stroke="#8696a0" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" style="display:inline; vertical-align:middle; margin-right:2px;" title="Tersampaikan ke Penerima (Centang 2 Abu)"><polyline points="20 6 9 17 4 12"/><polyline points="20 12 13 19"/></svg>';
  }

  // 3. Jam Pengiriman: HANYA jika status pesan secara eksplisit masih 'sending' atau 'pending'
  if (status === 'sending' || status === 'pending') {
    return '<svg width="' + clockSize + '" height="' + clockSize + '" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:inline; vertical-align:middle; margin-right:2px;" title="Sedang Mengirim..."><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>';
  }

  // 4. Ikon Gagal Kirim
  if (status === 'failed' || status === 'error') {
    return '<svg width="' + clockSize + '" height="' + clockSize + '" viewBox="0 0 24 24" fill="none" stroke="#ef4444" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="display:inline; vertical-align:middle; margin-right:2px;" title="Gagal Terkirim"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';
  }

  // 5. Default untuk semua pesan terkirim / pesan histori lama (Centang 1 Abu-Abu: Sent / Server ACK)
  return '<svg width="' + singleTickSize + '" height="' + singleTickSize + '" viewBox="0 0 24 24" fill="none" stroke="#8696a0" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" style="display:inline; vertical-align:middle; margin-right:2px;" title="Terkirim ke Server WhatsApp (Centang 1 Abu)"><polyline points="20 6 9 17 4 12"/></svg>';
}

function resolveOmniMessageEffectiveStatus(msg, threadMsgs, picKey) {
  if (!msg) return 'sent';
  const curStatus = String(msg.status || '').toLowerCase().trim();

  // 1. Jika sudah bertanda 'read' atau 'played', langsung pertahankan Centang 2 Biru
  if (curStatus === 'read' || curStatus === 'played' || curStatus === '4' || curStatus === '5') {
    return 'read';
  }

  const msgTs = parseOmniTimestamp(msg.timestamp);

  // 2. SMART READ INFERENCE:
  // Cek apakah di thread ini kontak PIC sudah membalas chat setelah (atau bersamaan) dengan pesan keluar ini
  if (Array.isArray(threadMsgs) && threadMsgs.length > 0) {
    const hasIncomingAfter = threadMsgs.some(function(m) {
      if (m.sender === 'ADMIN' || m.sender === 'admin' || m.fromMe) return false;
      const inTs = parseOmniTimestamp(m.timestamp);
      // Ada pesan masuk dari kontak setelah pesan keluar ini
      return inTs >= (msgTs - 1000);
    });
    if (hasIncomingAfter) {
      return 'read';
    }
  }

  // 3. Jika status eksplisit delivered dari socket
  if (curStatus === 'delivered' || curStatus === 'd' || curStatus === '3') {
    return 'delivered';
  }

  // 4. Jika baru dikirim dan status eksplisit sending/pending (dalam 25 detik)
  if (curStatus === 'sending' || curStatus === 'pending') {
    const ageMs = Date.now() - msgTs;
    if (ageMs < 25000) {
      return 'sending';
    }
  }

  // 5. SMART DELIVERY INFERENCE:
  // Jika kontak sedang Online ATAU pesan sudah terkirim lebih dari 45 detik lalu,
  // pesan di WhatsApp sudah tersampaikan ke device penerima (Centang 2 Abu-Abu)
  const isOnline = isOmniContactOnline(picKey || msg.phone);
  const msgAge = Date.now() - msgTs;
  if (isOnline || msgAge > 45000) {
    return 'delivered';
  }

  // 6. Pesan yang baru saja dikirim ke server (di bawah 45 detik) dan kontak sedang offline
  return 'sent';
}

window.omniOnlineUsersMap = {};

function isOmniContactOnline(phoneOrKey) {
  if (!phoneOrKey) return false;
  const clean = (typeof normalizeWhatsAppPhone === 'function' ? normalizeWhatsAppPhone(phoneOrKey) : String(phoneOrKey)).replace(/\D/g, '');
  if (!clean) return false;
  if (window.omniOnlineUsersMap[clean]) return true;
  if (window.omniOnlineUsersMap[phoneOrKey]) return true;
  const d8 = clean.slice(-8);
  for (const k in window.omniOnlineUsersMap) {
    if (!window.omniOnlineUsersMap[k]) continue;
    const ck = String(k).replace(/\D/g, '');
    if (ck.endsWith(d8) || d8.endsWith(ck.slice(-8))) {
      return true;
    }
  }
  return false;
}

function renderOmniOnlineBadge(isOnline) {
  if (isOnline) {
    return '<span class="omni-status-pill online" title="Kontak sedang Online"><span class="omni-status-pill-dot"></span>Online</span>';
  }
  return '<span class="omni-status-pill offline" title="Kontak sedang Offline"><span class="omni-status-pill-dot"></span>Offline</span>';
}

window.omniLoadedFullHistoryMap = window.omniLoadedFullHistoryMap || {};

function loadOmniFullChatHistory(picKey) {
  if (!picKey) return;
  window.omniLoadedFullHistoryMap[picKey] = true;
  const stream = document.getElementById('omniMessagesStream');
  const prevScrollHeight = stream ? stream.scrollHeight : 0;
  const prevScrollTop = stream ? stream.scrollTop : 0;

  const allPics = typeof getOmniPicChats === 'function' ? getOmniPicChats() : [];
  const curPic = allPics.find(function(p) { return p.key === picKey; });
  if (curPic) {
    renderOmniActiveChat(curPic);
    const newStream = document.getElementById('omniMessagesStream');
    if (newStream && prevScrollHeight > 0) {
      newStream.scrollTop = (newStream.scrollHeight - prevScrollHeight) + prevScrollTop;
    }
  }
}
window.loadOmniFullChatHistory = loadOmniFullChatHistory;

function renderOmniActiveChat(pic) {
  const container = document.getElementById('omniChatViewContainer');
  if (!container) return;

  const initial = (pic.picName || 'P').charAt(0).toUpperCase();
  const cleanWA = pic.picWA;
  const threads = getOmniThreads();
  const customMessages = threads[pic.key] || threads[cleanWA] || threads[normalizeWhatsAppPhone(cleanWA)] || [];

  // Sort messages chronologically: Pesan paling lama di atas, pesan terbaru di paling bawah
  const sortedMessages = (customMessages || []).slice().sort(function(a, b) {
    return parseOmniTimestamp(a.timestamp) - parseOmniTimestamp(b.timestamp);
  });

  // Deduplikasi pesan agar tidak muncul ganda (2x) jika ada duplikat di localStorage/polling
  const seenMsgKeys = new Set();
  const dedupedMessages = [];
  sortedMessages.forEach(function(m) {
    const mText = (m.text || m.message || '').trim();
    const mSender = m.sender || 'PIC';
    const mTs = parseOmniTimestamp(m.timestamp);
    const roundTs = Math.round(mTs / 25000); // 25s bucket
    const dedupeKey = mSender + '_' + mText + '_' + roundTs;
    const msgId = m.id || m.messageId;
    if (msgId && seenMsgKeys.has('id_' + msgId)) return;
    if (dedupeKey && mText && seenMsgKeys.has(dedupeKey)) return;
    if (msgId) seenMsgKeys.add('id_' + msgId);
    if (dedupeKey && mText) seenMsgKeys.add(dedupeKey);
    dedupedMessages.push(m);
  });
  window.currentOmniChatMessages = dedupedMessages;

  // OPTIMASI PERFORMA ROOMCHAT: HANYA MUAT 2 HARI TERAKHIR SECARA DEFAULT
  const isFullHistoryLoaded = !!(window.omniLoadedFullHistoryMap && window.omniLoadedFullHistoryMap[pic.key]);

  // Hitung batas 2 hari yang lalu (H-2 jam 00:00:00)
  const dCutoff = new Date();
  dCutoff.setDate(dCutoff.getDate() - 2);
  dCutoff.setHours(0, 0, 0, 0);
  const twoDaysAgoCutoff = dCutoff.getTime();

  let olderMessages = [];
  let visibleMessages = [];

  if (isFullHistoryLoaded) {
    visibleMessages = dedupedMessages;
  } else {
    dedupedMessages.forEach(function(m) {
      const ts = parseOmniTimestamp(m.timestamp);
      if (ts < twoDaysAgoCutoff) {
        olderMessages.push(m);
      } else {
        visibleMessages.push(m);
      }
    });

    // Jika seluruh pesan lebih lama dari 2 hari (obrolan tidak aktif), tampilkan 15 pesan terakhir sebagai konteks awal
    if (visibleMessages.length === 0 && olderMessages.length > 0) {
      const keepContextCount = Math.min(15, olderMessages.length);
      visibleMessages = olderMessages.slice(-keepContextCount);
      olderMessages = olderMessages.slice(0, olderMessages.length - keepContextCount);
    }
  }

  let lastDateGroup = null;
  const messagesRendered = [];

  // Jika ada riwayat terdahulu yang disembunyikan (> 2 hari), sediakan tombol muat riwayat
  if (olderMessages.length > 0) {
    messagesRendered.push(
      '<div class="omni-load-older-container" id="omniLoadOlderContainer">' +
        '<button type="button" class="omni-load-older-btn" onclick="loadOmniFullChatHistory(\'' + escapeHtml(pic.key).replace(/'/g, "\\'") + '\')">' +
          '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" style="display:inline-block; vertical-align:middle; margin-right:4px;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>' +
          '<span>Muat Riwayat Chat Sebelumnya (' + olderMessages.length + ' pesan terdahulu)</span>' +
        '</button>' +
      '</div>'
    );
  }

  visibleMessages.forEach(function(msg, idx) {
    const fullIdx = dedupedMessages.indexOf(msg);
    const targetIdx = fullIdx >= 0 ? fullIdx : idx;
    const msgTs = parseOmniTimestamp(msg.timestamp);
    const d = new Date(msgTs);
    const dateKey = !isNaN(d.getTime()) ? `${d.getFullYear()}-${d.getMonth() + 1}-${d.getDate()}` : 'today';
    if (dateKey !== lastDateGroup) {
      lastDateGroup = dateKey;
      const dateLabel = formatOmniDateDivider(msgTs);
      messagesRendered.push(
        '<div class="omni-date-divider">' +
          '<span class="omni-date-pill">' + escapeHtml(dateLabel) + '</span>' +
        '</div>'
      );
    }

    if (msg.sender === 'SYSTEM') {
      messagesRendered.push(
        '<div style="display:flex; justify-content:center; margin: 10px 0;">' +
          '<span style="background: #f1f5f9; border: 1px solid #e2e8f0; color: #475569; font-size: 0.70rem; font-weight: 600; padding: 4px 12px; border-radius: 12px; text-align: center;">' +
            escapeHtml(msg.text) +
          '</span>' +
        '</div>'
      );
      return;
    }

    const isOutgoing = msg.sender === 'ADMIN';
    const timeStr = !isNaN(d.getTime()) ? d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '';
    const msgDomId = String(msg.id || msg.messageId || ('msg_' + (msg.timestamp || Math.random().toString(36).slice(2))));
    const effStatus = isOutgoing ? resolveOmniMessageEffectiveStatus(msg, dedupedMessages, cleanWA || pic.key) : 'sent';
    const tickMarkup = isOutgoing ? (
      '<span class="omni-msg-status-tick" id="tick_' + escapeHtml(msgDomId) + '">' +
        renderOmniMessageStatusTick(effStatus, false) +
      '</span>'
    ) : '';

    let replyToObj = resolveOmniReplyDisplay(normalizeOmniReplyTo(msg), dedupedMessages);
    let displayText = msg.text || '';
    if (displayText.startsWith('>')) {
      const parsed = parseQuotedFromText(displayText);
      if (parsed.cleanText) {
        displayText = parsed.cleanText;
        if (!replyToObj && parsed.replyTo) {
          replyToObj = parsed.replyTo;
        }
      }
    }

    const msgId = String(msg.id || msg.messageId || ('msg_' + (msg.timestamp || Math.random().toString(36).slice(2))));
    const safeMsgId = escapeHtml(msgId).replace(/'/g, "\\'");

    const quotedBlock = buildOmniQuotedBlockHtml(replyToObj, targetIdx);

    const mediaRawUrl = msg.mediaUrl || msg.image || '';
    const isSticker = (msg.mediaType === 'sticker' || msg.messageType === 'sticker');
    const isDoc = (!isSticker && (msg.mediaType === 'document' || msg.messageType === 'document' || (mediaRawUrl && !mediaRawUrl.match(/\.(jpe?g|png|webp|gif)/i) && (msg.filename || mediaRawUrl.includes('.txt') || mediaRawUrl.includes('.pdf') || mediaRawUrl.includes('.doc') || mediaRawUrl.includes('.xls')))));
    const hasImage = Boolean(mediaRawUrl && !isDoc);
    let mediaMarkup = '';
    if (hasImage) {
      const safeMediaSrc = escapeHtml(mediaRawUrl);
      const imgStyle = isSticker ? ' style="max-width:140px; max-height:140px; background:transparent; border:none;"' : '';
      mediaMarkup = (
        '<div class="omni-bubble-media" onclick="openOmniImageModal(\'' + safeMediaSrc + '\')">' +
          '<img src="' + safeMediaSrc + '" alt="' + (isSticker ? 'Sticker' : 'WhatsApp Image') + '" class="omni-chat-image" loading="lazy"' + imgStyle + ' onerror="this.outerHTML=\'<div class=\\\'omni-bubble-media-placeholder\\\'><span>📷 Media tidak tersedia</span></div>\'">' +
        '</div>'
      );
    } else if (isDoc) {
      const docName = msg.filename || 'Dokumen WhatsApp';
      mediaMarkup = (
        '<div class="omni-bubble-document" style="display:flex; align-items:center; gap:8px; padding:7px 10px; background:rgba(0,0,0,0.05); border:1px solid rgba(0,0,0,0.06); border-radius:6px; margin:4px 0; max-width:260px;">' +
          '<span style="font-size:1.4rem; line-height:1;">📄</span>' +
          '<div style="flex:1; min-width:0;">' +
            '<div style="font-weight:600; font-size:0.75rem; color:#0f172a; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="' + escapeHtml(docName) + '">' + escapeHtml(docName) + '</div>' +
            '<div style="font-size:0.65rem; color:#64748b;">Dokumen WhatsApp</div>' +
          '</div>' +
          '<a href="' + escapeHtml(mediaRawUrl) + '" target="_blank" download="' + escapeHtml(docName) + '" style="display:inline-flex; align-items:center; justify-content:center; width:26px; height:26px; border-radius:6px; background:#0284c7; color:#fff; text-decoration:none;" title="Unduh / Buka Dokumen">' +
            '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>' +
          '</a>' +
        '</div>'
      );
    } else if (msg.messageType === 'image') {
      mediaMarkup = (
        '<div class="omni-bubble-media-placeholder">' +
          '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>' +
          '<span>📷 Foto / Gambar WhatsApp</span>' +
        '</div>'
      );
    }

    const senderDisplayName = isOutgoing ? 'Admin (Anda)' : escapeHtml(pic.picName || 'PIC');
    const safeText = escapeHtml(displayText || msg.text || '').replace(/'/g, "\\'").replace(/"/g, '&quot;');
    const safeSender = escapeHtml(senderDisplayName).replace(/'/g, "\\'");
    const replyBtn = '<button type="button" class="omni-btn-bubble-reply" onclick="startOmniQuotedReply(\'' + safeMsgId + '\', \'' + safeText + '\', \'' + safeSender + '\')" title="Balas pesan ini"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 14 4 9 9 4"/><path d="M20 20v-7a4 4 0 0 0-4-4H4"/></svg></button>';

    let cleanTextRender = displayText;
    if (hasImage && (cleanTextRender === '[Foto/Gambar]' || cleanTextRender === '[Pesan Masuk]' || cleanTextRender === '[Image]' || cleanTextRender === '[Sticker]' || cleanTextRender === '[image]' || cleanTextRender === '[sticker]')) {
      cleanTextRender = '';
    }
    const textHtml = cleanTextRender ? ('<div style="white-space:pre-wrap; word-break:break-word;' + (hasImage ? ' margin-top:6px;' : '') + '">' + formatOmniWhatsAppMessage(cleanTextRender) + '</div>') : '';

    const senderHeader = (!hasImage && !isOutgoing && pic.cabang && pic.cabang !== '-')
      ? ('<div class="omni-bubble-sender">' + senderDisplayName + '</div>')
      : '';

    messagesRendered.push(
      '<div class="omni-msg-row ' + (isOutgoing ? 'omni-msg-outgoing' : 'omni-msg-incoming') + '" id="omniMsg_' + safeMsgId + '" data-msg-id="' + safeMsgId + '">' +
        replyBtn +
        '<div class="omni-bubble ' + (isOutgoing ? 'omni-bubble-outgoing' : 'omni-bubble-incoming') + (hasImage ? ' has-media' : '') + '">' +
          senderHeader +
          quotedBlock +
          mediaMarkup +
          textHtml +
          '<span class="omni-bubble-time">' + timeStr + tickMarkup + '</span>' +
        '</div>' +
      '</div>'
    );
  });

  if (messagesRendered.length === 0) {
    messagesRendered.push(
      '<div class="omni-date-divider">' +
        '<span class="omni-date-pill">' + formatOmniDateDivider(Date.now()) + '</span>' +
      '</div>' +
      '<div style="text-align:center; padding: 40px 16px; color:#94a3b8; font-size:0.75rem;">' +
        'Belum ada pesan percakapan dengan kontak ini.' +
      '</div>'
    );
  }

  const isOnline = isOmniContactOnline(pic.picWA || pic.key);
  container.innerHTML = '<div class="omni-chatview-header">' +
    '<div class="omni-header-contact">' +
      '<div class="omni-header-avatar" style="background:transparent; border:none; padding:0; cursor:pointer;" onclick="handleOmniAvatarClick(event, \'' + escapeHtml(pic.picWA || pic.key) + '\')" title="Klik untuk memperbesar foto profil">' +
        getOmniAvatarHtml(pic.picWA || pic.key, 38) +
        '<span class="omni-badge-wa-dot ' + (isOnline ? 'online' : 'offline') + '" title="' + (isOnline ? 'Online' : 'Offline') + '"></span>' +
      '</div>' +
      '<div class="omni-header-info">' +
        '<div class="omni-header-name">' +
          '<span>' + escapeHtml(pic.picName) + '</span>' +
          (pic.isOutbound ? '<span class="omni-badge-outbound" style="font-size:8.5px; padding:2px 6px;">OUTBOUND</span>' : '') +
          '<span class="omni-badge-fu-tag">' + escapeHtml(pic.cabang) + '</span>' +
        '</div>' +
        '<div class="omni-header-meta" id="omniHeaderMeta">' +
          '<span class="omni-dot-status ' + (isOnline ? 'online' : 'offline') + '"></span>' +
          '<span id="omniHeaderMetaText">' +
            '<strong style="color:' + (isOnline ? '#059669' : '#64748b') + ';">' + (isOnline ? 'Online' : 'Offline') + '</strong> &middot; WhatsApp Official &middot; ' + formatWhatsAppPhoneDisplay(pic.picWA || cleanWA) +
          '</span>' +
        '</div>' +
      '</div>' +
    '</div>' +
    '<div class="omni-header-actions" style="display: flex; align-items: center; gap: 8px;">' +
      '<button type="button" class="omni-btn-resolve ' + (pic.isResolved ? 'is-resolved' : '') + '" onclick="handleOmniResolveClick(\'' + pic.key + '\')" title="Selesaikan chat jika semua format keep tgl 3 ke atas sudah diisi">' +
        '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>' +
        '<span>' + (pic.isResolved ? '✓ Resolved' : 'Resolve Chat') + '</span>' +
      '</button>' +
    '</div>' +
  '</div>' +
  '<div class="omni-messages-stream" id="omniMessagesStream" style="flex: 1 1 0% !important; min-height: 0 !important; height: auto !important; overflow-y: auto !important;">' +
    messagesRendered.join('') +
  '</div>' +
  '<button type="button" id="omniNewMessagePill" class="omni-new-msg-pill" style="display:none;" onclick="scrollOmniStreamToBottom()">' +
    '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>' +
    '<span>Pesan Baru</span>' +
  '</button>' +
  '<div class="omni-chatview-footer-wa" style="flex: 0 0 auto !important; flex-grow: 0 !important; flex-shrink: 0 !important; height: auto !important; margin-top: auto !important; width: 100% !important;">' +
    '<div id="omniQuotedReplyBar" class="omni-quoted-reply-bar" style="display:none;">' +
      '<div class="omni-quoted-bar-left">' +
        '<div class="omni-quoted-reply-title">Membalas ke <span id="omniQuotedSenderName"></span></div>' +
        '<div class="omni-quoted-reply-snippet" id="omniQuotedSnippet"></div>' +
      '</div>' +
      '<button type="button" class="omni-quoted-close-btn" onclick="cancelOmniQuotedReply()">&times;</button>' +
    '</div>' +
    '<div id="omniAttachmentPreview" class="omni-attachment-preview-bar" style="display:none; align-items:center; gap:8px; padding:6px 12px; background:#ffffff; border:1px solid #e2e8f0; border-radius:8px; margin-bottom:6px; font-size:0.75rem;">' +
      '<span id="omniAttachmentIcon" style="font-size:1.1rem;">📎</span>' +
      '<span id="omniAttachmentName" class="omni-attachment-filename" style="font-weight:600; color:#1e293b; flex:1; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;"></span>' +
      '<button type="button" class="omni-attachment-remove-btn" onclick="removeOmniAttachment()" style="border:none; background:transparent; cursor:pointer; color:#ef4444; font-weight:700; font-size:1.1rem; line-height:1;" title="Hapus lampiran">&times;</button>' +
    '</div>' +
    '<div class="omni-wa-input-row">' +
      '<button type="button" class="omni-btn-wa-attach" title="Lampirkan File / Gambar" onclick="handleOmniAttachmentClick()">' +
        '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 5v14M5 12h14"/></svg>' +
      '</button>' +
      '<input type="file" id="omniFileInput" style="display:none;" onchange="handleOmniFileSelected(this)" accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.txt">' +
      '<div class="omni-wa-input-pill">' +
        '<textarea id="omniReplyInput" class="omni-textarea-wa" rows="1" placeholder="Ketik pesan" autocomplete="off" autocorrect="off" autocapitalize="sentences" spellcheck="false" data-lpignore="true" data-form-type="other" onkeydown="handleOmniInputKey(event)" oninput="handleOmniInputTyping(this)"></textarea>' +
      '</div>' +
      '<button type="button" id="omniBtnSend" class="omni-btn-wa-send" onclick="sendOmniReply()" title="Kirim pesan (Enter)">' +
        '<svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor">' +
          '<path d="M1.101 21.757 23.8 12.028 1.101 2.3l.011 7.912 13.623 1.816-13.623 1.817-.011 7.912z"></path>' +
        '</svg>' +
      '</button>' +
    '</div>' +
  '</div>';

  const stream = document.getElementById('omniMessagesStream');
  if (stream) {
    stream.scrollTop = stream.scrollHeight;
    stream.addEventListener('scroll', function() {
      const isNearBottom = (stream.scrollHeight - stream.scrollTop - stream.clientHeight) <= 80;
      if (isNearBottom) {
        const pill = document.getElementById('omniNewMessagePill');
        if (pill) pill.style.display = 'none';
      }
    });
  }
}

function scrollOmniStreamToBottom() {
  const stream = document.getElementById('omniMessagesStream');
  if (stream) {
    stream.scrollTo({ top: stream.scrollHeight, behavior: 'smooth' });
  }
  const pill = document.getElementById('omniNewMessagePill');
  if (pill) pill.style.display = 'none';
}

function insertQuickReply(type) {
  const inp = document.getElementById('omniReplyInput');
  if (!inp) return;
  let text = '';
  if (type === 'promo') {
    text = 'Halo Kak! Berikut update promo menarik hari ini:\n- Diskon cashback spesial\n- Free aksesoris original\n- Garansi resmi & bisa COD\nBisa kami bantu proseskan pesanannya sekarang kak? 🙏';
  } else if (type === 'katalog') {
    text = 'Halo Kak, untuk daftar harga dan katalog tipe gadget terbaru kami, silakan akses link resmi:\nhttps://gadgetmart.id/katalog\nAda seri yang paling diminati kak?';
  } else if (type === 'cicilan') {
    text = 'Halo Kak, untuk simulasi cicilan tanpa kartu kredit (Home Credit / Kredivo / Akulaku / Spaylater):\n- DP mulai 0%\n- Bunga promo ringan\n- Cukup KTP proses 15 menit langsung bawa pulang unit!\nMau kami bantu hitungkan rinciannya?';
  } else if (type === 'shopee') {
    text = 'Halo Kak, jika ingin transaksi lebih praktis dengan voucher gratis ongkir ekstra, kakak bisa checkout langsung di Shopee Official Store kami:\nhttps://shopee.co.id/gadgetmart_official\nKabari kami jika sudah checkout ya kak!';
  }
  if (text) {
    if (inp.value && inp.value.trim().length > 0) {
      inp.value += '\n\n' + text;
    } else {
      inp.value = text;
    }
    inp.focus();
    inp.style.height = 'auto';
    const newH = Math.min(Math.max(inp.scrollHeight, 24), 160);
    inp.style.height = newH + 'px';
    inp.style.overflowY = inp.scrollHeight > 160 ? 'auto' : 'hidden';
    const sendBtn = document.getElementById('omniBtnSend');
    if (sendBtn) sendBtn.classList.add('active');
  }
}

let isOmniTypingResizeScheduled = false;
function handleOmniInputTyping(el) {
  if (!el) el = document.getElementById('omniReplyInput');
  if (!el) return;

  // 1. Update Send Button Active state seketika (tanpa layout reflow)
  const sendBtn = document.getElementById('omniBtnSend');
  if (sendBtn) {
    const hasVal = el.value.trim().length > 0 || (typeof omniPendingFile !== 'undefined' && omniPendingFile);
    if (hasVal) {
      sendBtn.classList.add('active');
    } else {
      sendBtn.classList.remove('active');
    }
  }

  // 2. Smooth Auto-resize via RequestAnimationFrame (Anti-Lag, Zero Layout Thrashing)
  if (!isOmniTypingResizeScheduled) {
    isOmniTypingResizeScheduled = true;
    window.requestAnimationFrame(() => {
      isOmniTypingResizeScheduled = false;
      if (!el) return;
      el.style.height = 'auto';
      const scrollH = el.scrollHeight;
      const minHeight = 20;
      const maxHeight = 140;
      const targetH = Math.min(Math.max(scrollH, minHeight), maxHeight);
      el.style.height = targetH + 'px';
      el.style.overflowY = scrollH > maxHeight ? 'auto' : 'hidden';
    });
  }
}

function handleOmniAttachmentClick() {
  const input = document.getElementById('omniFileInput');
  if (input) {
    input.click();
  } else {
    alert('📎 Fitur Kirim Lampiran: Anda dapat melampirkan screenshot chat atau dokumen pendukung.');
  }
}

function handleOmniFileSelected(input) {
  if (!input || !input.files || input.files.length === 0) return;
  omniPendingFile = input.files[0];
  const previewWrap = document.getElementById('omniAttachmentPreview');
  const previewName = document.getElementById('omniAttachmentName');
  const previewIcon = document.getElementById('omniAttachmentIcon');
  const isImg = omniPendingFile.type && omniPendingFile.type.startsWith('image/');
  if (previewWrap) previewWrap.style.display = 'flex';
  if (previewName) previewName.innerText = omniPendingFile.name + ' (' + Math.round(omniPendingFile.size / 1024) + ' KB)';
  if (previewIcon) previewIcon.innerText = isImg ? '🖼️' : '📄';
  const sendBtn = document.getElementById('omniBtnSend');
  if (sendBtn) sendBtn.classList.add('active');
}

function removeOmniAttachment() {
  omniPendingFile = null;
  const input = document.getElementById('omniFileInput');
  if (input) input.value = '';
  const previewWrap = document.getElementById('omniAttachmentPreview');
  if (previewWrap) previewWrap.style.display = 'none';
}

function handleOmniResolveClick(picKey) {
  const allChats = getOmniPicChats();
  const pic = allChats.find(function(p) { return p.key === picKey; });
  if (!pic) return;

  if (pic.isResolved) {
    if (confirm('Percakapan ini sudah berstatus Resolved. Apakah Anda ingin membuka kembali (Unresolve) percakapan ini?')) {
      setOmniChatResolved(picKey, false);
      const threads = getOmniThreads();
      if (!threads[picKey]) threads[picKey] = [];
      threads[picKey].push({
        sender: 'SYSTEM',
        text: 'ℹ️ Percakapan dibuka kembali oleh Admin.',
        timestamp: Date.now()
      });
      saveOmniThreads(threads);
      if (typeof showSaveToast === 'function') {
        showSaveToast('Percakapan dibuka kembali.');
      }
      renderOmniInboxModule();
    }
    return;
  }

  // ATURAN USER: Hanya bisa diresolve jika format keep 2 hari terakhir sudah diinput status dan feedbacknya
  const keeps = pic.keeps || [];
  const eligibleKeeps = keeps.filter(function(k) { return isEligibleKeep(k.timestamp); });

  const uncompleted = eligibleKeeps.filter(function(k) {
    const st = (k.status || '').trim();
    const fb = (k.feedback || '').trim();
    return !st || st === 'BELUM DIINPUT' || !fb || fb === '-' || fb === '""';
  });

  if (uncompleted.length > 0) {
    alert('⚠️ PERCAKAPAN BELUM BISA DI-RESOLVE!\n\n' +
      'Masih ada ' + uncompleted.length + ' format keep (2 hari terakhir) yang belum diinput Status atau Feedback-nya:\n\n' +
      uncompleted.slice(0, 3).map(function(u) { return '• ' + u.customerName + ' (' + u.customerWA + ') - Status: ' + (u.status || 'Belum diinput'); }).join('\n') +
      (uncompleted.length > 3 ? '\n...dan ' + (uncompleted.length - 3) + ' lainnya' : '') +
      '\n\nHarap isi Status (Kolom V) dan Feedback Tim FU (Kolom W) pada panel sebelah kanan terlebih dahulu!');
    return;
  }

  setOmniChatResolved(picKey, true);
  const threads = getOmniThreads();
  if (!threads[picKey]) threads[picKey] = [];
  threads[picKey].push({
    sender: 'SYSTEM',
    text: '✅ Percakapan telah di-resolve oleh Admin (Status & Feedback format keep lengkap).',
    timestamp: Date.now()
  });
  saveOmniThreads(threads);

  if (typeof showSaveToast === 'function') {
    showSaveToast('✅ Percakapan berhasil di-resolve!');
  }
  renderOmniInboxModule();
}

function playOmniMessageChime() {
  try {
    const AudioContext = window.AudioContext || window.webkitAudioContext;
    if (!AudioContext) return;
    const ctx = new AudioContext();
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    osc.type = 'sine';
    osc.frequency.setValueAtTime(587.33, ctx.currentTime);
    osc.frequency.exponentialRampToValueAtTime(880, ctx.currentTime + 0.12);
    gain.gain.setValueAtTime(0.06, ctx.currentTime);
    gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.22);
    osc.connect(gain);
    gain.connect(ctx.destination);
    osc.start();
    osc.stop(ctx.currentTime + 0.22);
  } catch (e) {}
}

function appendOmniBubbleToStream(msg, senderDisplayName) {
  const stream = document.getElementById('omniMessagesStream');
  if (!stream) return;

  const isOutgoing = msg.sender === 'ADMIN';
  const timeStr = new Date(msg.timestamp || Date.now()).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
  const msgId = String(msg.id || msg.messageId || ('msg_' + (msg.timestamp || Math.random().toString(36).slice(2))));
  const safeMsgId = escapeHtml(msgId).replace(/'/g, "\\'");

  // 1. Cegah duplikasi bubble jika ID pesan sudah ada di stream
  if (document.getElementById('omniMsg_' + safeMsgId)) {
    return;
  }

  let replyToObj = resolveOmniReplyDisplay(normalizeOmniReplyTo(msg), window.currentOmniChatMessages);
  let displayText = msg.text || msg.message || '';
  if (displayText.startsWith('>')) {
    const parsed = parseQuotedFromText(displayText);
    if (parsed.cleanText) {
      displayText = parsed.cleanText;
      if (!replyToObj && parsed.replyTo) {
        replyToObj = parsed.replyTo;
      }
    }
  }

  // 2. Cegah duplikasi bubble pesan keluar jika teks yang sama persis sudah ada di layar
  if (isOutgoing) {
    const cleanDisplayText = (displayText || '').trim();
    if (cleanDisplayText) {
      const existingBubbles = stream.querySelectorAll('.omni-msg-outgoing');
      for (let i = existingBubbles.length - 1; i >= 0; i--) {
        const bubble = existingBubbles[i].querySelector('.omni-bubble');
        if (bubble) {
          const bText = (bubble.innerText || '').trim();
          if (bText.includes(cleanDisplayText)) {
            // Update centang status jika pesan berhasil terkirim
            const tick = existingBubbles[i].querySelector('.omni-msg-status-tick');
            if (tick) {
              const eff = resolveOmniMessageEffectiveStatus(msg, window.currentOmniChatMessages, selectedOmniPicKey);
              tick.innerHTML = renderOmniMessageStatusTick(eff, false);
            }
            return;
          }
        }
      }
    }
  }

  const row = document.createElement('div');
  row.className = 'omni-msg-row ' + (isOutgoing ? 'omni-msg-outgoing' : 'omni-msg-incoming');
  row.id = 'omniMsg_' + safeMsgId;
  row.setAttribute('data-msg-id', safeMsgId);
  row.style.animation = 'fadeIn 0.2s ease-in-out';

  const effStatus = isOutgoing ? resolveOmniMessageEffectiveStatus(msg, window.currentOmniChatMessages, selectedOmniPicKey) : 'sent';
  const tickSvg = isOutgoing ? (
    '<span class="omni-msg-status-tick" id="tick_' + safeMsgId + '">' +
      renderOmniMessageStatusTick(effStatus, false) +
    '</span>'
  ) : '';

  if (!window.currentOmniChatMessages) window.currentOmniChatMessages = [];
  const streamIdx = window.currentOmniChatMessages.length;
  window.currentOmniChatMessages.push(msg);

  const quotedBlock = buildOmniQuotedBlockHtml(replyToObj, streamIdx);

  const mediaRawUrl = msg.mediaUrl || msg.image || '';
  const isDoc = (msg.mediaType === 'document' || msg.messageType === 'document' || (mediaRawUrl && !mediaRawUrl.match(/\.(jpe?g|png|webp|gif)/i) && (msg.filename || mediaRawUrl.includes('.txt') || mediaRawUrl.includes('.pdf') || mediaRawUrl.includes('.doc') || mediaRawUrl.includes('.xls'))));
  const hasImage = Boolean(mediaRawUrl && !isDoc);
  let mediaMarkupStream = '';
  const isStickerStream = (msg.mediaType === 'sticker' || msg.messageType === 'sticker');
  const isDocStream = (!isStickerStream && isDoc);
  const hasImageStream = Boolean(mediaRawUrl && !isDocStream);
  if (hasImageStream) {
    const safeMediaSrc = escapeHtml(mediaRawUrl);
    const imgStyle = isStickerStream ? ' style="max-width:140px; max-height:140px; background:transparent; border:none;"' : '';
    mediaMarkupStream = (
      '<div class="omni-bubble-media" onclick="openOmniImageModal(\'' + safeMediaSrc + '\')">' +
        '<img src="' + safeMediaSrc + '" alt="' + (isStickerStream ? 'Sticker' : 'WhatsApp Image') + '" class="omni-chat-image" loading="lazy"' + imgStyle + ' onerror="this.outerHTML=\'<div class=\\\'omni-bubble-media-placeholder\\\'><span>📷 Media tidak tersedia</span></div>\'">' +
      '</div>'
    );
  } else if (isDocStream) {
    const docName = msg.filename || 'Dokumen WhatsApp';
    mediaMarkupStream = (
      '<div class="omni-bubble-document" style="display:flex; align-items:center; gap:8px; padding:7px 10px; background:rgba(0,0,0,0.05); border:1px solid rgba(0,0,0,0.06); border-radius:6px; margin:4px 0; max-width:260px;">' +
        '<span style="font-size:1.4rem; line-height:1;">📄</span>' +
        '<div style="flex:1; min-width:0;">' +
          '<div style="font-weight:600; font-size:0.75rem; color:#0f172a; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="' + escapeHtml(docName) + '">' + escapeHtml(docName) + '</div>' +
          '<div style="font-size:0.65rem; color:#64748b;">Dokumen WhatsApp</div>' +
        '</div>' +
        '<a href="' + escapeHtml(mediaRawUrl) + '" target="_blank" download="' + escapeHtml(docName) + '" style="display:inline-flex; align-items:center; justify-content:center; width:26px; height:26px; border-radius:6px; background:#0284c7; color:#fff; text-decoration:none;" title="Unduh / Buka Dokumen">' +
          '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>' +
        '</a>' +
      '</div>'
    );
  } else if (msg.messageType === 'image') {
    mediaMarkupStream = (
      '<div class="omni-bubble-media-placeholder">' +
        '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>' +
        '<span>📷 Foto / Gambar WhatsApp</span>' +
      '</div>'
    );
  }

  const senderNameText = isOutgoing ? 'Admin (Anda)' : (senderDisplayName || 'PIC');
  const safeText = escapeHtml(displayText || msg.text || '').replace(/'/g, "\\'").replace(/"/g, '&quot;');
  const safeSender = escapeHtml(senderNameText).replace(/'/g, "\\'");
  const replyBtn = '<button type="button" class="omni-btn-bubble-reply" onclick="startOmniQuotedReply(\'' + safeMsgId + '\', \'' + safeText + '\', \'' + safeSender + '\')" title="Balas pesan ini"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 14 4 9 9 4"/><path d="M20 20v-7a4 4 0 0 0-4-4H4"/></svg></button>';

  let cleanTextRenderStream = displayText;
  if (hasImageStream && (cleanTextRenderStream === '[Foto/Gambar]' || cleanTextRenderStream === '[Pesan Masuk]' || cleanTextRenderStream === '[Image]' || cleanTextRenderStream === '[Sticker]' || cleanTextRenderStream === '[image]' || cleanTextRenderStream === '[sticker]')) {
    cleanTextRenderStream = '';
  }
  const textHtmlStream = cleanTextRenderStream ? ('<div style="white-space:pre-wrap; word-break:break-word;' + (hasImageStream ? ' margin-top:6px;' : '') + '">' + formatOmniWhatsAppMessage(cleanTextRenderStream) + '</div>') : '';

  const senderHeaderStream = (!hasImageStream && !isOutgoing && senderDisplayName)
    ? ('<div class="omni-bubble-sender">' + escapeHtml(senderDisplayName) + '</div>')
    : '';

  row.innerHTML = replyBtn +
    '<div class="omni-bubble ' + (isOutgoing ? 'omni-bubble-outgoing' : 'omni-bubble-incoming') + (hasImageStream ? ' has-media' : '') + '">' +
      senderHeaderStream +
      quotedBlock +
      mediaMarkupStream +
      textHtmlStream +
      '<span class="omni-bubble-time">' + timeStr + tickSvg + '</span>' +
    '</div>';
  stream.appendChild(row);

  // Smart Auto-Scroll
  const isNearBottom = (stream.scrollHeight - stream.scrollTop - stream.clientHeight) <= 120;
  if (isOutgoing || isNearBottom) {
    stream.scrollTo({ top: stream.scrollHeight, behavior: 'smooth' });
  } else {
    const pill = document.getElementById('omniNewMessagePill');
    if (pill) pill.style.display = 'flex';
  }
}

function updateOmniCardInSidebar(picKey, lastMsg, picName, picCabang) {
  const listContainer = document.getElementById('omniChatListContainer');
  if (!listContainer) return;
  const normKey = normalizeWhatsAppPhone(picKey) || picKey;

  const cards = listContainer.querySelectorAll('.omni-chat-card');
  let targetCard = null;
  cards.forEach(function(card) {
    const oc = card.getAttribute('onclick') || '';
    if (oc.includes(normKey)) {
      targetCard = card;
    }
  });

  const timeStr = lastMsg ? new Date(lastMsg.timestamp).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '';
  const isOut = lastMsg && (lastMsg.sender === 'ADMIN' || lastMsg.sender === 'admin' || lastMsg.fromMe);
  const snippet = lastMsg ? (isOut ? 'Anda: ' + (lastMsg.text || '') : (lastMsg.text || '')) : '';
  const threadMsgs = (getOmniThreads()[normKey]) || [];
  const effStatus = isOut ? resolveOmniMessageEffectiveStatus(lastMsg, threadMsgs, normKey) : 'sent';
  const tickHtml = isOut ? (renderOmniMessageStatusTick(effStatus, true) + ' ') : '';

  if (targetCard) {
    const isOnline = isOmniContactOnline(normKey);
    const dot = targetCard.querySelector('.omni-badge-wa-dot');
    if (dot) {
      dot.className = 'omni-badge-wa-dot ' + (isOnline ? 'online' : 'offline');
      dot.title = isOnline ? 'Online' : 'Offline';
    }
    const pill = targetCard.querySelector('.omni-status-pill');
    if (pill) {
      pill.className = 'omni-status-pill ' + (isOnline ? 'online' : 'offline');
      pill.title = isOnline ? 'Kontak sedang Online' : 'Kontak sedang Offline';
      pill.innerHTML = '<span class="omni-status-pill-dot"></span>' + (isOnline ? 'Online' : 'Offline');
    }

    const snippetEl = targetCard.querySelector('.omni-card-snippet');
    if (snippetEl) snippetEl.innerHTML = tickHtml + escapeHtml(snippet);
    const timeEl = targetCard.querySelector('.omni-card-time');
    if (timeEl) timeEl.innerText = timeStr;

    // Kelola bubble jumlah chat unread
    const isCurrent = (selectedOmniPicKey === normKey);
    const isIncoming = lastMsg && (lastMsg.sender !== 'ADMIN' && lastMsg.sender !== 'admin' && !lastMsg.fromMe);
    if (!isCurrent && isIncoming) {
      const badgesWrap = targetCard.querySelector('.omni-card-badges-right');
      if (badgesWrap) {
        let unreadBadge = badgesWrap.querySelector('.omni-unread-badge');
        if (!unreadBadge) {
          unreadBadge = document.createElement('span');
          unreadBadge.className = 'omni-unread-badge';
          unreadBadge.innerText = '1';
          badgesWrap.appendChild(unreadBadge);
        } else {
          const currentCount = parseInt(unreadBadge.innerText, 10) || 1;
          unreadBadge.innerText = currentCount + 1;
        }
      }
      updateOmniUnreadCounter();
    } else if (isCurrent) {
      const unreadBadge = targetCard.querySelector('.omni-unread-badge');
      if (unreadBadge) unreadBadge.remove();
      updateOmniUnreadCounter();
    }

    // Pindahkan ke paling atas secara halus (posisi #1)
    if (listContainer.firstChild !== targetCard) {
      listContainer.insertBefore(targetCard, listContainer.firstChild);
    }
  } else {
    renderOmniInboxModule();
  }
}

async function sendOmniReply() {
  const inp = document.getElementById('omniReplyInput');
  if (!inp || !selectedOmniPicKey) return;
  const text = inp.value.trim();
  const fileToSend = omniPendingFile;
  if (!text && !fileToSend) return;

  const allPics = getOmniPicChats();
  const currentPic = allPics.find(function(p) { return p.key === selectedOmniPicKey; });
  let picWA = currentPic ? currentPic.picWA : selectedOmniPicKey;
  const isLidKey = picWA && (picWA.length > 13 || (!picWA.startsWith('628') && !picWA.startsWith('08') && !picWA.startsWith('8')));
  if (isLidKey) {
    const cachedThreads = getOmniThreads();
    const threadMsgs = cachedThreads[selectedOmniPicKey] || [];
    for (let i = threadMsgs.length - 1; i >= 0; i--) {
      const cand = normalizeWhatsAppPhone(threadMsgs[i].phone || threadMsgs[i].realPhone || threadMsgs[i].author || '');
      if (cand && (cand.startsWith('628') || cand.startsWith('08')) && cand.length >= 10 && cand.length <= 14) {
        picWA = cand.startsWith('08') ? ('62' + cand.slice(1)) : cand;
        break;
      }
    }
  }
  const picName = currentPic ? currentPic.picName : 'PIC FU';

  const now = Date.now();
  const msgId = 'out_' + now + '_' + Math.random().toString(36).slice(2, 7);
  let textToSend = text;

  let localMediaUrl = null;
  let mediaType = null;
  let fileName = null;
  let fileSize = null;

  if (fileToSend) {
    localMediaUrl = URL.createObjectURL(fileToSend);
    mediaType = fileToSend.type.startsWith('image/') ? 'image' : 'document';
    fileName = fileToSend.name;
    fileSize = fileToSend.size;
  }

  const outgoingMsg = {
    id: msgId,
    messageId: msgId,
    sender: 'ADMIN',
    text: text,
    timestamp: now,
    status: 'sending',
    mediaUrl: localMediaUrl,
    media_url: localMediaUrl,
    media_type: mediaType,
    messageType: mediaType,
    filename: fileName,
    file_size: fileSize
  };

  // Cek jika sedang mereply pesan tertentu (Quoted Reply)
  if (activeQuotedMsg) {
    outgoingMsg.replyTo = {
      id: activeQuotedMsg.id || '',
      text: activeQuotedMsg.text,
      senderName: activeQuotedMsg.senderName
    };
    textToSend = text;
    cancelOmniQuotedReply();
  }

  const threads = getOmniThreads();
  if (!threads[selectedOmniPicKey]) threads[selectedOmniPicKey] = [];
  threads[selectedOmniPicKey].push(outgoingMsg);
  saveOmniThreads(threads);

  // Clear input immediately (0ms UI latency) & maintain focus
  inp.value = '';
  inp.style.setProperty('height', 'auto', 'important');
  inp.style.setProperty('overflow-y', 'hidden', 'important');
  inp.focus();
  removeOmniAttachment();
  const sendBtn = document.getElementById('omniBtnSend');
  if (sendBtn) sendBtn.classList.remove('active');

  // Optimistic UI: langsung tempel bubble ke obrolan secara instan!
  appendOmniBubbleToStream(outgoingMsg, 'Admin (Anda)');
  updateOmniCardInSidebar(selectedOmniPicKey, outgoingMsg, picName, currentPic ? currentPic.cabang : '-');

  // Kirim langsung ke WhatsApp PIC via API WatZap / WAHA di latar belakang
  try {
    let res;
    if (fileToSend) {
      const formData = new FormData();
      formData.append('phone', picWA);
      if (textToSend) formData.append('message', textToSend);
      formData.append('file', fileToSend);
      formData.append('messageId', msgId);
      formData.append('timestamp', now);
      if (outgoingMsg.replyTo) {
        formData.append('replyTo', JSON.stringify(outgoingMsg.replyTo));
      }
      res = await fetch('/api/watzap-send', {
        method: 'POST',
        body: formData
      });
    } else {
      res = await fetch('/api/watzap-send', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          phone: picWA,
          message: textToSend,
          messageId: msgId,
          timestamp: now,
          replyTo: outgoingMsg.replyTo || null
        })
      });
    }

    const json = await res.json();
    if (json.success) {
      outgoingMsg.status = 'sent';
      if (json.entry && (json.entry.media_url || json.entry.mediaUrl)) {
        outgoingMsg.mediaUrl = json.entry.media_url || json.entry.mediaUrl;
        outgoingMsg.media_url = outgoingMsg.mediaUrl;
      }
      const currentThreads = getOmniThreads();
      if (currentThreads[selectedOmniPicKey]) {
        const found = currentThreads[selectedOmniPicKey].find(function(m) {
          return m.id === msgId || m.messageId === msgId;
        });
        if (found) {
          found.status = 'sent';
          if (outgoingMsg.mediaUrl) found.mediaUrl = outgoingMsg.mediaUrl;
        }
        saveOmniThreads(currentThreads);
      } else {
        saveOmniThreads(threads);
      }
      const normKey = normalizeWhatsAppPhone(selectedOmniPicKey) || selectedOmniPicKey;
      const threadMsgs = (currentThreads[normKey] || currentThreads[selectedOmniPicKey]) || [outgoingMsg];
      const effStatus = resolveOmniMessageEffectiveStatus(outgoingMsg, threadMsgs, normKey);
      const tick = document.getElementById('tick_' + msgId);
      if (tick) {
        tick.innerHTML = renderOmniMessageStatusTick(effStatus, false);
      }
      // Update juga kartu sidebar secara instan agar status centang 100% sinkron
      updateOmniCardInSidebar(selectedOmniPicKey, outgoingMsg, picName, currentPic ? currentPic.cabang : '-');
      if (typeof showSaveToast === 'function') {
        showSaveToast('Pesan ' + (fileToSend ? (fileToSend.type.startsWith('image/') ? 'gambar' : 'dokumen') : 'teks') + ' terkirim ke WhatsApp ' + picName + '!');
      }
      // Pemicu polling instan untuk mengupdate status centang dua dan sinkronisasi seketika
      setTimeout(function() { pollWatzapIncomingMessages(); }, 250);
    } else {
      console.warn('WatZap API response:', json);
      if (typeof showSaveToast === 'function') {
        showSaveToast('Pesan tersimpan lokal. Info: ' + (json.message || 'Gagal terkirim'));
      }
    }
  } catch (err) {
    console.error('Gagal kirim via WatZap/Baileys:', err);
  } finally {
    // Sinkronkan ulang antrean pesan keluar
    setTimeout(function() { pollWatzapIncomingMessages(); }, 500);
  }
}

window.omniActiveTypingMap = {};

function updateOmniTypingIndicators(typingMap) {
  window.omniActiveTypingMap = typingMap || {};

  // 1. UPDATE HEADER ROOMCHAT AKTIF
  if (selectedOmniPicKey) {
    const normSelected = normalizeWhatsAppPhone(selectedOmniPicKey) || selectedOmniPicKey;
    let isTypingActive = false;
    Object.keys(window.omniActiveTypingMap).forEach(function(ph) {
      if (ph === normSelected || ph === selectedOmniPicKey || (ph.length >= 8 && normSelected.endsWith(ph.slice(-8))) || (normSelected.length >= 8 && ph.endsWith(normSelected.slice(-8)))) {
        isTypingActive = true;
      }
    });

    const headerMeta = document.getElementById('omniHeaderMeta');
    const headerMetaText = document.getElementById('omniHeaderMetaText');
    if (headerMeta && headerMetaText) {
      if (isTypingActive) {
        if (!headerMeta._isTyping) {
          headerMeta._isTyping = true;
          headerMeta._savedText = headerMetaText.innerHTML;
          headerMetaText.innerHTML = '<span style="color:#059669; font-weight:700;"><span class="omni-typing-dot-anim"><span></span><span></span><span></span></span> sedang mengetik...</span>';
        }
      } else {
        if (headerMeta._isTyping) {
          headerMeta._isTyping = false;
          if (headerMeta._savedText) {
            headerMetaText.innerHTML = headerMeta._savedText;
          }
        }
      }
    }

    // 2. UPDATE TYPING BUBBLE DI STREAM BAWAH OBROLAN
    const stream = document.getElementById('omniMessagesStream');
    if (stream) {
      const existingTypingRow = document.getElementById('omniTypingRow');
      if (isTypingActive) {
        if (!existingTypingRow) {
          const row = document.createElement('div');
          row.className = 'omni-msg-row omni-msg-incoming';
          row.id = 'omniTypingRow';
          row.style.animation = 'fadeIn 0.2s ease-in-out';
          row.innerHTML = '<div class="omni-bubble omni-bubble-incoming omni-typing-bubble">' +
            '<span class="omni-dot-bounce"></span>' +
            '<span class="omni-dot-bounce"></span>' +
            '<span class="omni-dot-bounce"></span>' +
          '</div>';
          stream.appendChild(row);
          const isNearBottom = (stream.scrollHeight - stream.scrollTop - stream.clientHeight) <= 180;
          if (isNearBottom) {
            stream.scrollTo({ top: stream.scrollHeight, behavior: 'smooth' });
          }
        }
      } else {
        if (existingTypingRow) {
          existingTypingRow.remove();
        }
      }
    }
  }

  // 3. UPDATE SNIPPET DI KARTU SIDEBAR
  const listContainer = document.getElementById('omniChatListContainer');
  if (listContainer) {
    const cards = listContainer.querySelectorAll('.omni-chat-card');
    cards.forEach(function(card) {
      const oc = card.getAttribute('onclick') || '';
      const snippetEl = card.querySelector('.omni-card-snippet');
      if (!snippetEl) return;

      let isCardTyping = false;
      Object.keys(window.omniActiveTypingMap).forEach(function(ph) {
        if (oc.includes(ph) || (ph.length >= 8 && oc.includes(ph.slice(-8)))) {
          isCardTyping = true;
        }
      });

      if (isCardTyping) {
        if (!snippetEl._isTyping) {
          snippetEl._isTyping = true;
          snippetEl._cachedSnippet = snippetEl.innerText;
          snippetEl.innerHTML = '<span style="color:#059669; font-style:italic; font-weight:600;"><span class="omni-typing-dot-anim" style="margin-right:3px;"><span></span><span></span><span></span></span> sedang mengetik...</span>';
        }
      } else {
        if (snippetEl._isTyping) {
          snippetEl._isTyping = false;
          snippetEl.innerText = snippetEl._cachedSnippet || '';
        }
      }
    });
  }
}

function updateOmniOnlineIndicators() {
  const listContainer = document.getElementById('omniChatListContainer');
  if (listContainer) {
    const cards = listContainer.querySelectorAll('.omni-chat-card');
    cards.forEach(function(card) {
      const oc = card.getAttribute('onclick') || '';
      const dot = card.querySelector('.omni-badge-wa-dot');
      const pill = card.querySelector('.omni-status-pill');
      if (!dot && !pill) return;

      let isCardOnline = false;
      Object.keys(window.omniOnlineUsersMap).forEach(function(ph) {
        if (!window.omniOnlineUsersMap[ph]) return;
        if (oc.includes(ph) || (ph.length >= 8 && oc.includes(ph.slice(-8)))) {
          isCardOnline = true;
        }
      });

      if (dot) {
        dot.className = 'omni-badge-wa-dot ' + (isCardOnline ? 'online' : 'offline');
        dot.title = isCardOnline ? 'Online' : 'Offline';
      }
      if (pill) {
        pill.className = 'omni-status-pill ' + (isCardOnline ? 'online' : 'offline');
        pill.title = isCardOnline ? 'Kontak sedang Online' : 'Kontak sedang Offline';
        pill.innerHTML = '<span class="omni-status-pill-dot"></span>' + (isCardOnline ? 'Online' : 'Offline');
      }
    });
  }

  // Update header roomchat aktif
  if (selectedOmniPicKey) {
    const isHeaderOnline = isOmniContactOnline(selectedOmniPicKey);
    const headerAvatarDot = document.querySelector('.omni-header-avatar .omni-badge-wa-dot');
    if (headerAvatarDot) {
      headerAvatarDot.className = 'omni-badge-wa-dot ' + (isHeaderOnline ? 'online' : 'offline');
      headerAvatarDot.title = isHeaderOnline ? 'Online' : 'Offline';
    }
    const headerMeta = document.getElementById('omniHeaderMeta');
    const headerDotStatus = headerMeta ? headerMeta.querySelector('.omni-dot-status') : null;
    if (headerDotStatus) {
      headerDotStatus.className = 'omni-dot-status ' + (isHeaderOnline ? 'online' : 'offline');
    }
    const headerMetaText = document.getElementById('omniHeaderMetaText');
    if (headerMeta && headerMetaText && !headerMeta._isTyping) {
      const allPics = typeof getOmniPicChats === 'function' ? getOmniPicChats() : [];
      const curPic = allPics.find(function(p) { return p.key === selectedOmniPicKey; });
      const phoneDisplay = formatWhatsAppPhoneDisplay(curPic ? (curPic.picWA || curPic.key) : selectedOmniPicKey);
      headerMetaText.innerHTML = '<strong style="color:' + (isHeaderOnline ? '#059669' : '#64748b') + ';">' + (isHeaderOnline ? 'Online' : 'Offline') + '</strong> &middot; WhatsApp Official &middot; ' + phoneDisplay;
    }

    // SINKRONISASI CENTANG BUBBLE CHAT DI ROOMCHAT:
    // Jika kontak online atau status berubah, sinkronkan tick semua pesan outgoing yang belum 'read'
    if (window.currentOmniChatMessages && Array.isArray(window.currentOmniChatMessages)) {
      window.currentOmniChatMessages.forEach(function(m) {
        if (m.sender === 'ADMIN' && m.status !== 'read') {
          const mId = m.id || m.messageId;
          const tickEl = document.getElementById('tick_' + mId);
          if (tickEl) {
            const eff = resolveOmniMessageEffectiveStatus(m, window.currentOmniChatMessages, selectedOmniPicKey);
            tickEl.innerHTML = renderOmniMessageStatusTick(eff, false);
          }
        }
      });
    }
  }
}

function subscribeOmniPresence(phone) {
  if (!phone) return;
  const clean = normalizeWhatsAppPhone(phone) || phone;
  fetch('/api/watzap-subscribe', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
    },
    body: JSON.stringify({ phone: clean })
  }).catch(function() {});
}

async function pollWatzapIncomingMessages() {
  // OPTIMASI: HANYA poll jika user sedang berada di Tab 9 (Omnichannel)!
  if (typeof currentActiveTab !== 'undefined' && currentActiveTab !== 9) {
    return;
  }
  if (isPollingWatzap || isRenderingOmniInbox) return;
  isPollingWatzap = true;

  try {
    let fetchUrl = '/api/watzap-webhook?since=' + lastWatzapSyncTime;
    if (currentActiveGatewayPhone) {
      fetchUrl += '&gateway_phone=' + encodeURIComponent(currentActiveGatewayPhone);
    }
    const res = await fetch(fetchUrl);
    if (!res.ok) return;
    const data = await res.json();
    if (!data.success) return;

    // SINKRONISASI AKUN WHATSAPP GATEWAY (MULTI-ACCOUNT CHAT SCOPING)
    if (data.gateway_phone) {
      const newGateway = (typeof normalizeWhatsAppPhone === 'function' ? normalizeWhatsAppPhone(data.gateway_phone) : null) || data.gateway_phone.replace(/\D/g, '');
      if (newGateway) {
        if (!currentActiveGatewayPhone) {
          currentActiveGatewayPhone = newGateway;
          localStorage.setItem('gadgetmart_current_gateway_phone', newGateway);
          updateOmniGatewayDisplay(newGateway);
        } else if (newGateway !== currentActiveGatewayPhone) {
          console.log('[Omni Inbox] WhatsApp Gateway beralih dari', currentActiveGatewayPhone, 'ke', newGateway);
          currentActiveGatewayPhone = newGateway;
          localStorage.setItem('gadgetmart_current_gateway_phone', newGateway);
          
          // Switch in-memory cache to the new account's room
          _cachedOmniThreads = null;
          invalidateOmniPicChatsCache();
          selectedOmniPicKey = null;
          lastWatzapSyncTime = 0; // sinkronkan pesan nomor baru
          
          updateOmniGatewayDisplay(newGateway);
          renderOmniInboxModule();
          if (typeof showSaveToast === 'function') {
            showSaveToast('WhatsApp terhubung ke akun ' + formatGatewayPhoneDisplay(newGateway));
          }
        } else {
          updateOmniGatewayDisplay(newGateway);
        }
      }
    }

    // REALTIME TYPING INDICATOR UPDATE (WHATSAPP STYLE)
    updateOmniTypingIndicators(data.typing || {});

    // REALTIME ONLINE / OFFLINE STATUS UPDATE
    if (data.online && typeof data.online === 'object') {
      window.omniOnlineUsersMap = data.online;
      updateOmniOnlineIndicators();
    }

    // SINKRONISASI STATUS RESOLVE PERMANEN DARI NEON POSTGRESQL (Tidak pernah hilang saat redeploy)
    if (data.resolvedChats && typeof data.resolvedChats === 'object') {
      const dbMap = {};
      Object.keys(data.resolvedChats).forEach(function(ph) {
        if (data.resolvedChats[ph] && data.resolvedChats[ph].isResolved) {
          const norm = normalizeWhatsAppPhone(ph) || ph;
          dbMap[norm] = true;
        }
      });
      window.omniResolvedDbMap = Object.assign({}, getOmniResolvedChats(), dbMap);
      try {
        localStorage.setItem('omni_resolved_chats_v1', JSON.stringify(window.omniResolvedDbMap));
      } catch (e) {}
    }

    if (!Array.isArray(data.messages) || data.messages.length === 0) return;

    const isInitialLoad = (lastWatzapSyncTime === 0);
    let hasNew = false;
    let playedSound = false;
    const threads = getOmniThreads();

    data.messages.forEach(function(msg) {
      // ISOLASI CHAT PER NOMOR WHATSAPP:
      // Jika pesan membawa gateway_phone dan nomornya bukan akun aktif saat ini,
      // simpan secara pasif ke storage gateway pemiliknya agar tidak mencemari inbox aktif!
      const msgGateway = msg.gateway_phone ? ((typeof normalizeWhatsAppPhone === 'function' ? normalizeWhatsAppPhone(msg.gateway_phone) : null) || msg.gateway_phone.replace(/\D/g, '')) : null;
      if (msgGateway && currentActiveGatewayPhone && msgGateway !== currentActiveGatewayPhone) {
        saveMessageToSpecificGatewayStorage(msgGateway, msg);
        return;
      }

      const ts = parseOmniTimestamp(msg.timestamp);
      if (ts > lastWatzapSyncTime) lastWatzapSyncTime = ts;

      const cleanPhone = normalizeWhatsAppPhone(msg.phone);
      if (!cleanPhone) return;

      // STRICT: TOLAK & ABAIKAN GRUP
      if (msg.isGroup || isGroupWhatsApp(cleanPhone)) return;

      let safeSenderName = (msg.senderName || '').trim();
      if (safeSenderName.toLowerCase().includes('broadcast') || safeSenderName.toLowerCase() === 'admin') {
        safeSenderName = '';
      }
      const matched = matchPicFromMasterData(cleanPhone, safeSenderName || ('Customer ' + cleanPhone), '-');
      const picKey = cleanPhone; // Standarisasi: Key percakapan SELALU nomor telepon
      const text = msg.message || msg.text || '';
      const incomingMediaUrl = msg.mediaUrl || msg.media_url || msg.image || msg.url || '';

      if (!threads[picKey]) threads[picKey] = [];

      // Cari apakah pesan sudah pernah tercatat
      let existingMsg = null;
      threads[picKey].forEach(function(t) {
        if (t.id && msg.messageId && (t.id === msg.messageId || t.messageId === msg.messageId || t.id === msg.clientMessageId)) {
          existingMsg = t;
        } else if (
          (t.text || t.message || '').trim() === text.trim() &&
          ((t.sender || 'PIC') === (msg.sender || 'PIC') || (t.sender === 'ADMIN' && msg.sender === 'ADMIN')) &&
          Math.abs(Number(t.timestamp || 0) - ts) < 60000
        ) {
          existingMsg = t;
        }
      });

      if (existingMsg) {
        if (msg.status && existingMsg.status !== msg.status) {
          existingMsg.status = msg.status;
          hasNew = true;
          const tickEl = document.getElementById('tick_' + (existingMsg.id || existingMsg.messageId));
          if (tickEl) {
            const eff = resolveOmniMessageEffectiveStatus(existingMsg, threads[picKey], picKey);
            tickEl.innerHTML = renderOmniMessageStatusTick(eff, false);
          }
        } else if (msg.sender === 'ADMIN' && !existingMsg.status) {
          existingMsg.status = 'sent';
        }
        if (msg.messageId && (!existingMsg.messageId || (existingMsg.id && String(existingMsg.id).startsWith('out_')))) {
          existingMsg.messageId = msg.messageId;
          existingMsg.id = msg.messageId;
        }
        // Jika sebelumnya belum ada replyTo namun payload server membawa reply_to, lengkapi ke cache
        const incomingReplyTo = normalizeOmniReplyTo(msg);
        if (!existingMsg.replyTo && incomingReplyTo) {
          existingMsg.replyTo = incomingReplyTo;
          hasNew = true;
          if (!isInitialLoad && (selectedOmniPicKey === picKey || normalizeWhatsAppPhone(selectedOmniPicKey) === cleanPhone)) {
            const curAll = getOmniPicChats();
            const curPicObj = curAll.find(function(p) { return p.key === selectedOmniPicKey || normalizeWhatsAppPhone(p.picWA) === cleanPhone; });
            if (curPicObj) renderOmniActiveChat(curPicObj);
          }
        }
        // Jika sebelumnya belum ada mediaUrl (atau masih memakai URL WAHA lama) dan sekarang ada, perbarui data media
        if ((!existingMsg.mediaUrl || String(existingMsg.mediaUrl).includes('/api/watzap-media')) && incomingMediaUrl) {
          existingMsg.mediaUrl = incomingMediaUrl;
          existingMsg.mediaType = msg.media_type || msg.mediaType || existingMsg.mediaType || null;
          existingMsg.messageType = msg.messageType || msg.media_type || 'image';
          if (msg.filename) existingMsg.filename = msg.filename;
          hasNew = true;
        }
      } else {
        let replyToObj = normalizeOmniReplyTo(msg);
        let cleanMsgText = text;
        if (!replyToObj && cleanMsgText.startsWith('>')) {
          const parsed = parseQuotedFromText(cleanMsgText);
          if (parsed.replyTo) {
            replyToObj = parsed.replyTo;
            cleanMsgText = parsed.cleanText;
          }
        }

        const newMsgObj = {
          id: msg.messageId || ('in_' + ts),
          sender: msg.sender || 'PIC',
          senderName: msg.senderName || matched.picName,
          text: cleanMsgText,
          timestamp: ts,
          status: msg.status || 'sent',
          mediaUrl: incomingMediaUrl,
          mediaType: msg.media_type || msg.mediaType || null,
          messageType: msg.messageType || msg.media_type || (incomingMediaUrl ? 'image' : 'text'),
          filename: msg.filename || null,
          replyTo: replyToObj
        };
        threads[picKey].push(newMsgObj);
        // CATATAN: Sekali di-resolve, tetap berstatus resolve permanen di database Neon PostgreSQL!
        hasNew = true;

        // Smart Read: Jika kontak/PIC membalas pesan, semua pesan keluar ADMIN sebelumnya di thread ini otomatis ditandai 'read' (Centang 2 Biru)
        if (msg.sender !== 'ADMIN') {
          window.omniOnlineUsersMap[cleanPhone] = true;
          updateOmniOnlineIndicators();
          threads[picKey].forEach(function(prevM) {
            if (prevM.sender === 'ADMIN' && prevM.status !== 'read') {
              prevM.status = 'read';
              hasNew = true;
              const tEl = document.getElementById('tick_' + (prevM.id || prevM.messageId));
              if (tEl) {
                tEl.innerHTML = renderOmniMessageStatusTick('read', false);
              }
            }
          });
        }

        if (!isInitialLoad) {
          // INCREMENTAL UPDATE: Jika chat ini sedang dibuka di layar, langsung tempel bubble!
          const isCurrentChat = (selectedOmniPicKey === picKey || 
            normalizeWhatsAppPhone(selectedOmniPicKey) === cleanPhone);

          if (isCurrentChat) {
            appendOmniBubbleToStream(newMsgObj, matched.picName);
            markOmniChatAsRead(picKey);
          }

          // Perbarui kartu di sidebar kiri
          updateOmniCardInSidebar(picKey, newMsgObj, matched.picName, matched.cabang);

          // Mainkan notifikasi chime lembut jika pesan masuk dari PIC
          if (msg.sender !== 'ADMIN' && !playedSound) {
            playOmniMessageChime();
            playedSound = true;
          }
        }
      }
    });

    if (hasNew) {
      saveOmniThreads(threads);
      invalidateOmniPicChatsCache();
      if (isInitialLoad) {
        renderOmniInboxModule();
        const allChats = getOmniPicChats();
        if (selectedOmniPicKey) {
          selectOmniPic(selectedOmniPicKey);
        } else if (allChats.length > 0) {
          selectOmniPic(allChats[0].key);
        }
      } else {
        const listContainer = document.getElementById('omniChatListContainer');
        const allChats = getOmniPicChats();
        const currentCardsCount = listContainer ? listContainer.querySelectorAll('.omni-chat-card').length : 0;
        if (allChats.length !== currentCardsCount) {
          renderOmniInboxModule();
        } else {
          const bAssigned = document.getElementById('omniBadgeAssigned');
          const bUnresponded = document.getElementById('omniBadgeUnresponded');
          const bResolved = document.getElementById('omniBadgeResolved');
          const unrespCount = allChats.filter(function(p) { return p.isUnresponded && !p.isResolved; }).length;
          const assignedCount = allChats.filter(function(p) { return !p.isResolved; }).length;
          const resCount = allChats.filter(function(p) { return p.isResolved; }).length;
          if (bAssigned) bAssigned.innerText = assignedCount;
          if (bUnresponded) bUnresponded.innerText = unrespCount;
          if (bResolved) bResolved.innerText = resCount;
        }
      }
    }
  } catch (e) {
  } finally {
    isPollingWatzap = false;
  }
}

let watzapPollTimer = null;

function scheduleNextWatzapPoll(delayMs) {
  if (watzapPollTimer) clearTimeout(watzapPollTimer);
  const isHidden = typeof document !== 'undefined' && document.hidden;
  const defaultDelay = isHidden ? 25000 : 7000;
  const delay = typeof delayMs === 'number' ? delayMs : defaultDelay;
  watzapPollTimer = setTimeout(async function() {
    if (typeof currentActiveTab !== 'undefined' && currentActiveTab === 9) {
      await pollWatzapIncomingMessages();
      scheduleNextWatzapPoll();
    }
  }, delay);
}

function startWatzapPolling() {
  if (watzapPollTimer) return;
  pollWatzapIncomingMessages();
  scheduleNextWatzapPoll(5000);

  // Saat user berpindah window (Alt+Tab) dan kembali, langsung sinkronkan seketika
  document.addEventListener('visibilitychange', function() {
    if (!document.hidden && typeof currentActiveTab !== 'undefined' && currentActiveTab === 9) {
      pollWatzapIncomingMessages();
      scheduleNextWatzapPoll(7000);
    }
  });
}

async function syncOmniChatsFromWhatsApp(isManual) {
  const btn = document.getElementById('btnSyncOmniWa');
  if (btn) {
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" style="width:12px;height:12px;border-width:2px;display:inline-block;vertical-align:middle;border-radius:50%;border:2px solid currentColor;border-right-color:transparent;animation:omni-spin .75s linear infinite;"></span> <span>Syncing...</span>';
  }

  try {
    let fetchUrl = '/api/watzap-webhook?sync=1&since=0';
    if (currentActiveGatewayPhone) {
      fetchUrl += '&gateway_phone=' + encodeURIComponent(currentActiveGatewayPhone);
    }
    const res = await fetch(fetchUrl);
    if (!res.ok) throw new Error('HTTP ' + res.status);
    const data = await res.json();
    if (data.success && Array.isArray(data.messages)) {
      if (data.gateway_phone) {
        const newGateway = (typeof normalizeWhatsAppPhone === 'function' ? normalizeWhatsAppPhone(data.gateway_phone) : null) || data.gateway_phone.replace(/\D/g, '');
        if (newGateway && newGateway !== currentActiveGatewayPhone) {
          currentActiveGatewayPhone = newGateway;
          localStorage.setItem('gadgetmart_current_gateway_phone', newGateway);
          updateOmniGatewayDisplay(newGateway);
        }
      }
      const threads = getOmniThreads();
      let addedCount = 0;

      data.messages.forEach(function(msg) {
        const msgGateway = msg.gateway_phone ? ((typeof normalizeWhatsAppPhone === 'function' ? normalizeWhatsAppPhone(msg.gateway_phone) : null) || msg.gateway_phone.replace(/\D/g, '')) : null;
        if (msgGateway && currentActiveGatewayPhone && msgGateway !== currentActiveGatewayPhone) {
          saveMessageToSpecificGatewayStorage(msgGateway, msg);
          return;
        }

        const ts = parseOmniTimestamp(msg.timestamp);
        if (ts > lastWatzapSyncTime) lastWatzapSyncTime = ts;

        const cleanPhone = normalizeWhatsAppPhone(msg.phone);
        if (!cleanPhone || msg.isGroup || isGroupWhatsApp(cleanPhone)) return;

        const picKey = cleanPhone;
        const text = msg.message || msg.text || '';
        const incomingMediaUrl = msg.mediaUrl || msg.media_url || msg.image || msg.url || '';
        let safeSenderName = (msg.senderName || '').trim();
      if (safeSenderName.toLowerCase().includes('broadcast') || safeSenderName.toLowerCase() === 'admin') {
        safeSenderName = '';
      }
      const matched = matchPicFromMasterData(cleanPhone, safeSenderName || ('Customer ' + cleanPhone), '-');

        if (!threads[picKey]) threads[picKey] = [];

        let existingMsg = null;
        threads[picKey].forEach(function(t) {
          if (t.id && msg.messageId && (t.id === msg.messageId || t.messageId === msg.messageId || t.id === msg.clientMessageId)) {
            existingMsg = t;
          } else if (
            (t.text || t.message || '').trim() === text.trim() &&
            ((t.sender || 'PIC') === (msg.sender || 'PIC') || (t.sender === 'ADMIN' && msg.sender === 'ADMIN')) &&
            Math.abs(Number(t.timestamp || 0) - ts) < 60000
          ) {
            existingMsg = t;
          }
        });

        if (existingMsg) {
          if (msg.sender === 'ADMIN') {
            existingMsg.status = 'sent';
          }
          if (msg.messageId && (!existingMsg.messageId || (existingMsg.id && String(existingMsg.id).startsWith('out_')))) {
            existingMsg.messageId = msg.messageId;
            existingMsg.id = msg.messageId;
          }
          if (!existingMsg.mediaUrl && incomingMediaUrl) {
            existingMsg.mediaUrl = incomingMediaUrl;
            existingMsg.messageType = 'image';
          }
        } else {
          let replyToObj = msg.replyTo || null;
          let cleanMsgText = text;
          if (!replyToObj && cleanMsgText.startsWith('>')) {
            const parsed = parseQuotedFromText(cleanMsgText);
            if (parsed.replyTo) {
              replyToObj = parsed.replyTo;
              cleanMsgText = parsed.cleanText;
            }
          }

          threads[picKey].push({
            id: msg.messageId || ('in_' + ts),
            sender: msg.sender || 'PIC',
            senderName: msg.senderName || matched.picName,
            text: cleanMsgText,
            timestamp: ts,
            status: 'sent',
            mediaUrl: incomingMediaUrl,
            mediaType: msg.media_type || msg.mediaType || null,
            messageType: msg.messageType || msg.media_type || (incomingMediaUrl ? 'image' : 'text'),
            filename: msg.filename || null,
            replyTo: replyToObj
          });
          addedCount++;
        }
      });

      // Urutkan pesan per thread secara kronologis (pesan lama di atas, terbaru di bawah)
      Object.keys(threads).forEach(function(k) {
        if (Array.isArray(threads[k])) {
          threads[k].sort(function(a, b) {
            return parseOmniTimestamp(a.timestamp) - parseOmniTimestamp(b.timestamp);
          });
        }
      });

      saveOmniThreads(threads);
      renderOmniInboxModule();

      const allChats = getOmniPicChats();
      if (!selectedOmniPicKey && allChats.length > 0) {
        selectOmniPic(allChats[0].key);
      } else if (selectedOmniPicKey) {
        selectOmniPic(selectedOmniPicKey);
      }

      if (isManual && typeof Swal !== 'undefined') {
        Swal.fire({
          icon: 'success',
          title: 'Sinkronisasi Selesai!',
          text: 'Berhasil menyinkronkan chat WhatsApp Gateway (' + allChats.length + ' percakapan).',
          timer: 2000,
          showConfirmButton: false,
          toast: true,
          position: 'top-end'
        });
      }
    }
  } catch (err) {
    console.error('Gagal sync chat WhatsApp:', err);
    if (isManual && typeof Swal !== 'undefined') {
      Swal.fire({
        icon: 'error',
        title: 'Sinkronisasi Gagal',
        text: 'Tidak dapat menghubungi server: ' + (err.message || err),
        confirmButtonText: 'Tutup'
      });
    }
  } finally {
    if (btn) {
      btn.disabled = false;
      btn.innerHTML = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg> <span>Sync WA</span>';
    }
  }
}

function handleOmniInputKey(e) {
  const el = e.target || document.getElementById('omniReplyInput');
  if (e.key === 'Enter') {
    if (!e.shiftKey) {
      e.preventDefault();
      sendOmniReply();
    } else {
      // Shift + Enter: biarkan newline terisi, lalu jadwalkan resize secara halus
      handleOmniInputTyping(el);
    }
  }
}

function openWhatsAppChat(cleanWA, picName) {
  if (!cleanWA) return;
  const phone = cleanWA.startsWith('62') ? cleanWA : (cleanWA.startsWith('0') ? '62' + cleanWA.slice(1) : '62' + cleanWA);
  const text = encodeURIComponent('Halo Kak ' + (picName || '') + ', ini dari Admin Sosmed terkait follow-up format keep.');
  window.open('https://wa.me/' + phone + '?text=' + text, '_blank');
}

// --------------------------------------------------------------------------
// DEDICATED FORMAT KEEP PANEL (RIGHT COLUMN - MODERNIZED & COLLAPSIBLE)
// --------------------------------------------------------------------------
window.omniExpandedKeepCards = window.omniExpandedKeepCards || {};

function toggleOmniKeepCard(customerWA) {
  if (!customerWA) return;
  const body = document.getElementById('keepBody_' + customerWA);
  const chevron = document.getElementById('keepChevron_' + customerWA);
  if (!body) return;
  const isCurrentlyOpen = body.style.display !== 'none';
  if (isCurrentlyOpen) {
    body.style.display = 'none';
    if (chevron) chevron.style.transform = 'rotate(0deg)';
    window.omniExpandedKeepCards[customerWA] = false;
  } else {
    body.style.display = 'block';
    if (chevron) chevron.style.transform = 'rotate(180deg)';
    window.omniExpandedKeepCards[customerWA] = true;
  }
}
window.toggleOmniKeepCard = toggleOmniKeepCard;

function toggleAllOmniKeepCards(forceOpen) {
  const bodies = document.querySelectorAll('.omni-keep-card-body');
  const chevrons = document.querySelectorAll('.omni-keep-chevron');
  const anyClosed = Array.from(bodies).some(function(b) { return b.style.display === 'none'; });
  const shouldOpen = typeof forceOpen === 'boolean' ? forceOpen : anyClosed;

  bodies.forEach(function(b) {
    b.style.display = shouldOpen ? 'block' : 'none';
    const cWA = b.getAttribute('data-customer-wa');
    if (cWA) window.omniExpandedKeepCards[cWA] = shouldOpen;
  });
  chevrons.forEach(function(c) {
    c.style.transform = shouldOpen ? 'rotate(180deg)' : 'rotate(0deg)';
  });
}
window.toggleAllOmniKeepCards = toggleAllOmniKeepCards;

function renderOmniLeadsOutboundPanel(pic, container) {
  if (!container) container = document.getElementById('omniDetailsPanelContainer');
  if (!container || !pic) return;

  const d = pic.outboundDetail || {};
  const custName = d.customerName || pic.picName || 'Pelanggan';
  const custPhone = d.phone || pic.picWA || pic.key;
  const custCode = (d.customerCode && d.customerCode !== '-') ? d.customerCode : '-';
  const custCabang = (d.cabang && d.cabang !== '-') ? d.cabang : (pic.cabang && pic.cabang !== '-' ? pic.cabang : '-');
  const batchTitle = d.batchTitle || 'Test Baileys Broadcast';
  const templateName = d.templateName || 'PROMO SPESIAL IPHONE 18 PRO SERIES DI GADGET MART!';
  const sentTimeStr = d.sentAt ? (function() {
    const epoch = parseOmniTimestamp(d.sentAt);
    const dt = new Date(epoch);
    return dt.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }) + ' ' + dt.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
  })() : 'Baru saja';
  const messageSnippet = d.messageText || (pic.messages && pic.messages.length > 0 ? (pic.messages[0].text || pic.messages[0].message || '') : '-');
  const mediaUrl = d.mediaUrl || '';

  const broadcastReportsUrl = escapeHtml(window.BROADCAST_REPORTS_URL || '/r/05d7-989f-827f');

  container.innerHTML =
    '<div class="p-3 border-b border-slate-200 bg-white space-y-1 shrink-0">' +
      '<div class="flex items-center justify-between gap-1.5">' +
        '<div class="flex items-center gap-1.5 min-w-0">' +
          '<span class="text-xs font-black text-slate-900 tracking-tight">Leads Outbound Detail</span>' +
          '<span class="omni-badge-outbound">OUTBOUND</span>' +
        '</div>' +
        '<a href="' + broadcastReportsUrl + '" class="text-[10px] font-bold text-indigo-600 hover:text-indigo-800 hover:underline flex items-center gap-0.5" title="Buka Halaman Laporan Broadcast">' +
          '<span>Laporan</span>' +
          '<svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>' +
        '</a>' +
      '</div>' +
      '<div class="text-[11px] text-slate-400 truncate">Detail data leads konsumen & aktivitas broadcast</div>' +
    '</div>' +

    '<div class="flex-1 min-h-0 overflow-y-auto p-3 space-y-3 bg-slate-50/70">' +
      // Card 1: Data Konsumen
      '<div class="bg-white rounded-xl border border-slate-200/90 shadow-2xs p-3 space-y-2.5">' +
        '<div class="flex items-center justify-between border-b border-slate-100 pb-2">' +
          '<div class="flex items-center gap-1.5">' +
            '<div class="w-6 h-6 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center font-bold text-xs">' +
              '<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>' +
            '</div>' +
            '<span class="text-xs font-extrabold text-slate-800">Data Konsumen</span>' +
          '</div>' +
          '<span class="text-[9.5px] font-extrabold px-1.5 py-0.5 bg-slate-100 text-slate-600 rounded">Leads Customer</span>' +
        '</div>' +
        '<div class="space-y-1.5 text-xs">' +
          '<div class="flex justify-between items-center py-1 border-b border-slate-50">' +
            '<span class="text-[11px] font-medium text-slate-400">Nama Pelanggan</span>' +
            '<span class="font-bold text-slate-800 text-right">' + escapeHtml(custName) + '</span>' +
          '</div>' +
          '<div class="flex justify-between items-center py-1 border-b border-slate-50">' +
            '<span class="text-[11px] font-medium text-slate-400">Nomor WhatsApp</span>' +
            '<a href="https://wa.me/' + escapeHtml(custPhone) + '" target="_blank" class="font-bold text-emerald-600 hover:text-emerald-700 hover:underline flex items-center gap-1 text-right" title="Hubungi di WhatsApp">' +
              '<span>' + formatWhatsAppPhoneDisplay(custPhone) + '</span>' +
              '<svg class="w-2.5 h-2.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>' +
            '</a>' +
          '</div>' +
          '<div class="flex justify-between items-center py-1 border-b border-slate-50">' +
            '<span class="text-[11px] font-medium text-slate-400">Kode Pelanggan</span>' +
            '<span class="font-mono font-bold text-slate-700 bg-slate-50 px-1.5 py-0.5 rounded text-[11px]">' + escapeHtml(custCode) + '</span>' +
          '</div>' +
          '<div class="flex justify-between items-center py-1">' +
            '<span class="text-[11px] font-medium text-slate-400">Cabang / Wilayah</span>' +
            '<span class="font-bold text-slate-700 text-right">' + escapeHtml(custCabang) + '</span>' +
          '</div>' +
        '</div>' +
      '</div>' +

      // Card 2: Data Broadcast
      '<div class="bg-white rounded-xl border border-slate-200/90 shadow-2xs p-3 space-y-2.5">' +
        '<div class="flex items-center justify-between border-b border-slate-100 pb-2">' +
          '<div class="flex items-center gap-1.5">' +
            '<div class="w-6 h-6 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold text-xs">' +
              '<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>' +
            '</div>' +
            '<span class="text-xs font-extrabold text-slate-800">Data Broadcast</span>' +
          '</div>' +
          '<span class="inline-flex items-center gap-1 text-[9.5px] font-extrabold px-1.5 py-0.5 bg-emerald-50 text-emerald-700 border border-emerald-200/80 rounded">' +
            '<svg class="w-2.5 h-2.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>' +
            'Terkirim' +
          '</span>' +
        '</div>' +

        '<div class="space-y-2 text-xs">' +
          '<div>' +
            '<div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Nama Batch / Kampanye</div>' +
            '<div class="font-bold text-slate-800 mt-0.5">' + escapeHtml(batchTitle) + '</div>' +
          '</div>' +

          '<div>' +
            '<div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Template Broadcast</div>' +
            '<div class="font-semibold text-indigo-700 mt-0.5 bg-indigo-50/70 border border-indigo-100 px-2 py-1.5 rounded-lg text-[11px] leading-snug">' +
              escapeHtml(templateName) +
            '</div>' +
          '</div>' +

          '<div class="grid grid-cols-2 gap-2 pt-1 border-t border-slate-100">' +
            '<div>' +
              '<div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Waktu Kirim</div>' +
              '<div class="font-bold text-slate-700 text-[11px] mt-0.5">' + escapeHtml(sentTimeStr) + '</div>' +
            '</div>' +
            '<div>' +
              '<div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Gateway</div>' +
              '<div class="font-bold text-slate-700 text-[11px] mt-0.5">Baileys Gateway</div>' +
            '</div>' +
          '</div>' +

          (mediaUrl ? (
            '<div class="pt-2 border-t border-slate-100">' +
              '<div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider mb-1.5">Lampiran Poster</div>' +
              '<div class="relative rounded-lg overflow-hidden border border-slate-200 max-h-36 bg-slate-900/5 group cursor-pointer" onclick="openOmniImageModal(\'' + escapeHtml(mediaUrl) + '\')">' +
                '<img src="' + escapeHtml(mediaUrl) + '" class="w-full object-cover max-h-36 hover:scale-105 transition duration-300" alt="Poster Broadcast" />' +
                '<div class="absolute inset-0 bg-black/30 opacity-0 group-hover:opacity-100 transition flex items-center justify-center text-white text-[10.5px] font-bold">' +
                  'Klik untuk perbesar' +
                '</div>' +
              '</div>' +
            '</div>'
          ) : '') +

          '<div class="pt-2 border-t border-slate-100">' +
            '<div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider mb-1">Cuplikan Pesan Broadcast</div>' +
            '<div class="text-[11px] text-slate-600 bg-slate-50 p-2.5 rounded-lg border border-slate-100 font-sans leading-relaxed max-h-40 overflow-y-auto whitespace-pre-wrap select-text">' +
              escapeHtml(messageSnippet) +
            '</div>' +
          '</div>' +
        '</div>' +
      '</div>' +

      // Card 3: Quick Action
      '<div class="p-3 bg-gradient-to-br from-indigo-50/80 to-blue-50/50 rounded-xl border border-indigo-100 flex items-center justify-between gap-2">' +
        '<div class="min-w-0">' +
          '<div class="text-xs font-black text-indigo-950">Laporan Broadcast</div>' +
          '<div class="text-[10px] text-indigo-700/80">Pantau performa delivery & read rate</div>' +
        '</div>' +
        '<a href="' + broadcastReportsUrl + '" class="px-2.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-[10.5px] font-bold transition shadow-xs shrink-0 flex items-center gap-1 cursor-pointer">' +
          '<span>Lihat Laporan</span>' +
          '<svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>' +
        '</a>' +
      '</div>' +
    '</div>';
}
window.renderOmniLeadsOutboundPanel = renderOmniLeadsOutboundPanel;

function renderOmniKeepPanel(pic) {
  const container = document.getElementById('omniDetailsPanelContainer');
  if (!container) return;
  if (!pic) {
    container.innerHTML = '';
    return;
  }

  // JIKA AKTIVITAS DARI BROADCAST (OUTBOUND):
  // Alihkan tampilan panel menjadi Leads Outbound Detail (Data Konsumen & Data Broadcast)
  if (pic.isOutbound) {
    renderOmniLeadsOutboundPanel(pic, container);
    return;
  }

  // Pastikan data keep PIC selalu terambil akurat dari cycle 2 hari terakhir (deep scan hanya untuk PIC aktif)
  if (!pic.keeps || pic.keeps.length === 0) {
    pic.keeps = getOmniKeepsForPic(pic, null, true);
  }

  const pendingKeeps = (pic.keeps || []).filter(function(k) { return k.isPending; });
  const resolvedKeeps = (pic.keeps || []).filter(function(k) { return !k.isPending; });
  const displayKeeps = selectedOmniKeepSubTab === 'PENDING' ? pendingKeeps : resolvedKeeps;
  const pendingCount = pendingKeeps.length;
  const resolvedCount = resolvedKeeps.length;

  const statusOptions = [
    'ON PROGRESS',
    'PENDING',
    'NEED TO CHECK',
    'WIN',
    'LOSE',
    'BELUM DIINPUT',
    'DOUBLE KEEP',
    'ON PROGRESS LOW',
    'ON PROGRESS MEDIUM',
    'ON PROGRESS HOT',
    'TAKE OUT',
    'DIHAPUS GRUP'
  ];

  const emptyMarkup = 
    '<div class="py-12 px-4 flex flex-col items-center justify-center text-center space-y-2">' +
      '<div class="w-10 h-10 rounded-full bg-slate-100 flex items-center justify-center text-slate-400">' +
        '<svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>' +
      '</div>' +
      '<div class="text-xs font-bold text-slate-800">' + (selectedOmniKeepSubTab === 'PENDING' ? 'Tidak Ada Pending Keep' : 'Belum Ada Keep Selesai') + '</div>' +
      '<div class="text-[11px] text-slate-400 max-w-[200px] leading-relaxed">' +
        (selectedOmniKeepSubTab === 'PENDING' ? 'Semua format keep cycle 2 hari terakhir untuk PIC ini sudah diisi.' : 'Format keep yang sudah selesai akan muncul di sini.') +
      '</div>' +
    '</div>';

  const cardsMarkup = displayKeeps.length === 0 ? emptyMarkup : displayKeeps.map(function(k, idx) {
    const curStatus = String(k.status || 'BELUM DIINPUT').trim() || 'BELUM DIINPUT';
    const curStatusUpper = curStatus.toUpperCase();
    const rowOptions = statusOptions.includes(curStatusUpper) ? statusOptions : [curStatusUpper, ...statusOptions];
    const optMarkup = rowOptions.map(function(opt) {
      return '<option value="' + escapeHtml(opt) + '" ' + (opt === curStatusUpper ? 'selected' : '') + '>' + escapeHtml(opt) + '</option>';
    }).join('');
    const dateFormatted = k.timestamp ? k.timestamp.split(' ')[0] : '-';

    let statusBadgeClass = 'bg-slate-100 text-slate-600 border-slate-200';
    if (curStatusUpper === 'WIN') {
      statusBadgeClass = 'bg-emerald-50 text-emerald-700 border-emerald-200/80';
    } else if (curStatusUpper.startsWith('ON PROGRESS')) {
      statusBadgeClass = 'bg-amber-50 text-amber-700 border-amber-200/80';
    } else if (curStatusUpper === 'NEED TO CHECK') {
      statusBadgeClass = 'bg-orange-50 text-orange-700 border-orange-200/80';
    } else if (curStatusUpper === 'BELUM DIINPUT' || curStatusUpper === 'PENDING') {
      statusBadgeClass = 'bg-rose-50 text-rose-600 border-rose-200/80';
    } else if (curStatusUpper === 'DOUBLE KEEP') {
      statusBadgeClass = 'bg-purple-50 text-purple-700 border-purple-200/80';
    } else if (curStatusUpper === 'LOSE' || curStatusUpper === 'TAKE OUT' || curStatusUpper === 'DIHAPUS GRUP') {
      statusBadgeClass = 'bg-slate-100 text-slate-500 border-slate-200';
    }

    // Default: item pertama (idx === 0) dibuka, sisanya ditutup agar tampilan awal super clean & rapi
    const cardKey = k.cardKey || (k.keepId !== null && k.keepId !== undefined ? ('id_' + k.keepId) : k.customerWA);
    const keepIdArg = (k.keepId !== null && k.keepId !== undefined && String(k.keepId) !== '') ? JSON.stringify(k.keepId) : 'null';
    window.omniExpandedKeepCards = window.omniExpandedKeepCards || {};
    const isOpen = (typeof window.omniExpandedKeepCards[cardKey] === 'boolean')
      ? window.omniExpandedKeepCards[cardKey]
      : (idx === 0);

    return '<div class="bg-white rounded-xl border border-slate-200/90 shadow-xs hover:border-slate-300 hover:shadow-sm transition overflow-hidden" id="keepCard_' + cardKey + '">' +
      // Collapsible Header: Selalu tampil ringkas dan rapi
      '<div class="p-2.5 cursor-pointer select-none bg-white hover:bg-slate-50/80 transition flex items-start justify-between gap-1.5" onclick="toggleOmniKeepCard(\'' + cardKey + '\')">' +
        '<div class="min-w-0 flex-1">' +
          '<div class="flex items-center gap-1.5 flex-wrap">' +
            '<span class="text-xs font-extrabold text-slate-900 truncate max-w-[130px]" title="' + escapeHtml(k.customerName) + '">' + escapeHtml(k.customerName) + '</span>' +
            '<span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-bold bg-slate-100 text-slate-600 shrink-0">' + escapeHtml(k.cabang) + '</span>' +
            '<span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[9px] font-extrabold border ' + statusBadgeClass + ' shrink-0">' + escapeHtml(curStatus) + '</span>' +
          '</div>' +
          '<div class="flex items-center gap-1.5 mt-1 text-[11px] text-slate-600">' +
            '<span class="font-bold text-slate-800 truncate max-w-[145px]" title="' + escapeHtml(k.barang) + '">📦 ' + escapeHtml(k.barang) + '</span>' +
            '<span class="text-[9px] text-slate-300">&bull;</span>' +
            '<span class="text-[10px] font-mono text-emerald-600 font-semibold truncate">+' + k.customerWA + '</span>' +
          '</div>' +
        '</div>' +
        '<div class="flex flex-col items-end gap-1 shrink-0">' +
          '<span class="text-[10px] font-mono font-semibold text-slate-500 bg-slate-50 border border-slate-200 px-1.5 py-0.5 rounded-md" title="Tanggal Keep">' + dateFormatted + '</span>' +
          '<div class="p-0.5 text-slate-400 hover:text-slate-600">' +
            '<svg id="keepChevron_' + cardKey + '" class="omni-keep-chevron w-4 h-4 transition-transform duration-200" style="transform:' + (isOpen ? 'rotate(180deg)' : 'rotate(0deg)') + ';" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>' +
          '</div>' +
        '</div>' +
      '</div>' +

      // Collapsible Detail Body: Ditampilkan saat di-expand
      '<div id="keepBody_' + cardKey + '" class="omni-keep-card-body px-3 pb-3 pt-1 border-t border-slate-100 space-y-2 bg-slate-50/40" data-customer-wa="' + cardKey + '" style="display:' + (isOpen ? 'block' : 'none') + ';">' +
        // Chat WA link
        '<div class="flex items-center justify-between text-[11px] pt-1">' +
          '<a href="https://wa.me/' + k.customerWA + '" target="_blank" class="inline-flex items-center gap-1 font-semibold text-emerald-600 hover:text-emerald-700 hover:underline" title="Buka Chat WhatsApp Customer">' +
            '<span>Chat WhatsApp (+' + k.customerWA + ')</span>' +
            '<svg class="w-2.5 h-2.5 opacity-60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>' +
          '</a>' +
        '</div>' +

        // Info Box Compact: Barang, Catatan, Remarks, Tim Follow Up
        '<div class="bg-white border border-slate-200/80 rounded-lg p-2 text-[11px] text-slate-700 space-y-1 shadow-2xs">' +
          '<div class="flex items-baseline gap-1.5">' +
            '<span class="text-[9px] font-bold text-slate-400 shrink-0 uppercase tracking-wider">Barang:</span>' +
            '<span class="font-bold text-slate-900 break-words leading-tight">' + escapeHtml(k.barang) + '</span>' +
          '</div>' +
          (k.catatan && k.catatan !== '-' ? (
            '<div class="flex items-baseline gap-1.5">' +
              '<span class="text-[9px] font-bold text-slate-400 shrink-0 uppercase tracking-wider">Catatan:</span>' +
              '<span class="text-slate-600 break-words leading-tight text-[10px]">' + escapeHtml(k.catatan) + '</span>' +
            '</div>'
          ) : '') +
          '<div class="flex items-center justify-between gap-1 pt-1 border-t border-slate-200/60 text-[10px]">' +
            '<span class="text-slate-500 truncate" title="Remarks: ' + escapeHtml(k.remarks || '-') + '"><strong class="text-slate-400">Remarks:</strong> ' + escapeHtml(k.remarks || '-') + '</span>' +
            (k.fuName ? ('<span class="text-blue-600 font-semibold shrink-0 truncate max-w-[130px]" title="Tim FU: ' + escapeHtml(k.fuName) + '"><strong class="text-slate-400">FU:</strong> ' + escapeHtml(k.fuName) + '</span>') : '') +
          '</div>' +
        '</div>' +

        // Form 2 Kolom Efisien: Status & Report AR
        '<div class="space-y-1.5 pt-0.5">' +
          '<div class="grid grid-cols-2 gap-1.5">' +
            '<div>' +
              '<label class="block text-[9px] font-extrabold text-slate-500 uppercase tracking-wider mb-0.5">Status (Kolom V)</label>' +
              '<select class="w-full text-[11px] font-bold py-1 px-1.5 bg-white border border-slate-200 rounded-lg shadow-2xs focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 text-slate-800 transition" id="omniStatusSelect_' + cardKey + '">' +
                optMarkup +
              '</select>' +
            '</div>' +
            '<div>' +
              '<label class="block text-[9px] font-extrabold text-slate-500 uppercase tracking-wider mb-0.5">Report AR (Kolom N)</label>' +
              '<input type="text" class="w-full text-[11px] py-1 px-1.5 bg-white border border-slate-200 rounded-lg shadow-2xs focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 placeholder:text-slate-300 text-slate-800 transition" id="omniReportARInp_' + cardKey + '" value="' + escapeHtml(k.reportAR || '') + '" placeholder="No Dokumen AR..." />' +
            '</div>' +
          '</div>' +

          '<div>' +
            '<label class="block text-[9px] font-extrabold text-slate-500 uppercase tracking-wider mb-0.5">Feedback Tim FU (Kolom W)</label>' +
            '<textarea rows="2" class="w-full text-[11px] py-1 px-2 bg-white border border-slate-200 rounded-lg shadow-2xs focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 placeholder:text-slate-300 text-slate-800 transition resize-y" id="omniFeedbackInp_' + cardKey + '" placeholder="Tulis feedback PIC FU...">' + escapeHtml(k.feedback || '') + '</textarea>' +
          '</div>' +

          '<button type="button" class="w-full py-1.5 px-3 rounded-lg text-[11px] font-bold text-white bg-slate-900 hover:bg-slate-800 active:scale-[0.99] shadow-xs flex items-center justify-center gap-1.5 transition cursor-pointer" id="btnSaveKeep_' + cardKey + '" onclick="saveSingleKeepFeedback(\'' + k.customerWA + '\', \'' + pic.key + '\', ' + keepIdArg + ', \'' + cardKey + '\')">' +
            '<svg class="w-3.5 h-3.5 text-emerald-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>' +
            '<span>Simpan Feedback & AR</span>' +
          '</button>' +
        '</div>' +
      '</div>' +

    '</div>';
  }).join('');

  container.innerHTML = 
    '<div class="p-3 border-b border-slate-200 bg-white space-y-2.5 shrink-0">' +
      '<div class="flex items-center justify-between gap-1.5">' +
        '<div class="flex items-center gap-1.5 min-w-0">' +
          '<span class="text-xs font-black text-slate-900 tracking-tight">Format Keep PIC</span>' +
          '<span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[10px] font-extrabold ' + (pendingCount > 0 ? 'bg-rose-50 text-rose-600 border border-rose-200/80' : 'bg-emerald-50 text-emerald-600 border border-emerald-200/80') + '">' +
            pendingCount + ' Pending' +
          '</span>' +
        '</div>' +
        '<div class="flex items-center gap-1 shrink-0">' +
          '<span class="inline-flex items-center text-[10px] font-semibold text-sky-700 bg-sky-50 border border-sky-200/70 px-1.5 py-0.5 rounded-md" title="Cycle data 2 hari yang lalu (H-2 s/d Hari ini)">' +
            'H-2 s/d Hari Ini' +
          '</span>' +
          '<button type="button" class="p-1 rounded-md text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition cursor-pointer" onclick="refreshOmniKeepPanelData()" title="Segarkan Data Format Keep">' +
            '<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>' +
          '</button>' +
        '</div>' +
      '</div>' +
      '<div class="flex items-center gap-1.5">' +
        '<div class="grid grid-cols-2 p-1 bg-slate-100/90 rounded-lg text-[11px] font-bold text-slate-500 gap-1 flex-1">' +
          '<button type="button" class="py-1 px-2 rounded-md transition text-center cursor-pointer ' + (selectedOmniKeepSubTab === 'PENDING' ? 'bg-white text-slate-900 shadow-xs' : 'hover:text-slate-800') + '" onclick="setOmniKeepSubTab(\'PENDING\')">' +
            'Belum Diisi (' + pendingCount + ')' +
          '</button>' +
          '<button type="button" class="py-1 px-2 rounded-md transition text-center cursor-pointer ' + (selectedOmniKeepSubTab === 'RESOLVED' ? 'bg-white text-slate-900 shadow-xs' : 'hover:text-slate-800') + '" onclick="setOmniKeepSubTab(\'RESOLVED\')">' +
            'Selesai (' + resolvedCount + ')' +
          '</button>' +
        '</div>' +
        '<button type="button" onclick="toggleAllOmniKeepCards()" class="p-1 px-2 text-[10px] font-bold text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200/90 rounded-lg transition flex items-center gap-1 shrink-0 cursor-pointer shadow-2xs" title="Buka atau Tutup Semua Kartu Konsumen">' +
          '<svg class="w-3 h-3 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="7 13 12 18 17 13"/><polyline points="7 6 12 11 17 6"/></svg>' +
          '<span>Toggle</span>' +
        '</button>' +
      '</div>' +
    '</div>' +
    '<div class="flex-1 min-h-0 overflow-y-auto p-2.5 space-y-2 bg-slate-50/60">' +
      cardsMarkup +
    '</div>';
}

async function refreshOmniKeepPanelData() {
  cachedOmniKeepsMap = null;
  if (typeof loadKeepData === 'function') {
    if (typeof showSaveToast === 'function') showSaveToast('Menyinkronkan data format keep...');
    await loadKeepData(true);
    cachedOmniKeepsMap = null;
    const allPics = getOmniPicChats();
    const cur = allPics.find(function(p) { return p.key === selectedOmniPicKey; });
    if (cur) {
      renderOmniKeepPanel(cur);
      renderOmniInboxSidebar();
    }
  }
}
window.refreshOmniKeepPanelData = refreshOmniKeepPanelData;

async function saveSingleKeepFeedback(customerWA, picKey, keepId = null, cardKey = null) {
  const domKey = cardKey || customerWA;
  const statusEl = document.getElementById('omniStatusSelect_' + domKey);
  const feedbackEl = document.getElementById('omniFeedbackInp_' + domKey);
  const arEl = document.getElementById('omniReportARInp_' + domKey);
  const saveBtn = document.getElementById('btnSaveKeep_' + domKey);
  if (!statusEl || !feedbackEl) return;

  const newStatus = statusEl.value;
  const newFeedback = feedbackEl.value.trim();
  const newReportAR = arEl ? arEl.value.trim() : '';

  let matchedRow = null;
  if (Array.isArray(rawKeepRows)) {
    for (let i = 0; i < rawKeepRows.length; i++) {
      const r = rawKeepRows[i];
      const matches = (keepId !== null && keepId !== undefined && String(keepId) !== '')
        ? (r && String(r.id) === String(keepId))
        : (cleanPhoneDigits(r['Nomor WA'] || '') === customerWA);
      if (matches) {
        r['Status'] = newStatus;
        r['Feedback Tim FU'] = newFeedback;
        r['REPORT AR'] = newReportAR;
        matchedRow = r;
        break;
      }
    }
  }
  const effectiveKeepId = keepId !== null && keepId !== undefined && String(keepId) !== ''
    ? keepId
    : (matchedRow ? (matchedRow.id ?? null) : null);

  const threads = getOmniThreads();
  if (!threads[picKey]) threads[picKey] = [];
  let updateText = '[UPDATE FORMAT KEEP] Status: ' + newStatus + ' | Feedback: ' + (newFeedback || '-');
  if (newReportAR) updateText += ' | AR: ' + newReportAR;
  updateText += ' (' + (matchedRow ? matchedRow['Nama'] : customerWA) + ')';

  threads[picKey].push({
    sender: 'ADMIN',
    text: updateText,
    timestamp: Date.now()
  });
  saveOmniThreads(threads);

  if (saveBtn) {
    saveBtn.innerHTML = '<svg class="w-3.5 h-3.5 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg> <span>✓ Tersimpan</span>';
    saveBtn.className = 'w-full py-1.5 px-3 rounded-lg text-[11px] font-bold text-white bg-emerald-600 active:scale-[0.99] shadow-xs flex items-center justify-center gap-1.5 transition cursor-pointer';
  }

  // Update in-memory 2-day keep cache (0ms) — hanya item terkait (by keepId)
  const keepsMap = getIndexedOmniKeeps();
  Object.keys(keepsMap).forEach(function(k) {
    (keepsMap[k] || []).forEach(function(item) {
      const matches = (effectiveKeepId !== null && item.keepId !== null && item.keepId !== undefined)
        ? (String(item.keepId) === String(effectiveKeepId))
        : (item.customerWA === customerWA);
      if (matches) {
        item.status = newStatus;
        item.feedback = newFeedback;
        item.reportAR = newReportAR;
        item.isPending = (newStatus === 'BELUM DIINPUT');
      }
    });
  });

  try {
    let success = false;
    // 1. Coba update via API backend
    try {
      const res = await fetch('/api/update-keep-status', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          id: effectiveKeepId,
          nomorWA: customerWA,
          status: newStatus,
          feedback: newFeedback,
          feedbackTimFU: newFeedback,
          reportAR: newReportAR,
          cabang: matchedRow ? matchedRow['Cabang'] : '',
          namaTimFollowUp: matchedRow ? (matchedRow['Nama Tim Follow Up'] || matchedRow['Nama Tim FU']) : ''
        })
      });
      if (res.ok) {
        const j = await res.json();
        if (j && j.success) success = true;
      }
    } catch (e) {
      console.warn('API /api/update-keep-status gagal:', e);
    }

    if (newReportAR) {
      try {
        await fetch('/api/update-report-ar', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            id: effectiveKeepId,
            nomorWA: customerWA,
            arDoc: newReportAR
          })
        });
      } catch (e) {
        console.warn('API /api/update-report-ar gagal:', e);
      }
    }
  } catch (err) {
    console.error('Gagal update keep status ke backend:', err);
  }

  if (typeof showSaveToast === 'function') {
    showSaveToast('Format keep & REPORT AR berhasil disimpan!');
  }

  renderOmniInboxModule();
}

function clearOmniTestChats() {
  const activeName = currentActiveGatewayPhone ? formatGatewayPhoneDisplay(currentActiveGatewayPhone) : 'nomor aktif';
  if (confirm('Apakah Anda yakin ingin membersihkan riwayat cache chat lokal untuk ' + activeName + ' agar inbox segar kembali?')) {
    const storageKey = getOmniStorageKey();
    localStorage.removeItem(storageKey);
    localStorage.removeItem('gadgetmart_omni_threads');
    localStorage.removeItem('omni_resolved_chats_v1');
    _cachedOmniThreads = null;
    invalidateOmniPicChatsCache();
    cachedOmniKeepsMap = null;
    selectedOmniPicKey = null;
    lastWatzapSyncTime = 0;
    renderOmniInboxModule();
    if (typeof showSaveToast === 'function') {
      showSaveToast('Riwayat chat lokal untuk ' + activeName + ' berhasil dibersihkan.');
    }
  }
}


// ==========================================================================
// SIMULASI CHAT MASUK DARI WHATSAPP (TESTING HARNESS)
// ==========================================================================
function openSimulateChatModal(cleanWA, picName) {
  const existing = document.getElementById('omniSimulateModal');
  if (existing) existing.remove();

  const overlay = document.createElement('div');
  overlay.id = 'omniSimulateModal';
  overlay.className = 'omni-sim-modal-overlay';
  overlay.innerHTML = '<div class="omni-sim-modal-card">' +
    '<div class="omni-sim-modal-header">' +
      '<div class="omni-sim-modal-title">' +
        '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>' +
        '<span>Simulasi Chat Masuk dari WhatsApp</span>' +
      '</div>' +
      '<button type="button" class="omni-sim-modal-close" onclick="closeSimulateChatModal()">&times;</button>' +
    '</div>' +
    '<div class="omni-sim-modal-body">' +
      '<div class="omni-sim-form-group">' +
        '<label class="omni-sim-label">Pengirim (PIC / Kontak):</label>' +
        '<input type="text" id="simSenderName" class="omni-sim-input" value="' + escapeHtml(picName || 'PIC Follow Up') + '" />' +
      '</div>' +
      '<div class="omni-sim-form-group">' +
        '<label class="omni-sim-label">Nomor WhatsApp Pengirim:</label>' +
        '<input type="text" id="simSenderPhone" class="omni-sim-input" value="' + escapeHtml(cleanWA || '081234567890') + '" />' +
      '</div>' +
      '<div class="omni-sim-form-group">' +
        '<label class="omni-sim-label">Tipe Pesan Masuk:</label>' +
        '<select id="simMessageType" class="omni-sim-select" onchange="toggleSimMediaInputs(this.value)">' +
          '<option value="text">💬 Pesan Teks Saja</option>' +
          '<option value="image">📷 Pesan Gambar / Foto</option>' +
          '<option value="document">📄 Pesan File / Dokumen (PDF, Excel, dll)</option>' +
        '</select>' +
      '</div>' +
      '<div class="omni-sim-form-group" id="simFileGroup" style="display:none;">' +
        '<label class="omni-sim-label" id="simFileLabel">Unggah File Lampiran:</label>' +
        '<input type="file" id="simFileInput" class="omni-sim-input" accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.txt" />' +
      '</div>' +
      '<div class="omni-sim-form-group">' +
        '<label class="omni-sim-label">Isi Pesan / Keterangan (Caption):</label>' +
        '<textarea id="simMessageText" class="omni-sim-textarea" rows="3" placeholder="Tulis isi pesan chat yang seolah-olah dikirim oleh PIC/Customer...">Halo Admin, ini chat balasan konfirmasi dari tim lapangan.</textarea>' +
      '</div>' +
    '</div>' +
    '<div class="omni-sim-modal-footer">' +
      '<button type="button" class="omni-quick-pill" onclick="closeSimulateChatModal()">Batal</button>' +
      '<button type="button" id="btnSubmitSimulate" class="omni-btn-save-modern" style="width:auto; padding:8px 18px;" onclick="submitSimulateChat()">' +
        '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>' +
        '<span>Kirim Chat Masuk</span>' +
      '</button>' +
    '</div>' +
  '</div>';

  document.body.appendChild(overlay);
}

function closeSimulateChatModal() {
  const el = document.getElementById('omniSimulateModal');
  if (el) el.remove();
}

function toggleSimMediaInputs(val) {
  const grp = document.getElementById('simFileGroup');
  const lbl = document.getElementById('simFileLabel');
  const inp = document.getElementById('simFileInput');
  const txt = document.getElementById('simMessageText');
  if (!grp) return;

  if (val === 'text') {
    grp.style.display = 'none';
    if (txt) txt.value = 'Halo Admin, ini chat balasan konfirmasi dari tim lapangan.';
  } else if (val === 'image') {
    grp.style.display = 'flex';
    if (lbl) lbl.innerText = 'Unggah Gambar (JPG/PNG/WebP):';
    if (inp) inp.accept = 'image/*';
    if (txt) txt.value = 'Halo Admin, ini bukti foto nota / kondisi unit fisik.';
  } else {
    grp.style.display = 'flex';
    if (lbl) lbl.innerText = 'Unggah Dokumen (PDF, XLSX, DOCX):';
    if (inp) inp.accept = '.pdf,.doc,.docx,.xls,.xlsx,.txt,.csv';
    if (txt) txt.value = 'Halo Admin, berikut terlampir berkas data rekapitulasi.';
  }
}

async function submitSimulateChat() {
  const phone = document.getElementById('simSenderPhone')?.value.trim() || '081234567890';
  const name = document.getElementById('simSenderName')?.value.trim() || 'PIC Follow Up';
  const type = document.getElementById('simMessageType')?.value || 'text';
  const text = document.getElementById('simMessageText')?.value.trim() || '';
  const fileInp = document.getElementById('simFileInput');
  const file = fileInp && fileInp.files && fileInp.files[0] ? fileInp.files[0] : null;

  const btn = document.getElementById('btnSubmitSimulate');
  if (btn) {
    btn.disabled = true;
    btn.innerHTML = '<span>Mengirim simulasi...</span>';
  }

  try {
    const formData = new FormData();
    formData.append('phone', phone);
    formData.append('sender_name', name);
    formData.append('message', text);
    formData.append('media_type', type);
    if (file) {
      formData.append('file', file);
    }

    const res = await fetch('/api/watzap-simulate-receive', {
      method: 'POST',
      body: formData
    });
    const json = await res.json();

    closeSimulateChatModal();
    if (typeof showSaveToast === 'function') {
      showSaveToast('✅ Simulasi pesan masuk berhasil diterima!');
    }

    // Trigger instant webhook poll
    await pollWatzapIncomingMessages();
    renderOmniInboxModule();
    if (selectedOmniPicKey) {
      selectOmniPic(selectedOmniPicKey);
    }
  } catch (err) {
    console.error('Gagal simulasi chat:', err);
    alert('Gagal mengirim simulasi: ' + err.message);
  } finally {
    if (btn) {
      btn.disabled = false;
      btn.innerHTML = '<span>Kirim Chat Masuk</span>';
    }
  }
}

// Global Window Exports
window.switchOmniView = switchOmniView;
window.renderOmniMasterTable = renderOmniMasterTable;
window.syncMasterDataFromKeepCSV = syncMasterDataFromKeepCSV;
window.openAddPicModal = openAddPicModal;
window.openEditPicModal = openEditPicModal;
window.closePicModal = closePicModal;
window.savePicModal = savePicModal;
window.deletePicMaster = deletePicMaster;
window.setOmniFolder = setOmniFolder;
window.setOmniKeepSubTab = setOmniKeepSubTab;
window.filterOmniChats = filterOmniChats;
window.selectOmniPic = selectOmniPic;
window.renderOmniInboxModule = renderOmniInboxModule;
window.saveSingleKeepFeedback = saveSingleKeepFeedback;
window.sendOmniReply = sendOmniReply;
window.scrollOmniStreamToBottom = scrollOmniStreamToBottom;
window.handleOmniInputKey = handleOmniInputKey;
window.handleOmniInputTyping = handleOmniInputTyping;
window.formatOmniWhatsAppMessage = formatOmniWhatsAppMessage;
window.insertQuickReply = insertQuickReply;
window.handleOmniAttachmentClick = handleOmniAttachmentClick;
window.handleOmniResolveClick = handleOmniResolveClick;
window.openWhatsAppChat = openWhatsAppChat;
window.clearOmniTestChats = clearOmniTestChats;
window.generateBotAvatarSvg = generateBotAvatarSvg;
window.getOmniAvatarHtml = getOmniAvatarHtml;
window.handleOmniAvatarClick = handleOmniAvatarClick;
window.startOmniQuotedReply = startOmniQuotedReply;
window.cancelOmniQuotedReply = cancelOmniQuotedReply;
window.openOmniImageModal = openOmniImageModal;
window.closeOmniImageModal = closeOmniImageModal;
window.handleOmniFileSelected = handleOmniFileSelected;
window.removeOmniAttachment = removeOmniAttachment;
window.openSimulateChatModal = openSimulateChatModal;
window.closeSimulateChatModal = closeSimulateChatModal;
window.toggleSimMediaInputs = toggleSimMediaInputs;
window.submitSimulateChat = submitSimulateChat;
window.syncOmniChatsFromWhatsApp = syncOmniChatsFromWhatsApp;
window.parseOmniTimestamp = parseOmniTimestamp;

// ==============================================================================
// CUSTOMER SEGMENTATION & ITEM TERJUAL BASED ON FORMAT KEEP (TAB 11)
// ==============================================================================
let csChartInstances = {
  donut: null,
  topItems: null,
  branchCredit: null,
  leasing: null
};
let csFilteredData = [];
let csCurrentPage = 1;
const CS_PAGE_SIZE = 25;

function isRowKredit(row) {
  if (!row) return false;
  const userKredit = String(row['USER KREDIT'] || row.user_kredit || '').trim().toUpperCase();
  const catatan = String(row['Catatan'] || row.catatan || row['Remarks'] || row.remarks || '').trim().toUpperCase();
  const combined = `${userKredit} ${catatan}`;

  if (userKredit === 'NON KREDIT' || userKredit === 'NON-KREDIT' || userKredit === 'CASH' || userKredit === 'TUNAI' || userKredit === 'TRANSFER') {
    return false;
  }
  if (userKredit.includes('KREDIT') || userKredit.includes('LEASING') || userKredit.includes('CICILAN')) {
    return true;
  }
  const creditKeywords = ['HCI', 'HOME CREDIT', 'KREDIVO', 'AKULAKU', 'INDODANA', 'MEGAZIP', 'MEGA ZIP', 'KREDITPLUS', 'KREDIT PLUS', 'BAF', 'FIF', 'SPEKTRA', 'SPECTRA', 'AEON', 'CC ', 'KARTU KREDIT'];
  return creditKeywords.some(kw => combined.includes(kw));
}

function detectLeasingProvider(row) {
  if (!row) return 'Cash / Non-Kredit';
  const userKredit = String(row['USER KREDIT'] || row.user_kredit || '').trim().toUpperCase();
  const catatan = String(row['Catatan'] || row.catatan || row['Remarks'] || row.remarks || '').trim().toUpperCase();
  const combined = `${userKredit} ${catatan}`;

  if (combined.includes('HCI') || combined.includes('HOME CREDIT')) return 'Home Credit (HCI)';
  if (combined.includes('KREDIVO')) return 'Kredivo';
  if (combined.includes('AKULAKU')) return 'Akulaku';
  if (combined.includes('INDODANA')) return 'Indodana';
  if (combined.includes('MEGAZIP') || combined.includes('MEGA ZIP')) return 'Megazip';
  if (combined.includes('KREDITPLUS') || combined.includes('KREDIT PLUS')) return 'Kredit Plus';
  if (combined.includes('BAF')) return 'BAF';
  if (combined.includes('FIF') || combined.includes('SPEKTRA') || combined.includes('SPECTRA')) return 'FIF / Spektra';
  if (combined.includes('AEON')) return 'AEON Credit';
  if (combined.includes('CC') || combined.includes('KARTU KREDIT') || combined.includes('CIMB') || combined.includes('BCA') || combined.includes('MANDIRI') || combined.includes('BRI') || combined.includes('BNI')) return 'Kartu Kredit (CC)';
  if (isRowKredit(row)) return 'Leasing Lain';
  return 'Cash / Non-Kredit';
}

function populateCsBranchDropdown() {
  const branchSelect = document.getElementById('csFilterCabang');
  if (!branchSelect) return;
  const currentVal = branchSelect.value;
  const branches = new Set();
  (rawKeepRows || []).forEach(r => {
    const b = String(r['Cabang'] || r.cabang || '').trim().toUpperCase();
    if (b && b !== '-' && b !== 'N/A') branches.add(b);
  });
  const sortedBranches = Array.from(branches).sort();

  branchSelect.innerHTML = '<option value="ALL">Semua Cabang Toko</option>';
  sortedBranches.forEach(b => {
    const opt = document.createElement('option');
    opt.value = b;
    opt.textContent = `Cabang ${b}`;
    branchSelect.appendChild(opt);
  });
  if (currentVal && (currentVal === 'ALL' || sortedBranches.includes(currentVal))) {
    branchSelect.value = currentVal;
  }
}

function renderTab11CustomerSegmentation() {
  sanitizeCsAutofill();
  populateCsBranchDropdown();
  applyCustomerSegmentationFilters();
}

function sanitizeCsAutofill() {
  const csInp = document.getElementById('csSearchInput');
  if (!csInp) return;
  const val = (csInp.value || '').trim();
  if (val.toLowerCase().includes('superadmin') || (val.includes('@') && val.includes('.com') && !window._userExplicitTypedSearchMap['csSearchInput'])) {
    csInp.value = '';
    toggleCsClearBtn();
  }
}
window.sanitizeCsAutofill = sanitizeCsAutofill;

function toggleCsClearBtn() {
  const inp = document.getElementById('csSearchInput');
  const btn = document.getElementById('btnCsClearSearch');
  if (!btn) return;
  if (inp && inp.value.trim().length > 0) {
    btn.classList.remove('hidden');
    btn.classList.add('flex');
  } else {
    btn.classList.remove('flex');
    btn.classList.add('hidden');
  }
}
window.toggleCsClearBtn = toggleCsClearBtn;

function clearCsSearch() {
  const inp = document.getElementById('csSearchInput');
  if (inp) {
    inp.value = '';
    window._userExplicitTypedSearchMap['csSearchInput'] = false;
  }
  toggleCsClearBtn();
  applyCustomerSegmentationFilters();
}
window.clearCsSearch = clearCsSearch;

function applyCustomerSegmentationFilters() {
  const searchEl = document.getElementById('csSearchInput');
  let searchInput = (searchEl?.value || '').trim();
  // Tangkal otomatis jika browser menginjeksi kredensial superadmin@gmail.com
  if (searchInput.toLowerCase().includes('superadmin') || (searchInput.includes('@') && searchInput.includes('.com') && !window._userExplicitTypedSearchMap['csSearchInput'])) {
    if (searchEl) searchEl.value = '';
    searchInput = '';
  }
  searchInput = searchInput.toLowerCase();
  toggleCsClearBtn();

  const filterMetode = document.getElementById('csFilterMetode')?.value || 'ALL';
  const filterCabang = document.getElementById('csFilterCabang')?.value || 'ALL';
  const filterStatus = document.getElementById('csFilterStatus')?.value || 'WIN';

  const rows = rawKeepRows || [];
  csFilteredData = rows.filter(row => {
    if (filterStatus !== 'DIHAPUS GRUP' && isKeepDeletedInGroup(row)) return false;
    // 1. Search Query
    if (searchInput) {
      const nama = String(row['Nama'] || row.nama || '').toLowerCase();
      const wa = String(row['Nomor WA'] || row.nomor_wa || '').replace(/\D/g, '');
      const barang = String(row['Barang Keep'] || row.barang_keep || row['ITEM'] || row.item || '').toLowerCase();
      const pic = String(row['Nama Tim Follow Up'] || row.nama_tim_follow_up || row['Kode Sosmed'] || row.kode_sosmed || '').toLowerCase();
      const catatan = String(row['Catatan'] || row.catatan || row['Remarks'] || row.remarks || '').toLowerCase();
      const match = nama.includes(searchInput) || wa.includes(searchInput) || barang.includes(searchInput) || pic.includes(searchInput) || catatan.includes(searchInput);
      if (!match) return false;
    }

    // 2. Filter Metode (KREDIT / NON_KREDIT)
    const isCredit = isRowKredit(row);
    if (filterMetode === 'KREDIT' && !isCredit) return false;
    if (filterMetode === 'NON_KREDIT' && isCredit) return false;

    // 3. Filter Cabang
    if (filterCabang !== 'ALL') {
      const cabang = String(row['Cabang'] || row.cabang || '').trim().toUpperCase();
      if (cabang !== filterCabang) return false;
    }

    // 4. Filter Status
    if (filterStatus !== 'ALL') {
      const status = String(row['Status'] || row.status || '').trim().toUpperCase();
      if (filterStatus === 'WIN' && !status.includes('WIN')) return false;
      if (filterStatus === 'NEED_TO_CHECK' && !status.includes('NEED TO CHECK')) return false;
      if (filterStatus === 'ON_PROGRESS' && !status.includes('ON PROGRESS')) return false;
      if (filterStatus === 'LOSE' && !status.includes('LOSE')) return false;
    }

    return true;
  });

  // Calculate Metrics
  const totalKeep = csFilteredData.length;
  const totalWin = csFilteredData.filter(r => String(r['Status'] || r.status || '').toUpperCase().includes('WIN')).length;
  const totalCredit = csFilteredData.filter(r => isRowKredit(r)).length;
  const totalNonCredit = totalKeep - totalCredit;

  const convRate = totalKeep > 0 ? ((totalWin / totalKeep) * 100).toFixed(1) : '0';
  const creditRatio = totalKeep > 0 ? ((totalCredit / totalKeep) * 100).toFixed(1) : '0';
  const nonCreditRatio = totalKeep > 0 ? ((totalNonCredit / totalKeep) * 100).toFixed(1) : '0';

  // Update UI Elements
  const elTotalKeep = document.getElementById('csStatTotalKeep');
  if (elTotalKeep) elTotalKeep.textContent = totalKeep.toLocaleString('id-ID');

  const elTotalWin = document.getElementById('csStatTotalWin');
  if (elTotalWin) elTotalWin.textContent = totalWin.toLocaleString('id-ID');

  const elConv = document.getElementById('csStatWinConversionRate');
  if (elConv) elConv.textContent = `Conversion Rate: ${convRate}%`;

  const elTotalCredit = document.getElementById('csStatTotalCredit');
  if (elTotalCredit) elTotalCredit.textContent = totalCredit.toLocaleString('id-ID');

  const elCreditRatio = document.getElementById('csStatCreditRatio');
  if (elCreditRatio) elCreditRatio.textContent = `Rasio Kredit: ${creditRatio}%`;

  const elTotalNonCredit = document.getElementById('csStatTotalNonCredit');
  if (elTotalNonCredit) elTotalNonCredit.textContent = totalNonCredit.toLocaleString('id-ID');

  const elNonCreditRatio = document.getElementById('csStatNonCreditRatio');
  if (elNonCreditRatio) elNonCreditRatio.textContent = `Rasio Non-Kredit: ${nonCreditRatio}%`;

  const heroSub = document.getElementById('csHeroSubtitle');
  if (heroSub) {
    heroSub.textContent = `Analisis ${totalKeep.toLocaleString('id-ID')} transaksi format keep (${totalWin.toLocaleString('id-ID')} closing terjual)`;
  }

  // Update Donut Sub-cards
  const elDonutCreditCount = document.getElementById('csDonutCreditCount');
  if (elDonutCreditCount) elDonutCreditCount.textContent = `${totalCredit.toLocaleString('id-ID')} Unit`;
  const elDonutCreditPct = document.getElementById('csDonutCreditPct');
  if (elDonutCreditPct) elDonutCreditPct.textContent = `${creditRatio}%`;

  const elDonutNonCreditCount = document.getElementById('csDonutNonCreditCount');
  if (elDonutNonCreditCount) elDonutNonCreditCount.textContent = `${totalNonCredit.toLocaleString('id-ID')} Unit`;
  const elDonutNonCreditPct = document.getElementById('csDonutNonCreditPct');
  if (elDonutNonCreditPct) elDonutNonCreditPct.textContent = `${nonCreditRatio}%`;

  // Render Charts
  renderCsDonutChart(totalCredit, totalNonCredit);
  renderCsTopItemsChart();
  renderCsBranchCreditChart();
  renderCsLeasingChart();

  // Reset to first page and render Table
  csCurrentPage = 1;
  renderCsTable();
}

function renderCsDonutChart(kreditCount, nonKreditCount) {
  const canvas = document.getElementById('csChartCreditDonut');
  if (!canvas || typeof Chart === 'undefined') return;

  if (csChartInstances.donut) {
    csChartInstances.donut.destroy();
    csChartInstances.donut = null;
  }

  const ctx = canvas.getContext('2d');
  csChartInstances.donut = new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: ['Kredit (Leasing/Cicilan)', 'Non-Kredit (Cash/Transfer)'],
      datasets: [{
        data: [kreditCount, nonKreditCount],
        backgroundColor: ['#6366f1', '#14b8a6'],
        borderWidth: 2,
        borderColor: '#ffffff',
        hoverOffset: 6
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: {
          position: 'bottom',
          labels: {
            boxWidth: 12,
            boxHeight: 12,
            font: { size: 11, weight: 'bold' },
            padding: 14
          }
        },
        tooltip: {
          callbacks: {
            label: function(ctx) {
              const val = ctx.raw || 0;
              const total = kreditCount + nonKreditCount;
              const pct = total > 0 ? ((val / total) * 100).toFixed(1) : 0;
              return ` ${ctx.label}: ${val.toLocaleString('id-ID')} unit (${pct}%)`;
            }
          }
        }
      },
      cutout: '68%'
    }
  });
}

let csItemRegulationActive = true;

function regulateKeepItemName(rawName) {
  if (!rawName) return '';
  let str = String(rawName).trim().toUpperCase();
  if (!str || str === '-' || str === 'N/A' || str === 'NULL') return '';

  str = str.replace(/[\t\r\n]+/g, ' ');

  // 1. Remove accessory & bundle additions (+ TM, + CASE, + ADAPTOR, etc.)
  str = str.replace(/\s*\+\s*(TM|TEMPERED\s*GLASS|TG|HYDROGEL|ANTI\s*GORES|CASE|CASING|SILIKON|SOFTCASE|HARDCASE|ADAPTOR|ADAPTER|CHARGER|FAST\s*CHARGING|KABEL|HEADSET|HANDSFREE|TWS|EARPHONE|SPEAKER|OLA|BONUS|FREE|ASURANSI|G-PROTECTION|G-SMART|GPROTECT|RING|STRAP|POWERBANK|PB|TRIPOD)[^\+,\/]*/gi, '');
  str = str.replace(/\s*\+\s*[A-Z0-9\s]{1,25}$/gi, '');
  str = str.replace(/\([^\)]*(BONUS|FREE|TM|CASE|ADAPTOR|CHARGER|TG|ASURANSI)[^\)]*\)/gi, '');

  // 2. Remove RAM / Storage variants (e.g. 8/256GB, 8/256, 128GB, 256GB, 4/64, etc.)
  str = str.replace(/\b\d{1,2}\s*\/\s*\d{2,4}\s*(GB|TB)?\b/gi, '');
  str = str.replace(/\b(32|64|128|256|512)\s*(GB|TB|ROM|RAM|G)\b/gi, '');
  str = str.replace(/\b1\s*TB\b/gi, '');
  str = str.replace(/\b\d{1,2}\s*(GB|G)\s*RAM\b/gi, '');
  str = str.replace(/\bRAM\s*\d{1,2}\s*(GB|G)?\b/gi, '');
  str = str.replace(/\bROM\s*\d{2,4}\s*(GB|G)?\b/gi, '');

  // 3. Multi-word & single colors
  const colors = [
    'TITANIUM BLACK', 'TITANIUM GRAY', 'TITANIUM GREY', 'TITANIUM SILVER', 'TITANIUM GOLD', 'NATURAL TITANIUM', 'DESERT TITANIUM', 'BLACK TITANIUM', 'WHITE TITANIUM',
    'MIDNIGHT BLACK', 'PHANTOM BLACK', 'SPACE BLACK', 'STARLIGHT WHITE', 'AURORA GREEN', 'GLACIER WHITE', 'FOREST GREEN', 'TWILIGHT BLUE', 'STARLIGHT', 'MIDNIGHT',
    'LIGHT BLUE', 'DARK BLUE', 'DEEP BLUE', 'LIGHT GREEN', 'DARK GREEN', 'DEEP PURPLE', 'SPACE GRAY', 'SPACE GREY', 'ROSE GOLD', 'SUNSET GOLD', 'STARRY BLUE', 'STARRY BLACK',
    'OCEAN BLUE', 'LAKE GREEN', 'LAVENDER PURPLE', 'MINT GREEN', 'SIERRA BLUE', 'ALPINE GREEN', 'COSMIC BLACK', 'LUNAR SILVER', 'AGATE GREEN',
    'TITANIUM', 'BLACK', 'WHITE', 'HITAM', 'PUTIH', 'BLUE', 'BIRU', 'GREEN', 'HIJAU', 'GOLD', 'EMAS', 'SILVER', 'PERAK', 'PURPLE', 'UNGU', 'GREY', 'GRAY', 'ABU-ABU',
    'PINK', 'RED', 'MERAH', 'YELLOW', 'KUNING', 'ORANGE', 'JINGGA', 'LAVENDER', 'MINT', 'CREAM', 'NAVY', 'GRAPHITE', 'AGATE'
  ];
  for (const c of colors) {
    const reg = new RegExp('\\b' + c + '\\b', 'gi');
    str = str.replace(reg, '');
  }
  str = str.replace(/\b(LIGHT|DARK|DEEP)\s*$/gi, '');

  // 4. Conditions and warranty noise
  str = str.replace(/\b(NEW|SEALED|ORIGINAL|ORI|GARANSI RESMI|GARANSI|TAM|SEIN|INTER|IBOX|CPO|SECOND|BEKAS|FULLSET|UNIT ONLY)\b/gi, '');

  // 5. Brand standardizations
  str = str.replace(/\b(APL\s*IPHONE|APPLE\s*IPHONE|APL\s*IP|APPLE\s*IP|APL|IP)\b/gi, 'IPHONE');
  str = str.replace(/\b(SAMSUNG\s*GALAXY|SAM\s*GALAXY|SAM)\b/gi, 'SAMSUNG');
  str = str.replace(/\bXIAOMI\s*REDMI\b/gi, 'REDMI');
  str = str.replace(/\bIPHONE\s+IPHONE\b/gi, 'IPHONE');
  str = str.replace(/\bSAMSUNG\s+SAMSUNG\b/gi, 'SAMSUNG');
  str = str.replace(/\bOPPO\s+OPPO\b/gi, 'OPPO');
  str = str.replace(/\bVIVO\s+VIVO\b/gi, 'VIVO');
  str = str.replace(/\bREALME\s+REALME\b/gi, 'REALME');
  str = str.replace(/\bREDMI\s+REDMI\b/gi, 'REDMI');
  str = str.replace(/\bINFINIX\s+INFINIX\b/gi, 'INFINIX');
  str = str.replace(/\bTECNO\s+TECNO\b/gi, 'TECNO');

  // Starlink standardization
  if (str.includes('STARLINK')) {
    if (str.includes('ROUTER')) str = 'ROUTER STARLINK';
    else str = 'STARLINK STANDARD KIT';
  }

  // Accessories prefixes
  if (str.startsWith('SG TMPR') || str.startsWith('TG ') || str.startsWith('TEMPERED GLASS')) {
    str = str.replace(/^SG\s*TMPR/gi, 'TEMPERED GLASS');
  }
  if (str.startsWith('SLK ') || str.startsWith('SILIKON ') || str.startsWith('CASE ')) {
    str = str.replace(/^SLK\s*/gi, 'CASE ');
  }

  // Remove parenthesis, brackets, trailing symbols, extra spaces
  str = str.replace(/[\(\)\[\]\{\}\*#]/g, ' ');
  str = str.replace(/\s*-\s*$/, '');
  str = str.replace(/^\s*-\s*/, '');
  str = str.replace(/\s+/g, ' ').trim();

  return str;
}

function toggleCsItemRegulation() {
  csItemRegulationActive = !csItemRegulationActive;
  const lbl = document.getElementById('csItemRegulationLabel');
  if (lbl) {
    lbl.textContent = csItemRegulationActive ? 'Model Ter-Regulasi (ON)' : 'Nama Varian Asli (OFF)';
  }
  const btn = document.getElementById('btnToggleCsItemRegulation');
  if (btn) {
    if (csItemRegulationActive) {
      btn.className = 'inline-flex items-center gap-1 rounded-full bg-indigo-50 border border-indigo-200/80 px-2.5 py-0.5 text-[10px] font-bold text-indigo-700 hover:bg-indigo-100 transition shadow-2xs cursor-pointer';
    } else {
      btn.className = 'inline-flex items-center gap-1 rounded-full bg-slate-100 border border-slate-200 px-2.5 py-0.5 text-[10px] font-bold text-slate-600 hover:bg-slate-200 transition shadow-2xs cursor-pointer';
    }
  }
  renderCsTopItemsChart();
  renderCsTable();
}

function renderCsTopItemsChart() {
  const canvas = document.getElementById('csChartTopItems');
  if (!canvas || typeof Chart === 'undefined') return;

  if (csChartInstances.topItems) {
    csChartInstances.topItems.destroy();
    csChartInstances.topItems = null;
  }

  // Count items sold/kept with regulation support
  const itemMap = new Map();
  const variantsMap = new Map();

  csFilteredData.forEach(r => {
    let rawName = String(r['Barang Keep'] || r.barang_keep || r['ITEM'] || r.item || '').trim();
    if (!rawName || rawName === '-' || rawName.toUpperCase() === 'N/A') return;
    
    let displayName = rawName.toUpperCase().replace(/\s+/g, ' ');
    if (csItemRegulationActive) {
      const reg = regulateKeepItemName(rawName);
      if (reg) displayName = reg;
    }

    itemMap.set(displayName, (itemMap.get(displayName) || 0) + 1);

    if (!variantsMap.has(displayName)) {
      variantsMap.set(displayName, new Set());
    }
    variantsMap.get(displayName).add(rawName);
  });

  const sortedItems = Array.from(itemMap.entries())
    .sort((a, b) => b[1] - a[1])
    .slice(0, 10);

  const labels = sortedItems.map(item => item[0].length > 26 ? item[0].slice(0, 24) + '...' : item[0]);
  const counts = sortedItems.map(item => item[1]);

  const ctx = canvas.getContext('2d');
  csChartInstances.topItems = new Chart(ctx, {
    type: 'bar',
    data: {
      labels: labels,
      datasets: [{
        label: 'Jumlah Terjual (Unit)',
        data: counts,
        backgroundColor: [
          '#ec4899', '#f43f5e', '#fb7185', '#8b5cf6', '#a855f7',
          '#6366f1', '#3b82f6', '#06b6d4', '#14b8a6', '#10b981'
        ],
        borderRadius: 6
      }]
    },
    options: {
      indexAxis: 'y',
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            title: function(items) {
              const idx = items[0]?.dataIndex;
              return sortedItems[idx] ? sortedItems[idx][0] : '';
            },
            label: function(ctx) {
              const item = sortedItems[ctx.dataIndex];
              return ` Total Terjual: ${item[1]} unit`;
            },
            afterLabel: function(ctx) {
              const item = sortedItems[ctx.dataIndex];
              const variants = variantsMap.get(item[0]);
              if (variants && variants.size > 1) {
                const list = Array.from(variants).slice(0, 2).join(', ');
                return ` Varian: ${list}${variants.size > 2 ? ' (+ ' + (variants.size - 2) + ' lainnya)' : ''}`;
              }
              return '';
            }
          }
        }
      },
      scales: {
        x: {
          beginAtZero: true,
          grid: { color: '#f1f5f9' },
          ticks: { font: { size: 10 } }
        },
        y: {
          grid: { display: false },
          ticks: { font: { size: 10, weight: '600' } }
        }
      }
    }
  });
}

function renderCsBranchCreditChart() {
  const canvas = document.getElementById('csChartBranchCredit');
  if (!canvas || typeof Chart === 'undefined') return;

  if (csChartInstances.branchCredit) {
    csChartInstances.branchCredit.destroy();
    csChartInstances.branchCredit = null;
  }

  // Group by Branch: { [branch]: { credit: 0, nonCredit: 0 } }
  const branchMap = {};
  csFilteredData.forEach(r => {
    let b = String(r['Cabang'] || r.cabang || '').trim().toUpperCase();
    if (!b || b === '-' || b === 'N/A') b = 'LAINNYA';
    if (!branchMap[b]) branchMap[b] = { credit: 0, nonCredit: 0 };
    if (isRowKredit(r)) {
      branchMap[b].credit++;
    } else {
      branchMap[b].nonCredit++;
    }
  });

  const sortedBranches = Object.keys(branchMap).sort((a, b) => {
    const totalA = branchMap[a].credit + branchMap[a].nonCredit;
    const totalB = branchMap[b].credit + branchMap[b].nonCredit;
    return totalB - totalA;
  }).slice(0, 10);

  const creditData = sortedBranches.map(b => branchMap[b].credit);
  const nonCreditData = sortedBranches.map(b => branchMap[b].nonCredit);

  const ctx = canvas.getContext('2d');
  csChartInstances.branchCredit = new Chart(ctx, {
    type: 'bar',
    data: {
      labels: sortedBranches,
      datasets: [
        {
          label: 'Kredit',
          data: creditData,
          backgroundColor: '#6366f1',
          borderRadius: 4
        },
        {
          label: 'Non-Kredit / Cash',
          data: nonCreditData,
          backgroundColor: '#14b8a6',
          borderRadius: 4
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: {
          position: 'top',
          labels: { boxWidth: 12, font: { size: 11, weight: 'bold' } }
        },
        tooltip: {
          callbacks: {
            label: function(ctx) {
              return ` ${ctx.dataset.label}: ${ctx.raw} unit`;
            }
          }
        }
      },
      scales: {
        x: {
          stacked: true,
          grid: { display: false },
          ticks: { font: { size: 11, weight: 'bold' } }
        },
        y: {
          stacked: true,
          beginAtZero: true,
          grid: { color: '#f1f5f9' },
          ticks: { font: { size: 10 } }
        }
      }
    }
  });
}

function renderCsLeasingChart() {
  const canvas = document.getElementById('csChartLeasing');
  if (!canvas || typeof Chart === 'undefined') return;

  if (csChartInstances.leasing) {
    csChartInstances.leasing.destroy();
    csChartInstances.leasing = null;
  }

  // Count credit providers among credit rows only
  const providerMap = {};
  let totalCreditCount = 0;
  csFilteredData.forEach(r => {
    if (!isRowKredit(r)) return;
    totalCreditCount++;
    const prov = detectLeasingProvider(r);
    providerMap[prov] = (providerMap[prov] || 0) + 1;
  });

  const sortedProviders = Object.entries(providerMap).sort((a, b) => b[1] - a[1]);
  const labels = sortedProviders.map(p => p[0]);
  const counts = sortedProviders.map(p => p[1]);

  const colors = [
    '#8b5cf6', '#ec4899', '#3b82f6', '#f59e0b', '#10b981',
    '#06b6d4', '#6366f1', '#64748b'
  ];

  const ctx = canvas.getContext('2d');
  csChartInstances.leasing = new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: labels.length > 0 ? labels : ['Belum Ada Transaksi Kredit'],
      datasets: [{
        data: counts.length > 0 ? counts : [1],
        backgroundColor: counts.length > 0 ? colors.slice(0, labels.length) : ['#e2e8f0'],
        borderWidth: 2,
        borderColor: '#ffffff'
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: {
          position: 'bottom',
          labels: { boxWidth: 10, font: { size: 10, weight: '600' }, padding: 8 }
        }
      },
      cutout: '60%'
    }
  });

  // Top summary text
  const summaryEl = document.getElementById('csLeasingTopSummary');
  if (summaryEl) {
    if (sortedProviders.length > 0) {
      const top3 = sortedProviders.slice(0, 3).map(p => {
        const pct = totalCreditCount > 0 ? ((p[1] / totalCreditCount) * 100).toFixed(0) : 0;
        return `<span class="inline-flex items-center gap-1 font-bold text-slate-700"><b>${p[0]}</b> (${p[1]} unit / ${pct}%)</span>`;
      }).join(' &bull; ');
      summaryEl.innerHTML = `<div class="text-[11px] text-slate-500 font-medium">Top Mitra Kredit: ${top3}</div>`;
    } else {
      summaryEl.innerHTML = '<div class="text-[11px] text-slate-400">Belum ada rincian mitra kredit pada filter saat ini.</div>';
    }
  }
}

function renderCsTable() {
  const tbody = document.getElementById('csTableBody');
  if (!tbody) return;

  const total = csFilteredData.length;
  const totalPages = Math.ceil(total / CS_PAGE_SIZE) || 1;
  if (csCurrentPage > totalPages) csCurrentPage = totalPages;
  if (csCurrentPage < 1) csCurrentPage = 1;

  const startIdx = (csCurrentPage - 1) * CS_PAGE_SIZE;
  const endIdx = Math.min(startIdx + CS_PAGE_SIZE, total);
  const pageRows = csFilteredData.slice(startIdx, endIdx);

  // Update Count Badge & Pagination
  const countBadge = document.getElementById('csTableCountBadge');
  if (countBadge) countBadge.textContent = `Menampilkan ${pageRows.length} dari ${total.toLocaleString('id-ID')} Data`;

  const infoEl = document.getElementById('csPaginationInfo');
  if (infoEl) {
    if (total === 0) {
      infoEl.textContent = 'Menampilkan 0 dari 0 Transaksi';
    } else {
      infoEl.textContent = `Menampilkan ${(startIdx + 1).toLocaleString('id-ID')} - ${endIdx.toLocaleString('id-ID')} dari ${total.toLocaleString('id-ID')} Transaksi`;
    }
  }

  const pageText = document.getElementById('csCurrentPageText');
  if (pageText) pageText.textContent = `Halaman ${csCurrentPage} / ${totalPages}`;

  const btnPrev = document.getElementById('btnCsPrev');
  if (btnPrev) btnPrev.disabled = csCurrentPage <= 1;

  const btnNext = document.getElementById('btnCsNext');
  if (btnNext) btnNext.disabled = csCurrentPage >= totalPages;

  if (pageRows.length === 0) {
    tbody.innerHTML = `
      <tr>
        <td colspan="9" class="py-12 text-center text-slate-400 text-xs font-medium">
          <div class="flex flex-col items-center justify-center gap-2">
            <svg class="size-8 text-slate-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
            <span>Tidak ditemukan transaksi format keep yang sesuai filter.</span>
          </div>
        </td>
      </tr>
    `;
    return;
  }

  const html = pageRows.map((r, i) => {
    const rowNo = startIdx + i + 1;
    const nama = (r['Nama'] || r.nama || '-').trim();
    const rawWA = String(r['Nomor WA'] || r.nomor_wa || '').trim();
    const cleanWA = rawWA.replace(/\D/g, '');
    let displayWA = rawWA || '-';
    if (cleanWA.startsWith('0')) displayWA = '+62 ' + cleanWA.slice(1);
    else if (cleanWA.startsWith('62')) displayWA = '+' + cleanWA;

    const barang = (r['Barang Keep'] || r.barang_keep || r['ITEM'] || r.item || '-').trim();
    const cabang = (r['Cabang'] || r.cabang || '-').trim().toUpperCase();
    const isCredit = isRowKredit(r);
    const leasing = detectLeasingProvider(r);
    const catatan = (r['Catatan'] || r.catatan || r['Remarks'] || r.remarks || '-').trim();
    const pic = (r['Nama Tim Follow Up'] || r.nama_tim_follow_up || r['Kode Sosmed'] || r.kode_sosmed || '-').trim();
    const tanggal = (r['Timestamp'] || r.keep_timestamp || '-').trim();
    const status = String(r['Status'] || r.status || '').trim().toUpperCase();

    // Initials for avatar
    const initials = nama.split(' ').slice(0, 2).map(w => w[0] || '').join('').toUpperCase() || 'CS';

    // Status Badge Styling
    let statusBadge = '<span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-600">MENUNGGU</span>';
    if (status.includes('WIN')) {
      statusBadge = '<span class="inline-flex items-center gap-1 rounded-md bg-emerald-50 border border-emerald-200 px-2 py-0.5 text-[10px] font-bold text-emerald-700">✓ WIN / DEAL</span>';
    } else if (status.includes('CHECK')) {
      statusBadge = '<span class="inline-flex items-center gap-1 rounded-md bg-amber-50 border border-amber-200 px-2 py-0.5 text-[10px] font-bold text-amber-700">⏳ NEED TO CHECK</span>';
    } else if (status.includes('PROGRESS')) {
      statusBadge = '<span class="inline-flex items-center gap-1 rounded-md bg-blue-50 border border-blue-200 px-2 py-0.5 text-[10px] font-bold text-blue-700">⚡ ON PROGRESS</span>';
    } else if (status.includes('LOSE')) {
      statusBadge = '<span class="inline-flex items-center gap-1 rounded-md bg-rose-50 border border-rose-200 px-2 py-0.5 text-[10px] font-bold text-rose-700">✕ LOSE</span>';
    }

    // Payment Method Badge
    const methodBadge = isCredit
      ? '<span class="inline-flex items-center gap-1 rounded-md bg-indigo-50 border border-indigo-200 px-2 py-0.5 text-[10px] font-bold text-indigo-700">💳 KREDIT</span>'
      : '<span class="inline-flex items-center gap-1 rounded-md bg-teal-50 border border-teal-200 px-2 py-0.5 text-[10px] font-bold text-teal-700">💵 CASH</span>';

    // WA Click link
    const waLink = cleanWA.length >= 8
      ? `https://wa.me/${cleanWA.startsWith('0') ? '62' + cleanWA.slice(1) : cleanWA}`
      : null;

    const regModel = (typeof regulateKeepItemName === 'function') ? regulateKeepItemName(barang) : '';

    return `
      <tr class="hover:bg-slate-50/70 transition">
        <td class="py-3 px-4 text-center font-bold text-slate-500 text-[11px]">${rowNo}</td>
        <td class="py-3 px-4">
          <div class="flex items-center gap-2.5">
            <div class="grid size-7 shrink-0 place-items-center rounded-lg bg-slate-900 text-[10px] font-black text-white">
              ${initials}
            </div>
            <div>
              <div class="font-bold text-slate-900">${nama}</div>
              ${waLink ? `
                <a href="${waLink}" target="_blank" class="inline-flex items-center gap-1 text-[11px] font-medium text-emerald-600 hover:text-emerald-700 hover:underline">
                  <span>${displayWA}</span>
                </a>
              ` : `<span class="text-[11px] text-slate-400">${displayWA}</span>`}
            </div>
          </div>
        </td>
        <td class="py-3 px-4">
          <div class="font-bold text-slate-800">${barang}</div>
          ${regModel && regModel !== barang.toUpperCase() ? `
            <div class="mt-0.5 inline-flex items-center gap-1 rounded bg-indigo-50 border border-indigo-100/80 px-1.5 py-0.2 text-[9px] font-bold text-indigo-700">
              <span>Model: ${regModel}</span>
            </div>
          ` : ''}
        </td>
        <td class="py-3 px-4 text-center">
          <span class="inline-flex items-center rounded-lg bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-700 border border-slate-200">${cabang}</span>
        </td>
        <td class="py-3 px-4 text-center">${methodBadge}</td>
        <td class="py-3 px-4 text-center">${statusBadge}</td>
        <td class="py-3 px-4">
          <div class="font-semibold text-slate-800 text-[11px]">${leasing}</div>
          ${catatan !== '-' && catatan !== leasing ? `<div class="text-[10px] text-slate-400 truncate max-w-[200px]" title="${catatan}">${catatan}</div>` : ''}
        </td>
        <td class="py-3 px-4">
          <span class="rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-600">${pic}</span>
        </td>
        <td class="py-3 px-4 text-center text-[10px] text-slate-500 font-medium whitespace-nowrap">${tanggal}</td>
      </tr>
    `;
  }).join('');

  tbody.innerHTML = html;
}

function changeCsPage(dir) {
  csCurrentPage += dir;
  renderCsTable();
}

function refreshCustomerSegmentationData() {
  loadKeepData(() => {
    renderTab11CustomerSegmentation();
  });
}

// Global Window Exports for Customer Segmentation
window.renderTab11CustomerSegmentation = renderTab11CustomerSegmentation;
window.applyCustomerSegmentationFilters = applyCustomerSegmentationFilters;
window.refreshCustomerSegmentationData = refreshCustomerSegmentationData;
window.changeCsPage = changeCsPage;
window.isRowKredit = isRowKredit;
window.detectLeasingProvider = detectLeasingProvider;


// ==========================================================================
// DASHBOARD KINERJA FORMAT KEEP ADMIN SOSMED (TAB 4)
// ==========================================================================
let currentKeepViewMode = 'table'; // 'table' | 'dashboard'

function switchKeepView(mode) {
  currentKeepViewMode = mode;
  const tableContainer = document.getElementById('keepTableViewContainer');
  const dashContainer = document.getElementById('keepAdminDashboardContainer');
  const btnTable = document.getElementById('btnKeepViewTable');
  const btnDash = document.getElementById('btnKeepViewDashboard');

  if (mode === 'dashboard') {
    if (tableContainer) tableContainer.style.display = 'none';
    if (dashContainer) dashContainer.style.display = 'block';

    if (btnTable) {
      btnTable.className = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-800 cursor-pointer';
    }
    if (btnDash) {
      btnDash.className = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all bg-white text-brand-700 shadow-xs cursor-pointer';
    }
    const sInput = document.getElementById('dashAdminSearchInput');
    if (sInput) {
      sInput.value = '';
      sInput.setAttribute('autocomplete', 'off');
      sInput.setAttribute('aria-autocomplete', 'none');
    }
    renderKeepAdminDashboard();
  } else {
    if (tableContainer) tableContainer.style.display = 'block';
    if (dashContainer) dashContainer.style.display = 'none';

    if (btnTable) {
      btnTable.className = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all bg-white text-slate-800 shadow-xs cursor-pointer';
    }
    if (btnDash) {
      btnDash.className = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-800 cursor-pointer';
    }
  }
}

function matchRowToKaryawan(row, masterEmployees) {
  if (!row) return null;
  const list = Array.isArray(masterEmployees) && masterEmployees.length > 0 
    ? masterEmployees 
    : (typeof getMasterSales === 'function' ? getMasterSales() : DEFAULT_SALES_MASTER);

  if (!list || list.length === 0) return null;

  const sender = String(row['Sender'] || row.sender || '').trim();
  const remarks = String(row['Remarks'] || row.remarks || '').trim();
  const kodeSosmed = String(row['Kode Sosmed'] || row.kode_sosmed || '').trim();
  const cleanKode = kodeSosmed.trim().toUpperCase();

  // 1. PRIORITAS UTAMA: Cocokkan langsung dari "Kode Sosmed" (Berlaku untuk SEMUA SOSMED 1 s/d 23 & Kode Sales)
  // Pesan WhatsApp yang diforward oleh bot "WHATSAPP COEX" / "GADGET MART" tetap terdeteksi 100% sesuai admin aslinya.
  if (cleanKode && cleanKode !== '-' && cleanKode !== 'UNDEFINED') {
    for (const emp of list) {
      if (!emp) continue;
      const empName = String(emp.name || '').trim().toUpperCase();
      const empCode = String(emp.code || emp.nik || '').trim().toUpperCase();

      // A. Match Kode Sales Resmi (misal: BJM.SOS.004, BJM.SOS.017) atau angka murni
      if (empCode && empCode !== '-' && empCode !== 'BJM.SOS.000') {
        if (cleanKode.includes(empCode)) {
          return emp;
        }
        const numMatch = empCode.match(/\d+$/);
        if (numMatch) {
          const numVal = parseInt(numMatch[0], 10);
          const sosmedPattern = new RegExp('\\b(?:SOSMED|SOS)\\s*0*' + numVal + '\\b', 'i');
          if (sosmedPattern.test(cleanKode) || cleanKode === String(numVal)) {
            return emp;
          }
        }
      }

      // B. Match Nama Admin di Kode Sosmed (misal: "SOSMED MARLINA", "SIFA", "SOSMED 17 - MARLINA")
      if (empName && empName !== 'NOL' && empName !== 'ADMIN') {
        const nameRegex = new RegExp('\\b' + empName + '\\b', 'i');
        if (nameRegex.test(cleanKode)) {
          return emp;
        }
        if ((empName === 'SIFA' || empName === 'SHIFA') && /\b(?:SIFA|SHIFA)\b/i.test(cleanKode)) {
          return emp;
        }
      }
    }
  }

  // 2. PRIORITAS KEDUA: Cocokkan dari "Remarks" (Catatan Admin Sosmed)
  const cleanRemarks = remarks.replace(/^(?:admin\s+sosmed|admin|sosmed)\s*[-:]*\s*/i, '')
                              .replace(/[-_]/g, ' ')
                              .trim();
  const upperRemarks = cleanRemarks.toUpperCase();

  if (upperRemarks && upperRemarks !== '-' && upperRemarks !== 'UNDEFINED') {
    for (const emp of list) {
      if (!emp) continue;
      const empName = String(emp.name || '').trim().toUpperCase();
      const empCode = String(emp.code || emp.nik || '').trim().toUpperCase();

      if (empCode && empCode !== '-' && empCode !== 'BJM.SOS.000') {
        if (upperRemarks.includes(empCode)) {
          return emp;
        }
        const numMatch = empCode.match(/\d+$/);
        if (numMatch) {
          const numVal = parseInt(numMatch[0], 10);
          const sosmedPattern = new RegExp('\\b(?:SOSMED|SOS)\\s*0*' + numVal + '\\b', 'i');
          if (sosmedPattern.test(upperRemarks) || upperRemarks === String(numVal)) {
            return emp;
          }
        }
      }

      if (empName && empName !== 'NOL' && empName !== 'ADMIN') {
        if (upperRemarks === empName) return emp;
        const nameRegex = new RegExp('\\b' + empName + '\\b', 'i');
        if (nameRegex.test(upperRemarks)) return emp;
        if ((empName === 'SIFA' || empName === 'SHIFA') && /\b(?:SIFA|SHIFA)\b/i.test(upperRemarks)) return emp;
      }
    }
  }

  // 3. PRIORITAS KETIGA: Cocokkan dari nama "Sender" WhatsApp
  // Hanya jika Sender bukan entitas bot / gateway luar
  const ignorePatterns = [
    /WHATSAPP\s+COEX/i,
    /\bADIRA\b/i,
    /GADGET\s*MART/i,
    /\bUNKNOWN\b/i,
    /\bSUPERADMIN\b/i,
    /\bBOT\b/i,
    /\bSYSTEM\b/i
  ];

  const isIgnoredSender = ignorePatterns.some(rx => rx.test(sender));

  if (!isIgnoredSender && sender) {
    const cleanSender = sender.replace(/^(?:admin\s+sosmed|admin|sosmed)\s*[-:]*\s*/i, '')
                              .replace(/[-_]/g, ' ')
                              .trim();
    const upperSender = cleanSender.toUpperCase();

    // Normalisasi nomor telepon
    const senderPhoneDigits = sender.replace(/\D/g, '');
    const normSenderPhone = senderPhoneDigits.startsWith('62') ? ('0' + senderPhoneDigits.slice(2)) : senderPhoneDigits;

    for (const emp of list) {
      if (!emp || !emp.name) continue;
      const empName = String(emp.name).trim().toUpperCase();
      if (!empName || empName === 'NOL' || empName === 'ADMIN') continue;

      // A. Pencocokan nomor telepon jika nomor WA tersimpan di master karyawan
      if (emp.phone && normSenderPhone.length >= 9) {
        const empPhoneDigits = String(emp.phone).replace(/\D/g, '');
        const normEmpPhone = empPhoneDigits.startsWith('62') ? ('0' + empPhoneDigits.slice(2)) : empPhoneDigits;
        if (normEmpPhone && normEmpPhone === normSenderPhone) {
          return emp;
        }
      }

      // B. Exact match nama
      if (upperSender === empName) return emp;

      // C. Khusus variasi umum ejaan SIFA <-> SHIFA
      if (empName === 'SIFA' || empName === 'SHIFA') {
        if (upperSender === 'SIFA' || upperSender === 'SHIFA' || /\b(?:SIFA|SHIFA)\b/i.test(upperSender)) return emp;
      }

      // D. Word boundary match berdasarkan token nama utama (panjang >= 3 huruf)
      const tokens = empName.split(/\s+/).filter(t => t.length >= 3 && !['PUTRI', 'AULIA', 'SARI', 'PRATAMA', 'WIJAYA', 'ADMIN'].includes(t));
      for (const tok of tokens) {
        const tokRegex = new RegExp('\\b' + tok + '\\b', 'i');
        if (tokRegex.test(upperSender)) return emp;
      }

      // E. Match kode sales di Sender
      const empCode = String(emp.code || emp.nik || '').trim().toUpperCase();
      if (empCode && empCode !== '-' && empCode !== 'BJM.SOS.000') {
        if (upperSender.includes(empCode)) return emp;
        const numMatch = empCode.match(/\d+$/);
        if (numMatch) {
          const numVal = parseInt(numMatch[0], 10);
          const sosmedPattern = new RegExp('\\b(?:SOSMED|SOS)\\s*0*' + numVal + '\\b', 'i');
          if (sosmedPattern.test(upperSender)) return emp;
        }
      }
    }
  }

  return null;
}

function resolveAdminSosmedName(row) {
  if (!row) return 'TIDAK TERIDENTIFIKASI';
  const masterEmployees = (typeof getMasterSales === 'function') ? getMasterSales() : DEFAULT_SALES_MASTER;
  const emp = matchRowToKaryawan(row, masterEmployees);
  if (emp && emp.name) {
    return emp.name.toUpperCase();
  }
  return null;
}

function renderKeepAdminDashboard() {
  const dashContainer = document.getElementById('keepAdminDashboardContainer');
  if (!dashContainer || dashContainer.style.display === 'none') return;

  const rows = (typeof rawKeepRows !== 'undefined' && Array.isArray(rawKeepRows)) ? rawKeepRows : [];
  if (rows.length === 0) {
    const tbody = document.getElementById('dashAdminTableBody');
    if (tbody) {
      tbody.innerHTML = '<tr><td colspan="11" class="py-12 text-center text-slate-400">Belum ada data Format Keep untuk dianalisis.</td></tr>';
    }
    return;
  }

  // Ambil daftar karyawan resmi dari master data (Karyawan & Bobot KPI)
  const masterEmployees = (typeof getMasterSales === 'function') ? getMasterSales() : DEFAULT_SALES_MASTER;

  // 1. Populate Filter Cabang jika belum terisi
  const cabangFilterEl = document.getElementById('dashAdminCabangFilter');
  if (cabangFilterEl && cabangFilterEl.options.length <= 1) {
    const branchesSet = new Set();
    rows.forEach(r => {
      const cab = String(r['Cabang'] || r.cabang || '').trim().toUpperCase();
      if (cab && cab !== '-' && cab !== 'UNDEFINED') branchesSet.add(cab);
    });
    const sortedCab = Array.from(branchesSet).sort();
    sortedCab.forEach(c => {
      const opt = document.createElement('option');
      opt.value = c;
      opt.textContent = '🏢 ' + c;
      cabangFilterEl.appendChild(opt);
    });
  }

  // 2. Baca Nilai Filter
  const periodVal = document.getElementById('dashAdminPeriodFilter')?.value || 'THIS_MONTH';
  const cabangVal = document.getElementById('dashAdminCabangFilter')?.value || 'ALL';
  const sInputEl = document.getElementById('dashAdminSearchInput');
  let searchVal = (sInputEl?.value || '').trim();

  // Bulletproof Anti-Autofill: Segera bersihkan jika browser mengisi email/superadmin login
  if (searchVal.toLowerCase().includes('superadmin') || 
      searchVal.includes('@') || 
      searchVal.toLowerCase().includes('.com') || 
      searchVal.toLowerCase() === 'admin') {
    if (sInputEl) sInputEl.value = '';
    searchVal = '';
  }
  searchVal = searchVal.toLowerCase();

  const now = new Date();
  const todayStr = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
  const currentYearMonth = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
  const sevenDaysAgo = new Date(now.getTime() - (7 * 24 * 60 * 60 * 1000));
  const idMonths = ['januari', 'februari', 'maret', 'april', 'mei', 'juni', 'juli', 'agustus', 'september', 'oktober', 'november', 'desember'];
  const enMonths = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];
  const curYear = now.getFullYear();
  const curMonthIdx = now.getMonth();
  const curMonthPad = String(curMonthIdx + 1).padStart(2, '0');
  const curYearShort = String(curYear).slice(-2);
  const curIdMonth = idMonths[curMonthIdx];
  const curEnMonth = enMonths[curMonthIdx];

  // 3. Filter Data - HANYA mengambil baris reguler (Marketplace ONLINE dipisah) & terdaftar di Karyawan (kecuali keep dihapus dari grup WA)
  const filtered = rows.filter(r => {
    if (isKeepDeletedInGroup(r)) return false;
    if (typeof isMarketplaceKeep === 'function' && isMarketplaceKeep(r)) return false;
    // 0. Filter Karyawan Resmi (Abaikan WHATSAPP COEX, ADIRA, GADGET MART, unknown, dll)
    const emp = matchRowToKaryawan(r, masterEmployees);
    if (!emp) return false;
    r._matchedEmp = emp;

    // A. Filter Periode
    const ts = String(r['Timestamp'] || r.keep_timestamp || '').trim();
    const pStr = String(r['PERIODE'] || '').trim().toLowerCase();
    const isCurrentPeriod = pStr.includes(`${curIdMonth} ${curYear}`)
      || pStr.includes(`${curIdMonth}-${curYearShort}`)
      || pStr.includes(`${curEnMonth.slice(0, 3)} ${curYear}`)
      || pStr.includes(`${curMonthPad}-${curYear}`);

    if (periodVal === 'THIS_MONTH') {
      if (!isCurrentPeriod && !ts.startsWith(currentYearMonth) && !ts.includes(`/${String(now.getMonth() + 1).padStart(2, '0')}/${now.getFullYear()}`)) {
        const d = (typeof parseKeepDateObj === 'function') ? parseKeepDateObj(ts) : null;
        if (!d || d.getFullYear() !== now.getFullYear() || d.getMonth() !== now.getMonth()) return false;
      }
    } else if (periodVal === 'TODAY') {
      const d = (typeof parseKeepDateObj === 'function') ? parseKeepDateObj(ts) : null;
      if (!d) return false;
      const dStr = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
      if (dStr !== todayStr) return false;
    } else if (periodVal === 'LAST_7_DAYS') {
      const d = (typeof parseKeepDateObj === 'function') ? parseKeepDateObj(ts) : null;
      if (!d || d < sevenDaysAgo) return false;
    }

    // B. Filter Cabang
    if (cabangVal !== 'ALL') {
      const cab = String(r['Cabang'] || r.cabang || '').trim().toUpperCase();
      if (cab !== cabangVal) return false;
    }

    // C. Filter Search
    if (searchVal) {
      const adminName = (emp.name || '').toLowerCase();
      const adminCode = (emp.code || emp.nik || '').toLowerCase();
      const sender = String(r['Sender'] || r.sender || '').toLowerCase();
      const remarks = String(r['Remarks'] || r.remarks || '').toLowerCase();
      if (!adminName.includes(searchVal) && !adminCode.includes(searchVal) && !sender.includes(searchVal) && !remarks.includes(searchVal)) {
        return false;
      }
    }

    return true;
  });

  // 4. Agregasi Statistik per Admin Sosmed Resmi
  const adminStatsMap = {};
  let totalFilteredKeep = filtered.length;
  let totalFilteredWin = 0;
  let totalFilteredProgress = 0;
  let totalFilteredLose = 0;
  let totalFilteredPending = 0;
  let totalFilteredFinished = 0;

  filtered.forEach(r => {
    const emp = r._matchedEmp || matchRowToKaryawan(r, masterEmployees);
    if (!emp) return;

    const adminKey = emp.name.toUpperCase();
    if (!adminStatsMap[adminKey]) {
      adminStatsMap[adminKey] = {
        name: emp.name.toUpperCase(),
        code: emp.code || emp.nik || 'BJM.SOS',
        level: emp.level || 'Karyawan',
        cabang: emp.cabang || '-',
        active: emp.active !== false,
        total: 0,
        win: 0,
        progress: 0,
        lose: 0,
        pending: 0,
        kredit: 0,
        nonKredit: 0,
        cabangCounts: {}
      };
    }

    const st = adminStatsMap[adminKey];
    st.total++;

    const status = resolveEffectiveKeepStatus(r);
    if (status === 'WIN') {
      st.win++;
      totalFilteredWin++;
      totalFilteredFinished++;
    } else if (status.includes('PROGRESS')) {
      st.progress++;
      totalFilteredProgress++;
    } else if (status === 'LOSE' || status === 'TAKE OUT' || status === 'DOUBLE KEEP' || status.includes('CANCEL') || status.includes('BATAL')) {
      st.lose++;
      totalFilteredLose++;
      totalFilteredFinished++;
    } else {
      st.pending++;
      totalFilteredPending++;
    }

    // Komposisi Kredit vs Non Kredit
    const uk = String(r['USER KREDIT'] || r.user_kredit || '').trim().toUpperCase();
    if (uk.includes('KREDIT') && !uk.includes('NON')) {
      st.kredit++;
    } else {
      st.nonKredit++;
    }

    // Cabang
    const cab = String(r['Cabang'] || r.cabang || '-').trim().toUpperCase() || '-';
    st.cabangCounts[cab] = (st.cabangCounts[cab] || 0) + 1;
  });

  // 5. Update KPI Highlight Cards (Standar Konversi: Total WIN / Total Keep, 2 desimal)
  const overallClosingRate = formatKeepClosingRate(totalFilteredWin, totalFilteredKeep);

  const winShare = formatKeepClosingRate(totalFilteredWin, totalFilteredKeep);

  const adminList = Object.values(adminStatsMap);

  // 1. Hitung Closing Rate dasar untuk setiap admin
  adminList.forEach(adm => {
    adm.closingRate = adm.total > 0 ? ((adm.win / adm.total) * 100) : 0;
  });

  // 2. Tentukan benchmark tim untuk normalisasi adil
  const maxKeep = Math.max(...adminList.map(a => a.total), 0);
  const qualifyingRates = adminList.filter(a => a.total >= 5).map(a => a.closingRate);
  const maxRate = qualifyingRates.length > 0 ? Math.max(...qualifyingRates) : 100;

  // 3. Hitung Skor Performa Kombinasi: (Closing Rate 60%) + (Skor Volume Keep 40%)
  adminList.forEach(adm => {
    // Skor Volume (0 - 100 poin): Rasio volume keep terhadap admin paling produktif
    const volScore = maxKeep > 0 ? ((adm.total / maxKeep) * 100) : 0;

    // Skor Closing Rate (0 - 100 poin): Rasio efektivitas closing terhadap benchmark tim
    const rawRateScore = maxRate > 0 ? ((adm.closingRate / maxRate) * 100) : 0;

    // Confidence Dampening: Jika keep < 5 (sample terlalu kecil), bobot closing rate disesuaikan proporsional
    const confidence = adm.total >= 5 ? 1.0 : (adm.total > 0 ? (adm.total / 5.0) : 0);
    const rateScore = Math.min(100.0, rawRateScore) * confidence;

    // Formula Skor Kombinasi
    const score = (rateScore * 0.60) + (volScore * 0.40);
    adm.volScore = Number(volScore.toFixed(1));
    adm.rateScore = Number(rateScore.toFixed(1));
    adm.score = Number(score.toFixed(1));
  });

  // 4. Urutkan Ranking berdasarkan Skor Performa Kombinasi Tertinggi
  adminList.sort((a, b) => (b.score - a.score) || (b.win - a.win) || (b.total - a.total));

  const topAdmin = adminList.length > 0 ? adminList[0] : null;

  const elTotalKeep = document.getElementById('dashAdminTotalKeep');
  const elTotalWin = document.getElementById('dashAdminTotalWin');
  const elWinShare = document.getElementById('dashAdminWinShare');
  const elClosingRate = document.getElementById('dashAdminClosingRate');
  const elTopName = document.getElementById('dashAdminTopName');
  const elTopSubtext = document.getElementById('dashAdminTopSubtext');
  const elFilteredCount = document.getElementById('dashAdminTotalFilteredCount');

  if (elTotalKeep) elTotalKeep.textContent = totalFilteredKeep.toLocaleString('id-ID');
  if (elTotalWin) elTotalWin.textContent = totalFilteredWin.toLocaleString('id-ID');
  if (elWinShare) elWinShare.textContent = `${winShare}% dari total keep`;
  if (elClosingRate) elClosingRate.textContent = `${overallClosingRate}%`;
  const elClosingRateSubtext = document.getElementById('dashAdminClosingRateSubtext');
  if (elClosingRateSubtext) {
    elClosingRateSubtext.textContent = `Rasio WIN vs Total Keep (${totalFilteredWin.toLocaleString('id-ID')} dari ${totalFilteredKeep.toLocaleString('id-ID')})`;
  }
  if (elTopName) elTopName.textContent = topAdmin ? topAdmin.name : '-';
  if (elTopSubtext) {
    elTopSubtext.textContent = topAdmin 
      ? `🏆 Juara 1: Skor ${topAdmin.score.toFixed(1)} pts (${topAdmin.win} WIN / ${topAdmin.total} Keep)`
      : 'Kontributor keep terbaik';
  }
  if (elFilteredCount) {
    elFilteredCount.textContent = `Menampilkan ${adminList.length} Admin Sosmed (${totalFilteredKeep.toLocaleString('id-ID')} format keep)`;
  }

  // 6. Render Charts (Bar Chart Performa & Donut Chart Komposisi)
  renderDashAdminCharts(adminList, {
    total: totalFilteredKeep,
    unassign: totalFilteredPending,
    progress: totalFilteredProgress,
    win: totalFilteredWin,
    lose: totalFilteredLose
  });

  // 7. Render Tabel Leaderboard
  const tbody = document.getElementById('dashAdminTableBody');
  if (!tbody) return;

  if (adminList.length === 0) {
    tbody.innerHTML = '<tr><td colspan="11" class="py-12 text-center text-slate-400">Tidak ada admin sosmed resmi yang cocok dengan filter yang dipilih.</td></tr>';
    return;
  }

  tbody.innerHTML = adminList.map((adm, idx) => {
    // Closing Rate = WIN / TOTAL KEEP (2 desimal)
    const rateVal = adm.total > 0 ? ((adm.win / adm.total) * 100) : 0;
    const rateFormatted = rateVal.toFixed(2);

    // Rasio WIN terhadap keep yang sudah selesai (WIN + LOSE) untuk perbandingan
    const finishedCount = adm.win + adm.lose;
    const finishedRateVal = finishedCount > 0 ? ((adm.win / finishedCount) * 100).toFixed(2) : '0.00';

    // Cabang Dominan & Distribusi Semua Cabang
    let topCab = '-';
    let maxCabCount = 0;
    const sortedCabEntries = Object.entries(adm.cabangCounts).sort((a, b) => b[1] - a[1]);
    sortedCabEntries.forEach(([c, cnt]) => {
      if (cnt > maxCabCount) {
        maxCabCount = cnt;
        topCab = c;
      }
    });
    const cabDetails = sortedCabEntries.length > 0
      ? sortedCabEntries.map(([c, cnt]) => `${c} (${cnt} keep)`).join(', ')
      : 'Semua Cabang';

    // Medali / Rank Badge
    let rankBadge = `<span class="inline-flex size-6 items-center justify-center rounded-full bg-slate-100 text-[11px] font-bold text-slate-600">${idx + 1}</span>`;
    if (idx === 0) {
      rankBadge = `<span class="inline-flex size-6 items-center justify-center rounded-full bg-amber-100 text-sm font-bold text-amber-700 shadow-xs" title="Juara 1 Closing WIN">🥇</span>`;
    } else if (idx === 1) {
      rankBadge = `<span class="inline-flex size-6 items-center justify-center rounded-full bg-slate-200 text-sm font-bold text-slate-700 shadow-xs" title="Juara 2">🥈</span>`;
    } else if (idx === 2) {
      rankBadge = `<span class="inline-flex size-6 items-center justify-center rounded-full bg-amber-50 text-sm font-bold text-amber-900 border border-amber-200 shadow-xs" title="Juara 3">🥉</span>`;
    }

    const initial = (adm.name || 'A').charAt(0).toUpperCase();

    let rateBarColor = 'bg-slate-300';
    let rateTextColor = 'text-slate-600';
    if (rateVal >= 25) {
      rateBarColor = 'bg-emerald-500';
      rateTextColor = 'text-emerald-700 font-extrabold';
    } else if (rateVal >= 15) {
      rateBarColor = 'bg-blue-500';
      rateTextColor = 'text-blue-700 font-extrabold';
    } else if (rateVal > 0) {
      rateBarColor = 'bg-amber-500';
      rateTextColor = 'text-amber-700 font-extrabold';
    }

    return `
      <tr class="hover:bg-slate-50/80 transition-colors">
        <td class="py-3 px-3.5 text-center">${rankBadge}</td>
        <td class="py-3 px-3.5">
          <div class="flex items-center gap-2.5">
            <div class="size-8 rounded-lg bg-brand-50 border border-brand-100 text-brand-700 flex items-center justify-center font-black text-xs shrink-0">
              ${initial}
            </div>
            <div class="min-w-0">
              <div class="font-extrabold text-slate-900 text-xs truncate max-w-[170px]" title="${escapeHtml(adm.name)}">${escapeHtml(adm.name)}</div>
              <div class="flex items-center gap-1.5 text-[10px] text-slate-400">
                <span class="font-mono text-[9px] bg-slate-100 px-1 py-0.5 rounded text-slate-600 font-semibold">${escapeHtml(adm.code)}</span>
                <span class="inline-block size-1 rounded-full bg-slate-300"></span>
                <span class="${adm.level === 'Internship' ? 'text-amber-600 font-bold' : 'text-slate-500 font-medium'}">${escapeHtml(adm.level || 'Karyawan')}</span>
              </div>
            </div>
          </div>
        </td>
        <td class="py-3 px-3.5 text-center bg-brand-50/30">
          <div class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-brand-50 border border-brand-200 text-brand-800 font-black text-xs shadow-2xs" title="Skor Performa: ${adm.score.toFixed(1)} pts\n• Closing Rate (60%): ${adm.rateScore.toFixed(1)} pts\n• Volume Keep (40%): ${adm.volScore.toFixed(1)} pts">
            <span class="text-brand-600 text-[11px]">⚡</span>
            <span>${adm.score.toFixed(1)}</span>
            <span class="text-[9px] text-brand-600/70 font-semibold">pts</span>
          </div>
        </td>
        <td class="py-3 px-3.5 text-center font-bold text-slate-900">${adm.total.toLocaleString('id-ID')}</td>
        <td class="py-3 px-3.5 text-center font-black text-emerald-600 bg-emerald-50/40">${adm.win.toLocaleString('id-ID')}</td>
        <td class="py-3 px-3.5 text-center font-bold text-amber-600">${adm.progress.toLocaleString('id-ID')}</td>
        <td class="py-3 px-3.5 text-center font-semibold text-slate-500">${adm.lose.toLocaleString('id-ID')}</td>
        <td class="py-3 px-3.5 text-center font-semibold text-rose-500">${adm.pending.toLocaleString('id-ID')}</td>
        <td class="py-3 px-3.5 text-center">
          <div class="flex flex-col items-center gap-1" title="${adm.win} WIN dari ${adm.total} Total Keep (${rateFormatted}%) | ${finishedRateVal}% dari ${finishedCount} Keep Selesai">
            <span class="text-xs ${rateTextColor}">${rateFormatted}%</span>
            <div class="w-24 bg-slate-100 h-1.5 rounded-full overflow-hidden">
              <div class="${rateBarColor} h-1.5 rounded-full" style="width: ${Math.min(100, Math.max(0, rateVal))}%"></div>
            </div>
            <span class="text-[9px] text-slate-400 font-medium">${adm.win}/${adm.total} Deal</span>
          </div>
        </td>
        <td class="py-3 px-3.5 text-center">
          <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200 cursor-help" title="Distribusi seluruh cabang: ${escapeHtml(cabDetails)}">
            ${escapeHtml(topCab)}
          </span>
        </td>
        <td class="py-3 px-3.5 text-center">
          <div class="inline-flex items-center gap-1 text-[10px] font-bold">
            <span class="text-purple-600 bg-purple-50 px-1.5 py-0.5 rounded border border-purple-200" title="Kredit">${adm.kredit} K</span>
            <span class="text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded border border-slate-200" title="Non-Kredit / Cash">${adm.nonKredit} N</span>
          </div>
        </td>
      </tr>
    `;
  }).join('');
}


let dashAdminBarChartInstance = null;
let dashAdminDonutChartInstance = null;

function renderDashAdminCharts(adminList, keepStatus) {
  if (typeof Chart === 'undefined') return;
  try {
    renderDashAdminBarChart(adminList);
  } catch (e) {
    console.warn('Gagal render bar chart admin sosmed:', e);
  }
  try {
    renderDashAdminDonutChart(keepStatus);
  } catch (e) {
    console.warn('Gagal render donut chart admin sosmed:', e);
  }
}

function renderDashAdminBarChart(adminList) {
  const canvas = document.getElementById('dashAdminBarChartCanvas');
  if (!canvas || typeof Chart === 'undefined') return;

  if (dashAdminBarChartInstance) {
    try { dashAdminBarChartInstance.destroy(); } catch (e) {}
    dashAdminBarChartInstance = null;
  }

  const topAdmins = (adminList || []).slice(0, 10);
  const labels = topAdmins.map(a => a.name);
  const totalData = topAdmins.map(a => a.total);
  const winData = topAdmins.map(a => a.win);
  const progressData = topAdmins.map(a => a.progress);
  const rateData = topAdmins.map(a => a.total > 0 ? Number(((a.win / a.total) * 100).toFixed(1)) : 0);

  const ctx = canvas.getContext('2d');
  dashAdminBarChartInstance = new Chart(ctx, {
    data: {
      labels: labels,
      datasets: [
        {
          type: 'line',
          label: 'Closing Rate (%)',
          data: rateData,
          yAxisID: 'yRate',
          borderColor: '#1e293b',
          borderWidth: 2,
          borderDash: [5, 5],
          pointBackgroundColor: '#1e293b',
          pointBorderColor: '#ffffff',
          pointBorderWidth: 1.5,
          pointRadius: 4,
          pointHoverRadius: 6,
          fill: false,
          tension: 0.1,
          order: 1
        },
        {
          type: 'bar',
          label: 'Total Keep',
          data: totalData,
          yAxisID: 'yCount',
          backgroundColor: '#2563eb',
          hoverBackgroundColor: '#1d4ed8',
          borderRadius: 6,
          borderSkipped: false,
          barPercentage: 0.7,
          categoryPercentage: 0.8,
          order: 2
        },
        {
          type: 'bar',
          label: 'Closing WIN',
          data: winData,
          yAxisID: 'yCount',
          backgroundColor: '#10b981',
          hoverBackgroundColor: '#059669',
          borderRadius: 6,
          borderSkipped: false,
          barPercentage: 0.7,
          categoryPercentage: 0.8,
          order: 3
        },
        {
          type: 'bar',
          label: 'On Progress',
          data: progressData,
          yAxisID: 'yCount',
          backgroundColor: '#0ea5e9',
          hoverBackgroundColor: '#0284c7',
          borderRadius: 6,
          borderSkipped: false,
          barPercentage: 0.7,
          categoryPercentage: 0.8,
          order: 4
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: {
        mode: 'index',
        intersect: false
      },
      plugins: {
        legend: {
          display: false
        },
        tooltip: {
          backgroundColor: '#1e293b',
          titleColor: '#ffffff',
          titleFont: { weight: 'bold', size: 12 },
          bodyColor: '#e2e8f0',
          bodyFont: { size: 11 },
          padding: 12,
          cornerRadius: 10,
          boxPadding: 4,
          callbacks: {
            title: function(items) {
              return items.length > 0 ? ('Admin Sosmed: ' + items[0].label) : '';
            },
            afterBody: function(items) {
              if (items.length > 0) {
                const idx = items[0].dataIndex;
                const adm = topAdmins[idx];
                if (adm) {
                  return `Level: ${adm.level || 'Karyawan'} | Cabang Utama: ${adm.cabang || '-'}\nLose/Drop: ${adm.lose} | Belum FU: ${adm.pending}`;
                }
              }
              return '';
            }
          }
        }
      },
      scales: {
        x: {
          grid: {
            display: false
          },
          ticks: {
            font: { size: 10, weight: '700' },
            color: '#475569',
            maxRotation: 30,
            minRotation: 0
          }
        },
        yCount: {
          type: 'linear',
          position: 'left',
          beginAtZero: true,
          grid: {
            color: '#f1f5f9',
            drawBorder: false
          },
          ticks: {
            font: { size: 10 },
            color: '#94a3b8',
            precision: 0
          }
        },
        yRate: {
          type: 'linear',
          position: 'right',
          min: 0,
          max: 100,
          grid: {
            display: false
          },
          ticks: {
            font: { size: 10 },
            color: '#64748b',
            callback: function(v) { return v + '%'; }
          }
        }
      }
    }
  });
}

function renderDashAdminDonutChart(keepStatus) {
  const canvas = document.getElementById('dashAdminDonutChartCanvas');
  if (!canvas || typeof Chart === 'undefined') return;

  if (dashAdminDonutChartInstance) {
    try { dashAdminDonutChartInstance.destroy(); } catch (e) {}
    dashAdminDonutChartInstance = null;
  }

  const total = keepStatus ? (keepStatus.total || 0) : 0;
  const unassign = keepStatus ? (keepStatus.unassign || 0) : 0;
  const progress = keepStatus ? (keepStatus.progress || 0) : 0;
  const win = keepStatus ? (keepStatus.win || 0) : 0;
  const lose = keepStatus ? (keepStatus.lose || 0) : 0;

  // Center text total keep
  const elCenterTotal = document.getElementById('dashAdminDonutCenterTotal');
  if (elCenterTotal) elCenterTotal.innerText = total.toLocaleString('id-ID');

  // Legend mini stats
  const elUnassign = document.getElementById('dashAdminDonutStatUnassign');
  const elProgress = document.getElementById('dashAdminDonutStatProgress');
  const elWin = document.getElementById('dashAdminDonutStatWin');
  const elLose = document.getElementById('dashAdminDonutStatLose');

  if (elUnassign) elUnassign.innerText = unassign.toLocaleString('id-ID');
  if (elProgress) elProgress.innerText = progress.toLocaleString('id-ID');
  if (elWin) elWin.innerText = win.toLocaleString('id-ID');
  if (elLose) elLose.innerText = lose.toLocaleString('id-ID');

  const ctx = canvas.getContext('2d');
  const chartData = (total === 0) ? [1] : [unassign, progress, win, lose];
  const chartColors = (total === 0) ? ['#e2e8f0'] : ['#f59e0b', '#0284c7', '#10b981', '#f43f5e'];
  const chartHoverColors = (total === 0) ? ['#cbd5e1'] : ['#d97706', '#0369a1', '#059669', '#e11d48'];
  const chartLabels = (total === 0) 
    ? ['Tidak Ada Data'] 
    : ['Unassign (Belum Claim)', 'Di Follow Up (Progress)', 'Closing WIN', 'Lose / Cancel'];

  dashAdminDonutChartInstance = new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: chartLabels,
      datasets: [
        {
          data: chartData,
          backgroundColor: chartColors,
          hoverBackgroundColor: chartHoverColors,
          borderWidth: 2,
          borderColor: '#ffffff',
          hoverOffset: 4
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '72%',
      plugins: {
        legend: {
          display: false
        },
        tooltip: {
          backgroundColor: '#1e293b',
          titleColor: '#ffffff',
          bodyColor: '#e2e8f0',
          padding: 10,
          cornerRadius: 8,
          callbacks: {
            label: function(item) {
              if (total === 0) return 'Belum ada data format keep';
              const val = item.raw || 0;
              const pct = total > 0 ? ((val / total) * 100).toFixed(1) : 0;
              return ` ${item.label}: ${val.toLocaleString('id-ID')} (${pct}%)`;
            }
          }
        }
      }
    }
  });
}

window.switchKeepView = switchKeepView;
window.matchRowToKaryawan = matchRowToKaryawan;
window.resolveAdminSosmedName = resolveAdminSosmedName;
window.renderKeepAdminDashboard = renderKeepAdminDashboard;

// =========================================================================
// PROGRESS OMSET CROSS-SELLING & CLOSING RATE (MONTH-BY-MONTH)
// =========================================================================
let keepMonthlyProgressChartInstance = null;

async function loadKeepMonthlyProgressChart() {
  const section = document.getElementById('keepMonthlyProgressSection');
  if (!section) return;

  const scopeSel = document.getElementById('keepMonthlyScopeSelect');
  const scope = scopeSel ? scopeSel.value : 'all';
  const tbody = document.getElementById('keepMonthlyProgressTableBody');

  try {
    const res = await fetch(`/api/sosmed-keeps/monthly-progress?scope=${encodeURIComponent(scope)}&t=${Date.now()}`, { cache: 'no-store' });
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    const payload = await res.json();
    const months = Array.isArray(payload?.months) ? payload.months : [];
    const totals = payload?.totals || {};

    const keepSumEl = document.getElementById('keepMonthlySummaryKeep');
    const rateSumEl = document.getElementById('keepMonthlySummaryRate');
    const omzetSumEl = document.getElementById('keepMonthlySummaryOmzet');

    if (keepSumEl) keepSumEl.innerText = `Total Keep: ${Number(totals.total_keep || 0).toLocaleString('id-ID')} (${Number(totals.closing_win || 0).toLocaleString('id-ID')} WIN)`;
    if (rateSumEl) rateSumEl.innerText = `Closing Rate: ${totals.closing_rate_formatted || '0.00%'}`;
    if (omzetSumEl) {
      omzetSumEl.innerText = window.IS_GUEST
        ? 'Total Omset Crosselling: Rp ••••••'
        : `Total Omset Crosselling: ${formatRupiah(Number(totals.total_omzet || 0))}`;
    }

    if (tbody) {
      if (months.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada data historis bulanan untuk filter ini.</td></tr>';
      } else {
        tbody.innerHTML = [...months].reverse().map(m => {
          let momBadge = '<span class="text-slate-400">-</span>';
          if (!window.IS_GUEST && m.omzet_mom_pct !== null && m.omzet_mom_pct !== undefined) {
            const momVal = Number(m.omzet_mom_pct);
            if (momVal > 0) {
              momBadge = `<span class="inline-flex items-center rounded bg-emerald-50 border border-emerald-200 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700">+${momVal.toFixed(1)}%</span>`;
            } else if (momVal < 0) {
              momBadge = `<span class="inline-flex items-center rounded bg-rose-50 border border-rose-200 px-1.5 py-0.5 text-[10px] font-bold text-rose-700">${momVal.toFixed(1)}%</span>`;
            } else {
              momBadge = '<span class="text-[10px] font-bold text-slate-500">0.0%</span>';
            }
          }
          const omzetCell = window.IS_GUEST ? 'Rp ••••' : formatRupiah(Number(m.total_omzet || 0));
          return `
            <tr class="hover:bg-slate-50/70 transition">
              <td class="px-3 py-2 font-bold text-slate-800 whitespace-nowrap">${escapeHtml(m.month_label || m.month_key)}</td>
              <td class="px-2 py-2 text-right font-semibold text-slate-700">${Number(m.total_keep || 0).toLocaleString('id-ID')}</td>
              <td class="px-2 py-2 text-right font-bold text-emerald-700">${Number(m.closing_win || 0).toLocaleString('id-ID')}</td>
              <td class="px-2 py-2 text-right font-bold text-purple-700">${escapeHtml(m.closing_rate_formatted || '0.00%')}</td>
              <td class="px-3 py-2 text-right font-mono font-bold text-teal-700 whitespace-nowrap">${omzetCell}</td>
              <td class="px-2 py-2 text-right whitespace-nowrap">${momBadge}</td>
            </tr>
          `;
        }).join('');
      }
    }

    const canvas = document.getElementById('keepMonthlyProgressChart');
    if (canvas && typeof Chart !== 'undefined') {
      if (keepMonthlyProgressChartInstance) {
        keepMonthlyProgressChartInstance.destroy();
      }
      const labels = months.map(m => m.month_label || m.month_key);
      const omzetValues = months.map(m => window.IS_GUEST ? 0 : Math.round((Number(m.total_omzet || 0) / 1000000) * 100) / 100);
      const rateValues = months.map(m => Number(m.closing_rate || 0));

      keepMonthlyProgressChartInstance = new Chart(canvas, {
        type: 'bar',
        data: {
          labels,
          datasets: [
            {
              type: 'bar',
              label: window.IS_GUEST ? 'Omset (Terbatas)' : 'Total Omset Cross-Selling (Rp Juta)',
              data: omzetValues,
              backgroundColor: 'rgba(13, 148, 136, 0.78)',
              borderColor: '#0f766e',
              borderWidth: 1,
              borderRadius: 6,
              yAxisID: 'yOmzet',
            },
            {
              type: 'line',
              label: 'Closing Rate (%)',
              data: rateValues,
              borderColor: '#7c3aed',
              backgroundColor: '#7c3aed',
              borderWidth: 2.5,
              pointRadius: 4,
              pointHoverRadius: 6,
              tension: 0.25,
              yAxisID: 'yRate',
            },
          ],
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          interaction: { mode: 'index', intersect: false },
          plugins: {
            legend: { position: 'top', labels: { boxWidth: 12, font: { size: 11, weight: 'bold' } } },
            tooltip: {
              callbacks: {
                label: (ctx) => {
                  const row = months[ctx.dataIndex] || {};
                  if (ctx.dataset.yAxisID === 'yOmzet') {
                    return window.IS_GUEST
                      ? 'Omset: Tersembunyi'
                      : `Omset Cross-Selling: ${formatRupiah(Number(row.total_omzet || 0))} (${row.omzet_ar_count || 0} AR)`;
                  }
                  return `Closing Rate: ${row.closing_rate_formatted || '0.00%'} (${row.closing_win || 0}/${row.total_keep || 0})`;
                },
              },
            },
          },
          scales: {
            yOmzet: {
              type: 'linear',
              position: 'left',
              beginAtZero: true,
              title: { display: true, text: 'Omset (Rp Juta)', font: { size: 11, weight: 'bold' } },
              ticks: { callback: v => window.IS_GUEST ? '••' : `Rp ${v}Jt`, font: { size: 10 } },
            },
            yRate: {
              type: 'linear',
              position: 'right',
              beginAtZero: true,
              max: 100,
              grid: { drawOnChartArea: false },
              title: { display: true, text: 'Closing Rate (%)', font: { size: 11, weight: 'bold' } },
              ticks: { callback: v => `${v}%`, font: { size: 10 } },
            },
            x: { ticks: { font: { size: 11, weight: 'bold' } } },
          },
        },
      });
    }
  } catch (err) {
    console.warn('Gagal memuat chart progres bulanan keep:', err);
    if (tbody) {
      tbody.innerHTML = '<tr><td colspan="6" class="px-4 py-8 text-center text-rose-500">Gagal memuat progres bulanan. Silakan klik Refresh.</td></tr>';
    }
  }
}
window.loadKeepMonthlyProgressChart = loadKeepMonthlyProgressChart;
// =========================================================================
// GLOBAL BULLETPROOF SEARCH AUTOFILL PURGER
// Mencegah dan membersihkan otomatis autofill email/password manager pada seluruh search input
// =========================================================================
function purgeSearchAutofill() {
  try {
    const searchInputs = document.querySelectorAll(
      'input[type="search"], input[id*="Search"], input[id*="search"], input[name*="search"], input[placeholder*="Cari"], input[placeholder*="Search"]'
    );
    searchInputs.forEach(input => {
      const val = (input.value || '').trim().toLowerCase();
      if (val.includes('superadmin') || val.includes('@') || val.includes('.com') || val === 'admin') {
        input.value = '';
        input.dispatchEvent(new Event('input', { bubbles: true }));
      }
    });
  } catch (e) {}
}

window.addEventListener('DOMContentLoaded', purgeSearchAutofill);
window.addEventListener('pageshow', purgeSearchAutofill);
window.addEventListener('focus', purgeSearchAutofill);
[100, 300, 600, 1000, 2000, 3500].forEach(delay => setTimeout(purgeSearchAutofill, delay));
window.purgeSearchAutofill = purgeSearchAutofill;
