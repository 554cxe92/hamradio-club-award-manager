<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ActivityReservation;
use App\Models\Event;
use App\Models\EventUploader;
use App\Models\OperatorSession;
use App\Models\Profile;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\RejectedQso;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * LargeEventSeeder
 *
 * Seeds a realistic 4-week special event (HB4SPEC) to exercise the full feature
 * surface of the award manager: sessions, reservations, QSOs, rejected QSOs,
 * statistics dashboards, and session-history filters.
 *
 * ─── Event ────────────────────────────────────────────────────────────────────
 *   Callsign : HB4SPEC
 *   Slug     : hb4spec-large
 *   Duration : 4 weeks, ended 1 week before the seeder runs
 *
 * ─── Operator groups ──────────────────────────────────────────────────────────
 *
 * GROUP A — Disciplined (3 operators: HB4AA1, HB4AA2, HB4AA3)
 *   Behaviour  : textbook activations — proper planning, clean logs
 *   Sessions   : 10–14 per operator, 1.5–3 h each, spread evenly over 4 weeks
 *   Reservation: covers same window, trimmed ±0–15 min each side
 *   QSOs       : placed uniformly within each session window
 *   Share      : 45 % of accepted QSOs
 *
 * GROUP B — Forgetful (3 operators: HB4BB1, HB4BB2, HB4BB3)
 *   Behaviour  : real radio time 1–2 h, but admin forgot to click Stop
 *   Sessions   : 8–12 per operator; ended_at = actual_end + 30 min–4 h
 *   Reservation: covers first 60–70 % of the actual radio window only
 *   QSOs       : placed in first 50 % of actual radio window
 *   Share      : 35 % of accepted QSOs
 *
 * GROUP C — Upload-only (4 operators: HB4CC1, HB4CC2, HB4CC3, HB4CC4)
 *   Behaviour  : uploaded a full-event ADIF with no on-air session coverage
 *   Sessions   : 2–4 per operator, each 1–2 h (narrow windows, no reservations)
 *   QSOs       : accepted — placed within session windows (20 % of total)
 *               rejected outside_session    — spread randomly over full event
 *               rejected band_mode_conflict — overlap a Group A session's band/mode
 *
 * ─── Configuration ────────────────────────────────────────────────────────────
 *   SEED_QSOS env var — total accepted QSO count (default 2000)
 *   Passed by make: COMPOSE exec -e SEED_QSOS=$(SEED_QSOS) app php artisan db:seed
 *
 * ─── Idempotency ──────────────────────────────────────────────────────────────
 *   Running twice first deletes all data for slug hb4spec-large, then re-seeds.
 *
 * ─── Regenerating this dataset ────────────────────────────────────────────────
 *   make seed-large              # 2 000 QSOs (default)
 *   make seed-large SEED_QSOS=500
 */
class LargeEventSeeder extends Seeder
{
    private const EVENT_SLUG  = 'hb4spec-large';
    private const EVENT_CALL  = 'HB4SPEC';
    private const USER_DOMAIN = '@hb4spec.example';

    private const BANDS = ['80m', '40m', '20m', '15m', '10m', '2m'];
    private const MODES = ['SSB', 'CW', 'FT8', 'FT4'];

    private const OPERATORS = [
        'A' => [
            ['callsign' => 'HB4AA1', 'name' => 'Alice Disciplined'],
            ['callsign' => 'HB4AA2', 'name' => 'Bob Punctual'],
            ['callsign' => 'HB4AA3', 'name' => 'Carol Reliable'],
        ],
        'B' => [
            ['callsign' => 'HB4BB1', 'name' => 'Dave Forgetful'],
            ['callsign' => 'HB4BB2', 'name' => 'Eve Absent'],
            ['callsign' => 'HB4BB3', 'name' => 'Frank Late'],
        ],
        'C' => [
            ['callsign' => 'HB4CC1', 'name' => 'Grace Uploader'],
            ['callsign' => 'HB4CC2', 'name' => 'Hank Logger'],
            ['callsign' => 'HB4CC3', 'name' => 'Iris Batch'],
            ['callsign' => 'HB4CC4', 'name' => 'Jack Archive'],
        ],
    ];

