<?php

namespace Tests\Unit;

use App\Services\DiplomaService;
use PHPUnit\Framework\TestCase;

class DiplomaServiceTest extends TestCase
{
    private DiplomaService $diplomaService;

    protected function setUp(): void
    {
        $this->diplomaService = new DiplomaService();
    }

    public function test_computeAwardMode_cw_only(): void
    {
        $qsos = [
            ['mode' => 'CW'],
            ['mode' => 'CW'],
            ['mode' => 'CW'],
        ];

        $result = $this->diplomaService->computeAwardMode($qsos);
        $this->assertEquals('CW', $result);
    }

    public function test_computeAwardMode_phone_only(): void
    {
        $qsos = [
            ['mode' => 'SSB'],
            ['mode' => 'AM'],
            ['mode' => 'FM'],
        ];

        $result = $this->diplomaService->computeAwardMode($qsos);
        $this->assertEquals('Phone', $result);
    }

    public function test_computeAwardMode_digital_only(): void
    {
        $qsos = [
            ['mode' => 'FT8'],
            ['mode' => 'PSK31'],
            ['mode' => 'RTTY'],
        ];

        $result = $this->diplomaService->computeAwardMode($qsos);
        $this->assertEquals('Digital', $result);
    }

    public function test_computeAwardMode_mixed(): void
    {
        $qsos = [
            ['mode' => 'CW'],
            ['mode' => 'SSB'],
            ['mode' => 'FT8'],
        ];

        $result = $this->diplomaService->computeAwardMode($qsos);
        $this->assertEquals('Mixed', $result);
    }

    public function test_computeAwardMode_empty_array(): void
    {
        $qsos = [];

        $result = $this->diplomaService->computeAwardMode($qsos);
        $this->assertEquals('Mixed', $result);
    }

    public function test_applyCountingRules_no_rules(): void
    {
        $qsos = [
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '40m', 'mode' => 'SSB'],
        ];

