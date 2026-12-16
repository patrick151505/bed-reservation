<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser security headers for every response.
 *
 * - No framing by other sites (clickjacking).
 * - A Content-Security-Policy that only allows our own scripts, styles, images and the font CDN.
 *   'unsafe-inline' is still needed for the small inline scripts / onchange handlers in the views;
 *   the policy still blocks plugins, <base> hijacking, foreign form targets and third-party scripts.
 * - HSTS only over HTTPS, so local http://127.0.0.1 keeps working.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Vite dev server (npm run dev) serves assets from another origin.
        $dev = is_file(public_path('hot')) ? trim((string) file_get_contents(public_path('hot'))) : '';
        $devWs = $dev ? preg_replace('#^http#', 'ws', $dev) : '';

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' {$dev}",
            "style-src 'self' 'unsafe-inline' https://fonts.bunny.net {$dev}",
            "font-src 'self' https://fonts.bunny.net data:",
            "img-src 'self' data: blob:",
            "connect-src 'self' {$dev} {$devWs}",
            "frame-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ]);

        $headers = [
            'Content-Security-Policy' => preg_replace('/ +/', ' ', $csp),
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];
        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
