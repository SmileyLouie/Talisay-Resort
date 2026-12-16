<?php

namespace App\Http\Controllers;

use App\Exceptions\BookingConflictException;
use App\Exceptions\InvalidBookingTransitionException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\AccommodationUnit;
use App\Models\NotificationModel;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Review;
use App\Models\BookingExtension;
use App\Models\BookingScheduleRequest;
use App\Services\BookingExtensionService;
use App\Services\BookingScheduleRequestService;
use App\Services\BookingService;
use App\Services\HousekeepingService;
use App\Services\PaymentProofService;
use App\Services\XenditService;
use App\Support\HousekeepingCatalog;
use App\Support\PortalSites;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class WebTouristPortalController extends WebControllers
{
    private const TERMS_MESSAGE = ['agree_terms.accepted' => 'Please read and agree to the Terms & Conditions before booking.'];

    public function __construct(
        private BookingService $bookings,
        private BookingExtensionService $extensions,
        private BookingScheduleRequestService $scheduleRequests,
        private HousekeepingService $housekeeping,
    ) {}

    public function dashboard()
    {
        // The public homepage is the client home. This address only exists for old links.
        return redirect()->route('home');
    }

    public function bookings()
    {
        $user = Auth::user();

        $xendit = app(XenditService::class);
        Payment::query()
            ->where('status', 'pending')
            ->where('metadata', 'like', '%"session_id"%')
            ->whereHas('booking', fn ($q) => $q->where('user_id', $user->id))
            ->latest('id')->limit(5)->get()
            ->each(fn (Payment $payment) => $xendit->syncQuietly($payment));

        $bookings = Booking::with([
            'accommodationUnit',
            'payment',
            'review',
            'activities',
            'extensions.requestedUnit',
            'extensions.payment',
            'allocations.unit',
            'scheduleRequests.payment',
            'scheduleRequests.unit',
            'housekeepingRequests',
        ])
            ->where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        $accommodationUnits = AccommodationUnit::available()->orderBy('unit_number')->get();

        return view('tourist.bookings', [
            'bookings' => $bookings,
            'accommodationUnits' => $accommodationUnits,
            'resortInfo' => $this->clientResortInfo(),
            'extensionService' => $this->extensions,
            'scheduleService' => $this->scheduleRequests,
            'housekeepingServices' => HousekeepingCatalog::SERVICES,
            'housekeepingPriorities' => HousekeepingCatalog::PRIORITIES,
        ]);
    }

    public function storeHousekeepingRequest(Request $request, Booking $booking)
    {
        abort_unless((int) $booking->user_id === (int) Auth::id(), 403);

        $data = $request->validate([
            'service_type' => ['required', 'string'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'photos.*' => ['nullable', 'image', 'max:5120'],
        ]);

        try {
            $this->housekeeping->createGuestRequest(
                Auth::user(),
                $booking,
                $data,
                $request->file('photos', [])
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Housekeeping request sent. Resort staff will follow up soon.');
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
        } catch (InvalidBookingTransitionException|BookingConflictException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true] + $preview);
    }

    public function storeExtension(Request $request, Booking $booking)
    {
        Gate::authorize('extend', $booking);

        $data = $request->validate([
            'new_check_out' => 'required|date',
            'requested_unit_id' => 'nullable|integer|exists:accommodation_units,id',
            'payment_method' => PaymentMethod::methodRule(false),
            'notes' => 'nullable|string|max:500',
            'confirm_transfer' => 'nullable|boolean',
        ] + PaymentMethod::extraRules($request->input('payment_method'), false));

        try {
            $preview = $this->extensions->preview(
                $booking,
                $data['new_check_out'],
                isset($data['requested_unit_id']) ? (int) $data['requested_unit_id'] : null
            );
            if ($preview['is_transfer'] && ! $request->boolean('confirm_transfer')) {
                return back()->with('error', 'Please confirm the accommodation transfer before submitting.')->withInput();
            }
            $extension = $this->extensions->submit(
                $booking,
                $data['new_check_out'],
                isset($data['requested_unit_id']) ? (int) $data['requested_unit_id'] : null,
                $data['payment_method'] ?? null,
                $data['notes'] ?? null,
                $request->user()
            );
        } catch (InvalidBookingTransitionException|BookingConflictException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        $payment = $extension->payment_id ? Payment::find($extension->payment_id) : null;
        if ($payment) {
            $this->attachProofToPayment($request, $payment);
            $extension = $extension->fresh(['payment']);
            $payment = $extension->payment;
        }

        $msg = "Extension request #{$extension->id} submitted for {$booking->reference_no}.";
        if ($extension->status === BookingExtension::STATUS_AWAITING_PAYMENT && $payment && ! $payment->proof_path && ! $payment->guestReference()) {
            $msg .= ' Complete the additional payment of ₱'.number_format((float) $extension->amount_due, 2).'.';
        } elseif ($extension->status === BookingExtension::STATUS_CONFIRMED) {
            $msg = "Your stay was extended. New check-out: {$extension->extension_end->format('m/d/Y')}.";
        } else {
            $msg .= ' The resort will review your request.';
        }

        return $this->redirectAfterStayChange($msg, $payment && $extension->status === BookingExtension::STATUS_AWAITING_PAYMENT ? $payment : null);
    }

    public function cancelExtension(Request $request, BookingExtension $extension)
    {
        $extension->loadMissing('booking');
        if ($extension->booking) {
            Gate::authorize('extend', $extension->booking);
        }

        try {
            $this->extensions->cancelByGuest($extension, $request->user());
        } catch (InvalidBookingTransitionException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Your extension request was cancelled. The original booking is unchanged.');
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
        } catch (InvalidBookingTransitionException|BookingConflictException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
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
        ] + PaymentMethod::extraRules($request->input('payment_method'), false));

        try {
            $schedule = $this->scheduleRequests->submit(
                $booking,
                $data['request_type'],
                $data['requested_time'],
                $data['payment_method'] ?? null,
                $data['notes'] ?? null,
                $request->user()
            );
        } catch (InvalidBookingTransitionException|BookingConflictException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        $payment = $schedule->payment_id ? Payment::find($schedule->payment_id) : null;
        if ($payment) {
            $this->attachProofToPayment($request, $payment);
            $schedule = $schedule->fresh(['payment']);
            $payment = $schedule->payment;
        }

        $msg = "{$schedule->typeLabel()} request #{$schedule->id} submitted for {$booking->reference_no}.";
        if ($schedule->status === BookingScheduleRequest::STATUS_AWAITING_PAYMENT && $payment && ! $payment->proof_path && ! $payment->guestReference()) {
            $msg .= ' Complete the additional payment of ₱'.number_format((float) $schedule->amount_due, 2).'.';
        } elseif ($schedule->status === BookingScheduleRequest::STATUS_CONFIRMED) {
            $msg = "{$schedule->typeLabel()} confirmed for {$schedule->requested_at->format('g:i A')}.";
        } else {
            $msg .= ' The resort will review your request.';
        }

        return $this->redirectAfterStayChange($msg, $payment && $schedule->status === BookingScheduleRequest::STATUS_AWAITING_PAYMENT ? $payment : null);
    }

    public function cancelScheduleRequest(Request $request, BookingScheduleRequest $scheduleRequest)
    {
        $scheduleRequest->loadMissing('booking');
        if ($scheduleRequest->booking) {
            Gate::authorize('adjustSchedule', $scheduleRequest->booking);
        }

        try {
            $this->scheduleRequests->cancelByGuest($scheduleRequest, $request->user());
        } catch (InvalidBookingTransitionException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Your schedule request was cancelled. The original booking times are unchanged.');
    }

    public function storeBooking(Request $request)
    {
        $proofLater = $this->proofLater($request);
        $maxDate = \App\Support\BookingRules::maxBookingDateString();
        $maxDateLabel = \App\Support\BookingRules::maxBookingDateDisplay();
        $request->validate([
            'units'                 => 'nullable|array|min:1|max:10',
            'units.*'               => 'bail|integer|distinct|exists:accommodation_units,id',
            'accommodation_unit_id' => 'bail|required_without:units|nullable|integer|exists:accommodation_units,id',
            'booking_date'          => "required|date|after:today|before_or_equal:{$maxDate}",
            'check_out_date'        => "nullable|date|after:booking_date|before_or_equal:{$maxDate}",
            'stay_type'             => 'nullable|in:night,hour',
            'hours_count'           => 'required_if:stay_type,hour|nullable|integer|min:1|max:12',
            'hour_start'            => ['required_if:stay_type,hour', 'nullable', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/'],
            'guests_count'          => 'required|integer|min:1|max:500',
            'adults'                => 'nullable|integer|min:1|max:500',
            'children'              => 'nullable|integer|min:0|max:500',
            'special_requests'      => 'nullable|string|max:1000',
            'activity_ids'          => 'nullable|array|max:12',
            'activity_ids.*'        => 'bail|integer|exists:resort_activities,id',
            'activity_people'       => 'nullable|array|max:12',
            'activity_people.*'     => 'nullable|integer|min:1|max:500',
            'payment_method'        => PaymentMethod::methodRule(),
            'discount_id'           => 'nullable|integer|exists:discounts,id',
            'discount_code'         => 'nullable|string|max:40',
            'agree_terms'           => 'accepted',
        ] + PaymentMethod::extraRules($request->input('payment_method'), ! $proofLater), PaymentMethod::proofMessages() + self::TERMS_MESSAGE + [
            'booking_date.after'            => 'Online reservations must be booked at least 1 day in advance. The earliest available check-in date is tomorrow ('.now()->addDay()->format('m/d/Y').').',
            'check_in_date.after'           => 'Online reservations must be booked at least 1 day in advance. The earliest available check-in date is tomorrow ('.now()->addDay()->format('m/d/Y').').',
            'booking_date.before_or_equal'  => "Reservations can only be booked up to 1 year in advance (latest date: {$maxDateLabel}).",
            'check_in_date.before_or_equal' => "Reservations can only be booked up to 1 year in advance (latest date: {$maxDateLabel}).",
            'check_out_date.before_or_equal'=> "Check-out cannot be more than 1 year from today (latest date: {$maxDateLabel}).",
        ]);

        if ($message = PaymentMethod::proofError($request, ! $proofLater)) {
            return back()->with('error', $message)->withInput();
        }

        $ids = array_map('intval', $request->input('units') ?: [$request->accommodation_unit_id]);
        $found = AccommodationUnit::whereIn('id', $ids)->get()->keyBy('id');
        $units = array_map(fn (int $id) => $found[$id], $ids);

        $discountVerification = $this->validateAndStoreDiscountVerification($request);
        [$guestManifest, $manifestDiscountOverlay] = $this->extractGuestManifest($request, $discountVerification);

        // Early promotion eligibility & non-overlapping discount guard
        $this->assertPromotionEligibilityForBooking($request, $units, $manifestDiscountOverlay);

        if ($manifestDiscountOverlay !== []) {
            $discountVerification = array_merge($discountVerification, $manifestDiscountOverlay);
        }

        $user = Auth::user();

        try {
            $group = $this->bookings->createGroup($units, [
                'check_in'         => $request->booking_date,
                'check_out'        => $request->check_out_date,
                'stay_type'        => $request->input('stay_type', 'night'),
                'hours_count'      => $request->input('hours_count'),
                'hour_start'       => $request->input('hour_start'),
                'guests_count'     => $request->guests_count,
                'adults'           => $request->input('adults'),
                'children'         => $request->input('children'),
                'user_id'          => $user->id,
                'special_requests' => $request->special_requests,
                'activity_ids'     => $request->input('activity_ids', []),
                'activity_people'  => $request->input('activity_people', []),
                'payment_method'            => $request->payment_method,
                'payment_plan'              => $request->input('payment_plan', 'full'),
                'custom_downpayment_amount' => $request->filled('custom_downpayment_amount') ? (float) $request->input('custom_downpayment_amount') : null,
                'discount_id'               => $discountVerification['discount_id'] ?? ($request->input('discount_id') ?: null),
                'discount_code'    => $request->input('discount_code') ?: null,
                'gcash_method'     => $request->input('gcash_method', 'receipt'),
                'card_last_four'   => PaymentMethod::isCard($request->payment_method) ? $request->card_last_four : null,
                'booking_source'   => 'online',
                'guest_manifest'   => $guestManifest,
            ] + $discountVerification);
        } catch (BookingConflictException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        $booking = $group[0];
        $names = implode(', ', array_map(fn ($made) => $made->accommodationUnit->unit_number, $group));
        $refs = $booking->displayReference();

        $this->attachOnlineProof($request, $booking);

        if (PaymentMethod::isCard($request->payment_method) && ! $request->hasFile('proof_image')) {
            if ($cardPayment = $booking->payment()->first()) {
                $this->bookings->completeCardPayment($cardPayment, $request->input('card_last_four'), $user->name);
            }
            $booking->refresh();
        }

        foreach ($group as $made) {
            AuditLog::log('booking_created_by_tourist', $made, null, $made->toArray() + ['terms_accepted_at' => now()->toDateTimeString()]);
        }

        NotificationModel::notifyUser(
            $user->id,
            'booking',
            'Reservation Submitted',
            "Your reservation for {$names} ({$refs}) has been received. Please complete payment to secure your stay.",
            ['booking_id' => $booking->id, 'reference_no' => $booking->reference_no]
        );

        // Same-day different-room advisory: notify other registered guests who already have an active booking on the same date(s) in a different room.
        try {
            $bookedIn = $booking->checkInDate()->toDateString();
            $bookedOut = $booking->checkOutDate()->toDateString();
            $bookedUnitIds = collect($group)->pluck('accommodation_unit_id')->filter()->all();
            $sameDayOtherBookings = Booking::query()
                ->whereIn('status', Booking::ACTIVE_STATUSES)
                ->whereNotNull('user_id')
                ->where('user_id', '!=', $user->id)
                ->whereNotIn('accommodation_unit_id', $bookedUnitIds)
                ->whereDate('check_in_date', '<', $bookedOut)
                ->whereDate('check_out_date', '>', $bookedIn)
                ->get(['id', 'user_id', 'reference_no']);

            foreach ($sameDayOtherBookings->unique('user_id') as $other) {
                NotificationModel::notifyUser(
                    $other->user_id,
                    'booking',
                    'Same-Day Room Occupancy Notice',
                    "Note: {$names} was just reserved for ".$booking->checkInDate()->format('m/d/Y').". Your booked room ({$other->reference_no}) remains confirmed and unaffected.",
                    ['booking_id' => $other->id, 'same_day_unit' => $names]
                );
            }
        } catch (\Throwable) {
            // Keep booking creation resilient if notice query fails.
        }
        NotificationModel::notifyAdminsAndStaffIf(
            \App\Support\BookingRules::notifyNewBooking(),
            'booking',
            'New Reservation Received',
            $booking->isHourly()
                ? "{$user->name} reserved {$names} on " . $booking->checkInDate()->format('m/d/Y') . " {$booking->time_slot} (Ref: {$refs})."
                : "{$user->name} reserved {$names} from " . $booking->checkInDate()->format('m/d/Y') . ' to ' . $booking->checkOutDate()->format('m/d/Y') . " (Ref: {$refs}).",
            ['booking_id' => $booking->id, 'reference_no' => $booking->reference_no]
        );

        $booking->load('payment');
        $meta = $booking->payment->metadata ?? [];
        $due = number_format($booking->payment->chargeAmount(), 2);
        $balance = number_format(array_sum(array_map(fn ($one) => (float) ($one->payment->metadata['balance'] ?? 0), $group)), 2);
        $made = count($group) > 1 ? 'Bookings ' . $refs : 'Booking ' . $booking->reference_no;
        $planNote = ($meta['payment_plan'] ?? 'full') === 'down'
            ? ' This is a ' . (int) ($meta['down_payment_percent'] ?? 50) . "% down payment of ₱{$due}. The remaining ₱{$balance} is due at the resort."
            : " The amount due now is ₱{$due}.";
        $hasProof = $request->hasFile('proof_image') || trim((string) $request->input('reference_number')) !== '';
        $cardSettled = PaymentMethod::isCard($request->payment_method)
            && ($booking->payment->status === 'success' || ! empty($meta['card_settlement']));
        $msg = match (true) {
            $cardSettled && $booking->payment->status === 'success' => "{$made} created for {$names}. Card payment of ₱{$due} was automatically credited to the Admin Card (Ref: {$booking->payment->transaction_id}).",
            $cardSettled => "{$made} created for {$names}. Card payment of ₱{$due} was submitted and is waiting for Admin/Staff approval (Ref: {$booking->payment->transaction_id}).",
            PaymentMethod::needsProof($request->payment_method) => ($request->input('gcash_method') === 'qr'
                ? "{$made} created for {$names}. The payment QR is fixed at ₱{$due}."
                : ($hasProof
                    ? "{$made} created for {$names}. Your receipt was sent to the resort for approval."
                    : "{$made} created for {$names}. Please upload your receipt to confirm.")) . $planNote,
            PaymentMethod::isCash($request->payment_method) => "{$made} created for {$names}. Please pay on arrival and present your reference number at the front desk.",
            PaymentMethod::isCard($request->payment_method) => "{$made} created for {$names}. Card details were recorded for ₱{$due}." . $planNote,
            default => "{$made} created for {$names}. Please complete payment to confirm your reservation.",
        };

        if (PaymentMethod::isGateway($request->payment_method)) {
            return $this->openXendit($booking->payment, $request->boolean('wizard') ? 'wizard' : 'portal');
        }

        if ($request->boolean('wizard') && ! $proofLater) {
            return redirect()->route('public.booking', ['done' => $refs])->with('success', $msg);
        }

        if ((PaymentMethod::needsProof($request->payment_method) || PaymentMethod::isCard($request->payment_method)) && ($hasProof || $cardSettled)) {
            return redirect()->route('tourist.bookings.receipt', $booking)->with('success', $msg);
        }

        if ($proofLater) {
            return redirect()->route('tourist.payments.send', $booking->payment)
                ->with('success', "{$made} " . (count($group) > 1 ? 'are' : 'is') . " saved. Scan or open the auto-generated GCash QR code below to complete your payment.");
        }

        return redirect()->route('tourist.bookings')->with('success', $msg);
    }

    public function modifyBooking(Request $request, Booking $booking)
    {
        if ($request->hasAny(['quote_token', 'idempotency_key', 'remove_booking_ids', 'accommodations', 'guest_assignments']) || $request->hasHeader('Idempotency-Key')) {
            return app(\App\Http\Controllers\BookingChangeController::class)->commit(
                $request, $booking, app(\App\Services\BookingChangeService::class)
            );
        }

        Gate::authorize('modify', $booking);

        $paymentTiming = $request->input('payment_timing');
        $paymentMethod = $request->input('payment_method');
        if ($paymentTiming === 'pay_later') {
            $paymentMethod = 'cash';
        }

        try {
            $plan = $this->buildModifyPlan($request, $booking);
        } catch (BookingConflictException|InvalidBookingTransitionException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        // Amount due without a method: keep the guest on My Bookings / modal flow.
        // When payment_method is sent from the in-modal payment cards (Pay Now or Pay Later), apply and continue.
        if ($plan['due'] > 0 && ! filled($paymentMethod)) {
            return back()->with('error', 'Choose Pay Now (Card, GCash, or GoTyme) or Pay Later to confirm these changes.')->withInput();
        }

        if ($plan['due'] > 0 && filled($paymentMethod)) {
            $rules = [
                'payment_timing' => 'nullable|in:pay_now,pay_later',
                'payment_method' => PaymentMethod::methodRule(true, true),
            ];
            if (! PaymentMethod::isCash($paymentMethod) && PaymentMethod::needsProof($paymentMethod)) {
                $rules['reference_number'] = 'required|string|max:40';
                $rules['proof_image'] = 'required|image|mimes:jpg,jpeg,png,webp|max:5120';
            }
            $request->validate($rules, PaymentMethod::proofMessages());
        }

        try {
            return $this->applyModifyPlan(
                $booking,
                $plan,
                filled($paymentMethod) ? (string) $paymentMethod : null,
                $request
            );
        } catch (BookingConflictException|InvalidBookingTransitionException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }
    }

    public function modifyPayment(Booking $booking)
    {
        Gate::authorize('modify', $booking);
        $plan = Cache::get($this->modifyStageKey($booking));
        if (! is_array($plan) || (float) ($plan['due'] ?? 0) <= 0) {
            return redirect()->route('tourist.bookings')
                ->with('error', 'That modify request expired. Open Modify Booking and confirm again.');
        }

        PaymentMethod::ensureGuestMethods();

        return view('public.pay-checkout', [
            'payment' => null,
            'booking' => $booking->loadMissing('accommodationUnit'),
            'plan' => $plan,
            'methods' => PaymentMethod::catalog()->filter(fn ($m) => in_array($m->code, PaymentMethod::GUEST_CODES, true))->values(),
            'resortInfo' => $this->clientResortInfo(),
            'checkoutMode' => 'modify',
        ]);
    }

    public function confirmModifyPayment(Request $request, Booking $booking)
    {
        Gate::authorize('modify', $booking);
        $plan = Cache::get($this->modifyStageKey($booking));
        if (! is_array($plan) || (float) ($plan['due'] ?? 0) <= 0) {
            return redirect()->route('tourist.bookings')
                ->with('error', 'That modify request expired. Open Modify Booking and confirm again.');
        }

        $data = $request->validate([
            'payment_method' => PaymentMethod::methodRule(true),
            'card_last_four' => 'nullable|digits:4',
        ]);

        try {
            $result = $this->applyModifyPlan($booking, $plan, $data['payment_method']);
            Cache::forget($this->modifyStageKey($booking));

            return $result;
        } catch (BookingConflictException|InvalidBookingTransitionException $e) {
            return redirect()->route('tourist.bookings.modify-payment', $booking)
                ->with('error', $e->getMessage());
        }
    }

    private function modifyStageKey(Booking $booking): string
    {
        return 'modify_stage:'.(int) Auth::id().':'.(int) $booking->id;
    }

    /**
     * @return array{
     *   due: float,
     *   lines: array<int, string>,
     *   summary: array<string, mixed>,
     *   payload: array<string, mixed>
     * }
     */
    private function buildModifyPlan(Request $request, Booking $booking): array
    {
        $booking->loadMissing(['activities', 'payment', 'accommodationUnit']);
        $currentUnitId = (int) $booking->accommodation_unit_id;
        $currentActivityIds = $booking->activities->pluck('resort_activity_id')->filter()->map(fn ($id) => (int) $id)->sort()->values()->all();

        $data = $request->validate([
            'new_accommodation_unit_id' => 'bail|required|integer|exists:accommodation_units,id',
            'activity_ids' => 'nullable|array|max:12',
            'activity_ids.*' => 'bail|integer|exists:resort_activities,id',
            'add_unit_ids' => 'nullable|array|max:8',
            'add_unit_ids.*' => 'bail|integer|distinct|exists:accommodation_units,id',
            'modification_notes' => 'nullable|string|max:500',
            'new_check_out' => 'nullable|date',
            'reschedule_check_in' => 'nullable|date',
            'reschedule_check_out' => 'nullable|date|after:reschedule_check_in',
            'confirm_transfer' => 'nullable|boolean',
            'notes' => 'nullable|string|max:500',
        ]);

        $newUnitId = (int) $data['new_accommodation_unit_id'];
        $newActivityIds = collect($data['activity_ids'] ?? [])->map(fn ($id) => (int) $id)->filter()->unique()->sort()->values()->all();
        $addUnitIds = collect($data['add_unit_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0 && $id !== $currentUnitId && $id !== $newUnitId)
            ->unique()
            ->values()
            ->all();
        $unitChanged = $newUnitId !== $currentUnitId;
        $activitiesChanged = $newActivityIds !== $currentActivityIds;
        $wantsReschedule = filled($data['reschedule_check_in'] ?? null) && filled($data['reschedule_check_out'] ?? null);
        $wantsExtend = ! $wantsReschedule && filled($data['new_check_out'] ?? null);
        $wantsAddRooms = $addUnitIds !== [];

        if (! $unitChanged && ! $activitiesChanged && ! $wantsExtend && ! $wantsAddRooms && ! $wantsReschedule) {
            throw new InvalidBookingTransitionException('Choose a room/cottage or activity change, add another room, extend, or reschedule the stay.');
        }
        if ($wantsReschedule && $wantsExtend) {
            throw new InvalidBookingTransitionException('Choose either Extend stay or Reschedule, not both.');
        }

        $due = 0.0;
        $lines = [];
        $notes = $data['modification_notes'] ?? $data['notes'] ?? null;

        if ($unitChanged || $activitiesChanged) {
            $newUnit = AccommodationUnit::findOrFail($newUnitId);
            if (! $newUnit->is_available) {
                throw new BookingConflictException("{$newUnit->unit_number} is currently marked unavailable by management.");
            }
            $nights = max(1, (int) $booking->nights_count);
            $stayAmount = $booking->isHourly()
                ? round((float) $newUnit->hourlyRate() * max(1, (int) $booking->hours_count), 2)
                : round((float) $newUnit->price_per_night * $nights, 2);
            $activityAmount = 0.0;
            foreach ($newActivityIds as $activityId) {
                $activity = \App\Models\ResortActivity::find($activityId);
                if ($activity) {
                    $activityAmount += (float) ($activity->price ?? 0) * max(1, (int) $booking->guests_count);
                }
            }
            if (! $activitiesChanged) {
                $activityAmount = round((float) $booking->activities()->get()->sum(fn ($row) => $row->lineTotal()), 2);
            }
            $newAmount = round($stayAmount + $activityAmount, 2);
            $priceDiff = round($newAmount - (float) $booking->total_amount, 2);
            if ($priceDiff > 0) {
                $due += $priceDiff;
                $lines[] = 'Room/activity upgrade +₱'.number_format($priceDiff, 2);
            } elseif ($priceDiff < 0) {
                $lines[] = 'Room/activity refund −₱'.number_format(abs($priceDiff), 2);
            } else {
                $lines[] = 'Room/activity update · no price change';
            }
        }

        if ($wantsReschedule) {
            Gate::authorize('modify', $booking);
            if ($booking->isHourly()) {
                throw new InvalidBookingTransitionException('Hourly stays cannot be rescheduled.');
            }
            if ($booking->status === Booking::STATUS_CHECKED_IN) {
                throw new InvalidBookingTransitionException('This stay has already started. Use Extend stay instead.');
            }
            [$newIn, $newOut, $newNights] = Booking::normaliseStay($data['reschedule_check_in'], $data['reschedule_check_out']);
            $unit = $unitChanged
                ? AccommodationUnit::findOrFail($newUnitId)
                : $booking->accommodationUnit;
            if (! $unit) {
                throw new BookingConflictException('No room or cottage is assigned to this booking.');
            }
            $conflict = Booking::getConflictingBooking($unit->id, $newIn, $newOut, $booking->id);
            if ($conflict) {
                throw new BookingConflictException($unit->unit_number.' is not available for '.$newIn.' to '.$newOut.'.');
            }
            $addons = round((float) $booking->activities->sum(fn ($row) => (float) $row->price * max(1, (int) $row->quantity)), 2);
            if ($activitiesChanged) {
                $addons = 0.0;
                foreach ($newActivityIds as $activityId) {
                    $activity = \App\Models\ResortActivity::find($activityId);
                    if ($activity) {
                        $addons += (float) ($activity->price ?? 0) * max(1, (int) $booking->guests_count);
                    }
                }
            }
            $newAmount = round((float) $unit->price_per_night * $newNights + $addons, 2);
            $priceDiff = round($newAmount - (float) $booking->total_amount, 2);
            if ($priceDiff > 0) {
                $due += $priceDiff;
                $lines[] = 'Reschedule +₱'.number_format($priceDiff, 2).' ('.$newNights.' night'.($newNights === 1 ? '' : 's').')';
            } elseif ($priceDiff < 0) {
                $lines[] = 'Reschedule refund −₱'.number_format(abs($priceDiff), 2);
            } else {
                $lines[] = 'Reschedule · same total for '.$newNights.' night'.($newNights === 1 ? '' : 's');
            }
        }

        if ($wantsExtend) {
            Gate::authorize('extend', $booking);
            $preview = $this->extensions->preview(
                $booking,
                $data['new_check_out'],
                $unitChanged ? $newUnitId : null
            );
            if (empty($preview['available'])) {
                throw new BookingConflictException($preview['message'] ?? 'Extension is not available for that date.');
            }
            if (! empty($preview['is_transfer']) && ! $request->boolean('confirm_transfer')) {
                throw new InvalidBookingTransitionException('Please confirm the accommodation transfer before submitting.');
            }
            $extendDue = (float) ($preview['amount_due'] ?? 0);
            if ($extendDue > 0) {
                $due += $extendDue;
                $lines[] = 'Extension +₱'.number_format($extendDue, 2);
            } else {
                $lines[] = 'Extension request';
            }
        }

        if ($wantsAddRooms) {
            if ($booking->booking_type === 'special_resort') {
                throw new InvalidBookingTransitionException('Extra rooms cannot be added to a full-resort exclusive booking.');
            }
            if (! in_array($booking->status, [Booking::STATUS_PENDING, Booking::STATUS_PAID, Booking::STATUS_CHECKED_IN], true)) {
                throw new InvalidBookingTransitionException('This reservation can no longer add extra rooms.');
            }
            $addUnits = AccommodationUnit::whereIn('id', $addUnitIds)->get()->keyBy('id');
            if ($addUnits->count() !== count($addUnitIds)) {
                throw new BookingConflictException('One of the selected rooms could not be found.');
            }
            $checkIn = optional($booking->checkInDate())->toDateString() ?: $booking->booking_date?->toDateString();
            $checkOut = optional($booking->checkOutDate())->toDateString();
            $hourly = $booking->isHourly();
            $nights = max(1, (int) $booking->nights_count);
            foreach ($addUnitIds as $unitId) {
                /** @var AccommodationUnit $addUnit */
                $addUnit = $addUnits[$unitId];
                if ($hourly && ! $addUnit->allowsHourly()) {
                    throw new BookingConflictException("{$addUnit->unit_number} cannot be booked by the hour.");
                }
                if (! $addUnit->is_available) {
                    throw new BookingConflictException("{$addUnit->unit_number} is marked unavailable.");
                }
                $conflict = Booking::getConflictingBooking(
                    $addUnit->id,
                    $checkIn,
                    $checkOut,
                    null,
                    $hourly ? $booking->hour_start : null,
                    $hourly ? (int) $booking->hours_count : null
                );
                if ($conflict) {
                    throw new BookingConflictException("{$addUnit->unit_number} is not available for these dates.");
                }
                $roomDue = $hourly
                    ? round((float) $addUnit->hourlyRate() * max(1, (int) $booking->hours_count), 2)
                    : round((float) $addUnit->price_per_night * $nights, 2);
                $due += $roomDue;
                $lines[] = 'Extra '.$addUnit->unit_number.' +₱'.number_format($roomDue, 2);
            }
        }

        return [
            'due' => round($due, 2),
            'lines' => $lines,
            'summary' => [
                'ref' => $booking->reference_no,
                'unit' => $booking->accommodationUnit?->unit_number ?? 'Stay',
                'check_in' => optional($booking->checkInDate())->toDateString(),
                'check_out' => optional($booking->checkOutDate())->toDateString(),
            ],
            'payload' => [
                'new_accommodation_unit_id' => $newUnitId,
                'activity_ids' => $newActivityIds,
                'add_unit_ids' => $addUnitIds,
                'new_check_out' => $data['new_check_out'] ?? null,
                'reschedule_check_in' => $data['reschedule_check_in'] ?? null,
                'reschedule_check_out' => $data['reschedule_check_out'] ?? null,
                'confirm_transfer' => $request->boolean('confirm_transfer'),
                'modification_notes' => $notes,
                'unit_changed' => $unitChanged,
                'activities_changed' => $activitiesChanged,
                'wants_extend' => $wantsExtend,
                'wants_reschedule' => $wantsReschedule,
                'wants_add_rooms' => $wantsAddRooms,
            ],
        ];
    }

    private function applyModifyPlan(Booking $booking, array $plan, ?string $paymentMethod, ?Request $request = null)
    {
        $payload = $plan['payload'];
        $notes = $payload['modification_notes'] ?? null;
        $messages = [];
        $payNext = null;

        $unitChanged = ! empty($payload['unit_changed']);
        $activitiesChanged = ! empty($payload['activities_changed']);
        $wantsExtend = ! empty($payload['wants_extend']);
        $wantsReschedule = ! empty($payload['wants_reschedule']);
        $wantsAddRooms = ! empty($payload['wants_add_rooms']);
        $newUnitId = (int) $payload['new_accommodation_unit_id'];
        $newActivityIds = array_map('intval', $payload['activity_ids'] ?? []);
        $addUnitIds = array_map('intval', $payload['add_unit_ids'] ?? []);

        if ($wantsReschedule) {
            Gate::authorize('modify', $booking);
            $result = $this->bookings->rescheduleStay(
                $booking,
                (string) $payload['reschedule_check_in'],
                (string) $payload['reschedule_check_out'],
                $notes
            );
            $booking = $result['booking'];
            $priceDiff = (float) $result['price_diff'];
            NotificationModel::notifyUser(
                $booking->user_id,
                'booking',
                'Stay rescheduled',
                "Your booking {$booking->reference_no} was moved to "
                    .$booking->checkInDate()->format('m/d/Y').' – '.$booking->checkOutDate()->format('m/d/Y').'.',
                ['booking_id' => $booking->id]
            );
            NotificationModel::notifyAdminsAndStaff(
                'booking',
                'Guest rescheduled stay',
                Auth::user()->name." rescheduled booking {$booking->reference_no}.",
                ['booking_id' => $booking->id]
            );
            if ($priceDiff > 0) {
                $messages[] = 'Reschedule additional ₱'.number_format($priceDiff, 2).' is due.';
                $payNext = $booking->payment?->fresh();
            } elseif ($priceDiff < 0) {
                $messages[] = 'Reschedule refund of ₱'.number_format(abs($priceDiff), 2).' will be processed by the front desk.';
            } else {
                $messages[] = 'Stay rescheduled with no price change.';
            }
        }

        if ($unitChanged || $activitiesChanged) {
            $newUnit = AccommodationUnit::findOrFail($newUnitId);
            $people = [];
            foreach ($newActivityIds as $activityId) {
                $people[$activityId] = max(1, (int) $booking->guests_count);
            }

            $result = $this->bookings->changeUnit(
                $booking,
                $newUnit,
                $notes,
                $newActivityIds,
                $people
            );
            $booking = $result['booking'];
            $priceDiff = (float) $result['price_diff'];

            NotificationModel::notifyUser(
                $booking->user_id,
                'booking',
                'Reservation Modified',
                "Your booking {$booking->reference_no} was updated"
                    .($unitChanged ? " to {$newUnit->unit_number}" : '')
                    .($activitiesChanged ? ' (activities updated)' : '').'.',
                ['booking_id' => $booking->id]
            );
            NotificationModel::notifyAdminsAndStaff(
                'booking',
                'Booking Modified by Guest',
                Auth::user()->name." updated booking {$booking->reference_no}"
                    .($unitChanged ? " to {$newUnit->unit_number}" : '')
                    .($activitiesChanged ? ' and changed activities' : '').'.',
                ['booking_id' => $booking->id]
            );

            if ($priceDiff > 0) {
                $messages[] = 'An additional ₱'.number_format($priceDiff, 2).' is due for the room/activity change.';
                $payNext = $booking->payment?->fresh();
            } elseif ($priceDiff < 0) {
                $messages[] = 'A refund of ₱'.number_format(abs($priceDiff), 2).' will be processed by the front desk.';
            } else {
                $messages[] = 'Room/activity update saved with no price change.';
            }
        }

        if ($wantsExtend) {
            Gate::authorize('extend', $booking);
            $extension = $this->extensions->submit(
                $booking,
                $payload['new_check_out'],
                $unitChanged ? $newUnitId : null,
                $paymentMethod,
                $notes,
                Auth::user()
            );
            if ($extension->status === BookingExtension::STATUS_AWAITING_PAYMENT && $extension->payment_id) {
                $messages[] = 'Extension add-on ₱'.number_format((float) $extension->amount_due, 2).' awaiting payment.';
                $payNext = $payNext ?: Payment::find($extension->payment_id);
            } elseif ($extension->status === BookingExtension::STATUS_CONFIRMED) {
                $messages[] = 'Stay extended through '.$extension->extension_end->format('m/d/Y').'.';
            } else {
                $messages[] = "Extension request #{$extension->id} submitted for review.";
            }
        }

        if ($wantsAddRooms) {
            $addUnits = AccommodationUnit::whereIn('id', $addUnitIds)->get()->keyBy('id');
            $checkIn = optional($booking->checkInDate())->toDateString() ?: $booking->booking_date?->toDateString();
            $checkOut = optional($booking->checkOutDate())->toDateString();
            $hourly = $booking->isHourly();
            $method = $paymentMethod ?: 'gcash';
            $added = [];

            foreach ($addUnitIds as $unitId) {
                /** @var AccommodationUnit $addUnit */
                $addUnit = $addUnits[$unitId];
                $guests = max(1, min((int) $booking->guests_count, (int) $addUnit->max_occupancy));
                $extra = $this->bookings->createRegular([
                    'unit' => $addUnit,
                    'check_in' => $checkIn,
                    'check_out' => $checkOut,
                    'stay_type' => $hourly ? 'hour' : 'night',
                    'hours_count' => $hourly ? $booking->hours_count : null,
                    'hour_start' => $hourly ? $booking->hour_start : null,
                    'guests_count' => $guests,
                    'adults' => $guests,
                    'children' => 0,
                    'user_id' => Auth::id(),
                    'special_requests' => trim(($notes ? $notes.'. ' : '').'Added from booking '.$booking->reference_no.'.'),
                    'payment_method' => $method,
                    'payment_plan' => 'full',
                    'booking_source' => 'online',
                ]);
                $added[] = $extra;
            }

            $all = array_merge([$booking], $added);
            $refs = array_map(fn (Booking $row) => $row->reference_no, $all);
            foreach ($all as $row) {
                $others = implode(', ', array_values(array_diff($refs, [$row->reference_no])));
                $row->update([
                    'special_requests' => mb_substr(trim(($row->special_requests ? $row->special_requests.' ' : '').'Booked together with '.$others.'.'), 0, 1000),
                ]);
                $payment = $row->payment()->first();
                if (! $payment) {
                    continue;
                }
                $meta = $payment->metadata ?? [];
                $meta['group_refs'] = $refs;
                $meta['added_from_ref'] = $booking->reference_no;
                $payment->update(['metadata' => $meta]);
            }

            $names = implode(', ', array_map(fn (Booking $row) => $row->accommodationUnit?->unit_number ?? 'unit', $added));
            $messages[] = 'Added '.$names.' ('.implode(', ', array_map(fn (Booking $row) => $row->reference_no, $added)).').';
            foreach ($added as $extra) {
                $pending = $extra->payment;
                if ($pending && $pending->status === 'pending') {
                    $payNext = $payNext ?: $pending;
                    break;
                }
            }

            NotificationModel::notifyUser(
                Auth::id(),
                'booking',
                'Extra room added',
                "You added {$names} alongside {$booking->reference_no}.",
                ['booking_id' => $booking->id]
            );
            NotificationModel::notifyAdminsAndStaff(
                'booking',
                'Guest added extra room',
                Auth::user()->name." added {$names} from booking {$booking->reference_no}.",
                ['booking_id' => $booking->id]
            );
        }

        // If a method was chosen on the payment page, push pending charges there.
        if ($paymentMethod && $payNext && $payNext->status === 'pending') {
            $isCash = PaymentMethod::isCash($paymentMethod);
            $meta = $payNext->metadata ?? [];
            $meta['chosen_at_checkout'] = now()->toDateTimeString();
            $meta['payment_timing'] = $isCash ? 'pay_later' : 'pay_now';
            $cardLastFour = PaymentMethod::isCard($paymentMethod)
                ? ($request?->input('card_last_four') ?: $payNext->card_last_four)
                : null;
            $payNext->update([
                'gateway' => $paymentMethod,
                'payment_channel' => $paymentMethod,
                'is_cash_on_arrival' => $isCash,
                'card_last_four' => $cardLastFour,
                'metadata' => $meta,
            ]);
            $payNext = $payNext->fresh();

            if ($isCash) {
                $cashMsg = 'Changes confirmed for '.$booking->reference_no.'. '.implode(' ', $messages).' Pay Later selected — please settle the balance at the resort front desk upon arrival.';

                return $this->redirectAfterStayChange($cashMsg, $payNext);
            }

            $baseMsg = 'Payment started for '.$booking->reference_no.'. '.implode(' ', $messages);

            // Card details collected in the Modify modal — automatically credit Admin Card and go to receipt.
            if (PaymentMethod::isCard($paymentMethod) && $payNext->booking && ! $request?->hasFile('proof_image')) {
                $payNext = $this->bookings->completeCardPayment($payNext, $cardLastFour, Auth::user()->name);

                return redirect()->route('tourist.bookings.receipt', $payNext->booking)
                    ->with('success', $baseMsg.' Card payment of ₱'.number_format((float) $payNext->chargeAmount(), 2).' was automatically credited to the Admin Card (Ref: '.$payNext->transaction_id.').');
            }

            // GCash proof collected in the Modify modal — submit it now and go to receipt.
            if (
                $request
                && PaymentMethod::needsProof($paymentMethod)
                && $request->hasFile('proof_image')
                && filled($request->input('reference_number'))
            ) {
                $result = app(PaymentProofService::class)->submit(
                    $payNext,
                    $request->file('proof_image'),
                    (string) $request->input('reference_number'),
                    (float) $payNext->chargeAmount(),
                    Auth::user()->name,
                );
                if ($result['ok'] && $payNext->booking) {
                    \App\Support\Realtime::bumpBookings();
                    \App\Support\Realtime::bumpPayments();

                    return redirect()->route('tourist.bookings.receipt', $payNext->booking)
                        ->with('success', trim($baseMsg.' '.$result['message']));
                }
            }
        }

        $success = $paymentMethod
            ? ('Payment started for '.$booking->reference_no.'. '.implode(' ', $messages))
            : ("Booking {$booking->reference_no} updated. ".implode(' ', $messages));

        return $this->redirectAfterStayChange($success, $payNext);
    }

    /**
     * After a stay change that created a pending charge, send the guest to the payment page.
     */
    private function redirectAfterStayChange(string $message, ?Payment $payment)
    {
        \App\Support\Realtime::bumpBookings();
        if ($payment && $payment->status === 'pending') {
            \App\Support\Realtime::bumpPayments();
            if (PaymentMethod::isCash($payment->gateway) || $payment->is_cash_on_arrival) {
                return redirect()->route('tourist.bookings.receipt', $payment->booking)
                    ->with('success', $message.' Pay at the front desk and keep this receipt.');
            }
            if (PaymentMethod::isGateway($payment->gateway) || app(XenditService::class)->isXenditPayment($payment)) {
                return redirect()->route('tourist.payments.pay-online', $payment)->with('success', $message);
            }
            if (PaymentMethod::needsProof($payment->gateway)) {
                return redirect()->route('tourist.payments.send', $payment)->with('success', $message);
            }

            return redirect()->route('tourist.payments.checkout', $payment)->with('success', $message);
        }

        if ($payment && $payment->status === 'success' && $payment->booking) {
            return redirect()->route('tourist.bookings.receipt', $payment->booking)->with('success', $message);
        }

        return redirect()->route('tourist.bookings')->with('success', $message);
    }

    public function checkoutPayment(Payment $payment)
    {
        Gate::authorize('uploadProof', $payment);
        if (($payer = $payment->payer())->isNot($payment)) {
            return redirect()->route('tourist.payments.checkout', $payer);
        }

        if ($payment->status === 'success') {
            return redirect()->route('tourist.bookings.receipt', $payment->booking)
                ->with('success', 'This payment is already confirmed.');
        }

        if ($payment->status !== 'pending') {
            return redirect()->route('tourist.bookings')->with('error', 'This payment is not awaiting checkout.');
        }

        $payment->loadMissing('booking.accommodationUnit');
        PaymentMethod::ensureGuestMethods();

        return view('public.pay-checkout', [
            'payment' => $payment,
            'booking' => $payment->booking,
            'plan' => [
                'due' => (float) $payment->amount,
                'lines' => ['Balance for '.$payment->booking?->reference_no],
                'summary' => [
                    'ref' => $payment->booking?->reference_no,
                    'unit' => $payment->booking?->accommodationUnit?->unit_number ?? 'Stay',
                ],
            ],
            'methods' => PaymentMethod::catalog()->filter(fn ($m) => in_array($m->code, PaymentMethod::GUEST_CODES, true))->values(),
            'resortInfo' => $this->clientResortInfo(),
            'checkoutMode' => 'payment',
        ]);
    }

    public function chooseCheckoutPayment(Request $request, Payment $payment)
    {
        Gate::authorize('uploadProof', $payment);
        if (($payer = $payment->payer())->isNot($payment)) {
            return redirect()->route('tourist.payments.checkout', $payer);
        }

        if ($payment->status !== 'pending') {
            return redirect()->route('tourist.bookings')->with('error', 'This payment can no longer be changed.');
        }

        $data = $request->validate([
            'payment_method' => PaymentMethod::methodRule(true),
            'card_last_four' => 'nullable|digits:4',
            'payment_plan' => 'nullable|in:full,down',
        ]);

        $method = $data['payment_method'];
        $isCash = PaymentMethod::isCash($method);
        $meta = $payment->metadata ?? [];
        $stayTotal = (float) ($meta['stay_total'] ?? $payment->booking?->total_amount ?? $payment->amount);
        $plan = ($data['payment_plan'] ?? ($meta['payment_plan'] ?? 'full')) === 'down' ? 'down' : 'full';
        $due = $plan === 'down' && \App\Support\BookingRules::downPaymentEnabled()
            ? round($stayTotal * (\App\Support\BookingRules::downPaymentPercent() / 100), 2)
            : (float) $payment->amount;
        if ($due <= 0) {
            $due = (float) $payment->amount;
        }
        $meta['payment_plan'] = $plan;
        $meta['stay_total'] = $stayTotal;
        $meta['balance'] = round(max(0, $stayTotal - $due), 2);
        $meta['chosen_at_checkout'] = now()->toDateTimeString();

        $payment->update([
            'gateway' => $method,
            'payment_channel' => $method,
            'amount' => $due,
            'is_cash_on_arrival' => $isCash,
            'card_last_four' => PaymentMethod::isCard($method) ? ($data['card_last_four'] ?? $payment->card_last_four) : null,
            'metadata' => $meta,
        ]);

        \App\Support\Realtime::bumpPayments();
        \App\Support\Realtime::bumpBookings();

        if ($isCash) {
            return redirect()->route('tourist.bookings.receipt', $payment->booking)
                ->with('success', 'Cash on arrival selected. Show this receipt at the front desk when you pay.');
        }

        if (PaymentMethod::isCard($method)) {
            $paid = $this->bookings->completeCardPayment(
                $payment->fresh(),
                $data['card_last_four'] ?? $payment->card_last_four,
                Auth::user()->name
            );

            return redirect()->route('tourist.bookings.receipt', $paid->booking)
                ->with('success', 'Card payment of ₱'.number_format((float) $paid->chargeAmount(), 2).' was automatically processed and credited to the Admin Card (Ref: '.$paid->transaction_id.').');
        }

        if (PaymentMethod::isGateway($method) || app(XenditService::class)->isXenditPayment($payment->fresh())) {
            return redirect()->route('tourist.payments.pay-online', $payment)
                ->with('success', 'Continue to online payment to confirm your booking add-on.');
        }

        return redirect()->route('tourist.payments.send', $payment)
            ->with('success', 'Complete payment, then submit your reference and receipt to confirm.');
    }

    public function cancelBooking(Request $request, Booking $booking, \App\Services\CancellationRequestService $cancellations)
    {
        Gate::authorize('cancel', $booking);

        $data = $request->validate([
            'cancellation_reason' => 'nullable|string|max:500',
            'refund_method' => 'nullable|in:gcash,gotyme,bank,cash,resort_credit',
            'recipient_name' => 'nullable|string|max:120',
            'recipient_account' => 'nullable|string|max:120',
            'request_force_majeure' => 'nullable|boolean',
        ]);

        try {
            $cancellation = $cancellations->submit($booking, $request->user(), $data['cancellation_reason'] ?? null,
                \Illuminate\Support\Arr::except($data, ['cancellation_reason']));
        } catch (InvalidBookingTransitionException $e) {
            return $request->expectsJson()
                ? response()->json(['code' => 'action_unavailable', 'message' => $e->getMessage()], 409)
                : back()->with('error', $e->getMessage());
        }

        $message = 'Your cancellation request has been submitted. Your reservation remains active until the request is approved.';

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'cancellation_request' => $cancellation->payload()], 202)
            : redirect()->route('tourist.bookings')->with('success', $message);
    }

    public function storeSpecialResortBooking(Request $request)
    {
        $proofLater = $this->proofLater($request);
        $maxDate = \App\Support\BookingRules::maxBookingDateString();
        $maxDateLabel = \App\Support\BookingRules::maxBookingDateDisplay();
        $request->validate([
            'check_in_date'    => "required|date|after:today|before_or_equal:{$maxDate}",
            'check_out_date'   => "required|date|after:check_in_date|before_or_equal:{$maxDate}",
            'guests_count'     => 'required|integer|min:1|max:'.\App\Models\CapacitySchedule::visitorCap(),
            'special_requests' => 'nullable|string|max:1000',
            'occasion'         => ['nullable', 'string', 'max:120', function ($attribute, $value, $fail) {
                if ($value !== null && $value !== '' && ! in_array($value, Booking::occasions(), true)) {
                    $fail('Choose an occasion from the list.');
                }
            }],
            'activity_ids'     => 'nullable|array|max:12',
            'activity_ids.*'   => 'bail|integer|exists:resort_activities,id',
            'activity_people'  => 'nullable|array|max:12',
            'activity_people.*' => 'nullable|integer|min:1|max:500',
            'payment_method'   => PaymentMethod::methodRule(),
            'discount_id'      => 'nullable|integer|exists:discounts,id',
            'discount_code'    => 'nullable|string|max:40',
            'agree_terms'      => 'accepted',
        ] + PaymentMethod::extraRules($request->input('payment_method'), ! $proofLater), PaymentMethod::proofMessages() + self::TERMS_MESSAGE + [
            'booking_date.after'            => 'Online reservations must be booked at least 1 day in advance. The earliest available check-in date is tomorrow ('.now()->addDay()->format('m/d/Y').').',
            'check_in_date.after'           => 'Online reservations must be booked at least 1 day in advance. The earliest available check-in date is tomorrow ('.now()->addDay()->format('m/d/Y').').',
            'booking_date.before_or_equal'  => "Reservations can only be booked up to 1 year in advance (latest date: {$maxDateLabel}).",
            'check_in_date.before_or_equal' => "Reservations can only be booked up to 1 year in advance (latest date: {$maxDateLabel}).",
            'check_out_date.before_or_equal'=> "Check-out cannot be more than 1 year from today (latest date: {$maxDateLabel}).",
        ]);

        if ($message = PaymentMethod::proofError($request, ! $proofLater)) {
            return back()->with('error', $message)->withInput();
        }

        $discountVerification = $this->validateAndStoreDiscountVerification($request);
        $user = Auth::user();

        try {
            $booking = $this->bookings->createSpecialResort([
                'check_in'         => $request->check_in_date,
                'check_out'        => $request->check_out_date,
                'guests_count'     => $request->guests_count,
                'user_id'          => $user->id,
                'special_requests' => $this->occasionNote($request),
                'payment_method'            => $request->payment_method,
                'payment_plan'              => $request->input('payment_plan', 'full'),
                'custom_downpayment_amount' => $request->filled('custom_downpayment_amount') ? (float) $request->input('custom_downpayment_amount') : null,
                'discount_id'               => $request->input('discount_id') ?: null,
                'discount_code'    => $request->input('discount_code') ?: null,
                'gcash_method'     => $request->input('gcash_method', 'receipt'),
                'card_last_four'   => PaymentMethod::isCard($request->payment_method) ? $request->card_last_four : null,
            ] + $discountVerification);
        } catch (BookingConflictException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        $this->attachOnlineProof($request, $booking);

        if (PaymentMethod::isCard($request->payment_method) && ! $request->hasFile('proof_image')) {
            if ($cardPayment = $booking->payment()->first()) {
                $this->bookings->completeCardPayment($cardPayment, $request->input('card_last_four'), $user->name);
            }
            $booking->refresh();
        }

        AuditLog::log('special_resort_booking_requested', $booking, null, $booking->toArray() + ['terms_accepted_at' => now()->toDateTimeString()]);

        NotificationModel::notifyUser(
            $user->id,
            'booking',
            'Exclusive Resort Booking Submitted',
            "Your exclusive full-resort booking request ({$booking->reference_no}) was submitted. Management will review and confirm availability.",
            ['booking_id' => $booking->id, 'reference_no' => $booking->reference_no]
        );
        NotificationModel::notifyAdminsOnly(
            'booking',
            'New Exclusive Resort Booking Request',
            "{$user->name} requested exclusive full-resort booking for {$booking->checkInDate()->format('m/d/Y')} to {$booking->checkOutDate()->format('m/d/Y')} ({$booking->nights_count} nights, ₱" . number_format($booking->total_amount, 2) . ').',
            ['booking_id' => $booking->id, 'reference_no' => $booking->reference_no]
        );

        $booking->load('payment');
        $cardSettled = PaymentMethod::isCard($request->payment_method) && $booking->payment?->status === 'success';
        $msg = $cardSettled
            ? "Exclusive full-resort request {$booking->reference_no} was sent and your Card payment was credited to the Admin Card (Ref: {$booking->payment->transaction_id}). Management will review and confirm your dates."
            : "Exclusive full-resort request {$booking->reference_no} was sent. Management will review it before the whole resort is reserved for your dates.";

        if (PaymentMethod::isGateway($request->payment_method)) {
            return $this->openXendit($booking->payment()->first(), $request->boolean('wizard') ? 'wizard' : 'portal');
        }

        $hasProof = $request->hasFile('proof_image') || trim((string) $request->input('reference_number')) !== '';
        if ($request->boolean('wizard')) {
            return redirect()->route('public.booking', ['done' => $booking->reference_no])->with('success', $msg);
        }

        if ((PaymentMethod::needsProof($request->payment_method) || PaymentMethod::isCard($request->payment_method)) && ($hasProof || $cardSettled)) {
            return redirect()->route('tourist.bookings.receipt', $booking)->with('success', $msg);
        }

        if ($proofLater && ($payment = $booking->payment()->first())) {
            return redirect()->route('tourist.payments.send', $payment)
                ->with('success', "Exclusive request {$booking->reference_no} is saved. Send the payment, then submit your reference number and receipt below.");
        }

        return redirect()->route('tourist.bookings')->with('success', $msg);
    }

    public function bookingReceipt(Request $request, Booking $booking)
    {
        Gate::authorize('view', $booking);
        if ($request->expectsJson()) {
            return response()->json(['booking_id' => $booking->id, 'reference_no' => $booking->displayReference()] + $booking->financialSummary());
        }

        $booking->load(['accommodationUnit', 'activities', 'payment', 'user']);

        return view('public.booking-receipt', [
            'booking' => $booking,
            'payment' => $booking->payment,
            'resortInfo' => $this->clientResortInfo(),
        ] + $booking->financialSummary());
    }

    public function bookingReceiptPdf(Request $request, Booking $booking)
    {
        Gate::authorize('view', $booking);
        $booking->load(['accommodationUnit', 'activities', 'payment', 'user']);

        return \Barryvdh\DomPDF\Facade\Pdf::loadView(
            'pdf.receipt',
            compact('booking') + $booking->financialSummary()
        )->download("receipt-{$booking->displayReference()}.pdf");
    }

    public function checkAvailability(Request $request, AccommodationUnit $unit)
    {
        $hourly = $request->query('stay_type') === 'hour' || $request->filled('hour_start');
        $hours = max(1, min(12, (int) $request->query('hours_count', $request->query('hours', 1))));
        $hourStart = (string) $request->query('hour_start', '');
        $id = $request->query('booking_id', $request->query('exclude_booking_id'));
        $excludeId = [];
        if ($id !== null) {
            $editing = Booking::findOrFail($id);
            Gate::authorize('modify', $editing);
            $excludeId = $editing->groupSiblings()->pluck('id')->all();
        }
        if ($hourly && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $hourStart)) {
            $startAt = \Carbon\Carbon::parse($request->query('check_in', now()->format('Y-m-d')) . ' ' . $hourStart);
            $endAt = $startAt->copy()->addHours($hours);
            $exclusive = $endAt->copy()->startOfDay();
            if ($endAt->gt($exclusive)) {
                $exclusive->addDay();
            }
            $checkIn = $startAt->format('Y-m-d');
            $checkOut = $exclusive->format('Y-m-d');
            $nights = 0;
            $conflict = Booking::getConflictingBooking($unit->id, $checkIn, $checkOut, $excludeId, $hourStart, $hours);
        } else {
            [$checkIn, $checkOut, $nights] = Booking::normaliseStay(
                $request->query('check_in', now()->format('Y-m-d')),
                $request->query('check_out', now()->addDay()->format('Y-m-d'))
            );
            $conflict = Booking::getConflictingBooking($unit->id, $checkIn, $checkOut, $excludeId);
        }

        $isAvailable = ($conflict === null) && $unit->is_available
            && ! $unit->isBlockedOnDates($checkIn, $checkOut) && (! $hourly || $unit->allowsHourly());
        $activityIds = array_filter(array_map('intval', (array) $request->query('activity_ids', [])));
        $activityPeople = [];
        foreach ((array) $request->query('activity_people', []) as $id => $people) {
            $activityPeople[(int) $id] = (int) $people;
        }
        $breakdown = app(\App\Services\BookingService::class)->quoteStay(
            $unit,
            $hourly,
            $hourly ? $hours : 0,
            (int) $nights,
            $activityIds,
            $activityPeople,
            [
                'payment_method' => (string) $request->query('payment_method', 'gcash'),
                'payment_plan' => (string) $request->query('payment_plan', 'full'),
            ]
        );

        return response()->json([
            'available'        => $isAvailable,
            'code'             => $isAvailable ? null : 'room_unavailable',
            'message'          => $isAvailable ? null : "{$unit->unit_number} is unavailable for the selected dates.",
            'unit_id'          => $unit->id,
            'unit_name'        => $unit->unit_number,
            'check_in'         => $checkIn,
            'check_out'        => $checkOut,
            'nights'           => $nights,
            'hours'            => $hourly ? $hours : null,
            'price_per_night'  => (float) $unit->price_per_night,
            'price_per_hour'   => $unit->hourlyRate(),
            'total_amount'     => $breakdown->grandTotal,
            'price_breakdown'  => $breakdown->toArray(),
            'tax_note'         => $breakdown->taxNote,
            'conflict_message' => $conflict ? ($hourly ? "{$unit->unit_number} is already booked for that time." : "{$unit->unit_number} is already booked on these dates.") : (! $unit->is_available ? "{$unit->unit_number} is marked unavailable." : null),
            'booked_ranges'    => Booking::publicCalendarRanges(Booking::getBookedDateRangesForUnit($unit->id), $excludeId),
        ]);
    }

    private function attachOnlineProof(Request $request, Booking $booking): void
    {
        $payment = $booking->payment()->first();
        if (! $payment) {
            return;
        }

        $this->attachProofToPayment($request, $payment);
    }

    /** Save optional card/GCash proof onto a pending charge and move add-on requests into review. */
    private function attachProofToPayment(Request $request, Payment $payment): void
    {
        $method = (string) $request->input('payment_method', $payment->gateway);
        if (! PaymentMethod::needsProof($method) && ! (PaymentMethod::isCard($method) && ($request->hasFile('proof_image') || $request->filled('reference_number')))) {
            return;
        }

        $reference = trim((string) $request->input('reference_number'));
        $updates = [];

        if ($request->hasFile('proof_image')) {
            $updates['proof_path'] = $request->file('proof_image')->store('payments', 'public');
        }

        if ($reference !== '') {
            $updates['transaction_id'] = PaymentMethod::normaliseReference(
                (string) ($request->input('payment_method') ?: $payment->gateway),
                $reference
            );
        }

        if ($updates === []) {
            return;
        }

        $payment->update($updates);

        $extension = BookingExtension::query()->where('payment_id', $payment->id)->first();
        if ($extension && $extension->status === BookingExtension::STATUS_AWAITING_PAYMENT) {
            $extension->update(['status' => BookingExtension::STATUS_UNDER_REVIEW]);
        }

        $schedule = BookingScheduleRequest::query()->where('payment_id', $payment->id)->first();
        if ($schedule && $schedule->status === BookingScheduleRequest::STATUS_AWAITING_PAYMENT) {
            $schedule->update(['status' => BookingScheduleRequest::STATUS_UNDER_REVIEW]);
        }

        $booking = $payment->booking;
        if ($booking) {
            NotificationModel::notifyAdminsAndStaffIf(
                \App\Support\BookingRules::notifyPaymentProof(),
                'payment',
                'Payment proof submitted',
                Auth::user()->name.' sent payment proof for booking '.$booking->reference_no.'. Review it and approve the payment.',
                ['booking_id' => $booking->id, 'payment_id' => $payment->id]
            );
        }
    }

    /** Allow GCash QR checkout to defer proof to the auto-generated localhost QR payment page. */
    private function validateAndStoreDiscountVerification(Request $request): array
    {
        if (! \App\Models\Discount::ready()) {
            return [];
        }

        $discount = null;
        if ($request->filled('discount_id')) {
            $discount = \App\Models\Discount::find((int) $request->input('discount_id'));
            if ($discount && ! $discount->isCurrentlyValid()) {
                $elig = $discount->evaluatePromotionEligibility();
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'discount_id' => $elig['reason'] ?: "{$discount->name} is not currently available.",
                ]);
            }
        } elseif ($request->filled('discount_code')) {
            $code = strtoupper(trim((string) $request->input('discount_code')));
            $discount = \App\Models\Discount::activeValid()->whereRaw('UPPER(code) = ?', [$code])->first();
        }

        if (! $discount) {
            return [];
        }

        // If this discount requires a promo code, verify the guest entered the matching code.
        if (! empty($discount->code)) {
            $entered = strtoupper(trim((string) $request->input('discount_code', '')));
            if ($entered !== strtoupper((string) $discount->code)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'discount_code' => "Enter the valid promo code to apply {$discount->name}.",
                ]);
            }
        }

        if (! $discount->requires_id) {
            return [];
        }

        $eligibleCount = max(1, (int) $request->input('eligible_discount_guests', 1));

        $validated = $request->validate([
            'discount_holder_name'           => 'required|string|min:2|max:120',
            'discount_id_number'             => 'required|string|min:2|max:80',
            'discount_proof_image'           => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
            'eligible_discount_guests'       => 'nullable|integer|min:1|max:50',
            'discount_extra_holders'         => 'nullable|array',
            'discount_extra_holders.*'       => 'nullable|string|min:2|max:120',
            'discount_extra_id_numbers'      => 'nullable|array',
            'discount_extra_id_numbers.*'    => 'nullable|string|min:2|max:80',
            'discount_extra_proof_images'    => 'nullable|array',
            'discount_extra_proof_images.*'  => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'discount_claim_ids'             => 'nullable|array',
            'discount_claim_ids.*'           => 'nullable|integer|exists:discounts,id',
            'discount_claim_holders'         => 'nullable|array',
            'discount_claim_holders.*'       => 'nullable|string|min:2|max:120',
            'discount_claim_numbers'         => 'nullable|array',
            'discount_claim_numbers.*'       => 'nullable|string|min:2|max:80',
            'discount_claim_proofs'          => 'nullable|array',
            'discount_claim_proofs.*'        => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
        ], [
            'discount_holder_name.required' => "Enter the ID holder's full name to apply {$discount->name}.",
            'discount_id_number.required'   => "Enter the valid ID number to apply {$discount->name}.",
            'discount_proof_image.required' => "Upload a clear photo of the valid ID to apply {$discount->name}.",
            'discount_proof_image.image'    => 'The discount ID proof must be a valid image (JPG, PNG, or WebP).',
        ]);

        $path = $request->file('discount_proof_image')->store('discount-proofs', 'public');

        $extraIds = [];
        $extraHolders = (array) $request->input('discount_extra_holders', []);
        $extraNums = (array) $request->input('discount_extra_id_numbers', []);
        $extraFiles = (array) $request->file('discount_extra_proof_images', []);
        $neededExtras = max(0, $eligibleCount - 1);
        for ($idx = 0; $idx < $neededExtras; $idx++) {
            $h = trim((string) ($extraHolders[$idx] ?? ''));
            $n = trim((string) ($extraNums[$idx] ?? ''));
            $f = $extraFiles[$idx] ?? null;
            if ($h !== '' && $n !== '' && $f) {
                $extraIds[] = [
                    'holder_name' => $h,
                    'id_number'   => $n,
                    'proof_path'  => $f->store('discount-proofs', 'public'),
                ];
            }
        }

        // Mixed guest discount claims (e.g., Grandma Senior Citizen + 2 Students in the same booking)
        $mixedDiscIds = (array) $request->input('discount_claim_ids', []);
        $mixedHolders = (array) $request->input('discount_claim_holders', []);
        $mixedNumbers = (array) $request->input('discount_claim_numbers', []);
        $mixedProofs = (array) $request->file('discount_claim_proofs', []);
        $mixedClaims = [];
        $seenIdNumbers = [strtoupper(trim($validated['discount_id_number'])) => true];

        foreach ($mixedDiscIds as $mIdx => $mDiscId) {
            $mDiscId = (int) $mDiscId;
            $mHolder = trim((string) ($mixedHolders[$mIdx] ?? ''));
            $mNum = trim((string) ($mixedNumbers[$mIdx] ?? ''));
            $mFile = $mixedProofs[$mIdx] ?? null;
            if ($mDiscId <= 0 || $mHolder === '' || $mNum === '' || ! $mFile) {
                continue;
            }
            $normNum = strtoupper($mNum);
            if (isset($seenIdNumbers[$normNum])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'discount_claim_numbers' => "Duplicate ID number ({$mNum}). Each guest may only claim one discount.",
                ]);
            }
            $seenIdNumbers[$normNum] = true;
            $mixedClaims[] = [
                'discount_id' => $mDiscId,
                'holder_name' => $mHolder,
                'id_number'   => $mNum,
                'proof_path'  => $mFile->store('discount-proofs', 'public'),
            ];
        }

        $result = [
            'discount_holder_name'         => trim($validated['discount_holder_name']),
            'discount_id_number'           => trim($validated['discount_id_number']),
            'discount_proof_path'          => $path,
            'discount_verification_status' => 'pending',
            'eligible_discount_guests'     => max(1, 1 + count($extraIds) + count($mixedClaims)),
            'discount_additional_ids'      => $extraIds,
        ];

        if ($mixedClaims !== []) {
            $allClaims = [[
                'discount_id' => $discount->id,
                'holder_name' => trim($validated['discount_holder_name']),
                'id_number'   => trim($validated['discount_id_number']),
                'proof_path'  => $path,
            ]];
            foreach ($extraIds as $ex) {
                $allClaims[] = [
                    'discount_id' => $discount->id,
                    'holder_name' => $ex['holder_name'],
                    'id_number'   => $ex['id_number'],
                    'proof_path'  => $ex['proof_path'],
                ];
            }
            foreach ($mixedClaims as $mc) {
                $allClaims[] = $mc;
            }
            $result['discount_claims'] = $allClaims;
        }

        return $result;
    }

    /**
     * Parse optional per-guest manifest rows (guests[*]) from the booking form.
     * Any blank companion row is safely skipped; any row claiming an ID-required discount
     * is validated (age >= 60 for Senior, non-duplicate ID number, uploaded ID photo) and merged into discount_claims.
     *
     * @return array{0: list<array<string, mixed>>, 1: array<string, mixed>}
     */
    private function extractGuestManifest(Request $request, array $existingDiscountVerification = []): array
    {
        $rawGuests = $request->input('guests', []);
        if (! is_array($rawGuests) || $rawGuests === []) {
            return [[], []];
        }

        $request->validate([
            'guests'                => 'nullable|array|max:100',
            'guests.*.first_name'   => 'nullable|string|max:80',
            'guests.*.middle_name'  => 'nullable|string|max:80',
            'guests.*.last_name'    => 'nullable|string|max:80',
            'guests.*.age'          => 'nullable|integer|min:0|max:120',
            'guests.*.discount_id'  => 'nullable|integer|exists:discounts,id',
            'guests.*.assigned_unit_id' => 'nullable|integer|exists:accommodation_units,id',
            'booker_is_staying'    => 'sometimes|boolean',
            'guests.*.id_number'    => 'nullable|string|max:80',
            'guests.*.proof_image'  => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        $manifest = [];
        $rosterClaims = [];
        $seenIdNumbers = [];
        if (! empty($existingDiscountVerification['discount_id_number'])) {
            $seenIdNumbers[strtoupper(trim((string) $existingDiscountVerification['discount_id_number']))] = true;
        }
        foreach ((array) ($existingDiscountVerification['discount_claims'] ?? []) as $ec) {
            if (! empty($ec['id_number'])) {
                $seenIdNumbers[strtoupper(trim((string) $ec['id_number']))] = true;
            }
        }

        $guestNumber = 0;
        foreach ($rawGuests as $idx => $gRow) {
            if (! is_array($gRow)) {
                continue;
            }
            $first = trim((string) ($gRow['first_name'] ?? ''));
            $middle = trim((string) ($gRow['middle_name'] ?? ''));
            $last = trim((string) ($gRow['last_name'] ?? ''));
            $ageRaw = $gRow['age'] ?? null;
            $age = ($ageRaw !== null && $ageRaw !== '') ? (int) $ageRaw : null;
            $discId = ! empty($gRow['discount_id']) ? (int) $gRow['discount_id'] : null;
            $idNum = trim((string) ($gRow['id_number'] ?? ''));
            $proofFile = $request->file("guests.{$idx}.proof_image");

            // Skip completely empty optional companion rows
            if ($first === '' && $last === '' && $discId === null) {
                continue;
            }

            $guestNumber++;
            $displayIdx = $guestNumber;
            $category = \App\Models\BookingGuest::categoryForAge($age);

            $claimPayload = null;
            if ($discId && \App\Models\Discount::ready()) {
                $discModel = \App\Models\Discount::find($discId);
                if ($discModel && $discModel->isCurrentlyValid()) {
                    if (! $discModel->isGuestClassificationDiscount()) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            "guests.{$idx}.discount_id" => "{$discModel->name} is a reservation-wide promotion. Select it under Reservation Promotions instead of Guest Classification.",
                        ]);
                    }
                    if ($category === \App\Models\BookingGuest::CATEGORY_INFANT_FREE) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            "guests.{$idx}.discount_id" => "Guest #{$displayIdx} is aged 2 or below (already free of charge) and does not need a discount.",
                        ]);
                    }
                    if (str_contains(strtolower($discModel->name), 'senior') && $age !== null && $age < 60) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            "guests.{$idx}.age" => "Guest #{$displayIdx}: Senior Citizen discount requires age 60 or above.",
                        ]);
                    }
                    if ($discModel->requires_id) {
                        if ($first === '' || $last === '') {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                "guests.{$idx}.first_name" => "Guest #{$displayIdx}: Enter first and last name to claim {$discModel->name}.",
                            ]);
                        }
                        if ($idNum === '') {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                "guests.{$idx}.id_number" => "Guest #{$displayIdx}: Enter the {$discModel->requiredIdSummary()} number to claim {$discModel->name}.",
                            ]);
                        }
                        if (! $proofFile) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                "guests.{$idx}.proof_image" => "Guest #{$displayIdx}: Upload a photo of the {$discModel->requiredIdSummary()} to claim {$discModel->name}.",
                            ]);
                        }
                        $normNum = strtoupper($idNum);
                        if (isset($seenIdNumbers[$normNum])) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                "guests.{$idx}.id_number" => "Guest #{$displayIdx}: Duplicate ID number ({$idNum}). Each guest may only claim one discount.",
                            ]);
                        }
                        $seenIdNumbers[$normNum] = true;
                        $proofPath = $proofFile->store('discount-proofs', 'public');
                        $fullName = trim(collect([$first, $middle, $last])->filter()->implode(' '));
                        $claimPayload = [
                            'discount_id' => $discModel->id,
                            'holder_name' => $fullName,
                            'id_number'   => $idNum,
                            'proof_path'  => $proofPath,
                            'guest_index' => $displayIdx,
                        ];
                        $rosterClaims[] = $claimPayload;
                    }
                } else {
                    $discId = null;
                }
            }

            $manifest[] = [
                'guest_index'    => $displayIdx,
                'is_primary'     => $displayIdx === 1 && $request->boolean('booker_is_staying', true),
                'assigned_unit_id' => isset($gRow['assigned_unit_id']) ? (int) $gRow['assigned_unit_id'] : null,
                'first_name'     => $first !== '' ? $first : 'Guest',
                'middle_name'    => $middle !== '' ? $middle : null,
                'last_name'      => $last !== '' ? $last : "#{$displayIdx}",
                'age'            => $age,
                'guest_category' => $category,
                'discount_id'    => $discId,
                'id_number'      => $idNum !== '' ? $idNum : null,
            ];
        }

        $overlay = [];
        if ($rosterClaims !== []) {
            $mergedClaims = (array) ($existingDiscountVerification['discount_claims'] ?? []);
            // If top-level discount already had a single claim without discount_claims array, include it first
            if ($mergedClaims === [] && ! empty($existingDiscountVerification['discount_proof_path']) && $request->filled('discount_id')) {
                $mergedClaims[] = [
                    'discount_id' => (int) $request->input('discount_id'),
                    'holder_name' => $existingDiscountVerification['discount_holder_name'] ?? 'Guest',
                    'id_number'   => $existingDiscountVerification['discount_id_number'] ?? 'N/A',
                    'proof_path'  => $existingDiscountVerification['discount_proof_path'],
                ];
            }
            foreach ($rosterClaims as $rc) {
                $mergedClaims[] = $rc;
            }
            $first = $mergedClaims[0];
            $overlay = [
                'discount_id'                  => $first['discount_id'],
                'discount_holder_name'         => $first['holder_name'],
                'discount_id_number'           => $first['id_number'],
                'discount_proof_path'          => $first['proof_path'],
                'discount_verification_status' => 'pending',
                'eligible_discount_guests'     => count($mergedClaims),
                'discount_claims'              => $mergedClaims,
            ];
        }

        return [$manifest, $overlay];
    }

    /**
     * Validate reservation-wide promotion eligibility early and prevent overlapping
     * discounts on the same qualifying charge (matching DiscountClaimPricing rules).
     *
     * @param  AccommodationUnit[]  $units
     */
    private function assertPromotionEligibilityForBooking(Request $request, array $units, array $manifestDiscountOverlay = []): void
    {
        if (! \App\Models\Discount::ready()) {
            return;
        }

        $promo = null;
        if ($request->filled('discount_id')) {
            $promo = \App\Models\Discount::find((int) $request->input('discount_id'));
        } elseif ($request->filled('discount_code')) {
            $code = strtoupper(trim((string) $request->input('discount_code')));
            $promo = \App\Models\Discount::activeValid()->whereRaw('UPPER(code) = ?', [$code])->first();
        }
        if (! $promo) {
            return;
        }

        $guestClaimIds = collect((array) ($manifestDiscountOverlay['discount_claims'] ?? []))
            ->pluck('discount_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($guestClaimIds !== [] && $promo->isGuestClassificationDiscount()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'discount_id' => "{$promo->name} is handled under Guest Classification and cannot be duplicated under Reservation Promotions.",
            ]);
        }

        $hourly = $request->input('stay_type') === 'hour';
        $hours = $hourly ? max(1, (int) $request->input('hours_count', 1)) : 0;
        $nights = 1;
        if (! $hourly && $request->filled('booking_date')) {
            [, , $nights] = Booking::normaliseStay((string) $request->input('booking_date'), $request->input('check_out_date'));
        }

        $roomSub = 0.0;
        $cottageSub = 0.0;
        $unitTypes = [];
        foreach ($units as $u) {
            if (! $u) {
                continue;
            }
            $unitTypes[] = (string) $u->unit_type;
            $uSub = $hourly
                ? round($u->hourlyRate() * $hours, 2)
                : round((float) $u->price_per_night * max(1, $nights), 2);
            if ($u->unit_type === 'cottage') {
                $cottageSub += $uSub;
            } else {
                $roomSub += $uSub;
            }
        }

        $actTotal = 0.0;
        $actIds = array_values(array_filter(array_map('intval', (array) $request->input('activity_ids', []))));
        if ($actIds !== []) {
            $actPeople = (array) $request->input('activity_people', []);
            $activities = \App\Models\ResortActivity::whereIn('id', $actIds)->get();
            foreach ($activities as $act) {
                $qty = max(1, (int) ($actPeople[$act->id] ?? 1));
                $actTotal += round((float) $act->price * $qty, 2);
            }
        }

        $guestDiscounts = $guestClaimIds !== []
            ? \App\Models\Discount::whereIn('id', $guestClaimIds)->get()->all()
            : [];

        $eligibility = $promo->evaluatePromotionEligibility([
            'unit_types' => $unitTypes,
            'room_subtotal' => round($roomSub, 2),
            'cottage_subtotal' => round($cottageSub, 2),
            'activity_total' => round($actTotal, 2),
            'gross_subtotal' => round($roomSub + $cottageSub + $actTotal, 2),
            'guest_discounts' => $guestDiscounts,
        ]);

        if (! $eligibility['eligible']) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'discount_id' => $eligibility['reason'] ?: "{$promo->name} cannot be applied to this booking.",
            ]);
        }
    }

    private function proofLater(Request $request): bool
    {
        return $request->input('payment_method') === 'gcash'
            && $request->input('gcash_method') === 'qr'
            && ! $request->hasFile('proof_image')
            && ! $request->filled('reference_number');
    }

    public function sendPayment(Request $request, Payment $payment)
    {
        Gate::authorize('uploadProof', $payment);
        if (($payer = $payment->payer())->isNot($payment)) {
            return redirect()->route('tourist.payments.send', $payer);
        }

        $xendit = app(XenditService::class);
        $viaXendit = $xendit->isXenditPayment($payment);
        if (! $viaXendit && ! PaymentMethod::needsProof($payment->gateway)) {
            return redirect()->route('tourist.bookings')->with('error', 'This booking is not paid online.');
        }
        if ($viaXendit) {
            $payment = $xendit->syncQuietly($payment);
        }

        $method = PaymentMethod::lookup($payment->gateway);
        $localGcash = (! $viaXendit && $payment->gateway === 'gcash' && empty($payment->metadata['booking_change_quote_id']))
            ? app(\App\Services\LocalGcashService::class)->qrDetails($payment, $request)
            : null;

        return view('public.pay-send', [
            'payment' => $payment->loadMissing('booking.accommodationUnit'),
            'viaXendit' => $viaXendit,
            'xenditReceived' => $viaXendit && $xendit->moneyReceived($payment),
            'method' => $method,
            'account' => $method ? PaymentMethod::details($method) : ['name' => '', 'number' => '', 'instructions' => ''],
            'localGcash' => $localGcash,
            'holdMinutes' => \App\Support\BookingRules::holdMinutes(),
            'resortInfo' => $this->clientResortInfo(),
        ]);
    }

    public function uploadPaymentProof(Request $request, Payment $payment)
    {
        Gate::authorize('uploadProof', $payment);

        $fromPage = $request->input('from') === 'page';
        $leave = function (string $type, string $message) use ($fromPage, $payment, $request) {
            if (! $fromPage) {
                return redirect()->route('tourist.bookings')->with($type, $message);
            }
            $back = redirect()->route('tourist.payments.send', $payment)->with($type, $message);

            return $type === 'error' ? $back->withInput($request->except('proof_image')) : $back;
        };

        $request->validate([
            'proof_image' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
            'reference_number' => 'required|string|max:40',
            'amount_sent' => ($fromPage ? 'required' : 'nullable').'|numeric|min:1|max:10000000',
        ], [
            'proof_image.required' => 'Upload the screenshot of your payment receipt.',
            'proof_image.image' => 'The receipt must be a JPG, PNG, or WEBP image.',
            'reference_number.required' => 'Enter the reference number from your receipt.',
            'amount_sent.required' => 'Enter the amount you sent.',
        ]);

        $result = app(PaymentProofService::class)->submit(
            $payment,
            $request->file('proof_image'),
            (string) $request->input('reference_number'),
            $request->filled('amount_sent') ? (float) $request->input('amount_sent') : null,
            Auth::user()->name,
        );

        if ($result['ok'] && PaymentMethod::needsProof($payment->gateway) && $payment->booking) {
            return redirect()->route('tourist.bookings.receipt', $payment->booking)
                ->with('success', $result['message']);
        }

        return $leave($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function payOnline(Payment $payment)
    {
        Gate::authorize('uploadProof', $payment);
        if (($payer = $payment->payer())->isNot($payment)) {
            return redirect()->route('tourist.payments.pay-online', $payer);
        }

        if (! app(XenditService::class)->isXenditPayment($payment)) {
            return redirect()->route('tourist.bookings')->with('error', 'This booking is not set to online payment.');
        }

        $payment = app(XenditService::class)->syncQuietly($payment);
        if ($payment->status === 'success') {
            return redirect()->route('tourist.bookings')->with('success', 'This payment is already confirmed.');
        }

        return $this->openXendit($payment, 'portal');
    }

    public function xenditReturn(Request $request, Payment $payment)
    {
        Gate::authorize('uploadProof', $payment);

        $xendit = app(XenditService::class);
        $payment = $xendit->syncQuietly($payment);
        $booking = $payment->booking;
        $ref = implode(', ', $payment->metadata['group_refs'] ?? [$booking->reference_no]);
        $exclusive = $booking->isSpecialResort();

        if ($payment->status === 'pending' && $request->query('result') !== 'cancelled' && $xendit->waitsForGuestProof($payment)) {
            return redirect()->route('tourist.payments.send', $payment)->with('success', $xendit->moneyReceived($payment)
                ? "Xendit received your payment for {$ref}. Enter your reference number and upload your receipt to finish."
                : "We are waiting for Xendit to confirm your payment for {$ref}. Then enter your reference number and upload your receipt to finish.");
        }

        if ($payment->status === 'success') {
            $msg = $exclusive
                ? "Payment received for {$ref}. Management will review your exclusive booking and confirm your dates."
                : "Payment received. Booking {$ref} is confirmed.";
            $type = 'success';
        } elseif ($request->query('result') === 'cancelled') {
            $msg = "The payment for {$ref} was not finished. Your booking is on hold — tap Pay now on My Bookings to try again.";
            $type = 'error';
        } else {
            $msg = "Thank you. We are waiting for Xendit to confirm the payment for {$ref}. This page updates once it arrives.";
            $type = 'success';
        }

        if ($request->query('from') === 'wizard' && $payment->status === 'success') {
            return redirect()->route($exclusive ? 'public.booking.exclusive' : 'public.booking', ['done' => $ref])->with($type, $msg);
        }

        return redirect()->route('tourist.bookings')->with($type, $msg);
    }

    private function openXendit(?Payment $payment, string $from)
    {
        if (! $payment) {
            return redirect()->route('tourist.bookings')->with('error', 'The booking was saved, but its payment record is missing. Please contact the resort.');
        }

        if ($payment->gateway === 'xendit_gcash' && \App\Support\PracticeGcash::enabled()) {
            return redirect()->route('tourist.payments.gcash', ['payment' => $payment, 'from' => $from]);
        }

        $back = fn (string $result) => PortalSites::clientUrl(route('tourist.payments.xendit-return', [
            'payment' => $payment->id,
            'result' => $result,
            'from' => $from,
        ], false));

        try {
            $url = app(XenditService::class)->checkoutUrl($payment, $back('paid'), $back('cancelled'));
        } catch (\Throwable $e) {
            report($e);
            $ref = $payment->booking->reference_no ?? 'Your booking';

            return redirect()->route('tourist.bookings')->with('error', "{$ref} was saved, but the payment page could not open. {$e->getMessage()} Tap Pay now to try again.");
        }

        return redirect()->away($url);
    }

    public function reviews()
    {
        $user = Auth::user();

        $myReviews = Review::with('booking.accommodationUnit')
            ->where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->get();

        $reviewedBookingIds = $myReviews->pluck('booking_id')->toArray();
        $myBookings = Booking::with('accommodationUnit')
            ->where('user_id', $user->id)
            ->whereIn('status', [Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED])
            ->whereNotIn('id', $reviewedBookingIds)
            ->orderBy('created_at', 'desc')
            ->get();

        return view('tourist.reviews', compact('myReviews', 'myBookings'));
    }

    public function storeReview(Request $request)
    {
        $request->validate([
            'booking_id' => 'bail|required|integer|exists:bookings,id',
            'rating'     => 'required|integer|min:1|max:5',
            'comment'    => 'required|string|max:1000',
        ]);

        $booking = Booking::findOrFail($request->booking_id);

        if ($booking->user_id !== Auth::id()) {
            abort(403);
        }

        if (!in_array($booking->status, [Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED], true)) {
            return back()->with('error', 'You can only write a review after your booking is completed (checked out).');
        }

        if (Review::where('booking_id', $booking->id)->exists()) {
            return back()->with('error', 'You have already submitted a review for this booking.');
        }

        $hasProfanity = Review::containsProfanity($request->comment);

        $review = Review::create(array_merge([
            'user_id'     => Auth::id(),
            'booking_id'  => $booking->id,
            'rating'      => $request->rating,
            'comment'     => $request->comment,
            'is_approved' => true,
        ], Review::blockedAttributes($request->comment)));

        AuditLog::log('review_submitted', $review, null, $review->toArray());

        if ($hasProfanity) {
            NotificationModel::notifyUser(
                $booking->user_id,
                'review',
                'Review Published (Comment Hidden)',
                "Thank you for reviewing your stay. Your {$review->rating}-star rating has been published. Your written comment was hidden due to inappropriate language.",
                ['review_id' => $review->id]
            );
            NotificationModel::notifyAdminsAndStaff(
                'review',
                'Guest Review Submitted (Inappropriate Language)',
                Auth::user()->name . " submitted a {$review->rating}-star review for stay {$booking->reference_no}. The comment was automatically blocked.",
                ['review_id' => $review->id]
            );

            return redirect()->route('tourist.reviews')->with('success', "Thank you. Your {$review->rating}-star rating has been published. Your comment was hidden due to inappropriate words.");
        }

        NotificationModel::notifyUser(
            $booking->user_id,
            'review',
            'Review Published',
            "Thank you for reviewing your stay. Your {$review->rating}-star review for stay {$booking->reference_no} is now live.",
            ['review_id' => $review->id]
        );
        NotificationModel::notifyAdminsAndStaff(
            'review',
            'New Guest Review Received',
            Auth::user()->name . " submitted a {$review->rating}-star review for stay {$booking->reference_no}.",
            ['review_id' => $review->id]
        );

        return redirect()->route('tourist.reviews')->with('success', 'Thank you. Your review has been published.');
    }

    private function occasionNote(Request $request): ?string
    {
        $notes = trim((string) $request->input('special_requests'));
        $occasion = trim((string) $request->input('occasion'));
        if ($occasion !== '' && ! str_starts_with($notes, 'Occasion:')) {
            $notes = 'Occasion: '.$occasion.($notes !== '' ? "\n\n".$notes : '');
        }

        return $notes !== '' ? $notes : null;
    }
}
