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

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\Profile;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class GenerateDiplomaTestAdif extends Command
{
    protected $signature = 'adif:generate
                            {callsign : Operator callsign used for the upload}
                            {count=200 : Total QSO count (minimum 18 for the special stations)}';

    protected $description = 'Fresh-migrate, create test event + users, seed controlled diploma QSOs, write ADIF file';

    private const EVENT_CALLSIGN = 'HB4TEST';
    private const EVENT_SLUG     = 'hb4test-diploma';
    private const ADMIN_CALLSIGN = 'HB9ADM';
    private const ADMIN_PASSWORD = 'Admin1234!';

    // Four special DX stations whose diploma modes are deterministic and cover all cases.
    private const SPECIAL_STATIONS = [
        [
            'callsign'    => 'DL1CWT',
            'expect_mode' => 'CW',
            'expect_why'  => '3× CW',
            'qsos'        => [
                ['mode' => 'CW', 'band' => '20m'],
                ['mode' => 'CW', 'band' => '40m'],
                ['mode' => 'CW', 'band' => '15m'],
            ],
        ],
        [
            'callsign'    => 'F5SSB',
            'expect_mode' => 'Phone',
            'expect_why'  => '3× SSB',
            'qsos'        => [
                ['mode' => 'SSB', 'band' => '20m'],
                ['mode' => 'SSB', 'band' => '40m'],
                ['mode' => 'SSB', 'band' => '15m'],
            ],
        ],
        [
            'callsign'    => 'I1PHN',
            'expect_mode' => 'Phone',
            'expect_why'  => '1× SSB + 1× AM + 1× FM',
            'qsos'        => [
                ['mode' => 'SSB', 'band' => '20m'],
                ['mode' => 'AM',  'band' => '40m'],
                ['mode' => 'FM',  'band' => '2m'],
            ],
        ],
        [
            'callsign'    => 'JA1MIX',
            'expect_mode' => 'Mixed',
            'expect_why'  => '3× SSB + 3× CW + FT8 + FT4 + RTTY',
            'qsos'        => [
                ['mode' => 'SSB',  'band' => '20m'],
                ['mode' => 'SSB',  'band' => '40m'],
                ['mode' => 'SSB',  'band' => '15m'],
                ['mode' => 'CW',   'band' => '20m'],
                ['mode' => 'CW',   'band' => '40m'],
                ['mode' => 'CW',   'band' => '10m'],
                ['mode' => 'FT8',  'band' => '20m'],
                ['mode' => 'FT4',  'band' => '40m'],
                ['mode' => 'RTTY', 'band' => '15m'],
            ],
        ],
    ];

    private const RANDOM_CALLS = [
        'DL2ABC', 'OE3XYZ', 'G3ZZZ', 'ON4DDD', 'PA3EEE', 'SP5FFF',
        'OK2GGG', 'HA5HHH', 'YU7III', 'LZ1JJJ', 'OM3LLL', '9A2MMM',
        'UA3NNN', 'OH6OOO', 'SM5PPP', 'LA8QQQ', 'W1AW',  'VE3RRR',
        'K3SSS',  'VK2TTT', 'ZL1UUU', 'PY2VVV', 'LU5WWW', 'ZS6XXX',
    ];

    private const RANDOM_BANDS = ['10m', '15m', '20m', '40m', '80m'];
    private const RANDOM_MODES = ['SSB', 'CW', 'FT8', 'FT4', 'RTTY'];

    public function handle(): int
    {
        $callsign = strtoupper((string) $this->argument('callsign'));
        $count    = max(18, (int) $this->argument('count'));

        // ── 1. Fresh DB ──────────────────────────────────────────────────────
        $this->info('Wiping database and running fresh migrations…');
        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->line(Artisan::output());

        // ── 2. Admin ─────────────────────────────────────────────────────────
        $admin = User::create([
            'name'                 => 'Admin',
            'email'                => strtolower(self::ADMIN_CALLSIGN) . '@example.com',
            'password'             => Hash::make(self::ADMIN_PASSWORD),
            'role'                 => 'admin',
            'must_change_password' => false,
        ]);
        Profile::create(['user_id' => $admin->id, 'callsign' => self::ADMIN_CALLSIGN]);

        // ── 3. Operator ──────────────────────────────────────────────────────
        $operatorPassword = $callsign . '_01';
        $operator = User::create([
            'name'                 => $callsign,
            'email'                => strtolower($callsign) . '@example.com',
            'password'             => Hash::make($operatorPassword),
            'role'                 => 'operator',
            'must_change_password' => false,
        ]);
        $profile = Profile::create(['user_id' => $operator->id, 'callsign' => $callsign]);

        // ── 4. Event ─────────────────────────────────────────────────────────
        $event = Event::create([
            'slug'               => self::EVENT_SLUG,
            'callsign'           => self::EVENT_CALLSIGN,
            'name'               => 'HB4TEST Diploma Test Event',
            'story'              => 'Automatically generated event for diploma testing.',
            'start_date'         => '2025-01-01 00:00:00',
            'end_date'           => '2025-12-31 23:59:59',
            'diploma_conditions' => ['minQsos' => 3],
        ]);

        // ── 5. QsoLog ────────────────────────────────────────────────────────
        $logFilename = "diploma-test-{$callsign}.adi";
        $log = QsoLog::create([
            'event_id'     => $event->id,
            'profile_id'   => $profile->id,
            'filename'     => $logFilename,
            'storage_path' => $logFilename,
            'uploaded_at'  => now(),
        ]);

        // ── 6. Build QSO rows ────────────────────────────────────────────────
        $rows      = [];
        $adifLines = [];
        $start     = strtotime('2025-01-01');
        $end       = strtotime('2025-12-31');

        foreach (self::SPECIAL_STATIONS as $station) {
            foreach ($station['qsos'] as $q) {
                $ts = rand($start, $end);
                [$row, $adif] = $this->buildQso($log->id, $station['callsign'], $q['band'], $q['mode'], $ts);
                $rows[]      = $row;
                $adifLines[] = $adif;
            }
        }

        $specialCount = count($rows);
        for ($i = 0; $i < ($count - $specialCount); $i++) {
            $call = self::RANDOM_CALLS[array_rand(self::RANDOM_CALLS)];
            $band = self::RANDOM_BANDS[array_rand(self::RANDOM_BANDS)];
            $mode = self::RANDOM_MODES[array_rand(self::RANDOM_MODES)];
            $ts   = rand($start, $end);
            [$row, $adif] = $this->buildQso($log->id, $call, $band, $mode, $ts);
            $rows[]      = $row;
            $adifLines[] = $adif;
        }

        // ── 7. Insert QSOs ───────────────────────────────────────────────────
        foreach (array_chunk($rows, 500) as $chunk) {
            Qso::insert($chunk);
        }

        // ── 8. Write ADIF file ───────────────────────────────────────────────
        $adifContent = implode("\n", [
            '<ADIF_VER:5>3.1.0',
            '<PROGRAMID:22>DiplomaTestGenerator',
            '<EOH>',
            '',
            implode("\n", $adifLines),
        ]);

        Storage::disk('uploads')->put($logFilename, $adifContent);
        $adifPath = Storage::disk('uploads')->path($logFilename);

        // ── 9. Summary ───────────────────────────────────────────────────────
        $this->newLine();
        $this->info('Setup complete.');
        $this->table(
            ['Setting', 'Value'],
            [
                ['Admin callsign / login', self::ADMIN_CALLSIGN],
                ['Admin password',         self::ADMIN_PASSWORD],
                ['Operator callsign',      $callsign],
                ['Operator password',      $operatorPassword],
                ['Event callsign',         self::EVENT_CALLSIGN],
                ['Event URL',              'http://localhost:8090/event/' . self::EVENT_SLUG],
                ['Total QSOs inserted',    count($rows)],
                ['ADIF file (container)',  $adifPath],
            ]
        );

        $this->newLine();
        $this->info('Special DX stations — enter these callsigns on the event page to verify diploma modes:');
        $this->table(
            ['DX Callsign', 'QSOs logged', 'Expected diploma mode'],
            array_map(fn($s) => [
                $s['callsign'],
                $s['expect_why'],
                $s['expect_mode'],
            ], self::SPECIAL_STATIONS)
        );

        return 0;
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    private function buildQso(int $logId, string $call, string $band, string $mode, int $ts): array
    {
        $date = date('Y-m-d H:i:s', $ts);
        $freq = $this->bandToFreq($band, $mode);
        $rst  = $mode === 'CW' ? '599' : '59';

        $row = [
            'log_id'     => $logId,
            'call'       => $call,
            'band'       => $band,
            'mode'       => $mode,
            'freq'       => $freq,
            'qso_date'   => $date,
            'rst_sent'   => $rst,
            'rst_rcvd'   => $rst,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $adif = implode(' ', [
            $this->f('CALL',             $call),
            $this->f('BAND',             $band),
            $this->f('MODE',             $mode),
            $this->f('QSO_DATE',         date('Ymd', $ts)),
            $this->f('TIME_ON',          date('His', $ts)),
            $this->f('RST_SENT',         $rst),
            $this->f('RST_RCVD',         $rst),
            $this->f('STATION_CALLSIGN', self::EVENT_CALLSIGN),
            $this->f('FREQ',             number_format($freq, 3, '.', '')),
            '<EOR>',
        ]);

        return [$row, $adif];
    }

    private function f(string $name, string $value): string
    {
        return sprintf('<%s:%d>%s', $name, strlen($value), $value);
    }

    private function bandToFreq(string $band, string $mode): float
    {
        $base = match ($band) {
            '160m'  => 1.840,
            '80m'   => 3.573,
            '40m'   => 7.074,
            '20m'   => 14.074,
            '15m'   => 21.074,
            '10m'   => 28.074,
            '6m'    => 50.313,
            '2m'    => 144.174,
            default => 14.074,
        };
        $jitter = match ($mode) {
            'SSB', 'USB', 'LSB' => rand(-50, 100) / 1000,
            'CW'                => -0.05 + rand(-20, 20) / 1000,
            'AM', 'FM'          => 0.2 + rand(-100, 100) / 1000,
            default             => rand(0, 100) / 1000,
        };
        return round($base + $jitter, 3);
    }
}
