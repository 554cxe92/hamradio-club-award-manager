<?php

namespace App\Services;

use App\Models\Qso;
use App\Models\RejectedSwlEntry;
use App\Models\SwlEntry;
use Illuminate\Support\Carbon;

class SwlMatchingService
{
    /**
     * Match one SWL observation against logged QSOs and persist the result.
     *
     * @return array{status: 'matched'|'rejected'|'skipped', swl_entry: SwlEntry|null, rejected_entry: RejectedSwlEntry|null}
     */
    public function processRow(
        string $swlCall,
        string $theircall,
        string $band,
        string $mode,
        Carbon $dt,
        ?string $rstRcvd,
        ?string $swlName,
        ?string $swlQth,
        ?int $eventId,
        ?string $mycall = null,
    ): array {
        $swlCall   = strtoupper(trim($swlCall));
        $theircall = strtoupper(trim($theircall));

        $baseQuery = fn() => Qso::query()
            ->join('qso_logs', 'qsos.log_id', '=', 'qso_logs.id')
            ->where('qsos.call', $theircall)
            ->where('qsos.band', $band)
            ->where('qsos.mode', $mode)
            ->select('qsos.*');

        $applyEventScope = function ($query) use ($eventId, $mycall) {
            if ($eventId) {
                $query->where('qso_logs.event_id', $eventId);
            } elseif ($mycall) {
                $query->whereHas('log.event', fn($q) =>
                    $q->whereRaw('UPPER(callsign) = ?', [strtoupper($mycall)])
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
                return ['status' => 'skipped', 'swl_entry' => null, 'rejected_entry' => null];
            }

            $swl = SwlEntry::create([
                'qso_id'   => $qso->id,
                'swl_call' => $swlCall,
                'rst_rcvd' => $rstRcvd,
                'swl_name' => $swlName,
                'swl_qth'  => $swlQth,
            ]);

            return ['status' => 'matched', 'swl_entry' => $swl, 'rejected_entry' => null];
        }

        // No match — find nearest QSO (same call/band/mode, any time) for manual review
        $nearMatch = $applyEventScope($baseQuery())
            ->selectRaw('qsos.*, ABS(TIMESTAMPDIFF(SECOND, qsos.qso_date, ?)) as _time_diff', [$dt->toDateTimeString()])
            ->orderByRaw('_time_diff')
            ->first();

        // Dedup guard to avoid duplicate spam on re-upload
        $duplicateRejected = RejectedSwlEntry::whereRaw('UPPER(swl_call) = ?', [$swlCall])
            ->where('theircall', $theircall)
            ->where('band', $band)
            ->where('mode', $mode)
            ->where('qso_date', $dt->toDateTimeString())
            ->exists();

        if ($duplicateRejected) {
            return ['status' => 'skipped', 'swl_entry' => null, 'rejected_entry' => null];
        }

        $rejected = RejectedSwlEntry::create([
            'swl_call'                     => $swlCall,
            'swl_name'                     => $swlName,
            'swl_qth'                      => $swlQth,
            'theircall'                    => $theircall,
            'band'                         => $band,
            'mode'                         => $mode,
            'qso_date'                     => $dt,
            'rst_rcvd'                     => $rstRcvd,
            'event_id'                     => $eventId,
            'near_match_qso_id'            => $nearMatch?->id,
            'near_match_time_diff_seconds' => $nearMatch ? (int) $nearMatch->_time_diff : null,
            'reject_reason'                => $nearMatch ? RejectedSwlEntry::REASON_TIME_MISMATCH : RejectedSwlEntry::REASON_NO_MATCH,
        ]);

        return ['status' => 'rejected', 'swl_entry' => null, 'rejected_entry' => $rejected];
    }
}
