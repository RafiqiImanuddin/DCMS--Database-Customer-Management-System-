<!-- Modal: Analisa & Tarik Data Keep LOSE ke Leads Broadcast -->
<div id="lose-keep-import-modal" class="fixed inset-0 z-50 hidden items-center justify-center overflow-y-auto bg-slate-900/60 p-4 backdrop-blur-xs" onclick="if(event.target === this) closeLoseKeepModal()">
    <div class="relative w-full max-w-2xl rounded-2xl border border-slate-200 bg-white p-5 sm:p-6 shadow-2xl my-8" onclick="event.stopPropagation()">
        <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-3.5">
            <div class="flex items-center gap-3">
                <div class="grid size-10 shrink-0 place-items-center rounded-xl bg-rose-50 border border-rose-200 text-rose-600">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <h3 class="text-sm font-black text-slate-900">Tarik Data Keep LOSE ke Leads Broadcast</h3>
                        <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-700">KPL-Code</span>
                    </div>
                    <p class="mt-0.5 text-[11px] text-slate-500">Analisa otomatis kandidat batal/lose dari Format Keep dengan proteksi anti-spam (kecualikan yang sudah WIN/On Progress &amp; cooldown broadcast).</p>
                </div>
            </div>
            <button type="button" onclick="closeLoseKeepModal()" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition cursor-pointer" aria-label="Tutup">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="mt-4 space-y-4 text-xs">
            <!-- Filter Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label for="lose-filter-periode" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Periode Keep</label>
                    <select id="lose-filter-periode" onchange="refreshLoseKeepPreview()" class="form-input-sm w-full border border-slate-200 px-3 py-2 text-xs">
                        <option value="ALL">Semua Periode</option>
                    </select>
                </div>
                <div>
                    <label for="lose-filter-cabang" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Cabang</label>
                    <select id="lose-filter-cabang" onchange="refreshLoseKeepPreview()" class="form-input-sm w-full border border-slate-200 px-3 py-2 text-xs">
                        <option value="ALL">Semua Cabang</option>
                    </select>
                </div>
                <div>
                    <label for="lose-filter-brand" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Brand / Item</label>
                    <select id="lose-filter-brand" onchange="refreshLoseKeepPreview()" class="form-input-sm w-full border border-slate-200 px-3 py-2 text-xs">
                        <option value="ALL">Semua Brand</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                <div>
                    <label for="lose-filter-reason" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Alasan Lose</label>
                    <select id="lose-filter-reason" onchange="refreshLoseKeepPreview()" class="form-input-sm w-full border border-slate-200 px-3 py-2 text-xs">
                        <option value="ALL">Semua Alasan</option>
                        <option value="harga">Harga / Kompetitor</option>
                        <option value="stok">Stok / Warna Kosong</option>
                        <option value="kredit">Kendala Kredit / Limit</option>
                        <option value="no_respon">Tidak Respon</option>
                        <option value="lainnya">Alasan Lainnya</option>
                    </select>
                </div>
                <div>
                    <label for="lose-filter-age" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Umur Min. Lose</label>
                    <select id="lose-filter-age" onchange="refreshLoseKeepPreview()" class="form-input-sm w-full border border-slate-200 px-3 py-2 text-xs">
                        <option value="0">Hari Ini (&ge; 0 Hari)</option>
                        <option value="1">&ge; 1 Hari Lalu</option>
                        <option value="3" selected>&ge; 3 Hari Lalu</option>
                        <option value="7">&ge; 7 Hari Lalu</option>
                        <option value="14">&ge; 14 Hari Lalu</option>
                    </select>
                </div>
                <div>
                    <label for="lose-filter-cooldown" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Cooldown Broadcast</label>
                    <select id="lose-filter-cooldown" onchange="refreshLoseKeepPreview()" class="form-input-sm w-full border border-slate-200 px-3 py-2 text-xs">
                        <option value="0">Tanpa Cooldown</option>
                        <option value="7" selected>7 Hari Terakhir</option>
                        <option value="14">14 Hari Terakhir</option>
                        <option value="30">30 Hari Terakhir</option>
                    </select>
                </div>
                <div>
                    <label for="lose-filter-class" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Klasifikasi Lead</label>
                    <select id="lose-filter-class" onchange="refreshLoseKeepPreview()" class="form-input-sm w-full border border-slate-200 px-3 py-2 text-xs">
                        <option value="auto" selected>Otomatis per Alasan</option>
                        <option value="tinggi">Tinggi (Prioritas)</option>
                        <option value="sedang">Sedang</option>
                        <option value="rendah">Rendah</option>
                        <option value="baru">Baru</option>
                    </select>
                </div>
            </div>

            <!-- Analysis Result Box -->
            <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-600">Hasil Analisa Back-End</span>
                    <span id="lose-analysis-loading" class="hidden text-[11px] font-semibold text-indigo-600">Menganalisa data...</span>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                    <div class="rounded-lg border border-slate-200 bg-white p-2.5">
                        <div class="text-[10px] font-bold uppercase text-slate-400">Data LOSE Awal</div>
                        <div id="lose-stat-raw" class="mt-0.5 text-lg font-black text-slate-800">0</div>
                    </div>
                    <div class="rounded-lg border border-amber-200 bg-amber-50/70 p-2.5">
                        <div class="text-[10px] font-bold uppercase text-amber-700">Skip Sudah WIN/Aktif</div>
                        <div id="lose-stat-won" class="mt-0.5 text-lg font-black text-amber-700">0</div>
                    </div>
                    <div class="rounded-lg border border-sky-200 bg-sky-50 p-2.5">
                        <div class="text-[10px] font-bold uppercase text-sky-700">Skip Cooldown / Baru</div>
                        <div id="lose-stat-cooldown" class="mt-0.5 text-lg font-black text-sky-700">0</div>
                    </div>
                    <div class="rounded-lg border border-emerald-200 bg-emerald-50/70 p-2.5">
                        <div class="text-[10px] font-bold uppercase text-emerald-700">Siap Dibroadcast</div>
                        <div id="lose-stat-ready" class="mt-0.5 text-lg font-black text-emerald-700">0</div>
                    </div>
                </div>

                <!-- Sample Preview -->
                <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
                    <div class="border-b border-slate-100 bg-slate-50 px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-500">
                        Pratinjau Kandidat Teratas (Maks. 8 Kontak)
                    </div>
                    <div class="max-h-44 overflow-y-auto">
                        <table class="w-full text-left text-[11px]">
                            <tbody id="lose-preview-tbody" class="divide-y divide-slate-100">
                                <tr><td class="px-3 py-4 text-center text-slate-400">Memuat analisa kandidat...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div id="lose-import-result-box" class="hidden rounded-xl border p-3 text-xs font-semibold"></div>
        </div>

        <div class="mt-5 flex items-center justify-end gap-2.5 border-t border-slate-100 pt-3.5">
            <button type="button" onclick="closeLoseKeepModal()" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 transition cursor-pointer">Batal</button>
            <button type="button" id="btn-submit-lose-keep-import" disabled onclick="executeLoseKeepImport()" class="inline-flex items-center gap-1.5 rounded-xl bg-rose-600 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-rose-700 disabled:cursor-not-allowed disabled:opacity-50 transition cursor-pointer">
                <span id="btn-submit-lose-keep-label">Tarik ke Leads Broadcast</span>
            </button>
        </div>
    </div>
