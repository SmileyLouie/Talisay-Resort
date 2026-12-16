@php
    $td = $termsData ?? [];
    $updatedLabel = ! empty($td['updated_at'])
        ? \Carbon\Carbon::parse($td['updated_at'])->timezone('Asia/Manila')->format('m/d/Y g:i A')
        : 'Default resort terms';
@endphp

<style>
    #termsMaintenanceForm .form-control-clean {
        width: 100%;
        display: block;
    }
</style>

<div class="res-head" style="margin-bottom: 1rem;">
    <div>
        <h1 class="fm-title mb-1">Terms &amp; Conditions</h1>
        <p class="fm-lead mb-0">
            Maintain the public Terms &amp; Conditions shown to guests on <code>/terms</code> and during checkout.
            <span class="ms-2 inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600">
                <i class="bi bi-clock-history"></i> Last updated: {{ $updatedLabel }}
            </span>
        </p>
    </div>
    <div class="res-head-actions" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
        <a href="{{ route('public.terms') }}" target="_blank" rel="noopener" class="btn-secondary-clean text-decoration-none">
            <i class="bi bi-box-arrow-up-right"></i>
            <span>View live page</span>
        </a>
        <form method="POST" action="{{ route('maintenance.terms.reset') }}"
              onsubmit="return confirm('Reset all Terms & Conditions text back to resort defaults?');"
              class="d-inline">
            @csrf
            <button type="submit" class="btn-secondary-clean">
                <i class="bi bi-arrow-counterclockwise"></i>
                <span>Reset defaults</span>
            </button>
        </form>
        <button type="submit" form="termsMaintenanceForm" class="btn-ocean">
            <i class="bi bi-check2-circle"></i>
            <span>Save Terms &amp; Conditions</span>
        </button>
    </div>
</div>

