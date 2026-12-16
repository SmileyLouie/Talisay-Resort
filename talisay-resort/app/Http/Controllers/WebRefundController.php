<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\CashFlowEntry;
use App\Models\NotificationModel;
use App\Models\RefundRequest;
use App\Support\ResortPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
            'approved_amount' => (float) RefundRequest::where('status', RefundRequest::STATUS_APPROVED)->sum('refund_amount'),
            'refunded_month'  => (float) RefundRequest::where('status', RefundRequest::STATUS_REFUNDED)
                ->whereMonth('refunded_at', now()->month)
                ->whereYear('refunded_at', now()->year)
                ->sum('refund_amount'),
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
        if (! in_array($refundRequest->status, [RefundRequest::STATUS_PENDING, RefundRequest::STATUS_REJECTED], true)) {
            return back()->with('error', 'Only pending or rejected refund requests can be approved.');
        }

        $data = $request->validate([
            'force_majeure_override' => 'nullable|boolean',
            'admin_notes'            => 'nullable|string|max:500',
        ]);

        $forceMajeure = $request->boolean('force_majeure_override') && ResortPolicy::refundAllowForceMajeure();
        if ($forceMajeure && trim((string) ($data['admin_notes'] ?? '')) === '') {
            return back()->with('error', 'Please enter a reason when applying a Force Majeure 100% override.');
        }

        DB::transaction(function () use ($refundRequest, $forceMajeure, $data, $request) {
            $updates = [
                'status'       => RefundRequest::STATUS_APPROVED,
                'processed_by' => $request->user()?->id,
                'approved_at'  => now(),
                'admin_notes'  => trim((string) ($data['admin_notes'] ?? '')) ?: $refundRequest->admin_notes,
            ];

            if ($forceMajeure) {
                $paid = round((float) $refundRequest->paid_amount, 2);
                $updates['is_force_majeure_override'] = true;
                $updates['trigger_type'] = RefundRequest::TRIGGER_FORCE_MAJEURE;
                $updates['policy_percent'] = 100;
                $updates['processing_fee'] = 0.0;
                $updates['refund_amount'] = $paid;
                $updates['kept_amount'] = 0.0;
            }

            $refundRequest->update($updates);

            AuditLog::log('refund_request_approved', $refundRequest->booking, null, [
                'refund_request_id' => $refundRequest->id,
                'refund_amount'     => (float) $refundRequest->fresh()->refund_amount,
                'force_majeure'     => $forceMajeure,
                'notes'             => $updates['admin_notes'],
                'by'                => $request->user()?->name,
            ]);
        });

        $fresh = $refundRequest->fresh(['booking', 'user']);
        if ($fresh->user_id) {
            NotificationModel::notifyUser(
                $fresh->user_id,
                'payment',
                'Refund Request Approved',
                'Your refund of ₱' . number_format((float) $fresh->refund_amount, 2)
                    . ' for booking ' . ($fresh->booking?->displayReference() ?? '#' . $fresh->booking_id)
                    . ' has been approved and is queued for payout via ' . $fresh->methodLabel()
                    . ' (' . ResortPolicy::refundProcessingDays() . ').',
                ['booking_id' => $fresh->booking_id, 'refund_request_id' => $fresh->id]
            );
        }

        return back()->with('success', 'Refund #' . $fresh->id . ' approved for ₱' . number_format((float) $fresh->refund_amount, 2) . '.');
    }

    public function markRefunded(Request $request, RefundRequest $refundRequest)
    {
        if ($refundRequest->status === RefundRequest::STATUS_REFUNDED) {
            return back()->with('error', 'This refund has already been marked as sent.');
        }

        $data = $request->validate([
            'payout_reference'   => 'required|string|min:2|max:120',
            'payout_proof_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'admin_notes'        => 'nullable|string|max:500',
        ], [
            'payout_reference.required' => 'Enter the payout transaction reference number or receipt code.',
        ]);

        $proofPath = $refundRequest->payout_proof_path;
        if ($request->hasFile('payout_proof_image')) {
            $proofPath = $request->file('payout_proof_image')->store('refund-proofs', 'public');
        }

        DB::transaction(function () use ($refundRequest, $data, $proofPath, $request) {
            $refundAmount = round((float) $refundRequest->refund_amount, 2);
            $paid = round((float) $refundRequest->paid_amount, 2);

            $refundRequest->update([
                'status'            => RefundRequest::STATUS_REFUNDED,
                'payout_reference'  => trim($data['payout_reference']),
                'payout_proof_path' => $proofPath,
                'admin_notes'       => trim((string) ($data['admin_notes'] ?? '')) ?: $refundRequest->admin_notes,
                'processed_by'      => $request->user()?->id,
                'approved_at'       => $refundRequest->approved_at ?? now(),
                'refunded_at'       => now(),
            ]);

            if ($payment = $refundRequest->payment) {
                $siblings = $payment->groupPayments();
                $allPayments = $siblings->isNotEmpty()
                    ? collect([$payment])->concat($siblings)
                    : collect([$payment]);
                $eligiblePayments = $allPayments->filter(fn ($p) => $p->amountCollected() > 0.009)->values();
                if ($eligiblePayments->isEmpty()) {
                    $eligiblePayments = collect([$payment]);
                }
                $totalBase = round($eligiblePayments->sum(fn ($p) => $p->amountCollected()), 2);
                $remainingToAlloc = $refundAmount;

                foreach ($eligiblePayments as $idx => $gp) {
                    $gpPaid = $gp->amountCollected();
                    if ($idx === $eligiblePayments->count() - 1) {
                        $share = round(min($gpPaid > 0 ? $gpPaid : $remainingToAlloc, max(0.0, $remainingToAlloc)), 2);
                    } else {
                        $share = $totalBase > 0 ? round($refundAmount * ($gpPaid / $totalBase), 2) : 0.0;
                        $share = round(min($gpPaid, max(0.0, $share)), 2);
                    }
                    $remainingToAlloc = round($remainingToAlloc - $share, 2);

                    $meta = is_array($gp->metadata) ? $gp->metadata : [];
                    $meta['paid_amount'] = $gpPaid;
                    $meta['amount_collected'] = $gpPaid;
                    $meta['refund_amount'] = $share;
                    $meta['refund_percent'] = (int) $refundRequest->policy_percent;
                    $meta['kept_amount'] = round(max(0.0, $gpPaid - $share), 2);
                    $meta['refunded_at'] = now()->toIso8601String();
                    if ($proofPath) {
                        $meta['refund_proof_path'] = $proofPath;
                    }
                    $meta['refund_sent'] = [
                        'amount'     => $share,
                        'method'     => $refundRequest->refund_method,
                        'reference'  => trim($data['payout_reference']),
                        'note'       => trim((string) ($data['admin_notes'] ?? '')) ?: null,
                        'proof_path' => $proofPath,
                        'by'         => $request->user()?->name,
                        'by_id'      => $request->user()?->id,
                        'at'         => now()->toIso8601String(),
                    ];

                    $payUpdates = ['metadata' => $meta];
                    if ($gpPaid > 0 && $share >= $gpPaid - 0.01) {
                        $payUpdates['status'] = 'refunded';
                        $payUpdates['amount'] = $gpPaid;
                    } elseif ($share > 0 && $gpPaid > $share) {
                        $payUpdates['status'] = 'success';
                        $payUpdates['amount'] = round($gpPaid - $share, 2);
                    }
                    $gp->update($payUpdates);
                }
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
        });

        $fresh = $refundRequest->fresh(['booking', 'user']);
        if ($fresh->user_id) {
            NotificationModel::notifyUser(
                $fresh->user_id,
                'payment',
                'Refund Sent',
                'Your refund of ₱' . number_format((float) $fresh->refund_amount, 2)
                    . ' for booking ' . ($fresh->booking?->displayReference() ?? '#' . $fresh->booking_id)
                    . ' has been sent via ' . $fresh->methodLabel()
                    . ' (Ref: ' . $fresh->payout_reference . ').',
                ['booking_id' => $fresh->booking_id, 'refund_request_id' => $fresh->id]
            );
        }

        \App\Support\Realtime::bumpPayments();
        \App\Support\Realtime::bumpBookings();

        return back()->with('success', 'Refund #' . $fresh->id . ' marked as Refunded (₱' . number_format((float) $fresh->refund_amount, 2) . ') and recorded in Cash Flow.');
    }

    public function reject(Request $request, RefundRequest $refundRequest)
    {
        if ($refundRequest->status === RefundRequest::STATUS_REFUNDED) {
            return back()->with('error', 'A completed refund cannot be rejected.');
        }

        $data = $request->validate([
            'admin_notes' => 'required|string|min:3|max:500',
        ], [
            'admin_notes.required' => 'Please enter a reason for rejecting this refund request.',
        ]);

        $refundRequest->update([
            'status'       => RefundRequest::STATUS_REJECTED,
            'admin_notes'  => trim($data['admin_notes']),
            'processed_by' => $request->user()?->id,
        ]);

        AuditLog::log('refund_request_rejected', $refundRequest->booking, null, [
            'refund_request_id' => $refundRequest->id,
            'reason'            => trim($data['admin_notes']),
            'by'                => $request->user()?->name,
        ]);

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
}
