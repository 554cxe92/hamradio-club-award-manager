<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\SwlEntry;

class Qso extends Model
{
    protected $fillable = [
        'log_id', 'call', 'band', 'mode', 'submode',
        'freq', 'qso_date', 'dxcc', 'country',
        'name', 'qth', 'cont', 'cqz', 'ituz', 'gridsquare', 'lat', 'lon',
        'state', 'qsl_sent', 'qsl_rcvd', 'tx_pwr', 'comment', 'time_off',
        'rst_sent', 'rst_rcvd',
        'my_gridsquare', 'my_name', 'my_city', 'my_dxcc', 'my_country',
        'my_cqz', 'my_ituz',
    ];

    protected function casts(): array
    {
        return [
            'qso_date' => 'datetime',
            'freq'     => 'float',
        ];
    }

    public function log(): BelongsTo
    {
        return $this->belongsTo(QsoLog::class, 'log_id');
    }

    public function swlEntries(): HasMany
    {
        return $this->hasMany(SwlEntry::class)->orderBy('created_at');
    }
}
