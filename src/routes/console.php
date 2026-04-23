<?php

use App\Models\ScheduledTask;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ── Scheduled tasks ───────────────────────────────────────────────────────────
// Triggered by: php artisan schedule:run  (add once to Plesk Scheduled Tasks)
// Cron line:    * * * * * php /path/to/artisan schedule:run >> /dev/null 2>&1
//
// Task definitions are stored in the scheduled_tasks table and editable via
// the admin UI (Admin → Scheduled Tasks). Changes take effect on the next
// schedule:run invocation — no redeploy needed.

try {
    foreach (ScheduledTask::where('enabled', true)->get() as $task) {
        $item = Schedule::command($task->command);

        match ($task->frequency) {
            'everyMinute' => $item->everyMinute(),
            'hourly'      => $item->hourly(),
            'weekly'      => $item->weeklyOn($task->weekly_day ?? 1, $task->time_of_day ?? '00:00'),
            'custom'      => $item->cron($task->cron_expression),
            default       => $item->dailyAt($task->time_of_day ?? '00:00'),
        };

        if ($task->without_overlapping) $item->withoutOverlapping();
        if ($task->run_in_background)   $item->runInBackground();
    }
} catch (\Throwable $e) {
    \Illuminate\Support\Facades\Log::error('Failed to load scheduled tasks from DB', [
        'error' => $e->getMessage(),
    ]);
}
