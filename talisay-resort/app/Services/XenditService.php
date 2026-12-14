<?php

namespace App\Services;

use App\Exceptions\InvalidBookingTransitionException;
use App\Models\AuditLog;
use App\Models\NotificationModel;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PracticeWallet;
use App\Models\SystemSetting;
use App\Support\BookingRules;
use App\Support\PracticeGcash;
use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Online payments through Xendit Payment Sessions (hosted checkout: QR Ph, GCash, Maya, cards, banks).
 * The guest pays on Xendit's page. A payment is only confirmed from Xendit's own records:
 * the session must be COMPLETED and its captured payment must match the amount due.
 */
class XenditService
{
    public const BASE_URL = 'https://api.xendit.co';

    public const PAYMENTS_API_VERSION = '2024-11-11';

    public const CHECKOUT_HOSTS = ['checkout.xendit.co', 'checkout-staging.xendit.co', 'xen.to', 'dev.xen.to'];

    public function __construct(private BookingService $bookings)
    {
    }

    /** XENDIT_SECRET_KEY in .env. */
    public function secretKey(): string
    {
        return trim((string) config('services.xendit.secret_key'));
    }

    /** XENDIT_WEBHOOK_TOKEN in .env. */
    public function callbackToken(): string
    {
        return trim((string) config('services.xendit.callback_token'));
    }

    public function configured(): bool
    {
        return str_starts_with($this->secretKey(), 'xnd_');
    }

    /** 'test' for xnd_development_ keys, 'live' for xnd_production_ keys. */
    public function mode(): ?string
    {
        $key = $this->secretKey();

        return match (true) {
            str_starts_with($key, 'xnd_development_') => 'test',
            str_starts_with($key, 'xnd_production_') => 'live',
            default => null,
        };
    }

    /** The public address Xendit calls: the tunnel or domain in CLIENT_URL, never localhost. */
    public function webhookUrl(): string
    {
        $public = rtrim((string) env('CLIENT_URL', ''), '/');

        return ($public !== '' ? $public : rtrim(\App\Support\PortalSites::clientBase(), '/')).'/xendit/webhook';
    }

    /** @return array{ok: bool, message: string} */
    public function checkConnection(): array
    {
        if (! $this->configured()) {
            return ['ok' => false, 'message' => 'Add XENDIT_SECRET_KEY to the .env file first.'];
        }

        try {
            $response = $this->client()->get('/balance');
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Could not reach Xendit: '.$e->getMessage()];
        }

        if ($response->successful()) {
            $balance = (float) ($response->json('balance') ?? 0);

            return ['ok' => true, 'message' => 'Connected to Xendit in '.($this->mode() === 'live' ? 'live' : 'test').' mode. Balance: ₱'.number_format($balance, 2).'.'];
        }

        return ['ok' => false, 'message' => 'Xendit refused the key: '.($response->json('message') ?: 'HTTP '.$response->status()).'.'];
    }

    /** The money held in the Xendit account, checked at most once a minute. */
    public function accountBalance(): ?float
    {
        if (! $this->configured()) {
            return null;
        }

        return Cache::remember('xendit:balance', 60, function () {
            try {
                $response = $this->client()->get('/balance');
            } catch (\Throwable $e) {
                return null;
            }

            return $response->successful() ? round((float) $response->json('balance'), 2) : null;
        });
    }

    public function isXenditPayment(Payment $payment): bool
    {
        return PaymentMethod::isGateway($payment->gateway)
            || ! empty($payment->metadata['xendit']['session_id'])
            || ! empty($payment->metadata['xendit']['payment_request_id']);
    }

