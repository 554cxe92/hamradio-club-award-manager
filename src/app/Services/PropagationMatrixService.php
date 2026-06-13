<?php

namespace App\Services;

class PropagationMatrixService
{
    const BANDS = ['160m', '80m', '60m', '40m', '30m', '20m', '17m', '15m', '12m', '10m'];

    const CONTINENTS = [
        'EU' => 'Europe',
        'NA' => 'N. America',
        'SA' => 'S. America',
        'AF' => 'Africa',
        'AS' => 'Asia',
        'OC' => 'Oceania',
    ];

    // Maps individual bands to HamQSL band group labels
    const BAND_GROUPS = [
        '160m' => '80m-40m',
        '80m'  => '80m-40m',
        '60m'  => '80m-40m',
        '40m'  => '80m-40m',
        '30m'  => '30m-20m',
        '20m'  => '30m-20m',
        '17m'  => '17m-15m',
        '15m'  => '17m-15m',
        '12m'  => '12m-10m',
        '10m'  => '12m-10m',
    ];

    // Path modifiers: score delta for each band × continent (assumes mid-latitude EU station; adjust for other regions)
    // Reflects path distance, propagation mode, and typical opening characteristics
    const PATH_MODIFIERS = [
        '160m' => ['EU' =>  2, 'NA' => -3, 'SA' => -3, 'AF' => -2, 'AS' => -3, 'OC' => -4],
        '80m'  => ['EU' =>  1, 'NA' => -2, 'SA' => -2, 'AF' => -1, 'AS' => -2, 'OC' => -3],
        '60m'  => ['EU' =>  1, 'NA' => -2, 'SA' => -2, 'AF' => -1, 'AS' => -2, 'OC' => -3],
        '40m'  => ['EU' =>  0, 'NA' => -1, 'SA' => -1, 'AF' =>  0, 'AS' => -1, 'OC' => -2],
        '30m'  => ['EU' => -1, 'NA' =>  0, 'SA' =>  0, 'AF' =>  1, 'AS' =>  0, 'OC' => -1],
        '20m'  => ['EU' => -1, 'NA' =>  1, 'SA' =>  1, 'AF' =>  1, 'AS' =>  1, 'OC' =>  1],
        '17m'  => ['EU' => -1, 'NA' =>  1, 'SA' =>  1, 'AF' =>  0, 'AS' =>  1, 'OC' =>  1],
        '15m'  => ['EU' => -2, 'NA' =>  1, 'SA' =>  1, 'AF' =>  0, 'AS' =>  0, 'OC' =>  0],
        '12m'  => ['EU' => -2, 'NA' =>  0, 'SA' =>  0, 'AF' =>  0, 'AS' =>  0, 'OC' => -1],
        '10m'  => ['EU' => -2, 'NA' =>  0, 'SA' =>  0, 'AF' =>  0, 'AS' => -1, 'OC' => -1],
    ];

    public function build(array $solar): array
    {
        $isDay      = $this->isDay();
        $timeKey    = $isDay ? 'day' : 'night';
        $conditions = $solar['conditions'][$timeKey] ?? [];

        $matrix = [];

        foreach (self::BANDS as $band) {
            $group     = self::BAND_GROUPS[$band];
            $hamqslLabel = $conditions[$group] ?? 'Poor';
            $baseScore = match ($hamqslLabel) {
                'Good'  => 3,
                'Fair'  => 2,
                default => 1,
            };

            foreach (array_keys(self::CONTINENTS) as $continent) {
                $score = $baseScore
                    + self::PATH_MODIFIERS[$band][$continent]
                    + $this->sfiAdjustment($band, $solar['sfi'])
                    + $this->kindexPenalty($continent, $solar['kindex']);

                $score = max(0, min(4, $score));

                $matrix[$band][$continent] = [
                    'score' => $score,
                    'label' => $this->scoreToLabel($score),
                    'class' => $this->scoreToClass($score),
                ];
            }
        }

        return $matrix;
    }

    public function isDay(): bool
    {
        ['lat' => $lat, 'lon' => $lon] = $this->gridsquareToLatLon(
            config('club.gridsquare', 'JJ00aa')
        );

        $now  = time();
        $info = date_sun_info($now, $lat, $lon);

        return $now >= $info['sunrise'] && $now <= $info['sunset'];
    }

    private function gridsquareToLatLon(string $grid): array
    {
        $g   = strtoupper($grid);
        $lon = (ord($g[0]) - ord('A')) * 20 - 180;
        $lat = (ord($g[1]) - ord('A')) * 10 - 90;

        if (strlen($g) >= 4) {
            $lon += (int) $g[2] * 2;
            $lat += (int) $g[3];
        }

        if (strlen($g) >= 6) {
            $lon += (ord($g[4]) - ord('A')) * (2 / 24) + (1 / 24);
            $lat += (ord($g[5]) - ord('A')) * (1 / 24) + (0.5 / 24);
        } else {
            $lon += 1.0;
            $lat += 0.5;
        }

        return ['lat' => $lat, 'lon' => $lon];
    }

    private function sfiAdjustment(string $band, int $sfi): int
    {
        return match ($band) {
            '10m' => match (true) {
                $sfi >= 160 =>  2,
                $sfi >= 130 =>  1,
                $sfi < 80   => -2,
                $sfi < 100  => -1,
                default     =>  0,
            },
            '12m' => match (true) {
                $sfi >= 150 =>  1,
                $sfi < 90   => -1,
                default     =>  0,
            },
            '15m' => match (true) {
                $sfi < 80   => -1,
                default     =>  0,
            },
            default => 0,
        };
    }

    private function kindexPenalty(string $continent, int $kindex): int
    {
        // NA paths from Europe cross the North Atlantic polar region
        return match ($continent) {
            'NA' => match (true) {
                $kindex >= 5 => -2,
                $kindex >= 4 => -1,
                default      =>  0,
            },
            'EU' => match (true) {
                $kindex >= 5 => -1,
                default      =>  0,
            },
            default => 0,
        };
    }

    private function scoreToLabel(int $score): string
    {
        return match ($score) {
            4       => 'Excellent',
            3       => 'Good',
            2       => 'Fair',
            1       => 'Poor',
            default => 'Closed',
        };
    }

    private function scoreToClass(int $score): string
    {
        return match ($score) {
            4       => 'bg-blue-100 text-blue-800',
            3       => 'bg-green-100 text-green-800',
            2       => 'bg-yellow-100 text-yellow-800',
            1       => 'bg-orange-100 text-orange-700',
            default => 'bg-gray-100 text-gray-400',
        };
    }
}
