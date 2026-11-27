@extends('layouts.app')

@section('title', 'Invoices & Receipts - Talisay Smart Tourism')

@section('content')
<div class="res-head">
    <div>
        <h1>{{ __('Invoices & Receipts') }}</h1>
        <p>{{ __('Payment receipts linked to bookings. These are resort billing statements, not BIR official invoices unless separately configured.') }}</p>
    </div>
</div>

@include('finance.partials.period-filter', ['period' => $period, 'from' => $from, 'to' => $to])

<form method="GET" class="rpt-datebar no-print" style="margin-bottom:1rem;">
    <input type="hidden" name="period" value="{{ $period }}">
    <input type="hidden" name="date_from" value="{{ $from }}">
    <input type="hidden" name="date_to" value="{{ $to }}">
    <div class="rpt-datebar-group">
        <label>{{ __('Search') }}</label>
        <input type="search" name="q" value="{{ request('q') }}" class="form-control-clean" placeholder="{{ __('Booking or transaction…') }}">
    </div>
    <button type="submit" class="btn-ocean">{{ __('Search') }}</button>
</form>

<section class="rpt-panel">
    @if($payments->isEmpty())
        <div class="rpt-empty"><p>{{ __('No receipts found.') }}</p></div>
    @else
        <div class="table-responsive">
            <table class="table-clean">
                <thead>
                    <tr>
                        <th>{{ __('Booking') }}</th>
                        <th>{{ __('Guest') }}</th>
                        <th>{{ __('Method') }}</th>
                        <th class="text-end">{{ __('Amount paid') }}</th>
                        <th class="text-end">{{ __('Balance') }}</th>
                        <th>{{ __('Paid at') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($payments as $payment)
                        <tr>
                            <td>{{ $payment->booking?->reference_no }}</td>
                            <td>{{ $payment->booking?->guest_name }}</td>
                            <td>{{ $payment->gateway }}</td>
                            <td class="text-end">₱{{ number_format($payment->amountCollected(), 2) }}</td>
                            <td class="text-end">₱{{ number_format((float) ($payment->booking?->balanceDue() ?? 0), 2) }}</td>
                            <td>{{ optional($payment->paid_at ?? $payment->created_at)->format('M/j/y · g:i A') }}</td>
                            <td>
                                <a href="{{ route('payments.show', $payment) }}" class="pay-link">{{ __('Receipt') }}</a>
                                @if($payment->booking && \Illuminate\Support\Facades\Route::has('tourist.bookings.receipt'))
                                    <a href="{{ route('tourist.bookings.receipt', $payment->booking) }}" class="pay-link" target="_blank" rel="noopener">{{ __('Print') }}</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $payments->links() }}
    @endif
</section>
@endsection
