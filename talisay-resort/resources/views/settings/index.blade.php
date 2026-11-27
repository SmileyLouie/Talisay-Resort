@extends('layouts.app')

@section('title', __('Settings').' - Talisay Smart Tourism')

@section('content')
@php
    $tabs = [
        'appearance' => ['Appearance', 'bi-palette', 'You'],
        'resort'    => ['Resort profile', 'bi-building', 'Property'],
        'property'  => ['Booking rules', 'bi-calendar-check', 'Property'],
        'hours'     => ['Hours & capacity', 'bi-sun', 'Property'],
        'tax'       => ['Tax & pricing', 'bi-receipt', 'Property'],
        'arrivals'  => ['Arrivals', 'bi-box-arrow-in-right', 'Property'],
        'holds'     => ['Holds & selling', 'bi-hourglass', 'Property'],
        'requests'  => ['Guest requests', 'bi-inboxes', 'Operations'],
        'engine'    => ['Booking engine', 'bi-calendar2-week', 'Operations'],
        'policies'  => ['Cancellation & policies', 'bi-file-earmark-text', 'Operations'],
        'privacy'   => ['Privacy & data', 'bi-shield-lock', 'Operations'],
        'notices'   => ['Notifications', 'bi-bell', 'Operations'],
    ];
    $taxConfig = $taxConfig ?? app(\App\Services\Tax\TaxConfigurationService::class)->current();
    $tab = request('tab', 'property');
    if (! array_key_exists($tab, $tabs)) {
        $tab = 'property';
    }
    $val = fn (string $key, $default = '') => old('settings.'.$key, $settings[$key] ?? $default);
    $on = fn (string $key, string $default = '0') => (string) $val($key, $default) === '1';
@endphp

