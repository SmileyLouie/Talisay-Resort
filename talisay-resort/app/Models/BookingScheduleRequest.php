<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'booking_id',
    'user_id',
    'accommodation_unit_id',
    'request_type',
    'original_at',
    'requested_at',
    'suggested_at',
    'additional_hours',
    'amount_due',
    'payment_id',
    'status',
    'payment_method',
    'notes',
    'rejection_reason',
    'approved_by',
    'approved_at',
])]
class BookingScheduleRequest extends Model
{
    public const TYPE_EARLY_CHECK_IN = 'early_check_in';
    public const TYPE_LATE_CHECK_OUT = 'late_check_out';

    public const STATUS_REQUESTED = 'requested';
    public const STATUS_AWAITING_PAYMENT = 'awaiting_payment';
    public const STATUS_UNDER_REVIEW = 'under_review';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_CONFLICT = 'conflict';

    public const OPEN_STATUSES = [
        self::STATUS_REQUESTED,
        self::STATUS_AWAITING_PAYMENT,
        self::STATUS_UNDER_REVIEW,
        self::STATUS_APPROVED,
        self::STATUS_CONFLICT,
    ];

    public const HOLD_STATUSES = [
        self::STATUS_REQUESTED,
        self::STATUS_AWAITING_PAYMENT,
        self::STATUS_UNDER_REVIEW,
        self::STATUS_APPROVED,
    ];

    protected function casts(): array
    {
        return [
            'original_at' => 'datetime',
            'requested_at' => 'datetime',
            'suggested_at' => 'datetime',
            'additional_hours' => 'decimal:2',
            'amount_due' => 'decimal:2',
            'approved_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(AccommodationUnit::class, 'accommodation_unit_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function isEarlyCheckIn(): bool
    {
        return $this->request_type === self::TYPE_EARLY_CHECK_IN;
    }

    public function isLateCheckOut(): bool
    {
        return $this->request_type === self::TYPE_LATE_CHECK_OUT;
    }

    public function typeLabel(): string
    {
        return match ($this->request_type) {
            self::TYPE_EARLY_CHECK_IN => 'Early Check-in',
            self::TYPE_LATE_CHECK_OUT => 'Late Check-out',
            default => ucfirst(str_replace('_', ' ', (string) $this->request_type)),
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_REQUESTED => 'Requested',
            self::STATUS_AWAITING_PAYMENT => 'Awaiting Payment',
            self::STATUS_UNDER_REVIEW => 'Under Review',
            self::STATUS_APPROVED => 'Approved',
            self::STATUS_CONFIRMED => 'Confirmed',
            self::STATUS_REJECTED => 'Rejected',
            self::STATUS_CANCELLED => 'Cancelled',
            self::STATUS_CONFLICT => 'Availability Conflict',
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }
}
