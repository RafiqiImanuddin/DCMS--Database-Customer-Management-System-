<!-- Modal: 🚀 Live Broadcast Progress Bar -->
<div id="broadcast-progress-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-3 sm:p-5" style="display: none;">
    <!-- Backdrop -->
    <div class="fixed inset-0 bg-slate-950/75 backdrop-blur-xs"></div>
    
    <!-- Modal Dialog Card -->
    <div class="relative w-full max-w-2xl rounded-2xl bg-white shadow-2xl border border-slate-200 overflow-hidden flex flex-col z-10 animate-in fade-in zoom-in-95 duration-150">
        <!-- Header -->
        <div class="flex items-center justify-between border-b border-slate-100 bg-slate-50/90 px-5 py-4">
            <div class="flex items-center gap-3">
                <div class="flex size-10 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700 shadow-2xs">
                    <svg class="size-5 animate-pulse" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 12L3.269 3.126A59.768 59.768 0 0121.485 12 59.77 59.77 0 013.27 20.876L5.999 12zm0 0h7.5"/>
                    </svg>
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <h3 id="bp-modal-title" class="text-base font-black text-slate-900 uppercase tracking-tight">Kirim Broadcast WhatsApp</h3>
                        <span id="bp-modal-badge" class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-[10px] font-bold text-amber-800">
                            <span class="size-1.5 rounded-full bg-amber-500 animate-ping"></span>
                            <span id="bp-modal-badge-text">Menyiapkan...</span>
                        </span>
                    </div>
                    <p id="bp-modal-subtitle" class="text-xs text-slate-500 mt-0.5">Memulai pengiriman pesan ke target terpilih...</p>
                </div>
            </div>
        </div>

        <!-- Content Body -->
        <div class="p-5 sm:p-6 space-y-4">
            <!-- Progress Bar Section -->
            <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-4 space-y-2.5">
                <div class="flex items-center justify-between text-xs">
                    <span class="font-bold text-slate-700 uppercase tracking-wide flex items-center gap-1.5">
                        <svg class="size-4 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z"/></svg>
                        <span>Progres Pengiriman</span>
                        <span id="bp-progress-text" class="text-emerald-700 font-extrabold">(0 / 0)</span>
                    </span>
                    <span id="bp-progress-percent" class="text-xl font-black text-emerald-600 font-mono">0%</span>
                </div>
                <!-- Track -->
                <div class="h-3.5 w-full rounded-full bg-slate-200/80 overflow-hidden p-0.5 shadow-inner">
                    <div id="bp-progress-bar" class="h-full rounded-full bg-gradient-to-r from-emerald-500 via-teal-500 to-emerald-600 transition-all duration-300 shadow-sm" style="width: 0%;"></div>
                </div>
            </div>

            <!-- 3 Summary Mini Cards -->
            <div class="grid grid-cols-3 gap-3 text-center">
                <div class="rounded-xl border border-slate-200 bg-white p-3 shadow-2xs">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Total Target</span>
                    <span id="bp-stat-total" class="mt-0.5 text-xl font-black text-slate-800 block">0</span>
                </div>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50/40 p-3 shadow-2xs">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-700 block">Berhasil Terkirim</span>
                    <span id="bp-stat-sent" class="mt-0.5 text-xl font-black text-emerald-600 block">0</span>
                </div>
                <div class="rounded-xl border border-rose-200 bg-rose-50/40 p-3 shadow-2xs">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-rose-700 block">Gagal Terkirim</span>
                    <span id="bp-stat-failed" class="mt-0.5 text-xl font-black text-rose-600 block">0</span>
                </div>
            </div>

            <!-- Live Status / Delay Countdown Notice -->
            <div id="bp-current-status-box" class="rounded-xl border border-blue-200 bg-blue-50/60 p-3.5 flex items-start gap-3 transition">
                <div class="shrink-0 mt-0.5">
                    <svg id="bp-status-icon" class="size-4 text-blue-600 animate-spin" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path></svg>
                </div>
                <div class="flex-1 min-w-0">
                    <div id="bp-status-main" class="text-xs font-bold text-blue-900 truncate">Menghubungkan ke server...</div>
                    <div id="bp-status-desc" class="text-[11px] text-blue-700 mt-0.5 leading-relaxed">Memvalidasi kuota dan menyiapkan antrean pesan.</div>
                </div>
            </div>

            <!-- Live Activity Log Terminal -->
            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Live Log Aktivitas</span>
                    <span class="text-[10px] text-slate-400">Otomatis bergulir</span>
                </div>
                <div id="bp-log-container" class="rounded-xl bg-slate-900 border border-slate-800 p-3 font-mono text-[11px] text-slate-200 max-h-36 overflow-y-auto space-y-1 shadow-inner leading-relaxed">
                    <div class="text-slate-400 italic">[Sistem] Siap memulai pengiriman broadcast...</div>
                </div>
            </div>

            <!-- Completion / Paused Alert Banner -->
            <div id="bp-completion-banner" class="hidden rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-center space-y-1">
                <div id="bp-completion-title" class="text-sm font-black text-emerald-800 flex items-center justify-center gap-1.5">
                    <span>🎉 Broadcast WhatsApp Selesai!</span>
                </div>
                <p id="bp-completion-desc" class="text-xs text-emerald-700">Seluruh pesan dalam batch telah selesai diproses.</p>
            </div>
        </div>

        <!-- Footer Buttons -->
        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-slate-50/80 px-5 py-3.5">
            <div class="text-[11px] text-slate-500 flex items-center gap-1.5">
                <svg class="size-3.5 text-amber-500 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/></svg>
                <span class="hidden sm:inline">Gunakan "Jeda & Simpan" bila ingin melanjutkan di lain waktu.</span>
                <span class="sm:hidden">Bisa dijeda & dilanjutkan nanti.</span>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" id="bp-pause-btn" onclick="pauseBroadcastProcess()" class="rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-1.5 text-xs font-bold text-amber-800 hover:bg-amber-100 shadow-2xs transition">
                    ⏸ Jeda & Simpan
                </button>
                <button type="button" id="bp-cancel-btn" onclick="cancelBroadcastProcess()" class="rounded-xl border border-rose-200 bg-white px-3.5 py-1.5 text-xs font-bold text-rose-600 hover:bg-rose-50 shadow-2xs transition">
                    Hentikan
                </button>
                <button type="button" id="bp-done-btn" onclick="finishAndReloadLeads()" class="hidden rounded-xl bg-emerald-600 px-4 py-1.5 text-xs font-bold text-white shadow-xs hover:bg-emerald-500 transition">
                    Selesai & Muat Ulang
                </button>
                <a id="bp-report-btn" href="{{ route('broadcasts.index') }}" target="_blank" class="hidden rounded-xl border border-purple-200 bg-purple-50 px-3.5 py-1.5 text-xs font-bold text-purple-700 hover:bg-purple-100 shadow-2xs transition">
                    Buka Laporan ↗
                </a>
            </div>
        </div>
    </div>