    /**
     * Test mode only: pay with a practice GCash wallet. The wallet pays a QR Ph payment request
     * on the Xendit test account (Xendit can only simulate QR, VA and OTC payments, not
     * e-wallets), and the result is read back from Xendit the same way as a hosted checkout.
     */
    public function payWithPracticeGcash(Payment $payment, PracticeWallet $wallet): Payment
    {
        $payment->loadMissing('booking.accommodationUnit');

        if ($this->mode() !== 'test') {
            throw new RuntimeException('Practice GCash only works while the Xendit key is a test key.');
        }
        if ($payment->status !== 'pending') {
            throw new InvalidBookingTransitionException('This payment is not waiting for money anymore.');
        }
        if ($payment->booking?->status === \App\Models\Booking::STATUS_CANCELLED) {
            throw new InvalidBookingTransitionException('This booking was cancelled, so it no longer takes payments.');
        }
        $amount = $payment->chargeAmount();
        if ($amount < 1) {
            throw new RuntimeException('There is nothing to pay on this booking.');
        }

        $sent = $payment->metadata['xendit']['simulated_at'] ?? null;
        if ($sent && now()->subMinutes(15)->lt(Carbon::parse($sent))) {
            $payment = $this->sync($payment);
            if ($payment->status === 'success' || $this->moneyReceived($payment)) {
                return $payment;
            }
            throw new RuntimeException('Your GCash payment is still being confirmed by Xendit. Check My bookings in a minute.');
        }

        $lock = Cache::lock('xendit:checkout:'.$payment->id, 30);
        $requestId = $lock->block(20, function () use ($payment, $wallet, $amount) {
            $payment->refresh();
            $current = $payment->metadata['xendit'] ?? [];
            if (($current['status'] ?? null) === 'ACTIVE' && ! empty($current['session_id'])) {
                $this->cancelSession((string) $current['session_id']);
            }

            $booking = $payment->booking;
            $what = $booking?->isSpecialResort() ? 'Exclusive full-resort booking' : ($booking?->accommodationUnit->unit_number ?? 'Stay');
            $response = $this->client()
                ->withHeaders(['api-version' => self::PAYMENTS_API_VERSION])
                ->post('/v3/payment_requests', [
                    'reference_id' => 'TBR-'.$payment->id.'-'.now()->format('YmdHis'),
                    'type' => 'PAY',
                    'country' => 'PH',
                    'currency' => 'PHP',
                    'request_amount' => $amount,
                    'capture_method' => 'AUTOMATIC',
                    'channel_code' => 'QRPH',
                    'description' => 'GCash payment for '.$what.' · '.($booking->reference_no ?? 'booking').' · Talisay Beach Resort',
                    'metadata' => [
                        'payment_id' => (string) $payment->id,
                        'booking_reference' => (string) ($booking->reference_no ?? ''),
                    ],
                ]);

            $requestId = (string) $response->json('payment_request_id');
            if (! $response->successful() || $requestId === '') {
                throw new RuntimeException('Xendit could not start the GCash payment: '.($response->json('message') ?: 'HTTP '.$response->status()).'.');
            }

            $metadata = $payment->metadata ?? [];
            $history = $metadata['xendit_sessions'] ?? [];
            foreach (['session_id', 'payment_request_id'] as $key) {
                if (! empty($current[$key])) {
                    $history[] = $current[$key];
                }
            }
            $metadata['xendit_sessions'] = array_values(array_unique($history));
            $metadata['xendit'] = [
                'payment_request_id' => $requestId,
                'reference_id' => $response->json('reference_id'),
                'status' => strtoupper((string) ($response->json('status') ?? 'REQUIRES_ACTION')),
                'amount' => $amount,
                'currency' => 'PHP',
                'business_id' => $response->json('business_id'),
                'mode' => 'test',
                'channel' => 'QRPH',
                'created_at' => now()->toIso8601String(),
            ];
            $metadata['practice_gcash'] = ['number' => $wallet->number, 'at' => now()->toIso8601String()];
            $payment->update(['metadata' => $metadata]);
            AuditLog::log('xendit_gcash_requested', $payment, null, ['payment_request_id' => $requestId, 'amount' => $amount, 'wallet' => PracticeGcash::masked($wallet->number)]);

            return $requestId;
        });

        $simulated = $this->client()
            ->withHeaders(['api-version' => self::PAYMENTS_API_VERSION])
            ->post('/v3/payment_requests/'.rawurlencode($requestId).'/simulate', ['amount' => $amount]);
        if (! $simulated->successful()) {
            throw new RuntimeException('Xendit did not accept the test payment: '.($simulated->json('message') ?: 'HTTP '.$simulated->status()).'.');
        }
        $payment->refresh();
        $metadata = $payment->metadata ?? [];
        $metadata['xendit']['simulated_at'] = now()->toIso8601String();
        $payment->update(['metadata' => $metadata]);

        for ($try = 0; $try < 6; $try++) {
            $this->pause(1500);
            $payment = $this->sync($payment->fresh());
            if ($payment->status === 'success' || $this->moneyReceived($payment)) {
                break;
            }
        }

        return $payment;
    }

