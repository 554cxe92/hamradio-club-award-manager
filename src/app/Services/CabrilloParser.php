<?php

namespace App\Services;

class CabrilloParser
{
    // Matches standard ITU amateur callsigns including digit-starting prefixes (3A, 4X, 5B, 9A…).
    // Digit-only tokens (RST "599", zone "14") never match because the optional digit-start
    // form requires the second character to be a letter (e.g. "3A"), preventing false hits.
    private const CALLSIGN_RE = '/^([A-Z][A-Z0-9]{0,2}|[0-9][A-Z])[0-9][A-Z0-9]{1,4}(\/[A-Z0-9]+)?$/';

    public function parse(string $text): array
    {
        $headers = [];
        $qsos    = [];

        foreach (preg_split('/\r?\n/', $text) as $raw) {
            $line = rtrim($raw);
            if ($line === '' || stripos($line, 'START-OF-LOG') === 0) continue;
            if (stripos($line, 'END-OF-LOG') === 0) break;

            if (! preg_match('/^([A-Z0-9\-]+):\s*(.*)/i', $line, $m)) continue;

            $key   = strtoupper($m[1]);
            $value = trim($m[2]);

            if ($key === 'QSO' || $key === 'SWL') {
                $qso = $this->parseQsoLine($value);
                if ($qso !== null) {
                    $qsos[] = $qso;
                }
            } else {
                $headers[$key] = $value;
            }
        }

        $qth = implode(', ', array_filter([
            $headers['ADDRESS-CITY']            ?? null,
            $headers['ADDRESS-STATE-PROVINCE']  ?? null,
            $headers['ADDRESS-COUNTRY']         ?? null,
        ]));
        if ($qth === '') {
            $qth = $headers['ADDRESS'] ?? null;
        }

        return [
            'callsign' => isset($headers['CALLSIGN']) ? strtoupper($headers['CALLSIGN']) : null,
            'name'     => $headers['NAME']    ?? null,
            'qth'      => $qth ?: null,
            'contest'  => $headers['CONTEST'] ?? null,
            'qsos'     => $qsos,
        ];
    }

    private function parseQsoLine(string $line): ?array
    {
        // Cabrillo QSO line: FREQ MODE DATE TIME MYCALL [exch_sent…] THEIRCALL [exch_rcvd…]
        $parts = preg_split('/\s+/', trim($line));
        if (count($parts) < 6) {
            return null;
        }

        $freq   = (float) $parts[0];
        $mode   = $parts[1];
        $date   = $parts[2]; // YYYY-MM-DD
        $time   = $parts[3]; // HHMM
        $mycall = strtoupper($parts[4]);

        // Scan tokens from index 5 onwards; first token matching callsign pattern is theircall
        $theircall = null;
        $rstSent   = null;
        $rstRcvd   = null;

        for ($i = 5; $i < count($parts); $i++) {
            if (preg_match(self::CALLSIGN_RE, strtoupper($parts[$i]))) {
                $theircall = strtoupper($parts[$i]);
                // Last numeric-only token before theircall is RST sent
                for ($j = 5; $j < $i; $j++) {
                    if (preg_match('/^\d{2,3}$/', $parts[$j])) {
                        $rstSent = $parts[$j];
                    }
                }
                // First token after theircall is RST received
                if (isset($parts[$i + 1]) && preg_match('/^\d{2,3}$/', $parts[$i + 1])) {
                    $rstRcvd = $parts[$i + 1];
                }
                break;
            }
        }

        if ($theircall === null) {
            return null;
        }

        return [
            'freq'      => $freq,
            'band'      => $this->freqToBand($freq),
            'mode'      => $this->normalizeMode($mode),
            'date'      => $date,
            'time'      => $time,
            'mycall'    => $mycall,
            'theircall' => $theircall,
            'rst_sent'  => $rstSent,
            'rst_rcvd'  => $rstRcvd,
        ];
    }

    private function freqToBand(float $khz): ?string
    {
        return match (true) {
            $khz >= 1800   && $khz <= 2000   => '160m',
            $khz >= 3500   && $khz <= 4000   => '80m',
            $khz >= 5250   && $khz <= 5450   => '60m',
            $khz >= 7000   && $khz <= 7300   => '40m',
            $khz >= 10100  && $khz <= 10150  => '30m',
            $khz >= 14000  && $khz <= 14350  => '20m',
            $khz >= 18068  && $khz <= 18168  => '17m',
            $khz >= 21000  && $khz <= 21450  => '15m',
            $khz >= 24890  && $khz <= 24990  => '12m',
            $khz >= 28000  && $khz <= 29700  => '10m',
            $khz >= 50000  && $khz <= 54000  => '6m',
            $khz >= 144000 && $khz <= 148000 => '2m',
            $khz >= 430000 && $khz <= 440000 => '70cm',
            $khz >= 1240000&& $khz <= 1300000=> '13cm',
            default => null,
        };
    }

    private function normalizeMode(string $mode): string
    {
        return match (strtoupper($mode)) {
            'PH', 'USB', 'LSB' => 'SSB',
            'SSB'               => 'SSB',
            'CW'                => 'CW',
            'RY', 'RTTY'       => 'RTTY',
            'FT', 'FT8'        => 'FT8',
            'FT4'               => 'FT4',
            'AM'                => 'AM',
            'FM'                => 'FM',
            'PSK', 'PSK31'     => 'PSK31',
            default             => strtoupper($mode),
        };
    }
}
