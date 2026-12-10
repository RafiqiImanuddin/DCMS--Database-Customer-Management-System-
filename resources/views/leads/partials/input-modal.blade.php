@php
    $initialInputMode = old('input_mode', 'single');
    if (! in_array($initialInputMode, ['single', 'bulk', 'file'], true)) {
        $initialInputMode = 'single';
    }
    $hasLeadInputErrors = $errors->hasAny(['input_mode', 'phone', 'bulk_text', 'import_file', 'customer_name', 'item_name', 'classification']);
@endphp

<div id="input-leads-modal"
    class="fixed inset-0 z-50 {{ $hasLeadInputErrors ? 'flex' : 'hidden' }} items-center justify-center overflow-y-auto bg-slate-900/60 p-4 backdrop-blur-xs"
    role="dialog"
    aria-modal="true"
    aria-labelledby="input-leads-modal-title"
    onclick="if (event.target === this) closeInputLeadsModal()">
    <div class="w-full max-w-2xl rounded-2xl border border-slate-200 bg-white shadow-2xl">
        <!-- Header -->
        <div class="flex items-center justify-between rounded-t-2xl border-b border-slate-100 bg-slate-50/70 px-6 py-4">
            <div>
                <div class="flex items-center gap-2">
                    <span class="inline-flex size-7 items-center justify-center rounded-lg bg-emerald-100 text-emerald-700">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                    </span>
                    <h3 id="input-leads-modal-title" class="text-base font-black text-slate-900">Input Data Broadcast</h3>
                </div>
                <p class="mt-0.5 text-xs text-slate-500">Tambahkan kontak pelanggan langsung ke daftar Leads Customer agar siap dikirim broadcast WhatsApp.</p>
            </div>
            <button type="button" onclick="closeInputLeadsModal()" class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-200/70 hover:text-slate-700" aria-label="Tutup modal">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Tabs -->
        <div class="flex border-b border-slate-200 bg-white px-6 pt-3 gap-1">
            <button type="button" id="lead-tab-btn-single" onclick="switchInputLeadTab('single')"
                class="lead-input-tab rounded-t-xl border-b-2 px-4 py-2 text-xs font-bold transition">
                Input Satuan
            </button>
            <button type="button" id="lead-tab-btn-bulk" onclick="switchInputLeadTab('bulk')"
                class="lead-input-tab rounded-t-xl border-b-2 px-4 py-2 text-xs font-bold transition">
                Paste Daftar Nomor
            </button>
            <button type="button" id="lead-tab-btn-file" onclick="switchInputLeadTab('file')"
                class="lead-input-tab rounded-t-xl border-b-2 px-4 py-2 text-xs font-bold transition">
                Upload Excel / CSV
            </button>
        </div>

        <!-- Form -->
        <form method="POST" action="{{ route('leads.store') }}" enctype="multipart/form-data" class="p-6 space-y-4">
            @csrf
            <input type="hidden" name="input_mode" id="lead-input-mode" value="{{ $initialInputMode }}">

            @if($hasLeadInputErrors)
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-700">
                    {{ $errors->first() }}
                </div>
            @endif

            <!-- Panel 1: Satuan -->
            <div id="lead-tab-panel-single" class="space-y-3.5">
                <div class="grid gap-3.5 sm:grid-cols-2">
                    <div>
                        <label for="single-lead-phone" class="block text-xs font-bold text-slate-700 mb-1">Nomor WhatsApp <span class="text-rose-500">*</span></label>
                        <input type="text" id="single-lead-phone" name="phone" value="{{ old('phone') }}" class="dcms-input text-xs font-semibold" placeholder="Contoh: 081234567890 atau 6281234567890">
                        <p class="mt-1 text-[11px] text-slate-400">Otomatis dikonversi ke format 62xxx.</p>
                    </div>
                    <div>
                        <label for="single-lead-name" class="block text-xs font-bold text-slate-700 mb-1">Nama Pelanggan <span class="font-normal text-slate-400">(opsional)</span></label>
                        <input type="text" id="single-lead-name" name="customer_name" value="{{ old('customer_name') }}" maxlength="150" class="dcms-input text-xs" placeholder="Contoh: Budi Santoso">
                    </div>
                </div>
                <div>
                    <label for="single-lead-item" class="block text-xs font-bold text-slate-700 mb-1">Produk / Item <span class="font-normal text-slate-400">(opsional, untuk variabel {item})</span></label>
                    <input type="text" id="single-lead-item" name="item_name" value="{{ old('item_name') }}" maxlength="255" class="dcms-input text-xs" placeholder="Contoh: iPhone 15 128GB / Promo Cashback">
                </div>
            </div>

            <!-- Panel 2: Copy-Paste Massal -->
            <div id="lead-tab-panel-bulk" class="hidden space-y-3">
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label for="bulk-lead-text" class="block text-xs font-bold text-slate-700">Daftar Kontak (1 baris = 1 kontak) <span class="text-rose-500">*</span></label>
                        <span id="bulk-lead-counter" class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold text-slate-600">0 nomor terdeteksi</span>
                    </div>
                    <textarea id="bulk-lead-text" name="bulk_text" rows="6" oninput="if(window.dcmsDebounce){dcmsDebounce('bulk-lead-counter', updateBulkLeadCounter, 120)}else{updateBulkLeadCounter()}" class="dcms-input font-mono text-xs leading-relaxed" placeholder="Tempel nomor HP saja atau beserta nama/produk, contoh:&#10;081234567890&#10;Budi Santoso, 081298765432, iPhone 15&#10;Ani | 6285151207273 | Samsung A55">{{ old('bulk_text') }}</textarea>
                    <p class="mt-1.5 text-[11px] text-slate-500">Mendukung pemisah koma (<code class="rounded bg-slate-100 px-1">,</code>), titik koma (<code class="rounded bg-slate-100 px-1">;</code>), tab (copy langsung dari Excel), atau <code class="rounded bg-slate-100 px-1">|</code>.</p>
                </div>
            </div>

            <!-- Panel 3: Upload Excel / CSV -->
            <div id="lead-tab-panel-file" class="hidden space-y-3">
                <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50/70 p-4">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <div class="text-xs font-bold text-slate-800">Upload File Excel atau CSV (.xlsx, .xls, .csv)</div>
                            <p class="mt-0.5 text-[11px] text-slate-500">Cukup siapkan kolom <strong>No HP</strong> (wajib), serta <strong>Nama</strong> &amp; <strong>Produk</strong> (opsional).</p>
                        </div>
                        <a href="{{ route('leads.import_template') }}" download="template-input-leads-broadcast.xlsx" class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-[11px] font-bold text-emerald-700 hover:bg-emerald-100 transition">
                            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v12m0 0l-4-4m4 4l4-4M4 20h16"/></svg>
                            Download Template (.xlsx)
                        </a>
                    </div>
                    <input type="file" id="import-lead-file" name="import_file" accept=".xlsx,.xls,.csv,.txt" class="mt-3 block w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-brand-50 file:px-3 file:py-1 file:text-xs file:font-bold file:text-brand-700 hover:file:bg-brand-100">
                </div>
            </div>

            <!-- Opsi Tambahan Bersama -->
            <div class="grid gap-3.5 border-t border-slate-100 pt-3.5 sm:grid-cols-2">
                <div id="lead-default-item-wrap" class="{{ $initialInputMode === 'single' ? 'hidden' : '' }}">
                    <label for="lead-default-item" class="block text-xs font-bold text-slate-700 mb-1">Produk Default <span class="font-normal text-slate-400">(jika di baris kosong)</span></label>
                    <input type="text" id="lead-default-item" name="default_item" value="{{ old('default_item') }}" maxlength="255" class="dcms-input text-xs" placeholder="Contoh: Promo Gadgetmart">
                </div>
                <div>
                    <label for="lead-input-classification" class="block text-xs font-bold text-slate-700 mb-1">Klasifikasi Lead</label>
                    <select id="lead-input-classification" name="classification" class="dcms-input text-xs font-semibold">
                        @foreach(['baru' => 'Baru', 'tinggi' => 'Tinggi (Prioritas)', 'sedang' => 'Sedang', 'rendah' => 'Rendah'] as $clsVal => $clsLabel)
                            <option value="{{ $clsVal }}" @selected(old('classification', 'baru') === $clsVal)>{{ $clsLabel }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <!-- Footer Actions -->
            <div class="flex items-center justify-end gap-2.5 border-t border-slate-100 pt-4">
                <button type="button" onclick="closeInputLeadsModal()" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 transition">Batal</button>
                <button type="submit" id="input-leads-submit-btn" class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-5 py-2 text-xs font-bold text-white shadow-sm hover:bg-emerald-700 transition">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    <span>Simpan ke Daftar Broadcast</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openInputLeadsModal(defaultTab = null) {
    const modal = document.getElementById('input-leads-modal');
    if (!modal) return;
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.body.style.overflow = 'hidden';

    const mode = defaultTab || document.getElementById('lead-input-mode')?.value || 'single';
    switchInputLeadTab(mode);
}

