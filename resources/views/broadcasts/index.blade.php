@extends('layouts.app')
@section('title', 'Manage Broadcast')
@section('content')

<!-- Header Section (Manage Broadcast) -->
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <h1 class="text-2xl font-black text-slate-900 tracking-tight">Manage Broadcast</h1>
        <p class="mt-0.5 text-xs text-slate-500">Pantau performa pengiriman broadcast WhatsApp per batch kampanye outreach.</p>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('broadcasts.templates.index') }}" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 shadow-xs transition hover:bg-slate-50">
            <svg class="size-4 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/></svg>
            Kelola Template
        </a>

        @if($tab === 'all' && !\App\Support\DataMasker::isGuest())
            <a href="{{ route('broadcasts.download', request()->only('status')) }}" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 shadow-xs transition hover:bg-slate-50">
                <svg class="size-4 text-slate-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0 5-5m-5 5-5-5M4 21h16"/></svg>
                Download Excel (.xlsx)
            </a>
        @endif

        @if(!\App\Support\DataMasker::isGuest())
        <button type="button" onclick="openNewBroadcastModal()" class="inline-flex items-center gap-1.5 rounded-xl bg-rose-600 px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-rose-500 focus:ring-2 focus:ring-rose-500/20">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
            + New Broadcast
        </button>
        @endif
    </div>
</div>

<!-- KPI Mini Summary Cards -->
<div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
    <div class="dcms-card p-4">
        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Batch</p>
        <p class="mt-1 text-2xl font-black text-slate-900">{{ number_format($totalBatches) }}</p>
        <p class="mt-0.5 text-[10px] text-slate-400">Kampanye dijalankan</p>
    </div>
    <div class="dcms-card p-4">
        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Target</p>
        <p class="mt-1 text-2xl font-black text-slate-900">{{ number_format($totalRecipients) }}</p>
        <p class="mt-0.5 text-[10px] text-slate-400">Nomor penerima</p>
    </div>
    <div class="dcms-card p-4 border-l-4 border-l-emerald-500">
        <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Pesan Terkirim</p>
        <p class="mt-1 text-2xl font-black text-emerald-600">{{ number_format($totalSent) }}</p>
        <p class="mt-0.5 text-[10px] font-semibold text-emerald-700">{{ $avgDeliveryRate }}% dari total target</p>
    </div>
    <a href="{{ auth()->user()?->canAccessFeature('crm') ? route('crm.index', ['status' => 'READ_ALL']) : '#' }}" class="dcms-card p-4 border-l-4 border-l-sky-500 transition hover:shadow-md">
        <p class="text-[11px] font-bold uppercase tracking-wider text-sky-700">Pesan Dibaca</p>
        <p class="mt-1 text-2xl font-black text-sky-700">{{ number_format($totalRead ?? 0) }}</p>
        <p class="mt-0.5 text-[10px] font-semibold text-sky-600">{{ $readFromTotalRate ?? 0 }}% target · {{ $readFromSentRate ?? 0 }}% terkirim</p>
    </a>
    <a href="{{ auth()->user()?->canAccessFeature('crm') ? route('crm.index', ['status' => 'REPLIED']) : '#' }}" class="dcms-card p-4 border-l-4 border-l-indigo-500 transition hover:shadow-md">
        <p class="text-[11px] font-bold uppercase tracking-wider text-indigo-700">Responded</p>
        <p class="mt-1 text-2xl font-black text-indigo-700">{{ number_format($totalResponded ?? 0) }}</p>
        <p class="mt-0.5 text-[10px] font-semibold text-indigo-600">Response rate: {{ $responseRate ?? 0 }}%</p>
    </a>
    <a href="{{ auth()->user()?->canAccessFeature('crm') ? route('crm.index', ['status' => 'WIN']) : '#' }}" class="dcms-card p-4 border-l-4 border-l-purple-500 transition hover:shadow-md">
        <p class="text-[11px] font-bold uppercase tracking-wider text-purple-800">Conversion Rate</p>
        <p class="mt-1 text-2xl font-black text-purple-700">{{ $conversionRate ?? 0 }}%</p>
        <p class="mt-0.5 text-[10px] font-semibold text-emerald-700">{{ number_format($totalWin ?? 0) }} Closing WIN</p>
    </a>
</div>

<!-- Banner Status Proteksi Anti-Banned & Delay (Ringkas) -->
<div class="mb-4 flex flex-col gap-3 rounded-2xl border border-emerald-200/90 bg-emerald-50/60 px-4 py-3 shadow-2xs sm:flex-row sm:items-center sm:justify-between">
    <div class="flex items-start gap-3 sm:items-center">
        <div class="flex size-8 shrink-0 items-center justify-center rounded-xl bg-emerald-600 text-white shadow-xs">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.75c0 5.592 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.57-.598-3.75h-.152c-3.196 0-6.1-1.249-8.25-3.286zm0 13.036h.008v.008H12v-.008z"/></svg>
        </div>
        <div class="space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-black text-emerald-950">Proteksi Anti-Banned &amp; Delay</span>
                <span class="inline-flex items-center gap-1 rounded-full bg-emerald-200/70 px-2 py-0.5 text-[10px] font-bold text-emerald-900">
                    <span class="size-1.5 rounded-full bg-emerald-600"></span> Safe Mode
                </span>
            </div>
            <div class="flex flex-wrap items-center gap-1.5 text-[11px] text-emerald-900">
                <span class="rounded-md bg-white/80 px-2 py-0.5 border border-emerald-200/70">Jeda <strong>{{ $safetySettings['delay_min'] }}-{{ $safetySettings['delay_max'] }}s</strong></span>
                <span class="rounded-md bg-white/80 px-2 py-0.5 border border-emerald-200/70">Istirahat tiap <strong>{{ $safetySettings['batch_size'] }}</strong> pesan (<strong>{{ $safetySettings['batch_cooldown'] }}s</strong>)</span>
                <span class="rounded-md bg-white/80 px-2 py-0.5 border border-emerald-200/70">Spintax: <strong>{{ $safetySettings['spintax_enabled'] ? 'ON' : 'OFF' }}</strong></span>
                <span class="rounded-md bg-white/80 px-2 py-0.5 border border-emerald-200/70">Kuota 24j: <strong>{{ $cycleInfo['sent_count'] }}/{{ $cycleInfo['daily_limit'] }}</strong> @if(($cycleInfo['device_count'] ?? 1) > 1)<span class="text-emerald-700 font-semibold">({{ $cycleInfo['device_count'] }} nomor × {{ $cycleInfo['per_device_limit'] }})</span>@else<span class="text-emerald-700 font-semibold">({{ $safetySettings['daily_limit'] }}/nomor)</span>@endif</span>
                @if($cycleInfo['is_active'])
                    <span class="inline-flex items-center gap-1 rounded-md border border-emerald-300 bg-emerald-100/90 px-2 py-0.5 font-semibold text-emerald-950">
                        <svg class="size-3 text-emerald-700 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        Reset: <span id="cycle-countdown-timer" data-reset-ts="{{ $cycleInfo['reset_at']?->timestamp ?? 0 }}">{{ $cycleInfo['remaining_text'] }}</span> ({{ $cycleInfo['reset_time_formatted'] }})
                    </span>
                @else
                    <span class="rounded-md bg-white/80 px-2 py-0.5 border border-emerald-200/70 text-emerald-800">Reset otomatis: 24 jam sejak broadcast ke-1</span>
                @endif
            </div>
        </div>
    </div>
    @if(!\App\Support\DataMasker::isGuest())
    <button type="button" onclick="openAntiBlockSettingsModal()" class="inline-flex shrink-0 items-center gap-1.5 rounded-xl border border-emerald-300 bg-white px-3.5 py-2 text-xs font-bold text-emerald-800 shadow-2xs transition hover:bg-emerald-50 hover:border-emerald-400 self-start sm:self-center">
        <svg class="size-3.5 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75"/></svg>
        <span>Atur Delay &amp; Proteksi</span>
    </button>
    @endif
</div>

