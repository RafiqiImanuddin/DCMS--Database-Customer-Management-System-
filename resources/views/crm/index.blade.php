@extends('layouts.app')
@section('title', 'CRM Follow-Up Broadcast')
@section('content')
@php
    $isGuest = auth()->check() && auth()->user()->isGuest();
    $activeStatus = strtoupper((string) request('status', ''));
@endphp

<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/10 px-2.5 py-0.5 text-xs font-bold text-emerald-700">
                <span class="size-2 rounded-full bg-emerald-500"></span>
                CRM Follow-Up
            </span>
            <span class="text-xs text-slate-400">&bull;</span>
            @if ($isManagerScope)
                <span class="inline-flex items-center rounded-full bg-indigo-50 border border-indigo-200 px-2.5 py-0.5 text-[11px] font-bold text-indigo-700">
                    Mode Manager: Semua Kode Admin Sosmed
                </span>
            @else
                <span class="inline-flex items-center rounded-full bg-sky-50 border border-sky-200 px-2.5 py-0.5 text-[11px] font-bold text-sky-700">
                    Mode Admin: {{ $userKodeSosmed !== '' ? $userKodeSosmed : 'Broadcast Pribadi' }}
                </span>
            @endif
        </div>
        <h1 class="mt-1 text-2xl font-black text-slate-900">CRM Follow-Up Hasil Broadcast</h1>
        <p class="mt-0.5 text-xs text-slate-500">Pantau balasan WhatsApp customer, kelola progres negosiasi tim, hingga Closing WIN atau Lose.</p>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        @if (! $isGuest)
            <form method="POST" action="{{ route('crm.sync') }}" class="inline">
                @csrf
                <button type="submit" class="inline-flex items-center gap-1.5 rounded-xl border border-indigo-200 bg-indigo-50 px-3.5 py-2 text-xs font-bold text-indigo-700 shadow-2xs transition hover:bg-indigo-100 cursor-pointer" title="Tarik data broadcast terkirim yang belum masuk ke daftar CRM">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                    <span>Sync Riwayat Broadcast</span>
                </button>
            </form>
            <a href="{{ route('crm.export', request()->except('page')) }}" class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white shadow-sm shadow-emerald-600/20 transition hover:bg-emerald-700">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                <span>Export Excel (.xlsx)</span>
            </a>
        @endif
    </div>
</div>

