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

    public const SCOPE_ENTIRE_BOOKING = 'entire_booking';
    public const SCOPE_PER_ID_SINGLE_UNIT = 'per_id_single_unit';
    public const SCOPE_PER_ELIGIBLE_GUEST_SHARE = 'per_eligible_guest_share';

    /** @return array<string, string> */
    public static function scopeOptions(): array
    {
        return [
            self::SCOPE_ENTIRE_BOOKING => 'Entire Booking (Promos & Group Deals)',
            self::SCOPE_PER_ID_SINGLE_UNIT => '1 Room / Cottage per Verified ID (Senior / PWD)',
            self::SCOPE_PER_ELIGIBLE_GUEST_SHARE => 'Per Eligible Guest Share (Proportional by Guest Count)',
        ];
    }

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
        'discount_scope',
        'max_units_per_id',
        'max_discount_amount',
        'cottage_proportional',
        'min_amount',
        'max_bookings',
        'valid_from',
        'valid_until',
        'requires_id',
        'required_verification_ids',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'min_amount' => 'decimal:2',
            'max_units_per_id' => 'integer',
            'max_discount_amount' => 'decimal:2',
            'cottage_proportional' => 'boolean',
            'max_bookings' => 'integer',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'requires_id' => 'boolean',
            'required_verification_ids' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Automatically determine the required ID / document label from the discount name.
     */
    public static function inferRequiredIdLabel(?string $name): string
    {
        $n = strtolower(trim((string) $name));
        if ($n === '') {
            return 'Government-Issued ID';
        }
        if (str_contains($n, 'senior') || str_contains($n, 'osca') || str_contains($n, 'elder')) {
            return 'Senior Citizen ID';
        }
        if (str_contains($n, 'pwd') || str_contains($n, 'disab')) {
            return 'PWD ID';
        }
        if (str_contains($n, 'student') || str_contains($n, 'school') || str_contains($n, 'scholar')) {
            return 'Student ID';
        }
        if (str_contains($n, 'athlete') || str_contains($n, 'coach') || str_contains($n, 'pnstm')) {
            return 'PNSTM / Athlete ID';
        }
        if (str_contains($n, 'birth')) {
            return 'Government-Issued ID / Birth Certificate';
        }
        if (str_contains($n, 'corporate') || str_contains($n, 'partner') || str_contains($n, 'company') || str_contains($n, 'employee') || str_contains($n, 'staff')) {
            return 'Company / Partner ID';
        }
        if (str_contains($n, 'military') || str_contains($n, 'afp') || str_contains($n, 'pnp') || str_contains($n, 'frontliner') || str_contains($n, 'teacher') || str_contains($n, 'gov')) {
            return 'Official / Employment ID';
        }

        return 'Government-Issued ID';
    }

    /**
     * Automatically resolve (or create) the matching DiscountVerificationType IDs
     * based on the discount name whenever ID verification is required.
     *
     * @return list<int>|null
     */
    public static function resolveAutomaticVerificationIds(string $name, bool $requiresId): ?array
    {
        if (! $requiresId || ! DiscountVerificationType::ready()) {
            return null;
        }

        $label = self::inferRequiredIdLabel($name);
        $existing = DiscountVerificationType::query()
            ->whereRaw('LOWER(name) = ?', [strtolower($label)])
            ->first();

        if (! $existing) {
            $existing = DiscountVerificationType::create([
                'name' => $label,
                'slug' => DiscountVerificationType::uniqueSlug($label),
                'description' => 'Automatically assigned for ' . $label . ' verification.',
                'is_active' => true,
                'sort_order' => (int) DiscountVerificationType::query()->max('sort_order') + 1,
            ]);
        }

        return [(int) $existing->id];
    }

    /** @return string[] */
    public function requiredVerificationLabels(): array
    {
        if (! $this->requires_id) {
            return [];
        }

        $ids = is_array($this->required_verification_ids) ? array_filter(array_map('intval', $this->required_verification_ids)) : [];
        if ($ids !== [] && DiscountVerificationType::ready()) {
            $labels = DiscountVerificationType::query()
                ->whereIn('id', $ids)
                ->orderBy('sort_order')
                ->pluck('name')
                ->all();
            if ($labels !== []) {
                return $labels;
            }
        }

        return [self::inferRequiredIdLabel($this->name)];
    }

    public function requiredIdSummary(): ?string
    {
        if (! $this->requires_id) {
            return null;
        }

        $labels = $this->requiredVerificationLabels();

        return $labels !== [] ? implode(', ', $labels) : self::inferRequiredIdLabel($this->name);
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

    public function effectiveScope(): string
    {
        $scope = (string) ($this->discount_scope ?? '');
        if (in_array($scope, [
            self::SCOPE_ENTIRE_BOOKING,
            self::SCOPE_PER_ID_SINGLE_UNIT,
            self::SCOPE_PER_ELIGIBLE_GUEST_SHARE,
        ], true)) {
            return $scope;
        }

        return $this->requires_id ? self::SCOPE_PER_ID_SINGLE_UNIT : self::SCOPE_ENTIRE_BOOKING;
    }

    public function isSeniorCitizen(): bool
    {
        $n = strtolower(trim((string) $this->name));

        return str_contains($n, 'senior') || str_contains($n, 'osca') || str_contains($n, 'elder');
    }

    public function isPwd(): bool
    {
        $n = strtolower(trim((string) $this->name));

        return str_contains($n, 'pwd') || str_contains($n, 'disab');
    }

    /**
     * Senior Citizen and PWD discounts are statutory guest classifications
     * and must always be handled under Guest Classification, never under Reservation Promotions.
     */
    public function isStatutoryGuestDiscount(): bool
    {
        return $this->isSeniorCitizen() || $this->isPwd();
    }

    /**
     * Personal guest categories (Student, Birthday, National Athlete/Coach) that
     * classify under Guest Classification when configured to require individual ID verification.
     */
    public function isPersonalGuestDiscountName(): bool
    {
        $n = strtolower(trim((string) $this->name));

        return str_contains($n, 'student')
            || str_contains($n, 'school')
            || str_contains($n, 'scholar')
            || str_contains($n, 'birth')
            || str_contains($n, 'athlete')
            || str_contains($n, 'coach')
            || str_contains($n, 'pnstm');
    }

    /**
     * Whether this discount belongs in Guest Classification (per-guest eligibility / scope)
     * rather than Reservation Promotions (reservation-wide entire_booking scope).
     * Student, Birthday, and other discounts follow their configured scope & eligibility.
     */
    public function isGuestClassificationDiscount(): bool
    {
        if ($this->isStatutoryGuestDiscount()) {
            return true;
        }

        if ($this->effectiveScope() !== self::SCOPE_ENTIRE_BOOKING) {
            return true;
        }

        return (bool) $this->requires_id && $this->isPersonalGuestDiscountName();
    }

    /**
     * Whether this discount belongs in the Reservation Promotions (Optional) dropdown.
     * Strictly disjoint from Guest Classification so no discount is ever duplicated.
     */
    public function isReservationPromotion(): bool
    {
        return ! $this->isGuestClassificationDiscount();
    }

    /**
     * Determine whether two discounts compete for / overlap on the same qualifying charge bucket,
     * mirroring DiscountClaimPricing::bucket() / benefits().
     *
     * @param  string[]  $unitTypes
     */
    public function overlapsQualifyingCharge(self $other, array $unitTypes = []): bool
    {
        $a = strtolower(trim((string) ($this->applies_to ?: 'all')));
        $b = strtolower(trim((string) ($other->applies_to ?: 'all')));

        if ($a === 'all' || $b === 'all') {
            return true;
        }

        if ($a === $b) {
            return true;
        }

        return false;
    }

    /**
     * Early eligibility evaluation for reservation promotions across tourist and admin booking flows.
     *
     * @param  array{
     *     unit_types?: string[],
     *     gross_subtotal?: float,
     *     room_subtotal?: float,
     *     cottage_subtotal?: float,
     *     activity_total?: float,
     *     guest_discounts?: iterable<self>,
     *     at?: ?Carbon
     * }  $context
     * @return array{eligible: bool, reason: ?string}
     */
    public function evaluatePromotionEligibility(array $context = []): array
    {
        $at = $context['at'] ?? now();
        $today = $at->copy()->startOfDay();

        if (! $this->is_active) {
            return ['eligible' => false, 'reason' => "{$this->name} is currently inactive."];
        }
        if ($this->valid_from && $today->lt($this->valid_from->copy()->startOfDay())) {
            return ['eligible' => false, 'reason' => "{$this->name} starts on {$this->valid_from->format('m/d/Y')}."];
        }
        if ($this->valid_until && $today->gt($this->valid_until->copy()->startOfDay())) {
            return ['eligible' => false, 'reason' => "{$this->name} expired on {$this->valid_until->format('m/d/Y')}."];
        }
        if ($this->hasReachedLimit()) {
            return ['eligible' => false, 'reason' => "{$this->name} has reached its booking limit."];
        }

        $unitTypes = array_values(array_unique(array_filter(array_map(
            fn ($t) => strtolower(trim((string) $t)),
            (array) ($context['unit_types'] ?? [])
        ))));
        $appliesTo = strtolower(trim((string) ($this->applies_to ?: 'all')));
        $roomSub = round((float) ($context['room_subtotal'] ?? 0), 2);
        $cottageSub = round((float) ($context['cottage_subtotal'] ?? 0), 2);
        $actTotal = round((float) ($context['activity_total'] ?? 0), 2);
        $grossSub = round((float) ($context['gross_subtotal'] ?? ($roomSub + $cottageSub + $actTotal)), 2);

        if ($appliesTo === 'room' && $unitTypes !== [] && ! in_array('room', $unitTypes, true)) {
            return ['eligible' => false, 'reason' => "{$this->name} applies to room bookings only."];
        }
        if ($appliesTo === 'cottage' && $unitTypes !== [] && ! in_array('cottage', $unitTypes, true)) {
            return ['eligible' => false, 'reason' => "{$this->name} applies to cottage bookings only."];
        }
        if ($appliesTo === 'activity' && array_key_exists('activity_total', $context) && $actTotal <= 0) {
            return ['eligible' => false, 'reason' => "Add a paid activity to use {$this->name}."];
        }

        $qualifyingSub = match ($appliesTo) {
            'room' => $roomSub,
            'cottage' => $cottageSub,
            'activity' => $actTotal,
            default => $grossSub,
        };
        $minAmt = round((float) ($this->min_amount ?? 0), 2);
        if ($minAmt > 0 && array_key_exists('gross_subtotal', $context) && $qualifyingSub < $minAmt) {
            return [
                'eligible' => false,
                'reason' => "{$this->name} requires a minimum booking amount of ₱" . number_format($minAmt, 2) . '.',
            ];
        }

        foreach ((array) ($context['guest_discounts'] ?? []) as $guestDiscount) {
            if ($guestDiscount instanceof self && $this->overlapsQualifyingCharge($guestDiscount, $unitTypes)) {
                return [
                    'eligible' => false,
                    'reason' => "{$this->name} cannot be combined with guest classification discounts ({$guestDiscount->name}) on the same qualifying charge.",
                ];
            }
        }

        return ['eligible' => true, 'reason' => null];
    }

    public function scopeLabel(): string
    {
        return match ($this->effectiveScope()) {
            self::SCOPE_PER_ID_SINGLE_UNIT => '1 room per verified ID',
            self::SCOPE_PER_ELIGIBLE_GUEST_SHARE => 'Proportional per eligible guest',
            default => 'Entire booking',
        };
    }

    public function maxUnitsPerId(): int
    {
        return max(1, (int) ($this->max_units_per_id ?? 1));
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

    public function usesProportionalForUnit(?string $unitType = null): bool
    {
        if ($this->effectiveScope() === self::SCOPE_PER_ELIGIBLE_GUEST_SHARE) {
            return true;
        }

        return $unitType === 'cottage' && (bool) ($this->cottage_proportional ?? false);
    }

    public function computeAmount(float $subtotal, int $totalGuests = 1, int $eligibleGuests = 1, ?string $unitType = null): float
    {
        if ($subtotal <= 0 || ! $this->isCurrentlyValid()) {
            return 0.0;
        }
        if ((float) $this->min_amount > 0 && $subtotal < (float) $this->min_amount) {
            return 0.0;
        }

        $effectiveBase = $subtotal;
        if ($this->usesProportionalForUnit($unitType)) {
            $guests = max(1, $totalGuests);
            $eligible = max(1, min($guests, $eligibleGuests));
            $effectiveBase = round($subtotal * ($eligible / $guests), 2);
        }

        if ($this->type === self::TYPE_FIXED) {
            $raw = round(min($effectiveBase, max(0.0, (float) $this->value)), 2);
        } else {
            $pct = min(100.0, max(0.0, (float) $this->value));
            $raw = round($effectiveBase * ($pct / 100), 2);
        }

        $cap = $this->max_discount_amount !== null ? (float) $this->max_discount_amount : 0.0;
        if ($cap > 0) {
            $raw = round(min($raw, $cap), 2);
        }

        return max(0.0, $raw);
    }
}
