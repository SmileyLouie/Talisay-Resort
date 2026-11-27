@php
    \App\Models\PaymentMethod::ensureGuestMethods();
    $gcashRow = \App\Models\PaymentMethod::lookup('gcash');
    $gcashName = $gcashRow?->receivingName() ?: \App\Models\PaymentMethod::DEFAULT_GCASH_NAME;
    $gcashNumber = $gcashRow?->receivingNumber() ?: \App\Models\PaymentMethod::DEFAULT_GCASH_NUMBER;
    $paymentMethods = ($paymentMethods ?? \App\Models\PaymentMethod::catalog())
        ->reject(fn ($method) => in_array($method->code, $hideMethods ?? [], true))
        ->values();
    $byCode = $paymentMethods->keyBy('code');
    $card = $byCode->get('card');
    $gcash = $byCode->get('gcash');
    $methodCodes = $paymentMethods->pluck('code')->all();
    $downPercent = \App\Support\BookingRules::downPaymentEnabled() ? \App\Support\BookingRules::downPaymentPercent() : 0;
    $pickedMethod = old('payment_method');
    $onlineOpen = in_array($pickedMethod, ['card', 'gcash'], true);
    $gcashAccount = $gcash ? \App\Models\PaymentMethod::details($gcash) : ['name' => $gcashName, 'number' => $gcashNumber, 'instructions' => ''];
@endphp

<input type="hidden" name="card_last_four" value="{{ old('card_last_four') }}">

