<?php

namespace App\Services\Pricing;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\BookingDiscountClaim;
use App\Models\Discount;
use App\Models\TaxConfiguration;
use App\Support\Pricing\PriceBreakdown;
use Illuminate\Support\Collection;

class BookingChangePricing
{
    public function __construct(private PriceBreakdownService $prices, private DiscountClaimPricing $claims) {}

    public function price(?Booking $item, AccommodationUnit $unit, int $duration, bool $hourly, array $activities, ?Booking $promotionOwner = null, ?array $party = null): PriceBreakdown
    {
        $sameUnit = $item && $item->accommodation_unit_id === $unit->id;
        $tax = $this->historicalTax($item ?? ($party !== null ? $promotionOwner : null));
        $previous = collect($item?->price_breakdown['lines'] ?? []);
        $oldRate = $previous->where('item_category', 'accommodation')->first(fn (array $line) => $line['item_key'] !== 'extra_guests')['unit_price'] ?? null;
        if ($party !== null && $sameUnit && $oldRate === null) {
            $previousDuration = $hourly ? $item->hours_count : $item->nights_count;
            $oldRate = $this->claims->chargeBases($item)[0] / (100 * max(1, (int) $previousDuration));
        }
        $rate = $sameUnit && $oldRate !== null ? $oldRate : ($hourly ? $unit->hourlyRate() : $unit->price_per_night);
        $items = [[
            'key' => 'accommodation', 'category' => 'accommodation', 'description' => $unit->unit_number,
            'quantity' => $duration, 'unit_price' => (float) $rate,
        ]];

        foreach ($previous->where('item_category', 'fee') as $fee) {
            $items[] = [
                'key' => $fee['item_key'], 'category' => 'fee', 'description' => $fee['description'],
                'quantity' => $fee['quantity'], 'unit_price' => $fee['unit_price'],
            ];
        }
        if ($party !== null && ($extra = $unit->extraGuestsCountFor($party['adults'], $party['children'])) > 0) {
            $extraRate = $sameUnit ? ($previous->firstWhere('item_key', 'extra_guests')['unit_price'] ?? $unit->extraGuestFee()) : $unit->extraGuestFee();
            if ($extraRate > 0) {
                $items[] = [
                    'key' => 'extra_guests', 'category' => 'accommodation', 'description' => $unit->unit_number.' extra guests',
                    'quantity' => $extra * ($hourly ? 1 : $duration), 'unit_price' => $extraRate,
                ];
            }
        }
        foreach ($activities as $activity) {
            $items[] = [
                'key' => 'activity_'.($activity['resort_activity_id'] ?? count($items)), 'category' => 'activity',
                'description' => $activity['title'], 'quantity' => $activity['quantity'],
                'unit_price' => $activity['price'],
            ];
        }

        $discount = $item?->discount ?? $promotionOwner?->discount;
        $eligible = array_sum(array_map(fn (array $line) =>
            $discount?->applies_to === 'activity' && $line['category'] !== 'activity' ? 0 : $line['quantity'] * $line['unit_price'], $items));

        $discount = $party === null
            ? $this->discount($item, $unit, $sameUnit, $duration, $hourly, $eligible, $promotionOwner)
            : null;
        $breakdown = $this->prices->calculate($items, $discount, [
            'payment_method' => $item?->payment?->gateway ?? 'cash',
            'payment_plan' => $item?->payment?->metadata['payment_plan'] ?? 'full',
        ], $tax);

        return $party === null ? $this->preserveApprovedVatExemption($item, $sameUnit, $duration, $hourly, $breakdown) : $breakdown;
    }

