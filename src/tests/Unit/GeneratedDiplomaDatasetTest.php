<?php

namespace Tests\Unit;

use App\Services\DiplomaService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GeneratedDiplomaDatasetTest extends TestCase
{
    /**
     * @return array<string, array{0: array<string, mixed>|null}>
     */
    public static function datasetProvider(): array
    {
        $path = getenv('HAMRADIO_TEST_DATASET');
        if (!$path || !is_file($path)) {
            return [
                'missing-dataset' => [null],
            ];
        }

        $payload = json_decode((string) file_get_contents($path), true);
        if (!is_array($payload)) {
            return [
                'missing-dataset' => [null],
            ];
        }

        $cases = [];
        if (isset($payload['cases']) && is_array($payload['cases'])) {
            foreach ($payload['cases'] as $case) {
                if (!is_array($case)) {
                    continue;
                }

                $key = $case['case_id']
                    ?? (($case['event']['callsign'] ?? 'event') . ':' . ($case['callsign'] ?? ('scenario-' . count($cases))));
                $cases[$key] = [$case];
            }
        } else {
            foreach (($payload['scenarios'] ?? []) as $scenario) {
                if (!is_array($scenario)) {
                    continue;
                }

                $case = [
                    'case_id' => ($payload['event']['callsign'] ?? 'event') . ':' . ($scenario['callsign'] ?? ('scenario-' . count($cases))),
                    'event' => $payload['event'] ?? [],
                    'conditions' => $payload['conditions'] ?? [],
                    'event_dxcc_info' => $payload['event_dxcc_info'] ?? [],
                    'callsign' => $scenario['callsign'] ?? null,
                    'label' => $scenario['label'] ?? null,
                    'criteria_key' => $scenario['criteria_key'] ?? null,
                    'operator_type' => $scenario['operator_type'] ?? null,
                    'expected_eligible' => $scenario['expected_eligible'] ?? false,
                    'qsos' => $scenario['qsos'] ?? [],
                ];
                $cases[$case['case_id']] = [$case];
            }
        }

        return $cases !== [] ? $cases : [
            'missing-dataset' => [null],
        ];
    }

    /**
     * @param  array<string, mixed>|null $case
     */
    #[DataProvider('datasetProvider')]
    public function test_generated_scenario_matches_expected_eligibility(?array $case): void
    {
        if ($case === null) {
            $this->markTestSkipped('No generated event dataset is active for this run.');
        }

        $result = app(DiplomaService::class)->checkEligibility(
            $case['qsos'] ?? [],
            $case['conditions'] ?? [],
            $case['event_dxcc_info'] ?? []
        );

        $this->assertSame(
            $case['expected_eligible'],
            $result['eligible'],
            sprintf(
                'Scenario %s for event %s did not match expected eligibility. Progress: %s',
                $case['callsign'] ?? 'unknown',
                $case['event']['callsign'] ?? 'unknown',
                $result['progress'] ?? ''
            )
        );
    }
}
