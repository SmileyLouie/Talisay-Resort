@extends('layouts.app')

@section('title', 'Refunds Queue - Talisay Smart Tourism')

@section('content')
<div class="res-head">
    <div>
        <h1>{{ __('Refunds & Payout Queue') }}</h1>
        <p>{{ __('Review guest refund requests, approve eligible amounts, and record verified disbursements. Current SLA:') }} <strong>{{ $refundSla }}</strong>.</p>
    </div>
    <div class="res-head-actions">
        <a href="{{ route('maintenance.section', 'policies') }}" class="btn-secondary-clean">
            <i class="bi bi-sliders"></i>
            <span>{{ __('Refund Policy Settings') }}</span>
        </a>
    </div>
</div>

@if($errors->any())
    <div class="fm-alert-error mb-3" role="alert">
        <ul class="mb-0 ps-3 text-xs">
            @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
@endif

{{-- Native System Stats Strip --}}
<div class="unit-stats dash-stats">
    <div>
        <span>{{ __('Pending Review') }}</span>
        <strong class="{{ ($counts['pending'] ?? 0) > 0 ? 'is-warn' : '' }}">₱{{ number_format((float) ($stats['pending_amount'] ?? 0), 2) }}</strong>
        <em>{{ $counts['pending'] ?? 0 }} {{ ($counts['pending'] ?? 0) === 1 ? 'request' : 'requests' }} waiting</em>
    </div>
    <div>
        <span>{{ __('Approved · Awaiting Payout') }}</span>
        <strong>₱{{ number_format((float) ($stats['approved_amount'] ?? 0), 2) }}</strong>
        <em>{{ $counts['approved'] ?? 0 }} ready for disbursement</em>
    </div>
    <div>
        <span>{{ __('Completed Refunds (This Month)') }}</span>
        <strong class="is-good">₱{{ number_format((float) ($stats['refunded_month'] ?? 0), 2) }}</strong>
        <em>{{ $counts['refunded'] ?? 0 }} completed total</em>
    </div>
    <div>
        <span>{{ __('Retained Settlement Charges') }}</span>
        <strong>₱{{ number_format((float) ($stats['retained_total'] ?? 0), 2) }}</strong>
        <em>Applicable cancellation &amp; settlement fees</em>
    </div>
</div>

