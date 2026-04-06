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

/**
 * PHP port of src/lib/adif/parser.ts
 *
 * Parses ADIF (.adi/.adif) file content into structured records.
 */
class AdifParser
{
    /**
     * Parse an ADIF file content string.
     *
     * @return array{header: string, records: array<array<string, string>>}
     */
    public function parse(string $content): array
    {
        // Normalise line endings
        $text = str_replace(["\r\n", "\r"], "\n", $content);

        // Split header / body at <EOH>
        $eohPos = stripos($text, '<EOH>');
        if ($eohPos !== false) {
            $header = substr($text, 0, $eohPos);
            $body   = substr($text, $eohPos + 5);
        } else {
            $header = '';
            $body   = $text;
        }

        $records = [];
        // Split on <EOR> (case-insensitive)
        $parts = preg_split('/<EOR>/i', $body);

        foreach ($parts as $part) {
            $record = $this->parseRecord(trim($part));
            if (!empty($record)) {
                $records[] = $record;
            }
        }

        return ['header' => $header, 'records' => $records];
    }

    /**
     * Parse one ADIF record block into a key→value array (all keys uppercase).
     *
     * @return array<string, string>
     */
    private function parseRecord(string $text): array
    {
        $record = [];
        // Matches <FIELD_NAME:LENGTH> or <FIELD_NAME:LENGTH:TYPE>value
        preg_match_all('/<([A-Za-z_][A-Za-z0-9_]*)(?::(\d+)(?::[^>]*)?)?>([^<]*)/s', $text, $matches, PREG_SET_ORDER);

        foreach ($matches as $m) {
            $name   = strtoupper($m[1]);
            $length = $m[2] !== '' ? (int) $m[2] : null;
            $raw    = $m[3];
            $value  = $length !== null ? substr($raw, 0, $length) : $raw;

            if ($name !== 'EOR' && $name !== 'EOH') {
                $record[$name] = trim($value);
            }
        }

        return $record;
    }

    /**
     * Convert QSO_DATE (YYYYMMDD) + TIME_ON (HHMMSS or HHMM) to a UTC DateTime.
     * Returns null if the date string is malformed.
     */
    public function adifDateToDateTime(string $qsoDate, string $timeOn = ''): ?\DateTime
    {
        if (strlen($qsoDate) < 8) {
            return null;
        }

        $year  = substr($qsoDate, 0, 4);
        $month = substr($qsoDate, 4, 2);
        $day   = substr($qsoDate, 6, 2);

        // Strip non-digits, pad to 6 chars (HHMMSS), fill missing seconds with 00
        $t    = str_pad(preg_replace('/\D/', '', $timeOn), 6, '0');
        $hour = substr($t, 0, 2);
        $min  = substr($t, 2, 2);
        $sec  = substr($t, 4, 2);

        try {
            return new \DateTime("{$year}-{$month}-{$day}T{$hour}:{$min}:{$sec}Z", new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * Normalize a raw ADIF MODE + optional SUBMODE to a canonical value.
     *
     * Rules (matching bands.ts):
     *   LSB / USB           → mode=SSB,  submode preserved
     *   MFSK + submode=FT4  → mode=FT4,  submode=FT4
     *   everything else     → uppercased as-is
     *
     * @return array{mode: string|null, submode: string|null}
     */
    public function normalizeMode(?string $mode, ?string $submode = null): array
    {
        if (!$mode) {
            return ['mode' => null, 'submode' => $submode ? strtoupper($submode) : null];
        }

        $m = strtoupper($mode);
        $s = $submode ? strtoupper($submode) : null;

        if ($m === 'LSB') return ['mode' => 'SSB', 'submode' => $s ?? 'LSB'];
        if ($m === 'USB') return ['mode' => 'SSB', 'submode' => $s ?? 'USB'];
        if ($m === 'MFSK' && $s === 'FT4') return ['mode' => 'FT4', 'submode' => 'FT4'];

        return ['mode' => $m, 'submode' => $s];
    }

    /**
     * Compute summary stats from a list of parsed ADIF records.
     *
     * @param array<array<string, string>> $records
     * @return array{total: int, byMode: array<string,int>, byBand: array<string,int>, uniqueEntities: int, uniqueCallsigns: int}
     */
    public function computeStats(array $records): array
    {
        $byMode    = [];
        $byBand    = [];
        $entities  = [];
        $callsigns = [];

        foreach ($records as $r) {
            $mode = $r['SUBMODE'] ?? $r['MODE'] ?? 'UNKNOWN';
            $band = $r['BAND']    ?? 'UNKNOWN';

            $byMode[$mode] = ($byMode[$mode] ?? 0) + 1;
            $byBand[$band] = ($byBand[$band] ?? 0) + 1;

            if (!empty($r['DXCC'])) {
                $entities[$r['DXCC']] = true;
            } elseif (!empty($r['COUNTRY'])) {
                $entities[$r['COUNTRY']] = true;
            }

            if (!empty($r['CALL'])) {
                $callsigns[strtoupper($r['CALL'])] = true;
            }
        }

        return [
            'total'           => count($records),
            'byMode'          => $byMode,
            'byBand'          => $byBand,
            'uniqueEntities'  => count($entities),
            'uniqueCallsigns' => count($callsigns),
        ];
    }
}
