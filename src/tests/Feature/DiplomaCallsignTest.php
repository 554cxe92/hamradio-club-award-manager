<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Profile;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\User;
use App\Services\DiplomaGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DiplomaCallsignTest extends TestCase
{
    use RefreshDatabase;

    public function test_diploma_uses_profile_callsign_not_adif_operator()
    {
        Storage::fake('uploads');

        $operator = User::factory()->create(['role' => 'operator']);
        $profile = Profile::create(['user_id' => $operator->id, 'callsign' => 'MY-CALL']);

        $event = Event::create([
            'slug' => 'test-event',
            'callsign' => 'HB9VC',
            'name' => 'Test Event',
            'story' => 'Test story',
            'start_date' => '2025-01-01 00:00:00',
            'end_date' => '2025-01-31 23:59:59',
            'diploma_conditions' => ['minQsos' => 1],
        ]);

        $log = QsoLog::create([
            'profile_id' => $profile->id,
            'event_id' => $event->id,
            'filename' => 'test.adi',
            'storage_path' => 'test.adi',
            'uploaded_at' => now(),
        ]);

        Qso::create([
            'log_id' => $log->id,
            'call' => 'G4XYZ',
            'band' => '20m',
            'mode' => 'SSB',
            'qso_date' => '2025-01-01 12:00:00',
        ]);

        // When downloading for a searched callsign (G4XYZ)
        $response = $this->get(route('event.diploma-pdf', [
            'slug' => $event->slug,
            'callsign' => 'G4XYZ'
        ]));

        $response->assertStatus(200);
        $this->assertDatabaseHas('award_records', [
            'event_id' => $event->id,
            'callsign' => 'G4XYZ',
        ]);
    }

    public function test_public_user_can_download_diploma_for_searched_callsign()
    {
        Storage::fake('uploads');

        $event = Event::create([
            'slug' => 'public-event',
            'callsign' => 'HB9VC',
            'name' => 'Public Event',
            'story' => 'Test story',
            'start_date' => '2025-01-01 00:00:00',
            'end_date' => '2025-01-31 23:59:59',
            'diploma_conditions' => ['minQsos' => 1],
        ]);

        $operator = User::factory()->create();
        $profile = Profile::create(['user_id' => $operator->id, 'callsign' => 'HB9ABC']);

        $log = QsoLog::create([
            'profile_id' => $profile->id,
            'event_id' => $event->id,
            'filename' => 'test.adi',
            'storage_path' => 'test.adi',
            'uploaded_at' => now(),
        ]);

        // Someone HB9VC contacted
        Qso::create([
            'log_id' => $log->id,
            'call' => 'G4XYZ',
            'band' => '20m',
            'mode' => 'SSB',
            'qso_date' => '2025-01-01 12:00:00',
        ]);

        // Public request (no auth)
        $response = $this->get(route('event.diploma-pdf', [
            'slug' => $event->slug,
            'callsign' => 'G4XYZ'
        ]));

        $response->assertStatus(200);
        $this->assertDatabaseHas('award_records', [
            'event_id' => $event->id,
            'callsign' => 'G4XYZ',
        ]);
    }
}
