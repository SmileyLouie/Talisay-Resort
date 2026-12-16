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
        <div class="rpt-panel-head"><h2>{{ __('New refund request') }}</h2></div>
        <form method="POST" action="{{ route('finance.refunds.store') }}" class="stack-form">
            @csrf
            <label>{{ __('Payment / booking') }}
                <select name="payment_id" class="form-control-clean" required>
                    <option value="">{{ __('Select eligible payment') }}</option>
                    @foreach($eligiblePayments as $payment)
                        <option value="{{ $payment->id }}">
                            {{ $payment->booking?->reference_no }} — ₱{{ number_format($payment->refundableBalance(), 2) }} refundable ({{ $payment->gateway }})
                        </option>
                    @endforeach
                </select>
            </label>
            @error('payment_id')<div class="text-danger small">{{ $message }}</div>@enderror
            <label>{{ __('Requested amount') }}
                <input type="number" step="0.01" min="0.01" name="requested_amount" class="form-control-clean" value="{{ old('requested_amount') }}" required>
            </label>
            @error('requested_amount')<div class="text-danger small">{{ $message }}</div>@enderror
            <label>{{ __('Reason') }}
                <textarea name="reason" class="form-control-clean" rows="3" required maxlength="1000">{{ old('reason') }}</textarea>
            </label>
            <button type="submit" class="btn-ocean">{{ __('Submit request') }}</button>
        </form>
        @if($eligiblePayments->isEmpty())
            <p class="text-muted small" style="margin-top:.75rem;">{{ __('No eligible payments right now. Cancelled/declined collections appear here.') }}</p>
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
                                <td><a href="{{ route('finance.refunds.show', $refund) }}" class="pay-link">{{ __('Open') }}</a></td>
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
