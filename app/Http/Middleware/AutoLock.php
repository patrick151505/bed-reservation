<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\LockController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Server side of the auto-lock: no request may pass while the screen is locked, and a request that
 * comes after the idle time (e.g. the laptop woke up) locks first. Every other request counts as activity.
 */
class AutoLock
{
    /** Routes that still work while locked. */
    private const ALLOWED = ['lock.*', 'logout', 'users.avatar', 'pin.setup', 'pin.store', 'pin.skip'];

    public function handle(Request $request, Closure $next): Response
    {
        $minutes = LockController::minutes();
        if (! $request->user() || $minutes === 0) {
            return $next($request);
        }

        $session = $request->session();
        $last = (int) $session->get(LockController::LAST_ACTIVE, 0);
        if ($last && now()->timestamp - $last >= $minutes * 60) {
            $session->put(LockController::LOCKED, true);
        }

        if ($session->get(LockController::LOCKED)) {
            if ($request->routeIs(...self::ALLOWED)) {
                return $next($request);
            }
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Screen locked.', 'locked' => true], 423);
            }
            if ($request->isMethod('GET') && ! $session->has('url.intended')) { // back to the first page they asked for
                $session->put('url.intended', $request->fullUrl());
            }

            return redirect()->route('lock.show');
        }

        if (! $request->routeIs('lock.lock')) {
            $session->put(LockController::LAST_ACTIVE, now()->timestamp);
        }

        return $next($request);
    }
}
