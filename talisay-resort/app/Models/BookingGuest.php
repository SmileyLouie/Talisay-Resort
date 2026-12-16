<?php

namespace App\Models;

use App\Support\BookingRules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class BookingGuest extends Model
{
    public const CATEGORY_ADULT = 'adult';
    public const CATEGORY_CHILD = 'child';
    public const CATEGORY_INFANT_FREE = 'infant_free';

    protected $fillable = [
        'booking_id',
        'guest_index',
        'is_primary',
        'first_name',
        'middle_name',
        'last_name',
        'age',
        'guest_category',
        'discount_id',
        'booking_discount_claim_id',
        'checked_in_at',
    ];

    protected function casts(): array
    {
        return [
            'guest_index'   => 'integer',
            'is_primary'    => 'boolean',
            'age'           => 'integer',
            'checked_in_at' => 'datetime',
        ];
    }

    public static function ready(): bool
    {
        try {
            return Schema::hasTable('booking_guests');
        } catch (\Throwable) {
            return false;
        }
    }

    public static function categoryForAge(?int $age): string
    {
        if ($age === null) {
            return self::CATEGORY_ADULT;
        }
        $freeAge = min(2, max(0, BookingRules::childFreeMaxAge()));
        if ($age <= $freeAge) {
            return self::CATEGORY_INFANT_FREE;
        }
        if ($age <= 17) {
            return self::CATEGORY_CHILD;
        }

        return self::CATEGORY_ADULT;
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }

    public function discountClaim(): BelongsTo
    {
        return $this->belongsTo(BookingDiscountClaim::class, 'booking_discount_claim_id');
    }

    public function fullName(): string
    {
        return trim(collect([$this->first_name, $this->middle_name, $this->last_name])
            ->map(fn ($v) => trim((string) $v))
            ->filter()
            ->implode(' '));
    }

    public function getFullNameAttribute(): string
    {
        return $this->fullName();
    }

    public function categoryLabel(): string
    {
        return match ($this->guest_category) {
            self::CATEGORY_INFANT_FREE => 'Infant (Free)',
            self::CATEGORY_CHILD       => 'Child',
            default                    => 'Adult',
        };
    }

    public function toAdminPayload(): array
    {
        $claim = $this->discountClaim;

        return [
            'id'                => $this->id,
            'guest_index'       => (int) $this->guest_index,
            'is_primary'        => (bool) $this->is_primary,
            'first_name'        => $this->first_name,
            'middle_name'       => $this->middle_name,
            'last_name'         => $this->last_name,
            'full_name'         => $this->fullName(),
            'age'               => $this->age,
            'guest_category'    => $this->guest_category,
            'category_label'    => $this->categoryLabel(),
            'discount_name'     => $claim?->discount_name ?? $this->discount?->name,
            'discount_value'    => $claim?->formattedValue() ?? $this->discount?->formattedValue(),
            'claim_id'          => $claim?->id,
            'claim_status'      => $claim?->status,
            'claim_id_number'   => $claim?->id_number,
            'claim_proof_url'   => $claim?->proofUrl(),
            'claim_amount'      => $claim ? (float) $claim->computed_amount : 0.0,
            'checked_in_at'     => $this->checked_in_at?->timezone('Asia/Manila')->format('m/d/Y g:i A'),
            'is_checked_in'     => $this->checked_in_at !== null,
        ];
    }
}