</div>

<script>
let loseKeepOptionsLoaded = false;

async function openLoseKeepModal(preselectPeriode = '') {
    const modal = document.getElementById('lose-keep-import-modal');
    if (!modal) return;

    const resultBox = document.getElementById('lose-import-result-box');
    if (resultBox) {
        resultBox.classList.add('hidden');
        resultBox.textContent = '';
    }

    modal.classList.remove('hidden');
    modal.classList.add('flex');

    await refreshLoseKeepPreview(preselectPeriode);
}

function closeLoseKeepModal() {
    const modal = document.getElementById('lose-keep-import-modal');
    if (!modal) return;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}

async function refreshLoseKeepPreview(preselectPeriode = '') {
    const loadingEl = document.getElementById('lose-analysis-loading');
    const submitBtn = document.getElementById('btn-submit-lose-keep-import');
    if (loadingEl) loadingEl.classList.remove('hidden');
    if (submitBtn) submitBtn.disabled = true;

    const periodeEl = document.getElementById('lose-filter-periode');
    if (preselectPeriode && periodeEl) {
        const exists = Array.from(periodeEl.options).some(o => o.value === preselectPeriode);
        if (!exists && preselectPeriode !== 'ALL') {
            const opt = document.createElement('option');
            opt.value = preselectPeriode;
            opt.textContent = preselectPeriode;
            periodeEl.appendChild(opt);
        }
        periodeEl.value = preselectPeriode;
    }

    const params = new URLSearchParams({
        periode: periodeEl?.value || 'ALL',
        cabang: document.getElementById('lose-filter-cabang')?.value || 'ALL',
        brand: document.getElementById('lose-filter-brand')?.value || 'ALL',
        reason_segment: document.getElementById('lose-filter-reason')?.value || 'ALL',
        min_age_days: document.getElementById('lose-filter-age')?.value || '3',
        cooldown_days: document.getElementById('lose-filter-cooldown')?.value || '7',
        classification: document.getElementById('lose-filter-class')?.value || 'auto',
    });

    try {
        const res = await fetch(`{{ route('leads.lose_keep.preview', [], false) }}?${params.toString()}`, {
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            cache: 'no-store'
        });

        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Gagal menganalisa data Keep LOSE.');
        }

        if (!loseKeepOptionsLoaded && data.options) {
            populateSelectOptions('lose-filter-periode', data.options.periods || [], 'Semua Periode', preselectPeriode || periodeEl?.value || 'ALL');
            populateSelectOptions('lose-filter-cabang', data.options.branches || [], 'Semua Cabang', 'ALL');
            populateSelectOptions('lose-filter-brand', data.options.brands || [], 'Semua Brand', 'ALL');
            loseKeepOptionsLoaded = true;
        }

        const st = data.stats || {};
        document.getElementById('lose-stat-raw').textContent = Number(st.raw_lose_rows || 0).toLocaleString('id-ID');
        document.getElementById('lose-stat-won').textContent = Number(st.suppressed_won_active || 0).toLocaleString('id-ID');
        document.getElementById('lose-stat-cooldown').textContent = Number((st.suppressed_cooldown || 0) + (st.too_recent || 0)).toLocaleString('id-ID');
        document.getElementById('lose-stat-ready').textContent = Number(st.ready_count || 0).toLocaleString('id-ID');

        const tbody = document.getElementById('lose-preview-tbody');
        const items = data.preview || [];
        if (tbody) {
            if (items.length === 0) {
                tbody.innerHTML = '<tr><td class="px-3 py-4 text-center text-slate-400">Tidak ada kandidat LOSE yang memenuhi filter saat ini.</td></tr>';
            } else {
                tbody.innerHTML = items.map(item => `
                    <tr>
                        <td class="px-3 py-2 font-bold text-slate-800">${escapeLoseHtml(item.name)}<div class="font-mono text-[10px] text-slate-400 font-normal">${escapeLoseHtml(item.phone)} · ${escapeLoseHtml(item.cabang)}</div></td>
                        <td class="px-3 py-2 text-slate-700">${escapeLoseHtml(item.item)}<div class="text-[10px] text-slate-400">${escapeLoseHtml(item.lose_date)} (${escapeLoseHtml(item.status_asal)})</div></td>
                        <td class="px-3 py-2 text-right"><span class="inline-flex rounded-full bg-rose-50 border border-rose-200 px-2 py-0.5 text-[10px] font-bold text-rose-700">${escapeLoseHtml(item.reason_label)}</span><div class="mt-0.5 text-[10px] text-slate-400 truncate max-w-[160px] ml-auto" title="${escapeLoseHtml(item.feedback)}">${escapeLoseHtml(item.feedback)}</div></td>
                    </tr>
                `).join('');
            }
        }

        if (submitBtn) {
            submitBtn.disabled = Number(st.ready_count || 0) === 0;
            const labelEl = document.getElementById('btn-submit-lose-keep-label');
            if (labelEl) {
                labelEl.textContent = Number(st.ready_count || 0) > 0
                    ? `Tarik ${Number(st.ready_count).toLocaleString('id-ID')} Lead ke Broadcast`
                    : 'Tarik ke Leads Broadcast';
            }
        }
    } catch (err) {
        const tbody = document.getElementById('lose-preview-tbody');
        if (tbody) {
            tbody.innerHTML = `<tr><td class="px-3 py-4 text-center text-rose-600">${escapeLoseHtml(err.message || 'Gagal memuat analisa.')}</td></tr>`;
        }
    } finally {
        if (loadingEl) loadingEl.classList.add('hidden');
    }
}

