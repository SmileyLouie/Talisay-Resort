@php
    $dp = $downpaymentData ?? [
        'down_payment_required'          => \App\Support\BookingRules::downPaymentEnabled(),
        'down_payment_percent'           => \App\Support\BookingRules::downPaymentPercent(),
        'down_payment_allow_custom'      => \App\Support\BookingRules::downPaymentAllowCustom(),
        'down_payment_percent_room'      => \App\Support\BookingRules::downPaymentPercentOverride('room'),
        'down_payment_percent_cottage'   => \App\Support\BookingRules::downPaymentPercentOverride('cottage'),
        'down_payment_percent_exclusive' => \App\Support\BookingRules::downPaymentPercentOverride('exclusive'),
        'down_payment_policy_title'      => \App\Support\BookingRules::downPaymentPolicyTitle(),
        'down_payment_policy_notice'     => \App\Support\BookingRules::downPaymentPolicyNotice(),
        'down_payment_balance_rule'      => \App\Support\BookingRules::downPaymentBalanceRule(),
        'down_payment_policy_rules'      => implode("\n", \App\Support\BookingRules::downPaymentPolicyRules()),
    ];
    $sampleTotal = 4000;
    $samplePct = (int) old('down_payment_percent', $dp['down_payment_percent']);
    $sampleDown = round($sampleTotal * ($samplePct / 100), 2);
    $sampleBal = round(max(0, $sampleTotal - $sampleDown), 2);
    $allowCustom = (bool) old('down_payment_allow_custom', $dp['down_payment_allow_custom'] ?? true);
@endphp

