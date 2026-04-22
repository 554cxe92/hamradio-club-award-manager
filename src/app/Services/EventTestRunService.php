<?php

namespace App\Services;

use App\Models\AwardRecord;
use App\Models\Event;
use App\Models\Profile;
use App\Models\Qso;
use App\Models\QsoLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class EventTestRunService
{
    private const KNOWN_OPERATOR_TYPES = [
        'sameDxccSameContinent',
        'sameContinentDifferentDxcc',
        'differentContinent',
    ];

    private const BANDS = ['160m', '80m', '40m', '30m', '20m', '17m', '15m', '10m', '6m', '2m'];
    private const MODES = ['CW', 'SSB', 'FT8', 'FT4', 'RTTY', 'FM'];

    /** @var array<string, array<int, string>> */
    private const CALLSIGN_LIBRARY = [
        'EU' => ['DL1AAA', 'F4BBB', 'I1CCC', 'ON4DDD', 'EA7EEE'],
        'NA' => ['W1AAA', 'VE3BBB', 'K4CCC'],
        'AS' => ['JA1AAA', 'BY1BBB', '4X1CCC'],
        'AF' => ['ZS1AAA', '5R8BBB', 'CN8CCC'],
        'SA' => ['PY2AAA', 'LU1BBB', 'CX1CCC'],
        'OC' => ['VK2AAA', 'ZL1BBB', 'YB1CCC'],
    ];

    public function __construct(
        private DiplomaService $diploma,
        private DxccLookupService $dxccLookup,
    ) {}

    public function run(Event $event): array
    {
        if (config('app.mode') === 'PROD') {
            throw new \RuntimeException('Event test runner is only available in TEST mode.');
        }

        $payload = $this->buildDatasetPayload($event, true);
        $conditions = $payload['conditions'];
        $eventDxccInfo = $payload['event_dxcc_info'];
        $scenarios = $payload['scenarios'];

        $persisted = DB::transaction(function () use ($event, $scenarios) {
            $this->purgeEventData($event);
            $profile = $this->ensureSyntheticProfile($event);

            return $this->persistScenarios($event, $profile, $scenarios);
        });

        $datasetPath = $this->writeDataset($event, $conditions, $eventDxccInfo, $scenarios, $persisted['dataset']);
        $report = $this->evaluateScenarios($event, $conditions, $eventDxccInfo, $scenarios);
        $phpunit = $this->runDatasetPhpUnit($datasetPath);

        return [
            'event' => [
                'id' => $event->id,
                'callsign' => $event->callsign,
                'slug' => $event->slug,
            ],
            'dataset' => [
                'generated_at' => now()->toIso8601String(),
                'path' => $datasetPath,
                'qso_count' => $persisted['qso_count'],
                'scenario_count' => count($scenarios),
                'event_dxcc' => $eventDxccInfo,
            ],
            'summary' => $report['summary'],
            'scenarios' => $report['scenarios'],
            'phpunit' => $phpunit,
        ];
    }

    /**
     * Build a non-persisted dataset payload for one event.
     *
     * @return array<string, mixed>
     */
    public function buildDatasetPayload(Event $event, bool $persistResolvedEventDxcc = false): array
    {
        $conditions = $this->normalizeConditionsPayload($event->diploma_conditions ?? []);
        if (!is_array($conditions) || $conditions === []) {
            throw new \RuntimeException('Configure diploma criteria before running the event test dataset.');
        }

        $eventDxccInfo = $this->resolveEventDxccInfo($event, $persistResolvedEventDxcc);
        $scenarios = $this->buildScenarios($event, $conditions, $eventDxccInfo);
        if ($scenarios === []) {
            throw new \RuntimeException('No test scenarios could be generated from the configured diploma criteria.');
        }

        return [
            'event' => [
                'id' => $event->id,
                'callsign' => $event->callsign,
                'slug' => $event->slug,
            ],
            'conditions' => $conditions,
            'event_dxcc_info' => $eventDxccInfo,
            'scenarios' => array_map(fn (array $scenario) => [
                'callsign' => $scenario['callsign'],
                'label' => $scenario['label'],
                'criteria_key' => $scenario['criteria_key'],
                'operator_type' => $scenario['operator_type'],
                'expected_eligible' => $scenario['expected_eligible'],
                'qsos' => $scenario['qsos'],
            ], $scenarios),
        ];
    }

    /**
     * Build an aggregate dataset payload for multiple events without mutating DB data.
     *
     * @param  iterable<int, Event> $events
     * @return array<string, mixed>
     */
    public function buildAggregateDatasetPayload(iterable $events): array
    {
        $aggregate = [
            'generated_at' => now()->toIso8601String(),
            'type' => 'aggregate-event-datasets',
            'event_count' => 0,
            'case_count' => 0,
            'events' => [],
            'cases' => [],
        ];

        foreach ($events as $event) {
            $payload = $this->buildDatasetPayload($event);
            $scenarioCount = count($payload['scenarios']);
            $qsoCount = array_sum(array_map(
                fn (array $scenario) => count($scenario['qsos'] ?? []),
                $payload['scenarios']
            ));

            $aggregate['events'][] = [
                'event' => $payload['event'],
                'scenario_count' => $scenarioCount,
                'qso_count' => $qsoCount,
            ];

            foreach ($payload['scenarios'] as $index => $scenario) {
                $aggregate['cases'][] = [
                    'case_id' => sprintf('event-%d-%02d-%s', $payload['event']['id'], $index + 1, strtolower($scenario['callsign'])),
                    'event' => $payload['event'],
                    'conditions' => $payload['conditions'],
                    'event_dxcc_info' => $payload['event_dxcc_info'],
                    'callsign' => $scenario['callsign'],
                    'label' => $scenario['label'],
                    'criteria_key' => $scenario['criteria_key'],
                    'operator_type' => $scenario['operator_type'],
                    'expected_eligible' => $scenario['expected_eligible'],
                    'qsos' => $scenario['qsos'],
                ];
            }

            $aggregate['event_count']++;
            $aggregate['case_count'] += $scenarioCount;
        }

        return $aggregate;
    }

    public function writeAggregateDataset(array $payload, string $filename = 'all-events-dataset.json'): string
    {
        return $this->writeJsonDataset($filename, $payload);
    }

    private function resolveEventDxccInfo(Event $event, bool $persist = true): array
    {
        $existing = $event->getHomeDxccInfo();
        if ($existing) {
            return $existing;
        }

        $lookup = $this->dxccLookup->lookup($event->callsign);
        if (!$lookup || empty($lookup['dxcc']) || empty($lookup['cont'])) {
            throw new \RuntimeException('The event callsign could not be resolved to a DXCC entity.');
        }

        if ($persist) {
            $event->update([
                'home_dxcc' => $lookup['dxcc'],
                'home_continent' => $lookup['cont'],
            ]);
        }

        return [
            'dxcc' => $lookup['dxcc'],
            'cont' => $lookup['cont'],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildScenarios(Event $event, array $conditions, array $eventDxccInfo): array
    {
        $scenarios = [];
        $usedCallsigns = [];

        if (isset($conditions['criteria']) && is_array($conditions['criteria'])) {
            $criteria = $this->normalizeCriteriaSets($conditions['criteria']);

            foreach (self::KNOWN_OPERATOR_TYPES as $operatorType) {
                if (!isset($criteria[$operatorType]) || !is_array($criteria[$operatorType])) {
                    continue;
                }

                $scenarios[] = $this->buildScenario($event, $criteria[$operatorType], $eventDxccInfo, $operatorType, true, null, $usedCallsigns);
                $scenarios[] = $this->buildScenario($event, $criteria[$operatorType], $eventDxccInfo, $operatorType, false, null, $usedCallsigns);
            }

            if (isset($criteria['default']) && is_array($criteria['default'])) {
                $fallbackType = $this->fallbackOperatorType(array_keys($criteria));
                if ($fallbackType !== null) {
                    $scenarios[] = $this->buildScenario($event, $criteria['default'], $eventDxccInfo, $fallbackType, true, 'default', $usedCallsigns);
                    $scenarios[] = $this->buildScenario($event, $criteria['default'], $eventDxccInfo, $fallbackType, false, 'default', $usedCallsigns);
                }
            }

            return $scenarios;
        }

        $scenarios[] = $this->buildScenario($event, $conditions, $eventDxccInfo, 'sameDxccSameContinent', true, 'general', $usedCallsigns);
        $scenarios[] = $this->buildScenario($event, $conditions, $eventDxccInfo, 'sameDxccSameContinent', false, 'general', $usedCallsigns);

        return $scenarios;
    }

    /**
     * @param  array<string, mixed> $criteria
     * @return array<string, mixed>
     */
    private function normalizeCriteriaSets(array $criteria): array
    {
        if (!isset($criteria['default']) && isset($criteria['general'])) {
            $criteria['default'] = $criteria['general'];
        }

        if (!isset($criteria['sameContinentDifferentDxcc']) && isset($criteria['sameContinent'])) {
            $criteria['sameContinentDifferentDxcc'] = $criteria['sameContinent'];
        }

        if (!isset($criteria['sameDxccSameContinent']) && isset($criteria['sameDxccDifferentContinent'])) {
            $criteria['sameDxccSameContinent'] = $criteria['sameDxccDifferentContinent'];
        }

        foreach ($criteria as $key => $ruleSet) {
            if (is_array($ruleSet)) {
                $criteria[$key] = $this->normalizeRuleSet($ruleSet);
            }
        }

        return $criteria;
    }

    /**
     * @param  array<string, mixed> $conditions
     * @return array<string, mixed>
     */
    private function normalizeConditionsPayload(array $conditions): array
    {
        if (isset($conditions['criteria']) && is_array($conditions['criteria'])) {
            $conditions['criteria'] = $this->normalizeCriteriaSets($conditions['criteria']);
            return $conditions;
        }

        return $this->normalizeRuleSet($conditions);
    }

    /**
     * @param  array<string, mixed> $ruleSet
     * @return array<string, mixed>
     */
    private function normalizeRuleSet(array $ruleSet): array
    {
        $normalized = [
            'minQsos' => (int) ($ruleSet['minQsos'] ?? 0),
            'modes' => $this->normalizeModeRequirements($ruleSet['modes'] ?? []),
            'bands' => $this->normalizeBandRequirements($ruleSet['bands'] ?? []),
        ];

        $maxPerBandMode = $ruleSet['countingRules']['maxPerBandMode'] ?? $ruleSet['maxPerBandMode'] ?? null;
        if ($maxPerBandMode !== null && (int) $maxPerBandMode > 0) {
            $normalized['countingRules'] = ['maxPerBandMode' => (int) $maxPerBandMode];
        }

        return $normalized;
    }

    /**
     * @param  mixed $modes
     * @return array<string, int>
     */
    private function normalizeModeRequirements(mixed $modes): array
    {
        if (!is_array($modes)) {
            return [];
        }

        $normalized = [];
        if (array_is_list($modes)) {
            foreach ($modes as $row) {
                if (!is_array($row) || empty($row['mode'])) {
                    continue;
                }

                $normalized[(string) $row['mode']] = (int) ($row['min'] ?? 0);
            }

            return $normalized;
        }

        foreach ($modes as $mode => $required) {
            $normalized[(string) $mode] = (int) $required;
        }

        return $normalized;
    }

    /**
     * @param  mixed $bands
     * @return array<string, array<string, int>>
     */
    private function normalizeBandRequirements(mixed $bands): array
    {
        if (!is_array($bands)) {
            return [];
        }

        $normalized = [];
        if (array_is_list($bands)) {
            foreach ($bands as $row) {
                if (!is_array($row) || empty($row['band']) || empty($row['mode'])) {
                    continue;
                }

                $band = (string) $row['band'];
                $mode = (string) $row['mode'];
                $normalized[$band][$mode] = (int) ($row['min'] ?? 0);
            }

            return $normalized;
        }

        foreach ($bands as $band => $modes) {
            if (!is_array($modes)) {
                continue;
            }

            foreach ($modes as $mode => $required) {
                $normalized[(string) $band][(string) $mode] = (int) $required;
            }
        }

        return $normalized;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildScenario(
        Event $event,
        array $ruleSet,
        array $eventDxccInfo,
        string $operatorType,
        bool $eligible,
        ?string $criteriaKey = null,
        array &$usedCallsigns = [],
    ): array {
        $criteriaKey ??= $operatorType;
        $callsignInfo = $this->makeScenarioCallsign($event, $eventDxccInfo, $operatorType, $criteriaKey, $eligible, $usedCallsigns);
        $bandModeCap = (int) ($ruleSet['countingRules']['maxPerBandMode'] ?? 0);

        $countedQsos = [];
        $allQsos = [];
        $pairCounts = [];
        $step = 0;

        $append = function (string $band, string $mode, bool $counted = true) use (
            &$allQsos,
            &$countedQsos,
            &$pairCounts,
            &$step,
            $event,
            $callsignInfo,
            $bandModeCap
        ): void {
            $pairKey = $band . '|' . $mode;
            $current = $pairCounts[$pairKey] ?? 0;
            $willCount = $counted && ($bandModeCap === 0 || $current < $bandModeCap);

            $qso = $this->makeQsoRecord($event, $callsignInfo, $band, $mode, $step++);
            $allQsos[] = $qso;

            $pairCounts[$pairKey] = $current + 1;
            if ($willCount) {
                $countedQsos[] = $qso;
            }
        };

        foreach (($ruleSet['bands'] ?? []) as $band => $modes) {
            foreach ($modes as $mode => $required) {
                for ($i = 0; $i < (int) $required; $i++) {
                    $append((string) $band, (string) $mode);
                }
            }
        }

        foreach (($ruleSet['modes'] ?? []) as $mode => $required) {
            $current = count(array_filter($countedQsos, fn (array $qso) => $qso['mode'] === $mode));
            while ($current < (int) $required) {
                [$band, $pickedMode] = $this->pickFillerPair($pairCounts, $ruleSet, (string) $mode);
                $append($band, $pickedMode);
                $current++;
            }
        }

        $minQsos = (int) ($ruleSet['minQsos'] ?? 0);
        while (count($countedQsos) < $minQsos) {
            [$band, $mode] = $this->pickFillerPair($pairCounts, $ruleSet);
            $append($band, $mode);
        }

        if ($allQsos === []) {
            [$band, $mode] = $this->pickFillerPair($pairCounts, $ruleSet);
            $append($band, $mode);
        }

        if (!$eligible) {
            $allQsos = $this->makeScenarioIneligible($allQsos, $ruleSet);
        } else {
            $extraCount = $this->seedNumber($event->id . '|extra|' . $criteriaKey . '|' . $callsignInfo['callsign'], 0, 2);
            for ($i = 0; $i < $extraCount; $i++) {
                [$band, $mode] = $this->pickFillerPair($pairCounts, $ruleSet);
                $append($band, $mode, false);
            }
        }

        return [
            'callsign' => $callsignInfo['callsign'],
            'criteria_key' => $criteriaKey,
            'operator_type' => $operatorType,
            'expected_eligible' => $eligible,
            'label' => sprintf(
                '%s: %s',
                $eligible ? 'Eligible' : 'Ineligible',
                $this->scenarioLabel($criteriaKey, $operatorType)
            ),
            'qsos' => array_values($allQsos),
        ];
    }

    /**
     * @param  array<string, int> $pairCounts
     * @return array{0:string,1:string}
     */
    private function pickFillerPair(array $pairCounts, array $ruleSet, ?string $preferredMode = null): array
    {
        $cap = (int) ($ruleSet['countingRules']['maxPerBandMode'] ?? 0);
        $allowed = $this->allowedPairs($ruleSet);

        if ($preferredMode !== null) {
            usort($allowed, fn (array $a, array $b) => ($b[1] === $preferredMode) <=> ($a[1] === $preferredMode));
        }

        foreach ($allowed as [$band, $mode]) {
            $pairKey = $band . '|' . $mode;
            $count = $pairCounts[$pairKey] ?? 0;
            if ($cap === 0 || $count < $cap) {
                return [$band, $mode];
            }
        }

        return $allowed[0] ?? ['20m', $preferredMode ?: 'SSB'];
    }

    /**
     * @return array<int, array{0:string,1:string}>
     */
    private function allowedPairs(array $ruleSet): array
    {
        $pairs = [];

        foreach (($ruleSet['bands'] ?? []) as $band => $modes) {
            foreach (array_keys($modes) as $mode) {
                $pairs[] = [(string) $band, (string) $mode];
            }
        }

        foreach (array_keys($ruleSet['modes'] ?? []) as $mode) {
            foreach (self::BANDS as $band) {
                $pairs[] = [$band, (string) $mode];
            }
        }

        if ($pairs === []) {
            foreach (self::BANDS as $band) {
                foreach (self::MODES as $mode) {
                    $pairs[] = [$band, $mode];
                }
            }
        }

        $unique = array_values(array_unique(array_map(
            fn (array $pair) => implode('|', $pair),
            $pairs
        )));

        if ($unique === []) {
            return [['20m', 'SSB']];
        }

        return array_map(
            fn (string $pair) => explode('|', $pair, 2),
            $unique
        );
    }

    /**
     * @param  array<int, array<string, mixed>> $qsos
     * @return array<int, array<string, mixed>>
     */
    private function makeScenarioIneligible(array $qsos, array $ruleSet): array
    {
        $qsos = array_values($qsos);

        foreach (($ruleSet['bands'] ?? []) as $band => $modes) {
            foreach ($modes as $mode => $required) {
                if ((int) $required > 0) {
                    return $this->removeFirstMatching(
                        $qsos,
                        fn (array $qso) => $qso['band'] === $band && $qso['mode'] === $mode
                    );
                }
            }
        }

        foreach (($ruleSet['modes'] ?? []) as $mode => $required) {
            if ((int) $required > 0) {
                return $this->removeFirstMatching($qsos, fn (array $qso) => $qso['mode'] === $mode);
            }
        }

        if ((int) ($ruleSet['minQsos'] ?? 0) > 0 && count($qsos) > 0) {
            array_pop($qsos);
            return array_values($qsos);
        }

        return array_slice($qsos, 0, 1);
    }

    /**
     * @param  array<int, array<string, mixed>> $qsos
     * @return array<int, array<string, mixed>>
     */
    private function removeFirstMatching(array $qsos, callable $predicate): array
    {
        foreach ($qsos as $index => $qso) {
            if ($predicate($qso)) {
                unset($qsos[$index]);
                return array_values($qsos);
            }
        }

        if ($qsos !== []) {
            array_pop($qsos);
        }

        return array_values($qsos);
    }

    /**
     * @return array{callsign:string,dxcc:int,country:?string,cont:string,cqz:?int,ituz:?int}
     */
    private function makeScenarioCallsign(
        Event $event,
        array $eventDxccInfo,
        string $operatorType,
        string $criteriaKey,
        bool $eligible,
        array &$usedCallsigns,
    ): array {
        if ($operatorType === 'sameDxccSameContinent') {
            $base = preg_replace('/[^A-Z0-9]/', '', strtoupper($event->callsign)) ?: 'HB9';
            $prefix = substr($base, 0, min(strlen($base), 4));
            $seed = $event->id . '|' . $criteriaKey . '|' . ($eligible ? 'Y' : 'N');

            return $this->reserveMatchingCallsign(
                $usedCallsigns,
                $seed,
                fn (int $attempt) => $attempt === 0
                    ? $prefix . $this->seedSuffix($seed)
                    : $prefix . $this->seedSuffix($seed . '|same|' . $attempt),
                fn (array $lookup) => (int) $lookup['dxcc'] === (int) $eventDxccInfo['dxcc']
                    && (string) $lookup['cont'] === (string) $eventDxccInfo['cont'],
                $event->callsign
            );
        }

        $targetContinent = $operatorType === 'differentContinent'
            ? $this->pickDifferentContinent((string) $eventDxccInfo['cont'])
            : (string) $eventDxccInfo['cont'];

        $seed = $event->id . '|' . $criteriaKey . '|' . ($eligible ? 'Y' : 'N') . '|' . $operatorType;
        [$baseCall, $baseLookup] = $this->pickLibraryCallsign($targetContinent, (int) $eventDxccInfo['dxcc'], $operatorType);
        $prefix = $this->callsignStem($baseCall);

        return $this->reserveMatchingCallsign(
            $usedCallsigns,
            $seed,
            fn (int $attempt) => $attempt === 0
                ? $baseCall
                : $prefix . $this->seedSuffix($seed . '|lib|' . $attempt),
            function (array $lookup) use ($baseLookup): bool {
                return (int) $lookup['dxcc'] === (int) $baseLookup['dxcc']
                    && (string) $lookup['cont'] === (string) $baseLookup['cont'];
            }
        );
    }

    private function pickDifferentContinent(string $eventContinent): string
    {
        foreach (array_keys(self::CALLSIGN_LIBRARY) as $continent) {
            if ($continent !== $eventContinent) {
                return $continent;
            }
        }

        return 'NA';
    }

    /**
     * @return array{0:string,1:array<string,mixed>}
     */
    private function pickLibraryCallsign(string $continent, int $eventDxcc, string $operatorType): array
    {
        $calls = self::CALLSIGN_LIBRARY[$continent] ?? self::CALLSIGN_LIBRARY['NA'];

        foreach ($calls as $call) {
            $lookup = $this->dxccLookup->lookup($call);
            if (!$lookup) {
                continue;
            }

            if ($operatorType === 'differentContinent' && $lookup['cont'] !== $continent) {
                continue;
            }

            if ($operatorType !== 'differentContinent' && (int) $lookup['dxcc'] === $eventDxcc) {
                continue;
            }

            return [$call, $lookup];
        }

        $fallback = $calls[0];
        $lookup = $this->dxccLookup->lookup($fallback);
        if (!$lookup || empty($lookup['dxcc']) || empty($lookup['cont'])) {
            throw new \RuntimeException("DXCC lookup failed for generated callsign {$fallback}.");
        }

        return [$fallback, $lookup];
    }

    /**
     * @param  array<int, string> $usedCallsigns
     * @param  callable(int):string $candidateFactory
     * @param  callable(array<string,mixed>):bool $matcher
     * @return array{callsign:string,dxcc:int,country:?string,cont:string,cqz:?int,ituz:?int}
     */
    private function reserveMatchingCallsign(
        array &$usedCallsigns,
        string $seed,
        callable $candidateFactory,
        callable $matcher,
        ?string $fallbackCall = null,
    ): array {
        for ($attempt = 0; $attempt < 12; $attempt++) {
            $candidate = strtoupper((string) $candidateFactory($attempt));
            if (in_array($candidate, $usedCallsigns, true)) {
                continue;
            }

            $lookup = $this->dxccLookup->lookup($candidate);
            if (!$lookup || empty($lookup['dxcc']) || empty($lookup['cont']) || !$matcher($lookup)) {
                continue;
            }

            $usedCallsigns[] = $candidate;

            return [
                'callsign' => $candidate,
                'dxcc' => (int) $lookup['dxcc'],
                'country' => $lookup['country'] ?? null,
                'cont' => (string) $lookup['cont'],
                'cqz' => $lookup['cqz'] ?? null,
                'ituz' => $lookup['ituz'] ?? null,
            ];
        }

        if ($fallbackCall !== null) {
            $fallback = strtoupper($fallbackCall);
            if (!in_array($fallback, $usedCallsigns, true)) {
                $lookup = $this->dxccLookup->lookup($fallback);
                if ($lookup && !empty($lookup['dxcc']) && !empty($lookup['cont']) && $matcher($lookup)) {
                    $usedCallsigns[] = $fallback;

                    return [
                        'callsign' => $fallback,
                        'dxcc' => (int) $lookup['dxcc'],
                        'country' => $lookup['country'] ?? null,
                        'cont' => (string) $lookup['cont'],
                        'cqz' => $lookup['cqz'] ?? null,
                        'ituz' => $lookup['ituz'] ?? null,
                    ];
                }
            }
        }

        throw new \RuntimeException("Unable to reserve a unique generated callsign for seed {$seed}.");
    }

    private function callsignStem(string $callsign): string
    {
        $sanitized = preg_replace('/[^A-Z0-9]/', '', strtoupper($callsign)) ?: 'TEST';

        if (preg_match('/^[A-Z]{1,2}\d{1,2}/', $sanitized, $matches)) {
            return $matches[0];
        }

        return substr($sanitized, 0, min(strlen($sanitized), 4));
    }

    /**
     * @return array<string, mixed>
     */
    private function makeQsoRecord(Event $event, array $callsignInfo, string $band, string $mode, int $step): array
    {
        $start = $event->start_date instanceof Carbon
            ? $event->start_date->copy()
            : Carbon::parse($event->start_date);
        $end = $event->end_date instanceof Carbon
            ? $event->end_date->copy()
            : Carbon::parse($event->end_date);

        $maxMinutes = max(1, (int) $start->diffInMinutes($end));
        $offset = min($maxMinutes - 1, $step * 17);
        $qsoDate = $start->copy()->addMinutes(max(0, $offset));

        return [
            'call' => $callsignInfo['callsign'],
            'band' => strtolower($band),
            'mode' => strtoupper($mode),
            'qso_date' => $qsoDate->format('Y-m-d H:i:s'),
            'dxcc' => $callsignInfo['dxcc'],
            'country' => $callsignInfo['country'],
            'cont' => $callsignInfo['cont'],
            'cqz' => $callsignInfo['cqz'],
            'ituz' => $callsignInfo['ituz'],
            'rst_sent' => $this->defaultRstForMode($mode),
            'rst_rcvd' => $this->defaultRstForMode($mode),
        ];
    }

    private function defaultRstForMode(string $mode): string
    {
        return strtoupper($mode) === 'CW' ? '599' : '59';
    }

    private function purgeEventData(Event $event): void
    {
        Storage::disk('uploads')->deleteDirectory("test-runs/event-{$event->id}");

        $logIds = QsoLog::where('event_id', $event->id)->pluck('id');
        if ($logIds->isNotEmpty()) {
            Qso::whereIn('log_id', $logIds)->delete();
            QsoLog::whereIn('id', $logIds)->delete();
        }

        AwardRecord::where('event_id', $event->id)->delete();
    }

    private function ensureSyntheticProfile(Event $event): Profile
    {
        $email = "event-test-{$event->id}@local.test";
        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => "Event Test Runner {$event->id}",
                'password' => Hash::make(Str::random(40)),
                'role' => 'operator',
                'must_change_password' => false,
            ]
        );

        return Profile::firstOrCreate(
            ['user_id' => $user->id],
            ['callsign' => 'TESTRUN' . $event->id]
        );
    }

    /**
     * @param  array<int, array<string, mixed>> $scenarios
     * @return array{qso_count:int,dataset:array<int, array<string, mixed>>}
     */
    private function persistScenarios(Event $event, Profile $profile, array $scenarios): array
    {
        $dir = "test-runs/event-{$event->id}";
        Storage::disk('uploads')->makeDirectory($dir);

        $filename = sprintf('event-%d-test-run.adi', $event->id);
        $storagePath = $dir . '/' . $filename;
        $allQsos = [];
        $dataset = [];
        $qsoCount = 0;

        foreach ($scenarios as $scenario) {
            foreach ($scenario['qsos'] as $qso) {
                $allQsos[] = $qso;
            }

            $dataset[] = [
                'callsign' => $scenario['callsign'],
                'label' => $scenario['label'],
                'criteria_key' => $scenario['criteria_key'],
                'operator_type' => $scenario['operator_type'],
                'expected_eligible' => $scenario['expected_eligible'],
                'qso_count' => count($scenario['qsos']),
            ];
        }

        Storage::disk('uploads')->put($storagePath, $this->buildAdif($allQsos, $event->callsign, $profile->callsign));

        $log = QsoLog::create([
            'profile_id' => $profile->id,
            'event_id' => $event->id,
            'filename' => $filename,
            'storage_path' => $storagePath,
            'uploaded_at' => now(),
        ]);

        foreach ($allQsos as $qso) {
            Qso::create([
                'log_id' => $log->id,
                'call' => $qso['call'],
                'band' => $qso['band'],
                'mode' => $qso['mode'],
                'qso_date' => $qso['qso_date'],
                'dxcc' => $qso['dxcc'],
                'country' => $qso['country'],
                'cont' => $qso['cont'],
                'cqz' => $qso['cqz'],
                'ituz' => $qso['ituz'],
                'rst_sent' => $qso['rst_sent'],
                'rst_rcvd' => $qso['rst_rcvd'],
            ]);
            $qsoCount++;
        }

        return ['qso_count' => $qsoCount, 'dataset' => $dataset];
    }

    /**
     * @param  array<int, array<string, mixed>> $qsos
     */
    private function buildAdif(array $qsos, string $stationCallsign, string $operatorCallsign): string
    {
        $content = "<ADIF_VER:5>3.1.4\n<EOH>\n";

        foreach ($qsos as $qso) {
            $date = Carbon::parse($qso['qso_date']);
            $call = $qso['call'];
            $band = strtoupper($qso['band']);
            $mode = strtoupper($qso['mode']);
            $time = $date->format('His');

            $content .= "<CALL:" . strlen($call) . ">{$call}"
                . "<QSO_DATE:8>" . $date->format('Ymd')
                . "<TIME_ON:" . strlen($time) . ">{$time}"
                . "<BAND:" . strlen($band) . ">{$band}"
                . "<MODE:" . strlen($mode) . ">{$mode}"
                . "<STATION_CALLSIGN:" . strlen($stationCallsign) . ">{$stationCallsign}"
                . "<OPERATOR:" . strlen($operatorCallsign) . ">{$operatorCallsign}"
                . "<RST_SENT:" . strlen($qso['rst_sent']) . ">{$qso['rst_sent']}"
                . "<RST_RCVD:" . strlen($qso['rst_rcvd']) . ">{$qso['rst_rcvd']}"
                . "<EOR>\n";
        }

        return $content;
    }

    /**
     * @param  array<int, array<string, mixed>> $scenarios
     * @param  array<int, array<string, mixed>> $persistedScenarios
     */
    private function writeDataset(
        Event $event,
        array $conditions,
        array $eventDxccInfo,
        array $scenarios,
        array $persistedScenarios,
    ): string {
        return $this->writeJsonDataset("event-{$event->id}-dataset.json", [
            'event' => [
                'id' => $event->id,
                'callsign' => $event->callsign,
                'slug' => $event->slug,
            ],
            'conditions' => $conditions,
            'event_dxcc_info' => $eventDxccInfo,
            'persisted_scenarios' => $persistedScenarios,
            'scenarios' => array_map(fn (array $scenario) => [
                'callsign' => $scenario['callsign'],
                'label' => $scenario['label'],
                'criteria_key' => $scenario['criteria_key'],
                'operator_type' => $scenario['operator_type'],
                'expected_eligible' => $scenario['expected_eligible'],
                'qsos' => $scenario['qsos'],
            ], $scenarios),
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>> $scenarios
     * @return array{summary:array<string, int>, scenarios:array<int, array<string, mixed>>}
     */
    private function evaluateScenarios(Event $event, array $conditions, array $eventDxccInfo, array $scenarios): array
    {
        $report = [];
        $expectedEligible = 0;
        $expectedIneligible = 0;
        $matched = 0;

        foreach ($scenarios as $scenario) {
            $result = $this->diploma->checkEligibility($scenario['qsos'], $conditions, $eventDxccInfo);
            $ok = $result['eligible'] === $scenario['expected_eligible'];

            $report[] = [
                'callsign' => $scenario['callsign'],
                'label' => $scenario['label'],
                'criteria_key' => $scenario['criteria_key'],
                'operator_type' => $scenario['operator_type'],
                'expected_eligible' => $scenario['expected_eligible'],
                'actual_eligible' => $result['eligible'],
                'status' => $ok ? 'passed' : 'failed',
                'qso_count' => count($scenario['qsos']),
                'progress' => $result['progress'],
                'event_search_url' => route('search', [
                    'callsign' => $scenario['callsign'],
                    'event_id' => $event->id,
                ]),
            ];

            if ($scenario['expected_eligible']) {
                $expectedEligible++;
            } else {
                $expectedIneligible++;
            }

            if ($ok) {
                $matched++;
            }
        }

        return [
            'summary' => [
                'total' => count($report),
                'expected_eligible' => $expectedEligible,
                'expected_ineligible' => $expectedIneligible,
                'matched' => $matched,
                'mismatched' => count($report) - $matched,
            ],
            'scenarios' => $report,
        ];
    }

    /**
     * @return array{ok:bool,exit_code:int|null,summary:string,output:string}
     */
    private function runDatasetPhpUnit(string $datasetPath): array
    {
        $phpCli = $this->findPhpCli();
        $process = new Process([
            $phpCli,
            base_path('artisan'),
            'test',
            '--filter=GeneratedDiplomaDatasetTest',
        ], base_path(), [
            'HAMRADIO_TEST_DATASET' => $datasetPath,
        ]);
        $process->setTimeout(120);

        try {
            $process->run();
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'exit_code' => null,
                'summary' => 'PHPUnit process could not be started.',
                'output' => $e->getMessage(),
            ];
        }

        $output = trim($process->getOutput() . "\n" . $process->getErrorOutput());
        $summary = 'No PHPUnit summary detected.';
        if (preg_match('/^\s*Tests:\s+.+$/m', $output, $matches)) {
            $summary = trim($matches[0]);
        }

        return [
            'ok' => $process->isSuccessful(),
            'exit_code' => $process->getExitCode(),
            'summary' => $summary,
            'output' => $output,
        ];
    }

    private function findPhpCli(): string
    {
        foreach (['/usr/local/bin/php', '/usr/bin/php', PHP_BINARY] as $candidate) {
            if (is_string($candidate) && $candidate !== '' && is_executable($candidate) && !str_contains(basename($candidate), 'fpm')) {
                return $candidate;
            }
        }

        return PHP_BINARY;
    }

    private function fallbackOperatorType(array $configuredTypes): ?string
    {
        foreach (self::KNOWN_OPERATOR_TYPES as $type) {
            if (!in_array($type, $configuredTypes, true)) {
                return $type;
            }
        }

        return null;
    }

    private function scenarioLabel(string $criteriaKey, string $operatorType): string
    {
        return match ($criteriaKey) {
            'sameDxccSameContinent' => 'same DXCC / same continent',
            'sameContinentDifferentDxcc' => 'same continent / different DXCC',
            'differentContinent' => 'different continent',
            'default' => 'default fallback (' . $operatorType . ')',
            default => 'general criteria',
        };
    }

    private function seedSuffix(string $seed): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $letters = '';

        for ($i = 0; $i < 3; $i++) {
            $letters .= $alphabet[$this->seedNumber($seed . '|' . $i, 0, strlen($alphabet) - 1)];
        }

        return (string) $this->seedNumber($seed . '|n', 1, 9) . $letters;
    }

    private function seedNumber(string $seed, int $min, int $max): int
    {
        $range = max(1, $max - $min + 1);
        return $min + (hexdec(substr(sha1($seed), 0, 8)) % $range);
    }

    /**
     * @param  array<string, mixed> $payload
     */
    private function writeJsonDataset(string $filename, array $payload): string
    {
        $dir = storage_path('app/test-runs');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $path = $dir . '/' . ltrim($filename, '/');
        file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $path;
    }
}
