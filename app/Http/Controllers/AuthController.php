<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function create(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $loginInput = trim((string) $validated['email']);
        $password = (string) $validated['password'];
        $remember = $request->boolean('remember');
        $authenticated = false;

        if (filter_var($loginInput, FILTER_VALIDATE_EMAIL)) {
            $authenticated = Auth::attempt([
                'email' => strtolower($loginInput),
                'password' => $password,
            ], $remember);
        } else {
            $lowerLogin = strtolower($loginInput);
            $compactLogin = preg_replace('/\s+/', '', $lowerLogin) ?? $lowerLogin;
            $normSosmed = User::normalizeKodeSosmed($loginInput);

            $candidate = User::query()
                ->where(function ($q) use ($lowerLogin, $compactLogin, $normSosmed): void {
                    if (Schema::hasColumn('users', 'username')) {
                        $q->whereRaw('LOWER(TRIM(COALESCE(username, ""))) = ?', [$lowerLogin])
                            ->orWhereRaw('REPLACE(LOWER(TRIM(COALESCE(username, ""))), " ", "") = ?', [$compactLogin]);
                    }
                    if ($normSosmed !== '' && Schema::hasColumn('users', 'kode_sosmed_norm')) {
                        $q->orWhere(function ($sub) use ($normSosmed): void {
                            $sub->where('kode_sosmed_norm', $normSosmed)
                                ->whereIn('role', ['admin', 'user']);
                        });
                    }
                })
                ->first();

            if ($candidate) {
                $authenticated = Auth::attempt([
                    'id' => $candidate->id,
                    'password' => $password,
                ], $remember);
            }
        }

        if (! $authenticated) {
            return back()
                ->withErrors(['email' => 'Email/Username atau password tidak sesuai.'])
                ->withInput($request->only('email'));
        }

        $request->session()->regenerate();
        $request->session()->flash('show_login_guidance', true);

        $defaultTarget = Auth::user()?->getFirstAccessibleRoute() ?? route('dashboard');

        return redirect()->intended($defaultTarget);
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
