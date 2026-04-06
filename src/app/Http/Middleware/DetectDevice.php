<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DetectDevice
{
    /**
     * Classify the request device as phone, tablet, or desktop.
     *
     * Override via ?device=phone|tablet|desktop (persisted in session).
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Allow manual override via query param, persisted in session
        if ($override = $request->query('device')) {
            if (in_array($override, ['phone', 'tablet', 'desktop'], true)) {
                session(['device_override' => $override]);
            }
        }

        $type = session('device_override') ?? $this->detectFromUserAgent($request);

        $request->attributes->set('device_type', $type);

        return $next($request);
    }

    private function detectFromUserAgent(Request $request): string
    {
        $ua = $request->userAgent() ?? '';

        // iPad (older iPadOS sends "iPad" in UA)
        if (str_contains($ua, 'iPad')) {
            return 'tablet';
        }

        // Android tablets: "Android" without "Mobile"
        if (str_contains($ua, 'Android') && ! str_contains($ua, 'Mobile')) {
            return 'tablet';
        }

        // Phones: iPhone, or Android + Mobile, or other mobile keywords
        if (str_contains($ua, 'iPhone')
            || (str_contains($ua, 'Android') && str_contains($ua, 'Mobile'))
            || str_contains($ua, 'Windows Phone')
        ) {
            return 'phone';
        }

        return 'desktop';
    }
}
