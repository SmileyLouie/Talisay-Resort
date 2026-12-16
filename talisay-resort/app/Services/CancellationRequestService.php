<?php

namespace App\Services;

use App\Exceptions\InvalidBookingTransitionException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\CancellationRequest;
use App\Models\NotificationModel;
use App\Models\Payment;
use App\Models\User;
use App\Services\Pricing\BookingFinancials;
use App\Support\ResortPolicy;
use Illuminate\Support\Facades\DB;

class CancellationRequestService
{
    public function __construct(private BookingService $bookings) {}

    public function submit(Booking $booking, User $guest, ?string $reason, array $payout): CancellationRequest
    {
        abort_unless((int) $booking->user_id === $guest->id, 403);

        $leadId = $booking->groupSiblings()->first()->id;

        return DB::transaction(function () use ($leadId, $guest, $reason, $payout) {
            $lead = Booking::query()->lockForUpdate()->findOrFail($leadId);
            $eligibility = ResortPolicy::canGuestCancelBooking($lead);
            if (! $eligibility['allowed']) {
                throw new InvalidBookingTransitionException($eligibility['reason']);
            }

            // QA-18: Block cancellation submission while a modification deposit payment is awaiting verification
            $hasOpenModificationDeposit = \App\Models\BookingChangeQuote::where('booking_id', $lead->id)
                ->where('expires_at', '>', now())
                ->whereIn('deposit_payment_id', Payment::query()->where('status', 'pending')->select('id'))
                ->exists();
            if ($hasOpenModificationDeposit) {
                throw new InvalidBookingTransitionException(
                    'A modification deposit for this reservation is awaiting verification. Wait for that payment to be verified or declined before requesting cancellation.'
                );
            }

            $existing = $lead->latestCancellationRequest()->where('status', CancellationRequest::PENDING)->first();
            if ($existing) {
                return $existing;
            }

            $request = CancellationRequest::create([
                'booking_id' => $lead->id,
                'requested_by' => $guest->id,
                'status' => CancellationRequest::PENDING,
                'reason' => $reason,
                'payout_details' => $payout,
            ]);
            AuditLog::log('cancellation_requested', $lead, null, ['cancellation_request_id' => $request->id]);
            NotificationModel::notifyAdminsAndStaff('booking', 'Cancellation Request', "Reservation {$lead->displayReference()} is awaiting cancellation review.", ['booking_id' => $lead->id]);

            return $request;
        }, 3);
    }

    public function decide(Booking $booking, CancellationRequest $request, User $staff, bool $approve, ?string $reason): CancellationRequest
    {
        abort_unless($staff->isAdmin() || ($staff->isStaff() && $staff->hasPermission('bookings', 'cancel')), 403);

        $leadId = $booking->groupSiblings()->first()->id;

        return DB::transaction(function () use ($leadId, $request, $staff, $approve, $reason) {
            $lead = Booking::query()->lockForUpdate()->findOrFail($leadId);
            abort_unless((int) $request->booking_id === $lead->id, 404);
            $request = CancellationRequest::query()->lockForUpdate()->findOrFail($request->id);
            $status = $approve ? CancellationRequest::APPROVED : CancellationRequest::DECLINED;
            if ($request->status === $status) {
                return $request;
            }
            if ($request->status !== CancellationRequest::PENDING) {
                throw new InvalidBookingTransitionException('This cancellation request has already been decided.');
            }

            $settlement = null;
            if ($approve) {
                if (! in_array($lead->status, [Booking::STATUS_PENDING, Booking::STATUS_PAID], true)) {
                    throw new InvalidBookingTransitionException('This reservation can no longer be cancelled.');
                }
                $ids = $lead->groupSiblings()->pluck('id')->sort()->values();
                Booking::whereKey($ids)->orderBy('id')->lockForUpdate()->get();
                $fundedIds = app(BookingFinancials::class)->fundedBookingIds($lead, true, $ids->all());
                Payment::whereIn('booking_id', $fundedIds)->orderBy('id')->lockForUpdate()->get();
                $lead->unsetRelation('payment');
                if ($lead->groupSiblings()->contains(fn (Booking $item) => ! in_array($item->status, [Booking::STATUS_PENDING, Booking::STATUS_PAID], true))) {
                    throw new InvalidBookingTransitionException('One of the reserved accommodations can no longer be cancelled.');
                }

                $preview = $this->bookings->previewCancellation($lead);
                $settlement = BookingFinancials::centavos($preview['kept']);
                $this->bookings->cancel($lead, $request->reason, 'cancellation_request_approved', $request->payout_details ?? []);
            }

            $request->update([
                'status' => $status,
                'decided_by' => $staff->id,
                'decision_reason' => $reason,
                'decided_at' => now(),
                'settlement_centavos' => $settlement,
            ]);
            AuditLog::log('cancellation_request_decided', $lead, null, [
                'cancellation_request_id' => $request->id, 'status' => $status, 'reason' => $reason,
                'settlement_centavos' => $settlement,
            ]);
            if (! $approve && $lead->user_id) {
                NotificationModel::notifyUser($lead->user_id, 'cancellation', 'Cancellation Request Declined', (string) $reason, ['booking_id' => $lead->id]);
            }

            return $request;
        }, 3);
    }
}
