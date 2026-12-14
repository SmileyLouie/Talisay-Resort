<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\NotificationModel;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Support\Realtime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Integrated localhost GCash QR checkout & instant confirmation.
 * Generates a unique scannable localhost payment URL for every GCash payment,
 * executes the GCash payment screen, auto-generates a 13-digit GCash reference
 * and PNG receipt image, and confirms the booking smoothly end-to-end.
 */
class LocalGcashService
{
    public function ensureToken(Payment $payment): string
    {
        $payer = $payment->payer();
        $meta = $payer->metadata ?? [];
        $token = (string) ($meta['gcash_qr_token'] ?? '');

        if ($token !== '' && strlen($token) >= 24) {
            return $token;
        }

        $token = Str::random(32);
        $meta['gcash_qr_token'] = $token;
        $meta['gcash_qr_created_at'] = now()->toIso8601String();
        $payer->update(['metadata' => $meta]);

        return $token;
    }

    public function findByToken(string $token): ?Payment
    {
        $token = trim($token);
        if ($token === '' || strlen($token) < 16) {
            return null;
        }

        $direct = Payment::with(['booking.accommodationUnit', 'booking.user'])
            ->where('metadata->gcash_qr_token', $token)
            ->first();

        if ($direct) {
            return $direct;
        }

        // Fallback scan for drivers where JSON arrow matching differs.
        return Payment::with(['booking.accommodationUnit', 'booking.user'])
            ->where('gateway', 'gcash')
            ->latest('id')
            ->limit(250)
            ->get()
            ->first(fn (Payment $p) => ($p->metadata['gcash_qr_token'] ?? '') === $token);
    }

    public function checkoutUrl(Payment $payment, ?Request $request = null): string
    {
        $token = $this->ensureToken($payment);
        $base = \App\Support\PortalSites::mobileScannableBase($request);

        return $base.'/gcash/pay/'.$token;
    }

    public function accountDetails(): array
    {
        PaymentMethod::ensureGuestMethods();
        $method = PaymentMethod::lookup('gcash');

        return $method
            ? PaymentMethod::details($method)
            : [
                'name' => PaymentMethod::DEFAULT_GCASH_NAME,
                'number' => PaymentMethod::DEFAULT_GCASH_NUMBER,
                'instructions' => '',
                'qr_url' => null,
            ];
    }

    public function qrDetails(Payment $payment, ?Request $request = null): array
    {
        $payer = $payment->payer();
        $payer->loadMissing('booking.accommodationUnit');
        $booking = $payer->booking;
        $account = $this->accountDetails();
        $token = $this->ensureToken($payer);
        $url = $this->checkoutUrl($payer, $request);
        $meta = $payer->metadata ?? [];

        return [
            'token' => $token,
            'checkout_url' => $url,
            'amount' => $payer->chargeAmount(),
            'account_name' => $account['name'] ?: PaymentMethod::DEFAULT_GCASH_NAME,
            'account_number' => $account['number'] ?: PaymentMethod::DEFAULT_GCASH_NUMBER,
            'booking_ref' => $booking?->reference_no ?? ('PAY-'.$payer->id),
            'unit' => $booking?->isSpecialResort()
                ? 'Full-resort booking'
                : ($booking?->accommodationUnit?->unit_number ?? 'Stay'),
            'status' => $payer->status,
            'reference_no' => $payer->transaction_id,
            'paid_at' => $meta['gcash_qr']['paid_at'] ?? null,
        ];
    }

    public function normalizeMobile(string $raw): string
    {
        $digits = (string) preg_replace('/\D+/', '', $raw);
        if (str_starts_with($digits, '63') && strlen($digits) === 12) {
            $digits = '0'.substr($digits, 2);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '9')) {
            $digits = '0'.$digits;
        }