    /**
     * The Xendit page where the guest pays. An open session for the same amount is reused,
     * so a double click or a second visit never opens a second charge.
     */
    public function checkoutUrl(Payment $payment, string $successUrl, string $cancelUrl): string
    {
        $payment->loadMissing('booking.user', 'booking.accommodationUnit');

        if ($payment->status !== 'pending') {
            throw new InvalidBookingTransitionException('This payment is not waiting for money anymore.');
        }
        if ($payment->booking?->status === \App\Models\Booking::STATUS_CANCELLED) {
            throw new InvalidBookingTransitionException('This booking was cancelled, so it no longer takes payments.');
        }
        if (! $this->configured()) {
            throw new RuntimeException('Online payment is not set up yet. Please choose another payment method or contact the resort.');
        }

        $lock = Cache::lock('xendit:checkout:'.$payment->id, 30);

        return $lock->block(20, function () use ($payment, $successUrl, $cancelUrl) {
            $payment->refresh();
            $current = $payment->metadata['xendit'] ?? [];

            if (($current['status'] ?? null) === 'ACTIVE'
                && ! empty($current['checkout_url'])
                && (float) ($current['amount'] ?? 0) === $payment->chargeAmount()
                && ! empty($current['expires_at'])
                && now()->addMinutes(2)->lt(Carbon::parse($current['expires_at']))) {
                return $current['checkout_url'];
            }

            if (($current['status'] ?? null) === 'ACTIVE') {
                $this->cancelSession((string) ($current['session_id'] ?? ''));
            }

            $session = $this->createSession($payment, $successUrl, $cancelUrl);

            $metadata = $payment->metadata ?? [];
            $history = $metadata['xendit_sessions'] ?? [];
            if (! empty($current['session_id'])) {
                $history[] = $current['session_id'];
            }
            $metadata['xendit_sessions'] = array_values(array_unique($history));
            $metadata['xendit'] = [
                'session_id' => $session['payment_session_id'],
                'reference_id' => $session['reference_id'] ?? null,
                'checkout_url' => $session['payment_link_url'],
                'status' => strtoupper((string) ($session['status'] ?? 'ACTIVE')),
                'amount' => round((float) ($session['amount'] ?? $payment->chargeAmount()), 2),
                'currency' => $session['currency'] ?? 'PHP',
                'expires_at' => $session['expires_at'] ?? null,
                'business_id' => $session['business_id'] ?? ($current['business_id'] ?? null),
                'mode' => $this->mode(),
                'qr_only' => $payment->gateway === 'xendit_qrph',
                'created_at' => now()->toIso8601String(),
            ];
            $payment->update(['metadata' => $metadata]);
            AuditLog::log('xendit_session_created', $payment, null, ['session_id' => $session['payment_session_id'], 'amount' => $payment->chargeAmount()]);

            return $session['payment_link_url'];
        });
    }

    /**
     * Ask Xendit for the latest session status and apply it.
     */
    public function sync(Payment $payment, ?string $sessionId = null): Payment
    {
        $requestId = $payment->metadata['xendit']['payment_request_id'] ?? null;
        if (! $sessionId && $requestId && $this->configured()) {
            return $this->syncRequest($payment, (string) $requestId);
        }

        $sessionId ??= $payment->metadata['xendit']['session_id'] ?? null;
        if (! $sessionId || ! $this->configured()) {
            return $payment;
        }

        $response = $this->client()->get('/sessions/'.rawurlencode($sessionId));
        if (! $response->successful()) {
            throw new RuntimeException('Xendit did not return the payment session: '.($response->json('message') ?: 'HTTP '.$response->status()));
        }
        $session = (array) $response->json();

        $capture = null;
        if (strtoupper((string) ($session['status'] ?? '')) === 'COMPLETED' && ! empty($session['payment_id'])) {
            $capture = $this->fetchPayment((string) $session['payment_id']);
        }

        return $this->applySession($payment, $session, $capture);
    }

