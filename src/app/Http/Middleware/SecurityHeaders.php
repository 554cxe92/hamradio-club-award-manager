<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds browser security headers to every response and removes X-Powered-By.
 *
 * Set here (not in nginx/Apache) so the same headers apply locally and on the
 * Plesk host, where the web server config is not under our control.
 *
 * CSP notes: the views use inline <script>/<style> blocks, inline event
 * handlers and Alpine.js (needs 'unsafe-eval'), and Tailwind's Play CDN
 * injects <style> tags, so 'unsafe-inline'/'unsafe-eval' stay for now. The
 * policy still restricts which hosts may serve scripts/styles, blocks plugins,
 * <base> hijacking, foreign form targets and framing by other sites.
 * Set CSP_REPORT_ONLY=true to send it as Content-Security-Policy-Report-Only.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // expose_php can't be changed from the app (PHP_INI_SYSTEM) and Plesk locks the
        // FPM pool, so drop the header here too. Works because PHP adds it before output.
        header_remove('X-Powered-By');

        $response = $next($request);
        $response->headers->remove('X-Powered-By');

        $set = function (string $name, string $value) use ($response) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        };

        $set('X-Content-Type-Options', 'nosniff');
        $set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), browsing-topics=()');

        // On Plesk TLS ends at the nginx proxy and no proxies are trusted, so
        // isSecure() is false there; config('security.hsts') covers that case.
        if ($request->isSecure() || config('security.hsts')) {
            // No includeSubDomains: other *.hb9vc.ch hosts are outside this app.
            $set('Strict-Transport-Security', 'max-age=31536000');
        }

        // Page-level headers only for HTML. Images (e.g. the event status image) are
        // embedded on other sites and PDFs open in the browser viewer.
        if (str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            $set('X-Frame-Options', 'DENY');
            $set('Cross-Origin-Opener-Policy', 'same-origin');
            $set('Cross-Origin-Resource-Policy', 'same-origin');
            $header = config('security.csp_report_only')
                ? 'Content-Security-Policy-Report-Only'
                : 'Content-Security-Policy';
            $set($header, $this->contentSecurityPolicy());
        }

        return $response;
    }

    private function contentSecurityPolicy(): string
    {
        $cdn = ['https://cdn.jsdelivr.net', 'https://cdn.tailwindcss.com'];
        $extra = [];   // hosts configured via .env (Matomo, external club logo)

        if (config('matomo.enabled') && ($h = $this->origin(config('matomo.url')))) {
            $extra[] = $h;
        }
        $logo = $this->origin(config('club.logo_url'));

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'unsafe-inline'", "'unsafe-eval'", ...$cdn, ...$extra],
            'style-src' => ["'self'", "'unsafe-inline'", ...$cdn],
            'img-src' => array_filter(["'self'", 'data:', 'blob:', $logo, ...$extra]),
            'font-src' => ["'self'", 'data:'],
            'connect-src' => ["'self'", ...$extra],
            'frame-src' => ["'self'"],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'none'"],
        ];

        return collect($directives)
            ->map(fn ($sources, $name) => $name.' '.implode(' ', array_unique($sources)))
            ->implode('; ');
    }

    /** "https://host[:port]" for an absolute URL, null for relative paths. */
    private function origin(?string $url): ?string
    {
        $p = $url ? parse_url($url) : null;
        if (empty($p['host'])) {
            return null;
        }

        return ($p['scheme'] ?? 'https').'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '');
    }
}
