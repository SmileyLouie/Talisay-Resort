<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'unit_number',
    'unit_type',
    'variant',
    'floor_area_sqm',
    'bed_configuration',
    'max_occupancy',
    'max_adults',
    'max_children',
    'extra_guests_allowed',
    'extra_guest_max_age',
    'extra_guest_fee',
    'amenities',
    'description',
    'images',
    'tour_video_path',
    'price_per_night',
    'price_per_hour',
    'is_available',
    'status',
    'status_reason',
    'unavailable_from',
    'unavailable_until',
    'status_updated_at',
    'deleted_reason',
    'housekeeping_status',
    'sort_order',
    'map_x',
    'map_y',
    'map_zone',
])]

/**
 * Class AccommodationUnit
 *
 * Represents an individual room or cottage at Talisay Beach Resort.
 * Each unit has its own description, photo gallery, and optional 360° tour video.
 */
class AccommodationUnit extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_AVAILABLE = 'available';
    public const STATUS_UNDER_MAINTENANCE = 'under_maintenance';
    public const STATUS_UNAVAILABLE = 'unavailable';

    public const STATUSES = [
        self::STATUS_AVAILABLE,
        self::STATUS_UNDER_MAINTENANCE,
        self::STATUS_UNAVAILABLE,
    ];

    protected function casts(): array
    {
        return [
            'amenities' => 'array',
            'images' => 'array',
            'is_available' => 'boolean',
            'unavailable_from' => 'date',
            'unavailable_until' => 'date',
            'status_updated_at' => 'datetime',
            'price_per_night' => 'decimal:2',
            'price_per_hour' => 'decimal:2',
            'extra_guests_allowed' => 'integer',
            'extra_guest_max_age' => 'integer',
            'extra_guest_fee' => 'decimal:2',
        ];
    }

    /**
     * A blank floor area is stored as null. An empty string cannot be cast as a decimal
     * and was crashing the rooms page after a unit was saved.
     */
    protected function floorAreaSqm(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                if ($value === null || $value === '') {
                    return null;
                }

                return number_format((float) $value, 1, '.', '');
            },
            set: fn ($value) => ($value === null || $value === '') ? null : $value,
        );
    }

    // ──────────────────────────────────────────────────────────
    // RELATIONSHIPS
    // ──────────────────────────────────────────────────────────

    /**
     * The hourly rate saved on the unit. Older units without one use one twelfth of the nightly rate.
     */
    /** Only rooms can be booked by the hour; cottages are day stays only. */
    public function allowsHourly(): bool
    {
        return $this->unit_type !== 'cottage';
    }

    public function isCottage(): bool
    {
        return $this->unit_type === 'cottage';
    }

    /** Cottages are priced per day; rooms per night. */
    public function ratePeriodWord(): string
    {
        return $this->isCottage() ? 'day' : 'night';
    }

    public function ratePeriodLabel(): string
    {
        return $this->isCottage() ? 'per day' : 'per night';
    }

    public function ratePeriodShort(): string
    {
        return $this->isCottage() ? '/day' : '/night';
    }

    public function ratePeriodTitle(): string
    {
        return $this->isCottage() ? 'Per day' : 'Per night';
    }

    /** Cottages only have a guest total, so every place there can be an adult or a child. */
    public function adultLimit(): int
    {
        if ($this->unit_type === 'cottage') {
            return $this->guestLimit();
        }

        return max(1, (int) ($this->max_adults ?: $this->max_occupancy));
    }

    public function childLimit(): int
    {
        return $this->unit_type === 'cottage' ? 0 : max(0, (int) $this->max_children);
    }

    public function extraGuestLimit(): int
    {
        return max(0, (int) ($this->extra_guests_allowed ?? 0));
    }

    /** Null means any age is allowed for extra guest slots; an integer (e.g., 3) limits extra slots to kids <= that age. */
    public function extraGuestMaxAge(): ?int
    {
        if ($this->extra_guest_max_age === null || $this->extra_guest_max_age === '') {
            return null;
        }

        return max(0, min(17, (int) $this->extra_guest_max_age));
    }

    public function extraGuestFee(): float
    {
        return max(0.0, round((float) ($this->extra_guest_fee ?? 0), 2));
    }

    public function guestLimit(): int
    {
        return max(1, (int) ($this->max_occupancy ?: ((int) $this->max_adults + (int) $this->max_children)));
    }

    /** Maximum total guests including any configured extra guest / kid add-on slots. */
    public function totalCapacityWithExtras(): int
    {
        if ($this->unit_type === 'cottage') {
            return $this->guestLimit() + $this->extraGuestLimit();
        }

        return max($this->guestLimit(), $this->adultLimit() + $this->childLimit()) + $this->extraGuestLimit();
    }

    /** Human-readable extra guest add-on summary, e.g. "+2 extra kids (age 3 & below · Free)". */
    public function extraGuestRuleLabel(): ?string
    {
        $extra = $this->extraGuestLimit();
        if ($extra <= 0) {
            return null;
        }
        $maxAge = $this->extraGuestMaxAge();
        $fee = $this->extraGuestFee();
        $noun = $maxAge !== null
            ? ($extra === 1 ? 'extra kid' : 'extra kids')
            : ($extra === 1 ? 'extra guest' : 'extra guests');
        $agePart = $maxAge !== null ? "age {$maxAge} & below" : 'any age';
        $feePart = $fee > 0 ? '₱'.number_format($fee, 2).$this->ratePeriodShort() : 'Free';

        return "+{$extra} {$noun} ({$agePart} · {$feePart})";
    }

    /** Number of extra guests beyond standard room/cottage capacity for a given party. */
    public function extraGuestsCountFor(int $adults, int $children): int
    {
        $adults = max(0, $adults);
        $children = max(0, $children);
        $extraCap = $this->extraGuestLimit();
        if ($extraCap <= 0) {
            return 0;
        }
        if ($this->unit_type === 'cottage') {
            return min($extraCap, max(0, ($adults + $children) - $this->guestLimit()));
        }
        $baseTotal = $this->adultLimit() + $this->childLimit();
        $overflow = max(0, ($adults + $children) - $baseTotal);
        // Also count children beyond standard childLimit + unused adult spots
        $unusedAdults = max(0, $this->adultLimit() - $adults);
        $extraChildren = max(0, $children - ($this->childLimit() + $unusedAdults));
        $extraAdults = max(0, $adults - $this->adultLimit());

        return min($extraCap, max($overflow, $extraChildren + $extraAdults));
    }

    /** "2 adults (+2 extra kids, age 3 & below)" for rooms and "20 guests" for cottages. */
    public function partyLabel(): string
    {
        if ($this->unit_type === 'cottage') {
            $label = $this->guestLimit().' '.($this->guestLimit() === 1 ? 'guest' : 'guests');
            if ($extra = $this->extraGuestRuleLabel()) {
                $label .= ' · '.$extra;
            }

            return $label;
        }

        $label = $this->adultLimit().' '.($this->adultLimit() === 1 ? 'adult' : 'adults');
        if ($this->childLimit() > 0) {
            $label .= ' · '.$this->childLimit().' '.($this->childLimit() === 1 ? 'child' : 'children');
        }
        if ($extra = $this->extraGuestRuleLabel()) {
            $label .= ' · '.$extra;
        }

        return $label;
    }

    /**
     * Why this party does not fit the unit's adult, child, and extra-guest age limits, or null when it fits.
     * Children may also use adult places that are left free.
     *
     * @param  array<int, int|null>  $guestAges  Optional registered guest ages from the Guest Manifest
     */
    public function partyProblem(?int $adults, ?int $children, array $guestAges = []): ?string
    {
        $adults = max(0, (int) $adults);
        $children = max(0, (int) $children);
        $extraCap = $this->extraGuestLimit();
        $extraMaxAge = $this->extraGuestMaxAge();

        if ($this->unit_type === 'cottage') {
            $maxTotal = $this->totalCapacityWithExtras();
            if ($adults + $children > $maxTotal) {
                return "{$this->unit_number} fits up to {$this->partyLabel()}.";
            }

            return null;
        }

        $extraAdultsAllowed = $extraMaxAge === null ? $extraCap : 0;
        if ($adults > $this->adultLimit() + $extraAdultsAllowed) {
            if ($extraCap > 0 && $extraMaxAge !== null) {
                return "{$this->unit_number} allows up to {$this->adultLimit()} ".($this->adultLimit() === 1 ? 'adult' : 'adults')." (the +{$extraCap} extra ".($extraCap === 1 ? 'slot is' : 'slots are')." for kids aged {$extraMaxAge} & below only).";
            }

            return "{$this->unit_number} allows up to ".($this->adultLimit() + $extraAdultsAllowed).' '.(($this->adultLimit() + $extraAdultsAllowed) === 1 ? 'adult' : 'adults').'.';
        }

        $usedExtraByAdults = max(0, $adults - $this->adultLimit());
        $remainingExtra = max(0, $extraCap - $usedExtraByAdults);
        $unusedAdultSlots = max(0, $this->adultLimit() - $adults);
        $maxChildrenAllowed = $this->childLimit() + $unusedAdultSlots + $remainingExtra;

        if ($children > $maxChildrenAllowed) {
            return "{$this->unit_number} fits {$this->partyLabel()}. Choose fewer children or another unit.";
        }

        // Enforce age-restricted extra kid slots when guest ages are supplied
        $extraChildrenNeeded = max(0, $children - ($this->childLimit() + $unusedAdultSlots));
        if ($extraChildrenNeeded > 0 && $extraMaxAge !== null && $guestAges !== []) {
            $numericAges = array_values(array_filter($guestAges, fn ($a) => $a !== null && is_numeric($a)));
            if ($numericAges !== []) {
                $qualifyingKids = count(array_filter($numericAges, fn ($a) => (int) $a <= $extraMaxAge));
                if ($qualifyingKids < $extraChildrenNeeded) {
                    return "{$this->unit_number} allows {$extraChildrenNeeded} extra ".($extraChildrenNeeded === 1 ? 'kid' : 'kids')." aged {$extraMaxAge} years old & below only. Please check guest ages or add another room.";
                }
            }
        }

        return null;
    }

    public function hourlyRate(): float
    {
        if ($this->price_per_hour !== null && $this->price_per_hour !== '') {
            return round((float) $this->price_per_hour, 2);
        }

        return round((float) $this->price_per_night / 12, 2);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    // ──────────────────────────────────────────────────────────
    // HELPERS
    // ──────────────────────────────────────────────────────────

    public function getTypeLabelAttribute(): string
    {
        return match ($this->unit_type) {
            'room' => 'Room',
            'cottage' => 'Cottage',
            default => ucfirst($this->unit_type),
        };
    }

    public function getVariantLabelAttribute(): string
    {
        return UnitVariant::labelFor($this->variant);
    }

    public function isDeluxeVariant(): bool
    {
        return UnitVariant::isDeluxe($this->variant);
    }

    public function getFirstImageAttribute(): ?string
    {
        if (! empty($this->images) && is_array($this->images)) {
            return $this->images[0];
        }

        return null;
    }

    // ──────────────────────────────────────────────────────────
    // QUERY SCOPES
    // ──────────────────────────────────────────────────────────

    public function scopeAvailable($query)
    {
        return $query->where('is_available', true);
    }

    public function hasScheduledUnavailability(): bool
    {
        return in_array($this->status, [self::STATUS_UNDER_MAINTENANCE, self::STATUS_UNAVAILABLE], true)
            && $this->unavailable_from !== null;
    }

    public function unavailableUntilDate(): ?\Carbon\Carbon
    {
        if (! $this->unavailable_from) {
            return null;
        }

        return ($this->unavailable_until ?? $this->unavailable_from)->copy()->startOfDay();
    }

    public function unavailableDateRangeLabel(): ?string
    {
        if (! $this->hasScheduledUnavailability()) {
            return null;
        }
        $from = $this->unavailable_from->format('m/d/Y');
        $until = $this->unavailableUntilDate()->format('m/d/Y');

        return $from === $until ? $from : "{$from} – {$until}";
    }

    /**
     * Whether this unit's scheduled unavailability overlaps a requested [checkIn, checkOut) stay.
     */
    public function isBlockedOnDates(string $checkIn, ?string $checkOut = null): bool
    {
        if (! $this->hasScheduledUnavailability()) {
            return false;
        }
        $blockFrom = $this->unavailable_from->copy()->startOfDay();
        $blockUntilExclusive = $this->unavailableUntilDate()->copy()->addDay();
        $reqIn = \Carbon\Carbon::parse($checkIn)->startOfDay();
        $reqOut = $checkOut ? \Carbon\Carbon::parse($checkOut)->startOfDay() : $reqIn->copy()->addDay();
        if ($reqOut->lte($reqIn)) {
            $reqOut = $reqIn->copy()->addDay();
        }

        return $reqIn->lt($blockUntilExclusive) && $reqOut->gt($blockFrom);
    }

    /**
     * True when an active reservation occupies this room or cottage on a specific date.
     */
    public function isBookedOn(?string $date = null): bool
    {
        $day = $date ? \Carbon\Carbon::parse($date)->toDateString() : now()->toDateString();

        return $this->bookings()
            ->whereIn('status', Booking::ACTIVE_STATUSES)
            ->where(function ($q) use ($day) {
                $q->where(function ($nightly) use ($day) {
                    $nightly->where(fn ($t) => $t->whereNull('stay_type')->orWhere('stay_type', '!=', 'hour'))
                        ->whereDate('check_in_date', '<=', $day)
                        ->where(function ($out) use ($day) {
                            $out->whereDate('check_out_date', '>', $day)
                                ->orWhere(function ($sameDay) use ($day) {
                                    $sameDay->whereNull('check_out_date')->whereDate('booking_date', '=', $day);
                                });
                        });
                })->orWhere(function ($hourly) use ($day) {
                    $hourly->where('stay_type', 'hour')
                        ->whereDate('check_in_date', '=', $day);
                });
            })
            ->exists();
    }

    public function availabilityStatus(?string $date = null): string
    {
        return $this->effectiveStatus($date);
    }

    public function effectiveStatus(?string $date = null): string
    {
        $day = $date ? \Carbon\Carbon::parse($date)->startOfDay() : now()->startOfDay();

        if (! $this->is_available) {
            return in_array($this->status, [self::STATUS_UNDER_MAINTENANCE, self::STATUS_UNAVAILABLE], true)
                ? $this->status
                : self::STATUS_UNAVAILABLE;
        }
        if ($this->hasScheduledUnavailability()) {
            $from = $this->unavailable_from->copy()->startOfDay();
            $until = $this->unavailableUntilDate();
            if ($day->betweenIncluded($from, $until)) {
                return $this->status;
            }
        }
        if ($this->isBookedOn($day->toDateString())) {
            return self::STATUS_UNAVAILABLE;
        }

        return self::STATUS_AVAILABLE;
    }

    public function statusLabel(?string $date = null): string
    {
        $day = $date ? \Carbon\Carbon::parse($date)->startOfDay() : now()->startOfDay();

        if (! $this->is_available) {
            return match ($this->effectiveStatus($day->toDateString())) {
                self::STATUS_UNDER_MAINTENANCE => 'Under Maintenance',
                self::STATUS_UNAVAILABLE => 'Unavailable',
                default => 'Available',
            };
        }
        if ($this->hasScheduledUnavailability()) {
            $from = $this->unavailable_from->copy()->startOfDay();
            $until = $this->unavailableUntilDate();
            if ($day->betweenIncluded($from, $until)) {
                return $this->status === self::STATUS_UNDER_MAINTENANCE ? 'Under Maintenance' : 'Unavailable';
            }
            if ($this->isBookedOn($day->toDateString())) {
                return 'Unavailable';
            }

            return $this->status === self::STATUS_UNDER_MAINTENANCE ? 'Scheduled Maintenance' : 'Scheduled Unavailable';
        }
        if ($this->isBookedOn($day->toDateString())) {
            return 'Unavailable';
        }

        return 'Available';
    }

    public function activeOrUpcomingBookings()
    {
        $today = now()->toDateString();

        return $this->bookings()
            ->whereIn('status', Booking::ACTIVE_STATUSES)
            ->where(function ($q) use ($today) {
                $q->whereDate('check_out_date', '>=', $today)
                    ->orWhere(function ($q2) use ($today) {
                        $q2->whereNull('check_out_date')->whereDate('booking_date', '>=', $today);
                    });
            });
    }

    public function hasActiveOrUpcomingBookings(): bool
    {
        return $this->activeOrUpcomingBookings()->exists();
    }

    public function nextAvailableDate(int $maxLookAheadDays = 90): ?string
    {
        if (! $this->is_available) {
            return null;
        }

        $today = now()->startOfDay();
        $bookings = $this->activeOrUpcomingBookings()
            ->get(['booking_date', 'check_in_date', 'check_out_date', 'stay_type']);

        for ($i = 0; $i < $maxLookAheadDays; $i++) {
            $day = $today->copy()->addDays($i)->toDateString();
            $blocked = $bookings->contains(function (Booking $b) use ($day) {
                $in = ($b->check_in_date ?? $b->booking_date)?->toDateString();
                $out = $b->check_out_date?->toDateString()
                    ?? ($in ? \Carbon\Carbon::parse($in)->addDay()->toDateString() : null);

                return $in && $out && $day >= $in && $day < $out;
            });
            if (! $blocked) {
                return $day;
            }
        }

        return null;
    }

    public function scopeRooms($query)
    {
        return $query->where('unit_type', 'room');
    }

    public function scopeCottages($query)
    {
        return $query->where('unit_type', 'cottage');
    }

    public function scopeNormal($query)
    {
        $slugs = UnitVariant::ready()
            ? UnitVariant::query()->where('is_deluxe', false)->pluck('slug')->all()
            : ['normal'];

        return $query->whereIn('variant', $slugs ?: ['normal']);
    }

    public function scopePremium($query)
    {
        $slugs = UnitVariant::ready()
            ? UnitVariant::query()->where('is_deluxe', true)->pluck('slug')->all()
            : ['premium'];

        return $query->whereIn('variant', $slugs ?: ['premium']);
    }
}