</div>

<script>
let isBroadcastRunning = false;
let shouldStopBroadcast = false;
let shouldPauseBroadcast = false;
let currentBatchId = null;
let currentBroadcastTargets = [];
let activeSleepAbort = null;

function interruptActiveBroadcastWait() {
    if (typeof activeSleepAbort === 'function') {
        activeSleepAbort();
        activeSleepAbort = null;
    }
}

function waitInterruptibleSecond() {
    return new Promise((resolve) => {
        if (shouldStopBroadcast || shouldPauseBroadcast) {
            resolve();
            return;
        }
        const timer = setTimeout(() => {
            activeSleepAbort = null;
            resolve();
        }, 1000);
        activeSleepAbort = () => {
            clearTimeout(timer);
            resolve();
        };
    });
}

function openBroadcastProgressModal(totalCount, batchTitle, initialSent = 0, initialFailed = 0) {
    const modal = document.getElementById('broadcast-progress-modal');
    if (!modal) return;

    modal.style.display = 'flex';
    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';

    document.getElementById('bp-modal-title').textContent = batchTitle || 'Broadcast WhatsApp';
    document.getElementById('bp-modal-subtitle').textContent = `Memproses pengiriman ke ${totalCount} penerima...`;
    document.getElementById('bp-stat-total').textContent = totalCount;
    document.getElementById('bp-stat-sent').textContent = initialSent;
    document.getElementById('bp-stat-failed').textContent = initialFailed;

    const doneSoFar = initialSent + initialFailed;
    const initialPct = totalCount > 0 ? Math.round((doneSoFar / totalCount) * 100) : 0;
    updateBpProgressBar(doneSoFar, totalCount, initialPct);

    const completion = document.getElementById('bp-completion-banner');
    if (completion) {
        completion.classList.add('hidden');
        completion.className = 'hidden rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-center space-y-1';
    }

    const doneBtn = document.getElementById('bp-done-btn');
    if (doneBtn) {
        doneBtn.classList.add('hidden');
        doneBtn.textContent = 'Selesai & Muat Ulang';
    }

    const reportBtn = document.getElementById('bp-report-btn');
    if (reportBtn) reportBtn.classList.add('hidden');

    const pauseBtn = document.getElementById('bp-pause-btn');
    if (pauseBtn) {
        pauseBtn.classList.remove('hidden');
        pauseBtn.disabled = false;
        pauseBtn.textContent = '⏸ Jeda & Simpan';
    }

    const cancelBtn = document.getElementById('bp-cancel-btn');
    if (cancelBtn) {
        cancelBtn.classList.remove('hidden');
        cancelBtn.disabled = false;
        cancelBtn.textContent = 'Hentikan';
        cancelBtn.className = 'rounded-xl border border-rose-200 bg-white px-3.5 py-1.5 text-xs font-bold text-rose-600 hover:bg-rose-50 shadow-2xs transition';
        cancelBtn.onclick = cancelBroadcastProcess;
    }

    const log = document.getElementById('bp-log-container');
    if (log) log.innerHTML = '';
}

function closeBroadcastProgressModal() {
    const modal = document.getElementById('broadcast-progress-modal');
    if (modal) {
        modal.style.display = 'none';
        modal.classList.add('hidden');
        document.body.style.overflow = '';
    }
}

function updateBpProgressBar(current, total, percent) {
    const bar = document.getElementById('bp-progress-bar');
    const text = document.getElementById('bp-progress-text');
    const pct = document.getElementById('bp-progress-percent');

    if (bar) bar.style.width = percent + '%';
    if (text) text.textContent = `(${current} / ${total})`;
    if (pct) pct.textContent = percent + '%';
}

