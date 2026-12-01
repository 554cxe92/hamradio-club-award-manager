<?php

namespace App\Providers;

use App\Services\DiplomaService;
use App\Services\DxccLookupService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Laravel 13 resolves a nullable class parameter with a null default
        // (`?DxccLookupService $dxccLookup = null`) to null instead of an
        // instance. Bind explicitly so container-resolved DiplomaService keeps
        // its DXCC lookup; `new DiplomaService()` in unit tests stays lookup-free.
        $this->app->bind(DiplomaService::class, fn ($app) => new DiplomaService(
            $app->make(DxccLookupService::class)
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        // Guest auth forms (see also the per-callsign lockout in LoginController). Over the limit
        // the user is sent back to the form with an error instead of a bare 429 page.
        $tooMany = fn (string $field) => fn (Request $request, array $headers) => back()
            ->withInput($request->except('password', 'password_confirmation', 'token'))
            ->withErrors([$field => __('app.auth.tooManyAttempts', ['seconds' => $headers['Retry-After'] ?? 60])]);
        $callsign = fn (Request $request) => strtoupper(trim(is_string($c = $request->input('callsign')) ? $c : ''));

        // Login: per IP, against spraying many callsigns.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(30)
            ->by('login-ip:' . $request->ip())->response($tooMany('callsign')));
        // Registration: per IP; generous enough for a club evening on one Wi-Fi.
        RateLimiter::for('register', fn (Request $request) => Limit::perHour(10)
            ->by('register-ip:' . $request->ip())->response($tooMany('callsign')));
        // Password reset mail: per IP, and per callsign so nobody can flood a member's mailbox.
        RateLimiter::for('forgot-password', fn (Request $request) => [
            Limit::perMinute(5)->by('forgot-ip:' . $request->ip())->response($tooMany('callsign')),
            Limit::perHour(3)->by('forgot-callsign:' . $callsign($request))->response($tooMany('callsign')),
        ]);
        // Setting a new password with a reset token: per IP, against token guessing.
        RateLimiter::for('reset-password', fn (Request $request) => Limit::perMinute(10)
            ->by('reset-ip:' . $request->ip())->response($tooMany('token')));

        // AI propagation chat: every message is a paid call to the AI API. Counted per user
        // (club members may share one IP); an authenticated ZAP scan sent 1,620 in one hour.
        RateLimiter::for('ai-chat', fn (Request $request) => Limit::perMinute(max(1, (int) config('services.ai.chat_per_minute', 20)))
            ->by('ai-chat:' . ($request->user()?->id ?? $request->ip()))
            ->response(fn () => response()->json(
                ['error' => 'Too many messages, please wait a minute.'], 429
            )));

        if (config('app.env') === 'production') {
            URL::forceScheme('https');
        }

        // Global Active Session HUD for logged-in operators
        View::composer('*', function ($view) {
            if (auth()->check()) {
                $view->with('globalActiveSession', auth()->user()->activeSession()->with('event')->first());
            }
        });

        // Override mail config from database settings
        try {
            if (Schema::hasTable('settings')) {
                $s = \App\Models\Setting::instance();
                $driver = $s->mail_driver ?? 'log';

                if ($driver === 'disabled') {
                    config()->set('mail.default', 'array');
                } elseif ($driver === 'smtp') {
                    config()->set('mail.default', 'smtp');
                    config()->set('mail.mailers.smtp.host', $s->mail_host);
                    config()->set('mail.mailers.smtp.port', $s->mail_port);
                    config()->set('mail.mailers.smtp.username', $s->mail_username);
                    config()->set('mail.mailers.smtp.password', $s->mail_password);
                    config()->set('mail.mailers.smtp.scheme', $this->normalizeSmtpScheme($s->mail_encryption));
                } elseif (in_array($driver, ['mailgun', 'postmark', 'resend', 'ses'])) {
                    config()->set('mail.default', $driver);
                    match ($driver) {
                        'mailgun' => (function () use ($s) {
                            config()->set('services.mailgun.secret', $s->mail_api_key);
                            config()->set('services.mailgun.domain', $s->mail_api_domain);
                        })(),
                        'postmark' => config()->set('services.postmark.token', $s->mail_api_key),
                        'resend'   => config()->set('services.resend.key', $s->mail_api_key),
                        'ses'      => config()->set('services.ses.key', $s->mail_api_key),
                    };
                } else {
                    config()->set('mail.default', 'log');
                }

                if ($s->mail_from_address) {
                    config()->set('mail.from.address', $s->mail_from_address);
                }
                if ($s->mail_from_name) {
                    config()->set('mail.from.name', $s->mail_from_name);
                }
            }
        } catch (\Throwable $e) {
            // Fall back to .env config if DB is not available (e.g. during migrations)
        }
    }

    private function normalizeSmtpScheme(?string $encryption): ?string
    {
        return match ($encryption) {
            'ssl', 'smtps' => 'smtps',
            'tls', 'smtp'  => 'smtp',
            default        => null,
        };
    }
}
