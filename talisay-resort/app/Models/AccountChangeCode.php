<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An email, phone, or password change that waits for the code sent by email.
 *
 * @property array $payload The new values. Passwords are stored only as a hash.
 */
class AccountChangeCode extends Model
{
    protected $fillable = ['user_id', 'purpose', 'payload', 'sent_to', 'code_hash', 'attempts', 'sent_at', 'expires_at'];

    protected $hidden = ['code_hash', 'payload'];

    protected function casts(): array
    {
        return [
            'payload'    => 'encrypted:array',
            'attempts'   => 'integer',
            'sent_at'    => 'datetime',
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
}
