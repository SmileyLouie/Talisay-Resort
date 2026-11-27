@extends('layouts.app')

@section('title', 'VAT & Tax Management - Talisay Smart Tourism')

@section('content')
@php
    $canEdit = auth()->user()->isAdmin() || auth()->user()->hasPermission('finance', 'manage_tax');
    $taxable = old('taxable_items', $taxConfig->taxable_items ?? ['accommodation', 'activity', 'fee']);
    $exempt = old('exempt_items', $taxConfig->exempt_items ?? []);
    $zero = old('zero_rated_items', $taxConfig->zero_rated_items ?? []);
@endphp

<div class="res-head">
    <div>
        <h1>{{ __('VAT & Tax Management') }}</h1>
        <p>{{ __('Configure resort tax classification. Non-VAT businesses must not charge guest VAT. Past bookings keep their original tax snapshot.') }}</p>
    </div>
    <div class="res-head-actions">
        <a href="{{ route('finance.reports', ['report' => 'vat_tax']) }}" class="btn-secondary-clean"><i class="bi bi-file-earmark-bar-graph"></i> {{ __('Tax report') }}</a>
    </div>
</div>

<div class="unit-stats pay-stats">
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
        <span>{{ __('Pricing method') }}</span>
        <strong>{{ $taxConfig->pricing_method === 'exclusive' ? __('VAT-exclusive') : __('VAT-inclusive') }}</strong>
    </div>
    <div>
        <span>{{ __('Status') }}</span>
        <strong class="{{ $taxConfig->is_active ? 'is-good' : 'is-warn' }}">{{ $taxConfig->is_active ? __('Active') : __('Inactive') }}</strong>
        <em>{{ __('Effective') }} {{ optional($taxConfig->effective_from)->toDateString() ?? '—' }}</em>
    </div>
</div>

@if($canEdit)
<form method="POST" action="{{ route('finance.tax.save') }}" class="rpt-panel" style="margin-top:1.25rem;padding:1.25rem;">
    @csrf
    @method('PUT')
    <div class="rpt-panel-head" style="margin-bottom:1rem;"><h2>{{ __('Tax configuration') }}</h2></div>
    <div class="fm-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1rem;">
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
        <label>{{ __('Pricing') }}
            <select name="pricing_method" class="form-control-clean" required>
                <option value="inclusive" @selected(old('pricing_method', $taxConfig->pricing_method) === 'inclusive')>{{ __('VAT-inclusive pricing') }}</option>
                <option value="exclusive" @selected(old('pricing_method', $taxConfig->pricing_method) === 'exclusive')>{{ __('VAT-exclusive pricing') }}</option>
            </select>
        </label>
        <label>{{ __('Effective date') }}
            <input type="date" name="effective_from" class="form-control-clean" value="{{ old('effective_from', optional($taxConfig->effective_from)->toDateString() ?? now()->toDateString()) }}">
        </label>
        <label class="d-flex align-items-center gap-2" style="padding-top:1.5rem;">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $taxConfig->is_active))>
            <span>{{ __('Configuration active') }}</span>
        </label>
        <label style="grid-column:1/-1;">{{ __('Description') }}
            <input type="text" name="description" class="form-control-clean" value="{{ old('description', $taxConfig->description) }}" maxlength="255">
        </label>
        <label>{{ __('Business name') }}
            <input type="text" name="business_name" class="form-control-clean" value="{{ old('business_name', $taxConfig->business_name) }}">
        </label>
        <label>{{ __('TIN') }}
            <input type="text" name="tin" class="form-control-clean" value="{{ old('tin', $taxConfig->tin) }}">
        </label>
        <label style="grid-column:1/-1;">{{ __('Business address') }}
            <input type="text" name="business_address" class="form-control-clean" value="{{ old('business_address', $taxConfig->business_address) }}">
        </label>
    </div>

    <div style="margin-top:1.25rem;">
        <h3 style="font-size:1rem;margin-bottom:.75rem;">{{ __('Taxable products and services') }}</h3>
        <div style="display:flex;flex-wrap:wrap;gap:.75rem 1.25rem;">
            @foreach($itemOptions as $code => $label)
                <label class="d-flex align-items-center gap-2">
                    <input type="checkbox" name="taxable_items[]" value="{{ $code }}" @checked(in_array($code, (array) $taxable, true))>
                    <span>{{ $label }}</span>
                </label>
            @endforeach
        </div>
    </div>
    <div style="margin-top:1rem;">
        <h3 style="font-size:1rem;margin-bottom:.75rem;">{{ __('VAT-exempt items') }}</h3>
        <div style="display:flex;flex-wrap:wrap;gap:.75rem 1.25rem;">
            @foreach($itemOptions as $code => $label)
                <label class="d-flex align-items-center gap-2">
                    <input type="checkbox" name="exempt_items[]" value="{{ $code }}" @checked(in_array($code, (array) $exempt, true))>
                    <span>{{ $label }}</span>
                </label>
            @endforeach
        </div>
    </div>
    <div style="margin-top:1rem;">
        <h3 style="font-size:1rem;margin-bottom:.75rem;">{{ __('Zero-rated items') }}</h3>
        <div style="display:flex;flex-wrap:wrap;gap:.75rem 1.25rem;">
            @foreach($itemOptions as $code => $label)
                <label class="d-flex align-items-center gap-2">
                    <input type="checkbox" name="zero_rated_items[]" value="{{ $code }}" @checked(in_array($code, (array) $zero, true))>
                    <span>{{ $label }}</span>
                </label>
            @endforeach
        </div>
    </div>
    <label style="display:grid;gap:.35rem;margin-top:1rem;">{{ __('Notes') }}
        <textarea name="notes" class="form-control-clean" rows="3" maxlength="2000">{{ old('notes', $taxConfig->notes) }}</textarea>
    </label>
    <div style="margin-top:1rem;">
        <button type="submit" class="btn-ocean">{{ __('Save tax settings') }}</button>
    </div>
</form>
@else
<div class="rpt-panel" style="margin-top:1.25rem;padding:1.25rem;">
    <p>{{ __('Tax configuration can only be changed by an administrator.') }}</p>
</div>
@endif

<section class="rpt-panel" style="margin-top:1.25rem;">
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
@endsection
