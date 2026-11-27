@extends('layouts.app')

@section('title', 'Cash Flow Management - Talisay Smart Tourism')

@section('content')
@php
    $canAdjust = auth()->user()->isAdmin() || auth()->user()->hasPermission('finance', 'adjust_cash');
@endphp

<div class="res-head">
    <div>
        <h1>{{ __('Cash Flow Management') }}</h1>
        <p>{{ __('Only verified collections and paid expenses move the cash balance. Pending refunds are excluded.') }}</p>
    </div>
</div>

@include('finance.partials.period-filter', ['period' => $period, 'from' => $from, 'to' => $to])

<div class="unit-stats pay-stats">
    <div><span>{{ __('Opening balance') }}</span><strong>₱{{ number_format($summary['opening'], 2) }}</strong></div>
    <div><span>{{ __('Money received') }}</span><strong class="is-good">+₱{{ number_format($summary['inflow'], 2) }}</strong></div>
    <div><span>{{ __('Money spent') }}</span><strong>-₱{{ number_format($summary['outflow'], 2) }}</strong></div>
    <div><span>{{ __('Refunds paid') }}</span><strong>-₱{{ number_format($summary['refunds'], 2) }}</strong></div>
    <div><span>{{ __('Other income') }}</span><strong>+₱{{ number_format($summary['other_income'], 2) }}</strong></div>
    <div><span>{{ __('Closing balance') }}</span><strong>₱{{ number_format($summary['closing'], 2) }}</strong></div>
</div>

<div class="rpt-grid" style="margin-top:1.25rem;">
    @if($canAdjust)
    <section class="rpt-panel">
        <div class="rpt-panel-head"><h2>{{ __('Manual adjustment') }}</h2></div>
        <form method="POST" action="{{ route('finance.cash-flow.store') }}" class="stack-form">
            @csrf
            <label>{{ __('Type') }}
                <select name="direction" class="form-control-clean" required>
                    <option value="inflow">{{ __('Inflow') }}</option>
                    <option value="outflow">{{ __('Outflow') }}</option>
                </select>
            </label>
            <label>{{ __('Category') }}
                <input type="text" name="category" class="form-control-clean" value="other_income" required maxlength="80">
            </label>
            <label>{{ __('Description') }}
                <input type="text" name="description" class="form-control-clean" required maxlength="255">
            </label>
            <label>{{ __('Amount') }}
                <input type="number" step="0.01" min="0.01" name="amount" class="form-control-clean" required>
            </label>
            <label>{{ __('Date') }}
                <input type="date" name="entry_date" class="form-control-clean" value="{{ now()->toDateString() }}" required>
            </label>
            <label>{{ __('Payment method') }}
                <input type="text" name="payment_method" class="form-control-clean" maxlength="40">
            </label>
            <label>{{ __('Reason / notes') }}
                <textarea name="notes" class="form-control-clean" rows="2" required maxlength="1000"></textarea>
            </label>
            <button type="submit" class="btn-ocean">{{ __('Record entry') }}</button>
        </form>
    </section>
    @endif

    <section class="rpt-panel {{ $canAdjust ? 'rpt-panel-wide' : '' }}" style="{{ $canAdjust ? '' : 'grid-column:1/-1;' }}">
        <div class="rpt-panel-head">
            <h2>{{ __('Transactions') }}</h2>
            <form method="GET" class="d-flex gap-2">
                <input type="hidden" name="period" value="{{ $period }}">
                <select name="direction" class="form-control-clean" onchange="this.form.submit()">
                    <option value="">{{ __('All') }}</option>
                    <option value="inflow" @selected(request('direction') === 'inflow')>{{ __('Inflow') }}</option>
                    <option value="outflow" @selected(request('direction') === 'outflow')>{{ __('Outflow') }}</option>
                </select>
            </form>
        </div>
        @if($entries->isEmpty())
            <div class="rpt-empty"><p>{{ __('No cash flow entries yet. Verified payments and paid expenses will appear here.') }}</p></div>
        @else
            <div class="table-responsive">
                <table class="table-clean">
                    <thead>
                        <tr>
                            <th>{{ __('Transaction ID') }}</th>
                            <th>{{ __('Date') }}</th>
                            <th>{{ __('Type') }}</th>
                            <th>{{ __('Description') }}</th>
                            <th>{{ __('Method') }}</th>
                            <th class="text-end">{{ __('Amount') }}</th>
                            <th>{{ __('Recorded by') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($entries as $entry)
                            <tr>
                                <td>{{ $entry->reference_no }}</td>
                                <td>{{ optional($entry->entry_date)->toDateString() }}</td>
                                <td>{{ ucfirst($entry->direction) }}</td>
                                <td>{{ $entry->description }}</td>
                                <td>{{ $entry->payment_method ?: '—' }}</td>
                                <td class="text-end {{ $entry->isInflow() ? 'is-good' : '' }}">
                                    {{ $entry->isInflow() ? '+' : '-' }}₱{{ number_format((float) $entry->amount, 2) }}
                                </td>
                                <td>{{ $entry->recorder?->name ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $entries->links() }}
        @endif
    </section>
</div>

<style>
.stack-form { display:grid; gap:.75rem; }
.stack-form label { display:grid; gap:.35rem; font-size:.85rem; color:#475569; }
</style>
@endsection
