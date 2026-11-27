@extends('layouts.app')

@section('title', 'Expense Management - Talisay Smart Tourism')

@section('content')
<div class="res-head">
    <div>
        <h1>{{ __('Expense Management') }}</h1>
        <p>{{ __('Record operating expenses. Paid expenses appear in cash flow and financial reports.') }}</p>
    </div>
</div>

@include('finance.partials.period-filter', ['period' => $period, 'from' => $from, 'to' => $to])

<div class="unit-stats pay-stats">
    <div>
        <span>{{ __('Paid expenses') }}</span>
        <strong>₱{{ number_format($totalPaid, 2) }}</strong>
        <em>{{ $from }} — {{ $to }}</em>
    </div>
</div>

@php $canManageExpenses = auth()->user()->isAdmin() || auth()->user()->hasPermission('finance', 'manage_expenses'); @endphp

<div class="rpt-grid" style="margin-top:1.25rem;">
    @if($canManageExpenses)
    <section class="rpt-panel">
        <div class="rpt-panel-head"><h2>{{ __('Record expense') }}</h2></div>
        <form method="POST" action="{{ route('finance.expenses.store') }}" class="stack-form">
            @csrf
            <label>{{ __('Category') }}
                <select name="category" class="form-control-clean" required>
                    @foreach($categories as $code => $label)
                        <option value="{{ $code }}" @selected(old('category') === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>{{ __('Description') }}
                <input type="text" name="description" class="form-control-clean" value="{{ old('description') }}" required maxlength="255">
            </label>
            <label>{{ __('Amount') }}
                <input type="number" step="0.01" min="0.01" name="amount" class="form-control-clean" value="{{ old('amount') }}" required>
            </label>
            <label>{{ __('Date') }}
                <input type="date" name="expense_date" class="form-control-clean" value="{{ old('expense_date', now()->toDateString()) }}" required>
            </label>
            <label>{{ __('Payment method') }}
                <input type="text" name="payment_method" class="form-control-clean" value="{{ old('payment_method') }}" maxlength="40" placeholder="Cash / GCash / Bank">
            </label>
            <label>{{ __('Vendor') }}
                <input type="text" name="vendor" class="form-control-clean" value="{{ old('vendor') }}" maxlength="120">
            </label>
            <label>{{ __('Status') }}
                <select name="status" class="form-control-clean">
                    <option value="paid" @selected(old('status', 'paid') === 'paid')>{{ __('Paid') }}</option>
                    <option value="pending" @selected(old('status') === 'pending')>{{ __('Pending') }}</option>
                </select>
            </label>
            <label>{{ __('Notes') }}
                <textarea name="notes" class="form-control-clean" rows="2" maxlength="1000">{{ old('notes') }}</textarea>
            </label>
            <button type="submit" class="btn-ocean">{{ __('Save expense') }}</button>
        </form>
    </section>
    @endif

    <section class="rpt-panel {{ $canManageExpenses ? 'rpt-panel-wide' : '' }}" style="{{ $canManageExpenses ? '' : 'grid-column:1/-1;' }}">
        <div class="rpt-panel-head">
            <h2>{{ __('Expense records') }}</h2>
            <form method="GET" class="d-flex gap-2">
                <input type="hidden" name="period" value="{{ $period }}">
                <input type="hidden" name="date_from" value="{{ $from }}">
                <input type="hidden" name="date_to" value="{{ $to }}">
                <input type="search" name="q" value="{{ request('q') }}" class="form-control-clean" placeholder="{{ __('Search…') }}">
                <select name="category" class="form-control-clean" onchange="this.form.submit()">
                    <option value="">{{ __('All categories') }}</option>
                    @foreach($categories as $code => $label)
                        <option value="{{ $code }}" @selected(request('category') === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        @if($expenses->isEmpty())
            <div class="rpt-empty"><p>{{ __('No expenses recorded for this filter.') }}</p></div>
        @else
            <div class="table-responsive">
                <table class="table-clean">
                    <thead>
                        <tr>
                            <th>{{ __('Reference') }}</th>
                            <th>{{ __('Date') }}</th>
                            <th>{{ __('Category') }}</th>
                            <th>{{ __('Description') }}</th>
                            <th class="text-end">{{ __('Amount') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($expenses as $expense)
                            <tr>
                                <td>{{ $expense->reference_no }}</td>
                                <td>{{ optional($expense->expense_date)->toDateString() }}</td>
                                <td>{{ $expense->categoryLabel() }}</td>
                                <td>{{ $expense->description }}</td>
                                <td class="text-end">₱{{ number_format((float) $expense->amount, 2) }}</td>
                                <td>{{ ucfirst($expense->status) }}</td>
                                <td>
                                    @if($expense->status !== 'paid')
                                        <form method="POST" action="{{ route('finance.expenses.paid', $expense) }}">
                                            @csrf
                                            <button class="btn-secondary-clean btn-sm" type="submit">{{ __('Mark paid') }}</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $expenses->links() }}
        @endif
    </section>
</div>

<style>
.stack-form { display:grid; gap:.75rem; }
.stack-form label { display:grid; gap:.35rem; font-size:.85rem; color:#475569; }
</style>
@endsection
