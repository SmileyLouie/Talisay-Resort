<?php

namespace App\Services\Pricing;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingDiscountClaim;
use App\Models\User;

class FinancialAuditTrail
{
    /**
     * Build a structured billing snapshot for a single booking row at its current state.
     *
     * @return array<string, mixed>
     */
    public function captureUnitSnapshot(Booking $booking): array
    {
        $booking->loadMissing(['accommodationUnit', 'activities', 'discountClaims']);
        $pricing = app(DiscountClaimPricing::class);
        [$stay, $activities] = $pricing->chargeBases($booking);
        $tax = $pricing->taxSettings($booking);
        $policy = is_array($booking->policy_snapshot) ? $booking->policy_snapshot : [];
        $discount = BookingFinancials::centavos($booking->discount_amount);
        $statutory = isset($policy['statutory_discount_centavos'])
            ? min($discount, (int) $policy['statutory_discount_centavos'])
            : min($discount, $booking->discountClaims
                ->where('status', BookingDiscountClaim::STATUS_APPROVED)
                ->sum(fn (BookingDiscountClaim $c) => BookingFinancials::centavos($c->computed_amount)));
        $promotion = max(0, $discount - $statutory);
        $taxExemption = $tax['is_exclusive'] ? 0 : (int) ($policy['tax_exemption_centavos'] ?? 0);
        $vatWaived = $tax['is_exclusive'] ? (int) ($policy['vat_waived_centavos'] ?? 0) : 0;
        $fees = (int) ($policy['modification_fee_centavos'] ?? 0) + (int) ($policy['reschedule_fee_centavos'] ?? 0);
        $lines = collect($booking->price_breakdown['lines'] ?? [])
            ->reject(fn (array $line) => ($line['item_category'] ?? '') === 'tax')
            ->values()
            ->all();

        return [
            'captured_at' => now()->toIso8601String(),
            'booking_id' => (int) $booking->id,
            'reference_no' => (string) $booking->reference_no,
            'accommodation_unit_id' => $booking->accommodation_unit_id ? (int) $booking->accommodation_unit_id : null,
            'unit_number' => $booking->accommodationUnit?->unit_number,
            'check_in_date' => $booking->check_in_date?->toDateString(),
            'check_out_date' => $booking->check_out_date?->toDateString(),
            'nights_count' => (int) ($booking->nights_count ?? 0),
            'hours_count' => $booking->hours_count !== null ? (int) $booking->hours_count : null,
            'guests_count' => (int) ($booking->guests_count ?? 1),
            'accommodation_subtotal_centavos' => $stay,
            'additional_charges_centavos' => $activities,
            'promotion_discount_centavos' => $promotion,
            'statutory_discount_centavos' => $statutory,
            'tax_exemption_centavos' => $taxExemption,
            'vat_waived_centavos' => $vatWaived,
            'vat_exempt_sales_centavos' => (int) ($policy['vat_exempt_sales_centavos'] ?? 0),
            'tax_registration_type' => $tax['registration_type'],
            'tax_pricing_method' => $tax['pricing_method'],
            'tax_rate_applied' => $tax['rate'],
            'taxable_centavos' => BookingFinancials::centavos($booking->taxable_amount),
            'tax_centavos' => BookingFinancials::centavos($booking->tax_amount),
            'fees_centavos' => $fees,
            'total_centavos' => BookingFinancials::centavos($booking->total_amount),
            'lines' => $lines,
        ];
    }

    /**
     * Write-once freeze of original_billing_snapshot on a booking's policy_snapshot.
     * Never overwrites an already-recorded snapshot.
     *
     * @return array<string, mixed>
     */
    public function ensureOriginalSnapshot(Booking $booking, bool $persist = true): array
    {
        $policy = is_array($booking->policy_snapshot) ? $booking->policy_snapshot : [];
        if (! empty($policy['original_billing_snapshot']) && is_array($policy['original_billing_snapshot'])) {
            return $policy['original_billing_snapshot'];
        }

        $snapshot = $this->captureUnitSnapshot($booking);
        $policy['original_billing_snapshot'] = $snapshot;
        $booking->policy_snapshot = $policy;
        if ($persist && $booking->exists) {
            $booking->save();
        }

        return $snapshot;
    }

    /**
     * Preserve and append an immutable approval/recalculation record inside a claim's verification_basis.
     *
     * @param  array<string, mixed>|null  $newBasis
     * @return array<string, mixed>
     */
    public function appendClaimHistory(
        BookingDiscountClaim $claim,
        string $event,
        ?array $newBasis,
        int $computedCentavos,
        ?int $taxExemptionCentavos = null,
        ?int $actorId = null,
        ?string $status = null,
        ?int $targetBookingId = null
    ): array {
        $existingBasis = is_array($claim->verification_basis) ? $claim->verification_basis : [];
        $history = is_array($existingBasis['approval_history'] ?? null) ? $existingBasis['approval_history'] : [];

        // Backfill the prior approved state once if a previously-approved legacy claim enters recalculation/correction before history existed.
        if ($history === [] && $event !== 'approved' && $claim->status === BookingDiscountClaim::STATUS_APPROVED && $claim->verified_at !== null) {
            $history[] = [
                'recorded_at' => $claim->verified_at->toIso8601String(),
                'event' => 'initial_approval',
                'status' => $claim->status,
                'booking_id' => (int) $claim->booking_id,
                'verified_by' => $claim->verified_by ? (int) $claim->verified_by : null,
                'verified_at' => $claim->verified_at->toIso8601String(),
                'qualifying_amount_centavos' => isset($existingBasis['amount_centavos']) ? (int) $existingBasis['amount_centavos'] : null,
                'computed_amount_centavos' => BookingFinancials::centavos($claim->computed_amount),
                'tax_exemption_centavos' => null,
                'note' => $existingBasis['note'] ?? null,
            ];
        }

        $merged = is_array($newBasis) ? $newBasis : [];
        $resolvedStatus = $status ?? (string) $claim->status;
        $resolvedActor = $actorId ?? ($claim->verified_by ? (int) $claim->verified_by : auth()->id());
        $history[] = [
            'recorded_at' => now()->toIso8601String(),
            'event' => $event,
            'status' => $resolvedStatus,
            'booking_id' => $targetBookingId ?? (int) $claim->booking_id,
            'verified_by' => $resolvedActor ? (int) $resolvedActor : null,
            'verified_at' => $claim->verified_at?->toIso8601String() ?? now()->toIso8601String(),
            'qualifying_amount_centavos' => isset($merged['amount_centavos']) ? (int) $merged['amount_centavos'] : null,
            'computed_amount_centavos' => $computedCentavos,
            'tax_exemption_centavos' => $taxExemptionCentavos,
            'note' => $merged['note'] ?? ($merged['review_reason'] ?? null),
        ];

        $merged['approval_history'] = $history;

        return $merged;
    }

