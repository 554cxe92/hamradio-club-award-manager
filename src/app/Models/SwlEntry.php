<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SwlEntry extends Model
{
    protected $fillable = [
        'qso_id', 'swl_call', 'rst_rcvd',
        'swl_name', 'swl_qth', 'swl_gridsquare', 'swl_dxcc', 'swl_country',
    ];

    public function qso(): BelongsTo
    {
        return $this->belongsTo(Qso::class);
    }
}
