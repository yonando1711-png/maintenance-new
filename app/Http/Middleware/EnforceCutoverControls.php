<?php

namespace App\Http\Middleware;

use App\Models\UserSession;
use App\Support\CutoverControl;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceCutoverControls
{
    public function handle(Request $request, Closure $next): Response
    {
        // Never interfere with container health probes
        if ($request->is('up')) {
            return $next($request);
        }

        $redirectOn = CutoverControl::isRedirectEnabled();
        $redirectUrl = $redirectOn ? CutoverControl::redirectUrl() : '';
        $maintenanceOn = CutoverControl::isMaintenanceMode();

        if (!$redirectOn && !$maintenanceOn) {
            return $next($request);
        }

        // 1. Authenticated user check
        if (Auth::check()) {
            $user = Auth::user();
            if ($user && $user->hasRole('admin')) {
                return $next($request);
            }

            // Safely log out non-admin user immediately
            $sessionId = $request->session()->getId();
            try {
                UserSession::where('session_id', $sessionId)->update(['is_current' => false]);
            } catch (\Throwable $e) {
                // Ignore if user_sessions table not ready
            }

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'maintenance' => true,
                    'redirect_url' => $redirectOn ? $redirectUrl : route('login'),
                    'message' => $redirectOn
                        ? 'Aplikasi telah dipindahkan ke HARENT Portal.'
                        : CutoverControl::maintenanceMessage(),
                ], 503);
            }

            if ($redirectOn) {
                return redirect()->away($redirectUrl);
            }

            return response()->view('errors.cutover-maintenance', [
                'message' => CutoverControl::maintenanceMessage(),
            ], 503);
        }

        // 2. Guest user check
        // Allow Admin anti-lockout login ONLY via /login?admin=1 (and subsequent POST /login or /2fa/challenge)
        $isAdminBypassQuery = $request->is('login') && $request->isMethod('get') && $request->query('admin') === '1';
        if ($isAdminBypassQuery) {
            $request->session()->put('cutover_admin_bypass', true);
            return $next($request);
        }

        $isAdminLoginPost = $request->is('login') && $request->isMethod('post')
            && ($request->session()->get('cutover_admin_bypass') === true || $request->boolean('admin_bypass'));

        $isAdmin2fa = $request->is('2fa/challenge')
            && $request->session()->get('cutover_admin_bypass') === true;

        // Also keep showing Admin login form on validation error redirect back to /login if bypass session is active
        $isAdminLoginRetry = $request->is('login') && $request->isMethod('get')
            && $request->session()->get('cutover_admin_bypass') === true
            && $request->session()->has('errors');

        if ($isAdminLoginPost || $isAdmin2fa || $isAdminLoginRetry) {
            return $next($request);
        }

        // Handle Auto-Redirect for guests (takes precedence when ON)
        if ($redirectOn) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'redirect_url' => $redirectUrl,
                    'message' => 'Aplikasi telah dipindahkan ke HARENT Portal.',
                ], 503);
            }

            return redirect()->away($redirectUrl);
        }

        // Handle Full-Screen APP UNDER MAINTENANCE page for all guests (including / and /login without ?admin=1)
        if ($maintenanceOn) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'maintenance' => true,
                    'message' => CutoverControl::maintenanceMessage(),
                ], 503);
            }

            return response()->view('errors.cutover-maintenance', [
                'message' => CutoverControl::maintenanceMessage(),
            ], 503);
        }

        return $next($request);
    }
}
