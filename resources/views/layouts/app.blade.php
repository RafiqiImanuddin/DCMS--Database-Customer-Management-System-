<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ trim($__env->yieldContent('tab_title')) ?: (trim($__env->yieldContent('title')) ? trim($__env->yieldContent('title')) . ' - DCMS - SOSMED' : 'DCMS - SOSMED') }}</title>
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/gadgetmart-logo.png') }}?v={{ @filemtime(public_path('images/gadgetmart-logo.png')) ?: '1.0' }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('images/gadgetmart-logo.png') }}?v={{ @filemtime(public_path('images/gadgetmart-logo.png')) ?: '1.0' }}">
    <link rel="shortcut icon" href="{{ asset('images/gadgetmart-logo.png') }}?v={{ @filemtime(public_path('images/gadgetmart-logo.png')) ?: '1.0' }}">
    <link rel="apple-touch-icon" href="{{ asset('images/gadgetmart-logo.png') }}?v={{ @filemtime(public_path('images/gadgetmart-logo.png')) ?: '1.0' }}">
    @yield('head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script>
        (function() {
            try {
                if (localStorage.getItem('dcms_sidebar_collapsed') === '1' && window.innerWidth >= 768) {
                    document.documentElement.classList.add('sidebar-collapsed');
                }
                if (localStorage.getItem('dcms_theme') === 'dark') {
                    document.documentElement.classList.add('dark');
                }
            } catch (e) {}
        })();
        window.__dcmsDebounceTimers = window.__dcmsDebounceTimers || {};
        window.dcmsDebounce = function(key, fn, wait) {
            clearTimeout(window.__dcmsDebounceTimers[key]);
            window.__dcmsDebounceTimers[key] = setTimeout(fn, typeof wait === 'number' ? wait : 120);
        };
    </script>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900">
    <div class="flex min-h-screen">
        @include('layouts.sidebar')
        <div id="sidebar-overlay" onclick="if(window.toggleDcmsSidebar){window.toggleDcmsSidebar(false)}" class="fixed inset-0 z-40 hidden bg-slate-950/50 backdrop-blur-sm md:hidden"></div>
        <main class="min-w-0 flex-1">
            <header class="sticky top-0 z-30 border-b border-slate-200/80 bg-white px-4 py-3 md:px-8">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <button id="sidebar-toggle" onclick="if(window.toggleDcmsSidebar){window.toggleDcmsSidebar()}" type="button" class="grid size-10 place-items-center rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition shadow-2xs cursor-pointer" aria-label="Toggle Sidebar" title="Buka / Tutup Sidebar (klik atau Ctrl+B / Alt+S)">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                        </button>
                        <div><div class="text-sm font-bold text-slate-900">@yield('title')</div><div class="hidden text-xs text-slate-400 sm:block">DCMS - SOSMED</div></div>
                    </div>
                    <div class="flex items-center gap-2 sm:gap-3">
                        @php
                            $hasLoginAsRoutes = \Illuminate\Support\Facades\Route::has('settings.users.login_as')
                                && \Illuminate\Support\Facades\Route::has('settings.users.leave_impersonation');
                            $canUseLoginAs = $hasLoginAsRoutes
                                && auth()->check()
                                && (auth()->user()->isSuperAdmin() || session()->has('impersonator_id'));
                            $loginAsCandidates = $canUseLoginAs
                                ? \App\Models\User::query()
                                    ->where('role', '!=', 'superadmin')
                                    ->orderByRaw("CASE role WHEN 'manager' THEN 1 WHEN 'admin' THEN 2 WHEN 'user' THEN 3 ELSE 4 END")
                                    ->orderBy('kode_sosmed_norm')
                                    ->orderBy('name')
                                    ->get(['id', 'name', 'email', 'username', 'role', 'kode_sosmed_norm'])
                                : collect();
                        @endphp
                        @if ($canUseLoginAs)
                            <div class="relative" id="dcms-login-as-wrapper">
                                <button type="button"
                                        id="dcms-login-as-btn"
                                        onclick="window.toggleLoginAsMenu && window.toggleLoginAsMenu(event)"
                                        class="inline-flex items-center gap-1.5 rounded-xl border {{ session()->has('impersonator_id') ? 'border-purple-300 bg-purple-50 text-purple-800' : 'border-indigo-200 bg-indigo-50/70 text-indigo-700' }} px-3 py-2 text-xs font-bold shadow-sm transition hover:opacity-90 cursor-pointer"
                                        title="Pindah ke akun lain tanpa logout (Login As)">
                                    <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z"/></svg>
                                    <span class="hidden sm:inline">{{ session()->has('impersonator_id') ? 'Ganti Akun' : 'Login As' }}</span>
                                    <span class="rounded bg-white/80 px-1.5 py-0.2 text-[10px] font-black">{{ $loginAsCandidates->count() }}</span>
                                    <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5"/></svg>
                                </button>

                                <div id="dcms-login-as-dropdown" class="hidden absolute right-0 mt-2 w-72 sm:w-80 rounded-2xl border border-slate-200 bg-white shadow-2xl z-50 overflow-hidden">
                                    <div class="border-b border-slate-100 bg-slate-50 px-3.5 py-2.5">
                                        <div class="flex items-center justify-between gap-2 mb-2">
                                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-600">Login As (Tanpa Logout)</span>
                                            @if (session()->has('impersonator_id'))
                                                <form method="POST" action="{{ route('settings.users.leave_impersonation') }}">
                                                    @csrf
                                                    <button type="submit" class="rounded-lg bg-purple-600 px-2 py-1 text-[10px] font-bold text-white hover:bg-purple-700 cursor-pointer">
                                                        ← Kembali Superadmin
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                        <input type="text"
                                               id="dcms-login-as-search"
                                               autocomplete="off"
                                               oninput="window.filterLoginAsList && window.filterLoginAsList(this.value)"
                                               placeholder="Cari nama, sosmed, atau email..."
                                               class="w-full rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-700 focus:border-indigo-400 focus:outline-none">
                                    </div>
                                    <div id="dcms-login-as-list" class="max-h-72 overflow-y-auto divide-y divide-slate-100 p-1.5">
                                        @forelse ($loginAsCandidates as $cand)
                                            @php $isCurrentAcc = auth()->id() === $cand->id; @endphp
                                            <form method="POST"
                                                  action="{{ route('settings.users.login_as', $cand) }}"
                                                  class="dcms-login-as-item"
                                                  data-search="{{ strtolower($cand->name.' '.$cand->email.' '.($cand->username ?? '').' '.($cand->kode_sosmed_norm ?? '').' '.$cand->role) }}">
                                                @csrf
                                                <button type="submit"
                                                        @disabled($isCurrentAcc)
                                                        class="w-full text-left flex items-center justify-between gap-2 rounded-xl px-3 py-2 text-xs transition {{ $isCurrentAcc ? 'bg-purple-50 text-purple-900 font-bold cursor-default' : 'hover:bg-indigo-50/70 text-slate-700 cursor-pointer' }}">
                                                    <div class="min-w-0">
                                                        <div class="font-bold truncate">{{ $cand->name }}</div>
                                                        <div class="text-[10px] text-slate-500 truncate">
                                                            {{ $cand->username ?: $cand->email }}
                                                            @if (!empty($cand->kode_sosmed_norm))
                                                                • <span class="font-mono font-bold text-indigo-700">{{ $cand->kode_sosmed_norm }}</span>
                                                            @endif
                                                        </div>
                                                    </div>
                                                    <span class="shrink-0 rounded-md px-1.5 py-0.5 text-[10px] font-bold uppercase {{ $isCurrentAcc ? 'bg-purple-600 text-white' : ($cand->role === 'manager' ? 'bg-emerald-100 text-emerald-700' : ($cand->role === 'admin' ? 'bg-indigo-100 text-indigo-700' : 'bg-slate-100 text-slate-600')) }}">
                                                        {{ $isCurrentAcc ? 'Aktif' : $cand->role }}
                                                    </span>
                                                </button>
                                            </form>
                                        @empty
                                            <div class="px-3 py-4 text-center text-xs text-slate-400">Belum ada akun non-Superadmin.</div>
                                        @endforelse
                                    </div>
                                </div>
                            </div>
                        @endif
                        <button id="dcms-theme-toggle" type="button" onclick="window.toggleDcmsTheme && window.toggleDcmsTheme()" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-slate-600 shadow-sm transition hover:border-slate-300 hover:bg-slate-50 cursor-pointer" title="Ganti Tema (Light / Dark Mode)" aria-label="Ganti Tema Light atau Dark Mode">
                            <svg id="dcms-theme-icon-moon" class="size-4 text-slate-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z"/></svg>
                            <svg id="dcms-theme-icon-sun" class="hidden size-4 text-amber-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z"/></svg>
                            <span id="dcms-theme-label" class="hidden sm:inline">Dark</span>
                        </button>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-slate-600 shadow-sm hover:border-slate-300 hover:bg-slate-50"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 17l5-5-5-5m5 5H3m11 9h4a3 3 0 0 0 3-3V6a3 3 0 0 0-3-3h-4"/></svg><span class="hidden sm:inline">Keluar</span></button>
                        </form>
                    </div>
                </div>
            </header>
            <div class="@yield('container-class', 'mx-auto max-w-[1600px] p-4 md:p-8')">
                @if (session()->has('impersonator_id') && auth()->check() && \Illuminate\Support\Facades\Route::has('settings.users.leave_impersonation'))
                    <div class="mb-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-2xl border border-purple-300 bg-purple-50/90 px-4 py-3 text-xs text-purple-950 shadow-sm">
                        <div class="flex items-center gap-2.5">
                            <span class="grid size-6 shrink-0 place-items-center rounded-lg bg-purple-600 font-black text-white text-[11px]">👁️</span>
                            <div>
                                <span class="font-bold">Mode Login As Aktif ({{ session('impersonator_name', 'Superadmin') }}):</span>
                                <span class="text-purple-800">
                                    Anda sedang masuk sebagai <strong>{{ auth()->user()->name }}</strong>
                                    ({{ strtoupper(auth()->user()->role ?? 'user') }}{{ auth()->user()->kode_sosmed_norm ? ' • '.auth()->user()->kode_sosmed_norm : '' }}).
                                </span>
                            </div>
                        </div>
                        <form method="POST" action="{{ route('settings.users.leave_impersonation') }}" class="shrink-0">
                            @csrf
                            <button type="submit" class="inline-flex items-center gap-1.5 rounded-xl bg-purple-600 px-3.5 py-2 text-xs font-bold text-white shadow-xs hover:bg-purple-700 transition cursor-pointer">
                                <span>← Kembali ke Akun Superadmin</span>
                            </button>
                        </form>
                    </div>
                @endif
                @if (auth()->check() && auth()->user()->isGuest())
                    <div class="mb-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-2xl border border-amber-300 bg-amber-50/90 px-4 py-3 text-xs text-amber-900 shadow-sm">
                        <div class="flex items-center gap-2.5">
                            <span class="grid size-6 shrink-0 place-items-center rounded-lg bg-amber-500 font-black text-white text-[11px]">!</span>
                            <div>
                                <span class="font-bold">Mode Tamu (Guest • Read-Only):</span>
                                <span class="text-amber-800"> Anda dapat meninjau seluruh menu sistem. Fitur modifikasi (tambah/edit/hapus) dinonaktifkan dan data pribadi (No. HP Konsumen, Pricelist & Pencapaian) disensor.</span>
                            </div>
                        </div>
                        <span class="inline-flex items-center gap-1.5 self-start sm:self-auto rounded-full bg-amber-200/70 px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-amber-900">
                            🔒 Mode Aman
                        </span>
                    </div>
                @endif
                @if (session('success'))
                    <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>
                @endif
                @if (session('error'))
                    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
                @endif
                @yield('content')
            </div>
        </main>
    </div>

    <!-- Reusable Confirmation & Alert Modal (Modern UI) -->
    <div id="dcms-confirm-modal" class="fixed inset-0 z-[999999] hidden items-center justify-center p-4" aria-modal="true" role="dialog">
        <!-- Backdrop with Blur -->
        <div id="dcms-confirm-backdrop" onclick="closeConfirmModal(false)" class="fixed inset-0 bg-slate-950/60 backdrop-blur-sm transition-opacity duration-200 opacity-0 cursor-pointer"></div>

        <!-- Modal Box -->
        <div id="dcms-confirm-panel" class="relative z-10 w-full max-w-md transform overflow-hidden rounded-3xl bg-white p-6 shadow-2xl transition-all duration-200 scale-95 opacity-0 border border-slate-100">
            <!-- Close button -->
            <button type="button" onclick="closeConfirmModal(false)" class="absolute right-4 top-4 rounded-xl p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 transition cursor-pointer" aria-label="Tutup">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>

            <div class="flex items-start gap-4">
                <!-- Icon Badge -->
                <div id="dcms-confirm-icon-bg" class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-rose-50 border border-rose-100 text-rose-600 shadow-xs">
                    <svg id="dcms-confirm-icon-danger" class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                    <svg id="dcms-confirm-icon-warning" class="hidden size-6 text-amber-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/>
                    </svg>
                    <svg id="dcms-confirm-icon-broadcast" class="hidden size-6 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 12L3.269 3.126A59.768 59.768 0 0121.485 12 59.77 59.77 0 013.27 20.876L5.999 12zm0 0h7.5"/>
                    </svg>
                    <svg id="dcms-confirm-icon-success" class="hidden size-6 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <svg id="dcms-confirm-icon-info" class="hidden size-6 text-indigo-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z"/>
                    </svg>
                </div>

                <!-- Text Content -->
                <div class="flex-1 pr-4 min-w-0">
                    <h3 id="dcms-confirm-title" class="text-base font-black text-slate-900 tracking-tight">Konfirmasi Tindakan</h3>
                    <p id="dcms-confirm-message" class="mt-1.5 text-xs text-slate-600 leading-relaxed whitespace-pre-line">Data yang dihapus tidak dapat dipulihkan kembali.</p>

                    <!-- Optional Item Highlight -->
                    <div id="dcms-confirm-item-box" class="mt-3 hidden rounded-xl border border-slate-100 bg-slate-50/80 px-3 py-2 text-xs text-slate-700">
                        <span class="text-slate-400 text-[11px] block">Target:</span>
                        <span id="dcms-confirm-item-name" class="font-bold text-slate-900 break-all text-xs"></span>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="mt-6 flex items-center justify-end gap-2.5 pt-4 border-t border-slate-100">
                <button type="button" id="dcms-cancel-btn" onclick="closeConfirmModal(false)" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-bold text-slate-700 shadow-2xs hover:bg-slate-50 transition">
                    Batal
                </button>
                <button type="button" id="dcms-confirm-btn" class="inline-flex items-center gap-1.5 rounded-xl bg-rose-600 px-5 py-2.5 text-xs font-bold text-white shadow-md shadow-rose-600/25 hover:bg-rose-500 focus:ring-2 focus:ring-rose-500/20 transition">
                    <span id="dcms-confirm-btn-text">Ya, Hapus Sekarang</span>
                </button>
            </div>
        </div>
    </div>

    <script>
    let currentConfirmCallback = null;
    let currentCancelCallback = null;

    function openConfirmModal(options = {}) {
        const modal = document.getElementById('dcms-confirm-modal');
        const backdrop = document.getElementById('dcms-confirm-backdrop');
        const panel = document.getElementById('dcms-confirm-panel');
        if (!modal || !backdrop || !panel) return;

        document.getElementById('dcms-confirm-title').textContent = options.title || 'Konfirmasi Tindakan';
        document.getElementById('dcms-confirm-message').textContent = options.message || 'Apakah Anda yakin ingin melanjutkan tindakan ini?';

        const itemBox = document.getElementById('dcms-confirm-item-box');
        const itemName = document.getElementById('dcms-confirm-item-name');
        if (options.itemName) {
            itemName.textContent = options.itemName;
            itemBox.classList.remove('hidden');
        } else {
            itemBox.classList.add('hidden');
        }

        const cancelBtn = document.getElementById('dcms-cancel-btn');
        if (cancelBtn) {
            cancelBtn.classList.toggle('hidden', options.mode === 'alert');
            cancelBtn.textContent = options.cancelText || 'Batal';
        }

        const confirmBtn = document.getElementById('dcms-confirm-btn');
        const confirmBtnText = document.getElementById('dcms-confirm-btn-text');
        confirmBtnText.textContent = options.confirmText || (options.mode === 'alert' ? 'Mengerti' : 'Ya, Lanjutkan');

        const icons = {
            danger: document.getElementById('dcms-confirm-icon-danger'),
            warning: document.getElementById('dcms-confirm-icon-warning'),
            broadcast: document.getElementById('dcms-confirm-icon-broadcast'),
            success: document.getElementById('dcms-confirm-icon-success'),
            info: document.getElementById('dcms-confirm-icon-info'),
        };
        const iconBg = document.getElementById('dcms-confirm-icon-bg');

        const themeMap = {
            warning: {
                bg: 'flex size-12 shrink-0 items-center justify-center rounded-2xl bg-amber-50 border border-amber-100 text-amber-600 shadow-xs',
                btn: 'inline-flex items-center gap-1.5 rounded-xl bg-amber-600 px-5 py-2.5 text-xs font-bold text-white shadow-md shadow-amber-600/25 hover:bg-amber-500 focus:ring-2 focus:ring-amber-500/20 transition cursor-pointer',
            },
            broadcast: {
                bg: 'flex size-12 shrink-0 items-center justify-center rounded-2xl bg-emerald-50 border border-emerald-100 text-emerald-600 shadow-xs',
                btn: 'inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-5 py-2.5 text-xs font-bold text-white shadow-md shadow-emerald-600/25 hover:bg-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition cursor-pointer',
            },
            success: {
                bg: 'flex size-12 shrink-0 items-center justify-center rounded-2xl bg-emerald-50 border border-emerald-100 text-emerald-600 shadow-xs',
                btn: 'inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-5 py-2.5 text-xs font-bold text-white shadow-md shadow-emerald-600/25 hover:bg-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition cursor-pointer',
            },
            info: {
                bg: 'flex size-12 shrink-0 items-center justify-center rounded-2xl bg-indigo-50 border border-indigo-100 text-indigo-600 shadow-xs',
                btn: 'inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 px-5 py-2.5 text-xs font-bold text-white shadow-md shadow-indigo-600/25 hover:bg-indigo-500 focus:ring-2 focus:ring-indigo-500/20 transition cursor-pointer',
            },
            danger: {
                bg: 'flex size-12 shrink-0 items-center justify-center rounded-2xl bg-rose-50 border border-rose-100 text-rose-600 shadow-xs',
                btn: 'inline-flex items-center gap-1.5 rounded-xl bg-rose-600 px-5 py-2.5 text-xs font-bold text-white shadow-md shadow-rose-600/25 hover:bg-rose-500 focus:ring-2 focus:ring-rose-500/20 transition cursor-pointer',
            },
        };

        const type = themeMap[options.type] ? options.type : 'danger';
        Object.entries(icons).forEach(([key, el]) => {
            if (el) el.classList.toggle('hidden', key !== type);
        });
        iconBg.className = themeMap[type].bg;
        confirmBtn.className = themeMap[type].btn;

        currentConfirmCallback = options.onConfirm || null;
        currentCancelCallback = options.onCancel || null;

        modal.classList.remove('hidden');
        modal.classList.add('flex');

        requestAnimationFrame(() => {
            backdrop.classList.remove('opacity-0');
            backdrop.classList.add('opacity-100');
            panel.classList.remove('scale-95', 'opacity-0');
            panel.classList.add('scale-100', 'opacity-100');
        });
    }

    function closeConfirmModal(confirmed = false) {
        const modal = document.getElementById('dcms-confirm-modal');
        const backdrop = document.getElementById('dcms-confirm-backdrop');
        const panel = document.getElementById('dcms-confirm-panel');
        if (!modal || !backdrop || !panel) return;

        const cancelCb = !confirmed ? currentCancelCallback : null;
        currentConfirmCallback = null;
        currentCancelCallback = null;

        backdrop.classList.remove('opacity-100');
        backdrop.classList.add('opacity-0');
        panel.classList.remove('scale-100', 'opacity-100');
        panel.classList.add('scale-95', 'opacity-0');

        setTimeout(() => {
            modal.classList.remove('flex');
            modal.classList.add('hidden');
            if (typeof cancelCb === 'function') cancelCb();
        }, 200);
    }

    function dcmsConfirm(optionsOrMessage = {}) {
        const opts = typeof optionsOrMessage === 'string'
            ? { message: optionsOrMessage, type: 'warning', title: 'Konfirmasi', confirmText: 'Ya, Lanjutkan' }
            : optionsOrMessage;

        return new Promise((resolve) => {
            openConfirmModal({
                title: opts.title || 'Konfirmasi Tindakan',
                message: opts.message || 'Apakah Anda yakin ingin melanjutkan?',
                itemName: opts.itemName || '',
                confirmText: opts.confirmText || 'Ya, Lanjutkan',
                cancelText: opts.cancelText || 'Batal',
                type: opts.type || 'info',
                mode: 'confirm',
                onConfirm: () => resolve(true),
                onCancel: () => resolve(false),
            });
        });
    }

    function dcmsAlert(message, options = {}) {
        const raw = String(message ?? '').trim();
        let inferredType = options.type || null;
        let cleanMsg = raw;

        if (!inferredType) {
            if (raw.startsWith('✅') || /\b(berhasil|sukses|tersimpan|sinkron)\b/i.test(raw)) {
                inferredType = 'success';
            } else if (raw.startsWith('❌') || /\b(gagal|error|kendala|tidak valid|tidak ditemukan|belum)\b/i.test(raw)) {
                inferredType = 'danger';
            } else if (/^(silakan|masukkan|pilih|harus)/i.test(raw)) {
                inferredType = 'warning';
            } else {
                inferredType = 'info';
            }
        }

        cleanMsg = cleanMsg.replace(/^[✅❌⚠️]\s*/u, '');
        const defaultTitles = {
            success: 'Berhasil',
            danger: 'Terjadi Kendala',
            warning: 'Perhatian',
            info: 'Informasi',
            broadcast: 'Broadcast WhatsApp',
        };

        return new Promise((resolve) => {
            openConfirmModal({
                title: options.title || defaultTitles[inferredType] || 'Informasi',
                message: cleanMsg,
                confirmText: options.confirmText || 'Mengerti',
                type: inferredType,
                mode: 'alert',
                onConfirm: () => resolve(),
                onCancel: () => resolve(),
            });
        });
    }

    // Override native browser alert globally so no plain OS dialog appears
    window.alert = function(msg) {
        dcmsAlert(msg);
    };

    document.getElementById('dcms-confirm-btn')?.addEventListener('click', function() {
        const cb = currentConfirmCallback;
        closeConfirmModal(true);
        if (typeof cb === 'function') {
            cb();
        }
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const modal = document.getElementById('dcms-confirm-modal');
            if (modal && !modal.classList.contains('hidden')) {
                closeConfirmModal(false);
            }
        }
    });

    function confirmForm(buttonOrForm, options = {}) {
        const form = buttonOrForm.tagName === 'FORM' ? buttonOrForm : buttonOrForm.closest('form');
        if (!form) return;

        try {
            openConfirmModal({
                title: options.title || 'Konfirmasi Hapus Data',
                message: options.message || 'Apakah Anda yakin ingin menghapus data ini secara permanen dari sistem?',
                itemName: options.item || options.itemName || '',
                confirmText: options.confirmText || 'Ya, Hapus Sekarang',
                type: options.type || 'danger',
                onConfirm: () => {
                    const btn = form.querySelector('button[type="button"], button[type="submit"]') || (buttonOrForm.tagName === 'BUTTON' ? buttonOrForm : null);
                    if (btn) {
                        btn.disabled = true;
                        btn.classList.add('opacity-60', 'cursor-not-allowed');
                        btn.innerHTML = '<span class="inline-flex items-center gap-1.5"><svg class="animate-spin size-3.5" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg> Memproses...</span>';
                    }
                    form.submit();
                }
            });
        } catch (err) {
            console.error('Modal error, using fallback confirm:', err);
            const promptText = (options.title ? options.title + '\n' : '') + (options.itemName ? 'Item: ' + options.itemName + '\n' : '') + (options.message || 'Apakah Anda yakin?');
            if (window.confirm(promptText)) {
                form.submit();
            }
        }
    }
    </script>
    @if (session('show_login_guidance') && auth()->check())
        @php
            session()->forget('show_login_guidance');
        @endphp
        @include('guidance._login_modal')
    @endif

    {{-- Global Anti-Autofill Protection untuk Seluruh Kolom Pencarian DCMS --}}
    <script>
    (function initDcmsSearchAntiAutofill() {
        const currentUserEmail = {{ auth()->check() ? json_encode(auth()->user()->email) : "''" }};

        function sanitizeAllSearchInputs() {
            const selectors = [
                'input[type="search"]',
                'input[name="search"]',
                'input[name="q"]',
                'input[name*="search" i]',
                'input[name*="cari" i]',
                'input[id*="search" i]',
                'input[id*="cari" i]',
                'input[placeholder*="cari" i]',
                'input[placeholder*="search" i]'
            ];

            const inputs = document.querySelectorAll(selectors.join(','));
            inputs.forEach(inp => {
                // Pastikan bukan input di dalam modal edit user atau profil akun
                if (inp.closest('#userFormModal, #profileFormModal, form[action*="profile"], form[action*="users"]')) {
                    return;
                }

                // Pasang atribut anti-autofill tanpa memicu Password Manager Chrome (hindari 'new-password')
                if (inp.getAttribute('autocomplete') !== 'off') {
                    inp.setAttribute('autocomplete', 'off');
                }
                inp.setAttribute('aria-autocomplete', 'none');
                inp.setAttribute('autocorrect', 'off');
                inp.setAttribute('autocapitalize', 'off');
                inp.setAttribute('spellcheck', 'false');
                inp.setAttribute('data-lpignore', 'true');
                inp.setAttribute('data-1p-ignore', 'true');
                inp.setAttribute('data-bwignore', 'true');
                inp.setAttribute('data-form-type', 'other');

                const parentForm = inp.closest('form');
                if (parentForm && !parentForm.querySelector('input[type="password"]')) {
                    parentForm.setAttribute('autocomplete', 'off');
                }

                const val = (inp.value || '').trim();
                // Deteksi jika terisi email akun atau password manager autofill
                const isAutofilledEmail = currentUserEmail && val.toLowerCase() === currentUserEmail.toLowerCase();
                const isGenericEmail = val.includes('@') && (val.includes('.com') || val.includes('.id') || val.includes('.net') || val.includes('admin'));

                if (isAutofilledEmail || isGenericEmail) {
                    inp.value = '';
                    inp.dispatchEvent(new Event('input', { bubbles: true }));
                    inp.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', sanitizeAllSearchInputs);
        } else {
            sanitizeAllSearchInputs();
        }

        // Loop interval untuk menangkal autofill Chrome yang terinjeksi setelah delay
        [50, 150, 300, 600, 1000, 1800, 3000].forEach(delay => {
            setTimeout(sanitizeAllSearchInputs, delay);
        });
    })();
    </script>

    {{-- Global DCMS Route Masker: Pastikan URL di address bar browser SELALU bertopeng xxxx-xxxx-xxxx --}}
    <script>
    (function enforceMaskedRouteInBrowser() {
        const maskedToken = @json(\App\Support\RouteCipher::encodeForCurrentRequest(request()));
        const currentActiveTab = {{ (int) (\App\Support\RouteCipher::resolveWorkspaceTab(request()) ?? 0) }};
        const workspaceTokens = @json(\App\Support\WorkspaceUrlCipher::allTokens());

        function sanitizeBrowserUrl() {
            try {
                let targetToken = maskedToken;
                if (currentActiveTab > 0 && workspaceTokens && workspaceTokens[currentActiveTab]) {
                    targetToken = workspaceTokens[currentActiveTab];
                }

                if (targetToken && /^[a-zA-Z0-9]{4}-[a-zA-Z0-9]{4}-[a-zA-Z0-9]{4}$/.test(targetToken)) {
                    const expectedPath = '/r/' + targetToken;
                    if (window.location.pathname !== expectedPath || window.location.search.length > 0) {
                        window.history.replaceState({}, '', expectedPath);
                    }
                }
            } catch(e) {}
        }

        sanitizeBrowserUrl();
        document.addEventListener('DOMContentLoaded', sanitizeBrowserUrl);
        window.addEventListener('load', sanitizeBrowserUrl);
    })();
    </script>

    {{-- DCMS Theme Switcher (Light / Dark Mode) --}}
    <script>
    (function () {
        function syncThemeToggleUi() {
            const isDark = document.documentElement.classList.contains('dark');
            const sun = document.getElementById('dcms-theme-icon-sun');
            const moon = document.getElementById('dcms-theme-icon-moon');
            const label = document.getElementById('dcms-theme-label');

            if (sun) sun.classList.toggle('hidden', !isDark);
            if (moon) moon.classList.toggle('hidden', isDark);
            if (label) label.textContent = isDark ? 'Light' : 'Dark';
        }

        window.toggleDcmsTheme = function () {
            const isDark = document.documentElement.classList.toggle('dark');
            try {
                localStorage.setItem('dcms_theme', isDark ? 'dark' : 'light');
            } catch (e) {}
            syncThemeToggleUi();
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', syncThemeToggleUi);
        } else {
            syncThemeToggleUi();
        }

        window.toggleLoginAsMenu = function (e) {
            if (e && e.stopPropagation) e.stopPropagation();
            const menu = document.getElementById('dcms-login-as-dropdown');
            if (!menu) return;
            const willOpen = menu.classList.contains('hidden');
            menu.classList.toggle('hidden');
            if (willOpen) {
                setTimeout(() => document.getElementById('dcms-login-as-search')?.focus(), 50);
            }
        };

        window.filterLoginAsList = function (query) {
            const q = String(query || '').trim().toLowerCase();
            document.querySelectorAll('#dcms-login-as-list .dcms-login-as-item').forEach((item) => {
                const text = item.dataset.search || '';
                item.style.display = (q === '' || text.includes(q)) ? '' : 'none';
            });
        };

        document.addEventListener('click', function (e) {
            const wrap = document.getElementById('dcms-login-as-wrapper');
            const menu = document.getElementById('dcms-login-as-dropdown');
            if (wrap && menu && !wrap.contains(e.target)) {
                menu.classList.add('hidden');
            }
        });
    })();
    </script>

</body>
</html>
