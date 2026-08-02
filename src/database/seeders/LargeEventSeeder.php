<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ActivityReservation;
use App\Models\Event;
use App\Models\EventUploader;
use App\Models\OperatorSession;
use App\Models\Profile;
use App\Models\User;
use App\Services\AdifUploadService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;

/**
 * LargeEventSeeder — comprehensive scenario coverage.
 *
 * ─── Event ────────────────────────────────────────────────────────────────────
 *   Callsign        : HB4SPEC   Slug: hb4spec-large
 *   Duration        : 4 weeks, ended 1 week before run
 *   Allowed bands   : 80m(SSB/CW), 40m/20m/15m/10m(SSB/CW/FT8)
 *   Band 2m / FT4   : NOT allowed → those QSOs are filtered
 *
 * ─── Diploma criteria ────────────────────────────────────────────────────────
 *   General (fallback)          : 5 QSOs
 *   sameDxccSameContinent (HB9) : 5 QSOs
 *   sameContinentDifferentDxcc  : 1 QSO    (easy — any EU non-HB9 qualifies)
 *   differentContinent          : 2 QSOs, max 1 per band/mode combo
 *
 * ─── Operators ───────────────────────────────────────────────────────────────
 *   HB9ADM  (admin)
 *   HB4AA1–HB4AA4  disciplined: sessions + reservations, allowed bands/modes only
 *   HB4BB1–HB4BB3  forgetful  : sessions + short reservations, random bands/modes
 *                               → some QSOs rejected (no-timeslot outside reservation)
 *   HB4CC1–HB4CC3  no-timeslot: sessions but NO reservations
 *                               → all QSOs rejected (no reservation)
 *   HB4DX1         dx-uploader: uploads 5 deterministic DX test contacts
 *
 * ─── DX test callsigns (always present, listed in summary) ──────────────────
 *   W1TX   USA  (NA)  1 QSO  20m/SSB → differentContinent 1/2  NOT eligible
 *   JA1TX  Japan(AS)  2 QSOs 20m/SSB + 40m/CW (2 combos) → differentContinent 2/2  ELIGIBLE
 *   DL1TX  Germany(EU,≠HB9) 1 QSO 20m/FT8 → sameContinentDifferentDxcc 1/1  ELIGIBLE
 *   F5TX   France (EU,≠HB9) 1 QSO 40m/SSB → sameContinentDifferentDxcc 1/1  ELIGIBLE
 *   VK2TX  Australia(OC) 10 QSOs: 8×20m/SSB + 1×40m/CW + 1×15m/FT8 → 3 unique combos ≥ 2 ELIGIBLE
 *   ZL2TX  New Zealand(OC) 10 QSOs: all 20m/SSB → only 1 unique combo < 2  NOT eligible
 *
 * ─── Usage ───────────────────────────────────────────────────────────────────
 *   make seed-large              # 6 000 QSOs target
 *   make seed-large SEED_QSOS=500
 */
class LargeEventSeeder extends Seeder
{
    private const EVENT_SLUG  = 'hb4spec-large';
    private const EVENT_CALL  = 'HB4SPEC';
    private const USER_DOMAIN = '@hb4spec.example';

    private const ADMIN_CALLSIGN = 'HB9ADM';
    private const ADMIN_PASSWORD = 'Admin1234!';

    // Bands/modes the event allows  ← QSOs on 2m or FT4 will be filtered out
    private const ALLOWED_BANDS = ['80m', '40m', '20m', '15m', '10m'];
    private const ALLOWED_MODES = ['SSB', 'CW', 'FT8'];

    // Full set used by random operators (2m + FT4 intentionally outside allowed list)
    private const ALL_BANDS = ['80m', '40m', '20m', '15m', '10m', '2m'];
    private const ALL_MODES = ['SSB', 'CW', 'FT8', 'FT4'];

    // Allowed band→mode mapping (mirrors the event's allowed_bands_modes JSON)
    private const ALLOWED_BAND_MODES = [
        '80m' => ['SSB', 'CW'],
        '40m' => ['SSB', 'CW', 'FT8'],
        '20m' => ['SSB', 'CW', 'FT8'],
        '15m' => ['SSB', 'CW', 'FT8'],
        '10m' => ['SSB', 'CW', 'FT8'],
    ];

