<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BookingConflictException;
use App\Exceptions\InvalidBookingTransitionException;
use App\Http\Controllers\Controller;
use App\Models\AccommodationUnit;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingExtension;
use App\Models\BookingScheduleRequest;
use App\Models\CapacitySchedule;
use App\Models\NotificationModel;
use App\Models\PaymentMethod;
use App\Services\BookingExtensionService;
use App\Services\BookingScheduleRequestService;
use App\Services\BookingService;
use App\Services\PaymentProofService;
use App\Services\XenditService;
use App\Support\PortalSites;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BookingController extends Controller
{
    public function __construct(
        private BookingService $bookings,
        private BookingExtensionService $extensions,
        private BookingScheduleRequestService $scheduleRequests,
    ) {}

    public function myBookings(Request $request)
    {
        $bookings = Booking::with([
            'accommodationUnit',
            'payment',
            'review',
            'activities',
            'extensions.payment',
            'extensions.requestedUnit',
            'scheduleRequests.payment',
            'housekeepingRequests' => fn ($q) => $q->latest()->limit(8),
        ])
            ->where('user_id', $request->user()->id)
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        $expiration = app(\App\Services\ExpirationService::class);
        $bookings->getCollection()->each(function (Booking $booking) use ($expiration) {
            $this->withPaymentState($booking, $booking->isGroupLead());
            $booking->setAttribute('hold_countdown', $expiration->countdownPayload($booking->hold_expires_at, $booking->status));
            $booking->setAttribute('eligible_extend', $this->extensions->isEligible($booking));
            $booking->setAttribute(
                'eligible_early_check_in',
                $this->scheduleRequests->isEligible($booking, BookingScheduleRequest::TYPE_EARLY_CHECK_IN)
            );
            $booking->setAttribute(
                'eligible_late_check_out',
                $this->scheduleRequests->isEligible($booking, BookingScheduleRequest::TYPE_LATE_CHECK_OUT)
            );
            $booking->setAttribute(
                'extensions_countdown',
                $booking->extensions->map(fn ($ext) => [
                    'id' => $ext->id,
                    'status' => $ext->status,
                    'countdown' => $expiration->countdownPayload($ext->hold_expires_at, $ext->status),
                ])->values()
            );

            $booking->extensions->each(function (BookingExtension $ext) {
                $ext->setAttribute('status_label', $ext->statusLabel());
                $ext->setAttribute('is_open', $ext->isOpen());
                $ext->setAttribute('is_transfer', $ext->isTransfer());
            });
            $booking->scheduleRequests->each(function (BookingScheduleRequest $sched) {
                $sched->setAttribute('status_label', $sched->statusLabel());
                $sched->setAttribute('type_label', $sched->typeLabel());
                $sched->setAttribute('is_open', $sched->isOpen());
            });
            $this->attachHousekeepingAttributes($booking);
            $booking->setAttribute(
                'can_review',
                in_array($booking->status, [Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED], true) && ! $booking->review
            );
        });

        return response()->json($bookings);
    }

    private function withPaymentState(Booking $booking, bool $group = true): Booking
    {
        if ($booking->payment) {
            $booking->payment->setRelation('booking', $booking);
            $booking->setAttribute('payment_state', app(PaymentProofService::class)->state($booking->payment));
        }

        return $booking->setAttribute('cancellation_request', $booking->cancellationRequest()?->payload())
            ->setAttribute('refund_request', $booking->latestRefundRequest()->first()?->financialPayload())
            ->setAttribute('legacy_payment_status', $booking->payment_status)
            ->forceFill($booking->financialSummary($group));
    }

    private function attachHousekeepingAttributes(Booking $booking): Booking
    {
        $booking->housekeepingRequests->each(function ($req) {
            $req->setAttribute('service_label', $req->serviceLabel());
            $req->setAttribute('is_open', $req->isOpen());
        });

        $booking->setAttribute(
            'eligible_housekeeping',
            (bool) ($booking->accommodation_unit_id && (
                in_array($booking->status, [Booking::STATUS_CHECKED_IN, 'check_in'], true)
                || $booking->listStage() === 'check_in'
                || (in_array($booking->status, [Booking::STATUS_PAID, Booking::STATUS_CHECKED_IN], true)
                    && optional($booking->checkInDate())->lte(now()->endOfDay())
                    && ! $booking->stayHasEnded())
            ))
        );

        return $booking;
    }

    private function validateReferenceBeforeBooking(Request $request): ?string
    {
        $rawRef = trim((string) $request->input('reference_number', ''));
        if ($rawRef === '') {
            return null;
        }
        $method = (string) $request->input('payment_method', 'gcash');
        if ($err = PaymentMethod::referenceError($method, $rawRef)) {
            return $err;
        }
        $normalised = PaymentMethod::normaliseReference($method, $rawRef);
        $used = \App\Models\Payment::query()
            ->where(fn ($q) => $q->where('transaction_id', $normalised)->orWhere('metadata->guest_proof->reference', $normalised))
            ->exists();
        if ($used) {
            return 'This reference number was already used for another payment. Check your receipt and enter the reference for this payment.';
        }

        return null;
    }

    /** The Xendit page link for a booking paid online, so the app can open it right away. */
    private function checkoutUrlFor(Booking $booking): ?string
    {
        $payment = $booking->payment;
        $xendit = app(XenditService::class);
        if (! $payment || ! $xendit->isXenditPayment($payment) || ! $xendit->configured()) {
            return null;
        }

        $back = fn (string $result) => PortalSites::clientUrl(route('mobile.payment-return', ['result' => $result], false));

        try {
            return $xendit->checkoutUrl($payment, $back('paid'), $back('cancelled'));
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    public function store(Request $request)
    {
        $maxDate = \App\Support\BookingRules::maxBookingDateString();
        $maxDateLabel = \App\Support\BookingRules::maxBookingDateDisplay();
        $request->validate([
            'accommodation_unit_id' => 'bail|required|integer|exists:accommodation_units,id',
            'booking_date'          => "required|date|after:today|before_or_equal:{$maxDate}",
            'check_out_date'        => "nullable|date|after:booking_date|before_or_equal:{$maxDate}",
            'stay_type'             => 'nullable|in:night,hour',
            'hours_count'           => 'required_if:stay_type,hour|nullable|integer|min:1|max:12',
            'hour_start'            => ['required_if:stay_type,hour', 'nullable', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/'],
            'guests_count'          => 'required|integer|min:1|max:50',
            'adults'                => 'nullable|integer|min:1|max:50',
            'children'              => 'nullable|integer|min:0|max:50',
            'special_requests'      => 'nullable|string|max:1000',
            'activity_ids'          => 'nullable|array|max:12',
            'activity_ids.*'        => 'bail|integer|exists:resort_activities,id',
            'activity_people'       => 'nullable|array|max:12',
            'activity_people.*'     => 'nullable|integer|min:1|max:500',
            'discount_id'           => 'nullable|integer|exists:discounts,id',
            'promo_code'            => 'nullable|string|max:40',
            'discount_id_name'      => 'nullable|string|max:120',
            'discount_id_number'    => 'nullable|string|max:80',
            'discount_id_proof'     => 'nullable|image|mimes:jpg,jpeg,png,webp|max:8192',
            'payment_method'        => PaymentMethod::methodRule(false),
        ] + PaymentMethod::extraRules($request->input('payment_method'), false), [
            'booking_date.after'             => 'Online reservations must be booked at least 1 day in advance. The earliest available check-in date is tomorrow ('.now()->addDay()->format('m/d/Y').').',
            'check_in_date.after'            => 'Online reservations must be booked at least 1 day in advance. The earliest available check-in date is tomorrow ('.now()->addDay()->format('m/d/Y').').',
            'booking_date.before_or_equal'   => "Reservations can only be booked up to 1 year in advance (latest date: {$maxDateLabel}).",
            'check_in_date.before_or_equal'  => "Reservations can only be booked up to 1 year in advance (latest date: {$maxDateLabel}).",
            'check_out_date.before_or_equal' => "Check-out cannot be more than 1 year from today (latest date: {$maxDateLabel}).",
        ]);

        $user = $request->user();
        if (!$user->isTourist()) {
            return response()->json(['error' => 'Only guest accounts can create online reservations.'], 403);
        }

        if ($refError = $this->validateReferenceBeforeBooking($request)) {
            return response()->json(['error' => $refError, 'message' => $refError], 422);
        }

        $unit = AccommodationUnit::findOrFail($request->accommodation_unit_id);

        // Validate optional discount (ID proof or promo code) identically to the web portal.
        $discountId = null;
        $discountIdName = null;
        $discountIdNumber = null;
        $discountIdProofPath = null;
        $rawDiscountId = $request->input('discount_id');
        $rawPromoCode = trim((string) $request->input('promo_code', ''));

        if ($rawDiscountId || $rawPromoCode !== '') {
            $discount = $rawDiscountId
                ? \App\Models\Discount::query()->where('is_active', true)->find($rawDiscountId)
                : \App\Models\Discount::query()->where('is_active', true)->whereRaw('UPPER(code) = ?', [strtoupper($rawPromoCode)])->first();

            if (! $discount || ! $discount->isCurrentlyValid()) {
                return response()->json([
                    'message' => 'The selected discount or promo code is not active.',
                    'errors' => ['discount_id' => ['The selected discount or promo code is not active.']],
                ], 422);
            }
            if ($discount->code && strtoupper($rawPromoCode) !== strtoupper($discount->code)) {
                return response()->json([
                    'message' => 'Please enter the exact promo code for '.$discount->name.'.',
                    'errors' => ['promo_code' => ['Please enter the exact promo code for '.$discount->name.'.']],
                ], 422);
            }
            if ($discount->requires_id) {
                $discountIdName = trim((string) $request->input('discount_id_name', ''));
                $discountIdNumber = trim((string) $request->input('discount_id_number', ''));
                if ($discountIdName === '' || $discountIdNumber === '' || ! $request->hasFile('discount_id_proof')) {
                    return response()->json([
                        'message' => $discount->name.' requires your ID holder name, ID number, and a clear photo of your valid ID.',
                        'errors' => ['discount_id_proof' => [$discount->name.' requires your ID holder name, ID number, and a clear photo of your valid ID.']],
                    ], 422);
                }
                $discountIdProofPath = $request->file('discount_id_proof')->store('discount-proofs', 'public');
            }
            $discountId = $discount->id;
        }

        try {
            $booking = $this->bookings->createRegular([
                'unit'                    => $unit,
                'check_in'                => $request->booking_date,
                'check_out'               => $request->check_out_date,
                'stay_type'               => $request->input('stay_type', 'night'),
                'hours_count'             => $request->input('hours_count'),
                'hour_start'              => $request->input('hour_start'),
                'guests_count'            => $request->guests_count,
                'adults'                  => $request->input('adults'),
                'children'                => $request->input('children'),
                'user_id'                 => $user->id,
                'special_requests'        => $request->special_requests,
                'activity_ids'            => $request->input('activity_ids', []),
                'activity_people'         => $request->input('activity_people', []),
                'discount_id'             => $discountId,
                'discount_holder_name'    => $discountIdName,
                'discount_id_number'      => $discountIdNumber,
                'discount_proof_path'     => $discountIdProofPath,
                'payment_method'          => $request->input('payment_method', 'gcash'),
                'payment_plan'            => $request->input('payment_plan', 'full'),
                'gcash_method'            => $request->input('gcash_method', 'receipt'),
                'card_last_four'          => PaymentMethod::isCard($request->input('payment_method')) ? $request->input('card_last_four') : null,
                'booking_source'          => 'online',
            ]);
        } catch (BookingConflictException $e) {
            return response()->json(['error' => $e->getMessage()], 409);
        }

        if (PaymentMethod::isCard($request->input('payment_method')) && ! $request->hasFile('proof_image') && ! $request->filled('reference_number')) {
            if ($cardPayment = $booking->payment()->first()) {
                $this->bookings->completeCardPayment($cardPayment, $request->input('card_last_four'), $user->name);
            }
            $booking->refresh();
        }

        AuditLog::log('booking_created_by_tourist', $booking, null, $booking->toArray());

        NotificationModel::notifyUser(
            $user->id,
            'booking',
            'Reservation Submitted',
            "Your reservation for {$unit->unit_number} ({$booking->reference_no}) has been received. Please complete payment to secure your stay.",
            ['booking_id' => $booking->id, 'reference_no' => $booking->reference_no]
        );
        NotificationModel::notifyAdminsAndStaffIf(
            \App\Support\BookingRules::notifyNewBooking(),
            'booking',
            'New Reservation Received',
            $booking->isHourly()
                ? "{$user->name} reserved {$unit->unit_number} on " . $booking->checkInDate()->format('m/d/Y') . " {$booking->time_slot} (Ref: {$booking->reference_no})."
                : "{$user->name} reserved {$unit->unit_number} from " . $booking->checkInDate()->format('m/d/Y') . ' to ' . $booking->checkOutDate()->format('m/d/Y') . " (Ref: {$booking->reference_no}).",
            ['booking_id' => $booking->id, 'reference_no' => $booking->reference_no]
        );

        $booking->load(['accommodationUnit', 'payment', 'activities']);
        $cardSettled = PaymentMethod::isCard($request->input('payment_method')) && $booking->payment?->status === 'success';

        return response()->json([
            'booking' => $this->withPaymentState($booking),
            'checkout_url' => $cardSettled ? null : $this->checkoutUrlFor($booking),
            'message' => $cardSettled
                ? 'Booking confirmed! Your Card payment was automatically credited to the Admin Card (Ref: '.$booking->payment->transaction_id.').'
                : 'Booking created successfully. Please proceed to payment.',
        ], 201);
    }

    public function storeSpecial(Request $request)
    {
        $maxDate = \App\Support\BookingRules::maxBookingDateString();
        $maxDateLabel = \App\Support\BookingRules::maxBookingDateDisplay();
        $request->validate([
            'check_in_date'    => "required|date|after:today|before_or_equal:{$maxDate}",
            'check_out_date'   => "required|date|after:check_in_date|before_or_equal:{$maxDate}",
            'guests_count'     => 'required|integer|min:1|max:'.\App\Models\CapacitySchedule::visitorCap(),
            'special_requests' => 'nullable|string|max:1000',
            'activity_ids'     => 'nullable|array|max:12',
            'activity_ids.*'   => 'bail|integer|exists:resort_activities,id',
            'activity_people'  => 'nullable|array|max:12',
            'activity_people.*' => 'nullable|integer|min:1|max:500',
            'payment_method'   => PaymentMethod::methodRule(),
        ] + PaymentMethod::extraRules($request->input('payment_method'), false), [
            'booking_date.after'             => 'Online reservations must be booked at least 1 day in advance. The earliest available check-in date is tomorrow ('.now()->addDay()->format('m/d/Y').').',
            'check_in_date.after'            => 'Online reservations must be booked at least 1 day in advance. The earliest available check-in date is tomorrow ('.now()->addDay()->format('m/d/Y').').',
            'booking_date.before_or_equal'   => "Reservations can only be booked up to 1 year in advance (latest date: {$maxDateLabel}).",
            'check_in_date.before_or_equal'  => "Reservations can only be booked up to 1 year in advance (latest date: {$maxDateLabel}).",
            'check_out_date.before_or_equal' => "Check-out cannot be more than 1 year from today (latest date: {$maxDateLabel}).",
        ]);

        $user = $request->user();
        if (!$user->isTourist()) {
            return response()->json(['error' => 'Only guest accounts can create online reservations.'], 403);
        }

        if ($refError = $this->validateReferenceBeforeBooking($request)) {
            return response()->json(['error' => $refError, 'message' => $refError], 422);
        }

        try {
            $booking = $this->bookings->createSpecialResort([
                'check_in'         => $request->check_in_date,
                'check_out'        => $request->check_out_date,
                'guests_count'     => $request->guests_count,
                'user_id'          => $user->id,
                'special_requests' => $request->special_requests,
                'payment_method'   => $request->payment_method,
                'payment_plan'     => $request->input('payment_plan', 'full'),
                'gcash_method'     => $request->input('gcash_method', 'receipt'),
                'card_last_four'   => PaymentMethod::isCard($request->payment_method) ? $request->card_last_four : null,
            ]);
        } catch (BookingConflictException $e) {
            return response()->json(['error' => $e->getMessage()], 409);
        }

        if (PaymentMethod::isCard($request->payment_method) && ! $request->hasFile('proof_image') && ! $request->filled('reference_number')) {
            if ($cardPayment = $booking->payment()->first()) {
                $this->bookings->completeCardPayment($cardPayment, $request->input('card_last_four'), $user->name);
            }
            $booking->refresh();
        }

        AuditLog::log('special_resort_booking_requested', $booking, null, $booking->toArray());

        NotificationModel::notifyUser(
            $user->id,
            'booking',
            'Exclusive Resort Booking Submitted',
            "Your exclusive full-resort booking request ({$booking->reference_no}) was submitted. Management will review and confirm availability.",
            ['booking_id' => $booking->id, 'reference_no' => $booking->reference_no]
        );
        NotificationModel::notifyAdminsAndStaff(
            'booking',
            'New Exclusive Resort Booking Request',
            "{$user->name} requested exclusive full-resort booking for {$booking->checkInDate()->format('m/d/Y')} to {$booking->checkOutDate()->format('m/d/Y')} ({$booking->nights_count} nights).",
            ['booking_id' => $booking->id, 'reference_no' => $booking->reference_no]
        );

        $booking->load(['accommodationUnit', 'payment', 'activities']);
        $cardSettled = PaymentMethod::isCard($request->payment_method) && $booking->payment?->status === 'success';

        return response()->json([
            'booking' => $this->withPaymentState($booking),
            'checkout_url' => $cardSettled ? null : $this->checkoutUrlFor($booking),
            'message' => $cardSettled
                ? 'Exclusive full-resort request submitted and Card payment credited to the Admin Card (Ref: '.$booking->payment->transaction_id.'). Management will review your dates.'
                : 'Exclusive full-resort request submitted. Management will review it.',
        ], 201);
    }

    public function modify(Request $request, Booking $booking)
    {
        if ($request->hasAny(['quote_token', 'idempotency_key', 'remove_booking_ids', 'accommodations', 'guest_assignments']) || $request->hasHeader('Idempotency-Key')) {
            return app(\App\Http\Controllers\BookingChangeController::class)->commit(
                $request, $booking, app(\App\Services\BookingChangeService::class)
            );
        }

        Gate::authorize('modify', $booking);

        $currentUnitId = $booking->accommodation_unit_id;
        $request->validate([
            'new_accommodation_unit_id' => [
                'bail',
                'required',
                'integer',
                'exists:accommodation_units,id',
                function ($attribute, $value, $fail) use ($currentUnitId) {
                    if ((int) $value === (int) $currentUnitId) {
                        $fail('Please select a different room or cottage.');
                    }
                },
            ],
            'modification_notes' => 'nullable|string|max:500',
            'payment_timing' => 'nullable|in:pay_now,pay_later',
        ]);

        $newUnit = AccommodationUnit::findOrFail($request->new_accommodation_unit_id);
        $paymentTiming = $request->input('payment_timing');

        try {
            $result = $this->bookings->changeUnit($booking, $newUnit, $request->modification_notes);
            $booking = $result['booking'];
            $priceDiff = $result['price_diff'];
        } catch (BookingConflictException|InvalidBookingTransitionException $e) {
            return response()->json(['error' => $e->getMessage()], 409);
        }

        if ($priceDiff > 0 && $paymentTiming === 'pay_later') {
            $pendingPayment = $booking->payment()->first();
            if ($pendingPayment && $pendingPayment->status === 'pending') {
                $meta = $pendingPayment->metadata ?? [];
                $meta['payment_timing'] = 'pay_later';
                $meta['chosen_at_checkout'] = now()->toDateTimeString();
                $pendingPayment->update([
                    'gateway' => 'cash',
                    'payment_channel' => 'cash',
                    'is_cash_on_arrival' => true,
                    'metadata' => $meta,
                ]);
            }
        }

        NotificationModel::notifyUser(
            $booking->user_id,
            'booking',
            'Reservation Modified',
            "Your booking {$booking->reference_no} has been switched to {$newUnit->unit_number}."
                .($priceDiff > 0 && $paymentTiming === 'pay_later' ? ' Pay Later selected — settle the balance at the front desk upon arrival.' : ''),
            ['booking_id' => $booking->id]
        );
        NotificationModel::notifyAdminsAndStaff(
            'booking',
            'Booking Modified by Guest',
            $request->user()->name . " switched booking {$booking->reference_no} to {$newUnit->unit_number}."
                .($priceDiff > 0 && $paymentTiming === 'pay_later' ? ' (Pay Later at resort)' : ''),
            ['booking_id' => $booking->id]
        );

        return response()->json([
            'booking' => $booking->load(['accommodationUnit', 'payment']),
            'price_diff' => $priceDiff,
            'payment_timing' => $paymentTiming ?: ($priceDiff > 0 ? 'pay_now' : null),
            'message' => $priceDiff > 0 && $paymentTiming === 'pay_later'
                ? "Booking changed to {$newUnit->unit_number}. Pay Later selected — settle the balance at the resort front desk."
                : "Booking changed to {$newUnit->unit_number}.",
        ]);
    }

    public function show(Request $request, Booking $booking)
    {
        Gate::authorize('view', $booking);

        $booking->load(['accommodationUnit', 'payment', 'review', 'activities', 'housekeepingRequests']);

        if ($request->user()->isAdmin() || $request->user()->isStaff()) {
            $booking->load('user');
        }

        $this->attachHousekeepingAttributes($booking);

        return response()->json($this->withPaymentState($booking));
    }

    public function update(Request $request, Booking $booking)
    {
        Gate::authorize('manage', $booking);

        $request->validate([
            'status'              => 'required|in:' . implode(',', Booking::STATUSES),
            'cancellation_reason' => 'required_if:status,cancelled|nullable|string|max:255',
        ]);

        try {
            $booking = $this->bookings->changeStatus($booking, $request->status, [
                'reason' => $request->cancellation_reason,
            ]);
        } catch (InvalidBookingTransitionException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (BookingConflictException $e) {
            return response()->json(['error' => $e->getMessage()], 409);
        }

        $this->bookings->notifyGuestOfStatus($booking);

        return response()->json([
            'booking' => $booking->load(['user', 'accommodationUnit', 'payment']),
            'message' => 'Booking updated successfully.',
        ]);
    }

    public function previewCancel(Booking $booking)
    {
        Gate::authorize('cancel', $booking);

        return response()->json($this->bookings->previewCancellation($booking));
    }

    public function cancel(Request $request, Booking $booking, \App\Services\CancellationRequestService $cancellations)
    {
        Gate::authorize('cancel', $booking);

        $data = $request->validate([
            'reason' => 'nullable|string|max:500',
            'cancellation_reason' => 'nullable|string|max:500',
            'refund_method' => 'nullable|in:gcash,gotyme,bank,cash,resort_credit',
            'recipient_name' => 'nullable|string|max:120',
            'recipient_account' => 'nullable|string|max:120',
            'request_force_majeure' => 'nullable|boolean',
        ]);

        try {
            $cancellation = $cancellations->submit($booking, $request->user(), $data['reason'] ?? $data['cancellation_reason'] ?? null,
                \Illuminate\Support\Arr::except($data, ['reason', 'cancellation_reason']));
        } catch (InvalidBookingTransitionException $e) {
            return response()->json(['code' => 'action_unavailable', 'message' => $e->getMessage()], 409);
        }

        return response()->json([
            'message' => 'Your cancellation request has been submitted. Your reservation remains active until the request is approved.',
            'cancellation_request' => $cancellation->payload(),
        ], 202);
    }

    public function previewExtension(Request $request, Booking $booking)
    {
        Gate::authorize('extend', $booking);

        $data = $request->validate([
            'new_check_out' => 'required|date',
            'requested_unit_id' => 'nullable|integer|exists:accommodation_units,id',
        ]);

        try {
            $preview = $this->extensions->preview(
                $booking,
                $data['new_check_out'],
                isset($data['requested_unit_id']) ? (int) $data['requested_unit_id'] : null
            );
        } catch (InvalidBookingTransitionException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        } catch (BookingConflictException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 409);
        }

        return response()->json(['ok' => true] + $preview);
    }

    public function storeExtension(Request $request, Booking $booking)
    {
        Gate::authorize('extend', $booking);
        $maxDateLabel = \App\Support\BookingRules::maxBookingDateDisplay();

        $data = $request->validate([
            'new_check_out' => 'required|date',
            'requested_unit_id' => 'nullable|integer|exists:accommodation_units,id',
            'payment_method' => PaymentMethod::methodRule(false),
            'notes' => 'nullable|string|max:500',
            'confirm_transfer' => 'nullable|boolean',
        ] + PaymentMethod::extraRules($request->input('payment_method'), false), [
            'booking_date.after'             => 'Online reservations must be booked at least 1 day in advance. The earliest available check-in date is tomorrow ('.now()->addDay()->format('m/d/Y').').',
            'check_in_date.after'            => 'Online reservations must be booked at least 1 day in advance. The earliest available check-in date is tomorrow ('.now()->addDay()->format('m/d/Y').').',
            'booking_date.before_or_equal'   => "Reservations can only be booked up to 1 year in advance (latest date: {$maxDateLabel}).",
            'check_in_date.before_or_equal'  => "Reservations can only be booked up to 1 year in advance (latest date: {$maxDateLabel}).",
            'check_out_date.before_or_equal' => "Check-out cannot be more than 1 year from today (latest date: {$maxDateLabel}).",
        ]);

        try {
            $preview = $this->extensions->preview(
                $booking,
                $data['new_check_out'],
                isset($data['requested_unit_id']) ? (int) $data['requested_unit_id'] : null
            );
            if ($preview['is_transfer'] && ! $request->boolean('confirm_transfer')) {
                return response()->json([
                    'ok' => false,
                    'error' => 'Confirm the accommodation transfer before submitting.',
                    'preview' => $preview,
                ], 422);
            }

            $extension = $this->extensions->submit(
                $booking,
                $data['new_check_out'],
                isset($data['requested_unit_id']) ? (int) $data['requested_unit_id'] : null,
                $data['payment_method'] ?? null,
                $data['notes'] ?? null,
                $request->user()
            );
        } catch (InvalidBookingTransitionException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        } catch (BookingConflictException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 409);
        }

        if ($extension->payment && PaymentMethod::isCard($request->input('payment_method', $extension->payment->gateway)) && ! $request->hasFile('proof_image') && ! $request->filled('reference_number')) {
            $this->bookings->completeCardPayment($extension->payment, $request->input('card_last_four'), $request->user()?->name);
        } elseif ($extension->payment && (PaymentMethod::needsProof($request->input('payment_method', $extension->payment->gateway)) || (PaymentMethod::isCard($request->input('payment_method', $extension->payment->gateway)) && ($request->hasFile('proof_image') || $request->filled('reference_number'))))) {
            $updates = [];
            if ($request->hasFile('proof_image')) {
                $updates['proof_path'] = $request->file('proof_image')->store('payments', 'public');
            }
            $reference = trim((string) $request->input('reference_number'));
            if ($reference !== '') {
                $updates['transaction_id'] = PaymentMethod::normaliseReference(
                    (string) ($request->input('payment_method') ?: $extension->payment->gateway),
                    $reference
                );
            }
            if ($updates !== []) {
                $extension->payment->update($updates);
                if ($extension->status === BookingExtension::STATUS_AWAITING_PAYMENT) {
                    $extension->update(['status' => BookingExtension::STATUS_UNDER_REVIEW]);
                }
            }
        }

        return response()->json([
            'ok' => true,
            'extension' => $extension->fresh(['payment', 'requestedUnit', 'originalUnit']),
            'message' => 'Extension request submitted.',
        ], 201);
    }

    public function listExtensions(Request $request, Booking $booking)
    {
        Gate::authorize('view', $booking);

        $extensions = $booking->extensions()
            ->with(['payment', 'requestedUnit', 'originalUnit'])
            ->latest('id')
            ->get();

        return response()->json([
            'booking_id' => $booking->id,
            'eligible' => $this->extensions->isEligible($booking),
            'extensions' => $extensions,
        ]);
    }

    public function cancelExtension(Request $request, BookingExtension $extension)
    {
        $extension->loadMissing('booking');
        if ($extension->booking) {
            Gate::authorize('extend', $extension->booking);
        }

        try {
            $extension = $this->extensions->cancelByGuest($extension, $request->user());
        } catch (InvalidBookingTransitionException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }

        return response()->json([
            'ok' => true,
            'extension' => $extension,
            'message' => 'Extension request cancelled.',
        ]);
    }

    public function previewScheduleRequest(Request $request, Booking $booking)
    {
        Gate::authorize('adjustSchedule', $booking);

        $data = $request->validate([
            'request_type' => 'required|in:early_check_in,late_check_out',
            'requested_time' => 'required|string|max:20',
        ]);

        try {
            $preview = $this->scheduleRequests->preview($booking, $data['request_type'], $data['requested_time']);
        } catch (InvalidBookingTransitionException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        } catch (BookingConflictException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 409);
        }

        return response()->json(['ok' => true] + $preview);
    }

    public function storeScheduleRequest(Request $request, Booking $booking)
    {
        Gate::authorize('adjustSchedule', $booking);

        $data = $request->validate([
            'request_type' => 'required|in:early_check_in,late_check_out',
            'requested_time' => 'required|string|max:20',
            'payment_method' => PaymentMethod::methodRule(false),
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            $schedule = $this->scheduleRequests->submit(
                $booking,
                $data['request_type'],
                $data['requested_time'],
                $data['payment_method'] ?? null,
                $data['notes'] ?? null,
                $request->user()
            );
        } catch (InvalidBookingTransitionException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        } catch (BookingConflictException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 409);
        }

        if ($schedule->payment && PaymentMethod::isCard($request->input('payment_method', $schedule->payment->gateway)) && ! $request->hasFile('proof_image') && ! $request->filled('reference_number')) {
            $this->bookings->completeCardPayment($schedule->payment, $request->input('card_last_four'), $request->user()?->name);
        }

        return response()->json([
            'ok' => true,
            'schedule_request' => $schedule->fresh()->load(['payment', 'unit']),
            'message' => 'Schedule request submitted.',
        ], 201);
    }

    public function listScheduleRequests(Request $request, Booking $booking)
    {
        Gate::authorize('view', $booking);

        return response()->json([
            'booking_id' => $booking->id,
            'eligible_early_check_in' => $this->scheduleRequests->isEligible($booking, BookingScheduleRequest::TYPE_EARLY_CHECK_IN),
            'eligible_late_check_out' => $this->scheduleRequests->isEligible($booking, BookingScheduleRequest::TYPE_LATE_CHECK_OUT),
            'schedule_requests' => $booking->scheduleRequests()->with(['payment', 'unit'])->latest('id')->get(),
        ]);
    }

    public function cancelScheduleRequest(Request $request, BookingScheduleRequest $scheduleRequest)
    {
        $scheduleRequest->loadMissing('booking');
        if ($scheduleRequest->booking) {
            Gate::authorize('adjustSchedule', $scheduleRequest->booking);
        }

        try {
            $scheduleRequest = $this->scheduleRequests->cancelByGuest($scheduleRequest, $request->user());
        } catch (InvalidBookingTransitionException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }

        return response()->json([
            'ok' => true,
            'schedule_request' => $scheduleRequest,
            'message' => 'Schedule request cancelled.',
        ]);
    }

    /**
     * Public month view of daily visitor capacity (aggregate only).
     */
    public function availability(Request $request)
    {
        $request->validate(['month' => 'sometimes|date_format:Y-m']);

        $startDate = Carbon::createFromFormat('Y-m', $request->month ?? now()->format('Y-m'))->startOfMonth();
        $endDate   = $startDate->copy()->endOfMonth();

        $capacities = CapacitySchedule::whereBetween('date', [$startDate, $endDate])
            ->get()
            ->keyBy(fn ($c) => $c->date->format('Y-m-d'));

        $availability = [];
        for ($date = $startDate->copy(); $date->lte($endDate); $date->addDay()) {
            $key      = $date->format('Y-m-d');
            $capacity = $capacities->get($key);
            $current  = $capacity ? (int) $capacity->current_count : 0;
            $max      = CapacitySchedule::visitorCap();
            $util     = $max > 0 ? ($current / $max) * 100 : 0;

            $availability[] = [
                'date'          => $key,
                'status'        => $util >= 100 ? 'full' : ($util >= 70 ? 'limited' : 'available'),
                'current_count' => $current,
                'max_capacity'  => $max,
                'utilization'   => round($util, 1),
            ];
        }

        return response()->json($availability);
    }
}