<div class="fm-shell">
    <nav class="fm-nav" aria-label="Settings">
        <a href="{{ route('admin.dashboard') }}" class="fm-nav-back">
            <i class="bi bi-arrow-left"></i>
            <span>{{ __('Back to dashboard') }}</span>
        </a>
        @foreach(['You', 'Property', 'Operations'] as $group)
            <div class="fm-nav-label">{{ __($group) }}</div>
            @foreach($tabs as $key => [$label, $icon, $tabGroup])
                @if($tabGroup === $group)
                    <a href="{{ route('settings.index', ['tab' => $key]) }}" class="{{ $tab === $key ? 'active' : '' }}">
                        <i class="bi {{ $icon }}"></i>
                        <span>{{ __($label) }}</span>
                    </a>
                @endif
            @endforeach
        @endforeach
    </nav>

    <div>
        @if($errors->any())
            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ $errors->first() }}</div>
        @endif
        <form method="POST" action="{{ $tab === 'tax' ? route('settings.tax.save') : route('settings.save') }}">
            @csrf
            @method('PUT')
            <input type="hidden" name="tab" value="{{ $tab }}">

            @if($tab === 'appearance')
                <h1 class="fm-title">{{ __('Appearance') }}</h1>
                <p class="fm-lead">{{ __('Theme and language for the resort system.') }}</p>
                <div class="fm-panel">
                    <div class="fm-row">
                        <label>{{ __('Theme') }}<span class="hint">{{ __('This browser only.') }}</span></label>
                        <select id="adminTheme" class="form-select-clean text-xs" style="max-width: 220px;">
                            <option value="light">{{ __('Light') }}</option>
                            <option value="dark">{{ __('Dark') }}</option>
                            <option value="system">{{ __('System') }}</option>
                        </select>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Language') }}<span class="hint">{{ __('Changes the words across the admin site and the guest website.') }}</span></label>
                        <select name="settings[ui_locale]" class="form-select-clean text-xs" style="max-width: 280px;">
                            @foreach(\App\Support\UiLocales::all() as $code => $name)
                                <option value="{{ $code }}" @selected($val('ui_locale', 'en') === $code)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @elseif($tab === 'resort')
                <h1 class="fm-title">{{ __('Resort profile') }}</h1>
                <p class="fm-lead">{{ __('The name, address, and contact shown on the guest website.') }}</p>
                <div class="fm-panel">
                    <div class="fm-row">
                        <label for="setResortName">{{ __('Resort name') }}</label>
                        <input type="text" id="setResortName" name="settings[resort_name]" value="{{ $val('resort_name', 'Talisay Beach Resort') }}" class="form-control-clean">
                    </div>
                    <div class="fm-row">
                        <label for="setResortAddress">{{ __('Address') }}</label>
                        <input type="text" id="setResortAddress" name="settings[resort_address]" value="{{ $val('resort_address', 'Purok 2, Barangay Maslug, Baybay City, Leyte') }}" class="form-control-clean">
                    </div>
                    <div class="fm-row">
                        <label for="setContactPhone">{{ __('Phone') }}</label>
                        <input type="text" id="setContactPhone" name="settings[contact_phone]" value="{{ $val('contact_phone', '') }}" class="form-control-clean">
                    </div>
                    <div class="fm-row">
                        <label for="setPublicHotline">{{ __('Public hotline') }}<span class="hint">{{ __('Shown on the website footer and Terms page. Leave blank to use the phone above.') }}</span></label>
                        <input type="text" id="setPublicHotline" name="settings[public_hotline]" value="{{ $val('public_hotline', '') }}" class="form-control-clean" placeholder="Mobile number">
                    </div>
                    <div class="fm-row">
                        <label for="setContactEmail">{{ __('Email') }}</label>
                        <input type="email" id="setContactEmail" name="settings[contact_email]" value="{{ $val('contact_email', '') }}" class="form-control-clean">
                    </div>
                </div>
                <h2 class="fm-title mt-6">{{ __('About page') }}</h2>
                <p class="fm-lead">{{ __('The story, vision, and mission on the About page. Leave a box blank to show the default text.') }}</p>
                <div class="fm-panel">
                    <div class="fm-row">
                        <label for="setAboutStory">{{ __('Our story') }}</label>
                        <textarea id="setAboutStory" name="settings[about_story]" rows="4" maxlength="3000" class="form-control-clean">{{ $val('about_story') }}</textarea>
                    </div>
                    <div class="fm-row">
                        <label for="setAboutVision">{{ __('Vision') }}</label>
                        <textarea id="setAboutVision" name="settings[about_vision]" rows="3" maxlength="3000" class="form-control-clean">{{ $val('about_vision') }}</textarea>
                    </div>
                    <div class="fm-row">
                        <label for="setAboutMission">{{ __('Mission') }}</label>
                        <textarea id="setAboutMission" name="settings[about_mission]" rows="3" maxlength="3000" class="form-control-clean">{{ $val('about_mission') }}</textarea>
                    </div>
                </div>
            @elseif($tab === 'property')
                <h1 class="fm-title">{{ __('Booking rules') }}</h1>
                <p class="fm-lead">{{ __('The check-in and check-out times the front desk uses for overnight stays.') }}</p>
                <div class="fm-panel">
                    <div class="fm-row">
                        <label>{{ __('Check-in') }}<span class="hint">{{ __('Guests can arrive from this time.') }}</span></label>
                        <input type="time" name="settings[check_in_time]" value="{{ $val('check_in_time', '14:00') }}" class="form-control-clean text-xs">
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Check-out') }}<span class="hint">{{ __('Rooms and cottages should be clear by this time.') }}</span></label>
                        <input type="time" name="settings[check_out_time]" value="{{ $val('check_out_time', '12:00') }}" class="form-control-clean text-xs">
                    </div>
                </div>
            @elseif($tab === 'tax')
                <h1 class="fm-title">{{ __('Tax & pricing') }}</h1>
                <p class="fm-lead">{{ __('Configure the resort’s BIR registration and how guest prices show VAT. Non-VAT resorts must not charge guests 12% VAT. Business percentage tax is not added as a guest surcharge.') }}</p>
                @if(session('success'))
                    <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>
                @endif
                <div class="fm-panel">
                    <div class="fm-row">
                        <label for="taxRegistration">{{ __('Business tax registration') }}</label>
                        <select id="taxRegistration" name="registration_type" class="form-select-clean text-xs" style="max-width:320px;">
                            <option value="non_vat" @selected(old('registration_type', $taxConfig->registration_type) === 'non_vat')>{{ __('Non-VAT registered') }}</option>
                            <option value="vat" @selected(old('registration_type', $taxConfig->registration_type) === 'vat')>{{ __('VAT registered') }}</option>
                            <option value="other" @selected(old('registration_type', $taxConfig->registration_type) === 'other')>{{ __('Other classification') }}</option>
                        </select>
                    </div>
                    <div class="fm-row">
                        <label for="taxName">{{ __('Tax name') }}</label>
                        <input type="text" id="taxName" name="tax_name" value="{{ old('tax_name', $taxConfig->tax_name) }}" class="form-control-clean" maxlength="120">
                    </div>
                    <div class="fm-row">
                        <label for="vatRate">{{ __('VAT rate (%)') }}<span class="hint">{{ __('Used only when VAT registered. Default 12.') }}</span></label>
                        <input type="number" id="vatRate" name="vat_rate" step="0.01" min="0" max="100" value="{{ old('vat_rate', $taxConfig->vat_rate) }}" class="form-control-clean text-xs" style="max-width:160px;">
                    </div>
                    <div class="fm-row">
                        <label for="pricingMethod">{{ __('Advertised price method') }}<span class="hint">{{ __('Inclusive: VAT is inside the listed price. Exclusive: VAT is added on top.') }}</span></label>
                        <select id="pricingMethod" name="pricing_method" class="form-select-clean text-xs" style="max-width:320px;">
                            <option value="inclusive" @selected(old('pricing_method', $taxConfig->pricing_method) === 'inclusive')>{{ __('VAT-inclusive prices') }}</option>
                            <option value="exclusive" @selected(old('pricing_method', $taxConfig->pricing_method) === 'exclusive')>{{ __('VAT-exclusive prices') }}</option>
                        </select>
                    </div>
                    <div class="fm-row">
                        <label for="taxEffective">{{ __('Effective from') }}</label>
                        <input type="date" id="taxEffective" name="effective_from" value="{{ old('effective_from', optional($taxConfig->effective_from)->format('Y-m-d') ?? now()->format('Y-m-d')) }}" class="form-control-clean text-xs" style="max-width:200px;">
                    </div>
                </div>
                <h2 class="fm-title mt-6">{{ __('Business details for receipts') }}</h2>
                <p class="fm-lead">{{ __('Shown on payment receipts and billing statements. This is not an official BIR VAT invoice number series.') }}</p>
                <div class="fm-panel">
                    <div class="fm-row">
                        <label for="taxBizName">{{ __('Registered business name') }}</label>
                        <input type="text" id="taxBizName" name="business_name" value="{{ old('business_name', $taxConfig->business_name) }}" class="form-control-clean" maxlength="180">
                    </div>
                    <div class="fm-row">
                        <label for="taxBizAddress">{{ __('Business address') }}</label>
                        <input type="text" id="taxBizAddress" name="business_address" value="{{ old('business_address', $taxConfig->business_address) }}" class="form-control-clean" maxlength="255">
                    </div>
                    <div class="fm-row">
                        <label for="taxTin">{{ __('TIN') }}</label>
                        <input type="text" id="taxTin" name="tin" value="{{ old('tin', $taxConfig->tin) }}" class="form-control-clean" maxlength="40">
                    </div>
                    <div class="fm-row">
                        <label for="taxNotes">{{ __('Notes') }}<span class="hint">{{ __('Internal note about exemptions or special treatments.') }}</span></label>
                        <textarea id="taxNotes" name="notes" rows="3" maxlength="2000" class="form-control-clean">{{ old('notes', $taxConfig->notes) }}</textarea>
                    </div>
                </div>
            @elseif($tab === 'hours')
                <h1 class="fm-title">{{ __('Hours & capacity') }}</h1>
                <p class="fm-lead">{{ __('When the resort is open, and how many visitors it takes in a day.') }}</p>
                <div class="fm-panel">
                    <div class="fm-row">
                        <label>{{ __('Opening time') }}<span class="hint">{{ __('Shown on the website. Hourly stays cannot start earlier.') }}</span></label>
                        <input type="time" name="settings[opening_time]" value="{{ $val('opening_time', '06:00') }}" class="form-control-clean text-xs">
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Closing time') }}<span class="hint">{{ __('Hourly stays must end by this time.') }}</span></label>
                        <input type="time" name="settings[closing_time]" value="{{ $val('closing_time', '22:00') }}" class="form-control-clean text-xs">
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Daily visitor cap') }}<span class="hint">{{ __('Most guests the resort accepts in one day. Exclusive bookings use it too.') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="1" max="10000" name="settings[daily_visitor_cap]" value="{{ $val('daily_visitor_cap', '100') }}" class="form-control-clean text-xs" style="max-width: 120px;">
                            <span class="text-xs text-slate-400">{{ __('guests') }}</span>
                        </div>
                    </div>
                </div>
            @elseif($tab === 'policies')
                <h1 class="fm-title">{{ __('Cancellation & policies') }}</h1>
                <p class="fm-lead">{!! __('Refund rules and resort policies. Guests see them on the booking form and the :link page.', ['link' => '<a href="'.\App\Support\PortalSites::clientUrl('/terms').'" target="_blank" rel="noopener">'.e(__('Terms & Conditions')).'</a>']) !!}</p>
                <div class="fm-panel">
                    <div class="fm-row">
                        <label>{{ __('Full refund') }}<span class="hint">{{ __('Cancelling at least this long before the stay refunds the whole payment.') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="1" max="720" name="settings[full_refund_hours]" value="{{ $val('full_refund_hours', '48') }}" class="form-control-clean text-xs" style="max-width: 120px;">
                            <span class="text-xs text-slate-400">{{ __('hours before') }}</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Partial refund window') }}<span class="hint">{{ __('Between this and the full-refund cutoff, the partial percent below is refunded.') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" max="719" name="settings[late_refund_hours]" value="{{ $val('late_refund_hours', '24') }}" class="form-control-clean text-xs" style="max-width: 120px;">
                            <span class="text-xs text-slate-400">{{ __('hours before') }}</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Partial refund') }}</label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" max="100" name="settings[late_cancellation_refund_percent]" value="{{ $val('late_cancellation_refund_percent', '50') }}" class="form-control-clean text-xs" style="max-width: 120px;">
                            <span class="text-xs text-slate-400">%</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Last-minute refund') }}<span class="hint">{{ __('Inside the partial window. 0 means no refund.') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" max="100" name="settings[same_day_cancellation_refund]" value="{{ $val('same_day_cancellation_refund', '0') }}" class="form-control-clean text-xs" style="max-width: 120px;">
                            <span class="text-xs text-slate-400">%</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Cancellation note') }}<span class="hint">{{ __('Optional. Shown under the refund rules.') }}</span></label>
                        <textarea name="settings[cancellation_policy_note]" rows="3" maxlength="2000" class="form-control-clean text-xs" placeholder="{{ __('Example: Refunds are sent within 7 days to the account you paid from.') }}">{{ $val('cancellation_policy_note') }}</textarea>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Resort policies') }}<span class="hint">{{ __('One rule per line. Leave blank to use the default list.') }}</span></label>
                        <textarea name="settings[resort_policies]" rows="8" maxlength="5000" class="form-control-clean text-xs" placeholder="{{ implode("\n", \App\Support\ResortPolicy::defaultHouseRules()) }}">{{ $val('resort_policies') }}</textarea>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Other terms') }}<span class="hint">{{ __('Optional. Added to the end of the Terms & Conditions.') }}</span></label>
                        <textarea name="settings[terms_extra]" rows="4" maxlength="5000" class="form-control-clean text-xs">{{ $val('terms_extra') }}</textarea>
                    </div>
                </div>
                <h2 class="fm-title text-base mt-6 mb-2">{{ __('Booking extensions') }}</h2>
                <p class="fm-lead mb-3">{{ __('Rules for guests who want to stay longer after their original check-out.') }}</p>
                <div class="fm-panel">
                    <div class="fm-row">
                        <label>{{ __('Allow extensions') }}</label>
                        <select name="settings[extension_enabled]" class="form-control-clean text-xs" style="max-width: 160px;">
                            <option value="1" @selected($val('extension_enabled', '1') === '1')>{{ __('Yes') }}</option>
                            <option value="0" @selected($val('extension_enabled', '1') === '0')>{{ __('No') }}</option>
                        </select>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Minimum nights') }}</label>
                        <input type="number" min="1" max="30" name="settings[min_extension_nights]" value="{{ $val('min_extension_nights', '1') }}" class="form-control-clean text-xs" style="max-width: 120px;">
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Maximum nights') }}</label>
                        <input type="number" min="1" max="30" name="settings[max_extension_nights]" value="{{ $val('max_extension_nights', '7') }}" class="form-control-clean text-xs" style="max-width: 120px;">
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Request deadline') }}<span class="hint">{{ __('Hours before check-out when guests may still request an extension. 0 = until check-out.') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" max="720" name="settings[extension_deadline_hours]" value="{{ $val('extension_deadline_hours', '6') }}" class="form-control-clean text-xs" style="max-width: 120px;">
                            <span class="text-xs text-slate-400">{{ __('hours') }}</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Require staff approval') }}</label>
                        <select name="settings[extension_requires_approval]" class="form-control-clean text-xs" style="max-width: 160px;">
                            <option value="1" @selected($val('extension_requires_approval', '1') === '1')>{{ __('Yes') }}</option>
                            <option value="0" @selected($val('extension_requires_approval', '1') === '0')>{{ __('No') }}</option>
                        </select>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Allow same-day extension') }}</label>
                        <select name="settings[extension_allow_same_day]" class="form-control-clean text-xs" style="max-width: 160px;">
                            <option value="1" @selected($val('extension_allow_same_day', '1') === '1')>{{ __('Yes') }}</option>
                            <option value="0" @selected($val('extension_allow_same_day', '1') === '0')>{{ __('No') }}</option>
                        </select>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Allow when original payment is pending') }}</label>
                        <select name="settings[extension_allow_pending_payment]" class="form-control-clean text-xs" style="max-width: 160px;">
                            <option value="0" @selected($val('extension_allow_pending_payment', '0') === '0')>{{ __('No') }}</option>
                            <option value="1" @selected($val('extension_allow_pending_payment', '0') === '1')>{{ __('Yes') }}</option>
                        </select>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Allow with outstanding booking balance') }}</label>
                        <select name="settings[extension_allow_partial]" class="form-control-clean text-xs" style="max-width: 160px;">
                            <option value="0" @selected($val('extension_allow_partial', '0') === '0')>{{ __('No') }}</option>
                            <option value="1" @selected($val('extension_allow_partial', '0') === '1')>{{ __('Yes') }}</option>
                        </select>
                    </div>
                </div>
                <input type="hidden" name="settings[schedule_requests_enabled]" value="0">
                <h2 class="fm-title text-base mt-6 mb-2">{{ __('Early check-in & late check-out') }}</h2>
                <div class="fm-panel">
                    <p class="text-xs text-slate-500 mb-0">{{ __('This guest add-on is retired. Guests can still change rooms and extend a stay from Modify Booking; early check-in and late check-out are no longer offered.') }}</p>
                </div>
            @elseif($tab === 'arrivals')
                <h1 class="fm-title">{{ __('Arrivals') }}</h1>
                <p class="fm-lead">{{ __('Getting guests checked in before they reach the desk.') }}</p>
                <div class="fm-panel">
                    <div class="fm-row">
                        <label>{{ __('Pre-check-in links') }}<span class="hint">{{ __('Guests arriving soon get an online check-in link.') }}</span></label>
                        <label class="flex items-center gap-2 text-sm text-slate-600 mb-0">
                            <input type="hidden" name="settings[precheckin_links]" value="0">
                            <input type="checkbox" name="settings[precheckin_links]" value="1" @checked($on('precheckin_links'))>
                            {{ __('Send automatically') }}
                        </label>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Send links this far ahead') }}</label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" max="30" name="settings[precheckin_days]" value="{{ $val('precheckin_days', '2') }}" class="form-control-clean text-xs" style="max-width: 120px;">
                            <span class="text-xs text-slate-400">{{ __('days') }}</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Access details') }}<span class="hint">{{ __('Door notes, parking, and Wi-Fi.') }}</span></label>
                        <label class="flex items-center gap-2 text-sm text-slate-600 mb-0">
                            <input type="hidden" name="settings[precheckin_required]" value="0">
                            <input type="checkbox" name="settings[precheckin_required]" value="1" @checked($on('precheckin_required'))>
                            {{ __('Release only after pre-check-in') }}
                        </label>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Access instructions') }}</label>
                        <textarea name="settings[access_instructions]" rows="3" class="form-control-clean text-xs" placeholder="{{ __('Access instructions') }}">{{ $val('access_instructions') }}</textarea>
                    </div>
                </div>
            @elseif($tab === 'holds')
                <h1 class="fm-title">{{ __('Holds & selling') }}</h1>
                <p class="fm-lead">{{ __('How long unpaid bookings and extension holds stay reserved before the system releases them automatically.') }}</p>
                <div class="fm-panel">
                    <div class="fm-row">
                        <label>{{ __('Enable automatic expiration') }}</label>
                        <select name="settings[auto_expiration_enabled]" class="form-control-clean text-xs" style="max-width: 160px;">
                            <option value="1" @selected($val('auto_expiration_enabled', '1') === '1')>{{ __('Yes') }}</option>
                            <option value="0" @selected($val('auto_expiration_enabled', '1') === '0')>{{ __('No') }}</option>
                        </select>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Booking payment deadline') }}<span class="hint">{{ __('Minutes before a pending online booking expires. Falls back to the legacy hold setting if left blank.') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" name="settings[booking_payment_deadline_minutes]" value="{{ $val('booking_payment_deadline_minutes', $val('hold_minutes', '120')) }}" class="form-control-clean text-xs" style="max-width: 120px;">
                            <span class="text-xs text-slate-400">min</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Legacy hold (fallback)') }}</label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" name="settings[hold_minutes]" value="{{ $val('hold_minutes', '120') }}" class="form-control-clean text-xs" style="max-width: 120px;">
                            <span class="text-xs text-slate-400">min</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Extension payment deadline') }}</label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" name="settings[extension_payment_deadline_minutes]" value="{{ $val('extension_payment_deadline_minutes', '30') }}" class="form-control-clean text-xs" style="max-width: 120px;">
                            <span class="text-xs text-slate-400">min</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Extension approval deadline') }}<span class="hint">{{ __('For unpaid cash-on-arrival extension requests waiting for staff. Paid requests awaiting approval are not auto-expired.') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" name="settings[extension_approval_deadline_minutes]" value="{{ $val('extension_approval_deadline_minutes', '1440') }}" class="form-control-clean text-xs" style="max-width: 120px;">
                            <span class="text-xs text-slate-400">min</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Temporary accommodation hold') }}</label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" name="settings[temporary_hold_minutes]" value="{{ $val('temporary_hold_minutes', $val('hold_minutes', '120')) }}" class="form-control-clean text-xs" style="max-width: 120px;">
                            <span class="text-xs text-slate-400">min</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Reminder before expiration') }}</label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" name="settings[expiration_reminder_minutes]" value="{{ $val('expiration_reminder_minutes', '15') }}" class="form-control-clean text-xs" style="max-width: 120px;">
                            <span class="text-xs text-slate-400">min</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Final reminder before expiration') }}</label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" name="settings[expiration_final_reminder_minutes]" value="{{ $val('expiration_final_reminder_minutes', '5') }}" class="form-control-clean text-xs" style="max-width: 120px;">
                            <span class="text-xs text-slate-400">min</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Grace period') }}<span class="hint">{{ __('Extra minutes after the deadline before the scheduler expires a request (helps delayed payment webhooks).') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" name="settings[expiration_grace_minutes]" value="{{ $val('expiration_grace_minutes', '2') }}" class="form-control-clean text-xs" style="max-width: 120px;">
                            <span class="text-xs text-slate-400">min</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('No-show grace') }}<span class="hint">{{ __('After check-in time, wait this long before marking a no-show.') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" name="settings[noshow_grace_minutes]" value="{{ $val('noshow_grace_minutes', '60') }}" class="form-control-clean text-xs" style="max-width: 120px;">
                            <span class="text-xs text-slate-400">min</span>
                        </div>
                    </div>
                </div>
            @elseif($tab === 'requests')
                <h1 class="fm-title">{{ __('Guest requests') }}</h1>
                <p class="fm-lead">{{ __('How long a guest request may stay open before it is overdue.') }}</p>
                <div class="fm-panel">
                    @foreach(['request_urgent_min' => ['Urgent', '15'], 'request_high_min' => ['High', '30'], 'request_medium_min' => ['Medium', '60'], 'request_low_min' => ['Low', '240']] as $key => [$label, $default])
                        <div class="fm-row">
                            <label>{{ __($label) }}</label>
                            <div class="flex items-center gap-2">
                                <input type="number" min="1" name="settings[{{ $key }}]" value="{{ $val($key, $default) }}" class="form-control-clean text-xs" style="max-width: 120px;">
                                <span class="text-xs text-slate-400">{{ __('min') }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @elseif($tab === 'engine')
                <h1 class="fm-title">{{ __('Booking engine') }}</h1>
                <p class="fm-lead">{{ __('How stays can be sold on the website and at the desk.') }}</p>
                <div class="fm-panel">
                    <div class="fm-row">
                        <label>{{ __('Hourly stays') }}</label>
                        <label class="flex items-center gap-2 text-sm text-slate-600 mb-0">
                            <input type="hidden" name="settings[hourly_stays_enabled]" value="0">
                            <input type="checkbox" name="settings[hourly_stays_enabled]" value="1" @checked($on('hourly_stays_enabled', '1'))>
                            {{ __('Allow booking by the hour') }}
                        </label>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Minimum nights') }}<span class="hint">{{ __('For overnight stays. Hourly stays are not affected.') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="1" name="settings[min_nights]" value="{{ $val('min_nights', '1') }}" class="form-control-clean text-xs" style="max-width: 120px;">
                            <span class="text-xs text-slate-400">{{ __('nights') }}</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Down payment') }}<span class="hint">{{ __('Percent asked when a method allows a partial payment. 0 means full payment.') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" max="100" name="settings[down_payment_percent]" value="{{ $val('down_payment_percent', '50') }}" class="form-control-clean text-xs" style="max-width: 120px;">
                            <span class="text-xs text-slate-400">%</span>
                        </div>
                    </div>
                </div>
            @elseif($tab === 'privacy')
                <h1 class="fm-title">{{ __('Privacy & data') }}</h1>
                <p class="fm-lead">{{ __('How long guest records stay, and what a guest can ask for.') }}</p>
                <div class="fm-panel">
                    <div class="fm-row">
                        <label>{{ __('Keep booking records') }}</label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="1" name="settings[data_retention_months]" value="{{ $val('data_retention_months', '24') }}" class="form-control-clean text-xs" style="max-width: 120px;">
                            <span class="text-xs text-slate-400">{{ __('months') }}</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Guest copy of their data') }}</label>
                        <label class="flex items-center gap-2 text-sm text-slate-600 mb-0">
                            <input type="hidden" name="settings[guest_data_export]" value="0">
                            <input type="checkbox" name="settings[guest_data_export]" value="1" @checked($on('guest_data_export', '1'))>
                            {{ __('Guests may request a copy of their account and bookings') }}
                        </label>
                    </div>
                </div>
            @elseif($tab === 'notices')
                <h1 class="fm-title">{{ __('Notifications') }}</h1>
                <p class="fm-lead">{{ __('What the resort desk is told about as it happens.') }}</p>
                <div class="fm-panel">
                    <div class="fm-row">
                        <label>{{ __('New reservation') }}</label>
                        <label class="flex items-center gap-2 text-sm text-slate-600 mb-0">
                            <input type="hidden" name="settings[notify_new_booking]" value="0">
                            <input type="checkbox" name="settings[notify_new_booking]" value="1" @checked($on('notify_new_booking', '1'))>
                            {{ __('Notify when a guest books') }}
                        </label>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Payment proof') }}</label>
                        <label class="flex items-center gap-2 text-sm text-slate-600 mb-0">
                            <input type="hidden" name="settings[notify_payment_proof]" value="0">
                            <input type="checkbox" name="settings[notify_payment_proof]" value="1" @checked($on('notify_payment_proof', '1'))>
                            {{ __('Notify when a guest uploads a receipt') }}
                        </label>
                    </div>
                </div>
            @endif

            <div class="mt-4">
                <button type="submit" class="btn-ocean text-xs">{{ __('Save settings') }}</button>
            </div>
        </form>

        @if($tab === 'appearance')
        <script>
            (function () {
                var select = document.getElementById('adminTheme');
                if (!select) return;
                var stored = 'light';
                try { stored = localStorage.getItem('talisayTheme') || 'light'; } catch (e) {}
                select.value = stored;
                function apply(theme) {
                    try { localStorage.setItem('talisayTheme', theme); } catch (e) {}
                    var dark = theme === 'dark' || (theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                    if (dark) document.documentElement.setAttribute('data-theme', 'dark');
                    else document.documentElement.removeAttribute('data-theme');
                }
                select.addEventListener('change', function () { apply(select.value); });
                if (stored === 'system') {
                    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () { apply('system'); });
                }
            })();
        </script>
        @endif
    </div>
</div>
@endsection
