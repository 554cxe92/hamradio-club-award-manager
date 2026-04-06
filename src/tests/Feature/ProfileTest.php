<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Profile;
use App\Models\User;
use App\Models\AwardRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_can_update_profile()
    {
        $user = User::factory()->create(['role' => 'operator', 'name' => 'Old Name', 'email' => 'old@example.com', 'must_change_password' => false]);
        Profile::create(['user_id' => $user->id, 'callsign' => 'HB9OLD']);

        $response = $this->withoutMiddleware()->actingAs($user)
            ->patch(route('dashboard.profile.update'), [
                'callsign' => 'HB9NEW',
                'name'     => 'New Name',
                'email'    => 'new@example.com',
            ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'callsign' => 'HB9NEW']);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'New Name', 'email' => 'new@example.com']);
    }

    public function test_callsign_change_migrates_award_records()
    {
        Storage::fake('uploads');

        $user = User::factory()->create(['role' => 'operator', 'must_change_password' => false]);
        Profile::create(['user_id' => $user->id, 'callsign' => 'HB9OLD2']);

        $event = Event::create([
            'slug' => 'test-event-2', 'callsign' => 'HB9VC', 'name' => 'Test', 'story' => 'Test',
            'start_date' => '2025-01-01 00:00:00', 'end_date' => '2025-01-31 23:59:59'
        ]);

        $award = AwardRecord::create([
            'event_id' => $event->id,
            'callsign' => 'HB9OLD2',
            'award_no' => 1,
            'mode'     => 'Mixed',
            'pdf_path' => 'diplomas/old.pdf'
        ]);
        Storage::disk('uploads')->put('diplomas/old.pdf', 'dummy content');

        $response = $this->withoutMiddleware()->actingAs($user)
            ->patch(route('dashboard.profile.update'), [
                'callsign' => 'HB9NEW2',
                'name'     => 'New Name',
                'email'    => 'new2@example.com',
            ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'callsign' => 'HB9NEW2']);
        $this->assertDatabaseHas('award_records', [
            'id' => $award->id,
            'callsign' => 'HB9NEW2',
            'pdf_path' => null
        ]);
        Storage::disk('uploads')->assertMissing('diplomas/old.pdf');
    }

    public function test_operator_can_manually_reset_awards()
    {
        Storage::fake('uploads');
        $user = User::factory()->create(['must_change_password' => false]);
        Profile::create(['user_id' => $user->id, 'callsign' => 'MY-CALL']);

        $event = Event::create([
            'slug' => 'test-event', 'callsign' => 'HB9VC', 'name' => 'Test', 'story' => 'Test',
            'start_date' => '2025-01-01 00:00:00', 'end_date' => '2025-01-31 23:59:59'
        ]);

        AwardRecord::create([
            'event_id' => $event->id,
            'callsign' => 'MY-CALL',
            'award_no' => 1,
            'mode'     => 'Mixed',
            'pdf_path' => 'diplomas/test.pdf'
        ]);
        Storage::disk('uploads')->put('diplomas/test.pdf', 'dummy');

        $response = $this->withoutMiddleware()->actingAs($user)
            ->post(route('dashboard.profile.regenerate'));

        $response->assertRedirect();
        $this->assertDatabaseHas('award_records', ['callsign' => 'MY-CALL', 'pdf_path' => null]);
        Storage::disk('uploads')->assertMissing('diplomas/test.pdf');
    }

    public function test_operator_can_view_profile_page()
    {
        $user = User::factory()->create(['role' => 'operator', 'must_change_password' => false]);
        Profile::create(['user_id' => $user->id, 'callsign' => 'HB9XYZ']);

        $response = $this->actingAs($user)
            ->get(route('dashboard.profile'));

        $response->assertStatus(200);
        $response->assertSee('HB9XYZ');
    }

    public function test_callsign_must_be_unique_on_update()
    {
        $user1 = User::factory()->create(['must_change_password' => false]);
        Profile::create(['user_id' => $user1->id, 'callsign' => 'HB9AAA']);

        $user2 = User::factory()->create(['must_change_password' => false]);
        Profile::create(['user_id' => $user2->id, 'callsign' => 'HB9BBB']);

        $response = $this->withoutMiddleware()->actingAs($user1)
            ->patch(route('dashboard.profile.update'), [
                'callsign' => 'HB9BBB',
            ]);

        $response->assertSessionHasErrors('callsign');
        $this->assertEquals('HB9AAA', $user1->fresh()->profile->callsign);
    }
}
