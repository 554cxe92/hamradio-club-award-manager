<?php

/**
 * HAM Radio Club Award Manager
 * Copyright (C) 2026 Christian Ioiart (HB9HWY)
 *
 * This program is free software: you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License as published by the Free
 * Software Foundation, either version 3 of the License, or (at your option)
 * any later version. See the LICENSE file in the project root for details.
 */

namespace App\Services;

use App\Models\Qso;

/**
 * PHP port of src/lib/diploma.ts
 *
 * Handles diploma eligibility checking and award mode classification.
 */
class DiplomaService
{
    public function __construct(private ?DxccLookupService $dxccLookup = null) {}
    private const PHONE_MODES   = ['SSB', 'LSB', 'USB', 'AM', 'FM'];
    private const CW_MODES      = ['CW'];
    private const BEACON_MODES  = ['WSPR']; // beacon-only, no two-way QSO

    /**
     * Classify the worked modes into a single award mode label.
     *   CW only        → "CW"
     *   SSB/AM/FM only → "Phone"
     *   anything else  → "Digital"
     *   multiple cats  → "Mixed"
     *
     * @param array<array{mode: string|null}> $qsos
     */
    public function computeAwardMode(array $qsos): string
    {
        $modes = array_unique(array_filter(array_column($qsos, 'mode')));

        $hasCW      = (bool) array_intersect($modes, self::CW_MODES);
        $hasPhone   = (bool) array_intersect($modes, self::PHONE_MODES);
        $hasDigital = (bool) array_filter($modes, fn($m) =>
            !in_array($m, self::CW_MODES, true) && !in_array($m, self::PHONE_MODES, true)
        );

        $categories = count(array_filter([$hasCW, $hasPhone, $hasDigital]));

        if ($categories > 1) return 'Mixed';
        if ($hasCW)          return 'CW';
        if ($hasPhone)       return 'Phone';
        if ($hasDigital)     return 'Digital';
        return 'Mixed';
    }

    /**
     * Apply countingRules.maxPerBandMode — keep only the first N QSOs per (band, mode) pair.
     *
     * @param array<array{band: string|null, mode: string|null}> $qsos
     * @param array|null $rules
     * @return array
     */
    public function applyCountingRules(array $qsos, ?array $rules): array
    {
        $max = $rules['maxPerBandMode'] ?? null;
        if (!$max) {
            return $qsos;
        }

        $seen    = [];
        $counted = [];
        foreach ($qsos as $q) {
            $key        = ($q['band'] ?? '') . '|' . ($q['mode'] ?? '');
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            if ($seen[$key] <= $max) {
                $counted[] = $q;
            }
        }
        return $counted;
    }

    /**
     * Check diploma eligibility.
     * Returns ['eligible' => bool, 'progress' => string, 'operator_type' => string].
     *
     * @param array<array{band: string|null, mode: string|null, dxcc?: int, cont?: string}> $qsos
     * @param array $conditions  Decoded diploma_conditions JSON
     * @param array $eventDxccInfo Event's home DXCC info (dxcc, cont)
     */
    public function checkEligibility(array $qsos, array $conditions, array $eventDxccInfo = []): array
    {
        $conditions = $this->normalizeConditionsPayload($conditions);

        // If we have specific criteria sets for different operator types, use them
        if (isset($conditions['criteria']) && is_array($conditions['criteria'])) {
            return $this->checkEligibilityWithOperatorCriteria($qsos, $conditions, $eventDxccInfo);
        }

        $hasThresholds = !empty($conditions['minQsos'])
            || !empty($conditions['modes'])
            || !empty($conditions['bands']);

        if (!$hasThresholds) {
            return ['eligible' => false, 'progress' => 'No diploma conditions configured.', 'operator_type' => 'default', 'counted' => count($qsos), 'max_per_band_mode' => 0];
        }

        $maxPerBandMode = (int) ($conditions['countingRules']['maxPerBandMode'] ?? 0);
        $counted = $this->applyCountingRules($qsos, $conditions['countingRules'] ?? null);

        $reasons = [];
        $ok      = true;

        // Minimum total QSOs
        if (!empty($conditions['minQsos'])) {
            $min   = $conditions['minQsos'];
            $count = count($counted);
            if ($count < $min) {
                $ok        = false;
                $reasons[] = "{$count}/{$min} QSOs";
            } else {
                $reasons[] = "{$count}/{$min} QSOs ✓";
            }
        }

        // Per-mode minimums
        if (!empty($conditions['modes'])) {
            foreach ($conditions['modes'] as $mode => $required) {
                $count = count(array_filter($counted, fn($q) => $q['mode'] === $mode));
                if ($count < $required) {
                    $ok        = false;
                    $reasons[] = "{$count}/{$required} {$mode}";
                } else {
                    $reasons[] = "{$count}/{$required} {$mode} ✓";
                }
            }
        }

        // Per-band-per-mode minimums
        if (!empty($conditions['bands'])) {
            foreach ($conditions['bands'] as $band => $modes) {
                foreach ($modes as $mode => $required) {
                    $count = count(array_filter(
                        $counted,
                        fn($q) => $q['band'] === $band && $q['mode'] === $mode
                    ));
                    if ($count < $required) {
                        $ok        = false;
                        $reasons[] = "{$count}/{$required} {$band} {$mode}";
                    } else {
                        $reasons[] = "{$count}/{$required} {$band} {$mode} ✓";
                    }
                }
            }
        }

        return [
            'eligible'          => $ok,
            'progress'          => count($reasons) > 0 ? implode(' · ', $reasons) : 'No conditions set.',
            'operator_type'     => 'default',
            'counted'           => count($counted),
            'max_per_band_mode' => $maxPerBandMode,
        ];
    }