    // Diploma conditions stored in snake_case (admin format)
    private const DIPLOMA_CONDITIONS = [
        'min_qsos'         => 5,
        'modes'            => [],
        'bands'            => [],
        'max_per_band_mode'=> 0,
        'criteria' => [
            // HB-land stations — same DXCC (Switzerland 287) and same continent (EU)
            'sameDxccSameContinent' => [
                'min_qsos'         => 5,
                'modes'            => [],
                'bands'            => [],
                'max_per_band_mode'=> 0,
            ],
            // Other EU countries (DL, F, I, PA, …) — same continent, different DXCC
            'sameContinentDifferentDxcc' => [
                'min_qsos'         => 1,
                'modes'            => [],
                'bands'            => [],
                'max_per_band_mode'=> 0,
            ],
            // Any other continent (NA, SA, AS, OC, AF) — max 1 QSO counted per band/mode
            'differentContinent' => [
                'min_qsos'         => 2,
                'modes'            => [],
                'bands'            => [],
                'max_per_band_mode'=> 1,
            ],
        ],
    ];

    // ── Operator roster ───────────────────────────────────────────────────────

    private const OPERATORS = [
        'disciplined' => [
            ['callsign' => 'HB4AA1', 'name' => 'Alice Disciplined'],
            ['callsign' => 'HB4AA2', 'name' => 'Bob Punctual'],
            ['callsign' => 'HB4AA3', 'name' => 'Carol Reliable'],
            ['callsign' => 'HB4AA4', 'name' => 'David Organized'],
        ],
        'forgetful' => [
            ['callsign' => 'HB4BB1', 'name' => 'Dave Forgetful'],
            ['callsign' => 'HB4BB2', 'name' => 'Eve Absent'],
            ['callsign' => 'HB4BB3', 'name' => 'Frank Late'],
        ],
        'no_timeslot' => [
            ['callsign' => 'HB4CC1', 'name' => 'Grace Unplanned'],
            ['callsign' => 'HB4CC2', 'name' => 'Hank Impromptu'],
            ['callsign' => 'HB4CC3', 'name' => 'Iris Spontaneous'],
        ],
        'dx_uploader' => [
            ['callsign' => 'HB4DX1', 'name' => 'DX Test Uploader'],
        ],
    ];

    // ── Generic DX pool (bulk QSOs) ───────────────────────────────────────────

    private const DX_STATIONS = [
        'DL1ABC', 'DL2XYZ', 'DL5FUL', 'DK3MNO', 'DJ9AO',
        'OE3XYZ', 'OE5EEP', 'F5ZZZ', 'F6KRC', 'I1AAA', 'IK2ABC',
        'EA3BBB', 'EA4FJB', 'G3CCC', 'G4DEF', 'ON4DDD', 'ON6UL',
        'PA3EEE', 'PA0AAA', 'SP5FFF', 'SP9GHI', 'OK2GGG', 'OK1DTP',
        'HA5HHH', 'HA7PL', 'YU7III', 'LZ1JJJ', 'S51KKK', 'OM3LLL',
        '9A2MMM', 'UA3NNN', 'OH6OOO', 'SM5PPP', 'LA8QQQ', 'YO8CRA',
        'W1AW',  'W4AA',  'W9YB',  'K1ABC',  'K4XYZ',  'N5DEF',
        'VE3AAA','VE7GHI','JA1BBB','JA7XYZ','VK2CCC','VK4DEF',
        'ZL1DDD','PY2EEE','LU5FFF','CE3GGG','ZS6HHH','A71III',
        'UA9YYY','4X4FR', '5B4AHO','CT1ABC','EI3XYZ','GM4JKL',
        'IS0MNO','IT9ABC','OZ1PQR','TF3STU','RA3VWX','RV9YZA',
        'UT5BCD','UX3EFG','WA1HIJ','WB2KLM','NW5NOP','KG4QRS',
        'MM/HB9HXG/P', 'MM/HB9ABC/P', 'GM4/JA1XYZ', 'G3/JW1ABC', 'DL1/MM/HB9DEF',
    ];

    // ── Deterministic DX test callsigns ───────────────────────────────────────