function updateBpStatus(mainText, descText, state = 'loading') {
    const box = document.getElementById('bp-current-status-box');
    const main = document.getElementById('bp-status-main');
    const desc = document.getElementById('bp-status-desc');
    const icon = document.getElementById('bp-status-icon');
    const badge = document.getElementById('bp-modal-badge');
    const badgeText = document.getElementById('bp-modal-badge-text');

    if (main) main.textContent = mainText;
    if (desc) desc.textContent = descText;

    if (!box) return;

    if (state === 'sending') {
        box.className = 'rounded-xl border border-emerald-200 bg-emerald-50/70 p-3.5 flex items-start gap-3 transition';
        if (main) main.className = 'text-xs font-bold text-emerald-950 truncate';
        if (desc) desc.className = 'text-[11px] text-emerald-700 mt-0.5 leading-relaxed';
        if (badge) badge.className = 'inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[10px] font-bold text-emerald-800';
        if (badgeText) badgeText.textContent = 'Mengirim...';
        if (icon) {
            icon.className = 'size-4 text-emerald-600 animate-spin';
            icon.innerHTML = '<circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>';
        }
    } else if (state === 'delay') {
        box.className = 'rounded-xl border border-amber-200 bg-amber-50/70 p-3.5 flex items-start gap-3 transition';
        if (main) main.className = 'text-xs font-bold text-amber-950 truncate';
        if (desc) desc.className = 'text-[11px] text-amber-700 mt-0.5 leading-relaxed';
        if (badge) badge.className = 'inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-[10px] font-bold text-amber-800';
        if (badgeText) badgeText.textContent = 'Jeda Anti-Banned';
        if (icon) {
            icon.className = 'size-4 text-amber-600 animate-pulse';
            icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" stroke="currentColor" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"></path>';
        }
    } else if (state === 'completed') {
        box.className = 'rounded-xl border border-teal-200 bg-teal-50/70 p-3.5 flex items-start gap-3 transition';
        if (main) main.className = 'text-xs font-bold text-teal-950 truncate';
        if (desc) desc.className = 'text-[11px] text-teal-700 mt-0.5 leading-relaxed';
        if (badge) badge.className = 'inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[10px] font-bold text-emerald-800';
        if (badgeText) badgeText.textContent = 'Selesai';
        if (icon) {
            icon.className = 'size-4 text-emerald-600';
            icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" stroke="currentColor" d="M4.5 12.75l6 6 9-13.5"></path>';
        }
    } else if (state === 'paused') {
        box.className = 'rounded-xl border border-amber-300 bg-amber-50/80 p-3.5 flex items-start gap-3 transition';
        if (main) main.className = 'text-xs font-bold text-amber-950 truncate';
        if (desc) desc.className = 'text-[11px] text-amber-800 mt-0.5 leading-relaxed';
        if (badge) badge.className = 'inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-[10px] font-bold text-amber-800';
        if (badgeText) badgeText.textContent = 'Dijeda';
        if (icon) {
            icon.className = 'size-4 text-amber-600';
            icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" stroke="currentColor" d="M15.75 5.25v13.5m-7.5-13.5v13.5"></path>';
        }
    } else if (state === 'error') {
        box.className = 'rounded-xl border border-rose-200 bg-rose-50/70 p-3.5 flex items-start gap-3 transition';
        if (main) main.className = 'text-xs font-bold text-rose-950 truncate';
        if (desc) desc.className = 'text-[11px] text-rose-700 mt-0.5 leading-relaxed';
        if (badge) badge.className = 'inline-flex items-center gap-1 rounded-full bg-rose-100 px-2.5 py-0.5 text-[10px] font-bold text-rose-800';
        if (badgeText) badgeText.textContent = 'Terhenti';
        if (icon) {
            icon.className = 'size-4 text-rose-600';
            icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" stroke="currentColor" d="M6 18L18 6M6 6l12 12"></path>';
        }
    } else {
        box.className = 'rounded-xl border border-blue-200 bg-blue-50/60 p-3.5 flex items-start gap-3 transition';
        if (main) main.className = 'text-xs font-bold text-blue-900 truncate';
        if (desc) desc.className = 'text-[11px] text-blue-700 mt-0.5 leading-relaxed';
        if (badge) badge.className = 'inline-flex items-center gap-1 rounded-full bg-blue-100 px-2.5 py-0.5 text-[10px] font-bold text-blue-800';
        if (badgeText) badgeText.textContent = 'Memproses...';
        if (icon) {
            icon.className = 'size-4 text-blue-600 animate-spin';
            icon.innerHTML = '<circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>';
        }
    }
}

function appendBpLog(text) {
    const log = document.getElementById('bp-log-container');
    if (!log) return;

    const row = document.createElement('div');
    const now = new Date();
    const timeStr = now.toTimeString().split(' ')[0];

    row.textContent = `[${timeStr}] ${text}`;
    log.appendChild(row);
    log.scrollTop = log.scrollHeight;
}

function pauseBroadcastProcess() {
    if (!currentBatchId) return;
    openConfirmModal({
        title: 'Jeda Pengiriman Broadcast?',
        message: 'Sisa penerima yang belum diproses akan disimpan aman agar dapat dilanjutkan di lain waktu.',
        confirmText: 'Ya, Jeda & Simpan',
        type: 'warning',
        onConfirm: () => {
            shouldPauseBroadcast = true;
            const pauseBtn = document.getElementById('bp-pause-btn');
            if (pauseBtn) {
                pauseBtn.disabled = true;
                pauseBtn.textContent = 'Menjeda...';
            }
            interruptActiveBroadcastWait();
            appendBpLog('[Perintah] Menjeda broadcast & menyimpan sisa antrean...');
            updateBpStatus('Menjeda Broadcast...', 'Menyimpan progres agar dapat dilanjutkan lain waktu...', 'paused');
        }
    });
}

