@extends('layouts.app')

@section('title', 'Refund '.$refund->reference_no.' - Talisay Smart Tourism')

@section('content')
@php
    $canApprove = auth()->user()->isAdmin() || auth()->user()->hasPermission('finance', 'approve_refunds') || auth()->user()->hasPermission('payments', 'refund');
@endphp

<a href="{{ route('finance.overview', ['tab' => 'refunds']) }}" class="pay-back"><i class="bi bi-arrow-left"></i> {{ __('Refunds') }}</a>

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
                <tr><td>{{ __('Original amount paid') }}</td><td>₱{{ number_format((float) $refund->original_amount_paid, 2) }}</td></tr>
                <tr><td>{{ __('Requested amount') }}</td><td>₱{{ number_format((float) $refund->requested_amount, 2) }}</td></tr>
                <tr><td>{{ __('Approved amount') }}</td><td>{{ $refund->approved_amount !== null ? '₱'.number_format((float) $refund->approved_amount, 2) : '—' }}</td></tr>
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

    @if($canApprove && $refund->status === \App\Models\RefundRequest::STATUS_PENDING_REVIEW)
    <section class="rpt-panel">
        <div class="rpt-panel-head"><h2>{{ __('Review') }}</h2></div>
        <form method="POST" action="{{ route('finance.refunds.approve', $refund) }}" class="stack-form" style="margin-bottom:1rem;">
            @csrf
            <label>{{ __('Approved amount') }}
                <input type="number" step="0.01" min="0.01" name="approved_amount" class="form-control-clean" value="{{ old('approved_amount', $refund->requested_amount) }}" required>
            </label>
            <label>{{ __('Notes') }}
                <textarea name="admin_notes" class="form-control-clean" rows="2">{{ old('admin_notes') }}</textarea>
            </label>
            <button type="submit" class="btn-ocean">{{ __('Approve') }}</button>
        </form>
        <form method="POST" action="{{ route('finance.refunds.reject', $refund) }}" class="stack-form" onsubmit="return confirm(@js(__('Reject this refund request?')))">
            @csrf
            <label>{{ __('Rejection notes') }}
                <textarea name="admin_notes" class="form-control-clean" rows="2"></textarea>
            </label>
            <button type="submit" class="btn-secondary-clean">{{ __('Reject') }}</button>
        </form>
    </section>
    @endif

    @if($canApprove && in_array($refund->status, [\App\Models\RefundRequest::STATUS_APPROVED, \App\Models\RefundRequest::STATUS_PROCESSING], true))
    <section class="rpt-panel">
        <div class="rpt-panel-head"><h2>{{ __('Process refund') }}</h2></div>
        <form method="POST" action="{{ route('finance.refunds.complete', $refund) }}" class="stack-form" onsubmit="return confirm(@js(__('Record this refund as paid to the guest?')))">
            @csrf
            <label>{{ __('Payout reference') }}
                <input type="text" name="refund_reference" class="form-control-clean" maxlength="100">
            </label>
            <label>{{ __('Note') }}
                <textarea name="refund_note" class="form-control-clean" rows="2"></textarea>
            </label>
            <button type="submit" class="btn-ocean">{{ __('Mark completed') }}</button>
        </form>
    </section>
    @endif
</div>

<style>
.stack-form { display:grid; gap:.75rem; }
.stack-form label { display:grid; gap:.35rem; font-size:.85rem; color:#475569; }
</style>
@endsection
