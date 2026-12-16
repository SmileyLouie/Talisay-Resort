@extends('layouts.app')

@php
    $settingsMode = ($settingsMode ?? 'settings') === 'utilities' ? 'utilities' : 'settings';
    $isUtilities = $settingsMode === 'utilities';
@endphp

@section('title', ($isUtilities ? __('Utilities') : __('Settings')).' - Talisay Smart Tourism')

@section('content')
@php
    $allTabs = [
        'appearance' => ['Appearance', 'bi-palette', 'You'],
        'resort'    => ['Resort profile', 'bi-building', 'Property'],
        'property'  => ['Booking rules', 'bi-calendar-check', 'Property'],
        'downpayment' => ['Down Payment Policy', 'bi-wallet2', 'Property'],
        'resort_policies' => ['Stay, House & Privacy Policies', 'bi-shield-check', 'Property'],
        'hours'     => ['Hours & capacity', 'bi-sun', 'Property'],
        'arrivals'  => ['Arrivals', 'bi-box-arrow-in-right', 'Property'],
        'holds'     => ['Holds & selling', 'bi-hourglass', 'Property'],
        'requests'  => ['Guest requests', 'bi-inboxes', 'Operations'],
        'engine'    => ['Booking engine', 'bi-calendar2-week', 'Operations'],
        'policies'  => ['Cancellation & policies', 'bi-file-earmark-text', 'Operations'],
        'privacy'   => ['Privacy & data', 'bi-shield-lock', 'Operations'],
        'notices'   => ['Notifications', 'bi-bell', 'Operations'],
    ];
    if (auth()->user()?->isAdmin()) {
        $allTabs['history'] = ['Activity history', 'bi-clock-history', 'Operations'];
    }
    $utilityKeys = \App\Http\Controllers\WebControllers::UTILITY_TABS;
    $tabs = array_filter(
        $allTabs,
        fn ($key) => $isUtilities ? in_array($key, $utilityKeys, true) : ! in_array($key, $utilityKeys, true),
        ARRAY_FILTER_USE_KEY
    );
    $navGroups = $isUtilities ? ['Property'] : ['You', 'Operations'];
    $defaultTab = $isUtilities ? 'resort' : 'appearance';
    $tab = request('tab', $defaultTab);
    if (! array_key_exists($tab, $tabs)) {
        $tab = $defaultTab;
    }
    $val = fn (string $key, $default = '') => old('settings.'.$key, $settings[$key] ?? $default);
    $on = fn (string $key, string $default = '0') => (string) $val($key, $default) === '1';
@endphp