    public function priceParty(?Booking $item, Booking $lead, AccommodationUnit $unit, PriceBreakdown $base, array $party, Collection $entries, array $originalRoster): array
    {
        $context = new Booking($base->snapshotColumns());
        $context->setRelation('accommodationUnit', $unit);
        $activity = collect($base->lines)->where('item_category', 'activity')
            ->sum(fn (array $line) => BookingFinancials::centavos($line['line_subtotal']));
        $stay = BookingFinancials::centavos($base->subtotal) - $activity;
        [$oldStay, $oldActivity] = $item ? $this->claims->chargeBases($item) : [0, 0];
        $sameUnit = $item && (int) $item->accommodation_unit_id === $unit->id;
        $sameParty = $sameUnit && ! array_diff_key($originalRoster, $party['guests']) && ! array_diff_key($party['guests'], $originalRoster);
        $sameCharges = $sameUnit && [$stay, $activity] === [$oldStay, $oldActivity];
        $promotionModel = $item?->discount ?? $lead->discount;
        $promotion = $this->partyPromotion($item, $promotionModel, $unit, $stay, $activity, $sameCharges);
        $updated = [];
        $claims = [];

        foreach ($entries->sortBy(fn (array $entry) => $entry['claim']->id) as $entry) {
            $claim = clone $entry['claim'];
            $basis = is_array($claim->verification_basis) ? $claim->verification_basis : null;
            $identityVerified = $claim->status === BookingDiscountClaim::STATUS_APPROVED || ($basis['identity_verified'] ?? false);
            if ($identityVerified && (! $sameParty || ! $sameCharges || $claim->booking_id !== $item?->id)) {
                $bucket = $this->claims->bucket($context, $claim);
                $amount = match ($bucket) { 'stay' => $stay, 'activity' => $activity, 'all' => $stay + $activity, default => 0 };
                $oldBucketMax = match ($bucket) { 'stay' => $oldStay, 'activity' => $oldActivity, 'all' => $oldStay + $oldActivity, default => 0 };
                $oldBasisAmount = (int) ($basis['amount_centavos'] ?? 0);
                $verifiedFullUnit = $sameUnit && $sameParty && $oldBucketMax > 0
                    && ($oldBasisAmount >= $oldBucketMax || ($oldBasisAmount === 0 && count($party['guests']) === 1));
                $auto = $amount > 0 && (count($party['guests']) === 1 || $verifiedFullUnit);
                $claim->status = $auto ? BookingDiscountClaim::STATUS_APPROVED : BookingDiscountClaim::STATUS_PENDING;
                $basis = [
                    'identity_verified' => true,
                    'guest_id' => $entry['guest_key'] !== null ? ($party['guests'][$entry['guest_key']]['id'] ?? null) : ($basis['guest_id'] ?? null),
                    'bucket' => $bucket,
                    'amount_centavos' => $auto ? $amount : null,
                    'note' => $auto ? ($basis['note'] ?? null) : null,
                    'review_reason' => $auto ? null : ($amount > 0 ? 'shared_charge_changed' : 'no_qualifying_charge'),
                ];
                $claim->verification_basis = $basis;
            }
            $claims[] = $claim;
            $updated[$claim->id] = ['status' => $claim->status, 'verification_basis' => $basis, 'guest_key' => $entry['guest_key']];
        }

        $benefit = $this->claims->benefits($context, $claims, $promotion, $stay, $activity);
        foreach ($updated as $id => &$change) {
            $change['computed_amount'] = ($benefit['chosen'][$id] ?? 0) / 100;
        }
        unset($change);
        $net = $this->claims->computeNetAndTax($context, $stay + $activity, $benefit['total'],
            $benefit['exempt_statutory_discount_centavos'], $benefit['tax_exemption_centavos'],
            $benefit['exempt_qualifying_centavos'], $benefit['vat_exempt_sales_centavos']);
        $policy = \Illuminate\Support\Arr::only($benefit, ['statutory_discount_centavos', 'promotion_discount_centavos',
            'tax_exemption_centavos', 'vat_waived_centavos', 'exempt_qualifying_centavos', 'vat_exempt_sales_centavos']);
        $policy['commercial_discount_centavos'] = $promotion;
        $tax = array_replace($base->tax, [
            'vatable_sales' => $net['taxable_centavos'] / 100, 'exempt_sales' => $net['exempt_sales_centavos'] / 100,
            'tax_exemption_amount' => $policy['tax_exemption_centavos'] / 100, 'vat_waived_amount' => $policy['vat_waived_centavos'] / 100,
        ]);
        $newGrand = $net['total_centavos'] / 100;
        $paymentMeta = $this->syncPaymentSummary($base->payment, $newGrand);
        $price = new PriceBreakdown(
            $base->lines, $base->subtotal, $benefit['total'] / 100, $net['taxable_centavos'] / 100,
            $net['tax_centavos'] / 100, $base->fees, $newGrand, $tax,
            $paymentMeta, $base->taxNote
        );

        return [$price, $updated, $policy, $promotionModel && ! $promotionModel->requires_id ? $promotionModel->id : null];
    }

    private function syncPaymentSummary(array $payment, float $grandTotal): array
    {
        $payment['grand_total'] = $grandTotal;
        if (($payment['payment_plan'] ?? 'full') === 'down') {
            $pct = (int) ($payment['down_payment_percent'] ?? \App\Support\BookingRules::downPaymentPercent());
            $due = \App\Support\BookingRules::downPaymentDue($grandTotal, $pct);
            $payment['min_down_payment'] = $due;
            $payment['amount_due'] = $due;
            $payment['remaining_balance'] = max(0.0, round($grandTotal - $due, 2));
        } else {
            $payment['amount_due'] = $grandTotal;
            $payment['remaining_balance'] = 0.0;
        }

        return $payment;
    }

    private function partyPromotion(?Booking $item, ?Discount $discount, AccommodationUnit $unit, int $stay, int $activity, bool $sameCharges): int
    {
        $historical = (int) ($item?->policy_snapshot['commercial_discount_centavos']
            ?? $item?->financialSummary(false)['financials']['promotion_discount_centavos'] ?? 0);
        if ($sameCharges && (! $discount || ! $discount->requires_id)) {
            return min($stay + $activity, $historical);
        }
        if (! $discount || $discount->requires_id || ! $discount->isCurrentlyValid()
            || (! $item?->discount_id && ($discount->type !== Discount::TYPE_PERCENT || $discount->effectiveScope() !== Discount::SCOPE_ENTIRE_BOOKING))) {
            return 0;
        }
        $base = match ($discount->applies_to) {
            'all' => $stay + $activity,
            'activity' => $activity,
            $unit->unit_type => $stay,
            default => 0,
        };

        return $base >= BookingFinancials::centavos($discount->min_amount) ? $this->claims->amountFor($discount, $base) : 0;
    }

