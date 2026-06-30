<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RejectedSwlEntry extends Model
{
    public const REASON_NO_MATCH      = 'no_match';
    public const REASON_TIME_MISMATCH = 'time_mismatch';

    protected $fillable = [
        'swl_call', 'swl_name', 'swl_qth',
        'theircall', 'band', 'mode', 'qso_date', 'rst_rcvd',
        'event_id', 'near_match_qso_id', 'near_match_time_diff_seconds', 'reject_reason',
    ];

    protected $casts = [
        'qso_date'                     => 'datetime',
        'near_match_time_diff_seconds' => 'integer',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function nearMatchQso(): BelongsTo
    {
        return $this->belongsTo(Qso::class, 'near_match_qso_id');
    }
}
