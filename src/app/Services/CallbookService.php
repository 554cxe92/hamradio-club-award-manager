<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CallbookService
{
    private const QRZ_API_URL     = 'https://xmldata.qrz.com/xml/current/';
    private const HAMQTH_API_URL  = 'https://www.hamqth.com/xml.php';

    public function __construct(private LoTWService $lotw) {}

    private function source(): string
    {
        $driver = env('CALLBOOK_DRIVER', 'qrz');
        // Handle both single driver and fallback chain configurations
        if (is_array($driver)) {
            return strtolower($driver[0]);
        }
        return strtolower($driver);
    }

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

    /**
     * Obtain a session key from the configured callbook source (QRZ or HamQTH).
     */
    private function getSessionKey(): ?string
    {
        $source = $this->source();
        if ($source === 'hamqth') {
            return $this->getHamQthSessionKey();
        }

        return $this->getQrzSessionKey();
    }

    private function getQrzSessionKey(): ?string
    {
        $username = env('QRZ_USERNAME');
        $password = env('QRZ_PASSWORD');

        if (!$username || !$password) {
            Log::warning("QRZ username or password not configured in .env");
            return null;
        }

        try {
            $response = Http::get(self::QRZ_API_URL, [
                'username' => $username,
                'password' => $password,
                'agent'    => 'hamradio-club-award-manager',
            ]);

            if (!$response->successful()) {
                Log::warning("QRZ session request failed: " . $response->status() . " - " . $response->body());
                return null;
            }

            $xml = simplexml_load_string($response->body());
            if (!$xml || !isset($xml->Session->Key)) {
                Log::warning("QRZ session response invalid: " . $response->body());
                return null;
            }

            $key = trim((string) $xml->Session->Key);
            if (empty($key)) {
                Log::warning("QRZ session key is empty");
                return null;
            }

            return $key;
        } catch (\Exception $e) {
            Log::error("QRZ session key retrieval failed: " . $e->getMessage());
            return null;
        }
    }

    private function getHamQthSessionKey(): ?string
    {
        $username = env('HAMQTH_USERNAME');
        $password = env('HAMQTH_PASSWORD');

        if (!$username || !$password) {
            Log::warning("HamQTH username or password not configured in .env");
            return null;
        }

        try {
            $response = Http::get(self::HAMQTH_API_URL, [
                'u' => $username,
                'p' => $password,
            ]);

            if (!$response->successful()) {
                Log::warning("HamQTH session request failed: " . $response->status() . " - " . $response->body());
                return null;
            }

            $xml = simplexml_load_string($response->body());
            if (!$xml || !isset($xml->session->session_id)) {
                Log::warning("HamQTH session response invalid: " . $response->body());
                return null;
            }

            $key = trim((string) $xml->session->session_id);
            if (empty($key)) {
                Log::warning("HamQTH session_id is empty");
                return null;
            }

            return $key;
        } catch (\Exception $e) {
            Log::error("HamQTH session key retrieval failed: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Look up an operator via the configured callbook source.
     * Returns ['callsign', 'name', 'country', 'grid'] or null on failure.
     */
    public function lookupCallsign(Event $event, string $callsign): ?array
    {
        $sessionKey = $this->getSessionKey();
        if (!$sessionKey) {
            Log::warning("Failed to obtain session key for callsign lookup (driver: {$this->source()})");
            return null;
        }

        Log::info("Callsign lookup for {$callsign} via " . strtoupper($this->source()));

        $source = $this->source();
        if ($source === 'hamqth') {
            return $this->lookupHamQth($callsign, $sessionKey);
        }

        return $this->lookupQrz($callsign, $sessionKey);
    }

    private function lookupQrz(string $callsign, string $sessionKey): ?array
    {
        try {
            $response = Http::get(self::QRZ_API_URL, [
                's'        => $sessionKey,
                'callsign' => $callsign,
            ]);

            if (!$response->successful()) {
                Log::warning("QRZ XML lookup failed for {$callsign}: " . $response->status() . " - " . $response->body());
                return null;
            }

            $xml = simplexml_load_string($response->body());
            if (!$xml || !isset($xml->Callsign)) {
                Log::warning("QRZ XML lookup returned invalid data for {$callsign}. Response: " . $response->body());
                return null;
            }

            $c     = $xml->Callsign;
            $fname = trim((string) ($c->fname ?? ''));
            $lname = trim((string) ($c->name  ?? ''));
            $name  = trim("$fname $lname") ?: null;

            return [
                'callsign' => (string) ($c->call ?? $callsign),
                'name'     => $name,
                'country'  => (string) ($c->country ?? ''),
                'grid'     => (string) ($c->grid    ?? ''),
            ];
        } catch (\Exception $e) {
            Log::error("QRZ XML lookup failed for $callsign: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
            return null;
        }
    }

    private function lookupHamQth(string $callsign, string $sessionKey): ?array
    {
        try {
            $response = Http::get(self::HAMQTH_API_URL, [
                'id'       => $sessionKey,
                'callsign' => $callsign,
                'prg'      => 'hamradio-club-award-manager',
            ]);

            if (!$response->successful()) {
                Log::warning("HamQTH XML lookup failed for {$callsign}: " . $response->status() . " - " . $response->body());
                return null;
            }

            $xml = simplexml_load_string($response->body());
            if (!$xml || !isset($xml->search)) {
                Log::warning("HamQTH XML lookup returned invalid data for {$callsign}. Response: " . $response->body());
                return null;
            }

            $s    = $xml->search;
            $name = trim((string) ($s->adr_name ?? '')) ?: null;

            return [
                'callsign' => (string) ($s->callsign ?? $callsign),
                'name'     => $name,
                'country'  => (string) ($s->country  ?? ''),
                'grid'     => (string) ($s->grid      ?? ''),
            ];
        } catch (\Exception $e) {
            Log::error("HamQTH XML lookup failed for $callsign: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
            return null;
        }
    }

    public function getSuggestions(Event $event, string $partialCallsign): array
    {
        return [];
    }

    public function getOperatorInfo(Event $event, string $callsign): ?array
    {
        return $this->lookupCallsign($event, $callsign);
    }
}
