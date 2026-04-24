<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Scheduled tasks are registered via withSchedule() in bootstrap/app.php
// so they are available in both CLI and web (Artisan::call) contexts.
