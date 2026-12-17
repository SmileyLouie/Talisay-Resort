<?php

namespace App\Services\Pricing;

use App\Models\Booking;
use App\Models\BookingDiscountClaim;
use App\Models\Payment;
use App\Models\RefundRequest;
use App\Support\BookingRules;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class BookingFinancials
{
    public static function centavos(string|float|int|null $pesos): int
    {
        $decimal = is_float($pesos) ? BigDecimal::fromFloatShortest($pesos) : BigDecimal::of($pesos ?? 0);

        return $decimal->multipliedBy(100)->toScale(0, RoundingMode::HalfUp)->toInt();
    }

    public function balances(int $total, int $verified, int $refunded, int $deposit, int $pendingSubmitted = 0): array
    {
        $net = $verified - $refunded;
        $balance = max(0, $total - $net);
        $pending = max(0, $pendingSubmitted);
        $coveredForDeposit = max(0, $net) + $pending;

        return [
            'booking_total_centavos' => $total,
            'required_deposit_centavos' => $deposit,
            'verified_payments_centavos' => $verified,
            'pending_payments_centavos' => $pending,
            'completed_refunds_centavos' => $refunded,
            'net_payments_centavos' => $net,
            'remaining_balance_centavos' => $balance,
            'overpayment_centavos' => max(0, $net - $total),
            'additional_deposit_centavos' => min($balance, max(0, $deposit - $coveredForDeposit)),
        ];
    }

    public function forBooking(Booking $booking, bool $group = true): array
    {
        $items = $group ? $booking->groupSiblings() : collect([$booking]);
        $items = $booking->newCollection($items->all());
        $items->loadMissing(['payment', 'activities', 'discountClaims', 'guests', 'accommodationUnit']);
        $payments = Payment::whereIn('booking_id', $this->fundedBookingIds($booking, $group, $items->modelKeys()))->get();
        $requests = RefundRequest::whereIn('booking_id', $items->pluck('id'))->get();
        $verified = $payments->sum(fn (Payment $payment) => self::centavos($payment->amountCollected()));
        $refunded = $payments->sum(fn (Payment $payment) => self::centavos($payment->amountRefunded()));
        $pendingSubmitted = $payments->sum(function (Payment $payment) {
            $meta = is_array($payment->metadata) ? $payment->metadata : [];
            if (
                $payment->status === 'pending'
                && empty($meta['booking_change_quote_id'])
                && ($payment->proof_path || $payment->guestReference())
            ) {
                return self::centavos($payment->amount);
            }

            return 0;
        });
        $summary = [
            'currency' => 'PHP',
            'accommodation_subtotal_centavos' => 0,
            'additional_charges_centavos' => 0,
            'tax_added_centavos' => 0,
            'tax_exemption_centavos' => 0,
            'vat_waived_centavos' => 0,
            'vat_exempt_sales_centavos' => 0,
            'promotion_discount_centavos' => 0,
            'statutory_discount_centavos' => 0,
            'modification_fee_centavos' => 0,
            'reschedule_fee_centavos' => 0,
            'cancellation_settlement_centavos' => 0,
            'pending_discounts' => [],
            'projected_remaining_balance_centavos' => null,
            'lines' => [],
        ];

        $total = 0;
        $deposit = 0;
        foreach ($items as $item) {
            $billed = self::centavos($item->total_amount);
            if (in_array($item->status, [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED], true)) {
                $settlement = $item->status === Booking::STATUS_CANCELLED
                    ? self::centavos($item->payment?->metadata['kept_amount'] ?? 0)
                    : 0;
                $itemExclusive = (($item->price_breakdown['tax']['pricing_method'] ?? $item->tax_pricing_method) === 'exclusive');
                $summary['tax_exemption_centavos'] += $itemExclusive ? 0 : (int) ($item->policy_snapshot['tax_exemption_centavos'] ?? 0);
                $summary['vat_waived_centavos'] += $itemExclusive ? (int) ($item->policy_snapshot['vat_waived_centavos'] ?? 0) : 0;
                $summary['vat_exempt_sales_centavos'] += (int) ($item->policy_snapshot['vat_exempt_sales_centavos'] ?? 0);
                $itemDisc = self::centavos($item->discount_amount);
                $itemStat = isset($item->policy_snapshot['statutory_discount_centavos'])
                    ? min($itemDisc, (int) $item->policy_snapshot['statutory_discount_centavos'])
                    : min($itemDisc, $item->discountClaims->where('status', BookingDiscountClaim::STATUS_APPROVED)
                        ->sum(fn (BookingDiscountClaim $claim) => self::centavos($claim->computed_amount)));
                $summary['statutory_discount_centavos'] += $itemStat;
                $summary['promotion_discount_centavos'] += max(0, $itemDisc - $itemStat);
                $summary['cancellation_settlement_centavos'] += $settlement;
                $summary['lines'][] = $this->line($item, 'cancellation_settlement', 'Cancellation settlement', 1, $settlement, $settlement);
                $total += $settlement;
                continue;
            }

            $total += $billed;
            $deposit += $this->depositFor($item, $billed);
            $this->appendCharges($summary, $item, $billed);

            foreach ($item->discountClaims->where('status', BookingDiscountClaim::STATUS_PENDING) as $claim) {
                $summary['pending_discounts'][] = [
                    'claim_id' => $claim->id,
                    'booking_id' => $item->id,
                    'guest_id' => $item->guests->firstWhere('booking_discount_claim_id', $claim->id)?->id,
                    'status' => $claim->status,
                    'additional_savings_centavos' => null,
                ];
            }
        }

        $decision = $group && $booking->status === Booking::STATUS_CANCELLED ? $booking->cancellationRequest() : null;
        if ($group && $booking->status === Booking::STATUS_CANCELLED) {
            $total = $decision?->settlement_centavos ?? $booking->policy_snapshot['cancellation_settlement_centavos'] ?? $total;
            if ($requests->contains(fn (RefundRequest $request) => $request->is_force_majeure_override
                && in_array($request->status, [RefundRequest::STATUS_APPROVED, RefundRequest::STATUS_PROCESSING, RefundRequest::STATUS_REFUNDED], true))) {
                $total = 0;
            }
            $summary['cancellation_settlement_centavos'] = $total;
            $summary['lines'] = [$this->line($booking, 'cancellation_settlement', 'Cancellation settlement', 1, $total, $total)];
        }

        $summary += $this->balances($total, $verified, $refunded, $deposit, $pendingSubmitted);
        $summary['refund_due_centavos'] = $requests->isNotEmpty() || $booking->status === Booking::STATUS_CANCELLED
            ? $summary['overpayment_centavos']
            : 0;

        // Immutable original booking total (including any units later removed by modification) & itemized audit trail
        $leadItem = $items->first() ?? $booking;
        $auditItems = $group && $booking->group_reference_no
            ? Booking::where('group_reference_no', $booking->group_reference_no)->orderBy('id')->get()
            : $items;
        $origTotal = 0;
        $hasOrigSnapshot = false;
        foreach ($auditItems as $auditItem) {
            if ($auditItem->policy_snapshot['added_by_modification'] ?? false) {
                continue;
            }
            $origSnap = is_array($auditItem->policy_snapshot['original_billing_snapshot'] ?? null)
                ? $auditItem->policy_snapshot['original_billing_snapshot']
                : null;
            if ($origSnap !== null && array_key_exists('total_centavos', $origSnap)) {
                $origTotal += (int) $origSnap['total_centavos'];
                $hasOrigSnapshot = true;
            } elseif (! ($auditItem->policy_snapshot['removed_by_modification'] ?? false)) {
                $origTotal += self::centavos($auditItem->total_amount);
            }
        }
        $summary['original_booking_total_centavos'] = $hasOrigSnapshot ? $origTotal : $total;
        $summary['financial_adjustments'] = is_array($leadItem->policy_snapshot['financial_adjustments'] ?? null)
            ? array_values($leadItem->policy_snapshot['financial_adjustments'])
            : [];
        $txEntries = [];
        foreach ($payments->sortBy('id')->values() as $p) {
            $meta = is_array($p->metadata) ? $p->metadata : [];
            $collected = self::centavos($p->amountCollected());
            $refundedC = self::centavos($p->amountRefunded());
            $isChange = ! empty($meta['booking_change_quote_id']);
            $status = ($p->status === 'success' || $collected > 0)
                ? 'verified'
                : ($p->status === 'failed' ? 'declined' : (($p->proof_path || $p->guestReference()) ? 'awaiting_verification' : 'pending'));

            $balanceParts = is_array($meta['balance_payments'] ?? null) ? array_values($meta['balance_payments']) : [];
            $cashParts = is_array($meta['cash_collections'] ?? null) ? array_values($meta['cash_collections']) : [];

            if ($balanceParts !== [] && $status === 'verified') {
                $balSumCents = 0;
                foreach ($balanceParts as $bp) {
                    $balSumCents += self::centavos($bp['amount'] ?? 0);
                }
                $initialCents = isset($meta['initial_amount'])
                    ? self::centavos($meta['initial_amount'])
                    : max(0, $collected - $balSumCents);
                if ($initialCents > 0) {
                    $txEntries[] = [
                        'id' => (int) $p->id,
                        'booking_id' => (int) $p->booking_id,
                        'kind' => $isChange ? 'modification_deposit' : 'reservation_payment',
                        'gateway' => (string) ($p->gateway ?? ''),
                        'reference' => $p->guestReference() ?: ($p->transaction_id ?: null),
                        'amount_centavos' => $initialCents,
                        'collected_centavos' => $initialCents,
                        'refunded_centavos' => $refundedC,
                        'status' => 'verified',
                        'created_at' => $p->created_at?->toIso8601String(),
                    ];
                }
                foreach ($balanceParts as $idx => $bp) {
                    $bpCents = self::centavos($bp['amount'] ?? 0);
                    if ($bpCents <= 0) {
                        continue;
                    }
                    $txEntries[] = [
                        'id' => (int) $p->id,
                        'booking_id' => (int) $p->booking_id,
                        'kind' => 'balance_payment',
                        'gateway' => (string) ($bp['method'] ?? $p->gateway ?? ''),
                        'reference' => ! empty($bp['reference']) ? (string) $bp['reference'] : null,
                        'amount_centavos' => $bpCents,
                        'collected_centavos' => $bpCents,
                        'refunded_centavos' => 0,
                        'status' => 'verified',
                        'created_at' => ! empty($bp['at']) ? (string) $bp['at'] : $p->updated_at?->toIso8601String(),
                    ];
                }
            } elseif (count($cashParts) > 1 && $status === 'verified') {
                foreach ($cashParts as $idx => $cc) {
                    $ccCents = self::centavos($cc['amount'] ?? 0);
                    if ($ccCents <= 0) {
                        continue;
                    }
                    $txEntries[] = [
                        'id' => (int) $p->id,
                        'booking_id' => (int) $p->booking_id,
                        'kind' => $idx === 0 ? 'reservation_payment' : 'balance_payment',
                        'gateway' => 'cash',
                        'reference' => ! empty($cc['reference']) ? (string) $cc['reference'] : ($idx === 0 ? ($p->transaction_id ?: null) : null),
                        'amount_centavos' => $ccCents,
                        'collected_centavos' => $ccCents,
                        'refunded_centavos' => $idx === 0 ? $refundedC : 0,
                        'status' => 'verified',
                        'created_at' => ! empty($cc['at']) ? (string) $cc['at'] : $p->created_at?->toIso8601String(),
                    ];
                }
            } else {
                $txEntries[] = [
                    'id' => (int) $p->id,
                    'booking_id' => (int) $p->booking_id,
                    'kind' => $isChange ? 'modification_deposit' : 'reservation_payment',
                    'gateway' => (string) ($p->gateway ?? ''),
                    'reference' => $p->guestReference() ?: ($p->transaction_id ?: null),
                    'amount_centavos' => self::centavos($p->amount),
                    'collected_centavos' => $collected,
                    'refunded_centavos' => $refundedC,
                    'status' => $status,
                    'created_at' => $p->created_at?->toIso8601String(),
                ];
            }
        }
        $summary['payment_transactions'] = $txEntries;

        return [
            'financials' => $summary,
            'reservation_status' => match ($booking->status) {
                Booking::STATUS_PAID => 'confirmed',
                Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED => 'completed',
                Booking::STATUS_EXPIRED, Booking::STATUS_CANCELLED => 'cancelled',
                default => $booking->status,
            },
            'payment_status' => match (true) {
                $summary['overpayment_centavos'] > 0 => 'overpaid',
                $total > 0 && $summary['remaining_balance_centavos'] === 0 => 'fully_paid',
                $summary['net_payments_centavos'] > 0 => 'partially_paid',
                $payments->contains(fn (Payment $p) => $p->status === 'pending' && ($p->proof_path || $p->guestReference())) => 'pending_verification',
                default => 'unpaid',
            },
        ];
    }

    public function fundedBookingIds(Booking $booking, bool $group, ?array $ids = null): array
    {
        $ids ??= $group ? $booking->groupSiblings()->pluck('id')->all() : [$booking->id];
        if ($group && $booking->group_reference_no) {
            $ids = [...$ids, ...Booking::where('group_reference_no', $booking->group_reference_no)
                ->where('policy_snapshot->removed_by_modification', true)->pluck('id')->all()];
        }

        return array_values(array_unique($ids));
    }

    public function depositFor(Booking $booking, int $total): int
    {
        $policy = $booking->policy_snapshot ?? [];
        if (isset($policy['change_deposit_centavos']) && ($policy['change_deposit_basis_centavos'] ?? 0) > 0) {
            return BigDecimal::of($policy['change_deposit_centavos'])->multipliedBy($total)
                ->dividedBy($policy['change_deposit_basis_centavos'], 0, RoundingMode::HalfUp)->toInt();
        }
        $payment = $booking->payment;
        if (! $payment || $payment->isCashStyle()) {
            return 0;
        }

        $snapshot = $booking->price_breakdown['payment'] ?? [];
        $meta = $payment->metadata ?? [];
        if (($snapshot['payment_plan'] ?? $meta['payment_plan'] ?? 'full') !== 'down') {
            return $total;
        }

        $minimum = $snapshot['min_down_payment'] ?? null;
        $originalTotal = self::centavos($snapshot['grand_total'] ?? $meta['stay_total'] ?? 0);
        if ($minimum !== null && $originalTotal > 0) {
            return BigDecimal::of(self::centavos($minimum))->multipliedBy($total)
                ->dividedBy($originalTotal, 0, RoundingMode::HalfUp)->toInt();
        }

        return self::centavos(BookingRules::downPaymentDue($total / 100, (int) ($meta['down_payment_percent'] ?? BookingRules::downPaymentPercent())));
    }

    private function appendCharges(array &$summary, Booking $booking, int $billed): void
    {
        $snapshot = $booking->price_breakdown ?? [];
        $exclusiveTax = ($snapshot['tax']['pricing_method'] ?? $booking->tax_pricing_method) === 'exclusive';
        $discount = self::centavos($booking->discount_amount);
        $tax = $exclusiveTax ? self::centavos($booking->tax_amount) : 0;
        $taxExemption = $exclusiveTax ? 0 : (int) ($booking->policy_snapshot['tax_exemption_centavos'] ?? 0);
        $vatWaived = $exclusiveTax ? (int) ($booking->policy_snapshot['vat_waived_centavos'] ?? 0) : 0;
        $vatExemptSales = (int) ($booking->policy_snapshot['vat_exempt_sales_centavos'] ?? 0);
        $statutory = isset($booking->policy_snapshot['statutory_discount_centavos'])
            ? min($discount, (int) $booking->policy_snapshot['statutory_discount_centavos'])
            : min($discount, $booking->discountClaims->where('status', BookingDiscountClaim::STATUS_APPROVED)
                ->sum(fn (BookingDiscountClaim $claim) => self::centavos($claim->computed_amount)));
        $summary['promotion_discount_centavos'] += max(0, $discount - $statutory);
        $summary['statutory_discount_centavos'] += $statutory;
        $summary['tax_exemption_centavos'] += $taxExemption;
        $summary['vat_waived_centavos'] += $vatWaived;
        $summary['vat_exempt_sales_centavos'] += $vatExemptSales;
        $summary['tax_added_centavos'] += $tax;

        $fees = 0;
        foreach (['modification_fee', 'reschedule_fee'] as $kind) {
            $fee = (int) ($booking->policy_snapshot[$kind.'_centavos'] ?? 0);
            if ($fee > 0) {
                $fees += $fee;
                $summary[$kind.'_centavos'] += $fee;
                $summary['lines'][] = $this->line($booking, $kind, ucfirst(str_replace('_', ' ', $kind)), 1, $fee, $fee);
            }
        }

        $gross = $billed + $discount + $taxExemption - $tax - $fees;
        $snapshotLines = collect($snapshot['lines'] ?? [])->where('item_category', '!=', 'tax');
        if ($snapshotLines->isNotEmpty() && $snapshotLines->sum(fn (array $line) => self::centavos($line['line_subtotal'])) === $gross) {
            foreach ($snapshotLines as $line) {
                $kind = in_array($line['item_category'], ['accommodation', 'room', 'cottage', 'package', 'exclusive'], true)
                    ? 'accommodation' : 'additional_charge';
                $subtotal = self::centavos($line['line_subtotal']);
                $summary[$kind === 'accommodation' ? 'accommodation_subtotal_centavos' : 'additional_charges_centavos'] += $subtotal;
                $summary['lines'][] = $this->line($booking, $kind, $line['description'], (float) $line['quantity'], self::centavos($line['unit_price']), $subtotal);
            }
        } else {
            // Older adjustments may invalidate the original rate snapshot. Reconcile against the stored bill.
            $addons = min($gross, $booking->activities->sum(fn ($activity) => self::centavos($activity->lineTotal())));
            $summary['accommodation_subtotal_centavos'] += $gross - $addons;
            $summary['additional_charges_centavos'] += $addons;
            $summary['lines'][] = $this->line($booking, 'accommodation', $booking->accommodationUnit?->unit_number ?? 'Accommodation', 1, $gross - $addons, $gross - $addons);
            if ($addons > 0) {
                $summary['lines'][] = $this->line($booking, 'additional_charge', 'Additional charges', 1, $addons, $addons);
            }
        }

        foreach ([
            'tax_exemption' => -$taxExemption,
            'promotion_discount' => -max(0, $discount - $statutory),
            'statutory_discount' => -$statutory,
            'tax' => $tax,
        ] as $kind => $amount) {
            if ($amount !== 0) {
                $label = $kind === 'tax_exemption' ? 'VAT exemption' : ucfirst(str_replace('_', ' ', $kind));
                $summary['lines'][] = $this->line($booking, $kind, $label, 1, $amount, $amount);
            }
        }
    }

    private function line(Booking $booking, string $kind, string $label, float $quantity, int $rate, int $amount): array
    {
        return [
            'kind' => $kind,
            'label' => $label,
            'booking_id' => $booking->id,
            'unit_id' => $booking->accommodation_unit_id,
            'quantity' => $quantity,
            'unit_rate_centavos' => $rate,
            'amount_centavos' => $amount,
        ];
    }
}
