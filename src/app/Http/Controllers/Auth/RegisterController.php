<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Models\User;
use App\Rules\StrongPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function show(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'callsign' => [
                'required', 'string', 'max:20',
                'regex:/^[A-Za-z0-9\/]+$/',
                'unique:profiles,callsign',
            ],
            'password'              => ['required', 'string', 'confirmed', new StrongPassword],
            'password_confirmation' => ['required'],
        ], [
            'callsign.regex'  => 'Callsign may only contain letters, digits, and /.',
            'callsign.unique' => 'This callsign is already registered.',
        ]);

        $callsign = strtoupper(trim($data['callsign']));

        $user = DB::transaction(function () use ($callsign, $data) {
            // First registered user becomes admin
            $isFirst = User::count() === 0;

            $user = User::create([
                'password' => $data['password'],
                'role'     => $isFirst ? 'admin' : 'operator',
            ]);

            Profile::create([
                'user_id'  => $user->id,
                'callsign' => $callsign,
            ]);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return $user->isAdmin()
            ? redirect()->route('admin.index')
            : redirect()->route('dashboard.index');
    }
}