    /** GET /v3/payment_requests/{id}, applied like a hosted checkout session. */
    private function syncRequest(Payment $payment, string $requestId): Payment
    {
        $response = $this->client()
            ->withHeaders(['api-version' => self::PAYMENTS_API_VERSION])
            ->get('/v3/payment_requests/'.rawurlencode($requestId));
        if (! $response->successful()) {
            throw new RuntimeException('Xendit did not return the GCash payment: '.($response->json('message') ?: 'HTTP '.$response->status()));
        }
        $request = (array) $response->json();
        $status = strtoupper((string) ($request['status'] ?? ''));

        $capture = null;
        if ($status === 'SUCCEEDED' && ! empty($request['latest_payment_id'])) {
            $capture = $this->fetchPayment((string) $request['latest_payment_id']);
        }

        return $this->applySession($payment, [
            'payment_session_id' => (string) ($request['payment_request_id'] ?? ''),
            'reference_id' => $request['reference_id'] ?? null,
            'session_type' => $request['type'] ?? 'PAY',
            'status' => $status === 'SUCCEEDED' ? 'COMPLETED' : $status,
            'payment_id' => $request['latest_payment_id'] ?? null,
            'business_id' => $request['business_id'] ?? null,
            'currency' => $request['currency'] ?? null,
            'kind' => 'request',
        ], $capture);
    }

    /** Sync without failing the page that asked. */
    public function syncQuietly(Payment $payment): Payment
    {
        if (! $this->isXenditPayment($payment) || $payment->status !== 'pending') {
            return $payment;
        }

        try {
            return $this->sync($payment);
        } catch (\Throwable $e) {
            Log::info('Xendit sync skipped for payment '.$payment->id.': '.$e->getMessage());

            return $payment;
        }
    }

    /**
     * Apply a session read from Xendit's API. Money is only credited when the
     * captured payment succeeded, is in pesos, and equals the amount due.
     */
    public function applySession(Payment $payment, array $session, ?array $capture = null): Payment
    {
        $lock = Cache::lock('xendit:payment:'.$payment->id, 30);

        return $lock->block(15, function () use ($payment, $session, $capture) {
            $payment->refresh();
            $metadata = $payment->metadata ?? [];
            $current = $metadata['xendit'] ?? [];
            $sessionId = (string) ($session['payment_session_id'] ?? '');

            if ($sessionId === '' || ! $this->belongsTo($payment, $session)) {
                Log::warning('Xendit session '.$sessionId.' does not belong to payment '.$payment->id.'.');

                return $payment;
            }
            if (! empty($current['business_id']) && ! empty($session['business_id']) && $current['business_id'] !== $session['business_id']) {
                Log::warning('Xendit session '.$sessionId.' is from another Xendit account.');

                return $payment;
            }

            $status = strtoupper((string) ($session['status'] ?? ''));
            $completed = $status === 'COMPLETED';
            $succeeded = $completed && $capture
                && strtoupper((string) ($capture['status'] ?? '')) === 'SUCCEEDED'
                && ! empty($capture['payment_id'])
                && $capture['payment_id'] === ($session['payment_id'] ?? null);
            $isCurrent = in_array($sessionId, array_filter([$current['session_id'] ?? null, $current['payment_request_id'] ?? null]), true);
            $idKey = ($session['kind'] ?? null) === 'request' ? 'payment_request_id' : 'session_id';

            if ($isCurrent || $completed) {
                $metadata['xendit'] = array_merge($current, array_filter([
                    $idKey => $sessionId,
                    'status' => $status,
                    'payment_id' => $session['payment_id'] ?? null,
                    'channel' => $capture['channel_code'] ?? null,
                    'paid_amount' => $succeeded ? $this->capturedAmount($capture) : null,
                    'paid_at' => $succeeded ? ($capture['captures'][0]['capture_timestamp'] ?? $capture['updated'] ?? null) : null,
                    'synced_at' => now()->toIso8601String(),
                ], fn ($value) => $value !== null && $value !== ''));
            }

            if (! $succeeded) {
                $payment->update(['metadata' => $metadata]);

                return $payment;
            }

            $providerPaymentId = (string) $capture['payment_id'];
            if ($payment->status === 'success' && $payment->transaction_id === $providerPaymentId) {
                return $payment;
            }

            $paidAmount = $this->capturedAmount($capture);
            $currency = strtoupper((string) ($capture['currency'] ?? $session['currency'] ?? ''));

            if ($payment->status === 'success') {
                $payment->update(['metadata' => $metadata]);

                return $payment;
            }

            if ($payment->status !== 'pending') {
                if (empty($metadata['xendit']['late_notice'])) {
                    $metadata['xendit']['late_notice'] = now()->toIso8601String();
                    $payment->update(['metadata' => $metadata]);
                    $this->tellStaffLatePayment($payment, $paidAmount);
                } else {
                    $payment->update(['metadata' => $metadata]);
                }

                return $payment;
            }

            if ($currency !== 'PHP' || abs($paidAmount - $payment->chargeAmount()) > 0.009) {
                $firstNotice = empty($metadata['xendit']['mismatch_notice']);
                $metadata['xendit']['mismatch_notice'] = $metadata['xendit']['mismatch_notice'] ?? now()->toIso8601String();
                $payment->update(['metadata' => $metadata]);
                if ($firstNotice) {
                    NotificationModel::notifyAdminsAndStaff(
                        'payment',
                        'Xendit amount does not match',
                        'Xendit received '.$currency.' '.number_format($paidAmount, 2).' for '.($payment->booking->reference_no ?? 'a booking').', but ₱'.number_format($payment->chargeAmount(), 2).' was due. Check it in Xendit before approving or refunding.',
                        ['payment_id' => $payment->id, 'booking_id' => $payment->booking_id]
                    );
                }

                return $payment;
            }

            $payment->update(['metadata' => $metadata, 'transaction_id' => $providerPaymentId]);

            if ($this->waitsForGuestProof($payment)) {
                $this->askGuestForProof($payment);

                return $payment->fresh();
            }

            return $this->confirmPaid($payment);
        });
    }