<!-- Tabs & Filter Bar (1 Baris Rapi) -->
<div class="dcms-card mb-4 p-3">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <!-- Tab Switcher -->
        <div class="inline-flex w-fit items-center rounded-xl bg-slate-100 p-1 text-xs font-bold text-slate-600 shrink-0">
            <a href="{{ route('broadcasts.index', ['tab' => 'batches']) }}" class="flex items-center gap-1.5 rounded-lg px-3 py-1.5 transition {{ $tab !== 'all' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-900' }}">
                <svg class="size-4 {{ $tab !== 'all' ? 'text-purple-600' : 'text-slate-400' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/></svg>
                Laporan Per Batch
                <span class="rounded-full bg-slate-100 px-1.5 py-0.2 text-[10px] font-semibold text-slate-600">{{ $batches->total() }}</span>
            </a>
            <a href="{{ route('broadcasts.index', ['tab' => 'all']) }}" class="flex items-center gap-1.5 rounded-lg px-3 py-1.5 transition {{ $tab === 'all' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-900' }}">
                <svg class="size-4 {{ $tab === 'all' ? 'text-brand-600' : 'text-slate-400' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"/></svg>
                Semua Detail Pesan
                <span class="rounded-full bg-slate-100 px-1.5 py-0.2 text-[10px] font-semibold text-slate-600">{{ $reports->total() }}</span>
            </a>
        </div>

        <!-- Search & Filter Controls -->
        <form method="GET" action="{{ route('broadcasts.index') }}" class="flex flex-col gap-2 sm:flex-row sm:items-center sm:flex-nowrap">
            <input type="hidden" name="tab" value="{{ $tab }}">
            
            <div class="relative w-full sm:w-56">
                <input type="text" name="search" value="{{ request('search') }}" autocomplete="off" aria-autocomplete="none" data-1p-ignore="true" data-bwignore="true" autocorrect="off" autocapitalize="off" spellcheck="false" data-lpignore="true" data-form-type="other" readonly onfocus="this.removeAttribute('readonly')" placeholder="Cari judul atau pesan..." class="dcms-input py-2 pl-9 pr-3 text-xs w-full">
                <svg class="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/></svg>
            </div>

            <div class="w-full sm:w-44 shrink-0">
                <select name="status" onchange="this.form.submit()" class="dcms-input py-2 text-xs font-medium w-full">
                    <option value="">Semua Status</option>
                    @if($tab !== 'all')
                        <option value="completed" @selected(request('status') === 'completed')>Completed</option>
                        <option value="paused" @selected(request('status') === 'paused')>Dijeda (Paused)</option>
                        <option value="failed" @selected(request('status') === 'failed')>Failed</option>
                        <option value="processing" @selected(request('status') === 'processing')>Processing</option>
                    @else
                        <option value="sent" @selected(request('status') === 'sent')>Terkirim (Sent)</option>
                        <option value="failed" @selected(request('status') === 'failed')>Gagal (Failed)</option>
                        <option value="queued" @selected(request('status') === 'queued')>Queued</option>
                    @endif
                </select>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <button type="submit" class="dcms-primary-button px-4 py-2 text-xs font-bold shrink-0">Filter</button>
                @if(request()->hasAny(['search', 'status']))
                    <a href="{{ route('broadcasts.index', ['tab' => $tab]) }}" class="rounded-xl border border-slate-200 bg-white px-2.5 py-2 text-xs font-medium text-slate-600 hover:bg-slate-50 shrink-0">Reset</a>
                @endif
            </div>
        </form>
    </div>
</div>

@if($tab !== 'all')
    <!-- TAB 1: REPORT PER BATCH (MANAGE BROADCAST - EXACT SCREENSHOT STYLE) -->
    <section class="dcms-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] text-left text-sm">
                <thead class="border-b border-slate-200 bg-slate-50/90 text-xs font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-5 py-3.5">
                            <span>Broadcast Title</span>
                        </th>
                        <th class="px-4 py-3.5 text-center">Sent / Recipient</th>
                        <th class="px-4 py-3.5 text-center">Delivery Rate</th>
                        <th class="px-4 py-3.5 text-center">Dibaca</th>
                        <th class="px-4 py-3.5 text-center">Responded</th>
                        <th class="px-4 py-3.5 text-center">Conversion Rate</th>
                        <th class="px-4 py-3.5">Send At</th>
                        <th class="px-4 py-3.5 text-center">Status</th>
                        <th class="px-4 py-3.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @forelse($batches as $batch)
                    @php
                        $rate = (float) $batch->delivery_rate;
                        $rateColor = $rate >= 80 ? 'text-emerald-700 bg-emerald-50 border-emerald-200' : ($rate >= 50 ? 'text-amber-700 bg-amber-50 border-amber-200' : 'text-rose-700 bg-rose-50 border-rose-200');
                    @endphp
                    <tr class="transition hover:bg-slate-50/80">
                        <td class="px-5 py-4">
                            <div class="flex items-start gap-3">
                                @if($batch->image_url)
                                    <a href="{{ route('broadcasts.batches.show', $batch) }}" onclick="return handleBatchClick(event, {{ $batch->id }})" class="group shrink-0 overflow-hidden rounded-lg border border-slate-200 bg-white p-0.5 hover:border-purple-500 transition w-10 h-10 text-center shadow-2xs" title="Lihat detail campaign & lampiran">
                                        <img src="{{ $batch->image_url }}" alt="Flyer" class="h-full w-full rounded object-cover">
                                    </a>
                                @endif
                                <div>
                                    <a href="{{ route('broadcasts.batches.show', $batch) }}" 
                                       onclick="return handleBatchClick(event, {{ $batch->id }})" 
                                       class="text-left font-bold text-purple-700 hover:text-purple-900 hover:underline text-sm uppercase tracking-wide cursor-pointer inline-flex items-center gap-1 transition"
                                       title="Buka Data Campaign">
                                        <span>{{ $batch->title }}</span>
                                        <svg class="size-3 text-purple-400 group-hover:text-purple-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>
                                    </a>
                                    <p class="mt-0.5 max-w-md line-clamp-1 text-xs text-slate-500 cursor-pointer" onclick="handleBatchClick(event, {{ $batch->id }})" title="Klik untuk membaca pesan lengkap">{{ Str::limit($batch->message, 80) }}</p>
                                    @if(auth()->check() && auth()->user()->isManager() && $batch->user)
                                        <span class="mt-1 inline-flex items-center rounded bg-indigo-50 border border-indigo-200 px-1.5 py-0.2 font-mono text-[10px] font-bold text-indigo-700">
                                            {{ $batch->user->kode_sosmed_norm ?: $batch->user->name }}
                                        </span>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-4 text-center whitespace-nowrap">
                            <span class="font-bold text-slate-800 text-sm">{{ $batch->total_sent }}</span>
                            <span class="text-slate-400 font-medium text-xs">/ {{ $batch->total_recipients }}</span>
                            @if($batch->total_failed > 0)
                                <div class="text-[10px] text-rose-500 font-medium mt-0.5">({{ $batch->total_failed }} gagal)</div>
                            @endif
                        </td>
                        <td class="px-4 py-4 text-center whitespace-nowrap">
                            <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-bold {{ $rateColor }}">
                                {{ $batch->delivery_rate }}%
                            </span>
                        </td>
                        @php
                            $bm = $batchConversionMetrics[$batch->id] ?? ['crm_total' => 0, 'delivered' => 0, 'read' => 0, 'responded' => 0, 'win' => 0];
                            $bTargetDenom = (int) $batch->total_recipients > 0 ? (int) $batch->total_recipients : (int) $bm['crm_total'];
                            $bDenom = (int) $batch->total_sent > 0 ? (int) $batch->total_sent : (int) $bm['crm_total'];
                            $bReadTotalRate = $bTargetDenom > 0 ? round(($bm['read'] / $bTargetDenom) * 100, 1) : 0;
                            $bReadSentRate = $bDenom > 0 ? round(($bm['read'] / $bDenom) * 100, 1) : 0;
                            $bRespRate = $bDenom > 0 ? round(($bm['responded'] / $bDenom) * 100, 1) : 0;
                            $bConvRate = $bDenom > 0 ? round(($bm['win'] / $bDenom) * 100, 1) : 0;
                        @endphp
                        <td class="px-4 py-4 text-center whitespace-nowrap">
                            @if($bm['read'] > 0)
                                <a href="{{ route('crm.index', ['campaign' => $batch->title, 'status' => 'READ_ALL']) }}" class="inline-flex flex-col items-center rounded-xl border border-sky-200 bg-sky-50 px-2.5 py-1 text-xs font-bold text-sky-700 hover:bg-sky-100">
                                    <span>{{ $bm['read'] }} <span class="text-[10px] font-semibold text-sky-600">({{ $bReadTotalRate }}% target)</span></span>
                                    <span class="text-[10px] font-medium text-sky-500">{{ $bReadSentRate }}% dari terkirim</span>
                                </a>
                            @else
                                <span class="text-xs text-slate-400">0 (0%)</span>
                            @endif
                        </td>
                        <td class="px-4 py-4 text-center whitespace-nowrap">
                            @if($bm['responded'] > 0)
                                <a href="{{ route('crm.index', ['campaign' => $batch->title, 'status' => 'REPLIED']) }}" class="inline-flex items-center gap-1 rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-0.5 text-xs font-bold text-indigo-700 hover:bg-indigo-100">
                                    {{ $bm['responded'] }} <span class="text-[10px] font-semibold text-indigo-500">({{ $bRespRate }}%)</span>
                                </a>
                            @else
                                <span class="text-xs text-slate-400">0 (0%)</span>
                            @endif
                        </td>
                        <td class="px-4 py-4 text-center whitespace-nowrap">
                            @if($bm['win'] > 0)
                                <a href="{{ route('crm.index', ['campaign' => $batch->title, 'status' => 'WIN']) }}" class="inline-flex items-center gap-1 rounded-full border border-purple-200 bg-purple-50 px-2.5 py-0.5 text-xs font-bold text-purple-700 hover:bg-purple-100">
                                    {{ $bConvRate }}% <span class="text-[10px] font-semibold text-emerald-600">({{ $bm['win'] }} WIN)</span>
                                </a>
                            @else
                                <span class="text-xs text-slate-400">0%</span>
                            @endif
                        </td>
                        <td class="px-4 py-4 whitespace-nowrap text-xs text-slate-600">
                            {{ $batch->sent_at?->format('D, d M Y H:i') ?: '-' }} WIB
                        </td>
                        <td class="px-4 py-4 text-center whitespace-nowrap">
                            @if($batch->status === 'completed' || $batch->status === 'sent')
                                <span class="inline-flex rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-700">
                                    Completed
                                </span>
                            @elseif($batch->status === 'paused')
                                <span class="inline-flex rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-800">
                                    Dijeda
                                </span>
                            @elseif($batch->status === 'failed')
                                <span class="inline-flex rounded-full bg-red-100 px-3 py-1 text-xs font-bold text-red-700">
                                    Failed
                                </span>
                            @else
                                <span class="inline-flex rounded-full bg-blue-100 px-3 py-1 text-xs font-bold text-blue-700">
                                    {{ ucfirst($batch->status) }}
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-4 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1.5">
                                @if(!\App\Support\DataMasker::isGuest() && $batch->isResumable())
                                    <button type="button"
                                        onclick="resumeBroadcastBatch({{ $batch->id }})"
                                        class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-bold text-white shadow-2xs hover:bg-emerald-500 transition"
                                        title="Lanjutkan pengiriman {{ $batch->remainingTargetCount() }} target yang belum dibroadcast">
                                        <svg class="size-3.5" viewBox="0 0 24 24" fill="currentColor"><path d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.348a1.125 1.125 0 010 1.971l-11.54 6.347a1.125 1.125 0 01-1.667-.985V5.653z"/></svg>
                                        Lanjutkan ({{ $batch->remainingTargetCount() }})
                                    </button>
                                @endif
                                <a href="{{ route('broadcasts.batches.show', $batch) }}" 
                                   onclick="return handleBatchClick(event, {{ $batch->id }})" 
                                   class="inline-flex items-center gap-1 rounded-lg border border-purple-200 bg-purple-50/70 px-2.5 py-1 text-xs font-bold text-purple-700 shadow-2xs hover:bg-purple-100 hover:border-purple-300 transition" 
                                   title="Buka Data Campaign & Detail Penerima">
                                    <svg class="size-3.5 text-purple-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                    Detail
                                </a>
                                @if(!\App\Support\DataMasker::isGuest())
                                <a href="{{ route('broadcasts.batches.download', $batch) }}" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-bold text-emerald-700 shadow-2xs hover:bg-emerald-50" title="Download Excel batch ini">
                                    <svg class="size-3.5 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                                    Excel
                                </a>
                                <form method="POST" action="{{ route('broadcasts.batches.destroy', $batch) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="button" onclick="confirmForm(this, { title: 'Hapus Batch Broadcast?', message: 'Seluruh riwayat pengiriman pesan pelanggan pada batch ini akan dihapus secara permanen dari laporan.', itemName: '{{ addslashes($batch->title) }} ({{ $batch->total_recipients }} pesan)' })" class="rounded-lg p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600 transition" title="Hapus Batch">
                                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    </button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="px-5 py-12 text-center">
                            <div class="mx-auto max-w-sm text-center">
                                <div class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-purple-50 text-purple-600 mb-3">
                                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 12L3.269 3.126A59.768 59.768 0 0121.485 12 59.77 59.77 0 013.27 20.876L5.999 12zm0 0h7.5"/></svg>
                                </div>
                                <h3 class="text-sm font-bold text-slate-900">Belum Ada Batch Broadcast</h3>
                                <p class="mt-1 text-xs text-slate-500">Mulai kirimkan broadcast WhatsApp dari menu Master Customer atau Leads Customer untuk mencatat batch pertama.</p>
                                <button type="button" onclick="openNewBroadcastModal()" class="mt-4 dcms-primary-button px-4 py-2 text-xs">
                                    + Buat Broadcast Baru
                                </button>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <div class="mt-4">{{ $batches->links() }}</div>

