<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScheduledTaskLog extends Model
{
    protected $fillable = ['command', 'status', 'output', 'started_at', 'finished_at'];

    protected $casts = [
        'started_at'  => 'datetime',
        'finished_at' => 'datetime',
    ];

    public static function start(string $command): static
    {
        return static::create([
            'command'    => $command,
            'status'     => 'running',
            'started_at' => now(),
        ]);
    }

    public function finish(int $exitCode, string $output = ''): void
    {
        $this->update([
            'status'      => $exitCode === 0 ? 'success' : 'failure',
            'output'      => $output ?: null,
            'finished_at' => now(),
        ]);
    }

    public function durationSeconds(): ?int
    {
        if (! $this->started_at || ! $this->finished_at) {
            return null;
        }

        return (int) $this->started_at->diffInSeconds($this->finished_at);
    }
}