function cancelBroadcastProcess() {
    openConfirmModal({
        title: 'Hentikan Permanen Broadcast?',
        message: 'Sisa antrean pengiriman ini tidak akan dikirim lagi. Pesan yang sudah terkirim tetap tersimpan di Laporan Broadcast.',
        confirmText: 'Ya, Hentikan Permanen',
        type: 'danger',
        onConfirm: () => {
            shouldStopBroadcast = true;
            interruptActiveBroadcastWait();
            appendBpLog('[Perintah] Menghentikan pengiriman secara permanen...');
            updateBpStatus('Menghentikan...', 'Menyelesaikan status batch sebelum berhenti...', 'error');
        }
    });
}

function finishAndReloadLeads() {
    closeBroadcastProgressModal();
    window.location.reload();
}

function handleBeforeUnload(e) {
    if (isBroadcastRunning) {
        e.preventDefault();
        e.returnValue = 'Broadcast sedang berlangsung. Jeda terlebih dahulu jika ingin melanjutkan nanti.';
        return e.returnValue;
    }
}

function showBroadcastCompletion(data) {
    const banner = document.getElementById('bp-completion-banner');
    const titleEl = document.getElementById('bp-completion-title');
    const desc = document.getElementById('bp-completion-desc');
    const doneBtn = document.getElementById('bp-done-btn');
    const reportBtn = document.getElementById('bp-report-btn');
    const cancelBtn = document.getElementById('bp-cancel-btn');
    const pauseBtn = document.getElementById('bp-pause-btn');

    if (banner) {
        banner.className = 'rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-center space-y-1';
    }
    if (titleEl) {
        titleEl.className = 'text-sm font-black text-emerald-800 flex items-center justify-center gap-1.5';
        titleEl.innerHTML = '<span>🎉 Broadcast WhatsApp Selesai!</span>';
    }
    if (desc) {
        desc.className = 'text-xs text-emerald-700';
        const batch = data.batch || {};
        desc.textContent = `Berhasil mengirim ${batch.total_sent || 0} dari ${batch.total_recipients || 0} pesan (Rasio: ${batch.delivery_rate || 0}%).`;
    }

    if (doneBtn) {
        doneBtn.classList.remove('hidden');
        doneBtn.textContent = 'Selesai & Muat Ulang';
    }
    if (reportBtn) {
        if (data.detail_url) reportBtn.href = data.detail_url;
        reportBtn.classList.remove('hidden');
    }
    if (cancelBtn) cancelBtn.classList.add('hidden');
    if (pauseBtn) pauseBtn.classList.add('hidden');

    updateBpStatus('Broadcast Selesai', 'Seluruh data tersimpan ke Laporan Broadcast.', 'completed');
    appendBpLog('[SELESAI] Seluruh tahapan broadcast telah tuntas.');
}

function showBroadcastPaused(data) {
    const banner = document.getElementById('bp-completion-banner');
    const titleEl = document.getElementById('bp-completion-title');
    const desc = document.getElementById('bp-completion-desc');
    const doneBtn = document.getElementById('bp-done-btn');
    const reportBtn = document.getElementById('bp-report-btn');
    const cancelBtn = document.getElementById('bp-cancel-btn');
    const pauseBtn = document.getElementById('bp-pause-btn');

    const batch = data.batch || {};
    const remainingCount = data.remaining_count ?? 0;

    if (banner) {
        banner.className = 'rounded-xl border border-amber-300 bg-amber-50 p-4 text-center space-y-1';
    }
    if (titleEl) {
        titleEl.className = 'text-sm font-black text-amber-900 flex items-center justify-center gap-1.5';
        titleEl.innerHTML = '<span>⏸️ Broadcast Dijeda & Disimpan</span>';
    }
    if (desc) {
        desc.className = 'text-xs text-amber-800';
        desc.textContent = `Terkirim ${batch.total_sent || 0} dari ${batch.total_recipients || 0} pesan. Tersisa ${remainingCount} penerima — dapat dilanjutkan kapan saja dari Laporan Broadcast atau Leads Customer.`;
    }

    if (doneBtn) {
        doneBtn.classList.remove('hidden');
        doneBtn.textContent = 'Tutup & Muat Ulang';
    }
    if (reportBtn) {
        if (data.detail_url) reportBtn.href = data.detail_url;
        reportBtn.classList.remove('hidden');
    }
    if (cancelBtn) cancelBtn.classList.add('hidden');
    if (pauseBtn) pauseBtn.classList.add('hidden');

    updateBpStatus('Broadcast Dijeda', `Sisa ${remainingCount} penerima tersimpan. Anda dapat menutup halaman dan melanjutkannya nanti.`, 'paused');
    appendBpLog(`[DIJEDA] Progres tersimpan. Sisa ${remainingCount} kontak siap dilanjutkan lain waktu.`);
}

function getDcmsCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
}

async function parseBroadcastJsonResponse(res, fallbackMsg) {
    const rawText = await res.text();
    try {
        return rawText ? JSON.parse(rawText) : {};
    } catch (parseErr) {
        const cleanSnippet = rawText.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 140);
        return {
            success: false,
            message: `HTTP ${res.status}: ${cleanSnippet || fallbackMsg}`
        };
    }
}

