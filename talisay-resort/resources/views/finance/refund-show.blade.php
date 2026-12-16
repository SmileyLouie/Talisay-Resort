@extends('layouts.app')

@section('title', 'Refund '.$refund->reference_no.' - Talisay Smart Tourism')

@section('content')
@php
    $canApprove = auth()->user()->isAdmin() || auth()->user()->hasPermission('finance', 'approve_refunds') || auth()->user()->hasPermission('payments', 'refund');
    $rfStatus = strtolower((string) ($refund->status ?? 'pending'));
    $rfEligible = (float) ($refund->refund_amount > 0 ? $refund->refund_amount : ($refund->requested_amount ?? 0));
    $rfApproved = $refund->approved_amount !== null ? (float) $refund->approved_amount : (in_array($rfStatus, ['approved', 'processing', 'refunded', 'completed'], true) ? $rfEligible : null);
    $rfRefunded = in_array($rfStatus, ['refunded', 'completed'], true) ? ($rfApproved ?? $rfEligible) : 0.0;
    $rfOutstanding = max(0.0, round(($rfApproved ?? $rfEligible) - $rfRefunded, 2));
    $rfIsPending = in_array($rfStatus, ['pending', 'pending_review', 'additional_information_required'], true);
    $rfIsApproved = in_array($rfStatus, ['approved', 'processing'], true);
    $rfIsDeclined = in_array($rfStatus, ['rejected', 'declined', 'failed'], true);
@endphp

<a href="{{ route('refunds.index') }}" class="pay-back"><i class="bi bi-arrow-left"></i> {{ __('Refunds') }}</a>

<div class="res-head">
    <div>
        <h1>{{ $refund->reference_no }}</h1>
        <p>{{ $refund->statusLabel() }} · {{ $refund->customer_name }}</p>
    </div>
</div>

