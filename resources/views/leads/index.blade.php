@extends('layouts.app')
@section('title', 'Leads Customer')
@section('content')
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <div class="flex items-center gap-2">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-2.5 py-0.5 text-xs font-bold text-brand-700">
                <span class="size-2 rounded-full bg-brand-500"></span>
                Follow Up Hub
            </span>
            <span class="text-xs text-slate-400">&bull;</span>
            <span class="text-xs font-medium text-slate-500">Pelanggan Siap Follow Up</span>
        </div>
        <h1 class="mt-1 text-2xl font-black text-slate-900">Leads Customer</h1>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <p class="hidden text-sm text-slate-500 md:block">{{ number_format($leads->total(), 0, ',', '.') }} lead</p>
        @if(!auth()->check() || !auth()->user()->isGuest())
            <button type="button" onclick="openInputLeadsModal('single')" class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-700 cursor-pointer">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                Input Data Broadcast
            </button>
            <button type="button" onclick="openLoseKeepModal()" class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2 text-xs font-bold text-rose-700 shadow-2xs transition hover:bg-rose-100 cursor-pointer" title="Analisa &amp; tarik data Keep berstatus LOSE ke antrean broadcast">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                Tarik Keep LOSE
            </button>
        @endif
        <a href="{{ route('broadcasts.templates.index') }}" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 shadow-sm transition hover:bg-slate-50 hover:border-slate-300">
            <svg class="size-4 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/></svg>
            Kelola Template
        </a>
        @if(!auth()->check() || !auth()->user()->isGuest())
            @if ($leads->total() <= 25000)
                <a href="{{ route('leads.download', request()->except('page')) }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 shadow-sm transition hover:bg-slate-50 hover:border-slate-300">
                    <svg class="size-4 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v12m0 0l-4-4m4 4l4-4M4 20h16"/></svg>
                    Download Leads (Excel)
                </a>
            @else
                <details class="relative inline-block text-left">
                    <summary class="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-emerald-300 bg-emerald-50 px-3.5 py-2 text-xs font-bold text-emerald-800 shadow-sm transition hover:bg-emerald-100 list-none">
                        <svg class="size-4 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v12m0 0l-4-4m4 4l4-4M4 20h16"/></svg>
                        Download Leads ({{ number_format($leads->total(), 0, ',', '.') }} data)
                        <svg class="size-3.5 text-emerald-700" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                    </summary>
                    <div class="absolute right-0 z-30 mt-2 w-64 origin-top-right rounded-xl border border-slate-200 bg-white p-2 shadow-xl ring-1 ring-black/5 focus:outline-none">
                        <div class="px-2 py-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-400">Pilih Batch (Maks 25k data/file)</div>
                        @php
                            $totalBatches = (int) ceil($leads->total() / 25000);
                        @endphp
                        @for ($b = 1; $b <= $totalBatches; $b++)
                            @php
                                $start = ($b - 1) * 25000 + 1;
                                $end = min($b * 25000, $leads->total());
                            @endphp
                            <a href="{{ route('leads.download', array_merge(request()->except(['page', 'batch']), ['batch' => $b])) }}" class="flex items-center justify-between rounded-lg px-2.5 py-2 text-xs font-semibold text-slate-700 hover:bg-emerald-50 hover:text-emerald-800 transition">
                                <span class="flex items-center gap-2">
                                    <svg class="size-3.5 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v12m0 0l-4-4m4 4l4-4M4 20h16"/></svg>
                                    Batch {{ $b }}
                                </span>
                                <span class="text-[11px] text-slate-400 font-mono">{{ number_format($start, 0, ',', '.') }} - {{ number_format($end, 0, ',', '.') }}</span>
                            </a>
                        @endfor
                    </div>
                </details>
            @endif
        @endif
    </div>
</div>

<form method="GET" class="dcms-card mb-5 grid gap-3 p-4 md:grid-cols-[minmax(220px,1fr)_160px_160px_auto]">
    <input name="search" value="{{ request('search') }}" autocomplete="off" aria-autocomplete="none" data-1p-ignore="true" data-bwignore="true" autocorrect="off" autocapitalize="off" spellcheck="false" data-lpignore="true" data-form-type="other" readonly onfocus="this.removeAttribute('readonly')" placeholder="Cari pelanggan, item, atau nomor HP" class="dcms-input py-2.5 text-xs">
    <select name="classification" class="dcms-input py-2.5 text-xs">
        <option value="">Semua klasifikasi</option>
        @foreach(['tinggi', 'sedang', 'rendah', 'baru'] as $value)
            <option value="{{ $value }}" @selected(request('classification') === $value)>{{ ucfirst($value) }}</option>
        @endforeach
    </select>
    <select name="phone_status" class="dcms-input py-2.5 text-xs">
        <option value="">Semua WhatsApp</option>
        <option value="valid" @selected(request('phone_status') === 'valid')>WhatsApp valid</option>
        <option value="invalid" @selected(request('phone_status') === 'invalid')>Nomor tidak valid</option>
        <option value="missing" @selected(request('phone_status') === 'missing')>Tanpa nomor</option>
    </select>
    <button class="dcms-primary-button px-5 text-xs font-bold">Filter</button>
</form>

@include('broadcasts.partials.paused-banner')