    /**
     * Filter a QSO array to only those belonging to a specific mode category.
     * 'Mixed' returns all QSOs unchanged.
     *
     * @param  array<array{mode: string|null}> $qsos
     * @return array<array{mode: string|null}>
     */
    public function filterQsosByMode(array $qsos, string $mode): array
    {
        return match ($mode) {
            'CW'      => array_values(array_filter($qsos, fn($q) => in_array($q['mode'] ?? '', self::CW_MODES, true))),
            'Phone'   => array_values(array_filter($qsos, fn($q) => in_array($q['mode'] ?? '', self::PHONE_MODES, true))),
            'Digital' => array_values(array_filter($qsos, fn($q) =>
                ($q['mode'] ?? '') !== '' &&
                !in_array($q['mode'], self::CW_MODES, true) &&
                !in_array($q['mode'], self::PHONE_MODES, true) &&
                !in_array($q['mode'], self::BEACON_MODES, true)
            )),
            default   => array_values(array_filter($qsos, fn($q) => // 'Mixed' → all except beacons
                !in_array($q['mode'] ?? '', self::BEACON_MODES, true)
            )),
        };
    }

    /**
     * Return the list of mode categories for which the given QSO set is eligible
     * for a diploma, applying these rules:
     *
     *  - Each of CW / Phone / Digital is checked independently.
     *  - If ALL THREE individually qualify → return [CW, Phone, Digital] with no Mixed
     *    (the operator already has full per-mode coverage; Mixed would be redundant).
     *  - If FEWER THAN THREE individually qualify → return the qualifying modes plus
     *    Mixed when the combined QSO set satisfies the criteria and spans ≥2 categories
     *    (Mixed lets the operator combine modes that don't each reach the threshold alone).
     *
     * @param  array<array{mode: string|null}> $qsos
     * @return list<string>  e.g. ['CW', 'Phone', 'Mixed']
     */
    public function eligibleModes(array $qsos, array $conditions, array $eventDxccInfo = []): array
    {
        $perMode                    = [];
        $workedCats                 = 0;
        $unqualifiedWorkedCats      = 0;

        foreach (['CW', 'Phone', 'Digital'] as $cat) {
            $filtered = $this->filterQsosByMode($qsos, $cat);
            if (empty($filtered)) {
                continue; // category not worked at all
            }
            $workedCats++;
            if ($this->checkEligibility($filtered, $conditions, $eventDxccInfo)['eligible']) {
                $perMode[] = $cat;
            } else {
                $unqualifiedWorkedCats++;
            }
        }

        // All three individually qualify → no Mixed (operator has full per-mode coverage)
        if (count($perMode) === 3) {
            return $perMode;
        }

        $eligible = $perMode;

        // Mixed is only meaningful when at least one worked category falls short of the
        // threshold on its own — combining modes lets the operator pool those QSOs.
        // If every worked category already qualifies independently, Mixed adds nothing.
        if ($unqualifiedWorkedCats > 0
            && $workedCats > 1
            && $this->checkEligibility($qsos, $conditions, $eventDxccInfo)['eligible']
        ) {
            $eligible[] = 'Mixed';
        }

        return $eligible;
    }

