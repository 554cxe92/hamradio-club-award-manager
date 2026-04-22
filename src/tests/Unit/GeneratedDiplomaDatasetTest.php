<?php

namespace Tests\Unit;

use App\Services\DiplomaService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GeneratedDiplomaDatasetTest extends TestCase
{
    /**
     * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
     */
    public static function datasetProvider(): array
    {
        $path = getenv('HAMRADIO_TEST_DATASET');
        if (!$path || !is_file($path)) {
            return [
                'missing-dataset' => [null, null],
            ];
        }

        $payload = json_decode((string) file_get_contents($path), true);
        if (!is_array($payload)) {
            return [
                'missing-dataset' => [null, null],
            ];
        }

        $cases = [];
        foreach (($payload['scenarios'] ?? []) as $scenario) {
            if (!is_array($scenario)) {
                continue;
            }

            $cases[$scenario['callsign'] ?? ('scenario-' . count($cases))] = [$payload, $scenario];
        }

        return $cases !== [] ? $cases : [
            'missing-dataset' => [null, null],
        ];
    }

    /**
     * @param  array<string, mixed>|null $payload
     * @param  array<string, mixed>|null $scenario
     */
    #[DataProvider('datasetProvider')]
    public function test_generated_scenario_matches_expected_eligibility(?array $payload, ?array $scenario): void
    {
        if ($payload === null || $scenario === null) {
            $this->markTestSkipped('No generated event dataset is active for this run.');
        }

        $result = app(DiplomaService::class)->checkEligibility(
            $scenario['qsos'] ?? [],
            $payload['conditions'] ?? [],
            $payload['event_dxcc_info'] ?? []
        );

        $this->assertSame(
            $scenario['expected_eligible'],
            $result['eligible'],
            sprintf(
                'Scenario %s did not match expected eligibility. Progress: %s',
                $scenario['callsign'] ?? 'unknown',
                $result['progress'] ?? ''
            )
        );
    }
}
