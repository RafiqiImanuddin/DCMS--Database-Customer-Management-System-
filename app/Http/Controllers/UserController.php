<?php

namespace App\Http\Controllers;

use App\Models\User;
use Database\Seeders\SosmedDefaultAccountsSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    /**
     * Tampilkan formulir registrasi akun baru (Guest).
     */
    public function create(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.register');
    }

    /**
     * Langkah 1: Validasi form pendaftaran dan kirimkan 6-digit kode OTP verifikasi.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah terdaftar. Silakan gunakan email lain atau masuk dengan akun tersebut.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal terdiri dari 6 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        // Generate 6-digit secure numeric OTP
        $otp = (string) random_int(100000, 999999);

        $pending = [
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'phone' => !empty($validated['phone']) ? trim($validated['phone']) : null,
            'password_hash' => Hash::make($validated['password']),
            'otp' => $otp,
            'expires_at' => now()->addMinutes(10)->timestamp,
            'attempts' => 0,
            'last_sent_at' => now()->timestamp,
        ];

        $request->session()->put('pending_registration', $pending);

        // Kirimkan OTP via Email & WhatsApp
        $this->dispatchRegistrationOtp($pending['name'], $pending['email'], $pending['phone'], $otp);

        // Flash kode OTP demo untuk kemudahan pengujian di local / log mailer
        if (app()->environment('local') || config('mail.default') === 'log') {
            $request->session()->flash('demo_otp', $otp);
        }

        return redirect()->route('register.otp.form')->with('info', "Kode verifikasi OTP 6 digit telah dikirimkan ke {$pending['email']}. Silakan masukkan kode untuk memverifikasi akun Anda.");
    }

    /**
     * Tampilkan halaman verifikasi OTP pendaftaran akun baru.
     */
    public function showOtpForm(Request $request): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        $pending = $request->session()->get('pending_registration');
        if (!$pending || !is_array($pending)) {
            return redirect()->route('register')->with('error', 'Silakan isi formulir pendaftaran terlebih dahulu.');
        }

        $email = $pending['email'] ?? '';
        $phone = $pending['phone'] ?? null;
        $expiresAt = $pending['expires_at'] ?? now()->addMinutes(10)->timestamp;

        return view('auth.verify-otp', compact('email', 'phone', 'expiresAt'));
    }

    /**
     * Langkah 2: Verifikasi kode OTP dan selesaikan pembuatan akun baru.
     */
    public function verifyOtp(Request $request): RedirectResponse
    {
        $pending = $request->session()->get('pending_registration');
        if (!$pending || !is_array($pending)) {
            return redirect()->route('register')->with('error', 'Sesi pendaftaran Anda telah berakhir. Silakan lakukan pendaftaran ulang.');
        }

        $request->validate([
            'otp' => ['required', 'string', 'size:6'],
        ], [
            'otp.required' => 'Kode OTP wajib diisi.',
            'otp.size' => 'Kode OTP harus terdiri dari 6 digit angka.',
        ]);

        $inputOtp = trim((string) $request->input('otp'));

        // Cek kedaluwarsa (10 menit)
        if (($pending['expires_at'] ?? 0) < now()->timestamp) {
            return back()->with('error', 'Kode OTP telah kedaluwarsa. Silakan klik "Kirim Ulang Kode OTP" di bawah.');
        }

        // Cek batas percobaan salah (maksimal 5 kali)
        if (($pending['attempts'] ?? 0) >= 5) {
            $request->session()->forget('pending_registration');
            return redirect()->route('register')->with('error', 'Terlalu banyak percobaan kode OTP yang salah. Demi keamanan data internal, pendaftaran dibatalkan. Silakan daftar ulang.');
        }

        // Cocokkan OTP
        if ($inputOtp !== (string) $pending['otp']) {
            $pending['attempts'] = ($pending['attempts'] ?? 0) + 1;
            $request->session()->put('pending_registration', $pending);
            $sisa = 5 - $pending['attempts'];

            return back()->with('error', "Kode OTP tidak valid atau salah. Sisa kesempatan verifikasi: {$sisa} kali.")->withInput();
        }

        // OTP Valid: Simpan User ke Database dengan email_verified_at
        $user = User::create([
            'name' => $pending['name'],
            'email' => $pending['email'],
            'phone' => $pending['phone'] ?? null,
            'password' => $pending['password_hash'],
            'role' => 'user',
            'email_verified_at' => now(),
        ]);

        // Bersihkan sesi pendaftaran
        $request->session()->forget('pending_registration');

        // Login otomatis user
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->flash('show_login_guidance', true);

        return redirect()->route('dashboard')->with('success', "Akun Anda berhasil diverifikasi menggunakan OTP! Selamat datang di DCMS Gadgetmart, {$user->name}.");
    }

    /**
     * Kirim ulang kode OTP pendaftaran baru dengan proteksi cooldown 60 detik.
     */
    public function resendOtp(Request $request): RedirectResponse
    {
        $pending = $request->session()->get('pending_registration');
        if (!$pending || !is_array($pending)) {
            return redirect()->route('register')->with('error', 'Sesi pendaftaran Anda telah berakhir. Silakan lakukan pendaftaran ulang.');
        }

        $lastSent = $pending['last_sent_at'] ?? 0;
        $cooldown = 60;
        $elapsed = now()->timestamp - $lastSent;

        if ($elapsed < $cooldown) {
            $remaining = $cooldown - $elapsed;
            return back()->with('error', "Mohon tunggu {$remaining} detik sebelum meminta kode OTP baru.");
        }

        // Generate OTP baru
        $otp = (string) random_int(100000, 999999);
        $pending['otp'] = $otp;
        $pending['expires_at'] = now()->addMinutes(10)->timestamp;
        $pending['attempts'] = 0;
        $pending['last_sent_at'] = now()->timestamp;
        $request->session()->put('pending_registration', $pending);

        // Kirimkan
        $this->dispatchRegistrationOtp($pending['name'], $pending['email'], $pending['phone'], $otp);

        if (app()->environment('local') || config('mail.default') === 'log') {
            $request->session()->flash('demo_otp', $otp);
        }

        return back()->with('success', 'Kode OTP baru telah berhasil dikirimkan ke email Anda.');
    }

    /**
     * Batalkan proses pendaftaran saat ini dan kembali ke form awal.
     */
    public function cancelRegistration(Request $request): RedirectResponse
    {
        $request->session()->forget('pending_registration');
        return redirect()->route('register');
    }

    /**
     * Kirimkan OTP melalui Email dan WhatsApp (jika nomor terdaftar).
     */
    protected function dispatchRegistrationOtp(string $name, string $email, ?string $phone, string $otp): void
    {
        // 1. Kirim via Laravel Mail
        try {
            \Illuminate\Support\Facades\Mail::raw(
                "Halo {$name},\n\nKode verifikasi OTP pendaftaran akun DCMS Gadgetmart Anda adalah:\n\n* {$otp} *\n\nKode ini berlaku selama 10 menit. Demi keamanan data internal perusahaan, jangan bagikan kode OTP ini kepada siapapun.\n\nSalam,\nTim Keamanan DCMS Gadgetmart",
                function ($message) use ($email, $name, $otp) {
                    $message->to($email, $name)
                        ->subject("Kode Verifikasi OTP DCMS Gadgetmart: {$otp}");
                }
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Gagal mengirim email OTP ke {$email}: " . $e->getMessage());
        }

        // 2. Kirim via WhatsApp jika nomor handphone tersedia
        if (!empty($phone)) {
            try {
                $watzap = app(\App\Services\WatzapService::class);
                $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
                if (str_starts_with($cleanPhone, '0')) {
                    $cleanPhone = '62' . substr($cleanPhone, 1);
                }
                if (!empty($cleanPhone)) {
                    $waMessage = "🔐 *VERIFIKASI OTP DCMS GADGETMART*\n\nHalo *{$name}*,\n\nKode OTP pendaftaran akun Anda adalah:\n👉 *{$otp}*\n\nKode berlaku selama 10 menit. Jangan bagikan kode ini kepada siapa pun demi keamanan data internal.";
                    $watzap->sendMessage($cleanPhone, $waMessage);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Gagal mengirim WhatsApp OTP ke {$phone}: " . $e->getMessage());
            }
        }

        \Illuminate\Support\Facades\Log::info("DCMS Security OTP Registration: email={$email}, phone={$phone}, otp={$otp}");
    }

    /**
     * Tampilkan halaman kelola akun dan konfigurasi checklist izin fitur (Khusus Superadmin).
     */
    public function manageUsers(Request $request): View|\Illuminate\Http\JsonResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses terbatas: Hanya Superadmin yang berwenang mengelola akun dan checklist hak akses fitur.');

        $search = $request->string('search')->trim()->toString();
        $roleFilter = $request->string('role')->trim()->toString();
        $statusFilter = $request->string('status')->trim()->toString();

        // Ambil data sesi aktif terakhir per user dari tabel sessions (dalam detik unix)
        $onlineThreshold = now()->subMinutes(5)->timestamp;
        $userLastActivities = \Illuminate\Support\Facades\DB::table('sessions')
            ->whereNotNull('user_id')
            ->select('user_id', \Illuminate\Support\Facades\DB::raw('MAX(last_activity) as last_activity'))
            ->groupBy('user_id')
            ->pluck('last_activity', 'user_id')
            ->toArray();

        $onlineUserIds = [];
        foreach ($userLastActivities as $userId => $lastAct) {
            if ($lastAct >= $onlineThreshold) {
                $onlineUserIds[] = (int) $userId;
            }
        }
        $onlineUsersCount = count($onlineUserIds);

        // Jika dipanggil via AJAX untuk live polling status online/offline
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'onlineUsersCount' => $onlineUsersCount,
                'userLastActivities' => $userLastActivities,
                'onlineThreshold' => $onlineThreshold,
            ]);
        }

        $query = User::query();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
                if (Schema::hasColumn('users', 'username')) {
                    $q->orWhere('username', 'like', "%{$search}%");
                }
                if (Schema::hasColumn('users', 'kode_sosmed')) {
                    $q->orWhere('kode_sosmed', 'like', "%{$search}%");
                }
            });
        }

        if ($roleFilter !== '' && in_array($roleFilter, ['superadmin', 'manager', 'admin', 'user'], true)) {
            $query->where('role', $roleFilter);
        }

        if ($statusFilter === 'online') {
            $query->whereIn('id', $onlineUserIds);
        } elseif ($statusFilter === 'offline') {
            $query->whereNotIn('id', $onlineUserIds);
        }

        $users = $query->orderByRaw("CASE WHEN role = 'superadmin' THEN 1 WHEN role = 'manager' THEN 2 WHEN role = 'admin' THEN 3 ELSE 4 END")
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $totalUsers = User::count();
        $superadminCount = User::where('role', 'superadmin')->count();
        $adminCount = User::where('role', 'admin')->count();
        $staffCount = User::where(function ($q) {
            $q->where('role', 'user')->orWhereNull('role');
        })->count();

        $availableFeatures = User::availableFeatures();
        $groupedFeatures = User::groupedFeatures();

        return view('settings.users', compact(
            'users',
            'search',
            'roleFilter',
            'statusFilter',
            'totalUsers',
            'superadminCount',
            'adminCount',
            'staffCount',
            'onlineUsersCount',
            'userLastActivities',
            'onlineThreshold',
            'availableFeatures',
            'groupedFeatures'
        ));
    }

    /**
     * Tambahkan akun user baru langsung dari panel Superadmin.
     */
    public function storeByAdmin(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses terbatas.');

        $featureKeys = array_keys(User::availableFeatures());

        $requireFirstLogin = $request->boolean('require_first_login', false);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:80', 'unique:users,username'],
            'email' => ['nullable', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:25'],
            'role' => ['required', 'string', 'in:manager,admin,user'],
            'kode_sosmed' => ['nullable', 'string', 'max:80'],
            'password' => [$requireFirstLogin ? 'nullable' : 'required', 'string', 'min:6'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'in:' . implode(',', $featureKeys)],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'username.unique' => 'Username sudah terdaftar pada akun lain.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar pada akun lain.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min' => 'Kata sandi minimal 6 karakter.',
        ]);

        $rawUsername = strtolower(trim((string) ($validated['username'] ?? '')));
        $rawKodeSosmed = trim((string) ($validated['kode_sosmed'] ?? ''));
        $normKodeSosmed = User::normalizeKodeSosmed($rawKodeSosmed);

        if ($rawUsername === '' && $normKodeSosmed !== '') {
            $rawUsername = strtolower($normKodeSosmed);
        }

        $email = strtolower(trim((string) ($validated['email'] ?? '')));
        if ($email === '') {
            $slugSource = $rawUsername !== '' ? $rawUsername : ($normKodeSosmed !== '' ? $normKodeSosmed : $validated['name']);
            $baseSlug = Str::slug($slugSource) ?: 'user';
            $email = "{$baseSlug}@dcms.local";
            $suffix = 1;
            while (User::where('email', $email)->exists()) {
                $email = "{$baseSlug}{$suffix}@dcms.local";
                $suffix++;
            }
        }

        $role = $validated['role'];
        $isSosmedInternalAdmin = $role === 'admin'
            && str_ends_with($email, '@dcms.local')
            && (str_contains($email, 'sosmed') || $normKodeSosmed !== '');
        $permissions = isset($validated['permissions'])
            ? array_values($validated['permissions'])
            : ($isSosmedInternalAdmin
                ? User::defaultSosmedAdminPermissions()
                : User::defaultPermissionsForRole($role));

        $rawPassword = trim((string) ($validated['password'] ?? ''));
        $passwordToHash = $rawPassword !== '' ? $rawPassword : Str::random(24);

        $userData = [
            'name' => trim($validated['name']),
            'email' => $email,
            'password' => Hash::make($passwordToHash),
            'role' => $role,
        ];
        if (Schema::hasColumn('users', 'username') && $rawUsername !== '') {
            $userData['username'] = $rawUsername;
        }
        if (Schema::hasColumn('users', 'phone') && ! empty($validated['phone'])) {
            $userData['phone'] = trim($validated['phone']);
        }
        if (Schema::hasColumn('users', 'kode_sosmed')) {
            $userData['kode_sosmed'] = $rawKodeSosmed !== '' ? $rawKodeSosmed : null;
        }
        if (Schema::hasColumn('users', 'kode_sosmed_norm')) {
            $userData['kode_sosmed_norm'] = $normKodeSosmed !== '' ? $normKodeSosmed : null;
        }
        if (Schema::hasColumn('users', 'permissions')) {
            $userData['permissions'] = $permissions;
        }

        $createdUser = User::create($userData);
        if ($requireFirstLogin) {
            $createdUser->setFirstLoginPending(true);
        }

        $firstLoginNote = $requireFirstLogin
            ? ' Akun berstatus First Login (cukup login pakai email/username untuk buat password sendiri).'
            : '';

        return back()->with('success', 'Akun ' . $validated['name'] . ' berhasil ditambahkan beserta izin checklist fiturnya.' . $firstLoginNote);
    }

    /**
     * Generate akun Admin Sosmed massal (mis. sosmed 1 s/d sosmed 30) beserta username & kode sosmed.
     */
    public function generateSosmedAccounts(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses terbatas.');

        $validated = $request->validate([
            'start_number' => ['required', 'integer', 'min:1', 'max:99'],
            'end_number' => ['required', 'integer', 'min:1', 'max:99', 'gte:start_number'],
            'default_password' => ['nullable', 'string', 'min:6', 'max:64'],
        ]);

        $start = (int) $validated['start_number'];
        $end = (int) $validated['end_number'];
        $password = trim((string) ($validated['default_password'] ?? '')) ?: SosmedDefaultAccountsSeeder::DEFAULT_PASSWORD;
        $requireFirstLogin = $request->boolean('require_first_login', false);

        $result = SosmedDefaultAccountsSeeder::seedAccounts(
            $password,
            range($start, $end),
            $requireFirstLogin,
            false
        );

        return back()->with('success', "Berhasil membuat {$result['created']} akun Admin Sosmed baru (dilewati karena sudah ada: {$result['skipped']}). Login menggunakan email atau username mis. \"sosmed {$start}\".");
    }

    /**
     * Buat 7 akun default Admin Sosmed aktif (5, 15, 17, 18, 22, 23, 24) dengan mode First Login aktif.
     */
    public function seedDefaultSosmedAccounts(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses terbatas.');

        $validated = $request->validate([
            'default_password' => ['nullable', 'string', 'min:6', 'max:64'],
        ]);

        $password = trim((string) ($validated['default_password'] ?? '')) ?: SosmedDefaultAccountsSeeder::DEFAULT_PASSWORD;
        $result = SosmedDefaultAccountsSeeder::seedAccounts($password, SosmedDefaultAccountsSeeder::DEFAULT_NUMBERS, true, true);
        $codesText = implode(', ', array_map(fn (int $n): string => "SOSMED {$n}", SosmedDefaultAccountsSeeder::DEFAULT_NUMBERS));

        return back()->with('success', "Berhasil menyiapkan 7 akun default ({$codesText}) — baru dibuat: {$result['created']}, sudah ada: {$result['skipped']}. Seluruhnya aktif dalam mode First Login: cukup login pakai email (mis. sosmed5@dcms.local) untuk membuat password rahasia sendiri.");
    }

    /**
     * Aktifkan kembali mode First Login untuk akun tertentu agar dapat membuat password baru (Khusus Superadmin).
     */
    public function forceFirstLogin(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses terbatas.');

        if ($user->isSuperAdmin()) {
            return back()->with('error', 'Akun Superadmin tidak menggunakan mode reset First Login.');
        }

        $user->setFirstLoginPending(true);

        return back()->with('success', "Mode First Login diaktifkan untuk {$user->name} ({$user->email}). Saat login berikutnya cukup masukkan email/username untuk membuat password baru.");
    }

    /**
     * Masuk sebagai akun lain tanpa logout dari Superadmin (Login As / Impersonation).
     */
    public function impersonate(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        $impersonatorId = $request->session()->get('impersonator_id');
        $originalSuperadmin = null;

        if ($actor && $actor->isSuperAdmin()) {
            $originalSuperadmin = $actor;
        } elseif ($impersonatorId) {
            $candidateSuper = User::find($impersonatorId);
            if ($candidateSuper && $candidateSuper->isSuperAdmin()) {
                $originalSuperadmin = $candidateSuper;
            }
        }

        abort_unless($originalSuperadmin !== null, 403, 'Akses terbatas: Hanya Superadmin yang dapat menggunakan fitur Login As.');

        if ($user->isSuperAdmin()) {
            return back()->with('error', 'Fitur Login As hanya tersedia untuk akun selain Superadmin.');
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put([
            'impersonator_id' => $originalSuperadmin->id,
            'impersonator_name' => $originalSuperadmin->name,
        ]);

        $targetLabel = $user->kode_sosmed_norm ? "{$user->name} ({$user->kode_sosmed_norm})" : $user->name;

        return redirect()->to($user->getFirstAccessibleRoute())
            ->with('success', "Login As aktif: Anda sekarang masuk sebagai {$targetLabel}.");
    }

    /**
     * Kembali dari mode Login As ke akun Superadmin asal tanpa logout.
     */
    public function leaveImpersonation(Request $request): RedirectResponse
    {
        $impersonatorId = $request->session()->get('impersonator_id');
        $superadmin = $impersonatorId ? User::find($impersonatorId) : null;

        abort_unless($superadmin && $superadmin->isSuperAdmin(), 403, 'Sesi Login As Superadmin tidak ditemukan.');

        $request->session()->forget(['impersonator_id', 'impersonator_name']);
        Auth::login($superadmin);
        $request->session()->regenerate();

        return redirect()->to(\App\Support\RouteCipher::url('settings.users.index'))
            ->with('success', "Anda telah kembali ke akun Superadmin ({$superadmin->name}).");
    }

    /**
     * Update checklist hak akses fitur dan/atau role untuk user tertentu (Khusus Superadmin).
     */
    public function updatePermissions(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses terbatas.');

        if ($user->isSuperAdmin()) {
            return back()->with('error', 'Akun Superadmin memiliki akses penuh permanen ke seluruh fitur dan tidak dapat dibatasi.');
        }

        $action = $request->input('action', 'save');

        if ($action === 'reset_default') {
            $user->permissions = null;
            $user->save();
            \App\Models\Setting::forget("sosmed_monitoring_optout:{$user->id}");

            $presetLabel = $user->isSosmedAdminAccount() ? 'ADMIN SOSMED' : strtoupper($user->role);

            return back()->with('success', 'Checklist fitur untuk ' . $user->name . ' telah di-reset ke izin default sesuai perannya (' . $presetLabel . ').');
        }

        $featureKeys = array_keys(User::availableFeatures());

        $validated = $request->validate([
            'role' => ['sometimes', 'required', 'string', 'in:manager,admin,user'],
            'username' => ['nullable', 'string', 'max:80', Rule::unique('users', 'username')->ignore($user->id)],
            'kode_sosmed' => ['nullable', 'string', 'max:80'],
            'new_password' => ['nullable', 'string', 'min:6', 'max:64'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'in:' . implode(',', $featureKeys)],
        ]);

        if (isset($validated['role'])) {
            $user->role = $validated['role'];
        }

        if ($request->has('username') && Schema::hasColumn('users', 'username')) {
            $cleanUsername = strtolower(trim((string) ($validated['username'] ?? '')));
            $user->username = $cleanUsername !== '' ? $cleanUsername : null;
        }

        if ($request->has('kode_sosmed') && Schema::hasColumn('users', 'kode_sosmed')) {
            $rawKode = trim((string) ($validated['kode_sosmed'] ?? ''));
            $normKode = User::normalizeKodeSosmed($rawKode);
            $user->kode_sosmed = $rawKode !== '' ? $rawKode : null;
            if (Schema::hasColumn('users', 'kode_sosmed_norm')) {
                $user->kode_sosmed_norm = $normKode !== '' ? $normKode : null;
            }
        }

        if (! empty($validated['new_password'])) {
            $user->password = Hash::make($validated['new_password']);
        }

        if (Schema::hasColumn('users', 'permissions')) {
            $newPermissions = array_values($validated['permissions'] ?? []);
            $user->permissions = $newPermissions;
            if ($user->isSosmedAdminAccount()) {
                if (in_array('monitoring_sales', $newPermissions, true)) {
                    \App\Models\Setting::forget("sosmed_monitoring_optout:{$user->id}");
                } else {
                    \App\Models\Setting::set("sosmed_monitoring_optout:{$user->id}", '1');
                }
            }
        }
        $user->save();

        try {
            $actor = $request->user();
            $actorName = $actor ? $actor->name : 'Superadmin';
            $activeCount = count($user->permissions);
            \App\Models\ActivityNotification::log(
                title: 'Pembaruan Hak Akses Fitur',
                message: "{$actorName} memperbarui checklist izin fitur untuk akun {$user->name} ({$activeCount} fitur aktif)",
                user: $actor,
                type: 'info',
                action: 'update_permissions',
                icon: 'shield'
            );
        } catch (\Throwable $e) {}

        return back()->with('success', 'Checklist hak akses fitur untuk ' . $user->name . ' berhasil diperbarui (' . count($user->permissions) . ' fitur aktif).');
    }

    /**
     * Samakan hak akses default seluruh akun Admin Sosmed (*@dcms.local).
     */
    public function syncSosmedDefaultPermissions(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses terbatas.');

        if (! Schema::hasColumn('users', 'permissions')) {
            return back()->with('error', 'Kolom permissions belum tersedia di database.');
        }

        $defaultPerms = User::defaultSosmedAdminPermissions();
        $targets = User::query()
            ->where('role', 'admin')
            ->whereRaw('LOWER(email) LIKE ?', ['%@dcms.local'])
            ->get();

        $updated = 0;
        foreach ($targets as $target) {
            if (! $target->isSosmedAdminAccount()) {
                continue;
            }

            $target->permissions = $defaultPerms;
            $target->save();
            \App\Models\Setting::forget("sosmed_monitoring_optout:{$target->id}");
            $updated++;
        }

        try {
            $actor = $request->user();
            $actorName = $actor ? $actor->name : 'Superadmin';
            \App\Models\ActivityNotification::log(
                title: 'Sinkronisasi Izin Default Admin Sosmed',
                message: "{$actorName} menyamakan hak akses default {$updated} akun Admin Sosmed (@dcms.local)",
                user: $actor,
                type: 'info',
                action: 'sync_sosmed_permissions',
                icon: 'shield'
            );
        } catch (\Throwable $e) {
        }

        return back()->with('success', "Berhasil menyamaratakan hak akses default untuk {$updated} akun Admin Sosmed (*@dcms.local).");
    }

    /**
     * Hapus akun pengguna (Superadmin tidak bisa dihapus dan tidak bisa hapus diri sendiri).
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses terbatas.');

        if ($user->id === $request->user()->id) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        if ($user->isSuperAdmin()) {
            return back()->with('error', 'Akun dengan role Superadmin tidak dapat dihapus.');
        }

        $userName = $user->name;
        $user->delete();

        return back()->with('success', 'Akun "' . $userName . '" berhasil dihapus dari sistem.');
    }

    /**
     * Tampilkan halaman pengaturan profil / akun sendiri.
     */
    public function profile(): View
    {
        $user = Auth::user();

        return view('settings.profile', compact('user'));
    }

    /**
     * Update profil nama dan email akun sendiri.
     */
    public function updateProfile(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email,' . $user->id],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'email.unique' => 'Email ini sudah digunakan oleh akun lain.',
        ]);

        $user->name = trim($validated['name']);
        $user->email = strtolower(trim($validated['email']));
        $user->save();

        return back()->with('success', 'Profil akun Anda berhasil diperbarui.');
    }

    /**
     * Update kata sandi akun sendiri.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();

        $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ], [
            'current_password.required' => 'Password saat ini wajib diisi.',
            'current_password.current_password' => 'Password saat ini yang Anda masukkan tidak sesuai.',
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password baru minimal terdiri dari 6 karakter.',
            'password.confirmed' => 'Konfirmasi password baru tidak cocok.',
        ]);

        $user->password = Hash::make($request->input('password'));
        $user->save();

        return back()->with('success', 'Kata sandi akun Anda berhasil diperbarui.');
    }

    /**
     * Toggle status aktif / nonaktif Live Chat Widget WhatsApp untuk akun sendiri.
     */
    public function toggleLiveChatWidget(Request $request): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401);
        }

        $currentPerms = $user->getEffectivePermissions();
        $isCurrentlyEnabled = in_array('workspace_live_chat_widget', $currentPerms, true);

        $targetState = $request->has('enabled')
            ? $request->boolean('enabled')
            : ! $isCurrentlyEnabled;

        if ($targetState) {
            if (! in_array('workspace_live_chat_widget', $currentPerms, true)) {
                $currentPerms[] = 'workspace_live_chat_widget';
            }
        } else {
            $currentPerms = array_values(array_diff($currentPerms, ['workspace_live_chat_widget']));
        }

        $user->permissions = $currentPerms;
        $user->save();

        $message = $targetState
            ? 'Live Chat Widget WhatsApp telah diaktifkan.'
            : 'Live Chat Widget WhatsApp berhasil dinonaktifkan dari layar.';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'enabled' => $targetState,
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }
}
