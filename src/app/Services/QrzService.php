<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class QrzService
{
    private const API_URL     = 'https://logbook.qrz.com/api';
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
     * Uses the event's qrz_api_key directly as the session key —
     * the same key used for logbook uploads works for XML lookups too.
     * Returns ['callsign', 'name', 'country', 'grid'] or null on failure.
     */
    public function lookupCallsign(Event $event, string $callsign): ?array
    {
        $apiKey = $event->qrz_api_key;
        if (! $apiKey) {
            Log::warning("No QRZ API key configured for event ID " . $event->id);
            return null;
        }

        try {
            $response = Http::get(self::XML_API_URL, [
                's'        => $apiKey,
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
