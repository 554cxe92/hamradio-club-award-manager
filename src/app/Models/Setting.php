<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $fillable = [
        'mail_driver',
        'mail_host',
        'mail_port',
        'mail_encryption',
        'mail_username',
        'mail_password',
        'mail_api_service',
        'mail_api_key',
        'mail_api_domain',
        'mail_from_address',
        'mail_from_name',
    ];

    protected function casts(): array
    {
        return [
            'mail_password' => 'encrypted',
            'mail_api_key'  => 'encrypted',
        ];
    }

    /**
     * Get the singleton settings row (creates with defaults if missing).
     */
    public static function instance(): static
    {
        return static::firstOrCreate([], ['mail_driver' => 'log']);
    }
}
