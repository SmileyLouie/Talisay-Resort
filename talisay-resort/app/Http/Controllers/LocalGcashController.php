<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Payment;
use App\Services\LocalGcashService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LocalGcashController extends WebControllers
{
    public function __construct(private LocalGcashService $gcash) {}

    /**
     * Scannable / clickable localhost GCash payment screen.
     * Works both when clicked in the same browser on localhost AND when scanned
     * from a phone camera on the same Wi-Fi (token-authenticated for that payment).
     */
    public function show(Request $request, string $token)
    {
        $payment = $this->gcash->findByToken($token);
        if (! $payment) {
            abort(404, 'This GCash QR payment link is invalid or has expired.');
        }

        $payment = $payment->payer();
        $payment->loadMissing('booking.accommodationUnit', 'booking.user');

        return view('public.gcash-qr-pay', [
            'payment' => $payment,
            'token' => $token,
            'qr' => $this->gcash->qrDetails($payment, $request),
            'resortInfo' => $this->clientResortInfo(),
            'isOwner' => $request->user() && (int) $request->user()->id === (int) ($payment->booking?->user_id ?? 0),
        ]);
    }

    /** Execute the integrated localhost GCash payment and confirm the booking. */
    public function confirm(Request $request, string $token)
    {
        $payment = $this->gcash->findByToken($token);
        if (! $payment) {
            abort(404, 'This GCash QR payment link is invalid or has expired.');
        }

        $data = $request->validate([
            'mobile_number' => ['required', 'string', 'max:20'],
            'mpin' => ['required', 'digits:4'],
            'payer_name' => ['nullable', 'string', 'max:100'],
        ], [
            'mobile_number.required' => 'Enter your 11-digit GCash mobile number.',
            'mpin.required' => 'Enter your 4-digit GCash MPIN.',
            'mpin.digits' => 'GCash MPIN must be 4 digits.',
        ]);

        try {
            $this->gcash->completePayment(
                $payment,
                (string) $data['mobile_number'],
                $data['payer_name'] ?? null
            );
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return back()->withErrors(['mobile_number' => $e->getMessage()])->withInput($request->except('mpin'));
        }

        return redirect()
            ->route('gcash.qr.checkout', ['token' => $token])
            ->with('gcash_just_paid', true);
    }

    /** Live status endpoint polled by /tourist/payments/{payment}/send every 2s. */
    public function status(Payment $payment)
    {
        Gate::authorize('uploadProof', $payment);
        $payer = $payment->payer();
        $payer->loadMissing('booking');
        $meta = $payer->metadata ?? [];

        return response()->json([
            'status' => $payer->status,
            'paid' => $payer->status === 'success',
            'cancelled' => $payer->booking?->status === Booking::STATUS_CANCELLED,
            'booking_status' => $payer->booking?->status,
            'reference_no' => $payer->transaction_id,
            'amount' => $payer->chargeAmount(),
            'receipt_image' => $payer->proof_path ? '/storage/'.ltrim($payer->proof_path, '/') : null,
            'paid_at' => $meta['gcash_qr']['paid_at'] ?? null,
            'booking_receipt_url' => $payer->booking ? route('tourist.bookings.receipt', $payer->booking) : null,
            'bookings_url' => route('tourist.bookings'),
        ]);
    }
}
