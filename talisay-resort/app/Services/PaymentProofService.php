<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\NotificationModel;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Support\BookingRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Checks a guest's reference number, amount, and receipt for an online payment.
 * The website and the phone app both send proof through here, so the rules match.
 */
class PaymentProofService
{
    public function __construct(private XenditService $xendit) {}

    /**
     * @return array{ok: bool, message: string, payment: Payment}
     */
    public function submit(Payment $payment, UploadedFile $receipt, string $rawReference, ?float $amountSent, string $guestName): array
    {
        $fail = fn (string $message) => ['ok' => false, 'message' => $message, 'payment' => $payment];
        $method = (string) ($payment->gateway ?: 'gcash');

        if ($payment->status === 'success') {
            return $fail('This payment has already been verified.');
        }

        if ($payment->booking?->status === Booking::STATUS_CANCELLED) {
            return $fail('This booking was cancelled, so it no longer takes payments. Please make a new booking.');
        }

        if ($message = PaymentMethod::referenceError($method, $rawReference)) {
            return $fail($message);
        }
        $reference = PaymentMethod::normaliseReference($method, $rawReference);

        $usedElsewhere = Payment::query()
            ->whereKeyNot($payment->id)
            ->where(fn ($query) => $query->where('transaction_id', $reference)->orWhere('metadata->guest_proof->reference', $reference))
            ->exists();
        if ($usedElsewhere) {
            return $fail('This reference number was already used for another payment. Check your receipt and enter the reference for this payment.');
        }

        $due = $payment->chargeAmount();
        if ($amountSent !== null && abs(round($amountSent, 2) - $due) > 0.004) {
            return $fail('The amount must be exactly ₱'.number_format($due, 2).'. You entered ₱'.number_format($amountSent, 2).'. Send the exact amount, or contact the resort if you already sent a different amount.');
        }

        if ($this->xendit->isXenditPayment($payment)) {
            $payment = $this->xendit->syncQuietly($payment);
            $ref = $payment->booking->reference_no;
            if ($payment->status === 'success') {
                return ['ok' => true, 'message' => "Payment successful. Booking {$ref} is confirmed.", 'payment' => $payment];
            }
            if (! $this->xendit->moneyReceived($payment)) {
                NotificationModel::notifyUser(
                    $payment->booking->user_id,
                    'payment',
                    'Payment not confirmed yet',
                    'Xendit has not received ₱'.number_format($due, 2)." for {$ref} yet. Finish paying on Xendit, then enter your reference number and upload your receipt again.",
                    ['booking_id' => $payment->booking_id, 'payment_id' => $payment->id]
                );

                return ['ok' => false, 'message' => 'Xendit has not received ₱'.number_format($due, 2).' for this booking yet, so the payment cannot be confirmed. Finish paying on Xendit, then enter your reference number and upload your receipt again.', 'payment' => $payment];
            }

            $path = $receipt->store('payments', 'public');
            try {
                $payment = $this->xendit->confirmWithGuestProof($payment, $reference, $path, $amountSent ?? $due);
            } catch (\RuntimeException) {
                Storage::disk('public')->delete($path);

                return ['ok' => false, 'message' => 'The payment could not be confirmed yet. Please enter your reference number and upload your receipt again.', 'payment' => $payment];
            }

            if ($payment->status === 'success') {
                return ['ok' => true, 'message' => "Payment successful. Booking {$ref} is confirmed.", 'payment' => $payment];
            }

            if (! empty($payment->metadata['xendit']['awaiting_staff_approval'])) {
                return ['ok' => true, 'message' => "Thank you. Your online payment and receipt for {$ref} were received and are waiting for Admin/Staff approval.", 'payment' => $payment];
            }

            return ['ok' => false, 'message' => 'Your receipt was saved, but the booking could not be confirmed automatically. The resort will check it and contact you.', 'payment' => $payment];
        }

        if ($payment->proof_path) {
            Storage::disk('public')->delete($payment->proof_path);
        }

        $meta = $payment->metadata ?? [];
        unset($meta['proof_rejected_reason'], $meta['proof_rejected_at']);
        $meta['proof_status'] = 'submitted';
        $meta['proof_submitted_at'] = now()->toIso8601String();
        if ($amountSent !== null) {
            $meta['amount_sent'] = round($amountSent, 2);
        }

        $payment->update([
            'payment_channel' => $payment->payment_channel ?? $method,
            'status' => 'pending',
            'proof_path' => $receipt->store('payments', 'public'),
            'transaction_id' => $reference,
            'metadata' => $meta,
        ]);

        NotificationModel::notifyUser(
            $payment->booking->user_id,
            'payment',
            'Payment Proof Uploaded',
            "Your payment proof for booking {$payment->booking->reference_no} was uploaded. Our team is verifying your receipt.",
            ['booking_id' => $payment->booking_id, 'payment_id' => $payment->id]
        );
        NotificationModel::notifyAdminsAndStaffIf(
            BookingRules::notifyPaymentProof(),
            'payment',
            'Payment Proof Uploaded',
            "{$guestName} uploaded payment proof for booking {$payment->booking->reference_no} (₱".number_format($payment->chargeAmount(), 2).').',
            ['booking_id' => $payment->booking_id, 'payment_id' => $payment->id]
        );

        return ['ok' => true, 'message' => 'Thank you. Your reference number and receipt were sent. The resort is checking them now, and you will be notified once your payment is confirmed.', 'payment' => $payment];
    }