<div class="res-head" style="margin-bottom: 1rem;">
    <div>
        <h1 class="fm-title mb-1">Down Payment Policy Maintenance</h1>
        <p class="fm-lead mb-0">Configure the minimum down payment percentage, flexible custom payment mode, per-category percentages (Rooms, Cottages, Exclusive), and terms shown to guests before payment. Changes sync automatically with Checkout, Terms &amp; Conditions, and Utilities.</p>
    </div>
    <div class="res-head-actions">
        <a href="{{ route('utilities.index', ['tab' => 'downpayment']) }}" class="btn-secondary-clean">
            <i class="bi bi-tools"></i>
            <span>View in Utilities</span>
        </a>
        <form method="POST" action="{{ route('maintenance.downpayment.reset') }}"
              onsubmit="return confirm('Restore the downpayment policy text and percentages to resort defaults?');">
            @csrf
            <button type="submit" class="btn-secondary-clean">
                <i class="bi bi-arrow-counterclockwise"></i>
                <span>Restore defaults</span>
            </button>
        </form>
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

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4" id="dpMaintWrap">
    <div class="lg:col-span-2">
        <form method="POST" action="{{ route('maintenance.downpayment.save') }}" class="fm-table-wrap p-4 space-y-4">
            @csrf

            <div class="rounded-xl border border-slate-200 p-4 space-y-3.5">
                <h2 class="text-sm font-bold text-slate-800 mb-1"><i class="bi bi-wallet2 text-sky-600 me-1.5"></i>Down Payment Percentage &amp; Mode</h2>

                <div class="space-y-2">
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-700 mb-0 cursor-pointer">
                        <input type="hidden" name="down_payment_required" value="0">
                        <input type="checkbox" name="down_payment_required" id="dpRequiredInput" value="1"
                               @checked(old('down_payment_required', $dp['down_payment_required']))>
                        Enable Down Payment (Pay Partial Now / Pay Later balance at resort)
                    </label>

                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-700 mb-0 cursor-pointer">
                        <input type="hidden" name="down_payment_allow_custom" value="0">
                        <input type="checkbox" name="down_payment_allow_custom" id="dpAllowCustomInput" value="1"
                               @checked($allowCustom)>
                        Allow guests to enter a custom amount above the minimum % (Flexible Down Payment)
                    </label>
                    <p class="text-[11px] text-slate-500 mb-0 ps-5">
                        When enabled, guests can send any amount from the minimum % up to 100% (e.g., min 50% = ₱500, guest may pay ₱600). Uncheck to require the exact fixed % or 100% Full Payment only.
                    </p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Default Minimum Down Payment (%) <span class="text-rose-600">*</span></label>
                        <input type="number" name="down_payment_percent" id="dpDefaultPercentInput" min="0" max="100" step="1" required
                               value="{{ $samplePct }}"
                               class="form-control-clean text-xs">
                        <div class="flex flex-wrap gap-1.5 mt-2">
                            @foreach([20, 30, 50, 75, 100] as $presetPct)
                                <button type="button" data-dp-preset="{{ $presetPct }}"
                                        class="px-2.5 py-1 rounded-full text-[11px] font-bold border border-slate-200 bg-slate-50 text-slate-700 hover:bg-sky-50 hover:border-sky-300 hover:text-sky-700 transition">
                                    {{ $presetPct === 100 ? '100% (Full only)' : $presetPct . '%' }}
                                </button>
                            @endforeach
                        </div>
                        <span class="block text-[11px] text-slate-400 mt-1">Set 50 for standard 50% downpayment. Set 0 or 100 to require Full Payment only.</span>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Policy Heading</label>
                        <input type="text" name="down_payment_policy_title" id="dpTitleInput" maxlength="120"
                               value="{{ old('down_payment_policy_title', $dp['down_payment_policy_title']) }}"
                               class="form-control-clean text-xs">
                    </div>
                </div>

                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 space-y-2">
                    <div class="text-xs font-bold text-slate-700">
                        <i class="bi bi-sliders text-sky-600 me-1"></i>Optional Per-Category Minimum Percentages (%)
                    </div>
                    <p class="text-[11px] text-slate-500 mb-1">Leave blank to inherit the Default Minimum Downpayment (%) above.</p>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Rooms (%)</label>
                            <input type="number" name="down_payment_percent_room" id="dpRoomPctInput" min="0" max="100" step="1"
                                   value="{{ old('down_payment_percent_room', $dp['down_payment_percent_room'] ?? '') }}"
                                   placeholder="Default ({{ $samplePct }}%)"
                                   class="form-control-clean text-xs bg-white">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Cottages (%)</label>
                            <input type="number" name="down_payment_percent_cottage" id="dpCottagePctInput" min="0" max="100" step="1"
                                   value="{{ old('down_payment_percent_cottage', $dp['down_payment_percent_cottage'] ?? '') }}"
                                   placeholder="Default ({{ $samplePct }}%)"
                                   class="form-control-clean text-xs bg-white">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Exclusive Resort (%)</label>
                            <input type="number" name="down_payment_percent_exclusive" id="dpExclusivePctInput" min="0" max="100" step="1"
                                   value="{{ old('down_payment_percent_exclusive', $dp['down_payment_percent_exclusive'] ?? '') }}"
                                   placeholder="Default ({{ $samplePct }}%)"
                                   class="form-control-clean text-xs bg-white">
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Pre-Payment Summary Notice</label>
                    <textarea name="down_payment_policy_notice" id="dpNoticeInput" rows="3" maxlength="1000"
                              class="form-control-clean text-xs"
                              placeholder="Shown to guests on the payment step before paying. You may use {percent}.">{{ old('down_payment_policy_notice', $dp['down_payment_policy_notice']) }}</textarea>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Remaining Balance Rule (Pay Later)</label>
                    <input type="text" name="down_payment_balance_rule" maxlength="500"
                           value="{{ old('down_payment_balance_rule', $dp['down_payment_balance_rule']) }}"
                           class="form-control-clean text-xs">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Down Payment Policy Rules <span class="font-normal text-slate-400">(one bullet per line; supports {percent})</span></label>
                    <textarea name="down_payment_policy_rules" rows="6" maxlength="5000"
                              class="form-control-clean text-xs">{{ old('down_payment_policy_rules', $dp['down_payment_policy_rules']) }}</textarea>
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="btn-ocean">
                    <i class="bi bi-check2-circle me-1"></i> Save Down Payment Policy
                </button>
            </div>
        </form>
    </div>

    {{-- Live Guest Preview --}}
    <div class="space-y-3">
        <div class="rounded-2xl border border-sky-200 bg-gradient-to-br from-sky-50 to-sky-100/70 p-4 text-sky-950">
            <div class="text-[11px] font-bold uppercase tracking-wider text-sky-700 mb-2">
                <i class="bi bi-eye me-1"></i> Live Guest Checkout Preview
            </div>
            <div class="font-extrabold text-sm text-slate-900 mb-1" id="dpPreviewTitle">
                {{ \App\Support\BookingRules::downPaymentPolicyTitle() }} ({{ $samplePct }}%)
            </div>
            <p class="text-xs text-sky-900 mb-2 leading-relaxed" id="dpPreviewNotice">
                {{ \App\Support\BookingRules::downPaymentPolicyNotice() }}
            </p>
            <div class="mb-2.5">
                <span id="dpPreviewModeBadge" class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-white/90 border border-sky-200 text-sky-800">
                    {{ $allowCustom ? 'Flexible: Min ' . $samplePct . '% up to 100%' : 'Fixed: Exact ' . $samplePct . '% or 100% Full' }}
                </span>
            </div>
            <ul class="text-[11.5px] text-sky-900 ps-4 mb-3 space-y-1">
                @foreach(\App\Support\BookingRules::downPaymentPolicyRules() as $ruleLine)
                    <li>{{ $ruleLine }}</li>
                @endforeach
            </ul>
            <div class="pt-2.5 border-t border-sky-200 space-y-2">
                <div class="flex items-center justify-between gap-2 text-xs">
                    <label for="dpSampleAmtInput" class="font-semibold text-slate-700 mb-0">Sample booking (₱):</label>
                    <input type="number" id="dpSampleAmtInput" value="{{ $sampleTotal }}" min="100" step="100"
                           class="form-control-clean text-xs bg-white" style="max-width:110px;padding:3px 8px;">
                </div>
                <div class="text-xs font-bold text-slate-900" id="dpPreviewCalc">
                    <span class="text-sky-700">{{ $samplePct }}% Minimum Down Payment: ₱{{ number_format($sampleDown, 2) }}</span><br>
                    <span class="text-slate-600 font-semibold">Remaining Balance: ₱{{ number_format($sampleBal, 2) }}</span>
                </div>
            </div>
        </div>

        <div class="rounded-2xl border border-amber-200 bg-amber-50/70 p-4 text-xs text-amber-900">
            <div class="font-bold mb-1"><i class="bi bi-shield-lock me-1"></i>Senior/PWD ID Lock Active</div>
            <p class="mb-0 leading-relaxed">
                Online bookings with unverified Senior/PWD/Student IDs are automatically locked to the configured downpayment option so approved discounts deduct cleanly from the remaining balance with zero refunds.
            </p>
        </div>
    </div>
