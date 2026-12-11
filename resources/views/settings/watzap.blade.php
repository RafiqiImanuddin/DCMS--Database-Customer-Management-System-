@extends('layouts.app')
@section('title', 'Setup WhatsApp Gateway (One Gateway)')
@section('content')
<div class="mb-5 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <div class="flex items-center gap-2">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 border border-emerald-200">
                <span class="size-2 rounded-full {{ !empty($baileysStatus['online']) ? 'bg-emerald-500 animate-pulse' : 'bg-amber-500' }}"></span>
                {{ !empty($baileysStatus['online']) ? 'One Gateway Aktif' : 'Perlu Scan QR' }}
            </span>
            <span class="text-xs text-slate-400">•</span>
            <p class="text-xs font-medium text-slate-500">Pengaturan Sistem & WhatsApp</p>
        </div>
        <h1 class="mt-1 text-2xl font-black tracking-tight text-slate-900">Setup WhatsApp Gateway</h1>
        <p class="mt-1 text-xs text-slate-500">
            Satu gateway unifikasi (Baileys Bot) untuk <strong>WA Broadcast (Outreach)</strong>, <strong>Inbox Follow-Up</strong>, dan <strong>Reaksi Keep PIC</strong>.
        </p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        @if($isManagerScope)
        <a href="{{ \App\Support\RouteCipher::url('settings.baileys_logs.index') }}" class="inline-flex items-center gap-1.5 rounded-xl border border-teal-200 bg-teal-50 px-3.5 py-2 text-xs font-bold text-teal-800 shadow-xs transition hover:bg-teal-100">
            <svg class="size-4 text-teal-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 7.5l3 2.25-3 2.25m4.5 0h3m-9 8.25h13.5A2.25 2.25 0 0021 18V6a2.25 2.25 0 00-2.25-2.25H5.25A2.25 2.25 0 003 6v12a2.25 2.25 0 002.25 2.25z"/></svg>
            <span>📜 Log Render Baileys</span>
        </a>
        @endif
        @if($isSuperAdmin)
        <button type="button" id="btn-reset-session" onclick="resetBaileysSession()" class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2 text-xs font-bold text-rose-700 shadow-xs transition hover:bg-rose-100">
            <svg id="reset-icon" class="size-4 text-rose-600 transition" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2.25 2.25 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
            <span id="reset-text">Reset Sesi / Scan Nomor Baru</span>
        </button>
        @endif
        @if($isManagerScope)
        <button type="button" id="btn-manual-refresh" onclick="checkStatusBaileys(true)" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 shadow-xs transition hover:bg-slate-50">
            <svg id="refresh-icon" class="size-4 text-emerald-600 transition" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
            <span id="refresh-text">Periksa Status</span>
        </button>
        @endif
    </div>
</div>

@if(session('success'))
<div class="mb-5 flex items-start gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-emerald-800 shadow-xs">
    <svg class="mt-0.5 size-5 shrink-0 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
    <div class="text-xs font-semibold leading-relaxed">{{ session('success') }}</div>
</div>
@endif

@if(session('error'))
<div class="mb-5 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-rose-800 shadow-xs">
    <div class="flex items-start gap-3">
        <svg class="mt-0.5 size-5 shrink-0 text-rose-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <div class="flex-1">
            <div class="text-xs font-bold text-rose-900">Perhatian:</div>
            <div class="mt-1 text-xs leading-relaxed text-rose-800">{{ session('error') }}</div>
        </div>
    </div>
</div>
@endif

@if(! $isManagerScope)
<div class="mb-5 flex items-start gap-3 rounded-2xl border border-indigo-200 bg-indigo-50 p-4 text-indigo-900 shadow-xs">
    <svg class="mt-0.5 size-5 shrink-0 text-indigo-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <div class="text-xs leading-relaxed">
        <strong>WhatsApp Broadcast Pribadi ({{ $userKodeSosmed ?: auth()->user()->name }}):</strong> Klik <strong>+ Tambah Nomor</strong> lalu pindai QR Code nomor WhatsApp Anda sendiri. Nomor yang terhubung di sini akan otomatis muncul sebagai pengirim saat Anda melakukan broadcast di menu <em>Leads Customer</em> &amp; <em>Master Customer</em>.
    </div>
</div>
@elseif(! $isSuperAdmin)
<div class="mb-5 flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-amber-800 shadow-xs">
    <svg class="mt-0.5 size-5 shrink-0 text-amber-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <div class="text-xs leading-relaxed">
        <strong>Mode Manager / Lihat:</strong> Anda dapat melihat semua perangkat Broadcast lintas admin serta menghubungkan/mengelola nomor Broadcast. Perubahan URL Server &amp; API Key hanya dapat dilakukan oleh Superadmin.
    </div>
</div>
@endif