{{-- Filter Tabs & Table Card --}}
<div class="res-card mt-4" style="overflow: visible;">
    <div class="p-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-1.5">
            @foreach([
                'pending'  => 'Pending Review',
                'approved' => 'Approved',
                'refunded' => 'Completed',
                'rejected' => 'Declined',
                'all'      => 'All',
            ] as $key => $label)
                <a href="{{ route('refunds.index', ['status' => $key, 'search' => $search]) }}"
                   class="px-3 py-1.5 rounded-lg text-xs font-semibold no-underline inline-flex items-center gap-1.5 {{ $tab === $key ? 'bg-sky-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                    <span>{{ $label }}</span>
                    <span class="text-[11px] opacity-85">({{ $counts[$key] ?? 0 }})</span>
                </a>
            @endforeach
        </div>
        <form method="GET" action="{{ route('refunds.index') }}" class="flex items-center gap-2">
            <input type="hidden" name="status" value="{{ $tab }}">
            <div class="res-search">
                <i class="bi bi-search"></i>
                <input type="search" name="search" value="{{ $search }}" placeholder="Search ref, guest, account..."
                       class="form-control-clean" style="min-width:220px;" aria-label="Search refunds">
            </div>
            @if($search !== '')
                <a href="{{ route('refunds.index', ['status' => $tab]) }}" class="res-clear">Clear</a>
            @endif
        </form>
    </div>

    <div class="table-responsive" style="overflow: visible;">
        <table class="table-clean pay-table">
            <thead>
                <tr>
                    <th>Booking / Guest</th>
                    <th>Trigger &amp; Policy</th>
                    <th>Payout Account</th>
                    <th>Refund Breakdown</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($refunds as $r)
                    @php
                        $b = $r->booking;
                        $guestName = $r->customer_name ?: ($r->user?->name ?: ($b?->guest_name_manual ?: 'Guest'));
                        $rawStatus = strtolower((string) ($r->status ?? 'pending'));
                        $normStatus = match ($rawStatus) {
                            'pending', 'pending_review' => 'pending_review',
                            'additional_information_required' => 'additional_information_required',
                            'approved' => 'approved',
                            'processing' => 'processing',
                            'refunded', 'completed' => 'completed',
                            'rejected', 'declined' => 'declined',
                            'failed' => 'failed',
                            default => 'pending_review',
                        };
                        $statusBadge = match ($normStatus) {
                            'approved' => ['Approved · Awaiting Payout', 'background:#e0f2fe;color:#0369a1;'],
                            'processing' => ['Processing', 'background:#e0e7ff;color:#4338ca;'],
                            'completed' => ['Completed', 'background:#dcfce7;color:#15803d;'],
                            'declined' => ['Declined', 'background:#ffe4e6;color:#be123c;'],
                            'failed' => ['Failed', 'background:#ffe4e6;color:#9f1239;'],
                            'additional_information_required' => ['Additional Info Required', 'background:#fef3c7;color:#92400e;'],
                            default => ['Pending Review', 'background:#fef3c7;color:#b45309;'],
                        };

                        // Read authoritative centavos contract fields when exposed, with safe centavo fallback.
                        $toCentavos = fn ($v) => (int) round((float) $v * 100);
                        $paidCentavos = isset($r->paid_amount_centavos)
                            ? (int) $r->paid_amount_centavos
                            : $toCentavos((float) ($r->paid_amount ?: ($r->original_amount_paid ?? 0)));
                        $requestedCentavos = isset($r->requested_amount_centavos)
                            ? (int) $r->requested_amount_centavos
                            : $toCentavos((float) ($r->requested_amount ?: $r->refund_amount));
                        $eligibleCentavos = isset($r->eligible_amount_centavos)
                            ? (int) $r->eligible_amount_centavos
                            : $toCentavos((float) ($r->refund_amount > 0 ? $r->refund_amount : ($r->requested_amount ?? 0)));
                        if (array_key_exists('approved_amount_centavos', $r->getAttributes()) || isset($r->approved_amount_centavos)) {
                            $approvedCentavos = $r->approved_amount_centavos !== null ? (int) $r->approved_amount_centavos : null;
                        } elseif ($r->approved_amount !== null) {
                            $approvedCentavos = $toCentavos($r->approved_amount);
                        } elseif (in_array($normStatus, ['approved', 'processing', 'completed'], true)) {
                            $approvedCentavos = $eligibleCentavos;
                        } else {
                            $approvedCentavos = null;
                        }
                        $refundedCentavos = isset($r->refunded_amount_centavos)
                            ? (int) $r->refunded_amount_centavos
                            : ($normStatus === 'completed' ? ($approvedCentavos ?? $eligibleCentavos) : 0);
                        $targetBaseCentavos = $approvedCentavos !== null ? $approvedCentavos : $eligibleCentavos;
                        $outstandingCentavos = isset($r->outstanding_amount_centavos)
                            ? (int) $r->outstanding_amount_centavos
                            : max(0, $targetBaseCentavos - $refundedCentavos);

                        $fmtC = fn (int $c) => '₱' . number_format($c / 100, 2);

                        $rawReason = trim((string) ($r->reason ?? ''));
                        $cleanReason = ($rawReason !== '' && ! str_starts_with($rawReason, '{') && ! str_starts_with($rawReason, '['))
                            ? $rawReason
                            : '';
                        $decisionReason = trim((string) ($r->decision_reason ?? $r->admin_notes ?? ''));

                        $isPendingLike = in_array($normStatus, ['pending_review', 'additional_information_required'], true);
                        $isApprovedLike = in_array($normStatus, ['approved', 'processing'], true);
                        $isDeclinedOrFailed = in_array($normStatus, ['declined', 'failed'], true);

                        $rowPayload = [
                            'id' => (int) $r->id,
                            'booking_ref' => $b?->displayReference() ?? ('Booking #' . $r->booking_id),
                            'booking_status' => (string) ($b?->status ?? ''),
                            'guest_name' => $guestName,
                            'method_code' => strtolower((string) ($r->refund_method ?? '')),
                            'method_label' => $r->methodLabel(),
                            'recipient_name' => (string) ($r->recipient_name ?? ''),
                            'recipient_account' => (string) ($r->recipient_account ?? ''),
                            'policy_percent' => (int) ($r->policy_percent ?? 0),
                            'paid_centavos' => $paidCentavos,
                            'requested_centavos' => $requestedCentavos,
                            'eligible_centavos' => $eligibleCentavos,
                            'approved_centavos' => $approvedCentavos,
                            'refunded_centavos' => $refundedCentavos,
                            'outstanding_centavos' => $outstandingCentavos,
                            'can_force_majeure' => (bool) ($allowForceMajeure && ((int) ($r->policy_percent ?? 0)) < 100 && $paidCentavos > $eligibleCentavos),
                            'approve_url' => route('refunds.approve', $r),
                            'decline_url' => route('refunds.reject', $r),
                            'complete_url' => route('refunds.mark-refunded', $r),
                            'reopen_url' => \Illuminate\Support\Facades\Route::has('refunds.reopen')
                                ? route('refunds.reopen', $r)
                                : url('/refunds/' . $r->id . '/reopen'),
                        ];
                    @endphp
                    <tr>
                        <td>
                            <div class="font-bold text-slate-900">
                                {{ $rowPayload['booking_ref'] }}
                                <span class="text-[11px] font-semibold text-slate-400 ms-1">#{{ $r->id }}</span>
                            </div>
                            <div class="text-xs text-slate-600">{{ $guestName }}</div>
                            @if($b)
                                <div class="text-[11px] text-slate-500">{{ $b->groupUnitsLabel() }}@if($b->groupVariantsLabel() !== '—') · {{ $b->groupVariantsLabel() }}@endif</div>
                            @endif
                            <div class="text-[11px] text-slate-400">{{ $r->created_at?->format('m/d/Y · g:i A') }}</div>
                        </td>
                        <td>
                            <div class="font-semibold text-slate-800">{{ $r->triggerLabel() }} · {{ $r->policy_percent }}%</div>
                            <div class="text-[11px] text-slate-500">
                                Verified Paid: {{ $fmtC($paidCentavos) }} · Retained: ₱{{ number_format((float) $r->kept_amount, 2) }}
                            </div>
                            @if((float) $r->processing_fee > 0)
                                <div class="text-[11px] text-amber-700">Processing Fee: −₱{{ number_format((float) $r->processing_fee, 2) }}</div>
                            @endif
                            @if($cleanReason !== '')
                                <div class="text-[11px] text-slate-500 mt-0.5">“{{ \Illuminate\Support\Str::limit($cleanReason, 75) }}”</div>
                            @endif
                        </td>
                        <td>
                            <div class="font-semibold text-slate-800">{{ $r->methodLabel() }}</div>
                            @if($r->recipient_name || $r->recipient_account)
                                <div class="text-xs text-slate-600">{{ $r->recipient_name }}</div>
                                <div class="text-[11px] font-mono text-slate-500">{{ $r->recipient_account }}</div>
                            @else
                                <div class="text-[11px] text-slate-400">Front desk / original channel</div>
                            @endif
                        </td>
                        <td>
                            <div class="space-y-0.5 text-[11.5px]" style="font-variant-numeric:tabular-nums;">
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-slate-500">Eligible:</span>
                                    <strong class="text-slate-900">{{ $fmtC($eligibleCentavos) }}</strong>
                                </div>
                                @if($requestedCentavos > 0 && $requestedCentavos !== $eligibleCentavos)
                                    <div class="flex items-center justify-between gap-3">
                                        <span class="text-slate-500">Requested:</span>
                                        <span class="text-slate-700">{{ $fmtC($requestedCentavos) }}</span>
                                    </div>
                                @endif
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-slate-500">Approved:</span>
                                    @if($approvedCentavos !== null)
                                        <strong class="text-sky-700">{{ $fmtC($approvedCentavos) }}</strong>
                                    @else
                                        <span class="text-amber-700 font-semibold">Pending</span>
                                    @endif
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-slate-500">Refunded:</span>
                                    <span class="{{ $refundedCentavos > 0 ? 'text-emerald-700 font-bold' : 'text-slate-500' }}">{{ $fmtC($refundedCentavos) }}</span>
                                </div>
                                @if($outstandingCentavos > 0)
                                    <div class="flex items-center justify-between gap-3 pt-0.5 border-t border-slate-100">
                                        <span class="text-amber-800 font-semibold">Refund Due:</span>
                                        <strong class="text-amber-800">{{ $fmtC($outstandingCentavos) }}</strong>
                                    </div>
                                @endif
                            </div>
                            @if($r->is_force_majeure_override)
                                <span class="inline-block text-[10px] font-bold px-2 py-0.5 rounded-full bg-purple-100 text-purple-800 mt-1">Force Majeure 100%</span>
                            @endif
                            @if($r->payout_reference)
                                <div class="text-[11px] text-emerald-700 font-mono mt-0.5">Ref: {{ $r->payout_reference }}</div>
                            @endif
                            @if($r->proofUrl())
                                <a href="{{ $r->proofUrl() }}" target="_blank" rel="noopener" class="text-[11px] font-semibold text-sky-600">View payout receipt</a>
                            @endif
                        </td>
                        <td>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold" style="{{ $statusBadge[1] }}">
                                {{ $statusBadge[0] }}
                            </span>
                            @if($r->refunded_at || $r->completed_at)
                                <div class="text-[10.5px] text-emerald-700 mt-1">
                                    Completed {{ ($r->completed_at ?? $r->refunded_at)->format('m/d/Y · g:i A') }}
                                </div>
                            @elseif($r->approved_at && $isApprovedLike)
                                <div class="text-[10.5px] text-slate-500 mt-1">
                                    Approved {{ $r->approved_at->format('m/d/Y · g:i A') }}
                                </div>
                            @endif
                            @if($decisionReason !== '')
                                <div class="text-[11px] text-slate-500 mt-1" style="max-width:190px;" title="{{ $decisionReason }}">
                                    {{ \Illuminate\Support\Str::limit($decisionReason, 65) }}
                                </div>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="inline-flex items-center justify-end gap-1.5 flex-wrap">
                                @if($isPendingLike)
                                    <button type="button"
                                            class="btn-ocean"
                                            style="padding:5px 11px;font-size:11.5px;"
                                            data-refund-action="approve"
                                            data-refund-payload='@json($rowPayload)'>
                                        Approve
                                    </button>
                                    <button type="button"
                                            class="btn-secondary-clean"
                                            style="padding:5px 10px;font-size:11.5px;color:#be123c;border-color:#fecdd3;"
                                            data-refund-action="decline"
                                            data-refund-payload='@json($rowPayload)'>
                                        Decline Refund Request
                                    </button>
                                @elseif($isApprovedLike)
                                    <button type="button"
                                            class="btn-ocean"
                                            style="padding:5px 11px;font-size:11.5px;"
                                            data-refund-action="complete"
                                            data-refund-payload='@json($rowPayload)'>
                                        Record Refund Completion
                                    </button>
                                    <button type="button"
                                            class="btn-secondary-clean"
                                            style="padding:5px 10px;font-size:11.5px;color:#be123c;border-color:#fecdd3;"
                                            data-refund-action="decline"
                                            data-refund-payload='@json($rowPayload)'>
                                        Decline
                                    </button>
                                @elseif($isDeclinedOrFailed)
                                    <button type="button"
                                            class="btn-secondary-clean"
                                            style="padding:5px 11px;font-size:11.5px;color:#0369a1;border-color:#bae6fd;"
                                            data-refund-action="reopen"
                                            data-refund-payload='@json($rowPayload)'>
                                        <i class="bi bi-arrow-counterclockwise"></i>
                                        <span>Reopen for Review</span>
                                    </button>
                                @else
                                    <span class="text-xs font-semibold text-emerald-700">
                                        <i class="bi bi-check-circle-fill me-1"></i>Disbursed
                                    </span>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center py-5 text-slate-400">
                            <i class="bi bi-check2-circle text-2xl d-block mb-1"></i>
                            No refund requests in this tab.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($refunds->hasPages())
        <div class="p-3 border-t border-slate-200">
            {{ $refunds->links() }}
        </div>
    @endif