async function fetchWithBroadcastRetry(url, buildOptions, maxRetries = 2, onRetry = null) {
    let lastErr = null;
    for (let attempt = 0; attempt <= maxRetries; attempt++) {
        try {
            return await fetch(url, buildOptions());
        } catch (err) {
            lastErr = err;
            const msg = String(err?.message || '');
            const isNetworkDrop = err?.name === 'TypeError' || /failed to fetch|networkerror|load failed/i.test(msg);
            if (!isNetworkDrop || attempt >= maxRetries) {
                if (isNetworkDrop) {
                    throw new Error('Koneksi ke server terputus saat memproses request (Failed to fetch). Pastikan koneksi internet stabil, ukuran gambar tidak melebihi 2 MB, lalu coba refresh halaman.');
                }
                throw err;
            }
            if (typeof onRetry === 'function') {
                onRetry(attempt + 1, maxRetries);
            }
            await new Promise((resolve) => setTimeout(resolve, 1200 * (attempt + 1)));
        }
    }
    throw lastErr || new Error('Gagal menghubungi server.');
}

async function startBroadcastBatchFromFormData(formData, opts = {}) {
    const totalCount = opts.totalCount || 0;
    const title = opts.title || 'Broadcast WhatsApp';
    const gatewayTarget = opts.gatewayTarget || 'broadcast';
    const redirectTo = opts.redirectTo || 'leads.index';
    const predictionIds = opts.predictionIds || [];

    openBroadcastProgressModal(totalCount, title);
    isBroadcastRunning = true;
    shouldStopBroadcast = false;
    shouldPauseBroadcast = false;
    window.addEventListener('beforeunload', handleBeforeUnload);

    try {
        appendBpLog(`[Sistem] Menyiapkan antrean broadcast untuk ${totalCount} kontak target...`);
        updateBpStatus('Menyiapkan batch...', 'Mengunggah lampiran gambar dan memvalidasi kuota broadcast...', 'loading');

        const csrfToken = getDcmsCsrfToken();
        if (typeof formData.set === 'function') {
            formData.set('_token', csrfToken);
        }

        const initUrl = "{{ route('broadcasts.init_batch', [], false) }}";
        const initRes = await fetchWithBroadcastRetry(
            initUrl,
            () => ({
                method: 'POST',
                body: formData,
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            }),
            2,
            (retryNo, maxNo) => {
                appendBpLog(`[Sistem] Koneksi ke server terganggu, mencoba ulang (${retryNo}/${maxNo})...`);
            }
        );

        const initData = await parseBroadcastJsonResponse(initRes, 'Gagal menginisialisasi batch broadcast.');
        if (!initRes.ok || !initData.success) {
            throw new Error(initData.message || 'Gagal menginisialisasi batch broadcast.');
        }

        await executeBroadcastTargetsLoop({
            batchId: initData.batch_id,
            batchTitle: initData.batch_title || title,
            totalRecipients: initData.total || (initData.targets ? initData.targets.length : totalCount),
            alreadySent: 0,
            alreadyFailed: 0,
            delayMin: initData.delay_min || 5,
            delayMax: initData.delay_max || 15,
            batchSize: initData.batch_size || 20,
            batchCooldown: initData.batch_cooldown || 30,
            targets: initData.targets || [],
            gatewayTarget: initData.gateway_target || gatewayTarget,
            redirectTo: initData.redirect_to || redirectTo,
            variantsCount: initData.variants_count || 1,
            predictionIds: predictionIds,
            isResume: false
        });
    } catch (err) {
        handleBroadcastRunError(err);
    } finally {
        isBroadcastRunning = false;
        activeSleepAbort = null;
        window.removeEventListener('beforeunload', handleBeforeUnload);
    }
}

async function resumeBroadcastBatch(batchId, selectedPredictionIds = null) {
    if (isBroadcastRunning) {
        dcmsAlert('Ada proses broadcast lain yang sedang berjalan.', { title: 'Broadcast Sedang Aktif', type: 'warning' });
        return;
    }

    openBroadcastProgressModal(0, 'Memuat Antrean Tersimpan...');
    isBroadcastRunning = true;
    shouldStopBroadcast = false;
    shouldPauseBroadcast = false;
    window.addEventListener('beforeunload', handleBeforeUnload);

    try {
        appendBpLog(`[Sistem] Memuat sisa antrean untuk Batch #${batchId}...`);
        updateBpStatus('Memuat antrean tersimpan...', 'Memeriksa sisa penerima dan validasi kuota broadcast...', 'loading');

        const resumeUrl = "{{ route('broadcasts.batches.resume_data', ['batch' => '__BATCH_ID__'], false) }}".replace('__BATCH_ID__', encodeURIComponent(batchId));
        const usePost = Array.isArray(selectedPredictionIds) && selectedPredictionIds.length > 0;
        const res = await fetchWithBroadcastRetry(
            resumeUrl,
            () => ({
                method: usePost ? 'POST' : 'GET',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getDcmsCsrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                ...(usePost ? { body: JSON.stringify({ prediction_ids: selectedPredictionIds }) } : {})
            }),
            2,
            (retryNo, maxNo) => {
                appendBpLog(`[Sistem] Koneksi ke server terganggu saat memuat antrean, mencoba ulang (${retryNo}/${maxNo})...`);
            }
        );

        const data = await parseBroadcastJsonResponse(res, 'Gagal memuat batch yang belum selesai.');
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Gagal memuat batch yang belum selesai.');
        }

        if (data.needs_target_selection) {
            isBroadcastRunning = false;
            activeSleepAbort = null;
            window.removeEventListener('beforeunload', handleBeforeUnload);
            closeBroadcastProgressModal();
            openLegacyResumePickerModal(data);
            return;
        }

        await executeBroadcastTargetsLoop({
            batchId: data.batch_id,
            batchTitle: data.batch_title,
            totalRecipients: data.total_recipients,
            alreadySent: data.already_sent || 0,
            alreadyFailed: data.already_failed || 0,
            delayMin: data.delay_min || 5,
            delayMax: data.delay_max || 15,
            batchSize: data.batch_size || 20,
            batchCooldown: data.batch_cooldown || 30,
            targets: data.targets || [],
            gatewayTarget: data.gateway_target || 'broadcast',
            redirectTo: data.redirect_to || 'leads.index',
            variantsCount: data.variants_count || 1,
            predictionIds: (data.targets || []).map(t => t.id),
            isResume: true
        });
    } catch (err) {
        handleBroadcastRunError(err);
    } finally {
        isBroadcastRunning = false;
        activeSleepAbort = null;
        window.removeEventListener('beforeunload', handleBeforeUnload);
    }
}

