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

        // Redirect admin → /admin, operator → /dashboard
        // But if admin is on mobile device, redirect to main page instead
        if ($profile->user->isAdmin()) {
            $deviceType = $request->attributes->get('device_type', 'desktop');
            if (in_array($deviceType, ['phone', 'tablet'], true)) {
                return redirect()->intended(route('dashboard.cockpit'));
            }
            return redirect()->intended(route('admin.index'));
        }

        $deviceType = $request->attributes->get('device_type', 'desktop');
        if (in_array($deviceType, ['phone', 'tablet'], true)) {
            return redirect()->intended(route('dashboard.cockpit'));
        }

        return redirect()->intended(route('dashboard.index'));
    }
}
