<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RejectedQso extends Model
{
    protected $fillable = [
        'event_id', 'user_id', 'call', 'band', 'mode', 'submode',
        'freq', 'qso_date', 'rst_sent', 'rst_rcvd', 'reason', 'raw_fields',
        'reassignment_timestamp', 'suggested_callsign',
    ];

    protected $casts = [
        'qso_date'   => 'datetime',
        'freq'       => 'float',
        'raw_fields' => 'array',
        'reassignment_timestamp' => 'datetime',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
