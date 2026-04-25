<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OperatorSession;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\RejectedQso;
use App\Services\DxccLookupService;
use App\Services\ReassignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RejectedQsoController extends Controller
{
    /**
     * Paginated list of rejected QSOs with optional filters.
     */
    public function index(Request $request): JsonResponse
    {
        $query = RejectedQso::with(['event:id,callsign,name', 'user.profile:id,user_id,callsign'])
            ->orderByDesc('qso_date');

        if ($request->filled('event_id')) {
            $query->where('event_id', $request->event_id);
        }
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }
        if ($request->filled('date_from')) {
            $query->where('qso_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->where('qso_date', '<=', $request->date_to . ' 23:59:59');
        }
        if ($request->filled('reassigned_only')) {
            $query->whereNotNull('suggested_callsign');
        }

        $items = $query->paginate(50);

        return response()->json($items);
    }

    /**
     * Validate (approve) selected rejected QSOs — move them to the operator's logbook.
     */
    public function validateQsos(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:rejected_qsos,id',
        ]);

        $rejected = RejectedQso::whereIn('id', $validated['ids'])->get();
        $dxccLookup = app(DxccLookupService::class);
        $imported = 0;

        foreach ($rejected as $rq) {
            $log = QsoLog::firstOrCreate(
                [
                    'event_id'   => $rq->event_id,
                    'profile_id' => $rq->user->profile->id,
                    'filename'   => 'Validated Rejected QSO',
                ],
                [
                    'storage_path' => 'validated',
                    'uploaded_at'  => now(),
                ]
            );

            $dxcc = $dxccLookup->lookup($rq->call);

            Qso::create([
                'log_id'   => $log->id,
                'call'     => $rq->call,
                'band'     => $rq->band,
                'mode'     => $rq->mode,
                'submode'  => $rq->submode,
                'freq'     => $rq->freq,
                'qso_date' => $rq->qso_date,
                'rst_sent' => $rq->rst_sent,
                'rst_rcvd' => $rq->rst_rcvd,
                'dxcc'     => $dxcc['dxcc'] ?? null,
                'country'  => $dxcc['country'] ?? null,
                'cont'     => $dxcc['cont'] ?? null,
                'cqz'      => $dxcc['cqz'] ?? null,
                'ituz'     => $dxcc['ituz'] ?? null,
            ]);

            $rq->delete();
            $imported++;
        }

        return response()->json(['ok' => true, 'imported' => $imported]);
    }

    /**
     * Reassign selected rejected QSOs to a different operator.
     */
    public function reassign(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids'     => 'required|array|min:1',
            'ids.*'   => 'integer|exists:rejected_qsos,id',
            'user_id' => 'required|integer|exists:users,id',
        ]);

        $targetUserId = $validated['user_id'];
        $targetUser   = \App\Models\User::with('profile')->findOrFail($targetUserId);

        if (!$targetUser->profile) {
            return response()->json(['message' => 'Target user has no profile'], 422);
        }

        $rejected   = RejectedQso::whereIn('id', $validated['ids'])->get();
        $dxccLookup = app(DxccLookupService::class);
        $imported   = 0;

        foreach ($rejected as $rq) {
            $log = QsoLog::firstOrCreate(
                [
                    'event_id'   => $rq->event_id,
                    'profile_id' => $targetUser->profile->id,
                    'filename'   => 'Reassigned QSO',
                ],
                [
                    'storage_path' => 'reassigned',
                    'uploaded_at'  => now(),
                ]
            );

            $dxcc = $dxccLookup->lookup($rq->call);

            Qso::create([
                'log_id'   => $log->id,
                'call'     => $rq->call,
                'band'     => $rq->band,
                'mode'     => $rq->mode,
                'submode'  => $rq->submode,
                'freq'     => $rq->freq,
                'qso_date' => $rq->qso_date,
                'rst_sent' => $rq->rst_sent,
                'rst_rcvd' => $rq->rst_rcvd,
                'dxcc'     => $dxcc['dxcc'] ?? null,
                'country'  => $dxcc['country'] ?? null,
                'cont'     => $dxcc['cont'] ?? null,
                'cqz'      => $dxcc['cqz'] ?? null,
                'ituz'     => $dxcc['ituz'] ?? null,
            ]);

            $rq->delete();
            $imported++;
        }

        return response()->json(['ok' => true, 'imported' => $imported]);
    }

    /**
     * Find operators who had an active session matching the rejected QSO's time/band/mode.
     */
    public function eligibleOperators(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => 'required|integer|exists:rejected_qsos,id',
        ]);

        $rq = RejectedQso::findOrFail($validated['id']);

        $sessions = OperatorSession::where('event_id', $rq->event_id)
            ->where('band', $rq->band)
            ->where('mode', $rq->mode)
            ->where('started_at', '<=', $rq->qso_date)
            ->where(function ($q) use ($rq) {
                $q->whereNull('ended_at')
                  ->orWhere('ended_at', '>=', $rq->qso_date);
            })
            ->with('user.profile:id,user_id,callsign')
            ->get();

        $operators = $sessions->map(function ($s) {
            return [
                'user_id'  => $s->user_id,
                'callsign' => $s->user->profile->callsign ?? '?',
                'band'     => $s->band,
                'mode'     => $s->mode,
            ];
        })->unique('user_id')->values();

        return response()->json($operators);
    }

    /**
     * Permanently delete selected rejected QSOs.
     */
    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'integer|exists:rejected_qsos,id',
        ]);

        RejectedQso::whereIn('id', $validated['ids'])->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * Analyse all rejected QSOs currently visible (respecting optional filters) and mark
     * which ones have a suggested operator by setting reassignment_timestamp.
     * No event selection required — events are derived from each record.
     */
    public function processRejectedLogs(Request $request): JsonResponse
    {
        $query = RejectedQso::query();
        if ($request->filled('event_id')) {
            $query->where('event_id', $request->integer('event_id'));
        }
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }
        if ($request->filled('date_from')) {
            $query->where('qso_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->where('qso_date', '<=', $request->date_to . ' 23:59:59');
        }

        $service  = new ReassignmentService();
        $marked   = 0;
        $total    = 0;

        foreach ($query->get()->groupBy('event_id') as $eventId => $group) {
            $event = \App\Models\Event::find($eventId);
            if (!$event) {
                continue;
            }
            $results = $service->processRejectedQsos($event, $group);
            $total  += count($results);
            foreach ($results as $result) {
                if ($result['reassigned_to']) {
                    RejectedQso::where('id', $result['id'])->update([
                        'reassignment_timestamp' => now(),
                        'suggested_callsign'     => $result['reassigned_to'],
                    ]);
                    $marked++;
                }
            }
        }

        return response()->json(['ok' => true, 'marked' => $marked, 'total' => $total]);
    }

    /**
     * Apply automatic reassignments to selected rejected QSOs.
     * event_id is derived from each record — no filter required.
     */
    public function applyReassignments(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'integer|exists:rejected_qsos,id',
        ]);

        $service      = new ReassignmentService();
        $dxccLookup   = app(DxccLookupService::class);
        $imported     = 0;

        foreach (RejectedQso::whereIn('id', $validated['ids'])->get()->groupBy('event_id') as $eventId => $group) {
            $event = \App\Models\Event::find($eventId);
            if (!$event) {
                continue;
            }

            $results = $service->processRejectedQsos($event, $group);
            $byId    = collect($results)->keyBy('id');

            foreach ($group as $rq) {
                $reassignedTo = $byId[$rq->id]['reassigned_to'] ?? null;
                if (!$reassignedTo) {
                    continue;
                }

                $user = \App\Models\User::whereHas('profile', fn($q) => $q->where('callsign', $reassignedTo))
                    ->with('profile')
                    ->first();

                if (!$user) {
                    continue;
                }

                $log = QsoLog::firstOrCreate(
                    [
                        'event_id'   => $rq->event_id,
                        'profile_id' => $user->profile->id,
                        'filename'   => 'Automatically Reassigned QSO',
                    ],
                    [
                        'storage_path' => 'reassigned',
                        'uploaded_at'  => now(),
                    ]
                );

                $dxcc = $dxccLookup->lookup($rq->call);

                Qso::create([
                    'log_id'   => $log->id,
                    'call'     => $rq->call,
                    'band'     => $rq->band,
                    'mode'     => $rq->mode,
                    'submode'  => $rq->submode,
                    'freq'     => $rq->freq,
                    'qso_date' => $rq->qso_date,
                    'rst_sent' => $rq->rst_sent,
                    'rst_rcvd' => $rq->rst_rcvd,
                    'dxcc'     => $dxcc['dxcc'] ?? null,
                    'country'  => $dxcc['country'] ?? null,
                    'cont'     => $dxcc['cont'] ?? null,
                    'cqz'      => $dxcc['cqz'] ?? null,
                    'ituz'     => $dxcc['ituz'] ?? null,
                ]);

                $rq->delete();
                $imported++;
            }
        }

        return response()->json(['ok' => true, 'imported' => $imported]);
    }
}
