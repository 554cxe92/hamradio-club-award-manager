<?php

namespace App\Http\Controllers\Dashboard;

use App\Helpers\DxccHelper;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Dashboard\SessionController;
use App\Models\Event;
use App\Models\EventUploader;
use App\Models\Profile;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\SwlEntry;
use App\Models\User;
use App\Services\DxccLookupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LogbookController extends Controller
{
    public function index(Request $request, DxccLookupService $dxcc): View
    {
        $user = $request->user();

        $viewingOther = false;
        $viewedProfile = null;

        // Admin can view any operator's logbook via ?profile_id=X or ?user_id=X
        if ($user->isAdmin()) {
            if ($request->filled('user_id')) {
                $targetUser = User::with('profile')->findOrFail($request->integer('user_id'));
                $viewingOther = true;
                $viewedProfile = $targetUser->profile;
            } elseif ($request->filled('profile_id')) {
                $viewingOther = true;
                $viewedProfile = Profile::findOrFail($request->integer('profile_id'));
            }
        }

        $profile = $viewedProfile ?? $user->profile;

        $filters = $request->only(['call', 'date_from', 'date_to', 'band', 'mode', 'event_id', 'dxcc']);

        $query = $profile
            ? Qso::whereHas('log', fn($q) => $q->where('profile_id', $profile->id))
                ->with(['log.event:id,callsign', 'swlEntries'])
                ->orderByDesc('qso_date')
            : Qso::whereRaw('0');

        if (! empty($filters['call'])) {
            $query->where('call', 'like', '%' . strtoupper(trim($filters['call'])) . '%');
        }
        if (! empty($filters['date_from'])) {
            $query->where('qso_date', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->where('qso_date', '<=', $filters['date_to']);
        }
        if (! empty($filters['band'])) {
            $query->where('band', 'like', '%' . trim($filters['band']) . '%');
        }
        if (! empty($filters['mode'])) {
            $query->where('mode', 'like', '%' . strtoupper(trim($filters['mode'])) . '%');
        }
        if (! empty($filters['event_id'])) {
            $query->whereHas('log', fn($q) => $q->where('event_id', $filters['event_id']));
        }
        if (! empty($filters['dxcc'])) {
            $query->where('dxcc', (int) $filters['dxcc']);
        }

        $qsos = $query->paginate(100)->withQueryString();

        // Events that have QSOs for this profile, for the filter dropdown
        $events = $profile
            ? Event::whereHas('logs', fn($q) => $q->where('profile_id', $profile->id))
                ->orderBy('callsign')
                ->get(['id', 'callsign'])
            : collect();

        // Events the current user is authorised to upload to (for the Add QSO modal)
        $authorizedEvents = $user->isAdmin()
            ? Event::orderByDesc('start_date')->get(['id', 'callsign', 'name'])
            : Event::whereIn('id', EventUploader::where('user_id', $user->id)->pluck('event_id'))
                ->orderByDesc('start_date')
                ->get(['id', 'callsign', 'name']);

        // All operator profiles for the admin "on-behalf-of" selector
        $allProfiles = $user->isAdmin()
            ? Profile::orderBy('callsign')->get(['id', 'callsign'])
            : collect();

        $missingDxcc = $profile ? $dxcc->missingCount($profile->id) : 0;

        return view('dashboard.logbook', compact(
            'qsos', 'profile', 'viewingOther', 'viewedProfile'
        ) + [
            'profileCallsign'   => $profile?->callsign ?? $user->callsign(),
            'filters'           => $filters,
            'events'            => $events,
            'authorizedEvents'  => $authorizedEvents,
            'allProfiles'       => $allProfiles,
            'bands'             => SessionController::BANDS,
            'modes'             => SessionController::MODES,
            'missingDxcc'       => $missingDxcc,
            'dxccList'          => DxccHelper::allEntities(),
            'filterCountryName' => isset($filters['dxcc'])
                ? (DxccHelper::countryName((int) $filters['dxcc']) ?? '')
                : '',
        ]);
    }

    public function store(Request $request, DxccLookupService $dxcc): JsonResponse
    {
        $user = $request->user();

        if ($user->isAdmin() && $request->filled('profile_id')) {
            $profile = Profile::findOrFail($request->integer('profile_id'));
        } else {
            $profile = $user->profile;
        }

        if (! $profile) {
            return response()->json(['message' => 'No profile found.'], 422);
        }

        $validated = $request->validate([
            'event_id' => 'required|integer|exists:events,id',
            'call'     => 'required|string|max:20|uppercase',
            'qso_date' => 'required|date',
            'band'     => 'nullable|string|max:10',
            'mode'     => 'nullable|string|max:20',
            'submode'  => 'nullable|string|max:20',
            'freq'     => 'nullable|numeric|min:0',
            'rst_sent' => 'nullable|string|max:10',
            'rst_rcvd' => 'nullable|string|max:10',
        ]);

        if (! $user->isAdmin()) {
            $authorized = EventUploader::where('event_id', $validated['event_id'])
                ->where('user_id', $user->id)
                ->exists();
            if (! $authorized) {
                abort(403, 'Not authorized for this event.');
            }
        }

        $log = QsoLog::firstOrCreate(
            [
                'event_id'   => $validated['event_id'],
                'profile_id' => $profile->id,
                'filename'   => 'Manual Logbook Entry',
            ],
            [
                'storage_path' => 'manual',
                'uploaded_at'  => now(),
            ]
        );

        $qso = Qso::create([
            'log_id'   => $log->id,
            'call'     => strtoupper(trim($validated['call'])),
            'band'     => isset($validated['band']) ? strtolower(trim($validated['band'])) : null,
            'mode'     => $validated['mode'] ?? null,
            'submode'  => $validated['submode'] ?? null,
            'freq'     => $validated['freq'] ?? null,
            'qso_date' => $validated['qso_date'],
            'rst_sent' => $validated['rst_sent'] ?? '59',
            'rst_rcvd' => $validated['rst_rcvd'] ?? '59',
        ]);

        if ($info = $dxcc->lookup($qso->call)) {
            $qso->update([
                'dxcc'    => $info['dxcc']    ?? null,
                'country' => $info['country'] ?? null,
                'cont'    => $info['cont']    ?? null,
                'cqz'     => $info['cqz']     ?? null,
                'ituz'    => $info['ituz']    ?? null,
            ]);
        }

        return response()->json(['ok' => true, 'id' => $qso->id]);
    }

    public function update(Request $request, Qso $qso): JsonResponse
    {
        $user = $request->user();
        $qso->loadMissing('log');

        if (! $user->isAdmin() && $qso->log->profile_id !== $user->profile?->id) {
            abort(403);
        }

        $validated = $request->validate([
            'call'     => 'required|string|max:20|uppercase',
            'qso_date' => 'required|date',
            'band'     => 'nullable|string|max:10',
            'mode'     => 'nullable|string|max:20',
            'submode'  => 'nullable|string|max:20',
            'freq'     => 'nullable|numeric|min:0',
            'rst_sent' => 'nullable|string|max:10',
            'rst_rcvd' => 'nullable|string|max:10',
            'country'  => 'nullable|string|max:60',
            'dxcc'     => 'nullable|integer|min:0|max:65535',
        ]);

        if (isset($validated['band'])) {
            $validated['band'] = strtolower(trim($validated['band']));
        }

        $qso->update($validated);

        return response()->json(['ok' => true]);
    }

    public function storeSwl(Request $request, Qso $qso): JsonResponse
    {
        $user = $request->user();
        $qso->loadMissing('log');

        if (! $user->isAdmin() && $qso->log->profile_id !== $user->profile?->id) {
            abort(403);
        }

        $validated = $request->validate([
            'swl_call'       => 'required|string|max:30',
            'rst_rcvd'       => 'nullable|string|max:10',
            'swl_name'       => 'nullable|string|max:120',
            'swl_qth'        => 'nullable|string|max:120',
            'swl_gridsquare' => 'nullable|string|max:10',
            'swl_dxcc'       => 'nullable|integer|min:0|max:65535',
            'swl_country'    => 'nullable|string|max:60',
        ]);

        $swlCall = strtoupper(trim($validated['swl_call']));

        $swl = SwlEntry::create([
            'qso_id'         => $qso->id,
            'swl_call'       => $swlCall,
            'rst_rcvd'       => $validated['rst_rcvd'] ?? null,
            'swl_name'       => $validated['swl_name'] ?? null,
            'swl_qth'        => $validated['swl_qth'] ?? null,
            'swl_gridsquare' => $validated['swl_gridsquare'] ?? null,
            'swl_dxcc'       => $validated['swl_dxcc'] ?? null,
            'swl_country'    => $validated['swl_country'] ?? null,
        ]);

        return response()->json(['ok' => true, 'id' => $swl->id, 'call' => $swl->swl_call]);
    }

    public function updateSwl(Request $request, SwlEntry $swl): JsonResponse
    {
        $user = $request->user();
        $swl->loadMissing('qso.log');

        if (! $user->isAdmin() && $swl->qso->log->profile_id !== $user->profile?->id) {
            abort(403);
        }

        $validated = $request->validate([
            'swl_call'       => 'required|string|max:30|uppercase',
            'rst_rcvd'       => 'nullable|string|max:10',
            'swl_name'       => 'nullable|string|max:120',
            'swl_qth'        => 'nullable|string|max:120',
            'swl_gridsquare' => 'nullable|string|max:10',
            'swl_dxcc'       => 'nullable|integer|min:0|max:65535',
            'swl_country'    => 'nullable|string|max:60',
        ]);

        $swl->update($validated);

        return response()->json(['ok' => true]);
    }

    public function destroySwl(Request $request, SwlEntry $swl): JsonResponse
    {
        $user = $request->user();
        $swl->loadMissing('qso.log');

        if (! $user->isAdmin() && $swl->qso->log->profile_id !== $user->profile?->id) {
            abort(403);
        }

        $swl->delete();

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, Qso $qso): JsonResponse
    {
        $user = $request->user();
        $qso->loadMissing('log');

        if (! $user->isAdmin() && $qso->log->profile_id !== $user->profile?->id) {
            abort(403);
        }

        $qso->delete();

        return response()->json(['ok' => true]);
    }
}