    /**
     * Record an itemized financial adjustment (previous vs. updated values) on the lead booking
     * and write a matching AuditLog entry. Never overwrites prior adjustments.
     *
     * @param  array<string, mixed>  $beforeFinancials
     * @param  array<string, mixed>  $afterFinancials
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public function recordAdjustment(
        Booking $booking,
        string $type,
        string $label,
        array $beforeFinancials,
        array $afterFinancials,
        array $meta = []
    ): array {
        $lead = $booking->groupSiblings()->first() ?? $booking;
        $lead = Booking::query()->find($lead->id) ?? $lead;
        $extract = static fn (array $fin): array => [
            'accommodation_subtotal_centavos' => (int) ($fin['accommodation_subtotal_centavos'] ?? 0),
            'additional_charges_centavos' => (int) ($fin['additional_charges_centavos'] ?? 0),
            'promotion_discount_centavos' => (int) ($fin['promotion_discount_centavos'] ?? 0),
            'statutory_discount_centavos' => (int) ($fin['statutory_discount_centavos'] ?? 0),
            'tax_exemption_centavos' => (int) ($fin['tax_exemption_centavos'] ?? 0),
            'vat_waived_centavos' => (int) ($fin['vat_waived_centavos'] ?? 0),
            'tax_added_centavos' => (int) ($fin['tax_added_centavos'] ?? 0),
            'fees_centavos' => (int) ($fin['modification_fee_centavos'] ?? 0) + (int) ($fin['reschedule_fee_centavos'] ?? 0),
            'cancellation_settlement_centavos' => (int) ($fin['cancellation_settlement_centavos'] ?? 0),
            'booking_total_centavos' => (int) ($fin['booking_total_centavos'] ?? 0),
        ];

        $previous = $extract($beforeFinancials);
        $updated = $extract($afterFinancials);

        $itemDefs = [
            'accommodation_subtotal_centavos' => 'Accommodation subtotal',
            'additional_charges_centavos' => 'Additional services',
            'promotion_discount_centavos' => 'Applied promotion',
            'tax_exemption_centavos' => 'VAT exemption',
            'vat_waived_centavos' => 'VAT waived (VAT-exclusive)',
            'statutory_discount_centavos' => 'Statutory discount',
            'tax_added_centavos' => 'Applicable tax (VAT)',
            'fees_centavos' => 'Change / reschedule fees',
            'cancellation_settlement_centavos' => 'Cancellation settlement',
        ];
        $items = [];
        foreach ($itemDefs as $key => $itemLabel) {
            if ($previous[$key] !== $updated[$key]) {
                $items[] = [
                    'field' => $key,
                    'label' => $itemLabel,
                    'previous_centavos' => $previous[$key],
                    'updated_centavos' => $updated[$key],
                    'delta_centavos' => $updated[$key] - $previous[$key],
                ];
            }
        }

        $policy = is_array($lead->policy_snapshot) ? $lead->policy_snapshot : [];
        $list = is_array($policy['financial_adjustments'] ?? null) ? $policy['financial_adjustments'] : [];
        $actor = $meta['actor'] ?? auth()->user();

        $entry = [
            'sequence' => count($list) + 1,
            'recorded_at' => now()->toIso8601String(),
            'type' => $type,
            'label' => $label,
            'reason' => $meta['reason'] ?? null,
            'quote_id' => isset($meta['quote_id']) ? (int) $meta['quote_id'] : null,
            'actor_id' => $actor instanceof User ? (int) $actor->id : (isset($meta['actor_id']) ? (int) $meta['actor_id'] : null),
            'actor_name' => $actor instanceof User ? (string) $actor->name : ($meta['actor_name'] ?? null),
            'previous' => $previous,
            'updated' => $updated,
            'delta_centavos' => $updated['booking_total_centavos'] - $previous['booking_total_centavos'],
            'items' => $items,
        ];

        $list[] = $entry;
        $policy['financial_adjustments'] = $list;
        $lead->update(['policy_snapshot' => $policy]);

        AuditLog::log('financial_adjustment_'.$type, $lead, $previous, $updated + [
            'label' => $label,
            'reason' => $entry['reason'],
            'delta_centavos' => $entry['delta_centavos'],
            'items' => $items,
        ]);

        return $entry;
    }
}
