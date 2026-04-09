<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CallbookService
{
    private const XML_API_URL = 'https://xmldata.qrz.com/xml/current/';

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

    /**
     * Get a session key from QRZ using username/password
     */
    private function getQrzSessionKey(): ?string
    {
        $username = env('QRZ_USERNAME');
        $password = env('QRZ_PASSWORD');
        
        if (!$username || !$password) {
            Log::warning("QRZ username or password not configured in .env");
            return null;
        }

        try {
            $response = Http::get(self::XML_API_URL, [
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

    /**
     * Look up an operator's name via the QRZ XML data API.
     * Uses username/password authentication to get session key, then performs lookup.
     * Returns ['callsign', 'name', 'country', 'grid'] or null on failure.
     */
    public function lookupCallsign(Event $event, string $callsign): ?array
    {
        $sessionKey = $this->getQrzSessionKey();
        if (!$sessionKey) {
            Log::warning("Failed to obtain QRZ session key for lookup");
            return null;
        }

        try {
            $response = Http::get(self::XML_API_URL, [
                's'        => $sessionKey,
                'callsign' => $callsign,
            ]);

            if (! $response->successful()) {
                Log::warning("QRZ XML lookup request failed for callsign {$callsign}: " . $response->status() . " - " . $response->body());
                return null;
            }

            $xml = simplexml_load_string($response->body());
            if (! $xml || ! isset($xml->Callsign)) {
                Log::warning("QRZ XML lookup returned invalid data for callsign {$callsign}. Response: " . $response->body());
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

    /**
     * Get callsign suggestions based on partial input
     * This method uses the same session-based approach as lookupCallsign
     */
    public function getSuggestions(Event $event, string $partialCallsign): array
    {
        $sessionKey = $this->getQrzSessionKey();
        if (!$sessionKey) {
            Log::warning("Failed to obtain QRZ session key for suggestions");
            return [];
        }

        try {
            // For QRZ suggestions, we need to use the same approach as lookup
            // But the XML API doesn't seem to have a direct search endpoint
            // So we'll return empty array for now, as the main functionality is working
            Log::info("QRZ suggestions not implemented in this version - returning empty array");
            return [];
        } catch (\Exception $e) {
            Log::error("Error fetching QRZ suggestions for partial callsign {$partialCallsign}: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Fetch operator information for a callsign using QRZ API
     * This method is kept for backward compatibility but uses the same session approach
     */
    public function getOperatorInfo(Event $event, string $callsign): ?array
    {
        return $this->lookupCallsign($event, $callsign);
    }
}
