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
 * LargeEventSeeder
 *
 * Seeds a realistic 4-week special event (HB4SPEC) by running every operator's
 * log through the real AdifUploadService pipeline. This means session filtering,
 * band/mode validation, deduplication, DXCC lookup, and rejected-QSO storage all
 * behave exactly as they do in production.
 *
 * ─── Event ────────────────────────────────────────────────────────────────────
 *   Callsign : HB4SPEC
 *   Slug     : hb4spec-large
 *   Duration : 4 weeks, ended 1 week before the seeder runs
 *
 * ─── Admin ────────────────────────────────────────────────────────────────────
 *   Callsign : HB9ADM   Password : Admin1234!   Role : admin
 *
 * ─── Operators ─────────────────────────────────────────────────────────────
 *
 * 10 operators total:
 *   - 4 disciplined operators (HB4AA1–HB4AA4)
 *   - 3 forgetful operators (HB4BB1–HB4BB3)
 *   - 3 without timeslots (HB4CC1–HB4CC3)
 *
 * ─── Configuration ────────────────────────────────────────────────────────────
 *   SEED_QSOS env var — total accepted QSO target (default 4000)
 *
 * ─── Idempotency ──────────────────────────────────────────────────────────────
 *   Running twice deletes all hb4spec-large data first, then re-seeds.
 *   Admin user HB9ADM is upserted (never duplicated).
 *
 * ─── Regenerating ─────────────────────────────────────────────────────────────
 *   make seed-large              # 4 000 QSOs (default)
 *   make seed-large SEED_QSOS=500
 */
class LargeEventSeeder extends Seeder
{
    private const EVENT_SLUG  = 'hb4spec-large';
    private const EVENT_CALL  = 'HB4SPEC';
    private const USER_DOMAIN = '@hb4spec.example';

    private const ADMIN_CALLSIGN = 'HB9ADM';
    private const ADMIN_PASSWORD = 'Admin1234!';

    private const BANDS = ['80m', '40m', '20m', '15m', '10m', '2m'];
    private const MODES = ['SSB', 'CW', 'FT8', 'FT4'];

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