<div class="grid gap-6 lg:grid-cols-12">
    <!-- ========================================================================= -->
    <!-- KOLOM KIRI (7 SPAN): STATUS GATEWAY & LIVE QR CODE -->
    <!-- ========================================================================= -->
    <div class="space-y-6 lg:col-span-7">
        @if($isManagerScope)
        <!-- CARD 1: STATUS PERANGKAT / DEVICE (GATEWAY UTAMA) -->
        <section class="dcms-card p-6">
            <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                <div class="flex items-center gap-3">
                    <div class="flex size-11 items-center justify-center rounded-2xl bg-emerald-500/10 text-emerald-600">
                        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                    </div>
                    <div>
                        <h2 class="font-black text-slate-900">Status Perangkat WhatsApp</h2>
                        <p class="text-xs text-slate-500">Koneksi socket aktif Baileys Multi-Device</p>
                    </div>
                </div>

                <div id="badge-status-container">
                    @if(!empty($baileysStatus['online']))
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-700 border border-emerald-200">
                            <span class="size-2 rounded-full bg-emerald-500 animate-pulse"></span>
                            Terhubung (Online)
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-rose-50 px-3 py-1 text-xs font-bold text-rose-700 border border-rose-200">
                            <span class="size-2 rounded-full bg-rose-500"></span>
                            Belum Terhubung
                        </span>
                    @endif
                </div>
            </div>

            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-3.5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Nomor WhatsApp Bot</p>
                    <p id="info-phone" class="mt-1 font-mono text-sm font-extrabold text-slate-900">
                        {{ $baileysStatus['phone'] ?? '(Belum Terhubung)' }}
                    </p>
                </div>

                <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-3.5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Nama Perangkat</p>
                    <p id="info-name" class="mt-1 text-sm font-bold text-slate-900">
                        {{ $baileysStatus['name'] ?? 'DCMS WhatsApp Gateway' }}
                    </p>
                </div>

                <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-3.5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Status Socket State</p>
                    <p id="info-state" class="mt-1 font-mono text-xs font-bold text-slate-700">
                        {{ $baileysStatus['status'] ?? 'DISCONNECTED' }}
                    </p>
                </div>

                <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-3.5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Penyimpanan Sesi (Anti-Logout)</p>
                    <p class="mt-1 text-xs font-bold {{ $baileysHasSavedSession ? 'text-emerald-700' : 'text-amber-700' }}">
                        {{ $baileysHasSavedSession ? 'Tersimpan di Database SQL' : 'Belum Tersimpan' }}
                    </p>
                    @if($baileysAuthSavedAt)
                        <p class="mt-0.5 text-[10px] text-slate-400">Sinkronisasi: {{ $baileysAuthSavedAt }}</p>
                    @endif
                </div>
            </div>
        </section>

        <!-- CARD 2: QR CODE LIVE RESCAN CONTAINER -->
        <section id="qr-section" class="dcms-card p-6">
            <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                <div>
                    <h2 class="font-black text-slate-900">Pindai QR Code WhatsApp</h2>
                    <p class="text-xs text-slate-500">Scan QR Code ini dari ponsel jika WhatsApp terputus atau perlu re-login</p>
                </div>
                <span id="qr-badge-indicator" class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ !empty($baileysStatus['online']) ? 'bg-emerald-50 text-emerald-700' : 'bg-indigo-50 text-indigo-700' }}">
                    <span class="size-1.5 rounded-full {{ !empty($baileysStatus['online']) ? 'bg-emerald-500' : 'bg-indigo-500 animate-ping' }}"></span>
                    <span id="qr-badge-text">{{ !empty($baileysStatus['online']) ? 'Sesi Terhubung' : 'Live Auto-Refresh' }}</span>
                </span>
            </div>

            <!-- TAMPILAN JIKA SUDAH CONNECTED -->
            <div id="view-connected" class="{{ !empty($baileysStatus['online']) ? '' : 'hidden' }} py-8 text-center">
                <div class="mx-auto flex size-20 items-center justify-center rounded-full bg-emerald-100 text-emerald-600 shadow-inner">
                    <svg class="size-10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                </div>
                <h3 class="mt-4 text-base font-black text-slate-900">WhatsApp Gateway Aktif & Siap Digunakan</h3>
                <p class="mx-auto mt-1 max-w-md text-xs leading-relaxed text-slate-500">
                    Nomor WhatsApp bot <strong class="text-slate-700">{{ $baileysStatus['phone'] ?? '+62 851-1142-6699' }}</strong> telah terhubung. Semua pesan Broadcast, Inbox Follow-Up, dan Reaksi Tim FU berjalan otomatis via gateway ini.
                </p>
                <div class="mt-5 inline-flex items-center gap-2 rounded-xl bg-slate-50 border border-slate-200 px-4 py-2 text-xs text-slate-600 font-medium">
                    <svg class="size-4 text-emerald-500" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
                    Sesi aman tersimpan otomatis ke database DCMS
                </div>
            </div>

            <!-- TAMPILAN JIKA BELUM CONNECTED / MENUNGGU SCAN QR -->
            <div id="view-waiting-qr" class="{{ !empty($baileysStatus['online']) ? 'hidden' : '' }} py-4">
                <div class="flex flex-col items-center justify-center">
                    <!-- FRAME QR CODE -->
                    <div class="relative flex items-center justify-center rounded-2xl border-2 border-slate-200 bg-white p-4 shadow-sm">
                        <div id="qr-loading-spinner" class="absolute inset-0 flex flex-col items-center justify-center bg-white/90 backdrop-blur-xs rounded-2xl z-10 {{ !empty($baileysStatus['qr']) ? 'hidden' : '' }}">
                            <div class="size-8 animate-spin rounded-full border-3 border-emerald-600 border-t-transparent"></div>
                            <p class="mt-2 text-xs font-semibold text-slate-600">Memuat QR Code...</p>
                        </div>

                        <img id="qr-image" 
                             src="{{ $baileysStatus['qr'] ?? '' }}" 
                             alt="QR Code WhatsApp" 
                             class="size-64 rounded-lg object-contain {{ empty($baileysStatus['qr']) ? 'invisible' : '' }}" />
                    </div>

                    <!-- PANDUAN SCAN -->
                    <div class="mt-5 w-full max-w-md rounded-xl bg-indigo-50/70 border border-indigo-100 p-4 text-indigo-950">
                        <h4 class="text-xs font-extrabold uppercase tracking-wide text-indigo-900 mb-2 flex items-center gap-1.5">
                            <svg class="size-4 text-indigo-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            Cara Memindai QR Code:
                        </h4>
                        <ol class="list-decimal pl-4 space-y-1 text-xs text-indigo-900/80 leading-relaxed font-medium">
                            <li>Buka aplikasi <strong>WhatsApp</strong> di ponsel dengan nomor yang ingin Anda jadikan Gateway.</li>
                            <li>Ketuk menu titik tiga <span class="font-bold">⋮</span> (Android) atau <strong>Pengaturan</strong> (iOS).</li>
                            <li>Pilih <strong>Perangkat Tertaut (Linked Devices)</strong> &gt; ketuk <strong>Tautkan Perangkat</strong>.</li>
                            <li>Arahkan kamera ponsel Anda ke gambar QR Code di atas.</li>
                        </ol>
                        <p class="mt-3 text-[11px] text-indigo-700/90 font-medium italic">
                            * QR code akan otomatis berganti jika kedaluwarsa. Setelah discan, status akan langsung berubah hijau tanpa perlu refresh halaman.
                        </p>
                    </div>

                    <!-- BANNER BANTUAN GANTI NOMOR / NOMOR SUSPEND -->
                    <div class="mt-4 w-full max-w-md rounded-xl border border-amber-200 bg-amber-50/90 p-4 text-amber-950">
                        <div class="flex items-start gap-3">
                            <div class="flex size-7 shrink-0 items-center justify-center rounded-lg bg-amber-500/10 text-amber-700">
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            </div>
                            <div class="flex-1 text-xs">
                                <h5 class="font-bold text-amber-900">Nomor Lama Terlogout atau Kena Suspend?</h5>
                                <p class="mt-1 text-[11px] leading-relaxed text-amber-800">
                                    Jika nomor WhatsApp sebelumnya terkena suspend/banned dari WhatsApp dan QR Code di atas tidak muncul, klik tombol reset di bawah untuk menghapus sesi lama dari server Baileys dan membuat QR Code baru.
                                </p>
                                @if($isSuperAdmin)
                                <div class="mt-3">
                                    <button type="button" onclick="resetBaileysSession()" class="inline-flex items-center gap-1.5 rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-bold text-white shadow-xs transition hover:bg-amber-700">
                                        <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                        <span>Reset Sesi & Generate QR Baru</span>
                                    </button>
                                </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
        @endif

        <!-- CARD 2B: NOMOR WHATSAPP BROADCAST (MULTI-SESI PER ADMIN / GLOBAL) -->
        <section id="broadcast-devices-section" class="dcms-card p-6 border border-indigo-100">
            <div class="flex flex-col gap-3 border-b border-slate-100 pb-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-3">
                    <div class="flex size-11 items-center justify-center rounded-2xl bg-rose-500/10 text-rose-600">
                        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"/></svg>
                    </div>
                    <div>
                        <h2 class="font-black text-slate-900">
                            {{ $isManagerScope ? 'WhatsApp Broadcast (Multi-Sesi)' : 'WhatsApp Broadcast Saya (' . ($userKodeSosmed ?: auth()->user()->name) . ')' }}
                        </h2>
                        <p class="text-xs text-slate-500">
                            {{ $isManagerScope ? 'Kelola & hubungkan nomor pengirim broadcast global maupun per Admin Sosmed' : 'Scan QR WhatsApp Anda sendiri untuk aktivitas broadcast pribadi' }}
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @php
                        $connectedBcCount = $broadcastDevices->where('status', 'connected')->count();
                    @endphp
                    <span id="bc-devices-counter" class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-3 py-1 text-[11px] font-bold text-slate-700">
                        <span class="size-1.5 rounded-full {{ $connectedBcCount > 0 ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                        {{ $connectedBcCount }} Terhubung / {{ $broadcastDevices->count() }} Nomor
                    </span>
                    @if($canManageOwnDevices)
                        <button type="button" onclick="openAddBroadcastDeviceModal()" class="inline-flex items-center gap-1.5 rounded-xl bg-rose-600 px-3.5 py-2 text-xs font-bold text-white shadow-xs transition hover:bg-rose-500 cursor-pointer">
                            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                            + Tambah Nomor
                        </button>
                    @endif
                </div>
            </div>

            @if(empty($baileysBroadcastUrl) && $broadcastDevices->isEmpty())
                <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900">
                    @if($isSuperAdmin)
                        <strong>URL Server Baileys Broadcast belum diisi.</strong> Masukkan URL service Render Baileys Broadcast di panel <em>Konfigurasi Server Gateway</em> sebelah kanan, lalu klik <strong>+ Tambah Nomor</strong> untuk menghubungkan nomor pengirim broadcast.
                    @else
                        <strong>Server Broadcast belum dikonfigurasi oleh Superadmin.</strong> Silakan hubungi Superadmin untuk mengisi URL Server Baileys Broadcast terlebih dahulu.
                    @endif
                </div>
            @else
                <div class="mt-4 overflow-x-auto rounded-2xl border border-slate-200/80">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-slate-200 bg-slate-50/90 text-[10px] font-bold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Nomor</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Terhubung</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="broadcast-devices-tbody" class="divide-y divide-slate-100 bg-white">
                            @forelse($broadcastDevices as $device)
                                @php
                                    $isOnline = $device->isConnected();
                                    $canManageThis = $canManageOwnDevices && $device->isManageableBy(auth()->user());
                                @endphp
                                <tr id="bc-device-row-{{ $device->id }}" class="transition hover:bg-slate-50/80">
                                    <td class="px-4 py-3.5">
                                        <div class="flex items-center gap-3">
                                            <div class="flex size-9 shrink-0 items-center justify-center rounded-full {{ $isOnline ? 'bg-emerald-100 text-emerald-600' : 'bg-slate-100 text-slate-400' }}">
                                                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9 9 0 1 0-9-9c0 1.5.4 3 1.1 4.3L3 21l4.9-1.3A8.9 8.9 0 0 0 12 21z"/></svg>
                                            </div>
                                            <div class="min-w-0">
                                                <div class="font-mono text-xs font-extrabold text-slate-900">
                                                    {{ $device->phone ? ('+' . $device->phone) : '(Belum Terhubung)' }}
                                                </div>
                                                <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[11px] text-slate-500">
                                                    <span id="bc-device-label-{{ $device->id }}" class="font-semibold text-slate-600 truncate max-w-[180px]">{{ $device->label }}</span>
                                                    @if($canManageThis)
                                                        <button type="button" onclick="editBroadcastDeviceLabel({{ $device->id }}, '{{ addslashes($device->label) }}')" class="text-slate-400 hover:text-indigo-600 cursor-pointer" title="Ubah nama label">
                                                            <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z"/></svg>
                                                        </button>
                                                    @endif
                                                    @if($isManagerScope)
                                                        @if($device->kode_sosmed_norm || $device->owner)
                                                            <span class="inline-flex items-center rounded bg-indigo-50 border border-indigo-200 px-1.5 py-0.2 font-mono text-[10px] font-bold text-indigo-700">
                                                                {{ $device->kode_sosmed_norm ?: ($device->owner?->name ?? 'Admin') }}
                                                            </span>
                                                        @else
                                                            <span class="inline-flex items-center rounded bg-slate-100 border border-slate-200 px-1.5 py-0.2 text-[10px] font-semibold text-slate-500">
                                                                Global
                                                            </span>
                                                        @endif
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3.5 whitespace-nowrap">
                                        @if($isOnline)
                                            <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700">
                                                <span class="size-1.5 rounded-full bg-emerald-500"></span>
                                                Terhubung
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold text-slate-600">
                                                <span class="size-1.5 rounded-full bg-slate-400"></span>
                                                Terputus
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3.5 whitespace-nowrap text-[11px] text-slate-500">
                                        {{ $device->connected_at ? $device->connected_at->format('d M Y, H:i') : '—' }}
                                    </td>
                                    <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1.5">
                                            @if(! $isOnline && $canManageThis)
                                                <button type="button" onclick="openDeviceQrModal({{ $device->id }}, '{{ addslashes($device->label) }}')" class="inline-flex items-center gap-1 rounded-lg border border-rose-200 bg-white px-2.5 py-1 text-[11px] font-bold text-rose-600 shadow-2xs hover:bg-rose-50 transition cursor-pointer">
                                                    <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 013.75 9.375v-4.5zM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 01-1.125-1.125v-4.5zM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0113.5 9.375v-4.5z"/></svg>
                                                    Hubungkan
                                                </button>
                                            @endif
                                            <button type="button" onclick="refreshBroadcastDeviceRow({{ $device->id }})" class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer" title="Periksa Status">Cek</button>
                                            @if($canManageThis)
                                                <button type="button" onclick="resetBroadcastDevice({{ $device->id }}, '{{ addslashes($device->label) }}')" class="rounded-lg border border-amber-200 bg-amber-50 px-2 py-1 text-[11px] font-bold text-amber-700 hover:bg-amber-100 cursor-pointer" title="Putuskan / Reset Sesi">Reset</button>
                                                <button type="button" onclick="deleteBroadcastDevice({{ $device->id }}, '{{ addslashes($device->label) }}')" class="rounded-lg p-1 text-slate-400 hover:bg-rose-50 hover:text-rose-600 cursor-pointer" title="Hapus Nomor">
                                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-4 py-8 text-center text-slate-400">
                                        Belum ada nomor WhatsApp Broadcast Anda yang terdaftar. Klik <strong>+ Tambah Nomor</strong> lalu pindai QR Code untuk menghubungkan nomor Anda.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <p class="mt-2.5 text-[11px] text-slate-400">
                    Sesi tiap nomor tersimpan ke SQL DCMS. Pada server Render Free Tier (512MB RAM), disarankan menjaga maksimal 2–4 nomor aktif bersamaan dalam 1 instance.
                </p>
            @endif
        </section>
    </div>

    <!-- ========================================================================= -->
    <!-- KOLOM KANAN (5 SPAN): FORM UJI COBA & KONFIGURASI SERVER -->
    <!-- ========================================================================= -->
    <div class="space-y-6 lg:col-span-5">
        <!-- CARD 3: UJI COBA KIRIM PESAN -->
        <section class="dcms-card p-6">
            <div class="flex items-center gap-3 border-b border-slate-100 pb-4">
                <div class="flex size-10 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                </div>
                <div>
                    <h2 class="font-black text-slate-900">Uji Coba Kirim Pesan WA</h2>
                    <p class="text-xs text-slate-500">Tes kirim pesan langsung via Baileys Bot</p>
                </div>
            </div>

            <form action="{{ route('settings.watzap.test_send') }}" method="POST" class="mt-4 space-y-4">
                @csrf
                <div>
                    <label for="test_target" class="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-700">
                        Kirim Melalui Gateway
                    </label>
                    <select id="test_target" name="target" @disabled(! $canManageOwnDevices) class="dcms-input text-xs">
                        @if($isSuperAdmin)
                            <option value="default" {{ old('target', 'default') === 'default' ? 'selected' : '' }}>QR 1 — Gateway Utama (Internal &amp; Keep)</option>
                        @endif
                        @foreach($broadcastDevices as $device)
                            <option value="device:{{ $device->id }}" {{ old('target') === 'device:'.$device->id ? 'selected' : '' }}>
                                Broadcast: {{ $device->label }} ({{ $device->phone ? '+'.$device->phone : 'Offline' }})
                            </option>
                        @endforeach
                        @if(! $isSuperAdmin && $broadcastDevices->isEmpty())
                            <option value="" disabled selected>Belum ada nomor WA Anda yang terhubung</option>
                        @endif
                    </select>
                </div>

                <div>
                    <label for="test_phone" class="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-700">
                        Nomor WhatsApp Tujuan <span class="text-rose-500">*</span>
                    </label>
                    <input id="test_phone" 
                           name="phone" 
                           type="text" 
                           required 
                           value="{{ old('phone') }}" 
                           placeholder="08xxxxxxxxxx atau 628xxxxxxxxxx" 
                           @disabled(! $canManageOwnDevices)
                           class="dcms-input text-xs font-mono">
                    <p class="mt-1 text-[11px] text-slate-400">Masukkan nomor yang ingin menerima pesan tes.</p>
                </div>

                <div>
                    <label for="test_message" class="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-700">
                        Isi Pesan Uji Coba <span class="text-rose-500">*</span>
                    </label>
                    <textarea id="test_message" 
                              name="message" 
                              rows="3" 
                              required 
                              @disabled(! $canManageOwnDevices)
                              placeholder="Halo! Ini adalah pesan uji coba dari One Gateway WhatsApp DCMS." 
                              class="dcms-input text-xs leading-relaxed">{{ old('message', 'Halo! Ini adalah pesan uji coba dari One Gateway WhatsApp DCMS.') }}</textarea>
                </div>

                <div class="pt-1">
                    <button type="submit" 
                            @disabled(! $canManageOwnDevices || (! $isSuperAdmin && $broadcastDevices->isEmpty()))
                            class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-slate-800 disabled:opacity-50">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                        <span>Kirim Pesan Uji Coba</span>
                    </button>
                </div>
            </form>
        </section>

        @if($isSuperAdmin)
        <!-- CARD 4: PENGATURAN SERVER BAILEYS (SUPERADMIN) -->
        <section class="dcms-card p-6">
            <div class="flex items-center gap-3 border-b border-slate-100 pb-4">
                <div class="flex size-10 items-center justify-center rounded-xl bg-slate-100 text-slate-700">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                </div>
                <div>
                    <h2 class="font-black text-slate-900">Konfigurasi Server Gateway</h2>
                    <p class="text-xs text-slate-500">Endpoint HTTP API Baileys Bot Node.js</p>
                </div>
            </div>

            <form action="{{ route('settings.watzap.update') }}" method="POST" class="mt-4 space-y-4">
                @csrf

                <div class="flex items-center justify-between rounded-xl bg-slate-50 border border-slate-200 p-3">
                    <div>
                        <p class="text-xs font-bold text-slate-800">Status Gateway Baileys</p>
                        <p class="text-[11px] text-slate-500">Aktifkan untuk One Gateway WhatsApp DCMS</p>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" name="baileys_bot_enabled" value="1" {{ old('baileys_bot_enabled', $baileysBotEnabled) ? 'checked' : '' }} @disabled(! $isSuperAdmin) class="sr-only peer">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-emerald-600"></div>
                    </label>
                </div>

                <div>
                    <label for="baileys_bot_url" class="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-700">
                        URL Server Baileys Bot <span class="text-rose-500">*</span>
                    </label>
                    <input id="baileys_bot_url" 
                           name="baileys_bot_url" 
                           type="text" 
                           value="{{ old('baileys_bot_url', $baileysBotUrl) }}" 
                           @disabled(! $isSuperAdmin) 
                           placeholder="https://dcms-baileys-bot.onrender.com atau http://127.0.0.1:3000" 
                           class="dcms-input font-mono text-xs">
                    <p class="mt-1 text-[11px] text-slate-400">Endpoint API bot tempat service Baileys berjalan.</p>
                </div>

                <div>
                    <label for="baileys_bot_api_key" class="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-700">
                        X-Api-Key Baileys Bot
                    </label>
                    <input id="baileys_bot_api_key" 
                           name="baileys_bot_api_key" 
                           type="text" 
                           value="{{ old('baileys_bot_api_key', $baileysBotApiKey) }}" 
                           @disabled(! $isSuperAdmin) 
                           placeholder="dcms-secret-baileys-key" 
                           class="dcms-input font-mono text-xs">
                    <p class="mt-1 text-[11px] text-slate-400">Kunci otentikasi header X-Api-Key bot.</p>
                </div>

                <hr class="border-slate-200 my-2">

                <div class="flex items-center justify-between rounded-xl bg-slate-50 border border-slate-200 p-3">
                    <div>
                        <p class="text-xs font-bold text-slate-800">Gateway Baileys Broadcast (QR ke-2)</p>
                        <p class="text-[11px] text-slate-500">Aktifkan bot terpisah untuk WA Broadcast Outbound</p>
                    </div>
                    <input type="hidden" name="baileys_broadcast_enabled" value="0">
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" name="baileys_broadcast_enabled" value="1" {{ old('baileys_broadcast_enabled', $baileysBroadcastEnabled) ? 'checked' : '' }} @disabled(! $isSuperAdmin) class="sr-only peer">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-emerald-600"></div>
                    </label>
                </div>

                <div>
                    <label for="baileys_broadcast_url" class="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-700">
                        URL Server Baileys Broadcast
                    </label>
                    <input id="baileys_broadcast_url"
                           name="baileys_broadcast_url"
                           type="text"
                           value="{{ old('baileys_broadcast_url', $baileysBroadcastUrl) }}"
                           @disabled(! $isSuperAdmin)
                           placeholder="https://dcms-baileys-broadcast.onrender.com"
                           class="dcms-input font-mono text-xs">
                    <p class="mt-1 text-[11px] text-slate-400">URL service Render ke-2 khusus broadcast outbound.</p>
                </div>

                <div>
                    <label for="baileys_broadcast_api_key" class="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-700">
                        X-Api-Key Baileys Broadcast
                    </label>
                    <input id="baileys_broadcast_api_key"
                           name="baileys_broadcast_api_key"
                           type="text"
                           value="{{ old('baileys_broadcast_api_key', $baileysBroadcastApiKey) }}"
                           @disabled(! $isSuperAdmin)
                           placeholder="dcms2026"
                           class="dcms-input font-mono text-xs">
                    <p class="mt-1 text-[11px] text-slate-400">Harus sama dengan DCMS_API_KEY di service Render ke-2.</p>
                </div>

                @if($isSuperAdmin)
                <div class="pt-2">
                    <button type="submit" class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-500">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        <span>Simpan Konfigurasi</span>
                    </button>
                </div>
                @endif
            </form>
        </section>
        @endif

        <!-- CARD 5: INFORMASI INTEGRASI -->
        <section class="rounded-2xl border border-slate-200 bg-slate-50 p-5 text-slate-700">
            <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-800 mb-3 flex items-center gap-2">
                <svg class="size-4 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                Arsitektur One Gateway WhatsApp
            </h4>
            <div class="space-y-2 text-xs leading-relaxed text-slate-600 font-medium">
                <div class="flex items-start gap-2">
                    <span class="text-emerald-600 font-bold">✓</span>
                    <span><strong>WA Broadcast (Outreach):</strong> Otomatis mengirim pesan promosi & edukasi menggunakan nomor Baileys bot tanpa batas third-party.</span>
                </div>
                <div class="flex items-start gap-2">
                    <span class="text-emerald-600 font-bold">✓</span>
                    <span><strong>Inbox Follow-Up Chat:</strong> Mengirim & menerima chat dua arah langsung dengan pelanggan & tim FU.</span>
                </div>
                <div class="flex items-start gap-2">
                    <span class="text-emerald-600 font-bold">✓</span>
                    <span><strong>Reaksi Jempol Tim FU:</strong> Mendeteksi balasan "ya" dan memberi reaksi 👍 secara otomatis.</span>
                </div>
                <div class="flex items-start gap-2">
                    <span class="text-emerald-600 font-bold">✓</span>
                    <span><strong>Anti-Logout Session:</strong> Data sesi disimpan otomatis ke database MySQL DCMS, sehingga aman saat restart service.</span>
                </div>
            </div>
        </section>
    </div>