async function executeBroadcastTargetsLoop(cfg) {
    currentBatchId = cfg.batchId;
    currentBroadcastTargets = cfg.targets || [];

    const totalRecipients = cfg.totalRecipients || currentBroadcastTargets.length;
    const remainingTargets = currentBroadcastTargets.length;
    const delayMin = cfg.delayMin || 5;
    const delayMax = cfg.delayMax || 15;
    const batchSize = cfg.batchSize || 20;
    const batchCooldown = cfg.batchCooldown || 30;
    const gatewayTarget = cfg.gatewayTarget || 'broadcast';
    const redirectTo = cfg.redirectTo || 'leads.index';

    let sentSuccessCount = cfg.alreadySent || 0;
    let sentFailedCount = cfg.alreadyFailed || 0;
    let processedSoFar = sentSuccessCount + sentFailedCount;
    let processedInCurrentGroup = 0;

    document.getElementById('bp-modal-title').textContent = cfg.batchTitle || 'BROADCAST BATCH';
    document.getElementById('bp-modal-subtitle').textContent = `Memproses pengiriman ke ${totalRecipients} penerima...`;
    document.getElementById('bp-stat-total').textContent = totalRecipients;
    document.getElementById('bp-stat-sent').textContent = sentSuccessCount;
    document.getElementById('bp-stat-failed').textContent = sentFailedCount;
    updateBpProgressBar(processedSoFar, totalRecipients, totalRecipients > 0 ? Math.round((processedSoFar / totalRecipients) * 100) : 0);

    const variantNote = (cfg.variantsCount || 1) > 1 ? ` · Rotasi ${cfg.variantsCount} Konten (A/B/C)` : '';
    if (cfg.isResume) {
        appendBpLog(`[Lanjut] Batch #${currentBatchId} dilanjutkan. Sudah diproses: ${processedSoFar}/${totalRecipients}, sisa: ${remainingTargets} kontak${variantNote}.`);
    } else {
        appendBpLog(`[Sukses] Batch #${currentBatchId} dibuat. Total: ${totalRecipients} kontak. Jeda anti-banned: ${delayMin}-${delayMax} detik${variantNote}.`);
    }

    for (let i = 0; i < remainingTargets; i++) {
        if (shouldPauseBroadcast || shouldStopBroadcast) {
            appendBpLog(shouldPauseBroadcast
                ? `[Dijeda] Pengiriman dijeda oleh pengguna pada antrean tersisa ke-${i + 1}.`
                : `[Dihentikan] Broadcast dihentikan oleh pengguna pada antrean tersisa ke-${i + 1}.`);
            break;
        }

        const target = currentBroadcastTargets[i];
        const currentNumber = processedSoFar + i + 1;

        updateBpStatus(
            `Mengirim pesan (${currentNumber}/${totalRecipients})...`,
            `Target: ${target.customer_name} (${target.phone})`,
            'sending'
        );
        appendBpLog(`[Mengirim ${currentNumber}/${totalRecipients}] Ke ${target.customer_name} (${target.phone})...`);

        try {
            const itemRes = await fetch("{{ route('broadcasts.send_item', [], false) }}", {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getDcmsCsrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    batch_id: currentBatchId,
                    prediction_id: target.id,
                    gateway_target: gatewayTarget
                })
            });

            const itemData = await parseBroadcastJsonResponse(itemRes, `Gagal terkirim (HTTP ${itemRes.status})`);

            const variantTag = itemData.variant_label ? `[Konten ${itemData.variant_label}] ` : '';
            const senderTag = itemData.sender_label ? `[via ${itemData.sender_label}] ` : '';
            if (itemRes.ok && itemData.success && itemData.status === 'sent') {
                sentSuccessCount++;
                appendBpLog(`  ✅ ${variantTag}${senderTag}Berhasil terkirim ke ${target.phone}`);
            } else {
                sentFailedCount++;
                const errErrors = itemData.errors ? Object.values(itemData.errors).flat().join(', ') : '';
                const reason = itemData.provider_response
                    || itemData.message
                    || errErrors
                    || (itemData.status === 'logged' ? 'Tersimpan tanpa nomor HP' : `Gagal terkirim (HTTP ${itemRes.status})`);
                appendBpLog(`  ❌ Gagal: ${reason}`);
            }
        } catch (itemErr) {
            sentFailedCount++;
            appendBpLog(`  ❌ Gagal: ${itemErr.message}`);
        }

        const totalProcessedNow = sentSuccessCount + sentFailedCount;
        document.getElementById('bp-stat-sent').textContent = sentSuccessCount;
        document.getElementById('bp-stat-failed').textContent = sentFailedCount;
        const percent = totalRecipients > 0 ? Math.round((totalProcessedNow / totalRecipients) * 100) : 100;
        updateBpProgressBar(totalProcessedNow, totalRecipients, percent);

        processedInCurrentGroup++;

        if (i < remainingTargets - 1 && !shouldStopBroadcast && !shouldPauseBroadcast) {
            let waitSeconds = Math.floor(Math.random() * (delayMax - delayMin + 1)) + delayMin;
            let isCooldown = false;
            if (batchSize > 0 && processedInCurrentGroup >= batchSize && batchCooldown > 0) {
                waitSeconds = batchCooldown;
                processedInCurrentGroup = 0;
                isCooldown = true;
            }

            const delayLabel = isCooldown ? `Jeda Cooldown Batch (${batchCooldown}s)` : `Jeda Aman Anti-Banned (${waitSeconds}s)`;
            appendBpLog(`  ⏳ ${delayLabel}...`);

            for (let sec = waitSeconds; sec > 0; sec--) {
                if (shouldStopBroadcast || shouldPauseBroadcast) break;
                updateBpStatus(
                    `Jeda Anti-Banned: ${sec} detik...`,
                    `Menjaga interval aman ${delayMin}-${delayMax} detik agar nomor WhatsApp tidak diblokir (${sec}s tersisa)`,
                    'delay'
                );
                await waitInterruptibleSecond();
            }
        }
    }

    if (shouldPauseBroadcast) {
        updateBpStatus('Menyimpan jeda batch...', 'Menyimpan sisa target agar bisa dilanjutkan kapan saja...', 'paused');
        const pauseRes = await fetchWithBroadcastRetry(
            "{{ route('broadcasts.pause_batch', [], false) }}",
            () => ({
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getDcmsCsrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    batch_id: currentBatchId,
                    redirect_to: redirectTo
                })
            }),
            1
        );
        const pauseData = await parseBroadcastJsonResponse(pauseRes, 'Gagal menjeda batch broadcast.');
        if (!pauseRes.ok || !pauseData.success) {
            throw new Error(pauseData.message || 'Gagal menjeda batch broadcast.');
        }
        showBroadcastPaused(pauseData);
        return;
    }

    updateBpStatus('Menyelesaikan batch...', 'Menyimpan laporan akhir...', 'loading');
    appendBpLog('[Selesai] Memperbarui laporan broadcast...');

    const finishRes = await fetchWithBroadcastRetry(
        "{{ route('broadcasts.finish_batch', [], false) }}",
        () => ({
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': getDcmsCsrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            body: JSON.stringify({
                batch_id: currentBatchId,
                prediction_ids: cfg.predictionIds || [],
                redirect_to: redirectTo,
                stopped: !!shouldStopBroadcast
            })
        }),
        1
    );

    const finishData = await parseBroadcastJsonResponse(finishRes, 'Gagal menyelesaikan batch broadcast.');
    if (!finishRes.ok || !finishData.success) {
        throw new Error(finishData.message || 'Gagal menyelesaikan batch broadcast.');
    }
    showBroadcastCompletion(finishData);
}

