<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Profile;
use App\Models\User;
use App\Models\QsoLog;
use App\Models\Qso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminStatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_stats_returns_all_qsos_when_no_event_filter()
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Profile::create(['user_id' => $admin->id, 'callsign' => 'HB9ADM']);

        $event1 = Event::create([
            'slug' => 'event-1',
            'callsign' => 'HB9VC1',
            'start_date' => '2025-01-01 00:00:00',
            'end_date' => '2025-01-31 23:59:59',
        ]);

        $event2 = Event::create([
            'slug' => 'event-2',
            'callsign' => 'HB9VC2',
            'start_date' => '2025-02-01 00:00:00',
            'end_date' => '2025-02-28 23:59:59',
        ]);

        $log1 = QsoLog::create([
            'profile_id' => $admin->profile->id,
            'event_id' => $event1->id,
            'filename' => 'test1.adi',
            'storage_path' => 'test1.adi',
        ]);

        $log2 = QsoLog::create([
            'profile_id' => $admin->profile->id,
            'event_id' => $event2->id,
            'filename' => 'test2.adi',
            'storage_path' => 'test2.adi',
        ]);

        Qso::create([
            'log_id' => $log1->id,
            'call' => 'HB9ABC',
            'band' => '20m',
            'mode' => 'SSB',
            'qso_date' => '2025-01-01 12:00:00',
        ]);

        Qso::create([
            'log_id' => $log1->id,
            'call' => 'HB9XYZ',
            'band' => '40m',
            'mode' => 'CW',
            'qso_date' => '2025-01-01 13:00:00',
        ]);

        Qso::create([
            'log_id' => $log2->id,
            'call' => 'HB9DEF',
            'band' => '20m',
            'mode' => 'FT8',
            'qso_date' => '2025-02-01 12:00:00',
        ]);

        $response = $this->withoutMiddleware()->actingAs($admin)
            ->getJson(route('admin.stats.band-mode'));

        $response->assertStatus(200);
        $response->assertJsonPath('totalQsos', 3);

        $bands = collect($response->json('bands'));
        $this->assertEquals(2, $bands->firstWhere('label', '20M')['count']);
        $this->assertEquals(1, $bands->firstWhere('label', '40M')['count']);

        $modes = collect($response->json('modes'));
        $this->assertEquals(1, $modes->firstWhere('label', 'SSB')['count']);
        $this->assertEquals(1, $modes->firstWhere('label', 'CW')['count']);
        $this->assertEquals(1, $modes->firstWhere('label', 'FT8')['count']);
    }

    public function test_stats_filters_by_event_id()
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Profile::create(['user_id' => $admin->id, 'callsign' => 'HB9ADM']);

        $event1 = Event::create([
            'slug' => 'event-1',
            'callsign' => 'HB9VC1',
            'start_date' => '2025-01-01 00:00:00',
            'end_date' => '2025-01-31 23:59:59',
        ]);

        $event2 = Event::create([
            'slug' => 'event-2',
            'callsign' => 'HB9VC2',
            'start_date' => '2025-02-01 00:00:00',
            'end_date' => '2025-02-28 23:59:59',
        ]);

        $log1 = QsoLog::create([
            'profile_id' => $admin->profile->id,
            'event_id' => $event1->id,
            'filename' => 'test1.adi',
            'storage_path' => 'test1.adi',
        ]);

        $log2 = QsoLog::create([
            'profile_id' => $admin->profile->id,
            'event_id' => $event2->id,
            'filename' => 'test2.adi',
            'storage_path' => 'test2.adi',
        ]);

        Qso::create([
            'log_id' => $log1->id,
            'call' => 'HB9ABC',
            'band' => '20m',
            'mode' => 'SSB',
            'qso_date' => '2025-01-01 12:00:00',
        ]);

        Qso::create([
            'log_id' => $log1->id,
            'call' => 'HB9XYZ',
            'band' => '40m',
            'mode' => 'CW',
            'qso_date' => '2025-01-01 13:00:00',
        ]);

        Qso::create([
            'log_id' => $log2->id,
            'call' => 'HB9DEF',
            'band' => '20m',
            'mode' => 'FT8',
            'qso_date' => '2025-02-01 12:00:00',
        ]);

        $response = $this->withoutMiddleware()->actingAs($admin)
            ->getJson(route('admin.stats.band-mode', ['event_id' => $event1->id]));

        $response->assertStatus(200);
        $response->assertJsonPath('totalQsos', 2);

        $bands = collect($response->json('bands'));
        $this->assertEquals(1, $bands->firstWhere('label', '20M')['count']);
        $this->assertEquals(1, $bands->firstWhere('label', '40M')['count']);

        $modes = collect($response->json('modes'));
        $this->assertNull($modes->firstWhere('label', 'FT8'));
    }

    public function test_stats_returns_empty_when_no_qsos()
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Profile::create(['user_id' => $admin->id, 'callsign' => 'HB9ADM']);

        $event = Event::create([
            'slug' => 'event-1',
            'callsign' => 'HB9VC1',
            'start_date' => '2025-01-01 00:00:00',
            'end_date' => '2025-01-31 23:59:59',
        ]);

        $response = $this->withoutMiddleware()->actingAs($admin)
            ->getJson(route('admin.stats.band-mode', ['event_id' => $event->id]));

        $response->assertStatus(200);
        $response->assertJsonPath('totalQsos', 0);
        $this->assertEmpty($response->json('bands'));
        $this->assertEmpty($response->json('modes'));
    }

    public function test_operator_stats_returns_correct_counts()
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $profile1 = Profile::create(['user_id' => $admin->id, 'callsign' => 'HB9ADM']);

        $user2 = User::factory()->create(['role' => 'operator']);
        $profile2 = Profile::create(['user_id' => $user2->id, 'callsign' => 'HB9OP']);

        $event = Event::create([
            'slug' => 'test-event',
            'callsign' => 'HB9VC',
            'start_date' => '2025-01-01 00:00:00',
            'end_date' => '2025-01-31 23:59:59',
        ]);

        $log1 = QsoLog::create([
            'profile_id' => $profile1->id,
            'event_id' => $event->id,
            'filename' => 'admin.adi',
            'storage_path' => 'admin.adi',
        ]);

        $log2 = QsoLog::create([
            'profile_id' => $profile2->id,
            'event_id' => $event->id,
            'filename' => 'op.adi',
            'storage_path' => 'op.adi',
        ]);

        Qso::create(['log_id' => $log1->id, 'call' => 'DX1A', 'band' => '20m', 'mode' => 'SSB', 'qso_date' => '2025-01-01 10:00:00']);
        Qso::create(['log_id' => $log2->id, 'call' => 'DX2A', 'band' => '20m', 'mode' => 'SSB', 'qso_date' => '2025-01-01 11:00:00']);
        Qso::create(['log_id' => $log2->id, 'call' => 'DX3A', 'band' => '20m', 'mode' => 'SSB', 'qso_date' => '2025-01-02 10:00:00']);

        $response = $this->withoutMiddleware()->actingAs($admin)
            ->getJson(route('admin.stats.operators', ['event_id' => $event->id]));

        $response->assertStatus(200);
        $response->assertJsonCount(2);

        // Profiles are sorted by count desc
        $this->assertEquals('HB9OP', $response->json('0.callsign'));
        $this->assertEquals(2, $response->json('0.count'));
        $this->assertEquals('HB9ADM', $response->json('1.callsign'));
        $this->assertEquals(1, $response->json('1.count'));
    }

    public function test_activity_stats_returns_hourly_distribution()
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Profile::create(['user_id' => $admin->id, 'callsign' => 'HB9ADM']);

        $event = Event::create([
            'slug' => 'test-event',
            'callsign' => 'HB9VC',
            'start_date' => '2025-01-01 00:00:00',
            'end_date' => '2025-01-31 23:59:59',
        ]);

        $log = QsoLog::create([
            'profile_id' => $admin->profile->id,
            'event_id' => $event->id,
            'filename' => 'test.adi',
            'storage_path' => 'test.adi',
        ]);

        Qso::create(['log_id' => $log->id, 'call' => 'DX1A', 'band' => '20m', 'mode' => 'SSB', 'qso_date' => '2025-01-01 10:00:00']);
        Qso::create(['log_id' => $log->id, 'call' => 'DX2A', 'band' => '20m', 'mode' => 'SSB', 'qso_date' => '2025-01-01 10:30:00']);
        Qso::create(['log_id' => $log->id, 'call' => 'DX3A', 'band' => '20m', 'mode' => 'SSB', 'qso_date' => '2025-01-02 14:00:00']);

        $response = $this->withoutMiddleware()->actingAs($admin)
            ->getJson(route('admin.stats.activity', ['event_id' => $event->id]));

        $response->assertStatus(200);
        // All 24 hours are returned (with zeroes filled in)
        $response->assertJsonCount(24);

        $data = collect($response->json());
        $this->assertEquals(2, $data->firstWhere('hour', '10:00')['count']);
        $this->assertEquals(1, $data->firstWhere('hour', '14:00')['count']);
        $this->assertEquals(0, $data->firstWhere('hour', '00:00')['count']);
    }
}