</div>

<script>
let pollingTimer = null;
let primaryOnlineState = {{ !empty($baileysStatus['online']) ? 'true' : 'false' }};
let broadcastOnlineState = {{ !empty($baileysBroadcastStatus['online']) ? 'true' : 'false' }};

function scheduleNextPolling() {
    if (pollingTimer) clearTimeout(pollingTimer);
    const hasPrimaryCard = !!document.getElementById('qr-image');
    const hasBroadcastCard = !!document.getElementById('broadcast-qr-image');
    if (!hasPrimaryCard && !hasBroadcastCard) return;

    const allConnected = (!hasPrimaryCard || primaryOnlineState) && (!hasBroadcastCard || broadcastOnlineState);
    const intervalMs = allConnected ? 30000 : 5000;
    pollingTimer = setTimeout(async () => {
        if (document.visibilityState === 'visible') {
            if (hasPrimaryCard) {
                await checkStatusBaileys(false, 'default');
            }
            if (hasBroadcastCard) {
                await checkStatusBaileys(false, 'broadcast');
            }
        }
        scheduleNextPolling();
    }, intervalMs);
}

async function checkStatusBaileys(isManual = false, target = 'default') {
    const isBroadcast = target === 'broadcast';
    const prefix = isBroadcast ? 'broadcast-' : '';
    const refreshIcon = !isBroadcast ? document.getElementById('refresh-icon') : null;
    const refreshText = document.getElementById(prefix + 'refresh-text');

    if (isManual && refreshIcon) {
        refreshIcon.classList.add('animate-spin');
    }
    if (isManual && refreshText) {
        refreshText.textContent = 'Memeriksa...';
    }

    try {
        const res = await fetch(`{{ route('settings.watzap.check_baileys') }}?target=${encodeURIComponent(target)}`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            }
        });

        if (!res.ok) throw new Error('Network response not ok');
        const data = await res.json();

        const infoPhone = document.getElementById(prefix + 'info-phone');
        const infoName = document.getElementById(prefix + 'info-name');
        const infoState = document.getElementById(prefix + 'info-state');
        const badgeStatusContainer = document.getElementById(prefix + 'badge-status-container');
        const viewConnected = document.getElementById(prefix + 'view-connected');
        const viewWaitingQr = document.getElementById(prefix + 'view-waiting-qr');
        const qrImage = document.getElementById(prefix + 'qr-image');
        const qrLoadingSpinner = document.getElementById(prefix + 'qr-loading-spinner');
        const qrBadgeIndicator = document.getElementById(prefix + 'qr-badge-indicator');
        const qrBadgeText = document.getElementById(prefix + 'qr-badge-text');

        if (infoPhone && data.phone) infoPhone.textContent = data.phone;
        if (infoName && data.name) infoName.textContent = data.name;
        if (infoState && data.status) infoState.textContent = data.status;

        if (isBroadcast) {
            broadcastOnlineState = Boolean(data.success);
        } else {
            primaryOnlineState = Boolean(data.success);
        }

        if (data.success) {
            if (badgeStatusContainer) {
                badgeStatusContainer.innerHTML = `
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-700 border border-emerald-200">
                        <span class="size-2 rounded-full bg-emerald-500 animate-pulse"></span>
                        Terhubung (Online)
                    </span>
                `;
            }
            if (viewConnected) viewConnected.classList.remove('hidden');
            if (viewWaitingQr) viewWaitingQr.classList.add('hidden');
            if (qrBadgeIndicator) {
                qrBadgeIndicator.className = 'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-bold bg-emerald-50 text-emerald-700';
            }
            if (qrBadgeText) qrBadgeText.textContent = 'Sesi Terhubung';
        } else {
            if (badgeStatusContainer) {
                badgeStatusContainer.innerHTML = `
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-rose-50 px-3 py-1 text-xs font-bold text-rose-700 border border-rose-200">
                        <span class="size-2 rounded-full bg-rose-500"></span>
                        Belum Terhubung
                    </span>
                `;
            }
            if (viewConnected) viewConnected.classList.add('hidden');
            if (viewWaitingQr) viewWaitingQr.classList.remove('hidden');

            if (data.hasQR && data.qr) {
                if (qrImage) {
                    qrImage.src = data.qr;
                    qrImage.classList.remove('invisible');
                }
                if (qrLoadingSpinner) qrLoadingSpinner.classList.add('hidden');
                if (qrBadgeText) qrBadgeText.textContent = isBroadcast ? 'Silakan Scan QR Broadcast' : 'Silakan Scan QR';
            } else {
                if (qrLoadingSpinner) qrLoadingSpinner.classList.remove('hidden');
                if (qrBadgeText) qrBadgeText.textContent = isBroadcast ? 'Menyiapkan QR Broadcast...' : 'Menyiapkan QR...';
            }
        }
    } catch (e) {
        console.warn('Gagal cek status Baileys:', e);
    } finally {
        if (isManual && refreshIcon) {
            refreshIcon.classList.remove('animate-spin');
        }
        if (isManual && refreshText) {
            refreshText.textContent = isBroadcast ? 'Cek' : 'Periksa Status';
        }
    }
}

