<?php

namespace App\Services\Pricing;

use App\Exceptions\InvalidBookingTransitionException;
use App\Models\Booking;
use App\Models\BookingDiscountClaim;
use App\Models\Discount;
use App\Models\TaxConfiguration;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class DiscountClaimPricing
{
    /**
     * Inspect the booking's frozen tax configuration snapshot.
     *
     * @return array{registration_type: string, pricing_method: string, rate: float, charges_vat: bool, is_exclusive: bool}
     */
    public function taxSettings(Booking $booking): array
    {
        $snapshotTax = is_array($booking->price_breakdown['tax'] ?? null) ? $booking->price_breakdown['tax'] : [];
        $registrationType = (string) ($booking->tax_registration_type ?? $snapshotTax['registration_type'] ?? TaxConfiguration::TYPE_NON_VAT);
        $pricingMethod = (string) ($booking->tax_pricing_method ?? $snapshotTax['pricing_method'] ?? TaxConfiguration::METHOD_INCLUSIVE);
        $rate = max(0.0, (float) ($booking->tax_rate_applied ?? $snapshotTax['rate'] ?? 0));
        $chargesVat = $registrationType === TaxConfiguration::TYPE_VAT && $rate > 0;
        $isExclusive = $pricingMethod === TaxConfiguration::METHOD_EXCLUSIVE;

        return [
            'registration_type' => $registrationType,
            'pricing_method' => $pricingMethod,
            'rate' => $chargesVat ? $rate : 0.0,
            'charges_vat' => $chargesVat,
            'is_exclusive' => $isExclusive,
        ];
    }

    /**
     * Only statutory Senior Citizen and PWD discounts qualify for Philippine VAT exemption.
     */
    public function isVatExemptClaim(BookingDiscountClaim|Discount $item): bool
    {
        if ($item instanceof Discount) {
            return $item->isStatutoryGuestDiscount();
        }

        if ($item->relationLoaded('discount') && $item->discount) {
            return $item->discount->isStatutoryGuestDiscount();
        }

        if ($item->discount_id && ($model = Discount::find($item->discount_id))) {
            return $model->isStatutoryGuestDiscount();
        }

        $n = strtolower(trim((string) $item->discount_name));

        return str_contains($n, 'senior')
            || str_contains($n, 'osca')
            || str_contains($n, 'elder')
            || str_contains($n, 'pwd')
            || str_contains($n, 'disab');
    }

    public function vatDivisor(float $rate): BigDecimal
    {
        return BigDecimal::of(1)->plus(
            BigDecimal::fromFloatShortest(max(0.0, $rate))->dividedBy(100, 6, RoundingMode::HalfUp)
        );
    }

    /**
     * Split a VAT-inclusive centavo amount into VAT-exclusive amount and VAT component
     * using consistent centavo HalfUp rounding (e.g. amount / 1.12).
     *
     * @return array{vat_exclusive_centavos: int, vat_centavos: int}
     */
    public function extractVatExclusive(int $vatInclusiveCentavos, float $rate): array
    {
        $amount = max(0, $vatInclusiveCentavos);
        if ($amount <= 0 || $rate <= 0) {
            return ['vat_exclusive_centavos' => $amount, 'vat_centavos' => 0];
        }

        $vatExcl = BigDecimal::of($amount)
            ->dividedBy($this->vatDivisor($rate), 0, RoundingMode::HalfUp)
            ->toInt();
        $vatExcl = max(0, min($amount, $vatExcl));

        return [
            'vat_exclusive_centavos' => $vatExcl,
            'vat_centavos' => $amount - $vatExcl,
        ];
    }

    /**
     * Compute VAT added on top of a VAT-exclusive centavo amount using HalfUp rounding.
     */
    public function computeVatExclusiveTax(int $vatExclusiveCentavos, float $rate): int
    {
        $amount = max(0, $vatExclusiveCentavos);
        if ($amount <= 0 || $rate <= 0) {
            return 0;
        }

        return BigDecimal::of($amount)
            ->multipliedBy(BigDecimal::fromFloatShortest($rate))
            ->dividedBy(100, 0, RoundingMode::HalfUp)
            ->toInt();
    }

    /**
     * Compute the statutory/claim benefit on a verified qualifying charge (in centavos).
     *
     * - VAT-inclusive Senior/PWD:
     *   VAT-exclusive = Qualifying / (1 + rate/100)
     *   VAT exemption = Qualifying - VAT-exclusive
     *   Statutory discount = VAT-exclusive * rate% (or fixed/capped)
     * - VAT-exclusive Senior/PWD:
     *   Qualifying is already VAT-exclusive (do NOT divide by 1.12 again)
     *   Statutory discount = Qualifying * rate% (or fixed/capped)
     *   VAT waived = Qualifying * vat_rate% (never added to total, never subtracted twice)
     * - Non-VAT or non-statutory discounts (Student, Birthday, etc.):
     *   No VAT exemption; discount applies directly to qualifying basis.
     *
     * @return array{
     *   is_vat_exempt: bool,
     *   qualifying_centavos: int,
     *   vat_exclusive_basis_centavos: int,
     *   statutory_discount_centavos: int,
     *   tax_exemption_centavos: int,
     *   vat_waived_centavos: int,
     *   exempt_qualifying_centavos: int,
     *   vat_exempt_sales_centavos: int,
     *   effective_savings_centavos: int
     * }
     */
    public function computeClaimBenefit(Booking $booking, BookingDiscountClaim|Discount $claim, int $qualifyingCentavos): array
    {
        $qualifying = max(0, $qualifyingCentavos);
        $tax = $this->taxSettings($booking);
        $isVatExempt = $tax['charges_vat'] && $this->isVatExemptClaim($claim);

        if ($qualifying <= 0) {
            return [
                'is_vat_exempt' => $isVatExempt,
                'qualifying_centavos' => 0,
                'vat_exclusive_basis_centavos' => 0,
                'statutory_discount_centavos' => 0,
                'tax_exemption_centavos' => 0,
                'vat_waived_centavos' => 0,
                'exempt_qualifying_centavos' => 0,
                'vat_exempt_sales_centavos' => 0,
                'effective_savings_centavos' => 0,
            ];
        }

        if ($isVatExempt && ! $tax['is_exclusive']) {
            $split = $this->extractVatExclusive($qualifying, $tax['rate']);
            $vatExcl = $split['vat_exclusive_centavos'];
            $vatExempt = $split['vat_centavos'];
            $discount = $this->amountFor($claim, $vatExcl);
            $exemptSales = max(0, $vatExcl - $discount);

            return [
                'is_vat_exempt' => true,
                'qualifying_centavos' => $qualifying,
                'vat_exclusive_basis_centavos' => $vatExcl,
                'statutory_discount_centavos' => $discount,
                'tax_exemption_centavos' => $vatExempt,
                'vat_waived_centavos' => 0,
                'exempt_qualifying_centavos' => $qualifying,
                'vat_exempt_sales_centavos' => $exemptSales,
                'effective_savings_centavos' => $vatExempt + $discount,
            ];
        }

        if ($isVatExempt && $tax['is_exclusive']) {
            $discount = $this->amountFor($claim, $qualifying);
            $vatWaived = $this->computeVatExclusiveTax($qualifying, $tax['rate']);
            $exemptSales = max(0, $qualifying - $discount);

            return [
                'is_vat_exempt' => true,
                'qualifying_centavos' => $qualifying,
                'vat_exclusive_basis_centavos' => $qualifying,
                'statutory_discount_centavos' => $discount,
                'tax_exemption_centavos' => 0,
                'vat_waived_centavos' => $vatWaived,
                'exempt_qualifying_centavos' => $qualifying,
                'vat_exempt_sales_centavos' => $exemptSales,
                'effective_savings_centavos' => $discount + $vatWaived,
            ];
        }

        $discount = $this->amountFor($claim, $qualifying);
        $effectiveSavings = $tax['charges_vat'] && $tax['is_exclusive']
            ? $discount + $this->computeVatExclusiveTax($discount, $tax['rate'])
            : $discount;

        return [
            'is_vat_exempt' => false,
            'qualifying_centavos' => $qualifying,
            'vat_exclusive_basis_centavos' => $qualifying,
            'statutory_discount_centavos' => $discount,
            'tax_exemption_centavos' => 0,
            'vat_waived_centavos' => 0,
            'exempt_qualifying_centavos' => 0,
            'vat_exempt_sales_centavos' => 0,
            'effective_savings_centavos' => $effectiveSavings,
        ];
    }

    public function basis(Booking $booking, BookingDiscountClaim $claim, ?int $selected, ?string $note): array
    {
        $guest = $booking->guests()->where('booking_discount_claim_id', $claim->id)->first();
        if (! $guest && $booking->guests()->exists()) {
            throw new InvalidBookingTransitionException('Assign the discount claim to a guest on this reservation first.');
        }

        [$stay, $activities] = $this->chargeBases($booking);
        $bucket = $this->bucket($booking, $claim);
        $maximum = match ($bucket) {
            'stay' => $stay,
            'activity' => $activities,
            'all' => $stay + $activities,
            default => 0,
        };

        if ($selected === null && $booking->guests_count > 1) {
            throw new InvalidBookingTransitionException('Enter the verified eligible charge amount and the calculation basis for the shared accommodation.');
        }
        if ($selected !== null && trim((string) $note) === '') {
            throw new InvalidBookingTransitionException('Explain the calculation basis for the eligible charge amount.');
        }
        $selected ??= $maximum;
        if ($selected <= 0 || $selected > $maximum) {
            throw new InvalidBookingTransitionException('The verified eligible amount must be within the qualifying charge.');
        }

        return ['amount_centavos' => $selected, 'bucket' => $bucket, 'guest_id' => $guest?->id, 'note' => $note];
    }

    public function chargeBases(Booking $booking): array
    {
        $extra = $booking->activities->sum(fn ($line) => BookingFinancials::centavos($line->lineTotal()));
        $fees = (int) ($booking->policy_snapshot['reschedule_fee_centavos'] ?? 0)
            + (int) ($booking->policy_snapshot['modification_fee_centavos'] ?? 0);
        $isExclusive = $booking->tax_pricing_method === TaxConfiguration::METHOD_EXCLUSIVE;
        $exclusiveTax = $isExclusive ? BookingFinancials::centavos($booking->tax_amount) : 0;
        $taxExemption = $isExclusive ? 0 : (int) ($booking->policy_snapshot['tax_exemption_centavos'] ?? 0);
        $total = BookingFinancials::centavos($booking->total_amount)
            + BookingFinancials::centavos($booking->discount_amount)
            + $taxExemption - $exclusiveTax - $fees;

        return [max(0, $total - $extra), min($extra, max(0, $total))];
    }

    public function bucket(Booking $booking, BookingDiscountClaim $claim): ?string
    {
        return match ($claim->discount_applies_to) {
            'activity' => 'activity',
            'room', 'cottage' => $booking->accommodationUnit?->unit_type === $claim->discount_applies_to ? 'stay' : null,
            default => 'all',
        };
    }

    public function amount(BookingDiscountClaim $claim, int $basis): int
    {
        return $this->amountFor($claim, $basis);
    }

    public function amountFor(BookingDiscountClaim|Discount $item, int $basis): int
    {
        $type = $item instanceof Discount ? $item->type : $item->discount_type;
        $value = max(0.0, (float) ($item instanceof Discount ? $item->value : $item->discount_value));
        $cap = BookingFinancials::centavos($item->max_discount_amount);

        $amount = $type === Discount::TYPE_FIXED
            ? BookingFinancials::centavos($value)
            : BigDecimal::of($basis)
                ->multipliedBy(BigDecimal::fromFloatShortest(min(100.0, $value)))
                ->dividedBy(100, 0, RoundingMode::HalfUp)
                ->toInt();

        return min($basis, $cap > 0 ? $cap : $basis, $amount);
    }

    /**
     * Evaluate approved claims vs reservation-wide promotion without stacking or multiplying by guest count.
     * Each bucket ('stay', 'activity', or 'all') picks the single option yielding the highest customer savings.
     */
    public function benefits(Booking $booking, iterable $claims, int $promotion, int $stay, int $activities): array
    {
        $gross = $stay + $activities;
        $tax = $this->taxSettings($booking);
        $promoStay = $gross > 0
            ? BigDecimal::of($promotion)->multipliedBy($stay)->dividedBy($gross, 0, RoundingMode::HalfUp)->toInt()
            : 0;
        $promoActivity = $promotion - $promoStay;

        $promoSavings = function (int $promoCentavos) use ($tax): int {
            if ($promoCentavos <= 0) {
                return 0;
            }

            return $tax['charges_vat'] && $tax['is_exclusive']
                ? $promoCentavos + $this->computeVatExclusiveTax($promoCentavos, $tax['rate'])
                : $promoCentavos;
        };

        $best = ['stay' => null, 'activity' => null, 'all' => null];

        foreach ($claims as $claim) {
            if ($claim->status !== BookingDiscountClaim::STATUS_APPROVED || ! ($bucket = $this->bucket($booking, $claim))) {
                continue;
            }
            $maximum = match ($bucket) { 'stay' => $stay, 'activity' => $activities, default => $gross };
            $basis = $claim->verification_basis['amount_centavos'] ?? null;
            if ($basis === null) {
                $fallbackDiscount = min($maximum, BookingFinancials::centavos($claim->computed_amount));
                $detail = [
                    'is_vat_exempt' => false,
                    'qualifying_centavos' => 0,
                    'vat_exclusive_basis_centavos' => 0,
                    'statutory_discount_centavos' => $fallbackDiscount,
                    'tax_exemption_centavos' => 0,
                    'vat_waived_centavos' => 0,
                    'exempt_qualifying_centavos' => 0,
                    'vat_exempt_sales_centavos' => 0,
                    'effective_savings_centavos' => $promoSavings($fallbackDiscount),
                ];
            } else {
                $detail = $this->computeClaimBenefit($booking, $claim, min($maximum, (int) $basis));
            }

            if ($detail['effective_savings_centavos'] > ($best[$bucket]['effective_savings_centavos'] ?? 0)) {
                $best[$bucket] = $detail + ['id' => $claim->id];
            }
        }

        $chosen = [];
        $chosenDetails = [];
        $promotionDiscount = $promotion;
        $statutoryDiscount = 0;
        $exemptStatutoryDiscount = 0;
        $taxExemption = 0;
        $vatWaived = 0;
        $exemptQualifying = 0;
        $vatExemptSales = 0;
        $splitSavings = $promoSavings($promoStay) + $promoSavings($promoActivity);

        foreach (['stay' => $promoStay, 'activity' => $promoActivity] as $bucket => $promo) {
            if ($best[$bucket] && $best[$bucket]['effective_savings_centavos'] > $promoSavings($promo)) {
                $win = $best[$bucket];
                $chosen[$win['id']] = $win['statutory_discount_centavos'];
                $chosenDetails[$win['id']] = $win;
                $promotionDiscount -= $promo;
                $statutoryDiscount += $win['statutory_discount_centavos'];
                if ($win['is_vat_exempt']) {
                    $exemptStatutoryDiscount += $win['statutory_discount_centavos'];
                }
                $taxExemption += $win['tax_exemption_centavos'];
                $vatWaived += $win['vat_waived_centavos'];
                $exemptQualifying += $win['exempt_qualifying_centavos'];
                $vatExemptSales += $win['vat_exempt_sales_centavos'];
                $splitSavings += $win['effective_savings_centavos'] - $promoSavings($promo);
            }
        }

        if ($best['all'] && $best['all']['effective_savings_centavos'] > $splitSavings) {
            $win = $best['all'];
            $chosen = [$win['id'] => $win['statutory_discount_centavos']];
            $chosenDetails = [$win['id'] => $win];
            $promotionDiscount = 0;
            $statutoryDiscount = $win['statutory_discount_centavos'];
            $exemptStatutoryDiscount = $win['is_vat_exempt'] ? $win['statutory_discount_centavos'] : 0;
            $taxExemption = $win['tax_exemption_centavos'];
            $vatWaived = $win['vat_waived_centavos'];
            $exemptQualifying = $win['exempt_qualifying_centavos'];
            $vatExemptSales = $win['vat_exempt_sales_centavos'];
        }

        $totalDiscount = min($gross, max(0, $promotionDiscount) + $statutoryDiscount);
        $exemptQualifying = min($gross, $exemptQualifying);

        return [
            'total' => $totalDiscount,
            'statutory_discount_centavos' => $statutoryDiscount,
            'exempt_statutory_discount_centavos' => $exemptStatutoryDiscount,
            'promotion_discount_centavos' => max(0, $promotionDiscount),
            'tax_exemption_centavos' => $taxExemption,
            'vat_waived_centavos' => $vatWaived,
            'exempt_qualifying_centavos' => $exemptQualifying,
            'vat_exempt_sales_centavos' => $vatExemptSales,
            'chosen' => $chosen,
            'chosen_details' => $chosenDetails,
        ];
    }

    /**
     * Recompute booking VATable sales, VAT amount, and grand total (excluding historic fees)
     * in exact centavos given gross charge, verified discounts, and statutory VAT-exempt portions.
     *
     * @return array{taxable_centavos: int, tax_centavos: int, total_centavos: int, exempt_sales_centavos: int}
     */
    public function computeNetAndTax(
        Booking $booking,
        int $grossCentavos,
        int $totalDiscountCentavos,
        int $exemptStatutoryDiscountCentavos,
        int $taxExemptionCentavos,
        int $exemptQualifyingCentavos,
        int $vatExemptSalesCentavos
    ): array {
        $tax = $this->taxSettings($booking);
        $gross = max(0, $grossCentavos);
        $nonExemptDiscount = max(0, $totalDiscountCentavos - $exemptStatutoryDiscountCentavos);
        $remainingTaxableGross = max(0, $gross - $exemptQualifyingCentavos - $nonExemptDiscount);

        if ($tax['charges_vat'] && $tax['is_exclusive']) {
            $newTaxable = $remainingTaxableGross;
            $newTax = $this->computeVatExclusiveTax($newTaxable, $tax['rate']);
            $newTotal = max(0, $vatExemptSalesCentavos + $newTaxable + $newTax);

            return [
                'taxable_centavos' => $newTaxable,
                'tax_centavos' => $newTax,
                'total_centavos' => $newTotal,
                'exempt_sales_centavos' => $vatExemptSalesCentavos,
            ];
        }

        if ($tax['charges_vat']) {
            $split = $this->extractVatExclusive($remainingTaxableGross, $tax['rate']);
            $newTaxable = $split['vat_exclusive_centavos'];
            $newTax = $split['vat_centavos'];
            $newTotal = max(0, $vatExemptSalesCentavos + $remainingTaxableGross);

            return [
                'taxable_centavos' => $newTaxable,
                'tax_centavos' => $newTax,
                'total_centavos' => $newTotal,
                'exempt_sales_centavos' => $vatExemptSalesCentavos,
            ];
        }

        $netBase = max(0, $gross - $totalDiscountCentavos);

        return [
            'taxable_centavos' => 0,
            'tax_centavos' => 0,
            'total_centavos' => $netBase,
            'exempt_sales_centavos' => 0,
        ];
    }

    /**
     * Authoritative, read-only financial preview for approving a discount claim.
     * Reuses benefits(), computeNetAndTax(), and BookingFinancials without mutating any records.
     */
    public function previewApproval(Booking $booking, BookingDiscountClaim $claim, ?int $qualifyingCentavos = null): array
    {
        $booking->loadMissing(['accommodationUnit', 'activities', 'discountClaims.discount', 'guests', 'payment']);
        $claim->loadMissing(['discount']);

        [$stay, $activities] = $this->chargeBases($booking);
        $gross = $stay + $activities;
        $bucket = $this->bucket($booking, $claim);
        $maximum = match ($bucket) {
            'stay' => $stay,
            'activity' => $activities,
            'all' => $gross,
            default => 0,
        };

        $guestsCount = max(1, (int) ($booking->guests_count ?? 1));
        $isMixedOccupancy = $guestsCount > 1;
        $hasGuests = $booking->guests->isNotEmpty();
        $guestAssigned = ! $hasGuests || $booking->guests->contains('booking_discount_claim_id', $claim->id);
        $canReview = $booking->isActive()
            && $booking->cancellationRequest()?->status !== \App\Models\CancellationRequest::PENDING;

        $financialsService = app(BookingFinancials::class);
        $currentGroup = $financialsService->forBooking($booking, true)['financials'];
        $currentSingle = $financialsService->forBooking($booking, false)['financials'];
        $otherUnitsTotal = max(0, $currentGroup['booking_total_centavos'] - $currentSingle['booking_total_centavos']);
        $verifiedPaid = $currentGroup['verified_payments_centavos'];
        $completedRefunds = $currentGroup['completed_refunds_centavos'];
        $totalPaid = max(0, $verifiedPaid - $completedRefunds);

        $tax = $this->taxSettings($booking);
        $isVatExemptType = $tax['charges_vat'] && $this->isVatExemptClaim($claim);
        $discountLabel = trim($claim->discount_name.($claim->formattedValue() !== '' ? ' ('.$claim->formattedValue().')' : ''));

        $blockedReason = null;
        if (! $canReview) {
            $blockedReason = 'Discount review is unavailable for this reservation.';
        } elseif (! $guestAssigned) {
            $blockedReason = 'Assign this claim to a guest on this reservation first.';
        } elseif ($maximum <= 0) {
            $blockedReason = 'This discount does not apply to this reservation\'s charges.';
        }

        $basePayload = [
            'claim_id' => (int) $claim->id,
            'booking_id' => (int) $booking->id,
            'is_mixed_occupancy' => $isMixedOccupancy,
            'guests_count' => $guestsCount,
            'discount_label' => $discountLabel,
            'is_vat_exempt' => $isVatExemptType,
            'tax_pricing_method' => $tax['pricing_method'],
            'accommodation_price_centavos' => $stay,
            'additional_charges_centavos' => $activities,
            'max_qualifying_centavos' => $maximum,
            'qualifying_charge_centavos' => $isMixedOccupancy ? $qualifyingCentavos : $maximum,
            'current_booking_total_centavos' => $currentGroup['booking_total_centavos'],
            'total_paid_centavos' => $totalPaid,
            'can_approve' => $blockedReason === null,
            'blocked_reason' => $blockedReason,
            'needs_qualifying_amount' => false,
        ];

        if ($blockedReason !== null) {
            return array_merge($basePayload, [
                'vat_exemption_centavos' => 0,
                'is_vat_waived' => false,
                'statutory_discount_centavos' => 0,
                'promotion_discount_centavos' => $currentSingle['promotion_discount_centavos'],
                'total_savings_centavos' => 0,
                'additional_savings_centavos' => 0,
                'updated_booking_total_centavos' => $currentGroup['booking_total_centavos'],
                'remaining_balance_centavos' => $currentGroup['remaining_balance_centavos'],
                'overpayment_centavos' => $currentGroup['overpayment_centavos'],
                'replaces_existing_promotion' => false,
                'existing_promotion_is_higher' => false,
                'already_covered_by_approved_claim' => false,
                'policy_note' => null,
            ]);
        }

        $selected = $isMixedOccupancy ? $qualifyingCentavos : $maximum;
        if ($selected === null) {
            return array_merge($basePayload, [
                'needs_qualifying_amount' => true,
                'vat_exemption_centavos' => 0,
                'is_vat_waived' => false,
                'statutory_discount_centavos' => 0,
                'promotion_discount_centavos' => $currentSingle['promotion_discount_centavos'],
                'total_savings_centavos' => 0,
                'additional_savings_centavos' => 0,
                'updated_booking_total_centavos' => $currentGroup['booking_total_centavos'],
                'remaining_balance_centavos' => $currentGroup['remaining_balance_centavos'],
                'overpayment_centavos' => $currentGroup['overpayment_centavos'],
                'replaces_existing_promotion' => false,
                'existing_promotion_is_higher' => false,
                'already_covered_by_approved_claim' => false,
                'policy_note' => null,
            ]);
        }

        if ($selected <= 0 || $selected > $maximum) {
            throw new InvalidBookingTransitionException('The verified eligible amount must be within the qualifying charge.');
        }

        $claims = $booking->discountClaims->sortBy('id')->values();
        $promotion = (int) ($booking->policy_snapshot['commercial_discount_centavos'] ?? max(0,
            BookingFinancials::centavos($booking->discount_amount)
                - $claims->sum(fn (BookingDiscountClaim $c) => BookingFinancials::centavos($c->computed_amount))));

        $beforeApproval = $this->benefits($booking, $claims, $promotion, $stay, $activities);

        $simulatedClaims = $claims->map(function (BookingDiscountClaim $item) use ($claim, $selected, $bucket) {
            $clone = clone $item;
            if ((int) $clone->id === (int) $claim->id) {
                $clone->status = BookingDiscountClaim::STATUS_APPROVED;
                $clone->verification_basis = [
                    'amount_centavos' => $selected,
                    'bucket' => $bucket,
                ];
            }

            return $clone;
        });

        $afterApproval = $this->benefits($booking, $simulatedClaims, $promotion, $stay, $activities);
        $afterRecalc = $this->computeNetAndTax(
            $booking,
            $gross,
            $afterApproval['total'],
            $afterApproval['exempt_statutory_discount_centavos'],
            $afterApproval['tax_exemption_centavos'],
            $afterApproval['exempt_qualifying_centavos'],
            $afterApproval['vat_exempt_sales_centavos']
        );

        $historicFees = (int) ($booking->policy_snapshot['reschedule_fee_centavos'] ?? 0)
            + (int) ($booking->policy_snapshot['modification_fee_centavos'] ?? 0);
        $updatedThisBookingTotal = $afterRecalc['total_centavos'] + $historicFees;
        $updatedGroupTotal = max(0, $otherUnitsTotal + $updatedThisBookingTotal);
        $balances = $financialsService->balances($updatedGroupTotal, $verifiedPaid, $completedRefunds, 0);

        $vatExemptionDisplay = $afterApproval['tax_exemption_centavos'] > 0
            ? $afterApproval['tax_exemption_centavos']
            : $afterApproval['vat_waived_centavos'];
        $isVatWaived = $afterApproval['tax_exemption_centavos'] === 0 && $afterApproval['vat_waived_centavos'] > 0;
        $claimWon = array_key_exists($claim->id, $afterApproval['chosen']);
        $replacesPromo = $promotion > 0 && $afterApproval['promotion_discount_centavos'] < $promotion;
        $existingPromoHigher = ! $claimWon && $promotion > 0 && $afterApproval['promotion_discount_centavos'] >= $promotion;
        $alreadyCovered = ! $claimWon && ! $existingPromoHigher
            && ($beforeApproval['statutory_discount_centavos'] > 0
                || $beforeApproval['tax_exemption_centavos'] > 0
                || $beforeApproval['vat_waived_centavos'] > 0);

        $totalSavings = $vatExemptionDisplay
            + $afterApproval['statutory_discount_centavos']
            + $afterApproval['promotion_discount_centavos'];
        $additionalSavings = max(0, $currentGroup['booking_total_centavos'] - $updatedGroupTotal);

        $policyNote = null;
        if ($alreadyCovered) {
            $policyNote = 'Another approved discount already covers this charge. Approving verifies this ID without duplicating the discount or VAT exemption.';
        } elseif ($existingPromoHigher) {
            $policyNote = 'The existing promotion (₱'.number_format($promotion / 100, 2).') provides higher savings and remains applied. Discounts do not stack.';
        } elseif ($replacesPromo) {
            $policyNote = 'Replaces the existing ₱'.number_format($promotion / 100, 2).' promotion with the higher statutory benefit (no stacking).';
        }

        return array_merge($basePayload, [
            'qualifying_charge_centavos' => $selected,
            'vat_exemption_centavos' => $vatExemptionDisplay,
            'is_vat_waived' => $isVatWaived,
            'statutory_discount_centavos' => $afterApproval['statutory_discount_centavos'],
            'promotion_discount_centavos' => $afterApproval['promotion_discount_centavos'],
            'total_savings_centavos' => $totalSavings,
            'additional_savings_centavos' => $additionalSavings,
            'updated_booking_total_centavos' => $updatedGroupTotal,
            'remaining_balance_centavos' => $balances['remaining_balance_centavos'],
            'overpayment_centavos' => $balances['overpayment_centavos'],
            'replaces_existing_promotion' => $replacesPromo,
            'existing_promotion_is_higher' => $existingPromoHigher,
            'already_covered_by_approved_claim' => $alreadyCovered,
            'policy_note' => $policyNote,
        ]);
    }
}
