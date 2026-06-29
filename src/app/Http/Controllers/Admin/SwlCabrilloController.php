<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Qso;
use App\Models\RejectedSwlEntry;
use App\Models\SwlEntry;
use App\Services\CabrilloParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class SwlCabrilloController extends Controller
{
    public function upload(Request $request, CabrilloParser $parser): JsonResponse
    {
        $request->validate([
            'file'     => 'required|file|max:4096',
            'event_id' => 'nullable|integer|exists:events,id',
        ]);

        $content = file_get_contents($request->file('file')->getRealPath());
        $data    = $parser->parse($content);

        if (empty($data['callsign'])) {
            return response()->json(['message' => __('app.swl.noCabrilloCallsign')], 422);
        }

        $swlCall = $data['callsign'];
        $swlName = $data['name'] ? trim($data['name']) : null;
        $swlQth  = $data['qth']  ? trim($data['qth'])  : null;
        $eventId = $request->filled('event_id') ? $request->integer('event_id') : null;

        $matched  = 0;
        $skipped  = 0;
        $rejected = 0;

        foreach ($data['qsos'] as $row) {
            if (! $row['band'] || ! $row['theircall']) {
                continue;
            }

            try {
                $dt = Carbon::createFromFormat('Y-m-d Hi', $row['date'] . ' ' . $row['time'], 'UTC');
            } catch (\Exception) {
                continue;
            }

            $baseQuery = fn() => Qso::query()
                ->join('qso_logs', 'qsos.log_id', '=', 'qso_logs.id')
                ->where('qsos.call', $row['theircall'])
                ->where('qsos.band', $row['band'])
                ->where('qsos.mode', $row['mode'])
                ->select('qsos.*');

            $applyEventScope = function ($query) use ($eventId, $row) {
                if ($eventId) {
                    $query->where('qso_logs.event_id', $eventId);
                } elseif ($row['mycall']) {
                    $query->whereHas('log.event', fn($q) =>
                        $q->whereRaw('UPPER(callsign) = ?', [strtoupper($row['mycall'])])
                    );
                }
                return $query;
            };

            // Try exact match within ±2 minutes
            $qso = $applyEventScope($baseQuery())
                ->whereBetween('qsos.qso_date', [
                    $dt->copy()->subMinutes(2)->toDateTimeString(),
                    $dt->copy()->addMinutes(2)->toDateTimeString(),
                ])
                ->first();

            if ($qso) {
                $alreadyExists = SwlEntry::where('qso_id', $qso->id)
                    ->whereRaw('UPPER(swl_call) = ?', [$swlCall])
                    ->exists();

                if ($alreadyExists) {
                    $skipped++;
                    continue;
                }

                SwlEntry::create([
                    'qso_id'   => $qso->id,
                    'swl_call' => $swlCall,
                    'rst_rcvd' => $row['rst_rcvd'],
                    'swl_name' => $swlName,
                    'swl_qth'  => $swlQth,
                ]);

                $matched++;
                continue;
            }

            // No match — find nearest QSO (same call/band/mode, any time) for manual review
            $nearMatch = $applyEventScope($baseQuery())
                ->selectRaw('qsos.*, ABS(TIMESTAMPDIFF(SECOND, qsos.qso_date, ?)) as _time_diff', [$dt->toDateTimeString()])
                ->orderByRaw('_time_diff')
                ->first();

            // Skip if an identical rejected entry already exists to avoid duplicate spam on re-upload
            $duplicateRejected = RejectedSwlEntry::whereRaw('UPPER(swl_call) = ?', [$swlCall])
                ->where('theircall', $row['theircall'])
                ->where('band', $row['band'])
                ->where('mode', $row['mode'])
                ->where('qso_date', $dt->toDateTimeString())
                ->exists();

            if ($duplicateRejected) {
                $skipped++;
                continue;
            }

            RejectedSwlEntry::create([
                'swl_call'                     => $swlCall,
                'swl_name'                     => $swlName,
                'swl_qth'                      => $swlQth,
                'theircall'                    => $row['theircall'],
                'band'                         => $row['band'],
                'mode'                         => $row['mode'],
                'qso_date'                     => $dt,
                'rst_rcvd'                     => $row['rst_rcvd'],
                'event_id'                     => $eventId,
                'near_match_qso_id'            => $nearMatch?->id,
                'near_match_time_diff_seconds' => $nearMatch ? (int) $nearMatch->_time_diff : null,
                'reject_reason'                => $nearMatch ? RejectedSwlEntry::REASON_TIME_MISMATCH : RejectedSwlEntry::REASON_NO_MATCH,
            ]);

            $rejected++;
        }

        return response()->json([
            'ok'       => true,
            'swl_call' => $swlCall,
            'total'    => count($data['qsos']),
            'matched'  => $matched,
            'skipped'  => $skipped,
            'rejected' => $rejected,
        ]);
    }
}
