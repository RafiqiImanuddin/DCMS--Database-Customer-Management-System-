@php
    $prefix = $prefix ?? 'lead';
    $textareaId = $textareaId ?? ($prefix . '-bulk-message');
    $rows = $rows ?? 4;
    $placeholder = $placeholder ?? 'Halo {Kak|Kakak} {nama}, promo spesial untuk produk {item}...';
    $onInputCallback = $onInputCallback ?? '';
@endphp

<div class="space-y-2" data-composer-prefix="{{ $prefix }}">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <label for="{{ $textareaId }}" class="text-xs font-bold uppercase tracking-wide text-slate-700">
            Isi Pesan Broadcast <span class="text-rose-500">*</span>
        </label>
        <div class="flex items-center gap-2">
            <span id="{{ $prefix }}-rotation-badge" class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-600">
                1 Konten (A)
            </span>
            <span class="text-[11px] text-slate-400">Maks. 2500 karakter/konten</span>
        </div>
    </div>

    <!-- Tab Selector: Konten A / B / C -->
    <div class="flex flex-wrap items-center gap-1.5">
        <button type="button"
            id="{{ $prefix }}-tab-btn-A"
            onclick="switchBroadcastVariantTab('{{ $prefix }}', 'A')"
            class="inline-flex items-center gap-1 rounded-lg border border-emerald-500 bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-800 transition">
            <span>Konten A</span>
            <span class="text-[9px] font-semibold text-emerald-600">(Utama)</span>
        </button>

        @foreach(['B', 'C'] as $varLabel)
            <div class="inline-flex items-center">
                <button type="button"
                    id="{{ $prefix }}-tab-btn-{{ $varLabel }}"
                    onclick="switchBroadcastVariantTab('{{ $prefix }}', '{{ $varLabel }}')"
                    class="inline-flex items-center gap-1 rounded-lg border border-dashed border-slate-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-500 hover:border-brand-400 hover:text-brand-700 transition">
                    <span id="{{ $prefix }}-tab-label-{{ $varLabel }}">+ Konten {{ $varLabel }}</span>
                    <span id="{{ $prefix }}-tab-dot-{{ $varLabel }}" class="hidden size-1.5 rounded-full bg-emerald-500"></span>
                </button>
                <button type="button"
                    id="{{ $prefix }}-clear-btn-{{ $varLabel }}"
                    onclick="clearBroadcastVariant('{{ $prefix }}', '{{ $varLabel }}')"
                    class="hidden ml-0.5 rounded p-0.5 text-[11px] font-bold text-slate-400 hover:bg-rose-50 hover:text-rose-600 transition"
                    title="Kosongkan Konten {{ $varLabel }}">
                    &times;
                </button>
            </div>
        @endforeach
    </div>

    <!-- Panel Textarea Konten A -->
    <div id="{{ $prefix }}-panel-A" data-variant-panel="A">
        <textarea
            id="{{ $textareaId }}"
            name="message"
            required
            maxlength="2500"
            rows="{{ $rows }}"
            data-variant-input="A"
            oninput="onComposerVariantInput('{{ $prefix }}', 'A')"
            class="dcms-input text-xs leading-relaxed"
            placeholder="{{ $placeholder }}"></textarea>
    </div>

    <!-- Panel Textarea Konten B & C -->
    @foreach(['B', 'C'] as $varLabel)
        <div id="{{ $prefix }}-panel-{{ $varLabel }}" data-variant-panel="{{ $varLabel }}" class="hidden">
            <textarea
                id="{{ $prefix }}-message-variant-{{ $varLabel }}"
                name="message_variants[]"
                maxlength="2500"
                rows="{{ $rows }}"
                data-variant-input="{{ $varLabel }}"
                oninput="onComposerVariantInput('{{ $prefix }}', '{{ $varLabel }}')"
                class="dcms-input text-xs leading-relaxed border-brand-200 focus:border-brand-400"
                placeholder="Variasi Konten {{ $varLabel }} (opsional). Akan diputar bergiliran dengan Konten A agar pesan tidak kembar..."></textarea>
        </div>
    @endforeach

    <!-- Toolbar Variabel + Spintext -->
    <div class="flex flex-wrap items-center gap-1.5 text-[11px] text-slate-500 pt-0.5">
        <span class="font-bold text-slate-700">Variabel:</span>
        <button type="button" onclick="insertComposerToken('{{ $prefix }}', '{nama}')" class="rounded bg-brand-50 px-1.5 py-0.5 font-mono text-[10px] font-bold text-brand-700 hover:bg-brand-100 transition">{nama}</button>
        <button type="button" onclick="insertComposerToken('{{ $prefix }}', '{item}')" class="rounded bg-brand-50 px-1.5 py-0.5 font-mono text-[10px] font-bold text-brand-700 hover:bg-brand-100 transition">{item}</button>
        <button type="button" onclick="insertComposerToken('{{ $prefix }}', '{kode}')" class="rounded bg-brand-50 px-1.5 py-0.5 font-mono text-[10px] font-bold text-brand-700 hover:bg-brand-100 transition">{kode}</button>

        <span class="text-slate-300">|</span>
        <span class="font-bold text-purple-700">Spintext:</span>
        <button type="button" onclick="insertComposerSpintax('{{ $prefix }}', '{opsi1|opsi2}')" class="rounded bg-purple-50 border border-purple-200 px-1.5 py-0.5 font-mono text-[10px] font-bold text-purple-700 hover:bg-purple-100 transition" title="Sisipkan atau bungkus teks dengan Spintext acak">+ {opsi1|opsi2}</button>
        <button type="button" onclick="insertComposerSpintax('{{ $prefix }}', '{Halo|Hai|Selamat pagi}')" class="rounded bg-purple-50 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-purple-700 hover:bg-purple-100 transition" title="Sisipkan variasi sapaan">{Halo|Hai|...}</button>
        <button type="button" onclick="insertComposerSpintax('{{ $prefix }}', '{Kak|Kakak}')" class="rounded bg-purple-50 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-purple-700 hover:bg-purple-100 transition" title="Sisipkan variasi panggilan">{Kak|Kakak}</button>
    </div>
    <p class="text-[10px] text-slate-400 leading-relaxed">
        Tips anti-banned: Gunakan <code class="font-mono text-purple-700">{kata1|kata2|kata3}</code> untuk variasi kata acak, atau isi <strong>Konten B &amp; C</strong> untuk rotasi pesan otomatis (A &rarr; B &rarr; C).
    </p>