let isResetting = false;
async function resetBaileysSession(target = 'default') {
    if (isResetting) return;
    const isBroadcast = target === 'broadcast';
    const prefix = isBroadcast ? 'broadcast-' : '';
    const label = isBroadcast ? 'WhatsApp Broadcast Outbound' : 'WhatsApp Gateway Utama';

    const konfirmasi = await dcmsConfirm({
        title: `Reset Sesi ${label}?`,
        message: "Gunakan fitur ini jika nomor WhatsApp sebelumnya terkena suspend/banned atau Anda ingin menghubungkan nomor ponsel baru.\n\nFolder autentikasi lama di server Baileys akan dihapus dan server akan segera membuat QR Code baru.",
        confirmText: 'Ya, Reset Sesi',
        type: 'warning'
    });
    if (!konfirmasi) return;

    isResetting = true;
    const btnReset = document.getElementById(prefix + 'btn-reset-session');
    const resetText = document.getElementById(prefix + 'reset-text');
    const resetIcon = !isBroadcast ? document.getElementById('reset-icon') : null;
    const qrLoadingSpinner = document.getElementById(prefix + 'qr-loading-spinner');
    const qrBadgeText = document.getElementById(prefix + 'qr-badge-text');

    if (btnReset) btnReset.disabled = true;
    if (resetText) resetText.textContent = 'Mereset Sesi...';
    if (resetIcon) resetIcon.classList.add('animate-spin');
    if (qrLoadingSpinner) qrLoadingSpinner.classList.remove('hidden');
    if (qrBadgeText) qrBadgeText.textContent = 'Mereset Sesi...';

    try {
        const res = await fetch(`{{ route('settings.watzap.reset_baileys') }}?target=${encodeURIComponent(target)}`, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}'
            }
        });
        const contentType = res.headers.get('content-type') || '';
        if (!contentType.includes('application/json')) {
            throw new Error(`Respons server bukan JSON (HTTP ${res.status}). Sesi login/CSRF mungkin kedaluwarsa — silakan refresh halaman lalu coba lagi.`);
        }
        const data = await res.json();

        if (isBroadcast) {
            broadcastOnlineState = Boolean(data.success);
        } else {
            primaryOnlineState = Boolean(data.success);
        }

        if (data.success) {
            dcmsAlert(data.message || 'Sesi WhatsApp berhasil direset! Tunggu beberapa detik, QR Code baru sedang dimuat.', { title: 'Sesi Direset', type: 'success' });
            let retries = 0;
            const fastInterval = setInterval(async () => {
                retries++;
                await checkStatusBaileys(true, target);
                const qrImage = document.getElementById(prefix + 'qr-image');
                if ((qrImage && !qrImage.classList.contains('invisible')) || retries >= 15) {
                    clearInterval(fastInterval);
                }
            }, 2000);
        } else {
            dcmsAlert('Gagal mereset sesi: ' + (data.message || 'Terjadi kesalahan sistem.'), { title: 'Reset Sesi Gagal', type: 'danger' });
        }
    } catch (err) {
        dcmsAlert('Gagal terhubung ke server DCMS untuk mereset sesi: ' + err.message, { title: 'Koneksi Bermasalah', type: 'danger' });
    } finally {
        isResetting = false;
        if (btnReset) btnReset.disabled = false;
        if (resetText) resetText.textContent = isBroadcast ? 'Reset Sesi & Generate QR Broadcast' : 'Reset Sesi / Scan Nomor Baru';
        if (resetIcon) resetIcon.classList.remove('animate-spin');
        checkStatusBaileys(true, target);
    }
}