    public function run(): void
    {
        $totalQsos = max(100, (int) env('SEED_QSOS', 4000));

        $this->ensureAdmin();
        $this->cleanup();

        $event     = $this->createEvent();
        $operators = $this->createOperators($event);

        $disciplinedQsos = (int) round($totalQsos * 0.35);
        $forgetfulQsos = (int) round($totalQsos * 0.35);
        $noTimeslotQsos = $totalQsos - $disciplinedQsos - $forgetfulQsos;

        $uploadService = app(AdifUploadService::class);

        $this->seedDisciplined($event, $operators['disciplined'], $disciplinedQsos, $uploadService);
        $this->seedForgetful($event, $operators['forgetful'], $forgetfulQsos, $uploadService);
        $this->seedNoTimeslot($event, $operators['no_timeslot'], $noTimeslotQsos, $uploadService);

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

    // ── Group seeders ────────────────────────────────────────────────────────

    /**
     * Disciplined operators: sessions are evenly spaced; QSOs fall within each session on the correct band/mode.
     * All QSOs should be accepted by the pipeline.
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
     * Forgetful operators: operator forgets to start a "On Air" session and activates 30 min without a timeslot;
     * he starts a session after 30 min and continues.
     * All QSOs should be accepted (they fall within the delayed session end).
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
                $sessionStart = $eventStart + rand(0, $eventEnd - $eventStart - 7_200);
                
                // Create a session that starts 30 minutes after the actual start time
                $sessionStart = $sessionStart + 1800; // 30 minutes delay
                $radioEnd     = $sessionStart + rand(3_600, 7_200);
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

                // Create reservation that covers only the first 60% of the session
                $resFraction = rand(60, 70) / 100;
                $resEnd      = $sessionStart + (int) (($radioEnd - $sessionStart) * $resFraction);
                ActivityReservation::create([
                    'event_id'   => $event->id,
                    'user_id'    => $op['user']->id,
                    'start_time' => date('Y-m-d H:i:s', $sessionStart),
                    'end_time'   => date('Y-m-d H:i:s', $resEnd),
                ]);

                $qsoWindowEnd = $sessionStart + (int) (($radioEnd - $sessionStart) * 0.5);
                $sessionQsos  = $basePerSession + ($i < $extraSessions ? 1 : 0);
                for ($j = 0; $j < $sessionQsos; $j++) {
                    $qsoSpecs[] = [
                        'call' => self::DX_STATIONS[array_rand(self::DX_STATIONS)],
                        'ts'   => rand($sessionStart + 60, $qsoWindowEnd - 60),
                        'band' => $band,
                        'mode' => $mode,
                    ];
                }
            }

            $this->uploadAdif($event, $op, $qsoSpecs, $svc);
        }
    }

    /**
     * No timeslot operators: 2 or 3 operators work without a timeslot.
     * 1-5% of QSOs are conflicting (outside session or wrong band/mode).
     * The pipeline classifies and stores each category accordingly.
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

            // Create sessions without reservations for these operators
            for ($i = 0; $i < $sessionCount; $i++) {
                $sessionStart = $eventStart + rand(0, $eventEnd - $eventStart - 7_200);
                $sessionEnd   = min($sessionStart + rand(3_600, 7_200), $eventEnd);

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

                $sessions[] = [
                    'start' => $sessionStart,
                    'end'   => $sessionEnd,
                    'band'  => $band,
                    'mode'  => $mode,
                ];

                // Accepted: correct band/mode within the session window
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

            // Add some outside_session QSOs (1-5% of total QSOs)
            $outsideSamples = (int) ($totalQsos * 0.03); // 3% of total QSOs
            $added          = 0;
            $attempts       = 0;
            while ($added < $outsideSamples && $attempts < $outsideSamples * 5) {
                $attempts++;
                $ts        = rand($eventStart, $eventEnd);
                $inSession = false;
                foreach ($sessions as $s) {
                    if ($ts >= $s['start'] && $ts <= $s['end']) {
                        $inSession = true;
                        break;
                    }
                }
                if (!$inSession) {
                    $qsoSpecs[] = [
                        'call' => self::DX_STATIONS[array_rand(self::DX_STATIONS)],
                        'ts'   => $ts,
                        'band' => self::BANDS[array_rand(self::BANDS)],
                        'mode' => self::MODES[array_rand(self::MODES)],
                    ];
                    $added++;
                }
            }

            // Add some band_mode_conflict QSOs (1-5% of total QSOs)
            $conflictCount = (int) ($totalQsos * 0.03); // 3% of total QSOs
            foreach (array_slice($sessions, 0, min($conflictCount, count($sessions))) as $s) {
                $perSession = (int) ceil($conflictCount / count($sessions));
                for ($j = 0; $j < $perSession; $j++) {
                    // Choose a band/mode that does NOT match this session
                    do {
                        $conflictBand = self::BANDS[array_rand(self::BANDS)];
                        $conflictMode = self::MODES[array_rand(self::MODES)];
                    } while ($conflictBand === $s['band'] && $conflictMode === $s['mode']);

                    $qsoSpecs[] = [
                        'call' => self::DX_STATIONS[array_rand(self::DX_STATIONS)],
                        'ts'   => rand($s['start'] + 60, $s['end'] - 60),
                        'band' => $conflictBand,
                        'mode' => $conflictMode,
                    ];
                }
            }

            $this->uploadAdif($event, $op, $qsoSpecs, $svc);
        }
    }

    // ── Pipeline upload ───────────────────────────────────────────────────────

    /**
     * Build an ADIF string from $qsoSpecs, write it to a temp file,
     * and push it through the real AdifUploadService pipeline.
     *
     * @param array $qsoSpecs  Each entry: ['call', 'ts' (unix), 'band', 'mode']
     */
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
            $file = new UploadedFile($tmpPath, "{$callsign}_seed.adi", 'text/plain', null, true);
            $result = $svc->process($file, $event, $op['profile'], $op['user']->id);
            $this->command?->line(sprintf(
                '  %s: %d accepted, %d duplicates, %d filtered_out',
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

    /**
     * Build a minimal ADIF string from a list of QSO specs.
     */
    private function buildAdif(string $stationCallsign, string $operatorCallsign, array $qsoSpecs): string
    {
        $records = '';
        foreach ($qsoSpecs as $q) {
            $call = $q['call'];
            $date = date('Ymd', $q['ts']);
            $time = date('Hi', $q['ts']);
            $band = strtoupper($q['band']);  // ADIF convention, pipeline lowercases it
            $mode = $q['mode'];
            $rst  = $mode === 'CW' ? '599' : '59';

            $records .= "<CALL:" . strlen($call) . ">{$call}"
                . "<QSO_DATE:8>{$date}"
                . "<TIME_ON:4>{$time}"
                . "<BAND:" . strlen($band) . ">{$band}"
                . "<MODE:" . strlen($mode) . ">{$mode}"
                . "<STATION_CALLSIGN:" . strlen($stationCallsign) . ">{$stationCallsign}"
                . "<OPERATOR:" . strlen($operatorCallsign) . ">{$operatorCallsign}"
                . "<RST_SENT:" . strlen($rst) . ">{$rst}"
                . "<RST_RCVD:" . strlen($rst) . ">{$rst}"
                . "<EOR>\n";
        }
        return "<ADIF_VER:5>3.1.4\n<EOH>\n" . $records;
    }

    // ── Summary ───────────────────────────────────────────────────────────────

    private function printSummary(Event $event): void
    {
        $accepted = \App\Models\Qso::whereHas('log', fn ($q) => $q->where('event_id', $event->id))->count();
        $rejected = \App\Models\RejectedQso::where('event_id', $event->id)->count();
        $outside  = \App\Models\RejectedQso::where('event_id', $event->id)->where('reason', \App\Models\RejectedQso::REASON_NO_TIMESLOT)->count();
        $conflict = \App\Models\RejectedQso::where('event_id', $event->id)->where('reason', \App\Models\RejectedQso::REASON_WRONG_BAND_MODE)->count();
        $slotConflict = \App\Models\RejectedQso::where('event_id', $event->id)->where('reason', \App\Models\RejectedQso::REASON_SLOT_CONFLICT)->count();
        $sessions = OperatorSession::where('event_id', $event->id)->count();
        $reservs  = ActivityReservation::where('event_id', $event->id)->count();

        $this->command?->newLine();
        $this->command?->info('═══════════════════════════════════════════════════════');
        $this->command?->info('  LargeEventSeeder complete');
        $this->command?->info('═══════════════════════════════════════════════════════');
        $this->command?->info("  Event      : {$event->callsign}  ({$event->slug})");
        $this->command?->info("  QSOs       : {$accepted} accepted  |  {$rejected} rejected");
        $this->command?->info("               {$outside} no_timeslot  |  {$conflict} wrong_band_mode  |  {$slotConflict} slot_conflict");
        $this->command?->info("  Sessions   : {$sessions}   Reservations: {$reservs}");
        $this->command?->info('───────────────────────────────────────────────────────');
        $this->command?->info('  Admin login');
        $this->command?->info('  Callsign : ' . self::ADMIN_CALLSIGN);
        $this->command?->info('  Password : ' . self::ADMIN_PASSWORD);
        $this->command?->info('  URL      : http://localhost:8090/login');
        $this->command?->info('═══════════════════════════════════════════════════════');
        $this->command?->newLine();
    }
}