    /**
     * Deterministic callsigns injected with exact QSO counts so every
     * diploma criteria branch can be tested from the public search page.
     *
     * Each entry: callsign, continent, DXCC country, QSOs specs, expected result.
     * Callsigns with '/' (portable/special) test filename sanitization in diploma PDF generation.
     */
    private const DX_TEST = [
        [
            'callsign'  => 'W1TX',
            'origin'    => 'USA',
            'continent' => 'NA',
            'category'  => 'differentContinent',
            'qsos'      => [
                ['band' => '20m', 'mode' => 'SSB'],   // 1 QSO — needs 2 → NOT eligible
            ],
            'expected'  => 'NOT eligible (1/2 QSOs, need 2; max 1 per b/m)',
        ],
        [
            'callsign'  => 'JA1TX',
            'origin'    => 'Japan',
            'continent' => 'AS',
            'category'  => 'differentContinent',
            'qsos'      => [
                ['band' => '20m', 'mode' => 'SSB'],   // combo 1
                ['band' => '40m', 'mode' => 'CW'],    // combo 2 — 2 different b/m → ELIGIBLE
            ],
            'expected'  => 'ELIGIBLE (2/2 QSOs, 2 unique band/mode combos)',
        ],
        [
            'callsign'  => 'DL1TX',
            'origin'    => 'Germany',
            'continent' => 'EU',
            'category'  => 'sameContinentDifferentDxcc',
            'qsos'      => [
                ['band' => '20m', 'mode' => 'FT8'],   // 1 QSO — threshold is 1 → ELIGIBLE
            ],
            'expected'  => 'ELIGIBLE (1/1 QSOs)',
        ],
        [
            'callsign'  => 'F5TX',
            'origin'    => 'France',
            'continent' => 'EU',
            'category'  => 'sameContinentDifferentDxcc',
            'qsos'      => [
                ['band' => '40m', 'mode' => 'SSB'],   // 1 QSO — threshold is 1 → ELIGIBLE
            ],
            'expected'  => 'ELIGIBLE (1/1 QSOs)',
        ],
        [
            'callsign'  => 'MM/HB9HXG/P',
            'origin'    => 'Switzerland (portable)',
            'continent' => 'EU',
            'category'  => 'sameDxccSameContinent',
            'qsos'      => [
                ['band' => '20m', 'mode' => 'SSB'],
                ['band' => '40m', 'mode' => 'SSB'],
                ['band' => '20m', 'mode' => 'CW'],
                ['band' => '15m', 'mode' => 'FT8'],
            ],
            'expected'  => 'ELIGIBLE (4/4 QSOs; tests "/" in callsign → filename sanitization)',
        ],
        [
            'callsign'  => 'GM4/JA1XYZ/P',
            'origin'    => 'Japan (portable Scotland)',
            'continent' => 'EU',
            'category'  => 'sameContinentDifferentDxcc',
            'qsos'      => [
                ['band' => '20m', 'mode' => 'SSB'],
                ['band' => '40m', 'mode' => 'CW'],
            ],
            'expected'  => 'ELIGIBLE (2/1 QSOs; tests "/" in callsign)',
        ],
        [
            'callsign'  => 'VK2TX',
            'origin'    => 'Australia',
            'continent' => 'OC',
            'category'  => 'differentContinent',
            'qsos'      => [
                // 8 on the same band/mode — max_per_band_mode=1 collapses them to 1 counted
                ['band' => '20m', 'mode' => 'SSB'],
                ['band' => '20m', 'mode' => 'SSB'],
                ['band' => '20m', 'mode' => 'SSB'],
                ['band' => '20m', 'mode' => 'SSB'],
                ['band' => '20m', 'mode' => 'SSB'],
                ['band' => '20m', 'mode' => 'SSB'],
                ['band' => '20m', 'mode' => 'SSB'],
                ['band' => '20m', 'mode' => 'SSB'],
                ['band' => '40m', 'mode' => 'CW'],    // unique combo 2
                ['band' => '15m', 'mode' => 'FT8'],   // unique combo 3 → total 3 counted ≥ 2 → ELIGIBLE
            ],
            'expected'  => 'ELIGIBLE (3 unique b/m combos ≥ 2; 10 QSOs uploaded, 3 counted)',
        ],
        [
            'callsign'  => 'ZL2TX',
            'origin'    => 'New Zealand',
            'continent' => 'OC',
            'category'  => 'differentContinent',
            'qsos'      => [
                // All 10 on the same band/mode — max_per_band_mode=1 → only 1 counted < 2
                ['band' => '20m', 'mode' => 'SSB'],
                ['band' => '20m', 'mode' => 'SSB'],
                ['band' => '20m', 'mode' => 'SSB'],
                ['band' => '20m', 'mode' => 'SSB'],
                ['band' => '20m', 'mode' => 'SSB'],
                ['band' => '20m', 'mode' => 'SSB'],
                ['band' => '20m', 'mode' => 'SSB'],
                ['band' => '20m', 'mode' => 'SSB'],
                ['band' => '20m', 'mode' => 'SSB'],
                ['band' => '20m', 'mode' => 'SSB'],
            ],
            'expected'  => 'NOT eligible (1 unique b/m combo < 2; 10 QSOs uploaded, 1 counted)',
        ],
    ];

    // ─────────────────────────────────────────────────────────────────────────

