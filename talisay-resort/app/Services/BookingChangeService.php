<?php

namespace App\Services;

use App\Exceptions\BookingQuoteConflictException as Conflict;
use App\Models\AccommodationUnit;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingChangeQuote;
use App\Models\BookingDiscountClaim;
use App\Models\CancellationRequest;
use App\Models\CapacitySchedule;
use App\Models\Payment;
use App\Models\ResortActivity;
use App\Models\User;
use App\Services\Pricing\BookingChangePricing;
use App\Services\Pricing\BookingFinancials;
use App\Services\Pricing\PriceBreakdownService;
use App\Support\BookingRules;
use App\Support\ResortPolicy;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingChangeService
{
    public function __construct(
        private BookingFinancials $financials,
        private BookingChangePricing $pricing,
        private PriceBreakdownService $snapshots,
        private CancellationPolicyService $policy,
    ) {}

    public function preview(Booking $booking, User $guest, array $selection): array
    {
        $this->authorize($booking, $guest);
        $selection = $this->selection($selection);
        $plan = $this->plan($booking, $selection);
        $token = Str::random(64);
        $expires = now()->addMinutes(10);
        BookingChangeQuote::create([
            'booking_id' => $booking->id,
            'user_id' => $guest->id,
            'token_hash' => hash('sha256', $token),
            'plan_hash' => $this->hash($plan),
            'selection' => $selection,
            'expires_at' => $expires,
        ]);

        return [
            'current' => $plan['current'],
            'proposed' => $plan['proposed'],
            'quote_token' => $token,
            'expires_at' => $expires->toIso8601String(),
        ];
    }

    public function commit(Booking $booking, User $guest, string $token, string $key, array $selection): array
    {
        $this->authorize($booking, $guest);
        $selection = $this->selection($selection);

        return DB::transaction(function () use ($booking, $guest, $token, $key, $selection) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $hash = hash('sha256', $token);
            $quote = BookingChangeQuote::where('booking_id', $booking->id)->where('user_id', $guest->id)
                ->where('token_hash', $hash)->lockForUpdate()->first();
            if (! $quote || $this->selection($quote->selection) !== $selection) {
                throw new Conflict('stale_quote', 'Preview these changes before confirming them.');
            }

            $usedKey = BookingChangeQuote::where('booking_id', $booking->id)->where('idempotency_key', $key)->first();
            if ($usedKey && $usedKey->id !== $quote->id || $quote->idempotency_key !== null && $quote->idempotency_key !== $key) {
                throw new Conflict('duplicate_submission', 'These changes already have a different confirmation.');
            }
            if ($quote->result !== null) {
                return $quote->result;
            }
            if ($quote->expires_at->isPast()) {
                throw new Conflict('stale_quote', 'The quote expired. Review the latest amount before confirming.');
            }

            $hasOpenDeposit = BookingChangeQuote::where('booking_id', $booking->id)
                ->whereKeyNot($quote->id)->where('expires_at', '>', now())
                ->whereIn('deposit_payment_id', Payment::query()->where('status', 'pending')->select('id'))->exists();
            if ($hasOpenDeposit) {
                throw new Conflict('duplicate_submission', 'This reservation already has a change awaiting its deposit.');
            }

            $this->lockInventory($booking, $selection);
            $plan = $this->plan($booking, $selection, true);
            if (! hash_equals($quote->plan_hash, $this->hash($plan))) {
                throw new Conflict('stale_quote', 'The reservation or its price changed. Review the new quote.');
            }

            $required = $plan['proposed']['financials']['additional_deposit_centavos'];
            if ($plan['proposed']['financials']['required_deposit_centavos'] > $plan['current']['financials']['required_deposit_centavos'] && $required > 0) {
                $payment = Payment::create([
                    'booking_id' => $booking->id,
                    'amount' => $required / 100,
                    'gateway' => 'gcash',
                    'payment_channel' => 'gcash',
                    'status' => 'pending',
                    'metadata' => ['booking_change_quote_id' => $quote->id],
                ]);
                $result = [
                    'status' => 'awaiting_payment',
                    'payment_id' => $payment->id,
                    'checkout_url' => route('tourist.payments.send', $payment),
                    'additional_deposit_centavos' => $required,
                    'message' => 'Submit the additional deposit to confirm these reservation changes.',
                ];
                $quote->update([
                    'idempotency_key' => $key, 'deposit_payment_id' => $payment->id,
                    'result' => $result, 'expires_at' => now()->addHours(24),
                ]);

                return $result;
            }

            $result = $this->apply($booking, $plan);
            $quote->update(['idempotency_key' => $key, 'result' => $result]);

            return $result;
        }, 3);
    }

    public function verifyDeposit(Payment $payment): Payment
    {
        return DB::transaction(function () use ($payment) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($payment->booking_id);
            $quote = BookingChangeQuote::where('deposit_payment_id', $payment->id)->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($payment->status === 'success') {
                return $payment;
            }
            if ($payment->status !== 'pending' || ! $payment->proof_path || ! $payment->guestReference()) {
                throw new \App\Exceptions\InvalidBookingTransitionException('Verify the deposit receipt before applying the reservation changes.');
            }

            try {
                $this->lockInventory($booking, $quote->selection);
                $plan = $this->plan($booking, $quote->selection, true);
            } catch (Conflict|ValidationException $e) {
                $plan = null;
            }

            $metadata = $payment->metadata;
            $amount = BookingFinancials::centavos($payment->amount);
            $metadata['amount_collected'] = $amount / 100;
            $payment->update(['status' => 'success', 'metadata' => $metadata]);
            app(\App\Services\Finance\CashFlowService::class)->ensureFromPayment($payment->fresh(['booking']), $amount / 100, 'Reservation change deposit');
            if (! $plan || $quote->expires_at->isPast() || ! hash_equals($quote->plan_hash, $this->hash($plan))
                || $amount !== $plan['proposed']['financials']['additional_deposit_centavos']) {
                $quote->update(['result' => [
                    'status' => 'review_required',
                    'message' => 'The deposit was recorded. Review a new quote because the earlier reservation changes are no longer available.',
                ]]);
                AuditLog::log('booking_change_deposit_reconfirmation_required', $booking, null, ['payment_id' => $payment->id]);

                return $payment->fresh();
            }

            $quote->update(['result' => $this->apply($booking, $plan, true)]);

            return $payment->fresh();
        }, 3);
    }

    private function plan(Booking $booking, array $selection, bool $locked = false): array
    {
        if ($booking->isSpecialResort() || ! $booking->isGroupLead()
            || ! in_array($booking->status, [Booking::STATUS_PENDING, Booking::STATUS_PAID], true)
            || $booking->cancellationRequest()?->status === CancellationRequest::PENDING
            || $booking->allocations()->where('status', 'active')->exists()) {
            throw new Conflict('action_unavailable', 'This reservation is unavailable for online changes.');
        }

        $items = $booking->newCollection($booking->groupSiblings()->all())
            ->loadMissing(['accommodationUnit', 'activities', 'discount', 'discountClaims', 'guests', 'payment']);
        $originalIn = $booking->checkInDate()->toDateString();
        $originalOut = $booking->checkOutDate()->toDateString();
        $in = $selection['reschedule_check_in'] ?? $originalIn;
        $out = $selection['reschedule_check_out'] ?? $originalOut;
        $reschedule = $in !== $originalIn || $out !== $originalOut;
        $duration = $booking->isHourly() ? (int) $booking->hours_count : (int) Carbon::parse($in)->diffInDays(Carbon::parse($out));
        if ($reschedule) {
            $allowed = $this->policy->evaluateReschedule($booking);
            $max = ResortPolicy::maxReschedulesPerBooking();
            if ($booking->isHourly() || ! $allowed['allowed'] || ($max > 0 && (int) $booking->reschedule_count >= $max)) {
                throw new Conflict('action_unavailable', $allowed['reason'] ?? 'You have used your available date changes.');
            }
            if ($in < now()->toDateString() || $duration < BookingRules::minNights() || $out > BookingRules::maxBookingDate()->toDateString()) {
                throw ValidationException::withMessages(['reschedule_check_in' => 'Choose valid reservation dates within the booking window.']);
            }
        }

        $removed = $items->whereIn('id', $selection['remove_booking_ids']);
        if ($removed->count() !== count($selection['remove_booking_ids']) || $removed->contains('id', $booking->id)) {
            throw ValidationException::withMessages(['remove_booking_ids' => 'Choose secondary accommodations from your reservation.']);
        }
        if ($removed->contains(fn (Booking $item) => $item->discountClaims->isNotEmpty())) {
            throw new Conflict('action_unavailable', 'Ask the front desk to reassign the discount claim before removing this accommodation.');
        }
        $retained = $items->whereNotIn('id', $removed->modelKeys());
        $unitIds = $retained->map(fn (Booking $item) => $item->id === $booking->id
            ? $selection['new_accommodation_unit_id'] : $item->accommodation_unit_id)->concat($selection['add_unit_ids']);
        if ($unitIds->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['add_unit_ids' => 'Each accommodation may be selected only once.']);
        }

        $units = AccommodationUnit::whereKey($unitIds->all())->when($locked, fn ($query) => $query->lockForUpdate())->get()->keyBy('id');
        $activities = $this->activities($booking, $selection['activity_ids']);
        $leadUnchanged = $selection['new_accommodation_unit_id'] === $booking->accommodation_unit_id
            && $selection['activity_ids'] === null;
        if ($leadUnchanged && ! $reschedule && $removed->isEmpty() && $selection['add_unit_ids'] === []) {
            throw ValidationException::withMessages(['new_accommodation_unit_id' => 'Choose a change to your reservation.']);
        }

        $schedules = [];
        $current = $booking->financialSummary()['financials'];
        $proposed = $current;
        $proposed['lines'] = [];
        foreach (['accommodation_subtotal', 'additional_charges', 'promotion_discount', 'statutory_discount', 'tax_added', 'tax_exemption', 'reschedule_fee', 'modification_fee'] as $field) {
            $proposed[$field.'_centavos'] = 0;
        }
        $proposed['pending_discounts'] = [];
        $total = $deposit = 0;

        foreach ($unitIds->values() as $index => $unitId) {
            $item = $retained->values()->get($index);
            $unit = $units->get($unitId);
            $guests = (int) ($item?->guests_count ?? 0) + ($index === 0 ? (int) $removed->sum('guests_count') : 0);
            if (! $unit || ($booking->isHourly() && ! $unit->allowsHourly()) || $guests > $unit->max_occupancy) {
                throw new Conflict('room_unavailable', 'An accommodation cannot hold the assigned guests for this stay.');
            }
            if (! $unit->is_available || $unit->isBlockedOnDates($in, $out)
                || Booking::getConflictingBooking($unitId, $in, $out, $items->modelKeys(),
                    $booking->isHourly() ? $booking->hour_start : null, $booking->isHourly() ? $duration : null, $locked)) {
                throw new Conflict('room_unavailable', "{$unit->unit_number} is unavailable for the selected dates.");
            }

            $unchangedCharge = $item && $item->accommodation_unit_id === $unitId
                && $duration === ($booking->isHourly() ? (int) $item->hours_count : (int) $item->nights_count)
                && ($index !== 0 || $selection['activity_ids'] === null);
            $extras = $index === 0 ? $activities : ($item?->activities->toArray() ?? []);
            $price = $unchangedCharge ? null : $this->pricing->price($item, $unit, $duration, $booking->isHourly(), $extras, $booking);
            $charge = $price ? BookingFinancials::centavos($price->grandTotal) : BookingFinancials::centavos($item->total_amount);
            $priorFees = $price && $item ? (int) ($item->policy_snapshot['reschedule_fee_centavos'] ?? 0)
                + (int) ($item->policy_snapshot['modification_fee_centavos'] ?? 0) : 0;
            $total += $charge + $priorFees;
            $itemDeposit = $this->financials->depositFor($item ?? $booking, $charge);
            $deposit += $itemDeposit;
            $data = $item ? $item->financialSummary(false)['financials'] : null;
            $this->appendLines($proposed, $item, $unit, $price, $data);
            $schedules[] = [
                'booking_id' => $item?->id, 'unit_id' => $unitId, 'guests_count' => $guests, 'activities' => $extras,
                'deposit' => $itemDeposit, 'breakdown' => $price?->toArray(), 'recheck_claims' => ! $unchangedCharge && $item
                    && ($item->accommodation_unit_id !== $unitId || $duration !== (int) ($booking->isHourly() ? $item->hours_count : $item->nights_count)),
            ];
        }

        if ($reschedule) {
            foreach (CarbonPeriod::create($in, '1 day', Carbon::parse($out)->subDay()) as $day) {
                $occupied = Booking::active()->occupyingDate($day->toDateString())->whereKeyNot($items->modelKeys());
                $used = $locked ? $occupied->lockForUpdate()->get(['id', 'guests_count'])->sum('guests_count') : $occupied->sum('guests_count');
                if ($used + $items->sum('guests_count') > CapacitySchedule::visitorCap()) {
                    throw new Conflict('room_unavailable', 'The resort has reached capacity for the selected dates.');
                }
            }
        }

        $types = [];
        if ($selection['add_unit_ids'] !== []) { $types[] = 'add_unit'; }
        if ($removed->isNotEmpty()) { $types[] = 'remove_unit'; }
        if ($selection['activity_ids'] !== null) { $types[] = 'activity'; }
        if ($selection['new_accommodation_unit_id'] !== $booking->accommodation_unit_id) {
            $types[] = $total >= $current['booking_total_centavos'] ? 'upgrade' : 'downgrade';
        }
        $basis = max(0, $current['accommodation_subtotal_centavos']
            - $current['promotion_discount_centavos'] - $current['statutory_discount_centavos']);
        $fee = $reschedule ? ResortPolicy::feeCentavos('reschedule', $basis) : 0;
        $applicable = json_decode((string) \App\Models\SystemSetting::get('modification_fee_types', '[]'), true) ?? [];
        $modificationFee = array_intersect($types, $applicable) ? ResortPolicy::feeCentavos('modification', $basis) : 0;
        if ($modificationFee > 0) {
            $proposed['modification_fee_centavos'] += $modificationFee;
            $proposed['lines'][] = ['kind' => 'modification_fee', 'label' => 'Modification fee', 'booking_id' => $booking->id,
                'unit_id' => null, 'quantity' => 1, 'unit_rate_centavos' => $modificationFee, 'amount_centavos' => $modificationFee];
        }
        if ($fee > 0) {
            $proposed['reschedule_fee_centavos'] += $fee;
            $proposed['lines'][] = ['kind' => 'reschedule_fee', 'label' => 'Rescheduling fee', 'booking_id' => $booking->id,
                'unit_id' => null, 'quantity' => 1, 'unit_rate_centavos' => $fee, 'amount_centavos' => $fee];
        }

        $proposed = array_replace($proposed, $this->financials->balances(
            $total + $fee + $modificationFee, $current['verified_payments_centavos'], $current['completed_refunds_centavos'], $deposit
        ));
        $proposed['refund_due_centavos'] = min($current['refund_due_centavos'], $proposed['overpayment_centavos']);

        return [
            'current' => ['check_in' => $originalIn, 'check_out' => $originalOut, 'units' => $items->pluck('accommodation_unit_id')->all(), 'financials' => $current],
            'proposed' => ['check_in' => $in, 'check_out' => $out, 'units' => $unitIds->values()->all(), 'financials' => $proposed],
            'schedules' => $schedules, 'removed_ids' => $removed->modelKeys(), 'reschedule' => $reschedule,
            'reschedule_fee' => $fee, 'modification_fee' => $modificationFee, 'fee_basis' => $basis,
            'fee_rates' => ['reschedule' => ResortPolicy::feePercent('reschedule'), 'modification' => ResortPolicy::feePercent('modification')],
            'duration' => $duration, 'revision' => $items->map(fn (Booking $b) => [$b->getKey(), $b->reschedule_count, $b->status, $b->modified_at?->toIso8601String()])->all(),
        ];
    }

    private function appendLines(array &$summary, ?Booking $item, AccommodationUnit $unit, ?\App\Support\Pricing\PriceBreakdown $price, ?array $prior): void
    {
        if (! $price) {
            foreach (['accommodation_subtotal', 'additional_charges', 'promotion_discount', 'statutory_discount', 'tax_added', 'tax_exemption', 'reschedule_fee', 'modification_fee'] as $key) {
                $summary[$key.'_centavos'] += $prior[$key.'_centavos'];
            }
            array_push($summary['lines'], ...$prior['lines']);
            array_push($summary['pending_discounts'], ...$prior['pending_discounts']);

            return;
        }

        foreach ($price->lines as $line) {
            $kind = $line['item_category'] === 'accommodation' ? 'accommodation' : 'additional_charge';
            $amount = BookingFinancials::centavos($line['line_subtotal']);
            $summary[$kind === 'accommodation' ? 'accommodation_subtotal_centavos' : 'additional_charges_centavos'] += $amount;
            $summary['lines'][] = ['kind' => $kind, 'label' => $line['description'], 'booking_id' => $item?->id,
                'unit_id' => $unit->id, 'quantity' => $line['quantity'], 'unit_rate_centavos' => BookingFinancials::centavos($line['unit_price']), 'amount_centavos' => $amount];
        }

        $tax = ($price->tax['pricing_method'] ?? null) === 'exclusive' ? BookingFinancials::centavos($price->taxAmount) : 0;
        $discount = BookingFinancials::centavos($price->discount);
        $statutory = min($prior['statutory_discount_centavos'] ?? 0, $discount);
        foreach (['reschedule_fee', 'modification_fee'] as $kind) {
            $fee = (int) ($item?->policy_snapshot[$kind.'_centavos'] ?? 0);
            if ($fee > 0) {
                $summary[$kind.'_centavos'] += $fee;
                $summary['lines'][] = ['kind' => $kind, 'label' => ucfirst(str_replace('_', ' ', $kind)), 'booking_id' => $item?->id,
                    'unit_id' => null, 'quantity' => 1, 'unit_rate_centavos' => $fee, 'amount_centavos' => $fee];
            }
        }
        $summary['tax_added_centavos'] += $tax;
        $summary['statutory_discount_centavos'] += $statutory;
        $summary['promotion_discount_centavos'] += $discount - $statutory;
        foreach (['tax' => $tax, 'statutory_discount' => -$statutory, 'promotion_discount' => $statutory - $discount] as $kind => $amount) {
            if ($amount !== 0) {
                $summary['lines'][] = ['kind' => $kind, 'label' => ucfirst(str_replace('_', ' ', $kind)), 'booking_id' => $item?->id,
                    'unit_id' => $unit->id, 'quantity' => 1, 'unit_rate_centavos' => $amount, 'amount_centavos' => $amount];
            }
        }

        array_push($summary['pending_discounts'], ...($prior['pending_discounts'] ?? []));
    }

    private function apply(Booking $lead, array $plan, bool $verifiedDeposit = false): array
    {
        $group = $lead->group_reference_no ?: $lead->reference_no;
        $lead->update(['group_reference_no' => $group]);
        $dates = $lead->groupSiblings()->flatMap(fn (Booking $item) => $item->occupiedDates())->all();
        foreach ($plan['removed_ids'] as $id) {
            $item = Booking::findOrFail($id);
            $item->guests()->each(function ($guest) use ($lead) {
                $guest->update(['booking_id' => $lead->id, 'guest_index' => ((int) $lead->guests()->max('guest_index')) + 1, 'is_primary' => false]);
            });
            $item->update([
                'status' => Booking::STATUS_CANCELLED, 'cancelled_at' => now(), 'hold_expires_at' => null,
                'cancellation_reason' => 'Accommodation removed by reservation modification',
                'policy_snapshot' => array_replace($item->policy_snapshot ?? [], ['removed_by_modification' => true]),
            ]);
            $item->holds()->where('status', 'active')->update(['status' => 'released']);
        }

        foreach ($plan['schedules'] as $row) {
            $item = $row['booking_id'] ? Booking::findOrFail($row['booking_id']) : new Booking([
                'reference_no' => Booking::generateReferenceNo(), 'booking_type' => 'regular',
                'booking_source' => $lead->booking_source, 'user_id' => $lead->user_id, 'status' => $lead->status,
                'stay_type' => $lead->stay_type, 'hour_start' => $lead->hour_start, 'hours_count' => $lead->hours_count,
                'time_slot' => $lead->time_slot, 'hold_expires_at' => $lead->hold_expires_at,
            ]);
            $row['booking_id'] ??= 0;
            $snapshot = $row['breakdown'];
            if ($snapshot) {
                $price = new \App\Support\Pricing\PriceBreakdown(
                    $snapshot['lines'], $snapshot['subtotal'], $snapshot['discount_amount'], $snapshot['taxable_amount'],
                    $snapshot['tax_amount'], $snapshot['fees'], $snapshot['grand_total'], $snapshot['tax'], $snapshot['payment'], $snapshot['tax_note']
                );
                $item->fill($price->snapshotColumns());
            }

            $recordedPolicy = $item->policy_snapshot ?? [];
            foreach (['reschedule', 'modification'] as $type) {
                $field = $type.'_fee_centavos';
                $historic = (int) ($recordedPolicy[$field] ?? 0);
                $newFee = $row['booking_id'] === $lead->id ? $plan[$type.'_fee'] : 0;
                if ($snapshot || $newFee > 0) {
                    $item->total_amount = (BookingFinancials::centavos($item->total_amount) + ($snapshot ? $historic : 0) + $newFee) / 100;
                }
                if ($newFee > 0) {
                    $recordedPolicy[$field] = $historic + $newFee;
                    $recordedPolicy['change_fee_history'][] = [
                        'type' => $type, 'rate' => $plan['fee_rates'][$type], 'basis_centavos' => $plan['fee_basis'],
                        'amount_centavos' => $newFee, 'effective_at' => now()->toIso8601String(),
                    ];
                }
            }
            $item->policy_snapshot = $recordedPolicy;
            $item->policy_snapshot = array_replace($item->policy_snapshot ?? [], [
                'change_deposit_centavos' => $row['deposit'],
                'change_deposit_basis_centavos' => BookingFinancials::centavos($item->total_amount),
            ]);
            $item->fill([
                'group_reference_no' => $group, 'accommodation_unit_id' => $row['unit_id'], 'guests_count' => $row['guests_count'],
                'booking_date' => $plan['proposed']['check_in'], 'check_in_date' => $plan['proposed']['check_in'],
                'check_out_date' => $plan['proposed']['check_out'], 'nights_count' => $lead->isHourly() ? 0 : $plan['duration'],
                'modified_at' => now(), 'reschedule_count' => (int) $item->reschedule_count + ($plan['reschedule'] ? 1 : 0),
            ])->save();
            if ($verifiedDeposit && $item->status === Booking::STATUS_PENDING) {
                $item->update(['status' => Booking::STATUS_PAID, 'hold_expires_at' => null]);
                app(ExpirationService::class)->convertHoldForBooking($item);
            }
            $item->syncDerivedStatuses(true);
            if ($snapshot) {
                $this->snapshots->persist($item, $price);
                $item->activities()->delete();
                $item->activities()->createMany(collect($row['activities'])->map(fn (array $a) => \Illuminate\Support\Arr::only($a, ['resort_activity_id', 'title', 'price', 'quantity']))->all());
            }
            if ($row['recheck_claims']) {
                $item->discountClaims()->where('status', BookingDiscountClaim::STATUS_APPROVED)
                    ->update(['status' => BookingDiscountClaim::STATUS_PENDING, 'computed_amount' => 0, 'verification_basis' => null]);
            }
            $dates = [...$dates, ...$item->occupiedDates()];
        }

        foreach (array_unique($dates) as $date) {
            CapacitySchedule::recalculateForDate($date);
        }
        AuditLog::log('booking_change_committed', $lead, $plan['current'], $plan['proposed']);

        return ['status' => 'committed', 'booking_id' => $lead->id, 'message' => 'Reservation updated.'] + $lead->fresh()->financialSummary();
    }

    private function lockInventory(Booking $booking, array $selection): void
    {
        $items = $booking->groupSiblings();
        $ids = $items->pluck('accommodation_unit_id')->concat($selection['add_unit_ids'])->push($selection['new_accommodation_unit_id']);
        AccommodationUnit::whereKey($ids->unique()->sort()->all())->orderBy('id')->lockForUpdate()->get();
        Booking::whereKey($items->pluck('id')->all())->orderBy('id')->lockForUpdate()->get();
        Payment::whereIn('booking_id', $items->pluck('id'))->orderBy('id')->lockForUpdate()->get();
    }

    private function activities(Booking $booking, ?array $ids): array
    {
        if ($ids === null) {
            return $booking->activities->toArray();
        }

        $available = ResortActivity::whereIn('id', $ids)->where('is_active', true)->where('is_bookable', true)->get()->keyBy('id');
        return collect($ids)->map(function (int $id) use ($booking, $available) {
            $existing = $booking->activities->firstWhere('resort_activity_id', $id);
            if ($existing) {
                return $existing->toArray();
            }
            $activity = $available->get($id);
            if (! $activity || $activity->daily_limit || $activity->max_guests && $booking->guests_count > $activity->max_guests) {
                throw ValidationException::withMessages(['activity_ids' => 'An activity requires a separate availability or party-size check.']);
            }

            return ['resort_activity_id' => $id, 'title' => $activity->title, 'price' => $activity->price, 'quantity' => max(1, $booking->guests_count)];
        })->all();
    }

    private function selection(array $data): array
    {
        $ids = fn (string $key) => collect($data[$key] ?? [])->map(fn ($id) => (int) $id)->sort()->values()->all();

        return [
            'new_accommodation_unit_id' => (int) $data['new_accommodation_unit_id'],
            'add_unit_ids' => $ids('add_unit_ids'),
            'remove_booking_ids' => $ids('remove_booking_ids'),
            'activity_ids' => isset($data['activity_ids']) ? $ids('activity_ids') : null,
            'reschedule_check_in' => $data['reschedule_check_in'] ?? null,
            'reschedule_check_out' => $data['reschedule_check_out'] ?? null,
        ];
    }

    private function hash(array $plan): string
    {
        return hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR));
    }

    private function authorize(Booking $booking, User $guest): void
    {
        abort_unless((int) $booking->user_id === $guest->id, 403);
    }
}
