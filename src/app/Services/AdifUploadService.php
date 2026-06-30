<?php

/**
 * HAM Radio Club Award Manager
 * Copyright (C) 2026 Christian Ioiart (HB9HWY)
 *
 * This program is free software: you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License as published by the Free
 * Software Foundation, either version 3 of the License, or (at your option)
 * any later version. See the LICENSE file in the project root for details.
 */

namespace App\Services;

use App\Models\Event;
use App\Models\OperatorSession;
use App\Models\Profile;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\RejectedQso;
use App\Models\RejectedSwlEntry;
use App\Models\SwlEntry;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Services\DxccLookupService;

/**
 * Handles all ADIF upload processing.
 * PHP port of src/app/api/adif/upload/route.ts
 *
 * ADIF Upload Filtering Logic:
 * 1. Operator callsign filter - ensures QSOs match uploader's callsign
 * 2. Station callsign filter - ensures QSOs match event's callsign
 * 3. Band/mode filter - ensures QSOs match event's allowed combinations
 * 4. Date range filter - ensures QSOs fall within event period
 * 5. Session/slot filter - ensures QSOs fall within operator sessions
 *
 * Rejected QSOs are stored in rejected_qsos table with:
 * - Reason codes (REASON_NO_TIMESLOT, REASON_WRONG_BAND_MODE, REASON_SLOT_CONFLICT)
 * - Status (STATUS_VALID or STATUS_NOT_VALID)
 * - Comment explaining rejection
 * - Raw ADIF fields for review
 */
class AdifUploadService
{
    public function __construct(
        private AdifParser        $parser,
        private DxccLookupService $dxccLookup,
    ) {}

