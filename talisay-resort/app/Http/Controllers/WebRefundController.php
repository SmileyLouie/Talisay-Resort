<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CashFlowEntry;
use App\Models\NotificationModel;
use App\Models\Payment;
use App\Models\RefundRequest;
use App\Support\ResortPolicy;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class WebRefundController extends Controller
{
    public function index(Request $request)
    {
        $tab = (string) $request->query('status', 'pending');
        if (! in_array($tab, ['pending', 'approved', 'refunded', 'rejected', 'all'], true)) {
            $tab = 'pending';
        }
        $search = trim((string) $request->query('search', ''));

        $baseQuery = RefundRequest::query()
            ->with(['booking.accommodationUnit', 'payment', 'user', 'processor']);

        if ($tab !== 'all') {
            $baseQuery->where('status', $tab);
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $baseQuery->where(function ($q) use ($like) {
                $q->where('recipient_name', 'like', $like)
                    ->orWhere('recipient_account', 'like', $like)
                    ->orWhere('payout_reference', 'like', $like)
                    ->orWhere('reason', 'like', $like)
                    ->orWhereHas('booking', fn ($b) => $b
                        ->where('reference_no', 'like', $like)
                        ->orWhere('group_reference_no', 'like', $like)
                        ->orWhere('guest_name_manual', 'like', $like))
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like));
            });
        }

        $refunds = $baseQuery->latest('id')->paginate(10)->withQueryString();

        $counts = [
            'pending'  => RefundRequest::where('status', RefundRequest::STATUS_PENDING)->count(),
            'approved' => RefundRequest::where('status', RefundRequest::STATUS_APPROVED)->count(),
            'refunded' => RefundRequest::where('status', RefundRequest::STATUS_REFUNDED)->count(),
            'rejected' => RefundRequest::where('status', RefundRequest::STATUS_REJECTED)->count(),
            'all'      => RefundRequest::count(),
        ];

        $stats = [
            'pending_amount'  => (float) RefundRequest::where('status', RefundRequest::STATUS_PENDING)->sum('refund_amount'),
            'approved_amount' => (float) RefundRequest::where('status', RefundRequest::STATUS_APPROVED)->sum(DB::raw('COALESCE(approved_amount, refund_amount)')),
            'refunded_month'  => (float) RefundRequest::where('status', RefundRequest::STATUS_REFUNDED)
                ->whereMonth('refunded_at', now()->month)
                ->whereYear('refunded_at', now()->year)
                ->sum(DB::raw('COALESCE(approved_amount, refund_amount)')),
            'retained_total'  => (float) RefundRequest::whereIn('status', [RefundRequest::STATUS_APPROVED, RefundRequest::STATUS_REFUNDED])->sum('kept_amount'),
        ];

        return view('refunds.index', [
            'refunds'           => $refunds,
            'tab'               => $tab,
            'search'            => $search,
            'counts'            => $counts,
            'stats'             => $stats,
            'allowForceMajeure' => ResortPolicy::refundAllowForceMajeure(),
            'refundSla'         => ResortPolicy::refundProcessingDays(),
        ]);
    }

    public function approve(Request $request, RefundRequest $refundRequest)
    {
        $data = $request->validate([
            'force_majeure_override' => 'nullable|boolean',
            'approved_amount_centavos' => 'nullable|integer|min:1',
            'admin_notes'            => 'nullable|string|max:500',
        ]);

        $forceMajeure = $request->boolean('force_majeure_override') && ResortPolicy::refundAllowForceMajeure();
        if ($forceMajeure && trim((string) ($data['admin_notes'] ?? '')) === '') {
            return back()->with('error', 'Please enter a reason when applying a Force Majeure 100% override.');
        }

        DB::transaction(function () use ($refundRequest, $forceMajeure, $data, $request) {
            $payments = $this->lockPayments($refundRequest);
            $refundRequest = RefundRequest::query()->lockForUpdate()->findOrFail($refundRequest->id);
            if ($refundRequest->status !== RefundRequest::STATUS_PENDING) {
                throw ValidationException::withMessages(['refund' => 'Only pending refund requests can be approved.']);
            }

            $available = $this->availableCentavos($payments, $refundRequest);
            $quoted = self::centavos($forceMajeure ? $refundRequest->paid_amount : $refundRequest->refund_amount);
            $eligible = min($available, $quoted);
            $approved = (int) ($data['approved_amount_centavos'] ?? $quoted);
            if ($approved <= 0 || $approved > $eligible) {
                throw ValidationException::withMessages(['approved_amount_centavos' => 'The approved amount must be within the eligible refund balance.']);
            }

            $updates = [
                'approved_amount' => $approved / 100,
                'status'       => RefundRequest::STATUS_APPROVED,
                'processed_by' => $request->user()?->id,
                'approved_at'  => now(),
                'admin_notes'  => trim((string) ($data['admin_notes'] ?? '')) ?: $refundRequest->admin_notes,
            ];

            if ($forceMajeure) {
                $updates['is_force_majeure_override'] = true;
                $updates['trigger_type'] = RefundRequest::TRIGGER_FORCE_MAJEURE;
                $updates['policy_percent'] = 100;
                $updates['processing_fee'] = 0.0;
                $updates['refund_amount'] = $eligible / 100;
                $updates['kept_amount'] = max(0, self::centavos($refundRequest->paid_amount) - $eligible) / 100;
            }

            $refundRequest->update($updates);

            AuditLog::log('refund_request_approved', $refundRequest->booking, null, [
                'refund_request_id' => $refundRequest->id,
                'approved_amount'   => (float) $refundRequest->approved_amount,
                'force_majeure'     => $forceMajeure,
                'notes'             => $updates['admin_notes'],
                'by'                => $request->user()?->name,
            ]);
        }, 3);

        $fresh = $refundRequest->fresh(['booking', 'user']);
        if ($fresh->user_id) {
            NotificationModel::notifyUser(
                $fresh->user_id,
                'payment',
                'Refund Request Approved',
                'Your refund of ₱' . number_format((float) $fresh->approved_amount, 2)
                    . ' for booking ' . ($fresh->booking?->displayReference() ?? '#' . $fresh->booking_id)
                    . ' has been approved and is queued for payout via ' . $fresh->methodLabel()
                    . ' (' . ResortPolicy::refundProcessingDays() . ').',
                ['booking_id' => $fresh->booking_id, 'refund_request_id' => $fresh->id]
            );
        }

        return back()->with('success', 'Refund #' . $fresh->id . ' approved for ₱' . number_format((float) $fresh->approved_amount, 2) . '.');
    }

    public function markRefunded(Request $request, RefundRequest $refundRequest)
    {
        $data = $request->validate([
            'payout_reference'   => 'required|string|min:2|max:120',
            'payout_proof_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'admin_notes'        => 'nullable|string|max:500',
        ], [
            'payout_reference.required' => 'Enter the payout transaction reference number or receipt code.',
        ]);

        $recorded = DB::transaction(function () use ($refundRequest, $data, $request) {
            $payments = $this->lockPayments($refundRequest);
            $refundRequest = RefundRequest::query()->lockForUpdate()->findOrFail($refundRequest->id);
            $reference = trim($data['payout_reference']);
            if ($refundRequest->status === RefundRequest::STATUS_REFUNDED && $refundRequest->payout_reference === $reference) {
                return false;
            }

            if (! in_array($refundRequest->status, [RefundRequest::STATUS_APPROVED, RefundRequest::STATUS_PROCESSING], true)) {
                throw ValidationException::withMessages(['refund' => 'Approve the refund before recording its completion.']);
            }

            $amount = self::centavos($refundRequest->approved_amount ?? $refundRequest->refund_amount);
            if ($amount <= 0 || $amount > $this->availableCentavos($payments, $refundRequest)) {
                throw ValidationException::withMessages(['refund' => 'The approved amount exceeds the remaining refundable payment.']);
            }

            if (! app(\App\Services\Finance\RefundPayoutReference::class)->claim($refundRequest->refund_method, $reference)) {
                throw ValidationException::withMessages(['payout_reference' => 'This payout reference has already been recorded.']);
            }

            $proofPath = $request->file('payout_proof_image')?->store('refund-proofs', 'public')
                ?? $refundRequest->payout_proof_path;
            $refundAmount = $amount / 100;
            $refundRequest->update([
                'status' => RefundRequest::STATUS_REFUNDED,
                'approved_amount' => $refundAmount,
                'payout_reference' => $reference,
                'payout_proof_path' => $proofPath,
                'admin_notes' => trim((string) ($data['admin_notes'] ?? '')) ?: $refundRequest->admin_notes,
                'processed_by' => $request->user()?->id,
                'refunded_at' => now(),
                'completed_at' => now(),
            ]);

            $allocations = $this->allocateCentavos($payments, $amount);
            foreach ($payments as $payment) {
                $paid = self::centavos($payment->amountCollected());
                $previouslyRefunded = self::centavos($payment->amountRefunded());
                $share = $allocations[$payment->id] ?? 0;
                if ($share === 0) {
                    continue;
                }

                $meta = $payment->metadata ?? [];
                $history = $payment->refundHistory();
                $event = [
                    'amount' => $share / 100,
                    'refund_request_id' => $refundRequest->id,
                    'method' => $refundRequest->refund_method,
                    'reference' => $reference,
                    'note' => trim((string) ($data['admin_notes'] ?? '')) ?: null,
                    'proof_path' => $proofPath,
                    'by' => $request->user()?->name,
                    'by_id' => $request->user()?->id,
                    'at' => now()->toIso8601String(),
                ];
                $history[] = $event;
                $meta['paid_amount'] = $paid / 100;
                $meta['amount_collected'] = $paid / 100;
                $meta['refund_sent'] = $event;
                $meta['refund_history'] = $history;
                $meta['refunded_at'] = $event['at'];
                $payment->update([
                    'status' => $previouslyRefunded + $share === $paid ? 'refunded' : 'success',
                    'metadata' => $meta,
                ]);
            }

            // Record negative cash flow outflow so financial reports stay accurate
            if ($refundAmount > 0 && Schema::hasTable('cash_flow_entries')) {
                CashFlowEntry::create([
                    'reference_no'   => CashFlowEntry::generateReference(),
                    'entry_date'     => now('Asia/Manila')->toDateString(),
                    'direction'      => CashFlowEntry::DIRECTION_OUT,
                    'category'       => 'Guest Refund',
                    'description'    => 'Refund #' . $refundRequest->id . ' for booking ' . ($refundRequest->booking?->displayReference() ?? '#' . $refundRequest->booking_id),
                    'amount'         => $refundAmount,
                    'payment_method' => $refundRequest->refund_method,
                    'source_type'    => RefundRequest::class,
                    'source_id'      => $refundRequest->id,
                    'recorded_by'    => $request->user()?->id,
                    'notes'          => 'Ref: ' . trim($data['payout_reference']) . ($refundRequest->is_force_majeure_override ? ' (Force Majeure Override)' : ''),
                ]);
            }

            AuditLog::log('refund_request_completed', $refundRequest->booking, null, [
                'refund_request_id' => $refundRequest->id,
                'refund_amount'     => $refundAmount,
                'method'            => $refundRequest->refund_method,
                'payout_reference'  => trim($data['payout_reference']),
                'by'                => $request->user()?->name,
            ]);

            return true;
        }, 3);

        if (! $recorded) {
            return back()->with('success', 'This refund has already been recorded.');
        }

        $fresh = $refundRequest->fresh(['booking', 'user']);
        foreach ($fresh->booking?->groupSiblings() ?? [] as $booking) {
            $booking->syncDerivedStatuses(true);
        }
        if ($fresh->user_id) {
            NotificationModel::notifyUser(
                $fresh->user_id,
                'payment',
                'Refund Sent',
                'Your refund of ₱' . number_format((float) $fresh->approved_amount, 2)
                    . ' for booking ' . ($fresh->booking?->displayReference() ?? '#' . $fresh->booking_id)
                    . ' has been sent via ' . $fresh->methodLabel()
                    . ' (Ref: ' . $fresh->payout_reference . ').',
                ['booking_id' => $fresh->booking_id, 'refund_request_id' => $fresh->id]
            );
        }

        \App\Support\Realtime::bumpPayments();
        \App\Support\Realtime::bumpBookings();

        return back()->with('success', 'Refund #' . $fresh->id . ' marked as Refunded (₱' . number_format((float) $fresh->approved_amount, 2) . ') and recorded in Cash Flow.');
    }

    public function reject(Request $request, RefundRequest $refundRequest)
    {
        $data = $request->validate([
            'admin_notes' => 'required|string|min:3|max:500',
        ], [
            'admin_notes.required' => 'Please enter a reason for rejecting this refund request.',
        ]);

        DB::transaction(function () use ($refundRequest, $data, $request) {
            $refundRequest = RefundRequest::query()->lockForUpdate()->findOrFail($refundRequest->id);
            if ($refundRequest->status !== RefundRequest::STATUS_PENDING) {
                throw ValidationException::withMessages(['refund' => 'Only pending refund requests can be declined.']);
            }

            $refundRequest->update([
                'status' => RefundRequest::STATUS_REJECTED,
                'admin_notes' => trim($data['admin_notes']),
                'processed_by' => $request->user()?->id,
            ]);

            AuditLog::log('refund_request_rejected', $refundRequest->booking, null, [
                'refund_request_id' => $refundRequest->id,
                'reason' => trim($data['admin_notes']),
                'by' => $request->user()?->name,
            ]);
        });

        $fresh = $refundRequest->fresh(['booking', 'user']);
        if ($fresh->user_id) {
            NotificationModel::notifyUser(
                $fresh->user_id,
                'payment',
                'Refund Request Not Approved',
                'Your refund request for booking ' . ($fresh->booking?->reference_no ?? '#' . $fresh->booking_id)
                    . ' was not approved. Reason: ' . $fresh->admin_notes,
                ['booking_id' => $fresh->booking_id, 'refund_request_id' => $fresh->id]
            );
        }

        return back()->with('success', 'Refund #' . $fresh->id . ' rejected.');
    }

    public function reopen(Request $request, RefundRequest $refundRequest)
    {
        $data = $request->validate(['admin_notes' => 'required|string|min:3|max:500']);

        DB::transaction(function () use ($refundRequest, $data, $request) {
            $refundRequest = RefundRequest::query()->lockForUpdate()->findOrFail($refundRequest->id);
            if (! in_array($refundRequest->status, [RefundRequest::STATUS_REJECTED, 'failed'], true)
                || filled($refundRequest->payout_reference) || $refundRequest->completed_at || $refundRequest->refunded_at) {
                throw ValidationException::withMessages(['refund' => 'Only declined or failed requests with no recorded payout can be reopened.']);
            }

            AuditLog::log('refund_request_reopened', $refundRequest, [
                'status' => $refundRequest->status,
                'admin_notes' => $refundRequest->admin_notes,
            ], [
                'status' => RefundRequest::STATUS_PENDING,
                'reason' => trim($data['admin_notes']),
                'by' => $request->user()?->id,
            ]);

            $refundRequest->update([
                'status' => RefundRequest::STATUS_PENDING,
                'admin_notes' => trim($data['admin_notes']),
            ]);
        });

        return back()->with('success', 'The refund request is back under review.');
    }

    /** Lock the payer first so decisions on the same checkout are serialized. */
    private function lockPayments(RefundRequest $refund): Collection
    {
        $target = $refund->payment ?? $refund->booking?->payment;
        if (! $target) {
            return collect();
        }
        $payer = $target->leadPayment() ?? $target;
        $payer = Payment::query()->lockForUpdate()->findOrFail($payer->id);
        $bookingIds = $payer->groupPayments()->pluck('booking_id')->push($payer->booking_id);
        if ($payer->booking?->group_reference_no) {
            $bookingIds = $bookingIds->concat(\App\Models\Booking::where('group_reference_no', $payer->booking->group_reference_no)
                ->where('policy_snapshot->removed_by_modification', true)->pluck('id'));
        }

        return Payment::query()->whereIn('booking_id', $bookingIds)->orderBy('id')->lockForUpdate()->get();
    }

    private function availableCentavos(Collection $payments, RefundRequest $refund): int
    {
        $collected = $payments->sum(fn (Payment $payment) => self::centavos($payment->amountCollected()));
        $completed = $payments->sum(fn (Payment $payment) => self::centavos($payment->amountRefunded()));
        $reserved = RefundRequest::query()
            ->whereIn('payment_id', $payments->pluck('id'))
            ->whereKeyNot($refund->id)
            ->whereIn('status', [RefundRequest::STATUS_APPROVED, RefundRequest::STATUS_PROCESSING])
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['approved_amount', 'refund_amount'])
            ->sum(fn (RefundRequest $other) => self::centavos($other->approved_amount ?? $other->refund_amount));

        $available = max(0, $collected - $completed - $reserved);
        if ($refund->trigger_type === RefundRequest::TRIGGER_OVERPAYMENT && $refund->booking) {
            $available = min($available, max(0, $refund->booking->financialSummary()['financials']['overpayment_centavos'] - $reserved));
        }

        return $available;
    }

    /** Split a payout in proportion to the verified amount each payment can still refund. */
    private function allocateCentavos(Collection $payments, int $amount): array
    {
        $balances = $payments->mapWithKeys(fn (Payment $payment) => [
            $payment->id => max(0, self::centavos($payment->amountCollected()) - self::centavos($payment->amountRefunded())),
        ])->filter();
        $total = $balances->sum();
        $remaining = $amount;
        $allocations = [];
        $weightedAmount = BigInteger::of($amount);
        $lastId = $balances->keys()->last();

        foreach ($balances as $id => $balance) {
            $proportional = $id === $lastId
                ? $remaining
                : $weightedAmount->multipliedBy($balance)->dividedBy($total, RoundingMode::HalfUp)->toInt();
            $allocations[$id] = min($remaining, $balance, $proportional);
            $remaining -= $allocations[$id];
        }

        // If rounding leaves a remainder, assign it to payments with available headroom.
        foreach ($balances as $id => $balance) {
            if ($remaining === 0) {
                break;
            }
            $topUp = min($remaining, $balance - $allocations[$id]);
            $allocations[$id] += $topUp;
            $remaining -= $topUp;
        }

        return $allocations;
    }

    private static function centavos(string|int|float|null $pesos): int
    {
        return (int) round((float) $pesos * 100);
    }
}