function handleBroadcastRunError(err) {
    console.error('Broadcast error:', err);
    updateBpStatus('Terjadi Kendala', err.message, 'error');
    appendBpLog(`[ERROR] ${err.message}`);
    dcmsAlert('Terjadi kendala saat broadcast: ' + err.message, { title: 'Broadcast Terkendala', type: 'danger' });
    const pauseBtn = document.getElementById('bp-pause-btn');
    if (pauseBtn) pauseBtn.classList.add('hidden');
    const cancelBtn = document.getElementById('bp-cancel-btn');
    if (cancelBtn) {
        cancelBtn.textContent = 'Tutup';
        cancelBtn.className = 'rounded-xl bg-slate-800 text-white px-3.5 py-1.5 text-xs font-bold transition';
        cancelBtn.onclick = closeBroadcastProgressModal;
    }
}

let legacyResumeBatchId = null;

function openLegacyResumePickerModal(data) {
    legacyResumeBatchId = data.batch_id;
    const modal = document.getElementById('legacy-resume-picker-modal');
    if (!modal) return;

    const candidates = data.candidates || [];
    const remainingNeeded = data.remaining_needed || 0;

    document.getElementById('lrp-title').textContent = `Lanjutkan: ${data.batch_title || 'Broadcast'}`;
    document.getElementById('lrp-subtitle').textContent = `Sudah diproses ${data.already_sent || 0} dari ${data.total_recipients || 0} target (Sisa ${remainingNeeded} belum terkirim).`;

    const emptyBox = document.getElementById('lrp-empty-box');
    const listWrap = document.getElementById('lrp-list-wrap');
    const tbody = document.getElementById('lrp-tbody');
    const submitBtn = document.getElementById('lrp-submit-btn');

    if (candidates.length === 0) {
        if (emptyBox) emptyBox.classList.remove('hidden');
        if (listWrap) listWrap.classList.add('hidden');
        if (submitBtn) submitBtn.disabled = true;
    } else {
        if (emptyBox) emptyBox.classList.add('hidden');
        if (listWrap) listWrap.classList.remove('hidden');
        if (tbody) {
            tbody.innerHTML = candidates.map((c, idx) => {
                const autoCheck = idx < remainingNeeded ? 'checked' : '';
                return `
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 text-center">
                            <input type="checkbox" class="lrp-checkbox rounded border-slate-300 text-emerald-600 focus:ring-emerald-500" value="${c.id}" ${autoCheck} onchange="syncLegacyPickerCount()">
                        </td>
                        <td class="px-3 py-2 font-semibold text-slate-800">${escapeHtmlBp(c.customer_name)} <span class="text-[10px] font-mono text-slate-400">(${escapeHtmlBp(c.customer_code)})</span></td>
                        <td class="px-3 py-2 font-mono text-slate-600">${escapeHtmlBp(c.phone)}</td>
                        <td class="px-3 py-2 text-slate-500 truncate max-w-[180px]">${escapeHtmlBp(c.item)}</td>
                    </tr>
                `;
            }).join('');
        }
        syncLegacyPickerCount();
    }

    modal.style.display = 'flex';
    modal.classList.remove('hidden');
}

