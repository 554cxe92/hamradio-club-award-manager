<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RejectedQso extends Model
{
    /**
     * Reason codes for rejected QSOs
     * 
     * REASON_NO_TIMESLOT: QSO outside any operator session
     * REASON_WRONG_BAND_MODE: QSO inside session but wrong band/mode
     * REASON_SLOT_CONFLICT: QSO conflicts with another operator's session
     */
    public const REASON_NO_TIMESLOT     = 'VALID_qso_no_timeslot_no_conflict';
    public const REASON_WRONG_BAND_MODE = 'VALID_qso_session_wrong_band_mode';
    public const REASON_SLOT_CONFLICT   = 'INVALID_qso_conflict_timeslot_another_operator';

    /**
     * Status values for rejected QSOs
     * 
     * STATUS_VALID: QSO appears valid but was rejected due to filtering
     * STATUS_NOT_VALID: QSO was not valid and rejected
     */
    public const STATUS_VALID     = 'VALID';
    public const STATUS_NOT_VALID = 'NOT_VALID';

    protected $fillable = [
        'event_id', 'user_id', 'call', 'band', 'mode', 'submode',
        'freq', 'qso_date', 'rst_sent', 'rst_rcvd', 'reason', 'status', 'comment', 'raw_fields',
    ];

    protected $casts = [
        'qso_date'   => 'datetime',
        'freq'       => 'float',
        'raw_fields' => 'array',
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
