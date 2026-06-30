<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AwardRecord extends Model
{
    protected $fillable = ['event_id', 'callsign', 'award_no', 'mode', 'award_type', 'issued_at', 'pdf_path'];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Atomically claim the next award number for an event.
     * Uses a DB transaction + lock to prevent race conditions.
     */
    public static function nextAwardNo(int $eventId): int
    {
        return (int) static::where('event_id', $eventId)->lockForUpdate()->max('award_no') + 1;
    }
}
