<?php

namespace App\Services;

use App\Events\BookingCreated;
use App\Events\BookingUpdated;
use App\Events\CapacityUpdated;
use App\Exceptions\BookingConflictException;
use App\Exceptions\InvalidBookingTransitionException;
use App\Models\AccommodationUnit;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingDiscountClaim;
use App\Models\BookingExtension;
use App\Models\BookingScheduleRequest;
use App\Models\CapacitySchedule;
use App\Models\CashFlowEntry;
use App\Models\Discount;
use App\Models\HousekeepingTask;
use App\Models\NotificationModel;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\RefundRequest;
use App\Models\ResortActivity;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Finance\CashFlowService;
use App\Services\Pricing\BookingFinancials;
use App\Services\Pricing\DiscountClaimPricing;
use App\Services\Pricing\PriceBreakdownService;
use App\Support\BookingRules;
use App\Support\HousekeepingStatus;
use App\Support\Pricing\PriceBreakdown;
use App\Support\ResortPolicy;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Single place for reservation rules shared by the tourist portal, the
 * front-desk (manual) flow and the JSON API:
 *
 *  - availability is checked inside a transaction while the unit row is locked,
 *  - the daily visitor cap is enforced for every night of the stay,
 *  - status changes follow Booking::TRANSITIONS,
 *  - capacity counters are rebuilt from source data after every change.
 */
class BookingService
{
    /**
     * Create a regular (single-unit) reservation together with its payment record.
     *
     * @param  array  $data  {
     *                       unit: AccommodationUnit, check_in: string, check_out?: string|null,
     *                       guests_count: int, user_id?: int|null, guest_name_manual?: string|null,
     *                       guest_contact_manual?: string|null, special_requests?: string|null,
     *                       status?: string, booking_source?: string, payment_method: string,
     *                       created_by?: int|null
     *                       }
     *
     * @throws BookingConflictException
     */
    /** Why an hourly stay does not fit between opening and closing time, or null when it fits. */
    public static function outsideOpeningHours(Carbon $startAt, int $hours): ?string
    {
        $day = $startAt->format('Y-m-d');
        $opensAt = Carbon::parse($day.' '.BookingRules::openingTime());
        $closesAt = Carbon::parse($day.' '.BookingRules::closingTime());
        $endAt = $startAt->copy()->addHours($hours);
        $opens = $opensAt->format('g:i A');
        $closes = $closesAt->format('g:i A');
        $unit = $hours === 1 ? 'hour' : 'hours';

        if ($opensAt->copy()->addHours($hours)->gt($closesAt)) {
            return "A {$hours}-{$unit} stay does not fit between opening ({$opens}) and closing ({$closes}). Choose fewer hours.";
        }
        if ($startAt->lt($opensAt)) {
            return "The resort opens at {$opens}. Choose a start time from {$opens}.";
        }
        if ($endAt->gt($closesAt)) {
            return "This stay would end at {$endAt->format('g:i A')}, after closing time ({$closes}). Start by "
                .$closesAt->copy()->subHours($hours)->format('g:i A').' or choose fewer hours.';
        }

        return null;
    }

    public function createRegular(array $data): Booking
    {
        /** @var AccommodationUnit $unit */
        $unit = $data['unit'];
        $guests = (int) $data['guests_count'];
        $status = $data['status'] ?? Booking::STATUS_PENDING;
        $hourly = ($data['stay_type'] ?? 'night') === 'hour';
        $hourStart = null;
        $hours = null;
        $fromGuest = ($data['booking_source'] ?? 'online') !== 'manual';

        if ($hourly && $fromGuest && ! BookingRules::hourlyStaysEnabled()) {
            throw new BookingConflictException('Hourly stays are not available right now. Please book by the night.');
        }
        if ($hourly && ! $unit->allowsHourly()) {
            throw new BookingConflictException("Cottages are booked by the day only. Choose a day stay for {$unit->unit_number}, or pick a room for an hourly stay.");
        }

        if ($hourly) {
            $hours = (int) ($data['hours_count'] ?? 0);
            $hourStart = (string) ($data['hour_start'] ?? '');
            if ($hours < 1 || $hours > 12) {
                throw new BookingConflictException('Choose between 1 and 12 hours for an hourly stay.');
            }
            if (! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $hourStart)) {
                throw new BookingConflictException('Choose a start time for the hourly stay.');
            }
            $startAt = Carbon::parse(Carbon::parse($data['check_in'])->format('Y-m-d').' '.$hourStart);
            $earliestAllowed = $fromGuest ? now()->startOfMinute() : now()->subMinutes(15);
            if ($startAt->lt($earliestAllowed)) {
                throw new BookingConflictException('Choose a start time that has not already passed.');
            }
            $endAt = $startAt->copy()->addHours($hours);
            if ($fromGuest && ($message = self::outsideOpeningHours($startAt, $hours))) {
                throw new BookingConflictException($message);
            }
            $exclusive = $endAt->copy()->startOfDay();
            if ($endAt->gt($exclusive)) {
                $exclusive->addDay();
            }
            $checkIn = $startAt->format('Y-m-d');
            $checkOut = $exclusive->format('Y-m-d');
            $nights = 0;
            $total = round($unit->hourlyRate() * $hours, 2);
            $timeSlot = $startAt->format('g:i A').' – '.$endAt->format('g:i A').' ('.$hours.' '.($hours === 1 ? 'hour' : 'hours').')';
        } else {
            [$checkIn, $checkOut, $nights] = Booking::normaliseStay($data['check_in'], $data['check_out'] ?? null);
            $minNights = BookingRules::minNights();
            if ($fromGuest && $nights < $minNights) {
                throw new BookingConflictException("Overnight stays need at least {$minNights} nights.");
            }
            $total = round((float) $unit->price_per_night * $nights, 2);
            $timeSlot = $data['time_slot'] ?? BookingRules::defaultTimeSlot();
        }

        $this->assertWithinOneYearWindow($checkIn, $checkOut);

        $addons = $this->activityAddons($data['activity_ids'] ?? [], $data['activity_people'] ?? []);
        $actSub = $this->activityTotal($addons);
        $discountClaimsInput = array_values(array_filter(
            (array) ($data['discount_claims'] ?? []),
            fn ($c) => is_array($c) && ! empty($c['discount_id'])
        ));
        $resolvedClaims = [];
        if ($discountClaimsInput !== [] && Discount::ready()) {
            $claimDiscIds = array_values(array_unique(array_map(fn ($c) => (int) $c['discount_id'], $discountClaimsInput)));
            $claimModels = Discount::query()->whereIn('id', $claimDiscIds)->get()->keyBy('id');
            foreach ($discountClaimsInput as $c) {
                $dm = $claimModels->get((int) $c['discount_id']);
                if (! $dm || ! $dm->isCurrentlyValid()) {
                    continue;
                }
                $resolvedClaims[] = [
                    'model'              => $dm,
                    'holder_name'        => trim((string) ($c['holder_name'] ?? '')),
                    'id_number'          => trim((string) ($c['id_number'] ?? '')),
                    'proof_path'         => $c['proof_path'] ?? null,
                    'guest_index'        => isset($c['guest_index']) ? (int) $c['guest_index'] : null,
                    'verified_in_person' => array_key_exists('verified_in_person', $c)
                        ? (bool) $c['verified_in_person']
                        : (($data['booking_source'] ?? 'online') === 'manual'),
                ];
            }
        }

        $resolvedDiscount = null;
        if ($resolvedClaims === [] && ! isset($data['_discount_override'])) {
            $resolvedDiscount = $this->resolveDiscountModel($data, $unit->unit_type, $actSub);
            if ($resolvedDiscount) {
                $data['_discount_model'] = $resolvedDiscount;
            }
        }
        $pendingIdDiscount = ($resolvedClaims !== [] && ($data['booking_source'] ?? 'online') !== 'manual')
            || (($data['discount_verification_status'] ?? null) === 'pending'
                && ($data['booking_source'] ?? 'online') !== 'manual'
                && ($resolvedDiscount !== null || ! empty($data['_discount_override'])));
        if ($pendingIdDiscount) {
            $data['_defer_discount'] = true;
            if (BookingRules::downPaymentEnabled() && BookingRules::downPaymentPercent() > 0) {
                $data['payment_plan'] = 'down';
                $data['_lock_downpayment_only'] = true;
            }
        }
        $breakdown = $this->breakdownForStay($unit, $hourly, $hours ?? 0, $nights, $addons, $data);
        $total = $breakdown->grandTotal;

        if ($status === Booking::STATUS_CHECKED_IN) {
            if (Carbon::parse($checkIn)->startOfDay()->gt(now('Asia/Manila')->startOfDay())) {
                throw new BookingConflictException('A guest can only be checked in on the arrival day. Save this booking as paid or pending instead.');
            }
            if ($unit->status === AccommodationUnit::STATUS_UNDER_MAINTENANCE) {
                throw new BookingConflictException("{$unit->unit_number} is currently under maintenance and cannot be checked into.");
            }
            $occupant = Booking::query()
                ->where('accommodation_unit_id', $unit->id)
                ->where('status', Booking::STATUS_CHECKED_IN)
                ->first();
            if ($occupant) {
                throw new BookingConflictException("{$unit->unit_number} is still occupied by {$occupant->guest_name} ({$occupant->reference_no}). Check them out first.");
            }
        }

        if (! $unit->is_available) {
            throw new BookingConflictException("{$unit->unit_number} is currently marked unavailable by management.");
        }

        if ($guests > $unit->totalCapacityWithExtras()) {
            throw new BookingConflictException("Guests count exceeds the capacity limit of {$unit->totalCapacityWithExtras()} guests for {$unit->unit_number} ({$unit->partyLabel()}).");
        }
        $manifestAges = collect((array) ($data['guest_manifest'] ?? []))
            ->filter(fn ($row) => is_array($row) && array_key_exists('age', $row) && $row['age'] !== null && $row['age'] !== '')
            ->map(fn ($row) => (int) $row['age'])
            ->values()
            ->all();
        if (isset($data['adults']) && ($message = $unit->partyProblem((int) $data['adults'], (int) ($data['children'] ?? 0), $manifestAges))) {
            throw new BookingConflictException($message);
        }

        $booking = DB::transaction(function () use ($unit, $checkIn, $checkOut, $nights, $guests, $status, $data, $hourly, $hourStart, $hours, $total, $timeSlot, $addons, $breakdown, $pendingIdDiscount, $resolvedClaims) {
            // Serialise concurrent attempts on the same unit.
            AccommodationUnit::whereKey($unit->id)->lockForUpdate()->first();

            $this->assertUnitAvailable($unit, $checkIn, $checkOut, null, $hourly ? $hourStart : null, $hourly ? $hours : null);
            $this->assertDailyCapacity($checkIn, $checkOut, $guests);
            $this->assertActivitySpots($addons, $checkIn);

            $hasDiscountMeta = $breakdown->discount > 0 || $pendingIdDiscount || $resolvedClaims !== [];
            $claimsSummaryLabel = null;
            if ($resolvedClaims !== []) {
                $groupedLabels = [];
                foreach ($resolvedClaims as $rc) {
                    $lbl = $rc['model']->name.' ('.$rc['model']->formattedValue().')';
                    $groupedLabels[$lbl] = ($groupedLabels[$lbl] ?? 0) + 1;
                }
                $parts = [];
                foreach ($groupedLabels as $lbl => $cnt) {
                    $parts[] = $cnt > 1 ? "{$cnt}× {$lbl}" : $lbl;
                }
                $claimsSummaryLabel = implode(' + ', $parts);
            }
            $firstClaim = $resolvedClaims[0] ?? null;

            $booking = Booking::create(array_merge([
                'reference_no' => Booking::generateReferenceNo(),
                'booking_type' => 'regular',
                'booking_source' => $data['booking_source'] ?? 'online',
                'user_id' => $data['user_id'] ?? null,
                'guest_name_manual' => $data['guest_name_manual'] ?? null,
                'guest_contact_manual' => $data['guest_contact_manual'] ?? null,
                'accommodation_unit_id' => $unit->id,
                'booking_date' => $checkIn,
                'check_in_date' => $checkIn,
                'check_out_date' => $checkOut,
                'nights_count' => $nights,
                'stay_type' => $hourly ? 'hour' : 'night',
                'hours_count' => $hourly ? $hours : null,
                'hour_start' => $hourly ? $hourStart : null,
                'effective_check_in_time' => $hourly ? null : ($data['effective_check_in_time'] ?? null),
                'effective_check_out_time' => $hourly ? null : ($data['effective_check_out_time'] ?? null),
                'time_slot' => $timeSlot,
                'guests_count' => $guests,
                'status' => $status,
                'checked_in_at' => $status === Booking::STATUS_CHECKED_IN ? now('Asia/Manila') : null,
                'checked_in_by' => $status === Booking::STATUS_CHECKED_IN ? ($data['created_by'] ?? auth()->id()) : null,
                'special_requests' => $data['special_requests'] ?? null,
                'discount_id' => $hasDiscountMeta
                    ? ($firstClaim ? $firstClaim['model']->id : ($data['_discount_override']['id'] ?? ($data['_discount_model']->id ?? null)))
                    : null,
                'discount_label' => $hasDiscountMeta
                    ? ($claimsSummaryLabel ?? ($data['_discount_override']['label'] ?? (isset($data['_discount_model'])
                        ? $data['_discount_model']->name.' ('.$data['_discount_model']->formattedValue().')'
                        : null)))
                    : null,
                'discount_holder_name' => $hasDiscountMeta ? ($firstClaim ? $firstClaim['holder_name'] : ($data['discount_holder_name'] ?? null)) : null,
                'discount_id_number' => $hasDiscountMeta ? ($firstClaim ? $firstClaim['id_number'] : ($data['discount_id_number'] ?? null)) : null,
                'discount_proof_path' => $hasDiscountMeta ? ($firstClaim ? $firstClaim['proof_path'] : ($data['discount_proof_path'] ?? null)) : null,
                'discount_verification_status' => $hasDiscountMeta ? ($resolvedClaims !== [] ? 'pending' : ($data['discount_verification_status'] ?? null)) : null,
                'eligible_discount_guests' => $hasDiscountMeta ? ($resolvedClaims !== [] ? count($resolvedClaims) : max(1, (int) ($data['eligible_discount_guests'] ?? 1))) : 1,
                'policy_snapshot' => ResortPolicy::buildSnapshot(),
            ], $breakdown->snapshotColumns()));

            $createdClaimsByGuestIdx = [];
            $createdClaimsByIdNum = [];
            $isManualBooking = ($data['booking_source'] ?? 'online') === 'manual';
            $hasImmediateApprovedClaims = false;
            if ($resolvedClaims !== [] && BookingDiscountClaim::ready()) {
                foreach ($resolvedClaims as $rc) {
                    $dm = $rc['model'];
                    $approveNow = $isManualBooking && $guests === 1 && ! empty($rc['verified_in_person']);
                    if ($approveNow) {
                        $hasImmediateApprovedClaims = true;
                    }
                    $createdClaim = BookingDiscountClaim::create([
                        'booking_id'          => $booking->id,
                        'discount_id'         => $dm->id,
                        'discount_name'       => $dm->name,
                        'discount_type'       => $dm->type === Discount::TYPE_FIXED ? Discount::TYPE_FIXED : Discount::TYPE_PERCENT,
                        'discount_value'      => (float) $dm->value,
                        'discount_applies_to' => $dm->applies_to ?? 'all',
                        'discount_scope'      => $dm->effectiveScope(),
                        'max_discount_amount' => $dm->max_discount_amount,
                        'holder_name'         => $rc['holder_name'] ?: 'Guest',
                        'id_number'           => $rc['id_number'] ?: ($approveNow ? 'Verified at desk' : 'N/A'),
                        'proof_path'          => $rc['proof_path'],
                        'computed_amount'     => 0,
                        'status'              => $approveNow ? BookingDiscountClaim::STATUS_APPROVED : BookingDiscountClaim::STATUS_PENDING,
                        'verified_by'         => $approveNow ? ($data['created_by'] ?? auth()->id()) : null,
                        'verified_at'         => $approveNow ? now() : null,
                    ]);
                    if (! empty($rc['guest_index'])) {
                        $createdClaimsByGuestIdx[(int) $rc['guest_index']] = $createdClaim->id;
                    }
                    if (! empty($rc['id_number'])) {
                        $createdClaimsByIdNum[strtoupper(trim((string) $rc['id_number']))] = $createdClaim->id;
                    }
                }
            }

            if (! empty($data['guest_manifest']) && is_array($data['guest_manifest']) && \App\Models\BookingGuest::ready()) {
                foreach ($data['guest_manifest'] as $gIdx => $gm) {
                    $num = (int) ($gm['guest_index'] ?? ($gIdx + 1));
                    $claimId = $createdClaimsByGuestIdx[$num]
                        ?? (! empty($gm['id_number']) ? ($createdClaimsByIdNum[strtoupper(trim((string) $gm['id_number']))] ?? null) : null);
                    \App\Models\BookingGuest::create([
                        'booking_id'                => $booking->id,
                        'guest_index'               => $num,
                        'is_primary'                => (bool) ($gm['is_primary'] ?? ($num === 1)),
                        'first_name'                => (string) ($gm['first_name'] ?? 'Guest'),
                        'middle_name'               => $gm['middle_name'] ?? null,
                        'last_name'                 => (string) ($gm['last_name'] ?? "#{$num}"),
                        'age'                       => isset($gm['age']) && $gm['age'] !== '' ? (int) $gm['age'] : null,
                        'guest_category'            => (string) ($gm['guest_category'] ?? \App\Models\BookingGuest::categoryForAge(isset($gm['age']) ? (int) $gm['age'] : null)),
                        'discount_id'               => ! empty($gm['discount_id']) ? (int) $gm['discount_id'] : null,
                        'booking_discount_claim_id' => $claimId,
                    ]);
                }
            }

            $this->saveActivities($booking, $addons);
            app(PriceBreakdownService::class)->persist($booking, $breakdown);
            app(\App\Services\Pricing\FinancialAuditTrail::class)->ensureOriginalSnapshot($booking);

            if ($hasImmediateApprovedClaims) {
                $beforeImmediate = $booking->financialSummary(true)['financials'];
                $this->recalculateBookingFromClaims($booking);
                $booking->refresh();
                $auditTrail = app(\App\Services\Pricing\FinancialAuditTrail::class);
            $auditTrail->ensureOriginalSnapshot($booking, true);
            $beforeFinancials = app(BookingFinancials::class)->forBooking($booking->fresh(), false)['financials'];

            $total = (float) $booking->total_amount;
                app(\App\Services\Pricing\FinancialAuditTrail::class)->recordAdjustment(
                    $booking,
                    'discount_verification',
                    'Front-desk discount verified at booking',
                    $beforeImmediate,
                    $booking->financialSummary(true)['financials'],
                    ['actor_id' => $data['created_by'] ?? auth()->id()]
                );
            }

            $method = $data['payment_method'];
            $isCash = PaymentMethod::isCash($method);
            $paidUpFront = in_array($status, [Booking::STATUS_PAID, Booking::STATUS_CHECKED_IN], true);
            $plan = $breakdown->payment['payment_plan'] ?? 'full';
            $due = (float) ($breakdown->payment['amount_due'] ?? $total);
            $balance = (float) ($breakdown->payment['remaining_balance'] ?? 0);
            $manualCustomDown = ! empty($breakdown->payment['custom_downpayment']);
            $cashTendered = null;
            $cashChange = null;

            if ($isManualBooking) {
                $manualPlan = (string) ($data['manual_payment_plan'] ?? 'full');
                $manualPaid = isset($data['manual_amount_paid']) && $data['manual_amount_paid'] !== '' && $data['manual_amount_paid'] !== null
                    ? round(max(0.0, (float) $data['manual_amount_paid']), 2)
                    : null;

                if ($manualPlan === 'pay_later') {
                    $paidUpFront = false;
                    $plan = 'full';
                    $due = $total;
                    $balance = $total;
                    if ($booking->status === Booking::STATUS_PAID) {
                        $booking->update(['status' => Booking::STATUS_PENDING]);
                    }
                } elseif ($manualPlan === 'partial' && $manualPaid !== null && $manualPaid > 0 && $manualPaid < $total) {
                    $paidUpFront = true;
                    $plan = 'down';
                    $due = $manualPaid;
                    $balance = round(max(0.0, $total - $due), 2);
                    $manualCustomDown = true;
                } else {
                    $paidUpFront = true;
                    $plan = 'full';
                    $due = $total;
                    $balance = 0.0;
                }

                if ($isCash && $paidUpFront && isset($data['cash_tendered']) && $data['cash_tendered'] !== '' && $data['cash_tendered'] !== null) {
                    $cashTendered = round((float) $data['cash_tendered'], 2);
                    if ($cashTendered >= $due) {
                        $cashChange = round($cashTendered - $due, 2);
                    }
                }
            }

            $paymentMeta = array_merge(
                $this->paymentMetadata($data, $method, $plan, $total, $balance, $paidUpFront && $isCash, (float) $due),
                array_filter([
                    'custom_downpayment'   => $manualCustomDown ? true : null,
                    'down_payment_percent' => $plan === 'down'
                        ? ($total > 0 ? round(($due / $total) * 100, 1) : ($breakdown->payment['down_payment_percent'] ?? null))
                        : null,
                    'guest_reference'      => filled($data['payment_reference'] ?? null) ? trim((string) $data['payment_reference']) : null,
                    'cash_tendered'        => $cashTendered,
                    'cash_change'          => $cashChange,
                ], fn ($v) => $v !== null)
            );
            if ($isManualBooking && $paidUpFront && ! $isCash) {
                $paymentMeta['amount_collected'] = round($due, 2);
                $paymentMeta['paid_amount'] = round($due, 2);
            }

            Payment::create([
                'booking_id' => $booking->id,
                'amount' => $due,
                'gateway' => $method,
                'payment_channel' => $method,
                'transaction_id' => $this->transactionId($data['booking_source'] ?? 'online', $isCash),
                'card_last_four' => PaymentMethod::isCard($method) ? ($data['card_last_four'] ?? null) : null,
                'proof_path' => $data['payment_proof_path'] ?? null,
                'status' => $paidUpFront ? 'success' : 'pending',
                'is_cash_on_arrival' => $isCash,
                'metadata' => $paymentMeta,
            ]);

            $booking->unsetRelation('payment');
            $booking->syncDerivedStatuses(true);

            CapacitySchedule::recalculateForBooking($booking);

            return $booking;
        });

        $this->broadcastCapacity($booking);
        broadcast(new BookingCreated($booking))->toOthers();
        \App\Support\Realtime::bumpBookings();
        \App\Support\Realtime::bumpPayments();

        $fresh = $booking->fresh(['payment', 'accommodationUnit']);
        if ($fresh->status === Booking::STATUS_CHECKED_IN) {
            try {
                app(HousekeepingService::class)->onBookingStatusChanged($fresh, Booking::STATUS_PAID, Booking::STATUS_CHECKED_IN);
            } catch (\Throwable $e) {
                Log::warning('Housekeeping sync failed on immediate check-in: '.$e->getMessage());
            }
        }
        if ($fresh->status === Booking::STATUS_PENDING
            && $fresh->booking_source !== 'manual'
            && $fresh->payment
            && ! $fresh->payment->is_cash_on_arrival
            && (PaymentMethod::isGateway($fresh->payment->gateway) || PaymentMethod::needsProof($fresh->payment->gateway))) {
            app(ExpirationService::class)->createBookingHold($fresh);
        }

