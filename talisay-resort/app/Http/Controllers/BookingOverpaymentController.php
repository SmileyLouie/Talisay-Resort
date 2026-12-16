<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\CancellationRequest;
use App\Models\Payment;
use App\Models\RefundRequest;
use App\Services\Pricing\BookingFinancials;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BookingOverpaymentController extends Controller
{
    public function __invoke(Request $request, Booking $booking)
    {
        Gate::authorize('modify', $booking);
        $data = $request->validate([
            'reason' => 'nullable|string|max:500',
            'refund_method' => 'required|in:gcash,gotyme,bank,cash,resort_credit',
            'recipient_name' => 'nullable|string|max:120',
            'recipient_account' => 'nullable|string|max:120',
        ]);

        $leadId = $booking->groupSiblings()->first()->id;
        $refund = DB::transaction(function () use ($leadId, $data, $request) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($leadId);
            if ($booking->cancellationRequest()?->status === CancellationRequest::PENDING) {
                throw ValidationException::withMessages(['refund' => 'Wait for the cancellation review before requesting a refund.']);
            }
            $ids = $booking->groupSiblings()->pluck('id')->all();
            $payments = Payment::whereIn('booking_id', $ids)->orderBy('id')->lockForUpdate()->get();
            $existing = RefundRequest::whereIn('booking_id', $ids)
                ->whereIn('status', [RefundRequest::STATUS_PENDING, RefundRequest::STATUS_APPROVED, RefundRequest::STATUS_PROCESSING])
                ->orderBy('id')->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }
            $state = $booking->financialSummary()['financials'];
            $payment = $payments->first(fn (Payment $p) => BookingFinancials::centavos($p->amountCollected()) > 0);
            if ($state['overpayment_centavos'] <= 0 || ! $payment) {
                throw ValidationException::withMessages(['refund' => 'This reservation has no refundable overpayment.']);
            }
            $refund = RefundRequest::create([
                'booking_id' => $booking->id,
                'payment_id' => $payment->id,
                'user_id' => $request->user()->id,
                'trigger_type' => RefundRequest::TRIGGER_OVERPAYMENT,
                'refund_method' => $data['refund_method'],
                'reason' => $data['reason'] ?? null,
                'recipient_name' => $data['recipient_name'] ?? $request->user()->name,
                'recipient_account' => $data['recipient_account'] ?? null,
                'paid_amount' => $state['verified_payments_centavos'] / 100,
                'refund_amount' => $state['overpayment_centavos'] / 100,
                'kept_amount' => $state['booking_total_centavos'] / 100,
                'status' => RefundRequest::STATUS_PENDING,
            ]);
            AuditLog::log('overpayment_refund_requested', $booking, null, ['refund_request_id' => $refund->id]);

            return $refund;
        }, 3);

        return $request->expectsJson()
            ? response()->json(['refund_request' => $refund->financialPayload()], 202)
            : back()->with('success', 'Your refund request was submitted for review.');
    }
}
