@php
    $categoryStyles = [
        'Follow Up' => 'bg-sky-100 text-sky-800 border-sky-200',
        'Up-Selling' => 'bg-purple-100 text-purple-800 border-purple-200',
        'Cross-Selling' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
        'Objection & Audit' => 'bg-amber-100 text-amber-800 border-amber-200',
    ];
@endphp

<div class="space-y-6">
    @if ($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800">
            <div class="font-bold mb-1">Periksa kembali isian modul:</div>
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Banner Header -->
    <div class="rounded-3xl border border-indigo-200/80 bg-gradient-to-br from-indigo-50/70 via-white to-emerald-50/50 p-6 sm:p-8 shadow-xs">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="max-w-3xl">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 text-white px-2.5 py-1 text-xs font-black">
                        MODUL STEP-BY-STEP PENAWARAN &amp; FOLLOW UP
                    </span>
                    <span class="inline-flex items-center rounded-full bg-white border border-slate-200 px-2.5 py-0.5 text-[11px] font-bold text-slate-600">
                        {{ count($modules) }} Modul Aktif
                    </span>
                    @if ($isSuperAdmin)
                        <span class="inline-flex items-center rounded-full bg-amber-100 border border-amber-200 px-2.5 py-0.5 text-[11px] font-bold text-amber-800">
                            Mode Superadmin: Bisa Tambah &amp; Update Modul
                        </span>
                    @endif
                </div>
                <h2 class="mt-3 text-2xl font-black tracking-tight text-slate-900 sm:text-3xl">
                    Runtutan Step-by-Step Follow Up User, Cross-Selling &amp; Up-Selling
                </h2>
                <p class="mt-2 text-xs sm:text-sm text-slate-600 leading-relaxed">
                    Panduan operasional terstruktur mulai dari cara follow-up user, teknik menaikkan kelas unit (<strong>Up-Selling</strong>), hingga penawaran item pelengkap (<strong>Antigores, Case HP, Kartu Perdana</strong>) lengkap dengan contoh script siap salin dan catatan Format Keep DCMS.
                </p>
            </div>

            @if ($isSuperAdmin)
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <button type="button" onclick="openSopModuleModal(null)"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 px-4 py-2.5 text-xs font-bold text-white shadow-xs hover:bg-indigo-700 transition cursor-pointer">
                        <span>+ Tambah Modul Baru</span>
                    </button>
                    <form action="{{ route('guidance.modules.reset') }}" method="POST" onsubmit="return confirm('Kembalikan seluruh modul ke template standar bawaan sistem? Perubahan kustom akan diganti.');">
                        @csrf
                        <button type="submit"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-50 transition cursor-pointer">
                            <span>Reset Standar</span>
                        </button>
                    </form>
                </div>
            @endif
        </div>

        <!-- Filter Bar -->
        <div class="mt-6 flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-4 border-t border-slate-200/80">
            <div class="flex flex-wrap items-center gap-1.5" id="sopCategoryFilterBar">
                @foreach (['ALL' => 'Semua Modul', 'Follow Up' => 'Follow Up', 'Up-Selling' => 'Up-Selling', 'Cross-Selling' => 'Cross-Selling', 'Objection & Audit' => 'Objection & Audit'] as $catKey => $catLabel)
                    <button type="button"
                            data-cat="{{ $catKey }}"
                            onclick="filterSopModules('{{ $catKey }}')"
                            class="sop-cat-btn rounded-lg px-3 py-1.5 text-xs font-bold transition cursor-pointer {{ $catKey === 'ALL' ? 'bg-slate-900 text-white shadow-xs' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' }}">
                        {{ $catLabel }}
                    </button>
                @endforeach
            </div>

            <div class="flex items-center gap-2">
                <input type="text"
                       id="sopModuleSearchInput"
                       autocomplete="off"
                       oninput="applySopModuleFilters()"
                       placeholder="Cari modul, antigores, case, perdana..."
                       class="dcms-input w-full sm:w-64 py-1.5 px-3 text-xs" />
                <span id="sopProgressSummary" class="whitespace-nowrap rounded-lg bg-emerald-50 border border-emerald-200 px-2.5 py-1.5 text-[11px] font-bold text-emerald-700">
                    0/0 Step Dipahami
                </span>
            </div>
        </div>
    </div>

    <!-- Daftar Modul Step-by-Step -->
    <div class="space-y-5" id="sopModulesContainer">
        @forelse ($modules as $mod)
            @php
                $badgeCls = $categoryStyles[$mod['category']] ?? 'bg-slate-100 text-slate-700 border-slate-200';
            @endphp
            <article class="sop-module-card rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden transition"
                     data-module-id="{{ $mod['id'] }}"
                     data-category="{{ $mod['category'] }}"
                     data-search="{{ strtolower($mod['title'].' '.$mod['category'].' '.$mod['items_badge'].' '.$mod['summary']) }}">

                <!-- Module Header -->
                <div class="p-5 sm:p-6 bg-slate-50/70 border-b border-slate-200/80">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                        <div class="space-y-1.5 flex-1 min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center justify-center rounded-lg bg-slate-900 text-white px-2 py-0.5 text-[11px] font-black">
                                    #{{ $mod['order'] }}
                                </span>
                                <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-bold {{ $badgeCls }}">
                                    {{ $mod['category'] }}
                                </span>
                                @if (! empty($mod['items_badge']))
                                    <span class="inline-flex items-center rounded-full bg-white border border-slate-200 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600">
                                        {{ $mod['items_badge'] }}
                                    </span>
                                @endif
                            </div>

                            <h3 class="text-base sm:text-lg font-black text-slate-900 tracking-tight">
                                {{ $mod['title'] }}
                            </h3>

                            @if (! empty($mod['summary']))
                                <p class="text-xs text-slate-600 leading-relaxed max-w-4xl">
                                    {{ $mod['summary'] }}
                                </p>
                            @endif

                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 pt-1 text-[11px] text-slate-500">
                                <span><strong class="text-slate-700">Target Tim:</strong> {{ $mod['role_target'] }}</span>
                                <span><strong class="text-slate-700">Jumlah Langkah:</strong> {{ count($mod['steps']) }} Step</span>
                                <span><strong class="text-slate-700">Update Terakhir:</strong> {{ $mod['updated_at'] }} ({{ $mod['updated_by'] }})</span>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <button type="button"
                                    onclick="toggleSopModuleBody('{{ $mod['id'] }}')"
                                    id="toggleBtn-{{ $mod['id'] }}"
                                    class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-100 transition cursor-pointer">
                                <span>Ciutkan</span>
                            </button>

                            @if ($isSuperAdmin)
                                <button type="button"
                                        onclick="openSopModuleModal('{{ $mod['id'] }}')"
                                        class="inline-flex items-center gap-1 rounded-xl bg-amber-50 border border-amber-200 px-3 py-1.5 text-xs font-bold text-amber-800 hover:bg-amber-100 transition cursor-pointer">
                                    <span>✏️ Update Modul</span>
                                </button>
                                <form action="{{ route('guidance.modules.destroy', $mod['id']) }}" method="POST" onsubmit="return confirm('Hapus modul \"{{ addslashes($mod['title']) }}\"?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            class="inline-flex items-center rounded-xl bg-rose-50 border border-rose-200 px-2.5 py-1.5 text-xs font-bold text-rose-700 hover:bg-rose-100 transition cursor-pointer"
                                            title="Hapus modul ini">
                                        🗑️
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- Module Steps Timeline -->
                <div id="moduleBody-{{ $mod['id'] }}" class="p-5 sm:p-6 space-y-4">
                    <div class="space-y-3">
                        @foreach ($mod['steps'] as $step)
                            @php
                                $stepKey = $mod['id'].'_step_'.$step['step_no'];
                                $scriptDomId = 'sopScript_'.$mod['id'].'_'.$step['step_no'];
                            @endphp
                            <div class="rounded-2xl border border-slate-200 bg-slate-50/40 p-4 sm:p-5 transition hover:border-indigo-200">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-slate-200/70">
                                    <div class="flex items-center gap-2.5">
                                        <span class="grid size-7 place-items-center rounded-lg bg-indigo-600 text-white text-xs font-black shrink-0">
                                            {{ $step['step_no'] }}
                                        </span>
                                        <div>
                                            <h4 class="text-sm font-bold text-slate-900">{{ $step['title'] }}</h4>
                                            <span class="text-[11px] font-semibold text-indigo-700">PIC: {{ $step['pic'] }}</span>
                                        </div>
                                    </div>

                                    <label class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-600 cursor-pointer select-none shrink-0">
                                        <input type="checkbox"
                                               class="sop-step-check rounded text-emerald-600 focus:ring-emerald-500"
                                               data-step-key="{{ $stepKey }}"
                                               onchange="toggleSopStepDone('{{ $stepKey }}', this.checked)" />
                                        <span>Sudah Dipahami</span>
                                    </label>
                                </div>

                                <div class="mt-3 grid grid-cols-1 {{ ! empty($step['script']) ? 'lg:grid-cols-2' : '' }} gap-4 text-xs">
                                    <div class="space-y-2">
                                        <div>
                                            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Cara Eksekusi Step</div>
                                            <p class="text-slate-700 leading-relaxed whitespace-pre-line">{{ $step['instruction'] }}</p>
                                        </div>

                                        @if (! empty($step['output']))
                                            <div class="rounded-xl bg-emerald-50/70 border border-emerald-200/80 px-3 py-2">
                                                <span class="font-bold text-emerald-800">Output / Hasil Diharapkan:</span>
                                                <span class="text-emerald-900">{{ $step['output'] }}</span>
                                            </div>
                                        @endif
                                    </div>

                                    @if (! empty($step['script']))
                                        <div class="rounded-xl border border-indigo-200/80 bg-white p-3.5 flex flex-col justify-between gap-2">
                                            <div>
                                                <div class="flex items-center justify-between gap-2 mb-1.5">
                                                    <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-700">💬 Contoh Script Siap Pakai</span>
                                                    <button type="button"
                                                            onclick="copySopSnippet('{{ $scriptDomId }}', this)"
                                                            class="rounded-lg bg-indigo-50 border border-indigo-200 px-2.5 py-1 text-[11px] font-bold text-indigo-700 hover:bg-indigo-100 transition cursor-pointer">
                                                        📋 Salin Script
                                                    </button>
                                                </div>
                                                <p id="{{ $scriptDomId }}" class="text-xs text-slate-700 leading-relaxed whitespace-pre-line font-medium">{{ $step['script'] }}</p>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @if (! empty($mod['catatan_template']))
                        @php $catatanDomId = 'sopCatatan_'.$mod['id']; @endphp
                        <div class="rounded-2xl border border-amber-200 bg-amber-50/60 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="text-xs">
                                <span class="font-bold uppercase tracking-wider text-amber-800 block text-[11px]">Standar Baris Catatan Format Keep</span>
                                <code id="{{ $catatanDomId }}" class="mt-1 inline-block font-mono text-xs font-bold text-slate-900">{{ $mod['catatan_template'] }}</code>
                            </div>
                            <button type="button"
                                    onclick="copySopSnippet('{{ $catatanDomId }}', this)"
                                    class="shrink-0 rounded-xl bg-white border border-amber-300 px-3 py-1.5 text-xs font-bold text-amber-800 hover:bg-amber-100 transition cursor-pointer">
                                📋 Salin Catatan
                            </button>
                        </div>
                    @endif
                </div>
            </article>
        @empty
            <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center text-xs text-slate-500">
                Belum ada modul SOP yang tersedia.
            </div>
        @endforelse
    </div>
</div>

@if ($isSuperAdmin)
<!-- Modal Tambah / Update Modul (Khusus Superadmin) -->
<div id="sopModuleModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs overflow-y-auto">
    <div class="relative w-full max-w-4xl rounded-3xl bg-white shadow-2xl border border-slate-200 my-6 overflow-hidden">
        <div class="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-6 py-4">
            <div>
                <h3 id="sopModalTitle" class="text-base font-black text-slate-900">Update Modul SOP</h3>
                <p class="text-xs text-slate-500">Perubahan langsung tampil untuk seluruh Admin Sosmed &amp; Tim Sales.</p>
            </div>
            <button type="button" onclick="closeSopModuleModal()" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-200 hover:text-slate-700 cursor-pointer">✕</button>
        </div>

        <form action="{{ route('guidance.modules.save') }}" method="POST" class="p-6 space-y-5 max-h-[80vh] overflow-y-auto">
            @csrf
            <input type="hidden" name="id" id="sopFieldId" value="" />

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                <div class="sm:col-span-2">
                    <label class="font-bold text-slate-700 block mb-1">Judul Modul <span class="text-rose-500">*</span></label>
                    <input type="text" name="title" id="sopFieldTitle" required autocomplete="off"
                           placeholder="Contoh: Modul Cross-Selling Antigores, Case HP & Kartu Perdana"
                           class="dcms-input w-full py-2 px-3 text-xs" />
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Urutan Tampil <span class="text-rose-500">*</span></label>
                    <input type="number" name="order" id="sopFieldOrder" min="1" max="100" required value="1"
                           class="dcms-input w-full py-2 px-3 text-xs" />
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Kategori <span class="text-rose-500">*</span></label>
                    <select name="category" id="sopFieldCategory" required class="dcms-input w-full py-2 px-3 text-xs">
                        <option value="Follow Up">Follow Up</option>
                        <option value="Up-Selling">Up-Selling</option>
                        <option value="Cross-Selling">Cross-Selling</option>
                        <option value="Objection & Audit">Objection &amp; Audit</option>
                    </select>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Target Tim / PIC <span class="text-rose-500">*</span></label>
                    <input type="text" name="role_target" id="sopFieldRole" required autocomplete="off"
                           placeholder="Admin Sosmed & Tim FU Cabang"
                           class="dcms-input w-full py-2 px-3 text-xs" />
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Label Item / Fokus</label>
                    <input type="text" name="items_badge" id="sopFieldItemsBadge" autocomplete="off"
                           placeholder="Antigores • Case HP • Kartu Perdana"
                           class="dcms-input w-full py-2 px-3 text-xs" />
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Ringkasan Modul</label>
                    <textarea name="summary" id="sopFieldSummary" rows="2"
                              placeholder="Penjelasan singkat tujuan modul ini..."
                              class="dcms-input w-full py-2 px-3 text-xs"></textarea>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Standar Baris Catatan Format Keep</label>
                    <textarea name="catatan_template" id="sopFieldCatatan" rows="2"
                              placeholder="Contoh: sdh ditawarkan ATG 10% + Case HP + Kartu Perdana"
                              class="dcms-input w-full py-2 px-3 text-xs font-mono"></textarea>
                </div>
            </div>

            <!-- Dynamic Steps Editor -->
            <div class="space-y-3 border-t border-slate-200 pt-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h4 class="text-sm font-black text-slate-900">Runtutan Langkah (Step-by-Step)</h4>
                        <p class="text-[11px] text-slate-500">Tambahkan, ubah urutan, atau perbarui skrip pada setiap langkah modul.</p>
                    </div>
                    <button type="button" onclick="addSopStepRow()"
                            class="inline-flex items-center gap-1 rounded-xl bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-700 transition cursor-pointer">
                        + Tambah Step
                    </button>
                </div>

                <div id="sopStepBuilderList" class="space-y-3"></div>
            </div>

            <div class="flex items-center justify-end gap-2.5 border-t border-slate-200 pt-4">
                <button type="button" onclick="closeSopModuleModal()"
                        class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer">
                    Batal
                </button>
                <button type="submit"
                        class="rounded-xl bg-indigo-600 px-5 py-2 text-xs font-bold text-white shadow-xs hover:bg-indigo-700 cursor-pointer">
                    Simpan &amp; Publikasikan Modul
                </button>
            </div>
        </form>
    </div>
</div>
@endif

<script>
    let sopActiveCategory = 'ALL';

    function filterSopModules(cat) {
        sopActiveCategory = cat;
        document.querySelectorAll('.sop-cat-btn').forEach(btn => {
            const active = btn.dataset.cat === cat;
            btn.className = active
                ? 'sop-cat-btn rounded-lg px-3 py-1.5 text-xs font-bold transition cursor-pointer bg-slate-900 text-white shadow-xs'
                : 'sop-cat-btn rounded-lg px-3 py-1.5 text-xs font-bold transition cursor-pointer bg-white border border-slate-200 text-slate-600 hover:bg-slate-50';
        });
        applySopModuleFilters();
    }

    function applySopModuleFilters() {
        const q = (document.getElementById('sopModuleSearchInput')?.value || '').trim().toLowerCase();
        document.querySelectorAll('.sop-module-card').forEach(card => {
            const cat = card.dataset.category || '';
            const text = (card.dataset.search || '') + ' ' + card.innerText.toLowerCase();
            const matchCat = sopActiveCategory === 'ALL' || cat === sopActiveCategory;
            const matchQ = q === '' || text.includes(q);
            card.style.display = (matchCat && matchQ) ? '' : 'none';
        });
    }

    function toggleSopModuleBody(modId) {
        const body = document.getElementById('moduleBody-' + modId);
        const btn = document.getElementById('toggleBtn-' + modId);
        if (!body) return;
        const hidden = body.classList.toggle('hidden');
        if (btn) btn.querySelector('span').innerText = hidden ? 'Tampilkan' : 'Ciutkan';
    }

    function copySopSnippet(domId, btn) {
        const text = document.getElementById(domId)?.innerText || '';
        if (!text) return;
        navigator.clipboard?.writeText(text).then(() => {
            const old = btn.innerText;
            btn.innerText = '✓ Tersalin';
            setTimeout(() => { btn.innerText = old; }, 1600);
        });
    }

    function loadSopStepProgress() {
        let saved = {};
        try { saved = JSON.parse(localStorage.getItem('dcms_sop_step_progress') || '{}'); } catch (e) {}
        const boxes = document.querySelectorAll('.sop-step-check');
        let doneCount = 0;
        boxes.forEach(cb => {
            const key = cb.dataset.stepKey;
            const isChecked = !!saved[key];
            cb.checked = isChecked;
            if (isChecked) doneCount++;
        });
        const badge = document.getElementById('sopProgressSummary');
        if (badge) badge.innerText = `${doneCount}/${boxes.length} Step Dipahami`;
    }

    function toggleSopStepDone(stepKey, checked) {
        let saved = {};
        try { saved = JSON.parse(localStorage.getItem('dcms_sop_step_progress') || '{}'); } catch (e) {}
        if (checked) saved[stepKey] = true;
        else delete saved[stepKey];
        try { localStorage.setItem('dcms_sop_step_progress', JSON.stringify(saved)); } catch (e) {}
        loadSopStepProgress();
    }

    document.addEventListener('DOMContentLoaded', loadSopStepProgress);
</script>

@if ($isSuperAdmin)
<script type="application/json" id="sopModulesPayload">@json($modules)</script>
<script>
    const SOP_MODULES_DATA = JSON.parse(document.getElementById('sopModulesPayload')?.textContent || '[]');

    // ===== Superadmin Module Editor =====
    function openSopModuleModal(modId) {
        const modal = document.getElementById('sopModuleModal');
        if (!modal) return;
        const existing = modId ? SOP_MODULES_DATA.find(m => m.id === modId) : null;

        document.getElementById('sopModalTitle').innerText = existing ? 'Update Modul: ' + existing.title : 'Tambah Modul SOP Baru';
        document.getElementById('sopFieldId').value = existing ? existing.id : '';
        document.getElementById('sopFieldTitle').value = existing ? existing.title : '';
        document.getElementById('sopFieldOrder').value = existing ? existing.order : (SOP_MODULES_DATA.length + 1);
        document.getElementById('sopFieldCategory').value = existing ? existing.category : 'Cross-Selling';
        document.getElementById('sopFieldRole').value = existing ? existing.role_target : 'Admin Sosmed & Tim FU Cabang';
        document.getElementById('sopFieldItemsBadge').value = existing ? (existing.items_badge || '') : '';
        document.getElementById('sopFieldSummary').value = existing ? (existing.summary || '') : '';
        document.getElementById('sopFieldCatatan').value = existing ? (existing.catatan_template || '') : '';

        const builder = document.getElementById('sopStepBuilderList');
        builder.innerHTML = '';
        const steps = (existing && Array.isArray(existing.steps) && existing.steps.length > 0)
            ? existing.steps
            : [{ title: '', pic: 'Admin Sosmed', instruction: '', script: '', output: '' }];
        steps.forEach(s => addSopStepRow(s));

        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function closeSopModuleModal() {
        const modal = document.getElementById('sopModuleModal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    function escapeAttr(val) {
        return String(val ?? '')
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function addSopStepRow(stepData = {}) {
        const builder = document.getElementById('sopStepBuilderList');
        if (!builder) return;
        const row = document.createElement('div');
        row.className = 'sop-step-editor-row rounded-2xl border border-slate-200 bg-slate-50/70 p-4 space-y-2.5 text-xs';
        row.innerHTML = `
            <div class="flex items-center justify-between gap-2">
                <span class="sop-step-num-label font-black text-indigo-700">Step</span>
                <div class="flex items-center gap-1.5">
                    <button type="button" onclick="moveSopStepRow(this, -1)" class="rounded-lg border border-slate-200 bg-white px-2 py-0.5 text-[11px] font-bold text-slate-600 hover:bg-slate-100 cursor-pointer" title="Geser ke atas">↑</button>
                    <button type="button" onclick="moveSopStepRow(this, 1)" class="rounded-lg border border-slate-200 bg-white px-2 py-0.5 text-[11px] font-bold text-slate-600 hover:bg-slate-100 cursor-pointer" title="Geser ke bawah">↓</button>
                    <button type="button" onclick="removeSopStepRow(this)" class="rounded-lg border border-rose-200 bg-rose-50 px-2 py-0.5 text-[11px] font-bold text-rose-700 hover:bg-rose-100 cursor-pointer">Hapus Step</button>
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                <div class="sm:col-span-2">
                    <label class="font-semibold text-slate-600 block mb-0.5">Judul Langkah <span class="text-rose-500">*</span></label>
                    <input type="text" data-field="title" required value="${escapeAttr(stepData.title)}" placeholder="Contoh: Penawaran Antigores (ATG)" class="dcms-input w-full py-1.5 px-2.5 text-xs" />
                </div>
                <div>
                    <label class="font-semibold text-slate-600 block mb-0.5">PIC Pelaksana</label>
                    <input type="text" data-field="pic" value="${escapeAttr(stepData.pic || 'Admin Sosmed')}" placeholder="Admin Sosmed / Kasir" class="dcms-input w-full py-1.5 px-2.5 text-xs" />
                </div>
            </div>
            <div>
                <label class="font-semibold text-slate-600 block mb-0.5">Instruksi / Cara Pelaksanaan <span class="text-rose-500">*</span></label>
                <textarea data-field="instruction" required rows="2" placeholder="Jelaskan step yang harus dilakukan tim..." class="dcms-input w-full py-1.5 px-2.5 text-xs">${escapeAttr(stepData.instruction)}</textarea>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div>
                    <label class="font-semibold text-slate-600 block mb-0.5">Contoh Script Penawaran (Opsional)</label>
                    <textarea data-field="script" rows="2" placeholder="Kalimat siap pakai untuk WA atau kasir..." class="dcms-input w-full py-1.5 px-2.5 text-xs">${escapeAttr(stepData.script)}</textarea>
                </div>
                <div>
                    <label class="font-semibold text-slate-600 block mb-0.5">Output / Validasi DCMS (Opsional)</label>
                    <textarea data-field="output" rows="2" placeholder="Contoh: Catatan Format Keep terisi & siap cek AR" class="dcms-input w-full py-1.5 px-2.5 text-xs">${escapeAttr(stepData.output)}</textarea>
                </div>
            </div>
        `;
        builder.appendChild(row);
        reindexSopStepRows();
    }

    function removeSopStepRow(btn) {
        const builder = document.getElementById('sopStepBuilderList');
        if (!builder || builder.children.length <= 1) {
            alert('Minimal harus ada 1 langkah dalam sebuah modul.');
            return;
        }
        btn.closest('.sop-step-editor-row')?.remove();
        reindexSopStepRows();
    }

    function moveSopStepRow(btn, dir) {
        const row = btn.closest('.sop-step-editor-row');
        const builder = document.getElementById('sopStepBuilderList');
        if (!row || !builder) return;
        if (dir < 0 && row.previousElementSibling) {
            builder.insertBefore(row, row.previousElementSibling);
        } else if (dir > 0 && row.nextElementSibling) {
            builder.insertBefore(row.nextElementSibling, row);
        }
        reindexSopStepRows();
    }

    function reindexSopStepRows() {
        const rows = document.querySelectorAll('#sopStepBuilderList .sop-step-editor-row');
        rows.forEach((row, idx) => {
            const label = row.querySelector('.sop-step-num-label');
            if (label) label.innerText = `Step #${idx + 1}`;
            row.querySelectorAll('[data-field]').forEach(el => {
                el.name = `steps[${idx}][${el.dataset.field}]`;
            });
        });
    }
</script>
@endif
