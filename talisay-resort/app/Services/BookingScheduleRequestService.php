<?php

namespace App\Services;

use App\Exceptions\BookingConflictException;
use App\Exceptions\InvalidBookingTransitionException;
use App\Models\AccommodationUnit;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingScheduleRequest;
use App\Models\NotificationModel;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Support\BookingRules;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class BookingScheduleRequestService
{
    public function isEligible(Booking $booking, string $type): bool
    {
        try {
            $this->assertEligible($booking, $type);

            return true;
        } catch (InvalidBookingTransitionException) {
            return false;
        }
    }

    /**
     * @throws InvalidBookingTransitionException
     */
    public function assertEligible(Booking $booking, string $type): void
    {
        if ($booking->cancellationRequest()?->status === \App\Models\CancellationRequest::PENDING) {
            throw new InvalidBookingTransitionException('This reservation has a pending cancellation request.');
        }

        if (! BookingRules::scheduleRequestsEnabled()) {
            throw new InvalidBookingTransitionException('Early check-in and late check-out requests are currently turned off.');
        }
        if (! in_array($type, [BookingScheduleRequest::TYPE_EARLY_CHECK_IN, BookingScheduleRequest::TYPE_LATE_CHECK_OUT], true)) {
            throw new InvalidBookingTransitionException('Unknown schedule request type.');
        }
        if ($booking->isSpecialResort()) {
            throw new InvalidBookingTransitionException('Exclusive full-resort bookings cannot use this request flow.');
        }
        if ($booking->isHourly()) {
            throw new InvalidBookingTransitionException('Hourly stays already use custom arrival and departure times.');
        }
        if (! $booking->accommodation_unit_id) {
            throw new InvalidBookingTransitionException('This booking has no assigned room or cottage.');
        }

        $allowed = [Booking::STATUS_PENDING, Booking::STATUS_PAID, Booking::STATUS_CHECKED_IN];
        if (! in_array($booking->status, $allowed, true)) {
            throw new InvalidBookingTransitionException('Only active or pending stays can request schedule changes.');
        }

        if ($type === BookingScheduleRequest::TYPE_EARLY_CHECK_IN) {
            if ($booking->status === Booking::STATUS_CHECKED_IN) {
                throw new InvalidBookingTransitionException('This stay has already checked in.');
            }
            if ($booking->checkInDate()->lt(now()->startOfDay())) {
                throw new InvalidBookingTransitionException('The check-in date has already passed.');
            }
            $anchor = $booking->arrivalAt();
        } else {
            if ($booking->checkOutDate()->lt(now()->startOfDay())) {
                throw new InvalidBookingTransitionException('The check-out date has already passed.');
            }
            if ($booking->status === Booking::STATUS_CHECKED_OUT || $booking->status === Booking::STATUS_COMPLETED) {
                throw new InvalidBookingTransitionException('This stay has already checked out.');
            }
            $anchor = $booking->departureAt();
        }

        $deadlineHours = BookingRules::scheduleDeadlineHours();
        if ($deadlineHours > 0 && now()->greaterThan($anchor->copy()->subHours($deadlineHours))) {
            throw new InvalidBookingTransitionException(
                'The request window closed '.$deadlineHours.' hour(s) before the scheduled '.($type === BookingScheduleRequest::TYPE_EARLY_CHECK_IN ? 'check-in' : 'check-out').'.'
            );
        }

        if ($booking->openScheduleRequest($type)) {
            throw new InvalidBookingTransitionException('This booking already has an open '.$this->typePhrase($type).' request.');
        }
    }

    /**
     * @return array<string, mixed>
     *
     * @throws InvalidBookingTransitionException
     */
    public function preview(Booking $booking, string $type, string $requestedTime): array
    {
        $this->assertEligible($booking, $type);
        $requestedAt = $this->resolveRequestedAt($booking, $type, $requestedTime);
        $originalAt = $type === BookingScheduleRequest::TYPE_EARLY_CHECK_IN
            ? $booking->arrivalAt()
            : $booking->departureAt();

        $hours = $this->billableHours($type, $originalAt, $requestedAt);
        $rate = $type === BookingScheduleRequest::TYPE_EARLY_CHECK_IN
            ? BookingRules::earlyCheckInHourlyRate()
            : BookingRules::lateCheckOutHourlyRate();
        $label = $type === BookingScheduleRequest::TYPE_EARLY_CHECK_IN ? 'Early check-in' : 'Late check-out';
        $breakdown = app(\App\Services\Pricing\PriceBreakdownService::class)->calculate([[
            'key' => 'schedule_fee',
            'category' => 'fee',
            'description' => $label.' — '.$hours.' '.($hours === 1 ? 'hour' : 'hours'),
            'quantity' => $hours,
            'unit_price' => $rate,
            'tax_class' => 'standard',
        ]]);
        $amount = $breakdown->grandTotal;

        $availability = $this->evaluateAvailability($booking, $type, $requestedAt);

        return [
            'available' => $availability['available'],
            'conflict' => ! $availability['available'],
            'message' => $availability['message'],
            'request_type' => $type,
            'type_label' => $type === BookingScheduleRequest::TYPE_EARLY_CHECK_IN ? 'Early Check-in' : 'Late Check-out',
            'booking_reference' => $booking->reference_no,
            'guest_name' => $booking->guest_name ?: ($booking->user?->name ?? 'Guest'),
            'unit_label' => $booking->accommodationUnit?->unit_number,
            'guests_count' => (int) $booking->guests_count,
            'original_at' => $originalAt->toIso8601String(),
            'original_display' => $originalAt->format('m/d/Y · g:i A'),
            'requested_at' => $requestedAt->toIso8601String(),
            'requested_display' => $requestedAt->format('m/d/Y · g:i A'),
            'requested_time' => $requestedAt->format('H:i'),
            'additional_hours' => $hours,
            'hourly_rate' => $rate,
            'amount_due' => $amount,
            'standard_check_in' => BookingRules::display(BookingRules::checkInTime()),
            'standard_check_out' => BookingRules::display(BookingRules::checkOutTime()),
            'earliest_check_in' => BookingRules::display(BookingRules::earliestCheckInTime()),
            'latest_check_out' => BookingRules::display(BookingRules::latestCheckOutTime()),
            'alternatives' => $availability['alternatives'],
            'prep_hours' => BookingRules::schedulePrepHours(),
            'price_breakdown' => $breakdown->toArray(),
        ];
    }

    /**
     * @throws InvalidBookingTransitionException
     * @throws BookingConflictException
     */
    public function submit(
        Booking $booking,
        string $type,
        string $requestedTime,
        ?string $paymentMethod,
        ?string $notes,
        User $actor
    ): BookingScheduleRequest {
        $preview = $this->preview($booking, $type, $requestedTime);
        if (! $preview['available']) {
            throw new BookingConflictException($preview['message']);
        }

        $method = $paymentMethod ?: ($booking->payment?->gateway ?: 'gcash');
        if (! in_array($method, array_keys(PaymentMethod::labels()), true)) {
            $method = 'gcash';
        }

        return DB::transaction(function () use ($booking, $type, $preview, $method, $notes, $actor) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $this->assertEligible($booking, $type);

            $requestedAt = Carbon::parse($preview['requested_at']);
            $availability = $this->evaluateAvailability($booking, $type, $requestedAt);
            if (! $availability['available']) {
                throw new BookingConflictException($availability['message']);
            }

            $unit = AccommodationUnit::whereKey($booking->accommodation_unit_id)->lockForUpdate()->firstOrFail();
            if (! $unit->is_available) {
                throw new BookingConflictException('This accommodation is marked unavailable by management.');
            }

            $status = BookingScheduleRequest::STATUS_UNDER_REVIEW;
            if ($preview['amount_due'] > 0 && ! PaymentMethod::isCash($method)) {
                $status = BookingScheduleRequest::STATUS_AWAITING_PAYMENT;
            } elseif (! BookingRules::scheduleRequiresApproval() && ($preview['amount_due'] <= 0 || PaymentMethod::isCash($method))) {
                $status = BookingScheduleRequest::STATUS_APPROVED;
            }

            $request = BookingScheduleRequest::create([
                'booking_id' => $booking->id,
                'user_id' => $booking->user_id,
                'accommodation_unit_id' => $booking->accommodation_unit_id,
                'request_type' => $type,
                'original_at' => Carbon::parse($preview['original_at']),
                'requested_at' => $requestedAt,
                'suggested_at' => null,
                'additional_hours' => $preview['additional_hours'],
                'amount_due' => $preview['amount_due'],
                'status' => $status,
                'payment_method' => $method,
                'notes' => $notes,
            ]);

            if ($preview['amount_due'] > 0) {
                $payment = Payment::create([
                    'booking_id' => $booking->id,
                    'amount' => $preview['amount_due'],
                    'gateway' => $method,
                    'payment_channel' => $method,
                    'status' => 'pending',
                    'is_cash_on_arrival' => PaymentMethod::isCash($method),
                    'transaction_id' => (PaymentMethod::isCash($method) ? 'CASH' : 'TXN').'-SCH-'.$request->id,
                    'metadata' => [
                        'is_schedule_charge' => true,
                        'schedule_request_id' => $request->id,
                        'request_type' => $type,
                        'stay_total' => $preview['amount_due'],
                        'amount_collected' => 0,
                        'paid_amount' => 0,
                        'source' => 'schedule_request',
                    ],
                ]);
                $request->update(['payment_id' => $payment->id]);
            }

            AuditLog::log('booking_schedule_requested', $request, null, $request->toArray());

            if ($booking->user_id) {
                NotificationModel::notifyUser(
                    $booking->user_id,
                    'booking',
                    $preview['type_label'].' request submitted',
                    "Your {$preview['type_label']} request for {$booking->reference_no} was submitted for {$preview['requested_display']}.",
                    ['booking_id' => $booking->id, 'schedule_request_id' => $request->id]
                );
            }
            NotificationModel::notifyAdminsAndStaff(
                'booking',
                $preview['type_label'].' requested',
                ($actor->name ?: 'A guest')." requested {$preview['type_label']} for {$booking->reference_no} ({$preview['requested_display']}, ₱"
                    .number_format($preview['amount_due'], 2).').',
                ['booking_id' => $booking->id, 'schedule_request_id' => $request->id]
            );

            if ($status === BookingScheduleRequest::STATUS_APPROVED && ! BookingRules::scheduleRequiresApproval()) {
                return $this->confirmApply($request->fresh());
            }

            return $request->fresh(['payment', 'unit', 'booking']);
        });
    }

    /**
     * @throws InvalidBookingTransitionException
     * @throws BookingConflictException
     */
    public function approve(BookingScheduleRequest $request, User $staff, ?string $suggestedTime = null): BookingScheduleRequest
    {
        if (! in_array($request->status, [
            BookingScheduleRequest::STATUS_REQUESTED,
            BookingScheduleRequest::STATUS_UNDER_REVIEW,
            BookingScheduleRequest::STATUS_AWAITING_PAYMENT,
            BookingScheduleRequest::STATUS_APPROVED,
            BookingScheduleRequest::STATUS_CONFLICT,
        ], true)) {
            throw new InvalidBookingTransitionException('This schedule request cannot be approved in its current state.');
        }

        $payment = $request->payment;
        if ($payment && $payment->status === 'pending' && ! PaymentMethod::isCash($payment->gateway)
            && ! $payment->proof_path && ! $payment->guestReference()
            && round((float) $request->amount_due, 2) > 0) {
            throw new InvalidBookingTransitionException('The guest still needs to complete the online schedule payment.');
        }

        if ($suggestedTime) {
            $booking = $request->booking()->firstOrFail();
            $suggestedAt = $this->resolveRequestedAt($booking, $request->request_type, $suggestedTime);
            $availability = $this->evaluateAvailability($booking, $request->request_type, $suggestedAt, (int) $request->id);
            if (! $availability['available']) {
                throw new BookingConflictException($availability['message']);
            }
            $hours = $this->billableHours($request->request_type, $request->original_at, $suggestedAt);
            $rate = $request->isEarlyCheckIn()
                ? BookingRules::earlyCheckInHourlyRate()
                : BookingRules::lateCheckOutHourlyRate();
            $request->update([
                'requested_at' => $suggestedAt,
                'suggested_at' => $suggestedAt,
                'additional_hours' => $hours,
                'amount_due' => round($hours * $rate, 2),
            ]);
        }

        $request->update([
            'status' => BookingScheduleRequest::STATUS_APPROVED,
            'approved_by' => $staff->id,
            'approved_at' => now(),
        ]);
        AuditLog::log('booking_schedule_approved', $request);

        return $this->confirmApply($request->fresh());
    }

    /**
     * @throws InvalidBookingTransitionException
     */
    public function reject(BookingScheduleRequest $request, User $staff, ?string $reason = null): BookingScheduleRequest
    {
        if (! $request->isOpen()) {
            throw new InvalidBookingTransitionException('Only an open schedule request can be rejected.');
        }

        $request->update([
            'status' => BookingScheduleRequest::STATUS_REJECTED,
            'rejection_reason' => $reason ?: 'Rejected by the resort.',
            'approved_by' => $staff->id,
            'approved_at' => now(),
        ]);

        if ($request->payment && $request->payment->status === 'pending') {
            $request->payment->update(['status' => 'failed']);
        }

        AuditLog::log('booking_schedule_rejected', $request);

        if ($request->user_id) {
            NotificationModel::notifyUser(
                $request->user_id,
                'booking',
                $request->typeLabel().' request rejected',
                'Your '.$request->typeLabel().' request could not be approved. '
                    .($request->rejection_reason ?: 'Please contact the front desk for details.'),
                ['booking_id' => $request->booking_id, 'schedule_request_id' => $request->id]
            );
        }

        return $request->fresh();
    }

    /**
     * @throws InvalidBookingTransitionException
     */
    public function cancelByGuest(BookingScheduleRequest $request, User $actor): BookingScheduleRequest
    {
        if ((int) $request->user_id !== (int) $actor->id && ! $actor->isAdmin()) {
            throw new InvalidBookingTransitionException('You can only cancel your own schedule request.');
        }
        if (! $request->isOpen()) {
            throw new InvalidBookingTransitionException('This schedule request can no longer be cancelled.');
        }

        $request->update(['status' => BookingScheduleRequest::STATUS_CANCELLED]);
        if ($request->payment && $request->payment->status === 'pending') {
            $request->payment->update(['status' => 'failed']);
        }

        AuditLog::log('booking_schedule_cancelled', $request);
        NotificationModel::notifyAdminsAndStaff(
            'booking',
            $request->typeLabel().' cancelled',
            "{$request->typeLabel()} #{$request->id} for booking "
                .($request->booking?->reference_no ?? $request->booking_id).' was cancelled by the guest.',
            ['booking_id' => $request->booking_id, 'schedule_request_id' => $request->id]
        );

        return $request->fresh();
    }

    /**
     * @throws InvalidBookingTransitionException
     * @throws BookingConflictException
     */
    public function confirmApply(BookingScheduleRequest $request): BookingScheduleRequest
    {
        return DB::transaction(function () use ($request) {
            $request = BookingScheduleRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($request->status === BookingScheduleRequest::STATUS_CONFIRMED) {
                return $request;
            }
            if ($request->status !== BookingScheduleRequest::STATUS_APPROVED
                && ! (
                    $request->status === BookingScheduleRequest::STATUS_AWAITING_PAYMENT
                    && $request->payment?->status === 'success'
                )) {
                if ($request->status !== BookingScheduleRequest::STATUS_APPROVED) {
                    throw new InvalidBookingTransitionException('Approve the schedule request before confirming it.');
                }
            }

            $booking = Booking::whereKey($request->booking_id)->lockForUpdate()->firstOrFail();
            $availability = $this->evaluateAvailability($booking, $request->request_type, $request->requested_at, (int) $request->id);
            if (! $availability['available']) {
                $request->update(['status' => BookingScheduleRequest::STATUS_CONFLICT]);
                throw new BookingConflictException($availability['message']);
            }

            $clock = $request->requested_at->format('H:i');
            $updates = [
                'modified_at' => now(),
                'modification_notes' => trim(($booking->modification_notes ? $booking->modification_notes.' ' : '')
                    .$request->typeLabel().' confirmed for '.$request->requested_at->format('g:i A')),
                'total_amount' => round((float) $booking->total_amount + (float) $request->amount_due, 2),
            ];

            if ($request->isEarlyCheckIn()) {
                $updates['effective_check_in_time'] = $clock;
            } else {
                $updates['effective_check_out_time'] = $clock;
            }

            $booking->update($updates);
            $booking->refresh();
            $booking->update([
                'time_slot' => BookingRules::display($booking->effectiveCheckInClock())
                    .' Check-in · '
                    .BookingRules::display($booking->effectiveCheckOutClock())
                    .' Check-out',
            ]);

            $request->update([
                'status' => BookingScheduleRequest::STATUS_CONFIRMED,
                'approved_at' => $request->approved_at ?: now(),
            ]);

            AuditLog::log('booking_schedule_confirmed', $request);
            app(SupabaseSyncService::class)->pushBooking($booking->fresh(['payment', 'accommodationUnit', 'user']));

            if ($booking->user_id) {
                NotificationModel::notifyUser(
                    $booking->user_id,
                    'booking',
                    $request->typeLabel().' confirmed',
                    "Your {$request->typeLabel()} for {$booking->reference_no} is confirmed for "
                        .$request->requested_at->format('m/d/Y · g:i A').'.',
                    ['booking_id' => $booking->id, 'schedule_request_id' => $request->id]
                );
            }

            return $request->fresh(['payment', 'unit', 'booking']);
        });
    }

    /**
     * @return array{available: bool, message: string, alternatives: array<int, array{time: string, display: string}>}
     */
    public function evaluateAvailability(
        Booking $booking,
        string $type,
        Carbon $requestedAt,
        ?int $exceptRequestId = null
    ): array {
        $unitId = (int) $booking->accommodation_unit_id;
        $prep = BookingRules::schedulePrepHours();
        $alternatives = [];

        if ($type === BookingScheduleRequest::TYPE_EARLY_CHECK_IN) {
            $previous = $this->previousOccupant($booking);
            if ($previous) {
                $readyAt = $previous->departureAt()->copy()->addHours($prep);
                if ($requestedAt->lt($readyAt)) {
                    $alternatives = $this->suggestEarlyTimes($booking, $readyAt);
                    $msg = 'Early check-in is unavailable because another guest is still using this accommodation, or housekeeping needs time to prepare it. Please select a later check-in time.';
                    if ($alternatives !== []) {
                        $msg .= ' Earliest available suggestion: '.$alternatives[0]['display'].'.';
                    }

                    return ['available' => false, 'message' => $msg, 'alternatives' => $alternatives];
                }
            }
        } else {
            $next = $this->nextOccupant($booking);
            if ($next) {
                $mustLeaveBy = $next->arrivalAt()->copy()->subHours($prep);
                if ($requestedAt->gt($mustLeaveBy)) {
                    $alternatives = $this->suggestLateTimes($booking, $mustLeaveBy);
                    $msg = 'Late check-out is unavailable because another guest is scheduled to use this accommodation. Please select an earlier check-out time.';
                    if ($alternatives !== []) {
                        $msg .= ' Latest available suggestion: '.$alternatives[0]['display'].'.';
                    }

                    return ['available' => false, 'message' => $msg, 'alternatives' => $alternatives];
                }
            }
        }

        $holdConflict = BookingScheduleRequest::query()
            ->whereIn('status', BookingScheduleRequest::HOLD_STATUSES)
            ->where('accommodation_unit_id', $unitId)
            ->where('booking_id', '!=', $booking->id)
            ->when($exceptRequestId, fn ($q) => $q->where('id', '!=', $exceptRequestId))
            ->where('request_type', $type)
            ->whereDate('requested_at', $requestedAt->toDateString())
            ->get()
            ->contains(function (BookingScheduleRequest $other) use ($type, $requestedAt, $prep) {
                if ($type === BookingScheduleRequest::TYPE_EARLY_CHECK_IN) {
                    return $other->requested_at->lte($requestedAt->copy()->addHours($prep));
                }

                return $other->requested_at->gte($requestedAt->copy()->subHours($prep));
            });

        if ($holdConflict) {
            return [
                'available' => false,
                'message' => 'Another pending '.$this->typePhrase($type).' request already holds this accommodation around that time.',
                'alternatives' => [],
            ];
        }

        $unit = $booking->accommodationUnit;
        if ($unit && ! $unit->is_available) {
            return [
                'available' => false,
                'message' => 'This accommodation is marked unavailable (maintenance or housekeeping hold).',
                'alternatives' => [],
            ];
        }

        return [
            'available' => true,
            'message' => $type === BookingScheduleRequest::TYPE_EARLY_CHECK_IN
                ? 'Early check-in is available for the requested time.'
                : 'Late check-out is available for the requested time.',
            'alternatives' => [],
        ];
    }

    private function previousOccupant(Booking $booking): ?Booking
    {
        $unitId = (int) $booking->accommodation_unit_id;
        $checkIn = $booking->checkInDate()->toDateString();

        return Booking::query()
            ->whereIn('status', Booking::ACTIVE_STATUSES)
            ->where('id', '!=', $booking->id)
            ->where('accommodation_unit_id', $unitId)
            ->whereDate('check_out_date', $checkIn)
            ->orderByDesc('check_out_date')
            ->first();
    }

    private function nextOccupant(Booking $booking): ?Booking
    {
        $unitId = (int) $booking->accommodation_unit_id;
        $checkOut = $booking->checkOutDate()->toDateString();

        return Booking::query()
            ->whereIn('status', Booking::ACTIVE_STATUSES)
            ->where('id', '!=', $booking->id)
            ->where('accommodation_unit_id', $unitId)
            ->whereDate('check_in_date', $checkOut)
            ->orderBy('check_in_date')
            ->first();
    }

    /**
     * @return array<int, array{time: string, display: string}>
     */
    private function suggestEarlyTimes(Booking $booking, Carbon $readyAt): array
    {
        $standard = $booking->arrivalAt();
        $earliest = Carbon::parse($booking->checkInDate()->format('Y-m-d').' '.BookingRules::earliestCheckInTime());
        $start = $readyAt->copy()->max($earliest);
        $suggestions = [];
        for ($t = $start->copy()->ceilHour(); $t->lt($standard); $t->addHour()) {
            $suggestions[] = [
                'time' => $t->format('H:i'),
                'display' => $t->format('g:i A'),
            ];
            if (count($suggestions) >= 4) {
                break;
            }
        }

        return $suggestions;
    }

    /**
     * @return array<int, array{time: string, display: string}>
     */
    private function suggestLateTimes(Booking $booking, Carbon $mustLeaveBy): array
    {
        $standard = $booking->departureAt();
        $latest = Carbon::parse($booking->checkOutDate()->format('Y-m-d').' '.BookingRules::latestCheckOutTime());
        $end = $mustLeaveBy->copy()->min($latest);
        $suggestions = [];
        for ($t = $standard->copy()->addHour(); $t->lte($end); $t->addHour()) {
            $suggestions[] = [
                'time' => $t->format('H:i'),
                'display' => $t->format('g:i A'),
            ];
            if (count($suggestions) >= 4) {
                break;
            }
        }

        return array_reverse($suggestions);
    }

    /**
     * @throws InvalidBookingTransitionException
     */
    private function resolveRequestedAt(Booking $booking, string $type, string $requestedTime): Carbon
    {
        $clock = $this->normaliseClock($requestedTime);
        if ($type === BookingScheduleRequest::TYPE_EARLY_CHECK_IN) {
            $date = $booking->checkInDate()->format('Y-m-d');
            $requested = Carbon::parse($date.' '.$clock);
            $standard = $booking->arrivalAt();
            $earliest = Carbon::parse($date.' '.BookingRules::earliestCheckInTime());
            if ($requested->gte($standard)) {
                throw new InvalidBookingTransitionException('Choose a check-in time earlier than the standard '.$standard->format('g:i A').'.');
            }
            if ($requested->lt($earliest)) {
                throw new InvalidBookingTransitionException('The earliest permitted check-in is '.BookingRules::display(BookingRules::earliestCheckInTime()).'.');
            }
        } else {
            $date = $booking->checkOutDate()->format('Y-m-d');
            $requested = Carbon::parse($date.' '.$clock);
            $standard = $booking->departureAt();
            $latest = Carbon::parse($date.' '.BookingRules::latestCheckOutTime());
            if ($requested->lte($standard)) {
                throw new InvalidBookingTransitionException('Choose a check-out time later than the standard '.$standard->format('g:i A').'.');
            }
            if ($requested->gt($latest)) {
                throw new InvalidBookingTransitionException('The latest permitted check-out is '.BookingRules::display(BookingRules::latestCheckOutTime()).'.');
            }
        }

        $hours = abs($requested->floatDiffInHours($standard));
        $max = BookingRules::scheduleMaxExtraHours();
        if ($hours > $max + 0.001) {
            throw new InvalidBookingTransitionException("Schedule changes cannot exceed {$max} hour(s).");
        }

        return $requested;
    }

    private function billableHours(string $type, Carbon $original, Carbon $requested): float
    {
        $raw = abs($requested->floatDiffInHours($original));
        $hours = max(BookingRules::scheduleMinChargeableHours(), (float) ceil($raw - 0.0001));

        return round(min($hours, BookingRules::scheduleMaxExtraHours()), 2);
    }

    private function normaliseClock(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value)) {
            return $value;
        }
        try {
            return Carbon::parse($value)->format('H:i');
        } catch (\Throwable) {
            throw new InvalidBookingTransitionException('Enter a valid time.');
        }
    }

    private function typePhrase(string $type): string
    {
        return $type === BookingScheduleRequest::TYPE_EARLY_CHECK_IN ? 'early check-in' : 'late check-out';
    }
}
