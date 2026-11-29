<?php

use App\Models\ScheduledTask;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule) {
        try {
            foreach (ScheduledTask::where('enabled', true)->get() as $task) {
                $item = $schedule->command($task->command);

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
    })
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'admin'            => \App\Http\Middleware\EnsureAdmin::class,
            'password.changed' => \App\Http\Middleware\EnsurePasswordChanged::class,
            'detect.device'    => \App\Http\Middleware\DetectDevice::class,
        ]);

        $middleware->web(append: \App\Http\Middleware\SetLocale::class);

        // Security headers (CSP, X-Frame-Options, nosniff, …) on every response
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // Redirect unauthenticated users to our login route (not the default 'login')
        $middleware->redirectGuestsTo(fn() => route('auth.login'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