// Auto-polling adaptif (5 detik saat menunggu QR, 30 detik saat sudah terhubung)
document.addEventListener('DOMContentLoaded', () => {
    scheduleNextPolling();
});

// Refresh saat tab browser kembali aktif
document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') {
        if (document.getElementById('qr-image')) {
            checkStatusBaileys(true, 'default');
        }
        if (activeDeviceModalId) {
            pollActiveDeviceQr();
        }
    }
});

// =========================================================================
// MULTI-SESI NOMOR BROADCAST (ALA WATZAP)
// =========================================================================
let activeDeviceModalId = null;
let deviceQrPollTimer = null;

function openAddBroadcastDeviceModal() {
    const modal = document.getElementById('add-device-modal');
    if (!modal) return;
    const labelEl = document.getElementById('add-device-label');
    if (labelEl) labelEl.value = '';
    const serverEl = document.getElementById('add-device-server-url');
    if (serverEl) serverEl.value = '';
    const ownerEl = document.getElementById('add-device-owner-id');
    if (ownerEl) ownerEl.value = '';
    modal.style.display = 'flex';
    modal.classList.remove('hidden');
    setTimeout(() => labelEl?.focus(), 80);
}

function closeAddBroadcastDeviceModal() {
    const modal = document.getElementById('add-device-modal');
    if (modal) {
        modal.style.display = 'none';
        modal.classList.add('hidden');
    }
}