</div>

{{--
  Dedicated top-level shared modals (rendered outside <table> and .table-responsive,
  and teleported directly to <body> on open) so no table stacking context, backdrop
  layer, or live-search DOM swap can trap or block keyboard input.
--}}

{{-- 1. Approve Refund Modal --}}
<div class="modal fade text-start" id="refundApproveModal" tabindex="-1" aria-labelledby="refundApproveTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" id="refundApproveForm" action="" class="modal-content rounded-4 border-0 shadow" data-loading data-auto-validate="off">
            @csrf
            <input type="hidden" name="approved_amount_centavos" id="refundApproveCentavosInput" value="">
            <div class="modal-header border-bottom">
                <div>
                    <h5 class="modal-title text-sm font-bold text-slate-900" id="refundApproveTitle">Approve Refund Request</h5>
                    <p class="text-[11px] text-slate-500 mb-0" id="refundApproveSub"></p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body space-y-3 text-xs">
                <div class="rounded-xl border border-sky-200 bg-sky-50/70 p-3 text-sky-950 space-y-1">
                    <div class="flex justify-between">
                        <span>Verified Payments:</span>
                        <strong id="refundApprovePaid">—</strong>
                    </div>
                    <div class="flex justify-between">
                        <span>Eligible Refund Amount:</span>
                        <strong id="refundApproveEligible">—</strong>
                    </div>
                    <p class="text-[11px] text-sky-800 mb-0 pt-1 border-t border-sky-200/70">
                        Approving authorizes the refund for payout. Money is only marked as returned after disbursement is recorded.
                    </p>
                </div>

                <div>
                    <label for="refundApprovePesoInput" class="block font-semibold text-slate-700 mb-1">
                        Approved Refund Amount (₱) <span class="req-star">*</span>
                    </label>
                    <input type="number" id="refundApprovePesoInput" step="0.01" min="0.01" class="form-control-clean text-xs w-full" required>
                    <span class="block text-[11px] text-slate-500 mt-1" id="refundApproveMaxHint"></span>
                </div>

                <div id="refundApproveFmWrap" hidden class="rounded-xl border border-purple-200 bg-purple-50/70 p-2.5">
                    <label class="flex items-start gap-2 text-xs font-semibold text-purple-900 mb-0 cursor-pointer">
                        <input type="hidden" name="force_majeure_override" value="0">
                        <input type="checkbox" name="force_majeure_override" id="refundApproveFmCheck" value="1" class="mt-0.5">
                        <span>
                            Apply Force Majeure 100% Override
                            <small class="block font-normal text-purple-700" id="refundApproveFmHint"></small>
                        </span>
                    </label>
                </div>

                <div>
                    <label for="refundApproveNotes" class="block font-semibold text-slate-700 mb-1">
                        Approval Notes <span id="refundApproveNotesReq" class="text-slate-400 font-normal">(optional)</span>
                    </label>
                    <textarea name="admin_notes" id="refundApproveNotes" rows="2" maxlength="500"
                              placeholder="Optional audit note (required for Force Majeure override)"
                              class="form-control-clean text-xs w-full"></textarea>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn-secondary-clean text-xs" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn-ocean text-xs" id="refundApproveSubmitBtn">Approve</button>
            </div>
        </form>
    </div>
