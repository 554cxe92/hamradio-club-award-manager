<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\PasswordResetMail;
use App\Models\PasswordResetToken;
use App\Models\Profile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class ForgotPasswordController extends Controller
{
    public function show(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'callsign' => ['required', 'string', 'max:20'],
        ]);

        $callsign = strtoupper(trim($request->callsign));
        $profile  = Profile::where('callsign', $callsign)->with('user')->first();

        // Always show the same message to prevent callsign enumeration
        if ($profile && $profile->user && $profile->user->email) {
            $plain    = PasswordResetToken::createForUser($profile->user);
            $resetUrl = route('auth.reset-password', ['token' => $plain]);

            Mail::to($profile->user->email)
                ->send(new PasswordResetMail($callsign, $resetUrl));
        }

        return back()->with(
            'status',
            'If that callsign has an email on file, a reset link has been sent.'
        );
    }
}