async function submitAddBroadcastDevice(e) {
    e.preventDefault();
    const label = (document.getElementById('add-device-label')?.value || '').trim();
    const serverUrl = (document.getElementById('add-device-server-url')?.value || '').trim();
    const ownerUserId = (document.getElementById('add-device-owner-id')?.value || '').trim();
    const btn = document.getElementById('add-device-submit-btn');
    if (!label) {
        dcmsAlert('Masukkan nama label nomor broadcast terlebih dahulu.', { type: 'warning' });
        return;
    }

    if (btn) { btn.disabled = true; btn.textContent = 'Menyimpan...'; }
    try {
        const res = await fetch("{{ route('settings.watzap.devices.store') }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({
                label,
                server_url: serverUrl || null,
                owner_user_id: ownerUserId ? parseInt(ownerUserId, 10) : null
            })
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Gagal menambah nomor broadcast.');
        }

        closeAddBroadcastDeviceModal();
        const dev = data.device;
        openDeviceQrModal(dev.id, dev.label, true);
    } catch (err) {
        dcmsAlert(err.message, { title: 'Gagal Menambah Nomor', type: 'danger' });
    } finally {
        if (btn) { btn.disabled = false; btn.textContent = 'Simpan & Scan QR'; }
    }
}

function openDeviceQrModal(deviceId, label, reloadOnClose = false) {
    activeDeviceModalId = deviceId;
    const modal = document.getElementById('device-qr-modal');
    if (!modal) return;

    modal.dataset.reloadOnClose = reloadOnClose ? '1' : '0';
    document.getElementById('dqr-title').textContent = `Hubungkan: ${label}`;
    document.getElementById('dqr-spinner').classList.remove('hidden');
    document.getElementById('dqr-image').classList.add('invisible');
    document.getElementById('dqr-connected-box').classList.add('hidden');
    document.getElementById('dqr-waiting-box').classList.remove('hidden');
    document.getElementById('dqr-pair-result').classList.add('hidden');
    document.getElementById('dqr-status-text').textContent = 'Memulai sesi WhatsApp & menyiapkan QR Code...';

    modal.style.display = 'flex';
    modal.classList.remove('hidden');
    pollActiveDeviceQr(true);
}

