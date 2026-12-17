<?php

namespace App\Services;

use App\Exceptions\BookingQuoteConflictException as Conflict;
use App\Models\AccommodationUnit;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingChangeQuote;
use App\Models\BookingDiscountClaim;
use App\Models\BookingGuest;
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
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingChangeService
{
    public function __construct(
        private BookingFinancials $financials,
        private BookingChangePricing $pricing,
        private PriceBreakdownService $snapshots,
        private CancellationPolicyService $policy,
        private BookingChangeParty $party,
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

    public function commit(Booking $booking, User $guest, string $token, string $key, array $selection, array $proofPaths = []): array
    {
        $this->authorize($booking, $guest);
        $selection = $this->selection($selection);

        return DB::transaction(function () use ($booking, $guest, $token, $key, $selection, $proofPaths) {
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
            $plan = $this->plan($booking, $selection, true, $proofPaths, true);
            if (! hash_equals($quote->plan_hash, $this->hash($plan))) {
                throw new Conflict('stale_quote', 'The reservation or its price changed. Review the new quote.');
            }

            $storedSelection = $selection;
            if ($proofPaths !== []) {
                $storedSelection['guest_proof_paths'] = $proofPaths;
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
                $unitNames = AccommodationUnit::whereKey($plan['proposed']['units'])->pluck('unit_number', 'id');
                $result = [
                    'status' => 'awaiting_payment',
                    'payment_id' => $payment->id,
                    'checkout_url' => route('tourist.payments.send', $payment),
                    'additional_deposit_centavos' => $required,
                    'message' => 'Submit the additional deposit to confirm these reservation changes.',
                    'proposed_summary' => [
                        'check_in' => $plan['proposed']['check_in'],
                        'check_out' => $plan['proposed']['check_out'],
                        'duration' => $plan['duration'],
                        'units' => array_values(array_map(fn ($uid) => (string) ($unitNames[$uid] ?? 'Accommodation'), $plan['proposed']['units'])),
                        'accommodation_subtotal_centavos' => $plan['proposed']['financials']['accommodation_subtotal_centavos'],
                        'tax_exemption_centavos' => $plan['proposed']['financials']['tax_exemption_centavos'],
                        'vat_waived_centavos' => $plan['proposed']['financials']['vat_waived_centavos'] ?? 0,
                        'statutory_discount_centavos' => $plan['proposed']['financials']['statutory_discount_centavos'],
                        'promotion_discount_centavos' => $plan['proposed']['financials']['promotion_discount_centavos'],
                        'booking_total_centavos' => $plan['proposed']['financials']['booking_total_centavos'],
                        'required_deposit_centavos' => $plan['proposed']['financials']['required_deposit_centavos'],
                        'verified_payments_centavos' => $plan['proposed']['financials']['verified_payments_centavos'],
                        'pending_payments_centavos' => $plan['proposed']['financials']['pending_payments_centavos'] ?? 0,
                        'additional_deposit_centavos' => $required,
                        'remaining_balance_centavos' => $plan['proposed']['financials']['remaining_balance_centavos'],
                    ],
                ];
                $quote->update([
                    'selection' => $storedSelection,
                    'idempotency_key' => $key, 'deposit_payment_id' => $payment->id,
                    'result' => $result, 'expires_at' => now()->addHours(24),
                ]);

                return $result;
            }

            $result = $this->apply($booking, $plan);
            $quote->update(['selection' => $storedSelection, 'idempotency_key' => $key, 'result' => $result]);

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
                $storedProofs = is_array($quote->selection['guest_proof_paths'] ?? null) ? $quote->selection['guest_proof_paths'] : [];
                $plan = $this->plan($booking, $this->selection($quote->selection), true, $storedProofs, true);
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
                $peso = '₱'.number_format($amount / 100, 2);
                $quote->update(['result' => [
                    'status' => 'review_required',
                    'payment_id' => $payment->id,
                    'verified_deposit_centavos' => $amount,
                    'recovery_options' => ['new_quote', 'request_refund'],
                    'message' => "Your payment of {$peso} was verified and credited to this reservation, but the earlier changes could not be applied because the reservation or availability changed. Your original reservation remains active. Review a new modification quote using this credit or request an overpayment refund.",
                ]]);
                AuditLog::log('booking_change_deposit_reconfirmation_required', $booking, null, [
                    'payment_id' => $payment->id,
                    'verified_deposit_centavos' => $amount,
                ]);
                if ($booking->user_id) {
                    \App\Models\NotificationModel::notifyUser(
                        $booking->user_id,
                        'payment',
                        'Modification Deposit Verified — Action Required',
                        "Your {$peso} deposit for {$booking->displayReference()} was verified and credited, but the earlier changes could not be applied. Your original reservation stays active — you can review a new modification quote or request a refund of any overpayment.",
                        ['booking_id' => $booking->id, 'payment_id' => $payment->id, 'quote_id' => $quote->id]
                    );
                }

                return $payment->fresh();
            }

            $quote->update(['result' => $this->apply($booking, $plan, true)]);

            return $payment->fresh();
        }, 3);
    }

    private function plan(Booking $booking, array $selection, bool $locked = false, array $proofPaths = [], bool $requireProofFiles = false): array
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

        $modern = isset($selection['accommodations']);
        $removed = $items->whereIn('id', $selection['remove_booking_ids']);
        if ($removed->count() !== count($selection['remove_booking_ids']) || $removed->contains('id', $booking->id)) {
            throw ValidationException::withMessages(['remove_booking_ids' => 'Choose secondary accommodations from your reservation.']);
        }
        if ($removed->contains(fn (Booking $item) => $item->discountClaims->isNotEmpty())) {
            throw new Conflict('action_unavailable', 'Ask the front desk to reassign the discount claim before removing this accommodation.');
        }
        $retained = $items->whereNotIn('id', $removed->modelKeys())->values();
        $allocations = $modern ? $this->allocationPlan($booking, $items, $selection['accommodations']) :
            $retained->map(fn (Booking $item) => ['source' => $item, 'target' => $item,
                'unit_id' => $item->id === $booking->id ? $selection['new_accommodation_unit_id'] : $item->accommodation_unit_id])
                ->concat(collect($selection['add_unit_ids'])->map(fn (int $id) => ['source' => null, 'target' => null, 'unit_id' => $id]));
        $removed = $items->whereNotIn('id', $allocations->pluck('target.id')->filter()->all());
        $unitIds = $allocations->pluck('unit_id');
        if ($unitIds->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['add_unit_ids' => 'Each accommodation may be selected only once.']);
        }

        $units = AccommodationUnit::whereKey($unitIds->all())->orderBy('id')->when($locked, fn ($query) => $query->lockForUpdate())->get()->keyBy('id');
        if ($units->count() !== $unitIds->count()) {
            throw new Conflict('room_unavailable', 'One of the selected accommodations is no longer available.');
        }
        $hasLegacyClaims = ! $modern && $items->contains(fn (Booking $item) => $item->discountClaims->isNotEmpty());
        $roster = ($modern || $hasLegacyClaims) ? $this->party->roster($items) : [];
        $newClaimsByGuest = [];
        $editedGuestKeys = [];
        $addedGuestKeys = [];
        if ($modern && ! empty($selection['guest_details'])) {
            $mergedDetails = $this->party->mergeDetails(
                $roster,
                $selection['guest_details'],
                $items,
                $proofPaths,
                $requireProofFiles,
                $selection['guest_assignments']
            );
            $roster = $mergedDetails['roster'];
            $newClaimsByGuest = $mergedDetails['new_claims'];
            $editedGuestKeys = $mergedDetails['edited_keys'];
            $addedGuestKeys = $mergedDetails['added_keys'];
        } elseif ($modern) {
            // Still ensure no new:* guest was submitted in guest_assignments without guest_details
            $this->party->mergeDetails($roster, [], $items, $proofPaths, $requireProofFiles, $selection['guest_assignments']);
        }
        $legacyAssignments = $hasLegacyClaims
            ? collect($roster)->mapWithKeys(function (array $guest, string $key) use ($allocations) {
                $mapped = $allocations->first(fn (array $row) => $row['source']?->id === $guest['booking_id']);

                return [$key => $mapped ? $mapped['unit_id'] : null];
            })->all()
            : [];
        $parties = $modern
            ? $this->party->assign($roster, $selection['guest_assignments'], $units)
            : ($hasLegacyClaims ? $this->legacyParties($roster, $legacyAssignments, $units) : []);
        $withdrawnClaims = [];
        $claims = $modern
            ? $this->party->claims($items, $roster, $selection['guest_assignments'], $withdrawnClaims)
            : ($hasLegacyClaims ? $this->party->claims($items, $roster, $legacyAssignments, $withdrawnClaims) : collect());
        $partyChanged = $modern && (
            ! empty($addedGuestKeys)
            || ! empty($editedGuestKeys)
            || ! empty($newClaimsByGuest)
            || collect($roster)->contains(fn (array $guest, string $key) => $guest['unit_id'] !== $selection['guest_assignments'][$key])
        );
        $unitChanged = $allocations->contains(fn (array $row) => $row['source']?->accommodation_unit_id !== $row['unit_id']) || $removed->isNotEmpty();
        $activities = $this->activities($booking, $selection['activity_ids'], $modern ? count(array_filter($selection['guest_assignments'])) : null);
        if (! $unitChanged && ! $partyChanged && ! $reschedule && $selection['activity_ids'] === null) {
            throw ValidationException::withMessages(['new_accommodation_unit_id' => 'Choose a change to your reservation.']);
        }

        $schedules = [];
        $current = $booking->financialSummary()['financials'];
        $proposed = $current;
        $proposed['lines'] = [];
        foreach (['accommodation_subtotal', 'additional_charges', 'promotion_discount', 'statutory_discount', 'tax_added', 'tax_exemption', 'vat_waived', 'vat_exempt_sales', 'reschedule_fee', 'modification_fee'] as $field) {
            $proposed[$field.'_centavos'] = 0;
        }
        $proposed['pending_discounts'] = [];
        $total = $deposit = 0;

        foreach ($allocations->values() as $index => $allocation) {
            ['source' => $item, 'target' => $target, 'unit_id' => $unitId] = $allocation;
            $unit = $units->get($unitId);
            $party = $parties[$unitId] ?? null;
            $guests = $modern ? count($party['guests']) : ((int) ($item?->guests_count ?? 0) + ($index === 0 ? (int) $removed->sum('guests_count') : 0));
            if (($booking->isHourly() && ! $unit->allowsHourly()) || (! $modern && $guests > $unit->max_occupancy)) {
                throw new Conflict('room_unavailable', 'An accommodation cannot hold the assigned guests for this stay.');
            }
            if (! $unit->is_available || $unit->isBlockedOnDates($in, $out)
                || Booking::getConflictingBooking($unitId, $in, $out, $items->modelKeys(),
                    $booking->isHourly() ? $booking->hour_start : null, $booking->isHourly() ? $duration : null, $locked)) {
                throw new Conflict('room_unavailable', "{$unit->unit_number} is unavailable for the selected dates.");
            }

            $usePartyPricing = $modern || ($hasLegacyClaims && $item && isset($parties[$unitId]));
            $originalParty = $usePartyPricing ? array_filter($roster, fn (array $guest) => $guest['booking_id'] === $item?->id) : [];
            $sameParty = ! $usePartyPricing || (
                ! array_diff_key($originalParty, $party['guests'])
                && ! array_diff_key($party['guests'], $originalParty)
                && ! array_intersect($editedGuestKeys, array_keys($party['guests']))
            );
            $unchangedCharge = $item && $item->accommodation_unit_id === $unitId && $item->id === $target?->id && $sameParty
                && $duration === ($booking->isHourly() ? (int) $item->hours_count : (int) $item->nights_count)
                && ($index !== 0 || $selection['activity_ids'] === null);
            $extras = $index === 0 && (! $modern || $selection['activity_ids'] !== null)
                ? $activities : ($item?->activities->toArray() ?? []);
            $price = $unchangedCharge ? null : $this->pricing->price($item, $unit, $duration, $booking->isHourly(), $extras, $booking, $usePartyPricing ? $party : null);
            $claimUpdates = $claimPolicy = [];
            $promotionId = null;
            if ($usePartyPricing && $price) {
                [$price, $claimUpdates, $claimPolicy, $promotionId] = $this->pricing->priceParty(
                    $item, $booking, $unit, $price, $party, $claims->get($unitId, collect()), $originalParty
                );
            }
            $charge = $price ? BookingFinancials::centavos($price->grandTotal) : BookingFinancials::centavos($item->total_amount);
            $priorFees = $price && $target ? (int) ($target->policy_snapshot['reschedule_fee_centavos'] ?? 0)
                + (int) ($target->policy_snapshot['modification_fee_centavos'] ?? 0) : 0;
            $total += $charge + $priorFees;
            $itemDeposit = $this->financials->depositFor($item ?? $booking, $charge);
            $deposit += $itemDeposit;
            $data = $item ? $item->financialSummary(false)['financials'] : null;
            $this->appendLines($proposed, $target, $unit, $price, $data, $usePartyPricing && $price ? $claimPolicy : null, $claimUpdates);
            $unitNewClaims = [];
            if ($modern && $party) {
                foreach (array_keys($party['guests']) as $gk) {
                    if (isset($newClaimsByGuest[$gk])) {
                        $unitNewClaims[$gk] = $newClaimsByGuest[$gk];
                        $proposed['pending_discounts'][] = [
                            'claim_id' => null,
                            'booking_id' => $target?->id,
                            'guest_key' => $gk,
                            'discount_name' => $newClaimsByGuest[$gk]['discount_name'],
                            'holder_name' => $newClaimsByGuest[$gk]['holder_name'],
                            'status' => BookingDiscountClaim::STATUS_PENDING,
                            'additional_savings_centavos' => null,
                            'review_reason' => 'Newly declared discount awaiting verification',
                        ];
                    }
                }
            }
            $scheduled = [
                'booking_id' => $target?->id, 'unit_id' => $unitId, 'guests_count' => $guests, 'activities' => $extras,
                'deposit' => $itemDeposit, 'breakdown' => $price?->toArray(), 'recheck_claims' => ! $usePartyPricing && ! $unchangedCharge && $item
                    && ($item->accommodation_unit_id !== $unitId || $duration !== (int) ($booking->isHourly() ? $item->hours_count : $item->nights_count)),
            ];
            if ($modern) {
                $scheduled += ['party' => $party, 'claim_updates' => $claimUpdates, 'claim_policy' => $claimPolicy, 'promotion_id' => $promotionId, 'new_claims' => $unitNewClaims];
            } elseif ($usePartyPricing && $price) {
                $scheduled += ['claim_updates' => $claimUpdates, 'claim_policy' => $claimPolicy, 'promotion_id' => $promotionId];
            }
            $schedules[] = $scheduled;
        }

        if ($reschedule || ($modern && ($unitChanged || $partyChanged))) {
            foreach (CarbonPeriod::create($in, '1 day', Carbon::parse($out)->subDay()) as $day) {
                $occupied = Booking::active()->occupyingDate($day->toDateString())->whereKeyNot($items->modelKeys());
                $used = $locked ? $occupied->lockForUpdate()->get(['id', 'guests_count'])->sum('guests_count') : $occupied->sum('guests_count');
                if ($used + array_sum(array_column($schedules, 'guests_count')) > CapacitySchedule::visitorCap()) {
                    throw new Conflict('room_unavailable', 'The resort has reached capacity for the selected dates.');
                }
            }
        }

        $types = [];
        if ($allocations->contains(fn (array $row) => $row['source'] === null)) { $types[] = 'add_unit'; }
        if ($items->count() > $allocations->pluck('source.id')->filter()->count()) { $types[] = 'remove_unit'; }
        if ($selection['activity_ids'] !== null) { $types[] = 'activity'; }
        if ($allocations->contains(fn (array $row) => $row['source'] && $row['source']->accommodation_unit_id !== $row['unit_id'])) {
            $types[] = $total >= $current['booking_total_centavos'] ? 'upgrade' : 'downgrade';
        }
        $basis = max(0, $current['accommodation_subtotal_centavos']
            - $current['promotion_discount_centavos']
            - $current['statutory_discount_centavos']
            - $current['tax_exemption_centavos']);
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
            $total + $fee + $modificationFee,
            $current['verified_payments_centavos'],
            $current['completed_refunds_centavos'],
            $deposit,
            (int) ($current['pending_payments_centavos'] ?? 0)
        ));
        $proposed['refund_due_centavos'] = min($current['refund_due_centavos'], $proposed['overpayment_centavos']);

        $plan = [
            'current' => ['check_in' => $originalIn, 'check_out' => $originalOut, 'units' => $items->pluck('accommodation_unit_id')->all(), 'financials' => $current],
            'proposed' => ['check_in' => $in, 'check_out' => $out, 'units' => $unitIds->values()->all(), 'financials' => $proposed],
            'schedules' => $schedules, 'removed_ids' => $removed->modelKeys(), 'reschedule' => $reschedule,
            'reschedule_fee' => $fee, 'modification_fee' => $modificationFee, 'fee_basis' => $basis,
            'fee_rates' => ['reschedule' => ResortPolicy::feePercent('reschedule'), 'modification' => ResortPolicy::feePercent('modification')],
            'duration' => $duration, 'revision' => $items->map(fn (Booking $b) => [$b->getKey(), $b->reschedule_count, $b->status, $b->modified_at?->toIso8601String()])->all(),
        ];
        if ($modern) {
            $plan['proposed']['occupancy'] = $units->values()->map(fn (AccommodationUnit $unit) => [
                'unit_id' => $unit->id, 'name' => $unit->unit_number, 'occupied' => count($parties[$unit->id]['guests']),
                'capacity' => $unit->totalCapacityWithExtras(), 'remaining' => $unit->totalCapacityWithExtras() - count($parties[$unit->id]['guests']),
            ])->all();
            $plan['removed_guests'] = array_intersect_key($roster, array_filter($selection['guest_assignments'], fn ($unitId) => $unitId === null));
            $plan['withdrawn_claim_ids'] = $withdrawnClaims;
        }

        return $plan;
    }

    private function allocationPlan(Booking $lead, Collection $items, array $accommodations): Collection
    {
        $byId = $items->keyBy('id');
        $requested = collect($accommodations);
        $retained = $requested->pluck('booking_id')->filter();
        if ($retained->duplicates()->isNotEmpty() || $retained->diff($byId->keys())->isNotEmpty()) {
            throw ValidationException::withMessages(['accommodations' => 'Choose each accommodation from this reservation only once.']);
        }

        // Keep the group reference and payment owner even when the old lead unit is removed.
        $leadIndex = $requested->search(fn (array $row) => $row['booking_id'] === $lead->id);

        return $requested->map(function (array $row, int $index) use ($lead, $leadIndex, $byId) {
            $source = $byId->get($row['booking_id']);
            $isLead = $index === ($leadIndex === false ? 0 : $leadIndex);

            return ['source' => $source, 'target' => $isLead ? $lead : $source, 'unit_id' => $row['unit_id']];
        })->sortBy(fn (array $row) => $row['target']?->id === $lead->id ? 0 : 1)->values();
    }

    private function appendLines(array &$summary, ?Booking $item, AccommodationUnit $unit, ?\App\Support\Pricing\PriceBreakdown $price, ?array $prior, ?array $claimPolicy = null, array $claimUpdates = []): void
    {
        if (! $price) {
            foreach (['accommodation_subtotal', 'additional_charges', 'promotion_discount', 'statutory_discount', 'tax_added', 'tax_exemption', 'vat_waived', 'vat_exempt_sales', 'reschedule_fee', 'modification_fee'] as $key) {
                $summary[$key.'_centavos'] += $prior[$key.'_centavos'] ?? 0;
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

        $isExclusive = ($price->tax['pricing_method'] ?? null) === 'exclusive';
        $tax = $isExclusive ? BookingFinancials::centavos($price->taxAmount) : 0;
        $taxExemption = $isExclusive ? 0 : BookingFinancials::centavos($price->tax['tax_exemption_amount'] ?? 0);
        $vatWaived = $isExclusive ? BookingFinancials::centavos($price->tax['vat_waived_amount'] ?? 0) : 0;
        $vatExemptSales = BookingFinancials::centavos($price->tax['exempt_sales'] ?? 0);
        $discount = BookingFinancials::centavos($price->discount);
        $statutory = $claimPolicy['statutory_discount_centavos'] ?? min($prior['statutory_discount_centavos'] ?? 0, $discount);
        foreach (['reschedule_fee', 'modification_fee'] as $kind) {
            $fee = (int) ($item?->policy_snapshot[$kind.'_centavos'] ?? 0);
            if ($fee > 0) {
                $summary[$kind.'_centavos'] += $fee;
                $summary['lines'][] = ['kind' => $kind, 'label' => ucfirst(str_replace('_', ' ', $kind)), 'booking_id' => $item?->id,
                    'unit_id' => null, 'quantity' => 1, 'unit_rate_centavos' => $fee, 'amount_centavos' => $fee];
            }
        }
        $summary['tax_added_centavos'] += $tax;
        $summary['tax_exemption_centavos'] += $taxExemption;
        $summary['vat_waived_centavos'] += $vatWaived;
        $summary['vat_exempt_sales_centavos'] += $vatExemptSales;
        $summary['statutory_discount_centavos'] += $statutory;
        $summary['promotion_discount_centavos'] += $discount - $statutory;
        foreach ([
            'tax_exemption' => -$taxExemption,
            'statutory_discount' => -$statutory,
            'promotion_discount' => $statutory - $discount,
            'tax' => $tax,
        ] as $kind => $amount) {
            if ($amount !== 0) {
                $label = $kind === 'tax_exemption' ? 'VAT exemption' : ucfirst(str_replace('_', ' ', $kind));
                $summary['lines'][] = ['kind' => $kind, 'label' => $label, 'booking_id' => $item?->id,
                    'unit_id' => $unit->id, 'quantity' => 1, 'unit_rate_centavos' => $amount, 'amount_centavos' => $amount];
            }
        }

        if ($claimPolicy === null) {
            array_push($summary['pending_discounts'], ...($prior['pending_discounts'] ?? []));
        }
        foreach ($claimUpdates as $id => $claim) {
            if ($claim['status'] === BookingDiscountClaim::STATUS_PENDING) {
                $summary['pending_discounts'][] = [
                    'claim_id' => $id, 'booking_id' => $item?->id,
                    'guest_id' => $claim['verification_basis']['guest_id'] ?? null,
                    'status' => $claim['status'], 'additional_savings_centavos' => null,
                    'review_reason' => $claim['verification_basis']['review_reason'] ?? null,
                ];
            }
        }
    }

    private function apply(Booking $lead, array $plan, bool $verifiedDeposit = false): array
    {
        $group = $lead->group_reference_no ?: $lead->reference_no;
        $modern = isset($plan['removed_guests']);
        $auditTrail = app(\App\Services\Pricing\FinancialAuditTrail::class);
        foreach ($lead->groupSiblings() as $existingSibling) {
            $auditTrail->ensureOriginalSnapshot($existingSibling);
        }
        $lead->refresh();
        $lead->update(['group_reference_no' => $group]);
        $dates = $lead->groupSiblings()->flatMap(fn (Booking $item) => $item->occupiedDates())->all();
        foreach ($plan['removed_ids'] as $id) {
            $item = Booking::findOrFail($id);
            if (! $modern) {
                $item->guests()->each(function ($guest) use ($lead) {
                    $guest->update(['booking_id' => $lead->id, 'guest_index' => ((int) $lead->guests()->max('guest_index')) + 1, 'is_primary' => false]);
                });
            }
            $item->update([
                'status' => Booking::STATUS_CANCELLED, 'cancelled_at' => now(), 'hold_expires_at' => null,
                'cancellation_reason' => 'Accommodation removed by reservation modification',
                'policy_snapshot' => array_replace($item->policy_snapshot ?? [], ['removed_by_modification' => true]),
            ]);
            $item->holds()->where('status', 'active')->update(['status' => 'released', 'released_at' => now()]);
        }

        if ($modern) {
            foreach (BookingDiscountClaim::whereKey($plan['withdrawn_claim_ids'])->get() as $withdrawnClaim) {
                $withdrawnBasis = $auditTrail->appendClaimHistory(
                    $withdrawnClaim,
                    'withdrawn',
                    $withdrawnClaim->verification_basis,
                    0,
                    0,
                    auth()->id(),
                    BookingDiscountClaim::STATUS_REJECTED,
                    $withdrawnClaim->booking_id
                );
                $withdrawnClaim->update([
                    'status' => BookingDiscountClaim::STATUS_REJECTED,
                    'computed_amount' => 0,
                    'verification_basis' => $withdrawnBasis,
                    'rejection_reason' => 'Guest removed from reservation.',
                ]);
            }
            BookingGuest::whereKey(array_filter(array_column($plan['removed_guests'], 'id')))->delete();
        }

        foreach ($plan['schedules'] as $row) {
            $isNewAddedUnit = ! $row['booking_id'];
            $item = $row['booking_id'] ? Booking::findOrFail($row['booking_id']) : new Booking([
                'reference_no' => Booking::generateReferenceNo(), 'booking_type' => 'regular',
                'booking_source' => $lead->booking_source, 'user_id' => $lead->user_id, 'status' => $lead->status,
                'stay_type' => $lead->stay_type, 'hour_start' => $lead->hour_start, 'hours_count' => $lead->hours_count,
                'time_slot' => $lead->time_slot, 'hold_expires_at' => $lead->hold_expires_at,
                'policy_snapshot' => ['added_by_modification' => true],
            ]);
            $row['booking_id'] ??= 0;
            $snapshot = $row['breakdown'];
            $originalUnit = $item->accommodation_unit_id;
            $rebookHold = $modern && $item->status === Booking::STATUS_PENDING
                && $item->hold_expires_at && ($originalUnit !== $row['unit_id'] || $plan['reschedule']);
            if ($snapshot) {
                $price = new \App\Support\Pricing\PriceBreakdown(
                    $snapshot['lines'], $snapshot['subtotal'], $snapshot['discount_amount'], $snapshot['taxable_amount'],
                    $snapshot['tax_amount'], $snapshot['fees'], $snapshot['grand_total'], $snapshot['tax'], $snapshot['payment'], $snapshot['tax_note']
                );
                $item->fill($price->snapshotColumns());
            }

            $recordedPolicy = array_replace($item->policy_snapshot ?? [], $row['claim_policy'] ?? []);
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
            if ($modern) {
                $this->applyParty($item, $row);
            } elseif (! empty($row['claim_updates'])) {
                $this->applyClaimUpdatesOnly($item, $row);
            }
            if ($verifiedDeposit && $item->status === Booking::STATUS_PENDING) {
                $item->update(['status' => Booking::STATUS_PAID, 'hold_expires_at' => null]);
                app(ExpirationService::class)->convertHoldForBooking($item);
            } elseif ($rebookHold) {
                $expiresAt = $item->hold_expires_at;
                $item->holds()->where('status', 'active')->update(['status' => 'released', 'released_at' => now()]);
                app(ExpirationService::class)->createBookingHold($item, $expiresAt);
            }
            $item->syncDerivedStatuses(true);
            if ($snapshot) {
                $this->snapshots->persist($item, $price);
                $item->activities()->delete();
                $item->activities()->createMany(collect($row['activities'])->map(fn (array $a) => \Illuminate\Support\Arr::only($a, ['resort_activity_id', 'title', 'price', 'quantity']))->all());
            }
            if ($row['recheck_claims']) {
                foreach ($item->discountClaims()->where('status', BookingDiscountClaim::STATUS_APPROVED)->get() as $recheckClaim) {
                    $recheckBasis = $auditTrail->appendClaimHistory(
                        $recheckClaim,
                        'recheck_required',
                        ['review_reason' => 'Reservation changed — eligibility re-verification required'],
                        0,
                        0,
                        auth()->id(),
                        BookingDiscountClaim::STATUS_PENDING,
                        $item->id
                    );
                    $recheckClaim->update([
                        'status' => BookingDiscountClaim::STATUS_PENDING,
                        'computed_amount' => 0,
                        'verification_basis' => $recheckBasis,
                    ]);
                }
                $item->update([
                    'policy_snapshot' => array_replace($item->policy_snapshot ?? [], [
                        'statutory_discount_centavos' => 0,
                        'tax_exemption_centavos' => 0,
                        'vat_waived_centavos' => 0,
                        'exempt_qualifying_centavos' => 0,
                        'vat_exempt_sales_centavos' => 0,
                    ]),
                ]);
            }
            $dates = [...$dates, ...$item->occupiedDates()];
        }

        foreach (array_unique($dates) as $date) {
            CapacitySchedule::recalculateForDate($date);
        }

        $oldDuration = $lead->isHourly() ? (int) $lead->hours_count : (int) Carbon::parse($plan['current']['check_in'])->diffInDays(Carbon::parse($plan['current']['check_out']));
        $adjType = match (true) {
            $plan['reschedule'] && $plan['duration'] > $oldDuration => 'extension',
            $plan['reschedule'] && $plan['duration'] < $oldDuration => 'shortened_stay',
            $plan['reschedule'] => 'reschedule',
            default => 'modification',
        };
        $adjLabel = match ($adjType) {
            'extension' => 'Stay extended ('.$oldDuration.' → '.$plan['duration'].' nights)',
            'shortened_stay' => 'Stay shortened ('.$oldDuration.' → '.$plan['duration'].' nights)',
            'reschedule' => 'Reservation rescheduled',
            default => 'Reservation modified',
        };
        $freshLead = $lead->fresh();
        $afterSummary = $freshLead->financialSummary();
        $auditTrail->recordAdjustment(
            $freshLead,
            $adjType,
            $adjLabel,
            $plan['current']['financials'],
            $afterSummary['financials'],
            ['reason' => $verifiedDeposit ? 'Applied after additional deposit verification' : null]
        );

        // QA-22: Supersede any older review_required recovery quotes on this booking once a new change commits.
        $groupIds = $freshLead->groupSiblings()->pluck('id')->all();
        BookingChangeQuote::query()
            ->whereIn('booking_id', $groupIds)
            ->get()
            ->each(function (BookingChangeQuote $oldQuote) use ($freshLead) {
                if (($oldQuote->result['status'] ?? null) === 'review_required') {
                    $res = is_array($oldQuote->result) ? $oldQuote->result : [];
                    $res['status'] = 'resolved_by_commit';
                    $res['resolved_at'] = now()->toIso8601String();
                    $res['resolved_booking_id'] = $freshLead->id;
                    $oldQuote->update(['result' => $res]);
                }
            });

        AuditLog::log('booking_change_committed', $freshLead, $plan['current'], $plan['proposed']);

        return ['status' => 'committed', 'booking_id' => $freshLead->id, 'message' => 'Reservation updated.'] + $freshLead->fresh()->financialSummary();
    }

    private function applyParty(Booking $item, array $row): void
    {
        $party = $row['party'];
        $item->special_requests = Booking::applyPartyToNotes($item->special_requests, $party['adults'], $party['children']);
        $auditTrail = app(\App\Services\Pricing\FinancialAuditTrail::class);
        $taxExCents = (int) ($row['claim_policy']['tax_exemption_centavos'] ?? 0);
        $links = [];
        foreach ($row['claim_updates'] as $id => $update) {
            $claim = BookingDiscountClaim::whereKey($id)->firstOrFail();
            $basisWithHistory = $auditTrail->appendClaimHistory(
                $claim,
                'recalculated_by_modification',
                $update['verification_basis'],
                BookingFinancials::centavos($update['computed_amount']),
                $taxExCents,
                $claim->verified_by,
                $update['status'],
                $item->id
            );
            $claim->update([
                'booking_id' => $item->id, 'status' => $update['status'],
                'verification_basis' => $basisWithHistory, 'computed_amount' => $update['computed_amount'],
            ]);
            if ($update['guest_key'] !== null) {
                $links[$update['guest_key']] ??= $id;
            }
        }

        $newClaims = $row['new_claims'] ?? [];
        $createdNewClaims = [];
        $index = 0;
        foreach ($party['guests'] as $key => $guest) {
            $index++;
            $createdClaim = null;
            if (isset($newClaims[$key])) {
                $nc = $newClaims[$key];
                $createdClaim = $item->discountClaims()->create([
                    'discount_id' => $nc['discount_id'],
                    'discount_name' => $nc['discount_name'],
                    'discount_value' => $nc['discount_value'],
                    'discount_applies_to' => $nc['discount_applies_to'],
                    'holder_name' => $nc['holder_name'],
                    'id_number' => $nc['id_number'],
                    'proof_path' => $nc['proof_path'],
                    'computed_amount' => 0,
                    'status' => BookingDiscountClaim::STATUS_PENDING,
                ]);
                $createdNewClaims[] = $createdClaim;
            }

            if ($guest['id'] !== null) {
                $updates = [
                    'booking_id' => $item->id,
                    'guest_index' => $index,
                    'booking_discount_claim_id' => $createdClaim?->id ?? $guest['claim_id'] ?? $links[$key] ?? null,
                ];
                if ($createdClaim) {
                    $updates['discount_id'] = $createdClaim->discount_id;
                }
                if (! empty($guest['edited'])) {
                    $updates['first_name'] = $guest['first_name'];
                    $updates['middle_name'] = $guest['middle_name'];
                    $updates['last_name'] = $guest['last_name'];
                    $updates['age'] = $guest['age'];
                    $updates['guest_category'] = $guest['guest_category'];
                }
                BookingGuest::whereKey($guest['id'])->update($updates);
            } elseif (! empty($guest['is_new']) || ! empty($guest['edited'])) {
                $item->guests()->create([
                    'guest_index' => $index,
                    'is_primary' => false,
                    'first_name' => $guest['first_name'] ?: 'Guest',
                    'middle_name' => $guest['middle_name'] ?? null,
                    'last_name' => $guest['last_name'] ?: (string) $index,
                    'age' => $guest['age'],
                    'guest_category' => $guest['guest_category'] ?? BookingGuest::CATEGORY_ADULT,
                    'discount_id' => $createdClaim?->discount_id ?? null,
                    'booking_discount_claim_id' => $createdClaim?->id ?? null,
                ]);
            }
        }
        if ($row['breakdown'] || $createdNewClaims !== []) {
            $claimIds = array_merge(array_keys($row['claim_updates']), array_map(fn ($c) => $c->id, $createdNewClaims));
            $claims = $item->discountClaims()->whereIn('id', $claimIds)->get();
            if ($row['breakdown']) {
                $item->discount_id = $row['promotion_id'];
            }
            $item->discount_verification_status = $claims->contains('status', BookingDiscountClaim::STATUS_PENDING)
                ? BookingDiscountClaim::STATUS_PENDING
                : ($claims->contains('status', BookingDiscountClaim::STATUS_APPROVED) ? BookingDiscountClaim::STATUS_APPROVED : null);
            if ($row['breakdown']) {
                $labels = $claims->where('computed_amount', '>', 0)->pluck('discount_name');
                if (($row['claim_policy']['promotion_discount_centavos'] ?? 0) > 0 && $row['promotion_id']) {
                    $labels->prepend(\App\Models\Discount::find($row['promotion_id'])?->name);
                }
                $item->discount_label = $labels->filter()->unique()->implode(' + ') ?: null;
            }
        }
        $item->save();

        if ($createdNewClaims !== []) {
            \App\Models\NotificationModel::notifyAdminsAndStaff(
                'discount',
                'Discount ID Verification Needed',
                count($createdNewClaims).' new guest discount '.(count($createdNewClaims) === 1 ? 'claim' : 'claims').' submitted on modified reservation '.$item->displayReference().'.',
                ['booking_id' => $item->id]
            );
        }
    }

    private function applyClaimUpdatesOnly(Booking $item, array $row): void
    {
        $auditTrail = app(\App\Services\Pricing\FinancialAuditTrail::class);
        $taxExCents = (int) ($row['claim_policy']['tax_exemption_centavos'] ?? 0);
        foreach ($row['claim_updates'] as $id => $update) {
            $claim = BookingDiscountClaim::whereKey($id)->firstOrFail();
            $basisWithHistory = $auditTrail->appendClaimHistory(
                $claim,
                'recalculated_by_modification',
                $update['verification_basis'],
                BookingFinancials::centavos($update['computed_amount']),
                $taxExCents,
                $claim->verified_by,
                $update['status'],
                $item->id
            );
            $claim->update([
                'booking_id' => $item->id,
                'status' => $update['status'],
                'verification_basis' => $basisWithHistory,
                'computed_amount' => $update['computed_amount'],
            ]);
        }
        if ($row['breakdown']) {
            $claims = $item->discountClaims()->whereIn('id', array_keys($row['claim_updates']))->get();
            $item->discount_id = $row['promotion_id'] ?? $item->discount_id;
            $item->discount_verification_status = $claims->contains('status', BookingDiscountClaim::STATUS_PENDING)
                ? BookingDiscountClaim::STATUS_PENDING
                : ($claims->contains('status', BookingDiscountClaim::STATUS_APPROVED) ? BookingDiscountClaim::STATUS_APPROVED : null);
            $labels = $claims->where('computed_amount', '>', 0)->pluck('discount_name');
            if (($row['claim_policy']['promotion_discount_centavos'] ?? 0) > 0 && ! empty($row['promotion_id'])) {
                $labels->prepend(\App\Models\Discount::find($row['promotion_id'])?->name);
            }
            $item->discount_label = $labels->filter()->unique()->implode(' + ') ?: null;
            $item->save();
        }
    }

    private function legacyParties(array $roster, array $assignments, Collection $units): array
    {
        $parties = array_fill_keys($units->modelKeys(), []);
        foreach ($assignments as $key => $unitId) {
            if ($unitId !== null && array_key_exists($unitId, $parties)) {
                $parties[$unitId][$key] = $roster[$key];
            }
        }

        return $units->mapWithKeys(function (AccommodationUnit $unit) use ($parties) {
            $guests = $parties[$unit->id];
            $adults = count(array_filter($guests, fn (array $guest) => $guest['adult']));

            return [$unit->id => ['guests' => $guests, 'adults' => $adults, 'children' => count($guests) - $adults]];
        })->all();
    }

    private function lockInventory(Booking $booking, array $selection): void
    {
        $items = $booking->groupSiblings();
        $ids = $items->pluck('accommodation_unit_id')->concat($selection['add_unit_ids'])->push($selection['new_accommodation_unit_id'])
            ->concat(array_column($selection['accommodations'] ?? [], 'unit_id'))->filter();
        AccommodationUnit::whereKey($ids->unique()->sort()->all())->orderBy('id')->lockForUpdate()->get();
        Booking::whereKey($items->pluck('id')->all())->orderBy('id')->lockForUpdate()->get();
        $itemIds = $items->pluck('id');
        BookingGuest::whereIn('booking_id', $itemIds)->orderBy('id')->lockForUpdate()->get();
        BookingDiscountClaim::whereIn('booking_id', $itemIds)->orderBy('id')->lockForUpdate()->get();
        Payment::whereIn('booking_id', $this->financials->fundedBookingIds($booking, true, $itemIds->all()))->orderBy('id')->lockForUpdate()->get();
    }

    private function activities(Booking $booking, ?array $ids, ?int $guestCount = null): array
    {
        if ($ids === null) {
            return $booking->activities->toArray();
        }

        $available = ResortActivity::whereIn('id', $ids)->where('is_active', true)->where('is_bookable', true)->get()->keyBy('id');
        $guestCount ??= $booking->guests_count;
        return collect($ids)->map(function (int $id) use ($booking, $available, $guestCount) {
            $existing = $booking->activities->firstWhere('resort_activity_id', $id);
            if ($existing) {
                return $existing->toArray();
            }
            $activity = $available->get($id);
            if (! $activity || $activity->daily_limit || $activity->max_guests && $guestCount > $activity->max_guests) {
                throw ValidationException::withMessages(['activity_ids' => 'An activity requires a separate availability or party-size check.']);
            }

            return ['resort_activity_id' => $id, 'title' => $activity->title, 'price' => $activity->price, 'quantity' => max(1, $guestCount)];
        })->all();
    }

    private function selection(array $data): array
    {
        $ids = fn (string $key) => collect($data[$key] ?? [])->map(fn ($id) => (int) $id)->sort()->values()->all();

        $selection = [
            'new_accommodation_unit_id' => (int) ($data['new_accommodation_unit_id'] ?? 0),
            'add_unit_ids' => $ids('add_unit_ids'),
            'remove_booking_ids' => $ids('remove_booking_ids'),
            'activity_ids' => isset($data['activity_ids']) ? $ids('activity_ids') : null,
            'reschedule_check_in' => $data['reschedule_check_in'] ?? null,
            'reschedule_check_out' => $data['reschedule_check_out'] ?? null,
        ];
        if (isset($data['accommodations'])) {
            $selection['accommodations'] = array_map(fn (array $row) => [
                'booking_id' => isset($row['booking_id']) ? (int) $row['booking_id'] : null,
                'unit_id' => (int) $row['unit_id'],
            ], $data['accommodations']);
            $assignments = $data['guest_assignments'] ?? [];
            // Staged quotes store the normalized map; HTTP payloads send explicit rows.
            if (array_is_list($assignments)) {
                $assignments = array_column($assignments, 'unit_id', 'guest_key');
            }
            $selection['guest_assignments'] = array_map(fn ($id) => $id === null ? null : (int) $id, $assignments);
            ksort($selection['guest_assignments']);
            if (! empty($data['guest_details']) && is_array($data['guest_details'])) {
                $normalizedDetails = [];
                foreach ($data['guest_details'] as $k => $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    $gk = (string) ($row['guest_key'] ?? $k);
                    if ($gk === '') {
                        continue;
                    }
                    $normalizedDetails[$gk] = [
                        'guest_key' => $gk,
                        'first_name' => trim((string) ($row['first_name'] ?? '')),
                        'middle_name' => isset($row['middle_name']) && trim((string) $row['middle_name']) !== '' ? trim((string) $row['middle_name']) : null,
                        'last_name' => trim((string) ($row['last_name'] ?? '')),
                        'age' => isset($row['age']) && $row['age'] !== '' ? (int) $row['age'] : null,
                        'discount_id' => ! empty($row['discount_id']) ? (int) $row['discount_id'] : null,
                        'id_number' => isset($row['id_number']) && trim((string) $row['id_number']) !== '' ? trim((string) $row['id_number']) : null,
                    ];
                }
                ksort($normalizedDetails);
                if ($normalizedDetails !== []) {
                    $selection['guest_details'] = $normalizedDetails;
                }
            }
        }

        return $selection;
    }

    private function hash(array $plan): string
    {
        // Exclude raw payment transaction log (which changes when the staged deposit Payment is created/uploaded)
        // and uploaded proof filenames (which are stored at commit time after JSON preview)
        // while still hashing verified_payments_centavos, totals, discounts, fees, guest details, and revision state.
        unset(
            $plan['current']['financials']['payment_transactions'],
            $plan['proposed']['financials']['payment_transactions']
        );
        if (isset($plan['schedules']) && is_array($plan['schedules'])) {
            foreach ($plan['schedules'] as &$sched) {
                if (isset($sched['new_claims']) && is_array($sched['new_claims'])) {
                    foreach ($sched['new_claims'] as &$nc) {
                        unset($nc['proof_path']);
                    }
                    unset($nc);
                }
            }
            unset($sched);
        }

        return hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR));
    }

    private function authorize(Booking $booking, User $guest): void
    {
        abort_unless((int) $booking->user_id === $guest->id, 403);
    }
}