    /** Guests confirm a Xendit payment with their reference number and receipt before the booking is confirmed. */
    public function waitsForGuestProof(Payment $payment): bool
    {
        return SystemSetting::get('xendit_guest_proof', '1') !== '0'
            && ($payment->booking?->booking_source ?? '') !== 'manual'
            && empty($payment->metadata['guest_proof']['confirmed_at']);
    }

    /** Xendit captured the exact amount due for this payment. */
    public function moneyReceived(Payment $payment): bool
    {
        $xendit = $payment->metadata['xendit'] ?? [];

        return ($xendit['status'] ?? '') === 'COMPLETED'
            && isset($xendit['paid_amount'])
            && ! empty($payment->transaction_id)
            && abs((float) $xendit['paid_amount'] - $payment->chargeAmount()) <= 0.009;
    }

    /**
     * The guest's reference number and receipt for a payment Xendit already received.
     * Only then is the payment approved and the booking confirmed.
     *
     * @throws RuntimeException when Xendit has not received the exact amount
     */
    public function confirmWithGuestProof(Payment $payment, string $reference, string $proofPath, float $amountSent): Payment
    {
        $lock = Cache::lock('xendit:payment:'.$payment->id, 30);

        return $lock->block(15, function () use ($payment, $reference, $proofPath, $amountSent) {
            $payment->refresh();
            if ($payment->status === 'success') {
                return $payment;
            }
            if ($payment->status !== 'pending' || ! $this->moneyReceived($payment)) {
                throw new RuntimeException('Xendit has not received this payment yet.');
            }

            $metadata = $payment->metadata ?? [];
            $metadata['guest_proof'] = [
                'reference' => $reference,
                'amount_sent' => round($amountSent, 2),
                'submitted_at' => now()->toIso8601String(),
                'confirmed_at' => now()->toIso8601String(),
            ];
            $metadata['proof_status'] = 'verified';
            $payment->update(['metadata' => $metadata, 'proof_path' => $proofPath]);

            return $this->confirmPaid($payment);
        });
    }