function closeDeviceQrModal() {
    const modal = document.getElementById('device-qr-modal');
    const shouldReload = modal?.dataset?.reloadOnClose === '1';
    activeDeviceModalId = null;
    if (deviceQrPollTimer) {
        clearTimeout(deviceQrPollTimer);
        deviceQrPollTimer = null;
    }
    if (modal) {
        modal.style.display = 'none';
        modal.classList.add('hidden');
    }
    if (shouldReload) {
        window.location.reload();
    }
}

async function pollActiveDeviceQr(initSocket = false) {
    if (!activeDeviceModalId) return;
    const targetId = activeDeviceModalId;
    try {
        const url = `{{ url('/settings/watzap/devices') }}/${encodeURIComponent(targetId)}/check` + (initSocket ? '?init=1' : '');
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            }
        });
        const data = await res.json();
        const dev = data.device || {};

        if (dev.online) {
            document.getElementById('dqr-waiting-box').classList.add('hidden');
            document.getElementById('dqr-connected-box').classList.remove('hidden');
            document.getElementById('dqr-connected-phone').textContent = dev.phone ? ('+' + dev.phone) : 'Terhubung';
            const modal = document.getElementById('device-qr-modal');
            if (modal) modal.dataset.reloadOnClose = '1';
            setTimeout(() => {
                if (activeDeviceModalId === targetId) closeDeviceQrModal();
            }, 1400);
            return;
        }

        if (dev.hasQR && dev.qr) {
            const img = document.getElementById('dqr-image');
            img.src = dev.qr;
            img.classList.remove('invisible');
            document.getElementById('dqr-spinner').classList.add('hidden');
            document.getElementById('dqr-status-text').textContent = 'Scan QR Code dengan WhatsApp > Perangkat Tertaut';
        } else {
            document.getElementById('dqr-spinner').classList.remove('hidden');
            document.getElementById('dqr-status-text').textContent = 'Menyiapkan QR Code (tunggu beberapa detik)...';
        }
    } catch (e) {
        console.warn('Device QR check error:', e);
    }

    if (activeDeviceModalId === targetId) {
        deviceQrPollTimer = setTimeout(() => pollActiveDeviceQr(false), 2500);
    }
}

async function requestDevicePairingCode() {
    if (!activeDeviceModalId) return;
    const phone = (document.getElementById('dqr-pair-phone')?.value || '').trim();
    const resBox = document.getElementById('dqr-pair-result');
    if (!phone || phone.length < 9) {
        dcmsAlert('Masukkan nomor HP WhatsApp (contoh: 62812xxxx).', { type: 'warning' });
        return;
    }
    resBox.classList.remove('hidden');
    resBox.textContent = 'Meminta kode pairing...';
    try {
        const res = await fetch(`{{ url('/settings/watzap/devices') }}/${encodeURIComponent(activeDeviceModalId)}/pair`, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({ phone })
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Gagal meminta kode pairing.');
        }
        resBox.innerHTML = `<span class="text-xs text-slate-500 block">Masukkan kode di WA &gt; Perangkat Tertaut &gt; Tautkan dengan No HP:</span><span class="text-xl font-black tracking-widest text-emerald-700 font-mono">${data.pairingCode}</span>`;
    } catch (err) {
        resBox.innerHTML = `<span class="text-xs font-bold text-rose-600">${err.message}</span>`;
    }
}

async function refreshBroadcastDeviceRow(deviceId) {
    try {
        const res = await fetch(`{{ url('/settings/watzap/devices') }}/${encodeURIComponent(deviceId)}/check?init=1`, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            }
        });
        if (res.ok) {
            window.location.reload();
        }
    } catch (e) {
        console.warn(e);
    }
}

function editBroadcastDeviceLabel(deviceId, currentLabel) {
    const modal = document.getElementById('edit-device-label-modal');
    const idInput = document.getElementById('edit-device-id');
    const labelInput = document.getElementById('edit-device-label-input');
    if (!modal || !idInput || !labelInput) return;

    idInput.value = deviceId;
    labelInput.value = currentLabel || '';
    modal.classList.remove('hidden');
    modal.style.display = 'flex';
    setTimeout(() => labelInput.focus(), 50);
}

function closeEditBroadcastDeviceModal() {
    const modal = document.getElementById('edit-device-label-modal');
    if (!modal) return;
    modal.classList.add('hidden');
    modal.style.display = 'none';
}

async function submitEditBroadcastDeviceLabel(event) {
    event.preventDefault();
    const deviceId = document.getElementById('edit-device-id')?.value;
    const nextLabel = (document.getElementById('edit-device-label-input')?.value || '').trim();
    if (!deviceId || nextLabel === '') return;

    const btn = document.getElementById('edit-device-submit-btn');
    if (btn) btn.disabled = true;

    try {
        const res = await fetch(`{{ url('/settings/watzap/devices') }}/${encodeURIComponent(deviceId)}`, {
            method: 'PATCH',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({ label: nextLabel })
        });
        const data = await res.json();
        if (data.success) {
            const labelEl = document.getElementById(`bc-device-label-${deviceId}`);
            if (labelEl) labelEl.textContent = data.device.label;
            closeEditBroadcastDeviceModal();
        } else {
            dcmsAlert(data.message || 'Gagal memperbarui label.', { type: 'danger' });
        }
    } catch (err) {
        dcmsAlert('Gagal memperbarui label: ' + err.message, { type: 'danger' });
    } finally {
        if (btn) btn.disabled = false;
    }
}

async function resetBroadcastDevice(deviceId, label) {
    const ok = await dcmsConfirm({
        title: `Reset Sesi "${label}"?`,
        message: 'Sesi WhatsApp nomor ini akan diputuskan dan QR Code baru akan dibuat untuk login ulang / ganti nomor.',
        confirmText: 'Ya, Reset Sesi',
        type: 'warning'
    });
    if (!ok) return;

    try {
        const res = await fetch(`{{ url('/settings/watzap/devices') }}/${encodeURIComponent(deviceId)}/reset`, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            }
        });
        const data = await res.json();
        if (!res.ok || !data.success) throw new Error(data.message || 'Gagal mereset sesi.');
        openDeviceQrModal(deviceId, label, true);
    } catch (err) {
        dcmsAlert(err.message, { title: 'Gagal Reset Sesi', type: 'danger' });
    }
}

async function deleteBroadcastDevice(deviceId, label) {
    const ok = await dcmsConfirm({
        title: `Hapus Nomor "${label}"?`,
        message: 'Nomor ini akan diputuskan dari server Baileys dan dihapus dari daftar nomor Broadcast.',
        confirmText: 'Ya, Hapus Nomor',
        type: 'danger'
    });
    if (!ok) return;

    try {
        const res = await fetch(`{{ url('/settings/watzap/devices') }}/${encodeURIComponent(deviceId)}`, {
            method: 'DELETE',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            }
        });
        const data = await res.json();
        if (!res.ok || !data.success) throw new Error(data.message || 'Gagal menghapus nomor.');
        window.location.reload();
    } catch (err) {
        dcmsAlert(err.message, { title: 'Gagal Menghapus', type: 'danger' });
    }
}
</script>

