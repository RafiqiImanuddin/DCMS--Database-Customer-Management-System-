<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Buat Password Baru (First Login) - DCMS - SOSMED</title>
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/gadgetmart-logo.png') }}?v={{ @filemtime(public_path('images/gadgetmart-logo.png')) ?: '1.0' }}">
    <link rel="shortcut icon" href="{{ asset('images/gadgetmart-logo.png') }}?v={{ @filemtime(public_path('images/gadgetmart-logo.png')) ?: '1.0' }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="relative flex min-h-screen items-center justify-center overflow-hidden bg-slate-950 p-4">
    <div class="absolute inset-0 bg-[radial-gradient(circle_at_top_left,_rgba(37,99,235,0.28),_transparent_38%),radial-gradient(circle_at_bottom_right,_rgba(16,185,129,0.16),_transparent_34%)]"></div>
    <main class="relative w-full max-w-md rounded-3xl border border-white/10 bg-white p-7 shadow-[0_24px_80px_rgba(0,0,0,.35)] sm:p-9">
        <div class="mb-6 flex items-center gap-4">
            <img src="{{ asset('images/gadgetmart-logo.png') }}" alt="Gadgetmart" class="size-14 shrink-0 rounded-2xl bg-white object-contain p-1 shadow-md">
            <div>
                <span class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-amber-800">
                    🔒 Aktivasi First Login
                </span>
                <h1 class="mt-1 text-xl font-black text-slate-900">Buat Password Rahasia Anda</h1>
            </div>
        </div>

        <div class="mb-5 rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs text-slate-700 space-y-1">
            <div class="font-bold text-slate-900">{{ $user->name }}</div>
            <div class="text-slate-500">
                Email: <span class="font-mono font-semibold text-slate-700">{{ $user->email }}</span>
                @if (!empty($user->username))
                    • Username: <span class="font-mono font-semibold text-indigo-700">{{ $user->username }}</span>
                @endif
            </div>
            @if (!empty($user->kode_sosmed_norm))
                <div>Sales ID: <span class="inline-flex items-center rounded bg-indigo-100 px-1.5 py-0.5 font-mono text-[10px] font-bold text-indigo-800">{{ $user->kode_sosmed_norm }}</span></div>
            @endif
        </div>

        <p class="mb-5 text-xs text-slate-600 leading-relaxed">
            Karena ini adalah login pertama Anda, silakan buat <strong>password pribadi yang rahasia</strong> dan simpan baik-baik. Setelah disimpan, akun Anda hanya bisa diakses memakai password baru ini.
        </p>

        <form method="POST" action="{{ route('first-login.password.store') }}" class="space-y-4">
            @csrf
            <div>
                <label class="mb-1.5 block text-xs font-bold text-slate-700" for="password">Password Baru (Minimal 6 karakter)</label>
                <div class="relative">
                    <input id="password" name="password" type="password" minlength="6" required autofocus placeholder="Masukkan password rahasia Anda" class="dcms-input pr-12">
                    <button type="button" onclick="togglePassVisibility('password', this)" class="absolute right-3 top-1/2 -translate-y-1/2 text-[11px] font-bold text-slate-500 hover:text-slate-800 cursor-pointer">Lihat</button>
                </div>
                @error('password')<p class="mt-1 text-xs text-red-600 font-semibold">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-bold text-slate-700" for="password_confirmation">Ulangi Password Baru</label>
                <div class="relative">
                    <input id="password_confirmation" name="password_confirmation" type="password" minlength="6" required placeholder="Ketik ulang password baru" class="dcms-input pr-12">
                    <button type="button" onclick="togglePassVisibility('password_confirmation', this)" class="absolute right-3 top-1/2 -translate-y-1/2 text-[11px] font-bold text-slate-500 hover:text-slate-800 cursor-pointer">Lihat</button>
                </div>
            </div>

            <button type="submit" class="dcms-primary-button w-full py-3.5 text-sm font-bold cursor-pointer">
                Simpan Password &amp; Masuk ke Dashboard
            </button>
        </form>

        <div class="mt-5 pt-4 border-t border-slate-100 text-center">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="text-xs font-semibold text-slate-500 hover:text-slate-800 cursor-pointer">
                    ← Ganti Akun / Kembali ke Login
                </button>
            </form>
        </div>
    </main>

    <script>
        function togglePassVisibility(inputId, btn) {
            const el = document.getElementById(inputId);
            if (!el) return;
            const isHidden = el.type === 'password';
            el.type = isHidden ? 'text' : 'password';
            btn.innerText = isHidden ? 'Tutup' : 'Lihat';
        }
    </script>
</body>
</html>
