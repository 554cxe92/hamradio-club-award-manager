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

/**
 * PHP port of src/lib/diploma.ts
 *
 * Handles diploma eligibility checking and award mode classification.
 */
class DiplomaService
{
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
     * @param array<array{band: string|null, mode: string|null}> $qsos
     * @param array $conditions  Decoded diploma_conditions JSON
     */
    public function checkEligibility(array $qsos, array $conditions): array
    {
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
}
