<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Services\DiplomaGeneratorService;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;

class DiplomaSimulationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_simulate_diploma(): void
    {
        Storage::fake('uploads');
        Storage::disk('uploads')->put('templates/test_template.pdf', 'dummy content');

        $admin = User::factory()->create(['role' => 'admin']);

        $event = Event::create([
            'slug'             => 'test-event',
            'callsign'         => 'HB9VC',
            'name'             => 'Test Event',
            'start_date'       => '2025-01-01 00:00:00',
            'end_date'         => '2025-12-31 23:59:59',
            'diploma_pdf_path' => 'templates/test_template.pdf',
        ]);

        $this->mock(DiplomaGeneratorService::class, function (MockInterface $mock) use ($event) {
            $mock->shouldReceive('renderPdf')
                ->once()
                ->andReturn('diplomas/test-simulation.pdf');
        });

        // We need the mocked file to exist for streamDownload to work
        Storage::disk('uploads')->put('diplomas/test-simulation.pdf', 'generated pdf content');

        $response = $this->withoutMiddleware(PreventRequestForgery::class)
            ->actingAs($admin)
            ->post("/admin/events/{$event->id}/diploma-simulate");

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $response->assertHeader('Content-Disposition', 'attachment; filename=simulation_test-event.pdf');
        $this->assertEquals('generated pdf content', $response->streamedContent());
    }

    public function test_non_admin_cannot_simulate_diploma(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $event = Event::create([
            'slug'       => 'test-event',
            'callsign'   => 'HB9VC',
            'name'       => 'Test Event',
            'start_date' => '2025-01-01 00:00:00',
            'end_date'   => '2025-12-31 23:59:59',
        ]);

        $response = $this->withoutMiddleware(PreventRequestForgery::class)
            ->actingAs($user)
            ->post("/admin/events/{$event->id}/diploma-simulate");

        $response->assertStatus(403);
    }

    public function test_simulation_fails_if_template_missing(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $event = Event::create([
            'slug'       => 'test-event',
            'callsign'   => 'HB9VC',
            'name'       => 'Test Event',
            'start_date' => '2025-01-01 00:00:00',
            'end_date'   => '2025-12-31 23:59:59',
            'diploma_pdf_path' => 'missing.pdf'
        ]);

        $response = $this->withoutMiddleware(PreventRequestForgery::class)
            ->actingAs($admin)
            ->post("/admin/events/{$event->id}/diploma-simulate");

        $response->assertStatus(404);
    }
}