        return $fresh->fresh(['payment', 'accommodationUnit']) ?? $booking;
    }

    /**
     * Book several rooms and cottages in one checkout. Each unit gets its own booking and payment,
     * all saved together or not at all. The adults and children are spread over the units, activities
     * go on the first booking, and the first payment collects the money for the whole group.
     *
     * @param  AccommodationUnit[]  $units
     * @return Booking[]
     *
     * @throws BookingConflictException
     */
    public function createGroup(array $units, array $data): array
    {
        $units = array_values($units);
        if ($units === []) {
            throw new BookingConflictException('Choose at least one room or cottage.');
        }

        $adults = (int) ($data['adults'] ?? 0);
        $children = (int) ($data['children'] ?? 0);
        if ($adults < 1) {
            $adults = max(1, (int) ($data['guests_count'] ?? 1));
            $children = 0;
        }
        $manifest = collect($data['guest_manifest'] ?? []);
        $explicitAssignments = $manifest->contains(fn (array $guest) => ! empty($guest['assigned_unit_id']));
        $rosters = $explicitAssignments
            ? $this->assignedGuestRosters($units, $manifest->all(), $adults, $children)
            : [];
        $parties = $explicitAssignments
            ? array_map(fn ($guests) => [
                collect($guests)->where('guest_category', \App\Models\BookingGuest::CATEGORY_ADULT)->count(),
                collect($guests)->where('guest_category', '!=', \App\Models\BookingGuest::CATEGORY_ADULT)->count(),
            ], $rosters)
            : self::splitParty($units, $adults, $children);
        $note = trim((string) ($data['special_requests'] ?? ''));

        $bookings = DB::transaction(function () use ($units, $parties, $data, $note, $adults, $children, $rosters) {
            AccommodationUnit::whereKey(collect($units)->pluck('id')->all())->orderBy('id')->lockForUpdate()->get();
            $perUnitOverrides = [];
            $perUnitDiscountMeta = [];
            $perUnitClaims = [];
            $stripDiscountIndexes = [];
            $groupLockDownpayment = false;

            $groupClaimsInput = array_values(array_filter(
                (array) ($data['discount_claims'] ?? []),
                fn ($c) => is_array($c) && ! empty($c['discount_id'])
            ));

            if (count($units) > 1 && $groupClaimsInput !== []) {
                if (($data['booking_source'] ?? 'online') !== 'manual' && BookingRules::downPaymentEnabled() && BookingRules::downPaymentPercent() > 0) {
                    $groupLockDownpayment = true;
                }
                // Distribute mixed claims across rooms: 1 claim per room first, then round-robin if more claims than rooms
                foreach ($units as $idx => $u) {
                    $perUnitClaims[$idx] = [];
                }
                foreach ($groupClaimsInput as $cIdx => $claimRow) {
                    $targetUnitIdx = $cIdx % count($units);
                    if ($rosters !== []) {
                        $guestIndex = (int) ($claimRow['guest_index'] ?? 0);
                        $targetUnitIdx = collect($rosters)->search(fn (array $guests) => collect($guests)->contains(
                            fn (array $guest) => $guest['guest_index'] === $guestIndex
                        ), true);
                        if ($targetUnitIdx === false) {
                            throw new BookingConflictException('Attach each discount claim to the guest who qualifies.');
                        }
                    }
                    $perUnitClaims[$targetUnitIdx][] = $claimRow;
                }
                foreach ($units as $idx => $u) {
                    if ($perUnitClaims[$idx] === []) {
                        $stripDiscountIndexes[$idx] = true;
                        $perUnitOverrides[$idx] = null;
                    }
                }
            } elseif (count($units) > 1 && (! empty($data['discount_id']) || ! empty($data['discount_code']))) {
                $hourly = ($data['stay_type'] ?? 'night') === 'hour';
                $hours = $hourly ? max(1, (int) ($data['hours_count'] ?? 1)) : 0;
                $nights = 1;
                if (! $hourly) {
                    [, , $nights] = Booking::normaliseStay($data['check_in'], $data['check_out'] ?? null);
                }
                $addons = $this->activityAddons($data['activity_ids'] ?? [], $data['activity_people'] ?? []);
                $actSub = $this->activityTotal($addons);

                $groupDiscount = $this->resolveDiscountModel($data, null, $actSub);
                if ($groupDiscount) {
                    $eligibleSubs = [];
                    foreach ($units as $idx => $u) {
                        $uBase = $hourly ? round($u->hourlyRate() * $hours, 2) : round((float) $u->price_per_night * max(1, $nights), 2);
                        $uAct = $idx === 0 ? $actSub : 0.0;
                        $eligibleSubs[$idx] = match ($groupDiscount->applies_to) {
                            'room' => $u->unit_type === 'room' ? $uBase : 0.0,
                            'cottage' => $u->unit_type === 'cottage' ? $uBase : 0.0,
                            'activity' => $uAct,
                            default => round($uBase + $uAct, 2),
                        };
                    }
                    $eligibleIndexes = array_keys(array_filter($eligibleSubs, fn ($v) => $v > 0));
                    $label = $groupDiscount->name.' ('.$groupDiscount->formattedValue().')';
                    $scope = $groupDiscount->effectiveScope();
                    $isPendingId = ($data['discount_verification_status'] ?? null) === 'pending'
                        && (($data['booking_source'] ?? 'online') !== 'manual');

                    if ($isPendingId && BookingRules::downPaymentEnabled() && BookingRules::downPaymentPercent() > 0) {
                        $groupLockDownpayment = true;
                    }

                    if ($scope === Discount::SCOPE_PER_ID_SINGLE_UNIT) {
                        // Build submitted IDs list: primary ID + any additional uploaded IDs
                        $submittedIds = [];
                        if (! empty($data['discount_holder_name']) || ! empty($data['discount_id_number']) || ! empty($data['discount_proof_path'])) {
                            $submittedIds[] = [
                                'holder_name' => $data['discount_holder_name'] ?? null,
                                'id_number'   => $data['discount_id_number'] ?? null,
                                'proof_path'  => $data['discount_proof_path'] ?? null,
                            ];
                        }
                        foreach ((array) ($data['discount_additional_ids'] ?? []) as $extraId) {
                            if (is_array($extraId)) {
                                $submittedIds[] = $extraId;
                            }
                        }

                        $eligibleIdCount = max(1, (int) ($data['eligible_discount_guests'] ?? max(1, count($submittedIds))));
                        $maxDiscountedUnits = min(
                            count($eligibleIndexes),
                            $eligibleIdCount * $groupDiscount->maxUnitsPerId()
                        );
                        $allowedIndexes = array_slice($eligibleIndexes, 0, $maxDiscountedUnits);

                        foreach ($units as $idx => $u) {
                            $slotPos = array_search($idx, $allowedIndexes, true);
                            if ($slotPos === false) {
                                $stripDiscountIndexes[$idx] = true;
                                $perUnitOverrides[$idx] = null;
                                continue;
                            }

                            $idInfo = $submittedIds[(int) floor($slotPos / $groupDiscount->maxUnitsPerId())] ?? ($submittedIds[0] ?? []);
                            $perUnitDiscountMeta[$idx] = [
                                'discount_holder_name'     => $idInfo['holder_name'] ?? ($data['discount_holder_name'] ?? null),
                                'discount_id_number'       => $idInfo['id_number'] ?? ($data['discount_id_number'] ?? null),
                                'discount_proof_path'      => $idInfo['proof_path'] ?? ($data['discount_proof_path'] ?? null),
                                'eligible_discount_guests' => 1,
                            ];

                            $unitDiscAmt = $groupDiscount->computeAmount(
                                $eligibleSubs[$idx],
                                max(1, $parties[$idx][0] + $parties[$idx][1]),
                                1,
                                $u->unit_type
                            );
                            $perUnitOverrides[$idx] = $unitDiscAmt > 0
                                ? ['id' => $groupDiscount->id, 'label' => $label, 'amount' => $unitDiscAmt]
                                : null;
                        }
                    } else {
                        $totalEligible = round(array_sum($eligibleSubs), 2);
                        $totalGroupGuests = max(1, $adults + $children);
                        $eligibleIdCount = max(1, (int) ($data['eligible_discount_guests'] ?? 1));
                        $groupDiscountAmt = $groupDiscount->computeAmount($totalEligible, $totalGroupGuests, $eligibleIdCount);

                        if ($groupDiscountAmt > 0 && $totalEligible > 0) {
                            $lastEligible = end($eligibleIndexes);
                            $allocated = 0.0;
                            foreach ($units as $idx => $u) {
                                if (($eligibleSubs[$idx] ?? 0) <= 0) {
                                    $stripDiscountIndexes[$idx] = true;
                                    $perUnitOverrides[$idx] = null;
                                    continue;
                                }
                                if ($idx === $lastEligible) {
                                    $share = round(max(0.0, $groupDiscountAmt - $allocated), 2);
                                } else {
                                    $share = round($groupDiscountAmt * ($eligibleSubs[$idx] / $totalEligible), 2);
                                    $allocated = round($allocated + $share, 2);
                                }
                                $perUnitOverrides[$idx] = $share > 0
                                    ? ['id' => $groupDiscount->id, 'label' => $label, 'amount' => $share]
                                    : null;
                            }
                        } else {
                            foreach ($units as $idx => $u) {
                                $stripDiscountIndexes[$idx] = true;
                                $perUnitOverrides[$idx] = null;
                            }
                        }
                    }
                }
            }

            $customGroupDown = (count($units) > 1 && isset($data['custom_downpayment_amount']) && $data['custom_downpayment_amount'] !== null && $data['custom_downpayment_amount'] !== '')
                ? round((float) $data['custom_downpayment_amount'], 2)
                : null;
            $manualGroupPaid = (count($units) > 1
                && ($data['booking_source'] ?? 'online') === 'manual'
                && ($data['manual_payment_plan'] ?? 'full') === 'partial'
                && isset($data['manual_amount_paid']) && $data['manual_amount_paid'] !== null && $data['manual_amount_paid'] !== '')
                ? round((float) $data['manual_amount_paid'], 2)
                : null;
            $perUnitCustomDown = [];
            $perUnitManualPaid = [];
            $groupAllocAmount = $manualGroupPaid ?? $customGroupDown;
            if ($groupAllocAmount !== null) {
                $hourlyG = ($data['stay_type'] ?? 'night') === 'hour';
                $hoursG = $hourlyG ? max(1, (int) ($data['hours_count'] ?? 1)) : 0;
                $nightsG = 1;
                if (! $hourlyG) {
                    [, , $nightsG] = Booking::normaliseStay($data['check_in'], $data['check_out'] ?? null);
                }
                $unitEsts = [];
                foreach ($units as $uIdx => $uObj) {
                    $unitEsts[$uIdx] = $hourlyG
                        ? round($uObj->hourlyRate() * $hoursG, 2)
                        : round((float) $uObj->price_per_night * max(1, $nightsG), 2);
                }
                $sumEst = round(array_sum($unitEsts), 2);
                $allocDown = 0.0;
                $lastIdx = count($units) - 1;
                foreach ($units as $uIdx => $uObj) {
                    if ($uIdx === $lastIdx) {
                        $shareVal = max(0.0, round($groupAllocAmount - $allocDown, 2));
                    } else {
                        $shareVal = $sumEst > 0 ? round($groupAllocAmount * ($unitEsts[$uIdx] / $sumEst), 2) : 0.0;
                        $allocDown = round($allocDown + $shareVal, 2);
                    }
                    if ($manualGroupPaid !== null) {
                        $perUnitManualPaid[$uIdx] = $shareVal;
                    } else {
                        $perUnitCustomDown[$uIdx] = $shareVal;
                    }
                }
            }

            $made = [];
            foreach ($units as $i => $unit) {
                [$a, $c] = $parties[$i];
                $party = $a.' '.($a === 1 ? 'adult' : 'adults').($c > 0 ? ', '.$c.' '.($c === 1 ? 'child' : 'children') : '');
                $unitData = array_merge($data, [
                    'unit' => $unit,
                    'guests_count' => $a + $c,
                    'adults' => $a,
                    'children' => $c,
                    'activity_ids' => $i === 0 ? ($data['activity_ids'] ?? []) : [],
                    'activity_people' => $i === 0 ? ($data['activity_people'] ?? []) : [],
                    'guest_manifest' => $rosters[$i] ?? ($i === 0 ? ($data['guest_manifest'] ?? []) : []),
                    'special_requests' => mb_substr(trim('Party: '.$party.'. '.$note), 0, 1000),
                ]);
                if (array_key_exists($i, $perUnitCustomDown)) {
                    $unitData['custom_downpayment_amount'] = $perUnitCustomDown[$i];
                }
                if (array_key_exists($i, $perUnitManualPaid)) {
                    $unitData['manual_amount_paid'] = $perUnitManualPaid[$i];
                }
                if ($groupLockDownpayment) {
                    $unitData['payment_plan'] = 'down';
                }
                if (count($units) > 1 && $groupClaimsInput !== []) {
                    $unitData['discount_claims'] = $perUnitClaims[$i] ?? [];
                }
                if (! empty($stripDiscountIndexes[$i])) {
                    unset(
                        $unitData['discount_id'],
                        $unitData['discount_code'],
                        $unitData['discount_holder_name'],
                        $unitData['discount_id_number'],
                        $unitData['discount_proof_path'],
                        $unitData['discount_verification_status'],
                        $unitData['eligible_discount_guests'],
                        $unitData['discount_claims']
                    );
                } elseif (isset($perUnitDiscountMeta[$i])) {
                    $unitData = array_merge($unitData, $perUnitDiscountMeta[$i]);
                }
                if (array_key_exists($i, $perUnitOverrides)) {
                    $unitData['_discount_override'] = $perUnitOverrides[$i];
                }
                $made[] = $this->createRegular($unitData);
            }

            if (count($made) > 1) {
                $groupRef = $made[0]->reference_no;
                $hasGroupRefCol = \Illuminate\Support\Facades\Schema::hasColumn('bookings', 'group_reference_no');

                foreach ($made as $i => $booking) {
                    $refUpdate = [];
                    if ($hasGroupRefCol) {
                        $refUpdate['group_reference_no'] = $groupRef;
                    }
                    if ($i > 0) {
                        $candidateRef = $groupRef . '-' . ($i + 1);
                        if (! Booking::withTrashed()->where('reference_no', $candidateRef)->whereKeyNot($booking->id)->exists()) {
                            $refUpdate['reference_no'] = $candidateRef;
                        }
                    }
                    if ($refUpdate !== []) {
                        $booking->update($refUpdate);
                        $booking->refresh();
                    }
                }

                $refs = array_map(fn (Booking $booking) => $booking->reference_no, $made);
                $payments = array_map(fn (Booking $booking) => $booking->payment()->first(), $made);

                // QA-09: Reconcile group downpayment to one authoritative centavo figure matching checkout,
                // allocating any ±1 centavo rounding residual deterministically onto the last unit.
                if ($customGroupDown === null && $manualGroupPaid === null) {
                    $allDownNonCash = collect($payments)->every(fn (?Payment $p) => $p !== null
                        && ! $p->isCashStyle()
                        && ($p->metadata['payment_plan'] ?? null) === 'down'
                        && $p->status === 'pending');
                    if ($allDownNonCash) {
                        $downPct = (int) ($payments[0]->metadata['down_payment_percent'] ?? BookingRules::downPaymentPercent());
                        if ($downPct > 0 && $downPct < 100) {
                            $groupTotalCents = array_sum(array_map(fn (Booking $b) => BookingFinancials::centavos($b->total_amount), $made));
                            $targetDepositCents = BookingFinancials::centavos(BookingRules::downPaymentDue($groupTotalCents / 100, $downPct));
                            $actualDepositCents = array_sum(array_map(fn (Payment $p) => BookingFinancials::centavos($p->amount), $payments));
                            $residualCents = $targetDepositCents - $actualDepositCents;
                            if ($residualCents !== 0) {
                                $lastIdx = count($payments) - 1;
                                $lastPay = $payments[$lastIdx];
                                $lastBooking = $made[$lastIdx];
                                $adjustedCents = max(1, BookingFinancials::centavos($lastPay->amount) + $residualCents);
                                $adjustedPesos = $adjustedCents / 100;
                                $lastTotalCents = BookingFinancials::centavos($lastBooking->total_amount);
                                $adjustedBalance = max(0.0, ($lastTotalCents - $adjustedCents) / 100);
                                $lastMeta = $lastPay->metadata ?? [];
                                $lastMeta['balance'] = $adjustedBalance;
                                $lastPay->update(['amount' => $adjustedPesos, 'metadata' => $lastMeta]);
                                $lastPay->refresh();
                                $payments[$lastIdx] = $lastPay;

                                if (is_array($lastBooking->price_breakdown)) {
                                    $pb = $lastBooking->price_breakdown;
                                    if (isset($pb['payment']) && is_array($pb['payment'])) {
                                        $pb['payment']['amount_due'] = $adjustedPesos;
                                        $pb['payment']['min_down_payment'] = $adjustedPesos;
                                        $pb['payment']['remaining_balance'] = $adjustedBalance;
                                    }
                                    $lastBooking->update(['price_breakdown' => $pb]);
                                    $lastBooking->refresh();
                                }
                            }
                        }
                    }
                }

                $lead = $payments[0];
                foreach ($made as $i => $booking) {
                    $others = implode(', ', array_values(array_diff($refs, [$booking->reference_no])));
                    $booking->update(['special_requests' => mb_substr($booking->special_requests.' Booked together with '.$others.'.', 0, 1000)]);
                    $payment = $payments[$i];
                    $meta = $payment->metadata ?? [];
                    $meta['group_reference_no'] = $groupRef;
                    $meta['group_refs'] = $refs;
                    if ($i === 0) {
                        $meta['group_payment_ids'] = array_map(fn (Payment $p) => $p->id, array_slice($payments, 1));
                    } else {
                        $meta['paid_with'] = $lead->id;
                        $meta['paid_with_ref'] = $groupRef;
                    }
                    $payment->update(['metadata' => $meta]);
                }
            }

            return $made;
        });

        return array_map(fn (Booking $booking) => $booking->fresh(['payment', 'accommodationUnit']), $bookings);
    }

    /**
     * Spread a party over the chosen units: one adult each first, then the rest of the adults,
     * then the children into the places that are left.
     *
     * @param  AccommodationUnit[]  $units
     * @return array<int, array{0: int, 1: int}> adults and children per unit
     *
     * @throws BookingConflictException
     */
    private function assignedGuestRosters(array $units, array $guests, int $adults, int $children): array
    {
        if (count($guests) !== $adults + $children) {
            throw new BookingConflictException('Enter a guest for every person in the declared party.');
        }

        $byUnit = collect($guests)->groupBy('assigned_unit_id');
        $unitIds = collect($units)->pluck('id');
        if ($byUnit->keys()->diff($unitIds)->isNotEmpty()) {
            throw new BookingConflictException('Assign every guest to a selected accommodation.');
        }

        $knownChildren = collect($guests)->filter(fn (array $guest) => isset($guest['age']) && $guest['age'] < 18)->count();
        $unassignedChildren = $children - $knownChildren;
        $rosters = [];
        foreach ($units as $unit) {
            $roster = $byUnit->get($unit->id, collect())->all();
            $hasAdult = collect($roster)->contains(fn (array $guest) => ($guest['age'] ?? 0) >= 18);
            foreach ($roster as &$guest) {
                if (! isset($guest['age']) && ! $hasAdult) {
                    $guest['guest_category'] = \App\Models\BookingGuest::CATEGORY_ADULT;
                    $guest['keep_adult_assignment'] = true;
                    $hasAdult = true;
                }
            }
            unset($guest);
            if (! $hasAdult) {
                throw new BookingConflictException("Assign at least one adult to {$unit->unit_number}.");
            }
            $rosters[] = $roster;
        }

        foreach ($rosters as $i => &$roster) {
            foreach ($roster as &$guest) {
                if ($unassignedChildren > 0 && ! isset($guest['age']) && empty($guest['keep_adult_assignment']) && empty($guest['discount_id'])) {
                    $guest['guest_category'] = \App\Models\BookingGuest::CATEGORY_CHILD;
                    $unassignedChildren--;
                }
            }
            unset($guest);
            $adultCount = collect($roster)->where('guest_category', \App\Models\BookingGuest::CATEGORY_ADULT)->count();
            if ($problem = $units[$i]->partyProblem($adultCount, count($roster) - $adultCount, array_column($roster, 'age'))) {
                throw new BookingConflictException($problem);
            }
        }
        unset($roster);
        if ($unassignedChildren !== 0) {
            throw new BookingConflictException('The guest ages and accommodation assignments must match the declared party.');
        }

        return $rosters;
    }

    public static function splitParty(array $units, int $adults, int $children): array
    {
        $count = count($units);
        $hasAgeRestrictedExtras = collect($units)->contains(fn (AccommodationUnit $u) => $u->extraGuestLimit() > 0);
        $maxAdultsTotal = array_sum(array_map(
            fn (AccommodationUnit $unit) => $unit->adultLimit() + ($unit->extraGuestMaxAge() === null ? $unit->extraGuestLimit() : 0),
            $units
        ));
        $totalCapacity = array_sum(array_map(fn (AccommodationUnit $unit) => $unit->totalCapacityWithExtras(), $units));
        $childSlots = max(0, $totalCapacity - $maxAdultsTotal);
        $what = $count === 1 ? $units[0]->unit_number.' fits' : 'These '.$count.' rooms and cottages fit';
        if ($count === 1) {
            $fits = $units[0]->partyLabel();
        } elseif ($hasAgeRestrictedExtras) {
            $fits = $maxAdultsTotal.' '.($maxAdultsTotal === 1 ? 'adult' : 'adults').' and up to '.$totalCapacity.' total guests';
        } else {
            $adultPart = 'up to '.$maxAdultsTotal.' '.($maxAdultsTotal === 1 ? 'adult' : 'adults');
            $fits = $childSlots > 0
                ? $adultPart.' and '.$childSlots.' '.($childSlots === 1 ? 'child' : 'children')
                : $adultPart;
        }

        if ($adults < $count) {
            throw new BookingConflictException('Each room or cottage needs at least one adult. Add more adults or choose fewer rooms and cottages.');
        }
        if ($adults > $maxAdultsTotal) {
            throw new BookingConflictException("{$what} {$fits}. Choose fewer adults or add another room or cottage.");
        }
        if (($adults + $children) > $totalCapacity) {
            $who = $children > 0 && ! $hasAgeRestrictedExtras ? 'children' : 'guests';
            throw new BookingConflictException("{$what} {$fits}. Choose fewer {$who} or add another room or cottage.");
        }

        $split = array_fill(0, $count, [1, 0]);
        $left = $adults - $count;
        foreach ($units as $i => $unit) {
            $adultCap = $unit->adultLimit() + ($unit->extraGuestMaxAge() === null ? $unit->extraGuestLimit() : 0);
            $add = min($left, max(0, $adultCap - 1));
            $split[$i][0] += $add;
            $left -= $add;
        }
        $left = $children;
        foreach ($units as $i => $unit) {
            $add = min($left, max(0, $unit->totalCapacityWithExtras() - $split[$i][0]));
            $split[$i][1] += $add;
            $left -= $add;
        }

        return $split;
    }

    /**
     * Move a booking to a new status, enforcing the transition table and
     * keeping payment + capacity consistent.
     *
     * @throws InvalidBookingTransitionException
     * @throws BookingConflictException when reinstating into an occupied slot
     */
    public function changeStatus(Booking $booking, string $newStatus, array $context = []): Booking
    {
        $oldStatus = $booking->status;

        if ($newStatus === $oldStatus) {
            return $booking;
        }

        if (! $booking->canTransitionTo($newStatus)) {
            $from = str_replace('_', ' ', $oldStatus);
            $to = str_replace('_', ' ', $newStatus);
            throw new InvalidBookingTransitionException("A {$from} reservation cannot be changed to {$to}.");
        }

        if ($oldStatus === Booking::STATUS_CANCELLED && $booking->payment?->refundSent()) {
            throw new InvalidBookingTransitionException('This booking cannot be reopened because its payment was already refunded to the guest. Create a new booking instead.');
        }

        if ($newStatus === Booking::STATUS_CHECKED_IN) {
            if ($booking->checkInDate()->gt(now('Asia/Manila')->startOfDay())) {
                throw new InvalidBookingTransitionException('Cannot check in yet — guest arrival date is ' . $booking->checkInDate()->format('m/d/Y') . '.');
            }
            if ($booking->stayHasEnded()) {
                throw new InvalidBookingTransitionException('Cannot check in — this reservation\'s stay period has already ended.');
            }
            if ($booking->isSpecialResort() && $booking->admin_approval_status !== 'approved') {
                throw new InvalidBookingTransitionException('Approve this exclusive full-resort booking before checking the guest in.');
            }
            if ($booking->needsDiscountApproval()) {
                throw new InvalidBookingTransitionException('Approve or reject the guest\'s Senior/PWD/Discount ID verification before check-in.');
            }
            $derivedPay = $booking->computeDerivedStatuses()['payment_status'];
            if (! in_array($derivedPay, [Booking::PAY_PARTIALLY_PAID, Booking::PAY_FULLY_PAID, Booking::PAY_REFUND_DUE], true)) {
                throw new InvalidBookingTransitionException('Record at least a partial or full payment before checking this guest in.');
            }
            if (! $booking->isSpecialResort() && $booking->accommodation_unit_id) {
                $unit = $booking->accommodationUnit;
                if ($unit && $unit->status === AccommodationUnit::STATUS_UNDER_MAINTENANCE) {
                    throw new InvalidBookingTransitionException("{$unit->unit_number} is currently under maintenance and cannot be checked into.");
                }
                $occupant = Booking::query()
                    ->where('accommodation_unit_id', $booking->accommodation_unit_id)
                    ->where('id', '!=', $booking->id)
                    ->where('status', Booking::STATUS_CHECKED_IN)
                    ->first();
                if ($occupant) {
                    throw new InvalidBookingTransitionException(($unit?->unit_number ?: 'This unit') . " is still occupied by {$occupant->guest_name} ({$occupant->reference_no}). Check them out first.");
                }

                // QA-14: Prevent check-in into rooms requiring housekeeping cleaning or inspection unless explicitly overridden.
                $dirtyUnits = [];
                $unitsToInspect = $booking->isGroupLead()
                    ? $booking->groupSiblings()->map->accommodationUnit->filter()
                    : collect([$unit])->filter();
                $blockedHkStatuses = [
                    HousekeepingStatus::DIRTY,
                    HousekeepingStatus::REQUESTED,
                    HousekeepingStatus::CLEANING,
                    HousekeepingStatus::INSPECTION,
                ];
                foreach ($unitsToInspect as $checkUnit) {
                    $hkStatus = (string) ($checkUnit->housekeeping_status ?? '');
                    $hasOpenTask = HousekeepingTask::query()
                        ->where('accommodation_unit_id', $checkUnit->id)
                        ->whereIn('status', ['pending', 'accepted', 'in_progress', 'inspection_required'])
                        ->exists();
                    if (in_array($hkStatus, $blockedHkStatuses, true) || $hasOpenTask) {
                        $dirtyUnits[] = $checkUnit->unit_number;
                    }
                }
                if ($dirtyUnits !== []) {
                    $allowDirty = (bool) ($context['allow_dirty_checkin'] ?? false);
                    $overrideReason = trim((string) ($context['override_reason'] ?? $context['reason'] ?? ''));
                    if (! $allowDirty) {
                        $unitList = implode(', ', array_unique($dirtyUnits));
                        throw new InvalidBookingTransitionException("{$unitList} requires housekeeping cleaning or inspection before check-in. Approve housekeeping first or authorize a supervisor override.");
                    }
                    if ($overrideReason === '') {
                        throw new InvalidBookingTransitionException('A supervisor override reason is required to check a guest into a room pending housekeeping.');
                    }
                }
            }
        }

        if ($newStatus === Booking::STATUS_CHECKED_OUT) {
            // QA-11: Prevent unauthorized checkout while an unpaid balance remains.
            $groupBalance = round($booking->groupBalanceDue(), 2);
            if ($groupBalance > 0.005) {
                $allowUnpaid = (bool) ($context['allow_unpaid_checkout'] ?? false);
                $overrideReason = trim((string) ($context['override_reason'] ?? $context['reason'] ?? ''));
                if (! $allowUnpaid) {
                    throw new InvalidBookingTransitionException('Cannot check out with an unpaid balance of ₱' . number_format($groupBalance, 2) . '. Collect the remaining balance first or authorize a receivable override with a reason.');
                }
                if ($overrideReason === '') {
                    throw new InvalidBookingTransitionException('An override reason is required to authorize checkout with an unpaid balance.');
                }
            }
        }

        $recordInflowAfterTx = null;
        DB::transaction(function () use ($booking, $newStatus, $oldStatus, $context, &$recordInflowAfterTx) {
            $attributes = ['status' => $newStatus];

            if (in_array($newStatus, [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED], true)) {
                $attributes['cancelled_at'] = now();
                $attributes['cancellation_reason'] = $context['reason'] ?? ($newStatus === Booking::STATUS_EXPIRED ? 'Expired' : 'Cancelled');
                $attributes['hold_expires_at'] = null;
            }

            if ($newStatus === Booking::STATUS_CHECKED_IN) {
                if (! $booking->checked_in_at) {
                    $attributes['checked_in_at'] = now('Asia/Manila');
                }
                if (! $booking->checked_in_by && auth()->id()) {
                    $attributes['checked_in_by'] = auth()->id();
                }
                if (! empty($context['allow_dirty_checkin'])) {
                    $snap = is_array($booking->policy_snapshot) ? $booking->policy_snapshot : [];
                    $snap['dirty_checkin_override'] = [
                        'authorized_by' => auth()->id(),
                        'authorized_at' => now('Asia/Manila')->toIso8601String(),
                        'reason' => trim((string) ($context['override_reason'] ?? $context['reason'] ?? '')),
                    ];
                    $attributes['policy_snapshot'] = $snap;
                }
            }

            if (in_array($newStatus, [Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED], true)) {
                if (! $booking->checked_in_at) {
                    $attributes['checked_in_at'] = now('Asia/Manila');
                }
                $attributes['checked_out_at'] = now('Asia/Manila');
                if (auth()->id()) {
                    $attributes['checked_out_by'] = auth()->id();
                }
                if (! empty($context['allow_unpaid_checkout']) && round($booking->groupBalanceDue(), 2) > 0.005) {
                    $snap = is_array($booking->policy_snapshot) ? $booking->policy_snapshot : [];
                    $snap['unpaid_checkout_override'] = [
                        'authorized_by' => auth()->id(),
                        'authorized_at' => now('Asia/Manila')->toIso8601String(),
                        'balance_due' => round($booking->groupBalanceDue(), 2),
                        'reason' => trim((string) ($context['override_reason'] ?? $context['reason'] ?? '')),
                    ];
                    $attributes['policy_snapshot'] = $snap;
                }
            }

            if ($newStatus === Booking::STATUS_NO_SHOW) {
                $attributes['no_show_at'] = now();
                $attributes['no_show_reason'] = $context['reason'] ?? 'Guest did not check in before the cutoff deadline.';
                $attributes['hold_expires_at'] = null;
            }

            if (in_array($oldStatus, [Booking::STATUS_CANCELLED, Booking::STATUS_NO_SHOW], true) && ! in_array($newStatus, [Booking::STATUS_CANCELLED, Booking::STATUS_NO_SHOW], true)) {
                // Reinstating: the slot may have been taken in the meantime.
                if ($booking->isSpecialResort()) {
                    if (Booking::hasSpecialResortConflict($booking->checkInDate(), $booking->checkOutDate(), $booking->id)) {
                        throw new BookingConflictException('The resort already has reservations on those dates; the full-resort booking cannot be reinstated.');
                    }
                } else {
                    AccommodationUnit::whereKey($booking->accommodation_unit_id)->lockForUpdate()->first();
                    $this->assertUnitAvailable($booking->accommodationUnit, $booking->checkInDate(), $booking->checkOutDate(), $booking->id);
                    $this->assertDailyCapacity($booking->checkInDate(), $booking->checkOutDate(), (int) $booking->guests_count, $booking->id);
                }
                $attributes['cancelled_at'] = null;
                $attributes['cancellation_reason'] = null;
                $attributes['no_show_at'] = null;
                $attributes['no_show_reason'] = null;
            }

            $booking->update($attributes);

            $payment = $booking->payment;
            $recordInflowAfterTx = null;
            if ($payment) {
                if (in_array($oldStatus, [Booking::STATUS_CANCELLED, Booking::STATUS_NO_SHOW], true) && ! in_array($newStatus, [Booking::STATUS_CANCELLED, Booking::STATUS_NO_SHOW], true)) {
                    $this->restorePaymentAfterReinstatement($payment);
                } elseif (in_array($newStatus, [Booking::STATUS_PAID, Booking::STATUS_CHECKED_IN], true) && $payment->status === 'pending') {
                    // Cash on arrival stays pending until staff records a verified cash collection.
                    // Non-cash verified payments record exact amount_collected so Booking & Payment always match.
                    if (! $payment->isCashStyle()) {
                        $collected = round((float) $payment->chargeAmount(), 2);
                        $meta = is_array($payment->metadata) ? $payment->metadata : [];
                        if (! isset($meta['amount_collected']) || (float) $meta['amount_collected'] <= 0) {
                            $meta['amount_collected'] = $collected;
                            $meta['paid_amount'] = $collected;
                        }
                        $payment->update(['status' => 'success', 'metadata' => $meta]);
                        $recordInflowAfterTx = [$payment->id, (float) $meta['amount_collected']];
                    }
                } elseif (in_array($newStatus, [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED], true)) {
                    $this->settleCancellationPayment($booking, $payment);
                } elseif ($newStatus === Booking::STATUS_NO_SHOW) {
                    $meta = is_array($payment->metadata) ? $payment->metadata : [];
                    $meta['no_show'] = true;
                    $meta['no_show_at'] = now()->toIso8601String();
                    if ($payment->status === 'pending') {
                        $payment->update(['status' => 'failed', 'metadata' => $meta]);
                    } else {
                        $payment->update(['metadata' => $meta]);
                    }
                }
            }

            if (in_array($newStatus, [Booking::STATUS_PAID, Booking::STATUS_CHECKED_IN], true)) {
                app(ExpirationService::class)->convertHoldForBooking($booking);
            }

            CapacitySchedule::recalculateForBooking($booking);

            AuditLog::log(
                $context['audit_action'] ?? 'booking_status_changed',
                $booking,
                ['status' => $oldStatus],
                array_filter([
                    'status' => $newStatus,
                    'reference_no' => $booking->reference_no,
                    'guest_name' => $booking->guest_name ?: $booking->user?->name,
                    'unit' => $booking->isSpecialResort() ? 'Exclusive full-resort' : $booking->accommodationUnit?->unit_number,
                    'check_in_date' => $booking->check_in_date ? $booking->checkInDate()->format('m/d/Y') : null,
                    'check_out_date' => $booking->check_out_date ? $booking->checkOutDate()->format('m/d/Y') : null,
                    'total_amount' => $booking->total_amount,
                    'reason' => $context['reason'] ?? null,
                ], fn ($v) => $v !== null && $v !== '')
            );
        });

        $fresh = $booking->fresh(['payment']);
        $fresh->syncDerivedStatuses(true);
        if (isset($recordInflowAfterTx) && is_array($recordInflowAfterTx)) {
            $syncedPay = Payment::find($recordInflowAfterTx[0]);
            if ($syncedPay) {
                $this->recordCashInflow($syncedPay, (float) $recordInflowAfterTx[1], 'Booking payment verified');
            }
        }
        try {
            app(HousekeepingService::class)->onBookingStatusChanged($fresh, $oldStatus, $newStatus);
        } catch (\Throwable $e) {
            Log::warning('Housekeeping sync failed: '.$e->getMessage());
        }
        $this->broadcastCapacity($fresh);
        broadcast(new BookingUpdated($fresh));
        app(SupabaseSyncService::class)->pushBooking($fresh);

        // Cascade lifecycle transitions (check-in, check-out, cancel, expire, no-show, complete)
        // from the lead booking to all sibling units in a multi-unit group so every unit stays in sync.
        if (
            empty($context['_from_group_cascade'])
            && $fresh->isGroupLead()
            && in_array($newStatus, [
                Booking::STATUS_CHECKED_IN,
                Booking::STATUS_CHECKED_OUT,
                Booking::STATUS_COMPLETED,
                Booking::STATUS_CANCELLED,
                Booking::STATUS_EXPIRED,
                Booking::STATUS_NO_SHOW,
            ], true)
        ) {
            $cascadeCtx = $context + ['_from_group_cascade' => true];
            foreach ($fresh->groupSiblings() as $sibling) {
                if ((int) $sibling->id === (int) $fresh->id) {
                    continue;
                }
                $sibling = $sibling->fresh(['payment', 'accommodationUnit']);
                if ($sibling && $sibling->status !== $newStatus && $sibling->canTransitionTo($newStatus)) {
                    try {
                        $this->changeStatus($sibling, $newStatus, $cascadeCtx);
                    } catch (\Throwable $e) {
                        Log::warning("Group status cascade ({$newStatus}) skipped for {$sibling->reference_no}: ".$e->getMessage());
                    }
                }
            }
        }
        \App\Support\Realtime::bumpBookings();
        \App\Support\Realtime::bumpPayments();

        return $fresh;
    }


    public function markNoShow(Booking $booking, ?string $reason = null, string $auditAction = 'booking_no_show'): Booking
    {
        return $this->changeStatus($booking, Booking::STATUS_NO_SHOW, [
            'reason' => $reason ?: 'Guest did not check in before the allowed check-in deadline.',
            'audit_action' => $auditAction,
        ]);
    }

    public function cancel(Booking $booking, ?string $reason, string $auditAction = 'booking_cancelled', array $refundPayout = []): Booking
    {
        $cleanReason = trim((string) ($reason ?: 'Cancelled'));
        $auditTrail = app(\App\Services\Pricing\FinancialAuditTrail::class);
        foreach ($booking->groupSiblings() as $sib) {
            $auditTrail->ensureOriginalSnapshot($sib);
        }
        $beforeCancelFin = $booking->financialSummary(true)['financials'];
        $previewBefore = $this->previewCancellation($booking);
        $booking = $this->changeStatus($booking, Booking::STATUS_CANCELLED, [
            'reason' => $cleanReason,
            'audit_action' => $auditAction,
        ]);

        $fresh = $booking->fresh(['payment', 'accommodationUnit', 'user']);
        $fresh->update(['policy_snapshot' => array_replace($fresh->policy_snapshot ?? [], [
            'cancellation_settlement_centavos' => BookingFinancials::centavos($previewBefore['kept']),
            'cancellation_fee_snapshot' => $previewBefore['fee_snapshot'] ?? null,
        ])]);
        $fresh->syncDerivedStatuses(true);
        $auditTrail->recordAdjustment(
            $fresh,
            'cancellation',
            'Reservation cancelled',
            $beforeCancelFin,
            $fresh->fresh()->financialSummary(true)['financials'],
            ['reason' => $cleanReason]
        );

        if (RefundRequest::ready() && ($previewBefore['paid'] ?? 0) > 0 && (($previewBefore['refund'] ?? 0) > 0 || ! empty($refundPayout['request_force_majeure']))) {
            $payment = $fresh->payment;
            if ($payment && $fresh->isGroupLead() && $payment->groupPayments()->isNotEmpty()) {
                $pMeta = $payment->metadata ?? [];
                $pMeta['group_refund_amount'] = round((float) $previewBefore['refund'], 2);
                $pMeta['group_kept_amount'] = round((float) $previewBefore['kept'], 2);
                $payment->update(['metadata' => $pMeta]);
            }
            $defaultMethod = in_array($payment?->gateway, ['gcash', 'gotyme', 'cash'], true) ? $payment->gateway : 'gcash';
            $req = RefundRequest::create([
                'booking_id'        => $fresh->id,
                'payment_id'        => $payment?->id,
                'user_id'           => $fresh->user_id,
                'trigger_type'      => ! empty($refundPayout['request_force_majeure']) ? RefundRequest::TRIGGER_FORCE_MAJEURE : RefundRequest::TRIGGER_CANCELLATION,
                'paid_amount'       => round((float) $previewBefore['paid'], 2),
                'policy_percent'    => (int) $previewBefore['percent'],
                'processing_fee'    => round((float) ($previewBefore['processing_fee'] ?? 0), 2),
                'refund_amount'     => round((float) $previewBefore['refund'], 2),
                'kept_amount'       => round((float) $previewBefore['kept'], 2),
                'refund_method'     => (string) ($refundPayout['refund_method'] ?? $defaultMethod),
                'recipient_name'    => trim((string) ($refundPayout['recipient_name'] ?? '')) ?: ($fresh->user?->name ?: $fresh->guest_name_manual),
                'recipient_account' => trim((string) ($refundPayout['recipient_account'] ?? '')) ?: null,
                'status'            => RefundRequest::STATUS_PENDING,
                'reason'            => $cleanReason,
            ]);

            NotificationModel::notifyAdminsAndStaff(
                'payment',
                'New Refund Request',
                'Refund request #' . $req->id . ' (₱' . number_format((float) $req->refund_amount, 2) . ') created for cancelled booking ' . $fresh->displayReference() . '.',
                ['booking_id' => $fresh->id, 'refund_request_id' => $req->id]
            );
        }

        // Automatically notify the guest about the cancellation & refund status
        if ($fresh->user_id) {
            $unitName = $fresh->isSpecialResort() ? 'Full resort' : $fresh->groupUnitsLabel();
            $refundSummary = $this->describeCancellation($fresh);
            NotificationModel::notifyUser(
                $fresh->user_id,
                'cancellation',
                'Booking Cancelled',
                "Your booking {$fresh->displayReference()} ({$unitName}, {$fresh->checkInDate()->format('m/d/Y')} to {$fresh->checkOutDate()->format('m/d/Y')}) has been cancelled. Reason: {$cleanReason}. {$refundSummary}",
                ['booking_id' => $fresh->id, 'reference_no' => $fresh->displayReference()]
            );
        }

        $payment = $fresh->payment;
        if ($payment && ! empty($payment->metadata['xendit']['session_id'])) {
            app(XenditService::class)->cancel($payment);
        }

        return $booking;
    }

    /**
     * What a cancellation would do to a payment that is already confirmed.
     * The refund percent follows the cutoffs in ResortPolicy (Settings → Cancellation & policies).
     * A payment that is still waiting for approval is not refunded.
     *
     * @return array{paid: float, percent: int, refund: float, kept: float, rule: string, message: string}
     */
    public function previewCancellation(Booking $booking, bool $groupScope = true): array
    {
        $group = $groupScope && $booking->isGroupLead();
        $ids = app(BookingFinancials::class)->fundedBookingIds($booking, $group);
        $payments = Payment::whereIn('booking_id', $ids)->get();
        $paid = $payments->sum(fn (Payment $item) => BookingFinancials::centavos($item->amountCollected())) / 100.0;
        $completed = $payments->sum(fn (Payment $item) => BookingFinancials::centavos($item->amountRefunded())) / 100.0;
        $net = max(0, round($paid - $completed, 2));

        $chargedItems = $booking->newCollection(($group ? $booking->groupSiblings() : collect([$booking]))->all());
        $chargedItems->loadMissing(['discountClaims', 'activities']);
        $previewTaxExemptionC = $chargedItems->sum(fn (Booking $item) => $item->tax_pricing_method === \App\Models\TaxConfiguration::METHOD_EXCLUSIVE
            ? 0
            : (int) ($item->policy_snapshot['tax_exemption_centavos'] ?? 0));
        $previewVatWaivedC = $chargedItems->sum(fn (Booking $item) => (int) ($item->policy_snapshot['vat_waived_centavos'] ?? 0));
        $previewStatDiscC = $chargedItems->sum(function (Booking $item): int {
            if (isset($item->policy_snapshot['statutory_discount_centavos'])) {
                return min(BookingFinancials::centavos($item->discount_amount), (int) $item->policy_snapshot['statutory_discount_centavos']);
            }

            return min(
                BookingFinancials::centavos($item->discount_amount),
                $item->discountClaims->where('status', BookingDiscountClaim::STATUS_APPROVED)
                    ->sum(fn (BookingDiscountClaim $c) => BookingFinancials::centavos($c->computed_amount))
            );
        });
        $statutoryMeta = [
            'tax_exemption_centavos' => $previewTaxExemptionC,
            'vat_waived_centavos' => $previewVatWaivedC,
            'statutory_discount_centavos' => $previewStatDiscC,
            'tax_exemption' => $previewTaxExemptionC / 100,
            'vat_waived' => $previewVatWaivedC / 100,
            'statutory_discount' => $previewStatDiscC / 100,
        ];

        if ($paid <= 0) {
            return $statutoryMeta + [
                'paid' => 0.0,
                'percent' => 0,
                'refund' => 0.0,
                'kept' => 0.0,
                'rule' => 'unpaid',
                'message' => 'No payment has been collected yet, so cancelling does not create a refund. The room or cottage is released for other guests.',
            ];
        }

        if ((int) ($booking->reschedule_count ?? 0) > 0 && ! ResortPolicy::rescheduledBookingRefundable()) {
            return $statutoryMeta + [
                'paid' => $paid,
                'percent' => 0,
                'refund' => 0.0,
                'kept' => $net,
                'rule' => 'none',
                'processing_fee' => 0.0,
                'message' => 'Previously rescheduled bookings are non-refundable under resort policy. The ₱' . number_format($paid, 2) . ' payment is retained by the resort.',
            ];
        }

        $policy = app(CancellationPolicyService::class)->evaluateCancellation($booking);
        $percent = (int) $policy['refund_percent'];
        $rule = $percent >= 100 ? 'full' : ($percent > 0 ? 'partial' : 'none');

        $grossRefund = round($paid * $percent / 100, 2);
        $feePct = ResortPolicy::refundAdminFeePercent();
        $processingFee = ($grossRefund > 0 && $feePct > 0) ? round($grossRefund * ($feePct / 100), 2) : 0.0;
        $nonFeeBasis = $chargedItems->sum(function (Booking $item): int {
            [$grossAccommodation] = app(DiscountClaimPricing::class)->chargeBases($item);
            $taxExemption = $item->tax_pricing_method === \App\Models\TaxConfiguration::METHOD_EXCLUSIVE
                ? 0
                : (int) ($item->policy_snapshot['tax_exemption_centavos'] ?? 0);

            return max(0, $grossAccommodation - BookingFinancials::centavos($item->discount_amount) - $taxExemption);
        });
        $quotedFee = ResortPolicy::feeCentavos('cancellation', $nonFeeBasis);
        $refundableBeforeFee = max(0, BookingFinancials::centavos(round($grossRefund - $processingFee - $completed, 2)));
        $cancellationFee = round(min($quotedFee, $refundableBeforeFee) / 100, 2);
        $refund = max(0.0, round($grossRefund - $processingFee - $completed - $cancellationFee, 2));
        $kept = round(max(0, $net - $refund), 2);

        if ($percent >= 100) {
            $message = $processingFee > 0
                ? 'A refund of ₱'.number_format($refund, 2).' will be recorded (' . $policy['rule_label'] . ', less ₱'.number_format($processingFee, 2).' processing fee). The resort returns that amount within ' . ResortPolicy::refundProcessingDays() . '.'
                : 'A full refund of ₱'.number_format($refund, 2).' will be recorded (' . $policy['rule_label'] . '). The resort returns that amount to the guest.';
        } elseif ($refund > 0) {
            $message = 'A '.$percent.'% refund of ₱'.number_format($refund, 2).' will be recorded (' . $policy['rule_label'] . '). The resort keeps ₱'.number_format($kept, 2).'.';
        } else {
            $message = 'Under the cancellation policy (' . $policy['rule_label'] . '), the ₱'.number_format($paid, 2).' payment is not refunded.';
        }

        return compact('paid', 'percent', 'refund', 'kept', 'rule') + $statutoryMeta + [
            'processing_fee' => $processingFee,
            'cancellation_fee' => $cancellationFee,
            'fee_snapshot' => [
                'type' => 'cancellation', 'rate' => ResortPolicy::feePercent('cancellation'),
                'basis_centavos' => $nonFeeBasis, 'quoted_centavos' => $quotedFee,
                'amount_centavos' => BookingFinancials::centavos($cancellationFee),
            ],
            'message' => $message,
        ];
    }

    public function describeCancellation(Booking $booking): string
    {
        $payment = $booking->payment;
        $rule = $payment->metadata['refund_rule'] ?? null;

        if (! $payment || $rule === 'unpaid' || $payment->status === 'failed') {
            return 'No payment was confirmed, so nothing is refunded.';
        }

        $refund = round((float) ($payment->metadata['group_refund_amount'] ?? $payment->metadata['refund_amount'] ?? 0), 2);
        $percent = (int) ($payment->metadata['refund_percent'] ?? 0);
        $kept = round((float) ($payment->metadata['group_kept_amount'] ?? $payment->metadata['kept_amount'] ?? $payment->amount), 2);

        if ($percent >= 100 && $refund > 0) {
            return 'A full refund of ₱'.number_format($refund, 2).' is recorded for the resort to return.';
        }

        if ($refund > 0) {
            return 'A '.$percent.'% refund of ₱'.number_format($refund, 2).' is recorded. The resort keeps ₱'.number_format($kept, 2).'.';
        }

        if (($payment->metadata['paid_amount'] ?? 0) > 0) {
            return 'The payment is not refunded because the cancellation was too close to the stay under the cancellation policy.';
        }

        return 'The room or cottage is released for other guests.';
    }

    private function settleCancellationPayment(Booking $booking, Payment $payment): void
    {
        $preview = $this->previewCancellation($booking, false);
        $metadata = $payment->metadata ?? [];
        $metadata['payment_status_before_cancel'] = $payment->status;
        $metadata['refund_percent'] = $preview['percent'];
        $metadata['refund_amount'] = $preview['refund'];
        $metadata['kept_amount'] = $preview['kept'];
        $metadata['refund_rule'] = $preview['rule'];
        $metadata['amount_collected'] = $payment->amountCollected();

        $changes = ['metadata' => $metadata];
        if ($payment->status === 'pending' && $metadata['amount_collected'] <= 0) {
            $changes['status'] = 'failed';
        }

        $payment->update($changes);
    }

    private function restorePaymentAfterReinstatement(Payment $payment): void
    {
        $metadata = $payment->metadata ?? [];
        $previous = $metadata['payment_status_before_cancel'] ?? null;

        if ($previous === null) {
            return;
        }

        unset(
            $metadata['payment_status_before_cancel'],
            $metadata['paid_amount'],
            $metadata['refund_percent'],
            $metadata['refund_amount'],
            $metadata['kept_amount'],
            $metadata['refund_rule'],
            $metadata['refunded_at']
        );

        $payment->update([
            'status' => $previous,
            'metadata' => $metadata,
        ]);
    }

    /**
     * Exclusive full-resort request. Inventory is reserved by the conflict
     * rules immediately; the daily visitor cap is only locked after approval.
     * Every bookable activity is added for the whole group at no charge.
     *
     * @throws BookingConflictException
     */
    public function createSpecialResort(array $data): Booking
    {
        [$checkIn, $checkOut, $nights] = Booking::normaliseStay($data['check_in'], $data['check_out']);
        $this->assertWithinOneYearWindow($checkIn, $checkOut);
        $guests = (int) $data['guests_count'];

        $booking = DB::transaction(function () use ($checkIn, $checkOut, $nights, $guests, $data) {
            if (Booking::hasSpecialResortConflict($checkIn, $checkOut)) {
                throw new BookingConflictException(
                    "Cannot request an exclusive full-resort booking from {$checkIn} to {$checkOut} because one or more rooms or cottages already have reservations on those dates."
                );
            }

            $addons = $this->exclusiveActivityPlan($guests, $checkIn)
                ->map(fn (array $row) => ['activity' => $row['activity'], 'people' => $row['people']]);
            $this->assertActivitySpots($addons, $checkIn);
            $resolvedDiscount = $this->resolveDiscountModel($data, 'all');
            $pendingIdDiscount = $resolvedDiscount
                && ($data['discount_verification_status'] ?? null) === 'pending'
                && (($data['booking_source'] ?? 'online') !== 'manual');

            if ($resolvedDiscount && ! $pendingIdDiscount) {
                $data['_discount_model'] = $resolvedDiscount;
            } elseif ($pendingIdDiscount) {
                $data['_defer_discount'] = true;
                if (BookingRules::downPaymentEnabled() && BookingRules::downPaymentPercent() > 0) {
                    $data['payment_plan'] = 'down';
                }
            }
            $breakdown = $this->breakdownForExclusive($nights, $data);
            $total = $breakdown->grandTotal;
            $method = $data['payment_method'];
            $plan = $breakdown->payment['payment_plan'] ?? 'full';
            $due = (float) ($breakdown->payment['amount_due'] ?? $total);
            $balance = (float) ($breakdown->payment['remaining_balance'] ?? 0);

            $keepDiscountMeta = $resolvedDiscount && ($breakdown->discount > 0 || $pendingIdDiscount);

            $booking = Booking::create(array_merge([
                'reference_no' => Booking::generateReferenceNo('TBRS'),
                'booking_type' => 'special_resort',
                'booking_source' => $data['booking_source'] ?? 'online',
                'user_id' => $data['user_id'] ?? null,
                'guest_name_manual' => $data['guest_name_manual'] ?? null,
                'guest_contact_manual' => $data['guest_contact_manual'] ?? null,
                'accommodation_unit_id' => null,
                'booking_date' => $checkIn,
                'check_in_date' => $checkIn,
                'check_out_date' => $checkOut,
                'nights_count' => $nights,
                'time_slot' => 'Full Resort Exclusive',
                'guests_count' => $guests,
                'status' => Booking::STATUS_PENDING,
                'admin_approval_status' => 'pending',
                'special_requests' => $data['special_requests'] ?? null,
                'discount_id' => $keepDiscountMeta ? $resolvedDiscount->id : null,
                'discount_label' => $keepDiscountMeta
                    ? $resolvedDiscount->name.' ('.$resolvedDiscount->formattedValue().')'
                    : null,
                'discount_holder_name' => $keepDiscountMeta ? ($data['discount_holder_name'] ?? null) : null,
                'discount_id_number' => $keepDiscountMeta ? ($data['discount_id_number'] ?? null) : null,
                'discount_proof_path' => $keepDiscountMeta ? ($data['discount_proof_path'] ?? null) : null,
                'discount_verification_status' => $keepDiscountMeta ? ($data['discount_verification_status'] ?? null) : null,
                'security_deposit_amount' => ResortPolicy::exclusiveSecurityDeposit(),
                'policy_snapshot' => ResortPolicy::buildSnapshot(),
            ], $breakdown->snapshotColumns()));

            $this->saveActivities($booking, $addons, free: true);
            app(PriceBreakdownService::class)->persist($booking, $breakdown);

            Payment::create([
                'booking_id' => $booking->id,
                'amount' => $due,
                'gateway' => $method,
                'payment_channel' => $method,
                'transaction_id' => $this->transactionId('online', PaymentMethod::isCash($method)),
                'card_last_four' => PaymentMethod::isCard($method) ? ($data['card_last_four'] ?? null) : null,
                'status' => 'pending',
                'is_cash_on_arrival' => PaymentMethod::isCash($method),
                'metadata' => $this->paymentMetadata($data, $method, $plan, $total, $balance, false, (float) $due),
            ]);

            $booking->unsetRelation('payment');
            $booking->syncDerivedStatuses(true);

            return $booking;
        });

        broadcast(new BookingCreated($booking))->toOthers();

        return $booking;
    }

    /**
     * Change dates, guest count, or notes on an exclusive full-resort stay.
     * Does not cancel the reservation.
     */
    public function updateSpecialResort(Booking $booking, array $data): Booking
    {
        if (! $booking->isSpecialResort()) {
            throw new InvalidBookingTransitionException('This is not an exclusive full-resort booking.');
        }

        if (in_array($booking->status, [Booking::STATUS_CANCELLED, Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED], true)) {
            throw new InvalidBookingTransitionException('This exclusive booking can no longer be edited.');
        }

        [$checkIn, $checkOut, $nights] = Booking::normaliseStay($data['check_in'], $data['check_out']);
        $this->assertWithinOneYearWindow($checkIn, $checkOut);
        $guests = max(1, min(200, (int) $data['guests_count']));
        $oldExtraHours = (int) ($booking->extra_hours ?? 0);
        $extraHours = array_key_exists('extra_hours', $data) && $data['extra_hours'] !== '' && $data['extra_hours'] !== null
            ? max(0, min(12, (int) $data['extra_hours']))
            : $oldExtraHours;
        $oldEffOut = $booking->effective_check_out_time;
        $effOut = array_key_exists('effective_check_out_time', $data)
            ? (filled($data['effective_check_out_time']) ? substr((string) $data['effective_check_out_time'], 0, 5) : null)
            : $oldEffOut;
        $syncActivities = array_key_exists('activity_ids', $data)
            || array_key_exists('keep_custom_addon_ids', $data)
            || ! empty($data['custom_addon_title']);
        $activityIds = array_key_exists('activity_ids', $data)
            ? collect((array) $data['activity_ids'])->map(fn ($v) => (int) $v)->filter()->unique()->values()->all()
            : null;
        $activityQtys = (array) ($data['activity_quantities'] ?? []);
        $keepCustomIds = array_key_exists('keep_custom_addon_ids', $data)
            ? collect((array) $data['keep_custom_addon_ids'])->map(fn ($v) => (int) $v)->filter()->values()->all()
            : null;
        $newCustomTitle = trim((string) ($data['custom_addon_title'] ?? ''));
        $newCustomPrice = (float) ($data['custom_addon_price'] ?? 0);
        $newCustomQty = max(1, (int) ($data['custom_addon_qty'] ?? 1));

        DB::transaction(function () use ($booking, $checkIn, $checkOut, $nights, $guests, $extraHours, $effOut, $syncActivities, $activityIds, $activityQtys, $keepCustomIds, $newCustomTitle, $newCustomPrice, $newCustomQty, $data) {
            if (Booking::hasSpecialResortConflict($checkIn, $checkOut, $booking->id)) {
                throw new BookingConflictException(
                    'Those dates overlap another reservation. Choose other dates for this exclusive stay.'
                );
            }

            if ($syncActivities) {
                $existingCustom = $booking->activities()
                    ->whereNull('resort_activity_id')
                    ->when($keepCustomIds !== null, fn ($q) => $q->whereIn('id', $keepCustomIds))
                    ->get();

                if ($activityIds !== null) {
                    $booking->activities()->whereNotNull('resort_activity_id')->delete();
                    if (! empty($activityIds)) {
                        $chosenActs = ResortActivity::query()->whereIn('id', $activityIds)->get();
                        foreach ($chosenActs as $act) {
                            BookingActivity::create([
                                'booking_id' => $booking->id,
                                'resort_activity_id' => $act->id,
                                'title' => $act->title,
                                'price' => $act->price,
                                'quantity' => max(1, min(50, (int) ($activityQtys[$act->id] ?? 1))),
                            ]);
                        }
                    }
                }

                if ($keepCustomIds !== null) {
                    $booking->activities()
                        ->whereNull('resort_activity_id')
                        ->whereNotIn('id', $existingCustom->pluck('id')->all())
                        ->delete();
                }

                if ($newCustomTitle !== '' && $newCustomPrice > 0) {
                    BookingActivity::create([
                        'booking_id' => $booking->id,
                        'resort_activity_id' => null,
                        'title' => mb_substr($newCustomTitle, 0, 120),
                        'price' => round($newCustomPrice, 2),
                        'quantity' => min(50, $newCustomQty),
                    ]);
                }

                $booking->unsetRelation('activities');
                $booking->load('activities');
            }

            $exclusiveData = array_merge($data, [
                'extra_hours' => $extraHours,
                'activities' => $booking->activities,
            ]);
            if ($booking->discount_id && ($dModel = Discount::find($booking->discount_id))) {
                $exclusiveData['_discount_model'] = $dModel;
            } elseif ((float) $booking->discount_amount > 0) {
                $exclusiveData['discount_amount'] = (float) $booking->discount_amount;
            }
            $breakdown = $this->breakdownForExclusive($nights, $exclusiveData);
            $total = $breakdown->grandTotal;
            $old = $booking->toArray();
            $updates = array_merge([
                'booking_date' => $checkIn,
                'check_in_date' => $checkIn,
                'check_out_date' => $checkOut,
                'nights_count' => $nights,
                'guests_count' => $guests,
                'extra_hours' => $extraHours,
                'effective_check_out_time' => $effOut,
                'special_requests' => $data['special_requests'] ?? $booking->special_requests,
                'modified_at' => now(),
                'modification_notes' => $data['modification_notes'] ?? 'Exclusive stay updated by staff.',
            ], $breakdown->snapshotColumns());
            if ($effOut) {
                $inLbl = Carbon::createFromFormat('H:i', substr((string) ($booking->effective_check_in_time ?: BookingRules::checkInTime()), 0, 5))->format('g:i A');
                $outLbl = Carbon::createFromFormat('H:i', $effOut)->format('g:i A');
                $updates['time_slot'] = "{$inLbl} Check-in · {$outLbl} Check-out (Extended)";
            }
            if (array_key_exists('guest_name_manual', $data)) {
                $updates['guest_name_manual'] = $data['guest_name_manual'] ?: $booking->guest_name_manual;
            }
            if (array_key_exists('guest_contact_manual', $data)) {
                $updates['guest_contact_manual'] = $data['guest_contact_manual'] ?: $booking->guest_contact_manual;
            }
            $booking->update($updates);
            app(PriceBreakdownService::class)->persist($booking, $breakdown);

            if ($booking->payment) {
                $meta = $booking->payment->metadata ?? [];
                $plan = ($meta['payment_plan'] ?? 'full') === 'down' ? 'down' : 'full';
                $due = $this->planDue($meta, $total);
                $paid = (float) $booking->payment->amount;
                $meta['payment_plan'] = $plan;
                $meta['stay_total'] = $total;
                $meta['balance'] = $booking->payment->status === 'success'
                    ? round(max(0, $total - $paid), 2)
                    : round($total - $due, 2);
                $paymentData = ['metadata' => $meta];
                if ($booking->payment->status === 'pending') {
                    $paymentData['amount'] = $due;
                }
                $booking->payment->update($paymentData);
            }

            CapacitySchedule::recalculateForBooking($booking);
            AuditLog::log('exclusive_booking_updated', $booking, $old, $booking->fresh()->toArray());
        });

        $this->broadcastCapacity($booking);
        $fresh = $booking->fresh(['payment', 'user']);
        broadcast(new BookingUpdated($fresh));
        app(SupabaseSyncService::class)->pushBooking($fresh);

        return $fresh;
    }

    /**
     * Edit a regular reservation from the front desk: the dates of a nightly
     * stay, the guest count, the notes, and a walk-in guest's details.
     * The total is only recalculated when the dates change.
     *
     * @throws InvalidBookingTransitionException
     * @throws BookingConflictException
     */
    public function updateRegular(Booking $booking, array $data): Booking
    {
        if ($booking->isSpecialResort()) {
            throw new InvalidBookingTransitionException('Edit an exclusive booking from its own form.');
        }

        if (in_array($booking->status, [Booking::STATUS_CANCELLED, Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED], true)) {
            throw new InvalidBookingTransitionException('This booking is closed and can no longer be edited.');
        }

        $oldUnit = $booking->accommodationUnit;
        $unit = $oldUnit;
        $unitChanged = false;
        if (! empty($data['accommodation_unit_id']) && (int) $data['accommodation_unit_id'] !== (int) $booking->accommodation_unit_id) {
            $unit = AccommodationUnit::findOrFail((int) $data['accommodation_unit_id']);
            if (! $unit->is_available) {
                throw new BookingConflictException("{$unit->unit_number} is currently unavailable ({$unit->statusLabel()}).");
            }
            $unitChanged = true;
        }

        $hasParty = isset($data['adults']) && $data['adults'] !== '' && $data['adults'] !== null;
        $adults = $hasParty ? max(1, (int) $data['adults']) : null;
        $children = $hasParty ? max(0, (int) ($data['children'] ?? 0)) : null;
        $guests = $hasParty ? max(1, $adults + $children) : max(1, (int) $data['guests_count']);
        if ($unit && $hasParty && ($problem = $unit->partyProblem($adults, $children))) {
            throw new BookingConflictException($problem);
        }
        if ($unit && $guests > (int) $unit->max_occupancy) {
            throw new BookingConflictException("{$unit->unit_number} holds up to {$unit->max_occupancy} guests.");
        }

        $oldIn = $booking->checkInDate()->format('Y-m-d');
        $oldOut = $booking->checkOutDate()->format('Y-m-d');
        $checkIn = $oldIn;
        $checkOut = $oldOut;
        $nights = (int) $booking->nights_count;
        $datesChanged = false;

        $oldExtraHours = (int) ($booking->extra_hours ?? 0);
        $extraHours = array_key_exists('extra_hours', $data) && $data['extra_hours'] !== '' && $data['extra_hours'] !== null
            ? max(0, min(12, (int) $data['extra_hours']))
            : $oldExtraHours;
        $oldEffOut = $booking->effective_check_out_time;
        $effOut = array_key_exists('effective_check_out_time', $data) && filled($data['effective_check_out_time'])
            ? (string) $data['effective_check_out_time']
            : $oldEffOut;

        $hourlyHours = (int) ($booking->hours_count ?? 1);
        $hourStart = $booking->hour_start;
        $timeChanged = $extraHours !== $oldExtraHours || $effOut !== $oldEffOut;

        if ($booking->isHourly()) {
            if (! empty($data['booking_date']) && $data['booking_date'] !== $oldIn) {
                $checkIn = Carbon::parse($data['booking_date'])->format('Y-m-d');
                $checkOut = $checkIn;
                $datesChanged = true;
            }
            if (! empty($data['hour_start']) && $data['hour_start'] !== $booking->hour_start) {
                $hourStart = substr((string) $data['hour_start'], 0, 5);
                $timeChanged = true;
            }
            if (! empty($data['hours_count']) && (int) $data['hours_count'] !== $hourlyHours) {
                $hourlyHours = max(1, min(12, (int) $data['hours_count']));
                $timeChanged = true;
            } elseif ($extraHours > $oldExtraHours) {
                $hourlyHours = min(12, $hourlyHours + ($extraHours - $oldExtraHours));
                $timeChanged = true;
            }
        }

        if (! $booking->isHourly() && ! empty($data['check_in']) && ! empty($data['check_out'])) {
            [$newIn, $newOut, $newNights] = Booking::normaliseStay($data['check_in'], $data['check_out']);
            if ($newIn !== $oldIn || $newOut !== $oldOut) {
                $this->assertWithinOneYearWindow($newIn, $newOut);
                if (! $unit) {
                    throw new BookingConflictException('The room or cottage on this booking is no longer listed, so its dates cannot change.');
                }
                if ($booking->status === Booking::STATUS_CHECKED_IN && $newIn !== $oldIn) {
                    throw new BookingConflictException('This guest has already checked in. Only the check-out date can change.');
                }
                if ($newIn !== $oldIn && Carbon::parse($newIn)->lt(Carbon::today())) {
                    throw new BookingConflictException('Choose a check-in date that has not passed.');
                }
                [$checkIn, $checkOut, $nights] = [$newIn, $newOut, $newNights];
                $datesChanged = true;
            }
        }

        $syncActivities = array_key_exists('activity_ids', $data)
            || array_key_exists('keep_custom_addon_ids', $data)
            || ! empty($data['custom_addon_title']);
        $activityIds = array_key_exists('activity_ids', $data)
            ? collect((array) $data['activity_ids'])->map(fn ($v) => (int) $v)->filter()->unique()->values()->all()
            : null;
        $activityQtys = (array) ($data['activity_quantities'] ?? []);
        $keepCustomIds = array_key_exists('keep_custom_addon_ids', $data)
            ? collect((array) $data['keep_custom_addon_ids'])->map(fn ($v) => (int) $v)->filter()->values()->all()
            : null;
        $newCustomTitle = trim((string) ($data['custom_addon_title'] ?? ''));
        $newCustomPrice = (float) ($data['custom_addon_price'] ?? 0);
        $newCustomQty = max(1, (int) ($data['custom_addon_qty'] ?? 1));

        $existingActMap = $booking->activities
            ->filter(fn ($a) => $a->resort_activity_id !== null)
            ->mapWithKeys(fn ($a) => [(int) $a->resort_activity_id => max(1, (int) $a->quantity)])
            ->sortKeys()
            ->all();
        $newActMap = $activityIds !== null
            ? collect($activityIds)
                ->mapWithKeys(fn ($aid) => [$aid => max(1, min(50, (int) ($activityQtys[$aid] ?? 1)))])
                ->sortKeys()
                ->all()
            : $existingActMap;
        $existingCustomIds = $booking->activities
            ->filter(fn ($a) => $a->resort_activity_id === null)
            ->pluck('id')
            ->map(fn ($v) => (int) $v)
            ->sort()
            ->values()
            ->all();
        $keptCustomSorted = $keepCustomIds !== null
            ? collect($keepCustomIds)->sort()->values()->all()
            : $existingCustomIds;
        $activitiesChanged = $syncActivities && (
            $newActMap !== $existingActMap
            || $keptCustomSorted !== $existingCustomIds
            || ($newCustomTitle !== '' && $newCustomPrice > 0)
        );

        $oldDates = $booking->occupiedDates();
        $needsRecalc = $datesChanged || $unitChanged || $timeChanged || $activitiesChanged;

        DB::transaction(function () use ($booking, $oldUnit, $unit, $guests, $hasParty, $adults, $children, $checkIn, $checkOut, $nights, $datesChanged, $unitChanged, $timeChanged, $activitiesChanged, $syncActivities, $activityIds, $activityQtys, $keepCustomIds, $newCustomTitle, $newCustomPrice, $newCustomQty, $extraHours, $effOut, $hourStart, $hourlyHours, $needsRecalc, $oldDates, $data) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            if ($locked->status !== $booking->status || $locked->cancellationRequest()?->status === \App\Models\CancellationRequest::PENDING) {
                throw new InvalidBookingTransitionException('This reservation has a pending cancellation or is no longer available to change.');
            }

            if ($datesChanged || $unitChanged || ($booking->isHourly() && $timeChanged)) {
                AccommodationUnit::whereKey($unit->id)->lockForUpdate()->first();
                $this->assertUnitAvailable(
                    $unit,
                    $checkIn,
                    $checkOut,
                    $booking->id,
                    $booking->isHourly() ? $hourStart : null,
                    $booking->isHourly() ? $hourlyHours : null
                );
            }
            if ($datesChanged || $guests > (int) $booking->guests_count) {
                $this->assertDailyCapacity($checkIn, $checkOut, $guests, $booking->id);
            }

            if ($activitiesChanged) {
                if ($activityIds !== null) {
                    $booking->activities()->whereNotNull('resort_activity_id')->delete();
                    if (! empty($activityIds)) {
                        $chosenActs = ResortActivity::query()->whereIn('id', $activityIds)->get();
                        foreach ($chosenActs as $act) {
                            BookingActivity::create([
                                'booking_id' => $booking->id,
                                'resort_activity_id' => $act->id,
                                'title' => $act->title,
                                'price' => $act->price,
                                'quantity' => max(1, min(50, (int) ($activityQtys[$act->id] ?? 1))),
                            ]);
                        }
                    }
                }
                if ($keepCustomIds !== null) {
                    $booking->activities()
                        ->whereNull('resort_activity_id')
                        ->when(! empty($keepCustomIds), fn ($q) => $q->whereNotIn('id', $keepCustomIds))
                        ->delete();
                }
                if ($newCustomTitle !== '' && $newCustomPrice > 0) {
                    BookingActivity::create([
                        'booking_id' => $booking->id,
                        'resort_activity_id' => null,
                        'title' => mb_substr($newCustomTitle, 0, 120),
                        'price' => round($newCustomPrice, 2),
                        'quantity' => min(50, $newCustomQty),
                    ]);
                }
                $booking->unsetRelation('activities');
                $booking->load('activities');
            }

            $old = $booking->toArray();
            $noteParts = [];
            if ($unitChanged && $oldUnit) {
                $noteParts[] = 'Room changed from '.$oldUnit->unit_number.' ('.$oldUnit->variant_label.') to '.$unit->unit_number.' ('.$unit->variant_label.')';
            }
            if ($datesChanged) {
                $noteParts[] = $booking->isHourly()
                    ? 'Date updated to '.Carbon::parse($checkIn)->format('m/d/Y')
                    : 'Dates updated to '.Carbon::parse($checkIn)->format('m/d/Y').' – '.Carbon::parse($checkOut)->format('m/d/Y');
            }
            if ($timeChanged) {
                if ($booking->isHourly()) {
                    $startAt = Carbon::parse($checkIn.' '.($hourStart ?: '08:00'));
                    $endAt = $startAt->copy()->addHours($hourlyHours);
                    $noteParts[] = 'Time updated to '.$startAt->format('g:i A').' – '.$endAt->format('g:i A').' ('.$hourlyHours.' '.($hourlyHours === 1 ? 'hour' : 'hours').')';
                } elseif ($effOut) {
                    $noteParts[] = 'Check-out time extended to '.Carbon::createFromFormat('H:i', substr($effOut, 0, 5))->format('g:i A');
                } elseif ($extraHours > 0) {
                    $noteParts[] = 'Extended by +'.$extraHours.' '.($extraHours === 1 ? 'hour' : 'hours');
                }
            }
            if ($activitiesChanged) {
                $actNames = $booking->activities->pluck('title')->all();
                $noteParts[] = $actNames ? 'Activities updated ('.implode(', ', $actNames).')' : 'Activities removed';
            }

            $resolvedNotes = array_key_exists('special_requests', $data) ? $data['special_requests'] : $booking->special_requests;
            if ($hasParty) {
                $resolvedNotes = Booking::applyPartyToNotes($resolvedNotes, $adults, $children);
                $partyTxt = $adults.' '.($adults === 1 ? 'adult' : 'adults')
                    .($children > 0 ? ', '.$children.' '.($children === 1 ? 'child' : 'children') : '');
                $noteParts[] = 'Guests updated ('.$partyTxt.')';
            } elseif (array_key_exists('special_requests', $data) && preg_match('/^Party:/i', trim((string) $booking->special_requests))) {
                $existingParty = $booking->partyBreakdown();
                $resolvedNotes = Booking::applyPartyToNotes($data['special_requests'], $existingParty['adults'], $existingParty['children']);
            }

            $updates = [
                'guests_count' => $guests,
                'special_requests' => $resolvedNotes,
                'modified_at' => now(),
                'modification_notes' => $data['modification_notes'] ?? ($noteParts !== [] ? implode(' · ', $noteParts) : 'Booking updated by staff.'),
            ];

            if ($unitChanged) {
                $updates['original_accommodation_unit_id'] = $booking->original_accommodation_unit_id ?: $booking->accommodation_unit_id;
                $updates['accommodation_unit_id'] = $unit->id;
            }

            if ($timeChanged) {
                $updates['extra_hours'] = $extraHours;
                if ($effOut) {
                    $updates['effective_check_out_time'] = substr($effOut, 0, 5);
                    if (! $booking->isHourly()) {
                        $inLbl = Carbon::createFromFormat('H:i', substr((string) ($booking->effective_check_in_time ?: BookingRules::checkInTime()), 0, 5))->format('g:i A');
                        $outLbl = Carbon::createFromFormat('H:i', substr($effOut, 0, 5))->format('g:i A');
                        $updates['time_slot'] = "{$inLbl} Check-in · {$outLbl} Check-out (Extended)";
                    }
                }
                if ($booking->isHourly()) {
                    $updates['hour_start'] = $hourStart;
                    $updates['hours_count'] = $hourlyHours;
                    $startAt = Carbon::parse($checkIn.' '.($hourStart ?: '08:00'));
                    $endAt = $startAt->copy()->addHours($hourlyHours);
                    $updates['time_slot'] = $startAt->format('g:i A').' – '.$endAt->format('g:i A').' ('.$hourlyHours.' '.($hourlyHours === 1 ? 'hour' : 'hours').')';
                }
            }

            $auditTrail = app(\App\Services\Pricing\FinancialAuditTrail::class);
            $auditTrail->ensureOriginalSnapshot($booking, true);
            $beforeFinancials = app(BookingFinancials::class)->forBooking($booking->fresh(), false)['financials'];

            $total = (float) $booking->total_amount;
            if ($needsRecalc && $unit) {
                $items = [];
                if ($booking->isHourly()) {
                    $items[] = [
                        'key' => 'accommodation',
                        'category' => 'accommodation',
                        'description' => $unit->unit_number.' — '.$hourlyHours.' '.($hourlyHours === 1 ? 'hour' : 'hours'),
                        'quantity' => $hourlyHours,
                        'unit_price' => $unit->hourlyRate(),
                        'tax_class' => 'standard',
                    ];
                } else {
                    $items[] = [
                        'key' => 'accommodation',
                        'category' => 'accommodation',
                        'description' => $unit->unit_number.' — '.max(1, $nights).' '.(max(1, $nights) === 1 ? 'night' : 'nights'),
                        'quantity' => max(1, $nights),
                        'unit_price' => (float) $unit->price_per_night,
                        'tax_class' => 'standard',
                    ];
                    if ($extraHours > 0) {
                        $items[] = [
                            'key' => 'extra_hours',
                            'category' => 'fee',
                            'description' => 'Extended time — '.$extraHours.' extra '.($extraHours === 1 ? 'hour' : 'hours'),
                            'quantity' => $extraHours,
                            'unit_price' => $unit->hourlyRate(),
                            'tax_class' => 'standard',
                        ];
                    }
                }
                foreach ($booking->activities as $actRow) {
                    $items[] = [
                        'key' => 'activity_'.$actRow->id,
                        'category' => 'activity',
                        'description' => $actRow->title,
                        'quantity' => max(1, (int) $actRow->quantity),
                        'unit_price' => (float) $actRow->price,
                        'tax_class' => 'standard',
                    ];
                }
                $discountParam = null;
                if ($booking->discount_id && ($dModel = Discount::find($booking->discount_id))) {
                    $sub = array_sum(array_map(fn ($i) => $i['quantity'] * $i['unit_price'], $items));
                    $discountParam = $dModel->toBreakdownParam($sub);
                } elseif ((float) $booking->discount_amount > 0) {
                    $discountParam = ['amount' => (float) $booking->discount_amount];
                }
                $breakdown = app(PriceBreakdownService::class)->calculate($items, $discountParam, [
                    'payment_method' => $booking->payment?->gateway ?? 'cash',
                    'payment_plan' => $booking->payment?->metadata['payment_plan'] ?? 'full',
                ]);
                $total = $breakdown->grandTotal;
                $updates = array_merge($updates, [
                    'booking_date' => $checkIn,
                    'check_in_date' => $checkIn,
                    'check_out_date' => $checkOut,
                    'nights_count' => $nights,
                ], $breakdown->snapshotColumns());
                $booking->update($updates);
                app(PriceBreakdownService::class)->persist($booking, $breakdown);
            } else {
                if (! $booking->user_id) {
                    if (! empty($data['guest_name_manual'])) {
                        $updates['guest_name_manual'] = $data['guest_name_manual'];
                    }
                    if (! empty($data['guest_contact_manual'])) {
                        $updates['guest_contact_manual'] = $data['guest_contact_manual'];
                    }
                }
                $booking->update($updates);
            }

            if ($needsRecalc && ! $booking->user_id) {
                $manualPatch = [];
                if (! empty($data['guest_name_manual'])) {
                    $manualPatch['guest_name_manual'] = $data['guest_name_manual'];
                }
                if (! empty($data['guest_contact_manual'])) {
                    $manualPatch['guest_contact_manual'] = $data['guest_contact_manual'];
                }
                if ($manualPatch !== []) {
                    $booking->update($manualPatch);
                }
            }

            if ($needsRecalc && $booking->payment) {
                $meta = $booking->payment->metadata ?? [];
                $plan = ($meta['payment_plan'] ?? 'full') === 'down' ? 'down' : 'full';
                $due = $this->planDue($meta, $total);
                $paid = round((float) $booking->payment->amountCollected(), 2);
                $meta['payment_plan'] = $plan;
                $meta['stay_total'] = $total;

                if ($booking->payment->status === 'success' && $paid > 0) {
                    $meta['reused_payment_credit'] = $paid;
                    $meta['last_adjusted_at'] = now()->toIso8601String();

                    if ($total > $paid + 0.005) {
                        // Room upgrade / longer stay: reuse paid credit, set remaining balance due
                        $meta['balance'] = round($total - $paid, 2);
                        if (empty($meta['refund_sent'])) {
                            unset($meta['refund_amount'], $meta['refund_reason'], $meta['refund_rule']);
                        }
                    } elseif ($paid > $total + 0.005) {
                        // Room downgrade / shorter stay: reuse paid credit, flag overpayment as refund due
                        $overpaid = round($paid - $total, 2);
                        $meta['balance'] = 0.0;
                        $meta['refund_amount'] = $overpaid;
                        $meta['refund_reason'] = 'downgrade_auto';
                        $meta['refund_rule'] = 'downgrade_overpayment';
                        $meta['paid_amount'] = $paid;
                        $meta['kept_amount'] = $total;
                        unset($meta['refund_sent']);
                    } else {
                        // Even exchange: fully covered by reused payment credit
                        $meta['balance'] = 0.0;
                        if (empty($meta['refund_sent'])) {
                            unset($meta['refund_amount'], $meta['refund_reason'], $meta['refund_rule']);
                        }
                    }
                } else {
                    $meta['balance'] = round(max(0, $total - $due), 2);
                }

                $paymentData = ['metadata' => $meta];
                if ($booking->payment->status === 'pending') {
                    $paymentData['amount'] = $due;
                }
                $booking->payment->update($paymentData);
            }

            if ($needsRecalc) {
                $afterFinancials = app(BookingFinancials::class)->forBooking($booking->fresh(), false)['financials'];
                if (
                    ($beforeFinancials['booking_total_centavos'] ?? 0) !== ($afterFinancials['booking_total_centavos'] ?? 0)
                    || ($beforeFinancials['accommodation_subtotal_centavos'] ?? 0) !== ($afterFinancials['accommodation_subtotal_centavos'] ?? 0)
                    || ($beforeFinancials['additional_charges_centavos'] ?? 0) !== ($afterFinancials['additional_charges_centavos'] ?? 0)
                ) {
                    $auditTrail->recordAdjustment(
                        $booking->fresh(),
                        'admin_modification',
                        (string) ($updates['modification_notes'] ?? 'Reservation updated by staff'),
                        $beforeFinancials,
                        $afterFinancials,
                        [
                            'reason' => $updates['modification_notes'] ?? 'Admin reservation update',
                            'actor' => auth()->user(),
                        ]
                    );
                }
            }

            foreach (array_unique(array_merge($oldDates, $booking->occupiedDates())) as $date) {
                CapacitySchedule::recalculateForDate($date);
            }

            AuditLog::log('booking_updated_by_staff', $booking, $old, $booking->fresh()->toArray());
        });

        $this->broadcastCapacity($booking);
        $fresh = $booking->fresh(['payment', 'accommodationUnit', 'user']);
        $fresh->syncDerivedStatuses(true);
        $fresh = $fresh->fresh(['payment', 'accommodationUnit', 'user']);
        \App\Support\Realtime::bumpBookings();
        \App\Support\Realtime::bumpPayments();
        broadcast(new BookingUpdated($fresh));
        app(SupabaseSyncService::class)->pushBooking($fresh);

        $paidCredit = $fresh->payment ? round((float) $fresh->payment->amountCollected(), 2) : 0.0;
        $newBalance = $fresh->payment ? round((float) ($fresh->payment->metadata['balance'] ?? 0), 2) : 0.0;
        $refundDue = ($fresh->payment && $fresh->payment->refundState() === 'due')
            ? round((float) ($fresh->payment->metadata['refund_amount'] ?? 0), 2)
            : 0.0;

        if ($refundDue > 0) {
            NotificationModel::notifyAdminsAndStaff(
                'payment',
                'Downgrade Refund Due',
                "Booking {$fresh->reference_no} was updated to ₱".number_format((float) $fresh->total_amount, 2).' with ₱'.number_format($paidCredit, 2).' already paid. Please process the ₱'.number_format($refundDue, 2).' refund and attach the receipt.',
                ['booking_id' => $fresh->id, 'payment_id' => $fresh->payment?->id]
            );
        }

        if ($fresh->user_id && ($datesChanged || $unitChanged || $timeChanged)) {
            $title = 'Booking Updated';
            $parts = [];
            if ($unitChanged && $oldUnit && $unit) {
                $isUpgrade = (! $oldUnit->isDeluxeVariant() && $unit->isDeluxeVariant())
                    || ((float) $unit->price_per_night > (float) $oldUnit->price_per_night);
                $title = $isUpgrade ? 'Room Upgraded' : 'Room Changed';
                $oldLabel = trim($oldUnit->variant_label.' '.$oldUnit->unit_number);
                $newLabel = trim($unit->variant_label.' '.$unit->unit_number);
                $parts[] = ($isUpgrade ? 'upgraded' : 'changed')." from {$oldLabel} to {$newLabel}";
            }
            if ($datesChanged) {
                if (! $unitChanged) {
                    $title = 'Stay Date Extended / Updated';
                }
                $parts[] = 'dates updated to '.Carbon::parse($checkIn)->format('m/d/Y').' – '.Carbon::parse($checkOut)->format('m/d/Y');
            }
            if ($timeChanged) {
                if (! $unitChanged && ! $datesChanged) {
                    $title = 'Stay Time Extended';
                }
                if ($effOut) {
                    $parts[] = 'check-out time extended to '.Carbon::createFromFormat('H:i', substr($effOut, 0, 5))->format('g:i A');
                } elseif ($extraHours > 0) {
                    $parts[] = 'extended by +'.$extraHours.' extra '.($extraHours === 1 ? 'hour' : 'hours');
                }
            }
            $financialNote = ' Updated total: ₱'.number_format((float) $fresh->total_amount, 2).'.';
            if ($paidCredit > 0) {
                $financialNote .= ' Your existing ₱'.number_format($paidCredit, 2).' payment has been applied.';
                if ($refundDue > 0) {
                    $financialNote .= ' Overpayment refund due: ₱'.number_format($refundDue, 2).'.';
                } elseif ($newBalance > 0) {
                    $financialNote .= ' Remaining balance due: ₱'.number_format($newBalance, 2).'.';
                } else {
                    $financialNote .= ' Paid in full (₱0.00 balance).';
                }
            }
            NotificationModel::notifyUser(
                $fresh->user_id,
                'booking',
                $title,
                "Your booking {$fresh->reference_no} has been ".implode(' and ', $parts).'.'.$financialNote,
                ['booking_id' => $fresh->id, 'status' => $fresh->status]
            );
        }

        return $fresh;
    }

    /**
     * Guest reschedule: move the whole stay to new check-in / check-out dates.
     * Price increases reopen a pending payment for the difference.
     *
     * @return array{booking: Booking, price_diff: float}
     */
    public function rescheduleStay(Booking $booking, string $checkIn, string $checkOut, ?string $notes = null): array
    {
        if ($booking->isSpecialResort()) {
            throw new InvalidBookingTransitionException('Exclusive full-resort bookings cannot be rescheduled this way.');
        }
        if ($booking->isHourly()) {
            throw new InvalidBookingTransitionException('Hourly stays cannot be rescheduled. Book a new time slot instead.');
        }
        if (! in_array($booking->status, [Booking::STATUS_PENDING, Booking::STATUS_PAID, Booking::STATUS_CHECKED_IN], true)) {
            throw new InvalidBookingTransitionException('This booking can no longer be rescheduled.');
        }
        if ($booking->status === Booking::STATUS_CHECKED_IN) {
            throw new InvalidBookingTransitionException('This stay has already started. Use Extend stay to add nights, or ask the front desk.');
        }

        $maxReschedules = ResortPolicy::maxReschedulesPerBooking();
        if ($maxReschedules > 0 && (int) ($booking->reschedule_count ?? 0) >= $maxReschedules) {
            throw new InvalidBookingTransitionException(
                "This booking has already reached the maximum allowed reschedules ({$maxReschedules}) under resort policy."
            );
        }

        // Enforce dynamic Reschedule Policy (configurable days before arrival & scope)
        $rescheduleCheck = app(CancellationPolicyService::class)->evaluateReschedule($booking);
        if (! $rescheduleCheck['allowed']) {
            throw new InvalidBookingTransitionException($rescheduleCheck['reason'] ?: 'This booking can no longer be rescheduled under resort policy.');
        }

        $unit = $booking->accommodationUnit;
        if (! $unit) {
            throw new BookingConflictException('The room or cottage on this booking is no longer listed.');
        }

        [$newIn, $newOut, $newNights] = Booking::normaliseStay($checkIn, $checkOut);
        $this->assertWithinOneYearWindow($newIn, $newOut);
        $oldIn = $booking->checkInDate()->format('Y-m-d');
        $oldOut = $booking->checkOutDate()->format('Y-m-d');
        if ($newIn === $oldIn && $newOut === $oldOut) {
            throw new InvalidBookingTransitionException('Choose different dates to reschedule.');
        }
        if (Carbon::parse($newIn)->lt(Carbon::today())) {
            throw new BookingConflictException('Choose a check-in date that has not passed.');
        }

        $oldAmount = (float) $booking->total_amount;
        $addons = round((float) $booking->activities->sum(fn ($row) => (float) $row->price * max(1, (int) $row->quantity)), 2);
        $newSubtotal = round((float) $unit->price_per_night * $newNights + $addons, 2);
        $discountAmt = round((float) ($booking->discount_amount ?? 0), 2);
        $netBase = round(max(0.0, $newSubtotal - $discountAmt), 2);
        $taxRate = (float) ($booking->tax_rate_applied ?? 0);
        if ($taxRate <= 0) {
            $taxCfg = app(\App\Services\Tax\TaxConfigurationService::class)->current();
            $taxRate = $taxCfg->chargesGuestVat() ? (float) ($taxCfg->vat_rate ?? 12) : 0.0;
        }
        $taxMethod = (string) ($booking->tax_pricing_method ?? 'inclusive');
        if ($taxRate > 0 && $taxMethod === 'exclusive') {
            $newTaxable = $netBase;
            $newTax = round($netBase * ($taxRate / 100), 2);
            $newAmount = round($newTaxable + $newTax, 2);
        } elseif ($taxRate > 0) {
            $newAmount = $netBase;
            $newTaxable = round($netBase / (1 + ($taxRate / 100)), 2);
            $newTax = round($newAmount - $newTaxable, 2);
        } else {
            $newAmount = $netBase;
            $newTaxable = $netBase;
            $newTax = 0.0;
        }
        $priceDiff = round($newAmount - $oldAmount, 2);
        $oldDates = $booking->occupiedDates();

        DB::transaction(function () use ($booking, $unit, $newIn, $newOut, $newNights, $newSubtotal, $newTaxable, $newTax, $newAmount, $priceDiff, $notes, $oldDates) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            if ($locked->status !== $booking->status || $locked->cancellationRequest()?->status === \App\Models\CancellationRequest::PENDING) {
                throw new InvalidBookingTransitionException('This reservation has a pending cancellation or is no longer available to change.');
            }

            AccommodationUnit::whereKey($unit->id)->lockForUpdate()->first();
            $this->assertUnitAvailable($unit, $newIn, $newOut, $booking->id);
            $this->assertDailyCapacity($newIn, $newOut, (int) $booking->guests_count, $booking->id);

            $old = $booking->toArray();
            $booking->update([
                'booking_date' => $newIn,
                'check_in_date' => $newIn,
                'check_out_date' => $newOut,
                'nights_count' => $newNights,
                'subtotal_amount' => $newSubtotal,
                'taxable_amount' => $newTaxable,
                'tax_amount' => $newTax,
                'total_amount' => $newAmount,
                'reschedule_count' => ((int) ($booking->reschedule_count ?? 0)) + 1,
                'modified_at' => now(),
                'modification_notes' => $notes ?: 'Guest rescheduled stay dates.',
            ]);

            if ($booking->payment) {
                $meta = $booking->payment->metadata ?? [];
                $plan = ($meta['payment_plan'] ?? 'full') === 'down' ? 'down' : 'full';
                $alreadyPaid = round((float) $booking->payment->amountCollected(), 2);
                $due = $this->planDue($meta, $newAmount);
                $meta['payment_plan'] = $plan;
                $meta['stay_total'] = $newAmount;
                $meta['balance'] = round(max(0.0, $newAmount - ($alreadyPaid > 0 ? $alreadyPaid : $due)), 2);
                $paymentData = ['amount' => $due, 'metadata' => $meta];
                if ($priceDiff > 0 && $booking->payment->status === 'success') {
                    $paidSoFar = $alreadyPaid > 0 ? $alreadyPaid : round((float) $booking->payment->amount, 2);
                    $paymentData['status'] = 'pending';
                    $paymentData['amount'] = $priceDiff;
                    $meta['amount_collected'] = $paidSoFar;
                    $meta['paid_amount'] = $paidSoFar;
                    if ($plan === 'down' && empty($meta['downpayment_amount'])) {
                        $meta['downpayment_amount'] = $paidSoFar;
                    }
                    $meta['balance'] = round(max(0.0, $newAmount - $paidSoFar), 2);
                    $meta['reschedule_diff'] = $priceDiff;
                    $paymentData['metadata'] = $meta;
                }
                $booking->payment->update($paymentData);
            }

            foreach (array_unique(array_merge($oldDates, $booking->occupiedDates())) as $date) {
                CapacitySchedule::recalculateForDate($date);
            }

            // Keep sibling units in a multi-unit group synchronized on the same new stay dates.
            if ($booking->isGroupLead()) {
                foreach ($booking->groupSiblings() as $sibling) {
                    if ((int) $sibling->id === (int) $booking->id || in_array($sibling->status, [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED], true)) {
                        continue;
                    }
                    $sibUnit = $sibling->accommodationUnit;
                    if (! $sibUnit) {
                        continue;
                    }
                    AccommodationUnit::whereKey($sibUnit->id)->lockForUpdate()->first();
                    $this->assertUnitAvailable($sibUnit, $newIn, $newOut, $sibling->id);
                    $sibOldDates = $sibling->occupiedDates();
                    $sibAddons = round((float) $sibling->activities->sum(fn ($r) => (float) $r->price * max(1, (int) $r->quantity)), 2);
                    $sibSub = round((float) $sibUnit->price_per_night * $newNights + $sibAddons, 2);
                    $sibDisc = round((float) ($sibling->discount_amount ?? 0), 2);
                    $sibNet = round(max(0.0, $sibSub - $sibDisc), 2);
                    $sibTaxRate = (float) ($sibling->tax_rate_applied ?? 12);
                    $sibTaxable = $sibTaxRate > 0 ? round($sibNet / (1 + ($sibTaxRate / 100)), 2) : $sibNet;
                    $sibTax = $sibTaxRate > 0 ? round($sibNet - $sibTaxable, 2) : 0.0;
                    $sibling->update([
                        'booking_date' => $newIn,
                        'check_in_date' => $newIn,
                        'check_out_date' => $newOut,
                        'nights_count' => $newNights,
                        'subtotal_amount' => $sibSub,
                        'taxable_amount' => $sibTaxable,
                        'tax_amount' => $sibTax,
                        'total_amount' => $sibNet,
                        'reschedule_count' => ((int) ($sibling->reschedule_count ?? 0)) + 1,
                        'modified_at' => now(),
                        'modification_notes' => $notes ?: 'Rescheduled together with lead booking.',
                    ]);
                    foreach (array_unique(array_merge($sibOldDates, $sibling->occupiedDates())) as $d) {
                        CapacitySchedule::recalculateForDate($d);
                    }
                }
            }

            AuditLog::log('booking_rescheduled_by_tourist', $booking, $old, $booking->fresh()->toArray());
        });

        $fresh = $booking->fresh(['payment', 'accommodationUnit', 'user', 'activities']);
        broadcast(new BookingUpdated($fresh));
        $this->broadcastCapacity($fresh);

        return ['booking' => $fresh, 'price_diff' => $priceDiff];
    }

    /**
     * Switch an active reservation to another unit. Price increases reopen
     * a pending payment so the guest can settle the difference.
     *
     * @return array{booking: Booking, price_diff: float}
     */
    /**
     * @param  array<int, int|string>|null  $activityIds  null keeps existing activities; array replaces them
     * @param  array<int|string, int>  $activityPeople
     */
    public function changeUnit(
        Booking $booking,
        AccommodationUnit $newUnit,
        ?string $notes = null,
        ?array $activityIds = null,
        array $activityPeople = []
    ): array {
        if ($booking->isSpecialResort()) {
            throw new InvalidBookingTransitionException('Exclusive full-resort bookings cannot be modified this way.');
        }

        // Guests may change room/cottage while pending, paid, or checked in.
        if (! in_array($booking->status, [Booking::STATUS_PENDING, Booking::STATUS_PAID, Booking::STATUS_CHECKED_IN], true)) {
            throw new InvalidBookingTransitionException('This booking can no longer be modified.');
        }

        $unitChanged = (int) $newUnit->id !== (int) $booking->accommodation_unit_id;
        $replaceActivities = $activityIds !== null;
        if (! $unitChanged && ! $replaceActivities) {
            throw new BookingConflictException('Please select a different room or cottage, or update the activities.');
        }

        if (! $newUnit->is_available) {
            throw new BookingConflictException("{$newUnit->unit_number} is currently marked unavailable by management.");
        }

        if ($booking->isHourly() && ! $newUnit->allowsHourly()) {
            throw new BookingConflictException("{$newUnit->unit_number} is a cottage, and cottages are booked by the day only. Choose a room for this hourly stay.");
        }

        if ($booking->guests_count > $newUnit->max_occupancy) {
            throw new BookingConflictException(
                "Your group of {$booking->guests_count} guests exceeds the capacity of {$newUnit->unit_number} ({$newUnit->max_occupancy} max)."
            );
        }

        $addons = $replaceActivities
            ? $this->activityAddons($activityIds, $activityPeople)
            : null;

        $oldAmount = (float) $booking->total_amount;
        $nights = max(1, (int) $booking->nights_count);
        $oldUnitRate = (float) ($booking->accommodationUnit->price_per_night ?? 0);
        $newUnitRate = (float) $newUnit->price_per_night;
        $isMidStayUpgrade = ! $booking->isHourly()
            && $unitChanged
            && $nights >= 2
            && $newUnitRate > $oldUnitRate
            && ($booking->status === Booking::STATUS_CHECKED_IN || now('Asia/Manila')->startOfDay()->gte($booking->checkInDate()->startOfDay()));

        if ($booking->isHourly()) {
            $stayAmount = round((float) $newUnit->hourlyRate() * max(1, (int) $booking->hours_count), 2);
        } elseif ($isMidStayUpgrade) {
            // Mid-stay upgrade: exclude the first night from the upgrade rate (e.g., 3-night stay applies upgrade rate to Nights 2 & 3 only)
            $upgradeNights = max(0, $nights - 1);
            $stayAmount = round($oldUnitRate + ($newUnitRate * $upgradeNights), 2);
        } else {
            $stayAmount = round($newUnitRate * $nights, 2);
        }
        $activityAmount = $replaceActivities
            ? $this->activityTotal($addons)
            : round((float) $booking->activities()->get()->sum(fn ($row) => $row->lineTotal()), 2);
        $newAmount = round($stayAmount + $activityAmount, 2);
        $priceDiff = round($newAmount - $oldAmount, 2);

        $downgradeRefund = 0.0;
        DB::transaction(function () use ($booking, $newUnit, $newAmount, $priceDiff, $notes, $unitChanged, $replaceActivities, $addons, $isMidStayUpgrade, &$downgradeRefund) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            if ($locked->status !== $booking->status || $locked->cancellationRequest()?->status === \App\Models\CancellationRequest::PENDING) {
                throw new InvalidBookingTransitionException('This reservation has a pending cancellation or is no longer available to change.');
            }

            if ($unitChanged) {
                AccommodationUnit::whereKey($newUnit->id)->lockForUpdate()->first();
                $this->assertUnitAvailable($newUnit, $booking->checkInDate(), $booking->checkOutDate(), $booking->id);
            }

            if ($replaceActivities) {
                $this->assertActivitySpots($addons, $booking->checkInDate()->toDateString(), $booking->id);
            }

            $old = $booking->toArray();
            $vatRate = (float) ($booking->tax_rate_applied ?? 12);
            $vatMethod = (string) ($booking->tax_pricing_method ?? 'inclusive');
            $newTaxable = $booking->taxable_amount;
            $newTax = $booking->tax_amount;
            if ($vatMethod !== 'exclusive' && $vatRate > 0) {
                $newTaxable = round($newAmount / (1 + ($vatRate / 100)), 2);
                $newTax = round($newAmount - $newTaxable, 2);
            }
            $booking->update([
                'original_accommodation_unit_id' => $unitChanged
                    ? ($booking->original_accommodation_unit_id ?? $booking->accommodation_unit_id)
                    : $booking->original_accommodation_unit_id,
                'accommodation_unit_id' => $newUnit->id,
                'subtotal_amount' => round($newAmount + (float) ($booking->discount_amount ?? 0), 2),
                'taxable_amount' => $newTaxable,
                'tax_amount' => $newTax,
                'total_amount' => $newAmount,
                'price_breakdown' => null,
                'modified_at' => now(),
                'modification_notes' => $notes,
            ]);

            if ($replaceActivities) {
                $booking->activities()->delete();
                $this->saveActivities($booking, $addons);
            }

            if ($booking->payment) {
                $meta = $booking->payment->metadata ?? [];
                $plan = ($meta['payment_plan'] ?? 'full') === 'down' ? 'down' : 'full';
                $alreadyPaid = round((float) $booking->payment->amountCollected(), 2);
                $due = $this->planDue($meta, $newAmount);
                $meta['payment_plan'] = $plan;
                $meta['stay_total'] = $newAmount;
                $meta['mid_stay_upgrade'] = $isMidStayUpgrade;

                if ($priceDiff < 0 && $alreadyPaid > $newAmount) {
                    // Downgrade refund: guest already paid more than the lower-priced option
                    $downgradeRefund = round($alreadyPaid - $newAmount, 2);
                    $meta['balance'] = 0.0;
                    $meta['refund_amount'] = $downgradeRefund;
                    $meta['downgrade_refund_amount'] = $downgradeRefund;
                    $meta['refund_reason'] = 'downgrade_auto';
                    $meta['refund_rule'] = 'partial';
                    $meta['refund_percent'] = $alreadyPaid > 0 ? (int) round(($downgradeRefund / $alreadyPaid) * 100) : 0;
                    $meta['paid_amount'] = $alreadyPaid;
                    $meta['kept_amount'] = $newAmount;
                    $paymentData = ['amount' => $newAmount, 'metadata' => $meta];
                } else {
                    $meta['balance'] = round(max(0.0, $newAmount - ($alreadyPaid > 0 ? $alreadyPaid : $due)), 2);
                    $paymentData = ['amount' => $due, 'metadata' => $meta];
                    if ($priceDiff > 0 && $booking->payment->status === 'success') {
                        $paymentData['status'] = 'pending';
                    }
                }
                $booking->payment->update($paymentData);
            }

            AuditLog::log('booking_modified_by_tourist', $booking, $old, $booking->fresh()->toArray());
        });

        $fresh = $booking->fresh(['payment', 'accommodationUnit', 'user', 'activities']);
        if ($downgradeRefund > 0) {
            if (RefundRequest::ready() && $fresh->payment) {
                $paidNow = round((float) $fresh->payment->amountCollected(), 2);
                $defaultMethod = in_array($fresh->payment->gateway, ['gcash', 'gotyme', 'cash'], true)
                    ? $fresh->payment->gateway
                    : 'gcash';
                RefundRequest::updateOrCreate(
                    [
                        'booking_id' => $fresh->id,
                        'trigger_type' => RefundRequest::TRIGGER_DOWNGRADE,
                        'status' => RefundRequest::STATUS_PENDING,
                    ],
                    [
                        'payment_id' => $fresh->payment->id,
                        'user_id' => $fresh->user_id,
                        'paid_amount' => $paidNow,
                        'policy_percent' => $paidNow > 0 ? (int) round(($downgradeRefund / $paidNow) * 100) : 100,
                        'processing_fee' => 0.0,
                        'refund_amount' => $downgradeRefund,
                        'kept_amount' => round(max(0.0, $paidNow - $downgradeRefund), 2),
                        'refund_method' => $defaultMethod,
                        'recipient_name' => $fresh->user?->name ?: ($fresh->guest_name_manual ?: 'Guest'),
                        'reason' => "Downgraded to {$newUnit->unit_number}",
                    ]
                );
            }
            if ($fresh->user_id) {
                NotificationModel::notifyUser(
                    $fresh->user_id,
                    'refund',
                    'Downgrade Refund Calculated',
                    "Your booking {$fresh->displayReference()} was downgraded to {$newUnit->unit_number}. A refund of ₱" . number_format($downgradeRefund, 2) . ' has been automatically calculated for the price difference.',
                    ['booking_id' => $fresh->id, 'refund_amount' => $downgradeRefund]
                );
            }
            NotificationModel::notifyAdminsAndStaff(
                'refund',
                'Downgrade Refund Due',
                "Booking {$fresh->displayReference()} ({$fresh->guest_name}) was downgraded to {$newUnit->unit_number}. Refund due: ₱" . number_format($downgradeRefund, 2) . '.',
                ['booking_id' => $fresh->id, 'refund_amount' => $downgradeRefund]
            );
        }
        broadcast(new BookingUpdated($fresh));

        return ['booking' => $fresh, 'price_diff' => $priceDiff];
    }

    public function approveSpecial(Booking $booking, int $adminId): Booking
    {
        if (! $booking->isSpecialResort()) {
            throw new InvalidBookingTransitionException('This is not a special full-resort booking.');
        }

        if ($booking->admin_approval_status !== 'pending' || $booking->status === Booking::STATUS_CANCELLED) {
            throw new InvalidBookingTransitionException('Only a pending exclusive-resort request can be approved.');
        }

        DB::transaction(function () use ($booking, $adminId) {
            if (Booking::hasSpecialResortConflict($booking->checkInDate(), $booking->checkOutDate(), $booking->id)) {
                throw new BookingConflictException('The requested dates now overlap another reservation. The exclusive request cannot be approved.');
            }

            $booking->update([
                'admin_approval_status' => 'approved',
                'admin_approved_by' => $adminId,
                'status' => Booking::STATUS_PAID,
            ]);

            if ($booking->payment) {
                $booking->payment->update(['status' => 'success']);
            }

            CapacitySchedule::recalculateForBooking($booking);
            AuditLog::log('special_resort_booking_approved', $booking, null, $booking->toArray());
        });

        $this->broadcastCapacity($booking);
        broadcast(new BookingUpdated($booking->fresh()));

        return $booking->fresh();
    }

    public function rejectSpecial(Booking $booking, int $adminId, string $reason): Booking
    {
        if (! $booking->isSpecialResort()) {
            throw new InvalidBookingTransitionException('This is not a special full-resort booking.');
        }

        DB::transaction(function () use ($booking, $adminId, $reason) {
            $booking->update([
                'admin_approval_status' => 'rejected',
                'admin_approved_by' => $adminId,
                'status' => Booking::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);

            if ($booking->payment) {
                $booking->payment->update(['status' => 'failed']);
            }

            CapacitySchedule::recalculateForBooking($booking);
            AuditLog::log('special_resort_booking_rejected', $booking, null, ['reason' => $reason]);
        });

        $this->broadcastCapacity($booking);
        broadcast(new BookingUpdated($booking->fresh()));

        return $booking->fresh();
    }

    public function exclusiveNightlyRate(): float
    {
        $override = SystemSetting::get('exclusive_nightly_rate');
        if ($override !== null && $override !== '' && (float) $override > 0) {
            return round((float) $override, 2);
        }

        $sum = (float) AccommodationUnit::available()->sum('price_per_night');
        if ($sum <= 0) {
            $sum = (float) AccommodationUnit::query()->sum('price_per_night');
        }

        return round($sum, 2);
    }

    /**
     * Activities picked for a booking, each with how many people join.
     *
     * @return Collection<int, array{activity: ResortActivity, people: int}>
     *
     * @throws BookingConflictException
     */
    private function activityAddons(array $ids, array $people = []): Collection
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($ids->isEmpty() || ! ResortActivity::ready()) {
            return collect();
        }

        return ResortActivity::query()
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->where('is_bookable', true)
            ->get()
            ->map(function (ResortActivity $activity) use ($people) {
                $count = max(1, (int) ($people[$activity->id] ?? $people[(string) $activity->id] ?? 1));
                if ($activity->max_guests && $count > $activity->max_guests) {
                    throw new BookingConflictException("{$activity->title} takes up to {$activity->max_guests} people per booking.");
                }

                return ['activity' => $activity, 'people' => $count];
            });
    }

    /**
     * Every bookable activity for a whole-resort stay. Each one is for the whole group,
     * capped by the activity's group size and the spots left on the check-in day.
     * Activities with no spots left that day are left out.
     *
     * @return Collection<int, array{activity: ResortActivity, people: int, left: ?int}>
     */
    public function exclusiveActivityPlan(int $guests, string $checkIn): Collection
    {
        $guests = max(1, $guests);
        $booked = ResortActivity::ready() ? ResortActivity::peopleBookedOn($checkIn) : [];

        return ResortActivity::bookable()
            ->map(function (ResortActivity $activity) use ($guests, $booked) {
                $left = $activity->daily_limit ? max(0, $activity->daily_limit - ($booked[$activity->id] ?? 0)) : null;
                $people = $guests;
                if ($activity->max_guests) {
                    $people = min($people, $activity->max_guests);
                }
                if ($left !== null) {
                    $people = min($people, $left);
                }

                return ['activity' => $activity, 'people' => $people, 'left' => $left];
            })
            ->filter(fn (array $row) => $row['people'] > 0)
            ->values();
    }

    /**
     * Public quote used by web/mobile availability checkers.
     *
     * @param  array<int, int|string>  $activityIds
     * @param  array<int|string, int>  $activityPeople
     */
    public function quoteStay(
        AccommodationUnit $unit,
        bool $hourly,
        int $hours,
        int $nights,
        array $activityIds = [],
        array $activityPeople = [],
        array $payment = []
    ): PriceBreakdown {
        $addons = $this->activityAddons($activityIds, $activityPeople);

        return $this->breakdownForStay($unit, $hourly, $hours, $nights, $addons, $payment);
    }

    public function quoteExclusive(int $nights, array $payment = []): PriceBreakdown
    {
        return $this->breakdownForExclusive($nights, $payment);
    }

    private function breakdownForStay(
        AccommodationUnit $unit,
        bool $hourly,
        int $hours,
        int $nights,
        Collection $addons,
        array $data
    ): PriceBreakdown {
        $items = [];
        if ($hourly) {
            $items[] = [
                'key' => 'accommodation',
                'category' => 'accommodation',
                'description' => $unit->unit_number.' — '.$hours.' '.($hours === 1 ? 'hour' : 'hours'),
                'quantity' => $hours,
                'unit_price' => $unit->hourlyRate(),
                'tax_class' => 'standard',
            ];
        } else {
            $items[] = [
                'key' => 'accommodation',
                'category' => 'accommodation',
                'description' => $unit->unit_number.' — '.$nights.' '.($nights === 1 ? 'night' : 'nights'),
                'quantity' => max(1, $nights),
                'unit_price' => (float) $unit->price_per_night,
                'tax_class' => 'standard',
            ];
        }

        $extraAdults = (int) ($data['adults'] ?? 0);
        $extraChildren = (int) ($data['children'] ?? 0);
        if ($extraAdults === 0 && $extraChildren === 0 && ! empty($data['guests_count'])) {
            $baseCap = max($unit->guestLimit(), $unit->adultLimit() + $unit->childLimit());
            $extraGuestsUsed = min($unit->extraGuestLimit(), max(0, (int) $data['guests_count'] - $baseCap));
        } else {
            $extraGuestsUsed = $unit->extraGuestsCountFor($extraAdults, $extraChildren);
        }
        if ($extraGuestsUsed > 0 && $unit->extraGuestFee() > 0) {
            $extraNoun = $unit->extraGuestMaxAge() !== null
                ? ($extraGuestsUsed === 1 ? 'extra kid' : 'extra kids')
                : ($extraGuestsUsed === 1 ? 'extra guest' : 'extra guests');
            $stayMultiplier = $hourly ? 1 : max(1, $nights);
            $extraDesc = $hourly
                ? $unit->unit_number.' — '.$extraGuestsUsed.' '.$extraNoun
                : $unit->unit_number.' — '.$extraGuestsUsed.' '.$extraNoun.' × '.$stayMultiplier.' '.($stayMultiplier === 1 ? 'night' : 'nights');
            $items[] = [
                'key' => 'extra_guests',
                'category' => 'accommodation',
                'description' => $extraDesc,
                'quantity' => $extraGuestsUsed * $stayMultiplier,
                'unit_price' => $unit->extraGuestFee(),
                'tax_class' => 'standard',
            ];
        }

        foreach ($addons as $i => $row) {
            $items[] = [
                'key' => 'activity_'.$row['activity']->id,
                'category' => 'activity',
                'description' => $row['activity']->title,
                'quantity' => $row['people'],
                'unit_price' => (float) $row['activity']->price,
                'tax_class' => 'standard',
            ];
        }

        $discount = null;
        if (! empty($data['_defer_discount'])) {
            $discount = null;
        } elseif (array_key_exists('_discount_override', $data)) {
            $discount = $data['_discount_override'];
        } elseif (isset($data['_discount_model']) && $data['_discount_model'] instanceof Discount) {
            $dModel = $data['_discount_model'];
            $grossSub = round(array_sum(array_map(fn ($i) => $i['quantity'] * $i['unit_price'], $items)), 2);
            $actSub = round(array_sum(array_map(
                fn ($i) => ($i['category'] ?? '') === 'activity' ? $i['quantity'] * $i['unit_price'] : 0.0,
                $items
            )), 2);
            $accommSub = round($grossSub - $actSub, 2);
            $eligibleSub = match ($dModel->applies_to) {
                'room' => $unit->unit_type === 'room' ? $accommSub : 0.0,
                'cottage' => $unit->unit_type === 'cottage' ? $accommSub : 0.0,
                'activity' => $actSub,
                default => $grossSub,
            };
            $amt = $dModel->computeAmount(
                $eligibleSub,
                max(1, (int) ($data['guests_count'] ?? 1)),
                max(1, (int) ($data['eligible_discount_guests'] ?? 1)),
                $unit->unit_type
            );
            if ($amt > 0) {
                $discount = [
                    'id' => $dModel->id,
                    'label' => $dModel->name.' ('.$dModel->formattedValue().')',
                    'amount' => $amt,
                ];
            }
        } elseif (isset($data['discount_amount']) || isset($data['discount_percent'])) {
            $discount = array_filter([
                'amount' => $data['discount_amount'] ?? null,
                'percent' => $data['discount_percent'] ?? null,
            ], fn ($v) => $v !== null);
        }

        return app(PriceBreakdownService::class)->calculate($items, $discount, [
            'payment_method' => $data['payment_method'] ?? 'cash',
            'payment_plan' => $data['payment_plan'] ?? 'full',
            'booking_category' => $unit->unit_type === 'cottage' ? 'cottage' : 'room',
            'down_payment_percent' => $data['down_payment_percent'] ?? null,
            'custom_downpayment_amount' => $data['custom_downpayment_amount'] ?? null,
            'lock_downpayment_only' => ! empty($data['_lock_downpayment_only']),
        ]);
    }

    private function resolveDiscountModel(array $data, ?string $unitType = null, float $activityTotal = 0.0): ?Discount
    {
        if (! Discount::ready()) {
            return null;
        }
        $model = null;
        if (! empty($data['discount_id'])) {
            $model = Discount::find((int) $data['discount_id']);
        } elseif (! empty($data['discount_code'])) {
            $code = strtoupper(trim((string) $data['discount_code']));
            $model = Discount::query()->whereRaw('UPPER(code) = ?', [$code])->first();
        }
        if (! $model || ! $model->isCurrentlyValid()) {
            return null;
        }
        if ($unitType !== null) {
            if ($model->applies_to === 'activity') {
                if ($activityTotal <= 0) {
                    return null;
                }
            } elseif (! in_array($model->applies_to, ['all', $unitType], true)) {
                return null;
            }
        }

        return $model;
    }

    private function breakdownForExclusive(int $nights, array $data): PriceBreakdown
    {
        $rate = $this->exclusiveNightlyRate();
        $items = [[
            'key' => 'exclusive_package',
            'category' => 'accommodation',
            'description' => 'Exclusive full-resort package — '.max(1, $nights).' '.(max(1, $nights) === 1 ? 'night' : 'nights'),
            'quantity' => max(1, $nights),
            'unit_price' => $rate,
            'tax_class' => 'standard',
        ]];

        $extraHours = max(0, (int) ($data['extra_hours'] ?? 0));
        if ($extraHours > 0) {
            $hourlyExclusive = round($rate / 24, 2);
            $items[] = [
                'key' => 'extra_hours',
                'category' => 'fee',
                'description' => 'Extended time — '.$extraHours.' extra '.($extraHours === 1 ? 'hour' : 'hours'),
                'quantity' => $extraHours,
                'unit_price' => $hourlyExclusive,
                'tax_class' => 'standard',
            ];
        }

        if (! empty($data['activities'])) {
            foreach ($data['activities'] as $actRow) {
                $items[] = [
                    'key' => 'activity_'.$actRow->id,
                    'category' => 'activity',
                    'description' => $actRow->title,
                    'quantity' => max(1, (int) ($actRow->quantity ?? 1)),
                    'unit_price' => (float) $actRow->price,
                    'tax_class' => 'standard',
                ];
            }
        }

        $discount = null;
        if (! empty($data['_defer_discount'])) {
            $discount = null;
        } elseif (isset($data['_discount_model']) && $data['_discount_model'] instanceof Discount) {
            $sub = round(array_sum(array_map(fn ($i) => $i['quantity'] * $i['unit_price'], $items)), 2);
            $discount = $data['_discount_model']->toBreakdownParam($sub);
        } elseif (isset($data['discount_amount']) || isset($data['discount_percent'])) {
            $discount = array_filter([
                'amount' => $data['discount_amount'] ?? null,
                'percent' => $data['discount_percent'] ?? null,
            ], fn ($v) => $v !== null);
        }

        return app(PriceBreakdownService::class)->calculate($items, $discount, [
            'payment_method' => $data['payment_method'] ?? 'cash',
            'payment_plan' => $data['payment_plan'] ?? 'full',
            'booking_category' => 'exclusive',
            'custom_downpayment_amount' => $data['custom_downpayment_amount'] ?? null,
            'lock_downpayment_only' => ! empty($data['_lock_downpayment_only']),
        ]);
    }

    private function activityTotal(Collection $addons): float
    {
        return round($addons->sum(fn (array $row) => (float) $row['activity']->price * $row['people']), 2);
    }

    /** @throws BookingConflictException */
    private function assertActivitySpots(Collection $addons, string $date, ?int $exceptBookingId = null): void
    {
        foreach ($addons as $row) {
            $act = $row['activity'];
            if ($act instanceof ResortActivity && $act->isBlockedOnDate($date)) {
                $range = $act->unavailableDateRangeLabel();
                $reason = $act->status_reason ? " ({$act->status_reason})" : '';
                throw new BookingConflictException("{$act->title} is scheduled {$act->statusLabel()} on {$range}{$reason}. Please choose another date or remove this activity.");
            }
        }

        $limited = $addons->filter(fn (array $row) => $row['activity']->daily_limit);
        if ($limited->isEmpty()) {
            return;
        }

        ResortActivity::whereIn('id', $limited->pluck('activity.id'))->lockForUpdate()->get();
        $booked = ResortActivity::peopleBookedOn($date, $exceptBookingId);
        $day = Carbon::parse($date)->format('m/d/Y');

        foreach ($limited as $row) {
            $activity = $row['activity'];
            $left = max(0, $activity->daily_limit - ($booked[$activity->id] ?? 0));
            if ($row['people'] > $left) {
                throw new BookingConflictException($left === 0
                    ? "{$activity->title} is fully booked on {$day}. Remove it or choose another date."
                    : "{$activity->title} only has {$left} ".($left === 1 ? 'spot' : 'spots')." left on {$day}. Choose {$left} or fewer people.");
            }
        }
    }

    /** Exclusive full-resort bookings include their activities for free. */
    private function saveActivities(Booking $booking, Collection $addons, bool $free = false): void
    {
        foreach ($addons as $row) {
            $booking->activities()->create([
                'resort_activity_id' => $row['activity']->id,
                'title' => $row['activity']->title,
                'price' => $free ? 0 : ($row['activity']->price ?? 0),
                'quantity' => $row['people'],
            ]);
        }
    }

    private function exclusiveStayTotal(int $nights): float
    {
        $sum = $this->exclusiveNightlyRate();
        if ($sum <= 0) {
            throw new BookingConflictException('No accommodation units are currently configured in the system.');
        }

        return round($sum * max(1, $nights), 2);
    }

    /**
     * Supports flexible payments: when paying a downpayment, guests/staff may pay any amount
     * from the minimum required downpayment up to 100% of the total booking amount.
     *
     * @return array{0: string, 1: float, 2: float}
     */
    private function payableAmounts(float $total, string $method, array $data, ?string $category = null): array
    {
        $total = round(max(0.0, $total), 2);
        $plan = 'full';
        if (BookingRules::downPaymentEnabled($category) && PaymentMethod::allowsDownPayment($method) && ($data['payment_plan'] ?? 'full') === 'down') {
            $plan = 'down';
        }

        if ($plan === 'down') {
            $minDown = BookingRules::downPaymentDue($total, null, $category);
            $customRaw = BookingRules::downPaymentAllowCustom()
                ? ($data['custom_payment_amount'] ?? $data['payment_amount'] ?? null)
                : null;
            if ($customRaw !== null && $customRaw !== '' && is_numeric($customRaw)) {
                $custom = round((float) $customRaw, 2);
                if ($custom > $total) {
                    throw new \App\Exceptions\InvalidBookingTransitionException('Payment amount cannot exceed the total booking cost of ₱' . number_format($total, 2) . '.');
                }
                if ($custom < $minDown) {
                    throw new \App\Exceptions\InvalidBookingTransitionException('Payment amount must be at least the required downpayment of ₱' . number_format($minDown, 2) . '.');
                }
                $due = $custom;
                if ($due >= $total) {
                    $plan = 'full';
                    $due = $total;
                }
            } else {
                $due = $minDown;
            }
        } else {
            $due = $total;
        }

        return [$plan, round($due, 2), round(max(0.0, $total - $due), 2)];
    }

    /** Amount due under the plan and percent saved on the payment when it was created. */
    private function planDue(array $meta, float $total): float
    {
        if (($meta['payment_plan'] ?? 'full') !== 'down') {
            return $total;
        }

        return BookingRules::downPaymentDue($total, (int) ($meta['down_payment_percent'] ?? 50));
    }

    private function paymentMetadata(array $data, string $method, string $plan, float $total, float $balance, bool $collectedUpFront = false, float $due = 0.0): array
    {
        $meta = array_filter([
            'source' => $data['booking_source'] ?? 'online',
            'created_by' => $data['created_by'] ?? null,
            'card_last_four' => PaymentMethod::isCard($method) ? ($data['card_last_four'] ?? null) : null,
            'payment_plan' => $plan,
            'down_payment_percent' => $plan === 'down' ? BookingRules::downPaymentPercent() : null,
            'stay_total' => $total,
            'balance' => $balance,
            'gcash_method' => PaymentMethod::needsProof($method) ? (($data['gcash_method'] ?? 'receipt') === 'qr' ? 'qr' : 'receipt') : null,
        ], fn ($value) => $value !== null && $value !== '');

        if (PaymentMethod::isCash($method)) {
            if ($collectedUpFront && $due > 0) {
                $meta['amount_collected'] = round($due, 2);
                $meta['paid_amount'] = round($due, 2);
                $meta['cash_collected_at'] = now()->toIso8601String();
                $deskCreatorRaw = $data['created_by'] ?? null;
                $deskCreatorId = is_numeric($deskCreatorRaw) ? (int) $deskCreatorRaw : (auth()->id() ?: null);
                $deskCreatorName = is_numeric($deskCreatorRaw)
                    ? (User::find((int) $deskCreatorRaw)?->name ?? 'Front desk')
                    : (is_string($deskCreatorRaw) && trim($deskCreatorRaw) !== '' ? trim($deskCreatorRaw) : (auth()->user()?->name ?? 'Front desk'));
                $meta['cash_collections'] = [[
                    'amount' => round($due, 2),
                    'reference' => null,
                    'remarks' => 'Recorded when the booking was created at the front desk',
                    'by' => $deskCreatorName,
                    'by_id' => $deskCreatorId,
                    'at' => now()->toIso8601String(),
                ]];
            } else {
                $meta['amount_collected'] = 0;
                $meta['paid_amount'] = 0;
            }
        }

        return $meta;
    }

    public function approvePayment(Payment $payment): Payment
    {
        if (! empty($payment->metadata['booking_change_quote_id'])) {
            return app(BookingChangeService::class)->verifyDeposit($payment);
        }

        if ($payment->status !== 'pending') {
            throw new InvalidBookingTransitionException('Payment is not in pending status.');
        }

        $booking = $payment->booking;
        if (! $booking) {
            throw new InvalidBookingTransitionException('This payment is not linked to a reservation.');
        }

        // Cash must go through collectCashPayment so amount_collected is recorded.
        $booking = $payment->booking;
        if ($booking && $booking->needsDiscountApproval()) {
            throw new InvalidBookingTransitionException('Approve or reject the Senior/PWD/Discount ID verification first before accepting this booking.');
        }

        if ($payment->isCashStyle()) {
            return $this->collectCashPayment(
                $payment,
                $payment->chargeAmount(),
                null,
                'Approved as cash received in full',
                auth()->user(),
                true
            );
        }

        DB::transaction(function () use ($payment, $booking) {
            $meta = $payment->metadata ?? [];
            $ownAmount = round((float) $payment->amount, 2);
            $meta['amount_collected'] = $ownAmount;
            $meta['paid_amount'] = $ownAmount;
            $payment->update(['status' => 'success', 'metadata' => $meta]);
            AuditLog::log('payment_approved', $payment, null, ['amount_collected' => $meta['amount_collected']]);

            // Exclusive bookings stay pending until an administrator approves them.
            if ($booking->isSpecialResort() && $booking->admin_approval_status !== 'approved') {
                return;
            }

            if ($booking->status === Booking::STATUS_PENDING) {
                $this->changeStatus($booking, Booking::STATUS_PAID, ['audit_action' => 'booking_marked_paid_after_payment']);
            }
        });

        foreach ($payment->groupPayments() as $other) {
            if ($other->status === 'pending' && $other->booking?->status === Booking::STATUS_PENDING) {
                $this->approvePayment($other);
            }
        }

        $fresh = $payment->fresh(['booking.accommodationUnit', 'booking.user']);
        if ($fresh->booking) {
            app(SupabaseSyncService::class)->pushBooking($fresh->booking);
            if ($fresh->booking->status === Booking::STATUS_PAID) {
                $this->notifyGuestOfStatus($fresh->booking);
            }
        }

        $this->syncExtensionAfterPayment($fresh);
        $this->syncScheduleRequestAfterPayment($fresh);
        $this->recordCashInflow($fresh, $fresh->amountCollected(), 'Booking payment verified');

        return $fresh;
    }

    /**
     * Automatically process a guest's Card payment and credit it directly to the Resort Admin Card.
     * Marks the payment as verified ('success'), generates a card settlement reference & receipt image,
     * and transitions the booking to Paid (or awaits admin date approval for exclusive resort bookings).
     */
    public function completeCardPayment(Payment $payment, ?string $cardLastFour = null, ?string $payerName = null): Payment
    {
        $payer = $payment->payer();
        $payer->loadMissing(['booking.accommodationUnit', 'booking.user']);

        if ($payer->status === 'success') {
            return $payer;
        }

        $cardMethod = PaymentMethod::lookup('card');
        $adminCardName = $cardMethod?->receivingName() ?: PaymentMethod::DEFAULT_CARD_NAME;
        $adminCardNumber = $cardMethod?->receivingNumber() ?: PaymentMethod::DEFAULT_CARD_NUMBER;

        $digits = preg_replace('/\D+/', '', (string) ($cardLastFour ?: $payer->card_last_four ?: '4242'));
        $lastFour = substr($digits, -4);
        if (strlen($lastFour) !== 4) {
            $lastFour = '4242';
        }

        $reference = 'CRD-'.now()->format('ymd').strtoupper(\Illuminate\Support\Str::random(6));
        while (Payment::where('transaction_id', $reference)->exists()) {
            $reference = 'CRD-'.now()->format('ymd').strtoupper(\Illuminate\Support\Str::random(6));
        }

        $amount = (float) $payer->amount;
        $guestName = $payerName ?: ($payer->booking?->guest_name ?: ($payer->booking?->user?->name ?: 'Resort Guest'));
        $receiptPath = $this->generateCardReceiptImage(
            $payer,
            $reference,
            $amount,
            $lastFour,
            $adminCardName,
            $adminCardNumber,
            $guestName
        );

        $meta = $payer->metadata ?? [];
        $meta['proof_status'] = 'submitted';
        $meta['proof_submitted_at'] = now()->toIso8601String();
        $meta['amount_sent'] = round($amount, 2);
        $meta['card_last_four'] = $lastFour;
        $meta['card_settlement'] = [
            'reference_no' => $reference,
            'client_card_last_four' => $lastFour,
            'admin_card_name' => $adminCardName,
            'admin_card_number' => $adminCardNumber,
            'amount' => round($amount, 2),
            'paid_at' => now()->toIso8601String(),
            'auto_settled' => false,
        ];

        $payer->update([
            'gateway' => 'card',
            'payment_channel' => 'card',
            'status' => 'pending',
            'card_last_four' => $lastFour,
            'transaction_id' => $reference,
            'proof_path' => $receiptPath ?: $payer->proof_path,
            'metadata' => $meta,
        ]);

        $submitted = $payer->fresh(['booking.accommodationUnit', 'booking.user']);
        $booking = $submitted->booking;
        AuditLog::log('card_payment_submitted_for_approval', $submitted, null, [
            'reference' => $reference,
            'amount' => round($amount, 2),
        ]);

        if ($booking) {
            if ($booking->user_id) {
                $msg = "Your Card payment of ₱".number_format($amount, 2)." (Ref: {$reference}) for booking {$booking->reference_no} has been submitted and is waiting for Admin/Staff approval.";
                NotificationModel::notifyUser(
                    $booking->user_id,
                    'payment',
                    'Card Payment Submitted',
                    $msg,
                    ['booking_id' => $booking->id, 'payment_id' => $submitted->id]
                );
            }

            NotificationModel::notifyAdminsAndStaff(
                'payment',
                'Card Payment Needs Approval',
                "Card payment of ₱".number_format($amount, 2)." from card ending {$lastFour} for {$booking->reference_no} (Ref: {$reference}) is waiting for your approval.",
                ['booking_id' => $booking->id, 'payment_id' => $submitted->id]
            );
        }

        \App\Support\Realtime::bumpPayments();
        \App\Support\Realtime::bumpBookings();

        return $submitted;
    }

    /**
     * Generate a clean PNG receipt image for an automatically settled Card payment.
     */
    private function generateCardReceiptImage(
        Payment $payment,
        string $reference,
        float $amount,
        string $clientLastFour,
        string $adminCardName,
        string $adminCardNumber,
        string $guestName
    ): ?string {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }

        $w = 540;
        $h = 620;
        $im = imagecreatetruecolor($w, $h);
        if (! $im) {
            return null;
        }

        $bg = imagecolorallocate($im, 248, 250, 252);
        $card = imagecolorallocate($im, 255, 255, 255);
        $header = imagecolorallocate($im, 15, 23, 42);
        $navy = imagecolorallocate($im, 15, 23, 42);
        $muted = imagecolorallocate($im, 100, 116, 139);
        $green = imagecolorallocate($im, 22, 101, 52);
        $greenBg = imagecolorallocate($im, 220, 252, 231);
        $border = imagecolorallocate($im, 226, 232, 240);
        $white = imagecolorallocate($im, 255, 255, 255);

        imagefilledrectangle($im, 0, 0, $w, $h, $bg);
        imagefilledrectangle($im, 24, 24, $w - 25, $h - 25, $card);
        imagerectangle($im, 24, 24, $w - 25, $h - 25, $border);
        imagefilledrectangle($im, 24, 24, $w - 25, 120, $header);

        $centerText = function (int $font, int $y, string $text, int $color) use ($im, $w) {
            $fw = imagefontwidth($font);
            $x = max(36, (int) (($w - strlen($text) * $fw) / 2));
            imagestring($im, $font, $x, $y, $text, $color);
        };

        $centerText(5, 48, 'TALISAY BEACH RESORT', $white);
        $centerText(3, 74, 'OFFICIAL CARD PAYMENT RECEIPT', $white);

        imagefilledrectangle($im, 160, 140, $w - 160, 174, $greenBg);
        $centerText(4, 149, 'PAID TO ADMIN CARD', $green);

        $centerText(3, 198, 'AMOUNT PAID', $muted);
        $centerText(5, 222, 'PHP '.number_format($amount, 2), $navy);

        imageline($im, 48, 262, $w - 48, 262, $border);

        $booking = $payment->booking;
        $unitLabel = $booking
            ? ($booking->isSpecialResort() ? 'Exclusive Full Resort' : ($booking->accommodationUnit?->unit_number ?? 'Resort Stay'))
            : 'Resort Stay';
        $rows = [
            ['Reference No.', $reference],
            ['Payment Method', 'Card (Auto-Pay)'],
            ['Client Card', '**** **** **** '.$clientLastFour],
            ['Admin Card Name', substr($adminCardName, 0, 30)],
            ['Admin Card No.', substr($adminCardNumber, 0, 26)],
            ['Guest Name', substr($guestName, 0, 30)],
            ['Booking Ref', $booking?->reference_no ?? ('Payment #'.$payment->id)],
            ['Accommodation', substr($unitLabel, 0, 30)],
            ['Date & Time', now()->format('m/d/Y h:i A')],
        ];

        $y = 285;
        foreach ($rows as [$label, $val]) {
            imagestring($im, 3, 48, $y, $label, $muted);
            $vw = strlen((string) $val) * imagefontwidth(4);
            imagestring($im, 4, max(215, $w - 48 - $vw), $y, (string) $val, $navy);
            $y += 32;
        }

        imageline($im, 48, $h - 68, $w - 48, $h - 68, $border);
        $centerText(2, $h - 48, 'Automatically credited to Resort Admin Card.', $muted);

        ob_start();
        imagepng($im);
        $png = ob_get_clean();
        imagedestroy($im);

        if (! $png) {
            return null;
        }

        $path = 'payments/card-qr-'.$payment->id.'-'.strtolower($reference).'.png';
        \Illuminate\Support\Facades\Storage::disk('public')->put($path, $png);

        return $path;
    }

    /** When an extension charge is verified, advance the extension request. */
    private function syncExtensionAfterPayment(Payment $payment): void
    {
        $extensionId = (int) ($payment->metadata['extension_id'] ?? 0);
        if ($extensionId < 1 || empty($payment->metadata['is_extension_charge'])) {
            return;
        }

        $extension = BookingExtension::query()->find($extensionId);
        if (! $extension || ! $extension->isOpen()) {
            return;
        }

        if ($extension->status === BookingExtension::STATUS_AWAITING_PAYMENT) {
            $extension->update([
                'status' => BookingRules::extensionRequiresApproval()
                    ? BookingExtension::STATUS_UNDER_REVIEW
                    : BookingExtension::STATUS_APPROVED,
            ]);
        }

        $extension = $extension->fresh();
        if (! BookingRules::extensionRequiresApproval()
            && $extension
            && $extension->status === BookingExtension::STATUS_APPROVED) {
            app(BookingExtensionService::class)->confirmApply($extension);
        }
    }

    /** When an early/late schedule charge is verified, advance that request. */
    private function syncScheduleRequestAfterPayment(Payment $payment): void
    {
        $requestId = (int) ($payment->metadata['schedule_request_id'] ?? 0);
        if ($requestId < 1 || empty($payment->metadata['is_schedule_charge'])) {
            return;
        }

        $schedule = BookingScheduleRequest::query()->find($requestId);
        if (! $schedule || ! $schedule->isOpen()) {
            return;
        }

        if ($schedule->status === BookingScheduleRequest::STATUS_AWAITING_PAYMENT) {
            $schedule->update([
                'status' => BookingRules::scheduleRequiresApproval()
                    ? BookingScheduleRequest::STATUS_UNDER_REVIEW
                    : BookingScheduleRequest::STATUS_APPROVED,
            ]);
        }

        $schedule = $schedule->fresh();
        if (! BookingRules::scheduleRequiresApproval()
            && $schedule
            && $schedule->status === BookingScheduleRequest::STATUS_APPROVED) {
            app(BookingScheduleRequestService::class)->confirmApply($schedule);
        }

        if ($schedule?->user_id && $payment->status === 'success') {
            NotificationModel::notifyUser(
                $schedule->user_id,
                'payment',
                'Schedule payment verified',
                'Your '.$schedule->typeLabel().' payment was verified.',
                ['booking_id' => $schedule->booking_id, 'schedule_request_id' => $schedule->id]
            );
        }
    }

    /**
     * Record verified cash received at the resort for a Cash on Arrival payment.
     *
     * @throws InvalidBookingTransitionException
     */
    public function collectCashPayment(
        Payment $payment,
        float $amount,
        ?string $reference = null,
        ?string $remarks = null,
        ?User $by = null,
        bool $confirmedReceived = false
    ): Payment {
        if (! $payment->isCashStyle()) {
            throw new InvalidBookingTransitionException('Only Cash on Arrival payments use cash collection.');
        }
        if (! $confirmedReceived) {
            throw new InvalidBookingTransitionException('Confirm that the cash was physically received before recording the payment.');
        }

        $booking = $payment->booking;
        if (! $booking) {
            throw new InvalidBookingTransitionException('This payment is not linked to a reservation.');
        }
        if ($booking->status === Booking::STATUS_CANCELLED) {
            throw new InvalidBookingTransitionException('This booking is cancelled. Cash cannot be recorded.');
        }
        if (! in_array($payment->status, ['pending', 'success'], true)) {
            throw new InvalidBookingTransitionException('This payment can no longer accept cash collection.');
        }

        $this->assertExternalReferenceUnique($reference);

        $siblings = $payment->groupPayments()->filter(fn (Payment $p) => $p->booking && $p->booking->status !== Booking::STATUS_CANCELLED && $p->isCashStyle())->values();
        if ($siblings->isNotEmpty()) {
            $allPayments = collect([$payment])->concat($siblings);
            $groupRemaining = 0.0;
            foreach ($allPayments as $gp) {
                $gTotal = round((float) (($gp->metadata['stay_total'] ?? null) ?: $gp->booking->total_amount), 2);
                $groupRemaining += max(0.0, round($gTotal - $gp->amountCollected(), 2));
            }
            $groupRemaining = round($groupRemaining, 2);
            $amount = round($amount, 2);

            if ($groupRemaining <= 0) {
                throw new InvalidBookingTransitionException('This booking is already fully paid.');
            }
            if ($amount <= 0 || $amount > $groupRemaining + 0.01) {
                throw new InvalidBookingTransitionException(
                    'Enter an amount more than ₱0 and no more than the ₱'.number_format($groupRemaining, 2).' remaining balance.'
                );
            }

            $leftToApply = $amount;
            foreach ($allPayments as $gp) {
                if ($leftToApply <= 0.009) {
                    break;
                }
                $gTotal = round((float) (($gp->metadata['stay_total'] ?? null) ?: $gp->booking->total_amount), 2);
                $gRem = max(0.0, round($gTotal - $gp->amountCollected(), 2));
                if ($gRem <= 0.009) {
                    continue;
                }
                $share = round(min($leftToApply, $gRem), 2);
                $this->collectSingleCashPayment($gp, $share, $reference, $remarks, $by);
                $leftToApply = round($leftToApply - $share, 2);
            }

            return $payment->fresh(['booking']);
        }

        $stayTotal = round((float) (($payment->metadata['stay_total'] ?? null) ?: $booking->total_amount), 2);
        $already = $payment->amountCollected();
        $remaining = max(0.0, round($stayTotal - $already, 2));
        $amount = round($amount, 2);

        if ($remaining <= 0) {
            throw new InvalidBookingTransitionException('This booking is already fully paid.');
        }
        if ($amount <= 0 || $amount > $remaining) {
            throw new InvalidBookingTransitionException(
                'Enter an amount more than ₱0 and no more than the ₱'.number_format($remaining, 2).' remaining balance.'
            );
        }

        return $this->collectSingleCashPayment($payment, $amount, $reference, $remarks, $by);
    }

    private function collectSingleCashPayment(
        Payment $payment,
        float $amount,
        ?string $reference = null,
        ?string $remarks = null,
        ?User $by = null
    ): Payment {
        $booking = $payment->booking;
        $stayTotal = round((float) (($payment->metadata['stay_total'] ?? null) ?: $booking->total_amount), 2);
        $already = $payment->amountCollected();
        $amount = round($amount, 2);

        DB::transaction(function () use ($payment, $booking, $amount, $reference, $remarks, $by, $stayTotal, $already) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            $meta = $payment->metadata ?? [];
            if (! array_key_exists('initial_amount', $meta)) {
                $meta['initial_amount'] = $already > 0 ? $already : 0.0;
            }
            $collected = round($already + $amount, 2);
            $meta['cash_collections'] = array_merge($meta['cash_collections'] ?? [], [[
                'amount' => $amount,
                'reference' => $reference ?: null,
                'remarks' => $remarks ?: null,
                'by' => $by?->name,
                'by_id' => $by?->id,
                'at' => now()->toIso8601String(),
            ]]);
            $meta['amount_collected'] = $collected;
            $meta['paid_amount'] = $collected;
            $meta['cash_collected_at'] = now()->toIso8601String();
            $meta['stay_total'] = $stayTotal;
            $meta['balance'] = max(0.0, round($stayTotal - $collected, 2));
            if ($collected < $stayTotal) {
                $meta['payment_plan'] = $meta['payment_plan'] ?? 'partial';
            }

            $txn = $payment->transaction_id ?: ($reference ?: $this->transactionId('cash', true));

            $payment->update([
                'status' => 'success',
                'amount' => $collected,
                'transaction_id' => $txn,
                'paid_at' => $payment->paid_at ?? now(),
                'metadata' => $meta,
            ]);

            AuditLog::log('cash_payment_received', $payment, ['amount_collected' => $already], [
                'amount_received' => $amount,
                'amount_collected' => $collected,
                'remaining_balance' => $meta['balance'],
                'reference' => $reference,
                'by' => $by?->name,
            ]);

            if ($booking->isSpecialResort() && $booking->admin_approval_status !== 'approved') {
                return;
            }

            if ($booking->status === Booking::STATUS_PENDING) {
                $this->changeStatus($booking, Booking::STATUS_PAID, ['audit_action' => 'booking_marked_paid_after_cash_collection']);
            }
        });

        $fresh = $payment->fresh(['booking']);
        if ($fresh->booking?->user_id) {
            NotificationModel::notifyUser(
                $fresh->booking->user_id,
                'payment',
                'Cash payment recorded',
                'The resort recorded ₱'.number_format($amount, 2).' cash for booking '.$fresh->booking->reference_no.'.'
                    .(($fresh->metadata['balance'] ?? 0) > 0
                        ? ' ₱'.number_format((float) $fresh->metadata['balance'], 2).' is still owed.'
                        : ' The stay is fully paid.'),
                ['booking_id' => $fresh->booking_id, 'payment_id' => $fresh->id]
            );
        }
        if ($fresh->booking) {
            app(SupabaseSyncService::class)->pushBooking($fresh->booking);
        }

        $this->syncExtensionAfterPayment($fresh);
        $this->syncScheduleRequestAfterPayment($fresh);
        $this->recordCashInflowIncremental($fresh, $amount, 'Cash on arrival collected', 'booking_payment');

        return $fresh;
    }

    /**
     * Decline a payment. A booking that was still waiting on this payment is cancelled
     * so the room or cottage is released; a booking that is already paid or checked in is left alone.
     */
    /**
     * With $askAgain, a wrong e-wallet or bank receipt is sent back to the guest and the booking stays
     * pending so they can submit the correct reference and receipt. Otherwise a pending booking is cancelled.
     */
    public function rejectPayment(Payment $payment, bool $askAgain = false, ?string $reason = null): Payment
    {
        $isChangeDeposit = ! empty(($payment->metadata ?? [])['booking_change_quote_id']);
        $askAgain = $askAgain
            && PaymentMethod::needsProof($payment->gateway)
            && ($isChangeDeposit || $payment->booking?->status === Booking::STATUS_PENDING);

        DB::transaction(function () use ($payment, $askAgain, $reason, $isChangeDeposit) {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $meta = $payment->metadata ?? [];
            $collected = $payment->amountCollected();
            if ($collected > 0) {
                $meta['amount_collected'] = $collected;
            }
            if ($askAgain || $isChangeDeposit) {
                $meta['proof_status'] = 'rejected';
                $meta['proof_rejected_reason'] = $reason ?: null;
                $meta['proof_rejected_at'] = now()->toIso8601String();
            }
            $payment->update(['status' => 'failed', 'metadata' => $meta]);
            AuditLog::log('payment_rejected', $payment);

            if ($isChangeDeposit) {
                $quote = \App\Models\BookingChangeQuote::where('deposit_payment_id', $payment->id)->lockForUpdate()->first();
                if ($quote) {
                    $quote->update([
                        'result' => array_replace($quote->result ?? [], [
                            'status' => 'payment_declined',
                            'payment_id' => $payment->id,
                            'message' => 'The modification deposit payment was declined'.($reason ? " ({$reason})" : '').'. Your original reservation remains active.',
                        ]),
                    ]);
                }

                return;
            }

            $booking = $payment->booking;
            if (! $askAgain && $booking && $booking->status === Booking::STATUS_PENDING) {
                $this->cancel($booking, 'Payment declined by the resort.', 'booking_cancelled_payment_declined');
            }
        });

        if (! $askAgain && ! $isChangeDeposit) {
            foreach ($payment->groupPayments() as $other) {
                if ($other->status === 'pending' && $other->booking?->status === Booking::STATUS_PENDING) {
                    $this->rejectPayment($other, false, $reason);
                }
            }
        }

        $fresh = $payment->fresh(['booking.accommodationUnit', 'booking.user']);
        if ($fresh->booking) {
            app(SupabaseSyncService::class)->pushBooking($fresh->booking);
            if ($fresh->booking->status === Booking::STATUS_PAID) {
                $this->notifyGuestOfStatus($fresh->booking);
            }
        }

        return $fresh;
    }

    /**
     * Record money returned to the guest. Only for a declined payment the guest actually sent,
     * or a payment on a cancelled booking. The resort sends the money itself (GCash, cash);
     * this keeps the books and the guest in step.
     *
     * @throws InvalidBookingTransitionException
     */
    public function refundPayment(Payment $payment, float $amount, ?string $reference, ?string $note, ?User $by = null, ?string $proofPath = null): Payment
    {
        $amount = round($amount, 2);
        app(RefundEligibilityService::class)->assertCanRefund($payment, $amount, $by);

        $siblings = $payment->groupPayments();

        DB::transaction(function () use ($payment, $siblings, $amount, $reference, $note, $by, $proofPath) {
            $lead = Payment::whereKey($payment->id)->lockForUpdate()->first();
            app(RefundEligibilityService::class)->assertCanRefund($lead, $amount, $by);
            if (filled($reference) && ! app(\App\Services\Finance\RefundPayoutReference::class)->claim($lead->gateway, $reference)) {
                throw new InvalidBookingTransitionException('This payout reference has already been recorded.');
            }

            $allPayments = $siblings->isNotEmpty()
                ? collect([$lead])->concat(Payment::whereIn('id', $siblings->pluck('id')->all())->lockForUpdate()->orderBy('id')->get())
                : collect([$lead]);

            $groupRefundable = round($allPayments->sum(fn (Payment $p) => $p->refundableBalance()), 2);
            if ($amount > $groupRefundable + 0.01) {
                throw new InvalidBookingTransitionException(
                    'The refund must be no more than the ₱'.number_format($groupRefundable, 2).' refundable balance.'
                );
            }

            // Build per-payment refund shares proportionally across refundable payments
            $eligiblePayments = $allPayments->filter(fn (Payment $p) => $p->refundableBalance() > 0.009)->values();
            $shares = [];
            $remainingToAllocate = $amount;
            $totalEligibleBase = round($eligiblePayments->sum(fn (Payment $p) => $p->refundableBalance()), 2);

            foreach ($eligiblePayments as $idx => $gp) {
                $gpRef = $gp->refundableBalance();
                if ($idx === $eligiblePayments->count() - 1) {
                    $share = round(min($gpRef, max(0.0, $remainingToAllocate)), 2);
                } else {
                    $raw = $totalEligibleBase > 0 ? round($amount * ($gpRef / $totalEligibleBase), 2) : 0.0;
                    $share = round(min($gpRef, max(0.0, $raw)), 2);
                }
                $shares[$gp->id] = $share;
                $remainingToAllocate = round($remainingToAllocate - $share, 2);
            }
            // Distribute any 1-cent remainder to any payment with headroom
            if ($remainingToAllocate > 0.009) {
                foreach ($eligiblePayments as $gp) {
                    $headroom = round($gp->refundableBalance() - ($shares[$gp->id] ?? 0.0), 2);
                    if ($headroom > 0.009 && $remainingToAllocate > 0.009) {
                        $add = round(min($headroom, $remainingToAllocate), 2);
                        $shares[$gp->id] = round(($shares[$gp->id] ?? 0.0) + $add, 2);
                        $remainingToAllocate = round($remainingToAllocate - $add, 2);
                    }
                }
            }

            foreach ($eligiblePayments as $gp) {
                $share = round((float) ($shares[$gp->id] ?? 0.0), 2);
                if ($share <= 0) {
                    continue;
                }
                $paid = $gp->amountCollected();
                $old = ['status' => $gp->status, 'amount' => (float) $gp->amount];
                $metadata = $gp->metadata ?? [];
                $metadata['paid_amount'] = $paid;
                $metadata['amount_collected'] = $paid;
                $metadata['payment_status_before_refund'] = $gp->status;
                $metadata['refund_amount'] = $share;
                $metadata['refund_percent'] = $paid > 0 ? (int) round($share / $paid * 100) : 0;
                $metadata['kept_amount'] = round($paid - $share, 2);
                $metadata['refund_rule'] = $metadata['refund_rule'] ?? ($gp->status === 'failed' ? 'declined' : 'manual');
                $metadata['refunded_at'] = now()->toIso8601String();
                if ($proofPath) {
                    $metadata['refund_proof_path'] = $proofPath;
                }
                $metadata['refund_sent'] = [
                    'amount' => $share,
                    'reference' => $reference ?: null,
                    'note' => $note ?: null,
                    'proof_path' => $proofPath ?: ($metadata['refund_proof_path'] ?? null),
                    'by' => $by?->name,
                    'by_id' => $by?->id,
                    'at' => now()->toIso8601String(),
                ];

                if ($gp->status === 'failed') {
                    $changes = ['status' => 'refunded', 'amount' => $share];
                } elseif ($share >= $paid - 0.009) {
                    $changes = ['status' => 'refunded', 'amount' => $paid];
                } else {
                    $changes = ['status' => 'success', 'amount' => round($paid - $share, 2)];
                }

                $gp->update($changes + ['metadata' => $metadata]);
                AuditLog::log('payment_refunded', $gp, $old, $changes + ['refund' => $share, 'reference' => $reference]);
            }

            // QA-23: Ensure direct refunds recorded from /payments/{id} are also reflected in refund_requests
            // so /refunds and /reports stay reconciled without duplicating an existing completed RefundRequest.
            if (RefundRequest::ready() && $lead->booking) {
                $leadBooking = $lead->booking->groupSiblings()->first() ?? $lead->booking;
                $groupIds = $leadBooking->groupSiblings()->pluck('id')->all();
                $alreadyLogged = RefundRequest::query()
                    ->whereIn('booking_id', $groupIds)
                    ->where('status', RefundRequest::STATUS_REFUNDED)
                    ->where(function ($q) use ($reference, $amount) {
                        if (filled($reference)) {
                            $q->where('payout_reference', $reference);
                        } else {
                            $q->whereBetween('refund_amount', [max(0, $amount - 0.01), $amount + 0.01])
                                ->where('refunded_at', '>=', now()->subMinutes(2));
                        }
                    })
                    ->exists();
                if (! $alreadyLogged) {
                    $groupPaid = round((float) $allPayments->sum(fn (Payment $p) => $p->amountCollected() + (float) ($p->metadata['refund_sent']['amount'] ?? 0)), 2);
                    // Avoid double counting refund_sent we just wrote: use pre-refund paid sum
                    $preRefundPaid = round((float) $allPayments->sum(fn (Payment $p) => (float) ($p->metadata['paid_amount'] ?? $p->amountCollected())), 2);
                    $paidForRecord = max($amount, $preRefundPaid > 0 ? $preRefundPaid : $groupPaid);
                    $trigger = $leadBooking->status === Booking::STATUS_CANCELLED
                        ? RefundRequest::TRIGGER_CANCELLATION
                        : RefundRequest::TRIGGER_MANUAL;
                    $channel = in_array($lead->gateway, ['gcash', 'gotyme', 'bank', 'cash', 'resort_credit'], true)
                        ? $lead->gateway
                        : 'cash';
                    RefundRequest::create([
                        'booking_id' => $leadBooking->id,
                        'payment_id' => $lead->id,
                        'user_id' => $leadBooking->user_id,
                        'customer_name' => $leadBooking->guest_name ?: ($leadBooking->user?->name ?? 'Guest'),
                        'trigger_type' => $trigger,
                        'paid_amount' => $paidForRecord,
                        'original_amount_paid' => $paidForRecord,
                        'requested_amount' => $amount,
                        'approved_amount' => $amount,
                        'policy_percent' => $paidForRecord > 0 ? (int) round(($amount / $paidForRecord) * 100) : 100,
                        'processing_fee' => 0,
                        'refund_amount' => $amount,
                        'kept_amount' => max(0.0, round($paidForRecord - $amount, 2)),
                        'refund_method' => $channel,
                        'recipient_name' => $leadBooking->guest_name ?: ($leadBooking->user?->name ?? 'Guest'),
                        'status' => RefundRequest::STATUS_REFUNDED,
                        'reason' => $note ?: 'Direct refund recorded via Payments',
                        'admin_notes' => $note ?: 'Direct refund recorded via Payments',
                        'payout_reference' => $reference ?: null,
                        'payout_proof_path' => $proofPath,
                        'processed_by' => $by?->id,
                        'requested_at' => now(),
                        'approved_at' => now(),
                        'refunded_at' => now(),
                        'completed_at' => now(),
                    ]);
                }
            }
        });

        $fresh = $payment->fresh(['booking']);
        if ($fresh->booking) {
            $fresh->booking->syncDerivedStatuses(true);
            foreach ($fresh->booking->groupSiblings() as $sib) {
                if ($sib->id !== $fresh->booking->id) {
                    $sib->syncDerivedStatuses(true);
                }
            }
            if ($fresh->booking->user_id) {
                NotificationModel::notifyUser(
                    $fresh->booking->user_id,
                    'payment',
                    'Refund Sent',
                    'The resort refunded ₱'.number_format($amount, 2)." for booking {$fresh->booking->displayReference()}"
                        .($reference ? " (Ref: {$reference})" : '')
                        .($proofPath ? '. Refund receipt is attached in My Bookings.' : '.'),
                    ['booking_id' => $fresh->booking_id, 'payment_id' => $fresh->id]
                );
            }
            app(SupabaseSyncService::class)->pushBooking($fresh->booking);
        }

        try {
            $cash = app(CashFlowService::class);
            $existing = CashFlowEntry::query()
                ->where('source_type', 'payment_refund')
                ->where('source_id', $fresh->id)
                ->first();
            if (! $existing) {
                $cash->recordOutflow([
                    'entry_date' => now()->toDateString(),
                    'category' => 'refunds',
                    'description' => 'Refund for payment #'.$fresh->id.($fresh->booking ? ' ('.$fresh->booking->displayReference().')' : ''),
                    'amount' => $amount,
                    'payment_method' => $fresh->gateway,
                    'source_type' => 'payment_refund',
                    'source_id' => $fresh->id,
                    'recorded_by' => $by?->id,
                    'notes' => $note,
                ]);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $fresh;
    }

    /**
     * Record the rest of a down payment, paid later (usually at the resort).
     * The amount is added to the payment and dated today, so revenue shows it on the day it came in.
     *
     * @throws InvalidBookingTransitionException
     */
    public function collectBalance(Payment $payment, float $amount, string $method, ?string $reference, ?User $by = null): Payment
    {
        $booking = $payment->booking;
        if (! $booking || $payment->status !== 'success') {
            throw new InvalidBookingTransitionException('Confirm the first payment before recording the balance.');
        }
        if ($booking->status === Booking::STATUS_CANCELLED) {
            throw new InvalidBookingTransitionException('This booking is cancelled. Nothing more is owed.');
        }

        $due = $booking->groupBalanceDue();
        $amount = round($amount, 2);
        if ($due <= 0) {
            throw new InvalidBookingTransitionException('This booking is already fully paid.');
        }
        if ($amount <= 0 || $amount > $due) {
            throw new InvalidBookingTransitionException('Enter an amount more than ₱0 and no more than the ₱'.number_format($due, 2).' still owed.');
        }

        $this->assertExternalReferenceUnique($reference);

        $groupSiblings = $booking->isGroupLead() ? $booking->groupSiblings() : collect([$booking]);
        $updatedBookings = [];

        DB::transaction(function () use ($payment, $amount, $method, $reference, $by, $groupSiblings, &$updatedBookings) {
            $left = $amount;
            $nowIso = now()->toIso8601String();

            foreach ($groupSiblings as $sib) {
                if ($left <= 0.004) {
                    break;
                }
                if (in_array($sib->status, [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED], true)) {
                    continue;
                }
                $sibPay = $sib->payment ? Payment::whereKey($sib->payment->id)->lockForUpdate()->first() : null;
                if (! $sibPay) {
                    continue;
                }
                $sibDue = $sib->balanceDue();
                if ($sibDue <= 0.004) {
                    continue;
                }
                $alloc = min($left, $sibDue);
                $left = round($left - $alloc, 2);

                $old = ['amount' => (float) $sibPay->amount];
                $metadata = $sibPay->metadata ?? [];
                if (! array_key_exists('initial_amount', $metadata)) {
                    $metadata['initial_amount'] = round($sibPay->amountCollected(), 2);
                }
                $metadata['balance_payments'] = array_merge($metadata['balance_payments'] ?? [], [[
                    'amount' => $alloc,
                    'method' => $method,
                    'reference' => $reference ?: null,
                    'by' => $by?->name,
                    'by_id' => $by?->id,
                    'at' => $nowIso,
                ]]);
                $metadata['balance'] = max(0, round($sibDue - $alloc, 2));
                $newAmount = round((float) $sibPay->amount + $alloc, 2);
                $metadata['amount_collected'] = round($sibPay->amountCollected() + $alloc, 2);
                $metadata['paid_amount'] = $metadata['amount_collected'];
                if (PaymentMethod::isCash($method) || $sibPay->isCashStyle()) {
                    $metadata['cash_collections'] = array_merge($metadata['cash_collections'] ?? [], [[
                        'amount' => $alloc,
                        'reference' => $reference ?: null,
                        'remarks' => 'Balance payment',
                        'by' => $by?->name,
                        'by_id' => $by?->id,
                        'at' => $nowIso,
                    ]]);
                    $metadata['cash_collected_at'] = $nowIso;
                }

                $sibPay->update(['amount' => $newAmount, 'metadata' => $metadata]);
                AuditLog::log('payment_balance_collected', $sibPay, $old, [
                    'amount' => $newAmount,
                    'collected' => $alloc,
                    'amount_collected' => $metadata['amount_collected'],
                    'method' => $method,
                    'reference' => $reference,
                ]);
                $updatedBookings[] = $sib->id;
            }
        });

        $fresh = $payment->fresh(['booking']);
        foreach (Booking::whereIn('id', $updatedBookings)->get() as $ub) {
            $ub->syncDerivedStatuses(true);
            app(SupabaseSyncService::class)->pushBooking($ub);
        }
        $this->recordCashInflowIncremental($fresh, $amount, 'Balance payment collected', 'balance_payment');
        \App\Support\Realtime::bumpBookings();
        \App\Support\Realtime::bumpPayments();

        return $fresh;
    }


    /**
     * Unified payment recording for Admin/Staff. Automatically transitions booking.payment_status
     * directly to 'partially_paid' (when paid in part/half) or 'fully_paid' (when paid in full).
     */
    public function recordPayment(Booking $booking, float $amount, string $method, ?string $reference = null, ?User $by = null): Payment
    {
        if (in_array($booking->status, [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED], true)) {
            throw new InvalidBookingTransitionException('This booking is cancelled. Payment cannot be recorded.');
        }
        if ($booking->needsDiscountApproval()) {
            throw new InvalidBookingTransitionException('Approve or reject the Senior/PWD/Discount ID verification first before accepting payment for this booking.');
        }

        $total = round((float) $booking->total_amount, 2);
        $already = round((float) $booking->amountReceived(), 2);
        $remaining = max(0.0, round($total - $already, 2));
        $amount = round($amount, 2);

        if ($remaining <= 0) {
            throw new InvalidBookingTransitionException('This booking is already fully paid.');
        }
        if ($amount <= 0 || $amount > $remaining) {
            throw new InvalidBookingTransitionException('Enter an amount more than ₱0 and no more than the ₱' . number_format($remaining, 2) . ' remaining balance.');
        }

        $this->assertExternalReferenceUnique($reference);

        $payment = null;
        DB::transaction(function () use ($booking, $amount, $method, $reference, $by, $total, $already, &$payment) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->first();
            $pay = $booking->payment()->lockForUpdate()->first();

            $newCollected = round($already + $amount, 2);
            $newBalance = max(0.0, round($total - $newCollected, 2));
            $isFull = $newBalance <= 0.005;

            if (! $pay) {
                $pay = Payment::create([
                    'booking_id'          => $booking->id,
                    'amount'              => $total,
                    'gateway'             => $method,
                    'payment_channel'     => $method,
                    'is_cash_on_arrival'  => PaymentMethod::isCash($method),
                    'status'              => 'success',
                    'transaction_id'      => $reference ?: null,
                    'paid_at'             => now(),
                    'metadata'            => [
                        'stay_total'       => $total,
                        'amount_collected' => $newCollected,
                        'paid_amount'      => $newCollected,
                        'balance'          => $newBalance,
                        'payment_plan'     => $isFull ? 'full' : 'down',
                        'balance_payments' => [[
                            'amount'    => $amount,
                            'method'    => $method,
                            'reference' => $reference ?: null,
                            'by'        => $by?->name,
                            'by_id'     => $by?->id,
                            'at'        => now()->toIso8601String(),
                        ]],
                    ],
                ]);
            } else {
                $meta = is_array($pay->metadata) ? $pay->metadata : [];
                if (! array_key_exists('initial_amount', $meta)) {
                    $meta['initial_amount'] = round($pay->amountCollected(), 2);
                }
                $meta['stay_total'] = $total;
                $meta['amount_collected'] = $newCollected;
                $meta['paid_amount'] = $newCollected;
                $meta['balance'] = $newBalance;
                $meta['payment_plan'] = $isFull ? 'full' : 'down';
                $meta['balance_payments'] = array_merge($meta['balance_payments'] ?? [], [[
                    'amount'    => $amount,
                    'method'    => $method,
                    'reference' => $reference ?: null,
                    'by'        => $by?->name,
                    'by_id'     => $by?->id,
                    'at'        => now()->toIso8601String(),
                ]]);
                if (PaymentMethod::isCash($method) || $pay->isCashStyle()) {
                    $meta['cash_collected_at'] = now()->toIso8601String();
                }

                $pay->update([
                    'status'         => 'success',
                    'amount'         => max((float) $pay->amount, $newCollected),
                    'paid_at'        => $pay->paid_at ?? now(),
                    'transaction_id' => $pay->transaction_id ?: ($reference ?: null),
                    'metadata'       => $meta,
                ]);
            }

            if ($booking->status === Booking::STATUS_PENDING && (! $booking->isSpecialResort() || $booking->admin_approval_status === 'approved')) {
                $booking->update(['status' => Booking::STATUS_PAID]);
                app(ExpirationService::class)->convertHoldForBooking($booking);
            }

            $booking->setRelation('payment', $pay);
            $booking->syncDerivedStatuses(true);

            AuditLog::log('payment_recorded', $pay, null, [
                'booking_id'       => $booking->id,
                'recorded_amount'  => $amount,
                'amount_collected' => $newCollected,
                'balance_due'      => $newBalance,
                'payment_status'   => $booking->payment_status,
                'method'           => $method,
                'reference'        => $reference,
            ]);

            $payment = $pay;
        });

        $fresh = $payment->fresh(['booking.accommodationUnit', 'booking.user']);
        if ($fresh->booking) {
            $fresh->booking->syncDerivedStatuses(true);
            $this->recordCashInflowIncremental($fresh, $amount, 'Payment recorded', 'booking_payment');
            app(SupabaseSyncService::class)->pushBooking($fresh->booking);
            broadcast(new BookingUpdated($fresh->booking));

            if ($fresh->booking->user_id) {
                $payLabel = $fresh->booking->paymentStatusLabel();
                $left = $fresh->booking->balanceDue();
                NotificationModel::notifyUser(
                    $fresh->booking->user_id,
                    'payment',
                    "Payment Recorded — {$payLabel}",
                    "₱" . number_format($amount, 2) . " was recorded for booking {$fresh->booking->reference_no}. Payment status is now {$payLabel}."
                        . ($left > 0 ? ' Remaining balance: ₱' . number_format($left, 2) . '.' : ''),
                    ['booking_id' => $fresh->booking_id, 'payment_id' => $fresh->id]
                );
            }
        }

        \App\Support\Realtime::bumpBookings();
        \App\Support\Realtime::bumpPayments();

        return $fresh;
    }

    /**
     * QA-08: Reject duplicate external payment references across all non-failed payments
     * (including initial transaction_id, guest_reference, balance_payments, and cash_collections).
     *
     * @throws InvalidBookingTransitionException
     */
    public function assertExternalReferenceUnique(?string $reference, ?int $excludePendingPaymentId = null): void
    {
        $clean = trim((string) $reference);
        if ($clean === '') {
            return;
        }
        $normalized = mb_strtolower($clean);

        $candidates = Payment::query()
            ->whereIn('status', ['pending', 'success', 'refunded'])
            ->where(function ($q) use ($clean) {
                $q->whereRaw('LOWER(TRIM(COALESCE(transaction_id, ""))) = ?', [mb_strtolower($clean)])
                    ->orWhere('metadata', 'like', '%'.$clean.'%');
            })
            ->get(['id', 'booking_id', 'status', 'transaction_id', 'metadata']);

        foreach ($candidates as $cand) {
            if ($excludePendingPaymentId !== null && (int) $cand->id === $excludePendingPaymentId && $cand->status === 'pending') {
                continue;
            }
            $usedRefs = [];
            if (! empty($cand->transaction_id)) {
                $usedRefs[] = mb_strtolower(trim((string) $cand->transaction_id));
            }
            $meta = is_array($cand->metadata) ? $cand->metadata : [];
            if (! empty($meta['guest_reference'])) {
                $usedRefs[] = mb_strtolower(trim((string) $meta['guest_reference']));
            }
            foreach ((array) ($meta['balance_payments'] ?? []) as $bp) {
                if (is_array($bp) && ! empty($bp['reference'])) {
                    $usedRefs[] = mb_strtolower(trim((string) $bp['reference']));
                }
            }
            foreach ((array) ($meta['cash_collections'] ?? []) as $cc) {
                if (is_array($cc) && ! empty($cc['reference'])) {
                    $usedRefs[] = mb_strtolower(trim((string) $cc['reference']));
                }
            }

            if (in_array($normalized, $usedRefs, true)) {
                throw new InvalidBookingTransitionException(
                    "Payment reference {$clean} has already been recorded on another payment. Enter a distinct transaction reference."
                );
            }
        }
    }

    /**
     * Approve or reject a guest's Senior Citizen / PWD / Student / Discount ID verification
     * before accepting the booking or recording payment.
     */
    public function verifyDiscount(Booking $booking, string $decision, ?string $note = null, ?User $by = null): Booking
    {
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw new InvalidBookingTransitionException('Invalid discount verification decision.');
        }

        DB::transaction(function () use ($booking, $decision, $note, $by) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->first();
            $auditTrail = app(\App\Services\Pricing\FinancialAuditTrail::class);
            $auditTrail->ensureOriginalSnapshot($booking);
            $booking->refresh();
            $beforeFinancials = app(\App\Services\Pricing\BookingFinancials::class)->forBooking($booking)['financials'];
            if ($decision === 'approved') {
                $appliedAmount = round((float) ($booking->discount_amount ?? 0), 2);
                $newTotal = round((float) $booking->total_amount, 2);

                // If discount was held pending ID approval (discount_amount == 0), calculate & apply it now.
                if ($appliedAmount <= 0 && $booking->discount_id) {
                    $discountModel = Discount::find($booking->discount_id);
                    if ($discountModel) {
                        $pricing = app(DiscountClaimPricing::class);
                        $booking->loadMissing(['accommodationUnit', 'activities']);
                        [$accommCentavos, $actCentavos] = $pricing->chargeBases($booking);
                        $grossCentavos = $accommCentavos + $actCentavos;
                        $unitType = $booking->accommodationUnit?->unit_type;

                        $eligibleCentavos = $booking->isSpecialResort()
                            ? $grossCentavos
                            : match ($discountModel->applies_to) {
                                'room'     => $unitType === 'room' ? $accommCentavos : 0,
                                'cottage'  => $unitType === 'cottage' ? $accommCentavos : 0,
                                'activity' => $actCentavos,
                                default    => $grossCentavos,
                            };

                        // Never multiply statutory discounts or VAT exemptions by guest count.
                        $guests = max(1, (int) ($booking->guests_count ?? 1));
                        $cottageProp = $unitType === 'cottage' && (bool) ($discountModel->cottage_proportional ?? true);
                        $useSingleGuestShare = $cottageProp || $discountModel->effectiveScope() === Discount::SCOPE_PER_ELIGIBLE_GUEST_SHARE;
                        $qualifyingCentavos = $useSingleGuestShare && $guests > 1
                            ? \Brick\Math\BigDecimal::of($eligibleCentavos)->dividedBy($guests, 0, \Brick\Math\RoundingMode::HalfUp)->toInt()
                            : $eligibleCentavos;

                        $benefit = $pricing->computeClaimBenefit($booking, $discountModel, $qualifyingCentavos);
                        $appliedCentavos = min($grossCentavos, $benefit['statutory_discount_centavos']);
                        $appliedAmount = $appliedCentavos / 100;

                        if ($appliedCentavos > 0 || $benefit['tax_exemption_centavos'] > 0 || $benefit['vat_waived_centavos'] > 0) {
                            $historicFeesCentavos = (int) ($booking->policy_snapshot['reschedule_fee_centavos'] ?? 0)
                                + (int) ($booking->policy_snapshot['modification_fee_centavos'] ?? 0);
                            $recalc = $pricing->computeNetAndTax(
                                $booking,
                                $grossCentavos,
                                $appliedCentavos,
                                $benefit['is_vat_exempt'] ? $appliedCentavos : 0,
                                $benefit['tax_exemption_centavos'],
                                $benefit['exempt_qualifying_centavos'],
                                $benefit['vat_exempt_sales_centavos']
                            );
                            $newTotal = ($recalc['total_centavos'] + $historicFeesCentavos) / 100;
                            $newTaxable = $recalc['taxable_centavos'] / 100;
                            $newTax = $recalc['tax_centavos'] / 100;

                            $snapshot = array_replace($booking->policy_snapshot ?? [], [
                                'statutory_discount_centavos' => $discountModel->isStatutoryGuestDiscount() || $discountModel->requires_id ? $appliedCentavos : 0,
                                'tax_exemption_centavos' => $benefit['tax_exemption_centavos'],
                                'vat_waived_centavos' => $benefit['vat_waived_centavos'],
                                'exempt_qualifying_centavos' => $benefit['exempt_qualifying_centavos'],
                                'vat_exempt_sales_centavos' => $recalc['exempt_sales_centavos'],
                            ]);

                            $priceBreakdown = is_array($booking->price_breakdown) ? $booking->price_breakdown : null;
                            if ($priceBreakdown !== null) {
                                $priceBreakdown['discount_amount'] = $appliedAmount;
                                $priceBreakdown['taxable_amount'] = $newTaxable;
                                $priceBreakdown['tax_amount'] = $newTax;
                                $priceBreakdown['grand_total'] = $newTotal;
                                if (isset($priceBreakdown['tax']) && is_array($priceBreakdown['tax'])) {
                                    $priceBreakdown['tax']['vatable_sales'] = $newTaxable;
                                    $priceBreakdown['tax']['exempt_sales'] = $recalc['exempt_sales_centavos'] / 100;
                                    $priceBreakdown['tax']['tax_exemption_amount'] = $benefit['tax_exemption_centavos'] / 100;
                                    $priceBreakdown['tax']['vat_waived_amount'] = $benefit['vat_waived_centavos'] / 100;
                                }
                            }

                            $booking->update([
                                'discount_verification_status' => 'approved',
                                'discount_amount'              => $appliedAmount,
                                'total_amount'                 => $newTotal,
                                'taxable_amount'               => $newTaxable,
                                'tax_amount'                   => $newTax,
                                'policy_snapshot'              => $snapshot,
                                'price_breakdown'              => $priceBreakdown,
                            ]);

                            $afterFinancials = app(\App\Services\Pricing\BookingFinancials::class)->forBooking($booking->fresh())['financials'];
                            $auditTrail->recordAdjustment(
                                $booking->fresh(),
                                'discount_verification',
                                'Discount approved: '.($booking->discount_label ?: $discountModel->name),
                                $beforeFinancials,
                                $afterFinancials,
                                ['reason' => $note, 'actor_id' => $by?->id, 'actor_name' => $by?->name]
                            );

                            if ($booking->payment) {
                                $pay = $booking->payment;
                                $meta = is_array($pay->metadata) ? $pay->metadata : [];
                                $collected = round((float) $pay->amountCollected(), 2);
                                $meta['stay_total'] = $newTotal;
                                $meta['balance'] = max(0.0, round($newTotal - $collected, 2));
                                $meta['discount_approved_amount'] = $appliedAmount;
                                $meta['tax_exemption_amount'] = $benefit['tax_exemption_centavos'] / 100;
                                $meta['vat_waived_amount'] = $benefit['vat_waived_centavos'] / 100;

                                $payChanges = ['metadata' => $meta];
                                if ($pay->status === 'pending' && $collected <= 0) {
                                    $plan = (string) ($meta['payment_plan'] ?? 'full');
                                    $downPct = (int) ($meta['down_payment_percent'] ?? BookingRules::downPaymentPercent());
                                    $newDue = ($plan === 'down' && $downPct > 0 && $downPct < 100)
                                        ? BookingRules::downPaymentDue($newTotal, $downPct)
                                        : $newTotal;
                                    $payChanges['amount'] = $newDue;
                                    $meta['balance'] = max(0.0, round($newTotal - $newDue, 2));
                                    $payChanges['metadata'] = $meta;
                                } elseif ($collected > $newTotal + 0.005) {
                                    $meta['refund_amount'] = round($collected - $newTotal, 2);
                                    $meta['refund_rule'] = 'discount_adjustment';
                                    $payChanges['metadata'] = $meta;
                                }
                                $pay->update($payChanges);
                            }
                        } else {
                            $booking->update(['discount_verification_status' => 'approved']);
                        }
                    } else {
                        $booking->update(['discount_verification_status' => 'approved']);
                    }
                } else {
                    $booking->update(['discount_verification_status' => 'approved']);
                }

                AuditLog::log('discount_id_approved', $booking, null, [
                    'discount_label'  => $booking->discount_label,
                    'discount_amount' => $appliedAmount,
                    'new_total'       => $newTotal,
                    'by'              => $by?->name,
                    'note'            => $note,
                ]);
            } else {
                // Rejecting discount ID removes the discount and any VAT exemption, restoring original total & VAT
                $pricing = app(DiscountClaimPricing::class);
                $booking->loadMissing(['accommodationUnit', 'activities']);
                [$accommCentavos, $actCentavos] = $pricing->chargeBases($booking);
                $grossCentavos = $accommCentavos + $actCentavos;
                $historicFeesCentavos = (int) ($booking->policy_snapshot['reschedule_fee_centavos'] ?? 0)
                    + (int) ($booking->policy_snapshot['modification_fee_centavos'] ?? 0);
                $discountRemoved = round((float) ($booking->discount_amount ?? 0), 2);
                $recalc = $pricing->computeNetAndTax($booking, $grossCentavos, 0, 0, 0, 0, 0);
                $newTotal = ($recalc['total_centavos'] + $historicFeesCentavos) / 100;
                $newTaxable = $recalc['taxable_centavos'] / 100;
                $newTax = $recalc['tax_centavos'] / 100;

                $snapshot = array_replace($booking->policy_snapshot ?? [], [
                    'statutory_discount_centavos' => 0,
                    'tax_exemption_centavos' => 0,
                    'vat_waived_centavos' => 0,
                    'exempt_qualifying_centavos' => 0,
                    'vat_exempt_sales_centavos' => 0,
                ]);
                $priceBreakdown = is_array($booking->price_breakdown) ? $booking->price_breakdown : null;
                if ($priceBreakdown !== null) {
                    $priceBreakdown['discount_amount'] = 0.0;
                    $priceBreakdown['taxable_amount'] = $newTaxable;
                    $priceBreakdown['tax_amount'] = $newTax;
                    $priceBreakdown['grand_total'] = $newTotal;
                    if (isset($priceBreakdown['tax']) && is_array($priceBreakdown['tax'])) {
                        $priceBreakdown['tax']['vatable_sales'] = $newTaxable;
                        $priceBreakdown['tax']['exempt_sales'] = 0.0;
                        $priceBreakdown['tax']['tax_exemption_amount'] = 0.0;
                        $priceBreakdown['tax']['vat_waived_amount'] = 0.0;
                    }
                }

                $booking->update([
                    'discount_verification_status' => 'rejected',
                    'discount_amount'              => 0,
                    'total_amount'                 => $newTotal,
                    'taxable_amount'               => $newTaxable,
                    'tax_amount'                   => $newTax,
                    'policy_snapshot'              => $snapshot,
                    'price_breakdown'              => $priceBreakdown,
                ]);
                if ($booking->payment) {
                    $meta = is_array($booking->payment->metadata) ? $booking->payment->metadata : [];
                    $meta['stay_total'] = $newTotal;
                    $collected = round((float) $booking->payment->amountCollected(), 2);
                    $basis = $collected > 0 ? $collected : round((float) $booking->payment->amount, 2);
                    $meta['balance'] = max(0.0, round($newTotal - $basis, 2));
                    $meta['discount_rejected_note'] = $note;
                    $meta['tax_exemption_amount'] = 0.0;
                    $meta['vat_waived_amount'] = 0.0;
                    $booking->payment->update(['metadata' => $meta]);
                }
                AuditLog::log('discount_id_rejected', $booking, null, [
                    'discount_label'   => $booking->discount_label,
                    'discount_removed' => $discountRemoved,
                    'new_total'        => $newTotal,
                    'by'               => $by?->name,
                    'note'             => $note,
                ]);
            }
            $booking->syncDerivedStatuses(true);
        });

        $fresh = $booking->fresh(['payment', 'user']);
        if ($fresh->user_id) {
            $title = $decision === 'approved' ? 'Discount ID Approved' : 'Discount ID Rejected';
            $msg = $decision === 'approved'
                ? "Your {$fresh->discount_label} ID verification for booking {$fresh->reference_no} has been approved."
                    . ((float) $fresh->discount_amount > 0
                        ? ' Discount of ₱' . number_format((float) $fresh->discount_amount, 2) . ' has been applied. Updated total: ₱' . number_format((float) $fresh->total_amount, 2) . '.'
                        : '')
                : "Your {$fresh->discount_label} ID verification for booking {$fresh->reference_no} was rejected"
                    . ($note ? " ({$note})" : '')
                    . '. The booking total was adjusted to ₱' . number_format((float) $fresh->total_amount, 2) . '.';
            NotificationModel::notifyUser($fresh->user_id, 'booking', $title, $msg, ['booking_id' => $fresh->id]);
        }

        \App\Support\Realtime::bumpBookings();

        return $fresh;
    }

    /**
     * Admin / staff verifies a single per-guest discount claim (e.g., Grandma Senior ID or Student ID)
     * and recalculates the booking's total approved discount, VAT, and remaining payment balance.
     */
    public function verifyDiscountClaim(BookingDiscountClaim $claim, string $decision, ?string $note = null, ?User $by = null, ?int $qualifyingAmount = null): Booking
    {
        if (! in_array($decision, [BookingDiscountClaim::STATUS_APPROVED, BookingDiscountClaim::STATUS_REJECTED], true)) {
            throw new InvalidBookingTransitionException('Discount claim decision must be approved or rejected.');
        }

        $booking = $claim->booking()->firstOrFail();

        DB::transaction(function () use ($claim, $booking, $decision, $note, $by, $qualifyingAmount) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $claim = BookingDiscountClaim::query()->lockForUpdate()->findOrFail($claim->id);
            if (! $booking->isActive() || $booking->cancellationRequest()?->status === \App\Models\CancellationRequest::PENDING) {
                throw new InvalidBookingTransitionException('This reservation is unavailable for discount review.');
            }
            $auditTrail = app(\App\Services\Pricing\FinancialAuditTrail::class);
            $auditTrail->ensureOriginalSnapshot($booking);
            $beforeFin = $booking->financialSummary(true)['financials'];

            $basis = $decision === BookingDiscountClaim::STATUS_APPROVED
                ? app(DiscountClaimPricing::class)->basis($booking, $claim, $qualifyingAmount, $note)
                : null;
            $priorHistory = is_array($claim->verification_basis['approval_history'] ?? null)
                ? $claim->verification_basis['approval_history']
                : [];
            if ($basis !== null && $priorHistory !== []) {
                $basis['approval_history'] = $priorHistory;
            }
            $claim->update([
                'verification_basis' => $basis,
                'status'           => $decision,
                'verified_by'      => $by?->id,
                'verified_at'      => now(),
                'rejection_reason' => $decision === BookingDiscountClaim::STATUS_REJECTED ? ($note ?: 'ID could not be verified.') : null,
            ]);

            $this->recalculateBookingFromClaims($booking);

            $freshClaim = $claim->fresh();
            $freshBooking = $booking->fresh();
            $taxExCents = (int) ($freshBooking->policy_snapshot['tax_exemption_centavos'] ?? 0);
            $updatedBasis = $auditTrail->appendClaimHistory(
                $freshClaim,
                $decision === BookingDiscountClaim::STATUS_APPROVED ? 'approved' : 'rejected',
                $freshClaim->verification_basis,
                BookingFinancials::centavos($freshClaim->computed_amount),
                $taxExCents,
                $by?->id,
                $decision,
                $freshBooking->id
            );
            $freshClaim->update(['verification_basis' => $updatedBasis]);

            $afterFin = $freshBooking->financialSummary(true)['financials'];
            if ($afterFin['booking_total_centavos'] !== $beforeFin['booking_total_centavos']
                || $afterFin['tax_exemption_centavos'] !== $beforeFin['tax_exemption_centavos']
                || $afterFin['statutory_discount_centavos'] !== $beforeFin['statutory_discount_centavos']) {
                $auditTrail->recordAdjustment(
                    $freshBooking,
                    'discount_verification',
                    ($decision === BookingDiscountClaim::STATUS_APPROVED ? 'Approved ' : 'Declined ').$freshClaim->discount_name,
                    $beforeFin,
                    $afterFin,
                    ['reason' => $note, 'actor' => $by]
                );
            }

            AuditLog::log(
                $decision === BookingDiscountClaim::STATUS_APPROVED ? 'discount_claim_approved' : 'discount_claim_rejected',
                $booking,
                null,
                [
                    'claim_id'        => $claim->id,
                    'discount_name'   => $claim->discount_name,
                    'holder_name'     => $claim->holder_name,
                    'verification_basis' => $freshClaim->verification_basis,
                    'computed_amount' => (float) $freshClaim->computed_amount,
                    'booking_total'   => (float) $freshBooking->total_amount,
                    'by'              => $by?->name,
                    'note'            => $note,
                ]
            );
        });

        $fresh = $booking->fresh(['payment', 'user', 'discountClaims']);
        $freshClaim = $claim->fresh();
        if ($fresh->user_id) {
            $title = $decision === BookingDiscountClaim::STATUS_APPROVED
                ? "{$freshClaim->discount_name} ID Approved"
                : "{$freshClaim->discount_name} ID Rejected";
            $msg = $decision === BookingDiscountClaim::STATUS_APPROVED
                ? "{$freshClaim->discount_name} ID for {$freshClaim->holder_name} on booking {$fresh->reference_no} was approved (-₱"
                    . number_format((float) $freshClaim->computed_amount, 2)
                    . '). Updated booking total: ₱' . number_format((float) $fresh->total_amount, 2) . '.'
                : "{$freshClaim->discount_name} ID for {$freshClaim->holder_name} on booking {$fresh->reference_no} was rejected"
                    . ($note ? " ({$note})" : '')
                    . '. Booking total: ₱' . number_format((float) $fresh->total_amount, 2) . '.';
            NotificationModel::notifyUser($fresh->user_id, 'booking', $title, $msg, ['booking_id' => $fresh->id]);
        }

        \App\Support\Realtime::bumpBookings();

        return $fresh;
    }

    /**
     * Explicitly correct a previously miscalculated reservation billing by recording
     * a transparent billing_correction adjustment (previous vs. updated values)
     * without overwriting the immutable original snapshot or historical payments.
     */
    public function correctBilling(Booking $booking, string $reason, ?User $by = null): Booking
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidBookingTransitionException('Provide a clear reason for the billing correction.');
        }

        return DB::transaction(function () use ($booking, $cleanReason, $by) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $auditTrail = app(\App\Services\Pricing\FinancialAuditTrail::class);
            $auditTrail->ensureOriginalSnapshot($booking);
            $beforeFin = $booking->financialSummary(true)['financials'];

            $this->recalculateBookingFromClaims($booking, true);
            $fresh = $booking->fresh(['discountClaims', 'payment']);

            foreach ($fresh->discountClaims->where('status', BookingDiscountClaim::STATUS_APPROVED) as $claim) {
                $updatedBasis = $auditTrail->appendClaimHistory(
                    $claim,
                    'billing_correction',
                    $claim->verification_basis,
                    BookingFinancials::centavos($claim->computed_amount),
                    (int) ($fresh->policy_snapshot['tax_exemption_centavos'] ?? 0),
                    $by?->id,
                    $claim->status,
                    $fresh->id
                );
                $claim->update(['verification_basis' => $updatedBasis]);
            }

            $afterFin = $fresh->financialSummary(true)['financials'];
            $auditTrail->recordAdjustment(
                $fresh,
                'billing_correction',
                'Explicit billing correction',
                $beforeFin,
                $afterFin,
                ['reason' => $cleanReason, 'actor' => $by]
            );

            return $fresh->fresh(['payment', 'discountClaims', 'accommodationUnit']);
        }, 3);
    }

    /**
     * Approve every pending discount claim on a booking in one action.
     */
    public function approveAllDiscountClaims(Booking $booking, ?User $by = null): Booking
    {
        DB::transaction(function () use ($booking, $by) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            if (! $booking->isActive() || $booking->cancellationRequest()?->status === \App\Models\CancellationRequest::PENDING) {
                throw new InvalidBookingTransitionException('This reservation is unavailable for discount review.');
            }
            $auditTrail = app(\App\Services\Pricing\FinancialAuditTrail::class);
            $auditTrail->ensureOriginalSnapshot($booking);
            $beforeFin = $booking->financialSummary(true)['financials'];

            $pending = $booking->discountClaims()
                ->where('status', BookingDiscountClaim::STATUS_PENDING)
                ->get();

            foreach ($pending as $claim) {
                $claim->update([
                    'verification_basis' => app(DiscountClaimPricing::class)->basis($booking, $claim, null, null),
                    'status'           => BookingDiscountClaim::STATUS_APPROVED,
                    'verified_by'      => $by?->id,
                    'verified_at'      => now(),
                    'rejection_reason' => null,
                ]);
            }

            $this->recalculateBookingFromClaims($booking);
            $freshBooking = $booking->fresh(['discountClaims']);
            foreach ($pending as $claim) {
                $freshClaim = $claim->fresh();
                $updatedBasis = $auditTrail->appendClaimHistory(
                    $freshClaim,
                    'approved',
                    $freshClaim->verification_basis,
                    BookingFinancials::centavos($freshClaim->computed_amount),
                    (int) ($freshBooking->policy_snapshot['tax_exemption_centavos'] ?? 0),
                    $by?->id,
                    BookingDiscountClaim::STATUS_APPROVED,
                    $freshBooking->id
                );
                $freshClaim->update(['verification_basis' => $updatedBasis]);
            }
            $afterFin = $freshBooking->financialSummary(true)['financials'];
            if ($pending->isNotEmpty()) {
                $auditTrail->recordAdjustment(
                    $freshBooking,
                    'discount_verification',
                    'Approved all pending discount claims',
                    $beforeFin,
                    $afterFin,
                    ['actor' => $by]
                );
            }

            AuditLog::log('discount_claims_approved_all', $booking, null, [
                'approved_count' => $pending->count(),
                'discount_total' => (float) $freshBooking->discount_amount,
                'booking_total'  => (float) $freshBooking->total_amount,
                'by'             => $by?->name,
            ]);
        });

        $fresh = $booking->fresh(['payment', 'user', 'discountClaims']);
        if ($fresh->user_id) {
            NotificationModel::notifyUser(
                $fresh->user_id,
                'booking',
                'Discount IDs Approved',
                "Your discount IDs for booking {$fresh->reference_no} were approved. Total discount applied: ₱"
                    . number_format((float) $fresh->discount_amount, 2)
                    . '. Updated total: ₱' . number_format((float) $fresh->total_amount, 2) . '.',
                ['booking_id' => $fresh->id]
            );
        }

        \App\Support\Realtime::bumpBookings();

        return $fresh;
    }

    /**
     * Recalculate a booking's discount_amount, VAT, total_amount, and payment balance
     * from its booking_discount_claims rows.
     */
    private function recalculateBookingFromClaims(Booking $booking, bool $preserveVerifiedPayments = false): void
    {
        $booking->loadMissing(['accommodationUnit', 'activities', 'payment', 'guests']);
        $claims = $booking->discountClaims()->orderBy('id')->get();
        if ($claims->isEmpty()) {
            return;
        }

        $pricing = app(DiscountClaimPricing::class);
        [$stay, $activities] = $pricing->chargeBases($booking);
        $historicFeesCentavos = (int) ($booking->policy_snapshot['reschedule_fee_centavos'] ?? 0)
            + (int) ($booking->policy_snapshot['modification_fee_centavos'] ?? 0);
        $snapshot = $booking->policy_snapshot ?? [];
        $promotion = (int) ($snapshot['commercial_discount_centavos'] ?? max(0,
            BookingFinancials::centavos($booking->discount_amount)
                - $claims->sum(fn (BookingDiscountClaim $claim) => BookingFinancials::centavos($claim->computed_amount))));
        $snapshot['commercial_discount_centavos'] = $promotion;

        foreach ($claims->where('status', BookingDiscountClaim::STATUS_APPROVED) as $claim) {
            if ($claim->verification_basis === null && (int) $booking->guests_count === 1 && (float) $claim->computed_amount === 0.0) {
                $claim->update(['verification_basis' => $pricing->basis($booking, $claim, null, null)]);
            }
        }
        $approval = $pricing->benefits($booking, $claims, $promotion, $stay, $activities);
        $labels = [];
        foreach ($claims as $claim) {
            $computed = ($approval['chosen'][$claim->id] ?? 0) / 100;
            if ($computed !== (float) $claim->computed_amount) {
                $claim->update(['computed_amount' => $computed]);
            }
            if ($computed > 0 || ($approval['chosen_details'][$claim->id]['tax_exemption_centavos'] ?? 0) > 0) {
                $labels[] = $claim->discount_name.' ('.$claim->formattedValue().')';
            }
        }

        $totalDiscount = $approval['total'] / 100;
        $recalc = $pricing->computeNetAndTax(
            $booking,
            $stay + $activities,
            $approval['total'],
            $approval['exempt_statutory_discount_centavos'],
            $approval['tax_exemption_centavos'],
            $approval['exempt_qualifying_centavos'],
            $approval['vat_exempt_sales_centavos']
        );
        $newTaxable = $recalc['taxable_centavos'] / 100;
        $newTax = $recalc['tax_centavos'] / 100;
        $newTotal = ($recalc['total_centavos'] + $historicFeesCentavos) / 100;

        $snapshot['statutory_discount_centavos'] = $approval['statutory_discount_centavos'];
        $snapshot['tax_exemption_centavos'] = $approval['tax_exemption_centavos'];
        $snapshot['vat_waived_centavos'] = $approval['vat_waived_centavos'];
        $snapshot['exempt_qualifying_centavos'] = $approval['exempt_qualifying_centavos'];
        $snapshot['vat_exempt_sales_centavos'] = $recalc['exempt_sales_centavos'];

        $priceBreakdown = is_array($booking->price_breakdown) ? $booking->price_breakdown : null;
        if ($priceBreakdown !== null) {
            $priceBreakdown['discount_amount'] = $totalDiscount;
            $priceBreakdown['taxable_amount'] = $newTaxable;
            $priceBreakdown['tax_amount'] = $newTax;
            $priceBreakdown['grand_total'] = $newTotal;
            if (isset($priceBreakdown['tax']) && is_array($priceBreakdown['tax'])) {
                $priceBreakdown['tax']['vatable_sales'] = $newTaxable;
                $priceBreakdown['tax']['exempt_sales'] = $recalc['exempt_sales_centavos'] / 100;
                $priceBreakdown['tax']['tax_exemption_amount'] = $approval['tax_exemption_centavos'] / 100;
                $priceBreakdown['tax']['vat_waived_amount'] = $approval['vat_waived_centavos'] / 100;
            }
        }

        $overallStatus = $claims->contains('status', BookingDiscountClaim::STATUS_PENDING)
            ? 'pending'
            : ($claims->contains('status', BookingDiscountClaim::STATUS_APPROVED) ? 'approved' : 'rejected');
        $labelSummary = $labels === [] ? $booking->discount_label : implode(' + ', $labels);

        $booking->update([
            'policy_snapshot' => $snapshot,
            'price_breakdown' => $priceBreakdown,
            'discount_verification_status' => $overallStatus,
            'discount_amount'              => $totalDiscount,
            'discount_label'               => $labelSummary,
            'total_amount'                 => $newTotal,
            'taxable_amount'               => $newTaxable,
            'tax_amount'                   => $newTax,
        ]);

        if ($booking->payment) {
            $pay = $booking->payment;
            $meta = is_array($pay->metadata) ? $pay->metadata : [];
            $collected = round((float) $pay->amountCollected(), 2);
            if ($preserveVerifiedPayments && ($pay->status === 'success' || $collected > 0)) {
                $booking->syncDerivedStatuses(true);

                return;
            }
            $meta['stay_total'] = $newTotal;
            $meta['discount_approved_amount'] = $totalDiscount;
            $meta['tax_exemption_amount'] = $approval['tax_exemption_centavos'] / 100;
            $meta['vat_waived_amount'] = $approval['vat_waived_centavos'] / 100;

            $payChanges = ['metadata' => $meta];
            if ($pay->status === 'pending' && $collected <= 0) {
                $plan = (string) ($meta['payment_plan'] ?? 'down');
                $newDue = $plan === 'down'
                    ? round($newTotal * (BookingRules::downPaymentPercent() / 100), 2)
                    : $newTotal;
                $payChanges['amount'] = $newDue;
                $meta['balance'] = max(0.0, round($newTotal - $newDue, 2));
                $payChanges['metadata'] = $meta;
            } else {
                $meta['balance'] = max(0.0, round($newTotal - $collected, 2));
                $meta['discount_overpayment_refund'] = max(0.0, round($collected - $pay->amountRefunded() - $newTotal, 2));
                $payChanges['metadata'] = $meta;
            }
            $pay->update($payChanges);
        }

        $booking->syncDerivedStatuses(true);
    }

    /**
     * Ledger verified money received. Duplicate source rows are skipped (full approval).
     */
    private function recordCashInflow(Payment $payment, float $amount, string $description, string $category = 'booking_payment'): void
    {
        if ($amount <= 0) {
            return;
        }

        try {
            app(CashFlowService::class)->ensureFromPayment(
                $payment,
                $amount,
                $description.($payment->booking ? ' · '.$payment->booking->reference_no : ''),
                $category
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Partial cash / balance collections each create their own ledger row. */
    private function recordCashInflowIncremental(Payment $payment, float $amount, string $description, string $category = 'booking_payment'): void
    {
        if ($amount <= 0) {
            return;
        }

        try {
            app(CashFlowService::class)->recordInflow([
                'entry_date' => now()->toDateString(),
                'category' => $category,
                'description' => $description.($payment->booking ? ' · '.$payment->booking->reference_no : ''),
                'amount' => $amount,
                'payment_method' => $payment->gateway,
                'source_type' => 'payment',
                'source_id' => $payment->id,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Notify the guest (if registered) about a status change.
     */
    public function notifyGuestOfStatus(Booking $booking): void
    {
        if (! $booking->user_id) {
            return;
        }

        $unitName = $booking->isSpecialResort()
            ? 'Exclusive Full Resort'
            : ($booking->accommodationUnit?->unit_number ?? 'your stay');
        $inDate = $booking->checkInDate()->format('m/d/Y');
        $outDate = $booking->checkOutDate()->format('m/d/Y');

        [$title, $body] = match ($booking->status) {
            Booking::STATUS_PAID => [
                'Booking Approved',
                "Great news! Your booking {$booking->reference_no} for {$unitName} ({$inDate} – {$outDate}) has been approved and confirmed.",
            ],
            Booking::STATUS_CHECKED_IN => [
                'Checked In — Welcome!',
                "You are now checked in to {$unitName} ({$booking->reference_no}). Enjoy your stay! Check-out is on {$outDate}.",
            ],
            Booking::STATUS_CHECKED_OUT => [
                'Checked Out — Thank You!',
                "Your check-out for {$booking->reference_no} ({$unitName}) is complete. Thank you for staying at Talisay Beach Resort!",
            ],
            Booking::STATUS_COMPLETED => [
                'Stay Completed',
                "Your stay {$booking->reference_no} ({$unitName}) is now completed. We would love to hear your feedback!",
            ],
            Booking::STATUS_CANCELLED => [
                'Booking Cancelled',
                "Your reservation {$booking->reference_no} has been cancelled.",
            ],
            default => [
                'Reservation Status Updated',
                "Your reservation {$booking->reference_no} is now ".ucfirst(str_replace('_', ' ', $booking->status)).'.',
            ],
        };

        NotificationModel::notifyUser(
            $booking->user_id,
            'booking',
            $title,
            $body,
            ['booking_id' => $booking->id, 'status' => $booking->status]
        );
    }

    /**
     * Build the user-facing explanation for a conflict found during booking.
     */
    public function describeConflict(AccommodationUnit $unit, Booking $conflict): string
    {
        if ($conflict->isHourly()) {
            return "{$unit->unit_number} is already booked {$conflict->time_slot}.";
        }

        $in = $conflict->checkInDate()->format('m/d/Y');
        $out = $conflict->checkOutDate()->format('m/d/Y');

        $until = Carbon::parse(BookingRules::checkOutTime())->format('g:i A');

        if ($conflict->isSpecialResort()) {
            return "The full resort is booked for a private event from {$in} to {$out} (check-out {$until}). No room, cottage, or hourly stay can be booked on those days. Please choose other dates.";
        }

        return "Reservation conflict: {$unit->unit_number} is already booked by the night from {$in} to {$out} (check-out {$until}, Ref: {$conflict->reference_no}), so it cannot be booked by the night or by the hour then. Please select different dates or another room/cottage.";
    }

    private function assertWithinOneYearWindow(string $checkIn, string $checkOut): void
    {
        $in = Carbon::parse($checkIn)->startOfDay();
        $out = Carbon::parse($checkOut)->startOfDay();
        $maxDate = BookingRules::maxBookingDate();

        if ($in->gt($maxDate) || $out->gt($maxDate)) {
            throw new BookingConflictException('Reservations can only be booked up to 1 year in advance (latest date: '.$maxDate->format('m/d/Y').').');
        }

        if ($in->diffInDays($out) > BookingRules::maxStayNights()) {
            throw new BookingConflictException('A reservation cannot exceed 1 year ('.BookingRules::maxStayNights().' nights).');
        }
    }

    public function checkStay(AccommodationUnit $unit, $checkIn, $checkOut, int $guests): void
    {
        [$checkIn, $checkOut] = array_slice(Booking::normaliseStay($checkIn, $checkOut), 0, 2);

        if (! $unit->is_available) {
            throw new BookingConflictException("{$unit->unit_number} is currently marked unavailable by management.");
        }

        if ($guests > $unit->max_occupancy) {
            throw new BookingConflictException("Guests count exceeds the capacity limit of {$unit->max_occupancy} guests for {$unit->unit_number}.");
        }

        $this->assertUnitAvailable($unit, $checkIn, $checkOut);
        $this->assertDailyCapacity($checkIn, $checkOut, $guests);
    }

    // ─── internals ───────────────────────────────────────────────────────────

    protected function assertUnitAvailable(AccommodationUnit $unit, $checkIn, $checkOut, ?int $excludeId = null, ?string $hourStart = null, ?int $hours = null): void
    {
        if ($unit->isBlockedOnDates((string) $checkIn, $checkOut ? (string) $checkOut : null)) {
            $range = $unit->unavailableDateRangeLabel();
            $reason = $unit->status_reason ? " ({$unit->status_reason})" : '';
            throw new BookingConflictException("{$unit->unit_number} is scheduled {$unit->statusLabel()} on {$range}{$reason}. Please choose another date or unit.");
        }
        $conflict = Booking::getConflictingBooking($unit->id, $checkIn, $checkOut, $excludeId, $hourStart, $hours, DB::transactionLevel() > 0);
        if ($conflict) {
            throw new BookingConflictException($this->describeConflict($unit, $conflict), $conflict);
        }
    }

    protected function assertDailyCapacity($checkIn, $checkOut, int $guests, ?int $excludeId = null): void
    {
        [$in, $out] = Booking::normaliseStay($checkIn, $checkOut);

        for ($d = Carbon::parse($in); $d->lt(Carbon::parse($out)); $d->addDay()) {
            $day = $d->format('Y-m-d');
            $capacity = CapacitySchedule::getCapacityForDate($day);

            $occupied = (int) Booking::active()->occupyingDate($day)
                ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
                ->sum('guests_count');

            if ($occupied + $guests > (int) $capacity->max_capacity) {
                $remaining = max(0, (int) $capacity->max_capacity - $occupied);
                throw new BookingConflictException(
                    "The resort's daily visitor limit is reached on ".$d->format('m/d/Y')." (only {$remaining} slot(s) left). Please choose another date or reduce the party size."
                );
            }
        }
    }

    protected function transactionId(string $source, bool $isCash): ?string
    {
        $prefix = $isCash ? 'CASH' : ($source === 'manual' ? 'MNL' : 'TXN');

        return $prefix.'-'.strtoupper(bin2hex(random_bytes(5)));
    }

    protected function broadcastCapacity(Booking $booking): void
    {
        foreach ($booking->occupiedDates() as $date) {
            broadcast(new CapacityUpdated(CapacitySchedule::getCapacityForDate($date)));
        }
    }
}
