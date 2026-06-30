<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Qso;
use App\Models\RejectedSwlEntry;
use App\Models\SwlEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RejectedSwlController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = RejectedSwlEntry::with([
                'event:id,callsign',
                'nearMatchQso.log.event:id,callsign',
            ])
            ->orderByDesc('created_at');

        if ($request->filled('event_id')) {
            $query->where('event_id', $request->integer('event_id'));
        }
        if ($request->filled('swl_call')) {
            $query->whereRaw('UPPER(swl_call) LIKE ?', ['%' . strtoupper($request->swl_call) . '%']);
        }
        if ($request->filled('reason')) {
            $query->where('reject_reason', $request->reason);
        }

        $items = $query->paginate(50);

        $items->through(function ($e) {
            $callsignMatches = $e->event_id && $e->theircall
                ? Qso::join('qso_logs', 'qsos.log_id', '=', 'qso_logs.id')
                    ->where('qso_logs.event_id', $e->event_id)
                    ->where('qsos.call', $e->theircall)
                    ->whereNotExists(fn ($q) => $q
                        ->from('swl_entries')
                        ->whereColumn('swl_entries.qso_id', 'qsos.id')
                        ->whereRaw('UPPER(swl_entries.swl_call) = ?', [strtoupper($e->swl_call)])
                    )
                    ->selectRaw('qsos.id, qsos.call, qsos.band, qsos.mode, qsos.qso_date,
                        ABS(TIMESTAMPDIFF(SECOND, qsos.qso_date, ?)) as time_diff_seconds',
                        [$e->qso_date?->toDateTimeString() ?? now()->toDateTimeString()])
                    ->orderBy('time_diff_seconds')
                    ->get()
                    ->map(fn ($q) => [
                        'id'                => $q->id,
                        'call'              => $q->call,
                        'band'              => $q->band,
                        'mode'              => $q->mode,
                        'qso_date'          => $q->qso_date instanceof \Carbon\Carbon
                            ? $q->qso_date->toIso8601String()
                            : (string) $q->qso_date,
                        'time_diff_seconds' => (int) $q->time_diff_seconds,
                    ])
                : collect();

            return [
                'id'                           => $e->id,
                'swl_call'                     => $e->swl_call,
                'swl_name'                     => $e->swl_name,
                'swl_qth'                      => $e->swl_qth,
                'theircall'                    => $e->theircall,
                'band'                         => $e->band,
                'mode'                         => $e->mode,
                'qso_date'                     => $e->qso_date?->toIso8601String(),
                'rst_rcvd'                     => $e->rst_rcvd,
                'event'                        => $e->event,
                'reject_reason'                => $e->reject_reason,
                'near_match_time_diff_seconds' => $e->near_match_time_diff_seconds,
                'near_match_qso'               => $e->nearMatchQso ? [
                    'id'       => $e->nearMatchQso->id,
                    'call'     => $e->nearMatchQso->call,
                    'band'     => $e->nearMatchQso->band,
                    'mode'     => $e->nearMatchQso->mode,
                    'qso_date' => $e->nearMatchQso->qso_date?->toIso8601String(),
                    'event'    => $e->nearMatchQso->log?->event,
                ] : null,
                'callsign_matches'             => $callsignMatches,
            ];
        });

        return response()->json($items);
    }

    public function approve(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'integer|exists:rejected_swl_entries,id',
        ]);

        $entries  = RejectedSwlEntry::whereIn('id', $validated['ids'])->get();
        $approved = 0;

        DB::transaction(function () use ($entries, &$approved) {
            foreach ($entries as $entry) {
                if (! $entry->near_match_qso_id) {
                    continue;
                }

                $alreadyExists = SwlEntry::where('qso_id', $entry->near_match_qso_id)
                    ->whereRaw('UPPER(swl_call) = ?', [strtoupper($entry->swl_call)])
                    ->exists();

                if (! $alreadyExists) {
                    SwlEntry::create([
                        'qso_id'   => $entry->near_match_qso_id,
                        'swl_call' => $entry->swl_call,
                        'rst_rcvd' => $entry->rst_rcvd,
                        'swl_name' => $entry->swl_name,
                        'swl_qth'  => $entry->swl_qth,
                    ]);
                }

                $entry->delete();
                $approved++;
            }
        });

        return response()->json(['ok' => true, 'approved' => $approved]);
    }

    public function link(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id'     => 'required|integer|exists:rejected_swl_entries,id',
            'qso_id' => 'required|integer|exists:qsos,id',
        ]);

        $entry = RejectedSwlEntry::findOrFail($validated['id']);

        DB::transaction(function () use ($entry, $validated) {
            $alreadyExists = SwlEntry::where('qso_id', $validated['qso_id'])
                ->whereRaw('UPPER(swl_call) = ?', [strtoupper($entry->swl_call)])
                ->exists();

            if (! $alreadyExists) {
                SwlEntry::create([
                    'qso_id'   => $validated['qso_id'],
                    'swl_call' => $entry->swl_call,
                    'rst_rcvd' => $entry->rst_rcvd,
                    'swl_name' => $entry->swl_name,
                    'swl_qth'  => $entry->swl_qth,
                ]);
            }

            $entry->delete();
        });

        return response()->json(['ok' => true]);
    }

    public function rescan(Request $request): JsonResponse
    {
        $eventId = $request->integer('event_id') ?: null;

        $query = RejectedSwlEntry::query();
        if ($eventId) {
            $query->where('event_id', $eventId);
        }
        $entries = $query->get();
        $matched = 0;

        DB::transaction(function () use ($entries, &$matched) {
            foreach ($entries as $entry) {
                $qso = Qso::join('qso_logs', 'qsos.log_id', '=', 'qso_logs.id')
                    ->where('qso_logs.event_id', $entry->event_id)
                    ->where('qsos.call', $entry->theircall)
                    ->where('qsos.band', $entry->band)
                    ->where('qsos.mode', $entry->mode)
                    ->whereBetween('qsos.qso_date', [
                        $entry->qso_date->copy()->subMinutes(3)->toDateTimeString(),
                        $entry->qso_date->copy()->addMinutes(3)->toDateTimeString(),
                    ])
                    ->select('qsos.*')
                    ->first();

                if (! $qso) {
                    continue;
                }

                $alreadyExists = SwlEntry::where('qso_id', $qso->id)
                    ->whereRaw('UPPER(swl_call) = ?', [strtoupper($entry->swl_call)])
                    ->exists();

                if (! $alreadyExists) {
                    SwlEntry::create([
                        'qso_id'   => $qso->id,
                        'swl_call' => $entry->swl_call,
                        'rst_rcvd' => $entry->rst_rcvd,
                        'swl_name' => $entry->swl_name,
                        'swl_qth'  => $entry->swl_qth,
                    ]);
                    $matched++;
                }

                $entry->delete();
            }
        });

        return response()->json(['ok' => true, 'matched' => $matched]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'integer|exists:rejected_swl_entries,id',
        ]);

        RejectedSwlEntry::whereIn('id', $validated['ids'])->delete();

        return response()->json(['ok' => true]);
    }
}