<form method="POST" action="{{ route('broadcasts.bulk') }}" enctype="multipart/form-data" id="lead-broadcast-form">
    @csrf
    <input type="hidden" name="redirect_to" value="leads.index">
    <section class="dcms-card mb-5 p-4">
        <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between border-b border-slate-100 pb-3">
            <div>
                <h2 class="text-sm font-black text-slate-900">Kirim Broadcast WhatsApp</h2>
                <p class="text-xs text-slate-500">Kirim pesan otomatis ke pelanggan terpilih melalui WhatsApp Broadcast Gateway.</p>
            </div>
            <div class="flex items-center gap-2">
                @if(isset($templates) && $templates->isNotEmpty())
                    <select id="lead-template-select" class="dcms-input py-1.5 px-3 text-xs font-semibold w-auto border-brand-300 bg-brand-50/50 text-brand-900" onchange="applyLeadTemplate(this)">
                        <option value="">⚡ Gunakan Template Pesan...</option>
                        @foreach($templates as $tmpl)
                            <option value="{{ $tmpl->id }}" data-message="{{ $tmpl->message }}" data-image="{{ $tmpl->image_url ?? '' }}">{{ $tmpl->title }}</option>
                        @endforeach
                    </select>
                @endif
                <button type="button" id="toggle-lead-composer-btn" onclick="toggleLeadComposer()" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-bold text-slate-600 hover:bg-slate-50 transition">
                    <svg id="toggle-lead-composer-icon" class="size-3.5 transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5"/></svg>
                    <span id="toggle-lead-composer-label">Tutup Editor</span>
                </button>
            </div>
        </div>

        <div id="lead-composer-body" class="mt-3.5 grid gap-4 lg:grid-cols-12">
            <!-- Kolom Editor Pesan & Lampiran (7 Kolom) -->
            <div class="lg:col-span-7 flex flex-col justify-between space-y-3">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="lead-broadcast-title" class="text-xs font-bold uppercase tracking-wide text-slate-700">Judul Broadcast / Batch <span class="text-slate-400 font-normal lowercase">(opsional)</span></label>
                        <input type="text" id="lead-broadcast-title" name="title" maxlength="150" class="dcms-input text-xs font-medium mt-1" placeholder="Contoh: PROMO 10.10 / REMINDER H-1">
                    </div>

                    @include('broadcasts.partials.gateway-target-select', [
                        'selectId' => 'lead-gateway-target',
                        'broadcastDevices' => $broadcastDevices ?? collect(),
                        'broadcastGateway' => $broadcastGateway ?? [],
                        'primaryGateway' => $primaryGateway ?? [],
                        'labelClass' => 'text-xs font-bold uppercase tracking-wide text-slate-700',
                        'selectClass' => 'dcms-input text-xs font-semibold mt-1',
                    ])
                </div>

                <!-- Rekomendasi Caption & Gambar dari Web Template (Per Brand) -->
                <div class="rounded-xl border border-indigo-200/80 bg-indigo-50/40 p-3 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wide text-indigo-900">✨ Rekomendasi Caption Web Template</span>
                        <span id="lead-feed-status" class="text-[10px] font-medium text-indigo-700">
                            {{ !empty($templateFeedConfigured) ? 'Pilih brand untuk memuat promo' : 'API Key belum diisi di .env' }}
                        </span>
                    </div>

                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <div class="flex items-center gap-1 sm:w-44 shrink-0">
                            <select id="lead-feed-brand" onchange="loadLeadFeedProducts(this.value, false)" class="dcms-input py-1.5 px-2.5 text-xs font-semibold bg-white w-full" @disabled(empty($templateFeedConfigured))>
                                <option value="">Pilih Brand...</option>
                                @foreach(($templateFeedBrands ?? []) as $feedBrand)
                                    <option value="{{ $feedBrand }}">{{ strtoupper($feedBrand) }}</option>
                                @endforeach
                            </select>
                            <button type="button" onclick="refreshLeadFeedProducts()" class="shrink-0 rounded-lg border border-indigo-200 bg-white p-1.5 text-indigo-700 hover:bg-indigo-50 transition" title="Muat ulang daftar produk terbaru" @disabled(empty($templateFeedConfigured))>
                                <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182"/></svg>
                            </button>
                        </div>

                        <div class="flex-1 min-w-0">
                            <select id="lead-feed-product" disabled class="dcms-input py-1.5 px-2.5 text-xs bg-white w-full disabled:bg-slate-100">
                                <option value="">Pilih brand terlebih dahulu...</option>
                            </select>
                        </div>

                        <button type="button" id="lead-feed-apply-btn" disabled onclick="applyLeadFeedProduct()" class="inline-flex shrink-0 items-center justify-center rounded-xl bg-indigo-600 px-3.5 py-2 text-xs font-bold text-white shadow-2xs hover:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-50 transition">
                            Pakai Caption
                        </button>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <label class="inline-flex items-center gap-1.5 font-medium text-slate-700 cursor-pointer select-none">
                                <input type="checkbox" id="lead-feed-include-image" checked class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                                <span>Sertakan poster gambar dari template</span>
                            </label>
                            @php
                                $posterThemes = $templateFeedManifest['poster_themes'] ?? [
                                    ['key' => 'bg_new', 'label' => 'Tema Biru'],
                                    ['key' => 'bg_purple', 'label' => 'Tema Ungu'],
                                    ['key' => 'bg_red', 'label' => 'Tema Merah'],
                                    ['key' => 'bg_stars', 'label' => 'Tema Stars'],
                                    ['key' => 'bg_flower', 'label' => 'Tema Flower'],
                                ];
                            @endphp
                            <select id="lead-feed-poster-theme" onchange="try { localStorage.setItem('dcms_lead_poster_theme', this.value); } catch {}" class="rounded-lg border border-indigo-200 bg-white px-2 py-0.5 text-[11px] font-semibold text-indigo-900 focus:border-indigo-500 focus:outline-none" title="Tema latar poster promo">
                                @foreach($posterThemes as $theme)
                                    <option value="{{ $theme['key'] }}">{{ $theme['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <span class="text-[10px] text-slate-400">Otomatis pakai sapaan resmi &amp; himbauan Sinar Jaya</span>
                    </div>
                </div>

                @include('broadcasts.partials.content-variants-composer', [
                    'prefix' => 'lead',
                    'textareaId' => 'lead-bulk-message',
                    'rows' => 4,
                    'placeholder' => 'Hallo kaka, kami dari Gadgetmart Official...',
                    'onInputCallback' => 'updateLeadMessagePreview',
                ])

                <!-- Bagian Lampiran Gambar -->
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 space-y-2">
                    <div class="flex items-center justify-between">
                        <label class="block text-xs font-bold uppercase tracking-wide text-slate-700">Lampirkan Gambar (Opsional)</label>
                        <span class="text-[10px] text-slate-400">JPG, PNG, WebP (Maks 5MB)</span>
                    </div>
                    <input type="file" id="lead-broadcast-image" name="image" accept="image/*" class="dcms-input text-xs" onchange="previewLeadUploadImage(this)">
                    <input type="hidden" id="lead-template-image-url" name="image_url" value="">

                    <div id="lead-image-filename-box" class="hidden flex items-center justify-between rounded-lg bg-emerald-50 border border-emerald-200 px-3 py-1.5 text-xs text-emerald-800">
                        <span id="lead-image-filename-text" class="truncate font-semibold text-[11px]">Gambar terlampir</span>
                        <button type="button" onclick="removeLeadUploadImage()" class="text-[11px] font-bold text-rose-600 hover:underline ml-2 shrink-0">Hapus Gambar</button>
                    </div>
                </div>

                <!-- Tombol Eksekusi Broadcast -->
                <div>
                    <button id="lead-broadcast-button" type="submit" disabled class="dcms-primary-button w-full py-2.5 text-xs font-bold bg-emerald-600 hover:bg-emerald-500 disabled:cursor-not-allowed disabled:opacity-50 shadow-md shadow-emerald-600/20">
                        🚀 Kirim Broadcast <span id="lead-selected-count">(0)</span> Lead Terpilih
                    </button>
                </div>
            </div>

            <!-- Kolom WhatsApp Live Message Preview (5 Kolom) -->
            <div class="lg:col-span-5 flex flex-col">
                <div class="flex items-center justify-between mb-2 gap-2">
                    <span class="text-xs font-bold uppercase tracking-wide text-slate-700 flex items-center gap-1.5">
                        <span class="size-2 rounded-full bg-emerald-500 animate-pulse"></span>
                        Live Preview Pesan WhatsApp
                    </span>
                    <div class="flex items-center gap-1.5">
                        <button type="button" onclick="updateLeadMessagePreview()" class="rounded-full border border-purple-200 bg-purple-50 px-2 py-0.5 text-[10px] font-bold text-purple-700 hover:bg-purple-100 transition" title="Acak ulang hasil Spintext">🎲 Acak Spintext</button>
                        <span id="preview-target-hint" class="text-[10px] font-bold text-emerald-800 bg-emerald-100/70 px-2.5 py-0.5 rounded-full truncate max-w-[150px]" title="Target pratinjau">
                            Contoh: Budi Santoso
                        </span>
                    </div>
                </div>

                <!-- Frame WhatsApp Chat Display -->
                <div class="flex-1 rounded-2xl border border-slate-300/80 bg-[#efeae2] p-3 shadow-inner flex flex-col justify-end min-h-[260px] relative overflow-hidden" style="background-image: radial-gradient(#d5cdc1 1px, transparent 1px); background-size: 14px 14px;">
                    <!-- WhatsApp Top Header Mockup -->
                    <div class="absolute inset-x-0 top-0 bg-[#075e54] px-3.5 py-2 text-white flex items-center gap-2.5 shadow-sm">
                        <div class="size-7 rounded-full bg-emerald-100 text-emerald-900 font-bold grid place-items-center text-[10px]">
                            GM
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="text-xs font-bold leading-tight truncate">Gadgetmart CS</div>
                            <div class="text-[9px] text-emerald-200 leading-tight">Online &bull; Terverifikasi</div>
                        </div>
                        <span class="text-[9px] bg-emerald-800/80 px-2 py-0.5 rounded font-mono text-emerald-100">WhatsApp</span>
                    </div>

                    <!-- Date Separator -->
                    <div class="text-center my-2 pt-8">
                        <span class="rounded-md bg-white/90 backdrop-blur px-2 py-0.5 text-[9px] font-semibold text-slate-500 shadow-xs uppercase tracking-wider">
                            Hari ini
                        </span>
                    </div>

                    <!-- Sent WhatsApp Message Bubble -->
                    <div class="self-end max-w-[92%] rounded-2xl rounded-tr-xs bg-[#d9fdd3] text-slate-900 shadow-sm border border-emerald-200/50 p-2.5 text-xs transition-all">
                        <!-- Attached Image Preview in Bubble -->
                        <div id="live-bubble-image-container" class="hidden mb-2 overflow-hidden rounded-xl bg-white/40 border border-emerald-300/50 flex justify-center">
                            <img id="live-bubble-image" src="#" alt="Lampiran Flyer" class="max-h-72 w-auto max-w-full object-contain rounded-lg mx-auto">
                        </div>

                        <!-- Dynamic Text Preview with Placeholder Replacements -->
                        <div id="live-bubble-text" class="whitespace-pre-wrap leading-relaxed text-xs break-words text-slate-800 font-sans">
                            Hallo kaka, kami dari Gadgetmart Official...
                        </div>

                        <!-- Bubble Footer: Timestamp & Blue Double Check -->
                        <div class="mt-1.5 flex items-center justify-end gap-1 text-[9px] text-slate-400">
                            <span id="live-bubble-time">16:00</span>
                            <svg class="size-3.5 text-sky-500 inline-block" viewBox="0 0 16 15" fill="none">
                                <path d="M15.01 3.316l-7.79 7.79-4.22-4.22.94-.94 3.28 3.28 6.85-6.85.94.94zm-3.79 0l-7.79 7.79-1.37-1.37.94-.94.43.43 6.85-6.85.94.94z" fill="currentColor"/>
                            </svg>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Bar Aksi Tabel Leads Customer -->
    <div class="mb-3 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between px-1">
        <div class="text-xs text-slate-500">
            Daftar lead siap follow up. Menghapus lead akan mengembalikannya ke Master Customer.
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button id="lead-bulk-delete-button" type="button" disabled onclick="confirmBulkDeleteLeads()" class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2 text-xs font-bold text-rose-700 shadow-xs transition hover:border-rose-300 hover:bg-rose-100 hover:text-rose-800 disabled:cursor-not-allowed disabled:opacity-50">
                <svg class="size-3.5 text-rose-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                Hapus <span id="lead-bulk-delete-count">(0)</span> Lead Terpilih
            </button>
            @if($leads->total() > 0 && (!auth()->check() || !auth()->user()->isGuest()))
                @php
                    $hasActiveLeadFilter = request()->filled('search') || request()->filled('classification') || request()->filled('phone_status');
                @endphp
                <button id="lead-delete-all-button" type="button" onclick="confirmDeleteAllLeads({{ (int) $leads->total() }}, {{ $hasActiveLeadFilter ? 'true' : 'false' }})" class="inline-flex items-center gap-1.5 rounded-xl border border-rose-300 bg-rose-600 px-3.5 py-2 text-xs font-bold text-white shadow-xs transition hover:bg-rose-700">
                    <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    {{ $hasActiveLeadFilter ? 'Hapus Semua Hasil Filter' : 'Hapus Semua' }} ({{ number_format($leads->total(), 0, ',', '.') }})
                </button>
            @endif
        </div>
    </div>

    <!-- Tabel Data Leads Customer -->
    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[960px] text-left text-sm">
                <thead class="border-b border-slate-200 bg-slate-50/90 text-xs font-bold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3.5"><input id="select-all-leads" type="checkbox" class="size-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500" aria-label="Pilih semua lead"></th>
                        <th class="px-5 py-3.5">Pelanggan</th>
                        <th class="px-3 py-3.5">No. HP Konsumen</th>
                        <th class="px-3 py-3.5">Item</th>
                        <th class="px-3 py-3.5">Klasifikasi</th>
                        <th class="px-3 py-3.5">Ditetapkan</th>
                        <th class="px-4 py-3.5">Status</th>
                        <th class="px-5 py-3.5 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($leads as $lead)
                    <tr class="border-b border-slate-100 align-middle transition hover:bg-brand-50/40">
                        <td class="px-5 py-4">
                            @if($lead->prediction)
                                @php
                                    $leadPhoneDigits = preg_replace('/[^0-9]/', '', (string) $lead->no_hp_customer) ?? '';
                                    $leadPhoneValid = str_starts_with($leadPhoneDigits, '62') && strlen($leadPhoneDigits) >= 10 && strlen($leadPhoneDigits) <= 15;
                                @endphp
                                <input type="checkbox" name="prediction_ids[]" value="{{ $lead->prediction->id }}"
                                    data-lead-id="{{ $lead->id }}"
                                    class="lead-checkbox size-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
                                    data-customer-name="{{ $lead->customer_vendor_name ?: 'No Name' }}"
                                    data-item-name="{{ $lead->dscription ?: ($lead->item_code ?: 'produk') }}"
                                    data-customer-code="{{ $lead->customer_vendor_code }}"
                                    aria-label="Pilih {{ $lead->customer_vendor_name ?: 'No Name' }}"
                                    @disabled(! $leadPhoneValid)>
                            @else
                                <input type="checkbox"
                                    data-lead-id="{{ $lead->id }}"
                                    class="lead-checkbox size-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
                                    data-customer-name="{{ $lead->customer_vendor_name ?: 'No Name' }}"
                                    data-item-name="{{ $lead->dscription ?: ($lead->item_code ?: 'produk') }}"
                                    data-customer-code="{{ $lead->customer_vendor_code }}"
                                    aria-label="Pilih {{ $lead->customer_vendor_name ?: 'No Name' }}">
                            @endif
                        </td>
                        <td class="px-5 py-4">
                            <div class="font-semibold text-slate-900">{{ $lead->customer_vendor_name ?: 'No Name' }}</div>
                            <div class="mt-1 text-xs text-slate-500">{{ $lead->customer_vendor_code }}</div>
                        </td>
                        <td class="px-3 py-4">
                            @if($lead->no_hp_customer)
                                @php
                                    $isGuest = auth()->check() && auth()->user()->isGuest();
                                    $leadPhoneDigits = preg_replace('/[^0-9]/', '', (string) $lead->no_hp_customer) ?? '';
                                    $leadPhoneValid = str_starts_with($leadPhoneDigits, '62') && strlen($leadPhoneDigits) >= 10 && strlen($leadPhoneDigits) <= 15;
                                @endphp
                                @if($isGuest)
                                    <span class="font-semibold text-slate-700 font-mono">{{ \App\Support\DataMasker::maskPhone($lead->no_hp_customer) }}</span>
                                    <div class="mt-1 text-[11px] font-bold text-amber-600">Disensor (Mode Tamu)</div>
                                @elseif($leadPhoneValid)
                                    <a href="https://wa.me/{{ $leadPhoneDigits }}" target="_blank" rel="noopener" class="font-semibold text-emerald-700 hover:text-emerald-800">{{ $lead->no_hp_customer }}</a>
                                    <div class="mt-1 text-[11px] font-bold text-emerald-600">WhatsApp valid</div>
                                @else
                                    <span class="font-semibold text-amber-700">{{ $lead->no_hp_customer }}</span>
                                    <div class="mt-1 text-[11px] font-bold text-amber-600">Nomor tidak valid</div>
                                @endif
                            @else
                                <span class="text-xs text-slate-400">No HP belum tersedia</span>
                                <div class="mt-1 text-[11px] font-bold text-slate-500">Tanpa nomor</div>
                            @endif
                        </td>
                        <td class="px-3 py-4">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="font-medium text-slate-800">{{ $lead->item_code ?: '-' }}</span>
                                @if($lead->category === 'LAINNYA')
                                    <span class="inline-flex items-center rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-600">Lainnya</span>
                                @else
                                    <span class="inline-flex items-center rounded bg-brand-50 px-1.5 py-0.5 text-[10px] font-bold text-brand-700">{{ $lead->category }}</span>
                                @endif
                            </div>
                            <div class="mt-1 max-w-52 truncate text-xs text-slate-500">{{ $lead->dscription ?: '-' }}</div>
                        </td>
                        <td class="px-3 py-4"><span class="inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold capitalize text-slate-700">{{ $lead->classification }}</span></td>
                        <td class="px-3 py-4 whitespace-nowrap text-slate-600">{{ $lead->assigned_at?->format('d M Y H:i') ?: '-' }}</td>
                        <td class="px-4 py-4"><span class="inline-flex rounded-full bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-700">Follow Up</span></td>
                        <td class="px-5 py-4 text-center">
                            @if(!auth()->check() || !auth()->user()->isGuest())
                            <button type="button"
                                onclick="confirmDeleteSingleLead('{{ $lead->id }}', '{{ addslashes($lead->customer_vendor_name ?: ($lead->customer_vendor_code ?: 'Lead')) }}')"
                                class="inline-flex items-center gap-1 rounded-lg border border-rose-200 bg-rose-50/70 px-2.5 py-1.5 text-xs font-bold text-rose-700 shadow-xs transition hover:border-rose-300 hover:bg-rose-100 hover:text-rose-800"
                                title="Hapus lead (kembali ke Master Customer)">
                                <svg class="size-3.5 text-rose-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                </svg>
                                Hapus
                            </button>
                            @else
                            <span class="text-xs text-slate-400 font-medium">-</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-5 py-12 text-center text-slate-500">
                            <p class="font-medium text-slate-600">Belum ada Leads Customer.</p>
                            @if(!auth()->check() || !auth()->user()->isGuest())
                                <button type="button" onclick="openInputLeadsModal('single')" class="mt-3 inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-emerald-700 transition">
                                    <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                                    Input Data Broadcast Sekarang
                                </button>
                            @endif
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
</form>

<form id="single-delete-lead-form" method="POST" action="" class="hidden">
    @csrf
    @method('DELETE')
</form>

<form id="bulk-delete-leads-form" method="POST" action="{{ route('leads.bulkDestroy') }}" class="hidden">
    @csrf
    @method('DELETE')
</form>

<form id="delete-all-leads-form" method="POST" action="{{ route('leads.destroyAll') }}" class="hidden">
    @csrf
    @method('DELETE')
    <input type="hidden" name="search" value="{{ request('search') }}">
    <input type="hidden" name="classification" value="{{ request('classification') }}">
    <input type="hidden" name="phone_status" value="{{ request('phone_status') }}">
</form>

<div class="mt-4">{{ $leads->links() }}</div>

@if(!auth()->check() || !auth()->user()->isGuest())
    @include('leads.partials.input-modal')
    @include('leads.partials.lose-keep-modal')
@endif

<script>
function confirmDeleteSingleLead(leadId, customerName) {
    if (typeof openConfirmModal === 'function') {
        openConfirmModal({
            title: 'Hapus Lead Customer',
            message: 'Lead ini akan dihapus dari antrean follow up dan dikembalikan ke Master Customer.',
            itemName: customerName,
            confirmText: 'Ya, Hapus Lead',
            type: 'danger',
            onConfirm: () => {
                const form = document.getElementById('single-delete-lead-form');
                form.action = `{{ url('/leads') }}/${leadId}`;
                form.submit();
            }
        });
    } else {
        const form = document.getElementById('single-delete-lead-form');
        form.action = `{{ url('/leads') }}/${leadId}`;
        form.submit();
    }
}

function confirmDeleteAllLeads(totalCount, hasFilter) {
    const scopeLabel = hasFilter ? 'sesuai filter aktif saat ini' : 'pada seluruh daftar Leads Customer';
    const submitDeleteAll = () => {
        const form = document.getElementById('delete-all-leads-form');
        if (form) form.submit();
    };

    if (typeof openConfirmModal === 'function') {
        openConfirmModal({
            title: hasFilter ? 'Hapus Semua Hasil Filter' : 'Hapus Semua Leads Customer',
            message: `Sebanyak ${totalCount.toLocaleString('id-ID')} data lead ${scopeLabel} akan dihapus sekaligus dari antrean follow up. Data transaksi Master Customer dan riwayat Laporan Broadcast tetap aman.`,
            itemName: `${totalCount.toLocaleString('id-ID')} Leads Customer`,
            confirmText: 'Ya, Hapus Semua',
            type: 'danger',
            onConfirm: submitDeleteAll
        });
    } else {
        submitDeleteAll();
    }
}

function confirmBulkDeleteLeads() {
    const checked = [...document.querySelectorAll('.lead-checkbox:checked')];
    if (checked.length === 0) return;

    const count = checked.length;
    const executeBulkDelete = () => {
        const form = document.getElementById('bulk-delete-leads-form');
        const csrfToken = '{{ csrf_token() }}';
        form.innerHTML = `
            <input type="hidden" name="_token" value="${csrfToken}">
            <input type="hidden" name="_method" value="DELETE">
        `;

        checked.forEach(cb => {
            const leadId = cb.getAttribute('data-lead-id');
            if (leadId) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'lead_ids[]';
                input.value = leadId;
                form.appendChild(input);
            }
        });

        form.submit();
    };

    if (typeof openConfirmModal === 'function') {
        openConfirmModal({
            title: `Hapus ${count} Lead Terpilih`,
            message: 'Data lead yang dipilih akan dihapus dari antrean follow up dan otomatis dikembalikan ke Master Customer.',
            itemName: `${count} Pelanggan Terpilih`,
            confirmText: 'Ya, Hapus Sekarang',
            type: 'danger',
            onConfirm: executeBulkDelete
        });
    } else {
        executeBulkDelete();
    }
}

function toggleLeadComposer() {
    const body = document.getElementById('lead-composer-body');
    const label = document.getElementById('toggle-lead-composer-label');
    const icon = document.getElementById('toggle-lead-composer-icon');
    if (!body) return;

    const isHidden = body.classList.toggle('hidden');
    if (label) label.textContent = isHidden ? 'Buka Editor' : 'Tutup Editor';
    if (icon) icon.style.transform = isHidden ? 'rotate(180deg)' : '';
}

function updateLeadMessagePreview() {
    const textarea = document.getElementById('lead-bulk-message');
    const bubbleText = document.getElementById('live-bubble-text');
    const targetHint = document.getElementById('preview-target-hint');
    const timeEl = document.getElementById('live-bubble-time');

    if (!bubbleText) return;

    // Get active sample or checked customer data
    const checked = document.querySelector('.lead-checkbox:checked');
    let sampleName = 'Budi Santoso';
    let sampleItem = 'Samsung Galaxy A55 5G';
    let sampleCode = 'C100001';

    if (checked) {
        sampleName = checked.getAttribute('data-customer-name') || sampleName;
        sampleItem = checked.getAttribute('data-item-name') || sampleItem;
        sampleCode = checked.getAttribute('data-customer-code') || sampleCode;
        if (targetHint) {
            targetHint.textContent = `Target: ${sampleName}`;
        }
    } else {
        if (targetHint) {
            targetHint.textContent = `Contoh: ${sampleName}`;
        }
    }

    const activeTab = (window.__dcmsComposerState && window.__dcmsComposerState.activeTab['lead']) || 'A';
    const activeTextarea = typeof getActiveVariantTextarea === 'function'
        ? getActiveVariantTextarea('lead')
        : document.getElementById('lead-bulk-message');
    const primaryTextarea = document.getElementById('lead-bulk-message');

    let raw = activeTextarea && activeTextarea.value
        ? activeTextarea.value
        : (primaryTextarea && primaryTextarea.value ? primaryTextarea.value : 'Hallo kaka, kami dari Gadgetmart Official ✨\n\nPromo spesial untuk produk {item} ({nama})...');

    if (typeof processClientSpintax === 'function') {
        raw = processClientSpintax(raw);
    }

    let rendered = raw
        .replaceAll('{nama}', sampleName)
        .replaceAll('{nama_pelanggan}', sampleName)
        .replaceAll('{item}', sampleItem)
        .replaceAll('{kode}', sampleCode);

    if (targetHint && activeTab !== 'A' && activeTextarea && activeTextarea.value.trim() !== '') {
        targetHint.textContent = `${targetHint.textContent} · Konten ${activeTab}`;
    }

    bubbleText.textContent = rendered;

    // Update time
    if (timeEl) {
        const now = new Date();
        const hrs = String(now.getHours()).padStart(2, '0');
        const mins = String(now.getMinutes()).padStart(2, '0');
        timeEl.textContent = `${hrs}:${mins}`;
    }
}

let generatedLeadPosterFile = null;

function setLeadRemoteImage(imageUrl, labelText, posterFile = null) {
    const fileInput = document.getElementById('lead-broadcast-image');
    const imageUrlInput = document.getElementById('lead-template-image-url');
    const bubbleImgContainer = document.getElementById('live-bubble-image-container');
    const bubbleImg = document.getElementById('live-bubble-image');
    const filenameBox = document.getElementById('lead-image-filename-box');
    const filenameText = document.getElementById('lead-image-filename-text');

    if (fileInput) fileInput.value = '';
    generatedLeadPosterFile = posterFile;

    if (posterFile && bubbleImgContainer && bubbleImg) {
        if (imageUrlInput) imageUrlInput.value = '';
        bubbleImg.src = imageUrl;
        bubbleImgContainer.classList.remove('hidden');
        if (filenameBox && filenameText) {
            filenameText.textContent = labelText || `Poster Promo: ${posterFile.name}`;
            filenameBox.classList.remove('hidden');
        }
        return;
    }

    if (imageUrl && imageUrlInput && bubbleImgContainer && bubbleImg) {
        imageUrlInput.value = imageUrl;
        bubbleImg.src = imageUrl;
        bubbleImgContainer.classList.remove('hidden');

        if (filenameBox && filenameText) {
            filenameText.textContent = labelText || 'Gambar dari Template';
            filenameBox.classList.remove('hidden');
        }
    }
}

let cachedLeadFeedProducts = [];
let cachedLeadFeedPromoBgUrl = "{{ route('broadcasts.template_feed.photo', ['path' => '/promo-bg.png'], false) }}";
let cachedLeadFeedCardHeaderColor = @json($templateFeedManifest['card_header_color'] ?? '#fde047');
let cachedLeadFeedFooterText = @json($templateFeedManifest['footer_disclaimer'] ?? 'HARGA DAN PROMO DISINI DAPAT BERUBAH SEWAKTU-WAKTU, WAJIB KONFIRMASI TERLEBIH DULU SEBELUM DATANG MEMBELI');
let cachedLeadFeedPosterAssets = {
    bg_new: "{{ route('broadcasts.template_feed.photo', ['path' => '/promo-bg-new.jpg'], false) }}",
    bg_purple: "{{ route('broadcasts.template_feed.photo', ['path' => '/promo-bg-purple.jpg'], false) }}",
    bg_red: "{{ route('broadcasts.template_feed.photo', ['path' => '/promo-bg-red.jpg'], false) }}",
    bg_stars: "{{ route('broadcasts.template_feed.photo', ['path' => '/promo-bg-stars.jpg'], false) }}",
    bg_flower: "{{ route('broadcasts.template_feed.photo', ['path' => '/promo-bg-flower.jpg'], false) }}",
    logo: "{{ route('broadcasts.template_feed.photo', ['path' => '/promo-logo.png'], false) }}",
    stok: "{{ route('broadcasts.template_feed.photo', ['path' => '/promo-stok.png'], false) }}",
    header: "{{ route('broadcasts.template_feed.photo', ['path' => '/promo-header.png'], false) }}",
};

try {
    const savedTheme = localStorage.getItem('dcms_lead_poster_theme');
    const themeSel = document.getElementById('lead-feed-poster-theme');
    if (savedTheme && themeSel && [...themeSel.options].some(o => o.value === savedTheme)) {
        themeSel.value = savedTheme;
    }
} catch {}

function syncLeadFeedManifestControls(manifest) {
    if (!manifest || typeof manifest !== 'object') return;
    if (manifest.card_header_color) cachedLeadFeedCardHeaderColor = manifest.card_header_color;
    if (manifest.footer_disclaimer) cachedLeadFeedFooterText = manifest.footer_disclaimer;

    if (Array.isArray(manifest.brands) && manifest.brands.length > 0) {
        const brandSel = document.getElementById('lead-feed-brand');
        if (brandSel) {
            const cur = brandSel.value;
            const opts = ['<option value="">Pilih Brand...</option>']
                .concat(manifest.brands.map(b => `<option value="${b}">${String(b).toUpperCase()}</option>`));
            brandSel.innerHTML = opts.join('');
            if (cur && manifest.brands.includes(cur)) {
                brandSel.value = cur;
            }
        }
    }

    if (Array.isArray(manifest.poster_themes) && manifest.poster_themes.length > 0) {
        const themeSel = document.getElementById('lead-feed-poster-theme');
        if (themeSel) {
            const curTheme = themeSel.value;
            themeSel.innerHTML = manifest.poster_themes
                .map(t => `<option value="${t.key}">${t.label}</option>`)
                .join('');
            manifest.poster_themes.forEach(t => {
                if (t.key && t.url) cachedLeadFeedPosterAssets[t.key] = t.url;
            });
            if (curTheme && manifest.poster_themes.some(t => t.key === curTheme)) {
                themeSel.value = curTheme;
            }
        }
    }
}

async function loadLeadFeedProducts(brand, forceRefresh = false) {
    const productSelect = document.getElementById('lead-feed-product');
    const applyBtn = document.getElementById('lead-feed-apply-btn');
    const statusEl = document.getElementById('lead-feed-status');

    cachedLeadFeedProducts = [];
    if (!brand) {
        if (productSelect) {
            productSelect.innerHTML = '<option value="">Pilih brand terlebih dahulu...</option>';
            productSelect.disabled = true;
        }
        if (applyBtn) applyBtn.disabled = true;
        if (statusEl) statusEl.textContent = 'Pilih brand untuk memuat daftar promo';
        return;
    }

    if (productSelect) {
        productSelect.innerHTML = '<option value="">Memuat produk...</option>';
        productSelect.disabled = true;
    }
    if (applyBtn) applyBtn.disabled = true;
    if (statusEl) statusEl.textContent = `Mengambil data ${brand.toUpperCase()}...`;

    try {
        const url = "{{ route('broadcasts.template_feed.products', [], false) }}?brand=" + encodeURIComponent(brand) + (forceRefresh ? '&refresh=1' : '');
        const res = await fetch(url, {
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Gagal memuat daftar caption.');
        }

        if (data.promo_bg_url) cachedLeadFeedPromoBgUrl = data.promo_bg_url;
        if (data.poster_assets && typeof data.poster_assets === 'object') {
            cachedLeadFeedPosterAssets = { ...cachedLeadFeedPosterAssets, ...data.poster_assets };
        }
        if (data.manifest) {
            syncLeadFeedManifestControls(data.manifest);
        }
        cachedLeadFeedProducts = data.products || [];
        if (!productSelect) return;

        if (cachedLeadFeedProducts.length === 0) {
            productSelect.innerHTML = '<option value="">Belum ada caption tersedia untuk brand ini</option>';
            productSelect.disabled = true;
            if (applyBtn) applyBtn.disabled = true;
            if (statusEl) statusEl.textContent = `${brand.toUpperCase()}: 0 produk`;
            return;
        }

        productSelect.innerHTML = cachedLeadFeedProducts.map((p, idx) => {
            const priceLabel = p.harga_promo || p.harga_normal || '';
            const periodTag = p.promo_period ? ` · Periode ${p.promo_period}` : '';
            const imgTag = p.proxy_photo_url ? ' [Poster]' : '';
            const label = priceLabel ? `${p.name} (${priceLabel}${periodTag})${imgTag}` : `${p.name}${periodTag ? ' (' + p.promo_period + ')' : ''}${imgTag}`;
            return `<option value="${idx}">${label}</option>`;
        }).join('');
        productSelect.disabled = false;
        if (applyBtn) applyBtn.disabled = false;
        if (statusEl) {
            const samplePeriod = cachedLeadFeedProducts.find(p => p.promo_period)?.promo_period || '';
            const periodSuffix = samplePeriod ? ` · Periode: ${samplePeriod}` : '';
            statusEl.textContent = data.schema_warning
                ? `${cachedLeadFeedProducts.length} produk (${data.source_label || brand})${periodSuffix} • ${data.schema_warning}`
                : `${cachedLeadFeedProducts.length} produk (${data.source_label || brand})${periodSuffix}`;
            statusEl.className = data.schema_warning
                ? 'text-[10px] font-semibold text-amber-700'
                : 'text-[10px] font-medium text-indigo-700';
        }
    } catch (err) {
        if (productSelect) {
            productSelect.innerHTML = '<option value="">Gagal memuat data</option>';
            productSelect.disabled = true;
        }
        if (applyBtn) applyBtn.disabled = true;
        if (statusEl) statusEl.textContent = err.message || 'Gagal memuat API';
    }
}

function refreshLeadFeedProducts() {
    const brand = document.getElementById('lead-feed-brand')?.value || '';
    if (brand) loadLeadFeedProducts(brand, true);
}

function loadSameOriginImage(src) {
    return new Promise((resolve) => {
        if (!src) {
            resolve(null);
            return;
        }
        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = () => resolve(null);
        img.src = src;
    });
}

function drawPosterRoundedRect(ctx, x, y, w, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.lineTo(x + w - r, y);
    ctx.quadraticCurveTo(x + w, y, x + w, y + r);
    ctx.lineTo(x + w, y + h - r);
    ctx.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
    ctx.lineTo(x + r, y + h);
    ctx.quadraticCurveTo(x, y + h, x, y + h - r);
    ctx.lineTo(x, y + r);
    ctx.quadraticCurveTo(x, y, x + r, y);
    ctx.closePath();
}

function wrapPosterText(ctx, text, maxWidth) {
    const words = String(text || '').split(/\s+/).filter(Boolean);
    const lines = [];
    let current = '';
    for (const word of words) {
        const test = current ? `${current} ${word}` : word;
        if (ctx.measureText(test).width > maxWidth && current) {
            lines.push(current);
            current = word;
        } else {
            current = test;
        }
    }
    if (current) lines.push(current);
    return lines;
}

async function generateTemplatePromoPoster(product) {
    const W = 1080;
    const H = 1080;
    const footerH = 92;
    const bodyH = H - footerH;
    const PROMO_FONT = '"Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';

    const selectedTheme = document.getElementById('lead-feed-poster-theme')?.value || 'bg_new';
    const themeBgUrl = cachedLeadFeedPosterAssets[selectedTheme] || cachedLeadFeedPosterAssets.bg_new || cachedLeadFeedPromoBgUrl;

    const [bgImg, legacyBgImg, logoImg, stokImg, headerImg, productImg] = await Promise.all([
        loadSameOriginImage(themeBgUrl),
        loadSameOriginImage(cachedLeadFeedPromoBgUrl),
        loadSameOriginImage(cachedLeadFeedPosterAssets.logo),
        loadSameOriginImage(cachedLeadFeedPosterAssets.stok),
        loadSameOriginImage(cachedLeadFeedPosterAssets.header),
        loadSameOriginImage(product.proxy_photo_url),
    ]);

    const activeBgImg = bgImg || legacyBgImg;
    if (!activeBgImg && !productImg && !headerImg && !logoImg) {
        return null;
    }

    const canvas = document.createElement('canvas');
    canvas.width = W;
    canvas.height = H;
    const ctx = canvas.getContext('2d');

    ctx.fillStyle = '#e0f2fe';
    ctx.fillRect(0, 0, W, bodyH);

    if (activeBgImg) {
        const sw = activeBgImg.naturalWidth;
        const sh = activeBgImg.naturalHeight;
        const scale = Math.max(W / sw, bodyH / sh);
        const dw = sw * scale;
        const dh = sh * scale;
        ctx.drawImage(activeBgImg, 0, 0, sw, sh, (W - dw) / 2, (bodyH - dh) / 2, dw, dh);
    }

    if (logoImg) {
        const logoW = 190;
        const logoH = Math.round(logoW * (logoImg.naturalHeight / logoImg.naturalWidth));
        ctx.drawImage(logoImg, 36, 22, logoW, logoH);
    } else {
        ctx.fillStyle = '#ffffff';
        ctx.font = `800 34px ${PROMO_FONT}`;
        ctx.fillText('GadgetMart', 40, 62);
    }

    if (stokImg) {
        const stokW = 210;
        const stokH = Math.round(stokW * (stokImg.naturalHeight / stokImg.naturalWidth));
        ctx.drawImage(stokImg, W - stokW - 34, 24, stokW, stokH);
    } else {
        const badgeText = 'STOK TERBATAS';
        ctx.font = `800 15px ${PROMO_FONT}`;
        const bw = ctx.measureText(badgeText).width + 30;
        const bh = 36;
        const bx = W - bw - 36;
        const by = 28;
        ctx.save();
        ctx.shadowColor = 'rgba(0, 0, 0, 0.35)';
        ctx.shadowBlur = 10;
        ctx.shadowOffsetY = 3;
        ctx.fillStyle = '#dc2626';
        drawPosterRoundedRect(ctx, bx, by, bw, bh, 8);
        ctx.fill();
        ctx.lineWidth = 2;
        ctx.strokeStyle = '#fde047';
        ctx.stroke();
        ctx.restore();
        ctx.fillStyle = '#ffffff';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(badgeText, bx + bw / 2, by + bh / 2 + 0.5);
        ctx.textAlign = 'left';
        ctx.textBaseline = 'alphabetic';
    }

    // Header promo terbaru (/promo-header.png proporsional & bebas tabrakan dengan logo/stok)
    const promoText = String(product.promo_text || '').trim();
    const hasPromo = promoText !== '' && !['0', '-', 'null', 'none', 'tidak ada'].includes(promoText.toLowerCase());
    let contentTop = 180;
    if (headerImg) {
        const hw = 580;
        const hh = Math.round(hw * (headerImg.naturalHeight / headerImg.naturalWidth));
        const hy = 104;
        ctx.drawImage(headerImg, Math.round((W - hw) / 2), hy, hw, hh);
        contentTop = hy + hh + 14;
    } else {
        ctx.textAlign = 'center';
        ctx.fillStyle = '#ffffff';
        ctx.font = `800 26px ${PROMO_FONT}`;
        ctx.fillText('HARGA KHUSUS JIKA BELI DENGAN MIMIN GADGETMART', W / 2, 162);
        if (hasPromo) {
            ctx.fillStyle = '#e5e5e5';
            ctx.font = `600 19px ${PROMO_FONT}`;
            ctx.fillText('(Hadiah hanya untuk Cash dan Debit)', W / 2, 194);
            contentTop = 220;
        } else {
            contentTop = 196;
        }
        ctx.textAlign = 'left';
    }

    const baseName = product.base_name || product.name || 'PRODUK GADGETMART';
    const variantLabel = product.variant_label || '';
    const promoPeriod = String(product.promo_period || '').trim();
    const cardW = 860;
    const innerPad = 36;
    const cardHeaderFont = 30;
    ctx.font = `800 ${cardHeaderFont}px ${PROMO_FONT}`;
    const cardTitleLines = wrapPosterText(ctx, baseName, cardW - 56);
    const cardHeaderH = Math.max(72, cardTitleLines.length * (cardHeaderFont + 8) + 28);

    const drawYellowHeader = (cardX, cardY, radius = 24) => {
        ctx.save();
        ctx.fillStyle = cachedLeadFeedCardHeaderColor || '#fde047';
        ctx.beginPath();
        ctx.moveTo(cardX + radius, cardY);
        ctx.lineTo(cardX + cardW - radius, cardY);
        ctx.quadraticCurveTo(cardX + cardW, cardY, cardX + cardW, cardY + radius);
        ctx.lineTo(cardX + cardW, cardY + cardHeaderH);
        ctx.lineTo(cardX, cardY + cardHeaderH);
        ctx.lineTo(cardX, cardY + radius);
        ctx.quadraticCurveTo(cardX, cardY, cardX + radius, cardY);
        ctx.closePath();
        ctx.fill();

        ctx.fillStyle = '#111111';
        ctx.font = `800 ${cardHeaderFont}px ${PROMO_FONT}`;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        const lineH = cardHeaderFont + 8;
        cardTitleLines.forEach((line, index) => {
            ctx.fillText(line, cardX + cardW / 2, cardY + cardHeaderH / 2 + 1 + (index - (cardTitleLines.length - 1) / 2) * lineH, cardW - 40);
        });
        ctx.textAlign = 'left';
        ctx.textBaseline = 'alphabetic';
        ctx.restore();
    };

    const displayPrice = product.harga_promo || product.harga_normal || '';
    const cleanPrice = displayPrice ? (displayPrice.startsWith('Rp') ? displayPrice : `Rp${displayPrice}`) : '';
    const showOldPrice = !!(product.has_price_diff && product.harga_normal && product.harga_normal !== product.harga_promo);
    const oldPriceStr = showOldPrice ? (product.harga_normal.startsWith('Rp') ? product.harga_normal : `Rp${product.harga_normal}`) : '';
    const availH = bodyH - contentTop - 28;

    if (productImg) {
        const leftW = Math.round(cardW * 0.36);
        const rightOffsetX = innerPad + leftW + 32;
        const rightW = cardW - innerPad - rightOffsetX;

        let giftLines = [];
        if (hasPromo) {
            ctx.font = `600 19px ${PROMO_FONT}`;
            giftLines = wrapPosterText(ctx, promoText, rightW);
        }

        let textH = 52 + (showOldPrice ? 28 : 0);
        if (hasPromo) textH += 44 + giftLines.length * 26;

        const cardH = Math.max(460, Math.min(Math.min(availH - 20, 580), cardHeaderH + textH + innerPad * 2 + 32));
        const cardX = Math.round((W - cardW) / 2);
        const cardY = Math.round(contentTop + (availH - cardH) / 2);

        ctx.save();
        ctx.shadowColor = 'rgba(37, 99, 235, 0.22)';
        ctx.shadowBlur = 24;
        ctx.shadowOffsetY = 8;
        ctx.fillStyle = '#ffffff';
        drawPosterRoundedRect(ctx, cardX, cardY, cardW, cardH, 24);
        ctx.fill();
        ctx.restore();

        drawYellowHeader(cardX, cardY, 24);

        const imgBoxX = cardX + innerPad;
        const imgBoxY = cardY + cardHeaderH + 16;
        const imgBoxH = cardH - cardHeaderH - innerPad - 16;
        const scale = Math.min(leftW / productImg.naturalWidth, imgBoxH / productImg.naturalHeight);
        const dw = productImg.naturalWidth * scale;
        const dh = productImg.naturalHeight * scale;
        ctx.drawImage(productImg, imgBoxX + (leftW - dw) / 2, imgBoxY + (imgBoxH - dh) / 2, dw, dh);

        const rightX = cardX + rightOffsetX;
        let y = cardY + cardHeaderH + Math.max(30, (cardH - cardHeaderH - textH) / 2 + 12);

        let priceStartX = rightX;
        if (variantLabel) {
            ctx.font = `700 20px ${PROMO_FONT}`;
            const pillW = Math.max(108, ctx.measureText(variantLabel).width + 30);
            ctx.fillStyle = '#111111';
            drawPosterRoundedRect(ctx, rightX, y, pillW, 38, 8);
            ctx.fill();
            ctx.fillStyle = '#ffffff';
            ctx.fillText(variantLabel, rightX + 15, y + 26);
            priceStartX = rightX + pillW + 18;
        }

        if (cleanPrice) {
            ctx.fillStyle = '#111111';
            ctx.font = `800 30px ${PROMO_FONT}`;
            ctx.fillText(cleanPrice, priceStartX, y + 29);

            if (oldPriceStr) {
                const pW = ctx.measureText(cleanPrice).width;
                ctx.fillStyle = '#777777';
                ctx.font = `500 18px ${PROMO_FONT}`;
                const oldX = priceStartX + pW + 12;
                if (oldX + ctx.measureText(oldPriceStr).width < cardX + cardW - innerPad) {
                    ctx.fillText(oldPriceStr, oldX, y + 28);
                    ctx.fillRect(oldX, y + 22, ctx.measureText(oldPriceStr).width, 2);
                } else {
                    y += 38;
                    ctx.fillText(oldPriceStr, priceStartX, y + 22);
                    ctx.fillRect(priceStartX, y + 16, ctx.measureText(oldPriceStr).width, 2);
                }
            }
        }
        y += 62;

        if (hasPromo) {
            ctx.fillStyle = '#b45309';
            ctx.font = `800 17px ${PROMO_FONT}`;
            ctx.fillText('🎁 HADIAH / PROMO CASH & DEBIT:', rightX, y);
            y += 28;
            ctx.fillStyle = '#1f2937';
            ctx.font = `600 19px ${PROMO_FONT}`;
            giftLines.forEach((line) => {
                ctx.fillText(line, rightX, y);
                y += 26;
            });
        }
    } else {
        // Layout kartu penuh & simetris saat API read-only hanya mengirim metadata teks (textBaseline = 'top' agar 100% bebas tumpang tindih)
        const giftBoxW = cardW - innerPad * 2 - 48;
        let giftLines = [];
        if (hasPromo) {
            ctx.font = `700 21px ${PROMO_FONT}`;
            giftLines = wrapPosterText(ctx, promoText, giftBoxW);
        }

        const pillBlockH = variantLabel ? (44 + 24) : 0;
        const oldPriceBlockH = oldPriceStr ? (28 + 10) : 0;
        const priceBlockH = cleanPrice ? (62 + (hasPromo ? 28 : 0)) : 0;
        const bonusBoxH = hasPromo ? (82 + giftLines.length * 30) : 0;
        const periodBlockH = promoPeriod ? 34 : 0;
        const innerContentH = pillBlockH + oldPriceBlockH + priceBlockH + bonusBoxH + periodBlockH;

        const cardH = Math.max(380, Math.min(availH - 16, cardHeaderH + innerContentH + 72));
        const cardX = Math.round((W - cardW) / 2);
        const cardY = Math.round(contentTop + (availH - cardH) / 2);

        ctx.save();
        ctx.shadowColor = 'rgba(37, 99, 235, 0.24)';
        ctx.shadowBlur = 26;
        ctx.shadowOffsetY = 8;
        ctx.fillStyle = '#ffffff';
        drawPosterRoundedRect(ctx, cardX, cardY, cardW, cardH, 24);
        ctx.fill();
        ctx.restore();

        drawYellowHeader(cardX, cardY, 24);

        const bodyCenterX = cardX + cardW / 2;
        let y = cardY + cardHeaderH + Math.max(32, (cardH - cardHeaderH - innerContentH) / 2);

        ctx.save();
        ctx.textBaseline = 'top';

        if (variantLabel) {
            ctx.font = `800 22px ${PROMO_FONT}`;
            const pillW = Math.max(150, ctx.measureText(variantLabel).width + 48);
            ctx.fillStyle = '#0f172a';
            drawPosterRoundedRect(ctx, bodyCenterX - pillW / 2, y, pillW, 44, 12);
            ctx.fill();
            ctx.fillStyle = '#ffffff';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(variantLabel, bodyCenterX, y + 22);
            ctx.textBaseline = 'top';
            y += 44 + 24;
        }

        if (cleanPrice) {
            ctx.textAlign = 'center';
            if (oldPriceStr) {
                ctx.fillStyle = '#64748b';
                ctx.font = `600 22px ${PROMO_FONT}`;
                const oldW = ctx.measureText(oldPriceStr).width;
                ctx.fillText(oldPriceStr, bodyCenterX, y);
                ctx.fillRect(bodyCenterX - oldW / 2, y + 12, oldW, 2.5);
                y += 28 + 10;
            }

            ctx.fillStyle = '#0f172a';
            ctx.font = `800 58px ${PROMO_FONT}`;
            ctx.fillText(cleanPrice, bodyCenterX, y);
            y += 62 + (hasPromo ? 28 : 0);
        }

        if (hasPromo) {
            const boxX = cardX + innerPad;
            const boxW = cardW - innerPad * 2;
            const boxH = bonusBoxH;

            ctx.fillStyle = '#fffbeb';
            drawPosterRoundedRect(ctx, boxX, y, boxW, boxH, 16);
            ctx.fill();
            ctx.strokeStyle = '#f59e0b';
            ctx.lineWidth = 2;
            ctx.stroke();

            ctx.textAlign = 'center';
            ctx.fillStyle = '#b45309';
            ctx.font = `800 18px ${PROMO_FONT}`;
            ctx.fillText('🎁 BONUS SPESIAL KEEP CASH & DEBIT', bodyCenterX, y + 22);

            ctx.fillStyle = '#1f2937';
            ctx.font = `700 21px ${PROMO_FONT}`;
            let gy = y + 58;
            giftLines.forEach((line) => {
                ctx.fillText(line, bodyCenterX, gy);
                gy += 30;
            });
            y += boxH;
        }

        if (promoPeriod) {
            const periodY = hasPromo ? (y + 18) : (y + 10);
            ctx.textAlign = 'center';
            ctx.fillStyle = '#475569';
            ctx.font = `700 18px ${PROMO_FONT}`;
            ctx.fillText(`🗓️ Periode Promo: ${promoPeriod}`, bodyCenterX, periodY);
        }

        ctx.restore();
    }

    // Footer putih bawah
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, bodyH, W, footerH);

    const footerText = cachedLeadFeedFooterText || 'HARGA DAN PROMO DISINI DAPAT BERUBAH SEWAKTU-WAKTU, WAJIB KONFIRMASI TERLEBIH DULU SEBELUM DATANG MEMBELI';
    const fontSize = 14;
    ctx.font = `700 ${fontSize}px ${PROMO_FONT}`;
    const textW = ctx.measureText(footerText).width;
    const iconR = 9;
    const iconGap = 10;
    const startX = (W - (iconR * 2 + iconGap + textW)) / 2;
    const centerY = bodyH + footerH / 2;

    ctx.strokeStyle = '#111111';
    ctx.lineWidth = 2;
    ctx.beginPath();
    ctx.arc(startX + iconR, centerY, iconR, 0, Math.PI * 2);
    ctx.stroke();

    ctx.fillStyle = '#111111';
    ctx.font = `800 12px ${PROMO_FONT}`;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText('i', startX + iconR, centerY + 0.5);

    ctx.font = `700 ${fontSize}px ${PROMO_FONT}`;
    ctx.textAlign = 'left';
    ctx.fillText(footerText, startX + iconR * 2 + iconGap, centerY + 0.5);
    ctx.textBaseline = 'alphabetic';

    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.90));
    if (!blob) return null;

    const slug = (baseName + (variantLabel ? `-${variantLabel}` : '')).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'poster-promo';
    const file = new File([blob], `poster-${slug}.jpg`, { type: 'image/jpeg' });
    const dataUrl = canvas.toDataURL('image/jpeg', 0.90);
    return { file, dataUrl };
}