<!-- 9 KPI Summary Cards (Clickable Filter) -->
<div class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5 xl:grid-cols-9">
    <a href="{{ route('crm.index', request()->except(['status', 'page'])) }}" class="dcms-card p-4 border-l-4 border-l-brand-500 transition hover:shadow-md {{ $activeStatus === '' ? 'ring-2 ring-brand-500 bg-brand-50/50' : '' }}">
        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total CRM</div>
        <div class="mt-2 text-2xl font-black text-slate-900">{{ number_format($kpis['total'], 0, ',', '.') }}</div>
        <div class="mt-0.5 text-[11px] text-slate-500">Broadcast terkirim</div>
    </a>

    <a href="{{ route('crm.index', array_merge(request()->except('page'), ['status' => 'NEW'])) }}" class="dcms-card p-4 border-l-4 border-l-amber-500 transition hover:shadow-md {{ $activeStatus === 'NEW' ? 'ring-2 ring-amber-500 bg-amber-50/40' : '' }}">
        <div class="text-[11px] font-bold uppercase tracking-wider text-amber-700">New / Belum FU</div>
        <div class="mt-2 text-2xl font-black text-amber-700">{{ number_format($kpis['new'], 0, ',', '.') }}</div>
        <div class="mt-0.5 text-[11px] text-amber-600 font-semibold">Menunggu follow-up</div>
    </a>

    <a href="{{ route('crm.index', array_merge(request()->except('page'), ['status' => 'READ_ONLY'])) }}" class="dcms-card p-4 border-l-4 border-l-blue-500 transition hover:shadow-md {{ $activeStatus === 'READ_ONLY' ? 'ring-2 ring-blue-500 bg-blue-50/40' : '' }}">
        <div class="text-[11px] font-bold uppercase tracking-wider text-blue-700">Hanya Dibaca</div>
        <div class="mt-2 text-2xl font-black text-blue-700">{{ number_format($kpis['read_only'] ?? 0, 0, ',', '.') }}</div>
        <div class="mt-0.5 text-[11px] text-blue-600 font-semibold">Total dibaca: {{ $kpis['read_rate'] ?? 0 }}%</div>
    </a>

    <a href="{{ route('crm.index', array_merge(request()->except('page'), ['status' => 'RESPONDED'])) }}" class="dcms-card p-4 border-l-4 border-l-indigo-500 transition hover:shadow-md {{ $activeStatus === 'RESPONDED' ? 'ring-2 ring-indigo-500 bg-indigo-50/40' : '' }}">
        <div class="text-[11px] font-bold uppercase tracking-wider text-indigo-700">Responded</div>
        <div class="mt-2 text-2xl font-black text-indigo-700">{{ number_format($kpis['responded'], 0, ',', '.') }}</div>
        <div class="mt-0.5 text-[11px] text-indigo-600 font-semibold">Perlu balas / follow-up</div>
    </a>

    <a href="{{ route('crm.index', array_merge(request()->except('page'), ['status' => 'REPLIED'])) }}" class="dcms-card p-4 border-l-4 border-l-cyan-500 transition hover:shadow-md {{ $activeStatus === 'REPLIED' ? 'ring-2 ring-cyan-500 bg-cyan-50/40' : '' }}">
        <div class="text-[11px] font-bold uppercase tracking-wider text-cyan-700">Response Rate</div>
        <div class="mt-2 text-2xl font-black text-cyan-700">{{ $kpis['response_rate'] }}%</div>
        <div class="mt-0.5 text-[11px] text-slate-500">{{ number_format($kpis['responded_total'], 0, ',', '.') }}/{{ number_format($kpis['total'], 0, ',', '.') }} balas WA</div>
    </a>

    <a href="{{ route('crm.index', array_merge(request()->except('page'), ['status' => 'ON PROGRESS'])) }}" class="dcms-card p-4 border-l-4 border-l-sky-500 transition hover:shadow-md {{ str_starts_with($activeStatus, 'ON PROGRESS') ? 'ring-2 ring-sky-500 bg-sky-50' : '' }}">
        <div class="text-[11px] font-bold uppercase tracking-wider text-sky-800">On Progress</div>
        <div class="mt-2 text-2xl font-black text-sky-700">{{ number_format($kpis['progress'], 0, ',', '.') }}</div>
        <div class="mt-0.5 text-[11px] text-slate-500">Sedang negosiasi</div>
    </a>

    <a href="{{ route('crm.index', array_merge(request()->except('page'), ['status' => 'WIN'])) }}" class="dcms-card p-4 border-l-4 border-l-emerald-500 transition hover:shadow-md {{ $activeStatus === 'WIN' ? 'ring-2 ring-emerald-500 bg-emerald-50/40' : '' }}">
        <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-800">Closing WIN</div>
        <div class="mt-2 text-2xl font-black text-emerald-700">{{ number_format($kpis['win'], 0, ',', '.') }}</div>
        <div class="mt-0.5 text-[11px] text-slate-500">Deal transaksi</div>
    </a>

    <a href="{{ route('crm.index', array_merge(request()->except('page'), ['status' => 'LOSE'])) }}" class="dcms-card p-4 border-l-4 border-l-rose-500 transition hover:shadow-md {{ $activeStatus === 'LOSE' ? 'ring-2 ring-rose-500 bg-rose-50/40' : '' }}">
        <div class="text-[11px] font-bold uppercase tracking-wider text-rose-700">Lose</div>
        <div class="mt-2 text-2xl font-black text-rose-700">{{ number_format($kpis['lose'], 0, ',', '.') }}</div>
        <div class="mt-0.5 text-[11px] text-slate-500">Batal / tidak minat</div>
    </a>

    <div class="dcms-card p-4 border-l-4 border-l-purple-500 bg-purple-50/40">
        <div class="text-[11px] font-bold uppercase tracking-wider text-purple-800">Conversion Rate</div>
        <div class="mt-2 text-2xl font-black text-purple-700">{{ $kpis['closing_rate'] }}%</div>
        <div class="mt-0.5 text-[11px] text-slate-500">WIN · Dari balas: {{ $kpis['win_from_responded_rate'] }}%</div>
    </div>
