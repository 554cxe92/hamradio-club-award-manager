<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_upload_on_behalf_of_operator()
    {
        Storage::fake('uploads');

        $admin = User::factory()->create(['role' => 'admin']);
        Profile::create(['user_id' => $admin->id, 'callsign' => 'HB9ADM']);

        $operator = User::factory()->create(['role' => 'operator']);
        Profile::create(['user_id' => $operator->id, 'callsign' => 'HB9ABC']);

        $event = Event::create([
            'slug' => 'test-event',
            'callsign' => 'HB9VC',
            'name' => 'Test Event',
            'story' => 'Test story',
            'start_date' => '2025-01-01 00:00:00',
            'end_date' => '2025-01-31 23:59:59',
        ]);

        $adifContent = <<<ADIF
<ADIF_VER:5>3.1.4
<EOH>
<CALL:6>G4XYZ
<QSO_DATE:8>20250101
<TIME_ON:4>1200
<BAND:3>20M
<MODE:3>SSB
<STATION_CALLSIGN:5>HB9VC
<OPERATOR:6>HB9ABC
<EOR>
ADIF;

        $file = UploadedFile::fake()->createWithContent('test.adi', $adifContent);

        $response = $this->withoutMiddleware()->actingAs($admin)
            ->post(route('dashboard.upload.store'), [
                'file' => $file,
                'event_id' => $event->id,
                'user_id' => $operator->id,
            ]);

        $response->assertStatus(200);
        $response->assertJsonPath('imported', 1);
        $response->assertJsonPath('operator_callsign', 'HB9ABC');

        $this->assertDatabaseHas('qso_logs', [
            'profile_id' => $operator->profile->id,
            'event_id' => $event->id,
        ]);

        $this->assertDatabaseHas('qsos', [
            'call' => 'G4XYZ',
            'band' => '20m',
            'mode' => 'SSB',
        ]);
    }

    public function test_operator_cannot_upload_on_behalf_of_others()
    {
        $user1 = User::factory()->create(['role' => 'operator']);
        Profile::create(['user_id' => $user1->id, 'callsign' => 'HB9U1']);

        $user2 = User::factory()->create(['role' => 'operator']);
        Profile::create(['user_id' => $user2->id, 'callsign' => 'HB9U2']);

        $event = Event::create([
            'slug' => 'test-event',
            'callsign' => 'HB9VC',
            'name' => 'Test Event',
            'story' => 'Test story',
            'start_date' => '2025-01-01 00:00:00',
            'end_date' => '2025-01-31 23:59:59',
        ]);

        $file = UploadedFile::fake()->create('test.adi', 10);

        $response = $this->withoutMiddleware()->actingAs($user1)
            ->post(route('dashboard.upload.store'), [
                'file' => $file,
                'event_id' => $event->id,
                'user_id' => $user2->id,
            ]);

        // It should fail validation because only admin can specify user_id
        $response->assertStatus(422);
        $response->assertJsonFragment(['error' => 'Only admins can upload on behalf of other users.']);
    }
}
