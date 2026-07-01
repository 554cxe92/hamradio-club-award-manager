<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Profile;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\SwlEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogbookViewTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdminWithQso(): array
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Profile::create(['user_id' => $admin->id, 'callsign' => 'HB9ADM']);

        $event = Event::create([
            'slug'       => 'test-event',
            'callsign'   => 'HB9VC',
            'start_date' => '2025-01-01 00:00:00',
            'end_date'   => '2025-01-31 23:59:59',
        ]);

        $log = QsoLog::create([
            'profile_id'   => $admin->profile->id,
            'event_id'     => $event->id,
            'filename'     => 'test.adi',
            'storage_path' => 'test.adi',
        ]);

        $qso = Qso::create([
            'log_id'   => $log->id,
            'call'     => 'HB9ABC',
            'band'     => '20m',
            'mode'     => 'SSB',
            'qso_date' => '2025-01-15 12:00:00',
        ]);

        $swl = SwlEntry::create([
            'qso_id'   => $qso->id,
            'swl_call' => 'HB9SWL',
            'rst_rcvd' => '59',
        ]);

        return [$admin, $qso, $swl];
    }

    public function test_qso_view_nests_swl_entries_under_qso(): void
    {
        [$admin, $qso, $swl] = $this->makeAdminWithQso();

        $response = $this->actingAs($admin)
            ->getJson(route('dashboard.activity.logbook.index', ['view' => 'qso']));

        $response->assertOk();
        $response->assertJsonPath('data.0.call', 'HB9ABC');
        $response->assertJsonPath('data.0.swl_entries.0.swl_call', 'HB9SWL');
    }

    public function test_swl_view_returns_swl_entries_with_linked_qso(): void
    {
        [$admin, $qso, $swl] = $this->makeAdminWithQso();

        $response = $this->actingAs($admin)
            ->getJson(route('dashboard.activity.logbook.index', ['view' => 'swl']));

        $response->assertOk();
        $response->assertJsonPath('data.0.swl_call', 'HB9SWL');
        $response->assertJsonPath('data.0.qso.call', 'HB9ABC');
    }

    public function test_swl_view_call_filter_matches_either_swl_or_qso_call(): void
    {
        [$admin, $qso, $swl] = $this->makeAdminWithQso();

        $response = $this->actingAs($admin)
            ->getJson(route('dashboard.activity.logbook.index', ['view' => 'swl', 'call' => 'HB9ABC']));

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.swl_call', 'HB9SWL');
    }
}
