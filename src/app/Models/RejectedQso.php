<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RejectedQso extends Model
{
    public const REASON_NO_TIMESLOT     = 'VALID_qso_no_timeslot_no_conflict';
    public const REASON_WRONG_BAND_MODE = 'VALID_qso_session_wrong_band_mode';
    public const REASON_SLOT_CONFLICT   = 'INVALID_qso_conflict_timeslot_another_operator';

    public const STATUS_VALID     = 'VALID';
    public const STATUS_NOT_VALID = 'NOT_VALID';

    protected $fillable = [
        'event_id', 'user_id', 'call', 'band', 'mode', 'submode',
        'freq', 'qso_date', 'rst_sent', 'rst_rcvd', 'reason', 'status', 'comment', 'raw_fields',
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
