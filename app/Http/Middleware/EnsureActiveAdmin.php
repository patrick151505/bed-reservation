<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checked on EVERY request, not only at login:
 * - a deactivated account is signed out at once (also when it came back through "remember me");
 * - only the known roles (User::ROLES) may use the system; what each role may open is
 *   decided per route with can:admin / can:office.
 */
class EnsureActiveAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->is_active === false) {
            Log::channel('security')->warning('Deactivated account signed out', ['user_id' => $user->id, 'ip' => $request->ip()]);
            \App\Models\LoginLog::record('kicked', $request, $user);
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'This account has been deactivated.']);
        }

        if ($user && ! array_key_exists($user->roleKey(), \App\Models\User::ROLES)) {
            Log::channel('security')->warning('Unknown role denied', ['user_id' => $user->id, 'role' => $user->role, 'path' => $request->path(), 'ip' => $request->ip()]);
            abort(403, 'Your account does not have access to this system.');
        }

        return $next($request);
    }
}
