<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventUploader;
use App\Models\OperatorSession;
use App\Models\Profile;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\RejectedQso;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdifUploadPipelineTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdif(array $qsos, string $stationCallsign = 'HB9VC', string $operatorCallsign = 'HB9ABC'): string
    {
        $records = '';
        foreach ($qsos as $q) {
            $call   = $q['call']   ?? 'G4XYZ';
            $date   = $q['date']   ?? '20250101';
            $time   = $q['time']   ?? '1200';
            $band   = $q['band']   ?? '20M';
            $mode   = $q['mode']   ?? 'SSB';
            $station = $q['station_callsign'] ?? $stationCallsign;
            $op      = $q['operator']         ?? $operatorCallsign;

            $records .= "<CALL:" . strlen($call) . ">{$call}"
                . "<QSO_DATE:8>{$date}"
                . "<TIME_ON:" . strlen($time) . ">{$time}"
                . "<BAND:" . strlen($band) . ">{$band}"
                . "<MODE:" . strlen($mode) . ">{$mode}"
                . "<STATION_CALLSIGN:" . strlen($station) . ">{$station}"
                . "<OPERATOR:" . strlen($op) . ">{$op}"
                . "<EOR>\n";
        }
        return "<ADIF_VER:5>3.1.4\n<EOH>\n" . $records;
    }

    private function makeEvent(array $overrides = []): Event
    {
        return Event::create(array_merge([
            'slug'       => 'test-event',
            'callsign'   => 'HB9VC',
            'name'       => 'Test Event',
            'start_date' => '2025-01-01 00:00:00',
            'end_date'   => '2025-01-31 23:59:59',
        ], $overrides));
    }

    private function makeOperator(string $callsign = 'HB9ABC'): User
    {
        $user = User::factory()->create(['role' => 'operator']);
        Profile::create(['user_id' => $user->id, 'callsign' => $callsign]);
        return $user;
    }

    private function authorizeForEvent(User $user, Event $event): void
    {
        EventUploader::create(['event_id' => $event->id, 'user_id' => $user->id]);
    }

    // ── Basic import ──────────────────────────────────────────────────────────

    public function test_valid_qso_is_imported(): void
    {
        Storage::fake('uploads');
        $user  = $this->makeOperator('HB9ABC');
        $event = $this->makeEvent();
        $this->authorizeForEvent($user, $event);

        $adif = $this->makeAdif([['call' => 'G4XYZ', 'date' => '20250101', 'time' => '1200']]);
        $file = UploadedFile::fake()->createWithContent('test.adi', $adif);

        $response = $this->withoutMiddleware()->actingAs($user)
            ->post(route('dashboard.upload.store'), ['file' => $file, 'event_id' => $event->id]);

        $response->assertStatus(200);
        $response->assertJsonPath('imported', 1);
        $this->assertDatabaseHas('qsos', ['call' => 'G4XYZ', 'band' => '20m', 'mode' => 'SSB']);
    }

    // ── Operator callsign filter ──────────────────────────────────────────────

    public function test_qso_with_different_operator_is_filtered(): void
    {
        Storage::fake('uploads');
        $user  = $this->makeOperator('HB9ABC');
        $event = $this->makeEvent();
        $this->authorizeForEvent($user, $event);

        // All QSOs have OPERATOR=HB9XYZ, user's callsign is HB9ABC
        $adif = $this->makeAdif(
            [['call' => 'G4XYZ', 'date' => '20250101', 'time' => '1200']],
            'HB9VC',
            'HB9XYZ'
        );
        $file = UploadedFile::fake()->createWithContent('test.adi', $adif);

        $response = $this->withoutMiddleware()->actingAs($user)
            ->post(route('dashboard.upload.store'), ['file' => $file, 'event_id' => $event->id]);

        $response->assertStatus(422);
    }

    // ── Station callsign filter ───────────────────────────────────────────────

    public function test_qso_with_different_station_callsign_is_filtered(): void
    {
        Storage::fake('uploads');
        $user  = $this->makeOperator('HB9ABC');
        $event = $this->makeEvent(); // event callsign = HB9VC
        $this->authorizeForEvent($user, $event);

        // QSO has STATION_CALLSIGN=HB9XYZ (not the event callsign)
        $adif = $this->makeAdif(
            [['call' => 'G4XYZ', 'date' => '20250101', 'time' => '1200']],
            'HB9XYZ', // wrong station callsign
            'HB9ABC'
        );
        $file = UploadedFile::fake()->createWithContent('test.adi', $adif);

        $response = $this->withoutMiddleware()->actingAs($user)
            ->post(route('dashboard.upload.store'), ['file' => $file, 'event_id' => $event->id]);

        $response->assertStatus(422);
    }

    // ── Date range filter ─────────────────────────────────────────────────────

    public function test_qso_outside_event_dates_is_filtered(): void
    {
        Storage::fake('uploads');
        $user  = $this->makeOperator('HB9ABC');
        $event = $this->makeEvent([
            'start_date' => '2025-01-01 00:00:00',
            'end_date'   => '2025-01-31 23:59:59',
        ]);
        $this->authorizeForEvent($user, $event);

        $adif = $this->makeAdif([
            ['call' => 'G4XYZ', 'date' => '20250101', 'time' => '1200'],  // inside  → kept
            ['call' => 'DK1A',  'date' => '20250201', 'time' => '1200'],  // outside → filtered
        ]);
        $file = UploadedFile::fake()->createWithContent('test.adi', $adif);

        $response = $this->withoutMiddleware()->actingAs($user)
            ->post(route('dashboard.upload.store'), ['file' => $file, 'event_id' => $event->id]);

        $response->assertStatus(200);
        $response->assertJsonPath('imported', 1);
        $this->assertDatabaseHas('qsos',    ['call' => 'G4XYZ']);
        $this->assertDatabaseMissing('qsos', ['call' => 'DK1A']);
    }

    // ── Band/mode filter ──────────────────────────────────────────────────────

    public function test_qso_on_disallowed_band_mode_is_filtered(): void
    {
        Storage::fake('uploads');
        $user  = $this->makeOperator('HB9ABC');
        $event = $this->makeEvent([
            'allowed_bands_modes' => ['20m' => ['SSB']],
        ]);
        $this->authorizeForEvent($user, $event);

        $adif = $this->makeAdif([
            ['call' => 'G4XYZ', 'date' => '20250101', 'time' => '1200', 'band' => '20M', 'mode' => 'SSB'], // allowed
            ['call' => 'DK1A',  'date' => '20250101', 'time' => '1300', 'band' => '40M', 'mode' => 'CW'],  // not allowed
        ]);
        $file = UploadedFile::fake()->createWithContent('test.adi', $adif);

        $response = $this->withoutMiddleware()->actingAs($user)
            ->post(route('dashboard.upload.store'), ['file' => $file, 'event_id' => $event->id]);

        $response->assertStatus(200);
        $response->assertJsonPath('imported', 1);
        $this->assertDatabaseHas('qsos',    ['call' => 'G4XYZ']);
        $this->assertDatabaseMissing('qsos', ['call' => 'DK1A']);
    }

    // ── Operator session timeslot filter ───────────────────────────────────

    public function test_qso_outside_operator_session_is_filtered(): void
    {
        Storage::fake('uploads');
        $user  = $this->makeOperator('HB9ABC');
        $event = $this->makeEvent();
        $this->authorizeForEvent($user, $event);

        // Create an operator session
        OperatorSession::create([
            'event_id' => $event->id,
            'user_id' => $user->id,
            'operator_callsign' => 'HB9ABC',
            'band' => '20m',
            'mode' => 'SSB',
            'started_at' => '2025-01-01 10:00:00',
            'ended_at' => '2025-01-01 12:00:00',
        ]);

        $adif = $this->makeAdif([
            ['call' => 'G4XYZ', 'date' => '20250101', 'time' => '0900'],  // before session → filtered
            ['call' => 'DK1A',  'date' => '20250101', 'time' => '1300'],  // after session → filtered
            ['call' => 'HB9VC', 'date' => '20250101', 'time' => '1100'],  // during session → kept
        ]);
        $file = UploadedFile::fake()->createWithContent('test.adi', $adif);

        $response = $this->withoutMiddleware()->actingAs($user)
            ->post(route('dashboard.upload.store'), ['file' => $file, 'event_id' => $event->id]);

        $response->assertStatus(200);
        $response->assertJsonPath('imported', 1);
        $response->assertJsonPath('filtered_out_slot', 2);
        $this->assertDatabaseHas('qsos',    ['call' => 'HB9VC']);
        $this->assertDatabaseMissing('qsos', ['call' => 'G4XYZ']);
        $this->assertDatabaseMissing('qsos', ['call' => 'DK1A']);
    }

    public function test_qso_within_operator_session_is_accepted(): void
    {
        Storage::fake('uploads');
        $user  = $this->makeOperator('HB9ABC');
        $event = $this->makeEvent();
        $this->authorizeForEvent($user, $event);

        // Create an operator session
        OperatorSession::create([
            'event_id' => $event->id,
            'user_id' => $user->id,
            'operator_callsign' => 'HB9ABC',
            'band' => '20m',
            'mode' => 'SSB',
            'started_at' => '2025-01-01 10:00:00',
            'ended_at' => '2025-01-01 12:00:00',
        ]);

        $adif = $this->makeAdif([
            ['call' => 'G4XYZ', 'date' => '20250101', 'time' => '1100'],  // during session → kept
        ]);
        $file = UploadedFile::fake()->createWithContent('test.adi', $adif);

        $response = $this->withoutMiddleware()->actingAs($user)
            ->post(route('dashboard.upload.store'), ['file' => $file, 'event_id' => $event->id]);

        $response->assertStatus(200);
        $response->assertJsonPath('imported', 1);
        $response->assertJsonPath('filtered_out_slot', 0);
        $this->assertDatabaseHas('qsos', ['call' => 'G4XYZ']);
    }

    public function test_qso_outside_session_time_is_stored_with_outside_session_reason(): void
    {
        Storage::fake('uploads');
        $user  = $this->makeOperator('HB9ABC');
        $event = $this->makeEvent();
        $this->authorizeForEvent($user, $event);

        OperatorSession::create([
            'event_id'           => $event->id,
            'user_id'            => $user->id,
            'operator_callsign'  => 'HB9ABC',
            'band'               => '20m',
            'mode'               => 'SSB',
            'started_at'         => '2025-01-01 10:00:00',
            'ended_at'           => '2025-01-01 12:00:00',
        ]);

        // QSO before the session window
        $adif = $this->makeAdif([['call' => 'G4XYZ', 'date' => '20250101', 'time' => '0900', 'band' => '20M', 'mode' => 'SSB']]);
        $file = UploadedFile::fake()->createWithContent('test.adi', $adif);

        $this->withoutMiddleware()->actingAs($user)
            ->post(route('dashboard.upload.store'), ['file' => $file, 'event_id' => $event->id]);

        $this->assertDatabaseMissing('qsos', ['call' => 'G4XYZ']);
        $this->assertDatabaseHas('rejected_qsos', [
            'call'   => 'G4XYZ',
            'reason' => \App\Models\RejectedQso::REASON_NO_TIMESLOT,
        ]);
    }

    public function test_qso_within_session_time_but_wrong_band_mode_is_rejected_as_band_mode_conflict(): void
    {
        Storage::fake('uploads');
        $user  = $this->makeOperator('HB9ABC');
        $event = $this->makeEvent();
        $this->authorizeForEvent($user, $event);

        // Session is on 20m SSB
        OperatorSession::create([
            'event_id'           => $event->id,
            'user_id'            => $user->id,
            'operator_callsign'  => 'HB9ABC',
            'band'               => '20m',
            'mode'               => 'SSB',
            'started_at'         => '2025-01-01 10:00:00',
            'ended_at'           => '2025-01-01 12:00:00',
        ]);

        // QSO inside the time window but on a different band/mode (40m CW)
        $adif = $this->makeAdif([['call' => 'G4XYZ', 'date' => '20250101', 'time' => '1100', 'band' => '40M', 'mode' => 'CW']]);
        $file = UploadedFile::fake()->createWithContent('test.adi', $adif);

        $this->withoutMiddleware()->actingAs($user)
            ->post(route('dashboard.upload.store'), ['file' => $file, 'event_id' => $event->id]);

        $this->assertDatabaseMissing('qsos', ['call' => 'G4XYZ']);
        $this->assertDatabaseHas('rejected_qsos', [
            'call'   => 'G4XYZ',
            'band'   => '40m',
            'mode'   => 'CW',
            'reason' => \App\Models\RejectedQso::REASON_WRONG_BAND_MODE,
        ]);
    }

    public function test_qso_within_session_time_and_matching_band_mode_is_accepted(): void
    {
        Storage::fake('uploads');
        $user  = $this->makeOperator('HB9ABC');
        $event = $this->makeEvent();
        $this->authorizeForEvent($user, $event);

        OperatorSession::create([
            'event_id'           => $event->id,
            'user_id'            => $user->id,
            'operator_callsign'  => 'HB9ABC',
            'band'               => '40m',
            'mode'               => 'CW',
            'started_at'         => '2025-01-01 10:00:00',
            'ended_at'           => '2025-01-01 12:00:00',
        ]);

        $adif = $this->makeAdif([['call' => 'G4XYZ', 'date' => '20250101', 'time' => '1100', 'band' => '40M', 'mode' => 'CW']]);
        $file = UploadedFile::fake()->createWithContent('test.adi', $adif);

        $response = $this->withoutMiddleware()->actingAs($user)
            ->post(route('dashboard.upload.store'), ['file' => $file, 'event_id' => $event->id]);

        $response->assertJsonPath('imported', 1);
        $this->assertDatabaseHas('qsos', ['call' => 'G4XYZ', 'band' => '40m', 'mode' => 'CW']);
        $this->assertDatabaseMissing('rejected_qsos', ['call' => 'G4XYZ']);
    }

    public function test_operator_with_two_sessions_accepts_qso_matching_either(): void
    {
        Storage::fake('uploads');
        $user  = $this->makeOperator('HB9ABC');
        $event = $this->makeEvent();
        $this->authorizeForEvent($user, $event);

        OperatorSession::create([
            'event_id' => $event->id, 'user_id' => $user->id,
            'operator_callsign' => 'HB9ABC',
            'band' => '20m', 'mode' => 'SSB',
            'started_at' => '2025-01-01 10:00:00', 'ended_at' => '2025-01-01 12:00:00',
        ]);
        OperatorSession::create([
            'event_id' => $event->id, 'user_id' => $user->id,
            'operator_callsign' => 'HB9ABC',
            'band' => '40m', 'mode' => 'CW',
            'started_at' => '2025-01-01 14:00:00', 'ended_at' => '2025-01-01 16:00:00',
        ]);

        $adif = $this->makeAdif([
            ['call' => 'G4XYZ', 'date' => '20250101', 'time' => '1100', 'band' => '20M', 'mode' => 'SSB'], // matches session 1
            ['call' => 'DK1A',  'date' => '20250101', 'time' => '1500', 'band' => '40M', 'mode' => 'CW'],  // matches session 2
            ['call' => 'F5ABC', 'date' => '20250101', 'time' => '1100', 'band' => '40M', 'mode' => 'CW'],  // time ok, wrong band/mode → conflict
        ]);
        $file = UploadedFile::fake()->createWithContent('test.adi', $adif);

        $this->withoutMiddleware()->actingAs($user)
            ->post(route('dashboard.upload.store'), ['file' => $file, 'event_id' => $event->id]);

        $this->assertDatabaseHas('qsos', ['call' => 'G4XYZ']);
        $this->assertDatabaseHas('qsos', ['call' => 'DK1A']);
        $this->assertDatabaseMissing('qsos', ['call' => 'F5ABC']);
        $this->assertDatabaseHas('rejected_qsos', ['call' => 'F5ABC', 'reason' => \App\Models\RejectedQso::REASON_WRONG_BAND_MODE]);
    }

    public function test_qso_matches_correct_session_when_two_sessions_overlap_in_time(): void
    {
        // Operator has two simultaneous sessions on different band/modes.
        // A QSO must be accepted if it matches one of them exactly, even if
        // the other session covers the same time window with a different band/mode.
        Storage::fake('uploads');
        $user  = $this->makeOperator('HB9ABC');
        $event = $this->makeEvent();
        $this->authorizeForEvent($user, $event);

        OperatorSession::create([
            'event_id' => $event->id, 'user_id' => $user->id,
            'operator_callsign' => 'HB9ABC',
            'band' => '20m', 'mode' => 'SSB',
            'started_at' => '2025-01-01 10:00:00', 'ended_at' => '2025-01-01 12:00:00',
        ]);
        OperatorSession::create([
            'event_id' => $event->id, 'user_id' => $user->id,
            'operator_callsign' => 'HB9ABC',
            'band' => '40m', 'mode' => 'CW',
            'started_at' => '2025-01-01 10:00:00', 'ended_at' => '2025-01-01 12:00:00',
        ]);

        $adif = $this->makeAdif([
            ['call' => 'G4XYZ', 'date' => '20250101', 'time' => '1100', 'band' => '20M', 'mode' => 'SSB'], // matches session 1
            ['call' => 'DK1A',  'date' => '20250101', 'time' => '1100', 'band' => '40M', 'mode' => 'CW'],  // matches session 2
        ]);
        $file = UploadedFile::fake()->createWithContent('test.adi', $adif);

        $response = $this->withoutMiddleware()->actingAs($user)
            ->post(route('dashboard.upload.store'), ['file' => $file, 'event_id' => $event->id]);

        $response->assertJsonPath('imported', 2);
        $this->assertDatabaseHas('qsos', ['call' => 'G4XYZ']);
        $this->assertDatabaseHas('qsos', ['call' => 'DK1A']);
        $this->assertDatabaseMissing('rejected_qsos', ['call' => 'G4XYZ']);
        $this->assertDatabaseMissing('rejected_qsos', ['call' => 'DK1A']);
    }

    public function test_uploader_with_no_sessions_is_rejected_when_event_has_sessions(): void
    {
        // Operator B has no sessions; operator A does have a session on the event.
        // Even though B's QSO timestamp falls inside A's session window, B has no
        // matching session so the QSO must be stored as outside_session, not imported.
        Storage::fake('uploads');
        $operatorA = $this->makeOperator('HB9AAA');
        $operatorB = $this->makeOperator('HB9BBB');
        $event = $this->makeEvent();
        $this->authorizeForEvent($operatorA, $event);
        $this->authorizeForEvent($operatorB, $event);

        // Only operator A has a registered session
        OperatorSession::create([
            'event_id' => $event->id, 'user_id' => $operatorA->id,
            'operator_callsign' => 'HB9AAA',
            'band' => '20m', 'mode' => 'SSB',
            'started_at' => '2025-01-01 10:00:00', 'ended_at' => '2025-01-01 12:00:00',
        ]);

        // Operator B uploads a QSO whose timestamp falls inside A's session
        $adif = $this->makeAdif(
            [['call' => 'G4XYZ', 'date' => '20250101', 'time' => '1100', 'band' => '20M', 'mode' => 'SSB']],
            'HB9VC',
            'HB9BBB'
        );
        $file = UploadedFile::fake()->createWithContent('test.adi', $adif);

        $response = $this->withoutMiddleware()->actingAs($operatorB)
            ->post(route('dashboard.upload.store'), ['file' => $file, 'event_id' => $event->id]);

        $response->assertStatus(200);
        $response->assertJsonPath('imported', 0);
        $this->assertDatabaseMissing('qsos', ['call' => 'G4XYZ']);
        $this->assertDatabaseHas('rejected_qsos', ['call' => 'G4XYZ', 'reason' => \App\Models\RejectedQso::REASON_SLOT_CONFLICT]);
    }

    // ── Deduplication ─────────────────────────────────────────────────────────

    public function test_duplicate_qso_is_not_imported_twice(): void
    {
        Storage::fake('uploads');
        $user  = $this->makeOperator('HB9ABC');
        $event = $this->makeEvent();
        $this->authorizeForEvent($user, $event);

        $adif = $this->makeAdif([['call' => 'G4XYZ', 'date' => '20250101', 'time' => '1200']]);
        $file = UploadedFile::fake()->createWithContent('test.adi', $adif);

        // First upload
        $this->withoutMiddleware()->actingAs($user)
            ->post(route('dashboard.upload.store'), ['file' => $file, 'event_id' => $event->id]);

        // Second upload (same QSO)
        $file2    = UploadedFile::fake()->createWithContent('test2.adi', $adif);
        $response = $this->withoutMiddleware()->actingAs($user)
            ->post(route('dashboard.upload.store'), ['file' => $file2, 'event_id' => $event->id]);

        $response->assertStatus(200);
        $response->assertJsonPath('imported',   0);
        $response->assertJsonPath('duplicates', 1);
        $this->assertCount(1, Qso::where('call', 'G4XYZ')->get());
    }

    // ── File required ─────────────────────────────────────────────────────────

    public function test_upload_requires_a_file(): void
    {
        $user  = $this->makeOperator();
        $event = $this->makeEvent();

        $response = $this->withoutMiddleware()->actingAs($user)
            ->post(route('dashboard.upload.store'), ['event_id' => $event->id]);

        $response->assertStatus(422);
    }
}