    private function askGuestForProof(Payment $payment): void
    {
        $metadata = $payment->metadata ?? [];
        if (($metadata['proof_status'] ?? null) === 'awaiting') {
            return;
        }
        $metadata['proof_status'] = 'awaiting';
        $payment->update(['metadata' => $metadata]);

        $booking = $payment->booking;
        if ($booking?->user_id) {
            NotificationModel::notifyUser(
                $booking->user_id,
                'payment',
                'Confirm your payment',
                'Xendit received ₱'.number_format($payment->chargeAmount(), 2)." for {$booking->reference_no}. Enter your reference number and upload your receipt to finish. Your booking is confirmed after that.",
                ['booking_id' => $payment->booking_id, 'payment_id' => $payment->id]
            );
        }
    }

    private function confirmPaid(Payment $payment): Payment
    {
        $xendit = $payment->metadata['xendit'] ?? [];
        $paidAmount = round((float) ($xendit['paid_amount'] ?? $payment->amount), 2);
        $channel = (string) ($xendit['channel'] ?? '');

        $meta = $payment->metadata ?? [];
        $meta['proof_status'] = 'submitted';
        $meta['proof_submitted_at'] = now()->toIso8601String();
        $meta['amount_sent'] = $paidAmount;
        $meta['xendit'] = array_merge($xendit, ['awaiting_staff_approval' => true]);

        $payment->update([
            'status' => 'pending',
            'metadata' => $meta,
        ]);

        $this->debitPracticeWallet($payment, $paidAmount);

        AuditLog::log('xendit_payment_submitted_for_approval', $payment, null, [
            'session_id' => $xendit['session_id'] ?? $xendit['payment_request_id'] ?? null,
            'payment_id' => $payment->transaction_id,
            'channel' => $channel ?: null,
            'amount' => $paidAmount,
            'guest_reference' => $payment->metadata['guest_proof']['reference'] ?? null,
        ]);

        $fresh = $payment->fresh(['booking.accommodationUnit', 'booking.user']);
        if ($fresh->booking?->user_id) {
            NotificationModel::notifyUser(
                $fresh->booking->user_id,
                'payment',
                'Payment Submitted',
                'Your online payment of ₱'.number_format($paidAmount, 2)." for {$fresh->booking->reference_no} was received and is waiting for Admin/Staff approval.",
                ['booking_id' => $fresh->booking_id, 'payment_id' => $fresh->id]
            );
        }
        if ($fresh->booking) {
            NotificationModel::notifyAdminsAndStaff(
                'payment',
                'Online Payment Needs Approval',
                "Online payment of ₱".number_format($paidAmount, 2)." for {$fresh->booking->reference_no} is waiting for your approval.",
                ['booking_id' => $fresh->booking_id, 'payment_id' => $fresh->id]
            );
        }

        return $fresh;
    }

    /** Deduct a practice GCash wallet once after a test-mode payment is confirmed. */
    private function debitPracticeWallet(Payment $payment, float $amount): void
    {
        $meta = $payment->metadata ?? [];
        $number = $meta['practice_gcash']['number'] ?? null;
        if (! $number || ! empty($meta['practice_gcash']['debited'])) {
            return;
        }

        DB::transaction(function () use ($payment, $amount, $number) {
            $payment->refresh();
            $meta = $payment->metadata ?? [];
            if (! empty($meta['practice_gcash']['debited'])) {
                return;
            }
            $wallet = PracticeWallet::where('number', $number)->lockForUpdate()->first();
            if (! $wallet) {
                return;
            }
            $wallet->update(['balance' => round((float) $wallet->balance - $amount, 2)]);
            $meta['practice_gcash']['debited'] = true;
            $payment->update(['metadata' => $meta]);
        });
    }

    /**
     * Xendit webhook. The body is only used to find the payment and session;
     * the status always comes from Xendit's API, so a repeated or forged body changes nothing.
     */
    public function handleWebhook(array $payload, ?string $token): string
    {
        $expected = $this->callbackToken();
        if ($expected === '') {
            return 'not_configured';
        }
        if (! is_string($token) || ! hash_equals($expected, $token)) {
            return 'forbidden';
        }

        $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;
        $reference = (string) ($data['reference_id'] ?? '');
        if (! preg_match('/^TBR-(\d+)-/', $reference, $match)) {
            return 'ignored';
        }

        $payment = Payment::find((int) $match[1]);
        if (! $payment) {
            return 'ignored';
        }

        $sessionId = (string) ($data['payment_session_id'] ?? '');
        $this->sync($payment, preg_match('/^ps-[A-Za-z0-9]{10,40}$/', $sessionId) ? $sessionId : null);

        return 'ok';
    }

