@php
    $taxConfig = $taxConfig ?? app(\App\Services\Tax\TaxConfigurationService::class)->current();
    $taxHistory = $taxHistory ?? collect();
    $vatSummary = $vatSummary ?? ['gross' => 0, 'vat_deducted' => 0, 'net_sales' => 0, 'count' => 0];
    $isVat = $taxConfig->registration_type === \App\Models\TaxConfiguration::TYPE_VAT;
    $rateValue = (float) ($taxConfig->vat_rate ?? 12);
    $rateClean = rtrim(rtrim(number_format($rateValue, 2), '0'), '.');
    $isInclusive = $taxConfig->pricing_method !== \App\Models\TaxConfiguration::METHOD_EXCLUSIVE;
@endphp

<style>
    .vat-shell { display: flex; flex-direction: column; gap: 1rem; }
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
        .vat-grid-3, .vat-grid-2 { grid-template-columns: 1fr; }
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
    .vat-sample-wrap {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        font-size: 0.76rem;
        color: var(--admin-muted, #64748b);
    }
    .vat-sample-wrap input {
        width: 110px;
        padding: 0.28rem 0.55rem;
        border-radius: 8px;
        border: 1px solid var(--admin-line, #cbd5e1);
        background: var(--admin-surface, #ffffff);
        color: var(--admin-ink, #0f172a);
        font-size: 0.8rem;
        font-weight: 700;
        text-align: right;
    }
    .vat-preview-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 0.75rem;
    }
    @media (max-width: 720px) {
        .vat-preview-grid { grid-template-columns: 1fr; }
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
        font-size: 1.15rem;
        font-weight: 800;
        color: var(--admin-ink, #0f172a);
    }
    .vat-metric.is-vat strong { color: #d97706; }
    .vat-metric.is-net strong { color: #059669; }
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
            <h1 class="fm-title mb-1">{{ __('VAT / Tax Configuration') }}</h1>
            <p class="fm-lead mb-0">{{ __('Configure Philippine 12% VAT auto-deduction for bookings, financial reports, and client receipts.') }}</p>
        </div>
    </div>

    @if(session('success'))
        <div class="fm-alert-success">{{ session('success') }}</div>
    @endif
    @if(isset($errors) && $errors->any())
        <div class="fm-alert-error">{{ $errors->first() }}</div>
    @endif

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
            <strong class="{{ ($vatSummary['vat_deducted'] ?? 0) > 0 ? 'is-warn' : '' }}">₱{{ number_format((float) ($vatSummary['vat_deducted'] ?? 0), 2) }}</strong>
            <em>{{ __('Output VAT across :n bookings', ['n' => $vatSummary['count'] ?? 0]) }}</em>
        </div>
        <div>
            <span>{{ __('Net Booking Sales') }}</span>
            <strong class="is-good">₱{{ number_format((float) ($vatSummary['net_sales'] ?? 0), 2) }}</strong>
            <em>{{ __('Gross ₱:g less VAT', ['g' => number_format((float) ($vatSummary['gross'] ?? 0), 2)]) }}</em>
        </div>
    </div>

    <section class="vat-card">
        <div class="vat-card-head">
            <div>
                <h2>{{ __('Tax & Auto-Deduction Settings') }}</h2>
                <p>{{ __('Standard PH resort mode (VAT-inclusive) keeps advertised prices unchanged and automatically deducts 12% VAT from every booking.') }}</p>
            </div>
            <span class="vat-badge-pill">
                <i class="bi bi-shield-check"></i>
                <span>{{ $isVat ? ($isInclusive ? 'Auto-deduct '.$rateClean.'% VAT' : 'Add +'.$rateClean.'% VAT') : 'Non-VAT' }}</span>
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
                        <input type="text" id="fmTaxName" name="tax_name" value="{{ old('tax_name', $taxConfig->tax_name ?: 'VAT') }}" class="vat-input" required>
                    </div>
                    <div class="vat-field">
                        <label for="fmRegType">{{ __('Registration Type') }}</label>
                        <select id="fmRegType" name="registration_type" class="vat-select" required>
                            <option value="vat" @selected(old('registration_type', $taxConfig->registration_type) === 'vat')>{{ __('VAT-Registered (12% VAT)') }}</option>
                            <option value="non_vat" @selected(old('registration_type', $taxConfig->registration_type) === 'non_vat')>{{ __('Non-VAT (No VAT charged)') }}</option>
                            <option value="other" @selected(old('registration_type', $taxConfig->registration_type) === 'other')>{{ __('Other / VAT-Exempt') }}</option>
                        </select>
                    </div>
                    <div class="vat-field">
                        <label for="fmVatRate">{{ __('VAT Rate (%)') }}</label>
                        <input type="number" id="fmVatRate" name="vat_rate" step="0.01" min="0" max="100" value="{{ old('vat_rate', $taxConfig->vat_rate ?? 12) }}" class="vat-input" required>
                    </div>
                </div>

                <div class="vat-grid-2" style="margin-top: 1rem;">
                    <div class="vat-field">
                        <label for="fmPricingMethod">{{ __('Booking VAT Rule') }}</label>
                        <select id="fmPricingMethod" name="pricing_method" class="vat-select" required>
                            <option value="inclusive" @selected(old('pricing_method', $taxConfig->pricing_method) === 'inclusive')>{{ __('VAT-inclusive — Auto-deduct 12% VAT from booking total (PH Standard)') }}</option>
                            <option value="exclusive" @selected(old('pricing_method', $taxConfig->pricing_method) === 'exclusive')>{{ __('VAT-exclusive — Add 12% VAT on top of booking subtotal') }}</option>
                        </select>
                        <small>{{ __('PH resorts use VAT-inclusive pricing (DTI/BIR compliant): guests pay the posted rate and 12% VAT is automatically deducted into Output VAT.') }}</small>
                    </div>
                    <div class="vat-field">
                        <label for="fmEffectiveFrom">{{ __('Effective Date') }}</label>
                        <input type="date" id="fmEffectiveFrom" name="effective_from" value="{{ old('effective_from', optional($taxConfig->effective_from)->format('Y-m-d') ?? now()->toDateString()) }}" class="vat-input">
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
                        <input type="text" id="fmBizName" name="business_name" value="{{ old('business_name', $taxConfig->business_name ?: setting('resort_name', 'Talisay Beach Resort')) }}" class="vat-input">
                    </div>
                    <div class="vat-field">
                        <label for="fmTin">{{ __('BIR TIN (optional)') }}</label>
                        <input type="text" id="fmTin" name="tin" value="{{ old('tin', $taxConfig->tin) }}" class="vat-input" placeholder="000-000-000-000">
                    </div>
                    <div class="vat-field">
                        <label for="fmBizAddress">{{ __('Business Address') }}</label>
                        <input type="text" id="fmBizAddress" name="business_address" value="{{ old('business_address', $taxConfig->business_address ?: setting('resort_address', 'Barangay Maslug, Baybay City, Leyte')) }}" class="vat-input">
                    </div>
                </div>

                <div class="vat-field" style="margin-top: 1rem;">
                    <label for="fmTaxNotes">{{ __('Audit Notes (optional)') }}</label>
                    <textarea id="fmTaxNotes" name="notes" rows="2" class="vat-textarea" placeholder="{{ __('Reason for update or BIR registration note') }}">{{ old('notes', $taxConfig->notes) }}</textarea>
                </div>
            </div>

            <div class="vat-preview">
                <div class="vat-preview-top">
                    <strong><i class="bi bi-calculator me-1"></i>{{ __('Live Booking Auto-Deduction Preview') }}</strong>
                    <label class="vat-sample-wrap">
                        <span>{{ __('Sample booking price (₱):') }}</span>
                        <input type="number" id="fmSampleAmt" value="1000" min="1" step="50">
                    </label>
                </div>
                <div class="vat-preview-grid">
                    <div class="vat-metric">
                        <span>{{ __('Guest Pays (Gross Total)') }}</span>
                        <strong id="fmPrevTotal">₱1,000.00</strong>
                        <em id="fmPrevTotalNote">{{ __('Posted booking price') }}</em>
                    </div>
                    <div class="vat-metric is-vat">
                        <span id="fmPrevVatLabel">{{ __('Auto-Deducted VAT (12%)') }}</span>
                        <strong id="fmPrevVat">−₱107.14</strong>
                        <em id="fmPrevVatNote">{{ __('Formula: Total − (Total ÷ 1.12)') }}</em>
                    </div>
                    <div class="vat-metric is-net">
                        <span>{{ __('Net Resort Revenue (VATable Sales)') }}</span>
                        <strong id="fmPrevTaxable">₱892.86</strong>
                        <em>{{ __('Kept by resort after VAT') }}</em>
                    </div>
                </div>
            </div>

            <div class="vat-actions">
                <span class="text-xs text-slate-500">{{ __('Saving creates a new version so past booking receipts stay unchanged.') }}</span>
                <button type="submit" class="btn-ocean">
                    <i class="bi bi-check2-circle"></i>
                    <span>{{ __('Save VAT Settings') }}</span>
                </button>
            </div>
        </form>
    </section>

    <section class="vat-card">
        <div class="vat-card-head">
            <div>
                <h2>{{ __('VAT Configuration History') }}</h2>
                <p>{{ __('Audit trail of tax rules applied across bookings.') }}</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table-clean">
                <thead>
                    <tr>
                        <th>{{ __('Effective') }}</th>
                        <th>{{ __('Registration') }}</th>
                        <th>{{ __('Rate') }}</th>
                        <th>{{ __('Rule') }}</th>
                        <th>{{ __('TIN') }}</th>
                        <th>{{ __('Status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($taxHistory as $row)
                        <tr>
                            <td>{{ $row->effective_from ? \Carbon\Carbon::parse($row->effective_from)->format('M/j/y') : '—' }}</td>
                            <td><strong>{{ $row->registrationLabel() }}</strong></td>
                            <td>{{ rtrim(rtrim(number_format((float) $row->vat_rate, 2), '0'), '.') }}%</td>
                            <td>{{ $row->pricing_method === 'inclusive' ? __('Inclusive (Auto-deducted)') : __('Exclusive (+Added)') }}</td>
                            <td>{{ $row->tin ?: '—' }}</td>
                            <td>
                                <span class="{{ $row->is_active ? 'fm-status-on' : 'fm-status-off' }}">
                                    {{ $row->is_active ? __('Active') : __('Previous') }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-slate-400 text-center py-4">{{ __('No saved VAT history yet.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>

<script>
(function () {
    const reg = document.getElementById('fmRegType');
    const rate = document.getElementById('fmVatRate');
    const method = document.getElementById('fmPricingMethod');
    const sampleInput = document.getElementById('fmSampleAmt');
    if (!reg || !rate || !method) return;

    const money = (n) => '₱' + Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function updatePreview() {
        const sample = Math.max(0, parseFloat(sampleInput?.value) || 1000);
        const r = Math.max(0, parseFloat(rate.value) || 0);
        const isVat = reg.value === 'vat' && r > 0;
        const isExcl = method.value === 'exclusive';
        method.disabled = !isVat;

        let taxable = sample, vat = 0, total = sample;
        if (isVat && isExcl) {
            taxable = sample;
            vat = Math.round(sample * (r / 100) * 100) / 100;
            total = Math.round((sample + vat) * 100) / 100;
        } else if (isVat) {
            taxable = Math.round((sample / (1 + r / 100)) * 100) / 100;
            vat = Math.round((sample - taxable) * 100) / 100;
            total = sample;
        }

        document.getElementById('fmPrevTotal').textContent = money(total);
        document.getElementById('fmPrevTotalNote').textContent = isVat
            ? (isExcl ? 'Subtotal + ' + r + '% VAT' : 'Advertised price (VAT included)')
            : 'No VAT applied';
        document.getElementById('fmPrevVatLabel').textContent = isVat
            ? (isExcl ? 'Added VAT (' + r + '%)' : 'Auto-Deducted VAT (' + r + '%)')
            : 'VAT (0%)';
        document.getElementById('fmPrevVat').textContent = isVat
            ? (isExcl ? '+' + money(vat) : '−' + money(vat))
            : '₱0.00';
        document.getElementById('fmPrevVatNote').textContent = isVat
            ? (isExcl ? 'Formula: Subtotal × ' + (r / 100).toFixed(2) : 'Formula: Total − (Total ÷ ' + (1 + r / 100).toFixed(2) + ')')
            : 'Non-VAT';
        document.getElementById('fmPrevTaxable').textContent = money(taxable);
    }

    reg.addEventListener('change', updatePreview);
    rate.addEventListener('input', updatePreview);
    method.addEventListener('change', updatePreview);
    sampleInput?.addEventListener('input', updatePreview);
    updatePreview();
})();
</script>
