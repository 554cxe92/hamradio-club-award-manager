<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Profile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class LoginController extends Controller
{
    /** Failed logins allowed per callsign + IP before a lockout. */
    public const MAX_FAILED_ATTEMPTS = 5;

    /** Lockout length in seconds, counted from the last failed attempt. */
    public const LOCKOUT_SECONDS = 60;

    public function show(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'callsign' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string'],
        ]);

        $callsign = strtoupper(trim($credentials['callsign']));

        // Brute-force protection: lock this callsign for this IP after too many failures.
        // Checked before the password, so a correct guess during the lockout doesn't get in.
        $throttleKey = 'login:' . $callsign . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_FAILED_ATTEMPTS)) {
            return back()
                ->withInput($request->only('callsign'))
                ->withErrors(['callsign' => __('app.auth.tooManyAttempts', ['seconds' => RateLimiter::availableIn($throttleKey)])]);
        }

        // Look up via Profile → User (callsign lives in profiles table)
        $profile = Profile::where('callsign', $callsign)->with('user')->first();

        if (!$profile || !$profile->user || !Hash::check($credentials['password'], $profile->user->password)) {
            RateLimiter::hit($throttleKey, self::LOCKOUT_SECONDS);

            return back()
                ->withInput($request->only('callsign'))
                ->withErrors(['callsign' => 'Invalid callsign or password.']);
        }

        if (!$profile->user->is_active) {
            return back()
                ->withInput($request->only('callsign'))
                ->withErrors(['callsign' => 'This account has been deactivated.']);
        }

        RateLimiter::clear($throttleKey);

        Auth::login($profile->user, $request->boolean('remember'));
        $request->session()->regenerate();

        // Clear any stale device_override (e.g. left from a previous ?device=phone test),
        // so subsequent requests detect the real device from UA.
        $request->session()->forget('device_override');

        // Detect device from UA directly — request attributes may already reflect
        // the old (stale) session override that ran before we cleared it above.
        $ua = $request->userAgent() ?? '';
        if (str_contains($ua, 'iPad') || (str_contains($ua, 'Android') && ! str_contains($ua, 'Mobile'))) {
            $deviceType = 'tablet';
        } elseif (str_contains($ua, 'iPhone') || (str_contains($ua, 'Android') && str_contains($ua, 'Mobile')) || str_contains($ua, 'Windows Phone')) {
            $deviceType = 'phone';
        } else {
            $deviceType = 'desktop';
        }

        // Route by role + device. Don't use intended() — a stale url.intended
        // (e.g. /dashboard/cockpit from a prior unauthenticated visit) would
        // override our device-based routing and send desktop users to cockpit.
        $request->session()->forget('url.intended');

        $isMobile = in_array($deviceType, ['phone', 'tablet'], true);

        if ($profile->user->isAdmin()) {
            return redirect()->route($isMobile ? 'dashboard.cockpit' : 'admin.index');
        }

        return redirect()->route($isMobile ? 'dashboard.cockpit' : 'dashboard.index');
    }
}
