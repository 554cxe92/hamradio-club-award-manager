<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_active',
        'must_change_password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at'    => 'datetime',
            'password'             => 'hashed',
            'must_change_password' => 'boolean',
            'is_active'            => 'boolean',
        ];
    }

    // ── Relationships ──────────────────────────────────────────────────────────

    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    public function resetTokens(): HasMany
    {
        return $this->hasMany(PasswordResetToken::class);
    }

    public function eventUploads(): HasMany
    {
        return $this->hasMany(EventUploader::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(ActivityReservation::class);
    }

    public function operatorSessions(): HasMany
    {
        return $this->hasMany(OperatorSession::class);
    }

    public function activeSession(): HasOne
    {
        return $this->hasOne(OperatorSession::class)->whereNull('ended_at');
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function callsign(): ?string
    {
        return $this->profile?->callsign;
    }
}
