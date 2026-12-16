<?php

namespace App\Services\Finance;

use App\Models\Payment;
use App\Models\RefundRequest;
use Illuminate\Support\Facades\DB;

class RefundPayoutReference
{
    /** Claim the payout identity in the same transaction that records the disbursement. */
    public function claim(string $method, string $reference): bool
    {
        $reference = mb_strtoupper(trim($reference));
        $method = strtolower(trim($method));
        $existingRequest = RefundRequest::where('refund_method', $method)
            ->whereRaw('UPPER(payout_reference) = ?', [$reference])->exists();
        $existingPayment = Payment::where('gateway', $method)
            ->whereNotNull('metadata->refund_sent->reference')
            ->whereRaw('UPPER('.(new Payment())->getConnection()->getQueryGrammar()->wrap('metadata->refund_sent->reference').') = ?', [$reference])
            ->exists();
        if ($existingRequest || $existingPayment) {
            return false;
        }

        return DB::table('refund_payout_references')->insertOrIgnore([
            'identity' => hash('sha256', $method."\0".$reference),
            'recorded_at' => now(),
        ]) === 1;
    }
}
