<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\RejectedQso;
use App\Models\Event;
use App\Models\User;
use App\Services\DxccLookupService;
use App\Services\SwlMatchingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
     * Validate (approve) selected rejected QSOs — move them to the operator's logbook.
     */
    public function validateQsos(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:rejected_qsos,id',
        ]);

        $rejected   = RejectedQso::with('user.profile')->whereIn('id', $validated['ids'])->get();
        $dxccLookup = app(DxccLookupService::class);
        $imported   = 0;

        DB::transaction(function () use ($rejected, $dxccLookup, &$imported) {
            foreach ($rejected as $rq) {
                $profileId = $rq->user?->profile?->id;
                if (!$profileId) continue;

                $log = QsoLog::firstOrCreate(
                    [
                        'event_id'   => $rq->event_id,
                        'profile_id' => $profileId,
                        'filename'   => 'Validated Rejected QSO',
                    ],
                    [
                        'storage_path' => 'validated',
                        'uploaded_at'  => now(),
                    ]
                );

                // Skip if this exact QSO is already in the logbook (idempotency on retry)
                $alreadyExists = Qso::where('log_id', $log->id)
                    ->where('call', $rq->call)
                    ->where('band', $rq->band)
                    ->where('mode', $rq->mode)
                    ->where('qso_date', $rq->qso_date)
                    ->exists();

                if (!$alreadyExists) {
                    $dxcc = $dxccLookup->lookup($rq->call);

                    $newQso = Qso::create([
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

                    app(SwlMatchingService::class)->retroMatchForQso($newQso, $rq->event_id);
                }

                $rq->delete();
                $imported++;
            }
        });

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

}

