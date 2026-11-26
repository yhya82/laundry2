<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Basic browser security headers on every web response.
 *
 * Deliberately NOT a full script Content-Security-Policy: the app relies on
 * Alpine/Livewire (which evaluate expressions), the Vite dev server and
 * Reverb websockets, so a strict script policy would break pages. The CSP
 * here only limits things nothing in the app needs: being framed by other
 * sites (clickjacking), plugins, <base> rewriting, and posting forms to
 * other sites.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            // Clickjacking: only this app may put its pages in a frame.
            'X-Frame-Options' => 'SAMEORIGIN',
            'Content-Security-Policy' => "frame-ancestors 'self'; object-src 'none'; base-uri 'self'; form-action 'self'",
            // Don't let the browser guess a file's type (an upload served as script).
            'X-Content-Type-Options' => 'nosniff',
            // Send only the site (not full URLs with ids) to other websites.
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            // Features the app never uses.
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
        ];

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