@if($errors->any())
    <div class="alert alert-danger rounded-3 text-xs mb-3">
        <ul class="mb-0 ps-3">
            @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form id="termsMaintenanceForm" method="POST" action="{{ route('maintenance.terms.save') }}" class="space-y-4">
    @csrf

    {{-- Section 1: Bookings --}}
    <div class="fm-table-wrap" style="padding: 18px 20px;">
        <div class="mb-3">
            <h2 class="text-sm font-bold text-slate-800 mb-0.5">
                <i class="bi bi-1-circle-fill text-sky-600 me-1.5"></i>1. Bookings
            </h2>
            <p class="text-xs text-slate-500 mb-0">Enter one rule per line. Leave blank to auto-generate from resort check-in/out and hold settings.</p>
        </div>
        <textarea name="terms_bookings_rules" rows="6" class="form-control-clean text-xs"
                  placeholder="One booking term per line...">{{ old('terms_bookings_rules', $td['bookings_rules'] ?? '') }}</textarea>
    </div>

    {{-- Section 2: Payments & Downpayment Policy --}}
    <div class="fm-table-wrap" style="padding: 18px 20px;">
        <div class="mb-3">
            <h2 class="text-sm font-bold text-slate-800 mb-0.5">
                <i class="bi bi-2-circle-fill text-sky-600 me-1.5"></i>2. Payments &amp; Downpayment Policy
            </h2>
            <p class="text-xs text-slate-500 mb-0">Controls both Section 2 on Terms &amp; Conditions and the Downpayment Policy shown when guests continue to payment.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
            <div class="rounded-xl border border-slate-200 p-4 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <label class="text-xs font-bold text-slate-800 mb-0">Downpayment Policy Settings</label>
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-700 mb-0">
                        <input type="hidden" name="down_payment_required" value="0">
                        <input type="checkbox" name="down_payment_required" value="1"
                               @checked(old('down_payment_required', ! empty($td['down_payment_required'])))>
                        Enable downpayment option
                    </label>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Downpayment Percentage (%)</label>
                        <input type="number" name="down_payment_percent" min="0" max="100"
                               value="{{ old('down_payment_percent', $td['down_payment_percent'] ?? 50) }}"
                               class="form-control-clean text-xs" required>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Policy Title</label>
                        <input type="text" name="down_payment_policy_title" maxlength="120"
                               value="{{ old('down_payment_policy_title', $td['down_payment_title'] ?? '') }}"
                               class="form-control-clean text-xs" placeholder="Downpayment & Payment Policy">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Main Policy Notice</label>
                    <textarea name="down_payment_policy_notice" rows="3" maxlength="1000"
                              class="form-control-clean text-xs"
                              placeholder="Use {percent} to insert the downpayment percentage automatically.">{{ old('down_payment_policy_notice', $td['down_payment_notice'] ?? '') }}</textarea>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Remaining Balance Rule</label>
                    <input type="text" name="down_payment_balance_rule" maxlength="500"
                           value="{{ old('down_payment_balance_rule', $td['down_payment_balance'] ?? '') }}"
                           class="form-control-clean text-xs" placeholder="The remaining balance is payable at the resort front desk upon check-in.">
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 p-4 space-y-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">General Payment Rules (one per line)</label>
                    <textarea name="terms_payments_rules" rows="4" class="form-control-clean text-xs"
                              placeholder="Prices are in Philippine pesos (₱)...">{{ old('terms_payments_rules', $td['payments_rules'] ?? '') }}</textarea>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Downpayment Policy Bullet Rules (one per line)</label>
                    <textarea name="down_payment_policy_rules" rows="5" class="form-control-clean text-xs"
                              placeholder="One downpayment rule per line...">{{ old('down_payment_policy_rules', $td['down_payment_rules'] ?? '') }}</textarea>
                </div>
            </div>
        </div>
    </div>

    {{-- Section 3: Cancellation & Refunds --}}
    <div class="fm-table-wrap" style="padding: 18px 20px;">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-slate-800 mb-0.5">
                    <i class="bi bi-3-circle-fill text-sky-600 me-1.5"></i>3. Cancellation &amp; Refunds
                </h2>
                <p class="text-xs text-slate-500 mb-0">Shown on Terms &amp; Conditions and inside the reservation cancellation notice. Refund math stays managed in Cancellation &amp; Reschedule.</p>
            </div>
            <a href="{{ route('maintenance.section', 'policies') }}" class="text-xs font-semibold text-sky-600 text-decoration-none">
                <i class="bi bi-sliders me-1"></i>Edit refund tiers
            </a>
        </div>
        <div class="space-y-3">
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Cancellation &amp; Refund Rules (one per line)</label>
                <textarea name="terms_cancellation_rules" rows="6" class="form-control-clean text-xs"
                          placeholder="One cancellation rule per line...">{{ old('terms_cancellation_rules', $td['cancellation_rules'] ?? '') }}</textarea>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Additional Cancellation Note (optional)</label>
                <textarea name="cancellation_policy_note" rows="2" maxlength="2000" class="form-control-clean text-xs"
                          placeholder="Optional extra note displayed beneath cancellation rules...">{{ old('cancellation_policy_note', $td['cancellation_note'] ?? '') }}</textarea>
            </div>
        </div>
    </div>

    {{-- Section 4 & 5: Resort Policies + Your Information --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="fm-table-wrap" style="padding: 18px 20px;">
            <div class="mb-3">
                <h2 class="text-sm font-bold text-slate-800 mb-0.5">
                    <i class="bi bi-4-circle-fill text-sky-600 me-1.5"></i>4. Resort Policies
                </h2>
                <p class="text-xs text-slate-500 mb-0">House rules shown to guests (one rule per line).</p>
            </div>
            <textarea name="resort_policies" rows="9" class="form-control-clean text-xs"
                      placeholder="One resort policy per line...">{{ old('resort_policies', $td['house_rules'] ?? '') }}</textarea>
        </div>

        <div class="fm-table-wrap" style="padding: 18px 20px;">
            <div class="mb-3">
                <h2 class="text-sm font-bold text-slate-800 mb-0.5">
                    <i class="bi bi-5-circle-fill text-sky-600 me-1.5"></i>5. Your Information &amp; Extra Terms
                </h2>
                <p class="text-xs text-slate-500 mb-0">Privacy/data retention statements (one per line) plus optional extra terms.</p>
            </div>
            <div class="space-y-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Your Information / Privacy (one per line)</label>
                    <textarea name="terms_privacy_rules" rows="4" class="form-control-clean text-xs"
                              placeholder="One privacy statement per line...">{{ old('terms_privacy_rules', $td['privacy_rules'] ?? '') }}</textarea>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Other Terms (optional section)</label>
                    <textarea name="terms_extra" rows="4" class="form-control-clean text-xs"
                              placeholder="Optional additional terms section (leave blank to hide)...">{{ old('terms_extra', $td['terms_extra'] ?? '') }}</textarea>
                </div>
            </div>
        </div>
    </div>

    {{-- Section 6: Contact Details --}}
    <div class="fm-table-wrap" style="padding: 18px 20px;">
        <div class="mb-3">
            <h2 class="text-sm font-bold text-slate-800 mb-0.5">
                <i class="bi bi-6-circle-fill text-sky-600 me-1.5"></i>6. Contact Information
            </h2>
            <p class="text-xs text-slate-500 mb-0">
                Displayed at the bottom of Terms &amp; Conditions. Operating hours ({{ $td['opens'] ?? '6:00 AM' }} – {{ $td['closes'] ?? '4:30 PM' }}) are managed in Utilities.
            </p>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Hotline</label>
                <input type="text" name="public_hotline" maxlength="30"
                       value="{{ old('public_hotline', $td['public_hotline'] ?? '') }}"
                       class="form-control-clean text-xs" placeholder="09058895075">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Contact Email</label>
                <input type="email" name="contact_email" maxlength="120"
                       value="{{ old('contact_email', $td['contact_email'] ?? '') }}"
                       class="form-control-clean text-xs" placeholder="jnetdio79@gmail.com">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Resort Address</label>
                <input type="text" name="resort_address" maxlength="255"
                       value="{{ old('resort_address', $td['resort_address'] ?? '') }}"
                       class="form-control-clean text-xs" placeholder="Purok 2, Barangay Maslug, Baybay City, Leyte">
            </div>
        </div>
    </div>

    <div class="flex justify-end gap-2 pb-4">
        <a href="{{ route('public.terms') }}" target="_blank" rel="noopener" class="btn-secondary-clean text-decoration-none">
            <i class="bi bi-eye"></i> Preview Terms &amp; Conditions
        </a>
        <button type="submit" class="btn-ocean">
            <i class="bi bi-check2-circle"></i> Save Terms &amp; Conditions
        </button>
    </div>
</form>
