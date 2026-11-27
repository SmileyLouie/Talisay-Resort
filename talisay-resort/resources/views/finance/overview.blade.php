@extends('layouts.app')

@section('title', 'Financial Overview - Talisay Smart Tourism')

@section('content')
<div class="res-head">
    <div>
        <h1>{{ __('Financial Overview') }}</h1>
        <p>{{ __('Collected payments, outstanding balances, taxes, refunds, and cash position.') }}</p>
    </div>
    <div class="res-head-actions">
        <a href="{{ route('finance.reports') }}" class="btn-secondary-clean"><i class="bi bi-file-earmark-bar-graph"></i> {{ __('Reports') }}</a>
        <a href="{{ route('finance.cash-flow') }}" class="btn-ocean"><i class="bi bi-arrow-left-right"></i> {{ __('Cash flow') }}</a>
    </div>
</div>

@include('finance.partials.period-filter', ['period' => $period, 'from' => $from, 'to' => $to])

<div class="unit-stats pay-stats">
    <div>
        <span>{{ __('Collected payments') }}</span>
        <strong class="is-good">₱{{ number_format($collected, 2) }}</strong>
        <em>{{ __('Verified money received') }}</em>
    </div>
    <div>
        <span>{{ __('Confirmed booking value') }}</span>
        <strong>₱{{ number_format($bookingValue, 2) }}</strong>
        <em>{{ __('Not the same as cash collected') }}</em>
    </div>
    <div>
        <span>{{ __('Outstanding balances') }}</span>
        <strong class="{{ $outstanding > 0 ? 'is-warn' : '' }}">₱{{ number_format($outstanding, 2) }}</strong>
        <em>{{ __('Still owed by guests') }}</em>
    </div>
    <div>
        <span>{{ __('VAT / tax on bookings') }}</span>
        <strong>₱{{ number_format($taxCollected, 2) }}</strong>
        <em>{{ __('From booking tax snapshots') }}</em>
    </div>
    <div>
        <span>{{ __('Refunds completed') }}</span>
        <strong class="{{ $refunds > 0 ? 'is-bad' : '' }}">₱{{ number_format($refunds, 2) }}</strong>
        <em>
            @if($pendingRefunds)
                <a href="{{ route('finance.refunds', ['status' => 'pending_review']) }}" class="pay-link">{{ $pendingRefunds }} pending</a>
            @else
                {{ __('No pending requests') }}
            @endif
        </em>
    </div>
    <div>
        <span>{{ __('Expenses paid') }}</span>
        <strong>₱{{ number_format($expenses, 2) }}</strong>
        <em>{{ __('Operating outflows') }}</em>
    </div>
</div>

<div class="rpt-grid" style="margin-top:1.25rem;">
    <section class="rpt-panel">
        <div class="rpt-panel-head">
            <h2>{{ __('Cash position') }}</h2>
            <span class="rpt-chip">{{ __('Ledger') }}</span>
        </div>
        <table class="table-clean">
            <tbody>
                <tr><td>{{ __('Opening balance') }}</td><td class="text-end">₱{{ number_format($flow['opening'], 2) }}</td></tr>
                <tr><td>{{ __('Booking payments received') }}</td><td class="text-end is-good">+₱{{ number_format($flow['booking_payments'], 2) }}</td></tr>
                <tr><td>{{ __('Other income') }}</td><td class="text-end is-good">+₱{{ number_format($flow['other_income'], 2) }}</td></tr>
                <tr><td>{{ __('Operating expenses') }}</td><td class="text-end">-₱{{ number_format($flow['expenses'], 2) }}</td></tr>
                <tr><td>{{ __('Refunds paid') }}</td><td class="text-end">-₱{{ number_format($flow['refunds'], 2) }}</td></tr>
                <tr><th>{{ __('Closing balance') }}</th><th class="text-end">₱{{ number_format($flow['closing'], 2) }}</th></tr>
            </tbody>
        </table>
    </section>

    <section class="rpt-panel rpt-panel-wide">
        <div class="rpt-panel-head">
            <h2>{{ __('Recent verified payments') }}</h2>
            <a href="{{ route('payments.index') }}" class="rpt-chip">{{ __('All payments') }}</a>
        </div>
        @if($recentPayments->isEmpty())
            <div class="rpt-empty"><p>{{ __('No verified payments yet.') }}</p></div>
        @else
            <div class="table-responsive">
                <table class="table-clean">
                    <thead>
                        <tr>
                            <th>{{ __('Booking') }}</th>
                            <th>{{ __('Guest') }}</th>
                            <th>{{ __('Method') }}</th>
                            <th class="text-end">{{ __('Collected') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentPayments as $payment)
                            <tr>
                                <td>{{ $payment->booking?->reference_no ?? '—' }}</td>
                                <td>{{ $payment->booking?->guest_name ?? '—' }}</td>
                                <td>{{ $payment->gateway }}</td>
                                <td class="text-end">₱{{ number_format($payment->amountCollected(), 2) }}</td>
                                <td><a href="{{ route('payments.show', $payment) }}" class="pay-link">{{ __('Open') }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
@endsection