function closeInputLeadsModal() {
    const modal = document.getElementById('input-leads-modal');
    if (!modal) return;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    document.body.style.overflow = '';
}

function switchInputLeadTab(mode) {
    const validModes = ['single', 'bulk', 'file'];
    if (!validModes.includes(mode)) mode = 'single';

    const modeInput = document.getElementById('lead-input-mode');
    if (modeInput) modeInput.value = mode;

    validModes.forEach((m) => {
        const btn = document.getElementById(`lead-tab-btn-${m}`);
        const panel = document.getElementById(`lead-tab-panel-${m}`);
        const isActive = m === mode;

        if (panel) panel.classList.toggle('hidden', !isActive);
        if (btn) {
            btn.className = isActive
                ? 'lead-input-tab rounded-t-xl border-b-2 border-emerald-600 bg-emerald-50/50 px-4 py-2 text-xs font-bold text-emerald-700 transition'
                : 'lead-input-tab rounded-t-xl border-b-2 border-transparent px-4 py-2 text-xs font-bold text-slate-500 hover:text-slate-800 transition';
        }
    });

    const defaultItemWrap = document.getElementById('lead-default-item-wrap');
    if (defaultItemWrap) {
        defaultItemWrap.classList.toggle('hidden', mode === 'single');
    }

    if (mode === 'bulk') {
        updateBulkLeadCounter();
    }
}

function updateBulkLeadCounter() {
    const textarea = document.getElementById('bulk-lead-text');
    const counter = document.getElementById('bulk-lead-counter');
    if (!textarea || !counter) return;

    const lines = textarea.value.split(/\r\n|\r|\n/).map((l) => l.trim()).filter(Boolean);
    let validCount = 0;
    lines.forEach((line) => {
        const digitsMatch = line.match(/(?:\+?62|0?8)[0-9\-\s]{7,16}/);
        if (digitsMatch) {
            const digits = digitsMatch[0].replace(/\D/g, '');
            if (digits.length >= 9 && digits.length <= 16) validCount++;
        }
    });

    counter.textContent = `${validCount} / ${lines.length} baris valid`;
}

document.addEventListener('DOMContentLoaded', () => {
    switchInputLeadTab(document.getElementById('lead-input-mode')?.value || 'single');
});
</script>