@else
    <!-- TAB 2: SEMUA DETAIL PESAN PER PENERIMA (ORIGINAL TABLE VIEW) -->
    <section class="dcms-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[850px] text-left text-sm">
                <thead class="border-b border-slate-200 bg-slate-50 text-xs font-bold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3.5">Pelanggan</th>
                        <th class="px-3 py-3.5">Batch / Campaign</th>
                        <th class="px-3 py-3.5">Pengirim</th>
                        <th class="px-3 py-3.5">Lampiran</th>
                        <th class="px-3 py-3.5">Pesan</th>
                        <th class="px-3 py-3.5">Status</th>
                        <th class="px-3 py-3.5">Waktu</th>
                        <th class="px-5 py-3.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @forelse($reports as $report)
                    @php
                        $senderInfo = $report->resolveSenderInfo($broadcastDeviceMap ?? []);
                    @endphp
                    <tr class="align-top transition hover:bg-slate-50/70">
                        <td class="px-5 py-4">
                            <div class="font-bold text-slate-900">{{ $report->customer_vendor_code ?: '-' }}</div>
                            <div class="mt-1 text-xs text-slate-500 font-mono">{{ \App\Support\DataMasker::maskPhone($report->phone_number) ?: 'No HP kosong' }}</div>
                        </td>
                        <td class="px-3 py-4 whitespace-nowrap">
                            @if($report->batch)
                                <a href="{{ route('broadcasts.batches.show', $report->batch) }}" 
                                   onclick="return handleBatchClick(event, {{ $report->batch->id }})" 
                                   class="font-bold text-xs text-purple-700 hover:text-purple-900 hover:underline cursor-pointer text-left inline-flex items-center gap-1 transition"
                                   title="Buka Data Campaign">
                                    <span>{{ $report->batch->title }}</span>
                                    <svg class="size-2.5 text-purple-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>
                                </a>
                            @else
                                <span class="text-xs text-slate-400">Direct Broadcast</span>
                            @endif
                        </td>
                        <td class="px-3 py-4 whitespace-nowrap">
                            <div class="text-xs font-bold text-slate-800">{{ $senderInfo['label'] }}</div>
                            @if($senderInfo['phone'])
                                <div class="text-[11px] font-mono text-indigo-600">+{{ $senderInfo['phone'] }}</div>
                            @endif
                        </td>
                        <td class="px-3 py-4">
                            @if($report->image_url)
                                <a href="{{ $report->image_url }}" target="_blank" rel="noopener" class="group block overflow-hidden rounded-lg border border-slate-200 bg-white p-0.5 hover:border-brand-500 transition w-12 h-12 text-center shadow-xs" title="Klik untuk memperbesar gambar">
                                    <img src="{{ $report->image_url }}" alt="Lampiran" class="h-full w-full rounded object-cover">
                                </a>
                            @else
                                <span class="text-xs text-slate-400">Teks saja</span>
                            @endif
                        </td>
                        <td class="max-w-lg px-3 py-4">
                            <div class="line-clamp-3 leading-relaxed text-xs text-slate-700 whitespace-pre-wrap font-sans">{{ $report->message }}</div>
                        </td>
                        <td class="px-3 py-4 whitespace-nowrap">
                            <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold {{ $report->status === 'sent' ? 'bg-emerald-100 text-emerald-700' : ($report->status === 'failed' ? 'bg-red-100 text-red-700' : 'bg-slate-100 text-slate-700') }}" title="{{ $report->provider_response }}">
                                {{ $report->status === 'sent' ? 'Terkirim' : ($report->status === 'failed' ? 'Gagal' : ucfirst($report->status)) }}
                            </span>
                            @if($report->status === 'failed' && $report->provider_response)
                                <div class="mt-1 max-w-xs truncate text-[10px] text-rose-600 font-medium" title="{{ $report->provider_response }}">
                                    {{ Str::limit($report->provider_response, 45) }}
                                </div>
                            @endif
                        </td>
                        <td class="px-3 py-4 whitespace-nowrap text-xs text-slate-600">
                            {{ $report->sent_at?->format('d M Y H:i') ?: '-' }}
                        </td>
                        <td class="px-5 py-4 text-right">
                            @if(!\App\Support\DataMasker::isGuest())
                            <form method="POST" action="{{ route('broadcasts.destroy', $report) }}">
                                @csrf
                                @method('DELETE')
                                <button type="button" onclick="confirmForm(this, { title: 'Hapus Pesan Broadcast?', message: 'Laporan pengiriman pesan ke pelanggan ini akan dihapus dari sistem.', itemName: '{{ addslashes($report->customer_vendor_code) }} ({{ $report->phone_number }})' })" class="inline-flex items-center gap-1.5 rounded-lg border border-red-200 bg-white px-3 py-1.5 text-xs font-bold text-red-600 transition hover:border-red-300 hover:bg-red-50">
                                    <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M8 6V4h8v2m-9 0 1 14h8l1-14M10 10v6m4-6v6"/></svg>
                                    Hapus
                                </button>
                            </form>
                            @else
                            <span class="text-slate-300 text-xs">-</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-5 py-12 text-center text-slate-500">Belum ada laporan pesan broadcast.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <div class="mt-4">{{ $reports->links() }}</div>
