<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'booking_id',
    'user_id',
    'original_unit_id',
    'requested_unit_id',
    'original_check_out',
    'requested_check_out',
    'extension_start',
    'extension_end',
    'additional_nights',
    'amount_due',
    'payment_id',
    'status',
    'payment_method',
    'notes',
    'rejection_reason',
    'approved_by',
    'approved_at',
    'hold_expires_at',
    'expiration_reminded_at',
    'expiration_final_reminded_at',
])]
class BookingExtension extends Model
{
    public const STATUS_REQUESTED = 'requested';
    public const STATUS_AWAITING_PAYMENT = 'awaiting_payment';
    public const STATUS_UNDER_REVIEW = 'under_review';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_CONFLICT = 'conflict';
    public const STATUS_EXPIRED = 'expired';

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
            'original_check_out' => 'date',
            'requested_check_out' => 'date',
            'extension_start' => 'date',
            'extension_end' => 'date',
            'additional_nights' => 'integer',
            'amount_due' => 'decimal:2',
            'approved_at' => 'datetime',
            'hold_expires_at' => 'datetime',
            'expiration_reminded_at' => 'datetime',
            'expiration_final_reminded_at' => 'datetime',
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

    public function originalUnit(): BelongsTo
    {
        return $this->belongsTo(AccommodationUnit::class, 'original_unit_id');
    }

    public function requestedUnit(): BelongsTo
    {
        return $this->belongsTo(AccommodationUnit::class, 'requested_unit_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(BookingAllocation::class, 'extension_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function isTransfer(): bool
    {
        return $this->requested_unit_id
            && (int) $this->requested_unit_id !== (int) $this->original_unit_id;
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
            self::STATUS_EXPIRED => 'Expired',
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    public function scopeHoldingUnit($query, int $unitId, string $start, string $end, ?int $exceptId = null)
    {
        return $query->whereIn('status', self::HOLD_STATUSES)
            ->where('requested_unit_id', $unitId)
            ->whereDate('extension_start', '<', $end)
            ->whereDate('extension_end', '>', $start)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId));
    }
}
