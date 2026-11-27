@php
    $action = $action ?? url()->current();
    $period = $period ?? 'this_month';
@endphp
<form method="GET" action="{{ $action }}" class="rpt-datebar no-print" style="margin-bottom:1rem;">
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
        <label for="finFrom">{{ __('From') }}</label>
        <input type="date" name="date_from" id="finFrom" class="form-control-clean rpt-date-input" value="{{ $from }}">
    </div>
    <div class="rpt-datebar-group">
        <label for="finTo">{{ __('To') }}</label>
        <input type="date" name="date_to" id="finTo" class="form-control-clean rpt-date-input" value="{{ $to }}">
    </div>
    <button type="submit" class="btn-ocean rpt-date-apply">{{ __('Apply') }}</button>
    @endif
    <span class="unit-count rpt-date-hint">{{ $from }} — {{ $to }}</span>
</form>
