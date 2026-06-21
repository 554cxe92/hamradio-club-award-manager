<?php

namespace App\Http\Controllers\Dashboard;

use App\Helpers\DxccHelper;
use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Models\Qso;
use App\Models\SwlEntry;
use App\Services\DxccLookupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LogbookController extends Controller
{
    public function index(Request $request, DxccLookupService $dxcc): View
    {
        $user = $request->user();

        // Admins can view any operator's logbook via ?profile_id=X
        if ($user->isAdmin() && $request->filled('profile_id')) {
            $profile = Profile::findOrFail($request->integer('profile_id'));
        } else {
            $profile = $user->profile;
        }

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
            ? \App\Models\Event::whereHas('logs', fn($q) => $q->where('profile_id', $profile->id))
                ->orderBy('callsign')
                ->get(['id', 'callsign'])
            : collect();

        $missingDxcc = $profile ? $dxcc->missingCount($profile->id) : 0;

        return view('dashboard.logbook', [
            'qsos'            => $qsos,
            'profileCallsign' => $profile?->callsign ?? $user->callsign(),
            'filters'         => $filters,
            'events'          => $events,
            'missingDxcc'     => $missingDxcc,
            'dxccList'           => DxccHelper::allEntities(),
            'filterCountryName'  => isset($filters['dxcc'])
                ? (DxccHelper::countryName((int) $filters['dxcc']) ?? '')
                : '',
        ]);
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

        // Reject standard HAM callsign formats (prefix + digit + 2-4 letters, optional /suffix)
        if (preg_match('/^[A-Z0-9]{1,3}[0-9][A-Z]{2,4}(\/[A-Z0-9]+)?$/', $swlCall)) {
            return response()->json(['message' => __('app.logbook.swlInvalidCallsign')], 422);
        }

        // Must contain at least one digit or separator (hyphen/space); SWL formats: HB9-1134, VE2 456
        if (! preg_match('/[0-9\- ]/', $swlCall)) {
            return response()->json(['message' => __('app.logbook.swlInvalidCallsign')], 422);
        }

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
