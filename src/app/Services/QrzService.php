<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Support\Facades\Http;

class QrzService
{
    public function __construct(private LoTWService $lotw) {}

    public function submit(Event $event): array
    {
        if (empty($event->qrz_api_key)) {
            throw new \RuntimeException('QRZ.com API key is not configured for this event.');
        }

        $qsos = $event->logs()
            ->with('qsos')
            ->get()
            ->flatMap(fn($log) => $log->qsos)
            ->sortBy('qso_date');

        if ($qsos->isEmpty()) {
            throw new \RuntimeException('No QSOs found for this event.');
        }

        $adif = $this->lotw->generateAdif($qsos, $event->callsign);

        $response = Http::asForm()->post('https://logbook.qrz.com/api', [
            'KEY'    => $event->qrz_api_key,
            'ACTION' => 'INSERT',
            'ADIF'   => $adif,
        ]);

        $body = $response->body();

        if (!$response->successful() || str_contains($body, 'RESULT=FAIL')) {
            preg_match('/REASON=([^&\n]+)/', $body, $m);
            $reason = $m[1] ?? substr($body, 0, 200);
            throw new \RuntimeException('QRZ.com upload failed: ' . $reason);
        }

        $syncedAt = now();
        $event->update(['qrz_last_sync_at' => $syncedAt]);

        return ['submitted' => $qsos->count(), 'synced_at' => $syncedAt->toISOString()];
    }
}
