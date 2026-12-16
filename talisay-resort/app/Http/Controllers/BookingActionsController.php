<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\CancellationRequest;
use App\Services\CancellationPolicyService;
use App\Support\ResortPolicy;
use Illuminate\Support\Facades\Gate;

class BookingActionsController extends Controller
{
    public function __invoke(Booking $booking, CancellationPolicyService $policy)
    {
        Gate::authorize('modify', $booking);
        $cancellation = $booking->cancellationRequest();
        $pending = $cancellation?->status === CancellationRequest::PENDING;
        $active = in_array($booking->status, [Booking::STATUS_PENDING, Booking::STATUS_PAID], true);
        $editable = $active && $booking->isGroupLead() && ! $booking->isSpecialResort()
            && ! $booking->allocations()->where('status', 'active')->exists();
        $reason = $pending ? 'This reservation has a pending cancellation request.' : 'This reservation is unavailable for online changes.';
        $dateRule = $policy->evaluateReschedule($booking);
        $used = (int) $booking->reschedule_count;
        $maximum = ResortPolicy::maxReschedulesPerBooking() ?: null;
        $remaining = $maximum === null ? null : max(0, $maximum - $used);
        $canReschedule = $editable && ! $pending && ! $booking->isHourly() && $dateRule['allowed'] && $remaining !== 0;
        $cancellable = ResortPolicy::canGuestCancelBooking($booking);
        $state = $booking->financialSummary();
        $financials = $state['financials'];

        return response()->json([
            'actions' => [
                'modify' => $this->action($editable && ! $pending, $reason),
                'reschedule' => $this->action($canReschedule,
                    ! $editable || $pending ? $reason : ($dateRule['reason'] ?? ($remaining === 0
                        ? 'You have used your available date changes.' : 'Hourly stays cannot be rescheduled online.')))
                    + compact('used', 'maximum', 'remaining'),
                'request_cancellation' => $this->action(! $pending && $cancellable['allowed'], $cancellable['reason'] ?? $reason),
                'submit_payment' => $this->action($active && ! $pending && $financials['remaining_balance_centavos'] > 0
                    && $state['payment_status'] !== 'pending_verification', 'A balance payment is unavailable at this time.'),
                'request_refund' => $this->action(! $pending && $financials['overpayment_centavos'] > 0 && $booking->refundRequests()->whereIn('status', [
                    \App\Models\RefundRequest::STATUS_PENDING, \App\Models\RefundRequest::STATUS_APPROVED, \App\Models\RefundRequest::STATUS_PROCESSING,
                ])->doesntExist(),
                    'There is no unrequested refundable amount on this reservation.'),
            ],
            'cancellation_request' => $cancellation?->payload(),
        ]);
    }

    private function action(bool $allowed, string $reason): array
    {
        return ['allowed' => $allowed, 'code' => $allowed ? null : 'action_unavailable', 'message' => $allowed ? null : $reason];
    }
}
