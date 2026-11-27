@extends('layouts.app')

@section('title', 'Financial Settings - Talisay Smart Tourism')

@section('content')
<div class="res-head">
    <div>
        <h1>{{ __('Financial Settings') }}</h1>
        <p>{{ __('Shortcuts to tax configuration, payment methods, and reporting.') }}</p>
    </div>
</div>

<div class="rpt-grid">
    <section class="rpt-panel">
        <div class="rpt-panel-head"><h2>{{ __('Tax configuration') }}</h2></div>
        <p>{{ $taxConfig->registrationLabel() }} · {{ number_format((float) $taxConfig->vat_rate, 2) }}%</p>
        <p class="text-muted small">{{ $taxConfig->chargesGuestVat() ? __('Guests are charged VAT under the active rules.') : __('Guests are not charged VAT (Non-VAT / inactive rate).') }}</p>
        <a href="{{ route('finance.tax') }}" class="btn-ocean">{{ __('Open VAT & Tax Management') }}</a>
    </section>
    <section class="rpt-panel">
        <div class="rpt-panel-head"><h2>{{ __('Payment methods') }}</h2></div>
        <p>{{ __('Configure GCash, Maya, cash on arrival, and other gateways in File Maintenance.') }}</p>
        @if(auth()->user()->isAdmin())
            <a href="{{ route('maintenance.section', 'payments') }}" class="btn-secondary-clean">{{ __('Payment methods') }}</a>
        @endif
        <a href="{{ route('payments.index') }}" class="btn-secondary-clean">{{ __('Booking payments') }}</a>
    </section>
    <section class="rpt-panel">
        <div class="rpt-panel-head"><h2>{{ __('Reports & cash flow') }}</h2></div>
        <p>{{ __('Financial reports distinguish collected cash, outstanding balances, refunds, and expenses.') }}</p>
        <a href="{{ route('finance.reports') }}" class="btn-secondary-clean">{{ __('Financial reports') }}</a>
        <a href="{{ route('finance.cash-flow') }}" class="btn-secondary-clean">{{ __('Cash flow') }}</a>
    </section>
    <section class="rpt-panel">
        <div class="rpt-panel-head"><h2>{{ __('System settings') }}</h2></div>
        <p>{{ __('Resort profile and legacy tax tab remain available under Settings.') }}</p>
        @if(auth()->user()->isAdmin())
            <a href="{{ route('settings.index', ['tab' => 'tax']) }}" class="btn-secondary-clean">{{ __('Settings · Tax tab') }}</a>
        @endif
    </section>
</div>
@endsection
