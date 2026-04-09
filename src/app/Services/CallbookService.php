<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Callbook lookup service supporting QRZ XML and HamQTH.
 *
 * Configure via config/services.php (CALLBOOK_DRIVER, QRZ_xx/HAMQTH_xx env vars).
 * Drivers are tried in order; the first successful result is returned.
 * Portable/prefixed callsigns (e.g. HB9VC/P) are retried with the base call
 * when the full call is not found.
 */
class CallbookService
{
    private const QRZ_URL    = 'https://xmldata.qrz.com/xml/current/';
    private const HAMQTH_URL = 'https://www.hamqth.com/xml.php';

    /**
     * Look up a callsign and return normalised operator data, or null if not found.
     *
     * Returned keys: callsign, name, gridsquare, city, state, country,
     *                email, iota, qsl_via, cqz, ituz, dxcc, lat, lon,
     *                image, lotw, eqsl, source, reduced.
     */
    public function lookup(string $callsign, bool $reduced = false): ?array
    {
        $callsign = strtoupper(trim($callsign));

        foreach ($this->drivers() as $driver) {
            $result = match ($driver) {
                'qrz'    => $this->lookupQrz($callsign, $reduced),
                'hamqth' => $this->lookupHamqth($callsign, $reduced),
                default  => null,
            };

            if ($result !== null) {
                return $result;
            }
        }

        // For portable/prefixed calls not found as-is, retry with the base call
        if (str_contains($callsign, '/') && ! $reduced) {
            $plain = $this->plainCall($callsign);
            if ($plain !== $callsign) {
                $result = $this->lookup($plain, true);
                if ($result) {
                    $result['reduced'] = true;
                }
                return $result;
            }
        }

        return null;
    }

    // ── QRZ XML API ────────────────────────────────────────────────────────────

    private function lookupQrz(string $callsign, bool $reduced): ?array
    {
        $key = $this->qrzSessionKey();
        if (! $key) {
            return null;
        }

        try {
            $xml = $this->qrzRequest($key, $callsign);

            // On session error, refresh key once and retry
            if ($xml && ! empty($xml->Session->Error)) {
                Cache::forget('callbook.qrz.session');
                $key = $this->qrzSessionKey();
                if (! $key) {
                    return null;
                }
                $xml = $this->qrzRequest($key, $callsign);
            }

            if (! $xml || ! isset($xml->Callsign)) {
                return null;
            }

            $c     = $xml->Callsign;
            $fname = trim((string) ($c->fname ?? ''));
            $lname = trim((string) ($c->name  ?? ''));

            $data = [
                'callsign'   => (string) ($c->call    ?? $callsign),
                'name'       => trim("$fname $lname") ?: null,
                'gridsquare' => $this->cleanGrid((string) ($c->grid    ?? '')),
                'city'       => (string) ($c->addr2   ?? ''),
                'state'      => (string) ($c->state   ?? ''),
                'country'    => (string) ($c->country ?? ''),
                'email'      => (string) ($c->email   ?? ''),
                'iota'       => (string) ($c->iota    ?? ''),
                'qsl_via'    => (string) ($c->qslmgr  ?? ''),
                'cqz'        => (string) ($c->cqzone  ?? ''),
                'ituz'       => (string) ($c->ituzone ?? ''),
                'dxcc'       => (string) ($c->dxcc    ?? ''),
                'lat'        => (string) ($c->lat     ?? ''),
                'lon'        => (string) ($c->lon     ?? ''),
                'image'      => (string) ($c->image   ?? ''),
                'lotw'       => (string) ($c->lotw    ?? ''),
                'eqsl'       => (string) ($c->eqsl    ?? ''),
                'source'     => 'QRZ',
                'reduced'    => false,
            ];

            if ($reduced) {
                foreach (['gridsquare', 'city', 'state', 'lat', 'lon', 'dxcc', 'iota', 'cqz', 'ituz'] as $field) {
                    $data[$field] = null;
                }
                $data['reduced'] = true;
            }

            return $this->normalise($data);

        } catch (\Throwable $e) {
            Log::warning("CallbookService: QRZ lookup failed for {$callsign}: " . $e->getMessage());
            return null;
        }
    }

    private function qrzRequest(string $key, string $callsign): ?\SimpleXMLElement
    {
        $response = Http::timeout(10)->get(self::QRZ_URL, [
            's'        => $key,
            'callsign' => $callsign,
        ]);

        if (! $response->successful()) {
            return null;
        }

        return simplexml_load_string($response->body()) ?: null;
    }

    private function qrzSessionKey(): ?string
    {
        $cached = Cache::get('callbook.qrz.session');
        if ($cached !== null) {
            return $cached;
        }

        $username = config('services.qrz.username');
        $password = config('services.qrz.password');
        if (! $username || ! $password) {
            return null;
        }

        try {
            $response = Http::timeout(10)->get(self::QRZ_URL, [
                'username' => $username,
                'password' => $password,
                'agent'    => 'hamradio-club-award-manager',
            ]);

            $xml = simplexml_load_string($response->body());
            $key = trim((string) ($xml->Session->Key ?? ''));

            if (! $key) {
                Log::warning('CallbookService: QRZ session key empty. Check credentials and subscription.');
                return null;
            }

            // QRZ XML session keys are valid for ~4 hours per their docs
            Cache::put('callbook.qrz.session', $key, now()->addHours(4));
            return $key;

        } catch (\Throwable $e) {
            Log::warning('CallbookService: QRZ session request failed: ' . $e->getMessage());
            return null;
        }
    }