    /**
     * Classify a callsign's operator type relative to the event's home DXCC/continent.
     * Requires DxccLookupService to be injected; returns 'default' if lookup unavailable.
     */
    public function classifyCallsign(string $callsign, array $eventDxccInfo): string
    {
        if (empty($eventDxccInfo) || !$this->dxccLookup) {
            return 'default';
        }
        $data = $this->dxccLookup->lookup($callsign);
        if (!$data) {
            return 'default';
        }
        return $this->classifyOperator(
            [['dxcc' => $data['dxcc'], 'cont' => $data['cont']]],
            $eventDxccInfo
        );
    }

    /**
     * Return the minimum QSOs required for a given operator type and conditions.
     */
    public function getApplicableMinQsos(string $operatorType, array $conditions): int
    {
        $conditions = $this->normalizeConditionsPayload($conditions);
        if (isset($conditions['criteria']) && is_array($conditions['criteria'])) {
            $criteria        = $this->normalizeCriteriaSets($conditions['criteria']);
            $operatorCriteria = $criteria[$operatorType] ?? $criteria['default'] ?? [];
            if (empty($operatorCriteria)) {
                // Fall back to top-level general conditions
                $operatorCriteria = $this->normalizeRuleSet($conditions);
            }
            return $operatorCriteria['minQsos'] ?? 0;
        }
        return $conditions['minQsos'] ?? 0;
    }

    /**
     * Check eligibility with operator-specific criteria
     * 
     * @param array<array{band: string|null, mode: string|null, dxcc?: int, cont?: string}> $qsos
     * @param array $conditions  Decoded diploma_conditions JSON with criteria sets
     * @param array $eventDxccInfo Event's home DXCC info (dxcc, cont)
     */
    private function checkEligibilityWithOperatorCriteria(array $qsos, array $conditions, array $eventDxccInfo = []): array
    {
        $criteria = $this->normalizeCriteriaSets($conditions['criteria']);

        $qsos = $this->enrichQsos($qsos);

        // Classify operators based on their DXCC/continent
        $operatorType = $this->classifyOperator($qsos, $eventDxccInfo);
        
        // Get the appropriate criteria set for this operator type
        $operatorCriteria = $criteria[$operatorType] ?? $criteria['default'] ?? null;

        if ($operatorCriteria === null) {
            // Fall back to the top-level general conditions (min_qsos / minQsos)
            $operatorCriteria = $this->normalizeRuleSet($conditions);
            $operatorType     = 'default';
        }

        if (empty($operatorCriteria) || ($operatorCriteria['minQsos'] === 0 && empty($operatorCriteria['modes']) && empty($operatorCriteria['bands']))) {
            return ['eligible' => false, 'progress' => 'No criteria defined for operator type: ' . $operatorType, 'operator_type' => $operatorType, 'counted' => count($qsos), 'max_per_band_mode' => 0];
        }

        // Apply the criteria for this operator type
        $maxPerBandMode = (int) ($operatorCriteria['countingRules']['maxPerBandMode'] ?? 0);
        $counted = $this->applyCountingRules($qsos, $operatorCriteria['countingRules'] ?? null);
        
        $reasons = [];
        $ok      = true;
        
        // Minimum total QSOs
        if (!empty($operatorCriteria['minQsos'])) {
            $min   = $operatorCriteria['minQsos'];
            $count = count($counted);
            if ($count < $min) {
                $ok        = false;
                $reasons[] = "{$count}/{$min} QSOs";
            } else {
                $reasons[] = "{$count}/{$min} QSOs ✓";
            }
        }

        // Per-mode minimums
        if (!empty($operatorCriteria['modes'])) {
            foreach ($operatorCriteria['modes'] as $mode => $required) {
                $count = count(array_filter($counted, fn($q) => $q['mode'] === $mode));
                if ($count < $required) {
                    $ok        = false;
                    $reasons[] = "{$count}/{$required} {$mode}";
                } else {
                    $reasons[] = "{$count}/{$required} {$mode} ✓";
                }
            }
        }

        // Per-band-per-mode minimums
        if (!empty($operatorCriteria['bands'])) {
            foreach ($operatorCriteria['bands'] as $band => $modes) {
                foreach ($modes as $mode => $required) {
                    $count = count(array_filter(
                        $counted,
                        fn($q) => $q['band'] === $band && $q['mode'] === $mode
                    ));
                    if ($count < $required) {
                        $ok        = false;
                        $reasons[] = "{$count}/{$required} {$band} {$mode}";
                    } else {
                        $reasons[] = "{$count}/{$required} {$band} {$mode} ✓";
                    }
                }
            }
        }

        return [
            'eligible'          => $ok,
            'progress'          => count($reasons) > 0 ? implode(' · ', $reasons) : 'No conditions set.',
            'operator_type'     => $operatorType,
            'counted'           => count($counted),
            'max_per_band_mode' => $maxPerBandMode,
        ];
    }

