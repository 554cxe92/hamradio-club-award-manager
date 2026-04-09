<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Profile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class LoginController extends Controller
{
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

        // Look up via Profile → User (callsign lives in profiles table)
        $profile = Profile::where('callsign', $callsign)->with('user')->first();

        if (!$profile || !$profile->user || !Hash::check($credentials['password'], $profile->user->password)) {
            return back()
                ->withInput($request->only('callsign'))
                ->withErrors(['callsign' => 'Invalid callsign or password.']);
        }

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

        if ($profile->user->isAdmin()) {
            if (in_array($deviceType, ['phone', 'tablet'], true)) {
                return redirect()->intended(route('dashboard.cockpit'));
            }
            return redirect()->intended(route('admin.index'));
        }

        if (in_array($deviceType, ['phone', 'tablet'], true)) {
            return redirect()->intended(route('dashboard.cockpit'));
        }

        return redirect()->intended(route('dashboard.index'));
    }
}
