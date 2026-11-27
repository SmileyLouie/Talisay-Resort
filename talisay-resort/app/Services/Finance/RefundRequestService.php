<?php

namespace App\Services\Finance;

use App\Exceptions\InvalidBookingTransitionException;
use App\Models\AuditLog;
use App\Models\NotificationModel;
use App\Models\Payment;
use App\Models\RefundRequest;
use App\Models\User;
use App\Services\BookingService;
use App\Services\RefundEligibilityService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RefundRequestService
{
    public function __construct(
        private RefundEligibilityService $eligibility,
        private BookingService $bookings,
        private CashFlowService $cashFlow,
    ) {
    }

    /**
     * @return array{eligible: bool, reason: ?string, refundable: float, collected: float}
     */
    public function canRequest(Payment $payment, float $amount, ?User $actor = null): array
    {
        $eval = $this->eligibility->evaluate($payment, $amount, $actor);

        $open = RefundRequest::query()
            ->where('payment_id', $payment->id)
            ->whereIn('status', [
                RefundRequest::STATUS_PENDING_REVIEW,
                RefundRequest::STATUS_APPROVED,
                RefundRequest::STATUS_PROCESSING,
            ])
            ->exists();

        if ($open) {
            return [
                'eligible' => false,
                'reason' => 'A refund request is already open for this payment.',
                'refundable' => $eval['refundable'],
                'collected' => $eval['collected'],
            ];
        }

        return [
            'eligible' => $eval['eligible'],
            'reason' => $eval['reason'],
            'refundable' => $eval['refundable'],
            'collected' => $eval['collected'],
        ];
    }

    public function submit(Payment $payment, float $amount, ?string $reason, ?User $actor = null): RefundRequest
    {
        $actor = $actor ?? Auth::user();
        $payment->loadMissing('booking.user');
        $check = $this->canRequest($payment, $amount, $actor);
        if (! $check['eligible']) {
            throw new InvalidBookingTransitionException($check['reason'] ?? 'Refund request not allowed.');
        }

        $booking = $payment->booking;
        $customer = $booking?->user?->name
            ?? $booking?->guest_name_manual
            ?? 'Guest';

        return DB::transaction(function () use ($payment, $amount, $reason, $actor, $booking, $customer, $check) {
            $refund = RefundRequest::create([
                'reference_no' => RefundRequest::generateReference(),
                'booking_id' => $booking->id,
                'payment_id' => $payment->id,
                'customer_name' => $customer,
                'original_transaction_id' => $payment->transaction_id
                    ?? ($payment->metadata['xendit_id'] ?? $payment->metadata['reference'] ?? null),
                'original_payment_method' => $payment->gateway,
                'original_amount_paid' => $check['collected'],
                'requested_amount' => round($amount, 2),
                'reason' => $reason,
                'status' => RefundRequest::STATUS_PENDING_REVIEW,
                'requested_by' => $actor?->id,
                'requested_at' => now(),
            ]);

            AuditLog::log('refund_request_submitted', $refund, null, [
                'requested_amount' => $refund->requested_amount,
                'payment_id' => $payment->id,
                'booking_id' => $booking->id,
            ]);

            return $refund;
        });
    }

    public function approve(RefundRequest $refund, float $approvedAmount, ?string $notes = null, ?User $actor = null): RefundRequest
    {
        $actor = $actor ?? Auth::user();
        $this->assertAdminOrRefundPermission($actor);

        if ($refund->status !== RefundRequest::STATUS_PENDING_REVIEW) {
            throw new InvalidBookingTransitionException('Only pending refund requests can be approved.');
        }

        $payment = $refund->payment()->lockForUpdate()->first() ?? $refund->payment;
        $eval = $this->eligibility->evaluate($payment, $approvedAmount, $actor);
        if (! $eval['eligible']) {
            throw new InvalidBookingTransitionException($eval['reason'] ?? 'Cannot approve this refund.');
        }

        $refund->update([
            'approved_amount' => round($approvedAmount, 2),
            'status' => RefundRequest::STATUS_APPROVED,
            'reviewed_by' => $actor?->id,
            'approved_at' => now(),
            'admin_notes' => $notes,
        ]);

        AuditLog::log('refund_request_approved', $refund, null, [
            'approved_amount' => $refund->approved_amount,
            'by' => $actor?->id,
        ]);

        return $refund->fresh(['booking', 'payment']);
    }

    public function reject(RefundRequest $refund, ?string $notes = null, ?User $actor = null): RefundRequest
    {
        $actor = $actor ?? Auth::user();
        $this->assertAdminOrRefundPermission($actor);

        if ($refund->status !== RefundRequest::STATUS_PENDING_REVIEW) {
            throw new InvalidBookingTransitionException('Only pending refund requests can be rejected.');
        }

        $refund->update([
            'status' => RefundRequest::STATUS_REJECTED,
            'reviewed_by' => $actor?->id,
            'approved_at' => now(),
            'admin_notes' => $notes,
        ]);

        AuditLog::log('refund_request_rejected', $refund, null, [
            'by' => $actor?->id,
            'notes' => $notes,
        ]);

        $this->notifyCustomer($refund, 'Refund request declined', 'Your refund request '.$refund->reference_no.' was not approved.');

        return $refund->fresh();
    }

    public function complete(
        RefundRequest $refund,
        ?string $reference = null,
        ?string $note = null,
        ?User $actor = null,
        bool $processPayment = true
    ): RefundRequest {
        $actor = $actor ?? Auth::user();
        $this->assertAdminOrRefundPermission($actor);

        if (! in_array($refund->status, [RefundRequest::STATUS_APPROVED, RefundRequest::STATUS_PROCESSING], true)) {
            throw new InvalidBookingTransitionException('Approve the refund before completing it.');
        }

        $amount = (float) ($refund->approved_amount ?? $refund->requested_amount);

        return DB::transaction(function () use ($refund, $amount, $reference, $note, $actor, $processPayment) {
            $refund->update(['status' => RefundRequest::STATUS_PROCESSING]);

            if ($processPayment) {
                try {
                    $payment = Payment::whereKey($refund->payment_id)->lockForUpdate()->first() ?? $refund->payment;
                    $this->bookings->refundPayment(
                        $payment,
                        $amount,
                        $reference,
                        $note ?? $refund->reason,
                        $actor
                    );
                } catch (InvalidBookingTransitionException $e) {
                    $refund->update(['status' => RefundRequest::STATUS_FAILED, 'admin_notes' => $e->getMessage()]);
                    AuditLog::log('refund_request_failed', $refund, null, ['error' => $e->getMessage()]);
                    throw $e;
                }
            }

            $refund->update([
                'status' => RefundRequest::STATUS_COMPLETED,
                'processed_by' => $actor?->id,
                'completed_at' => now(),
                'approved_amount' => $amount,
            ]);

            // BookingService already wrote a payment_refund outflow when processPayment ran.
            // For manual completion (payment already refunded elsewhere), post a refund ledger row.
            if (! $processPayment) {
                $this->cashFlow->ensureFromRefund($refund->fresh(['booking']));
            }

            AuditLog::log('refund_request_completed', $refund, null, [
                'amount' => $amount,
                'reference' => $reference,
            ]);

            $this->notifyCustomer(
                $refund,
                'Refund completed',
                'Your refund of ₱'.number_format($amount, 2).' for request '.$refund->reference_no.' has been completed.'
            );

            return $refund->fresh(['booking', 'payment', 'processor']);
        });
    }

    public function cancel(RefundRequest $refund, ?User $actor = null): RefundRequest
    {
        if (! in_array($refund->status, [RefundRequest::STATUS_PENDING_REVIEW, RefundRequest::STATUS_APPROVED], true)) {
            throw new InvalidBookingTransitionException('This refund request can no longer be cancelled.');
        }

        $refund->update([
            'status' => RefundRequest::STATUS_CANCELLED,
            'reviewed_by' => $actor?->id ?? Auth::id(),
        ]);

        AuditLog::log('refund_request_cancelled', $refund);

        return $refund;
    }

    private function assertAdminOrRefundPermission(?User $actor): void
    {
        if (! $actor) {
            throw new InvalidBookingTransitionException('Authorization required.');
        }
        if ($actor->isAdmin()) {
            return;
        }
        if ($actor->hasPermission('finance', 'approve_refunds') || $actor->hasPermission('payments', 'refund')) {
            return;
        }

        throw new InvalidBookingTransitionException('You are not authorized to approve or process refunds.');
    }

    private function notifyCustomer(RefundRequest $refund, string $title, string $message): void
    {
        $userId = $refund->booking?->user_id;
        if (! $userId) {
            return;
        }

        NotificationModel::notifyUser(
            $userId,
            'payment',
            $title,
            $message,
            ['booking_id' => $refund->booking_id, 'refund_request_id' => $refund->id]
        );
    }
}
