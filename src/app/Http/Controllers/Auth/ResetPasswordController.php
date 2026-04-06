<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\PasswordResetToken;
use App\Rules\StrongPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ResetPasswordController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $token = $request->query('token');

        if (!$token || !PasswordResetToken::findValid($token)) {
            return redirect()->route('auth.forgot-password')
                ->withErrors(['token' => 'This reset link is invalid or has expired.']);
        }

        return view('auth.reset-password', ['token' => $token]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token'                 => ['required', 'string'],
            'password'              => ['required', 'string', 'confirmed', new StrongPassword],
            'password_confirmation' => ['required'],
        ]);

        $record = PasswordResetToken::findValid($data['token']);

        if (!$record) {
            return back()->withErrors(['token' => 'This reset link is invalid or has expired.']);
        }

        $user = $record->user;
        $user->update([
            'password'             => $data['password'],
            'must_change_password' => false,
        ]);

        // Consume the token
        $record->delete();

        return redirect()->route('auth.login')
            ->with('status', 'Password updated. You can now log in.');
    }
}
