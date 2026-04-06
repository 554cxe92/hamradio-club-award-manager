<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Profile extends Model
{
    protected $fillable = ['user_id', 'callsign'];

    protected static function booted(): void
    {
        // Always store callsigns in uppercase
        static::saving(function (Profile $profile) {
            $profile->callsign = strtoupper($profile->callsign);
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(QsoLog::class);
    }
}