<div class="pay-fields" data-guest-proof="1" data-down-percent="{{ $downPercent }}" data-gateway-ready="0" data-proof-later="0" data-gcash-number="{{ $gcashNumber }}" data-gcash-name="{{ $gcashName }}">
    @if(!empty($chooseMethod))
    @if(!empty($methodList))
    <div class="lp-pay-pick lp-pay-list" role="radiogroup" aria-label="Payment method">
        @if($card || $gcash)
        <label class="lp-pay-option {{ $onlineOpen ? 'is-on' : '' }}" data-online-option data-hint="Card or GCash">
            <input type="radio" name="pay_group" value="online" @checked($onlineOpen)>
            <i class="bi bi-wallet2" aria-hidden="true"></i>
            <span class="lp-pay-option-copy"><strong>Online payment</strong><em>Card or GCash</em></span>
        </label>
        <div class="lp-pay-online" @unless($onlineOpen) hidden @endunless>
            <p class="lp-pay-online-label">Pay with <span class="req-star" aria-hidden="true">*</span></p>
            <div class="lp-pay-wallet-list">
                @if($card)
                <button type="button" class="lp-pay-wallet {{ $pickedMethod === 'card' ? 'is-on' : '' }}"
                        data-wallet="card" data-kind="card"
                        data-account-name="" data-account-number=""
                        data-instructions="{{ $card->instructions ?: 'Pay by card, then upload the reference and receipt.' }}">
                    <i class="bi bi-credit-card-fill" aria-hidden="true"></i>Card
                </button>
                @endif
                @if($gcash)
                <button type="button" class="lp-pay-wallet {{ $pickedMethod === 'gcash' ? 'is-on' : '' }}"
                        data-wallet="gcash" data-kind="ewallet"
                        data-account-name="{{ $gcashAccount['name'] }}"
                        data-account-number="{{ $gcashAccount['number'] }}"
                        data-instructions="{{ $gcash->instructions }}">
                    <i class="bi bi-phone-fill" aria-hidden="true"></i>GCash
                </button>
                @endif
            </div>
            <div class="lp-pay-online-values" aria-hidden="true">
                @if($card)
                <input type="radio" name="payment_method" value="card" data-online-method
                       @checked($pickedMethod === 'card')
                       data-method="card" data-kind="card"
                       data-account-name="" data-account-number=""
                       data-instructions="{{ $card->instructions }}">
                @endif
                @if($gcash)
                <input type="radio" name="payment_method" value="gcash" data-online-method
                       @checked($pickedMethod === 'gcash')
                       data-method="gcash" data-kind="ewallet"
                       data-account-name="{{ $gcashAccount['name'] }}"
                       data-account-number="{{ $gcashAccount['number'] }}"
                       data-instructions="{{ $gcash->instructions }}">
                @endif
            </div>
        </div>
        @endif
    </div>
    @else
    <div class="lp-pay-pick">
        <button type="button" class="lp-pay-trigger" aria-expanded="false" aria-haspopup="listbox">
            <span class="lp-pay-label">Payment method</span>
            <i class="bi bi-chevron-down" aria-hidden="true"></i>
        </button>
        <div class="lp-pay-menu" role="listbox" hidden>
            @foreach($paymentMethods as $method)
                @php $account = \App\Models\PaymentMethod::details($method); @endphp
                <button type="button" role="option"
                        data-method="{{ $method->code }}"
                        data-kind="{{ $method->kind }}"
                        data-account-name="{{ $account['name'] }}"
                        data-account-number="{{ $account['number'] }}"
                        data-instructions="{{ $account['instructions'] }}">{{ $method->code === 'card' ? 'Card' : ($method->code === 'gcash' ? 'GCash' : $method->name) }}</button>
            @endforeach
        </div>
        <input type="hidden" name="payment_method" value="{{ in_array($pickedMethod, $methodCodes, true) ? $pickedMethod : '' }}">
    </div>
    @endif
    <div class="lp-pay-blank">
        <p class="lp-pay-blank-lead">Select payment method first</p>
        <div class="lp-pay-policy">
            <p>If you cancel this reservation</p>
            <ul>
                @foreach(\App\Support\ResortPolicy::cancellationRules() as $rule)
                    <li>{{ $rule }}</li>
                @endforeach
            </ul>
        </div>
    </div>
    @endif

    <div class="pay-panel pay-panel-plan hidden">
        <p class="lp-pay-panel-title">How much to pay now</p>
        <div class="lp-pay-plan-grid">
            <label class="pay-choice is-on">
                <input type="radio" name="payment_plan" value="full" checked onchange="refreshPayQuote(this.form)">
                <span>Full payment</span>
            </label>
            <label class="pay-choice">
                <input type="radio" name="payment_plan" value="down" onchange="refreshPayQuote(this.form)">
                <span>Down payment ({{ $downPercent }}%)</span>
            </label>
        </div>
        <div class="pay-quote lp-pay-quote">
            <div><span>Pay now</span><strong class="js-pay-now">₱0.00</strong></div>
            <div><span>Balance at the resort</span><strong class="js-pay-balance">₱0.00</strong></div>
        </div>
    </div>

    <div class="pay-panel pay-panel-card hidden">
        <div>
            <span><i class="bi bi-credit-card-fill" aria-hidden="true"></i></span>
            <strong>Card payment</strong>
        </div>
        <p class="lp-pay-panel-copy">Enter the card details for <strong class="js-pay-now">₱0.00</strong>, then upload the transaction reference and receipt below so the resort can verify it.</p>
        <label>
            <span>Card number <span class="req-star" aria-hidden="true">*</span></span>
            <input type="text" name="card_number_ui" inputmode="numeric" autocomplete="cc-number" placeholder="Card number" maxlength="23" aria-label="Card number">
        </label>
        <div class="pay-card-row">
            <label>
                <span>Expiry <span class="req-star" aria-hidden="true">*</span></span>
                <input type="text" name="card_expiry_ui" inputmode="numeric" autocomplete="cc-exp" placeholder="MM/YY" maxlength="5" aria-label="Card expiry">
            </label>
            <label>
                <span>CVC <span class="req-star" aria-hidden="true">*</span></span>
                <input type="password" name="card_cvc_ui" inputmode="numeric" autocomplete="cc-csc" placeholder="CVC" maxlength="4" aria-label="Card CVC">
            </label>
        </div>
        <p>Only the last 4 digits are saved with the booking. The full card number and CVC are not stored.</p>
        <ol class="lp-pay-steps">
            <li>Enter the card number, expiry, and CVC.</li>
            <li>Copy the transaction reference from your card receipt or bank confirmation.</li>
            <li>Upload a screenshot of that receipt below, then press Continue.</li>
        </ol>
    </div>

    <input type="hidden" name="gcash_method" value="receipt">

    <div class="pay-panel pay-panel-qr hidden">
        <p class="lp-pay-panel-title js-pay-qr-title"><i class="bi bi-qr-code-scan me-1"></i>GCash Auto-Generated QR</p>
        <div class="pay-qr-row">
            <canvas class="js-gcash-qr" width="168" height="168"></canvas>
            <div class="pay-qr-meta">
                <p class="lp-pay-panel-kicker">Fixed amount</p>
                <p class="lp-pay-qr-amount js-qr-amount">₱0.00</p>
                <p class="lp-pay-panel-kicker js-pay-qr-number-label">GCash number</p>
                <p class="lp-pay-account-number js-pay-qr-number js-pay-account-number">{{ $gcashNumber }}</p>
                <p class="lp-pay-account-name js-pay-qr-name js-pay-account-name">{{ $gcashName }}</p>
                <p class="lp-pay-panel-copy js-pay-qr-caption">Scan this QR code or send the exact amount to the GCash account above, then enter your 13-digit reference number and upload your receipt screenshot below.</p>
            </div>
        </div>
        <ol class="lp-pay-steps" style="margin-top:0.85rem;">
            <li>Open GCash and scan the QR code above or send ₱<span class="js-qr-amount-raw">0.00</span> to <strong>{{ $gcashNumber }}</strong>.</li>
            <li>Copy the 13-digit reference number (<code>Ref. No.</code>) from your GCash receipt.</li>
            <li>Enter the reference number and upload your receipt screenshot below, then press <strong>Continue</strong>.</li>
        </ol>
    </div>

    <div class="pay-panel pay-panel-proof hidden">
        <p class="lp-pay-panel-title js-pay-proof-title">Payment proof for the admin</p>
        <p class="lp-pay-panel-copy js-pay-proof-copy">Both are required. Enter the transaction reference from your receipt and upload a photo of that receipt.</p>
        <div class="lp-pay-proof-fields">
            <label>
                <span>Transaction reference number <span class="req-star js-proof-star" aria-hidden="true">*</span></span>
                <input type="text" name="reference_number" maxlength="40" autocomplete="off" placeholder="Transaction reference number">
            </label>
            <label>
                <span>Receipt screenshot <span class="req-star js-proof-star" aria-hidden="true">*</span></span>
                <input type="file" name="proof_image" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp">
            </label>
        </div>
        <p class="js-proof-status pay-lock-note" hidden></p>
    </div>

    <label class="pay-terms">
        <input type="checkbox" name="agree_terms" value="1" required @checked(old('agree_terms'))>
        <span>I have read and agree to the <a href="{{ route('public.terms') }}" target="_blank" rel="noopener">Terms &amp; Conditions</a>, including the cancellation and refund policy and the resort rules. <span class="req-star" aria-hidden="true">*</span></span>
    </label>