    public function run(): void
    {
        $totalQsos = max(100, (int) env('SEED_QSOS', 6000));

        $this->ensureAdmin();
        $this->cleanup();

        $event     = $this->createEvent();
        $operators = $this->createOperators($event);

        $svc = app(AdifUploadService::class);

        // Bulk operators — distribute QSOs by group
        $disciplinedQsos = (int) round($totalQsos * 0.38);
        $forgetfulQsos   = (int) round($totalQsos * 0.35);
        $noTimeslotQsos  = $totalQsos - $disciplinedQsos - $forgetfulQsos;

        $this->command?->info('Seeding disciplined operators…');
        $this->seedDisciplined($event, $operators['disciplined'], $disciplinedQsos, $svc);

        $this->command?->info('Seeding forgetful operators…');
        $this->seedForgetful($event, $operators['forgetful'], $forgetfulQsos, $svc);

        $this->command?->info('Seeding no-timeslot operators…');
        $this->seedNoTimeslot($event, $operators['no_timeslot'], $noTimeslotQsos, $svc);

        $this->command?->info('Seeding DX test callsigns…');
        $this->seedDxTest($event, $operators['dx_uploader'][0], $svc);

        $this->printSummary($event);
    }

    // ── Admin ─────────────────────────────────────────────────────────────────

    private function ensureAdmin(): void
    {
        $user = User::whereHas('profile', fn ($q) => $q->where('callsign', self::ADMIN_CALLSIGN))->first();

        if (!$user) {
            $user = User::create([
                'name'                 => 'Admin',
                'email'                => strtolower(self::ADMIN_CALLSIGN) . self::USER_DOMAIN,
                'password'             => Hash::make(self::ADMIN_PASSWORD),
                'role'                 => 'admin',
                'must_change_password' => false,
            ]);
            Profile::create(['user_id' => $user->id, 'callsign' => self::ADMIN_CALLSIGN]);
        } else {
            $user->update([
                'password'             => Hash::make(self::ADMIN_PASSWORD),
                'role'                 => 'admin',
                'must_change_password' => false,
            ]);
        }
    }

    // ── Teardown ─────────────────────────────────────────────────────────────

    private function cleanup(): void
    {
        $event = Event::where('slug', self::EVENT_SLUG)->first();
        if ($event) {
            \App\Models\RejectedQso::where('event_id', $event->id)->delete();
            ActivityReservation::where('event_id', $event->id)->delete();
            OperatorSession::where('event_id', $event->id)->delete();
            EventUploader::where('event_id', $event->id)->delete();

            $logIds = \App\Models\QsoLog::where('event_id', $event->id)->pluck('id');
            \App\Models\Qso::whereIn('log_id', $logIds)->delete();
            \App\Models\QsoLog::where('event_id', $event->id)->delete();

            $event->delete();
        }

        $userIds = User::where('email', 'like', '%' . self::USER_DOMAIN)
            ->whereDoesntHave('profile', fn ($q) => $q->where('callsign', self::ADMIN_CALLSIGN))
            ->pluck('id');
        Profile::whereIn('user_id', $userIds)->delete();
        User::whereIn('id', $userIds)->delete();
    }

    // ── Event setup ───────────────────────────────────────────────────────────

    private function createEvent(): Event
    {
        $eventEnd   = Carbon::now()->subWeek()->endOfDay();
        $eventStart = $eventEnd->copy()->subWeeks(4)->startOfDay();

        return Event::create([
            'slug'               => self::EVENT_SLUG,
            'callsign'           => self::EVENT_CALL,
            'name'               => 'HB4SPEC Large Seed Event',
            'story'              => 'Seeded dataset — 4-week event covering all diploma criteria scenarios.',
            'start_date'         => $eventStart,
            'end_date'           => $eventEnd,
            // home_dxcc / home_continent left null → auto-derived from HB4SPEC callsign at query time
            'allowed_bands_modes' => self::ALLOWED_BAND_MODES,
            'diploma_conditions'  => self::DIPLOMA_CONDITIONS,
        ]);
    }

    private function createOperators(Event $event): array
    {
        $result = [];
        foreach (self::OPERATORS as $group => $opList) {
            foreach ($opList as $opData) {
                $user = User::firstOrCreate(
                    ['email' => strtolower($opData['callsign']) . self::USER_DOMAIN],
                    [
                        'name'                 => $opData['name'],
                        'password'             => Hash::make('Operator1234!'),
                        'role'                 => 'operator',
                        'must_change_password' => false,
                    ]
                );
                $profile = Profile::firstOrCreate(
                    ['user_id' => $user->id],
                    ['callsign' => $opData['callsign']]
                );
                EventUploader::firstOrCreate(['event_id' => $event->id, 'user_id' => $user->id]);
                $result[$group][] = ['user' => $user, 'profile' => $profile];
            }
        }
        return $result;
    }

    // ── Group seeders ─────────────────────────────────────────────────────────