<!-- Modal: + Tambah Nomor Broadcast (Multi-Sesi) -->
<div id="add-device-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4" style="display: none;">
    <div class="fixed inset-0 bg-slate-950/65 backdrop-blur-xs" onclick="closeAddBroadcastDeviceModal()"></div>
    <form onsubmit="submitAddBroadcastDevice(event)" class="relative z-10 w-full max-w-md rounded-3xl bg-white p-6 shadow-2xl border border-slate-100 space-y-4">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <div>
                <h3 class="text-base font-black text-slate-900">+ Tambah Nomor Broadcast</h3>
                <p class="text-xs text-slate-500">Buat sesi WhatsApp baru tanpa deploy server ulang</p>
            </div>
            <button type="button" onclick="closeAddBroadcastDeviceModal()" class="rounded-xl p-1.5 text-slate-400 hover:bg-slate-100">&times;</button>
        </div>
        <div>
            <label for="add-device-label" class="block text-xs font-bold text-slate-700 mb-1">Nama / Label Nomor <span class="text-rose-500">*</span></label>
            <input type="text" id="add-device-label" required maxlength="100" placeholder="Contoh: {{ $userKodeSosmed ? 'WA ' . $userKodeSosmed : 'Promo Sosmed 2 / Admin BJM' }}" class="dcms-input text-xs">
        </div>
        @if($isManagerScope && isset($adminUsers) && $adminUsers->isNotEmpty())
        <div>
            <label for="add-device-owner-id" class="block text-xs font-bold text-slate-700 mb-1">Pemilik Nomor <span class="font-normal text-slate-400">(opsional — kosongkan untuk Global)</span></label>
            <select id="add-device-owner-id" class="dcms-input text-xs font-semibold">
                <option value="">Global / Shared (Semua Admin)</option>
                @foreach($adminUsers as $adm)
                    <option value="{{ $adm->id }}">
                        {{ $adm->kode_sosmed_norm ? $adm->kode_sosmed_norm . ' — ' : '' }}{{ $adm->name }} ({{ $adm->username ?: $adm->role }})
                    </option>
                @endforeach
            </select>
        </div>
        @endif
        @if($isSuperAdmin)
        <div>
            <label for="add-device-server-url" class="block text-xs font-bold text-slate-700 mb-1">Server Baileys URL <span class="font-normal text-slate-400">(opsional — kosongkan untuk pakai server default)</span></label>
            <input type="url" id="add-device-server-url" maxlength="255" placeholder="{{ $baileysBroadcastUrl ?: 'https://...' }}" class="dcms-input text-xs font-mono">
            <p class="mt-1 text-[10px] text-slate-400">Secara default berjalan sebagai sesi terpisah di server Render Broadcast utama.</p>
        </div>
        @endif
        <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
            <button type="button" onclick="closeAddBroadcastDeviceModal()" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50">Batal</button>
            <button type="submit" id="add-device-submit-btn" class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-rose-500">Simpan &amp; Scan QR</button>
        </div>
    </form>
</div>

<!-- Modal: Ubah Label Nomor Broadcast -->
<div id="edit-device-label-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4" style="display: none;">
    <div class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs" onclick="closeEditBroadcastDeviceModal()"></div>
    <form onsubmit="submitEditBroadcastDeviceLabel(event)" class="relative z-10 w-full max-w-sm rounded-2xl bg-white p-5 shadow-2xl border border-slate-100 space-y-4">
        <input type="hidden" id="edit-device-id" value="">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <div>
                <h3 class="text-sm font-black text-slate-900">Ubah Nama / Label Nomor</h3>
                <p class="text-[11px] text-slate-500">Perbarui label identitas nomor pengirim broadcast</p>
            </div>
            <button type="button" onclick="closeEditBroadcastDeviceModal()" class="rounded-xl p-1.5 text-slate-400 hover:bg-slate-100">&times;</button>
        </div>
        <div>
            <label for="edit-device-label-input" class="block text-xs font-bold text-slate-700 mb-1">Label Nomor <span class="text-rose-500">*</span></label>
            <input type="text" id="edit-device-label-input" required maxlength="100" class="dcms-input text-xs font-semibold" placeholder="Contoh: Promo Sosmed 2">
        </div>
        <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
            <button type="button" onclick="closeEditBroadcastDeviceModal()" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50">Batal</button>
            <button type="submit" id="edit-device-submit-btn" class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-slate-800">Simpan Label</button>
        </div>
    </form>
</div>

<!-- Modal: Scan QR Code / Pairing Code per Perangkat Broadcast -->
<div id="device-qr-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4" style="display: none;">
    <div class="fixed inset-0 bg-slate-950/70 backdrop-blur-xs" onclick="closeDeviceQrModal()"></div>
    <div class="relative z-10 w-full max-w-md rounded-3xl bg-white p-6 shadow-2xl border border-slate-100 space-y-4">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <div>
                <h3 id="dqr-title" class="text-base font-black text-slate-900">Hubungkan Nomor WhatsApp</h3>
                <p id="dqr-status-text" class="text-xs text-slate-500 mt-0.5">Menyiapkan QR Code...</p>
            </div>
            <button type="button" onclick="closeDeviceQrModal()" class="rounded-xl p-1.5 text-slate-400 hover:bg-slate-100">&times;</button>
        </div>

        <div id="dqr-connected-box" class="hidden py-6 text-center space-y-2">
            <div class="mx-auto flex size-16 items-center justify-center rounded-full bg-emerald-100 text-emerald-600">
                <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            </div>
            <h4 class="text-sm font-black text-slate-900">Nomor Berhasil Terhubung!</h4>
            <p id="dqr-connected-phone" class="font-mono text-xs font-bold text-emerald-700"></p>
        </div>

        <div id="dqr-waiting-box" class="space-y-4">
            <div class="flex flex-col items-center">
                <div class="relative flex items-center justify-center rounded-2xl border-2 border-slate-200 bg-white p-3">
                    <div id="dqr-spinner" class="absolute inset-0 flex flex-col items-center justify-center bg-white/90 rounded-2xl z-10">
                        <div class="size-7 animate-spin rounded-full border-3 border-rose-600 border-t-transparent"></div>
                        <span class="mt-2 text-[11px] font-semibold text-slate-500">Memuat QR...</span>
                    </div>
                    <img id="dqr-image" src="" alt="QR Code WhatsApp" class="size-56 rounded-lg object-contain invisible" />
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 space-y-2">
                <p class="text-[11px] font-bold text-slate-700">Atau hubungkan via Pairing Code (No. HP):</p>
                <div class="flex gap-2">
                    <input type="text" id="dqr-pair-phone" placeholder="62812xxxxxxxx" class="dcms-input py-1.5 text-xs font-mono">
                    <button type="button" onclick="requestDevicePairingCode()" class="shrink-0 rounded-xl bg-slate-900 px-3 py-1.5 text-xs font-bold text-white hover:bg-slate-800">Minta Kode</button>
                </div>
                <div id="dqr-pair-result" class="hidden rounded-lg bg-white border border-slate-200 p-2.5 text-center"></div>
            </div>
        </div>
    </div>
</div>
@endsection