<div class="{{ $isUtilities ? 'fm-page' : 'fm-shell' }}">
    @unless($isUtilities)
    <nav class="fm-nav" aria-label="{{ __('Settings') }}">
        <a href="{{ route('admin.dashboard') }}" class="fm-nav-back">
            <i class="bi bi-arrow-left"></i>
            <span>{{ __('Back to dashboard') }}</span>
        </a>
        @foreach($navGroups as $group)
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
    @endunless

    <div class="{{ $isUtilities ? 'fm-main' : '' }}">
        @if($errors->any())
            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ $errors->first() }}</div>
        @endif
        @if($tab === 'history' && auth()->user()?->isAdmin())
            @include('settings.partials.history')
        @else
        <form method="POST" action="{{ route('settings.save') }}">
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
                        <input type="text" id="setResortName" name="settings[resort_name]" value="{{ $val('resort_name', 'Talisay Beach Resort') }}" class="form-control-clean" maxlength="120" required>
                    </div>
                    <div class="fm-row">
                        <label for="setResortAddress">{{ __('Address') }}</label>
                        <input type="text" id="setResortAddress" name="settings[resort_address]" value="{{ $val('resort_address', 'Purok 2, Barangay Maslug, Baybay City, Leyte') }}" class="form-control-clean" maxlength="255" required>
                    </div>
                    <div class="fm-row">
                        <label for="setContactPhone">{{ __('Phone') }}</label>
                        <input type="tel" id="setContactPhone" name="settings[contact_phone]" value="{{ $val('contact_phone', '') }}" class="form-control-clean" maxlength="20">
                    </div>
                    <div class="fm-row">
                        <label for="setPublicHotline">{{ __('Public hotline') }}<span class="hint">{{ __('Shown on the website footer and Terms page. Leave blank to use the phone above.') }}</span></label>
                        <input type="tel" id="setPublicHotline" name="settings[public_hotline]" value="{{ $val('public_hotline', '') }}" class="form-control-clean" maxlength="20" placeholder="Mobile number">
                    </div>
                    <div class="fm-row">
                        <label for="setContactEmail">{{ __('Email') }}</label>
                        <input type="email" id="setContactEmail" name="settings[contact_email]" value="{{ $val('contact_email', '') }}" class="form-control-clean" maxlength="120">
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
                        <input type="time" name="settings[check_in_time]" value="{{ $val('check_in_time', '14:00') }}" class="form-control-clean text-xs" required>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Check-out') }}<span class="hint">{{ __('Rooms and cottages should be clear by this time.') }}</span></label>
                        <input type="time" name="settings[check_out_time]" value="{{ $val('check_out_time', '12:00') }}" class="form-control-clean text-xs" required>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Free admission age for children') }}<span class="hint">{{ __('Children at or below this age stay/enter free of charge. Shown to guests on booking and Terms.') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" max="17" step="1" name="settings[child_free_max_age]" value="{{ $val('child_free_max_age', '7') }}" class="form-control-clean text-xs" style="max-width: 120px;" required>
                            <span class="text-xs text-slate-400">{{ __('years old and below') }}</span>
                        </div>
                    </div>
                </div>
            @elseif($tab === 'downpayment')
                <h1 class="fm-title">{{ __('Payment & Down Payment Policy') }}</h1>
                <p class="fm-lead">{!! __('Edit the down payment rules and payment policy shown to guests before payment, on checkout, and on the :link page.', ['link' => '<a href="'.\App\Support\PortalSites::clientUrl('/terms').'#payment" target="_blank" rel="noopener">'.e(__('Terms & Conditions')).'</a>']) !!}</p>
                @if(session('success'))
                    <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('success') }}</div>
                @endif
                <div class="fm-panel">
                    <div class="fm-row">
                        <label>{{ __('Enable down payment policy') }}<span class="hint">{{ __('Show the down payment requirement before paying and offer Down Payment vs. Full Payment options.') }}</span></label>
                        <label class="flex items-center gap-2 text-sm text-slate-600 mb-0">
                            <input type="hidden" name="settings[down_payment_required]" value="0">
                            <input type="checkbox" name="settings[down_payment_required]" value="1" @checked($on('down_payment_required', '1'))>
                            {{ __('Require / display down payment policy') }}
                        </label>
                    </div>
                    <div class="fm-row">
                        <label for="dpPercentInput">{{ __('Down payment percentage') }}<span class="hint">{{ __('Standard resort requirement is 50%. Guests can choose this down payment or Full Payment.') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" id="dpPercentInput" min="0" max="100" step="1" name="settings[down_payment_percent]" value="{{ $val('down_payment_percent', '50') }}" class="form-control-clean text-xs" style="max-width: 120px;" required>
                            <span class="text-xs text-slate-400">%</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Flexible custom amount') }}<span class="hint">{{ __('Allow guests to pay any amount from the minimum % up to 100% full payment.') }}</span></label>
                        <label class="flex items-center gap-2 text-sm text-slate-600 mb-0">
                            <input type="hidden" name="settings[down_payment_allow_custom]" value="0">
                            <input type="checkbox" name="settings[down_payment_allow_custom]" value="1" @checked($on('down_payment_allow_custom', '1'))>
                            {{ __('Allow custom amount above minimum %') }}
                        </label>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Per-category minimum % (optional)') }}<span class="hint">{{ __('Leave blank to inherit the default percentage above.') }}</span></label>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 w-full">
                            <input type="number" min="0" max="100" step="1" name="settings[down_payment_percent_room]" value="{{ $val('down_payment_percent_room') }}" placeholder="{{ __('Rooms (%)') }}" class="form-control-clean text-xs">
                            <input type="number" min="0" max="100" step="1" name="settings[down_payment_percent_cottage]" value="{{ $val('down_payment_percent_cottage') }}" placeholder="{{ __('Cottages (%)') }}" class="form-control-clean text-xs">
                            <input type="number" min="0" max="100" step="1" name="settings[down_payment_percent_exclusive]" value="{{ $val('down_payment_percent_exclusive') }}" placeholder="{{ __('Exclusive (%)') }}" class="form-control-clean text-xs">
                        </div>
                    </div>
                    <div class="fm-row">
                        <label for="dpTitleInput">{{ __('Policy heading') }}<span class="hint">{{ __('Title displayed on the guest payment policy banner and Terms page.') }}</span></label>
                        <input type="text" id="dpTitleInput" name="settings[down_payment_policy_title]" value="{{ $val('down_payment_policy_title', \App\Support\BookingRules::downPaymentPolicyTitle()) }}" class="form-control-clean text-xs" maxlength="120">
                    </div>
                    <div class="fm-row">
                        <label for="dpNoticeInput">{{ __('Pre-payment summary notice') }}<span class="hint">{{ __('Shown to customers before making a payment. Leave blank for the default text. You may use {percent}.') }}</span></label>
                        <textarea id="dpNoticeInput" name="settings[down_payment_policy_notice]" rows="3" maxlength="1000" class="form-control-clean text-xs">{{ $val('down_payment_policy_notice') }}</textarea>
                    </div>
                    <div class="fm-row">
                        <label for="dpBalanceInput">{{ __('Remaining balance rule') }}<span class="hint">{{ __('Explains when and how the remaining balance is settled (Pay Later).') }}</span></label>
                        <input type="text" id="dpBalanceInput" name="settings[down_payment_balance_rule]" value="{{ $val('down_payment_balance_rule', \App\Support\BookingRules::downPaymentBalanceRule()) }}" class="form-control-clean text-xs" maxlength="500">
                    </div>
                    <div class="fm-row">
                        <label for="dpRulesInput">{{ __('Payment & down payment policy rules') }}<span class="hint">{{ __('One rule per line. Leave blank to use the default rules. You may use {percent} for the down payment percentage.') }}</span></label>
                        <textarea id="dpRulesInput" name="settings[down_payment_policy_rules]" rows="6" maxlength="5000" class="form-control-clean text-xs">{{ $val('down_payment_policy_rules') }}</textarea>
                    </div>
                </div>
                <div class="mt-4 rounded-2xl border border-sky-200 bg-sky-50/70 p-4 text-xs text-sky-900">
                    <div class="font-bold uppercase tracking-wider text-[11px] text-sky-700 mb-1.5">
                        <i class="bi bi-eye me-1"></i>{{ __('Live Customer Preview (Shown Before Payment & On Terms)') }}
                    </div>
                    <div class="font-extrabold text-sm text-slate-900 mb-1">{{ \App\Support\BookingRules::downPaymentPolicyTitle() }} ({{ \App\Support\BookingRules::downPaymentPercent() }}%)</div>
                    <p class="mb-2 text-slate-700">{{ \App\Support\BookingRules::downPaymentPolicyNotice() }}</p>
                    <ul class="mb-0 pl-4 space-y-1 text-slate-700">
                        @foreach(\App\Support\BookingRules::downPaymentPolicyRules() as $dpRule)
                            <li>{{ $dpRule }}</li>
                        @endforeach
                    </ul>
                </div>
            @elseif($tab === 'resort_policies')
                <h1 class="fm-title">{{ __('Stay, House & Data Privacy Policies') }}</h1>
                <p class="fm-lead">{{ __('Manage late check-out fees, extra person charges, exclusive security deposits, resort house rules, and RA 10173 ID photo retention. Changes sync automatically to Terms & Conditions and booking snapshots.') }}</p>

                <div class="fm-panel">
                    <div class="fm-row">
                        <label>{{ __('Late check-out grace period (minutes)') }}<span class="hint">{{ __('Free grace window after 12:00 PM before hourly fees begin.') }}</span></label>
                        <input type="number" name="settings[late_checkout_grace_minutes]" min="0" max="180" value="{{ $val('late_checkout_grace_minutes', \App\Support\ResortPolicy::lateCheckoutGraceMinutes()) }}" class="form-control-clean text-xs">
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Late check-out hourly fee (₱)') }}<span class="hint">{{ __('Charged per extra hour past the grace period.') }}</span></label>
                        <input type="number" name="settings[late_checkout_hourly_fee]" step="0.01" min="0" max="100000" value="{{ $val('late_checkout_hourly_fee', \App\Support\ResortPolicy::lateCheckoutHourlyFee()) }}" class="form-control-clean text-xs">
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Full extra night cutoff time') }}<span class="hint">{{ __('Check-outs after this time are billed as a full extra night (24-hour HH:MM).') }}</span></label>
                        <input type="time" name="settings[late_checkout_full_night_after]" value="{{ $val('late_checkout_full_night_after', \App\Support\ResortPolicy::lateCheckoutFullNightAfter()) }}" class="form-control-clean text-xs">
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Extra person fee (₱ / head)') }}<span class="hint">{{ __('Optional charge per additional guest above standard unit occupancy (0 = none).') }}</span></label>
                        <input type="number" name="settings[extra_person_fee]" step="0.01" min="0" max="50000" value="{{ $val('extra_person_fee', \App\Support\ResortPolicy::extraPersonFee()) }}" class="form-control-clean text-xs">
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Exclusive full-resort security deposit (₱)') }}<span class="hint">{{ __('Refundable cash deposit collected at check-in for full-resort bookings (0 = none).') }}</span></label>
                        <input type="number" name="settings[exclusive_security_deposit]" step="0.01" min="0" max="500000" value="{{ $val('exclusive_security_deposit', \App\Support\ResortPolicy::exclusiveSecurityDeposit()) }}" class="form-control-clean text-xs">
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Pets policy') }}<span class="hint">{{ __('Allow or disallow pets on resort grounds.') }}</span></label>
                        <div class="flex items-center gap-2 text-xs font-medium text-slate-700">
                            <input type="hidden" name="settings[policy_pets_allowed]" value="0">
                            <input type="checkbox" name="settings[policy_pets_allowed]" value="1" @checked((string) $val('policy_pets_allowed', \App\Support\ResortPolicy::petsAllowed() ? '1' : '0') === '1')>
                            <span>{{ __('Pets are allowed (must be leashed and supervised)') }}</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Outside food & corkage') }}<span class="hint">{{ __('Control whether outside food/drinks are permitted and specify any corkage note.') }}</span></label>
                        <div class="space-y-2 w-full">
                            <div class="flex items-center gap-2 text-xs font-medium text-slate-700">
                                <input type="hidden" name="settings[policy_outside_food_allowed]" value="0">
                                <input type="checkbox" name="settings[policy_outside_food_allowed]" value="1" @checked((string) $val('policy_outside_food_allowed', \App\Support\ResortPolicy::outsideFoodAllowed() ? '1' : '0') === '1')>
                                <span>{{ __('Outside food and drinks are allowed') }}</span>
                            </div>
                            <input type="text" name="settings[policy_corkage_note]" maxlength="200" value="{{ $val('policy_corkage_note', \App\Support\ResortPolicy::corkageFeeNote()) }}" placeholder="{{ __('Optional corkage note (e.g., No corkage fee, or ₱200 per liquor bottle)') }}" class="form-control-clean text-xs">
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Quiet hours') }}<span class="hint">{{ __('Displayed in Resort Policies and Terms & Conditions.') }}</span></label>
                        <input type="text" name="settings[policy_quiet_hours]" maxlength="80" value="{{ $val('policy_quiet_hours', \App\Support\ResortPolicy::quietHours()) }}" placeholder="10:00 PM – 6:00 AM" class="form-control-clean text-xs">
                    </div>
                    <div class="fm-row">
                        <label>{{ __('RA 10173 ID photo retention (days)') }}<span class="hint">{{ __('Uploaded Senior/PWD/Student ID photos are automatically purged from storage this many days after check-out or cancellation (audit record & masked ID remain).') }}</span></label>
                        <input type="number" name="settings[id_proof_retention_days]" min="1" max="365" value="{{ $val('id_proof_retention_days', \App\Support\ResortPolicy::idProofRetentionDays()) }}" class="form-control-clean text-xs">
                    </div>
                </div>

                <div class="mt-4 rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 text-xs text-emerald-950">
                    <div class="flex items-center gap-2 font-bold mb-1.5">
                        <i class="bi bi-shield-check"></i>
                        <span>{{ __('Live Policy Summary (synced to Terms & Conditions)') }}</span>
                    </div>
                    <ul class="mb-2 pl-4 space-y-1 text-slate-700">
                        @foreach(\App\Support\ResortPolicy::stayAndPropertyPolicyLines() as $spLine)
                            <li>{{ $spLine }}</li>
                        @endforeach
                    </ul>
                    <p class="mb-0 text-[11.5px] font-semibold text-emerald-900">{{ \App\Support\ResortPolicy::idPrivacyNotice() }}</p>
                </div>

            @elseif($tab === 'hours')
                <h1 class="fm-title">{{ __('Hours & capacity') }}</h1>
                <p class="fm-lead">{{ __('When the resort is open, and how many visitors it takes in a day.') }}</p>
                <div class="fm-panel">
                    <div class="fm-row">
                        <label>{{ __('Opening time') }}<span class="hint">{{ __('Shown on the website. Hourly stays cannot start earlier.') }}</span></label>
                        <input type="time" name="settings[opening_time]" value="{{ $val('opening_time', '06:00') }}" class="form-control-clean text-xs" aria-label="Opening time" required>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Closing time') }}<span class="hint">{{ __('Hourly stays must end by this time.') }}</span></label>
                        <input type="time" name="settings[closing_time]" value="{{ $val('closing_time', '22:00') }}" class="form-control-clean text-xs" aria-label="Closing time" required>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Daily visitor cap') }}<span class="hint">{{ __('Most guests the resort accepts in one day. Exclusive bookings use it too.') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="1" max="10000" step="1" name="settings[daily_visitor_cap]" value="{{ $val('daily_visitor_cap', '100') }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Daily visitor cap" required>
                            <span class="text-xs text-slate-400">{{ __('guests') }}</span>
                        </div>
                    </div>
                </div>
            @elseif($tab === 'policies')
                <h1 class="fm-title">{{ __('Cancellation & policies') }}</h1>
                <p class="fm-lead">{!! __('Refund rules and resort policies. Guests see them on the booking form and the :link page.', ['link' => '<a href="'.\App\Support\PortalSites::clientUrl('/terms').'" target="_blank" rel="noopener">'.e(__('Terms & Conditions')).'</a>']) !!}</p>
                <div class="fm-panel">
                    <div class="fm-row">
                        <label>{{ __('Cancellation advance notice') }}<span class="hint">{{ __('Guests should cancel at least this many days before check-in (default: 3 days). Guests can no longer cancel once the check-in date arrives.') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="1" max="30" step="1" name="settings[cancellation_cutoff_days]" value="{{ $val('cancellation_cutoff_days', '3') }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Cancellation advance days" required>
                            <span class="text-xs text-slate-400">{{ __('days before check-in') }}</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Full refund') }}<span class="hint">{{ __('Cancelling at least this long before the stay refunds the whole payment (72 hours = 3 days).') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="1" max="720" step="1" name="settings[full_refund_hours]" value="{{ $val('full_refund_hours', '72') }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Full refund hours" required>
                            <span class="text-xs text-slate-400">{{ __('hours before') }}</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Partial refund window') }}<span class="hint">{{ __('Between this and the full-refund cutoff, the partial percent below is refunded.') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" max="719" step="1" name="settings[late_refund_hours]" value="{{ $val('late_refund_hours', '24') }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Partial refund window hours" required>
                            <span class="text-xs text-slate-400">{{ __('hours before') }}</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Partial refund') }}</label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" max="100" step="1" name="settings[late_cancellation_refund_percent]" value="{{ $val('late_cancellation_refund_percent', '50') }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Partial refund percent" required>
                            <span class="text-xs text-slate-400">%</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Last-minute refund') }}<span class="hint">{{ __('Inside the partial window. 0 means no refund.') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" max="100" step="1" name="settings[same_day_cancellation_refund]" value="{{ $val('same_day_cancellation_refund', '0') }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Last-minute refund percent" required>
                            <span class="text-xs text-slate-400">%</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Cancellation note') }}<span class="hint">{{ __('Optional. Shown under the refund rules.') }}</span></label>
                        <textarea name="settings[cancellation_policy_note]" rows="3" maxlength="2000" class="form-control-clean text-xs">{{ $val('cancellation_policy_note') }}</textarea>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Resort policies') }}<span class="hint">{{ __('One rule per line. Leave blank to use the default list.') }}</span></label>
                        <textarea name="settings[resort_policies]" rows="8" maxlength="5000" class="form-control-clean text-xs">{{ $val('resort_policies') }}</textarea>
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
                        <input type="number" min="1" max="30" step="1" name="settings[min_extension_nights]" value="{{ $val('min_extension_nights', '1') }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Minimum extension nights" required>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Maximum nights') }}</label>
                        <input type="number" min="1" max="30" step="1" name="settings[max_extension_nights]" value="{{ $val('max_extension_nights', '7') }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Maximum extension nights" required>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Request deadline') }}<span class="hint">{{ __('Hours before check-out when guests may still request an extension. 0 = until check-out.') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" max="720" step="1" name="settings[extension_deadline_hours]" value="{{ $val('extension_deadline_hours', '6') }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Request deadline hours" required>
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
                            <input type="number" min="0" max="30" step="1" name="settings[precheckin_days]" value="{{ $val('precheckin_days', '2') }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Pre-check-in days" required>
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
                        <textarea name="settings[access_instructions]" rows="3" maxlength="2000" class="form-control-clean text-xs" placeholder="{{ __('Access instructions') }}">{{ $val('access_instructions') }}</textarea>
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
                            <input type="number" min="0" max="10080" step="1" name="settings[booking_payment_deadline_minutes]" value="{{ $val('booking_payment_deadline_minutes', $val('hold_minutes', '120')) }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Booking payment deadline" required>
                            <span class="text-xs text-slate-400">min</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Legacy hold (fallback)') }}</label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" max="10080" step="1" name="settings[hold_minutes]" value="{{ $val('hold_minutes', '120') }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Legacy hold minutes" required>
                            <span class="text-xs text-slate-400">min</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Extension payment deadline') }}</label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" max="10080" step="1" name="settings[extension_payment_deadline_minutes]" value="{{ $val('extension_payment_deadline_minutes', '30') }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Extension payment deadline" required>
                            <span class="text-xs text-slate-400">min</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Extension approval deadline') }}<span class="hint">{{ __('For unpaid cash-on-arrival extension requests waiting for staff. Paid requests awaiting approval are not auto-expired.') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" max="10080" step="1" name="settings[extension_approval_deadline_minutes]" value="{{ $val('extension_approval_deadline_minutes', '1440') }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Extension approval deadline" required>
                            <span class="text-xs text-slate-400">min</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Temporary accommodation hold') }}</label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" max="10080" step="1" name="settings[temporary_hold_minutes]" value="{{ $val('temporary_hold_minutes', $val('hold_minutes', '120')) }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Temporary accommodation hold" required>
                            <span class="text-xs text-slate-400">min</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Reminder before expiration') }}</label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" max="1440" step="1" name="settings[expiration_reminder_minutes]" value="{{ $val('expiration_reminder_minutes', '15') }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Reminder minutes" required>
                            <span class="text-xs text-slate-400">min</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Final reminder before expiration') }}</label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" max="1440" step="1" name="settings[expiration_final_reminder_minutes]" value="{{ $val('expiration_final_reminder_minutes', '5') }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Final reminder minutes" required>
                            <span class="text-xs text-slate-400">min</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Grace period') }}<span class="hint">{{ __('Extra minutes after the deadline before the scheduler expires a request (helps delayed payment webhooks).') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" max="120" step="1" name="settings[expiration_grace_minutes]" value="{{ $val('expiration_grace_minutes', '2') }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Grace period minutes" required>
                            <span class="text-xs text-slate-400">min</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('No-show grace') }}<span class="hint">{{ __('After check-in time, wait this long before marking a no-show.') }}</span></label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="0" max="1440" step="1" name="settings[noshow_grace_minutes]" value="{{ $val('noshow_grace_minutes', '60') }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="No-show grace minutes" required>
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
                                <input type="number" min="1" max="10080" step="1" name="settings[{{ $key }}]" value="{{ $val($key, $default) }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="{{ $label }} deadline" required>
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
                            <input type="number" min="1" max="365" step="1" name="settings[min_nights]" value="{{ $val('min_nights', '1') }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Minimum nights" required>
                            <span class="text-xs text-slate-400">{{ __('nights') }}</span>
                        </div>
                    </div>
                    <div class="fm-row">
                        <label>{{ __('Down payment') }}<span class="hint">{{ __('Managed under Utilities → Downpayment policy so changes stay in sync across the system.') }}</span></label>
                        <a href="{{ route('utilities.index', ['tab' => 'downpayment']) }}" class="btn-secondary-clean text-xs no-underline" style="width:auto;">
                            <i class="bi bi-wallet2 me-1"></i>{{ __('Manage in Utilities') }} ({{ \App\Support\BookingRules::downPaymentEnabled() ? \App\Support\BookingRules::downPaymentPercent().'%' : __('Off') }})
                        </a>
                    </div>
                </div>
            @elseif($tab === 'privacy')
                <h1 class="fm-title">{{ __('Privacy & data') }}</h1>
                <p class="fm-lead">{{ __('How long guest records stay, and what a guest can ask for.') }}</p>
                <div class="fm-panel">
                    <div class="fm-row">
                        <label>{{ __('Keep booking records') }}</label>
                        <div class="flex items-center gap-2">
                            <input type="number" min="1" max="240" step="1" name="settings[data_retention_months]" value="{{ $val('data_retention_months', '24') }}" class="form-control-clean text-xs" style="max-width: 120px;" aria-label="Data retention months" required>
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
        @endif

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