    private function preserveApprovedVatExemption(?Booking $item, bool $sameUnit, int $duration, bool $hourly, PriceBreakdown $breakdown): PriceBreakdown
    {
        if (! $item || ! $sameUnit) {
            return $breakdown;
        }

        $oldDuration = $hourly ? (int) $item->hours_count : (int) $item->nights_count;
        if ($duration !== $oldDuration) {
            return $breakdown;
        }

        $policy = $item->policy_snapshot ?? [];
        $taxExemption = (int) ($policy['tax_exemption_centavos'] ?? 0);
        $vatWaived = (int) ($policy['vat_waived_centavos'] ?? 0);
        $exemptQualifying = (int) ($policy['exempt_qualifying_centavos'] ?? 0);
        $vatExemptSales = (int) ($policy['vat_exempt_sales_centavos'] ?? 0);
        $statutoryDiscount = (int) ($policy['statutory_discount_centavos'] ?? 0);

        if ($exemptQualifying <= 0 || ($taxExemption <= 0 && $vatWaived <= 0)) {
            return $breakdown;
        }

        $grossCentavos = BookingFinancials::centavos($breakdown->subtotal);
        if ($exemptQualifying > $grossCentavos) {
            return $breakdown;
        }

        $totalDiscount = BookingFinancials::centavos($breakdown->discount);
        $exemptStat = min($totalDiscount, $statutoryDiscount);
        $recalc = app(DiscountClaimPricing::class)->computeNetAndTax(
            $item,
            $grossCentavos,
            $totalDiscount,
            $exemptStat,
            $taxExemption,
            $exemptQualifying,
            $vatExemptSales
        );

        $taxMeta = $breakdown->tax;
        $taxMeta['vatable_sales'] = $recalc['taxable_centavos'] / 100;
        $taxMeta['exempt_sales'] = $recalc['exempt_sales_centavos'] / 100;
        $taxMeta['tax_exemption_amount'] = $taxExemption / 100;
        $taxMeta['vat_waived_amount'] = $vatWaived / 100;

        $payment = $this->syncPaymentSummary($breakdown->payment, $recalc['total_centavos'] / 100);

        return new PriceBreakdown(
            lines: $breakdown->lines,
            subtotal: $breakdown->subtotal,
            discount: $breakdown->discount,
            taxable: $recalc['taxable_centavos'] / 100,
            taxAmount: $recalc['tax_centavos'] / 100,
            fees: $breakdown->fees,
            grandTotal: $recalc['total_centavos'] / 100,
            tax: $taxMeta,
            payment: $payment,
            taxNote: $breakdown->taxNote,
        );
    }

    private function discount(?Booking $item, AccommodationUnit $unit, bool $sameUnit, int $duration, bool $hourly, float $eligible, ?Booking $promotionOwner): ?array
    {
        if ($item && (float) $item->discount_amount <= 0) {
            return null;
        }
        if ($item && $item->discountClaims->where('status', BookingDiscountClaim::STATUS_APPROVED)->isNotEmpty()) {
            $oldDuration = $hourly ? (int) $item->hours_count : (int) $item->nights_count;

            return $sameUnit && $duration === $oldDuration ? ['amount' => (float) $item->discount_amount] : null;
        }

        $discount = $item?->discount ?? $promotionOwner?->discount;
        if (! $item && (! $discount || $discount->type !== Discount::TYPE_PERCENT
            || $discount->effectiveScope() !== Discount::SCOPE_ENTIRE_BOOKING)) {
            return null;
        }
        if ($sameUnit && (! $discount || ! $discount->isCurrentlyValid() || $discount->type === Discount::TYPE_FIXED)) {
            return ['amount' => (float) $item->discount_amount];
        }
        if (! $discount || $discount->requires_id || ! $discount->isCurrentlyValid()
            || $eligible < (float) $discount->min_amount
            || ! in_array($discount->applies_to, ['all', 'activity', $unit->unit_type], true)) {
            return null;
        }

        $amount = $discount->type === Discount::TYPE_PERCENT
            ? round($eligible * min(100, max(0, (float) $discount->value)) / 100, 2)
            : min($eligible, (float) $discount->value, (float) $item->discount_amount);
        $cap = (float) $discount->max_discount_amount;

        return ['amount' => $cap > 0 ? min($amount, $cap) : $amount];
    }

    private function historicalTax(?Booking $item): ?TaxConfiguration
    {
        if (! $item?->tax_registration_type) {
            return null;
        }

        return new TaxConfiguration([
            'tax_name' => $item->price_breakdown['tax']['name'] ?? 'VAT',
            'registration_type' => $item->tax_registration_type,
            'pricing_method' => $item->tax_pricing_method,
            'vat_rate' => $item->tax_rate_applied ?? 0,
        ]);
    }
}