async function applyLeadFeedProduct() {
    const productSelect = document.getElementById('lead-feed-product');
    if (!productSelect || productSelect.value === '') return;

    const product = cachedLeadFeedProducts[parseInt(productSelect.value, 10)];
    if (!product) return;

    const titleInput = document.getElementById('lead-broadcast-title');
    if (titleInput && (!titleInput.value || titleInput.value.startsWith('Broadcast -'))) {
        titleInput.value = product.name;
    }

    const formattedCaption = (product.formatted_caption || '').trim() || [
        'Hallo kaka, kami dari Gadgetmart Official ✨',
        (product.caption || '').trim(),
        "───────────────\n📲 *Kontak Resmi Gadgetmart:*\n08115115775 atau 085151207273\n⚠️ _Hindari transaksi/transfer ke rekening pribadi atau selain atas nama *Sinar Jaya*._"
    ].filter(Boolean).join('\n\n');

    const textarea = typeof getActiveVariantTextarea === 'function'
        ? getActiveVariantTextarea('lead')
        : document.getElementById('lead-bulk-message');
    if (textarea) {
        textarea.value = formattedCaption;
        if (typeof syncComposerVariantIndicators === 'function') {
            syncComposerVariantIndicators('lead');
        }
    }

    updateLeadMessagePreview();

    const includeImage = document.getElementById('lead-feed-include-image')?.checked ?? true;
    const manualFileSelected = !!(document.getElementById('lead-broadcast-image')?.files?.[0]);
    const statusEl = document.getElementById('lead-feed-status');

    if (includeImage && (product.proxy_photo_url || cachedLeadFeedPromoBgUrl)) {
        const prevStatus = statusEl ? statusEl.textContent : '';
        if (product.is_ready_poster && product.proxy_photo_url) {
            if (statusEl) statusEl.textContent = `Memuat poster promo ${product.name}...`;
            const readyImg = await loadSameOriginImage(product.proxy_photo_url);
            if (readyImg) {
                setLeadRemoteImage(product.proxy_photo_url, `Poster Resmi Web Template: ${product.name}`);
                if (statusEl) statusEl.textContent = prevStatus || `Poster ${product.name} siap`;
                return;
            }
        }

        if (statusEl) statusEl.textContent = `Membuat poster promo ${product.name}...`;
        const poster = await generateTemplatePromoPoster(product);
        if (poster) {
            setLeadRemoteImage(poster.dataUrl, `Poster Promo Siap Kirim: ${product.name}`, poster.file);
            if (statusEl) statusEl.textContent = prevStatus || `Poster ${product.name} siap`;
        } else if (product.proxy_photo_url) {
            setLeadRemoteImage(product.proxy_photo_url, `Gambar Web Template: ${product.name}`);
            if (statusEl) statusEl.textContent = prevStatus;
        }
    } else if (!includeImage && !manualFileSelected) {
        removeLeadUploadImage();
    }
}

