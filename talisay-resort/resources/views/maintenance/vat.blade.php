@php
    $taxConfig = $taxConfig ?? app(\App\Services\Tax\TaxConfigurationService::class)->current();
    $taxHistory = $taxHistory ?? collect();
    $vatSummary = $vatSummary ?? ['gross' => 0, 'vat_deducted' => 0, 'net_sales' => 0, 'discounts_total' => 0, 'count' => 0];
    $discountRows = $discountRows ?? collect();
    $activeDiscountRows = $discountRows->filter(fn($d) => $d->isCurrentlyValid())->values();
    $isVat = $taxConfig->registration_type === \App\Models\TaxConfiguration::TYPE_VAT;
    $rateValue = (float) ($taxConfig->vat_rate ?? 12);
    $rateClean = rtrim(rtrim(number_format($rateValue, 2), '0'), '.');
    $isInclusive = $taxConfig->pricing_method !== \App\Models\TaxConfiguration::METHOD_EXCLUSIVE;
    $openDiscountCreate = $errors->any() && old('_fm_form') === 'discount' && !old('editing_id');
    $openDiscountEdit = $errors->any() && old('editing_id');
    $activeTab = ($openDiscountCreate || $openDiscountEdit)
        ? 'discounts'
        : (($activeTab ?? (request()->query('tab') === 'discounts' ? 'discounts' : 'vat')));
@endphp