</div>

<!-- Filter Bar -->
<div class="dcms-card mb-5 p-4">
    <form method="GET" action="{{ route('crm.index') }}" autocomplete="off" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-12 items-center">
        <div class="sm:col-span-2 lg:col-span-4">
            <input type="search" name="search" value="{{ request('search') }}" autocomplete="off" aria-autocomplete="none" autocorrect="off" autocapitalize="off" spellcheck="false" data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other" placeholder="Cari nama, no WA, pengirim, produk, feedback..." class="dcms-input py-2.5 text-xs">
        </div>

        <div class="lg:col-span-2">
            <select name="campaign" class="dcms-input py-2.5 text-xs font-semibold">
                <option value="">Semua Campaign</option>
                @foreach ($campaigns as $camp)
                    <option value="{{ $camp }}" @selected(request('campaign') === $camp)>{{ $camp }}</option>
                @endforeach
            </select>
        </div>

        <div class="lg:col-span-2">
            <select name="status" class="dcms-input py-2.5 text-xs font-semibold">
                <option value="">Semua Status</option>
                <option value="NEW" @selected($activeStatus === 'NEW')>New / Belum FU</option>
                <option value="READ_ONLY" @selected($activeStatus === 'READ_ONLY')>Hanya Dibaca (Tanpa Balas)</option>
                <option value="READ_ALL" @selected($activeStatus === 'READ_ALL')>Semua Dibaca (Baca + Balas)</option>
                <option value="RESPONDED" @selected($activeStatus === 'RESPONDED')>Responded (Menunggu FU)</option>
                <option value="REPLIED" @selected($activeStatus === 'REPLIED')>Semua Pernah Balas WA</option>
                <option value="ON PROGRESS" @selected($activeStatus === 'ON PROGRESS')>On Progress (Semua)</option>
                <option value="ON PROGRESS HOT" @selected($activeStatus === 'ON PROGRESS HOT')>On Progress Hot</option>
                <option value="ON PROGRESS MEDIUM" @selected($activeStatus === 'ON PROGRESS MEDIUM')>On Progress Medium</option>
                <option value="ON PROGRESS LOW" @selected($activeStatus === 'ON PROGRESS LOW')>On Progress Low</option>
                <option value="WIN" @selected($activeStatus === 'WIN')>Closing WIN</option>
                <option value="LOSE" @selected($activeStatus === 'LOSE')>Lose / Batal</option>
            </select>
        </div>

        @if ($isManagerScope)
            <div class="lg:col-span-2">
                <select name="kode_sosmed" class="dcms-input py-2.5 text-xs font-semibold">
                    <option value="">Semua Kode Sosmed</option>
                    @foreach ($kodeSosmedOptions as $kodeOpt)
                        <option value="{{ $kodeOpt }}" @selected(request('kode_sosmed') === $kodeOpt)>{{ $kodeOpt }}</option>
                    @endforeach
                </select>
            </div>
        @else
            <div class="lg:col-span-2">
                <select name="sender" class="dcms-input py-2.5 text-xs font-semibold">
                    <option value="">Semua Pengirim WA</option>
                    @foreach ($senderOptions as $snd)
                        <option value="{{ $snd }}" @selected(request('sender') === $snd)>{{ $snd }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <div class="lg:col-span-2 flex items-center gap-2">
            <button type="submit" class="dcms-primary-button flex-1 py-2.5 text-xs cursor-pointer">Filter</button>
            <a href="{{ route('crm.index') }}" class="rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs font-bold text-slate-600 hover:bg-slate-50 transition">Reset</a>
        </div>
    </form>

    @if ($isManagerScope && ! $isGuest)
        <form id="crm-bulk-assign-form" method="POST" action="{{ route('crm.bulk_assign') }}" class="mt-3 pt-3 border-t border-slate-100 hidden flex-wrap items-center gap-2.5">
            @csrf
            <span class="text-xs font-bold text-indigo-700"><span id="crm-selected-count">0</span> baris dipilih:</span>
            <select name="kode_sosmed" required class="dcms-input py-1.5 px-3 text-xs w-60 font-semibold">
                <option value="">-- Pilih Kode Admin Sosmed --</option>
                @foreach ($adminKodeList as $kode)
                    <option value="{{ $kode }}">{{ $kode }}</option>
                @endforeach
            </select>
            <button type="submit" class="rounded-xl bg-indigo-600 px-3.5 py-1.5 text-xs font-bold text-white hover:bg-indigo-700 transition cursor-pointer">Tetapkan ke Admin</button>
        </form>
    @endif
</div>

<!-- CRM Pipeline Table -->
<section class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[1280px] text-left text-xs">
            <thead class="border-b border-slate-200 bg-slate-50/90 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                <tr>
                    @if ($isManagerScope && ! $isGuest)
                        <th class="px-4 py-3.5 w-10 text-center">
                            <input type="checkbox" id="crm-select-all" class="rounded border-slate-300 text-indigo-600 cursor-pointer">
                        </th>
                    @endif
                    <th class="px-4 py-3.5">Pelanggan</th>
                    <th class="px-3 py-3.5">Campaign &amp; Waktu</th>
                    <th class="px-3 py-3.5">Produk &amp; Cabang</th>
                    <th class="px-3 py-3.5 text-center">Kode Sosmed</th>
                    <th class="px-3 py-3.5 text-center">Status &amp; Balasan</th>
                    <th class="px-3 py-3.5">Pengirim Broadcast</th>
                    <th class="px-4 py-3.5 min-w-[230px]">Feedback Follow-Up</th>
                    <th class="px-3 py-3.5 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($items as $item)
                    @php
                        $st = strtoupper(trim((string) $item->status));
                        $displayPhone = $isGuest ? \App\Support\DataMasker::maskPhone($item->phone_number) : $item->phone_number;
                        $pillClass = match (true) {
                            $st === 'WIN' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                            $st === 'RESPONDED' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                            $st === 'ON PROGRESS LOW' => 'bg-sky-50 text-sky-700 border-sky-200',
                            str_starts_with($st, 'ON PROGRESS') => 'bg-amber-50 text-amber-700 border-amber-200',
                            $st === 'LOSE' => 'bg-rose-50 text-rose-700 border-rose-200',
                            default => 'bg-slate-100 text-slate-700 border-slate-200',
                        };
                        $pillLabel = match ($st) {
                            'NEW' => 'New',
                            'RESPONDED' => 'Responded',
                            'ON PROGRESS HOT' => 'Progress Hot',
                            'ON PROGRESS MEDIUM' => 'Progress Med',
                            'ON PROGRESS LOW' => 'Progress Low',
                            'WIN' => 'Win',
                            'LOSE' => 'Lose',
                            default => $st,
                        };
                    @endphp
                    <tr class="hover:bg-slate-50/70 transition" data-crm-row="{{ $item->id }}">
                        @if ($isManagerScope && ! $isGuest)
                            <td class="px-4 py-3 text-center align-top">
                                <input type="checkbox" class="crm-row-checkbox rounded border-slate-300 text-indigo-600 cursor-pointer" value="{{ $item->id }}">
                            </td>
                        @endif
                        <td class="px-4 py-3 align-top">
                            <div class="font-bold text-slate-900">{{ $item->customer_name }}</div>
                            @if (! $isGuest && $item->phone_number)
                                <a href="https://wa.me/{{ $item->phone_number }}" target="_blank" rel="noopener" class="mt-0.5 inline-flex items-center gap-1 font-mono text-[11px] font-semibold text-emerald-600 hover:underline">
                                    <span class="size-1.5 rounded-full bg-emerald-500"></span>
                                    <span>{{ $displayPhone }}</span>
                                </a>
                            @else
                                <div class="mt-0.5 font-mono text-[11px] text-slate-500">{{ $displayPhone }}</div>
                            @endif
                            @if ($item->customer_code)
                                <div class="mt-0.5 font-mono text-[10px] text-slate-400">{{ $item->customer_code }}</div>
                            @endif
                        </td>
                        <td class="px-3 py-3 align-top max-w-[200px]">
                            <div class="font-bold text-slate-800 line-clamp-2" title="{{ $item->campaign_title }}">{{ $item->campaign_title ?: '-' }}</div>
                            <div class="mt-1 text-[10px] text-slate-400">{{ $item->broadcasted_at?->timezone('Asia/Makassar')->format('d M Y H:i') ?? '-' }} WITA</div>
                        </td>
                        <td class="px-3 py-3 align-top max-w-[210px]">
                            <div class="font-semibold text-slate-800 line-clamp-2">{{ $item->item_name ?: '-' }}</div>
                            @if ($item->cabang)
                                <span class="mt-1 inline-flex items-center rounded bg-sky-50 border border-sky-200 px-1.5 py-0.5 text-[10px] font-bold text-sky-700">{{ $item->cabang }}</span>
                            @endif
                        </td>
                        <td class="px-3 py-3 align-top text-center">
                            <span id="crm-kode-badge-{{ $item->id }}" class="inline-flex items-center rounded-lg bg-slate-100 border border-slate-200 px-2 py-0.5 font-mono text-[10px] font-bold text-slate-700">
                                {{ $item->kode_sosmed_norm ?: ($item->kode_sosmed ?: 'Belum Diatur') }}
                            </span>
                        </td>
                        <td class="px-3 py-3 align-top text-center">
                            <button type="button"
                                @disabled($isGuest)
                                onclick="openCrmEditModal({{ json_encode([
                                    'id' => $item->id,
                                    'customer_name' => $item->customer_name,
                                    'status' => $item->status,
                                    'pic_name' => $item->pic_name ?? '',
                                    'pic_phone' => $item->pic_phone ?? '',
                                    'report_ar' => $item->report_ar ?? '',
                                    'lose_reason' => $item->lose_reason ?? '',
                                    'kode_sosmed' => $item->kode_sosmed_norm ?: ($item->kode_sosmed ?? ''),
                                ]) }})"
                                id="crm-status-pill-{{ $item->id }}"
                                class="inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-[11px] font-bold transition {{ $pillClass }} {{ $isGuest ? 'cursor-default' : 'hover:scale-105 cursor-pointer' }}">
                                <span>{{ $pillLabel }}</span>
                            </button>
                            @php
                                $deliverySt = strtolower((string) ($item->broadcast_delivery_status ?? 'sent'));
                                $isReadOnlyRow = $st === 'NEW'
                                    && $item->last_reply_at === null
                                    && trim((string) $item->last_reply_snippet) === ''
                                    && ($deliverySt === 'read' || $item->broadcast_read_at !== null);
                            @endphp
                            @if ($item->last_reply_at)
                                <div class="mt-1 text-[10px] font-semibold text-indigo-700 truncate max-w-[150px] mx-auto" title="{{ $item->last_reply_snippet }}">
                                    Balasan: {{ $item->last_reply_snippet ?: $item->last_reply_at->diffForHumans() }}
                                </div>
                            @elseif ($isReadOnlyRow)
                                <div class="mt-1.5 inline-flex items-center gap-1 rounded-full border border-sky-200 bg-sky-50 px-2 py-0.5 text-[10px] font-bold text-sky-700" title="{{ $item->broadcast_read_at ? 'Dibaca pada ' . $item->broadcast_read_at->timezone('Asia/Makassar')->format('d M Y H:i') . ' WITA' : 'Pesan broadcast telah dibaca' }}">
                                    <span>✓✓</span>
                                    <span>Hanya Dibaca</span>
                                </div>
                                @if ($item->broadcast_read_at)
                                    <div class="mt-0.5 text-[9px] text-slate-400">{{ $item->broadcast_read_at->diffForHumans() }}</div>
                                @endif
                            @elseif ($deliverySt === 'delivered' && $st === 'NEW')
                                <div class="mt-1 text-[10px] font-medium text-slate-400">✓✓ Tersampaikan</div>
                            @endif
                            @if ($item->lose_reason && $st === 'LOSE')
                                <div class="mt-0.5 text-[10px] font-semibold text-rose-600">{{ $item->lose_reason }}</div>
                            @endif
                        </td>
                        <td class="px-3 py-3 align-top max-w-[190px]">
                            @php
                                $rawSender = trim((string) ($item->sender_display ?? ''));
                                $senderName = $rawSender;
                                $senderPhone = '';
                                if ($rawSender !== '' && preg_match('/^(.*?)\s*\(\+?([0-9*]{7,20})\)$/', $rawSender, $senderMatch)) {
                                    $senderName = trim($senderMatch[1]);
                                    $rawPhoneDigits = trim($senderMatch[2]);
                                    $senderPhone = $isGuest && ! str_contains($rawPhoneDigits, '*')
                                        ? ('+' . \App\Support\DataMasker::maskPhone($rawPhoneDigits))
                                        : ('+' . $rawPhoneDigits);
                                } elseif ($rawSender === '' && $item->user?->name) {
                                    $senderName = $item->user->name;
                                }
                                if ($senderName === '') {
                                    $senderName = $item->user?->name ?: '-';
                                }
                            @endphp
                            <div class="font-bold text-slate-800 truncate" title="{{ $senderName }}">{{ $senderName }}</div>
                            @if ($senderPhone !== '')
                                <div class="mt-0.5 font-mono text-[11px] font-semibold text-indigo-700">{{ $senderPhone }}</div>
                            @endif
                            @if ($item->report_ar)
                                <div class="mt-1 inline-flex items-center rounded bg-emerald-50 border border-emerald-200 px-1.5 py-0.5 font-mono text-[10px] font-bold text-emerald-700">AR: {{ $item->report_ar }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 align-top">
                            <textarea
                                rows="2"
                                @disabled($isGuest)
                                onblur="saveCrmFeedback({{ $item->id }}, this)"
                                placeholder="Tulis progres / catatan follow-up..."
                                class="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-brand-500 focus:bg-white focus:outline-none transition resize-y">{{ $item->feedback }}</textarea>
                            <div id="crm-fb-status-{{ $item->id }}" class="mt-0.5 text-[10px] text-slate-400 h-3.5"></div>
                        </td>
                        <td class="px-3 py-3 align-top text-center">
                            @if (! $isGuest)
                                <div class="inline-flex items-center gap-1">
                                    <button type="button"
                                        onclick="openCrmEditModal({{ json_encode([
                                            'id' => $item->id,
                                            'customer_name' => $item->customer_name,
                                            'status' => $item->status,
                                            'pic_name' => $item->pic_name ?? '',
                                            'pic_phone' => $item->pic_phone ?? '',
                                            'report_ar' => $item->report_ar ?? '',
                                            'lose_reason' => $item->lose_reason ?? '',
                                            'kode_sosmed' => $item->kode_sosmed_norm ?: ($item->kode_sosmed ?? ''),
                                        ]) }})"
                                        class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-50 transition cursor-pointer">
                                        Update
                                    </button>
                                    <form method="POST" action="{{ route('crm.destroy', $item) }}" class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="button" onclick="confirmForm(this, { title: 'Hapus Tiket CRM?', message: 'Tiket follow-up ini akan dihapus dari daftar CRM.', itemName: '{{ addslashes($item->customer_name) }}' })" class="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600 transition cursor-pointer" title="Hapus">
                                            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0"/></svg>
                                        </button>
                                    </form>
                                </div>
                            @else
                                <span class="text-slate-400">-</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ ($isManagerScope && ! $isGuest) ? 9 : 8 }}" class="px-6 py-12 text-center text-xs text-slate-400">
                            Belum ada data CRM Follow-Up. Data akan masuk otomatis saat broadcast dikirim, atau klik <strong>Sync Riwayat Broadcast</strong> di kanan atas.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-slate-100 bg-slate-50/60 px-5 py-3">
        {{ $items->links() }}
    </div>
