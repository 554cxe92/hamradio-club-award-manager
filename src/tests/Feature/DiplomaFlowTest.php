<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Services\DiplomaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiplomaFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_diploma_generation_full_flow(): void
    {
        $event = Event::create([
            'slug'               => 'test-event',
            'callsign'           => 'HB9VC',
            'name'               => 'Test Event',
            'start_date'         => '2025-01-01 00:00:00',
            'end_date'           => '2025-12-31 23:59:59',
            'diploma_conditions' => [
                'minQsos' => 2,
                'modes'   => ['CW' => 1],
            ],
            'diploma_pdf_path'    => 'test_template.pdf',
            'diploma_pdf_mapping' => [
                ['field' => 'callsign', 'x' => 100, 'y' => 100, 'align' => 'C'],
                ['field' => 'award_no', 'x' => 100, 'y' => 120, 'align' => 'C'],
            ],
        ]);

        $qsos = [
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '40m', 'mode' => 'SSB'],
            ['band' => '80m', 'mode' => 'CW'],
        ];

        $diplomaService = new DiplomaService();
        $result = $diplomaService->checkEligibility($qsos, $event->diploma_conditions);

        $this->assertTrue($result['eligible']);
        $this->assertStringContainsString('3/2 QSOs ✓', $result['progress']);
        $this->assertStringContainsString('2/1 CW ✓', $result['progress']);
    }

    public function test_diploma_generation_eligibility_check(): void
    {
        $event = Event::create([
            'slug'               => 'test-event',
            'callsign'           => 'HB9VC',
            'name'               => 'Test Event',
            'start_date'         => '2025-01-01 00:00:00',
            'end_date'           => '2025-12-31 23:59:59',
            'diploma_conditions' => ['minQsos' => 5],
        ]);

        $qsos = [
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '40m', 'mode' => 'SSB'],
        ];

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