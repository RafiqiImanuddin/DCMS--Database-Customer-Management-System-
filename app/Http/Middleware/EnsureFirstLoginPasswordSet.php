<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureFirstLoginPasswordSet
{
    /**
     * Arahkan user yang berstatus First Login ke halaman pembuatan password rahasia baru.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        if (
            $request->is('first-login*', 'logout', 'api/*', 'up', 'media/*', 'public-dashboard*', 'display*', 'live-dashboard*')
            || $request->routeIs('first-login.password.*', 'logout', 'settings.users.leave_impersonation', 'settings.users.login_as')
            || $request->session()->has('impersonator_id')
        ) {
            return $next($request);
        }

        $user = Auth::user();
        if ($user && $user->isFirstLoginPending()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'message' => 'Silakan buat password rahasia Anda terlebih dahulu pada halaman First Login.',
                    'redirect' => route('first-login.password.form'),
                ], 403);
            }

            return redirect()->route('first-login.password.form');
        }

        return $next($request);
    }
}
