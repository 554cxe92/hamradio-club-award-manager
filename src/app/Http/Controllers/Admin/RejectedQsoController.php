<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\RejectedQso;
use App\Models\Event;
use App\Models\User;
use App\Services\DxccLookupService;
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
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('reason')) {
            $query->where('reason', $request->reason);
        }

        $items = $query->paginate(50);

        return response()->json($items);
    }

    /**
     * List orphaned rejected QSOs (those with missing event or user references).
     */
    public function orphanedIndex(Request $request): JsonResponse
    {
        $query = RejectedQso::with(['event:id,callsign,name', 'user.profile:id,user_id,callsign'])
            ->whereNull('event_id')
            ->orWhereNull('user_id')
            ->orderByDesc('qso_date');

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
     * Assign orphaned rejected QSOs to a specific event and user.
     */
    public function assignOrphaned(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:rejected_qsos,id',
            'event_id' => 'required|integer|exists:events,id',
            'user_id' => 'required|integer|exists:users,id',
        ]);

        $rejected = RejectedQso::whereIn('id', $validated['ids'])->get();
        
        foreach ($rejected as $rq) {
            $rq->update([
                'event_id' => $validated['event_id'],
                'user_id' => $validated['user_id']
            ]);
        }

        return response()->json(['ok' => true, 'updated' => count($rejected)]);
    }

}