<style>
    .vat-shell {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .vat-tabs-bar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        border-bottom: 1px solid var(--admin-line, #e2e8f0);
        padding-bottom: 0.65rem;
    }

    .vat-tabs {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        background: var(--admin-bg, #f1f5f9);
        padding: 0.28rem;
        border-radius: 12px;
        border: 1px solid var(--admin-line, #e2e8f0);
    }

    .vat-tab-btn {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        padding: 0.48rem 0.95rem;
        border-radius: 9px;
        border: 0;
        background: transparent;
        color: var(--admin-muted, #64748b);
        font-size: 0.82rem;
        font-weight: 700;
        cursor: pointer;
        transition: all .15s ease;
    }

    .vat-tab-btn:hover {
        color: var(--admin-ink, #0f172a);
    }

    .vat-tab-btn.is-active {
        background: var(--admin-surface, #ffffff);
        color: var(--admin-blue, #0284c7);
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08);
    }

    .vat-tab-count {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 20px;
        height: 20px;
        padding: 0 6px;
        border-radius: 999px;
        font-size: 0.7rem;
        font-weight: 800;
        background: rgba(2, 132, 199, 0.12);
        color: var(--admin-blue, #0284c7);
    }

    html[data-theme="dark"] .vat-tabs {
        background: #141b24;
        border-color: #26303d;
    }

    html[data-theme="dark"] .vat-tab-btn.is-active {
        background: #1e293b;
        color: #38bdf8;
    }

    .vat-card {
        background: var(--admin-surface, #ffffff);
        border: 1px solid var(--admin-line, #e2e8f0);
        border-radius: 14px;
        overflow: hidden;
    }

    .vat-card-head {
        padding: 1rem 1.25rem;
        border-bottom: 1px solid var(--admin-line, #e2e8f0);
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
    }

    .vat-card-head h2 {
        margin: 0;
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--admin-ink, #0f172a);
    }

    .vat-card-head p {
        margin: 0.2rem 0 0;
        font-size: 0.78rem;
        color: var(--admin-muted, #64748b);
    }

    .vat-card-body {
        padding: 1.25rem;
        display: flex;
        flex-direction: column;
        gap: 1.25rem;
    }

    .vat-section-title {
        font-size: 0.72rem;
        font-weight: 800;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--admin-muted, #64748b);
        margin: 0 0 0.75rem;
    }

    .vat-grid-3 {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 1rem;
    }

    .vat-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 1rem;
    }

    @media (max-width: 900px) {

        .vat-grid-3,
        .vat-grid-2 {
            grid-template-columns: 1fr;
        }
    }

    .vat-field {
        display: flex;
        flex-direction: column;
        gap: 0.38rem;
        min-width: 0;
    }

    .vat-field label {
        font-size: 0.78rem;
        font-weight: 650;
        color: var(--admin-ink, #0f172a);
        margin: 0;
        display: block;
    }

    .vat-field .vat-input,
    .vat-field .vat-select,
    .vat-field .vat-textarea {
        display: block;
        width: 100% !important;
        max-width: 100% !important;
        min-height: 40px;
        padding: 0.5rem 0.75rem;
        font-size: 0.84rem;
        color: var(--admin-ink, #0f172a);
        background: var(--admin-surface, #ffffff);
        border: 1px solid var(--admin-line, #cbd5e1);
        border-radius: 10px;
        outline: none;
        transition: border-color .15s ease, box-shadow .15s ease;
    }

    .vat-field .vat-textarea {
        min-height: 76px;
        resize: vertical;
    }

    .vat-field .vat-input:focus,
    .vat-field .vat-select:focus,
    .vat-field .vat-textarea:focus {
        border-color: var(--admin-blue, #0284c7);
        box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.14);
    }

    .vat-field small {
        font-size: 0.72rem;
        color: var(--admin-muted, #64748b);
        line-height: 1.35;
    }

    .vat-divider {
        border: 0;
        border-top: 1px solid var(--admin-line, #e2e8f0);
        margin: 0;
    }

    .vat-preview {
        background: linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%);
        border: 1px solid var(--admin-line, #e2e8f0);
        border-radius: 12px;
        padding: 1rem 1.1rem;
    }

    html[data-theme="dark"] .vat-preview {
        background: #141b24;
    }

    .vat-preview-top {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        margin-bottom: 0.85rem;
    }

    .vat-preview-top strong {
        font-size: 0.82rem;
        font-weight: 750;
        color: var(--admin-ink, #0f172a);
    }

    .vat-sample-controls {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.75rem;
    }

    .vat-sample-wrap {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        font-size: 0.76rem;
        color: var(--admin-muted, #64748b);
    }

    .vat-sample-wrap input,
    .vat-sample-wrap select {
        padding: 0.28rem 0.55rem;
        border-radius: 8px;
        border: 1px solid var(--admin-line, #cbd5e1);
        background: var(--admin-surface, #ffffff);
        color: var(--admin-ink, #0f172a);
        font-size: 0.8rem;
        font-weight: 700;
    }

    .vat-sample-wrap input {
        width: 110px;
        text-align: right;
    }

    .vat-preview-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 0.75rem;
    }

    @media (max-width: 960px) {
        .vat-preview-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 600px) {
        .vat-preview-grid {
            grid-template-columns: 1fr;
        }
    }

    .vat-metric {
        background: var(--admin-surface, #ffffff);
        border: 1px solid var(--admin-line, #e2e8f0);
        border-radius: 10px;
        padding: 0.75rem 0.9rem;
    }

    .vat-metric span {
        display: block;
        font-size: 0.72rem;
        color: var(--admin-muted, #64748b);
        font-weight: 600;
    }

    .vat-metric strong {
        display: block;
        margin-top: 0.2rem;
        font-size: 1.1rem;
        font-weight: 800;
        color: var(--admin-ink, #0f172a);
    }

    .vat-metric.is-disc strong {
        color: #0284c7;
    }

    .vat-metric.is-vat strong {
        color: #d97706;
    }

    .vat-metric.is-net strong {
        color: #059669;
    }

    .vat-metric em {
        display: block;
        margin-top: 0.15rem;
        font-style: normal;
        font-size: 0.7rem;
        color: var(--admin-muted, #64748b);
    }

    .vat-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        padding-top: 0.25rem;
    }

    .vat-badge-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.28rem 0.65rem;
        border-radius: 999px;
        font-size: 0.72rem;
        font-weight: 700;
        background: #ecfdf5;
        color: #065f46;
        border: 1px solid #a7f3d0;
    }

    html[data-theme="dark"] .vat-badge-pill {
        background: rgba(16, 185, 129, 0.16);
        color: #6ee7b7;
        border-color: rgba(16, 185, 129, 0.32);
    }
</style>

<div class="vat-shell">
    <div class="res-head" style="margin-bottom: 0;">
        <div>
            <h1 class="fm-title mb-1">
                {{ $activeTab === 'discounts' ? __('Discounts') : __('VAT / Tax') }}
            </h1>
            <p class="fm-lead mb-0">
                {{ $activeTab === 'discounts'
    ? __('Manage Senior Citizen, PWD, seasonal, and promotional discounts. Discounts are deducted from subtotal first, then VAT is computed on the discounted amount (BIR compliant).')
    : __('Configure Philippine 12% VAT rules, pricing method, and business details shown on guest receipts.') }}
            </p>
        </div>
        <div class="res-head-actions" id="fmDiscountHeaderAction" @if($activeTab !== 'discounts') style="display:none;"
        @endif>
            <button type="button" class="btn-ocean" data-bs-toggle="modal" data-bs-target="#createDiscountModal">
                <i class="bi bi-plus-lg"></i>
                <span>{{ __('Add discount') }}</span>
            </button>
        </div>
    </div>

    @if(session('vat_update_summary'))
        @php $vu = session('vat_update_summary'); @endphp
        <div class="rounded-2xl border border-emerald-300 bg-emerald-50 px-4 py-3.5 text-sm text-emerald-900 shadow-sm">
            <div class="flex items-start gap-3">
                <i class="bi bi-check-circle-fill text-emerald-600 text-lg mt-0.5"></i>
                <div class="space-y-1">
                    <div class="font-bold">{{ __('VAT Configuration Updated Successfully') }}</div>
                    <div class="text-xs text-emerald-800">
                        <strong>{{ __('Changes applied:') }}</strong> {{ $vu['summary'] ?? '' }}
                    </div>
                    <div class="text-xs text-emerald-700">
                        {{ __('Updated by') }} <strong>{{ $vu['actor'] ?? 'Administrator' }}</strong> {{ __('on') }}
                        <strong>{{ $vu['at'] ?? now()->format('m/d/Y · g:i A') }}</strong>
                        · {{ __('Active rule:') }} <strong>{{ $vu['registration'] ?? '' }} · {{ $vu['rate'] ?? '' }} ·
                            {{ $vu['method'] ?? '' }}</strong>
                    </div>
                </div>
            </div>
        </div>
    @elseif(session('success'))
        <div class="fm-alert-success">{{ session('success') }}</div>
    @endif
    @if(isset($errors) && $errors->any() && !$openDiscountCreate && !$openDiscountEdit)
        <div class="fm-alert-error">{{ $errors->first() }}</div>
    @endif

    {{-- ==================== TAB 1: VAT / TAX ==================== --}}
    <div id="vatTabPane" role="tabpanel" aria-labelledby="tabBtnVat" class="vat-shell" @if($activeTab !== 'vat') hidden
    @endif>
        <div class="unit-stats dash-stats">
            <div>
                <span>{{ __('Registration') }}</span>
                <strong class="{{ $isVat ? 'is-good' : '' }}">{{ $taxConfig->registrationLabel() }}</strong>
                <em>{{ $isVat ? __('Active on new bookings & receipts') : __('No VAT applied') }}</em>
            </div>
            <div>
                <span>{{ __('VAT Rate') }}</span>
                <strong>{{ $rateClean }}%</strong>
                <em>{{ $isInclusive ? __('Auto-deducted from booking total') : __('Added on top of subtotal') }}</em>
            </div>
            <div>
                <span>{{ __('Auto-Deducted VAT') }}</span>
                <strong
                    class="{{ ($vatSummary['vat_deducted'] ?? 0) > 0 ? 'is-warn' : '' }}">₱{{ number_format((float) ($vatSummary['vat_deducted'] ?? 0), 2) }}</strong>
                <em>{{ __('Output VAT across :n bookings', ['n' => $vatSummary['count'] ?? 0]) }}</em>
            </div>
            <div>
                <span>{{ __('Net Booking Sales') }}</span>
                <strong class="is-good">₱{{ number_format((float) ($vatSummary['net_sales'] ?? 0), 2) }}</strong>
                <em>{{ __('Gross ₱:g · Discounts ₱:d', ['g' => number_format((float) ($vatSummary['gross'] ?? 0), 2), 'd' => number_format((float) ($vatSummary['discounts_total'] ?? 0), 2)]) }}</em>
            </div>
        </div>

        <section class="vat-card">
            <div class="vat-card-head">
                <div>
                    <h2>{{ __('Tax & Auto-Deduction Settings') }}</h2>
                    <p>{{ __('Standard PH resort mode (VAT-inclusive) keeps advertised prices unchanged and automatically deducts 12% VAT from every booking.') }}
                    </p>
                </div>
                <span class="vat-badge-pill">
                    <i class="bi bi-shield-check"></i>
                    <span>{{ $isVat ? ($isInclusive ? 'Auto-deduct ' . $rateClean . '% VAT' : 'Add +' . $rateClean . '% VAT') : 'Non-VAT' }}</span>
                </span>
            </div>

            <form method="POST" action="{{ route('settings.tax.save') }}" id="fmVatForm" class="vat-card-body">
                @csrf
                @method('PUT')
                <input type="hidden" name="return_to" value="maintenance">

                <div>
                    <p class="vat-section-title">{{ __('1. VAT Rate & Calculation Rule') }}</p>
                    <div class="vat-grid-3">
                        <div class="vat-field">
                            <label for="fmTaxName">{{ __('Tax Name') }}</label>
                            <input type="text" id="fmTaxName" name="tax_name"
                                value="{{ old('tax_name', $taxConfig->tax_name ?: 'VAT') }}" class="vat-input" required>
                        </div>
                        <div class="vat-field">
                            <label for="fmRegType">{{ __('Registration Type') }}</label>
                            <select id="fmRegType" name="registration_type" class="vat-select" required>
                                <option value="vat" @selected(old('registration_type', $taxConfig->registration_type) === 'vat')>{{ __('VAT-Registered (12% VAT)') }}
                                </option>
                                <option value="non_vat" @selected(old('registration_type', $taxConfig->registration_type) === 'non_vat')>{{ __('Non-VAT (No VAT charged)') }}
                                </option>
                                <option value="other" @selected(old('registration_type', $taxConfig->registration_type) === 'other')>{{ __('Other / VAT-Exempt') }}</option>
                            </select>
                        </div>
                        <div class="vat-field">
                            <label for="fmVatRate">{{ __('VAT Rate (%)') }}</label>
                            <input type="number" id="fmVatRate" name="vat_rate" step="0.01" min="0" max="100"
                                value="{{ old('vat_rate', $taxConfig->vat_rate ?? 12) }}" class="vat-input" required>
                        </div>
                    </div>

                    <div class="vat-grid-2" style="margin-top: 1rem;">
                        <div class="vat-field">
                            <label for="fmPricingMethod">{{ __('Booking VAT Rule') }}</label>
                            <select id="fmPricingMethod" name="pricing_method" class="vat-select" required>
                                <option value="inclusive" @selected(old('pricing_method', $taxConfig->pricing_method) === 'inclusive')>
                                    {{ __('VAT-inclusive — Auto-deduct 12% VAT from booking total (PH Standard)') }}
                                </option>
                                <option value="exclusive" @selected(old('pricing_method', $taxConfig->pricing_method) === 'exclusive')>
                                    {{ __('VAT-exclusive — Add 12% VAT on top of booking subtotal') }}
                                </option>
                            </select>
                            <small>{{ __('PH resorts use VAT-inclusive pricing (DTI/BIR compliant): guests pay the posted rate and 12% VAT is automatically deducted into Output VAT.') }}</small>
                        </div>
                        <div class="vat-field">
                            <label for="fmEffectiveFrom">{{ __('Effective Date') }}</label>
                            <input type="date" id="fmEffectiveFrom" name="effective_from"
                                value="{{ old('effective_from', optional($taxConfig->effective_from)->format('Y-m-d') ?? now()->toDateString()) }}"
                                class="vat-input">
                            <small>{{ __('Applies to all bookings made on or after this date.') }}</small>
                        </div>
                    </div>
                </div>

                <hr class="vat-divider">

                <div>
                    <p class="vat-section-title">{{ __('2. Business Details Shown on Client Receipt') }}</p>
                    <div class="vat-grid-3">
                        <div class="vat-field">
                            <label for="fmBizName">{{ __('Business Name') }}</label>
                            <input type="text" id="fmBizName" name="business_name"
                                value="{{ old('business_name', $taxConfig->business_name ?: setting('resort_name', 'Talisay Beach Resort')) }}"
                                class="vat-input">
                        </div>
                        <div class="vat-field">
                            <label for="fmTin">{{ __('BIR TIN (optional)') }}</label>
                            <input type="text" id="fmTin" name="tin" value="{{ old('tin', $taxConfig->tin) }}"
                                class="vat-input" placeholder="BIR TIN">
                        </div>
                        <div class="vat-field">
                            <label for="fmBizAddress">{{ __('Business Address') }}</label>
                            <input type="text" id="fmBizAddress" name="business_address"
                                value="{{ old('business_address', $taxConfig->business_address ?: setting('resort_address', 'Barangay Maslug, Baybay City, Leyte')) }}"
                                class="vat-input">
                        </div>
                    </div>

                    <div class="vat-field" style="margin-top: 1rem;">
                        <label for="fmTaxNotes">{{ __('Audit Notes (optional)') }}</label>
                        <textarea id="fmTaxNotes" name="notes" rows="2" class="vat-textarea"
                            placeholder="{{ __('Reason for update or BIR registration note') }}">{{ old('notes', $taxConfig->notes) }}</textarea>
                    </div>
                </div>

                <div class="vat-preview">
                    <div class="vat-preview-top">
                        <strong><i
                                class="bi bi-calculator me-1"></i>{{ __('Live Booking Tax & Discount Preview') }}</strong>
                        <div class="vat-sample-controls">
                            <label class="vat-sample-wrap">
                                <span>{{ __('Sample price (₱):') }}</span>
                                <input type="number" id="fmSampleAmt" value="2000" min="1" step="50">
                            </label>
                            <label class="vat-sample-wrap">
                                <span>{{ __('Test discount:') }}</span>
                                <select id="fmSampleDiscount">
                                    <option value="">{{ __('No discount') }}</option>
                                    @foreach($activeDiscountRows as $disc)
                                        <option value="{{ $disc->id }}" data-type="{{ $disc->type }}"
                                            data-value="{{ (float) $disc->value }}"
                                            data-min="{{ (float) $disc->min_amount }}"
                                            data-label="{{ $disc->name }} ({{ $disc->formattedValue() }})">
                                            {{ $disc->name }} ({{ $disc->formattedValue() }})
                                        </option>
                                    @endforeach
                                </select>
                            </label>
                        </div>
                    </div>
                    <div class="vat-preview-grid">
                        <div class="vat-metric is-disc">
                            <span id="fmPrevDiscLabel">{{ __('Discount') }}</span>
                            <strong id="fmPrevDisc">₱0.00</strong>
                            <em id="fmPrevDiscNote">{{ __('Deducted before VAT') }}</em>
                        </div>
                        <div class="vat-metric">
                            <span>{{ __('Guest Pays (Total)') }}</span>
                            <strong id="fmPrevTotal">₱2,000.00</strong>
                            <em id="fmPrevTotalNote">{{ __('Posted booking price') }}</em>
                        </div>
                        <div class="vat-metric is-vat">
                            <span id="fmPrevVatLabel">{{ __('Included VAT (12%)') }}</span>
                            <strong id="fmPrevVat">₱214.29</strong>
                            <em id="fmPrevVatNote">{{ __('Formula: Net ÷ 1.12 × 12%') }}</em>
                        </div>
                        <div class="vat-metric is-net">
                            <span>{{ __('Net Resort Revenue (VATable Sales)') }}</span>
                            <strong id="fmPrevTaxable">₱1,785.71</strong>
                            <em>{{ __('Kept by resort after VAT') }}</em>
                        </div>
                    </div>
                </div>

                <div id="fmVatDiffBanner"
                    class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-900" hidden>
                    <div class="flex items-center justify-between gap-2 mb-1.5">
                        <strong class="flex items-center gap-1.5 text-amber-900"><i
                                class="bi bi-arrow-left-right"></i>{{ __('Pending VAT Update Preview (Not Yet Saved)') }}</strong>
                        <span
                            class="px-2 py-0.5 rounded-full bg-amber-200/80 text-amber-900 font-bold text-[11px]">{{ __('Unsaved Changes') }}</span>
                    </div>
                    <ul id="fmVatDiffList" class="m-0 pl-4 space-y-0.5 font-medium"></ul>
                </div>

                <div class="vat-actions">
                    <span
                        class="text-xs text-slate-500">{{ __('Saving creates a new versioned record with an audit trail so past booking receipts stay unchanged.') }}</span>
                    <button type="button" id="fmVatReviewBtn" class="btn-ocean">
                        <i class="bi bi-check2-circle"></i>
                        <span>{{ __('Review & Save VAT Update') }}</span>
                    </button>
                </div>
            </form>
        </section>

        {{-- Visible VAT Update Confirmation Modal --}}
        <div class="modal fade" id="confirmVatUpdateModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content manual-modal">
                    <div class="manual-head">
                        <div>
                            <h5>{{ __('Confirm VAT Rate Update') }}</h5>
                            <p>{{ __('Review the exact before & after changes before applying to new bookings.') }}</p>
                        </div>
                        <button type="button" class="manual-close" data-bs-dismiss="modal"
                            aria-label="{{ __('Close') }}">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                    <div class="modal-body space-y-3 text-sm">
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 space-y-1.5 text-xs">
                            <div class="font-bold text-slate-700 uppercase tracking-wider text-[11px]">
                                {{ __('Changes Summary') }}
                            </div>
                            <ul id="fmVatModalDiffList" class="m-0 pl-4 space-y-1 text-slate-800 font-semibold"></ul>
                        </div>
                        <div class="rounded-xl border border-sky-200 bg-sky-50 p-3 text-xs text-sky-900">
                            <div class="font-bold mb-1">{{ __('Sample ₱1,500.00 Booking After Update:') }}</div>
                            <div id="fmVatModalSample"></div>
                        </div>
                        <div id="fmVatSavingState"
                            class="hidden rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-xs font-bold text-emerald-800 flex items-center gap-2">
                            <span class="spinner-border spinner-border-sm text-emerald-600" role="status"
                                aria-hidden="true"></span>
                            <span>{{ __('Applying VAT update and recording audit history...') }}</span>
                        </div>
                    </div>
                    <div class="manual-foot">
                        <button type="button" class="btn-secondary-clean"
                            data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="button" id="fmVatConfirmSubmitBtn" class="btn-ocean">
                            <i class="bi bi-shield-check"></i>
                            <span>{{ __('Confirm & Apply Update') }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <section class="vat-card">
            <div class="vat-card-head">
                <div>
                    <h2>{{ __('VAT Configuration History') }}</h2>
                    <p>{{ __('Full visible audit trail of every VAT rate update, who applied it, and what changed.') }}
                    </p>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table-clean">
                    <thead>
                        <tr>
                            <th>{{ __('Updated On') }}</th>
                            <th>{{ __('Updated By') }}</th>
                            <th>{{ __('Effective') }}</th>
                            <th>{{ __('Rate & Rule') }}</th>
                            <th>{{ __('Changes Made / Notes') }}</th>
                            <th>{{ __('Status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($taxHistory as $row)
                            <tr>
                                <td class="text-xs text-slate-600">
                                    {{ $row->created_at ? $row->created_at->timezone(config('app.timezone'))->format('m/d/Y · g:i A') : '—' }}
                                </td>
                                <td class="text-xs font-semibold text-slate-700">
                                    {{ $row->creator?->name ?: __('System / Admin') }}
                                </td>
                                <td>{{ $row->effective_from ? \Carbon\Carbon::parse($row->effective_from)->format('m/d/Y') : '—' }}
                                </td>
                                <td>
                                    <strong>{{ $row->registrationLabel() }} ·
                                        {{ rtrim(rtrim(number_format((float) $row->vat_rate, 2), '0'), '.') }}%</strong>
                                    <div class="text-[11px] text-slate-500">
                                        {{ $row->pricing_method === 'inclusive' ? __('Inclusive (Total ÷ 1.12)') : __('Exclusive (+12% on top)') }}
                                    </div>
                                </td>
                                <td class="text-xs text-slate-600">
                                    @if($row->change_summary)
                                        <div class="font-semibold text-slate-800">{{ $row->change_summary }}</div>
                                    @endif
                                    @if($row->notes)
                                        <div class="text-[11px] text-slate-500">{{ $row->notes }}</div>
                                    @endif
                                    @if(!$row->change_summary && !$row->notes)
                                        —
                                    @endif
                                </td>
                                <td>
                                    <span class="{{ $row->is_active ? 'fm-status-on' : 'fm-status-off' }}">
                                        {{ $row->is_active ? __('Active') : __('Superseded') }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-slate-400 text-center py-4">
                                    {{ __('No saved VAT history yet.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- ==================== TAB 2: DISCOUNTS ==================== --}}
    <div id="discountsTabPane" role="tabpanel" aria-labelledby="tabBtnDiscounts" class="vat-shell" @if($activeTab !== 'discounts') hidden @endif>
        <div class="fm-table-wrap">
            <div class="table-responsive">
                <table class="table-clean">
                    <thead>
                        <tr>
                            <th>{{ __('Discount') }}</th>
                            <th>{{ __('Code') }}</th>
                            <th>{{ __('Rate / Amount') }}</th>
                            <th>{{ __('Applies to') }}</th>
                            <th>{{ __('Validity') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($discountRows as $row)
                            <tr>
                                <td>
                                    <strong>{{ $row->name }}</strong>
                                    @if($row->requires_id)
                                        <div class="text-[11px] text-sky-700 font-semibold">
                                            {{ __('Valid ID required') }} · {{ $row->requiredIdSummary() }}
                                        </div>
                                    @endif
                                    @if($row->description)
                                        <div class="text-[11px] text-slate-500">
                                            {{ \Illuminate\Support\Str::limit($row->description, 70) }}
                                        </div>
                                    @endif
                                </td>
                                <td>{!! $row->code ? '<code class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-xs font-bold">' . e($row->code) . '</code>' : '<span class="text-slate-400">—</span>' !!}
                                </td>
                                <td>
                                    <strong class="text-emerald-700">{{ $row->formattedValue() }}</strong>
                                    @if((float) $row->min_amount > 0)
                                        <div class="text-[11px] text-slate-500">{{ __('Min') }}
                                            ₱{{ number_format((float) $row->min_amount, 2) }}</div>
                                    @endif
                                </td>
                                <td>
                                    {{ $row->appliesToLabel() }}
                                    <div class="text-[11px] text-slate-500">
                                        {{ $row->scopeLabel() }}@if($row->cottage_proportional) · Cottages: per-guest @endif
                                        @if($row->max_discount_amount) · Cap
                                        ₱{{ number_format((float) $row->max_discount_amount, 2) }}@endif
                                    </div>
                                </td>
                                <td class="text-xs text-slate-600">
                                    @if($row->valid_from || $row->valid_until)
                                        {{ $row->valid_from ? $row->valid_from->format('m/d/Y') : __('Any') }} –
                                        {{ $row->valid_until ? $row->valid_until->format('m/d/Y') : __('No expiry') }}
                                    @else
                                        {{ __('Always valid') }}
                                    @endif
                                </td>
                                <td><span
                                        class="{{ $row->is_active ? 'fm-status-on' : 'fm-status-off' }}">{{ $row->is_active ? __('Active') : __('Inactive') }}</span>
                                </td>
                                <td>
                                    <div class="fm-table-actions">
                                        <button type="button" class="btn-secondary-clean text-xs" style="width:auto;"
                                            data-bs-toggle="modal"
                                            data-bs-target="#editDiscountModal-{{ $row->id }}">{{ __('Edit') }}</button>
                                        <form action="{{ route('maintenance.destroy', ['discounts', $row->id]) }}"
                                            method="POST" onsubmit="return confirm('Remove this discount?')">
                                            @csrf @method('DELETE')
                                            <button type="submit"
                                                class="font-semibold text-rose-600 bg-transparent border-0 p-0 text-xs">{{ __('Remove') }}</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-slate-400">
                                    {{ __('Nothing saved here yet. Use Add discount to create one.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Create Discount Modal --}}
    <div class="modal fade" id="createDiscountModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered unit-modal-dialog">
            <div class="modal-content manual-modal unit-modal-content">
                <form method="POST" action="{{ route('maintenance.store', 'discounts') }}" class="unit-modal-form">
                    @csrf
                    <input type="hidden" name="_fm_form" value="discount">
                    <div class="manual-head">
                        <div>
                            <h5>{{ __('Add discount') }}</h5>
                            <p>{{ __('Active discounts appear on both Manual Booking and Guest Booking forms right away.') }}
                            </p>
                        </div>
                        <button type="button" class="manual-close" data-bs-dismiss="modal"
                            aria-label="{{ __('Close') }}">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                    <div class="modal-body unit-modal-body">
                        @if($openDiscountCreate)
                            <div class="unit-modal-error" role="alert">{{ $errors->first() }}</div>
                        @endif
                        @include('maintenance.fields', ['row' => null, 'section' => 'discounts'])
                    </div>
                    <div class="manual-foot">
                        <button type="button" class="btn-secondary-clean"
                            data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="submit" class="btn-ocean">{{ __('Save') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Edit Discount Modals --}}
    @foreach($discountRows as $row)
        <div class="modal fade" id="editDiscountModal-{{ $row->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered unit-modal-dialog">
                <div class="modal-content manual-modal unit-modal-content">
                    <form method="POST" action="{{ route('maintenance.update', ['discounts', $row->id]) }}"
                        class="unit-modal-form">
                        @csrf @method('PUT')
                        <input type="hidden" name="_fm_form" value="discount">
                        <input type="hidden" name="editing_id" value="{{ $row->id }}">
                        <div class="manual-head">
                            <div>
                                <h5>{{ __('Edit discount') }}</h5>
                                <p>{{ __('Update this discount and save your changes.') }}</p>
                            </div>
                            <button type="button" class="manual-close" data-bs-dismiss="modal"
                                aria-label="{{ __('Close') }}">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                        <div class="modal-body unit-modal-body">
                            @if($errors->any() && (int) old('editing_id') === (int) $row->id)
                                <div class="unit-modal-error" role="alert">{{ $errors->first() }}</div>
                            @endif
                            @include('maintenance.fields', ['row' => $row, 'section' => 'discounts'])
                        </div>
                        <div class="manual-foot">
                            <button type="button" class="btn-secondary-clean"
                                data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                            <button type="submit" class="btn-ocean">{{ __('Save changes') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endforeach
</div>

<script>
    (function () {
        const tabBtns = document.querySelectorAll('[data-vat-tab]');
        const vatPane = document.getElementById('vatTabPane');
        const discPane = document.getElementById('discountsTabPane');
        const discHeaderBtn = document.getElementById('fmDiscountHeaderAction');

        function setTab(tab) {
            const isDisc = tab === 'discounts';
            if (vatPane) vatPane.hidden = isDisc;
            if (discPane) discPane.hidden = !isDisc;
            if (discHeaderBtn) discHeaderBtn.style.display = isDisc ? '' : 'none';
            tabBtns.forEach((btn) => {
                const active = btn.dataset.vatTab === tab;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            try {
                const url = new URL(window.location.href);
                if (isDisc) {
                    url.searchParams.set('tab', 'discounts');
                } else {
                    url.searchParams.delete('tab');
                }
                window.history.replaceState({}, '', url.toString());
            } catch (e) { }
        }

        tabBtns.forEach((btn) => {
            btn.addEventListener('click', () => setTab(btn.dataset.vatTab));
        });

        const form = document.getElementById('fmVatForm');
        const reg = document.getElementById('fmRegType');
        const rate = document.getElementById('fmVatRate');
        const method = document.getElementById('fmPricingMethod');
        const eff = document.getElementById('fmEffectiveFrom');
        const tin = document.getElementById('fmTin');
        const sampleInput = document.getElementById('fmSampleAmt');
        const sampleDiscount = document.getElementById('fmSampleDiscount');
        const diffBanner = document.getElementById('fmVatDiffBanner');
        const diffList = document.getElementById('fmVatDiffList');
        const reviewBtn = document.getElementById('fmVatReviewBtn');
        const confirmBtn = document.getElementById('fmVatConfirmSubmitBtn');
        const modalEl = document.getElementById('confirmVatUpdateModal');
        const modalDiffList = document.getElementById('fmVatModalDiffList');
        const modalSample = document.getElementById('fmVatModalSample');
        const savingState = document.getElementById('fmVatSavingState');
        if (!reg || !rate || !method) return;

        const initial = {
            reg: reg.value,
            rate: parseFloat(rate.value) || 0,
            method: method.value,
            eff: eff?.value || '',
            tin: (tin?.value || '').trim(),
        };

        const money = (n) => '₱' + Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const regName = (v) => v === 'vat' ? 'VAT-Registered' : (v === 'other' ? 'Other / Exempt' : 'Non-VAT');
        const methodName = (v) => v === 'exclusive' ? 'VAT-Exclusive (+Added on top)' : 'VAT-Inclusive (Extracted via ÷ 1.12)';

        function computeSample(amount, r, isVat, isExcl, discOpt) {
            let discount = 0;
            let discNote = 'No discount selected';
            if (discOpt && discOpt.value) {
                const minAmt = parseFloat(discOpt.dataset.min || '0') || 0;
                const val = parseFloat(discOpt.dataset.value || '0') || 0;
                if (amount >= minAmt) {
                    discount = discOpt.dataset.type === 'fixed'
                        ? Math.min(amount, val)
                        : Math.round(amount * (Math.min(100, val) / 100) * 100) / 100;
                    discNote = (discOpt.dataset.label || 'Discount') + ' applied';
                } else {
                    discNote = 'Requires min ' + money(minAmt);
                }
            }
            const netAfterDiscount = Math.max(0, Math.round((amount - discount) * 100) / 100);
            let taxable = netAfterDiscount, vat = 0, total = netAfterDiscount;
            if (isVat && isExcl) {
                taxable = netAfterDiscount;
                vat = Math.round(netAfterDiscount * (r / 100) * 100) / 100;
                total = Math.round((netAfterDiscount + vat) * 100) / 100;
            } else if (isVat) {
                taxable = Math.round((netAfterDiscount / (1 + r / 100)) * 100) / 100;
                vat = Math.round((netAfterDiscount - taxable) * 100) / 100;
                total = netAfterDiscount;
            }
            return { discount, discNote, netAfterDiscount, taxable, vat, total };
        }

        function collectDiffs() {
            const diffs = [];
            const curRate = parseFloat(rate.value) || 0;
            if (reg.value !== initial.reg) diffs.push('Registration: ' + regName(initial.reg) + ' → ' + regName(reg.value));
            if (curRate !== initial.rate) diffs.push('VAT Rate: ' + initial.rate + '% → ' + curRate + '%');
            if (method.value !== initial.method) diffs.push('Booking VAT Rule: ' + methodName(initial.method) + ' → ' + methodName(method.value));
            if (eff && eff.value !== initial.eff) diffs.push('Effective Date: ' + (initial.eff || '—') + ' → ' + (eff.value || '—'));
            if (tin && tin.value.trim() !== initial.tin) diffs.push('BIR TIN: ' + (initial.tin || 'None') + ' → ' + (tin.value.trim() || 'None'));
            return diffs;
        }

        function updatePreview() {
            const sample = Math.max(0, parseFloat(sampleInput?.value) || 2000);
            const r = Math.max(0, parseFloat(rate.value) || 0);
            const isVat = reg.value === 'vat' && r > 0;
            const isExcl = method.value === 'exclusive';
            method.disabled = !isVat;

            const discOpt = sampleDiscount?.selectedOptions?.[0] || null;
            const { discount, discNote, netAfterDiscount, taxable, vat, total } = computeSample(sample, r, isVat, isExcl, discOpt);

            document.getElementById('fmPrevDisc').textContent = discount > 0 ? ('−' + money(discount)) : '₱0.00';
            document.getElementById('fmPrevDiscNote').textContent = discNote;
            document.getElementById('fmPrevTotal').textContent = money(total);
            document.getElementById('fmPrevTotalNote').textContent = isVat
                ? (isExcl
                    ? 'Net (' + money(netAfterDiscount) + ') + ' + r + '% VAT (' + money(vat) + ')'
                    : (discount > 0 ? 'Gross ' + money(sample) + ' − ' + money(discount) + ' (incl. ' + r + '% VAT)' : 'Posted price (includes ' + r + '% VAT)'))
                : (discount > 0 ? 'Gross ' + money(sample) + ' − ' + money(discount) + ' (Non-VAT)' : 'No VAT applied');
            document.getElementById('fmPrevVatLabel').textContent = isVat
                ? (isExcl ? 'Added VAT (' + r + '%)' : 'Included VAT (' + r + '% of VATable Sales)')
                : 'VAT (0%)';
            document.getElementById('fmPrevVat').textContent = isVat
                ? (isExcl ? '+' + money(vat) : money(vat))
                : '₱0.00';
            document.getElementById('fmPrevVatNote').textContent = isVat
                ? (isExcl ? 'Formula: ' + money(taxable) + ' × ' + r + '% = ' + money(vat) : 'Formula: ' + money(netAfterDiscount) + ' ÷ ' + (1 + r / 100).toFixed(2) + ' = ' + money(taxable) + ' · × ' + r + '% = ' + money(vat))
                : 'Non-VAT';
            document.getElementById('fmPrevTaxable').textContent = money(taxable);

            const diffs = collectDiffs();
            if (diffBanner && diffList) {
                diffBanner.hidden = diffs.length === 0;
                diffList.innerHTML = diffs.map((d) => '<li>' + d + '</li>').join('');
            }
        }

        reviewBtn?.addEventListener('click', function () {
            if (!form.reportValidity()) return;
            const diffs = collectDiffs();
            const r = Math.max(0, parseFloat(rate.value) || 0);
            const isVat = reg.value === 'vat' && r > 0;
            const isExcl = method.value === 'exclusive';
            const s = computeSample(1500, r, isVat, isExcl, null);

            if (modalDiffList) {
                modalDiffList.innerHTML = diffs.length
                    ? diffs.map((d) => '<li>' + d + '</li>').join('')
                    : '<li>Confirming current settings (' + regName(reg.value) + ' · ' + r + '% · ' + methodName(method.value) + ')</li>';
            }
            if (modalSample) {
                modalSample.innerHTML = isVat
                    ? 'VATable Sales: <strong>' + money(s.taxable) + '</strong> · ' + r + '% VAT: <strong>' + money(s.vat) + '</strong> · Guest Total: <strong>' + money(s.total) + '</strong>'
                    : 'Non-VAT: Guest Total <strong>' + money(s.total) + '</strong> (₱0.00 VAT)';
            }
            savingState?.classList.add('hidden');
            if (confirmBtn) confirmBtn.disabled = false;

            if (modalEl && window.bootstrap) {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            } else {
                method.disabled = false;
                form.submit();
            }
        });

        confirmBtn?.addEventListener('click', function () {
            confirmBtn.disabled = true;
            savingState?.classList.remove('hidden');
            method.disabled = false;
            form.submit();
        });

        reg.addEventListener('change', updatePreview);
        rate.addEventListener('input', updatePreview);
        method.addEventListener('change', updatePreview);
        eff?.addEventListener('change', updatePreview);
        tin?.addEventListener('input', updatePreview);
        sampleInput?.addEventListener('input', updatePreview);
        sampleDiscount?.addEventListener('change', updatePreview);
        updatePreview();
    })();
</script>
@if($openDiscountCreate || $openDiscountEdit)
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            @if($openDiscountCreate)
                const createModal = document.getElementById('createDiscountModal');
                if (createModal && window.bootstrap) bootstrap.Modal.getOrCreateInstance(createModal).show();
            @endif
                @if($openDiscountEdit)
                    const editModal = document.getElementById('editDiscountModal-' + @json((string) old('editing_id')));
                    if (editModal && window.bootstrap) bootstrap.Modal.getOrCreateInstance(editModal).show();
                @endif
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    });
    </script>
@endif