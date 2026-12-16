<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookingChangeQuote extends Model
{
    protected $fillable = [
        'booking_id', 'user_id', 'token_hash', 'plan_hash', 'selection',
        'expires_at', 'idempotency_key', 'deposit_payment_id', 'result',
    ];

    protected function casts(): array
    {
        return ['selection' => 'array', 'expires_at' => 'datetime', 'result' => 'array'];
    }
}
