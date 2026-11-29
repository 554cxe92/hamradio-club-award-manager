<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_html_pages_get_security_headers(): void
    {
        $response = $this->get(route('auth.login'));

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $response->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');
        $this->assertStringContainsString('camera=()', $response->headers->get('Permissions-Policy'));
        $response->assertHeaderMissing('X-Powered-By');

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertNotNull($csp);
        foreach ([
            "default-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            'https://cdn.jsdelivr.net',
            'https://cdn.tailwindcss.com',
        ] as $part) {
            $this->assertStringContainsString($part, $csp);
        }
    }

    public function test_csp_report_only_mode(): void
    {
        config(['security.csp_report_only' => true]);

        $response = $this->get(route('auth.login'));

        $response->assertHeaderMissing('Content-Security-Policy');
        $this->assertNotNull($response->headers->get('Content-Security-Policy-Report-Only'));
    }

    public function test_matomo_host_is_allowed_when_enabled(): void
    {
        config(['matomo.enabled' => true, 'matomo.url' => 'https://analytics.example.org']);

        $csp = $this->get(route('auth.login'))->headers->get('Content-Security-Policy');

        $this->assertMatchesRegularExpression('#script-src [^;]*https://analytics\.example\.org#', $csp);
        $this->assertMatchesRegularExpression('#connect-src [^;]*https://analytics\.example\.org#', $csp);
    }

    public function test_hsts_only_over_https(): void
    {
        config(['security.hsts' => false]);
        $this->get(route('auth.login'))->assertHeaderMissing('Strict-Transport-Security');

        $this->get(str_replace('http://', 'https://', route('auth.login')))
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_hsts_forced_by_config_behind_tls_proxy(): void
    {
        config(['security.hsts' => true]);

        $this->get(route('auth.login'))   // plain http, as PHP sees it behind the Plesk proxy
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_non_html_responses_skip_page_level_headers(): void
    {
        // e.g. the event status image, which other sites (QRZ pages) embed
        $response = (new SecurityHeaders)->handle(
            Request::create('/event/x/status.png'),
            fn () => response('png', 200, ['Content-Type' => 'image/png', 'X-Powered-By' => 'PHP/8'])
        );

        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertFalse($response->headers->has('X-Powered-By'));
        $this->assertFalse($response->headers->has('X-Frame-Options'));
        $this->assertFalse($response->headers->has('Content-Security-Policy'));
        $this->assertFalse($response->headers->has('Cross-Origin-Resource-Policy'));
    }
}
