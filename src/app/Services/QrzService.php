<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class QrzService
{
    private const API_URL     = 'https://logbook.qrz.com/api';
    private const XML_API_URL = 'https://xmldata.qrz.com/xml/current/';
    private const SESSION_KEY = 'qrz_xml_session';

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

        $response = Http::asForm()->post(self::API_URL, [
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
     * Look up an operator's name via the QRZ XML data API.
     * Uses the event's qrz_username / qrz_password credentials.
     * Returns ['callsign', 'name', 'country', 'grid'] or null on failure.
     */
    public function lookupCallsign(Event $event, string $callsign): ?array
    {
        $username = $event->qrz_username;
        $password = $event->qrz_password;

        if (! $username || ! $password) {
            return null;
        }

        $cacheKey = self::SESSION_KEY . '_' . $event->id;
        $session  = $this->xmlSession($username, $password, $cacheKey);
        if (! $session) {
            return null;
        }

        return $this->xmlFetch($callsign, $session, $username, $password, $cacheKey);
    }

    private function xmlFetch(string $callsign, string $session, string $username, string $password, string $cacheKey): ?array
    {
        try {
            $response = Http::get(self::XML_API_URL, [
                's'        => $session,
                'callsign' => $callsign,
            ]);

            if (! $response->successful()) {
                return null;
            }

            $xml = simplexml_load_string($response->body());
            if (! $xml) {
                return null;
            }

            // Refresh cached session key if the response contains a new one
            if (isset($xml->Session->Key)) {
                Cache::put($cacheKey, (string) $xml->Session->Key, now()->addHours(23));
            }

            // Handle session expiry — retry once with a fresh session
            if (isset($xml->Session->Error)) {
                $err = (string) $xml->Session->Error;
                if (str_contains($err, 'Session Timeout') || str_contains($err, 'Invalid session')) {
                    Cache::forget($cacheKey);
                    $fresh = $this->xmlSession($username, $password, $cacheKey);
                    return $fresh ? $this->xmlFetch($callsign, $fresh, $username, $password, $cacheKey) : null;
                }
                return null;
            }

            if (! isset($xml->Callsign)) {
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
            Log::error("QRZ XML lookup failed for $callsign: " . $e->getMessage());
            return null;
        }
    }

    private function xmlSession(string $username, string $password, string $cacheKey): ?string
    {
        if ($cached = Cache::get($cacheKey)) {
            return $cached;
        }

        try {
            $response = Http::get(self::XML_API_URL, [
                'username' => $username,
                'password' => $password,
                'agent'    => 'HamRadioAwardManager/1.0',
            ]);

            if (! $response->successful()) {
                return null;
            }

            $xml = simplexml_load_string($response->body());
            if (! $xml || ! isset($xml->Session->Key)) {
                return null;
            }

            $key = (string) $xml->Session->Key;
            Cache::put($cacheKey, $key, now()->addHours(23));

            return $key;
        } catch (\Exception $e) {
            Log::error('QRZ XML session fetch failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Fetch operator information for a callsign using QRZ API
     */
    public function getOperatorInfo(Event $event, string $callsign): ?array
    {
        try {
            // Get the QRZ API key from the event (it's encrypted, so we need to decrypt it)
            $apiKey = $event->qrz_api_key;
            
            if (!$apiKey) {
                return null;
            }

            // Make the API request
            $response = Http::withHeaders([
                'Content-Type' => 'application/x-www-form-urlencoded',
            ])->post(self::API_URL, [
                'KEY' => $apiKey,
                'ACTION' => 'lookup',
                'ADIF' => '1',
                'CALL' => $callsign,
            ]);

            // Check if the request was successful
            if (!$response->successful()) {
                Log::warning("QRZ API request failed for callsign {$callsign}: " . $response->status());
                return null;
            }

            // Parse the XML response
            $xml = simplexml_load_string($response->body());
            
            if (!$xml || !isset($xml->callsign)) {
                return null;
            }

            // Extract relevant information
            $operator = [
                'callsign' => (string)$xml->callsign,
                'name' => (string)($xml->fname ?? $xml->name ?? ''),
                'grid' => (string)($xml->grid ?? ''),
                'city' => (string)($xml->city ?? ''),
                'state' => (string)($xml->state ?? ''),
                'country' => (string)($xml->country ?? ''),
                'qslmgr' => (string)($xml->qslmgr ?? ''),
            ];

            return $operator;
        } catch (\Exception $e) {
            Log::error("Error fetching QRZ data for callsign {$callsign}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Get callsign suggestions based on partial input
     */
    public function getSuggestions(Event $event, string $partialCallsign): array
    {
        try {
            $apiKey = $event->qrz_api_key;
            
            if (!$apiKey) {
                return [];
            }

            // Make the API request for suggestions
            $response = Http::withHeaders([
                'Content-Type' => 'application/x-www-form-urlencoded',
            ])->post(self::API_URL, [
                'KEY' => $apiKey,
                'ACTION' => 'search',
                'ADIF' => '1',
                'CALL' => $partialCallsign . '*',
            ]);

            if (!$response->successful()) {
                Log::warning("QRZ API search request failed for partial callsign {$partialCallsign}: " . $response->status());
                return [];
            }

            // Parse the XML response
            $xml = simplexml_load_string($response->body());
            
            if (!$xml || !isset($xml->callsign)) {
                return [];
            }

            // Handle both single result and multiple results
            $results = [];
            
            if (isset($xml->callsign[0])) {
                // Multiple results
                foreach ($xml->callsign as $call) {
                    $results[] = [
                        'callsign' => (string)$call,
                    ];
                }
            } else {
                // Single result
                $results[] = [
                    'callsign' => (string)$xml->callsign,
                ];
            }

            return $results;
        } catch (\Exception $e) {
            Log::error("Error fetching QRZ suggestions for partial callsign {$partialCallsign}: " . $e->getMessage());
            return [];
        }
    }
}
