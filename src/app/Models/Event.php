<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Event extends Model
{
    protected $fillable = [
        'slug', 'callsign', 'name', 'story', 'logo_url',
        'start_date', 'end_date',
        'diploma_conditions', 'diploma_pdf_path', 'diploma_pdf_mapping',
        'diploma_font', 'diploma_font_size', 'diploma_font_spacing', 'diploma_font_color',
        'diploma_offset_x', 'diploma_offset_y',
        'allowed_bands_modes', 'qsl_pdf_path',
        'lotw_callsign', 'lotw_location', 'lotw_dxcc', 'lotw_username', 'lotw_password',
        'lotw_cert_path', 'lotw_cert_password', 'lotw_last_sync_at',
        'qrz_api_key', 'qrz_last_sync_at',
        'home_dxcc', 'home_continent',
    ];

    protected function casts(): array
    {
        return [
            'start_date'           => 'datetime',
            'end_date'             => 'datetime',
            'diploma_conditions'   => 'array',
            'diploma_pdf_mapping'  => 'array',
            'allowed_bands_modes'  => 'array',
            'lotw_last_sync_at'    => 'datetime',
            'qrz_last_sync_at'     => 'datetime',
            'lotw_password'        => 'encrypted',
            'lotw_cert_password'   => 'encrypted',
            'qrz_api_key'          => 'encrypted',
        ];
    }

    // Default values for JSON columns (MySQL cannot store defaults for JSON)
    protected $attributes = [
        'diploma_conditions'  => '{}',
        'diploma_pdf_mapping' => '{}',
        'allowed_bands_modes' => '{}',
        'name'                => '',
        'story'               => '',
        'home_dxcc'           => null,
        'home_continent'      => null,
    ];

    // ── Relationships ──────────────────────────────────────────────────────────

    public function logs(): HasMany
    {
        return $this->hasMany(QsoLog::class);
    }

    public function uploaders(): HasMany
    {
        return $this->hasMany(EventUploader::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(ActivityReservation::class);
    }

    public function awardRecords(): HasMany
    {
        return $this->hasMany(AwardRecord::class);
    }

    public function operatorSessions(): HasMany
    {
        return $this->hasMany(OperatorSession::class);
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    public function isActive(): bool
    {
        $now = now();
        return $now->between($this->start_date, $this->end_date);
    }

    /**
     * Get the home DXCC info for this event
     */
    public function getHomeDxccInfo(): ?array
    {
        if ($this->home_dxcc && $this->home_continent) {
            return [
                'dxcc' => $this->home_dxcc,
                'cont' => $this->home_continent
            ];
        }
        return null;
    }
}
