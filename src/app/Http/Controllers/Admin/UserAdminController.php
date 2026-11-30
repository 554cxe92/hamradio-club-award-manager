<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\PasswordResetMail;
use App\Models\PasswordResetToken;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class UserAdminController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'callsign' => [
                'required', 'string', 'max:20',
                'regex:/^[A-Za-z0-9\/]+$/',
                'unique:profiles,callsign',
            ],
            'password' => ['required', 'string', 'min:8'],
            'role'     => ['required', Rule::in(['admin', 'operator'])],
            'email'    => ['nullable', 'email:rfc,strict', 'max:191'],
        ], [
            'callsign.regex'  => 'Callsign may only contain letters, digits, and /.',
            'callsign.unique' => 'This callsign is already registered.',
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'password'             => $data['password'],
                'role'                 => $data['role'],
                'email'                => $data['email'] ?? null,
                'must_change_password' => true,
            ]);

            Profile::create([
                'user_id'  => $user->id,
                'callsign' => strtoupper(trim($data['callsign'])),
            ]);

            return $user;
        });

        return response()->json($user->fresh()->load('profile'), 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'role'                 => ['sometimes', Rule::in(['admin', 'operator'])],
            'must_change_password' => ['sometimes', 'boolean'],
            'is_active'            => ['sometimes', 'boolean'],
            'name'                 => ['sometimes', 'nullable', 'string', 'max:128'],
            'email'                => ['sometimes', 'nullable', 'email:rfc,strict', 'max:191'],
        ]);

        // Prevent removing the last admin
        if (isset($data['role']) && $data['role'] !== 'admin' && $user->isAdmin()) {
            $adminCount = User::where('role', 'admin')->count();
            if ($adminCount <= 1) {
                return response()->json(['message' => 'Cannot remove the last admin.'], 422);
            }
        }

        $user->update($data);

        return response()->json($user->fresh()->load('profile'));
    }

    public function destroy(User $user): JsonResponse
    {
        if ($user->id === auth()->id()) {
            return response()->json(['message' => 'You cannot delete your own account.'], 422);
        }

        if ($user->isAdmin() && User::where('role', 'admin')->where('is_active', true)->count() <= 1) {
            return response()->json(['message' => 'Cannot delete the last active admin.'], 422);
        }

        // Block hard-delete if the operator has QSOs — would orphan historical log data.
        $qsoCount = $user->profile
            ? \App\Models\Qso::whereHas('log', fn ($q) => $q->where('profile_id', $user->profile->id))->count()
            : 0;

        if ($qsoCount > 0) {
            $callsign = $user->callsign();
            return response()->json([
                'message' => "{$callsign} has {$qsoCount} QSO(s) in the database and cannot be permanently deleted. Use the Deactivate button to block their login access.",
            ], 422);
        }

        // No QSOs: safe to hard-delete. DB cascades handle profile, sessions,
        // event_uploaders, activity_reservations, rejected_qsos, and reset tokens.
        $user->delete();

        return response()->json(['ok' => true]);
    }

    public function search(Request $request): JsonResponse
    {
        $q = strtoupper(trim($request->string('q')));

        if ($q === '') {
            return response()->json([]);
        }

        $callsigns = Profile::where('callsign', 'like', $q . '%')
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->orderBy('callsign')
            ->limit(10)
            ->pluck('callsign');

        return response()->json($callsigns);
    }

    public function sendReset(User $user): JsonResponse
    {
        $callsign = $user->callsign();

        if (! $callsign) {
            return response()->json(['message' => 'User has no callsign / profile.'], 422);
        }

        // Expire previous tokens
        $user->resetTokens()->delete();

        $plain = PasswordResetToken::createForUser($user);
        $url   = route('auth.reset-password', ['token' => $plain, 'callsign' => $callsign]);

        if ($user->email) {
            Mail::to($user->email)->send(new PasswordResetMail($callsign, $url));
        }

        return response()->json(['reset_url' => $url]);
    }
}