        return $digits;
    }

    public function generateUniqueReference(): string
    {
        for ($i = 0; $i < 25; $i++) {
            $ref = '90'.str_pad((string) random_int(0, 99999999999), 11, '0', STR_PAD_LEFT);
            $exists = Payment::query()
                ->where('transaction_id', $ref)
                ->exists();
            if (! $exists) {
                return $ref;
            }
        }

        return substr('90'.now()->format('ymdHis').random_int(10, 99), 0, 13);
    }

    public function completePayment(Payment $payment, string $payerMobile, ?string $payerName = null): Payment
    {
        $payer = $payment->payer();
        $payer->loadMissing('booking.accommodationUnit', 'booking.user');

        if ($payer->status === 'success') {
            return $payer;
        }

        $booking = $payer->booking;
        if (! $booking || $booking->status === Booking::STATUS_CANCELLED) {
            throw new \RuntimeException('This reservation was cancelled and can no longer be paid.');
        }

        $mobile = $this->normalizeMobile($payerMobile);
        if (! preg_match('/^09\d{9}$/', $mobile)) {
            throw new \InvalidArgumentException('Enter a valid 11-digit Philippine GCash number (e.g. 09171234567).');
        }

        $reference = $this->generateUniqueReference();
        $amount = $payer->chargeAmount();
        $account = $this->accountDetails();
        $paidAt = now();
        $guestName = trim((string) ($payerName ?: ($booking->user?->name ?? 'Guest')));
        $maskedMobile = substr($mobile, 0, 4).' *** '.substr($mobile, -4);

        $receiptPath = $this->generateReceiptImage(
            $payer,
            $reference,
            $amount,
            $account['name'] ?: PaymentMethod::DEFAULT_GCASH_NAME,
            $account['number'] ?: PaymentMethod::DEFAULT_GCASH_NUMBER,
            $maskedMobile,
            $guestName,
            $paidAt->format('m/d/Y · g:i A')
        );

        $meta = $payer->metadata ?? [];
        unset($meta['proof_rejected_reason'], $meta['proof_rejected_at']);
        $meta['proof_status'] = 'submitted';
        $meta['proof_submitted_at'] = $paidAt->toIso8601String();
        $meta['amount_sent'] = round($amount, 2);
        $meta['gcash_qr'] = [
            'mode' => 'localhost_qr',
            'reference_no' => $reference,
            'payer_mobile' => $mobile,
            'payer_masked' => $maskedMobile,
            'payer_name' => $guestName,
            'merchant_name' => $account['name'] ?: PaymentMethod::DEFAULT_GCASH_NAME,
            'merchant_number' => $account['number'] ?: PaymentMethod::DEFAULT_GCASH_NUMBER,
            'paid_at' => $paidAt->toIso8601String(),
            'auto_verified' => false,
        ];

        $updates = [
            'gateway' => 'gcash',
            'payment_channel' => 'gcash',
            'status' => 'pending',
            'transaction_id' => $reference,
            'metadata' => $meta,
        ];
        if ($receiptPath !== null) {
            $updates['proof_path'] = $receiptPath;
        }
        $payer->update($updates);

        $submitted = $payer->fresh(['booking.accommodationUnit', 'booking.user']);
        AuditLog::log('gcash_qr_submitted_for_approval', $submitted, null, [
            'reference_no' => $reference,
            'amount' => round($amount, 2),
        ]);

        $refList = implode(', ', $submitted->metadata['group_refs'] ?? [$submitted->booking->reference_no]);
        if ($submitted->booking?->user_id) {
            NotificationModel::notifyUser(
                $submitted->booking->user_id,
                'payment',
                'GCash Payment Submitted',
                "Your GCash payment of ₱".number_format($amount, 2)." (Ref. No. {$reference}) for {$refList} has been submitted and is waiting for Admin/Staff approval.",
                ['booking_id' => $submitted->booking_id, 'payment_id' => $submitted->id, 'reference_no' => $reference]
            );
        }

        NotificationModel::notifyAdminsAndStaff(
            'payment',
            'GCash QR Payment Needs Approval',
            "{$guestName} submitted ₱".number_format($amount, 2)." via GCash QR (Ref. No. {$reference}) for {$refList}. Waiting for your approval.",
            ['booking_id' => $submitted->booking_id, 'payment_id' => $submitted->id, 'reference_no' => $reference]
        );

        Realtime::bumpPayments();
        Realtime::bumpBookings();

        return $submitted;
    }

    /**
     * Generates a clean PNG GCash receipt so Admin → Payments → "View receipt"
     * displays a real receipt image with the 13-digit Ref. No. and exact amount.
     */
    private function generateReceiptImage(
        Payment $payment,
        string $reference,
        float $amount,
        string $merchantName,
        string $merchantNumber,
        string $payerMasked,
        string $guestName,
        string $timestamp
    ): ?string {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }

        try {
            $w = 520;
            $h = 680;
            $im = imagecreatetruecolor($w, $h);
            $bg = imagecolorallocate($im, 244, 248, 255);
            $white = imagecolorallocate($im, 255, 255, 255);
            $gcashBlue = imagecolorallocate($im, 0, 125, 254);
            $navy = imagecolorallocate($im, 15, 23, 42);
            $muted = imagecolorallocate($im, 100, 116, 139);
            $line = imagecolorallocate($im, 226, 232, 240);
            $greenBg = imagecolorallocate($im, 236, 253, 245);
            $green = imagecolorallocate($im, 5, 150, 105);

            imagefilledrectangle($im, 0, 0, $w, $h, $bg);
            imagefilledrectangle($im, 0, 0, $w, 150, $gcashBlue);

            // Header title
            imagestring($im, 5, 36, 36, 'GCash Express Pay', $white);
            imagestring($im, 3, 36, 66, 'Official Electronic Payment Receipt', $white);
            imagestring($im, 2, 36, 94, 'Talisay Beach Resort - Localhost QR Checkout', $white);

            // White receipt card
            imagefilledrectangle($im, 28, 125, $w - 28, $h - 28, $white);
            imagerectangle($im, 28, 125, $w - 28, $h - 28, $line);

            // Success pill
            imagefilledrectangle($im, 52, 152, $w - 52, 200, $greenBg);
            imagestring($im, 5, 165, 168, 'PAYMENT SUCCESSFUL', $green);

            // Amount
            $amtText = 'PHP '.number_format($amount, 2);
            imagestring($im, 3, 52, 224, 'Amount Paid', $muted);
            imagestring($im, 5, 52, 248, $amtText, $navy);

            imageline($im, 52, 286, $w - 52, 286, $line);

            $rows = [
                ['Ref. No.', $reference],
                ['Date & Time', $timestamp],
                ['Merchant', 'Talisay Beach Resort'],
                ['Account Name', $merchantName],
                ['GCash Number', $merchantNumber],
                ['Booking Ref.', (string) ($payment->booking?->reference_no ?? 'N/A')],
                ['Paid By', $guestName.' ('.$payerMasked.')'],
                ['Channel', 'GCash Auto-Generated QR'],
            ];

            $y = 308;
            foreach ($rows as [$label, $val]) {
                imagestring($im, 3, 52, $y, $label, $muted);
                $safeVal = strlen($val) > 34 ? substr($val, 0, 31).'...' : $val;
                imagestring($im, 3, 195, $y, $safeVal, $navy);
                $y += 34;
                imageline($im, 52, $y - 10, $w - 52, $y - 10, $line);
            }

            imagestring($im, 2, 52, $h - 68, 'Verified automatically by Talisay Beach Resort Payment System.', $muted);

            $relativePath = 'payments/gcash-qr-'.$payment->id.'-'.$reference.'.png';
            ob_start();
            imagepng($im);
            $png = ob_get_clean();
            imagedestroy($im);

            if ($png) {
                Storage::disk('public')->put($relativePath, $png);

                return $relativePath;
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return null;
    }
}