function closeLegacyResumePickerModal() {
    const modal = document.getElementById('legacy-resume-picker-modal');
    if (modal) {
        modal.style.display = 'none';
        modal.classList.add('hidden');
    }
}

function syncLegacyPickerCount() {
    const count = document.querySelectorAll('.lrp-checkbox:checked').length;
    const countEl = document.getElementById('lrp-selected-count');
    const submitBtn = document.getElementById('lrp-submit-btn');
    if (countEl) countEl.textContent = count;
    if (submitBtn) submitBtn.disabled = count === 0;
}

function submitLegacyResumePicker() {
    if (!legacyResumeBatchId) return;
    const ids = [...document.querySelectorAll('.lrp-checkbox:checked')].map(cb => parseInt(cb.value, 10)).filter(Boolean);
    if (ids.length === 0) {
        dcmsAlert('Pilih minimal 1 kontak target untuk melanjutkan.', { title: 'Target Belum Dipilih', type: 'warning' });
        return;
    }
    const targetBatchId = legacyResumeBatchId;
    closeLegacyResumePickerModal();
    resumeBroadcastBatch(targetBatchId, ids);
}

function escapeHtmlBp(str) {
    return String(str || '').replace(/[&<>"']/g, s => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[s]));
}
</script>

<!-- Modal Picker Sisa Target untuk Batch Lama / Terputus Tanpa Daftar Target Tersimpan -->
<div id="legacy-resume-picker-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-3 sm:p-5" style="display: none;">
    <div class="fixed inset-0 bg-slate-950/70 backdrop-blur-xs" onclick="closeLegacyResumePickerModal()"></div>
    <div class="relative w-full max-w-2xl rounded-2xl bg-white shadow-2xl border border-slate-200 overflow-hidden flex flex-col max-h-[88vh] z-10">
        <div class="flex items-center justify-between border-b border-slate-100 bg-slate-50 px-5 py-4">
            <div>
                <h3 id="lrp-title" class="text-base font-black text-slate-900">Lanjutkan Batch Broadcast</h3>
                <p id="lrp-subtitle" class="text-xs text-slate-500 mt-0.5">Pilih sisa kontak dari Leads Customer untuk melanjutkan pengiriman pada batch ini.</p>
            </div>
            <button type="button" onclick="closeLegacyResumePickerModal()" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-200 hover:text-slate-700">&times;</button>
        </div>

        <div class="p-5 overflow-y-auto flex-1 space-y-3">
            <div id="lrp-empty-box" class="hidden rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900 space-y-2">
                <p class="font-bold">Daftar Leads Customer yang belum menerima batch ini sedang kosong.</p>
                <p>Batch ini dibuat sebelum pembaruan penyimpanan target otomatis. Silakan <strong>Assign ke Leads</strong> dari Master Customer terlebih dahulu, atau buat broadcast baru untuk sisa target.</p>
                <div class="pt-1 flex gap-2">
                    <a href="{{ route('leads.index') }}" class="rounded-lg bg-white border border-amber-300 px-3 py-1.5 font-bold text-amber-900 hover:bg-amber-100">Buka Leads Customer</a>
                    <a href="{{ route('predictions.index') }}" class="rounded-lg bg-amber-600 px-3 py-1.5 font-bold text-white hover:bg-amber-500">Buka Master Customer</a>
                </div>
            </div>

            <div id="lrp-list-wrap" class="overflow-hidden rounded-xl border border-slate-200">
                <div class="bg-slate-50 px-3 py-2 text-[11px] font-semibold text-slate-600 border-b border-slate-200">
                    Kontak Leads Customer berikut belum masuk laporan batch ini (tercentang otomatis sesuai sisa target):
                </div>
                <div class="max-h-72 overflow-y-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-[10px] font-bold uppercase text-slate-500 border-b border-slate-200 sticky top-0">
                            <tr>
                                <th class="px-3 py-2 text-center w-10">Pilih</th>
                                <th class="px-3 py-2">Pelanggan</th>
                                <th class="px-3 py-2">No WhatsApp</th>
                                <th class="px-3 py-2">Item</th>
                            </tr>
                        </thead>
                        <tbody id="lrp-tbody" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="flex items-center justify-between border-t border-slate-100 bg-slate-50 px-5 py-3">
            <span class="text-xs text-slate-500">Terpilih: <strong id="lrp-selected-count">0</strong> kontak</span>
            <div class="flex items-center gap-2">
                <button type="button" onclick="closeLegacyResumePickerModal()" class="rounded-xl border border-slate-200 bg-white px-3.5 py-1.5 text-xs font-bold text-slate-600 hover:bg-slate-100">Batal</button>
                <button type="button" id="lrp-submit-btn" onclick="submitLegacyResumePicker()" class="rounded-xl bg-emerald-600 px-4 py-1.5 text-xs font-bold text-white hover:bg-emerald-500 disabled:opacity-50">▶ Lanjutkan Broadcast</button>
            </div>
        </div>
    </div>
</div>
