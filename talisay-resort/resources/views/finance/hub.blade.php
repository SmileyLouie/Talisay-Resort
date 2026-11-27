@extends('layouts.app')

@section('title', 'Financial Management - Talisay Smart Tourism')

@section('content')
@php
    $canEditTax = auth()->user()->isAdmin() || auth()->user()->hasPermission('finance', 'manage_tax');
    $canRequest = auth()->user()->isAdmin() || auth()->user()->hasPermission('finance', 'request_refund') || auth()->user()->hasPermission('payments', 'refund');
    $taxable = old('taxable_items', $taxConfig->taxable_items ?? ['accommodation', 'activity', 'fee']);
    $exempt = old('exempt_items', $taxConfig->exempt_items ?? []);
    $zero = old('zero_rated_items', $taxConfig->zero_rated_items ?? []);
    $activeTab = in_array($tab ?? 'tax', ['tax', 'refunds'], true) ? $tab : 'tax';
@endphp

<div class="fin-hub" x-data="{ tab: @js($activeTab) }">
    <div class="res-head">
        <div>
            <h1>{{ __('Financial Management') }}</h1>
            <p>{{ __('VAT & tax settings and guest refund requests in one place.') }}</p>
        </div>
    </div>

    <div class="fin-tabs" role="tablist">
        <button type="button" class="fin-tab" role="tab"
                :class="{ 'is-active': tab === 'tax' }"
                @click="tab = 'tax'; history.replaceState(null, '', @js(route('finance.overview', ['tab' => 'tax'])))"
                :aria-selected="tab === 'tax'">
            <i class="bi bi-percent"></i>
            <span>{{ __('VAT & Tax') }}</span>
        </button>
        <button type="button" class="fin-tab" role="tab"
                :class="{ 'is-active': tab === 'refunds' }"
                @click="tab = 'refunds'; history.replaceState(null, '', @js(route('finance.overview', ['tab' => 'refunds'])))"
                :aria-selected="tab === 'refunds'">
            <i class="bi bi-arrow-counterclockwise"></i>
            <span>{{ __('Refunds') }}</span>
            @if(($stats['pending'] ?? 0) > 0)
                <em class="fin-tab-badge">{{ $stats['pending'] }}</em>
            @endif
        </button>
    </div>

    {{-- TAX TAB --}}
    <div class="fin-panel" x-show="tab === 'tax'" x-cloak>
        <div class="unit-stats pay-stats fin-stats">
            <div>
                <span>{{ __('Classification') }}</span>
                <strong>{{ $taxConfig->registrationLabel() }}</strong>
                <em>{{ $taxConfig->tax_name }}</em>
            </div>
            <div>
                <span>{{ __('Rate') }}</span>
                <strong>{{ number_format((float) $taxConfig->vat_rate, 2) }}%</strong>
                <em>{{ $taxConfig->chargesGuestVat() ? __('Applied to guests') : __('Not charged to guests') }}</em>
            </div>
            <div>
                <span>{{ __('Pricing') }}</span>
                <strong>{{ $taxConfig->pricing_method === 'exclusive' ? __('VAT-exclusive') : __('VAT-inclusive') }}</strong>
            </div>
            <div>
                <span>{{ __('Status') }}</span>
                <strong class="{{ $taxConfig->is_active ? 'is-good' : 'is-warn' }}">{{ $taxConfig->is_active ? __('Active') : __('Inactive') }}</strong>
                <em>{{ __('Effective') }} {{ optional($taxConfig->effective_from)->toDateString() ?? '—' }}</em>
            </div>
        </div>

        <div class="fin-grid">
            <section class="rpt-panel fin-card">
                <div class="rpt-panel-head">
                    <h2>{{ __('Tax configuration') }}</h2>
                </div>

                @if($canEditTax)
                <form method="POST" action="{{ route('finance.tax.save') }}" class="fin-form">
                    @csrf
                    @method('PUT')
                    <div class="fin-form-grid">
                        <label>{{ __('Business tax classification') }}
                            <select name="registration_type" class="form-control-clean" required>
                                <option value="non_vat" @selected(old('registration_type', $taxConfig->registration_type) === 'non_vat')>{{ __('Non-VAT Registered') }}</option>
                                <option value="vat" @selected(old('registration_type', $taxConfig->registration_type) === 'vat')>{{ __('VAT Registered') }}</option>
                                <option value="other" @selected(old('registration_type', $taxConfig->registration_type) === 'other')>{{ __('Other applicable classification') }}</option>
                            </select>
                        </label>
                        <label>{{ __('Tax name') }}
                            <input type="text" name="tax_name" class="form-control-clean" value="{{ old('tax_name', $taxConfig->tax_name) }}" required maxlength="120">
                        </label>
                        <label>{{ __('Tax rate (%)') }}
                            <input type="number" step="0.01" min="0" max="100" name="vat_rate" class="form-control-clean" value="{{ old('vat_rate', $taxConfig->vat_rate) }}" required>
                        </label>
                        <label>{{ __('Pricing method') }}
                            <select name="pricing_method" class="form-control-clean" required>
                                <option value="inclusive" @selected(old('pricing_method', $taxConfig->pricing_method) === 'inclusive')>{{ __('VAT-inclusive pricing') }}</option>
                                <option value="exclusive" @selected(old('pricing_method', $taxConfig->pricing_method) === 'exclusive')>{{ __('VAT-exclusive pricing') }}</option>
                            </select>
                        </label>
                        <label>{{ __('Effective date') }}
                            <input type="date" name="effective_from" class="form-control-clean" value="{{ old('effective_from', optional($taxConfig->effective_from)->toDateString() ?? now()->toDateString()) }}">
                        </label>
                        <label class="fin-check">
                            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $taxConfig->is_active))>
                            <span>{{ __('Configuration active') }}</span>
                        </label>
                        <label class="fin-span-2">{{ __('Description') }}
                            <input type="text" name="description" class="form-control-clean" value="{{ old('description', $taxConfig->description) }}" maxlength="255">
                        </label>
                        <label>{{ __('Business name') }}
                            <input type="text" name="business_name" class="form-control-clean" value="{{ old('business_name', $taxConfig->business_name) }}">
                        </label>
                        <label>{{ __('TIN') }}
                            <input type="text" name="tin" class="form-control-clean" value="{{ old('tin', $taxConfig->tin) }}">
                        </label>
                        <label class="fin-span-2">{{ __('Business address') }}
                            <input type="text" name="business_address" class="form-control-clean" value="{{ old('business_address', $taxConfig->business_address) }}">
                        </label>
                    </div>

                    <div class="fin-item-blocks">
                        <div>
                            <h3>{{ __('Taxable products and services') }}</h3>
                            <div class="fin-checks">
                                @foreach($itemOptions as $code => $label)
                                    <label><input type="checkbox" name="taxable_items[]" value="{{ $code }}" @checked(in_array($code, (array) $taxable, true))> <span>{{ $label }}</span></label>
                                @endforeach
                            </div>
                        </div>
                        <div>
                            <h3>{{ __('VAT-exempt items') }}</h3>
                            <div class="fin-checks">
                                @foreach($itemOptions as $code => $label)
                                    <label><input type="checkbox" name="exempt_items[]" value="{{ $code }}" @checked(in_array($code, (array) $exempt, true))> <span>{{ $label }}</span></label>
                                @endforeach
                            </div>
                        </div>
                        <div>
                            <h3>{{ __('Zero-rated items') }}</h3>
                            <div class="fin-checks">
                                @foreach($itemOptions as $code => $label)
                                    <label><input type="checkbox" name="zero_rated_items[]" value="{{ $code }}" @checked(in_array($code, (array) $zero, true))> <span>{{ $label }}</span></label>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <label class="fin-notes">{{ __('Notes') }}
                        <textarea name="notes" class="form-control-clean" rows="3" maxlength="2000">{{ old('notes', $taxConfig->notes) }}</textarea>
                    </label>

                    <div class="fin-actions">
                        <button type="submit" class="btn-ocean">{{ __('Save tax settings') }}</button>
                    </div>
                </form>
                @else
                    <p class="fin-muted">{{ __('Tax configuration can only be changed by an administrator.') }}</p>
                @endif
            </section>

            <section class="rpt-panel fin-card">
                <div class="rpt-panel-head"><h2>{{ __('Configuration history') }}</h2></div>
                @if($history->isEmpty())
                    <div class="rpt-empty"><p>{{ __('No saved configurations yet. Defaults are Non-VAT.') }}</p></div>
                @else
                    <div class="table-responsive">
                        <table class="table-clean">
                            <thead>
                                <tr>
                                    <th>{{ __('Name') }}</th>
                                    <th>{{ __('Classification') }}</th>
                                    <th>{{ __('Rate') }}</th>
                                    <th>{{ __('Method') }}</th>
                                    <th>{{ __('Effective') }}</th>
                                    <th>{{ __('Status') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($history as $row)
                                    <tr>
                                        <td>{{ $row->tax_name }}</td>
                                        <td>{{ $row->registrationLabel() }}</td>
                                        <td>{{ number_format((float) $row->vat_rate, 2) }}%</td>
                                        <td>{{ $row->pricing_method }}</td>
                                        <td>{{ optional($row->effective_from)->toDateString() }}</td>
                                        <td>{{ $row->is_active ? __('Active') : __('Superseded') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
    </div>

    {{-- REFUNDS TAB --}}
    <div class="fin-panel" x-show="tab === 'refunds'" x-cloak>
        <form method="GET" action="{{ route('finance.overview') }}" class="rpt-datebar fin-filter">
            <input type="hidden" name="tab" value="refunds">
            <div class="rpt-datebar-group">
                <label for="finPeriod">{{ __('Period') }}</label>
                <select name="period" id="finPeriod" class="form-control-clean rpt-date-select" onchange="this.form.submit()">
                    <option value="today" @selected($period === 'today')>{{ __('Today') }}</option>
                    <option value="yesterday" @selected($period === 'yesterday')>{{ __('Yesterday') }}</option>
                    <option value="this_week" @selected($period === 'this_week')>{{ __('This Week') }}</option>
                    <option value="last_week" @selected($period === 'last_week')>{{ __('Last Week') }}</option>
                    <option value="this_month" @selected($period === 'this_month')>{{ __('This Month') }}</option>
                    <option value="last_month" @selected($period === 'last_month')>{{ __('Last Month') }}</option>
                    <option value="this_year" @selected($period === 'this_year')>{{ __('This Year') }}</option>
                    <option value="custom" @selected($period === 'custom')>{{ __('Custom Date Range') }}</option>
                </select>
            </div>
            @if($period === 'custom')
                <div class="rpt-datebar-group">
                    <label>{{ __('From') }}</label>
                    <input type="date" name="date_from" class="form-control-clean" value="{{ $from }}">
                </div>
                <div class="rpt-datebar-group">
                    <label>{{ __('To') }}</label>
                    <input type="date" name="date_to" class="form-control-clean" value="{{ $to }}">
                </div>
                <button type="submit" class="btn-ocean rpt-date-apply">{{ __('Apply') }}</button>
            @endif
            <span class="unit-count rpt-date-hint">{{ $from }} — {{ $to }}</span>
        </form>

        <div class="unit-stats pay-stats fin-stats">
            <div><span>{{ __('Total requests') }}</span><strong>{{ $stats['total'] }}</strong></div>
            <div><span>{{ __('Pending') }}</span><strong class="{{ $stats['pending'] ? 'is-warn' : '' }}">{{ $stats['pending'] }}</strong></div>
            <div><span>{{ __('Approved') }}</span><strong>{{ $stats['approved'] }}</strong></div>
            <div><span>{{ __('Rejected') }}</span><strong>{{ $stats['rejected'] }}</strong></div>
            <div><span>{{ __('Completed') }}</span><strong>{{ $stats['completed'] }}</strong></div>
            <div><span>{{ __('Total refunded') }}</span><strong>₱{{ number_format($stats['completed_amount'], 2) }}</strong></div>
        </div>

        <div class="fin-grid fin-grid-refunds">
            @if($canRequest)
            <section class="rpt-panel fin-card">
                <div class="rpt-panel-head"><h2>{{ __('New refund request') }}</h2></div>
                <form method="POST" action="{{ route('finance.refunds.store') }}" class="fin-form">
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
                    <div class="fin-actions">
                        <button type="submit" class="btn-ocean">{{ __('Submit request') }}</button>
                    </div>
                </form>
                @if($eligiblePayments->isEmpty())
                    <p class="fin-muted">{{ __('No eligible payments right now. Cancelled or declined collections with verified money appear here.') }}</p>
                @endif
            </section>
            @endif

            <section class="rpt-panel fin-card {{ $canRequest ? '' : 'fin-span-full' }}">
                <div class="rpt-panel-head fin-list-head">
                    <h2>{{ __('Refund requests') }}</h2>
                    <form method="GET" action="{{ route('finance.overview') }}" class="fin-search">
                        <input type="hidden" name="tab" value="refunds">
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
                                    <th class="text-end">{{ __('Amount') }}</th>
                                    <th>{{ __('Status') }}</th>
                                    <th>{{ __('Requested') }}</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($refunds as $refund)
                                    <tr>
                                        <td>{{ $refund->reference_no }}</td>
                                        <td>{{ $refund->booking?->reference_no }}</td>
                                        <td>{{ $refund->customer_name }}</td>
                                        <td class="text-end">₱{{ number_format((float) $refund->requested_amount, 2) }}</td>
                                        <td><span class="fin-status">{{ $refund->statusLabel() }}</span></td>
                                        <td>{{ optional($refund->requested_at)->format('M/j/y · g:i A') }}</td>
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
    </div>
</div>

<style>
.fin-hub { max-width: 1200px; }
.fin-tabs {
    display: flex;
    gap: .5rem;
    margin: 0 0 1.25rem;
    padding: .35rem;
    background: #f1f5f9;
    border-radius: 12px;
    width: fit-content;
    max-width: 100%;
}
.fin-tab {
    display: inline-flex;
    align-items: center;
    gap: .45rem;
    border: 0;
    background: transparent;
    color: #64748b;
    font-weight: 600;
    font-size: .92rem;
    padding: .65rem 1rem;
    border-radius: 9px;
    cursor: pointer;
    transition: .15s ease;
}
.fin-tab i { font-size: 1rem; }
.fin-tab:hover { color: #0f172a; background: rgba(255,255,255,.7); }
.fin-tab.is-active {
    background: #fff;
    color: #0f172a;
    box-shadow: 0 1px 2px rgba(15,23,42,.08);
}
.fin-tab-badge {
    min-width: 1.25rem;
    height: 1.25rem;
    padding: 0 .35rem;
    border-radius: 999px;
    background: #f59e0b;
    color: #fff;
    font-size: .7rem;
    font-style: normal;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.fin-panel { margin-top: .25rem; }
.fin-stats { margin-bottom: 1.1rem; }
.fin-grid {
    display: grid;
    gap: 1.1rem;
}
.fin-grid-refunds {
    grid-template-columns: minmax(280px, 360px) 1fr;
}
@media (max-width: 960px) {
    .fin-grid-refunds { grid-template-columns: 1fr; }
}
.fin-card { padding: 1.15rem 1.25rem; }
.fin-form { display: grid; gap: .9rem; }
.fin-form label,
.fin-notes {
    display: grid;
    gap: .35rem;
    font-size: .85rem;
    color: #475569;
    font-weight: 500;
}
.fin-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: .9rem 1rem;
}
@media (max-width: 720px) {
    .fin-form-grid { grid-template-columns: 1fr; }
}
.fin-span-2 { grid-column: 1 / -1; }
.fin-span-full { grid-column: 1 / -1; }
.fin-check {
    display: flex !important;
    align-items: center;
    gap: .55rem;
    padding-top: 1.65rem;
}
.fin-item-blocks {
    display: grid;
    gap: 1rem;
    padding-top: .25rem;
}
.fin-item-blocks h3 {
    font-size: .92rem;
    margin: 0 0 .55rem;
    color: #0f172a;
}
.fin-checks {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: .45rem .85rem;
}
.fin-checks label {
    display: flex;
    align-items: flex-start;
    gap: .45rem;
    font-size: .84rem;
    color: #475569;
    font-weight: 500;
}
.fin-actions { display: flex; gap: .6rem; margin-top: .25rem; }
.fin-muted { color: #64748b; font-size: .9rem; margin: .75rem 0 0; }
.fin-filter { margin-bottom: 1rem; }
.fin-list-head {
    display: flex;
    flex-wrap: wrap;
    gap: .75rem;
    align-items: center;
    justify-content: space-between;
}
.fin-search {
    display: flex;
    gap: .5rem;
    flex-wrap: wrap;
}
.fin-search .form-control-clean { min-width: 140px; }
.fin-status {
    display: inline-block;
    padding: .2rem .55rem;
    border-radius: 999px;
    background: #f1f5f9;
    color: #334155;
    font-size: .78rem;
    font-weight: 600;
}
</style>
@endsection
