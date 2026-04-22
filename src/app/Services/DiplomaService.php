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
    private const PHONE_MODES   = ['SSB', 'AM', 'FM'];
    private const CW_MODES      = ['CW'];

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
     * Returns ['eligible' => bool, 'progress' => string].
     *
     * @param array<array{band: string|null, mode: string|null, dxcc?: int, cont?: string}> $qsos
     * @param array $conditions  Decoded diploma_conditions JSON
     * @param array $eventDxccInfo Event's home DXCC info (dxcc, cont)
     */
    public function checkEligibility(array $qsos, array $conditions, array $eventDxccInfo = []): array
    {
        // If we have specific criteria sets for different operator types, use them
        if (isset($conditions['criteria']) && is_array($conditions['criteria'])) {
            return $this->checkEligibilityWithOperatorCriteria($qsos, $conditions, $eventDxccInfo);
        }

        $hasThresholds = !empty($conditions['minQsos'])
            || !empty($conditions['modes'])
            || !empty($conditions['bands']);

        if (!$hasThresholds) {
            return ['eligible' => false, 'progress' => 'No diploma conditions configured.'];
        }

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
            'eligible' => $ok,
            'progress' => count($reasons) > 0 ? implode(' · ', $reasons) : 'No conditions set.',
        ];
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
        $criteria = $conditions['criteria'];

        $qsos = $this->enrichQsos($qsos);

        // Classify operators based on their DXCC/continent
        $operatorType = $this->classifyOperator($qsos, $eventDxccInfo);
        
        // Get the appropriate criteria set for this operator type
        $operatorCriteria = $criteria[$operatorType] ?? $criteria['default'] ?? [];
        
        if (empty($operatorCriteria)) {
            return ['eligible' => false, 'progress' => 'No criteria defined for operator type: ' . $operatorType];
        }
        
        // Apply the criteria for this operator type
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
            'eligible' => $ok,
            'progress' => count($reasons) > 0 ? implode(' · ', $reasons) : 'No conditions set.',
        ];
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