    /** Stop an open session from being paid, e.g. after the booking is released. */
    public function cancel(Payment $payment): void
    {
        $xendit = $payment->metadata['xendit'] ?? [];
        if (empty($xendit['session_id']) || ($xendit['status'] ?? '') !== 'ACTIVE' || ! $this->configured()) {
            return;
        }

        if ($this->cancelSession((string) $xendit['session_id'])) {
            $metadata = $payment->metadata ?? [];
            $metadata['xendit']['status'] = 'CANCELED';
            $payment->update(['metadata' => $metadata]);
        }
    }

    private function cancelSession(string $sessionId): bool
    {
        if ($sessionId === '') {
            return false;
        }

        try {
            return $this->client()->post('/sessions/'.rawurlencode($sessionId).'/cancel')->successful();
        } catch (\Throwable $e) {
            Log::info('Xendit session '.$sessionId.' could not be cancelled: '.$e->getMessage());

            return false;
        }
    }

    private function createSession(Payment $payment, string $successUrl, string $cancelUrl): array
    {
        $booking = $payment->booking;
        $user = $booking?->user;
        $amount = $payment->chargeAmount();
        if ($amount <= 0) {
            throw new RuntimeException('There is nothing to pay on this booking.');
        }

        $what = $booking?->isSpecialResort()
            ? 'Exclusive full-resort booking'
            : ($booking?->accommodationUnit->unit_number ?? 'Stay');
        if ($more = count($payment->metadata['group_payment_ids'] ?? [])) {
            $what .= ' and '.$more.' more';
        }
        $plan = ($payment->metadata['payment_plan'] ?? 'full') === 'down' ? 'Down payment' : 'Payment';
        $hold = BookingRules::holdMinutes();
        $minutes = max(15, min(1440, $hold > 0 ? $hold : 1440));

        $body = [
            'reference_id' => 'TBR-'.$payment->id.'-'.now()->format('YmdHis'),
            'session_type' => 'PAY',
            'mode' => 'PAYMENT_LINK',
            'amount' => $amount,
            'currency' => 'PHP',
            'country' => 'PH',
            'capture_method' => 'AUTOMATIC',
            'allow_save_payment_method' => 'DISABLED',
            'locale' => 'en',
            'description' => $plan.' for '.$what.' · '.($booking->reference_no ?? 'booking').' · Talisay Beach Resort',
            'expires_at' => now()->addMinutes($minutes)->utc()->format('Y-m-d\TH:i:s\Z'),
            'metadata' => [
                'payment_id' => (string) $payment->id,
                'booking_reference' => (string) ($booking->reference_no ?? ''),
            ],
        ];

        if ($payment->gateway === 'xendit_qrph') {
            $body['allowed_payment_channels'] = ['QRPH'];
        } elseif ($payment->gateway === 'xendit_gcash') {
            $body['allowed_payment_channels'] = ['GCASH'];
        }

        foreach (['success_return_url' => $successUrl, 'cancel_return_url' => $cancelUrl] as $field => $url) {
            if (str_starts_with($url, 'https://')) {
                $body[$field] = $url;
            }
        }

        if ($customer = $this->customer($user, $payment)) {
            $body['customer'] = $customer;
        }

        $response = $this->client()->post('/sessions', $body);
        $url = (string) $response->json('payment_link_url');
        if (! $response->successful() || ! $response->json('payment_session_id') || $url === '') {
            throw new RuntimeException('Xendit could not start the payment: '.($response->json('message') ?: 'HTTP '.$response->status()).'.');
        }
        if (! $this->isCheckoutUrl($url)) {
            Log::warning('Xendit returned an unexpected checkout address for payment '.$payment->id.'.');
            throw new RuntimeException('Xendit returned an unexpected payment address, so it was not opened.');
        }

        return (array) $response->json();
    }

    /** GET /v3/payments/{id}: the captured payment behind a completed session. */
    private function fetchPayment(string $paymentId): array
    {
        $response = $this->client()
            ->withHeaders(['api-version' => self::PAYMENTS_API_VERSION])
            ->get('/v3/payments/'.rawurlencode($paymentId));

        if (! $response->successful()) {
            throw new RuntimeException('Xendit did not return the payment: '.($response->json('message') ?: 'HTTP '.$response->status()));
        }

        return (array) $response->json();
    }

