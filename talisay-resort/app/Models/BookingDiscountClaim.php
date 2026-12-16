<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class BookingDiscountClaim extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'booking_id',
        'discount_id',
        'discount_name',
        'discount_type',
        'discount_value',
        'discount_applies_to',
        'discount_scope',
        'max_discount_amount',
        'holder_name',
        'id_number',
        'proof_path',
        'computed_amount',
        'verification_basis',
        'status',
        'verified_by',
        'verified_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'max_discount_amount' => 'decimal:2',
            'computed_amount' => 'decimal:2',
            'verification_basis' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    public static function ready(): bool
    {
        try {
            return Schema::hasTable('booking_discount_claims');
        } catch (\Throwable) {
            return false;
        }
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function proofUrl(): ?string
    {
        if (! $this->proof_path) {
            return null;
        }

        return '/storage/'.ltrim((string) $this->proof_path, '/');
    }

    public function formattedValue(): string
    {
        $val = (float) $this->discount_value;
        if ($this->discount_type === Discount::TYPE_FIXED) {
            return '₱'.number_format($val, 2);
        }

        return rtrim(rtrim(number_format($val, 2), '0'), '.').'%';
    }

    /**
     * Compute this single claim's peso deduction given the booking's eligible subtotal and total guests.
     * For mixed per-guest claims on a shared room, always uses the per-guest proportional share
     * unless scope is explicitly 'per_id_single_unit' on a 1-claim-per-room basis.
     */
    public function computeClaimAmount(float $eligibleSubtotal, int $totalGuests, bool $isMixedSharedRoom = false, ?string $unitType = null): float
    {
        if ($eligibleSubtotal <= 0) {
            return 0.0;
        }

        $guests = max(1, $totalGuests);
        $cottageProp = $unitType === 'cottage' && (bool) ($this->discount?->cottage_proportional ?? true);
        $useProportional = $isMixedSharedRoom
            || $cottageProp
            || $this->discount_scope === Discount::SCOPE_PER_ELIGIBLE_GUEST_SHARE;
        $base = $useProportional ? round($eligibleSubtotal / $guests, 2) : $eligibleSubtotal;

        if ($this->discount_type === Discount::TYPE_FIXED) {
            $raw = round(min($base, max(0.0, (float) $this->discount_value)), 2);
        } else {
            $pct = min(100.0, max(0.0, (float) $this->discount_value));
            $raw = round($base * ($pct / 100), 2);
        }

        $cap = $this->max_discount_amount !== null ? (float) $this->max_discount_amount : 0.0;
        if ($cap > 0) {
            $raw = round(min($raw, $cap), 2);
        }

        return max(0.0, $raw);
    }
}