    private const DX_STATIONS = [
        'DL1ABC', 'DL2XYZ', 'DL5FUL', 'DK3MNO', 'DJ9AO',
        'OE3XYZ', 'OE5EEP', 'F5ZZZ', 'F6KRC', 'I1AAA', 'IK2ABC',
        'EA3BBB', 'EA4FJB', 'G3CCC', 'G4DEF', 'ON4DDD', 'ON6UL',
        'PA3EEE', 'PA0AAA', 'SP5FFF', 'SP9GHI', 'OK2GGG', 'OK1DTP',
        'HA5HHH', 'HA7PL', 'YU7III', 'LZ1JJJ', 'S51KKK', 'OM3LLL',
        '9A2MMM', 'UA3NNN', 'OH6OOO', 'SM5PPP', 'LA8QQQ', 'YO8CRA',
        'W1AW', 'W4AA', 'W9YB', 'K1ABC', 'K4XYZ', 'N5DEF',
        'VE3AAA', 'VE7GHI', 'JA1BBB', 'JA7XYZ', 'VK2CCC', 'VK4DEF',
        'ZL1DDD', 'PY2EEE', 'LU5FFF', 'CE3GGG', 'ZS6HHH', 'A71III',
        'UA9YYY', '4X4FR', '5B4AHO', 'CT1ABC', 'EI3XYZ', 'GM4JKL',
        'IS0MNO', 'IT9ABC', 'OZ1PQR', 'TF3STU', 'RA3VWX', 'RV9YZA',
        'UT5BCD', 'UX3EFG', 'WA1HIJ', 'WB2KLM', 'NW5NOP', 'KG4QRS',
    ];

    /** Group A session windows, used by Group C for band_mode_conflict generation. */
    private array $groupASessions = [];

    private string $now;

    public function run(): void
    {
        $this->now = now()->toDateTimeString();

        $totalQsos = max(100, (int) env('SEED_QSOS', 2000));

        $this->cleanup();

        $event     = $this->createEvent();
        $operators = $this->createOperators($event);

        $groupAQsos = (int) round($totalQsos * 0.45);
        $groupBQsos = (int) round($totalQsos * 0.35);
        $groupCQsos = $totalQsos - $groupAQsos - $groupBQsos;

        $this->seedGroupA($event, $operators['A'], $groupAQsos);
        $this->seedGroupB($event, $operators['B'], $groupBQsos);
        $this->seedGroupC($event, $operators['C'], $groupCQsos);

        $this->command?->info(sprintf(
            'LargeEventSeeder done — %d accepted QSOs, %d rejected QSOs, %d sessions, %d reservations.',
            Qso::whereHas('log', fn ($q) => $q->where('event_id', $event->id))->count(),
            RejectedQso::where('event_id', $event->id)->count(),
            OperatorSession::where('event_id', $event->id)->count(),
            ActivityReservation::where('event_id', $event->id)->count()
        ));
    }

    // ── Teardown ─────────────────────────────────────────────────────────────

    private function cleanup(): void
    {
        $event = Event::where('slug', self::EVENT_SLUG)->first();
        if ($event) {
            RejectedQso::where('event_id', $event->id)->delete();
            ActivityReservation::where('event_id', $event->id)->delete();
            OperatorSession::where('event_id', $event->id)->delete();
            EventUploader::where('event_id', $event->id)->delete();

            $logIds = QsoLog::where('event_id', $event->id)->pluck('id');
            Qso::whereIn('log_id', $logIds)->delete();
            QsoLog::where('event_id', $event->id)->delete();

            $event->delete();
        }

        $userIds = User::where('email', 'like', '%' . self::USER_DOMAIN)->pluck('id');
        Profile::whereIn('user_id', $userIds)->delete();
        User::whereIn('id', $userIds)->delete();
    }

    // ── Setup ────────────────────────────────────────────────────────────────

    private function createEvent(): Event
    {
        $eventEnd   = Carbon::now()->subWeek()->endOfDay();
        $eventStart = $eventEnd->copy()->subWeeks(4)->startOfDay();

        return Event::create([
            'slug'               => self::EVENT_SLUG,
            'callsign'           => self::EVENT_CALL,
            'name'               => 'HB4SPEC Large Seed Event',
            'story'              => 'Seeded dataset — 4-week event with disciplined, forgetful, and upload-only operators.',
            'start_date'         => $eventStart,
            'end_date'           => $eventEnd,
            'diploma_conditions' => ['minQsos' => 5],
        ]);
    }