@endif

<!-- Modal: 📊 Detail Data Campaign Broadcast -->
<div id="batch-detail-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-3 sm:p-5" style="display: none;">
    <div class="fixed inset-0 bg-slate-950/60 backdrop-blur-sm" onclick="closeBatchDetailModal()"></div>
    <div class="relative w-full max-w-4xl rounded-2xl bg-white shadow-2xl border border-slate-200 overflow-hidden flex flex-col max-h-[92vh] z-10 animate-in fade-in zoom-in-95 duration-150">
        <!-- Header -->
        <div class="flex items-center justify-between border-b border-slate-200 bg-slate-50/90 px-5 py-4">
            <div class="flex items-center gap-3">
                <div class="flex size-10 items-center justify-center rounded-xl bg-purple-100 text-purple-700 shadow-2xs">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10.34 15.84c-.38.04-.77.06-1.16.06-2.4 0-4.5-1.19-5.74-3a7.48 7.48 0 0 1 12.33-2.12M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 0 1-2.25 2.25H16.5m0 0-2.25-2.25m2.25 2.25 2.25 2.25"/></svg>
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 id="modalBatchTitle" class="text-base sm:text-lg font-black text-purple-900 uppercase tracking-tight">Memuat Campaign...</h3>
                        <span id="modalBatchStatusBadge" class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-bold"></span>
                    </div>
                    <p id="modalBatchSubtitle" class="text-xs text-slate-500 mt-0.5">Memuat informasi batch...</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <a id="modalBatchExcelBtn" href="#" class="hidden sm:inline-flex items-center gap-1.5 rounded-xl border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-800 shadow-2xs hover:bg-emerald-100 transition">
                    <svg class="size-3.5 text-emerald-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0 5-5m-5 5-5-5M4 21h16"/></svg>
                    <span>Excel (.xlsx)</span>
                </a>
                <a id="modalBatchFullPageBtn" href="#" target="_blank" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 shadow-2xs hover:bg-slate-50 transition" title="Buka Halaman Lengkap di Tab Baru">
                    <span>Halaman Penuh ↗</span>
                </a>
                <button type="button" onclick="closeBatchDetailModal()" class="rounded-xl p-1.5 text-slate-400 hover:bg-slate-200/60 hover:text-slate-700 transition" title="Tutup Modal">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>

        <!-- Scrollable Modal Body -->
        <div id="modalBatchLoading" class="p-12 text-center text-slate-400 flex flex-col items-center justify-center gap-3">
            <svg class="size-8 animate-spin text-purple-600" viewBox="0 0 24 24" fill="none">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
            </svg>
            <span class="text-xs font-semibold">Mengambil data campaign & daftar penerima...</span>
        </div>

        <div id="modalBatchContent" class="hidden flex-1 overflow-y-auto p-5 space-y-5">
            <!-- 5 KPI Summary Cards -->
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Target Penerima</span>
                    <span id="modalKpiRecipients" class="mt-1 text-xl sm:text-2xl font-black text-slate-900 block">0</span>
                    <span class="text-[10px] text-slate-500">Nomor dalam batch</span>
                </div>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50/40 p-3.5">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-700 block">Pesan Terkirim</span>
                    <span id="modalKpiSent" class="mt-1 text-xl sm:text-2xl font-black text-emerald-600 block">0</span>
                    <span id="modalKpiSentSub" class="text-[10px] text-emerald-600 font-medium">Sukses terkirim via WhatsApp</span>
                </div>
                <div class="rounded-xl border border-sky-200 bg-sky-50/40 p-3.5">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-sky-700 block">Pesan Dibaca</span>
                    <span id="modalKpiRead" class="mt-1 text-xl sm:text-2xl font-black text-sky-700 block">0</span>
                    <span id="modalKpiReadSub" class="text-[10px] text-sky-600 font-medium">0% target · 0% terkirim</span>
                </div>
                <div class="rounded-xl border border-rose-200 bg-rose-50/40 p-3.5">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-rose-700 block">Pesan Gagal</span>
                    <span id="modalKpiFailed" class="mt-1 text-xl sm:text-2xl font-black text-rose-600 block">0</span>
                    <span class="text-[10px] text-rose-500 font-medium">Tidak terkirim</span>
                </div>
                <div class="rounded-xl border border-purple-200 bg-purple-50/40 p-3.5">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-purple-700 block">Delivery Rate</span>
                    <span id="modalKpiRate" class="mt-1 text-xl sm:text-2xl font-black text-purple-700 block">0%</span>
                    <span class="text-[10px] text-purple-600 font-medium">Rasio keberhasilan</span>
                </div>
            </div>

            <!-- Konten Pesan Campaign -->
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-2xs">
                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2 flex items-center gap-1.5">
                    <svg class="size-4 text-purple-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H8.25m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H12m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 0 1-2.555-.337A5.972 5.972 0 0 1 5.41 20.97a.75.75 0 0 1-.974-.94 4.025 4.025 0 0 0 .54-2.112A8.136 8.136 0 0 1 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25Z"/></svg>
                    <span>Konten Broadcast Campaign</span>
                </h4>
                <div class="grid gap-3 md:grid-cols-12">
                    <div id="modalBatchMessageCol" class="md:col-span-8">
                        <div id="modalBatchMessage" class="rounded-xl border border-slate-100 bg-slate-50/70 p-3.5 text-xs text-slate-800 font-sans leading-relaxed whitespace-pre-wrap max-h-48 overflow-y-auto"></div>
                    </div>
                    <div id="modalBatchImageCol" class="md:col-span-4">
                        <div id="modalBatchImageWrapper" class="rounded-xl border border-slate-100 bg-slate-50/70 p-3 h-full flex flex-col justify-center items-center text-center"></div>
                    </div>
                </div>
            </div>

            <!-- Recipient Breakdown Table with Search & Filter -->
            <div class="rounded-xl border border-slate-200 bg-white overflow-hidden shadow-2xs">
                <div class="border-b border-slate-100 bg-slate-50/60 px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
                    <div>
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-800">Daftar Penerima Campaign</h4>
                        <p id="modalRecipientsSub" class="text-[11px] text-slate-500">Rincian status pengiriman per kontak</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <div class="relative">
                            <input type="search" id="modalRecipientSearch" autocomplete="off" aria-autocomplete="none" data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other" placeholder="Cari nomor / nama..." oninput="if(window.dcmsDebounce){dcmsDebounce('modal-recipient-search', applyModalRecipientFilter, 120)}else{applyModalRecipientFilter()}" class="dcms-input py-1 px-2.5 text-xs w-44 rounded-lg">
                        </div>
                        <select id="modalRecipientStatusFilter" onchange="applyModalRecipientFilter()" class="dcms-input py-1 text-xs rounded-lg">
                            <option value="">Semua Status</option>
                            <option value="read">Dibaca (✓✓)</option>
                            <option value="delivered">Tersampaikan (✓✓)</option>
                            <option value="sent">Terkirim</option>
                            <option value="failed">Gagal</option>
                        </select>
                    </div>
                </div>
                <div class="overflow-x-auto max-h-72 overflow-y-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead class="sticky top-0 z-10 bg-slate-100 text-[10px] uppercase font-bold text-slate-500 border-b border-slate-200">
                            <tr>
                                <th class="py-2.5 px-3">Pelanggan</th>
                                <th class="py-2.5 px-3">No WhatsApp</th>
                                <th class="py-2.5 px-3">Pengirim</th>
                                <th class="py-2.5 px-3 text-center">Status</th>
                                <th class="py-2.5 px-3 whitespace-nowrap">Waktu</th>
                                <th class="py-2.5 px-3">Pesan Terkirim</th>
                            </tr>
                        </thead>
                        <tbody id="modalRecipientTableBody" class="divide-y divide-slate-100">
                            <!-- Populated dynamically via JS -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div id="modalBatchError" class="hidden p-8 text-center">
            <div class="inline-flex size-12 items-center justify-center rounded-full bg-red-50 text-red-600 mb-3">
                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="8" x2="12" y2="12"></line>
                    <line x1="12" y1="16" x2="12.01" y2="16"></line>
                </svg>
            </div>
            <div class="text-sm font-bold text-red-600 mb-1">Gagal Memuat Data Campaign</div>
            <div id="modalBatchErrorMessage" class="text-xs text-slate-500 max-w-md mx-auto leading-relaxed mb-4"></div>
            <button type="button" id="modalBatchRetryBtn" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-purple-50 border border-purple-200 text-xs font-bold text-purple-700 hover:bg-purple-100 transition shadow-2xs">
                <span>Coba Muat Ulang</span>
            </button>
        </div>

        <!-- Footer -->
        <div class="flex items-center justify-between border-t border-slate-200 bg-slate-50/80 px-5 py-3">
            <span id="modalBatchFooterInfo" class="text-xs text-slate-500 font-medium">Gadgetmart Outreach System</span>
            <div class="flex items-center gap-2">
                @if(!\App\Support\DataMasker::isGuest())
                <button type="button" id="modalBatchResumeBtn" class="hidden inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-1.5 text-xs font-bold text-white shadow-2xs hover:bg-emerald-500 transition">
                    ▶ Lanjutkan Broadcast
                </button>
                @endif
                <button type="button" onclick="closeBatchDetailModal()" class="rounded-xl border border-slate-200 bg-white px-4 py-1.5 text-xs font-bold text-slate-700 shadow-2xs hover:bg-slate-100 transition">
                    Tutup
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: + New Broadcast (Launcher) -->
<div id="new-broadcast-launcher-modal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-slate-950/60 p-4 backdrop-blur-sm sm:p-6 md:p-10 flex items-center justify-center">
    <div class="relative w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100">
            <div class="flex items-center gap-2">
                <div class="flex size-9 items-center justify-center rounded-xl bg-rose-50 text-rose-600">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                </div>
                <h3 class="font-black text-slate-900 text-base">Buat Broadcast Baru</h3>
            </div>
            <button type="button" onclick="closeNewBroadcastModal()" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <p class="mt-3 text-xs text-slate-500 leading-relaxed">
            Pilih sumber daftar pelanggan yang ingin Anda targetkan untuk kampanye broadcast WhatsApp ini:
        </p>

        <div class="mt-5 space-y-3">
            <a href="{{ route('leads.index') }}" class="group flex items-center justify-between rounded-xl border border-slate-200 bg-white p-4 shadow-2xs transition hover:border-brand-500 hover:bg-brand-50/30">
                <div class="flex items-center gap-3">
                    <div class="flex size-10 items-center justify-center rounded-xl bg-brand-100 text-brand-700">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z"/></svg>
                    </div>
                    <div>
                        <div class="font-bold text-sm text-slate-900 group-hover:text-brand-700">Dari Leads Customer</div>
                        <div class="text-[11px] text-slate-500">Targetkan pelanggan yang sudah di-assign ke tim sales/staff</div>
                    </div>
                </div>
                <svg class="size-4 text-slate-400 group-hover:translate-x-1 group-hover:text-brand-600 transition" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
            </a>

            <a href="{{ route('predictions.index') }}" class="group flex items-center justify-between rounded-xl border border-slate-200 bg-white p-4 shadow-2xs transition hover:border-emerald-500 hover:bg-emerald-50/30">
                <div class="flex items-center gap-3">
                    <div class="flex size-10 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3v11.25A2.25 2.25 0 006 16.5h2.25M3.75 3h-1.5m1.5 0h16.5m0 0h1.5m-1.5 0v11.25A2.25 2.25 0 0118 16.5h-2.25m-7.5 0h7.5m-7.5 0l-1 3m8.5-3l1 3m0 0l.5 1.5m-.5-1.5h-9.5m0 0l-.5 1.5m.75-9l3-3 2.25 2.25L18 6.75"/></svg>
                    </div>
                    <div>
                        <div class="font-bold text-sm text-slate-900 group-hover:text-emerald-700">Dari Master Customer</div>
                        <div class="text-[11px] text-slate-500">Pilih dari seluruh database prediksi repeat order toko</div>
                    </div>
                </div>
                <svg class="size-4 text-slate-400 group-hover:translate-x-1 group-hover:text-emerald-600 transition" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
            </a>
        </div>
    </div>
