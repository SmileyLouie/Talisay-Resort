@extends('layouts.app')

@section('title', 'Refund Management - Talisay Smart Tourism')

@section('content')
@php
    $canRequest = auth()->user()->isAdmin() || auth()->user()->hasPermission('finance', 'request_refund') || auth()->user()->hasPermission('payments', 'refund');
    $canApprove = auth()->user()->isAdmin() || auth()->user()->hasPermission('finance', 'approve_refunds') || auth()->user()->hasPermission('payments', 'refund');
@endphp

<div class="res-head">
    <div>
        <h1>{{ __('Refund Management') }}</h1>
        <p>{{ __('Only verified collected payments can be refunded. Unpaid Cash on Arrival bookings are not refundable.') }}</p>
    </div>
</div>

@include('finance.partials.period-filter', ['period' => $period, 'from' => $from, 'to' => $to])

<div class="unit-stats pay-stats">
    <div><span>{{ __('Total requests') }}</span><strong>{{ $stats['total'] }}</strong></div>
    <div><span>{{ __('Pending Review') }}</span><strong class="{{ $stats['pending'] ? 'is-warn' : '' }}">{{ $stats['pending'] }}</strong></div>
    <div><span>{{ __('Approved') }}</span><strong>{{ $stats['approved'] }}</strong></div>
    <div><span>{{ __('Declined') }}</span><strong>{{ $stats['rejected'] }}</strong></div>
    <div><span>{{ __('Completed') }}</span><strong>{{ $stats['completed'] }}</strong></div>
    <div><span>{{ __('Completed Refunds') }}</span><strong>₱{{ number_format($stats['completed_amount'], 2) }}</strong></div>
</div>

<div class="rpt-grid" style="margin-top:1.25rem;">
    @if($canRequest)
    <section class="rpt-panel">
        <div class="rpt-panel-head"><h2>{{ __('Refund Actions') }}</h2></div>
        <p class="text-muted small" style="margin-bottom:.85rem;">
            {{ __('Manage refund approvals, disbursements, declines, and reopenings from the Refunds Queue, or open an eligible verified payment below to issue a direct payment refund.') }}
        </p>
        <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:1rem;">
            <a href="{{ route('refunds.index') }}" class="btn-ocean">{{ __('Open Refunds Queue') }}</a>
            <a href="{{ route('payments.index') }}" class="btn-secondary-clean">{{ __('View Payments') }}</a>
        </div>
        @if($eligiblePayments->isEmpty())
            <p class="text-muted small" style="margin-top:.5rem;">{{ __('No eligible payments right now. Cancelled/declined collections appear here.') }}</p>
        @else
            <div style="display:grid;gap:.5rem;">
                @foreach($eligiblePayments as $payment)
                    <a href="{{ route('payments.show', $payment) }}#refund" class="pay-link" style="display:flex;justify-content:space-between;align-items:center;padding:.55rem .75rem;border:1px solid #e2e8f0;border-radius:8px;background:#f8fafc;">
                        <span>{{ $payment->booking?->reference_no }} ({{ $payment->gateway }})</span>
                        <strong>₱{{ number_format($payment->refundableBalance(), 2) }} refundable</strong>
                    </a>
                @endforeach
            </div>
        @endif
    </section>
    @endif

    <section class="rpt-panel {{ $canRequest ? 'rpt-panel-wide' : '' }}" style="{{ $canRequest ? '' : 'grid-column:1/-1;' }}">
        <div class="rpt-panel-head">
            <h2>{{ __('Refund requests') }}</h2>
            <form method="GET" class="d-flex gap-2 flex-wrap">
                <input type="hidden" name="period" value="{{ $period }}">
                <input type="search" name="q" value="{{ request('q') }}" class="form-control-clean" placeholder="{{ __('Search…') }}">
                <select name="status" class="form-control-clean" onchange="this.form.submit()">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach(\App\Models\RefundRequest::STATUSES as $st)
                        <option value="{{ $st }}" @selected(request('status') === $st)>{{ str_replace('_', ' ', ucfirst($st)) }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        @if($refunds->isEmpty())
            <div class="rpt-empty"><p>{{ __('No refund requests found.') }}</p></div>
        @else
            <div class="table-responsive">
                <table class="table-clean">
                    <thead>
                        <tr>
                            <th>{{ __('Refund ID') }}</th>
                            <th>{{ __('Booking') }}</th>
                            <th>{{ __('Customer') }}</th>
                            <th class="text-end">{{ __('Eligible / Requested') }}</th>
                            <th class="text-end">{{ __('Approved') }}</th>
                            <th class="text-end">{{ __('Refunded') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Requested At') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($refunds as $refund)
                            @php
                                $rfStatus = strtolower((string) ($refund->status ?? 'pending'));
                                $rfEligible = (float) ($refund->refund_amount > 0 ? $refund->refund_amount : ($refund->requested_amount ?? 0));
                                $rfApproved = $refund->approved_amount !== null ? (float) $refund->approved_amount : (in_array($rfStatus, ['approved', 'processing', 'refunded', 'completed'], true) ? $rfEligible : null);
                                $rfCompleted = in_array($rfStatus, ['refunded', 'completed'], true) ? ($rfApproved ?? $rfEligible) : 0.0;
                            @endphp
                            <tr>
                                <td>{{ $refund->reference_no }}</td>
                                <td>{{ $refund->booking?->reference_no }}</td>
                                <td>{{ $refund->customer_name }}</td>
                                <td class="text-end">₱{{ number_format($rfEligible, 2) }}</td>
                                <td class="text-end">{{ $rfApproved !== null ? '₱'.number_format($rfApproved, 2) : 'Pending' }}</td>
                                <td class="text-end">₱{{ number_format($rfCompleted, 2) }}</td>
                                <td>{{ $refund->statusLabel() }}</td>
                                <td>{{ optional($refund->requested_at)->format('m/d/Y · g:i A') }}</td>
                                <td><a href="{{ route('refunds.index', ['status' => 'all', 'search' => $refund->booking?->reference_no ?: $refund->reference_no]) }}" class="pay-link">{{ __('Open in Queue') }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $refunds->links() }}
        @endif
    </section>
</div>

<style>
.stack-form { display:grid; gap:.75rem; }
.stack-form label { display:grid; gap:.35rem; font-size:.85rem; color:#475569; }
</style>
@endsection
