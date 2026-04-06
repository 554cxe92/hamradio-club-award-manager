<?php

namespace Database\Seeders;

use App\Models\Event;
use Illuminate\Database\Seeder;

class EventSeeder extends Seeder
{
    public function run(): void
    {
        Event::firstOrCreate(
            ['slug' => 'hb9vc-2025'],
            [
                'callsign'          => 'HB9VC',
                'name'              => 'HB9VC 2025 Special Event',
                'story'             => "Welcome to the HB9VC 2025 special event activation!\n\nThis activation celebrates our radio club's anniversary. Work us on as many bands and modes as possible to qualify for the commemorative diploma.",
                'start_date'        => '2025-01-01 00:00:00',
                'end_date'          => '2025-12-31 23:59:59',
                'diploma_conditions' => [
                    'minQsos' => 10,
                    'modes'   => ['CW' => 2, 'FT8' => 5],
                    'bands'   => ['20m' => ['SSB' => 3], '40m' => ['FT8' => 2]],
                ],
            ]
        );
    }
}