        $result = $this->diplomaService->applyCountingRules($qsos, null);
        $this->assertEquals($qsos, $result);
    }

    public function test_applyCountingRules_max_per_band_mode_limited(): void
    {
        $qsos = [
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '40m', 'mode' => 'SSB'],
            ['band' => '40m', 'mode' => 'SSB'],
        ];

        $rules = ['maxPerBandMode' => 2];

        $result = $this->diplomaService->applyCountingRules($qsos, $rules);
        $this->assertCount(4, $result); // Should keep only 2 per band/mode combination
        $this->assertEquals(['band' => '20m', 'mode' => 'CW'], $result[0]);
        $this->assertEquals(['band' => '20m', 'mode' => 'CW'], $result[1]);
        $this->assertEquals(['band' => '40m', 'mode' => 'SSB'], $result[2]);
        $this->assertEquals(['band' => '40m', 'mode' => 'SSB'], $result[3]);
    }

    public function test_applyCountingRules_max_per_band_mode_no_limit(): void
    {
        $qsos = [
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '40m', 'mode' => 'SSB'],
        ];

        $rules = ['maxPerBandMode' => 0];

        $result = $this->diplomaService->applyCountingRules($qsos, $rules);
        // 0 is falsy — treated the same as null (no cap configured), so all QSOs are returned
        $this->assertCount(2, $result);
    }

    public function test_checkEligibility_min_qso_requirement(): void
    {
        $qsos = [
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '40m', 'mode' => 'SSB'],
        ];

        $conditions = [
            'minQsos' => 3,
        ];

        $result = $this->diplomaService->checkEligibility($qsos, $conditions);
        $this->assertFalse($result['eligible']);
        $this->assertStringContainsString('2/3 QSOs', $result['progress']);
    }

    public function test_checkEligibility_min_qso_requirement_met(): void
    {
        $qsos = [
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '40m', 'mode' => 'SSB'],
            ['band' => '80m', 'mode' => 'CW'],
        ];

        $conditions = [
            'minQsos' => 3,
        ];

        $result = $this->diplomaService->checkEligibility($qsos, $conditions);
        $this->assertTrue($result['eligible']);
        $this->assertStringContainsString('3/3 QSOs ✓', $result['progress']);
    }

    public function test_checkEligibility_mode_requirement(): void
    {
        $qsos = [
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '40m', 'mode' => 'SSB'],
        ];

        $conditions = [
            'modes' => [
                'CW' => 2,
                'SSB' => 1,
            ],
        ];

        $result = $this->diplomaService->checkEligibility($qsos, $conditions);
        $this->assertFalse($result['eligible']);
        $this->assertStringContainsString('1/2 CW', $result['progress']);
    }

    public function test_checkEligibility_mode_requirement_met(): void
    {
        $qsos = [
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '40m', 'mode' => 'CW'],
            ['band' => '80m', 'mode' => 'SSB'],
        ];

        $conditions = [
            'modes' => [
                'CW' => 2,
                'SSB' => 1,
            ],
        ];

        $result = $this->diplomaService->checkEligibility($qsos, $conditions);
        $this->assertTrue($result['eligible']);
        $this->assertStringContainsString('2/2 CW ✓', $result['progress']);
        $this->assertStringContainsString('1/1 SSB ✓', $result['progress']);
    }

    public function test_checkEligibility_band_mode_requirement(): void
    {
        $qsos = [
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '20m', 'mode' => 'SSB'],
        ];

        $conditions = [
            'bands' => [
                '20m' => [
                    'CW' => 2,
                    'SSB' => 1,
                ],
            ],
        ];

        $result = $this->diplomaService->checkEligibility($qsos, $conditions);
        $this->assertFalse($result['eligible']);
        $this->assertStringContainsString('1/2 20m CW', $result['progress']);
        $this->assertStringContainsString('1/1 20m SSB', $result['progress']);
    }

    public function test_checkEligibility_band_mode_requirement_met(): void
    {
        $qsos = [
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '20m', 'mode' => 'SSB'],
        ];

        $conditions = [
            'bands' => [
                '20m' => [
                    'CW' => 2,
                    'SSB' => 1,
                ],
            ],
        ];

        $result = $this->diplomaService->checkEligibility($qsos, $conditions);
        $this->assertTrue($result['eligible']);
        $this->assertStringContainsString('2/2 20m CW ✓', $result['progress']);
        $this->assertStringContainsString('1/1 20m SSB ✓', $result['progress']);
    }

    public function test_checkEligibility_with_counting_rules(): void
    {
        $qsos = [
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '20m', 'mode' => 'CW'],
            ['band' => '40m', 'mode' => 'SSB'],
        ];

        $conditions = [
            'minQsos' => 3,
            'countingRules' => [
                'maxPerBandMode' => 2,
            ],
        ];

        $result = $this->diplomaService->checkEligibility($qsos, $conditions);
        // Input: 3× CW on 20m + 1× SSB on 40m. maxPerBandMode=2 keeps 2× CW + 1× SSB = 3 total.
        // 3 >= minQsos(3) → eligible.
        $this->assertTrue($result['eligible']);
        $this->assertStringContainsString('3/3 QSOs ✓', $result['progress']);
    }

    public function test_checkEligibility_no_conditions(): void
    {
        $qsos = [
            ['band' => '20m', 'mode' => 'CW'],
        ];

        $conditions = [];

        $result = $this->diplomaService->checkEligibility($qsos, $conditions);
        $this->assertFalse($result['eligible']);
        $this->assertStringContainsString('No diploma conditions configured', $result['progress']);
    }

    public function test_checkEligibility_with_operator_criteria(): void
    {
        $qsos = [
            ['band' => '20m', 'mode' => 'CW', 'dxcc' => 201, 'cont' => 'EU'],
        ];

        $conditions = [
            'criteria' => [
                'sameDxccSameContinent' => [
                    'minQsos' => 1,
                ],
                'default' => [
                    'minQsos' => 2,
                ],
            ],
        ];

        $eventDxccInfo = ['dxcc' => 201, 'cont' => 'EU'];

        // Test the public method that handles operator criteria
        $result = $this->diplomaService->checkEligibility($qsos, $conditions, $eventDxccInfo);
        $this->assertTrue($result['eligible']);
    }

    public function test_checkEligibility_with_modal_saved_operator_criteria(): void
    {
        $qsos = [
            ['band' => '20m', 'mode' => 'SSB', 'dxcc' => 230, 'cont' => 'EU'],
        ];

        $conditions = [
            'criteria' => [
                'sameContinentDifferentDxcc' => [
                    'minQsos' => 1,
                    'modes' => [
                        ['mode' => 'SSB', 'min' => 1],
                    ],
                    'bands' => [
                        ['band' => '20m', 'mode' => 'SSB', 'min' => 1],
                    ],
                    'maxPerBandMode' => 1,
                ],
            ],
        ];

        $eventDxccInfo = ['dxcc' => 287, 'cont' => 'EU'];

        $result = $this->diplomaService->checkEligibility($qsos, $conditions, $eventDxccInfo);
        $this->assertTrue($result['eligible']);
        $this->assertStringContainsString('1/1 QSOs', $result['progress']);
        $this->assertStringContainsString('1/1 SSB', $result['progress']);
        $this->assertStringContainsString('1/1 20m SSB', $result['progress']);
    }
}
