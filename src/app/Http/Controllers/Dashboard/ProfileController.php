<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AwardRecord;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        return view('dashboard.profile', [
            'user' => $request->user(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $oldCallsign = $user->callsign();

        $data = $request->validate([
            'callsign' => [
                'required', 'string', 'max:20',
                'regex:/^[A-Za-z0-9\/]+$/',
                "unique:profiles,callsign,{$user->profile->id}",
            ],
            'name'  => ['nullable', 'string', 'max:128'],
            'email' => ['nullable', 'email:rfc,strict', 'max:191', "unique:users,email,{$user->id}"],
        ], [
            'callsign.regex' => __('app.auth.callsign_regex_error') ?? 'Callsign may only contain letters, digits, and /.',
        ]);

        $newCallsign = strtoupper(trim($data['callsign']));

        DB::transaction(function () use ($user, $data, $oldCallsign, $newCallsign) {
            $user->update([
                'name'  => $data['name'] ?? null,
                'email' => $data['email'] ?? null,
            ]);

            $user->profile->update([
                'callsign' => $newCallsign,
            ]);

            // If callsign changed, migrate AwardRecords and delete old PDFs
            if ($oldCallsign && $oldCallsign !== $newCallsign) {
                $awards = AwardRecord::where('callsign', $oldCallsign)->get();
                foreach ($awards as $award) {
                    if ($award->pdf_path && Storage::disk('uploads')->exists($award->pdf_path)) {
                        Storage::disk('uploads')->delete($award->pdf_path);
                    }
                    $award->update([
                        'callsign' => $newCallsign,
                        'pdf_path' => null, // Force regeneration
                    ]);
                }
            }
        });

        return back()->with('status', __('app.profile.updated'));
    }

    public function forceRegenerate(Request $request): RedirectResponse
    {
        $callsign = $request->user()->callsign();
        if (!$callsign) return back();

        $awards = AwardRecord::where('callsign', $callsign)->get();
        foreach ($awards as $award) {
            if ($award->pdf_path && Storage::disk('uploads')->exists($award->pdf_path)) {
                Storage::disk('uploads')->delete($award->pdf_path);
            }
            $award->update(['pdf_path' => null]);
        }

        return back()->with('status', __('app.profile.regenerated'));
    }
}
