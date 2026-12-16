<?php

namespace App\Http\Controllers\Api;

use App\Events\PaymentReceived;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\LocalGcashService;
use App\Services\PaymentProofService;
use App\Services\XenditService;
use App\Support\PortalSites;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
class PaymentController extends Controller
{
    public function show(Payment $payment)
    {
        Gate::authorize('view', $payment);

        return response()->json($payment->load(['booking.accommodationUnit']));
    }

    /**
     * Guest sends the reference number, amount, and receipt for an online payment.
     * Xendit payments are checked with Xendit before the booking is confirmed.
     */
    public function uploadProof(Request $request, Payment $payment, PaymentProofService $proofs)
    {
        Gate::authorize('uploadProof', $payment);

        $request->validate([
            'proof' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
            'reference_number' => 'required|string|max:40',
            'amount_sent' => 'required|numeric|min:1|max:10000000',
        ], [
            'proof.required' => 'Upload the screenshot of your payment receipt.',
            'proof.image' => 'The receipt must be a JPG, PNG, or WEBP image.',
            'reference_number.required' => 'Enter the reference number from your receipt.',
            'amount_sent.required' => 'Enter the amount you sent.',
        ]);

        $result = $proofs->submit(
            $payment,
            $request->file('proof'),
            (string) $request->input('reference_number'),
            (float) $request->input('amount_sent'),
            $request->user()->name,
        );

        if ($result['ok']) {
            AuditLog::log('payment_proof_uploaded', $result['payment']);
        }

        $fresh = $result['payment']->fresh(['booking']);

        return response()->json([
            'message' => $result['message'],
            'error' => $result['ok'] ? null : $result['message'],
            'payment' => $fresh,
            'payment_state' => $proofs->state($fresh),
        ], $result['ok'] ? 200 : 422);
    }

    /** Executes the integrated localhost GCash QR payment directly from the mobile app. */
    public function gcashPay(Request $request, Payment $payment, LocalGcashService $gcash, PaymentProofService $proofs)
    {
        Gate::authorize('uploadProof', $payment);

        $data = $request->validate([
            'mobile_number' => ['required', 'string', 'max:20'],
            'mpin' => ['required', 'digits:4'],
        ], [
            'mobile_number.required' => 'Enter your 11-digit GCash mobile number.',
            'mpin.required' => 'Enter your 4-digit GCash MPIN.',
            'mpin.digits' => 'GCash MPIN must be 4 digits.',
        ]);

        try {
            $paid = $gcash->completePayment($payment, (string) $data['mobile_number'], $request->user()?->name);
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage(), 'message' => $e->getMessage()], 422);
        }

        $fresh = $paid->fresh(['booking']);

        return response()->json([
            'message' => 'GCash payment confirmed (Ref. No. '.$fresh->transaction_id.'). Your booking is confirmed.',
            'payment' => $fresh,
            'payment_state' => $proofs->state($fresh),
        ]);
    }

    /** Opens Xendit's secure page for a booking that is paid online. */
    public function checkout(Payment $payment, XenditService $xendit)
    {
        Gate::authorize('uploadProof', $payment);

        if (! $xendit->isXenditPayment($payment)) {
            return response()->json(['error' => 'This booking is not set to online payment.'], 422);
        }

        $payment = $xendit->syncQuietly($payment);
        if ($payment->status === 'success') {
            return response()->json(['error' => 'This payment is already confirmed.'], 422);
        }
        if ($payment->booking?->status === Booking::STATUS_CANCELLED) {
            return response()->json(['error' => 'This booking was cancelled, so it no longer takes payments. Please make a new booking.'], 422);
        }

        $back = fn (string $result) => PortalSites::clientUrl(route('mobile.payment-return', ['result' => $result], false));

        try {
            $url = $xendit->checkoutUrl($payment, $back('paid'), $back('cancelled'));
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['error' => 'The payment page could not open. '.$e->getMessage()], 502);
        }

        return response()->json(['checkout_url' => $url]);
    }

    /** Asks Xendit for the latest status, then says what the guest should do next. */
    public function status(Payment $payment, XenditService $xendit, PaymentProofService $proofs)
    {
        Gate::authorize('view', $payment);

        if ($xendit->isXenditPayment($payment)) {
            $payment = $xendit->syncQuietly($payment);
        }

        $fresh = $payment->fresh(['booking']);

        return response()->json([
            'payment' => $fresh,
            'payment_state' => $proofs->state($fresh),
        ]);
    }

    /**
     * Stripe webhook. Signature verification is mandatory; when no secret is
     * configured the endpoint refuses every request rather than trusting input.
     */
    public function webhook(Request $request)
    {
        $endpointSecret = config('services.stripe.webhook_secret');
        if (empty($endpointSecret)) {
            return response()->json(['error' => 'Webhook not configured'], 503);
        }

        try {
            $event = \Stripe\Webhook::constructEvent(
                $request->getContent(),
                $request->header('Stripe-Signature', ''),
                $endpointSecret
            );
        } catch (\Throwable $e) {
            Log::warning('Stripe webhook rejected: ' . $e->getMessage());
            return response()->json(['error' => 'Invalid signature'], 400);
        }

        $intent  = $event->data->object ?? null;
        $payment = $intent ? Payment::where('transaction_id', $intent->id)->first() : null;

        if ($payment && $event->type === 'payment_intent.succeeded') {
            $meta = $payment->metadata ?? [];
            $meta['proof_status'] = 'submitted';
            $meta['proof_submitted_at'] = now()->toIso8601String();
            $meta['stripe_succeeded'] = true;
            $payment->update([
                'status' => 'pending',
                'metadata' => $meta,
            ]);
            AuditLog::log('payment_submitted_for_approval', $payment);
            broadcast(new PaymentReceived($payment));
        } elseif ($payment && $event->type === 'payment_intent.payment_failed') {
            $payment->update(['status' => 'failed']);
            AuditLog::log('payment_failed', $payment);
        }

        return response()->json(['status' => 'ok']);
    }

    public function receipt(Request $request, Booking $booking)
    {
        Gate::authorize('view', $booking);
        if ($request->query('format') === 'financials') {
            return response()->json(['booking_id' => $booking->id, 'reference_no' => $booking->displayReference()] + $booking->financialSummary());
        }

        $booking->load(['user', 'accommodationUnit', 'payment']);

        $booking->loadMissing('activities');

        return Pdf::loadView('pdf.receipt', compact('booking') + $booking->financialSummary())->download("receipt-{$booking->reference_no}.pdf");
    }
}
