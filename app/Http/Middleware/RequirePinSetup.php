<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\PinController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Right after a "Keep me logged in" login, send the user to set their PIN before anything else. */
class RequirePinSetup
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && $request->session()->has(PinController::SETUP_PENDING)
            && ! $request->routeIs('pin.*', 'logout') && ! $request->expectsJson()) {
            return redirect()->route('pin.setup');
        }

        return $next($request);
    }
}
