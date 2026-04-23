<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ScheduledTaskLog;
use Illuminate\Http\JsonResponse;

class ScheduleController extends Controller
{
    /**
     * Hardcoded schedule metadata mirrors routes/console.php.
     * Next-run times are approximations; exact scheduling lives in the kernel.
     */
    private function scheduledTasks(): array
    {
        return [
            [
                'command'     => 'dxcc:enrich --limit=500',
                'description' => 'Enrich QSOs with missing DXCC data',
                'frequency'   => 'Daily',
                'next_run'    => now()->addDay()->startOfDay()->toDateTimeString(),
            ],
            [
                'command'     => 'dxcc:update',
                'description' => 'Download latest CTY.dat and rebuild DXCC prefix table',
                'frequency'   => 'Weekly (Mon 03:00 UTC)',
                'next_run'    => $this->nextMonday(),
            ],
        ];
    }

    public function index(): JsonResponse
    {
        $tasks = collect($this->scheduledTasks())->map(function (array $task) {
            $logs = ScheduledTaskLog::where('command', $task['command'])
                ->latest()
                ->limit(5)
                ->get(['id', 'status', 'output', 'started_at', 'finished_at']);

            $last = $logs->first();

            return array_merge($task, [
                'last_status'    => $last?->status,
                'last_run'       => $last?->started_at?->toDateTimeString(),
                'last_output'    => $last?->output,
                'last_duration'  => $last?->durationSeconds(),
                'recent_logs'    => $logs->map(fn ($l) => [
                    'id'          => $l->id,
                    'status'      => $l->status,
                    'output'      => $l->output,
                    'started_at'  => $l->started_at?->toDateTimeString(),
                    'finished_at' => $l->finished_at?->toDateTimeString(),
                    'duration'    => $l->durationSeconds(),
                ]),
            ]);
        });

        return response()->json($tasks);
    }

    private function nextMonday(): string
    {
        $dt = now()->next('Monday')->setTime(3, 0);
        return $dt->toDateTimeString();
    }
}