function applyLeadTemplate(select) {
    const selectedOption = select.options[select.selectedIndex];
    const message = selectedOption.getAttribute('data-message') || '';
    const image = selectedOption.getAttribute('data-image') || '';

    if (selectedOption.value) {
        const titleInput = document.getElementById('lead-broadcast-title');
        if (titleInput && (!titleInput.value || titleInput.value.startsWith('Broadcast -'))) {
            titleInput.value = selectedOption.text.trim();
        }
    }

    const textarea = typeof getActiveVariantTextarea === 'function'
        ? getActiveVariantTextarea('lead')
        : document.getElementById('lead-bulk-message');
    if (textarea && message) {
        textarea.value = message;
        if (typeof syncComposerVariantIndicators === 'function') {
            syncComposerVariantIndicators('lead');
        }
    }

    if (image) {
        setLeadRemoteImage(image, 'Gambar dari Template');
    }

    updateLeadMessagePreview();
}

function previewLeadUploadImage(input) {
    const bubbleImgContainer = document.getElementById('live-bubble-image-container');
    const bubbleImg = document.getElementById('live-bubble-image');
    const imageUrlInput = document.getElementById('lead-template-image-url');
    const filenameBox = document.getElementById('lead-image-filename-box');
    const filenameText = document.getElementById('lead-image-filename-text');

    if (imageUrlInput) imageUrlInput.value = '';
    generatedLeadPosterFile = null;

    if (input.files && input.files[0]) {
        const file = input.files[0];
        const reader = new FileReader();
        reader.onload = function(e) {
            bubbleImg.src = e.target.result;
            bubbleImgContainer.classList.remove('hidden');
            if (filenameBox && filenameText) {
                filenameText.textContent = `${file.name} (${(file.size / 1024).toFixed(0)} KB)`;
                filenameBox.classList.remove('hidden');
            }
        };
        reader.readAsDataURL(file);
    } else {
        bubbleImgContainer.classList.add('hidden');
        if (filenameBox) filenameBox.classList.add('hidden');
    }
}

