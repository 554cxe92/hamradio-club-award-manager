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

    public function test_complex_diploma_criteria_for_home_continent_operators(): void
    {
        $event = Event::create([
            'slug'               => 'hb50test-event',
            'callsign'           => 'HB50TEST',
            'name'               => 'HB50TEST Event',
            'start_date'         => '2025-01-01 00:00:00',
            'end_date'           => '2025-12-31 23:59:59',
            'diploma_conditions' => [
                'criteria' => [
                    'sameDxccSameContinent' => [
                        'minQsos' => 10,
                        'bands' => [
                            '40m' => [
                                'CW' => 1,
                            ],
                            '17m' => [
                                'CW' => 1,
                            ],
                            '80m' => [
                                'SSB' => 2,
                            ],
                            '20m' => [
                                'SSB' => 2,
                            ],
                        ],
                    ],
                    'default' => [
                        'minQsos' => 3,
                    ],
                ],
            ],
        ]);

        // QSO data that meets home continent criteria (12 QSOs, with specific band/mode requirements)
        // This dataset includes multiple operators from EU (some meeting criteria, some not) and non-EU operators
        $qsos = [
            // EU operator meeting criteria (12 QSOs total)
            // 4 QSOs on 40m (1 CW, 3 SSB) - meets 1 CW requirement
            ['band' => '40m', 'mode' => 'CW', 'call' => 'G4XYZ', 'dxcc' => 287, 'cont' => 'EU', 'qso_date' => '2025-01-01 1200'],
            ['band' => '40m', 'mode' => 'SSB', 'call' => 'G4XYZ', 'dxcc' => 287, 'cont' => 'EU', 'qso_date' => '2025-01-01 1300'],
            ['band' => '40m', 'mode' => 'SSB', 'call' => 'G4XYZ', 'dxcc' => 287, 'cont' => 'EU', 'qso_date' => '2025-01-01 1400'],
            ['band' => '40m', 'mode' => 'SSB', 'call' => 'G4XYZ', 'dxcc' => 287, 'cont' => 'EU', 'qso_date' => '2025-01-01 1500'],
            
            // 2 QSOs on 17m (1 CW, 1 SSB) - meets 1 CW requirement
            ['band' => '17m', 'mode' => 'CW', 'call' => 'G4XYZ', 'dxcc' => 287, 'cont' => 'EU', 'qso_date' => '2025-01-02 1200'],
            ['band' => '17m', 'mode' => 'SSB', 'call' => 'G4XYZ', 'dxcc' => 287, 'cont' => 'EU', 'qso_date' => '2025-01-02 1300'],
            
            // 4 QSOs on 80m (2 SSB, 2 CW) - meets 2 SSB requirement
            ['band' => '80m', 'mode' => 'SSB', 'call' => 'G4XYZ', 'dxcc' => 287, 'cont' => 'EU', 'qso_date' => '2025-01-03 1200'],
            ['band' => '80m', 'mode' => 'SSB', 'call' => 'G4XYZ', 'dxcc' => 287, 'cont' => 'EU', 'qso_date' => '2025-01-03 1300'],
            ['band' => '80m', 'mode' => 'CW', 'call' => 'G4XYZ', 'dxcc' => 287, 'cont' => 'EU', 'qso_date' => '2025-01-03 1400'],
            ['band' => '80m', 'mode' => 'CW', 'call' => 'G4XYZ', 'dxcc' => 287, 'cont' => 'EU', 'qso_date' => '2025-01-03 1500'],
            
            // 2 QSOs on 20m (2 SSB) - meets 2 SSB requirement
            ['band' => '20m', 'mode' => 'SSB', 'call' => 'G4XYZ', 'dxcc' => 287, 'cont' => 'EU', 'qso_date' => '2025-01-04 1200'],
            ['band' => '20m', 'mode' => 'SSB', 'call' => 'G4XYZ', 'dxcc' => 287, 'cont' => 'EU', 'qso_date' => '2025-01-04 1300'],
            
            // Non-EU operator (should not be considered for home continent criteria)
            ['band' => '20m', 'mode' => 'CW', 'call' => 'W1ABC', 'dxcc' => 230, 'cont' => 'NA', 'qso_date' => '2025-01-05 1200'],
            ['band' => '40m', 'mode' => 'SSB', 'call' => 'W1ABC', 'dxcc' => 230, 'cont' => 'NA', 'qso_date' => '2025-01-05 1300'],
            ['band' => '80m', 'mode' => 'FM', 'call' => 'W1ABC', 'dxcc' => 230, 'cont' => 'NA', 'qso_date' => '2025-01-05 1400'],
            
            // Canary Islands QSO (should be classified as AF)
            ['band' => '20m', 'mode' => 'CW', 'call' => 'EA8ABC', 'dxcc' => 29, 'cont' => 'AF', 'qso_date' => '2025-01-06 1200'],
            
            // Special contest callsigns for Canary Islands (ED8, EE8, EF8, AM8, AN8, AO8)
            ['band' => '40m', 'mode' => 'SSB', 'call' => 'ED8ABC', 'dxcc' => 29, 'cont' => 'AF', 'qso_date' => '2025-01-07 1200'],
            ['band' => '20m', 'mode' => 'CW', 'call' => 'EE8DEF', 'dxcc' => 29, 'cont' => 'AF', 'qso_date' => '2025-01-07 1300'],
            ['band' => '80m', 'mode' => 'FM', 'call' => 'EF8GHI', 'dxcc' => 29, 'cont' => 'AF', 'qso_date' => '2025-01-07 1400'],
            ['band' => '17m', 'mode' => 'SSB', 'call' => 'AM8JKL', 'dxcc' => 29, 'cont' => 'AF', 'qso_date' => '2025-01-07 1500'],
            ['band' => '40m', 'mode' => 'CW', 'call' => 'AN8MNO', 'dxcc' => 29, 'cont' => 'AF', 'qso_date' => '2025-01-07 1600'],
            ['band' => '20m', 'mode' => 'SSB', 'call' => 'AO8PQR', 'dxcc' => 29, 'cont' => 'AF', 'qso_date' => '2025-01-07 1700'],
        ];

        $diplomaService = new DiplomaService();
        // Test with operator info for home continent (e.g., Switzerland - EU)
        $eventDxccInfo = ['dxcc' => 287, 'cont' => 'EU'];
        $result = $diplomaService->checkEligibility($qsos, $event->diploma_conditions, $eventDxccInfo);

        $this->assertTrue($result['eligible']);
        // The actual output includes all criteria, not just the count
        // The full output is: "19/10 QSOs ✓ · 1/1 40m CW ✓ · 1/1 17m CW ✓ · 2/2 80m SSB ✓ · 2/2 20m SSB ✓"
        $this->assertStringContainsString('19/10 QSOs ✓', $result['progress']);
        $this->assertStringContainsString('1/1 40m CW ✓', $result['progress']);
        $this->assertStringContainsString('1/1 17m CW ✓', $result['progress']);
        $this->assertStringContainsString('2/2 80m SSB ✓', $result['progress']);
        $this->assertStringContainsString('2/2 20m SSB ✓', $result['progress']);
    }

    public function test_complex_diploma_criteria_for_dx_operators(): void
    {
        $event = Event::create([
            'slug'               => 'hb50test-event',
            'callsign'           => 'HB50TEST',
            'name'               => 'HB50TEST Event',
            'start_date'         => '2025-01-01 00:00:00',
            'end_date'           => '2025-12-31 23:59:59',
            'diploma_conditions' => [
                'criteria' => [
                    'sameDxccSameContinent' => [
                        'minQsos' => 10,
                        'bands' => [
                            '40m' => [
                                'CW' => 1,
                            ],
                            '17m' => [
                                'CW' => 1,
                            ],
                            '80m' => [
                                'SSB' => 2,
                            ],
                            '20m' => [
                                'SSB' => 2,
                            ],
                        ],
                    ],
                    'default' => [
                        'minQsos' => 3,
                    ],
                ],
            ],
        ]);

        // QSO data that meets DX operator criteria (3 QSOs in any band/mode)
        $qsos = [
            ['band' => '20m', 'mode' => 'CW', 'call' => 'W1ABC', 'dxcc' => 230, 'cont' => 'NA', 'qso_date' => '2025-01-01 1200'],
            ['band' => '40m', 'mode' => 'SSB', 'call' => 'W1ABC', 'dxcc' => 230, 'cont' => 'NA', 'qso_date' => '2025-01-01 1300'],
            ['band' => '80m', 'mode' => 'FM', 'call' => 'W1ABC', 'dxcc' => 230, 'cont' => 'NA', 'qso_date' => '2025-01-01 1400'],
        ];

        $diplomaService = new DiplomaService();
        // Test with operator info for DX (e.g., US - NA)
        $eventDxccInfo = ['dxcc' => 287, 'cont' => 'EU'];
        $result = $diplomaService->checkEligibility($qsos, $event->diploma_conditions, $eventDxccInfo);

        $this->assertTrue($result['eligible']);
        $this->assertStringContainsString('3/3 QSOs ✓', $result['progress']);
    }
}