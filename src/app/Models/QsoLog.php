<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QsoLog extends Model
{
    protected $fillable = ['profile_id', 'event_id', 'filename', 'storage_path', 'uploaded_at', 'lotw_synced_at'];

    protected function casts(): array
    {
        return [
            'uploaded_at'    => 'datetime',
            'lotw_synced_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function qsos(): HasMany
    {
        return $this->hasMany(Qso::class, 'log_id');
    }
}