    private function capturedAmount(array $capture): float
    {
        $captures = $capture['captures'] ?? [];
        if (is_array($captures) && $captures !== []) {
            return round(array_sum(array_map(fn ($row) => (float) ($row['capture_amount'] ?? 0), $captures)), 2);
        }

        return round((float) ($capture['request_amount'] ?? 0), 2);
    }

    private function belongsTo(Payment $payment, array $session): bool
    {
        return str_starts_with((string) ($session['reference_id'] ?? ''), 'TBR-'.$payment->id.'-')
            && strtoupper((string) ($session['session_type'] ?? 'PAY')) === 'PAY';
    }

    private function isCheckoutUrl(string $url): bool
    {
        $parts = parse_url($url);

        return ($parts['scheme'] ?? '') === 'https'
            && in_array(strtolower((string) ($parts['host'] ?? '')), self::CHECKOUT_HOSTS, true);
    }

    private function customer($user, Payment $payment): ?array
    {
        if (! $user) {
            return null;
        }

        $name = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^A-Za-z0-9 ]+/', '', \Illuminate\Support\Str::ascii((string) $user->name))));
        if ($name === '') {
            return null;
        }

        $parts = explode(' ', $name);
        $surname = count($parts) > 1 ? array_pop($parts) : null;
        $customer = [
            'type' => 'INDIVIDUAL',
            'reference_id' => 'tbrguest'.$user->id.'p'.$payment->id.'t'.now()->format('YmdHis'),
            'individual_detail' => array_filter([
                'given_names' => mb_substr(implode(' ', $parts), 0, 50),
                'surname' => $surname ? mb_substr($surname, 0, 50) : null,
            ]),
        ];
        if (filter_var($user->email, FILTER_VALIDATE_EMAIL) && strlen($user->email) <= 50) {
            $customer['email'] = $user->email;
        }
        if ($mobile = $this->mobileNumber((string) $user->phone)) {
            $customer['mobile_number'] = $mobile;
        }

        return $customer;
    }

    private function mobileNumber(string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (preg_match('/^09\d{9}$/', $digits)) {
            return '+63'.substr($digits, 1);
        }
        if (preg_match('/^639\d{9}$/', $digits)) {
            return '+'.$digits;
        }

        return null;
    }

    private function tellPaid(Payment $payment, float $amount, string $channel): void
    {
        $booking = $payment->booking;
        $via = $channel !== '' ? ' via '.str_replace('_', ' ', $channel) : '';
        if ($booking?->user_id) {
            NotificationModel::notifyUser(
                $booking->user_id,
                'payment',
                'Payment Confirmed',
                'We received your online payment of ₱'.number_format($amount, 2).$via.' for booking '.$booking->reference_no.'.',
                ['booking_id' => $booking->id, 'payment_id' => $payment->id]
            );
        }
        NotificationModel::notifyAdminsAndStaff(
            'payment',
            'Paid online',
            ($booking?->user?->name ?? 'A guest').' paid ₱'.number_format($amount, 2).$via.' through Xendit for '.($booking->reference_no ?? 'a booking').'. It was confirmed automatically.',
            ['booking_id' => $payment->booking_id, 'payment_id' => $payment->id]
        );
    }

    private function tellStaffLatePayment(Payment $payment, float $amount): void
    {
        NotificationModel::notifyAdminsAndStaff(
            'payment',
            'Online payment after cancellation',
            'Xendit received ₱'.number_format($amount, 2).' for '.($payment->booking->reference_no ?? 'a booking').' after it was cancelled or declined. Open the payment and refund the guest or reopen the booking.',
            ['booking_id' => $payment->booking_id, 'payment_id' => $payment->id]
        );
    }

    /** Xendit's simulator answers a moment after it is asked. */
    protected function pause(int $milliseconds): void
    {
        if (! app()->runningUnitTests()) {
            usleep($milliseconds * 1000);
        }
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(self::BASE_URL)
            ->withBasicAuth($this->secretKey(), '')
            ->acceptJson()
            ->asJson()
            ->timeout(20)
            ->connectTimeout(10);
    }
}
