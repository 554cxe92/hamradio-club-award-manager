<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Models\OperatorSession;
use App\Models\Profile;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class QsoSeeder extends Seeder
{
    public function run(): void
    {
        // ── Admin user ───────────────────────────────────────────────────────
        // Look up by callsign first so running after LargeEventSeeder doesn't conflict.
        $adminProfile = Profile::where('callsign', 'HB9ADM')->first();
        if ($adminProfile) {
            $admin = $adminProfile->user;
        } else {
            $admin = User::firstOrCreate(
                ['email' => 'admin@hb9vc.ch'],
                ['name' => 'Admin', 'password' => Hash::make('HB9ADM'), 'role' => 'admin']
            );
            $adminProfile = Profile::create(['user_id' => $admin->id, 'callsign' => 'HB9ADM']);
        }

        // ── Operators ────────────────────────────────────────────────────────
        $operators = [];
        $opData = [
            ['callsign' => 'HB9XYZ', 'name' => 'Max Muster'],
            ['callsign' => 'HB9ABC', 'name' => 'Anna Beispiel'],
            ['callsign' => 'HB9DEF', 'name' => 'Fritz Funk'],
            ['callsign' => 'HB9GHI', 'name' => 'Clara CW'],
        ];

        foreach ($opData as $op) {
            $user = User::firstOrCreate(
                ['email' => strtolower($op['callsign']) . '@example.com'],
                ['name' => $op['name'], 'password' => Hash::make('Operator1234!'), 'role' => 'operator']
            );
            $profile = Profile::firstOrCreate(
                ['user_id' => $user->id],
                ['callsign' => $op['callsign']]
            );
            $operators[] = $profile;
        }

        // ── Events ───────────────────────────────────────────────────────────
        $event1 = Event::firstOrCreate(
            ['slug' => 'hb9vc-2025'],
            [
                'callsign'   => 'HB9VC',
                'name'        => 'HB9VC 2025 Special Event',
                'start_date'  => '2025-01-01 00:00:00',
                'end_date'    => '2025-12-31 23:59:59',
                'diploma_conditions' => ['minQsos' => 10],
            ]
        );

        $event2 = Event::firstOrCreate(
            ['slug' => 'hb9vc-spring-2025'],
            [
                'callsign'   => 'HB90VC',
                'name'        => 'HB9VC Spring Activation 2025',
                'start_date'  => '2025-03-01 00:00:00',
                'end_date'    => '2025-05-31 23:59:59',
                'diploma_conditions' => ['minQsos' => 5],
            ]
        );

        // ── QSO data ────────────────────────────────────────────────────────
        $bands = ['160m', '80m', '40m', '20m', '15m', '10m', '2m'];
        $modes = ['SSB', 'CW', 'FT8', 'FT4', 'RTTY'];
        $dxStations = [
            'DL1ABC', 'OE3XYZ', 'F5ZZZ', 'I1AAA', 'EA3BBB', 'G3CCC', 'ON4DDD',
            'PA3EEE', 'SP5FFF', 'OK2GGG', 'HA5HHH', 'YU7III', 'LZ1JJJ', 'S51KKK',
            'OM3LLL', '9A2MMM', 'UA3NNN', 'OH6OOO', 'SM5PPP', 'LA8QQQ',
            'W1AW', 'VE3AAA', 'JA1BBB', 'VK2CCC', 'ZL1DDD', 'PY2EEE',
            'LU5FFF', 'CE3GGG', 'ZS6HHH', 'A71III',
        ];

        $allProfiles = array_merge([$adminProfile], $operators);

        // Event 1 — lots of QSOs spread across dates, bands, modes
        $this->seedEventQsos($event1, $allProfiles, $bands, $modes, $dxStations, 7000,
            '2025-01-01', '2025-06-30');

        // Event 2 — fewer QSOs in a tighter window
        $this->seedEventQsos($event2, array_slice($allProfiles, 0, 3), $bands, $modes, $dxStations, 80,
            '2025-03-01', '2025-05-31');

        // ── On-air sessions (for QSO/h rate) ────────────────────────────────
        $this->seedSessions($event1, $admin, $adminProfile, $bands, $modes);
        foreach ($operators as $profile) {
            $this->seedSessions($event1, $profile->user, $profile, $bands, $modes);
        }

        $sessionCount = OperatorSession::count();
        $this->command->info("Seeded {$sessionCount} on-air sessions, " . Qso::count() . ' QSOs across ' . QsoLog::count() . ' logs.');
    }

    private function seedSessions(Event $event, $user, Profile $profile, array $bands, array $modes): void
    {
        // Create 3-8 completed sessions per operator, spread across the event
        $count = rand(3, 8);
        $eventStart = $event->start_date->timestamp;
        $eventEnd   = min($event->end_date->timestamp, time());

        for ($i = 0; $i < $count; $i++) {
            $sessionStart = rand($eventStart, $eventEnd);
            // Sessions last 30 min to 4 hours
            $durationSecs = rand(30 * 60, 4 * 3600);
            $sessionEnd   = $sessionStart + $durationSecs;

            OperatorSession::create([
                'event_id'          => $event->id,
                'user_id'           => $user->id,
                'operator_callsign' => $profile->callsign,
                'band'              => $bands[array_rand($bands)],
                'mode'              => $modes[array_rand($modes)],
                'started_at'        => date('Y-m-d H:i:s', $sessionStart),
                'ended_at'          => date('Y-m-d H:i:s', $sessionEnd),
            ]);
        }
    }

    private function seedEventQsos(
        Event $event,
        array $profiles,
        array $bands,
        array $modes,
        array $dxStations,
        int $totalQsos,
        string $startDate,
        string $endDate
    ): void {
        $start = strtotime($startDate);
        $end   = strtotime($endDate);

        // Create one log per profile per event
        $logs = [];
        foreach ($profiles as $profile) {
            $logs[] = QsoLog::firstOrCreate(
                [
                    'event_id'   => $event->id,
                    'profile_id' => $profile->id,
                    'filename'   => "seed_{$event->slug}_{$profile->callsign}.adi",
                ],
                [
                    'storage_path' => "seed_{$event->slug}_{$profile->callsign}.adi",
                    'uploaded_at'  => now(),
                ]
            );
        }

        // Distribute QSOs unevenly across operators (some more active than others)
        $weights = [];
        foreach ($logs as $i => $log) {
            // First operator gets ~40%, second ~25%, rest share the remainder
            $weights[] = match ($i) {
                0 => 40,
                1 => 25,
                default => max(5, 35 / max(1, count($logs) - 2)),
            };
        }
        $weightSum = array_sum($weights);

        $rows = [];
        $qsoCount = 0;
        foreach ($logs as $i => $log) {
            $share = (int) round($totalQsos * $weights[$i] / $weightSum);

            for ($j = 0; $j < $share; $j++) {
                $ts = rand($start, $end);
                $band = $bands[array_rand($bands)];
                $mode = $modes[array_rand($modes)];

                $rows[] = [
                    'log_id'   => $log->id,
                    'call'     => $dxStations[array_rand($dxStations)],
                    'band'     => $band,
                    'mode'     => $mode,
                    'freq'     => $this->bandToFreq($band),
                    'qso_date' => date('Y-m-d H:i:s', $ts),
                    'rst_sent' => $mode === 'CW' ? '599' : '59',
                    'rst_rcvd' => $mode === 'CW' ? '599' : '59',
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                $qsoCount++;

                // Batch insert every 500 rows
                if (count($rows) >= 500) {
                    Qso::insert($rows);
                    $rows = [];
                }
            }
        }

        if (!empty($rows)) {
            Qso::insert($rows);
        }
    }

    private function bandToFreq(string $band): float
    {
        return match ($band) {
            '160m' => 1.840 + rand(0, 100) / 1000,
            '80m'  => 3.573 + rand(0, 100) / 1000,
            '40m'  => 7.074 + rand(0, 100) / 1000,
            '20m'  => 14.074 + rand(0, 100) / 1000,
            '15m'  => 21.074 + rand(0, 100) / 1000,
            '10m'  => 28.074 + rand(0, 100) / 1000,
            '2m'   => 144.174 + rand(0, 100) / 1000,
            default => 14.074,
        };
    }
}