function populateSelectOptions(id, items, defaultLabel, selectedVal) {
    const sel = document.getElementById(id);
    if (!sel) return;
    sel.innerHTML = `<option value="ALL">${defaultLabel}</option>` + items.map(v => `<option value="${escapeLoseHtml(v)}">${escapeLoseHtml(v)}</option>`).join('');
    if (selectedVal && Array.from(sel.options).some(o => o.value === selectedVal)) {
        sel.value = selectedVal;
    }
}

function escapeLoseHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

async function executeLoseKeepImport() {
    const submitBtn = document.getElementById('btn-submit-lose-keep-import');
    const labelEl = document.getElementById('btn-submit-lose-keep-label');
    const resultBox = document.getElementById('lose-import-result-box');

    if (submitBtn) submitBtn.disabled = true;
    if (labelEl) labelEl.textContent = 'Menarik data...';
    if (resultBox) resultBox.classList.add('hidden');

    try {
        const res = await fetch(`{{ route('leads.lose_keep.import', [], false) }}`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                periode: document.getElementById('lose-filter-periode')?.value || 'ALL',
                cabang: document.getElementById('lose-filter-cabang')?.value || 'ALL',
                brand: document.getElementById('lose-filter-brand')?.value || 'ALL',
                reason_segment: document.getElementById('lose-filter-reason')?.value || 'ALL',
                min_age_days: Number(document.getElementById('lose-filter-age')?.value || 3),
                cooldown_days: Number(document.getElementById('lose-filter-cooldown')?.value || 7),
                classification: document.getElementById('lose-filter-class')?.value || 'auto',
            })
        });

        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Gagal menarik data Keep LOSE.');
        }

        if (resultBox) {
            resultBox.className = 'rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-xs font-semibold text-emerald-800';
            resultBox.textContent = data.message;
            resultBox.classList.remove('hidden');
        }

        setTimeout(() => {
            window.location.reload();
        }, 700);
    } catch (err) {
        if (resultBox) {
            resultBox.className = 'rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs font-semibold text-rose-700';
            resultBox.textContent = err.message || 'Terjadi kesalahan saat menarik data.';
            resultBox.classList.remove('hidden');
        }
        if (submitBtn) submitBtn.disabled = false;
        if (labelEl) labelEl.textContent = 'Tarik ke Leads Broadcast';
    }
}

document.addEventListener('DOMContentLoaded', () => {
    try {
        if (sessionStorage.getItem('dcms_open_lose_modal') === '1') {
            const p = sessionStorage.getItem('dcms_open_lose_modal_periode') || 'ALL';
            sessionStorage.removeItem('dcms_open_lose_modal');
            sessionStorage.removeItem('dcms_open_lose_modal_periode');
            openLoseKeepModal(p);
        }
    } catch (e) {}
});
</script>