function removeLeadUploadImage() {
    const input = document.getElementById('lead-broadcast-image');
    const bubbleImgContainer = document.getElementById('live-bubble-image-container');
    const bubbleImg = document.getElementById('live-bubble-image');
    const imageUrlInput = document.getElementById('lead-template-image-url');
    const filenameBox = document.getElementById('lead-image-filename-box');

    if (input) input.value = '';
    if (bubbleImg) bubbleImg.src = '#';
    if (imageUrlInput) imageUrlInput.value = '';
    generatedLeadPosterFile = null;
    if (bubbleImgContainer) bubbleImgContainer.classList.add('hidden');
    if (filenameBox) filenameBox.classList.add('hidden');
}

document.addEventListener('DOMContentLoaded', () => {
    const textarea = document.getElementById('lead-bulk-message');
    if (textarea) {
        textarea.addEventListener('change', updateLeadMessagePreview);
    }

    document.querySelectorAll('.lead-checkbox').forEach(cb => {
        cb.addEventListener('change', updateLeadMessagePreview);
    });

    const selectAll = document.getElementById('select-all-leads');
    if (selectAll) {
        selectAll.addEventListener('change', () => {
            setTimeout(updateLeadMessagePreview, 60);
        });
    }

    updateLeadMessagePreview();

    const broadcastForm = document.getElementById('lead-broadcast-form');
    if (broadcastForm) {
        broadcastForm.addEventListener('submit', function(e) {
            e.preventDefault();
            startLeadBroadcastWithProgress();
        });
    }
});

