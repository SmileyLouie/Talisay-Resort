<?php

namespace App\Services;

use App\Exceptions\InvalidBookingTransitionException;
use App\Models\Payment;
use App\Models\User;

/**
 * Central gate for every refund: only money the resort actually collected may be returned.
 */
class RefundEligibilityService
{
    public const MSG_NO_COLLECTION = 'Refund unavailable. No payment has been collected for this booking.';

    /**
     * @return array{
     *     eligible: bool,
     *     reason: ?string,
     *     state: ?string,
     *     collected: float,
     *     refunded: float,
     *     refundable: float,
     *     suggested: float
     * }
     */
    public function evaluate(Payment $payment, ?float $requestedAmount = null, ?User $actor = null): array
    {
        $payment->loadMissing('booking');

        $collected = $payment->groupAmountCollected();
        $refunded = $payment->groupAmountRefunded();
        $refundable = $payment->groupRefundableBalance();
        $state = $payment->refundState();
        $suggested = $payment->groupSuggestedRefund();

        $base = [
            'eligible' => false,
            'reason' => null,
            'state' => $state,
            'collected' => $collected,
            'refunded' => $refunded,
            'refundable' => $refundable,
            'suggested' => $suggested,
        ];

        if ($actor && ! $actor->isAdmin()
            && ! $actor->hasPermission('payments', 'refund')
            && ! $actor->hasPermission('finance', 'approve_refunds')
            && ! $actor->hasPermission('finance', 'request_refund')) {
            return array_merge($base, ['reason' => 'You do not have permission to issue refunds.']);
        }

        if ($collected <= 0) {
            return array_merge($base, ['reason' => self::MSG_NO_COLLECTION]);
        }

        if ($payment->refundSent()) {
            return array_merge($base, ['reason' => 'A refund was already recorded for this payment.']);
        }

        if ($refundable <= 0) {
            return array_merge($base, ['reason' => 'This payment has already been fully refunded.']);
        }

        if (! in_array($state, ['due', 'available'], true)) {
            return array_merge($base, ['reason' => 'Only a declined payment or a payment on a cancelled booking can be refunded. Cancel the booking first.']);
        }

        if ($requestedAmount !== null) {
            $amount = round($requestedAmount, 2);
            if ($amount <= 0) {
                return array_merge($base, ['reason' => 'The refund must be more than ₱0.']);
            }
            if ($amount > $refundable) {
                return array_merge($base, [
                    'reason' => 'The refund must be no more than the ₱' . number_format($refundable, 2) . ' refundable balance.',
                ]);
            }
        }

        return [
            'eligible' => true,
            'reason' => null,
            'state' => $state,
            'collected' => $collected,
            'refunded' => $refunded,
            'refundable' => $refundable,
            'suggested' => $suggested,
        ];
    }

    /**
     * @throws InvalidBookingTransitionException
     */
    public function assertCanRefund(Payment $payment, float $amount, ?User $actor = null): void
    {
        $result = $this->evaluate($payment, $amount, $actor);
        if (! $result['eligible']) {
            throw new InvalidBookingTransitionException($result['reason'] ?? self::MSG_NO_COLLECTION);
        }
    }

    public function displayStatus(Payment $payment): string
    {
        $collected = $payment->groupAmountCollected();
        $refunded = $payment->groupAmountRefunded();
        if ($payment->refundSent() || $refunded > 0) {
            if ($collected > 0 && $refunded > 0 && $refunded < $collected - 0.01) {
                return 'Partially Refunded';
            }

            return 'Refunded';
        }

        return match ($payment->status) {
            'pending' => $collected > 0 ? 'Partially Paid' : 'Pending',
            'success' => $payment->booking && $payment->booking->groupBalanceDue() > 0 ? 'Partially Paid' : 'Paid',
            'failed' => 'Failed',
            'refunded' => 'Refunded',
            default => ucfirst((string) $payment->status),
        };
    }
}
