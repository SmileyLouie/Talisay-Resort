@php
    $manualDownPct = max(10, min(90, (int) \App\Support\BookingRules::downPaymentPercent()));
    $oldManualPlan = old('manual_payment_plan', 'full');
@endphp

<div class="manual-row manual-row-top" id="manualCashierRow">
    <label>Payment amount</label>
    <div style="width:100%;display:flex;flex-direction:column;gap:9px;min-width:0;">
        <div class="manual-choice" id="manualPayPlanGroup" style="flex-wrap:wrap;">
            <label>
                <input type="radio" name="manual_payment_plan" value="full" {{ $oldManualPlan === 'full' ? 'checked' : '' }} onchange="syncManualCashierUI()">
                <span>Full Payment (100%)</span>
            </label>
            <label>
                <input type="radio" name="manual_payment_plan" value="partial" {{ $oldManualPlan === 'partial' ? 'checked' : '' }} onchange="syncManualCashierUI()">
                <span>Down Payment / Partial</span>
            </label>
            <label>
                <input type="radio" name="manual_payment_plan" value="pay_later" {{ $oldManualPlan === 'pay_later' ? 'checked' : '' }} onchange="syncManualCashierUI()">
                <span>Pay Later (₱0 now)</span>
            </label>
        </div>

        <div id="manualPayLaterBadge" style="display:none;padding:9px 12px;border-radius:10px;border:1px solid #fcd34d;background:#fffbeb;color:#92400e;font-size:12px;font-weight:600;align-items:center;gap:7px;">
            <i class="bi bi-clock-history"></i>
            <span>Pay at arrival · ₱0.00 collected today. Full balance remains payable at check-in.</span>
        </div>

        <div id="manualPartialWrap" style="display:none;padding:11px 12px;border-radius:10px;border:1px solid #bae6fd;background:#f0f9ff;">
            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:6px;margin-bottom:7px;">
                <label for="manualAmountPaid" style="font-size:11.5px;font-weight:700;color:#0c4a6e;margin:0;">Amount Paid Now (₱)</label>
                <div style="display:flex;gap:5px;flex-wrap:wrap;">
                    <button type="button" class="mgn-pct-chip" data-pct="{{ $manualDownPct }}" style="border:1px solid #bae6fd;background:#fff;color:#0369a1;border-radius:999px;padding:2px 9px;font-size:11px;font-weight:700;cursor:pointer;">Min {{ $manualDownPct }}%</button>
                    <button type="button" class="mgn-pct-chip" data-pct="75" style="border:1px solid #bae6fd;background:#fff;color:#0369a1;border-radius:999px;padding:2px 9px;font-size:11px;font-weight:700;cursor:pointer;">75%</button>
                    <button type="button" class="mgn-pct-chip" data-pct="100" style="border:1px solid #bae6fd;background:#fff;color:#0369a1;border-radius:999px;padding:2px 9px;font-size:11px;font-weight:700;cursor:pointer;">Full 100%</button>
                </div>
            </div>
            <div style="position:relative;width:100%;">
                <span style="position:absolute;left:11px;top:50%;transform:translateY(-50%);font-weight:700;color:#0369a1;font-size:13px;pointer-events:none;">₱</span>
                <input type="number" step="0.01" min="0" name="manual_amount_paid" id="manualAmountPaid"
                    class="form-control-clean" style="width:100%;padding-left:26px;"
                    placeholder="Enter exact amount paid by client"
                    value="{{ old('manual_amount_paid') }}"
                    oninput="syncManualCashierSummary()">
            </div>
            <span class="manual-hint" id="manualAmountPaidHint" style="color:#0369a1;margin-top:5px;">Enter any amount paid now (remaining balance stays due at check-in/out).</span>
        </div>

        <div id="manualCashTenderWrap" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;width:100%;">
            <div style="position:relative;flex:1 1 240px;min-width:210px;">
                <span style="position:absolute;left:11px;top:50%;transform:translateY(-50%);font-weight:700;color:#64748b;font-size:13px;pointer-events:none;">₱</span>
                <input type="number" step="0.01" min="0" name="cash_tendered" id="manualCashTendered"
                    class="form-control-clean" style="width:100%;padding-left:26px;"
                    placeholder="Cash received (optional)"
                    value="{{ old('cash_tendered') }}"
                    oninput="syncManualCashierSummary()">
            </div>
            <div id="manualCashChangeBadge" hidden
                style="padding:7px 12px;border-radius:9px;background:#dcfce7;border:1px solid #bbf7d0;color:#15803d;font-size:12px;font-weight:700;white-space:nowrap;">
                Change: ₱0.00
            </div>
        </div>

        <div id="manualTransferProofWrap" style="display:none;padding:11px 12px;border-radius:10px;border:1px solid #e2e8f0;background:#f8fafc;width:100%;">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:9px;">
                <div>
                    <label for="manualPayRef" style="display:block;font-size:11px;font-weight:600;color:#475569;margin-bottom:3px;"><span id="manualPayRefLabel">Transaction Reference Number</span> <span style="font-weight:400;color:#94a3b8;">(optional)</span></label>
                    <input type="text" name="payment_reference" id="manualPayRef" maxlength="120" data-no-validate="1"
                        class="form-control-clean" style="width:100%;" placeholder="GCash / GoTyme / Card reference number"
                        value="{{ old('payment_reference') }}">
                    <span class="manual-hint" id="manualPayRefHelper" style="margin-top:3px;">Enter the payment receipt reference number when applicable.</span>
                </div>
                <div id="manualCardLast4Wrap" style="display:none;">
                    <label for="manualCardLast4" style="display:block;font-size:11px;font-weight:600;color:#475569;margin-bottom:3px;">Card Last 4 <span style="font-weight:400;color:#94a3b8;">(optional)</span></label>
                    <input type="text" name="card_last_four" id="manualCardLast4" maxlength="4" inputmode="numeric"
                        class="form-control-clean" style="width:100%;" placeholder="1234" value="{{ old('card_last_four') }}">
                </div>
                <div id="manualProofFileWrap">
                    <label for="manualPayProof" style="display:block;font-size:11px;font-weight:600;color:#475569;margin-bottom:3px;">Receipt Screenshot <span style="font-weight:400;color:#94a3b8;">(optional)</span></label>
                    <input type="file" name="payment_proof" id="manualPayProof" accept="image/jpeg,image/png,image/webp"
                        style="width:100%;padding:5px 8px;border-radius:8px;border:1px dashed #94a3b8;font-size:11.5px;background:#fff;">
                    <div id="manualPayProofPreview" hidden style="margin-top:6px;display:flex;align-items:center;gap:8px;">
                        <img id="manualPayProofImg" src="" alt="Receipt preview" style="width:44px;height:44px;object-fit:cover;border-radius:7px;border:1px solid #cbd5e1;">
                        <button type="button" id="manualPayProofClear" style="border:0;background:transparent;color:#be123c;font-size:11.5px;font-weight:700;cursor:pointer;padding:2px 4px;">Remove photo</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.mgn-sec-head { display:flex; align-items:center; gap:8px; padding:6px 0 8px; margin-bottom:6px; border-bottom:1px solid #e2e8f0; }
.mgn-sec-head > span { width:20px; height:20px; border-radius:999px; background:#e0f2fe; color:#0369a1; font-size:11px; font-weight:800; display:inline-flex; align-items:center; justify-content:center; flex-shrink:0; }
.mgn-sec-head > strong { font-size:12px; font-weight:800; color:#0f172a; letter-spacing:.02em; text-transform:uppercase; }
#manualBookingModal .manual-body { max-height:60vh; overflow-y:auto; }
#manualBookingModal .manual-sticky-foot { border-top:1px solid #e2e8f0; background:#fff; border-radius:0 0 16px 16px; overflow:hidden; }
</style>

<script id="manualCashierScript">
(function () {
    const DOWN_PCT = @json($manualDownPct);
    window.__manualLastGrandTotal = 0;

    function activeManualPlan() {
        return document.querySelector('#manualBookingForm input[name="manual_payment_plan"]:checked')?.value || 'full';
    }

    window.syncManualCashierUI = function () {
        const method = String(document.getElementById('manualPaymentMethod')?.value || 'cash').toLowerCase();
        const plan = activeManualPlan();
        const isCash = method.includes('cash');
        const isCard = method.includes('card');
        const isTransfer = !isCash && !isCard;

        const payLaterBadge = document.getElementById('manualPayLaterBadge');
        const partialWrap = document.getElementById('manualPartialWrap');
        const paidInput = document.getElementById('manualAmountPaid');
        const cashWrap = document.getElementById('manualCashTenderWrap');
        const transferWrap = document.getElementById('manualTransferProofWrap');
        const cardLast4Wrap = document.getElementById('manualCardLast4Wrap');
        const proofFileWrap = document.getElementById('manualProofFileWrap');

        if (payLaterBadge) payLaterBadge.style.display = plan === 'pay_later' ? 'flex' : 'none';
        if (partialWrap) partialWrap.style.display = plan === 'partial' ? '' : 'none';
        if (paidInput) {
            paidInput.required = plan === 'partial';
            if (plan === 'partial' && (!paidInput.value || Number(paidInput.value) <= 0) && window.__manualLastGrandTotal > 0) {
                paidInput.value = (Math.round(window.__manualLastGrandTotal * (DOWN_PCT / 100) * 100) / 100).toFixed(2);
            }
        }
        if (cashWrap) cashWrap.style.display = (isCash && plan !== 'pay_later') ? 'flex' : 'none';
        if (transferWrap) transferWrap.style.display = (!isCash && plan !== 'pay_later') ? '' : 'none';
        if (cardLast4Wrap) cardLast4Wrap.style.display = isCard ? '' : 'none';
        if (proofFileWrap) proofFileWrap.style.display = isTransfer ? '' : 'none';

        window.syncManualCashierSummary();
    };

    window.syncManualCashierSummary = function (grandTotalOverride) {
        if (typeof grandTotalOverride === 'number' && !Number.isNaN(grandTotalOverride)) {
            window.__manualLastGrandTotal = Math.max(0, Math.round(grandTotalOverride * 100) / 100);
        }
        const total = window.__manualLastGrandTotal || 0;
        const plan = activeManualPlan();
        const paidEl = document.getElementById('manualAmountPaid');
        const paidHint = document.getElementById('manualAmountPaidHint');
        const tenderEl = document.getElementById('manualCashTendered');
        const changeBadge = document.getElementById('manualCashChangeBadge');
        const summaryLine = document.getElementById('calcCashierLine');

        let paidNow = total;
        if (plan === 'pay_later') {
            paidNow = 0;
        } else if (plan === 'partial') {
            const raw = parseFloat(paidEl?.value || '0') || 0;
            if (paidEl) {
                if (raw <= 0 && total > 0) {
                    paidEl.setCustomValidity('Enter an amount greater than ₱0.');
                } else if (total > 0 && raw > total) {
                    paidEl.setCustomValidity('Amount paid cannot exceed the total of ₱' + total.toFixed(2) + '.');
                } else {
                    paidEl.setCustomValidity('');
                }
            }
            paidNow = Math.min(total, Math.max(0, Math.round(raw * 100) / 100));
            if (paidHint && total > 0) {
                const minAmt = Math.round(total * (DOWN_PCT / 100) * 100) / 100;
                paidHint.textContent = 'Suggested ' + DOWN_PCT + '% down payment: ₱' + minAmt.toLocaleString('en-US', { minimumFractionDigits: 2 })
                    + ' · Any custom amount from ₱1 up to ₱' + total.toLocaleString('en-US', { minimumFractionDigits: 2 }) + ' is accepted.';
            }
        } else if (paidEl) {
            paidEl.setCustomValidity('');
        }

        const balance = Math.max(0, Math.round((total - paidNow) * 100) / 100);

        if (changeBadge && tenderEl) {
            const tendered = parseFloat(tenderEl.value || '0') || 0;
            if (tendered > 0 && paidNow > 0) {
                if (tendered >= paidNow) {
                    const chg = Math.round((tendered - paidNow) * 100) / 100;
                    changeBadge.textContent = 'Change: ₱' + chg.toLocaleString('en-US', { minimumFractionDigits: 2 });
                    changeBadge.style.background = '#dcfce7';
                    changeBadge.style.borderColor = '#bbf7d0';
                    changeBadge.style.color = '#15803d';
                } else {
                    const shortAmt = Math.round((paidNow - tendered) * 100) / 100;
                    changeBadge.textContent = 'Short by ₱' + shortAmt.toLocaleString('en-US', { minimumFractionDigits: 2 });
                    changeBadge.style.background = '#fff1f2';
                    changeBadge.style.borderColor = '#fecdd3';
                    changeBadge.style.color = '#be123c';
                }
                changeBadge.hidden = false;
            } else {
                changeBadge.hidden = true;
            }
        }

        if (summaryLine) {
            if (total <= 0) {
                summaryLine.innerHTML = '';
            } else if (plan === 'pay_later') {
                summaryLine.innerHTML = '<span style="color:#64748b;font-weight:700;">Paying now: ₱0.00 (Pay Later)</span>'
                    + '<span style="color:#b45309;font-weight:700;">Balance due: ₱' + balance.toLocaleString('en-US', { minimumFractionDigits: 2 }) + '</span>';
            } else if (balance > 0) {
                summaryLine.innerHTML = '<span style="color:#0369a1;font-weight:700;">Paid now: ₱' + paidNow.toLocaleString('en-US', { minimumFractionDigits: 2 }) + '</span>'
                    + '<span style="color:#b45309;font-weight:700;">Remaining balance: ₱' + balance.toLocaleString('en-US', { minimumFractionDigits: 2 }) + '</span>';
            } else {
                summaryLine.innerHTML = '<span style="color:#15803d;font-weight:700;"><i class="bi bi-check-circle-fill"></i> Fully Paid: ₱' + paidNow.toLocaleString('en-US', { minimumFractionDigits: 2 }) + '</span>'
                    + '<span style="color:#64748b;">Balance: ₱0.00</span>';
            }
        }
    };

    document.querySelectorAll('#manualPartialWrap .mgn-pct-chip').forEach((btn) => {
        btn.addEventListener('click', () => {
            const pct = parseFloat(btn.dataset.pct || '50') || 50;
            const total = window.__manualLastGrandTotal || 0;
            const paidEl = document.getElementById('manualAmountPaid');
            if (paidEl && total > 0) {
                paidEl.value = (Math.round(total * (pct / 100) * 100) / 100).toFixed(2);
                window.syncManualCashierSummary();
            }
        });
    });

    const proofInp = document.getElementById('manualPayProof');
    const proofPrev = document.getElementById('manualPayProofPreview');
    const proofImg = document.getElementById('manualPayProofImg');
    const proofClr = document.getElementById('manualPayProofClear');
    if (proofInp && proofPrev && proofImg) {
        proofInp.addEventListener('change', () => {
            const f = proofInp.files && proofInp.files[0];
            if (!f) {
                proofPrev.hidden = true;
                proofImg.src = '';
                return;
            }
            const reader = new FileReader();
            reader.onload = (e) => {
                proofImg.src = String(e.target?.result || '');
                proofPrev.hidden = false;
            };
            reader.readAsDataURL(f);
        });
        proofClr?.addEventListener('click', () => {
            proofInp.value = '';
            proofImg.src = '';
            proofPrev.hidden = true;
        });
    }

    document.getElementById('manualPaymentMethod')?.addEventListener('change', () => {
        window.syncManualCashierUI();
    });

    if (window.AdminRev && typeof window.AdminRev.bindGcashReferenceValidation === 'function') {
        window.AdminRev.bindGcashReferenceValidation({
            input: '#manualPayRef',
            methodSelect: '#manualPaymentMethod',
            helper: '#manualPayRefHelper',
            label: '#manualPayRefLabel',
            defaultLabel: 'Transaction Reference Number',
            defaultHelper: 'Enter the payment receipt reference number when applicable.',
            requiredWhenGcash: false,
        });
    }

    window.syncManualCashierUI();
})();
</script>
