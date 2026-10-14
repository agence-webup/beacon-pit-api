<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds the HTTP headers that keep the browser from doing what this app never needs.
 *
 * - no framing by another site, no MIME sniffing, no referrer sent to other sites, no camera/microphone/location;
 * - HSTS on HTTPS, so the browser never goes back to plain HTTP;
 * - a Content-Security-Policy that only loads scripts, styles, fonts, images and connections from the app itself,
 *   forbids plugins, and only lets forms and the page base point to the app. Filament, Livewire and Alpine need
 *   inline scripts and `eval`, so `script-src` cannot be stricter; the other directives are what blocks a loaded
 *   third-party script, a hidden iframe or a form posting elsewhere.
 */
class SecurityHeaders
{
    public const Policy = "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; media-src 'self'; object-src 'none'; frame-src 'none'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! config('security.headers', true)) {
            return $response;
        }

        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Referrer-Policy', 'same-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if ($request->isSecure() && (int) config('security.hsts_max_age', 0) > 0) {
            $headers->set('Strict-Transport-Security', 'max-age='.(int) config('security.hsts_max_age'));
        }

        // PHP adds its own version header before the response is built.
        $headers->remove('X-Powered-By');
        header_remove('X-Powered-By');

        $this->contentSecurityPolicy($response);

        return $response;
    }

    private function contentSecurityPolicy(Response $response): void
    {
        $mode = (string) config('security.csp', 'enforce');

        // The Vite dev server serves assets from another origin and over a WebSocket: no policy while it runs.
        if ($mode === 'off' || file_exists(public_path('hot'))) {
            return;
        }

        $response->headers->set($mode === 'report-only' ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy', $this->policy());
    }

    /**
     * Reverb listens on its own port in development: `'self'` does not cover that origin, so it is named.
     * Behind the reverse proxy (production) the socket shares the page's origin and nothing is added.
     */
    private function policy(): string
    {
        $client = config('broadcasting.browser');

        if (config('broadcasting.default') !== 'reverb' || (int) $client['port'] === 443 || (int) $client['port'] === 80) {
            return self::Policy;
        }

        $host = $client['host'] ?: request()->getHost();
        $scheme = $client['scheme'] === 'https' ? 'wss' : 'ws';

        return str_replace("connect-src 'self'", "connect-src 'self' {$scheme}://{$host}:{$client['port']}", self::Policy);
    }
}
