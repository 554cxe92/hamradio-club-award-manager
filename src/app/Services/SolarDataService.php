<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class SolarDataService
{
    const CACHE_KEY = 'solar_data';
    const CACHE_TTL = 1800; // 30 minutes

    public function getData(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, fn () => $this->fetch());
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private function fetch(): array
    {
        try {
            $response = Http::timeout(10)->get('https://www.hamqsl.com/solarxml.php');

            if (! $response->ok()) {
                return $this->emptyData();
            }

            $xml = simplexml_load_string($response->body());

            if (! $xml) {
                return $this->emptyData();
            }

            $solar = $xml->solardata;

            $conditions = ['day' => [], 'night' => []];
            foreach ($solar->calculatedconditions->band as $band) {
                $name                        = (string) $band['name'];
                $time                        = (string) $band['time'];
                $conditions[$time][$name]    = (string) $band;
            }

            $vhf = [];
            if (isset($solar->calculatedvhfconditions)) {
                foreach ($solar->calculatedvhfconditions->phenomenon as $p) {
                    $key        = (string) $p['name'] . ' (' . (string) $p['location'] . ')';
                    $vhf[$key]  = (string) $p;
                }
            }

            return [
                'sfi'        => (int)   $solar->solarflux,
                'aindex'     => (int)   $solar->aindex,
                'kindex'     => (int)   $solar->kindex,
                'xray'       => (string) $solar->xray,
                'sunspots'   => (int)   $solar->sunspots,
                'solar_wind' => (float) $solar->solarwind,
                'mag_field'  => (float) $solar->magneticfield,
                'conditions' => $conditions,
                'vhf'        => $vhf,
                'updated'    => (string) $solar->updated,
                'error'      => false,
            ];
        } catch (\Throwable) {
            return $this->emptyData();
        }
    }

    private function emptyData(): array
    {
        return [
            'sfi' => 0, 'aindex' => 0, 'kindex' => 0, 'xray' => 'N/A',
            'sunspots' => 0, 'solar_wind' => 0.0, 'mag_field' => 0.0,
            'conditions' => ['day' => [], 'night' => []], 'vhf' => [],
            'updated' => 'Unavailable', 'error' => true,
        ];
    }
}
