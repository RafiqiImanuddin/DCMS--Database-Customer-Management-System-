<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function create(): View|RedirectResponse
    {
        if (Auth::check()) {
            if (Auth::user()?->isFirstLoginPending()) {
                return redirect()->route('first-login.password.form');
            }

            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'max:255'],
            'password' => ['nullable', 'string'],
        ]);

        $loginInput = trim((string) $validated['email']);
        $password = (string) ($validated['password'] ?? '');
        $remember = $request->boolean('remember');

        $candidate = User::findForLoginIdentifier($loginInput);
        if (! $candidate) {
            return back()
                ->withErrors(['email' => 'Email/Username atau password tidak sesuai.'])
                ->withInput($request->only('email'));
        }

        $isFirstLogin = $candidate->isFirstLoginPending();

        if ($isFirstLogin && trim($password) === '') {
            Auth::login($candidate, $remember);
            $request->session()->regenerate();

            return redirect()->route('first-login.password.form');
        }

        if (! $isFirstLogin && trim($password) === '') {
            return back()
                ->withErrors(['password' => 'Password wajib diisi untuk akun ini.'])
                ->withInput($request->only('email'));
        }

        $authenticated = Auth::attempt([
            'id' => $candidate->id,
            'password' => $password,
        ], $remember);

        if (! $authenticated) {
            return back()
                ->withErrors(['email' => 'Email/Username atau password tidak sesuai.'])
                ->withInput($request->only('email'));
        }

        $request->session()->regenerate();

        if ($isFirstLogin) {
            return redirect()->route('first-login.password.form');
        }

        $request->session()->flash('show_login_guidance', true);

        $defaultTarget = Auth::user()?->getFirstAccessibleRoute() ?? route('dashboard');

        return redirect()->intended($defaultTarget);
    }

    /**
     * Tampilkan halaman pembuatan password rahasia baru untuk First Login.
     */
    public function showFirstLoginPasswordForm(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login');
        }

        if (! $user->isFirstLoginPending()) {
            return redirect()->to($user->getFirstAccessibleRoute());
        }

        return view('auth.first-login-password', ['user' => $user]);
    }

    /**
     * Simpan password rahasia baru dan akhiri status First Login.
     */
    public function storeFirstLoginPassword(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login');
        }

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:6', 'max:100', 'confirmed'],
        ], [
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password baru minimal 6 karakter.',
            'password.confirmed' => 'Konfirmasi password baru tidak cocok.',
        ]);

        $user->password = Hash::make($validated['password']);
        $user->save();
        $user->setFirstLoginPending(false);

        $request->session()->regenerate();
        $request->session()->flash('show_login_guidance', true);

        return redirect()->to($user->getFirstAccessibleRoute())
            ->with('success', 'Password rahasia Anda berhasil disimpan! Silakan gunakan password baru tersebut pada login berikutnya.');
    }

    /**
     * Otentikasi instan sebagai akun Tamu (Guest) dengan akses Hanya-Lihat (Read-Only).
     */
    public function loginAsGuest(Request $request): RedirectResponse
    {
        if (Auth::check()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $guest = \App\Models\User::firstOrCreate(
            ['email' => 'guest@gadgetmart.id'],
            [
                'name' => 'Tamu (Guest)',
                'phone' => '080000000000',
                'password' => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(32)),
                'role' => 'guest',
                'email_verified_at' => now(),
            ]
        );

        if ($guest->role !== 'guest') {
            $guest->update(['role' => 'guest']);
        }

        Auth::login($guest);
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('info', 'Anda masuk sebagai Tamu (Guest). Mode Hanya-Lihat (Read-Only) aktif dan data sensitif disensor.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
