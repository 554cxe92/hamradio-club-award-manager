<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScheduledTask extends Model
{
    protected $fillable = [
        'command', 'description', 'frequency', 'time_of_day',
        'weekly_day', 'cron_expression', 'without_overlapping',
        'run_in_background', 'enabled',
    ];

    protected $casts = [
        'without_overlapping' => 'boolean',
        'run_in_background'   => 'boolean',
        'enabled'             => 'boolean',
        'weekly_day'          => 'integer',
    ];

    public function humanFrequency(): string
    {
        return match ($this->frequency) {
            'everyMinute' => 'Every minute',
            'hourly'      => 'Hourly',
            'daily'       => 'Daily at ' . ($this->time_of_day ?? '00:00') . ' UTC',
            'weekly'      => 'Weekly — ' . $this->weekdayName() . ' at ' . ($this->time_of_day ?? '00:00') . ' UTC',
            'custom'      => 'Custom: ' . $this->cron_expression,
            default       => $this->frequency,
        };
    }

    public function nextRun(): string
    {
        return match ($this->frequency) {
            'daily'  => now()->addDay()->startOfDay()
                            ->setTimeFromTimeString($this->time_of_day ?? '00:00')
                            ->toDateTimeString(),
            'weekly' => now()->next($this->weekdayName())
                            ->setTimeFromTimeString($this->time_of_day ?? '00:00')
                            ->toDateTimeString(),
            'hourly' => now()->addHour()->toDateTimeString(),
            'everyMinute' => now()->addMinute()->toDateTimeString(),
            default  => '—',
        };
    }

    private function weekdayName(): string
    {
        return ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'][$this->weekly_day ?? 1];
    }
}