    private function createOperators(Event $event): array
    {
        $result = [];
        foreach (self::OPERATORS as $group => $opList) {
            foreach ($opList as $opData) {
                $user = User::firstOrCreate(
                    ['email' => strtolower($opData['callsign']) . self::USER_DOMAIN],
                    ['name' => $opData['name'], 'password' => Hash::make('Operator1234!'), 'role' => 'operator']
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

    // ── Group seeders ────────────────────────────────────────────────────────

    /**
     * Group A: disciplined operators with proper sessions and reservations.
     * Sessions spaced evenly, reservations match the session window,
     * QSOs distributed uniformly within each session.
     */
    private function seedGroupA(Event $event, array $operators, int $totalQsos): void
    {
        $qosPerOp   = (int) ceil($totalQsos / count($operators));
        $eventStart = $event->start_date->timestamp;
        $eventEnd   = $event->end_date->timestamp;

        foreach ($operators as $op) {
            $log          = $this->createLog($event, $op['profile']);
            $sessionCount = rand(10, 14);
            $slotSize     = (int) (($eventEnd - $eventStart) / $sessionCount);

            $basePerSession  = (int) floor($qosPerOp / $sessionCount);
            $extraSessions   = $qosPerOp - $basePerSession * $sessionCount;
            $qsoRows         = [];

            for ($i = 0; $i < $sessionCount; $i++) {
                $slotStart = $eventStart + $i * $slotSize;

                $sessionStart    = $slotStart + rand(0, (int) ($slotSize * 0.70));
                $sessionDuration = rand(5_400, 10_800); // 1.5–3 h
                $sessionEnd      = min($sessionStart + $sessionDuration, $eventEnd);

                $band = self::BANDS[array_rand(self::BANDS)];
                $mode = self::MODES[array_rand(self::MODES)];

                OperatorSession::create([
                    'event_id'          => $event->id,
                    'user_id'           => $op['user']->id,
                    'operator_callsign' => $op['profile']->callsign,
                    'band'              => $band,
                    'mode'              => $mode,
                    'started_at'        => date('Y-m-d H:i:s', $sessionStart),
                    'ended_at'          => date('Y-m-d H:i:s', $sessionEnd),
                ]);

                $this->groupASessions[] = [
                    'band'  => $band,
                    'mode'  => $mode,
                    'start' => $sessionStart,
                    'end'   => $sessionEnd,
                ];

                // Reservation: same window, trimmed 0–15 min each side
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
                    $qsoRows[] = $this->makeQsoRow($log->id, $band, $mode, rand($sessionStart, $sessionEnd));
                    if (count($qsoRows) >= 500) {
                        Qso::insert($qsoRows);
                        $qsoRows = [];
                    }
                }
            }

            if (!empty($qsoRows)) {
                Qso::insert($qsoRows);
            }
        }
    }

    /**
     * Group B: forgetful operators — session end is delayed by admin,
     * reservations are shorter than the real radio window,
     * QSOs cluster in the first half of actual radio time.
     */
    private function seedGroupB(Event $event, array $operators, int $totalQsos): void
    {
        $qosPerOp   = (int) ceil($totalQsos / count($operators));
        $eventStart = $event->start_date->timestamp;
        $eventEnd   = $event->end_date->timestamp;

        foreach ($operators as $op) {
            $log          = $this->createLog($event, $op['profile']);
            $sessionCount = rand(8, 12);
            $slotSize     = (int) (($eventEnd - $eventStart) / $sessionCount);

            $basePerSession = (int) floor($qosPerOp / $sessionCount);
            $extraSessions  = $qosPerOp - $basePerSession * $sessionCount;
            $qsoRows        = [];

            for ($i = 0; $i < $sessionCount; $i++) {
                $slotStart = $eventStart + $i * $slotSize;

                $sessionStart = $slotStart + rand(0, (int) ($slotSize * 0.70));
                // Actual radio window: 1–2 h
                $radioEnd     = $sessionStart + rand(3_600, 7_200);
                // Admin delayed the end: +30 min–4 h after real radio end
                $delayedEnd   = min($radioEnd + rand(1_800, 14_400), $eventEnd);

                $band = self::BANDS[array_rand(self::BANDS)];
                $mode = self::MODES[array_rand(self::MODES)];

                OperatorSession::create([
                    'event_id'          => $event->id,
                    'user_id'           => $op['user']->id,
                    'operator_callsign' => $op['profile']->callsign,
                    'band'              => $band,
                    'mode'              => $mode,
                    'started_at'        => date('Y-m-d H:i:s', $sessionStart),
                    'ended_at'          => date('Y-m-d H:i:s', $delayedEnd),
                ]);

                // Reservation: covers first 60–70 % of actual radio window
                $resFraction = rand(60, 70) / 100;
                $resEnd      = $sessionStart + (int) (($radioEnd - $sessionStart) * $resFraction);
                ActivityReservation::create([
                    'event_id'   => $event->id,
                    'user_id'    => $op['user']->id,
                    'start_time' => date('Y-m-d H:i:s', $sessionStart),
                    'end_time'   => date('Y-m-d H:i:s', $resEnd),
                ]);

                // QSOs in first 50 % of actual radio window
                $qsoWindowEnd = $sessionStart + (int) (($radioEnd - $sessionStart) * 0.5);
                $sessionQsos  = $basePerSession + ($i < $extraSessions ? 1 : 0);
                for ($j = 0; $j < $sessionQsos; $j++) {
                    $qsoRows[] = $this->makeQsoRow($log->id, $band, $mode, rand($sessionStart, $qsoWindowEnd));
                    if (count($qsoRows) >= 500) {
                        Qso::insert($qsoRows);
                        $qsoRows = [];
                    }
                }
            }

            if (!empty($qsoRows)) {
                Qso::insert($qsoRows);
            }
        }
    }

    /**
     * Group C: upload-only operators with minimal session coverage.
     * Accepted QSOs sit within their narrow session windows.
     * Rejected QSOs are generated for two failure modes:
     *   outside_session    — timestamps that fall outside any session
     *   band_mode_conflict — timestamps that overlap a Group A session's band+mode
     */
    private function seedGroupC(Event $event, array $operators, int $totalQsos): void
    {
        $qosPerOp   = (int) ceil($totalQsos / count($operators));
        $eventStart = $event->start_date->timestamp;
        $eventEnd   = $event->end_date->timestamp;

        foreach ($operators as $op) {
            $log          = $this->createLog($event, $op['profile']);
            $sessionCount = rand(2, 4);

            $sessions    = [];
            $acceptedRows = [];

            $basePerSession = (int) floor($qosPerOp / $sessionCount);
            $extraSessions  = $qosPerOp - $basePerSession * $sessionCount;

            for ($i = 0; $i < $sessionCount; $i++) {
                $sessionStart = $eventStart + rand(0, $eventEnd - $eventStart - 7_200);
                $sessionEnd   = min($sessionStart + rand(3_600, 7_200), $eventEnd);
                $sessions[]   = ['start' => $sessionStart, 'end' => $sessionEnd];

                $band = self::BANDS[array_rand(self::BANDS)];
                $mode = self::MODES[array_rand(self::MODES)];

                OperatorSession::create([
                    'event_id'          => $event->id,
                    'user_id'           => $op['user']->id,
                    'operator_callsign' => $op['profile']->callsign,
                    'band'              => $band,
                    'mode'              => $mode,
                    'started_at'        => date('Y-m-d H:i:s', $sessionStart),
                    'ended_at'          => date('Y-m-d H:i:s', $sessionEnd),
                ]);

                $sessionQsos = $basePerSession + ($i < $extraSessions ? 1 : 0);
                for ($j = 0; $j < $sessionQsos; $j++) {
                    $acceptedRows[] = $this->makeQsoRow($log->id, $band, $mode, rand($sessionStart, $sessionEnd));
                    if (count($acceptedRows) >= 500) {
                        Qso::insert($acceptedRows);
                        $acceptedRows = [];
                    }
                }
            }

            if (!empty($acceptedRows)) {
                Qso::insert($acceptedRows);
            }

            // Rejected: outside_session — random timestamps, keep only those outside sessions
            $rejectedRows = [];
            $outsideSamples = (int) ($qosPerOp * 1.5);
            for ($j = 0; $j < $outsideSamples; $j++) {
                $ts        = rand($eventStart, $eventEnd);
                $inSession = false;
                foreach ($sessions as $s) {
                    if ($ts >= $s['start'] && $ts <= $s['end']) {
                        $inSession = true;
                        break;
                    }
                }
                if (!$inSession) {
                    $band         = self::BANDS[array_rand(self::BANDS)];
                    $mode         = self::MODES[array_rand(self::MODES)];
                    $rejectedRows[] = $this->makeRejectedRow($event->id, $op['user']->id, $band, $mode, $ts, 'outside_session');
                    if (count($rejectedRows) >= 500) {
                        RejectedQso::insert($rejectedRows);
                        $rejectedRows = [];
                    }
                }
            }

            // Rejected: band_mode_conflict — overlap a Group A session with same band+mode
            if (!empty($this->groupASessions)) {
                $conflictCount = (int) ($qosPerOp * 0.5);
                for ($j = 0; $j < $conflictCount; $j++) {
                    $gaSess = $this->groupASessions[array_rand($this->groupASessions)];
                    if ($gaSess['end'] > $gaSess['start']) {
                        $ts             = rand($gaSess['start'], $gaSess['end']);
                        $rejectedRows[] = $this->makeRejectedRow(
                            $event->id, $op['user']->id,
                            $gaSess['band'], $gaSess['mode'],
                            $ts, 'band_mode_conflict'
                        );
                        if (count($rejectedRows) >= 500) {
                            RejectedQso::insert($rejectedRows);
                            $rejectedRows = [];
                        }
                    }
                }
            }

            if (!empty($rejectedRows)) {
                RejectedQso::insert($rejectedRows);
            }
        }
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function createLog(Event $event, Profile $profile): QsoLog
    {
        return QsoLog::create([
            'event_id'     => $event->id,
            'profile_id'   => $profile->id,
            'filename'     => "large_seed_{$profile->callsign}.adi",
            'storage_path' => "large_seed_{$profile->callsign}.adi",
            'uploaded_at'  => $this->now,
        ]);
    }

    private function makeQsoRow(int $logId, string $band, string $mode, int $ts): array
    {
        return [
            'log_id'     => $logId,
            'call'       => self::DX_STATIONS[array_rand(self::DX_STATIONS)],
            'band'       => $band,
            'mode'       => $mode,
            'freq'       => $this->bandToFreq($band),
            'qso_date'   => date('Y-m-d H:i:s', $ts),
            'rst_sent'   => $mode === 'CW' ? '599' : '59',
            'rst_rcvd'   => $mode === 'CW' ? '599' : '59',
            'created_at' => $this->now,
            'updated_at' => $this->now,
        ];
    }

    private function makeRejectedRow(int $eventId, int $userId, string $band, string $mode, int $ts, string $reason): array
    {
        return [
            'event_id'   => $eventId,
            'user_id'    => $userId,
            'call'       => self::DX_STATIONS[array_rand(self::DX_STATIONS)],
            'band'       => $band,
            'mode'       => $mode,
            'submode'    => null,
            'freq'       => $this->bandToFreq($band),
            'qso_date'   => date('Y-m-d H:i:s', $ts),
            'rst_sent'   => $mode === 'CW' ? '599' : '59',
            'rst_rcvd'   => $mode === 'CW' ? '599' : '59',
            'reason'     => $reason,
            'raw_fields' => json_encode(['band' => $band, 'mode' => $mode]),
            'created_at' => $this->now,
            'updated_at' => $this->now,
        ];
    }

    private function bandToFreq(string $band): float
    {
        return match ($band) {
            '80m'   => 3.573  + rand(0, 100) / 1000,
            '40m'   => 7.074  + rand(0, 100) / 1000,
            '20m'   => 14.074 + rand(0, 100) / 1000,
            '15m'   => 21.074 + rand(0, 100) / 1000,
            '10m'   => 28.074 + rand(0, 100) / 1000,
            '2m'    => 144.174 + rand(0, 100) / 1000,
            default => 14.074,
        };
    }
}