</div>

<script>
let currentModalBatchReports = [];

function handleBatchClick(e, batchId) {
    if (e) {
        if (e.ctrlKey || e.metaKey || e.shiftKey || e.button === 1) {
            return true;
        }
        e.preventDefault();
    }
    openBatchDetailModal(batchId);
    return false;
}

function openBatchDetailModal(batchId) {
    const modal = document.getElementById('batch-detail-modal');
    if (!modal) {
        window.location.href = "{{ url('/broadcasts/batches') }}/" + batchId;
        return;
    }

    modal.style.display = 'flex';
    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';

    const loadingEl = document.getElementById('modalBatchLoading');
    const contentEl = document.getElementById('modalBatchContent');
    const errorEl = document.getElementById('modalBatchError');

    if (loadingEl) {
        loadingEl.style.display = 'flex';
        loadingEl.classList.remove('hidden');
    }
    if (contentEl) contentEl.classList.add('hidden');
    if (errorEl) errorEl.classList.add('hidden');

    document.getElementById('modalBatchTitle').innerText = 'Memuat Campaign #' + batchId + '...';
    const statusBadge = document.getElementById('modalBatchStatusBadge');
    if (statusBadge) {
        statusBadge.innerText = '';
        statusBadge.className = 'hidden';
    }
    document.getElementById('modalBatchSubtitle').innerText = 'Mengambil rincian data batch...';

    // Direct fallback button
    const fullPageBtn = document.getElementById('modalBatchFullPageBtn');
    if (fullPageBtn) {
        fullPageBtn.href = "{{ route('broadcasts.batches.show', ['batch' => '__BATCH_ID__'], false) }}".replace('__BATCH_ID__', encodeURIComponent(batchId));
    }

    const batchUrl = "{{ route('broadcasts.batches.show', ['batch' => '__BATCH_ID__'], false) }}".replace('__BATCH_ID__', encodeURIComponent(batchId)) + "?format=json";

    fetch(batchUrl, {
        credentials: 'same-origin',
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(async res => {
        const contentType = res.headers.get("content-type") || "";
        if (!res.ok) {
            let errorMsg = `HTTP Error ${res.status} (${res.statusText})`;
            if (contentType.includes("application/json")) {
                try {
                    const errData = await res.json();
                    if (errData.message) errorMsg = errData.message;
                } catch(e) {}
            } else {
                const txt = await res.text();
                if (txt.includes("<!DOCTYPE") || txt.includes("<html")) {
                    errorMsg = `Server merespon dengan status ${res.status}. Sesi login Anda mungkin sudah kedaluwarsa atau terjadi proteksi middleware.`;
                }
            }
            throw new Error(errorMsg);
        }
        if (contentType.includes("application/json")) {
            return res.json();
        }
        throw new Error("Respon server bukan format JSON yang valid.");
    })
    .then(data => {
        if (!data || !data.success) {
            throw new Error((data && data.message) ? data.message : 'Gagal memproses data kampanye.');
        }
        renderBatchDetailModal(data);
    })
    .catch(err => {
        console.error("Detail campaign error:", err);
        if (loadingEl) {
            loadingEl.style.display = 'none';
            loadingEl.classList.add('hidden');
        }
        if (contentEl) contentEl.classList.add('hidden');
        if (errorEl) {
            errorEl.classList.remove('hidden');
            const errEl = document.getElementById('modalBatchErrorMessage');
            if (errEl) {
                errEl.innerHTML = `
                    <div class="mb-3 text-rose-600 font-medium">${err.message}</div>
                    <div class="pt-2">
                        <a href="{{ url('/broadcasts/batches') }}/${batchId}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-purple-700 text-white font-bold text-xs hover:bg-purple-800 shadow-xs transition">
                            Buka Halaman Campaign Langsung ↗
                        </a>
                    </div>
                `;
            }
            const retryBtn = document.getElementById('modalBatchRetryBtn');
            if (retryBtn) retryBtn.onclick = () => openBatchDetailModal(batchId);
        }
    });
}

function closeBatchDetailModal() {
    const modal = document.getElementById('batch-detail-modal');
    if (modal) {
        modal.style.display = 'none';
        modal.classList.add('hidden');
        document.body.style.overflow = '';
    }
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeBatchDetailModal();
    }
});