</section>

<!-- Modal Update Progress CRM -->
<div id="crm-edit-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs" onclick="if(event.target === this) closeCrmEditModal()">
    <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-5 sm:p-6 shadow-2xl" onclick="event.stopPropagation()">
        <div class="flex items-start justify-between border-b border-slate-100 pb-3">
            <div>
                <h3 class="text-sm font-black text-slate-900">Update Progress Follow-Up CRM</h3>
                <p id="crm-modal-cust-name" class="text-xs font-semibold text-slate-500">-</p>
            </div>
            <button type="button" onclick="closeCrmEditModal()" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 cursor-pointer">✕</button>
        </div>

        <div class="mt-4 space-y-3 text-xs">
            <input type="hidden" id="crm-modal-id">
            <div>
                <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Status Pipeline</label>
                <select id="crm-modal-status" class="form-input-sm w-full border border-slate-200 px-3 py-2 text-xs">
                    <option value="NEW">New / Belum Follow-Up</option>
                    <option value="RESPONDED">Responded (Membalas WA)</option>
                    <option value="ON PROGRESS HOT">On Progress Hot</option>
                    <option value="ON PROGRESS MEDIUM">On Progress Medium</option>
                    <option value="ON PROGRESS LOW">On Progress Low</option>
                    <option value="WIN">Closing WIN (Deal)</option>
                    <option value="LOSE">Lose (Batal / Tidak Minat)</option>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Nama PIC Follow-Up</label>
                    <input type="text" id="crm-modal-pic-name" placeholder="Nama staf/admin" class="dcms-input py-2 px-3 text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">No. WA PIC</label>
                    <input type="text" id="crm-modal-pic-phone" placeholder="0812..." class="dcms-input py-2 px-3 text-xs">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Report No. AR (Jika WIN)</label>
                    <input type="text" id="crm-modal-ar" placeholder="Contoh: 260330762" class="dcms-input py-2 px-3 text-xs font-mono">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Alasan Lose (Jika LOSE)</label>
                    <input type="text" id="crm-modal-lose-reason" placeholder="Harga / Stok / Kredit" class="dcms-input py-2 px-3 text-xs">
                </div>
            </div>

            @if ($isManagerScope)
                <div>
                    <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Assign Kode Admin Sosmed</label>
                    <select id="crm-modal-kode-sosmed" class="dcms-input py-2 px-3 text-xs font-semibold">
                        <option value="">-- Belum Diatur --</option>
                        @foreach ($adminKodeList as $kode)
                            <option value="{{ $kode }}">{{ $kode }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>

        <div class="mt-5 flex items-center justify-end gap-2 border-t border-slate-100 pt-3">
            <button type="button" onclick="closeCrmEditModal()" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer">Batal</button>
            <button type="button" id="crm-modal-save-btn" onclick="submitCrmEditModal()" class="dcms-primary-button px-4 py-2 text-xs cursor-pointer">Simpan Perubahan</button>
        </div>
    </div>
</div>

<script>
function openCrmEditModal(data) {
    const modal = document.getElementById('crm-edit-modal');
    if (!modal) return;
    document.getElementById('crm-modal-id').value = data.id;
    document.getElementById('crm-modal-cust-name').textContent = data.customer_name || '-';
    document.getElementById('crm-modal-status').value = data.status || 'NEW';
    document.getElementById('crm-modal-pic-name').value = data.pic_name || '';
    document.getElementById('crm-modal-pic-phone').value = data.pic_phone || '';
    document.getElementById('crm-modal-ar').value = data.report_ar || '';
    document.getElementById('crm-modal-lose-reason').value = data.lose_reason || '';
    const kodeEl = document.getElementById('crm-modal-kode-sosmed');
    if (kodeEl) {
        const val = data.kode_sosmed || '';
        if (val !== '' && !Array.from(kodeEl.options).some(opt => opt.value === val)) {
            const extraOpt = document.createElement('option');
            extraOpt.value = val;
            extraOpt.textContent = val;
            kodeEl.appendChild(extraOpt);
        }
        kodeEl.value = val;
    }

    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function closeCrmEditModal() {
    const modal = document.getElementById('crm-edit-modal');
    if (!modal) return;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}

async function submitCrmEditModal() {
    const id = document.getElementById('crm-modal-id').value;
    const btn = document.getElementById('crm-modal-save-btn');
    if (!id) return;

    if (btn) btn.disabled = true;
    const payload = {
        status: document.getElementById('crm-modal-status').value,
        pic_name: document.getElementById('crm-modal-pic-name').value.trim(),
        pic_phone: document.getElementById('crm-modal-pic-phone').value.trim(),
        report_ar: document.getElementById('crm-modal-ar').value.trim(),
        lose_reason: document.getElementById('crm-modal-lose-reason').value.trim(),
    };
    const kodeEl = document.getElementById('crm-modal-kode-sosmed');
    if (kodeEl) payload.kode_sosmed = kodeEl.value.trim();

    try {
        const res = await fetch(`{{ url('/crm') }}/${id}`, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify(payload)
        });
        const json = await res.json();
        if (!res.ok || !json.success) {
            throw new Error(json.message || 'Gagal memperbarui data CRM.');
        }
        window.location.reload();
    } catch (err) {
        alert(err.message || 'Gagal menyimpan perubahan.');
        if (btn) btn.disabled = false;
    }
}

async function saveCrmFeedback(id, textareaEl) {
    const statusEl = document.getElementById(`crm-fb-status-${id}`);
    if (statusEl) {
        statusEl.textContent = 'Menyimpan...';
        statusEl.className = 'mt-0.5 text-[10px] text-slate-400 h-3.5';
    }

    try {
        const res = await fetch(`{{ url('/crm') }}/${id}`, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({ feedback: textareaEl.value.trim() })
        });
        const json = await res.json();
        if (!res.ok || !json.success) {
            throw new Error(json.message || 'Gagal menyimpan');
        }
        if (statusEl) {
            statusEl.textContent = '✓ Tersimpan';
            statusEl.className = 'mt-0.5 text-[10px] font-semibold text-emerald-600 h-3.5';
        }
    } catch (err) {
        if (statusEl) {
            statusEl.textContent = '✕ Gagal simpan';
            statusEl.className = 'mt-0.5 text-[10px] font-semibold text-rose-600 h-3.5';
        }
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const selectAll = document.getElementById('crm-select-all');
    const bulkForm = document.getElementById('crm-bulk-assign-form');
    const countEl = document.getElementById('crm-selected-count');

    function syncBulkForm() {
        if (!bulkForm) return;
        const checked = Array.from(document.querySelectorAll('.crm-row-checkbox:checked'));
        if (countEl) countEl.textContent = checked.length;

        bulkForm.querySelectorAll('input[name="ids[]"]').forEach(el => el.remove());
        checked.forEach(cb => {
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'ids[]';
            hidden.value = cb.value;
            bulkForm.appendChild(hidden);
        });

        bulkForm.classList.toggle('hidden', checked.length === 0);
        bulkForm.classList.toggle('flex', checked.length > 0);
    }

    if (selectAll) {
        selectAll.addEventListener('change', () => {
            document.querySelectorAll('.crm-row-checkbox').forEach(cb => {
                cb.checked = selectAll.checked;
            });
            syncBulkForm();
        });
    }

    document.querySelectorAll('.crm-row-checkbox').forEach(cb => {
        cb.addEventListener('change', syncBulkForm);
    });
});
</script>
@endsection