    /**
     * Disciplined: evenly spaced sessions with matching reservations.
     * Only allowed bands/modes used — every QSO is accepted.
     */
    private function seedDisciplined(Event $event, array $operators, int $totalQsos, AdifUploadService $svc): void
    {
        $qosPerOp   = (int) ceil($totalQsos / count($operators));
        $eventStart = $event->start_date->timestamp;
        $eventEnd   = $event->end_date->timestamp;

        foreach ($operators as $op) {
            $sessionCount = rand(10, 14);
            $slotSize     = (int) (($eventEnd - $eventStart) / $sessionCount);

            $basePerSession = (int) floor($qosPerOp / $sessionCount);
            $extraSessions  = $qosPerOp - $basePerSession * $sessionCount;
            $qsoSpecs       = [];

            for ($i = 0; $i < $sessionCount; $i++) {
                $slotStart = $eventStart + $i * $slotSize;

                $sessionStart    = $slotStart + rand(0, (int) ($slotSize * 0.70));
                $sessionDuration = rand(5_400, 10_800);
                $sessionEnd      = min($sessionStart + $sessionDuration, $eventEnd);

                // Always pick a band/mode from the allowed set
                $band = self::ALLOWED_BANDS[array_rand(self::ALLOWED_BANDS)];
                $mode = self::ALLOWED_BAND_MODES[$band][array_rand(self::ALLOWED_BAND_MODES[$band])];

                OperatorSession::create([
                    'event_id'          => $event->id,
                    'user_id'           => $op['user']->id,
                    'operator_callsign' => $op['profile']->callsign,
                    'band'              => $band,
                    'mode'              => $mode,
                    'started_at'        => date('Y-m-d H:i:s', $sessionStart),
                    'ended_at'          => date('Y-m-d H:i:s', $sessionEnd),
                ]);

                $maxTrim = (int) min(900, ($sessionEnd - $sessionStart) / 4);
                $trim    = rand(0, $maxTrim);
                ActivityReservation::create([
                    'event_id'   => $event->id,
                    'user_id'    => $op['user']->id,
                    'start_time' => date('Y-m-d H:i:s', $sessionStart + $trim),
                    'end_time'   => date('Y-m-d H:i:s', $sessionEnd - $trim),
                ]);

                $sessionQsos = $basePerSession + ($i < $extraSessions ? 1 : 0);
                for ($j = 0; $j < $sessionQsos; $j++) {
                    $qsoSpecs[] = [
                        'call' => self::DX_STATIONS[array_rand(self::DX_STATIONS)],
                        'ts'   => rand($sessionStart + 60, $sessionEnd - 60),
                        'band' => $band,
                        'mode' => $mode,
                    ];
                }
            }

            $this->uploadAdif($event, $op, $qsoSpecs, $svc);
        }
    }

    /**
     * Forgetful: operator starts the radio before opening a session/reservation.
     * Some QSOs fall outside the reservation window → REASON_NO_TIMESLOT.
     * Random bands/modes including 2m and FT4 → some rejected by allowed_bands_modes.
     */
    private function seedForgetful(Event $event, array $operators, int $totalQsos, AdifUploadService $svc): void
    {
        $qosPerOp   = (int) ceil($totalQsos / count($operators));
        $eventStart = $event->start_date->timestamp;
        $eventEnd   = $event->end_date->timestamp;

        foreach ($operators as $op) {
            $sessionCount   = rand(8, 12);
            $basePerSession = (int) floor($qosPerOp / $sessionCount);
            $extraSessions  = $qosPerOp - $basePerSession * $sessionCount;
            $qsoSpecs       = [];

            for ($i = 0; $i < $sessionCount; $i++) {
                $radioStart = $eventStart + rand(0, $eventEnd - $eventStart - 7_200);
                $radioEnd   = $radioStart + rand(3_600, 7_200);
                $radioEnd   = min($radioEnd, $eventEnd);

                // Session opened 30 minutes late — QSOs logged before session start are outside
                $sessionStart = $radioStart + 1800;
                $sessionEnd   = min($radioEnd + rand(1_800, 14_400), $eventEnd);

                // Random band/mode — may include non-allowed 2m/FT4
                $band = self::ALL_BANDS[array_rand(self::ALL_BANDS)];
                $mode = self::ALL_MODES[array_rand(self::ALL_MODES)];

                OperatorSession::create([
                    'event_id'          => $event->id,
                    'user_id'           => $op['user']->id,
                    'operator_callsign' => $op['profile']->callsign,
                    'band'              => $band,
                    'mode'              => $mode,
                    'started_at'        => date('Y-m-d H:i:s', $sessionStart),
                    'ended_at'          => date('Y-m-d H:i:s', $sessionEnd),
                ]);

                // Reservation covers only a portion of the session (60–70%)
                $resFraction = rand(60, 70) / 100;
                $resEnd      = $sessionStart + (int) (($radioEnd - $sessionStart) * $resFraction);
                ActivityReservation::create([
                    'event_id'   => $event->id,
                    'user_id'    => $op['user']->id,
                    'start_time' => date('Y-m-d H:i:s', $sessionStart),
                    'end_time'   => date('Y-m-d H:i:s', max($sessionStart + 60, $resEnd)),
                ]);

                // QSOs spread across the full radio window (before session = outside reservation)
                $sessionQsos = $basePerSession + ($i < $extraSessions ? 1 : 0);
                for ($j = 0; $j < $sessionQsos; $j++) {
                    $qsoSpecs[] = [
                        'call' => self::DX_STATIONS[array_rand(self::DX_STATIONS)],
                        'ts'   => rand($radioStart + 60, $radioEnd - 60),
                        'band' => $band,
                        'mode' => $mode,
                    ];
                }
            }

            $this->uploadAdif($event, $op, $qsoSpecs, $svc);
        }
    }