    /**
     * Process an ADIF upload.
     *
     * @throws \RuntimeException with a user-facing message on validation failure
     * @return array Upload result with stats
     */
    public function process(
        UploadedFile $file,
        Event        $event,
        Profile      $targetProfile,
        int          $targetUserId,
    ): array {
        // ── Parse ────────────────────────────────────────────────────────────
        $content = file_get_contents($file->getRealPath());
        ['records' => $records] = $this->parser->parse($content);

        if (empty($records)) {
            throw new \RuntimeException('No QSO records found in the file.');
        }

        // ── Filter: operator callsign ─────────────────────────────────────────
        $targetCallsign      = strtoupper($targetProfile->callsign);
        $filteredOutOperator = 0;

        $before  = count($records);
        $records = array_filter($records, function (array $r) use ($targetCallsign) {
            $op = strtoupper($r['OPERATOR'] ?? $r['STATION_CALLSIGN'] ?? '');
            return $op === '' || $op === $targetCallsign;
        });
        $filteredOutOperator = $before - count($records);

        if (empty($records)) {
            throw new \RuntimeException(
                "No QSOs found with operator callsign {$targetCallsign}. "
                . "All records have a different OPERATOR/STATION_CALLSIGN."
            );
        }

        // ── Filter: station callsign (event callsign) ─────────────────────────
        $eventCallsign       = strtoupper($event->callsign);
        $before              = count($records);
        $records             = array_filter($records, function (array $r) use ($eventCallsign) {
            $sc = strtoupper($r['STATION_CALLSIGN'] ?? '');
            return $sc === '' || $sc === $eventCallsign;
        });
        $filteredOutStation  = $before - count($records);

        if (empty($records) && $before > 0) {
            throw new \RuntimeException(
                "No QSOs found with station callsign {$eventCallsign}. "
                . "All records have a different STATION_CALLSIGN."
            );
        }

        // ── Filter: allowed bands/modes ───────────────────────────────────────
        $allowed              = $event->allowed_bands_modes ?? [];
        $hasFilter            = !empty($allowed);
        $filteredOutBandMode  = 0;

        if ($hasFilter) {
            $before  = count($records);
            $records = array_filter($records, function (array $r) use ($allowed) {
                $band       = strtolower($r['BAND'] ?? '');
                ['mode' => $mode] = $this->parser->normalizeMode($r['MODE'] ?? null, $r['SUBMODE'] ?? null);
                return isset($allowed[$band]) && in_array($mode, $allowed[$band], true);
            });
            $filteredOutBandMode = $before - count($records);
        }

        // ── Filter: event date range ──────────────────────────────────────────
        $eventStart      = $event->start_date;
        $eventEnd        = $event->end_date;
        $before          = count($records);
        $records         = array_filter($records, function (array $r) use ($eventStart, $eventEnd) {
            if (empty($r['QSO_DATE'])) return false;
            $dt = $this->parser->adifDateToDateTime($r['QSO_DATE'], $r['TIME_ON'] ?? '');
            if (!$dt) return false;
            return $dt >= $eventStart && $dt <= $eventEnd;
        });
        $filteredOutDate = $before - count($records);

        // ── Filter: live session intervals (On Air → QRT) ─────────────────────
        // Reasons:
        //   VALID_qso_no_timeslot_no_conflict              – outside uploader's sessions, no other operator on that band/mode
        //   VALID_qso_session_wrong_band_mode              – inside uploader's session window but wrong band/mode
        //   INVALID_qso_conflict_timeslot_another_operator – outside uploader's sessions, another operator is registered on that band/mode
        $sessions = OperatorSession::where('event_id', $event->id)
            ->where('user_id', $targetUserId)
            ->whereNotNull('ended_at')
            ->get(['started_at', 'ended_at', 'band', 'mode']);

        // Pre-fetch all other operators' sessions once to detect slot conflicts without N+1 queries.
        $otherSessions = OperatorSession::where('event_id', $event->id)
            ->where('user_id', '!=', $targetUserId)
            ->whereNotNull('ended_at')
            ->with('user.profile:id,user_id,callsign')
            ->get(['id', 'user_id', 'started_at', 'ended_at', 'band', 'mode']);

        $filteredOutSlot = 0;
        $rejectedRecords = [];   // [['record' => $r, 'reason' => '...', 'status' => '...', 'comment' => '...']]
        $toReject        = [];   // same structure

        // If *any* operator in this event has a completed session, the event uses
        // session tracking and every uploader must have a matching session.
        // An uploader with no registered sessions gets all their QSOs rejected.
        $eventHasSessions = $sessions->isNotEmpty() || $otherSessions->isNotEmpty();

        if ($eventHasSessions) {
            $before   = count($records);
            $accepted = [];
            foreach ($records as $r) {
                if (empty($r['QSO_DATE'])) continue;
                $dt = $this->parser->adifDateToDateTime($r['QSO_DATE'], $r['TIME_ON'] ?? '');
                if (!$dt) continue;

                ['mode' => $qsoMode] = $this->parser->normalizeMode($r['MODE'] ?? null, $r['SUBMODE'] ?? null);
                $qsoBand = !empty($r['BAND']) ? strtolower($r['BAND']) : null;

                $inTimeWindow      = false;
                $inMatchingSession = false;

                foreach ($sessions as $session) {
                    if ($dt >= $session->started_at && $dt <= $session->ended_at) {
                        $inTimeWindow = true;
                        if ($session->band === $qsoBand && $session->mode === $qsoMode) {
                            $inMatchingSession = true;
                            break;
                        }
                    }
                }

                if ($inMatchingSession) {
                    $accepted[] = $r;
                } elseif ($inTimeWindow) {
                    $toReject[] = [
                        'record'  => $r,
                        'reason'  => \App\Models\RejectedQso::REASON_WRONG_BAND_MODE,
                        'status'  => \App\Models\RejectedQso::STATUS_VALID,
                        'comment' => 'QSO seems valid',
                    ];
                } else {
                    // Check whether another registered operator owns this band/mode/time slot.
                    $conflict = $otherSessions->first(fn($s) =>
                        $s->band === $qsoBand
                        && $s->mode === $qsoMode
                        && $dt >= $s->started_at
                        && $dt <= $s->ended_at
                    );

                    if ($conflict) {
                        $conflictCallsign = $conflict->user?->profile?->callsign ?? '?';
                        $toReject[] = [
                            'record'  => $r,
                            'reason'  => \App\Models\RejectedQso::REASON_SLOT_CONFLICT,
                            'status'  => \App\Models\RejectedQso::STATUS_NOT_VALID,
                            'comment' => "Conflict with {$conflictCallsign}",
                        ];
                    } else {
                        $toReject[] = [
                            'record'  => $r,
                            'reason'  => \App\Models\RejectedQso::REASON_NO_TIMESLOT,
                            'status'  => \App\Models\RejectedQso::STATUS_VALID,
                            'comment' => 'QSO seems valid',
                        ];
                    }
                }
            }
            $records = $accepted;
            $filteredOutSlot = $before - count($records);
        }

        // Deduplicate against existing qsos / rejected_qsos before persisting
        foreach ($toReject as $item) {
            ['record' => $r, 'reason' => $reason, 'status' => $status, 'comment' => $comment] = $item;
            if (empty($r['QSO_DATE'])) continue;
            $dt = $this->parser->adifDateToDateTime($r['QSO_DATE'], $r['TIME_ON'] ?? '');
            if (!$dt) continue;

            ['mode' => $mode] = $this->parser->normalizeMode($r['MODE'] ?? null, $r['SUBMODE'] ?? null);
            $call = strtoupper($r['CALL'] ?? '');
            $band = !empty($r['BAND']) ? strtolower($r['BAND']) : null;

            $existsInQsos = Qso::whereHas('log', fn($q) => $q->where('event_id', $event->id))
                ->where('call', $call)
                ->where('qso_date', $dt->format('Y-m-d H:i:s'))
                ->where('band', $band)
                ->where('mode', $mode)
                ->exists();

            $existsInRejected = RejectedQso::where('event_id', $event->id)
                ->where('call', $call)
                ->where('qso_date', $dt->format('Y-m-d H:i:s'))
                ->where('band', $band)
                ->where('mode', $mode)
                ->exists();

            if (!$existsInQsos && !$existsInRejected) {
                $rejectedRecords[] = $item;
            }
        }

        // Persist rejected QSOs for admin review
        if (!empty($rejectedRecords)) {
            $rejectedRows = [];
            foreach ($rejectedRecords as $item) {
                ['record' => $r, 'reason' => $reason, 'status' => $status, 'comment' => $comment] = $item;
                ['mode' => $rMode, 'submode' => $rSubmode] =
                    $this->parser->normalizeMode($r['MODE'] ?? null, $r['SUBMODE'] ?? null);
                $rDt = $this->parser->adifDateToDateTime($r['QSO_DATE'], $r['TIME_ON'] ?? '');

                $rejectedRows[] = [
                    'event_id'   => $event->id,
                    'user_id'    => $targetUserId,
                    'call'       => strtoupper($r['CALL'] ?? ''),
                    'band'       => !empty($r['BAND']) ? strtolower($r['BAND']) : null,
                    'mode'       => $rMode,
                    'submode'    => $rSubmode,
                    'freq'       => !empty($r['FREQ']) ? (float) $r['FREQ'] : null,
                    'qso_date'   => $rDt ? $rDt->format('Y-m-d H:i:s') : now()->format('Y-m-d H:i:s'),
                    'rst_sent'   => $r['RST_SENT'] ?? null,
                    'rst_rcvd'   => $r['RST_RCVD'] ?? null,
                    'reason'     => $reason,
                    'status'     => $status,
                    'comment'    => $comment,
                    'raw_fields' => json_encode($r),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
            RejectedQso::insert($rejectedRows);
        }

        $filteredOut = $filteredOutOperator + $filteredOutStation + $filteredOutBandMode
            + $filteredOutDate + $filteredOutSlot;

        // ── Store ADIF file ───────────────────────────────────────────────────
        $safeFilename = time() . '-' . $targetCallsign . '-'
            . preg_replace('/[^a-zA-Z0-9._-]/', '_', $file->getClientOriginalName());

        Storage::disk('uploads')->put($safeFilename, $content);

        // ── Persist log + QSOs in a transaction ───────────────────────────────
        // ── Pre-fetch DXCC for unique callsigns (cached, fast after first lookup) ──
        $uniqueCalls = collect($records)
            ->pluck('CALL')
            ->filter()
            ->map(fn($c) => strtoupper($c))
            ->unique()
            ->values();

        $dxccCache = [];
        foreach ($uniqueCalls as $call) {
            $dxccCache[$call] = $this->dxccLookup->lookup($call);
        }

        $result = DB::transaction(function () use ($records, $event, $targetProfile, $file, $safeFilename, $dxccCache) {
            $log = QsoLog::create([
                'profile_id'   => $targetProfile->id,
                'event_id'     => $event->id,
                'filename'     => $file->getClientOriginalName(),
                'storage_path' => $safeFilename,
                'uploaded_at'  => now(),
            ]);

            $qsoRows      = [];
            $duplicates   = 0;

            foreach ($records as $r) {
                if (empty($r['CALL']) || empty($r['QSO_DATE'])) continue;

                ['mode' => $mode, 'submode' => $submode] =
                    $this->parser->normalizeMode($r['MODE'] ?? null, $r['SUBMODE'] ?? null);

                $dt = $this->parser->adifDateToDateTime($r['QSO_DATE'], $r['TIME_ON'] ?? '');
                if (!$dt) continue;

                $call = strtoupper($r['CALL']);
                $band = !empty($r['BAND']) ? strtolower($r['BAND']) : null;

                // Use DXCC from ADIF if present; fall back to lookup result
                $looked  = $dxccCache[$call] ?? null;

                // Dedup: same call + date + band + mode within this event
                $exists = Qso::whereHas('log', fn($q) => $q->where('event_id', $event->id))
                    ->where('call', $call)
                    ->where('qso_date', $dt->format('Y-m-d H:i:s'))
                    ->where('band', $band)
                    ->where('mode', $mode)
                    ->exists();

                if ($exists) {
                    $duplicates++;
                    continue;
                }

                $qsoRows[] = [
                    'log_id'       => $log->id,
                    'call'         => $call,
                    'band'         => $band,
                    'mode'         => $mode,
                    'submode'      => $submode,
                    'freq'         => !empty($r['FREQ'])   ? (float) $r['FREQ']   : null,
                    'qso_date'     => $dt->format('Y-m-d H:i:s'),
                    'time_off'     => $r['TIME_OFF']       ?? null,
                    'dxcc'         => !empty($r['DXCC'])   ? (int) $r['DXCC']     : ($looked['dxcc']    ?? null),
                    'country'      => $r['COUNTRY']        ?? $looked['country']   ?? null,
                    'name'         => $r['NAME']           ?? null,
                    'qth'          => $r['QTH']            ?? null,
                    'cont'         => $r['CONT']           ?? $looked['cont']      ?? null,
                    'cqz'          => !empty($r['CQZ'])    ? (int) $r['CQZ']      : ($looked['cqz']     ?? null),
                    'ituz'         => !empty($r['ITUZ'])   ? (int) $r['ITUZ']     : ($looked['ituz']    ?? null),
                    'gridsquare'   => $r['GRIDSQUARE']     ?? null,
                    'lat'          => $r['LAT']            ?? null,
                    'lon'          => $r['LON']            ?? null,
                    'state'        => $r['STATE']          ?? null,
                    'qsl_sent'     => $r['QSL_SENT']       ?? null,
                    'qsl_rcvd'     => $r['QSL_RCVD']       ?? null,
                    'tx_pwr'       => !empty($r['TX_PWR']) ? (float) $r['TX_PWR'] : null,
                    'comment'      => $r['COMMENT']        ?? null,
                    'rst_sent'     => $r['RST_SENT']       ?? null,
                    'rst_rcvd'     => $r['RST_RCVD']       ?? null,
                    'my_gridsquare'=> $r['MY_GRIDSQUARE']  ?? null,
                    'my_name'      => $r['MY_NAME']        ?? null,
                    'my_city'      => $r['MY_CITY']        ?? null,
                    'my_dxcc'      => !empty($r['MY_DXCC'])    ? (int) $r['MY_DXCC']  : null,
                    'my_country'   => $r['MY_COUNTRY']     ?? null,
                    'my_cqz'       => !empty($r['MY_CQ_ZONE']) ? (int) $r['MY_CQ_ZONE'] : null,
                    'my_ituz'      => !empty($r['MY_ITU_ZONE']) ? (int) $r['MY_ITU_ZONE'] : null,
                    'created_at'   => now(),
                    'updated_at'   => now(),
                ];
            }

            $swlRetroMatched = 0;

            if (!empty($qsoRows)) {
                Qso::insert($qsoRows);

                // Retro-match rejected SWL entries that now have a QSO within ±3 minutes
                $newQsos = Qso::where('log_id', $log->id)
                    ->get(['id', 'call', 'band', 'mode', 'qso_date']);

                foreach ($newQsos as $qso) {
                    $dt = Carbon::parse($qso->qso_date);

                    $pending = RejectedSwlEntry::where('event_id', $event->id)
                        ->where('theircall', $qso->call)
                        ->where('band', $qso->band)
                        ->where('mode', $qso->mode)
                        ->whereBetween('qso_date', [
                            $dt->copy()->subMinutes(3)->toDateTimeString(),
                            $dt->copy()->addMinutes(3)->toDateTimeString(),
                        ])
                        ->get();

                    foreach ($pending as $rejected) {
                        $alreadyLinked = SwlEntry::where('qso_id', $qso->id)
                            ->whereRaw('UPPER(swl_call) = ?', [strtoupper($rejected->swl_call)])
                            ->exists();

                        if (!$alreadyLinked) {
                            SwlEntry::create([
                                'qso_id'   => $qso->id,
                                'swl_call' => strtoupper($rejected->swl_call),
                                'rst_rcvd' => $rejected->rst_rcvd,
                                'swl_name' => $rejected->swl_name,
                                'swl_qth'  => $rejected->swl_qth,
                            ]);
                            $swlRetroMatched++;
                        }

                        $rejected->delete();
                    }
                }
            }

            return ['log' => $log, 'imported' => count($qsoRows), 'duplicates' => $duplicates, 'swl_retro_matched' => $swlRetroMatched];
        });

        // ── Stats for immediate display ────────────────────────────────────────
        $logId = $result['log']->id;

        $byMode = Qso::where('log_id', $logId)
            ->selectRaw('mode, COUNT(*) as total')
            ->groupBy('mode')
            ->pluck('total', 'mode');

        $byBand = Qso::where('log_id', $logId)
            ->selectRaw('band, COUNT(*) as total')
            ->groupBy('band')
            ->pluck('total', 'band');

        $uniqueEntities = Qso::where('log_id', $logId)
            ->whereNotNull('dxcc')
            ->distinct('dxcc')
            ->count('dxcc');

        return [
            'log_id'               => $logId,
            'imported'             => $result['imported'],
            'duplicates'           => $result['duplicates'],
            'swl_retro_matched'    => $result['swl_retro_matched'],
            'filtered_out'         => $filteredOut,
            'filtered_out_operator'=> $filteredOutOperator,
            'filtered_out_station' => $filteredOutStation,
            'filtered_out_slot'    => $filteredOutSlot,
            'operator_callsign'    => $targetCallsign,
            'stats' => [
                'byMode'         => $byMode,
                'byBand'         => $byBand,
                'uniqueEntities' => $uniqueEntities,
            ],
        ];
    }
}
