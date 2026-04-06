<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\QsoLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class UploadsController extends Controller
{
    public function index(Request $request): View
    {
        $profile = $request->user()->profile;

        $logs = $profile
            ? QsoLog::where('profile_id', $profile->id)
                ->with('event:id,callsign')
                ->withCount('qsos')
                ->orderByDesc('uploaded_at')
                ->get()
            : collect();

        return view('dashboard.uploads', compact('logs'));
    }

    public function destroy(Request $request, QsoLog $log): RedirectResponse
    {
        $profile = $request->user()->profile;

        abort_if(!$profile || $log->profile_id !== $profile->id, 403);

        if ($log->storage_path && Storage::disk('uploads')->exists($log->storage_path)) {
            Storage::disk('uploads')->delete($log->storage_path);
        }

        $log->delete(); // cascades to qsos via DB foreign key / Eloquent

        return back()->with('success', 'Log and all associated QSOs deleted.');
    }
}