    /**
     * No-timeslot: sessions exist but NO ActivityReservation.
     * All QSOs → REASON_NO_TIMESLOT (rejected).
     * Also injects explicit wrong-band-mode QSOs into the file so both
     * rejection reasons appear in the dataset.
     */
    private function seedNoTimeslot(Event $event, array $operators, int $totalQsos, AdifUploadService $svc): void
    {
        $qosPerOp   = (int) ceil($totalQsos / count($operators));
        $eventStart = $event->start_date->timestamp;
        $eventEnd   = $event->end_date->timestamp;

        foreach ($operators as $op) {
            $sessionCount = rand(2, 4);
            $sessions     = [];
            $qsoSpecs     = [];

            $basePerSession = (int) floor($qosPerOp / $sessionCount);
            $extraSessions  = $qosPerOp - $basePerSession * $sessionCount;

            for ($i = 0; $i < $sessionCount; $i++) {
                $sessionStart = $eventStart + rand(0, $eventEnd - $eventStart - 7_200);
                $sessionEnd   = min($sessionStart + rand(3_600, 7_200), $eventEnd);

                $band = self::ALL_BANDS[array_rand(self::ALL_BANDS)];
                $mode = self::ALL_MODES[array_rand(self::ALL_MODES)];

                // Session recorded — but NO ActivityReservation → all QSOs rejected
                OperatorSession::create([
                    'event_id'          => $event->id,
                    'user_id'           => $op['user']->id,
                    'operator_callsign' => $op['profile']->callsign,
                    'band'              => $band,
                    'mode'              => $mode,
                    'started_at'        => date('Y-m-d H:i:s', $sessionStart),
                    'ended_at'          => date('Y-m-d H:i:s', $sessionEnd),
                ]);

                $sessions[] = ['start' => $sessionStart, 'end' => $sessionEnd, 'band' => $band, 'mode' => $mode];

                $sessionQsos = $basePerSession + ($i < $extraSessions ? 1 : 0);
                for ($j = 0; $j < $sessionQsos; $j++) {
                    $qsoSpecs[] = [
                        'call' => self::DX_STATIONS[array_rand(self::DX_STATIONS)],
                        'ts'   => rand($sessionStart + 60, $sessionEnd - 60),
                        'band' => $band,
                        'mode' => $mode,
                    ];
                }
            }

            // Extra: QSOs outside every session window (no timeslot at all)
            $outsideCount = max(5, (int) ($qosPerOp * 0.03));
            $added        = 0;
            $attempts     = 0;
            while ($added < $outsideCount && $attempts < $outsideCount * 10) {
                $attempts++;
                $ts        = rand($eventStart, $eventEnd);
                $inSession = false;
                foreach ($sessions as $s) {
                    if ($ts >= $s['start'] && $ts <= $s['end']) { $inSession = true; break; }
                }
                if (!$inSession) {
                    $qsoSpecs[] = [
                        'call' => self::DX_STATIONS[array_rand(self::DX_STATIONS)],
                        'ts'   => $ts,
                        'band' => self::ALL_BANDS[array_rand(self::ALL_BANDS)],
                        'mode' => self::ALL_MODES[array_rand(self::ALL_MODES)],
                    ];
                    $added++;
                }
            }

            // Extra: explicit wrong-band/mode QSOs inside the session window
            $conflictCount = max(3, (int) ($qosPerOp * 0.02));
            foreach (array_slice($sessions, 0, min($conflictCount, count($sessions))) as $s) {
                $perSession = (int) ceil($conflictCount / count($sessions));
                for ($j = 0; $j < $perSession; $j++) {
                    do {
                        $cb = self::ALL_BANDS[array_rand(self::ALL_BANDS)];
                        $cm = self::ALL_MODES[array_rand(self::ALL_MODES)];
                    } while ($cb === $s['band'] && $cm === $s['mode']);

                    $qsoSpecs[] = [
                        'call' => self::DX_STATIONS[array_rand(self::DX_STATIONS)],
                        'ts'   => rand($s['start'] + 60, $s['end'] - 60),
                        'band' => $cb,
                        'mode' => $cm,
                    ];
                }
            }

            $this->uploadAdif($event, $op, $qsoSpecs, $svc);
        }
    }