</div>

{{-- 2. Decline Refund Request Modal --}}
<div class="modal fade text-start" id="refundDeclineModal" tabindex="-1" aria-labelledby="refundDeclineTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" id="refundDeclineForm" action="" class="modal-content rounded-4 border-0 shadow" data-loading data-auto-validate="off">
            @csrf
            <div class="modal-header border-bottom">
                <div>
                    <h5 class="modal-title text-sm font-bold text-rose-700" id="refundDeclineTitle">Decline Refund Request</h5>
                    <p class="text-[11px] text-slate-500 mb-0" id="refundDeclineSub"></p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body space-y-3 text-xs">
                <div class="rounded-xl border border-amber-200 bg-amber-50/80 p-2.5 text-[11.5px] text-amber-900">
                    Declining a request records the decision in the audit log without erasing any verified refundable obligation. Declined requests can be reopened for reconsideration.
                </div>

                <div>
                    <span class="block font-semibold text-slate-700 mb-1.5">Common legitimate reasons (click to fill):</span>
                    <div class="flex flex-wrap gap-1.5" id="refundDeclinePresets">
                        @foreach([
                            'Duplicate refund request already submitted for this reservation.',
                            'Invalid or incomplete payout account details provided.',
                            'No verified refundable payment found for this reservation.',
                            'Ineligible for refund under the disclosed cancellation policy.',
                        ] as $presetReason)
                            <button type="button"
                                    class="px-2.5 py-1 rounded-full border border-slate-200 bg-slate-50 hover:bg-slate-100 text-[11px] font-medium text-slate-700"
                                    data-decline-preset="{{ $presetReason }}">
                                {{ \Illuminate\Support\Str::limit($presetReason, 42) }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <div>
                    <label for="refundDeclineReason" class="block font-semibold text-slate-700 mb-1">
                        Reason for declining <span class="req-star">*</span>
                    </label>
                    <textarea name="admin_notes" id="refundDeclineReason" rows="3" required minlength="3" maxlength="500"
                              placeholder="Explain clearly why this refund request is declined..."
                              class="form-control-clean text-xs w-full"></textarea>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn-secondary-clean text-xs" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn-secondary-clean text-xs" id="refundDeclineSubmitBtn" style="color:#be123c;border-color:#fecdd3;">
                    Confirm Decline
                </button>
            </div>
        </form>
    </div>
</div>

{{-- 3. Record Refund Completion Modal --}}
<div class="modal fade text-start" id="refundCompleteModal" tabindex="-1" aria-labelledby="refundCompleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" id="refundCompleteForm" action="" enctype="multipart/form-data" class="modal-content rounded-4 border-0 shadow" data-loading data-auto-validate="off">
            @csrf
            <div class="modal-header border-bottom">
                <div>
                    <h5 class="modal-title text-sm font-bold text-slate-900" id="refundCompleteTitle">Record Refund Completion</h5>
                    <p class="text-[11px] text-slate-500 mb-0" id="refundCompleteSub"></p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body space-y-3 text-xs">
                <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-3 text-emerald-950" id="refundCompleteSummary"></div>
                <div>
                    <label for="refundCompleteRef" class="block font-semibold text-slate-700 mb-1">
                        <span id="refundCompleteRefLabel">Transaction Reference Number</span> <span class="req-star">*</span>
                    </label>
                    <input type="text" name="payout_reference" id="refundCompleteRef" required minlength="2" maxlength="120"
                           placeholder="Enter payout transaction reference number"
                           class="form-control-clean text-xs w-full" autocomplete="off">
                    <span class="block text-[11px] text-slate-500 mt-1" id="refundCompleteRefHelper">
                        Record this only after the refund disbursement has been sent and verified.
                    </span>
                </div>
                <div>
                    <label for="refundCompleteProof" class="block font-semibold text-slate-700 mb-1">
                        Transfer Receipt Screenshot (optional)
                    </label>
                    <input type="file" name="payout_proof_image" id="refundCompleteProof"
                           accept="image/jpeg,image/png,image/webp" class="form-control-clean text-xs w-full">
                </div>
                <div>
                    <label for="refundCompleteNotes" class="block font-semibold text-slate-700 mb-1">
                        Disbursement Notes (optional)
                    </label>
                    <input type="text" name="admin_notes" id="refundCompleteNotes" maxlength="500"
                           placeholder="Optional note for guest or accounting audit"
                           class="form-control-clean text-xs w-full">
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn-secondary-clean text-xs" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn-ocean text-xs" id="refundCompleteSubmitBtn">Record Refund Completion</button>
            </div>
        </form>
    </div>
</div>

{{-- 4. Reopen Declined / Failed Refund Modal --}}
<div class="modal fade text-start" id="refundReopenModal" tabindex="-1" aria-labelledby="refundReopenTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" id="refundReopenForm" action="" class="modal-content rounded-4 border-0 shadow" data-loading data-auto-validate="off">
            @csrf
            <div class="modal-header border-bottom">
                <div>
                    <h5 class="modal-title text-sm font-bold text-sky-900" id="refundReopenTitle">Reopen Refund Request for Review</h5>
                    <p class="text-[11px] text-slate-500 mb-0" id="refundReopenSub"></p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body space-y-3 text-xs">
                <div class="rounded-xl border border-sky-200 bg-sky-50/70 p-2.5 text-[11.5px] text-sky-900">
                    Reopening returns this refund request to <strong>Pending Review</strong> while preserving the previous decision in the audit log. If the reservation was already cancelled, it remains cancelled.
                </div>
                <div>
                    <label for="refundReopenReason" class="block font-semibold text-slate-700 mb-1">
                        Reason for reopening <span class="req-star">*</span>
                    </label>
                    <textarea name="admin_notes" id="refundReopenReason" rows="3" required minlength="3" maxlength="500"
                              placeholder="Explain why this refund request is being reopened (e.g., corrected bank/GCash details verified)..."
                              class="form-control-clean text-xs w-full"></textarea>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn-secondary-clean text-xs" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn-ocean text-xs" id="refundReopenSubmitBtn">Reopen for Review</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
(function () {
    'use strict';

    const rev = window.AdminRev;
    if (!rev) return;

    const approveModal = document.getElementById('refundApproveModal');
    const approveForm = document.getElementById('refundApproveForm');
    const approvePesoInput = document.getElementById('refundApprovePesoInput');
    const approveCentavosInput = document.getElementById('refundApproveCentavosInput');
    const approveFmWrap = document.getElementById('refundApproveFmWrap');
    const approveFmCheck = document.getElementById('refundApproveFmCheck');
    const approveNotes = document.getElementById('refundApproveNotes');
    const approveNotesReq = document.getElementById('refundApproveNotesReq');

    const declineModal = document.getElementById('refundDeclineModal');
    const declineForm = document.getElementById('refundDeclineForm');
    const declineReason = document.getElementById('refundDeclineReason');

    const completeModal = document.getElementById('refundCompleteModal');
    const completeForm = document.getElementById('refundCompleteForm');
    const completeRef = document.getElementById('refundCompleteRef');
    const completeRefHelper = document.getElementById('refundCompleteRefHelper');
    const completeProof = document.getElementById('refundCompleteProof');
    const completeNotes = document.getElementById('refundCompleteNotes');

    const reopenModal = document.getElementById('refundReopenModal');
    const reopenForm = document.getElementById('refundReopenForm');
    const reopenReason = document.getElementById('refundReopenReason');

    // Move all shared refund modals directly under <body> once ready so table
    // wrappers or live-search DOM swaps never interfere with modal stacking or focus.
    [approveModal, declineModal, completeModal, reopenModal].forEach(function (el) {
        if (el) rev.portalModalToBody(el);
    });

    let activePayload = null;

    function syncApproveAmountLimits() {
        if (!activePayload || !approvePesoInput) return;
        const isFm = Boolean(approveFmCheck && approveFmCheck.checked && !approveFmWrap.hidden);
        const maxCentavos = isFm ? activePayload.paid_centavos : activePayload.eligible_centavos;
        const maxPesos = (maxCentavos / 100).toFixed(2);
        approvePesoInput.max = maxPesos;
        if (isFm) {
            approvePesoInput.value = maxPesos;
        }
        const hint = document.getElementById('refundApproveMaxHint');
        if (hint) {
            hint.textContent = 'Maximum eligible amount: ' + rev.formatCentavos(maxCentavos);
        }
        if (approveNotes) {
            approveNotes.required = isFm;
        }
        if (approveNotesReq) {
            approveNotesReq.innerHTML = isFm ? '<span class="req-star">*</span> (required for override)' : '(optional)';
        }
        validateApproveAmount();
    }

    function validateApproveAmount() {
        if (!activePayload || !approvePesoInput) return true;
        const isFm = Boolean(approveFmCheck && approveFmCheck.checked && !approveFmWrap.hidden);
        const maxCentavos = isFm ? activePayload.paid_centavos : activePayload.eligible_centavos;
        const raw = Number(approvePesoInput.value);
        const cents = Math.round(raw * 100);
        if (!Number.isFinite(raw) || cents <= 0) {
            rev.setFieldError(approvePesoInput, 'Enter an approved refund amount greater than ₱0.00.');
            return false;
        }
        if (cents > maxCentavos) {
            rev.setFieldError(approvePesoInput, 'Approved amount cannot exceed ' + rev.formatCentavos(maxCentavos) + '.');
            return false;
        }
        rev.setFieldError(approvePesoInput, '');
        if (approveCentavosInput) approveCentavosInput.value = String(cents);
        return true;
    }

    function validateRequiredTextarea(textarea, message) {
        if (!textarea) return true;
        const val = String(textarea.value || '').trim();
        if (val.length < 3) {
            rev.setFieldError(textarea, message);
            return false;
        }
        rev.setFieldError(textarea, '');
        return true;
    }

    function validateCompleteReference() {
        if (!completeRef) return true;
        const raw = String(completeRef.value || '').trim();
        const isGcash = activePayload && String(activePayload.method_code || '').includes('gcash');
        if (isGcash) {
            if (!/^[0-9]{13}$/.test(raw)) {
                rev.setFieldError(completeRef, 'Please enter exactly 13 digits.');
                return false;
            }
        } else if (raw.length < 2) {
            rev.setFieldError(completeRef, 'Enter the transaction reference number for this payout.');
            return false;
        }
        rev.setFieldError(completeRef, '');
        return true;
    }

    // Immediate error clearing on input
    approvePesoInput?.addEventListener('input', validateApproveAmount);
    approveFmCheck?.addEventListener('change', syncApproveAmountLimits);
    approveNotes?.addEventListener('input', function () {
        if (approveNotes.required && approveNotes.value.trim().length < 3) {
            rev.setFieldError(approveNotes, 'Enter a reason for the Force Majeure override.');
        } else {
            rev.setFieldError(approveNotes, '');
        }
    });
    declineReason?.addEventListener('input', function () {
        validateRequiredTextarea(declineReason, 'Please enter a valid reason (at least 3 characters) before declining.');
    });
    completeRef?.addEventListener('input', validateCompleteReference);
    reopenReason?.addEventListener('input', function () {
        validateRequiredTextarea(reopenReason, 'Please enter a reason (at least 3 characters) for reopening.');
    });

    // Preset decline reason chips
    document.getElementById('refundDeclinePresets')?.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-decline-preset]');
        if (!btn || !declineReason) return;
        declineReason.value = btn.getAttribute('data-decline-preset') || '';
        rev.setFieldError(declineReason, '');
        declineReason.focus();
    });

    // Form submit guards (prevent invalid submissions & double submit)
    approveForm?.addEventListener('submit', function (e) {
        const okAmt = validateApproveAmount();
        const isFm = Boolean(approveFmCheck && approveFmCheck.checked && !approveFmWrap.hidden);
        let okNotes = true;
        if (isFm && String(approveNotes?.value || '').trim().length < 3) {
            rev.setFieldError(approveNotes, 'Enter a reason for the Force Majeure override.');
            okNotes = false;
        }
        if (!okAmt || !okNotes) {
            e.preventDefault();
            e.stopImmediatePropagation();
            (!okAmt ? approvePesoInput : approveNotes)?.focus();
        }
    });

    declineForm?.addEventListener('submit', function (e) {
        if (!validateRequiredTextarea(declineReason, 'Please enter a valid reason (at least 3 characters) before declining.')) {
            e.preventDefault();
            e.stopImmediatePropagation();
            declineReason?.focus();
        }
    });

    completeForm?.addEventListener('submit', function (e) {
        if (!validateCompleteReference()) {
            e.preventDefault();
            e.stopImmediatePropagation();
            completeRef?.focus();
        }
    });

    reopenForm?.addEventListener('submit', function (e) {
        if (!validateRequiredTextarea(reopenReason, 'Please enter a reason (at least 3 characters) for reopening.')) {
            e.preventDefault();
            e.stopImmediatePropagation();
            reopenReason?.focus();
        }
    });

    // Reset button states when modals close
    [approveModal, declineModal, completeModal, reopenModal].forEach(function (modalEl) {
        modalEl?.addEventListener('hidden.bs.modal', function () {
            modalEl.querySelectorAll('button[type="submit"]').forEach(function (b) {
                b.disabled = false;
                b.removeAttribute('aria-busy');
                b.querySelector('.spinner-border')?.remove();
            });
            modalEl.querySelectorAll('input, textarea').forEach(function (inp) {
                rev.setFieldError(inp, '');
            });
        });
    });

    // Delegated click handler (works seamlessly even after live search swaps table HTML)
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-refund-action]');
        if (!btn) return;
        let payload = null;
        try {
            payload = JSON.parse(btn.getAttribute('data-refund-payload') || '{}');
        } catch (_) {
            return;
        }
        if (!payload || !payload.id) return;
        activePayload = payload;
        const action = btn.getAttribute('data-refund-action');

        if (action === 'approve' && approveModal && approveForm) {
            approveForm.action = payload.approve_url;
            document.getElementById('refundApproveTitle').textContent = 'Approve Refund #' + payload.id;
            document.getElementById('refundApproveSub').textContent = payload.booking_ref + ' · ' + payload.guest_name;
            document.getElementById('refundApprovePaid').textContent = rev.formatCentavos(payload.paid_centavos);
            document.getElementById('refundApproveEligible').textContent = rev.formatCentavos(payload.eligible_centavos);
            if (approveFmWrap) approveFmWrap.hidden = !payload.can_force_majeure;
            if (approveFmCheck) approveFmCheck.checked = false;
            const fmHint = document.getElementById('refundApproveFmHint');
            if (fmHint) {
                fmHint.textContent = 'Overrides the ' + payload.policy_percent + '% tier and approves full 100% (' + rev.formatCentavos(payload.paid_centavos) + ').';
            }
            if (approvePesoInput) {
                approvePesoInput.value = (payload.eligible_centavos / 100).toFixed(2);
            }
            if (approveNotes) approveNotes.value = '';
            syncApproveAmountLimits();
            rev.openModalSafely(approveModal, '#refundApprovePesoInput');
        } else if (action === 'decline' && declineModal && declineForm) {
            declineForm.action = payload.decline_url;
            document.getElementById('refundDeclineTitle').textContent = 'Decline Refund Request #' + payload.id;
            document.getElementById('refundDeclineSub').textContent = payload.booking_ref + ' · ' + payload.guest_name + ' · Eligible ' + rev.formatCentavos(payload.eligible_centavos);
            if (declineReason) {
                declineReason.value = '';
                declineReason.disabled = false;
                declineReason.readOnly = false;
                rev.setFieldError(declineReason, '');
            }
            rev.openModalSafely(declineModal, '#refundDeclineReason');
        } else if (action === 'complete' && completeModal && completeForm) {
            const disburseCentavos = payload.approved_centavos !== null ? payload.approved_centavos : payload.eligible_centavos;
            completeForm.action = payload.complete_url;
            document.getElementById('refundCompleteTitle').textContent = 'Record Refund Completion — ' + rev.formatCentavos(disburseCentavos);
            document.getElementById('refundCompleteSub').textContent = 'Refund #' + payload.id + ' · ' + payload.booking_ref + ' · ' + payload.guest_name;
            const summary = document.getElementById('refundCompleteSummary');
            if (summary) {
                const recip = (payload.recipient_name || payload.recipient_account)
                    ? (' to <strong>' + rev.esc(payload.recipient_name) + '</strong>' + (payload.recipient_account ? ' (' + rev.esc(payload.recipient_account) + ')' : ''))
                    : '';
                summary.innerHTML = 'Confirm verified disbursement of <strong>' + rev.esc(rev.formatCentavos(disburseCentavos))
                    + '</strong> via <strong>' + rev.esc(payload.method_label) + '</strong>' + recip + '.';
            }
            if (completeRef) {
                const isGcash = String(payload.method_code || '').includes('gcash');
                completeRef.value = '';
                completeRef.readOnly = false;
                completeRef.disabled = false;
                if (isGcash) {
                    completeRef.setAttribute('inputmode', 'numeric');
                    completeRef.setAttribute('maxlength', '13');
                    completeRef.placeholder = '13-digit GCash reference number';
                    if (completeRefHelper) completeRefHelper.textContent = 'Enter the 13-digit reference number shown on your payment receipt.';
                } else {
                    completeRef.removeAttribute('inputmode');
                    completeRef.setAttribute('maxlength', '120');
                    completeRef.placeholder = 'e.g., Bank / GoTyme / Cash payout reference';
                    if (completeRefHelper) completeRefHelper.textContent = 'Record this only after the refund disbursement has been sent and verified.';
                }
                rev.setFieldError(completeRef, '');
            }
            if (completeProof) completeProof.value = '';
            if (completeNotes) completeNotes.value = '';
            rev.openModalSafely(completeModal, '#refundCompleteRef');
        } else if (action === 'reopen' && reopenModal && reopenForm) {
            reopenForm.action = payload.reopen_url;
            document.getElementById('refundReopenTitle').textContent = 'Reopen Refund Request #' + payload.id;
            document.getElementById('refundReopenSub').textContent = payload.booking_ref + ' · ' + payload.guest_name + ' · Eligible ' + rev.formatCentavos(payload.eligible_centavos);
            if (reopenReason) {
                reopenReason.value = '';
                reopenReason.readOnly = false;
                reopenReason.disabled = false;
                rev.setFieldError(reopenReason, '');
            }
            rev.openModalSafely(reopenModal, '#refundReopenReason');
        }
    });
})();
</script>
@endpush
@endsection