    /** Where a booking's payment stands, and what the guest should do next. */
    public function state(Payment $payment): array
    {
        $booking = $payment->booking;
        $meta = $payment->metadata ?? [];
        $viaXendit = $this->xendit->isXenditPayment($payment);
        $needsProof = PaymentMethod::needsProof($payment->gateway);
        $received = $viaXendit && $this->xendit->moneyReceived($payment);
        $pending = $booking?->status === Booking::STATUS_PENDING;
        $reference = (string) $payment->transaction_id;
        $guestReference = $reference !== '' && ! preg_match('/^(TXN|CASH|MNL)-/', $reference);
        $sentBack = $payment->status === 'failed' && ($meta['proof_status'] ?? '') === 'rejected';

        $step = match (true) {
            $payment->status === 'success' => 'paid',
            $booking?->status === Booking::STATUS_CANCELLED => 'cancelled',
            $viaXendit && $pending && $payment->status === 'pending' && $received => 'confirm',
            $viaXendit && $pending && $payment->status === 'pending' => 'pay_now',
            $needsProof && $pending && $sentBack => 'send_again',
            $needsProof && $pending && ! ($payment->proof_path || $guestReference) => 'send_proof',
            $needsProof && $pending => 'checking',
            (bool) $payment->is_cash_on_arrival => 'cash',
            default => 'none',
        };

        $method = PaymentMethod::lookup($payment->gateway);
        $account = $method ? PaymentMethod::details($method) : ['name' => '', 'number' => '', 'instructions' => ''];

        $isGcash = $payment->gateway === 'gcash';
        $gcashQrUrl = $isGcash && ! $viaXendit
            ? app(LocalGcashService::class)->checkoutUrl($payment, request())
            : null;

        return [
            'step' => $step,
            'via_xendit' => $viaXendit,
            'needs_proof' => $needsProof,
            'xendit_received' => $received,
            'proof_status' => $meta['proof_status'] ?? null,
            'rejected_reason' => $sentBack ? ($meta['proof_rejected_reason'] ?? null) : null,
            'method_name' => $method?->name ?? (string) $payment->gateway,
            'channel' => $meta['xendit']['channel'] ?? null,
            'account_name' => $account['name'],
            'account_number' => $account['number'],
            'instructions' => $account['instructions'],
            'qr_url' => $isGcash ? null : $this->absolute($method?->qrUrl()),
            'gcash_qr_url' => $gcashQrUrl,
            'reference_hint' => $isGcash ? '13-digit GCash reference' : 'Reference number from your receipt',
            'hold_minutes' => BookingRules::holdMinutes(),
        ];
    }

    private function absolute(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        return preg_match('#^https?://#', $path) ? $path : url(ltrim($path, '/'));
    }
}
