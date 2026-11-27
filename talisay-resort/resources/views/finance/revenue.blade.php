@extends('layouts.app')

@section('title', 'Revenue Management - Talisay Smart Tourism')

@section('content')
<div class="res-head">
    <div>
        <h1>{{ __('Revenue Management') }}</h1>
        <p>{{ __('Actual collected payments versus confirmed booking value.') }}</p>
    </div>
</div>

@include('finance.partials.period-filter', ['period' => $period, 'from' => $from, 'to' => $to])

<div class="unit-stats pay-stats">
    <div>
        <span>{{ __('Collected') }}</span>
        <strong class="is-good">₱{{ number_format($collected, 2) }}</strong>
    </div>
    <div>
        <span>{{ __('Confirmed booking value') }}</span>
        <strong>₱{{ number_format($confirmedValue, 2) }}</strong>
    </div>
    <div>
        <span>{{ __('Rooms') }}</span>
        <strong>₱{{ number_format($byType['room'] ?? 0, 2) }}</strong>
    </div>
    <div>
        <span>{{ __('Cottages') }}</span>
        <strong>₱{{ number_format($byType['cottage'] ?? 0, 2) }}</strong>
    </div>
    <div>
        <span>{{ __('Packages') }}</span>
        <strong>₱{{ number_format($byType['package'] ?? 0, 2) }}</strong>
    </div>
</div>

<div class="rpt-grid" style="margin-top:1.25rem;">
    <section class="rpt-panel">
        <div class="rpt-panel-head"><h2>{{ __('By payment method') }}</h2></div>
        @if($byGateway->isEmpty())
            <div class="rpt-empty"><p>{{ __('No collections in this period.') }}</p></div>
        @else
            <table class="table-clean">
                <thead><tr><th>{{ __('Method') }}</th><th>{{ __('Count') }}</th><th class="text-end">{{ __('Amount') }}</th></tr></thead>
                <tbody>
                    @foreach($byGateway as $row)
                        <tr>
                            <td>{{ $row->gateway ?: '—' }}</td>
                            <td>{{ $row->cnt }}</td>
                            <td class="text-end">₱{{ number_format((float) $row->total, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
    <section class="rpt-panel rpt-panel-wide">
        <div class="rpt-panel-head"><h2>{{ __('Daily collections') }}</h2></div>
        @if(empty($daily))
            <div class="rpt-empty"><p>{{ __('No daily collection data.') }}</p></div>
        @else
            <div class="table-responsive" style="max-height:420px;overflow:auto;">
                <table class="table-clean">
                    <thead><tr><th>{{ __('Date') }}</th><th class="text-end">{{ __('Collected') }}</th></tr></thead>
                    <tbody>
                        @foreach($daily as $date => $amount)
                            <tr>
                                <td>{{ $date }}</td>
                                <td class="text-end">₱{{ number_format($amount, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
@endsection
