<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'booking_id',
    'extension_id',
    'hold_id',
    'expiration_type',
    'expiration_deadline',
    'expiration_status',
    'expired_at',
    'release_reason',
    'meta',
])]
class ExpirationEvent extends Model
{
    protected function casts(): array
    {
        return [
            'expiration_deadline' => 'datetime',
            'expired_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function extension(): BelongsTo
    {
        return $this->belongsTo(BookingExtension::class, 'extension_id');
    }

    public function hold(): BelongsTo
    {
        return $this->belongsTo(ReservationHold::class, 'hold_id');
    }
}
