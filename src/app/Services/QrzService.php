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

        $totalQsos    = 0;
        $successCount = 0;
        $errorCount   = 0;
        $errors       = [];

        foreach ($logs as $log) {
            $qsos = Qso::where('log_id', $log->id)->get();

            if ($qsos->isEmpty()) {
                continue;
            }

            $totalQsos += $qsos->count();
            $adifData   = $this->generateAdif($qsos);

            try {
                $response = $this->submitToQrz($adifData, $event->qrz_api_key);

                if ($response['status'] === 'success') {
                    $successCount += $qsos->count();
                } else {
                    $errorCount += $qsos->count();
                    $errors[]    = $response['message'] ?? 'Unknown error';
                }
            } catch (\Exception $e) {
                $errorCount += $qsos->count();
                $errors[]    = $e->getMessage();
            }
        }

        $syncedAt = null;
        if ($errorCount === 0 && $successCount > 0) {
            $syncedAt                  = now();
            $event->qrz_last_sync_at   = $syncedAt;
            $event->save();
        }

        return [
            'submitted'     => $successCount,
            'synced_at'     => $syncedAt?->toISOString(),
            'success'       => $errorCount === 0,
            'message'       => $errorCount === 0 ? 'Successfully submitted to QRZ' : 'Some QSOs failed to submit',
            'count'         => $totalQsos,
            'success_count' => $successCount,
            'error_count'   => $errorCount,
            'errors'        => $errors,
        ];
    }

    /**
     * Generate a valid ADIF string using the length-encoded field format:
     *   <FIELD_NAME:LENGTH>VALUE
     * Reference: https://adif.org/adif
     */
    private function generateAdif($qsos): string
    {
        // ADIF header — EOH marks end of header
        $adif = "<ADIF_VER:3>3.0 <EOH>\n";

        foreach ($qsos as $qso) {
            $date    = $qso->qso_date->format('Ymd');   // YYYYMMDD
            $timeOn  = $qso->qso_date->format('Hi');    // HHMM (no colon)
            $call    = strtoupper($qso->call);
            $band    = $qso->band;
            $mode    = strtoupper($qso->mode);
            $rstRcvd = $qso->rst_rcvd ?? '59';
            $rstSent = $qso->rst_sent ?? '59';
            $qslRcvd = $qso->qsl_rcvd ?? 'N';
            $qslSent = $qso->qsl_sent ?? 'N';

            $fields = [
                ['QSO_DATE', $date],
                ['TIME_ON',  $timeOn],
                ['CALL',     $call],
                ['BAND',     $band],
                ['MODE',     $mode],
                ['RST_RCVD', $rstRcvd],
                ['RST_SENT', $rstSent],
                ['QSL_RCVD', $qslRcvd],
                ['QSL_SENT', $qslSent],
            ];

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
            Log::info('QRZ logbook API response', ['status' => $response->status(), 'body' => $body]);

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
                return ['status' => 'success', 'message' => 'Successfully submitted to QRZ'];
            }

            if ($result === 'AUTH') {
                return ['status' => 'error', 'message' => 'QRZ authentication failed: invalid or expired API key'];
            }

            $reason = trim($params['REASON'] ?? $body);
            return ['status' => 'error', 'message' => 'QRZ submission failed: ' . $reason];

        } catch (\Exception $e) {
            return [
                'status'  => 'error',
                'message' => 'Exception during QRZ submission: ' . $e->getMessage(),
            ];
        }
    }
}
