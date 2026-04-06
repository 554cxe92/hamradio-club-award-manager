<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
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