function renderBatchDetailModal(data) {
    const batch = data.batch || {};
    const reports = data.reports || [];
    currentModalBatchReports = reports;

    const loadingEl = document.getElementById('modalBatchLoading');
    const contentEl = document.getElementById('modalBatchContent');
    const errorEl = document.getElementById('modalBatchError');

    if (loadingEl) {
        loadingEl.style.display = 'none';
        loadingEl.classList.add('hidden');
    }
    if (errorEl) errorEl.classList.add('hidden');
    if (contentEl) contentEl.classList.remove('hidden');

    // Header info
    document.getElementById('modalBatchTitle').innerText = batch.title || 'BROADCAST CAMPAIGN';
    document.getElementById('modalBatchSubtitle').innerText = `Dikirim pada: ${batch.sent_at || '-'} • ID Batch: #${batch.id}`;

    const badge = document.getElementById('modalBatchStatusBadge');
    if (badge) {
        badge.className = 'inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-bold';
        if (batch.status === 'completed' || batch.status === 'sent') {
            badge.innerText = 'Completed';
            badge.classList.add('bg-emerald-100', 'text-emerald-800');
        } else if (batch.status === 'paused') {
            badge.innerText = 'Dijeda (Paused)';
            badge.classList.add('bg-amber-100', 'text-amber-800');
        } else if (batch.status === 'failed') {
            badge.innerText = 'Failed';
            badge.classList.add('bg-red-100', 'text-red-800');
        } else {
            badge.innerText = (batch.status ? batch.status.toUpperCase() : 'QUEUED');
            badge.classList.add('bg-amber-100', 'text-amber-800');
        }
    }

    // Action buttons
    const excelBtn = document.getElementById('modalBatchExcelBtn');
    if (excelBtn) {
        excelBtn.href = data.download_url || '#';
    }
    const fullPageBtn = document.getElementById('modalBatchFullPageBtn');
    if (fullPageBtn) {
        fullPageBtn.href = data.full_url || '#';
    }

    const modalResumeBtn = document.getElementById('modalBatchResumeBtn');
    if (modalResumeBtn) {
        const processed = Number(batch.total_sent || 0) + Number(batch.total_failed || 0);
        const remaining = Math.max(0, Number(batch.total_recipients || 0) - processed);
        const isResumable = !['completed', 'sent'].includes(String(batch.status || '')) && remaining > 0;
        if (isResumable) {
            modalResumeBtn.classList.remove('hidden');
            modalResumeBtn.textContent = `▶ Lanjutkan (${remaining} belum terkirim)`;
            modalResumeBtn.onclick = function() {
                closeBatchDetailModal();
                resumeBroadcastBatch(batch.id);
            };
        } else {
            modalResumeBtn.classList.add('hidden');
        }
    }

    // 5 KPI Cards
    document.getElementById('modalKpiRecipients').innerText = Number(batch.total_recipients || 0).toLocaleString();
    document.getElementById('modalKpiSent').innerText = Number(batch.total_sent || 0).toLocaleString();
    const sentSubEl = document.getElementById('modalKpiSentSub');
    if (sentSubEl) sentSubEl.innerText = `${batch.delivery_rate || 0}% dari total target`;
    const readEl = document.getElementById('modalKpiRead');
    if (readEl) readEl.innerText = Number(batch.read_count || 0).toLocaleString();
    const readSubEl = document.getElementById('modalKpiReadSub');
    if (readSubEl) readSubEl.innerText = `${batch.read_from_total_rate || 0}% target · ${batch.read_from_sent_rate || 0}% terkirim`;
    document.getElementById('modalKpiFailed').innerText = Number(batch.total_failed || 0).toLocaleString();
    document.getElementById('modalKpiRate').innerText = (batch.delivery_rate || 0) + '%';

    // Content Message & Flyer
    document.getElementById('modalBatchMessage').innerText = batch.message || '-';

    const msgCol = document.getElementById('modalBatchMessageCol');
    const imgCol = document.getElementById('modalBatchImageCol');
    const imgWrapper = document.getElementById('modalBatchImageWrapper');

    if (batch.image_url) {
        if (msgCol) msgCol.className = 'md:col-span-8';
        if (imgCol) imgCol.className = 'md:col-span-4';
        if (imgWrapper) {
            imgWrapper.innerHTML = `
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2 block">Flyer Promo Terlampir</span>
                <a href="${batch.image_url}" target="_blank" rel="noopener" class="group block overflow-hidden rounded-xl border border-slate-200 bg-white p-1 hover:border-purple-500 transition shadow-xs max-w-[130px] max-h-[130px] mx-auto">
                    <img src="${batch.image_url}" alt="Flyer Promo" class="h-28 w-28 rounded-lg object-cover mx-auto">
                </a>
                <a href="${batch.image_url}" target="_blank" rel="noopener" class="mt-2 inline-flex items-center gap-1 text-[11px] font-bold text-purple-700 hover:underline">
                    <span>Buka Gambar Asli ↗</span>
                </a>
            `;
        }
    } else {
        if (msgCol) msgCol.className = 'md:col-span-12';
        if (imgCol) imgCol.className = 'hidden';
        if (imgWrapper) imgWrapper.innerHTML = '';
    }

    // Reset filters
    const searchInput = document.getElementById('modalRecipientSearch');
    if (searchInput) searchInput.value = '';
    const statusSelect = document.getElementById('modalRecipientStatusFilter');
    if (statusSelect) statusSelect.value = '';

    renderRecipientRows(reports);
}

function applyModalRecipientFilter() {
    const query = (document.getElementById('modalRecipientSearch')?.value || '').toLowerCase().trim();
    const status = document.getElementById('modalRecipientStatusFilter')?.value || '';

    const filtered = currentModalBatchReports.filter(r => {
        const matchText = !query || 
            (r.customer_vendor_code && r.customer_vendor_code.toLowerCase().includes(query)) ||
            (r.customer_name && r.customer_name.toLowerCase().includes(query)) ||
            (r.phone_number && r.phone_number.includes(query)) ||
            (r.sender_display && r.sender_display.toLowerCase().includes(query)) ||
            (r.message && r.message.toLowerCase().includes(query));

        const matchStatus = !status
            || r.status === status
            || r.delivery_status === status;
        return matchText && matchStatus;
    });

    renderRecipientRows(filtered);
}

