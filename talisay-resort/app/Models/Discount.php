<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class Discount extends Model
{
    use HasFactory;

    public const TYPE_PERCENT = 'percent';
    public const TYPE_FIXED = 'fixed';

    /**
     * Standardized Philippine resort & hospitality discount presets.
     * Each entry provides sensible default type, value, requires_id, and description.
     *
     * @return array<string, array<string, array{type: string, value: float, requires_id: bool, description: string}>>
     */
    public static function standardPresets(): array
    {
        return [
            'Statutory & ID-Verified' => [
                'Senior Citizen Discount' => [
                    'type' => self::TYPE_PERCENT,
                    'value' => 20,
                    'requires_id' => true,
                    'description' => 'Statutory 20% discount for Senior Citizens upon presentation of a valid OSCA ID.',
                ],
                'PWD Discount' => [
                    'type' => self::TYPE_PERCENT,
                    'value' => 20,
                    'requires_id' => true,
                    'description' => 'Statutory 20% discount for Persons with Disability upon presentation of a valid PWD ID.',
                ],
                'National Athlete / Coach Discount' => [
                    'type' => self::TYPE_PERCENT,
                    'value' => 20,
                    'requires_id' => true,
                    'description' => 'Statutory 20% discount under RA 10699 upon presentation of a valid PNSTM ID.',
                ],
                'Student Discount' => [
                    'type' => self::TYPE_PERCENT,
                    'value' => 10,
                    'requires_id' => true,
                    'description' => 'Discount for students upon presentation of a valid school ID.',
                ],
            ],
            'Resort & Promotional' => [
                'Early Bird Promo' => [
                    'type' => self::TYPE_PERCENT,
                    'value' => 10,
                    'requires_id' => false,
                    'description' => 'Advance booking discount for guests reserving ahead of time.',
                ],
                'Seasonal / Summer Promo' => [
                    'type' => self::TYPE_PERCENT,
                    'value' => 15,
                    'requires_id' => false,
                    'description' => 'Limited-time seasonal resort promotion.',
                ],
                'Weekday / Off-Peak Promo' => [
                    'type' => self::TYPE_PERCENT,
                    'value' => 10,
                    'requires_id' => false,
                    'description' => 'Discount for weekday or off-peak resort stays.',
                ],
                'Barkada / Group Discount' => [
                    'type' => self::TYPE_PERCENT,
                    'value' => 15,
                    'requires_id' => false,
                    'description' => 'Group savings for barkada and large party bookings.',
                ],
                'Long Stay Discount' => [
                    'type' => self::TYPE_PERCENT,
                    'value' => 15,
                    'requires_id' => false,
                    'description' => 'Special rate reduction for extended multi-night stays.',
                ],
                'Returning / Loyal Guest Discount' => [
                    'type' => self::TYPE_PERCENT,
                    'value' => 10,
                    'requires_id' => false,
                    'description' => 'Appreciation discount for returning resort guests.',
                ],
                'Birthday Promo' => [
                    'type' => self::TYPE_PERCENT,
                    'value' => 10,
                    'requires_id' => true,
                    'description' => 'Birthday celebrant discount upon presentation of a valid government ID.',
                ],
                'Holiday Special' => [
                    'type' => self::TYPE_PERCENT,
                    'value' => 10,
                    'requires_id' => false,
                    'description' => 'Special promotional discount for holiday dates.',
                ],
                'Corporate / Partner Discount' => [
                    'type' => self::TYPE_PERCENT,
                    'value' => 15,
                    'requires_id' => true,
                    'description' => 'Partner rate for accredited corporate and institutional guests.',
                ],
                'Family Package Discount' => [
                    'type' => self::TYPE_PERCENT,
                    'value' => 10,
                    'requires_id' => false,
                    'description' => 'Discounted rate for family resort getaways.',
                ],
                'Flash Sale Promo' => [
                    'type' => self::TYPE_PERCENT,
                    'value' => 20,
                    'requires_id' => false,
                    'description' => 'Short-window promotional discount for selected bookings.',
                ],
            ],
        ];
    }

    /** @return list<string> */
    public static function standardNames(): array
    {
        $names = [];
        foreach (self::standardPresets() as $items) {
            foreach (array_keys($items) as $name) {
                $names[] = $name;
            }
        }

        return $names;
    }

    protected $fillable = [
        'name',
        'code',
        'type',
        'value',
        'applies_to',
        'min_amount',
        'max_bookings',
        'valid_from',
        'valid_until',
        'requires_id',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'min_amount' => 'decimal:2',
            'max_bookings' => 'integer',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'requires_id' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public static function ready(): bool
    {
        try {
            return Schema::hasTable('discounts');
        } catch (\Throwable) {
            return false;
        }
    }

    public function usedBookingsCount(): int
    {
        if (! $this->exists || ! Schema::hasColumn('bookings', 'discount_id')) {
            return 0;
        }

        return Booking::query()
            ->where('discount_id', $this->id)
            ->whereNotIn('status', [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED])
            ->count();
    }

    public function remainingBookings(): ?int
    {
        if (! $this->max_bookings || (int) $this->max_bookings <= 0) {
            return null;
        }

        return max(0, (int) $this->max_bookings - $this->usedBookingsCount());
    }

    public function hasReachedLimit(): bool
    {
        return $this->max_bookings !== null
            && (int) $this->max_bookings > 0
            && $this->usedBookingsCount() >= (int) $this->max_bookings;
    }

    public function isCurrentlyValid(?Carbon $at = null): bool
    {
        if (! $this->is_active) {
            return false;
        }
        $today = ($at ?? now())->startOfDay();
        if ($this->valid_from && $today->lt($this->valid_from->copy()->startOfDay())) {
            return false;
        }
        if ($this->valid_until && $today->gt($this->valid_until->copy()->startOfDay())) {
            return false;
        }
        if ($this->hasReachedLimit()) {
            return false;
        }

        return true;
    }

    public function scopeActiveValid($query)
    {
        $today = now()->toDateString();

        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $today))
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $today))
            ->when(
                Schema::hasColumn('discounts', 'max_bookings') && Schema::hasColumn('bookings', 'discount_id'),
                fn ($q) => $q->where(fn ($sub) => $sub
                    ->whereNull('max_bookings')
                    ->orWhere('max_bookings', '<=', 0)
                    ->orWhereRaw(
                        '(SELECT COUNT(*) FROM bookings WHERE bookings.discount_id = discounts.id AND bookings.status NOT IN (?, ?)) < discounts.max_bookings',
                        [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED]
                    ))
            );
    }

    public function formattedValue(): string
    {
        $val = (float) $this->value;
        if ($this->type === self::TYPE_FIXED) {
            return '₱'.number_format($val, 2);
        }

        return rtrim(rtrim(number_format($val, 2), '0'), '.').'%';
    }

    public function appliesToLabel(): string
    {
        return match ($this->applies_to) {
            'room' => 'Rooms only',
            'cottage' => 'Cottages only',
            'activity' => 'Activities only',
            default => 'All bookings',
        };
    }

    /**
     * Convert this discount into the array shape PriceBreakdownService::calculate() expects.
     */
    public function toBreakdownParam(float $subtotal): ?array
    {
        if (! $this->isCurrentlyValid()) {
            return null;
        }
        if ((float) $this->min_amount > 0 && $subtotal < (float) $this->min_amount) {
            return null;
        }

        return [
            'id' => $this->id,
            'label' => $this->name.' ('.$this->formattedValue().')',
            'type' => $this->type === self::TYPE_FIXED ? 'fixed' : 'percent',
            'value' => (float) $this->value,
        ];
    }

    public function computeAmount(float $subtotal): float
    {
        if ($subtotal <= 0 || ! $this->isCurrentlyValid()) {
            return 0.0;
        }
        if ((float) $this->min_amount > 0 && $subtotal < (float) $this->min_amount) {
            return 0.0;
        }
        if ($this->type === self::TYPE_FIXED) {
            return round(min($subtotal, max(0.0, (float) $this->value)), 2);
        }
        $pct = min(100.0, max(0.0, (float) $this->value));

        return round($subtotal * ($pct / 100), 2);
    }
}
