<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\XenditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class XenditController extends Controller
{
    public function __construct(private XenditService $xendit) {}

    public function webhook(Request $request)
    {
        if (strlen((string) $request->getContent()) > 65536) {
            return response()->json(['message' => 'payload too large'], 413);
        }

        try {
            $result = $this->xendit->handleWebhook((array) $request->json()->all(), $request->header('x-callback-token'));
        } catch (\Throwable $e) {
            Log::warning('Xendit webhook could not be processed: '.$e->getMessage());

            return response()->json(['message' => 'retry later'], 503);
        }

        if ($result === 'not_configured') {
            Log::warning('Xendit webhook received but XENDIT_WEBHOOK_TOKEN is not set in .env, so it was ignored.');
        }

        return $result === 'forbidden'
            ? response()->json(['message' => 'invalid callback token'], 403)
            : response()->json(['message' => $result]);
    }

    public function sync(Payment $payment)
    {
        if (! $this->xendit->isXenditPayment($payment) || (empty($payment->metadata['xendit']['session_id']) && empty($payment->metadata['xendit']['payment_request_id']))) {
            return back()->with('error', 'This payment has no Xendit checkout yet. The guest has not opened the payment page.');
        }

        try {
            $payment = $this->xendit->sync($payment);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        $xendit = $payment->metadata['xendit'] ?? [];
        $status = $xendit['status'] ?? 'ACTIVE';

        return back()->with($payment->status === 'success' || $status === 'ACTIVE' ? 'success' : 'error', match (true) {
            $payment->status === 'success' => 'Xendit confirmed the payment. The booking is updated.',
            ! empty($xendit['mismatch_notice']) => 'Xendit received a different amount than what is due. Check it in Xendit before approving or refunding.',
            $status === 'COMPLETED' => 'Xendit says the checkout finished, but the payment is not confirmed yet. Check again in a minute.',
            $status === 'EXPIRED' => 'Xendit says the payment link expired without payment.',
            $status === 'CANCELED' => 'This payment link was cancelled, so it can no longer be paid.',
            default => 'Xendit has not received this payment yet.',
        });
    }

    public function test()
    {
        $check = $this->xendit->checkConnection();

        return back()->with($check['ok'] ? 'success' : 'error', $check['message']);
    }
}
