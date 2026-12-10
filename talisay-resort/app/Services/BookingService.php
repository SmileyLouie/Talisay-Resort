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
use App\Models\BookingExtension;
use App\Models\BookingScheduleRequest;
use App\Models\CapacitySchedule;
use App\Models\CashFlowEntry;
use App\Models\Discount;
use App\Models\NotificationModel;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\ResortActivity;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Finance\CashFlowService;
use App\Services\Pricing\PriceBreakdownService;
use App\Support\BookingRules;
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
        if (! isset($data['_discount_override'])) {
            $resolvedDiscount = $this->resolveDiscountModel($data, $unit->unit_type, $actSub);
            if ($resolvedDiscount) {
                $data['_discount_model'] = $resolvedDiscount;
            }
        }
        $breakdown = $this->breakdownForStay($unit, $hourly, $hours ?? 0, $nights, $addons, $data);
        $total = $breakdown->grandTotal;

        if ($status === Booking::STATUS_CHECKED_IN && Carbon::parse($checkIn)->startOfDay()->gt(now()->startOfDay())) {
            throw new BookingConflictException('A guest can only be checked in on the arrival day. Save this booking as paid or pending instead.');
        }

        if (! $unit->is_available) {
            throw new BookingConflictException("{$unit->unit_number} is currently marked unavailable by management.");
        }

        if ($guests > $unit->max_occupancy) {
            throw new BookingConflictException("Guests count exceeds the capacity limit of {$unit->max_occupancy} guests for {$unit->unit_number}.");
        }
        if (isset($data['adults']) && ($message = $unit->partyProblem((int) $data['adults'], (int) ($data['children'] ?? 0)))) {
            throw new BookingConflictException($message);
        }

        $booking = DB::transaction(function () use ($unit, $checkIn, $checkOut, $nights, $guests, $status, $data, $hourly, $hourStart, $hours, $total, $timeSlot, $addons, $breakdown) {
            // Serialise concurrent attempts on the same unit.
            AccommodationUnit::whereKey($unit->id)->lockForUpdate()->first();

            $this->assertUnitAvailable($unit, $checkIn, $checkOut, null, $hourly ? $hourStart : null, $hourly ? $hours : null);
            $this->assertDailyCapacity($checkIn, $checkOut, $guests);
            $this->assertActivitySpots($addons, $checkIn);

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
                'special_requests' => $data['special_requests'] ?? null,
                'discount_id' => $breakdown->discount > 0
                    ? ($data['_discount_override']['id'] ?? ($data['_discount_model']->id ?? null))
                    : null,
                'discount_label' => $breakdown->discount > 0
                    ? ($data['_discount_override']['label'] ?? (isset($data['_discount_model'])
                        ? $data['_discount_model']->name.' ('.$data['_discount_model']->formattedValue().')'
                        : null))
                    : null,
                'discount_holder_name' => $breakdown->discount > 0 ? ($data['discount_holder_name'] ?? null) : null,
                'discount_id_number' => $breakdown->discount > 0 ? ($data['discount_id_number'] ?? null) : null,
                'discount_proof_path' => $breakdown->discount > 0 ? ($data['discount_proof_path'] ?? null) : null,
                'discount_verification_status' => $breakdown->discount > 0 ? ($data['discount_verification_status'] ?? null) : null,
            ], $breakdown->snapshotColumns()));

            $this->saveActivities($booking, $addons);
            app(PriceBreakdownService::class)->persist($booking, $breakdown);

            $method = $data['payment_method'];
            $isCash = PaymentMethod::isCash($method);
            $paidUpFront = in_array($status, [Booking::STATUS_PAID, Booking::STATUS_CHECKED_IN], true);
            $plan = $breakdown->payment['payment_plan'] ?? 'full';
            $due = (float) ($breakdown->payment['amount_due'] ?? $total);
            $balance = (float) ($breakdown->payment['remaining_balance'] ?? 0);

            Payment::create([
                'booking_id' => $booking->id,
                'amount' => $due,
                'gateway' => $method,
                'payment_channel' => $method,
                'transaction_id' => $this->transactionId($data['booking_source'] ?? 'online', $isCash),
                'card_last_four' => PaymentMethod::isCard($method) ? ($data['card_last_four'] ?? null) : null,
                'status' => $paidUpFront ? 'success' : 'pending',
                'is_cash_on_arrival' => $isCash,
                'metadata' => $this->paymentMetadata($data, $method, $plan, $total, $balance, $paidUpFront && $isCash, (float) $due),
            ]);

            CapacitySchedule::recalculateForBooking($booking);

            return $booking;
        });

        $this->broadcastCapacity($booking);
        broadcast(new BookingCreated($booking))->toOthers();

        $fresh = $booking->fresh(['payment', 'accommodationUnit']);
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
        $parties = self::splitParty($units, $adults, $children);
        $note = trim((string) ($data['special_requests'] ?? ''));

        $bookings = DB::transaction(function () use ($units, $parties, $data, $note) {
            $perUnitOverrides = [];
            if (count($units) > 1 && (! empty($data['discount_id']) || ! empty($data['discount_code']))) {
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
                    $totalEligible = round(array_sum($eligibleSubs), 2);
                    $groupDiscountAmt = $groupDiscount->computeAmount($totalEligible);
                    $label = $groupDiscount->name.' ('.$groupDiscount->formattedValue().')';

                    if ($groupDiscountAmt > 0 && $totalEligible > 0) {
                        $eligibleIndexes = array_keys(array_filter($eligibleSubs, fn ($v) => $v > 0));
                        $lastEligible = end($eligibleIndexes);
                        $allocated = 0.0;
                        foreach ($units as $idx => $u) {
                            if (($eligibleSubs[$idx] ?? 0) <= 0) {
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
                            $perUnitOverrides[$idx] = null;
                        }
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
                    'special_requests' => mb_substr(trim('Party: '.$party.'. '.$note), 0, 1000),
                ]);
                if (array_key_exists($i, $perUnitOverrides)) {
                    $unitData['_discount_override'] = $perUnitOverrides[$i];
                }
                $made[] = $this->createRegular($unitData);
            }

            if (count($made) > 1) {
                $refs = array_map(fn (Booking $booking) => $booking->reference_no, $made);
                $payments = array_map(fn (Booking $booking) => $booking->payment()->first(), $made);
                $lead = $payments[0];
                foreach ($made as $i => $booking) {
                    $others = implode(', ', array_values(array_diff($refs, [$booking->reference_no])));
                    $booking->update(['special_requests' => mb_substr($booking->special_requests.' Booked together with '.$others.'.', 0, 1000)]);
                    $payment = $payments[$i];
                    $meta = $payment->metadata ?? [];
                    $meta['group_refs'] = $refs;
                    if ($i === 0) {
                        $meta['group_payment_ids'] = array_map(fn (Payment $p) => $p->id, array_slice($payments, 1));
                    } else {
                        $meta['paid_with'] = $lead->id;
                        $meta['paid_with_ref'] = $made[0]->reference_no;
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
    public static function splitParty(array $units, int $adults, int $children): array
    {
        $count = count($units);
        $adultRoom = array_sum(array_map(fn (AccommodationUnit $unit) => $unit->adultLimit(), $units));
        $childRoom = array_sum(array_map(fn (AccommodationUnit $unit) => $unit->childLimit(), $units));
        $what = $count === 1 ? $units[0]->unit_number.' fits' : 'These '.$count.' rooms and cottages fit';
        $fits = $adultRoom.' '.($adultRoom === 1 ? 'adult' : 'adults').($childRoom > 0 ? ' and '.$childRoom.' '.($childRoom === 1 ? 'child' : 'children') : '');

        if ($adults < $count) {
            throw new BookingConflictException('Each room or cottage needs at least one adult. Add more adults or choose fewer rooms and cottages.');
        }
        if ($adults > $adultRoom) {
            throw new BookingConflictException("{$what} up to {$fits}. Choose fewer adults or add another room or cottage.");
        }
        if ($children > $childRoom + ($adultRoom - $adults)) {
            throw new BookingConflictException("{$what} up to {$fits}. Choose fewer children or add another room or cottage.");
        }

        $split = array_fill(0, $count, [1, 0]);
        $left = $adults - $count;
        foreach ($units as $i => $unit) {
            $add = min($left, $unit->adultLimit() - 1);
            $split[$i][0] += $add;
            $left -= $add;
        }
        $left = $children;
        foreach ($units as $i => $unit) {
            $add = min($left, $unit->childLimit() + $unit->adultLimit() - $split[$i][0]);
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

        if ($newStatus === Booking::STATUS_CHECKED_IN && $booking->checkInDate()->gt(now()->startOfDay())) {
            throw new InvalidBookingTransitionException('This guest can check in from '.$booking->checkInDate()->format('m/d/Y').'.');
        }

        DB::transaction(function () use ($booking, $newStatus, $oldStatus, $context) {
            $attributes = ['status' => $newStatus];

            if (in_array($newStatus, [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED], true)) {
                $attributes['cancelled_at'] = now();
                $attributes['cancellation_reason'] = $context['reason'] ?? ($newStatus === Booking::STATUS_EXPIRED ? 'Expired' : 'Cancelled');
                $attributes['hold_expires_at'] = null;
            }

            if ($oldStatus === Booking::STATUS_CANCELLED) {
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
            }

            $booking->update($attributes);

            $payment = $booking->payment;
            if ($payment) {
                if ($oldStatus === Booking::STATUS_CANCELLED && $newStatus !== Booking::STATUS_CANCELLED) {
                    $this->restorePaymentAfterReinstatement($payment);
                } elseif (in_array($newStatus, [Booking::STATUS_PAID, Booking::STATUS_CHECKED_IN], true) && $payment->status === 'pending') {
                    // Cash on arrival stays pending until staff records a verified cash collection.
                    // Auto-marking it success invented a "paid" amount and unlocked false refunds.
                    if (! $payment->isCashStyle()) {
                        $payment->update(['status' => 'success']);
                    }
                } elseif (in_array($newStatus, [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED], true)) {
                    $this->settleCancellationPayment($booking, $payment);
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

        $fresh = $booking->fresh();
        try {
            app(HousekeepingService::class)->onBookingStatusChanged($fresh, $oldStatus, $newStatus);
        } catch (\Throwable $e) {
            Log::warning('Housekeeping sync failed: '.$e->getMessage());
        }
        $this->broadcastCapacity($fresh);
        broadcast(new BookingUpdated($fresh));
        app(SupabaseSyncService::class)->pushBooking($fresh);

        return $fresh;
    }

    public function cancel(Booking $booking, ?string $reason, string $auditAction = 'booking_cancelled'): Booking
    {
        $booking = $this->changeStatus($booking, Booking::STATUS_CANCELLED, [
            'reason' => $reason ?: 'Cancelled',
            'audit_action' => $auditAction,
        ]);

        $payment = $booking->payment()->first();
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
    public function previewCancellation(Booking $booking): array
    {
        $payment = $booking->payment;
        // Policy refunds only apply to verified successful collections — not declined / pending invoices.
        $paid = ($payment && in_array($payment->status, ['success', 'refunded'], true))
            ? $payment->amountCollected()
            : 0.0;
        $start = $booking->stayWindow()[0];
        $hoursUntil = ($start->getTimestamp() - now()->getTimestamp()) / 3600;

        if (! $payment || $paid <= 0) {
            return [
                'paid' => 0.0,
                'percent' => 0,
                'refund' => 0.0,
                'kept' => 0.0,
                'rule' => 'unpaid',
                'message' => 'No payment has been collected yet, so cancelling does not create a refund. The room or cottage is released for other guests.',
            ];
        }

        $percent = ResortPolicy::refundPercentFor($hoursUntil);
        $rule = $percent >= 100 ? 'full' : ($percent > 0 ? 'partial' : 'none');

        $refund = round($paid * $percent / 100, 2);
        $kept = round($paid - $refund, 2);

        if ($percent >= 100) {
            $message = 'A full refund of ₱'.number_format($refund, 2).' will be recorded. The resort returns that amount to the guest.';
        } elseif ($refund > 0) {
            $message = 'A '.$percent.'% refund of ₱'.number_format($refund, 2).' will be recorded. The resort keeps ₱'.number_format($kept, 2).'.';
        } else {
            $message = 'The stay starts in under '.(ResortPolicy::lateRefundHours() ?: ResortPolicy::fullRefundHours()).' hours, so the ₱'.number_format($paid, 2).' payment is not refunded.';
        }

        return compact('paid', 'percent', 'refund', 'kept', 'rule') + ['message' => $message];
    }

    public function describeCancellation(Booking $booking): string
    {
        $payment = $booking->payment;
        $rule = $payment->metadata['refund_rule'] ?? null;

        if (! $payment || $rule === 'unpaid' || $payment->status === 'failed') {
            return 'No payment was confirmed, so nothing is refunded.';
        }

        $refund = round((float) ($payment->metadata['refund_amount'] ?? 0), 2);
        $percent = (int) ($payment->metadata['refund_percent'] ?? 0);
        $kept = round((float) ($payment->metadata['kept_amount'] ?? $payment->amount), 2);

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
        $preview = $this->previewCancellation($booking);
        $metadata = $payment->metadata ?? [];
        $metadata['payment_status_before_cancel'] = $payment->status;
        $metadata['refund_percent'] = $preview['percent'];
        $metadata['refund_amount'] = $preview['refund'];
        $metadata['kept_amount'] = $preview['kept'];
        $metadata['refund_rule'] = $preview['rule'];
        $metadata['refunded_at'] = now()->toIso8601String();

        $declinedWithProof = $payment->status === 'failed'
            && ($payment->proof_path || $payment->guestReference());

        if ($preview['rule'] === 'unpaid') {
            // Never invent collection from the invoice. Declined online proofs keep their
            // claimed amount so staff can still record a discretionary refund if money arrived.
            if ($declinedWithProof) {
                $metadata['paid_amount'] = round((float) $payment->amount, 2);
            } else {
                $metadata['paid_amount'] = 0;
                $metadata['amount_collected'] = 0;
            }
        } else {
            // Never invent a paid amount from the invoice total when nothing was collected.
            $metadata['paid_amount'] = round((float) $preview['paid'], 2);
            $metadata['amount_collected'] = round((float) $preview['paid'], 2);
        }

        $changes = ['metadata' => $metadata];

        if ($preview['rule'] === 'unpaid') {
            if (in_array($payment->status, ['pending', 'success'], true) && $preview['paid'] <= 0) {
                $changes['status'] = 'failed';
            }
        } elseif ($preview['percent'] >= 100 && $preview['refund'] > 0) {
            $changes['status'] = 'refunded';
            $changes['amount'] = $preview['paid'];
        } elseif ($preview['refund'] > 0) {
            $changes['amount'] = $preview['kept'];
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

        $paid = $metadata['paid_amount'] ?? $payment->amount;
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
            'amount' => $paid,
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
            if ($resolvedDiscount) {
                $data['_discount_model'] = $resolvedDiscount;
            }
            $breakdown = $this->breakdownForExclusive($nights, $data);
            $total = $breakdown->grandTotal;
            $method = $data['payment_method'];
            $plan = $breakdown->payment['payment_plan'] ?? 'full';
            $due = (float) ($breakdown->payment['amount_due'] ?? $total);
            $balance = (float) ($breakdown->payment['remaining_balance'] ?? 0);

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
                'discount_id' => ($breakdown->discount > 0 && $resolvedDiscount) ? $resolvedDiscount->id : null,
                'discount_label' => ($breakdown->discount > 0 && $resolvedDiscount)
                    ? $resolvedDiscount->name.' ('.$resolvedDiscount->formattedValue().')'
                    : null,
                'discount_holder_name' => ($breakdown->discount > 0 && $resolvedDiscount) ? ($data['discount_holder_name'] ?? null) : null,
                'discount_id_number' => ($breakdown->discount > 0 && $resolvedDiscount) ? ($data['discount_id_number'] ?? null) : null,
                'discount_proof_path' => ($breakdown->discount > 0 && $resolvedDiscount) ? ($data['discount_proof_path'] ?? null) : null,
                'discount_verification_status' => ($breakdown->discount > 0 && $resolvedDiscount) ? ($data['discount_verification_status'] ?? null) : null,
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
                $paid = (float) $booking->payment->amountCollected();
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

            foreach (array_unique(array_merge($oldDates, $booking->occupiedDates())) as $date) {
                CapacitySchedule::recalculateForDate($date);
            }

            AuditLog::log('booking_updated_by_staff', $booking, $old, $booking->fresh()->toArray());
        });

        $this->broadcastCapacity($booking);
        $fresh = $booking->fresh(['payment', 'accommodationUnit', 'user']);
        broadcast(new BookingUpdated($fresh));
        app(SupabaseSyncService::class)->pushBooking($fresh);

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
            NotificationModel::notifyUser(
                $fresh->user_id,
                'booking',
                $title,
                "Your booking {$fresh->reference_no} has been ".implode(' and ', $parts).'. Updated total: ₱'.number_format((float) $fresh->total_amount, 2).'.',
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
        if (! in_array($booking->status, [Booking::STATUS_PAID, Booking::STATUS_CHECKED_IN], true)) {
            throw new InvalidBookingTransitionException('You can reschedule only after payment is confirmed.');
        }
        if ($booking->status === Booking::STATUS_CHECKED_IN) {
            throw new InvalidBookingTransitionException('This stay has already started. Use Extend stay to add nights, or ask the front desk.');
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
        $newAmount = round((float) $unit->price_per_night * $newNights + $addons, 2);
        $priceDiff = round($newAmount - $oldAmount, 2);
        $oldDates = $booking->occupiedDates();

        DB::transaction(function () use ($booking, $unit, $newIn, $newOut, $newNights, $newAmount, $priceDiff, $notes, $oldDates) {
            AccommodationUnit::whereKey($unit->id)->lockForUpdate()->first();
            $this->assertUnitAvailable($unit, $newIn, $newOut, $booking->id);
            $this->assertDailyCapacity($newIn, $newOut, (int) $booking->guests_count, $booking->id);

            $old = $booking->toArray();
            $booking->update([
                'booking_date' => $newIn,
                'check_in_date' => $newIn,
                'check_out_date' => $newOut,
                'nights_count' => $newNights,
                'total_amount' => $newAmount,
                'modified_at' => now(),
                'modification_notes' => $notes ?: 'Guest rescheduled stay dates.',
            ]);

            if ($booking->payment) {
                $meta = $booking->payment->metadata ?? [];
                $plan = ($meta['payment_plan'] ?? 'full') === 'down' ? 'down' : 'full';
                $due = $this->planDue($meta, $newAmount);
                $meta['payment_plan'] = $plan;
                $meta['stay_total'] = $newAmount;
                $meta['balance'] = round($newAmount - $due, 2);
                $paymentData = ['amount' => $due, 'metadata' => $meta];
                if ($priceDiff > 0 && $booking->payment->status === 'success') {
                    $paymentData['status'] = 'pending';
                    $paymentData['amount'] = $priceDiff;
                    $meta['balance'] = round(max(0, $newAmount - ((float) $booking->payment->amount + $priceDiff)), 2);
                    $meta['reschedule_diff'] = $priceDiff;
                    $paymentData['metadata'] = $meta;
                }
                $booking->payment->update($paymentData);
            }

            foreach (array_unique(array_merge($oldDates, $booking->occupiedDates())) as $date) {
                CapacitySchedule::recalculateForDate($date);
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

        // Guests may change room/cottage only after payment is confirmed (or while checked in).
        if (! in_array($booking->status, [Booking::STATUS_PAID, Booking::STATUS_CHECKED_IN], true)) {
            throw new InvalidBookingTransitionException('You can modify a booking only after payment is confirmed.');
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
        $stayAmount = $booking->isHourly()
            ? round((float) $newUnit->hourlyRate() * max(1, (int) $booking->hours_count), 2)
            : round((float) $newUnit->price_per_night * $nights, 2);
        $activityAmount = $replaceActivities
            ? $this->activityTotal($addons)
            : round((float) $booking->activities()->get()->sum(fn ($row) => $row->lineTotal()), 2);
        $newAmount = round($stayAmount + $activityAmount, 2);
        $priceDiff = round($newAmount - $oldAmount, 2);

        DB::transaction(function () use ($booking, $newUnit, $newAmount, $priceDiff, $notes, $unitChanged, $replaceActivities, $addons) {
            if ($unitChanged) {
                AccommodationUnit::whereKey($newUnit->id)->lockForUpdate()->first();
                $this->assertUnitAvailable($newUnit, $booking->checkInDate(), $booking->checkOutDate(), $booking->id);
            }

            if ($replaceActivities) {
                $this->assertActivitySpots($addons, $booking->checkInDate()->toDateString(), $booking->id);
            }

            $old = $booking->toArray();
            $booking->update([
                'original_accommodation_unit_id' => $unitChanged
                    ? ($booking->original_accommodation_unit_id ?? $booking->accommodation_unit_id)
                    : $booking->original_accommodation_unit_id,
                'accommodation_unit_id' => $newUnit->id,
                'total_amount' => $newAmount,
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
                $due = $this->planDue($meta, $newAmount);
                $meta['payment_plan'] = $plan;
                $meta['stay_total'] = $newAmount;
                $meta['balance'] = round($newAmount - $due, 2);
                $paymentData = ['amount' => $due, 'metadata' => $meta];
                if ($priceDiff > 0 && $booking->payment->status === 'success') {
                    $paymentData['status'] = 'pending';
                }
                $booking->payment->update($paymentData);
            }

            AuditLog::log('booking_modified_by_tourist', $booking, $old, $booking->fresh()->toArray());
        });

        $fresh = $booking->fresh(['payment', 'accommodationUnit', 'user', 'activities']);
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
        if (array_key_exists('_discount_override', $data)) {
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
            $amt = $dModel->computeAmount($eligibleSub);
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
            'down_payment_percent' => $data['down_payment_percent'] ?? null,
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
        if (isset($data['_discount_model']) && $data['_discount_model'] instanceof Discount) {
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
     * @return array{0: string, 1: float, 2: float}
     */
    private function payableAmounts(float $total, string $method, array $data): array
    {
        $plan = 'full';
        if (BookingRules::downPaymentEnabled() && PaymentMethod::allowsDownPayment($method) && ($data['payment_plan'] ?? 'full') === 'down') {
            $plan = 'down';
        }
        $due = $plan === 'down' ? BookingRules::downPaymentDue($total) : $total;

        return [$plan, $due, round($total - $due, 2)];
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
                $meta['cash_collections'] = [[
                    'amount' => round($due, 2),
                    'reference' => null,
                    'remarks' => 'Recorded when the booking was created at the front desk',
                    'by' => $data['created_by'] ?? 'Front desk',
                    'by_id' => null,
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
        if ($payment->status !== 'pending') {
            throw new InvalidBookingTransitionException('Payment is not in pending status.');
        }

        $booking = $payment->booking;
        if (! $booking) {
            throw new InvalidBookingTransitionException('This payment is not linked to a reservation.');
        }

        // Cash must go through collectCashPayment so amount_collected is recorded.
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
            $meta['amount_collected'] = round((float) $payment->chargeAmount(), 2);
            $meta['paid_amount'] = round((float) $payment->chargeAmount(), 2);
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
        $meta['proof_status'] = 'approved';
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
            'auto_settled' => true,
        ];

        $payer->update([
            'gateway' => 'card',
            'payment_channel' => 'card',
            'card_last_four' => $lastFour,
            'transaction_id' => $reference,
            'proof_path' => $receiptPath ?: $payer->proof_path,
            'metadata' => $meta,
        ]);

        $approved = $this->approvePayment($payer->fresh());
        $booking = $approved->booking;

        if ($booking) {
            if ($booking->user_id) {
                $msg = $booking->isSpecialResort() && $booking->admin_approval_status !== 'approved'
                    ? "Your Card payment of ₱".number_format($amount, 2)." (Ref: {$reference}) was credited to Admin Card {$adminCardName} ({$adminCardNumber}). Your exclusive resort dates are now waiting for admin confirmation."
                    : "Your Card payment of ₱".number_format($amount, 2)." (Ref: {$reference}) was automatically processed to Admin Card {$adminCardName} ({$adminCardNumber}). Booking {$booking->reference_no} is confirmed.";
                NotificationModel::notifyUser(
                    $booking->user_id,
                    'payment',
                    'Card Payment Confirmed',
                    $msg,
                    ['booking_id' => $booking->id, 'payment_id' => $approved->id]
                );
            }

            NotificationModel::notifyAdminsAndStaff(
                'payment',
                'Card Payment Received',
                "Automatic Card payment of ₱".number_format($amount, 2)." from card ending {$lastFour} credited to Admin Card {$adminCardName} ({$adminCardNumber}) for {$booking->reference_no} (Ref: {$reference}).",
                ['booking_id' => $booking->id, 'payment_id' => $approved->id]
            );
        }

        \App\Support\Realtime::bumpPayments();
        \App\Support\Realtime::bumpBookings();

        return $approved;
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

        DB::transaction(function () use ($payment, $booking, $amount, $reference, $remarks, $by, $stayTotal, $already) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            $meta = $payment->metadata ?? [];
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

            $txn = $reference ?: ($payment->transaction_id ?: $this->transactionId('cash', true));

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
        $askAgain = $askAgain
            && PaymentMethod::needsProof($payment->gateway)
            && $payment->booking?->status === Booking::STATUS_PENDING;

        DB::transaction(function () use ($payment, $askAgain, $reason) {
            $changes = ['status' => 'failed'];
            if ($askAgain) {
                $meta = $payment->metadata ?? [];
                $meta['proof_status'] = 'rejected';
                $meta['proof_rejected_reason'] = $reason ?: null;
                $meta['proof_rejected_at'] = now()->toIso8601String();
                $changes['metadata'] = $meta;
            }
            $payment->update($changes);
            AuditLog::log('payment_rejected', $payment);

            $booking = $payment->booking;
            if (! $askAgain && $booking && $booking->status === Booking::STATUS_PENDING) {
                $this->cancel($booking, 'Payment declined by the resort.', 'booking_cancelled_payment_declined');
            }
        });

        if (! $askAgain) {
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
    public function refundPayment(Payment $payment, float $amount, ?string $reference, ?string $note, ?User $by = null): Payment
    {
        $amount = round($amount, 2);
        app(RefundEligibilityService::class)->assertCanRefund($payment, $amount, $by);

        DB::transaction(function () use ($payment, $amount, $reference, $note, $by) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            app(RefundEligibilityService::class)->assertCanRefund($payment, $amount, $by);

            $paid = $payment->amountCollected();
            $refundable = $payment->refundableBalance();
            if ($amount > $refundable) {
                throw new InvalidBookingTransitionException(
                    'The refund must be no more than the ₱'.number_format($refundable, 2).' refundable balance.'
                );
            }

            $old = ['status' => $payment->status, 'amount' => (float) $payment->amount];
            $metadata = $payment->metadata ?? [];
            $metadata['paid_amount'] = $paid;
            $metadata['amount_collected'] = $paid;
            $metadata['payment_status_before_refund'] = $payment->status;
            $metadata['refund_amount'] = $amount;
            $metadata['refund_percent'] = $paid > 0 ? (int) round($amount / $paid * 100) : 0;
            $metadata['kept_amount'] = round($paid - $amount, 2);
            $metadata['refund_rule'] = $metadata['refund_rule'] ?? ($payment->status === 'failed' ? 'declined' : 'manual');
            $metadata['refunded_at'] = now()->toIso8601String();
            $metadata['refund_sent'] = [
                'amount' => $amount,
                'reference' => $reference ?: null,
                'note' => $note ?: null,
                'by' => $by?->name,
                'by_id' => $by?->id,
                'at' => now()->toIso8601String(),
            ];

            if ($payment->status === 'failed') {
                $changes = ['status' => 'refunded', 'amount' => $amount];
            } elseif ($amount >= $paid) {
                $changes = ['status' => 'refunded', 'amount' => $paid];
            } else {
                $changes = ['status' => 'success', 'amount' => round($paid - $amount, 2)];
            }

            $payment->update($changes + ['metadata' => $metadata]);
            AuditLog::log('payment_refunded', $payment, $old, $changes + ['refund' => $amount, 'reference' => $reference]);
        });

        $fresh = $payment->fresh(['booking']);
        if ($fresh->booking) {
            if ($fresh->booking->user_id) {
                NotificationModel::notifyUser(
                    $fresh->booking->user_id,
                    'payment',
                    'Refund sent',
                    'The resort refunded ₱'.number_format($amount, 2)." for booking {$fresh->booking->reference_no}"
                        .($reference ? " (reference {$reference})" : '').'.',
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
                    'description' => 'Refund for payment #'.$fresh->id.($fresh->booking ? ' ('.$fresh->booking->reference_no.')' : ''),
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

        $due = $booking->balanceDue();
        $amount = round($amount, 2);
        if ($due <= 0) {
            throw new InvalidBookingTransitionException('This booking is already fully paid.');
        }
        if ($amount <= 0 || $amount > $due) {
            throw new InvalidBookingTransitionException('Enter an amount more than ₱0 and no more than the ₱'.number_format($due, 2).' still owed.');
        }

        DB::transaction(function () use ($payment, $amount, $method, $reference, $by) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            $old = ['amount' => (float) $payment->amount];
            $metadata = $payment->metadata ?? [];
            $metadata['balance_payments'] = array_merge($metadata['balance_payments'] ?? [], [[
                'amount' => $amount,
                'method' => $method,
                'reference' => $reference ?: null,
                'by' => $by?->name,
                'by_id' => $by?->id,
                'at' => now()->toIso8601String(),
            ]]);
            $metadata['balance'] = max(0, round((float) ($metadata['balance'] ?? 0) - $amount, 2));
            $newAmount = round((float) $payment->amount + $amount, 2);
            $metadata['amount_collected'] = round($payment->amountCollected() + $amount, 2);
            $metadata['paid_amount'] = $metadata['amount_collected'];
            if (PaymentMethod::isCash($method) || $payment->isCashStyle()) {
                $metadata['cash_collections'] = array_merge($metadata['cash_collections'] ?? [], [[
                    'amount' => $amount,
                    'reference' => $reference ?: null,
                    'remarks' => 'Balance payment',
                    'by' => $by?->name,
                    'by_id' => $by?->id,
                    'at' => now()->toIso8601String(),
                ]]);
                $metadata['cash_collected_at'] = now()->toIso8601String();
            }

            $payment->update(['amount' => $newAmount, 'metadata' => $metadata]);
            AuditLog::log('payment_balance_collected', $payment, $old, [
                'amount' => $newAmount,
                'collected' => $amount,
                'amount_collected' => $metadata['amount_collected'],
                'method' => $method,
                'reference' => $reference,
            ]);
        });

        $fresh = $payment->fresh(['booking']);
        app(SupabaseSyncService::class)->pushBooking($fresh->booking);
        $this->recordCashInflowIncremental($fresh, $amount, 'Balance payment collected', 'balance_payment');

        return $fresh;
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
        $conflict = Booking::getConflictingBooking($unit->id, $checkIn, $checkOut, $excludeId, $hourStart, $hours);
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
