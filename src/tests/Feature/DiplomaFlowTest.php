<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Profile;
use App\Services\DiplomaGeneratorService;
use App\Services\DiplomaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiplomaFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_diploma_generation_full_flow(): void
    {
        // Create a test event with diploma conditions
        $event = Event::factory()->create([
            'name' => 'Test Event',
            'slug' => 'test-event',
            'diploma_conditions' => [
                'minQsos' => 2,
                'modes' => [
                    'CW' => 1,
                ],
            ],
            'diploma_pdf_path' => 'test_template.pdf',
            'diploma_pdf_mapping' => [
                [
                    'field' => 'callsign',
                    'x' => 100,
                    'y' => 100,
                    'align' => 'C'
                ],
                [
                    'field' => 'award_no',
                    'x' => 100,
                    'y' => 120,
                    'align' => 'C'
                ]
            ]
        ]);

        // Create a test profile
        $profile = Profile::factory()->create([
            'callsign' => 'HB9VC',
        ]);

        // Create test QSOs that meet the criteria
        $qsos = [
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '40m', 'mode' => 'SSB'],
            ['band' => '80m', 'mode' => 'CW'],
        ];

        // Test that the flow works correctly
        $diplomaService = new DiplomaService();
        $result = $diplomaService->checkEligibility($qsos, $event->diploma_conditions);
        
        $this->assertTrue($result['eligible']);
        $this->assertStringContainsString('3/2 QSOs ✓', $result['progress']);
        $this->assertStringContainsString('2/1 CW ✓', $result['progress']);
    }

    public function test_diploma_generation_eligibility_check(): void
    {
        // Create a test event
        $event = Event::factory()->create([
            'name' => 'Test Event',
            'slug' => 'test-event',
            'diploma_conditions' => [
                'minQsos' => 5,
            ],
        ]);

        // Create a test profile
        $profile = Profile::factory()->create([
            'callsign' => 'HB9VC',
        ]);

        // Create test QSOs that don't meet the criteria
        $qsos = [
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '40m', 'mode' => 'SSB'],
        ];

        // Test that eligibility check works correctly
        $diplomaService = new DiplomaService();
        $result = $diplomaService->checkEligibility($qsos, $event->diploma_conditions);
        
        $this->assertFalse($result['eligible']);
        $this->assertStringContainsString('2/5 QSOs', $result['progress']);
    }

    public function test_diploma_mode_classification(): void
    {
        $diplomaService = new DiplomaService();
        
        // Test CW only
        $qsos = [
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '40m', 'mode' => 'CW'],
        ];
        
        $mode = $diplomaService->computeAwardMode($qsos);
        $this->assertEquals('CW', $mode);
        
        // Test Mixed
        $qsos = [
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '40m', 'mode' => 'SSB'],
        ];
        
        $mode = $diplomaService->computeAwardMode($qsos);
        $this->assertEquals('Mixed', $mode);
    }
}