async function startLeadBroadcastWithProgress() {
    const checkedCheckboxes = [...document.querySelectorAll('.lead-checkbox:checked')];
    const predictionIds = checkedCheckboxes
        .map(cb => cb.value)
        .filter(val => val && val.trim() !== '');

    if (predictionIds.length === 0) {
        dcmsAlert('Silakan centang minimal 1 pelanggan lead dengan nomor WhatsApp valid untuk dibroadcast.', { title: 'Target Belum Dipilih', type: 'warning' });
        return;
    }

    const { primary: message, variants: extraVariants } = typeof getBroadcastVariantMessages === 'function'
        ? getBroadcastVariantMessages('lead')
        : { primary: (document.getElementById('lead-bulk-message')?.value || '').trim(), variants: [] };
    if (!message) {
        dcmsAlert('Silakan masukkan isi pesan broadcast (Konten A) terlebih dahulu.', { title: 'Pesan Masih Kosong', type: 'warning' });
        if (typeof switchBroadcastVariantTab === 'function') switchBroadcastVariantTab('lead', 'A');
        document.getElementById('lead-bulk-message')?.focus();
        return;
    }

    const title = (document.getElementById('lead-broadcast-title')?.value || '').trim();
    const gatewayTarget = document.getElementById('lead-gateway-target')?.value || 'broadcast';
    const imageInput = document.getElementById('lead-broadcast-image');
    const imageUrlInput = document.getElementById('lead-template-image-url');

    const count = predictionIds.length;
    const variantSummary = extraVariants.length > 0 ? ` menggunakan rotasi ${1 + extraVariants.length} konten (A/B/C)` : '';
    const confirmed = await dcmsConfirm({
        title: 'Mulai Pengiriman Broadcast?',
        message: `Mengirim broadcast ke ${count} pelanggan terpilih${variantSummary}.\nProgres pengiriman akan ditampilkan langsung secara real-time.`,
        itemName: title ? `${title} (${count} penerima)` : `${count} pelanggan terpilih`,
        confirmText: 'Ya, Kirim Broadcast',
        type: 'broadcast'
    });
    if (!confirmed) {
        return;
    }

    const formData = new FormData();
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
    formData.append('_token', csrfToken);
    if (title) formData.append('title', title);
    formData.append('gateway_target', gatewayTarget);
    formData.append('redirect_to', 'leads.index');
    formData.append('message', message);
    extraVariants.forEach(v => formData.append('message_variants[]', v));
    predictionIds.forEach(id => formData.append('prediction_ids[]', id));

    if (imageInput && imageInput.files && imageInput.files[0]) {
        formData.append('image', imageInput.files[0]);
    } else if (generatedLeadPosterFile) {
        formData.append('image', generatedLeadPosterFile);
    } else if (imageUrlInput && imageUrlInput.value) {
        formData.append('image_url', imageUrlInput.value);
    }

    await startBroadcastBatchFromFormData(formData, {
        title: title || 'Broadcast WhatsApp',
        totalCount: count,
        gatewayTarget: gatewayTarget,
        redirectTo: 'leads.index',
        predictionIds: predictionIds
    });
}
</script>

@include('broadcasts.partials.progress-modal')
@endsection
