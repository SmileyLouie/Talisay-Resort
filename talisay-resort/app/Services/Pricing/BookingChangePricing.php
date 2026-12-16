<?php

namespace App\Services\Pricing;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\BookingDiscountClaim;
use App\Models\Discount;
use App\Models\TaxConfiguration;
use App\Support\Pricing\PriceBreakdown;

class BookingChangePricing
{
    public function __construct(private PriceBreakdownService $prices) {}

    public function price(?Booking $item, AccommodationUnit $unit, int $duration, bool $hourly, array $activities, ?Booking $promotionOwner = null): PriceBreakdown
    {
        $sameUnit = $item && $item->accommodation_unit_id === $unit->id;
        $tax = $this->historicalTax($item);
        $previous = collect($item?->price_breakdown['lines'] ?? []);
        $oldRate = $previous->firstWhere('item_category', 'accommodation')['unit_price'] ?? null;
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

        return $this->prices->calculate($items, $this->discount($item, $unit, $sameUnit, $duration, $hourly, $eligible, $promotionOwner), [
            'payment_method' => $item?->payment?->gateway ?? 'cash',
            'payment_plan' => $item?->payment?->metadata['payment_plan'] ?? 'full',
        ], $tax);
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
