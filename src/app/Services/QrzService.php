<?php

namespace App\Services;

use App\Models\Event;
use App\Models\QsoLog;
use App\Models\Qso;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class QrzService
{
    public function submit(Event $event): array
    {
        if (empty($event->qrz_api_key)) {
            throw new \RuntimeException('QRZ API key not configured for this event');
        }

        $logs = QsoLog::where('event_id', $event->id)->get();

        if ($logs->isEmpty()) {
            return [
                'success' => false,
                'message' => 'No logs found for this event',
                'count'   => 0,
            ];
        }

        $totalQsos     = 0;
        $insertedCount = 0;
        $duplicateCount = 0;
        $errorCount    = 0;
        $errors        = [];

        foreach ($logs as $log) {
            $qsos = Qso::where('log_id', $log->id)->get();

            if ($qsos->isEmpty()) {
                continue;
            }

            $totalQsos += $qsos->count();

            // Submit one QSO per API call. A batch POST to QRZ silently drops
            // all but one QSO when multiple records are sent in a single ADIF —
            // individual submission is the only reliable approach.
            foreach ($qsos as $qso) {
                $adifData = $this->generateAdif([$qso], $event->callsign);

                Log::debug('QRZ ADIF being submitted', ['call' => $qso->call, 'adif' => $adifData]);

                try {
                    $response = $this->submitToQrz($adifData, $event->qrz_api_key);

                    if ($response['status'] === 'success') {
                        $insertedCount++;
                    } elseif ($response['status'] === 'duplicate') {
                        $duplicateCount++;
                    } else {
                        $errorCount++;
                        $errors[] = $qso->call . ': ' . ($response['message'] ?? 'Unknown error');
                    }
                } catch (\Exception $e) {
                    $errorCount++;
                    $errors[] = $qso->call . ': ' . $e->getMessage();
                }
            }
        }

        $syncedAt = null;
        if ($errorCount === 0) {
            $syncedAt                = now();
            $event->qrz_last_sync_at = $syncedAt;
            $event->save();
        }

        return [
            'submitted'       => $insertedCount,
            'nothing_to_sync' => $errorCount === 0 && $insertedCount === 0,
            'synced_at'       => $syncedAt?->toISOString(),
            'success'         => $errorCount === 0,
            'message'         => $errorCount === 0 ? 'Successfully submitted to QRZ' : 'Some QSOs failed to submit',
            'count'           => $totalQsos,
            'duplicate_count' => $duplicateCount,
            'error_count'     => $errorCount,
            'errors'          => $errors,
        ];
    }

    /**
     * Generate a valid ADIF string using the length-encoded field format:
     *   <FIELD_NAME:LENGTH>VALUE
     * Reference: https://adif.org/adif
     *
     * STATION_CALLSIGN is set to the event's callsign so QRZ records these
     * QSOs as made by the special event station, not the API key owner's
     * personal callsign. Without it QRZ deduplicates against the operator's
     * personal log and rejects contacts already logged there.
     */
    private function generateAdif($qsos, string $stationCallsign = ''): string
    {
        // ADIF header — EOH marks end of header
        $adif = "<ADIF_VER:3>3.0 <EOH>\n";

        foreach ($qsos as $qso) {
            $date    = $qso->qso_date->format('Ymd');   // YYYYMMDD
            $timeOn  = $qso->qso_date->format('Hi');    // HHMM (no colon)
            $call    = strtoupper($qso->call);
            $band    = $qso->band;
            $mode    = strtoupper($qso->mode);
            $rstRcvd = $qso->rst_rcvd ?: '59';
            $rstSent = $qso->rst_sent ?: '59';

            $fields = [
                ['QSO_DATE', $date],
                ['TIME_ON',  $timeOn],
                ['CALL',     $call],
                ['BAND',     $band],
                ['MODE',     $mode],
                ['RST_RCVD', $rstRcvd],
                ['RST_SENT', $rstSent],
            ];

            // Station callsign — identifies the special event station, not the
            // API key owner. Critical for correct duplicate detection in QRZ.
            if ($stationCallsign !== '') {
                $fields[] = ['STATION_CALLSIGN', strtoupper($stationCallsign)];
            }

            // Optional fields — only include when present
            if (!empty($qso->freq)) {
                $fields[] = ['FREQ', number_format((float) $qso->freq, 3, '.', '')];
            }
            if (!empty($qso->submode)) {
                $fields[] = ['SUBMODE', strtoupper($qso->submode)];
            }
            if (!empty($qso->gridsquare)) {
                $fields[] = ['GRIDSQUARE', strtoupper($qso->gridsquare)];
            }
            if (!empty($qso->my_gridsquare)) {
                $fields[] = ['MY_GRIDSQUARE', strtoupper($qso->my_gridsquare)];
            }
            if (!empty($qso->comment)) {
                $fields[] = ['COMMENT', $qso->comment];
            }

            $line = '';
            foreach ($fields as [$name, $value]) {
                $line .= "<{$name}:" . strlen($value) . ">{$value} ";
            }
            $adif .= $line . "<EOR>\n";
        }

        return $adif;
    }

    /**
     * Submit ADIF data to the QRZ.com logbook API.
     *
     * Endpoint:  https://logbook.qrz.com/api
     * Action:    INSERT
     * Success:   RESULT=OK&LOGID=xxx&COUNT=n
     * Auth fail: RESULT=AUTH
     * Error:     RESULT=FAIL&REASON=...
     */
    private function submitToQrz(string $adifData, string $apiKey): array
    {
        try {
            $response = Http::asForm()->post('https://logbook.qrz.com/api', [
                'KEY'    => $apiKey,
                'ACTION' => 'INSERT',
                'ADIF'   => $adifData,
            ]);

            $body = $response->body();
            Log::info('QRZ logbook API response', [
                'status' => $response->status(),
                'body'   => $body,
            ]);

            if (! $response->successful()) {
                return [
                    'status'  => 'error',
                    'message' => 'HTTP Error: ' . $response->status() . ' — ' . $body,
                ];
            }

            // Response is URL-encoded key=value pairs; QRZ sometimes HTML-encodes ampersands
            parse_str(str_replace('&amp;', '&', $body), $params);
            $result = strtoupper(trim($params['RESULT'] ?? ''));

            if ($result === 'OK') {
                return [
                    'status'  => 'success',
                    'message' => 'Successfully submitted to QRZ',
                    'count'   => (int) ($params['COUNT'] ?? 0),
                ];
            }

            if ($result === 'AUTH') {
                return ['status' => 'error', 'message' => 'QRZ authentication failed: invalid or expired API key'];
            }

            $reason = trim($params['REASON'] ?? $body);

            // QRZ returns RESULT=FAIL when every QSO in the batch is a duplicate.
            // Treat this as "already in sync" rather than a hard error.
            if (stripos($reason, 'duplicate') !== false) {
                return ['status' => 'duplicate', 'message' => 'All QSOs already in QRZ logbook', 'count' => 0];
            }

            return ['status' => 'error', 'message' => 'QRZ submission failed: ' . $reason];

        } catch (\Exception $e) {
            return [
                'status'  => 'error',
                'message' => 'Exception during QRZ submission: ' . $e->getMessage(),
            ];
        }
    }
}