</div>

@once
<script>
window.__dcmsComposerState = window.__dcmsComposerState || {
    activeTab: {},
    callbacks: {}
};

function registerBroadcastComposerCallback(prefix, fn) {
    window.__dcmsComposerState.callbacks[prefix] = fn;
}

function getActiveVariantTextarea(prefix) {
    const active = window.__dcmsComposerState.activeTab[prefix] || 'A';
    if (active === 'A') {
        const container = document.querySelector(`[data-composer-prefix="${prefix}"]`);
        return container ? container.querySelector('[data-variant-input="A"]') : null;
    }
    return document.getElementById(`${prefix}-message-variant-${active}`);
}

function switchBroadcastVariantTab(prefix, label) {
    window.__dcmsComposerState.activeTab[prefix] = label;
    ['A', 'B', 'C'].forEach((tab) => {
        const panel = document.getElementById(`${prefix}-panel-${tab}`);
        const btn = document.getElementById(`${prefix}-tab-btn-${tab}`);
        if (panel) panel.classList.toggle('hidden', tab !== label);
        if (btn) {
            if (tab === label) {
                btn.className = 'inline-flex items-center gap-1 rounded-lg border border-emerald-500 bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-800 transition';
            } else {
                const input = tab === 'A'
                    ? document.querySelector(`[data-composer-prefix="${prefix}"] [data-variant-input="A"]`)
                    : document.getElementById(`${prefix}-message-variant-${tab}`);
                const hasText = !!(input && input.value.trim() !== '');
                btn.className = hasText
                    ? 'inline-flex items-center gap-1 rounded-lg border border-slate-300 bg-slate-50 px-2.5 py-1 text-[11px] font-bold text-slate-700 hover:border-brand-400 transition'
                    : 'inline-flex items-center gap-1 rounded-lg border border-dashed border-slate-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-500 hover:border-brand-400 hover:text-brand-700 transition';
            }
        }
    });

    const targetTextarea = getActiveVariantTextarea(prefix);
    if (targetTextarea) targetTextarea.focus();

    const cb = window.__dcmsComposerState.callbacks[prefix];
    if (typeof cb === 'function') cb();
}