    /**
     * DX test: one dedicated uploader uploads exactly the 4 deterministic test
     * callsigns.  Each unique band/mode combination gets its own 1-hour session +
     * reservation so every QSO is accepted by the pipeline, and both diploma
     * criteria branches (differentContinent, sameContinentDifferentDxcc) can be
     * exercised from the public search page.
     */
    private function seedDxTest(Event $event, array $op, AdifUploadService $svc): void
    {
        // Anchor day = 5 days before event end, starting at 14:00 UTC
        $dayStart = $event->end_date->copy()->subDays(5)->setTime(14, 0, 0)->timestamp;

        // Collect all QSOs and group them by band/mode so we can create one
        // matching session per combination
        $byBandMode = [];   // ['20m|SSB' => [['call', 'ts', 'band', 'mode'], ...]]
        $windowOffset = 0;

        foreach (self::DX_TEST as $dx) {
            foreach ($dx['qsos'] as $q) {
                $key = $q['band'] . '|' . $q['mode'];
                $byBandMode[$key][] = [
                    'call' => $dx['callsign'],
                    'band' => $q['band'],
                    'mode' => $q['mode'],
                ];
            }
        }

        // Create a separate 1-hour session + reservation for each band/mode combo,
        // placed in consecutive non-overlapping 1-hour windows
        $qsoSpecs = [];
        foreach ($byBandMode as $key => $entries) {
            [$band, $mode] = explode('|', $key);

            $winStart = $dayStart + $windowOffset * 3_600;
            $winEnd   = $winStart + 3_600;

            OperatorSession::create([
                'event_id'          => $event->id,
                'user_id'           => $op['user']->id,
                'operator_callsign' => $op['profile']->callsign,
                'band'              => $band,
                'mode'              => $mode,
                'started_at'        => date('Y-m-d H:i:s', $winStart),
                'ended_at'          => date('Y-m-d H:i:s', $winEnd),
            ]);

            ActivityReservation::create([
                'event_id'   => $event->id,
                'user_id'    => $op['user']->id,
                'start_time' => date('Y-m-d H:i:s', $winStart),
                'end_time'   => date('Y-m-d H:i:s', $winEnd),
            ]);

            // Assign timestamps for all QSOs in this band/mode window
            $tsOffset = 60;
            foreach ($byBandMode[$key] as $entry) {
                $qsoSpecs[] = [
                    'call' => $entry['call'],
                    'ts'   => $winStart + $tsOffset,
                    'band' => $entry['band'],
                    'mode' => $entry['mode'],
                ];
                $tsOffset += 120;
            }

            $windowOffset++;
        }

        $this->uploadAdif($event, $op, $qsoSpecs, $svc);
    }

    // ── Pipeline upload ───────────────────────────────────────────────────────

    private function uploadAdif(Event $event, array $op, array $qsoSpecs, AdifUploadService $svc): void
    {
        if (empty($qsoSpecs)) {
            return;
        }

        $callsign = $op['profile']->callsign;
        $adif     = $this->buildAdif($event->callsign, $callsign, $qsoSpecs);

        $tmpPath = tempnam(sys_get_temp_dir(), 'adif_seed_');
        file_put_contents($tmpPath, $adif);

        try {
            $file   = new UploadedFile($tmpPath, "{$callsign}_seed.adi", 'text/plain', null, true);
            $result = $svc->process($file, $event, $op['profile'], $op['user']->id);
            $this->command?->line(sprintf(
                '  %-10s %4d accepted  %3d dup  %3d filtered',
                $callsign,
                $result['imported']     ?? 0,
                $result['duplicates']   ?? 0,
                $result['filtered_out'] ?? 0,
            ));
        } catch (\RuntimeException $e) {
            $this->command?->warn("  {$callsign}: {$e->getMessage()}");
        } finally {
            @unlink($tmpPath);
        }
    }

    private function buildAdif(string $stationCall, string $operatorCall, array $qsoSpecs): string
    {
        $records = '';
        foreach ($qsoSpecs as $q) {
            $call = $q['call'];
            $date = date('Ymd', $q['ts']);
            $time = date('Hi',  $q['ts']);
            $band = strtoupper($q['band']);
            $mode = $q['mode'];
            $rst  = $mode === 'CW' ? '599' : '59';

            $records .= sprintf('<CALL:%d>%s', strlen($call), $call)
                . "<QSO_DATE:8>{$date}"
                . "<TIME_ON:4>{$time}"
                . sprintf('<BAND:%d>%s', strlen($band), $band)
                . sprintf('<MODE:%d>%s', strlen($mode), $mode)
                . sprintf('<STATION_CALLSIGN:%d>%s', strlen($stationCall), $stationCall)
                . sprintf('<OPERATOR:%d>%s', strlen($operatorCall), $operatorCall)
                . sprintf('<RST_SENT:%d>%s', strlen($rst), $rst)
                . sprintf('<RST_RCVD:%d>%s', strlen($rst), $rst)
                . "<EOR>\n";
        }
        return "<ADIF_VER:5>3.1.4\n<EOH>\n" . $records;
    }

