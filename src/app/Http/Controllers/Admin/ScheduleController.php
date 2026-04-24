<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ScheduledTask;
use App\Models\ScheduledTaskLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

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
                'enabled'              => $task->enabled,
                'without_overlapping'  => $task->without_overlapping,
                'run_in_background'    => $task->run_in_background,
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

    public function commands(): JsonResponse
    {
        $excluded = [
            '_complete', 'completion', 'help', 'list', 'docs', 'serve',
            'tinker', 'pail', 'test', 'db', 'invoke-serialized-closure',
        ];
        $excludedNamespaces = ['make', 'sail', 'stub', 'vendor', 'install', 'lang'];

        $grouped = collect(Artisan::all())
            ->filter(function ($command, string $name) use ($excluded, $excludedNamespaces) {
                if (in_array($name, $excluded, true)) {
                    return false;
                }
                $namespace = str_contains($name, ':') ? explode(':', $name)[0] : null;
                if ($namespace && in_array($namespace, $excludedNamespaces, true)) {
                    return false;
                }
                return true;
            })
            ->mapWithKeys(fn ($cmd, string $name) => [$name => $cmd->getDescription()])
            ->sortKeys()
            ->groupBy(fn ($desc, string $name) => str_contains($name, ':') ? explode(':', $name)[0] : '_general');

        $result = $grouped->map(fn ($cmds, string $group) => [
            'group'    => $group === '_general' ? 'General' : ucfirst($group),
            'commands' => $cmds->map(fn ($desc, string $name) => [
                'name'        => $name,
                'description' => $desc,
            ])->values(),
        ])->values();

        return response()->json($result);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'command'         => 'required|string|max:255|unique:scheduled_tasks,command',
            'description'     => 'required|string|max:255',
            'frequency'       => 'required|in:everyMinute,hourly,daily,weekly,custom',
            'time_of_day'     => 'nullable|regex:/^\d{2}:\d{2}$/',
            'weekly_day'      => 'nullable|integer|min:0|max:6',
            'cron_expression' => 'nullable|string|max:100',
            'enabled'             => 'boolean',
            'without_overlapping' => 'boolean',
            'run_in_background'   => 'boolean',
        ]);

        $task = ScheduledTask::create($data);

        return response()->json([
            'id'              => $task->id,
            'command'         => $task->command,
            'description'     => $task->description,
            'frequency'       => $task->frequency,
            'time_of_day'     => $task->time_of_day,
            'weekly_day'      => $task->weekly_day,
            'cron_expression' => $task->cron_expression,
            'enabled'              => $task->enabled,
            'without_overlapping'  => $task->without_overlapping,
            'run_in_background'    => $task->run_in_background,
            'human_frequency' => $task->humanFrequency(),
            'next_run'        => $task->nextRun(),
            'last_status'     => null,
            'last_run'        => null,
            'last_output'     => null,
            'last_duration'   => null,
            'recent_logs'     => [],
        ], 201);
    }

    public function update(Request $request, ScheduledTask $task): JsonResponse
    {
        $data = $request->validate([
            'frequency'       => 'required|in:everyMinute,hourly,daily,weekly,custom',
            'time_of_day'     => 'nullable|regex:/^\d{2}:\d{2}$/',
            'weekly_day'      => 'nullable|integer|min:0|max:6',
            'cron_expression' => 'nullable|string|max:100',
            'enabled'             => 'boolean',
            'without_overlapping' => 'boolean',
            'run_in_background'   => 'boolean',
        ]);

        $task->update($data);

        return response()->json([
            'ok'              => true,
            'human_frequency' => $task->fresh()->humanFrequency(),
            'next_run'        => $task->fresh()->nextRun(),
        ]);
    }

    public function run(ScheduledTask $task): JsonResponse
    {
        // Parse "command:name --option=value" into name + parameter array
        $parts = preg_split('/\s+/', trim($task->command), 2);
        $name  = $parts[0];
        $args  = [];

        if (isset($parts[1])) {
            preg_match_all('/--(\w[\w-]*)(?:=(\S+))?/', $parts[1], $matches, PREG_SET_ORDER);
            foreach ($matches as $m) {
                $args['--' . $m[1]] = $m[2] ?? true;
            }
        }

        // Create a log entry for this manual run
        $taskLog = ScheduledTaskLog::start($task->command);
        
        $exitCode = Artisan::call($name, $args);
        $output   = trim(Artisan::output());

        // Finish the log entry
        $taskLog->finish($exitCode, $output);

        return response()->json(['ok' => $exitCode === 0, 'output' => $output ?: null]);
    }

    public function destroy(ScheduledTask $task): JsonResponse
    {
        $task->delete();

        return response()->json(['ok' => true]);
    }
}