    // ── HamQTH API ─────────────────────────────────────────────────────────────

    private function lookupHamqth(string $callsign, bool $reduced): ?array
    {
        $key = $this->hamqthSessionKey();
        if (! $key) {
            return null;
        }

        try {
            $xml = $this->hamqthRequest($key, $callsign);

            // On session error, refresh key once and retry
            if ($xml && ! empty($xml->session->error)) {
                Cache::forget('callbook.hamqth.session');
                $key = $this->hamqthSessionKey();
                if (! $key) {
                    return null;
                }
                $xml = $this->hamqthRequest($key, $callsign);
            }

            if (! $xml || ! isset($xml->search)) {
                return null;
            }

            $s = $xml->search;

            $data = [
                'callsign'   => (string) ($s->callsign  ?? $callsign),
                'name'       => (string) ($s->nick      ?? ''),
                'gridsquare' => $this->cleanGrid((string) ($s->grid      ?? '')),
                'city'       => (string) ($s->adr_city  ?? ''),
                'state'      => (string) ($s->us_state  ?? ''),
                'country'    => (string) ($s->country   ?? ''),
                'email'      => (string) ($s->email     ?? ''),
                'iota'       => (string) ($s->iota      ?? ''),
                'qsl_via'    => '',
                'cqz'        => (string) ($s->cq        ?? ''),
                'ituz'       => (string) ($s->itu       ?? ''),
                'dxcc'       => (string) ($s->adif      ?? ''),
                'lat'        => (string) ($s->latitude  ?? ''),
                'lon'        => (string) ($s->longitude ?? ''),
                'image'      => (string) ($s->picture   ?? ''),
                'lotw'       => '',
                'eqsl'       => '',
                'source'     => 'HamQTH',
                'reduced'    => false,
            ];

            if ($reduced) {
                foreach (['gridsquare', 'city', 'state', 'lat', 'lon', 'dxcc', 'iota', 'cqz', 'ituz'] as $field) {
                    $data[$field] = null;
                }
                $data['reduced'] = true;
            }

            return $this->normalise($data);

        } catch (\Throwable $e) {
            Log::warning("CallbookService: HamQTH lookup failed for {$callsign}: " . $e->getMessage());
            return null;
        }
    }

    private function hamqthRequest(string $key, string $callsign): ?\SimpleXMLElement
    {
        $response = Http::timeout(10)->get(self::HAMQTH_URL, [
            'id'       => $key,
            'callsign' => $callsign,
            'prg'      => 'hamradio-club-award-manager',
        ]);

        if (! $response->successful()) {
            return null;
        }

        return simplexml_load_string($response->body()) ?: null;
    }

    private function hamqthSessionKey(): ?string
    {
        $cached = Cache::get('callbook.hamqth.session');
        if ($cached !== null) {
            return $cached;
        }

        $username = config('services.hamqth.username');
        $password = config('services.hamqth.password');
        if (! $username || ! $password) {
            return null;
        }

        try {
            $response = Http::timeout(10)->get(self::HAMQTH_URL, [
                'u' => $username,
                'p' => $password,
            ]);

            $xml = simplexml_load_string($response->body());
            $key = trim((string) ($xml->session->session_id ?? ''));

            if (! $key) {
                Log::warning('CallbookService: HamQTH session key empty. Check credentials.');
                return null;
            }

            // HamQTH sessions are valid for ~1 hour; cache slightly under that
            Cache::put('callbook.hamqth.session', $key, now()->addMinutes(55));
            return $key;

        } catch (\Throwable $e) {
            Log::warning('CallbookService: HamQTH session request failed: ' . $e->getMessage());
            return null;
        }
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    /** Returns configured drivers in order, e.g. ['hamqth'] or ['qrz', 'hamqth']. */
    private function drivers(): array
    {
        $driver = config('services.callbook.driver', 'hamqth');
        return is_array($driver) ? $driver : [$driver];
    }

    /** For a portable/prefixed call like HB9VC/P or W1AW/6, return the base call. */
    private function plainCall(string $callsign): string
    {
        $parts = explode('/', $callsign);
        // The base call is typically the longest segment
        usort($parts, fn ($a, $b) => strlen($b) <=> strlen($a));
        return $parts[0];
    }

    /** Clamp grid squares to 8 characters max (some DBs return longer). */
    private function cleanGrid(string $grid): string
    {
        return strlen($grid) > 8 ? substr($grid, 0, 8) : $grid;
    }

    /** Convert empty strings to null for consistent consumer handling. */
    private function normalise(array $data): array
    {
        return array_map(fn ($v) => ($v === '') ? null : $v, $data);
    }
}