<div class="rpt-grid">
    <section class="rpt-panel">
        <div class="rpt-panel-head"><h2>{{ __('Refund details') }}</h2></div>
        <table class="table-clean">
            <tbody>
                <tr><td>{{ __('Booking ID') }}</td><td>{{ $refund->booking?->reference_no }}</td></tr>
                <tr><td>{{ __('Customer') }}</td><td>{{ $refund->customer_name }}</td></tr>
                <tr><td>{{ __('Original transaction') }}</td><td>{{ $refund->original_transaction_id ?: '—' }}</td></tr>
                <tr><td>{{ __('Original method') }}</td><td>{{ $refund->original_payment_method }}</td></tr>
                <tr><td>{{ __('Original amount paid') }}</td><td>₱{{ number_format((float) ($refund->original_amount_paid ?: $refund->paid_amount), 2) }}</td></tr>
                <tr><td>{{ __('Requested refund amount') }}</td><td>₱{{ number_format((float) ($refund->requested_amount ?: $rfEligible), 2) }}</td></tr>
                <tr><td>{{ __('Eligible refund amount') }}</td><td><strong>₱{{ number_format($rfEligible, 2) }}</strong></td></tr>
                <tr><td>{{ __('Approved refund amount') }}</td><td>{{ $rfApproved !== null ? '₱'.number_format($rfApproved, 2) : __('Pending') }}</td></tr>
                <tr><td>{{ __('Amount refunded') }}</td><td>₱{{ number_format($rfRefunded, 2) }}</td></tr>
                <tr><td>{{ __('Outstanding refund due') }}</td><td><strong class="{{ $rfOutstanding > 0 ? 'text-amber-700' : 'text-emerald-700' }}">₱{{ number_format($rfOutstanding, 2) }}</strong></td></tr>
                <tr><td>{{ __('Reason') }}</td><td>{{ $refund->reason ?: '—' }}</td></tr>
                <tr><td>{{ __('Request date') }}</td><td>{{ optional($refund->requested_at)->toDateTimeString() }}</td></tr>
                <tr><td>{{ __('Approval date') }}</td><td>{{ optional($refund->approved_at)->toDateTimeString() ?: '—' }}</td></tr>
                <tr><td>{{ __('Processed by') }}</td><td>{{ $refund->processor?->name ?: '—' }}</td></tr>
                <tr><td>{{ __('Status') }}</td><td>{{ $refund->statusLabel() }}</td></tr>
                <tr><td>{{ __('Admin notes') }}</td><td>{{ $refund->admin_notes ?: '—' }}</td></tr>
            </tbody>
        </table>
        @if($refund->payment)
            <p style="margin-top:1rem;"><a href="{{ route('payments.show', $refund->payment) }}" class="pay-link">{{ __('Open original payment') }}</a></p>
        @endif
    </section>

    @if($canApprove && $rfIsPending)
    <section class="rpt-panel">
        <div class="rpt-panel-head"><h2>{{ __('Review Refund Request') }}</h2></div>
        <form method="POST" action="{{ route('refunds.approve', $refund) }}" class="stack-form js-refund-approve-form" style="margin-bottom:1rem;" data-max-cents="{{ (int) round($rfEligible * 100) }}" data-loading>
            @csrf
            <input type="hidden" name="approved_amount_centavos" value="{{ (int) round($rfEligible * 100) }}">
            <label>{{ __('Approved refund amount (₱)') }}
                <input type="number" step="0.01" min="0.01" max="{{ number_format($rfEligible, 2, '.', '') }}" class="form-control-clean js-refund-approved-pesos" value="{{ old('approved_amount', number_format($rfEligible, 2, '.', '')) }}" required>
            </label>
            <label>{{ __('Approval notes (optional)') }}
                <textarea name="admin_notes" class="form-control-clean" rows="2" maxlength="500">{{ old('admin_notes') }}</textarea>
            </label>
            <button type="submit" class="btn-ocean">{{ __('Approve') }}</button>
        </form>
        <form method="POST" action="{{ route('refunds.reject', $refund) }}" class="stack-form" data-loading onsubmit="return confirm(@js(__('Decline this refund request?')))">
            @csrf
            <label>{{ __('Reason for declining') }} <span class="req-star">*</span>
                <textarea name="admin_notes" class="form-control-clean" rows="2" required minlength="3" maxlength="500" placeholder="{{ __('Enter a clear reason for declining this request...') }}"></textarea>
            </label>
            <button type="submit" class="btn-secondary-clean" style="color:#be123c;border-color:#fecdd3;">{{ __('Decline Refund Request') }}</button>
        </form>
    </section>
    @endif

    @if($canApprove && $rfIsApproved)
    <section class="rpt-panel">
        <div class="rpt-panel-head"><h2>{{ __('Record Refund Completion') }}</h2></div>
        <form method="POST" action="{{ route('refunds.mark-refunded', $refund) }}" enctype="multipart/form-data" class="stack-form" data-loading onsubmit="return confirm(@js(__('Record this refund disbursement as completed?')))">
            @csrf
            <label>{{ __('Transaction Reference Number') }} <span class="req-star">*</span>
                <input type="text" name="payout_reference" class="form-control-clean" minlength="2" maxlength="120" required placeholder="{{ __('Enter payout transaction reference number') }}">
            </label>
            <label>{{ __('Payout proof receipt (optional)') }}
                <input type="file" name="payout_proof_image" accept="image/jpeg,image/png,image/webp" class="form-control-clean">
            </label>
            <label>{{ __('Disbursement note (optional)') }}
                <textarea name="admin_notes" class="form-control-clean" rows="2" maxlength="500"></textarea>
            </label>
            <button type="submit" class="btn-ocean">{{ __('Record Refund Completion') }}</button>
        </form>
    </section>
    @endif

    @if($canApprove && $rfIsDeclined)
    <section class="rpt-panel">
        <div class="rpt-panel-head"><h2>{{ __('Reopen Declined Refund') }}</h2></div>
        <p class="text-xs text-slate-600 mb-3">{{ __('Reopening returns this refund request to Pending Review while keeping the original decision in the audit log. Any cancelled reservation remains cancelled.') }}</p>
        <form method="POST" action="{{ route('refunds.reopen', $refund) }}" class="stack-form" data-loading>
            @csrf
            <label>{{ __('Reason for reopening') }} <span class="req-star">*</span>
                <textarea name="admin_notes" class="form-control-clean" rows="2" required minlength="3" maxlength="500" placeholder="{{ __('Explain why this refund is being reconsidered...') }}"></textarea>
            </label>
            <button type="submit" class="btn-ocean">{{ __('Reopen for Review') }}</button>
        </form>
    </section>
    @endif
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('form.js-refund-approve-form').forEach(function (form) {
        const pesoInput = form.querySelector('.js-refund-approved-pesos');
        const centsInput = form.querySelector('input[name="approved_amount_centavos"]');
        const maxCents = Math.max(0, parseInt(form.dataset.maxCents || '0', 10) || 0);
        if (!pesoInput || !centsInput) return;

        const sync = function () {
            const cents = window.AdminRev && typeof window.AdminRev.parsePesosToCentavos === 'function'
                ? window.AdminRev.parsePesosToCentavos(pesoInput.value)
                : Math.round((parseFloat(pesoInput.value) || 0) * 100);
            if (!Number.isInteger(cents) || cents <= 0) {
                centsInput.value = '';
                window.AdminRev?.setFieldError(pesoInput, 'Enter a valid approved amount greater than ₱0.00.');
                return false;
            }
            if (maxCents > 0 && cents > maxCents) {
                centsInput.value = '';
                window.AdminRev?.setFieldError(pesoInput, 'Approved amount cannot exceed eligible refund (' + (window.AdminRev ? window.AdminRev.formatCentavos(maxCents) : ('₱' + (maxCents / 100).toFixed(2))) + ').');
                return false;
            }
            centsInput.value = String(cents);
            window.AdminRev?.setFieldError(pesoInput, '');
            return true;
        };

        pesoInput.addEventListener('input', sync);
        form.addEventListener('submit', function (e) {
            if (!sync()) {
                e.preventDefault();
                e.stopImmediatePropagation();
                pesoInput.focus();
            }
        }, true);
        sync();
    });
});
</script>
@endpush

<style>
.stack-form { display:grid; gap:.75rem; }
.stack-form label { display:grid; gap:.35rem; font-size:.85rem; color:#475569; }
</style>
@endsection