    // ── Summary ───────────────────────────────────────────────────────────────

    private function printSummary(Event $event): void
    {
        $accepted     = \App\Models\Qso::whereHas('log', fn ($q) => $q->where('event_id', $event->id))->count();
        $rejected     = \App\Models\RejectedQso::where('event_id', $event->id)->count();
        $noTimeslot   = \App\Models\RejectedQso::where('event_id', $event->id)->where('reason', \App\Models\RejectedQso::REASON_NO_TIMESLOT)->count();
        $wrongBandMode= \App\Models\RejectedQso::where('event_id', $event->id)->where('reason', \App\Models\RejectedQso::REASON_WRONG_BAND_MODE)->count();
        $slotConflict = \App\Models\RejectedQso::where('event_id', $event->id)->where('reason', \App\Models\RejectedQso::REASON_SLOT_CONFLICT)->count();
        $sessions     = OperatorSession::where('event_id', $event->id)->count();
        $reservs      = ActivityReservation::where('event_id', $event->id)->count();

        $url = 'http://localhost:8090/event/' . $event->slug;

        $this->command?->newLine();
        $this->command?->info('═══════════════════════════════════════════════════════════════════');
        $this->command?->info('  LargeEventSeeder complete');
        $this->command?->info('═══════════════════════════════════════════════════════════════════');
        $this->command?->info("  Event    : {$event->callsign}  ·  {$event->slug}");
        $this->command?->info("  URL      : {$url}");
        $this->command?->info('───────────────────────────────────────────────────────────────────');
        $this->command?->info("  QSOs accepted : {$accepted}");
        $this->command?->info("  QSOs rejected : {$rejected}  (no_timeslot: {$noTimeslot}  wrong_band_mode: {$wrongBandMode}  slot_conflict: {$slotConflict})");
        $this->command?->info("  Sessions      : {$sessions}   Reservations: {$reservs}");
        $this->command?->info('───────────────────────────────────────────────────────────────────');
        $this->command?->info('  Diploma criteria configured on this event:');
        $this->command?->info('    sameDxccSameContinent (HB9)    : 5 QSOs');
        $this->command?->info('    sameContinentDifferentDxcc (EU) : 1 QSO');
        $this->command?->info('    differentContinent (DX)         : 2 QSOs, max 1 per band/mode');
        $this->command?->info('    Allowed bands: 80m/40m/20m/15m/10m   Allowed modes: SSB/CW/FT8');
        $this->command?->info('───────────────────────────────────────────────────────────────────');
        $this->command?->info('  DX test callsigns — search these at ' . $url);
        $this->command?->info('');

        $pad = fn(string $s, int $n) => str_pad($s, $n);

        $this->command?->info(sprintf(
            '  %s  %s  %s  %s  %s',
            $pad('Callsign', 8), $pad('Origin', 20), $pad('Category', 28), $pad('QSOs', 30), 'Expected result'
        ));
        $this->command?->info('  ' . str_repeat('─', 110));

        foreach (self::DX_TEST as $dx) {
            // Condense repeated band/mode entries to "N×band/mode" notation
            $counts = [];
            foreach ($dx['qsos'] as $q) {
                $key = $q['band'] . '/' . $q['mode'];
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
            $qsoDesc = implode(' + ', array_map(
                fn($bm, $n) => ($n > 1 ? "{$n}×" : '') . $bm,
                array_keys($counts), $counts
            ));
            $this->command?->info(sprintf(
                '  %s  %s  %s  %s  %s',
                $pad($dx['callsign'],  8),
                $pad($dx['origin'] . ' (' . $dx['continent'] . ')', 20),
                $pad($dx['category'], 28),
                $pad($qsoDesc, 30),
                $dx['expected']
            ));
        }

        $this->command?->info('───────────────────────────────────────────────────────────────────');
        $this->command?->info('  Admin  callsign: ' . self::ADMIN_CALLSIGN . '   password: ' . self::ADMIN_PASSWORD);
        $this->command?->info('  Login URL: http://localhost:8090/login');
        $this->command?->info('═══════════════════════════════════════════════════════════════════');
        $this->command?->newLine();
    }
}
