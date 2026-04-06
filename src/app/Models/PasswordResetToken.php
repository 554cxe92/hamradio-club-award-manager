<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PasswordResetToken extends Model
{
    protected $fillable = ['token_hash', 'user_id', 'expires_at'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    // ── Factory helpers ────────────────────────────────────────────────────────

    /**
     * Generate a new token, store its SHA-256 hash, return the plain token.
     */
    public static function createForUser(User $user): string
    {
        // Purge old tokens for this user first
        static::where('user_id', $user->id)->delete();

        $plain = Str::random(64);

        static::create([
            'user_id'    => $user->id,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addHour(),
        ]);

        return $plain;
    }

    /**
     * Find a valid (non-expired) token record by plain token.
     */
    public static function findValid(string $plain): ?static
    {
        return static::where('token_hash', hash('sha256', $plain))
            ->where('expires_at', '>', now())
            ->first();
    }
}