</div>

<script>
(function () {
    const pctInput = document.getElementById('dpDefaultPercentInput');
    const reqInput = document.getElementById('dpRequiredInput');
    const customInput = document.getElementById('dpAllowCustomInput');
    const titleInput = document.getElementById('dpTitleInput');
    const noticeInput = document.getElementById('dpNoticeInput');
    const sampleInput = document.getElementById('dpSampleAmtInput');
    const roomInput = document.getElementById('dpRoomPctInput');
    const cottageInput = document.getElementById('dpCottagePctInput');
    const exclusiveInput = document.getElementById('dpExclusivePctInput');

    const prevTitle = document.getElementById('dpPreviewTitle');
    const prevNotice = document.getElementById('dpPreviewNotice');
    const prevBadge = document.getElementById('dpPreviewModeBadge');
    const prevCalc = document.getElementById('dpPreviewCalc');

    if (!pctInput) return;

    const money = (n) => '₱' + Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function refreshPreview() {
        const enabled = !reqInput || reqInput.checked;
        const pct = Math.max(0, Math.min(100, parseInt(pctInput.value || '0', 10) || 0));
        const flexible = !customInput || customInput.checked;
        const sample = Math.max(0, parseFloat(sampleInput?.value || '4000') || 0);
        const title = (titleInput?.value || '').trim() || 'Downpayment & Payment Policy';

        if (roomInput) roomInput.placeholder = 'Default (' + pct + '%)';
        if (cottageInput) cottageInput.placeholder = 'Default (' + pct + '%)';
        if (exclusiveInput) exclusiveInput.placeholder = 'Default (' + pct + '%)';

        const activeDown = enabled && pct > 0 && pct < 100;
        const downAmt = activeDown ? Math.round(sample * pct) / 100 : sample;
        const balAmt = Math.max(0, Math.round((sample - downAmt) * 100) / 100);

        if (prevTitle) prevTitle.textContent = title + (activeDown ? ' (' + pct + '%)' : ' (Full Payment Only)');
        if (prevNotice && noticeInput) {
            const raw = noticeInput.value.trim();
            prevNotice.textContent = raw
                ? raw.replaceAll('{percent}', String(pct))
                : (activeDown
                    ? 'A ' + pct + '% downpayment is required to confirm your reservation.'
                    : 'Full payment (100%) is required to confirm your reservation.');
        }
        if (prevBadge) {
            prevBadge.textContent = !activeDown
                ? 'Full Payment Only (100%)'
                : (flexible ? 'Flexible: Min ' + pct + '% up to 100%' : 'Fixed: Exact ' + pct + '% or 100% Full');
        }
        if (prevCalc) {
            prevCalc.innerHTML = activeDown
                ? '<span class="text-sky-700">' + pct + '% Minimum Down Payment: ' + money(downAmt) + '</span><br><span class="text-slate-600 font-semibold">Remaining Balance: ' + money(balAmt) + '</span>'
                : '<span class="text-sky-700">Full Payment Due Now: ' + money(sample) + '</span><br><span class="text-slate-600 font-semibold">Remaining Balance: ₱0.00</span>';
        }
    }

    document.querySelectorAll('[data-dp-preset]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const p = parseInt(btn.dataset.dpPreset || '50', 10);
            pctInput.value = String(p);
            if (reqInput) reqInput.checked = p > 0 && p < 100;
            refreshPreview();
        });
    });

    [pctInput, reqInput, customInput, titleInput, noticeInput, sampleInput].forEach((el) => {
        if (!el) return;
        el.addEventListener('input', refreshPreview);
        el.addEventListener('change', refreshPreview);
    });
    refreshPreview();
})();
</script>