function syncComposerVariantIndicators(prefix) {
    let activeVariants = ['A'];
    ['B', 'C'].forEach((tab) => {
        const input = document.getElementById(`${prefix}-message-variant-${tab}`);
        const labelEl = document.getElementById(`${prefix}-tab-label-${tab}`);
        const dotEl = document.getElementById(`${prefix}-tab-dot-${tab}`);
        const clearBtn = document.getElementById(`${prefix}-clear-btn-${tab}`);
        const hasText = !!(input && input.value.trim() !== '');

        if (hasText) activeVariants.push(tab);
        if (labelEl) labelEl.textContent = hasText ? `Konten ${tab}` : `+ Konten ${tab}`;
        if (dotEl) dotEl.classList.toggle('hidden', !hasText);
        if (clearBtn) clearBtn.classList.toggle('hidden', !hasText);
    });

    const badge = document.getElementById(`${prefix}-rotation-badge`);
    if (badge) {
        if (activeVariants.length > 1) {
            badge.className = 'inline-flex items-center gap-1 rounded-full bg-indigo-100 px-2 py-0.5 text-[10px] font-bold text-indigo-800';
            badge.textContent = `Rotasi ${activeVariants.length} Konten (${activeVariants.join(' → ')})`;
        } else {
            badge.className = 'inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-600';
            badge.textContent = '1 Konten (A)';
        }
    }
}

function runComposerVariantSync(prefix) {
    syncComposerVariantIndicators(prefix);
    const cb = window.__dcmsComposerState.callbacks[prefix];
    if (typeof cb === 'function') cb();
}

function onComposerVariantInput(prefix, _label) {
    if (typeof window.dcmsDebounce === 'function') {
        window.dcmsDebounce('composer-' + prefix, function() {
            runComposerVariantSync(prefix);
        }, 80);
    } else {
        runComposerVariantSync(prefix);
    }
}

function clearBroadcastVariant(prefix, label) {
    const input = document.getElementById(`${prefix}-message-variant-${label}`);
    if (input) input.value = '';
    syncComposerVariantIndicators(prefix);
    switchBroadcastVariantTab(prefix, 'A');
}

function insertComposerToken(prefix, token) {
    const textarea = getActiveVariantTextarea(prefix);
    if (!textarea) return;
    const start = textarea.selectionStart ?? textarea.value.length;
    const end = textarea.selectionEnd ?? textarea.value.length;
    const text = textarea.value;
    textarea.value = text.substring(0, start) + token + text.substring(end);
    textarea.selectionStart = textarea.selectionEnd = start + token.length;
    textarea.focus();
    runComposerVariantSync(prefix);
}

function insertComposerSpintax(prefix, snippet) {
    const textarea = getActiveVariantTextarea(prefix);
    if (!textarea) return;
    const start = textarea.selectionStart ?? textarea.value.length;
    const end = textarea.selectionEnd ?? textarea.value.length;
    const text = textarea.value;
    const selected = text.substring(start, end).trim();

    let toInsert = snippet;
    if (selected && snippet === '{opsi1|opsi2}') {
        toInsert = `{${selected}|variasi2}`;
    }

    textarea.value = text.substring(0, start) + toInsert + text.substring(end);
    textarea.selectionStart = textarea.selectionEnd = start + toInsert.length;
    textarea.focus();
    runComposerVariantSync(prefix);
}

function getBroadcastVariantMessages(prefix) {
    const container = document.querySelector(`[data-composer-prefix="${prefix}"]`);
    const primaryInput = container ? container.querySelector('[data-variant-input="A"]') : null;
    const primary = (primaryInput?.value || '').trim();
    const variants = [];

    ['B', 'C'].forEach((tab) => {
        const el = document.getElementById(`${prefix}-message-variant-${tab}`);
        const val = (el?.value || '').trim();
        if (val !== '') variants.push(val);
    });

    return { primary, variants };
}

function processClientSpintax(text) {
    let result = String(text || '');
    const reserved = new Set(['nama', 'nama_pelanggan', 'item', 'kode']);
    for (let pass = 0; pass < 10; pass++) {
        let changed = false;
        result = result.replace(/\{([^{}]+)\}/g, (full, inner) => {
            if (reserved.has(inner.toLowerCase())) return `{${inner}}`;
            if (inner.includes('|')) {
                const opts = inner.split('|').map(s => s.trim()).filter(s => s !== '');
                if (opts.length > 0) {
                    changed = true;
                    return opts[Math.floor(Math.random() * opts.length)];
                }
            }
            return full;
        });
        if (!changed) break;
    }
    return result;
}
</script>
@endonce

@if($onInputCallback)
<script>
document.addEventListener('DOMContentLoaded', function() {
    registerBroadcastComposerCallback('{{ $prefix }}', {{ $onInputCallback }});
});
</script>
@endif
