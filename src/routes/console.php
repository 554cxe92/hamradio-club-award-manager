<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ── Scheduled tasks ───────────────────────────────────────────────────────────
// Triggered by: php artisan schedule:run  (add once to Plesk Scheduled Tasks)
// Cron line:    * * * * * php /path/to/artisan schedule:run >> /dev/null 2>&1

Schedule::command('dxcc:enrich --limit=500')
    ->daily()
    ->withoutOverlapping()
    ->runInBackground();

// Rebuild the static DXCC prefix table from the latest Big CTY.dat (AD1C).
// DXCC entity changes happen only a few times per year; weekly is more than sufficient.
Schedule::command('dxcc:update')
    ->weeklyOn(1, '03:00')   // every Monday at 03:00 UTC
    ->withoutOverlapping()
    ->runInBackground()
    ->onFailure(fn () => Log::error('Scheduled dxcc:update failed'));
