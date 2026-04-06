<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperatorSession extends Model
{
    protected $fillable = [
        'event_id',
        'user_id',
        'operator_callsign',
        'band',
        'mode',
        'gridsquare',
        'started_at',
        'ended_at',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at'   => 'datetime',
        'gridsquare' => 'string',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** True if this session has no end time (still on air). */
    public function isActive(): bool
    {
        return $this->ended_at === null;
    }

    /**
     * Duration in seconds. Null if still active (no end time).
     */
    public function durationSeconds(): ?int
    {
        if ($this->ended_at === null) {
            return null;
        }
        return (int) $this->started_at->diffInSeconds($this->ended_at);
    }
}