</div>
<script src="/js/qrcode.min.js"></script>
<script>
function peso(amount) {
    return '₱' + Number(amount || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
function readStayTotal(form) {
    const node = form.querySelector('.js-stay-total');
    const raw = (node?.textContent || '').replace(/[^0-9.]/g, '');
    const amount = parseFloat(raw);
    return Number.isFinite(amount) ? amount : 0;
}
function selectedPayMethod(form) {
    const radio = form.querySelector('input[name="payment_method"]:checked');
    if (radio) return radio.value;
    const select = form.querySelector('select[name="payment_method"]');
    if (select) return select.value || '';
    return form.querySelector('input[type="hidden"][name="payment_method"]')?.value || '';
}
function onlineGroupOn(form) {
    return !!form.querySelector('[data-online-option] input')?.checked;
}
function payOption(form) {
    const method = selectedPayMethod(form);
    return form.querySelector('[data-method="' + method + '"]')
        || form.querySelector('input[data-online-method][value="' + method + '"]')
        || form.querySelector('select[name="payment_method"]')?.selectedOptions?.[0]
        || null;
}
function payKind(form) {
    const chosen = payOption(form);
    const method = selectedPayMethod(form);
    if (chosen?.dataset.kind) return chosen.dataset.kind;
    if (method === 'cash') return 'cash';
    if (method === 'card') return 'card';
    if (method === 'gcash') return 'ewallet';
    return '';
}
function payNeedsProof(form) {
    const kind = payKind(form);
    return kind === 'card' || kind === 'ewallet' || kind === 'bank' || kind === 'online';
}
function payDownPercent(form) {
    return parseInt(form.querySelector('.pay-fields')?.dataset.downPercent || '0', 10) || 0;
}
function payAllowsDown(form) {
    return payDownPercent(form) > 0 && payKind(form) !== 'cash' && selectedPayMethod(form) !== '';
}
function payDue(form) {
    const total = readStayTotal(form);
    const plan = form.querySelector('input[name="payment_plan"]:checked')?.value || 'full';
    const online = payAllowsDown(form);
    const due = online && plan === 'down' ? Math.round(total * payDownPercent(form)) / 100 : total;
    return { total, due, balance: Math.round((total - due) * 100) / 100, plan: due < total ? 'down' : 'full' };
}
function markPayChoice(input) {
    const group = input?.closest('.lp-pay-plan-grid, .grid');
    if (!group) return;
    group.querySelectorAll('.pay-choice').forEach((label) => label.classList.remove('is-on'));
    input.closest('.pay-choice')?.classList.add('is-on');
}
function cardDigits(form) {
    return (form.querySelector('[name="card_number_ui"]')?.value || '').replace(/\D/g, '');
}
function cardLastFour(form) {
    const digits = cardDigits(form);
    return digits.length >= 4 ? digits.slice(-4) : '';
}
function cardReady(form) {
    const digits = cardDigits(form);
    const expiry = (form.querySelector('[name="card_expiry_ui"]')?.value || '').trim();
    const cvc = (form.querySelector('[name="card_cvc_ui"]')?.value || '').replace(/\D/g, '');
    return digits.length >= 12 && digits.length <= 19 && /^\d{2}\/\d{2}$/.test(expiry) && cvc.length >= 3;
}
function syncCardLastFour(form) {
    const field = form.querySelector('[name="card_last_four"]');
    if (field) field.value = cardLastFour(form);
}
function renderGcashQr(form) {
    const canvas = form.querySelector('canvas.js-gcash-qr');
    if (!canvas) return;
    const chosen = payOption(form);
    const quote = payDue(form);
    const number = chosen?.dataset.accountNumber || form.querySelector('.pay-fields')?.dataset.gcashNumber || '';
    const name = chosen?.dataset.accountName || form.querySelector('.pay-fields')?.dataset.gcashName || 'LOUIE JAY CALACAT';
    const text = [
        'Talisay Beach Resort',
        'GCash: ' + (number || 'Not set'),
        'Name: ' + name,
        'Amount: PHP ' + quote.due.toFixed(2),
        quote.plan === 'down' ? 'Down payment ' + payDownPercent(form) + '%' : 'Full payment',
        'This amount is fixed.'
    ].join('\n');
    if (!window.QRCode) return;
    try {
        if (typeof QRCode.toCanvas === 'function') {
            QRCode.toCanvas(canvas, text, { width: 180, margin: 1, errorCorrectionLevel: 'M' }, function () {});
            return;
        }
        const holder = document.createElement('div');
        new QRCode(holder, { text: text, width: canvas.width, height: canvas.height, correctLevel: QRCode.CorrectLevel ? QRCode.CorrectLevel.M : 0 });
        const drawn = holder.querySelector('canvas');
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        if (drawn) ctx.drawImage(drawn, 0, 0, canvas.width, canvas.height);
    } catch (error) {
        console.warn('QR code could not be drawn', error);
    }
}
function payDigits(value) {
    return (value || '').replace(/\D/g, '');
}
function referenceOk(form) {
    const raw = (form.querySelector('[name="reference_number"]')?.value || '').trim();
    if (selectedPayMethod(form) === 'gcash') return /^\d{13}$/.test(payDigits(raw));
    return /^[A-Za-z0-9][A-Za-z0-9 \-]{4,38}[A-Za-z0-9]$/.test(raw);
}
function receiptOk(form) {
    const file = form.querySelector('[name="proof_image"]')?.files?.[0];
    if (!file || file.size < 1 || file.size > 5 * 1024 * 1024) return false;
    const type = (file.type || '').toLowerCase();
    const name = (file.name || '').toLowerCase();
    return type === 'image/jpeg' || type === 'image/png' || type === 'image/webp' || /\.(jpe?g|png|webp)$/.test(name);
}
function hasAnyProofInput(form) {
    const raw = (form.querySelector('[name="reference_number"]')?.value || '').trim();
    const hasFile = (form.querySelector('[name="proof_image"]')?.files?.length || 0) > 0;
    return raw !== '' || hasFile;
}
function isGcashAutoQr(form) {
    return false;
}
function proofLater(form) {
    return form.querySelector('.pay-fields')?.dataset.proofLater === '1';
}
function termsOk(form) {
    const terms = form.querySelector('input[name="agree_terms"]');
    return !terms || terms.checked;
}
function paymentReady(form) {
    if (!termsOk(form)) return false;
    if (form.dataset.proofRequired === '1') return referenceOk(form) && receiptOk(form);
    const kind = payKind(form);
    if (payNeedsProof(form)) {
        if (selectedPayMethod(form) === 'card' && !cardReady(form)) return false;
        return proofLater(form) ? selectedPayMethod(form) !== '' : referenceOk(form) && receiptOk(form);
    }
    return kind === 'cash';
}
function proofMessage(form) {
    const method = selectedPayMethod(form);
    if (onlineGroupOn(form) && !method) return 'Under Online payment, choose Card or GCash.';
    if (!method) return 'Choose an online payment method.';
    if (!proofLater(form) && (form.dataset.proofRequired === '1' || payNeedsProof(form))) {
        const gcash = method === 'gcash';
        const card = method === 'card';
        if (card && !cardReady(form)) return 'Enter the card number, expiry (MM/YY), and CVC.';
        if (!referenceOk(form) && !receiptOk(form)) {
            return gcash
                ? 'Enter the 13-digit GCash reference number and upload your receipt screenshot.'
                : 'Enter the transaction reference and upload your receipt screenshot.';
        }
        if (!referenceOk(form)) {
            return gcash
                ? 'Enter the 13-digit GCash reference number.'
                : 'Enter the transaction reference from your receipt.';
        }
        if (!receiptOk(form)) return 'Upload a receipt screenshot (JPG, PNG, or WEBP, up to 5 MB).';
    }
    if (!termsOk(form)) return 'Please read and agree to the Terms & Conditions.';
    return '';
}
function syncPaySubmit(form) {
    if (!form) return;
    const kind = form.dataset.proofRequired === '1' ? 'ewallet' : payKind(form);
    const method = selectedPayMethod(form);
    const ready = paymentReady(form);
    const message = proofMessage(form);
    const note = form.querySelector('.js-proof-status');
    if (note) {
        note.textContent = message;
        note.hidden = message === '';
    }
    const proof = (kind === 'card' || kind === 'ewallet' || kind === 'bank' || kind === 'online') && (form.dataset.proofRequired === '1' || !proofLater(form));
    const reference = form.querySelector('[name="reference_number"]');
    const receipt = form.querySelector('[name="proof_image"]');
    if (reference) {
        reference.required = proof;
        reference.placeholder = method === 'gcash' ? 'Enter 13-digit GCash reference number' : 'Transaction reference number';
    }
    if (receipt) receipt.required = proof;
    const proofTitle = form.querySelector('.js-pay-proof-title');
    if (proofTitle) {
        proofTitle.textContent = 'Payment proof for the admin';
    }
    const proofCopy = form.querySelector('.js-pay-proof-copy');
    if (proofCopy) {
        proofCopy.textContent = method === 'gcash'
            ? 'Both are required. Enter the 13-digit reference from your GCash receipt and upload a screenshot of that receipt.'
            : 'Both are required. Enter the transaction reference from your receipt and upload a screenshot of that receipt.';
    }
    form.querySelectorAll('.js-proof-star').forEach((star) => { star.hidden = !proof; });
    form.querySelectorAll('button[type="submit"], #bookNowBtn, #payBtn').forEach((button) => {
        if (typeof window.lpLock === 'function') {
            window.lpLock(button, !ready, message || 'Complete all required payment fields first.', () => {
                const spot = form.querySelector('.js-proof-status:not([hidden])') || form.querySelector('.lp-pay-pick, .pay-fields');
                if (spot) spot.scrollIntoView({ block: 'center', behavior: 'smooth' });
            });
            return;
        }
        button.disabled = !ready;
        button.classList.toggle('is-locked', !ready);
        button.setAttribute('aria-disabled', ready ? 'false' : 'true');
    });
}
function refreshPayQuote(form) {
    if (!form) return;
    const quote = payDue(form);
    form.querySelectorAll('.js-pay-now, .js-qr-amount').forEach((node) => { node.textContent = peso(quote.due); });
    form.querySelectorAll('.js-qr-amount-raw').forEach((node) => {
        node.textContent = Number(quote.due || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    });
    form.querySelectorAll('.js-pay-balance').forEach((node) => { node.textContent = peso(quote.balance); });
    form.querySelectorAll('input[name="payment_plan"]:checked').forEach(markPayChoice);
    if (payNeedsProof(form)) renderGcashQr(form);
    syncPaySubmit(form);
}
function showPayPanels(form) {
    if (!form) return;
    const method = selectedPayMethod(form);
    const kind = payKind(form);
    const chosen = payOption(form);
    const online = payAllowsDown(form);
    const blank = form.querySelector('.lp-pay-blank');
    const pick = form.querySelector('.lp-pay-pick');
    const onlineBox = form.querySelector('.lp-pay-online');
    const onlineOn = onlineGroupOn(form) || method === 'card' || method === 'gcash';
    if (blank) blank.hidden = method !== '' || onlineOn;
    if (onlineBox) onlineBox.hidden = !onlineOn;
    if (pick) {
        pick.querySelector('.lp-pay-trigger')?.classList.toggle('is-on', method !== '');
        pick.querySelectorAll('label[data-method]').forEach((item) => item.classList.toggle('is-on', item.dataset.method === method));
        pick.querySelector('[data-online-option]')?.classList.toggle('is-on', onlineOn);
        pick.querySelectorAll('.lp-pay-wallet').forEach((button) => button.classList.toggle('is-on', button.dataset.wallet === method));
        const label = pick.querySelector('.lp-pay-label');
        if (label) label.textContent = chosen ? (chosen.textContent || chosen.dataset.method || 'Payment method').trim() : 'Payment method';
    }
    const accountName = chosen?.dataset.accountName || form.querySelector('.pay-fields')?.dataset.gcashName || '';
    const accountNumber = chosen?.dataset.accountNumber || form.querySelector('.pay-fields')?.dataset.gcashNumber || '';
    const nameNode = form.querySelector('.js-pay-account-name');
    const numberNode = form.querySelector('.js-pay-account-number');
    if (nameNode) nameNode.textContent = accountName || 'LOUIE JAY CALACAT';
    if (numberNode) numberNode.textContent = accountNumber || 'Account number will appear here';
    form.querySelectorAll('.pay-panel').forEach((panel) => panel.classList.add('hidden'));
    form.querySelectorAll('[name="payment_plan"]').forEach((field) => { field.disabled = !online; });
    form.querySelectorAll('[name="gcash_method"]').forEach((field) => { field.disabled = method !== 'gcash'; });
    if (online) form.querySelector('.pay-panel-plan')?.classList.remove('hidden');
    if (kind === 'card') form.querySelector('.pay-panel-card')?.classList.remove('hidden');
    if (payNeedsProof(form)) {
        if (method === 'gcash') {
            const qrNumber = form.querySelector('.js-pay-qr-number');
            const qrName = form.querySelector('.js-pay-qr-name');
            if (qrNumber) qrNumber.textContent = accountNumber || 'Account number will appear here';
            if (qrName) qrName.textContent = accountName || 'LOUIE JAY CALACAT';
            form.querySelector('.pay-panel-qr')?.classList.remove('hidden');
        }
        form.querySelector('.pay-panel-proof')?.classList.remove('hidden');
    }
    refreshPayQuote(form);
}
function pickOnlineMethod(form, code) {
    const radio = form.querySelector('input[data-online-method][value="' + code + '"]');
    if (radio) {
        radio.checked = true;
        form.querySelectorAll('input[name="payment_method"]').forEach((item) => {
            if (item !== radio) item.checked = false;
        });
    }
    const group = form.querySelector('[data-online-option] input');
    if (group) group.checked = true;
    showPayPanels(form);
}
function bindPayPicker(form) {
    const pick = form.querySelector('.lp-pay-pick');
    if (!pick || pick.dataset.bound === '1') return;
    pick.dataset.bound = '1';
    const trigger = pick.querySelector('.lp-pay-trigger');
    const menu = pick.querySelector('.lp-pay-menu');
    if (!trigger || !menu) {
        pick.querySelector('[data-online-option] input')?.addEventListener('change', () => {
            const current = selectedPayMethod(form);
            if (current !== 'card' && current !== 'gcash') {
                const first = pick.querySelector('.lp-pay-wallet');
                if (first) pickOnlineMethod(form, first.dataset.wallet);
                else showPayPanels(form);
            } else {
                showPayPanels(form);
            }
        });
        pick.querySelectorAll('.lp-pay-wallet').forEach((button) => {
            button.addEventListener('click', () => pickOnlineMethod(form, button.dataset.wallet));
        });
        return;
    }
    const field = pick.querySelector('input[name="payment_method"]');
    const closeMenu = () => {
        menu.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
    };
    trigger.addEventListener('click', () => {
        const open = menu.hidden;
        menu.hidden = !open;
        trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    menu.querySelectorAll('[data-method]').forEach((item) => {
        item.addEventListener('click', () => {
            field.value = item.dataset.method;
            closeMenu();
            showPayPanels(form);
        });
    });
    document.addEventListener('click', (event) => {
        if (!pick.contains(event.target)) closeMenu();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeMenu();
    });
}
function prepareResortPayment(form) {
    syncCardLastFour(form);
    syncPaySubmit(form);
    if (form.querySelector('.lp-pay-pick') && selectedPayMethod(form) === '') {
        alert(onlineGroupOn(form) ? 'Under Online payment, choose Card or GCash.' : 'Select a payment method first.');
        return false;
    }
    if (!paymentReady(form)) {
        const message = proofMessage(form);
        if (message) alert(message);
        return false;
    }
    // Never post full PAN / CVC — clear UI-only fields before submit.
    ['card_number_ui', 'card_expiry_ui', 'card_cvc_ui'].forEach((name) => {
        const field = form.querySelector('[name="' + name + '"]');
        if (field) field.value = '';
    });
    const terms = form.querySelector('input[name="agree_terms"]');
    if (terms && !terms.checked) {
        alert('Please read and agree to the Terms & Conditions before booking.');
        terms.focus();
        return false;
    }
    return true;
}
function bindPayForm(form) {
    if (!form || form.dataset.payReady === '1') return;
    const paymentForm = !!form.querySelector('.pay-panel');
    const proofForm = form.dataset.proofRequired === '1';
    if (!paymentForm && !proofForm) return;
    form.dataset.payReady = '1';
    bindPayPicker(form);
    form.addEventListener('input', () => syncPaySubmit(form));
    form.addEventListener('change', () => syncPaySubmit(form));
    const number = form.querySelector('[name="card_number_ui"]');
    if (number) {
        number.addEventListener('input', () => {
            let digits = number.value.replace(/\D/g, '').slice(0, 19);
            number.value = digits.replace(/(\d{4})(?=\d)/g, '$1 ').trim();
            syncPaySubmit(form);
        });
    }
    const expiry = form.querySelector('[name="card_expiry_ui"]');
    if (expiry) {
        expiry.addEventListener('input', () => {
            let digits = expiry.value.replace(/\D/g, '').slice(0, 4);
            if (digits.length >= 3) digits = digits.slice(0, 2) + '/' + digits.slice(2);
            expiry.value = digits;
            syncPaySubmit(form);
        });
    }
    if (paymentForm) showPayPanels(form);
    else syncPaySubmit(form);
}
function watchStayTotal(form) {
    const total = form.querySelector('.js-stay-total');
    if (!total || total.dataset.payWatch === '1' || !window.MutationObserver) return;
    total.dataset.payWatch = '1';
    new MutationObserver(() => refreshPayQuote(form)).observe(total, { childList: true, characterData: true, subtree: true });
    refreshPayQuote(form);
}
document.querySelectorAll('form').forEach(bindPayForm);
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('form').forEach((form) => {
        bindPayForm(form);
        watchStayTotal(form);
    });
});
</script>
