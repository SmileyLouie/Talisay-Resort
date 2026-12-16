<?php

namespace App\Services\Pricing;

use App\Exceptions\InvalidBookingTransitionException;
use App\Models\Booking;
use App\Models\BookingDiscountClaim;
use App\Models\Discount;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class DiscountClaimPricing
{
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
        $exclusiveTax = $booking->tax_pricing_method === 'exclusive' ? BookingFinancials::centavos($booking->tax_amount) : 0;
        $total = BookingFinancials::centavos($booking->total_amount)
            + BookingFinancials::centavos($booking->discount_amount) - $exclusiveTax - $fees;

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
        $value = max(0, (float) $claim->discount_value);
        $amount = $claim->discount_type === Discount::TYPE_FIXED
            ? BookingFinancials::centavos($value)
            : BigDecimal::of($basis)->multipliedBy(BigDecimal::fromFloatShortest(min(100, $value)))->dividedBy(100, 0, RoundingMode::HalfUp)->toInt();
        $cap = BookingFinancials::centavos($claim->max_discount_amount);

        return min($basis, $cap > 0 ? $cap : $basis, $amount);
    }

    public function benefits(Booking $booking, iterable $claims, int $promotion, int $stay, int $activities): array
    {
        $gross = $stay + $activities;
        $promoStay = $gross > 0
            ? BigDecimal::of($promotion)->multipliedBy($stay)->dividedBy($gross, 0, RoundingMode::HalfUp)->toInt()
            : 0;
        $promoActivity = $promotion - $promoStay;
        $best = ['stay' => null, 'activity' => null, 'all' => null];

        foreach ($claims as $claim) {
            if ($claim->status !== BookingDiscountClaim::STATUS_APPROVED || ! ($bucket = $this->bucket($booking, $claim))) {
                continue;
            }
            $maximum = match ($bucket) { 'stay' => $stay, 'activity' => $activities, default => $gross };
            $basis = $claim->verification_basis['amount_centavos'] ?? null;
            $amount = $basis === null
                ? min($maximum, BookingFinancials::centavos($claim->computed_amount))
                : $this->amount($claim, min($maximum, $basis));
            if ($amount > ($best[$bucket]['amount'] ?? 0)) {
                $best[$bucket] = ['id' => $claim->id, 'amount' => $amount];
            }
        }

        $chosen = [];
        $total = $promotion;
        foreach (['stay' => $promoStay, 'activity' => $promoActivity] as $bucket => $promo) {
            if (($best[$bucket]['amount'] ?? 0) > $promo) {
                $chosen[$best[$bucket]['id']] = $best[$bucket]['amount'];
                $total += $best[$bucket]['amount'] - $promo;
            }
        }
        if (($best['all']['amount'] ?? 0) > $total) {
            $chosen = [$best['all']['id'] => $best['all']['amount']];
            $total = $best['all']['amount'];
        }

        return ['total' => min($gross, $total), 'chosen' => $chosen];
    }
}
