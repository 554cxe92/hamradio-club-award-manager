<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ScheduledTask;
use App\Models\ScheduledTaskLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduleController extends Controller
{
    public function index(): JsonResponse
    {
        $tasks = ScheduledTask::orderBy('id')->get()->map(function (ScheduledTask $task) {
            $logs = ScheduledTaskLog::where('command', $task->command)
                ->latest()
                ->limit(5)
                ->get(['id', 'status', 'output', 'started_at', 'finished_at']);

            $last = $logs->first();

            return [
                'id'              => $task->id,
                'command'         => $task->command,
                'description'     => $task->description,
                'frequency'       => $task->frequency,
                'time_of_day'     => $task->time_of_day,
                'weekly_day'      => $task->weekly_day,
                'cron_expression' => $task->cron_expression,
                'enabled'         => $task->enabled,
                'human_frequency' => $task->humanFrequency(),
                'next_run'        => $task->nextRun(),
                'last_status'     => $last?->status,
                'last_run'        => $last?->started_at?->toDateTimeString(),
                'last_output'     => $last?->output,
                'last_duration'   => $last?->durationSeconds(),
                'recent_logs'     => $logs->map(fn ($l) => [
                    'id'          => $l->id,
                    'status'      => $l->status,
                    'output'      => $l->output,
                    'started_at'  => $l->started_at?->toDateTimeString(),
                    'finished_at' => $l->finished_at?->toDateTimeString(),
                    'duration'    => $l->durationSeconds(),
                ]),
            ];
        });

        return response()->json($tasks);
    }

    public function update(Request $request, ScheduledTask $task): JsonResponse
    {
        $data = $request->validate([
            'frequency'       => 'required|in:everyMinute,hourly,daily,weekly,custom',
            'time_of_day'     => 'nullable|regex:/^\d{2}:\d{2}$/',
            'weekly_day'      => 'nullable|integer|min:0|max:6',
            'cron_expression' => 'nullable|string|max:100',
            'enabled'         => 'boolean',
        ]);

        $task->update($data);

        return response()->json([
            'ok'              => true,
            'human_frequency' => $task->fresh()->humanFrequency(),
            'next_run'        => $task->fresh()->nextRun(),
        ]);
    }
}