function renderRecipientRows(list) {
    const tbody = document.getElementById('modalRecipientTableBody');
    const sub = document.getElementById('modalRecipientsSub');
    const footer = document.getElementById('modalBatchFooterInfo');

    if (!tbody) return;

    if (sub) {
        sub.innerText = `Menampilkan ${list.length} dari ${currentModalBatchReports.length} penerima`;
    }
    if (footer) {
        footer.innerText = `Total ${list.length} data kontak pada batch ini`;
    }

    if (list.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="6" class="py-8 text-center text-slate-400">
                    <div class="text-xs">Tidak ada data penerima yang cocok dengan filter pencarian.</div>
                </td>
            </tr>
        `;
        return;
    }

    let rowsHtml = '';
    list.forEach(r => {
        const dSt = r.delivery_status || r.status;
        const isRead = dSt === 'read';
        const isDelivered = dSt === 'delivered';
        const isSent = r.status === 'sent';
        const isFailed = r.status === 'failed';
        const badgeClass = isRead
            ? 'bg-sky-100 text-sky-800'
            : (isDelivered
                ? 'bg-cyan-100 text-cyan-800'
                : (isSent ? 'bg-emerald-100 text-emerald-800' : (isFailed ? 'bg-red-100 text-red-800' : 'bg-slate-100 text-slate-700')));

        rowsHtml += `
            <tr class="align-top hover:bg-slate-50/70 transition text-xs">
                <td class="py-2.5 px-3">
                    <div class="font-bold text-slate-900">${r.customer_vendor_code}</div>
                    <div class="text-[11px] text-slate-500">${r.customer_name}</div>
                </td>
                <td class="py-2.5 px-3 font-mono text-[11px] text-slate-700 whitespace-nowrap">
                    ${r.phone_number}
                </td>
                <td class="py-2.5 px-3 whitespace-nowrap">
                    <div class="font-semibold text-[11px] text-slate-800">${r.sender_label || '-'}</div>
                    ${r.sender_phone ? `<div class="font-mono text-[10px] text-indigo-600">+${r.sender_phone}</div>` : ''}
                </td>
                <td class="py-2.5 px-3 text-center whitespace-nowrap">
                    <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold ${badgeClass}">
                        ${r.status_label}
                    </span>
                    ${isFailed && r.provider_response ? `<div class="mt-0.5 max-w-[140px] truncate text-[9px] text-rose-600 font-medium mx-auto" title="${r.provider_response}">${r.provider_response}</div>` : ''}
                </td>
                <td class="py-2.5 px-3 whitespace-nowrap text-slate-500 text-[11px]">
                    ${r.sent_at}
                </td>
                <td class="py-2.5 px-3 max-w-xs">
                    <div class="line-clamp-2 text-[11px] text-slate-600 whitespace-pre-wrap leading-relaxed">${r.message}</div>
                </td>
            </tr>
        `;
    });

    tbody.innerHTML = rowsHtml;
}

function openNewBroadcastModal() {
    const modal = document.getElementById('new-broadcast-launcher-modal');
    if (modal) {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
}

function closeNewBroadcastModal() {
    const modal = document.getElementById('new-broadcast-launcher-modal');
    if (modal) {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
}

function openAntiBlockSettingsModal() {
    const modal = document.getElementById('anti-block-settings-modal');
    if (modal) {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        testSpintaxPreview();
    }
}

function closeAntiBlockSettingsModal() {
    const modal = document.getElementById('anti-block-settings-modal');
    if (modal) {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
}

function testSpintaxPreview() {
    const input = document.getElementById('spintax-test-input');
    const output = document.getElementById('spintax-test-output');
    if (!input || !output) return;

    let text = input.value;
    text = text.replace(/\{([^{}]+)\}/g, function(match, content) {
        if (['nama', 'nama_pelanggan', 'item', 'kode'].includes(content.toLowerCase())) {
            return content.toLowerCase() === 'nama' ? 'Budi Santoso' : (content.toLowerCase() === 'item' ? 'Samsung Galaxy A55 5G' : match);
        }
        if (content.includes('|')) {
            const parts = content.split('|').map(s => s.trim()).filter(Boolean);
            return parts[Math.floor(Math.random() * parts.length)] || match;
        }
        return match;
    });

    output.textContent = text;
}
</script>

<!-- Modal: ⚙️ Pengaturan Delay & Anti-Banned Broadcast WhatsApp -->
<div id="anti-block-settings-modal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-slate-950/60 p-4 backdrop-blur-sm sm:p-6 md:p-10 flex items-center justify-center">
    <div class="relative w-full max-w-2xl rounded-2xl bg-white p-6 shadow-2xl max-h-[92vh] overflow-y-auto">
        <!-- Header -->
        <div class="flex items-center justify-between pb-4 border-b border-slate-100">
            <div class="flex items-center gap-3">
                <div class="flex size-10 items-center justify-center rounded-2xl bg-amber-50 border border-amber-200 text-amber-600 shadow-xs">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0-10.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.75c0 5.592 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.57-.598-3.75h-.152c-3.196 0-6.1-1.249-8.25-3.286zm0 13.036h.008v.008H12v-.008z"/></svg>
                </div>
                <div>
                    <h3 class="font-black text-slate-900 text-base">Setting Delay & Proteksi Anti-Banned</h3>
                    <p class="text-xs text-slate-500">Konfigurasi jeda waktu dan algoritma acak untuk mencegah nomor WhatsApp Anda terblokir/suspend.</p>
                </div>
            </div>
            <button type="button" onclick="closeAntiBlockSettingsModal()" class="rounded-xl p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form method="POST" action="{{ route('broadcasts.settings.update') }}" class="mt-5 space-y-6">
            @csrf

            <!-- Section 1: Pengaturan Delay Antar Pesan -->
            <div class="rounded-xl border border-slate-200/90 bg-slate-50/70 p-4">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-black uppercase tracking-wider text-slate-800 flex items-center gap-1.5">
                        <svg class="size-4 text-brand-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        1. Delay Waktu Antar Pesan (Jeda Acak / Random Jitter)
                    </span>
                    <span class="rounded bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800">Rekomendasi Aman: 5 - 15 Detik</span>
                </div>
                <p class="text-xs text-slate-600 mb-3.5 leading-relaxed">
                    Sistem akan mengirim pesan dengan jeda acak di antara nilai minimum dan maksimum (bukan interval konstan yang kaku) untuk meniru ritme ketikan manusia normal agar tidak terdeteksi bot oleh WhatsApp.
                </p>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label for="delay_min" class="mb-1 block text-xs font-bold text-slate-700">Jeda Minimum (Detik)</label>
                        <div class="relative">
                            <input type="number" id="delay_min" name="delay_min" min="1" max="120" value="{{ $safetySettings['delay_min'] }}" class="dcms-input text-xs font-bold font-mono pl-3 pr-10" required>
                            <span class="pointer-events-none absolute right-3 top-2.5 text-xs text-slate-400 font-semibold">detik</span>
                        </div>
                        <p class="mt-1 text-[11px] text-slate-400">Minimal 3-5 detik untuk keamanan optimal.</p>
                    </div>

                    <div>
                        <label for="delay_max" class="mb-1 block text-xs font-bold text-slate-700">Jeda Maksimum (Detik)</label>
                        <div class="relative">
                            <input type="number" id="delay_max" name="delay_max" min="1" max="300" value="{{ $safetySettings['delay_max'] }}" class="dcms-input text-xs font-bold font-mono pl-3 pr-10" required>
                            <span class="pointer-events-none absolute right-3 top-2.5 text-xs text-slate-400 font-semibold">detik</span>
                        </div>
                        <p class="mt-1 text-[11px] text-slate-400">Maksimal jeda acak sebelum pesan berikutnya dikirim.</p>
                    </div>
                </div>
            </div>

            <!-- Section 2: Jeda Istirahat Batch (Cooldown) -->
            <div class="rounded-xl border border-slate-200/90 bg-slate-50/70 p-4">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-black uppercase tracking-wider text-slate-800 flex items-center gap-1.5">
                        <svg class="size-4 text-purple-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/></svg>
                        2. Istirahat Berkala (Batch Cooldown)
                    </span>
                    <span class="rounded bg-purple-100 px-2 py-0.5 text-[10px] font-bold text-purple-800">Cegah Burst Flood</span>
                </div>
                <p class="text-xs text-slate-600 mb-3.5 leading-relaxed">
                    Setelah mengirim sejumlah pesan secara berturut-turut, sistem akan berhenti sejenak (cooldown) sebelum melanjutkan sisa antrean. Ini efektif mematahkan pola lonjakan pesan yang dipantau filter anti-spam Meta.
                </p>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label for="batch_size" class="mb-1 block text-xs font-bold text-slate-700">Istirahat Setiap (Jumlah Pesan)</label>
                        <div class="relative">
                            <input type="number" id="batch_size" name="batch_size" min="5" max="500" value="{{ $safetySettings['batch_size'] }}" class="dcms-input text-xs font-bold font-mono pl-3 pr-10" required>
                            <span class="pointer-events-none absolute right-3 top-2.5 text-xs text-slate-400 font-semibold">pesan</span>
                        </div>
                        <p class="mt-1 text-[11px] text-slate-400">Disarankan setiap 15-25 pesan.</p>
                    </div>

                    <div>
                        <label for="batch_cooldown" class="mb-1 block text-xs font-bold text-slate-700">Durasi Istirahat Cooldown</label>
                        <div class="relative">
                            <input type="number" id="batch_cooldown" name="batch_cooldown" min="0" max="600" value="{{ $safetySettings['batch_cooldown'] }}" class="dcms-input text-xs font-bold font-mono pl-3 pr-10" required>
                            <span class="pointer-events-none absolute right-3 top-2.5 text-xs text-slate-400 font-semibold">detik</span>
                        </div>
                        <p class="mt-1 text-[11px] text-slate-400">Disarankan 20-45 detik rehat sejenak.</p>
                    </div>
                </div>
            </div>

            <!-- Section 3: Fitur Spintax & Personalisasi Acak -->
            <div class="rounded-xl border border-blue-200/90 bg-blue-50/50 p-4">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-black uppercase tracking-wider text-blue-950 flex items-center gap-1.5">
                        <svg class="size-4 text-blue-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 12c0-1.232-.046-2.453-.138-3.662a4.006 4.006 0 00-3.7-3.7 48.678 48.678 0 00-7.324 0 4.006 4.006 0 00-3.7 3.7c-.017.22-.032.441-.046.662M19.5 12l3-3m-3 3l-3-3m-12 3c0 1.232.046 2.453.138 3.662a4.006 4.006 0 003.7 3.7 48.656 48.656 0 007.324 0 4.006 4.006 0 003.7-3.7c.017-.22.032-.441.046-.662M4.5 12l3 3m-3-3l-3 3"/></svg>
                        3. Variasi Pesan Otomatis (Spintax Engine)
                    </span>
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="spintax_enabled" value="1" {{ $safetySettings['spintax_enabled'] ? 'checked' : '' }} class="size-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                        <span class="text-xs font-bold text-blue-900">Aktifkan Spintax</span>
                    </label>
                </div>
                <p class="text-xs text-blue-900 leading-relaxed mb-3">
                    Spintax memungkinkan satu template menghasilkan ribuan kombinasi kalimat unik. Gunakan kurung kurawal dan tanda pipa, contoh: <code>{Halo|Hai|Selamat Siang} Kak {nama}, {ada penawaran khusus|kami punya promo menarik}</code>.
                </p>

                <!-- Live Spintax Tester -->
                <div class="rounded-lg border border-blue-200 bg-white p-3">
                    <div class="flex items-center justify-between mb-1.5">
                        <span class="text-[11px] font-bold text-slate-700">Simulasi / Tes Spintax:</span>
                        <button type="button" onclick="testSpintaxPreview()" class="inline-flex items-center gap-1 rounded bg-blue-100 px-2 py-0.5 text-[10px] font-bold text-blue-800 hover:bg-blue-200 transition">
                            🎲 Uji Acak Variasi
                        </button>
                    </div>
                    <textarea id="spintax-test-input" rows="2" class="dcms-input text-xs font-mono mb-2" placeholder="Ketik kalimat spintax...">Halo {Kak|Bunda|Bapak/Ibu} {nama}, {kami punya promo spesial|ada penawaran eksklusif|spesial untuk Kakak} hari ini untuk {item}!</textarea>
                    <div class="rounded border border-slate-100 bg-slate-50 p-2 text-xs text-slate-800">
                        <span class="text-[10px] font-bold text-slate-400 block mb-0.5">Hasil Variasi Acak:</span>
                        <span id="spintax-test-output" class="font-medium text-emerald-800">Klik "Uji Acak Variasi" untuk melihat hasil putaran pesan.</span>
                    </div>
                </div>
            </div>

            <!-- Section 4: Batas Maksimal Broadcast per Nomor (Siklus 1x24 Jam) -->
            <div class="rounded-xl border border-slate-200/90 bg-slate-50/70 p-4">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-black uppercase tracking-wider text-slate-800 flex items-center gap-1.5">
                        <svg class="size-4 text-amber-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/></svg>
                        4. Batas Maksimal per Nomor WA (Siklus 1x24 Jam)
                    </span>
                    <span class="rounded bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">Anti-Suspend</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 items-center">
                    <div>
                        <div class="relative">
                            <input type="number" id="daily_limit" name="daily_limit" min="1" max="5000" value="{{ $safetySettings['daily_limit'] }}" class="dcms-input text-xs font-bold font-mono pl-3 pr-24" required>
                            <span class="pointer-events-none absolute right-3 top-2.5 text-xs text-slate-400 font-semibold">pesan/nomor</span>
                        </div>
                        <p class="mt-1 text-[11px] text-slate-400">Standar aman: <strong>20</strong> pesan/nomor per 24 jam (misal 4 nomor aktif = total <strong>80 pesan/hari</strong>). Bisa dinaikkan/diturunkan sesuai kondisi nomor.</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 bg-white p-3 text-xs">
                        <div class="flex items-center justify-between text-slate-500 text-[11px]">
                            <span>Terkirim ({{ $cycleInfo['device_count'] ?? 1 }} Nomor × {{ $cycleInfo['per_device_limit'] ?? $safetySettings['daily_limit'] }}):</span>
                            <span class="font-bold {{ $cycleInfo['remaining_quota'] <= 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                                Sisa: {{ $cycleInfo['remaining_quota'] }}
                            </span>
                        </div>
                        <div class="text-base font-black text-slate-900 mt-0.5">
                            {{ $cycleInfo['sent_count'] }} <span class="text-xs font-medium text-slate-400">/ {{ $cycleInfo['daily_limit'] }}</span>
                        </div>
                        <div class="mt-1.5 text-[11px] text-slate-600 font-medium flex items-start gap-1">
                            <span class="text-emerald-600 font-bold shrink-0">⏳</span>
                            <span>{{ $cycleInfo['status_description'] }}</span>
                        </div>
                    </div>
                </div>
                <div class="mt-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2 pt-2.5 border-t border-slate-200/60 text-[11px] text-slate-500">
                    <p class="leading-relaxed">
                        💡 Durasi reset berjalan selama <strong>1x24 jam sejak broadcast pertama dijalankan</strong>, dan otomatis direset ke 0 setelah 24 jam penuh.
                    </p>
                    @if($cycleInfo['is_active'])
                        <button type="button" onclick="confirmResetCycle()" class="shrink-0 inline-flex items-center gap-1 text-[11px] font-bold text-rose-600 hover:text-rose-800 underline">
                            <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                            Reset Siklus Sekarang
                        </button>
                    @endif
                </div>
            </div>

            <!-- Section 5: 7 Panduan Emas Anti-Suspend WhatsApp -->
            <div class="rounded-xl border border-slate-200 bg-slate-100/60 p-4">
                <div class="flex items-center gap-1.5 mb-2.5 text-xs font-black uppercase tracking-wider text-slate-800">
                    <svg class="size-4 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.75c0 5.592 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.57-.598-3.75h-.152c-3.196 0-6.1-1.249-8.25-3.286zm0 13.036h.008v.008H12v-.008z"/></svg>
                    7 Panduan Praktis Menghindari Suspend WhatsApp:
                </div>
                <ul class="space-y-1.5 text-xs text-slate-600 list-disc pl-4 leading-relaxed">
                    <li><strong>Warming Up Nomor:</strong> Pastikan nomor pengirim sudah berumur &ge; 1 bulan dan aktif menerima chat masuk setiap hari.</li>
                    <li><strong>Sapaan Personal:</strong> Selalu sertakan variabel nama <code>{nama}</code> agar penerima merasa pesan ditujukan langsung untuknya.</li>
                    <li><strong>Gunakan Variasi Spintax:</strong> Jangan mengirim teks 100% kembar ke ratusan orang sekaligus.</li>
                    <li><strong>Beri Opsi Unsubscribe:</strong> Tambahkan catatan ramah seperti <em>"Ketik STOP bila tidak berkenan menerima promo"</em> agar konsumen tidak menekan tombol <strong>Laporkan / Report Spam</strong> ke WhatsApp.</li>
                    <li><strong>Kirim di Jam Wajar:</strong> Broadcast antara pukul 09:00 - 19:00 WIB saat konsumen aktif dan tidak merasa terganggu.</li>
                    <li><strong>Jangan Langsung Kirim Ribuan:</strong> Mulai dari 50 pesan/hari, lalu naikkan secara bertahap (50 &rarr; 100 &rarr; 200).</li>
                    <li><strong>Filter Nomor Valid:</strong> Gunakan filter "WhatsApp Valid" di DCMS untuk memastikan tidak mengirim ke nomor yang mati/hangus.</li>
                </ul>
            </div>

            <!-- Footer Buttons -->
            <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-slate-100">
                <button type="button" onclick="closeAntiBlockSettingsModal()" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-bold text-slate-700 shadow-2xs hover:bg-slate-50 transition">
                    Batal
                </button>
                <button type="submit" class="dcms-primary-button px-6 py-2.5 text-xs font-bold shadow-md shadow-brand-500/20">
                    Simpan Pengaturan Proteksi
                </button>
            </div>
        </form>
    </div>
</div>

<form id="reset-cycle-form" action="{{ route('broadcasts.reset-cycle') }}" method="POST" class="hidden">
    @csrf
</form>

<script>
function confirmResetCycle() {
    openConfirmModal({
        title: 'Reset Siklus Kuota 24 Jam?',
        message: 'Hitungan pesan terkirim akan dimulai dari 0 dan siklus 24 jam baru akan dimulai saat broadcast berikutnya dikirim.',
        confirmText: 'Ya, Reset Sekarang',
        type: 'warning',
        onConfirm: () => {
            document.getElementById('reset-cycle-form').submit();
        }
    });
}

document.addEventListener('DOMContentLoaded', function() {
    const timerEl = document.getElementById('cycle-countdown-timer');
    if (!timerEl) return;

    const resetTs = parseInt(timerEl.getAttribute('data-reset-ts'), 10);
    if (!resetTs || isNaN(resetTs)) return;

    function updateTimer() {
        const now = Math.floor(Date.now() / 1000);
        const remaining = resetTs - now;

        if (remaining <= 0) {
            timerEl.textContent = 'Mereset kuota...';
            setTimeout(function() {
                window.location.reload();
            }, 2000);
            return;
        }

        const hours = Math.floor(remaining / 3600);
        const minutes = Math.floor((remaining % 3600) / 60);
        const seconds = remaining % 60;

        if (hours > 0) {
            timerEl.textContent = `${hours} jam ${minutes} mnt ${seconds} dtk`;
        } else if (minutes > 0) {
            timerEl.textContent = `${minutes} mnt ${seconds} dtk`;
        } else {
            timerEl.textContent = `${seconds} detik`;
        }
    }

    updateTimer();
    setInterval(updateTimer, 1000);
});
</script>

@include('broadcasts.partials.progress-modal')
@endsection
