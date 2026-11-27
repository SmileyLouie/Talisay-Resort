<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'booking_id',
    'extension_id',
    'schedule_request_id',
    'accommodation_unit_id',
    'hold_type',
    'hold_start',
    'hold_expiration',
    'status',
    'released_at',
    'release_reason',
])]
class ReservationHold extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_RELEASED = 'released';
    public const STATUS_CONVERTED = 'converted';
    public const STATUS_EXPIRED = 'expired';

    public const TYPE_BOOKING_PAYMENT = 'booking_payment';
    public const TYPE_EXTENSION_PAYMENT = 'extension_payment';
    public const TYPE_EXTENSION_APPROVAL = 'extension_approval';
    public const TYPE_SCHEDULE_PAYMENT = 'schedule_payment';

    protected function casts(): array
    {
        return [
            'hold_start' => 'datetime',
            'hold_expiration' => 'datetime',
            'released_at' => 'datetime',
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

    public function unit(): BelongsTo
    {
        return $this->belongsTo(AccommodationUnit::class, 'accommodation_unit_id');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && $this->hold_expiration
            && $this->hold_expiration->isFuture();
    }

    public function scopeBlocking($query)
    {
        return $query->where('status', self::STATUS_ACTIVE)
            ->where('hold_expiration', '>', now());
    }
}