    /**
     * Normalize legacy admin keys to the backend criteria keys used at runtime.
     *
     * Legacy keys:
     * - general                        -> default
     * - sameContinent                  -> sameContinentDifferentDxcc
     * - sameDxccDifferentContinent     -> sameDxccSameContinent
     *
     * @param array<string, mixed> $criteria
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
            'minQsos' => (int) ($ruleSet['minQsos'] ?? $ruleSet['min_qsos'] ?? 0),
            'modes'   => $this->normalizeModeRequirements($ruleSet['modes'] ?? []),
            'bands'   => $this->normalizeBandRequirements($ruleSet['bands'] ?? []),
        ];

        $maxPerBandMode = $ruleSet['countingRules']['maxPerBandMode'] ?? $ruleSet['maxPerBandMode'] ?? $ruleSet['max_per_band_mode'] ?? null;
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
     * Fill missing dxcc/cont fields on each QSO using DxccLookupService.
     * QSOs that already have both fields are left unchanged.
     */
    private function enrichQsos(array $qsos): array
    {
        if (!$this->dxccLookup) {
            return $qsos;
        }

        foreach ($qsos as &$qso) {
            if (empty($qso['dxcc']) || empty($qso['cont'])) {
                $call = $qso['call'] ?? null;
                if ($call) {
                    $data = $this->dxccLookup->lookup((string) $call);
                    if ($data) {
                        $qso['dxcc'] = $data['dxcc'];
                        $qso['cont'] = $data['cont'];
                    }
                }
            }
        }
        unset($qso);

        return $qsos;
    }

    /**
     * Classify operator based on their DXCC/continent relative to event
     *
     * @param array<array{band: string|null, mode: string|null, dxcc?: int, cont?: string}> $qsos
     * @param array $eventDxccInfo Event's home DXCC info (dxcc, cont)
     * @return string
     */
    private function classifyOperator(array $qsos, array $eventDxccInfo): string
    {
        // If no DXCC info available, default to same continent
        if (empty($eventDxccInfo)) {
            return 'sameContinent';
        }
        
        $eventDxcc = $eventDxccInfo['dxcc'] ?? null;
        $eventCont = $eventDxccInfo['cont'] ?? null;
        
        // If no QSOs or no DXCC info in QSOs, default to same continent
        if (empty($qsos)) {
            return 'sameContinent';
        }
        
        // Get the first QSO to determine operator's DXCC/continent
        $firstQso = $qsos[0];
        $operatorDxcc = $firstQso['dxcc'] ?? null;
        $operatorCont = $firstQso['cont'] ?? null;
        
        // If operator has no DXCC info, default to same continent
        if (!$operatorDxcc || !$operatorCont) {
            return 'sameContinent';
        }
        
        // Same DXCC and same continent
        if ($operatorDxcc === $eventDxcc && $operatorCont === $eventCont) {
            return 'sameDxccSameContinent';
        }
        
        // Same continent, different DXCC
        if ($operatorCont === $eventCont && $operatorDxcc !== $eventDxcc) {
            return 'sameContinentDifferentDxcc';
        }
        
        // Different continent
        if ($operatorCont !== $eventCont) {
            return 'differentContinent';
        }
        
        // Default to same continent
        return 'sameContinent';
    }
}
