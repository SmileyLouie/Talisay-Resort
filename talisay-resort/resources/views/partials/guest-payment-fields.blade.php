@php
    \App\Models\PaymentMethod::ensureGuestMethods();
    $cardRow = \App\Models\PaymentMethod::lookup('card');
    $cardName = $cardRow?->receivingName() ?: \App\Models\PaymentMethod::DEFAULT_CARD_NAME;
    $cardNumber = $cardRow?->receivingNumber() ?: \App\Models\PaymentMethod::DEFAULT_CARD_NUMBER;
    $gcashRow = \App\Models\PaymentMethod::lookup('gcash');
    $gcashName = $gcashRow?->receivingName() ?: \App\Models\PaymentMethod::DEFAULT_GCASH_NAME;
    $gcashNumber = $gcashRow?->receivingNumber() ?: \App\Models\PaymentMethod::DEFAULT_GCASH_NUMBER;
    $gotymeRow = \App\Models\PaymentMethod::lookup('gotyme');
    $gotymeName = $gotymeRow?->receivingName() ?: \App\Models\PaymentMethod::DEFAULT_GOTYME_NAME;
    $gotymeNumber = $gotymeRow?->receivingNumber() ?: \App\Models\PaymentMethod::DEFAULT_GOTYME_NUMBER;
    $paymentMethods = ($paymentMethods ?? \App\Models\PaymentMethod::catalog())
        ->reject(fn($method) => in_array($method->code, $hideMethods ?? [], true))
        ->values();
    $byCode = $paymentMethods->keyBy('code');
    $card = $byCode->get('card');
    $gcash = $byCode->get('gcash');
    $gotyme = $byCode->get('gotyme');
    $methodCodes = $paymentMethods->pluck('code')->all();
    $downPercent = \App\Support\BookingRules::downPaymentEnabled() ? \App\Support\BookingRules::downPaymentPercent() : 0;
    $downPercentRoom = \App\Support\BookingRules::downPaymentEnabled('room') ? \App\Support\BookingRules::downPaymentPercentFor('room') : 0;
    $downPercentCottage = \App\Support\BookingRules::downPaymentEnabled('cottage') ? \App\Support\BookingRules::downPaymentPercentFor('cottage') : 0;
    $downPercentExclusive = \App\Support\BookingRules::downPaymentEnabled('exclusive') ? \App\Support\BookingRules::downPaymentPercentFor('exclusive') : 0;
    $allowCustomDp = \App\Support\BookingRules::downPaymentAllowCustom();
    $midChipPct = ($downPercent > 0 && $downPercent < 90) ? (int) round(($downPercent + 100) / 2) : 75;
    $pickedMethod = old('payment_method');
    $onlineOpen = in_array($pickedMethod, ['card', 'gcash', 'gotyme'], true);
    $cardAccount = $card ? \App\Models\PaymentMethod::details($card) : ['name' => $cardName, 'number' => $cardNumber, 'instructions' => ''];
    $gcashAccount = $gcash ? \App\Models\PaymentMethod::details($gcash) : ['name' => $gcashName, 'number' => $gcashNumber, 'instructions' => ''];
    $gotymeAccount = $gotyme ? \App\Models\PaymentMethod::details($gotyme) : ['name' => $gotymeName, 'number' => $gotymeNumber, 'instructions' => ''];
    $scannableBase = \App\Support\PortalSites::mobileScannableBase();
@endphp

<input type="hidden" name="card_last_four" value="{{ old('card_last_four') }}">

<div class="pay-fields" data-guest-proof="1"
    data-down-percent="{{ $downPercent }}"
    data-down-percent-room="{{ $downPercentRoom }}"
    data-down-percent-cottage="{{ $downPercentCottage }}"
    data-down-percent-exclusive="{{ $downPercentExclusive }}"
    data-down-allow-custom="{{ $allowCustomDp ? '1' : '0' }}"
    data-gateway-ready="0"
    data-proof-later="0" data-scannable-base="{{ $scannableBase }}" data-card-number="{{ $cardNumber }}"
    data-card-name="{{ $cardName }}" data-gcash-number="{{ $gcashNumber }}" data-gcash-name="{{ $gcashName }}"
    data-gotyme-number="{{ $gotymeNumber }}" data-gotyme-name="{{ $gotymeName }}">
    <div data-dp-card @if($downPercent <= 0) hidden @endif
        style="margin-bottom:0.9rem;padding:0.85rem 1rem;border-radius:0.85rem;border:1.5px solid #bae6fd;background:linear-gradient(135deg,#f0f9ff 0%,#e0f2fe 100%);color:#0c4a6e;">
        <div style="display:flex;align-items:flex-start;gap:0.6rem;">
            <i class="bi bi-shield-check" style="font-size:1.15rem;color:#0284c7;margin-top:2px;"></i>
            <div>
                <strong data-dp-title
                    style="display:block;font-size:0.88rem;margin-bottom:0.2rem;">{{ \App\Support\BookingRules::downPaymentPolicyTitle() }}
                    ({{ $downPercent }}%)</strong>
                <p data-dp-notice style="margin:0;font-size:0.78rem;line-height:1.45;color:#0369a1;">
                    {{ \App\Support\BookingRules::downPaymentPolicyNotice() }}
                </p>
                <ul data-dp-rules
                    style="margin:0.45rem 0 0;padding-left:1.1rem;font-size:0.74rem;line-height:1.45;color:#075985;">
                    @foreach(\App\Support\BookingRules::downPaymentPolicyRules() as $dpRule)
                        <li>{{ $dpRule }}</li>
                    @endforeach
                </ul>
                <p style="margin:0.55rem 0 0;padding-top:0.45rem;border-top:1px solid rgba(2,132,199,0.2);font-size:0.79rem;font-weight:700;color:#0f172a;">
                    <span class="js-dp-pct-label">{{ $downPercent }}% Down Payment</span>: <span class="js-dp-down-amt">₱0.00</span> · Full Payment: <span class="js-dp-full-amt">₱0.00</span>
                </p>
            </div>
        </div>
    </div>

    <div class="pay-panel-plan-always" data-dp-plan-wrap @if($downPercent <= 0) hidden @endif
        style="margin-bottom:0.95rem;padding:0.9rem 1rem;border-radius:0.85rem;border:1px solid #e2e8f0;background:#fff;">
        <p class="lp-pay-panel-title" style="margin:0 0 0.55rem;">Choose Payment Option</p>
        <div class="lp-pay-plan-grid">
            <label class="pay-choice {{ $downPercent > 0 ? 'is-on' : '' }}">
                <input type="radio" name="payment_plan" value="down" @checked($downPercent > 0) @disabled($downPercent <= 0) onchange="refreshPayQuote(this.form)">
                <span><strong data-dp-radio-title>{{ $downPercent }}% Down Payment</strong> <small data-dp-radio-sub
                        style="display:block;font-weight:500;opacity:.8;">Pay {{ $downPercent }}% now · Remaining balance at
                        resort</small></span>
            </label>
            <label class="pay-choice {{ $downPercent <= 0 ? 'is-on' : '' }}" data-dp-full-choice>
                <input type="radio" name="payment_plan" value="full" @checked($downPercent <= 0)
                    onchange="refreshPayQuote(this.form)">
                <span><strong>Full Payment (100%)</strong> <small style="display:block;font-weight:500;opacity:.8;">Pay
                        Now · Fully Paid</small></span>
            </label>
        </div>
        <div data-dp-id-lock-notice hidden
            style="margin-top:0.65rem;padding:0.65rem 0.85rem;border-radius:0.65rem;border:1px solid #fde68a;background:#fffbeb;color:#92400e;font-size:0.78rem;line-height:1.45;">
            <i class="bi bi-info-circle-fill" style="margin-right:4px;"></i>
            <strong><span class="js-dp-lock-pct">{{ $downPercent }}%</span> Down Payment required while your discount request is under review:</strong> Once the resort verifies your supporting ID, the approved discount will be applied to your booking total and remaining balance.
        </div>
        <div data-custom-dp-wrap
            style="margin-top:0.75rem;padding:0.75rem 0.9rem;border-radius:0.75rem;border:1px solid #cbd5e1;background:#f8fafc;">
            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:0.4rem;margin-bottom:0.45rem;">
                <label style="font-size:0.8rem;font-weight:700;color:#0f172a;margin:0;">
                    Custom Amount to Pay Now (₱)
                </label>
                <span class="js-custom-dp-range" style="font-size:0.72rem;font-weight:600;color:#0369a1;">
                    Min {{ $downPercent }}% · You may pay more
                </span>
            </div>
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:0.5rem;">
                <div style="position:relative;flex:1 1 160px;min-width:150px;">
                    <span style="position:absolute;left:11px;top:50%;transform:translateY(-50%);font-weight:700;color:#64748b;font-size:0.88rem;pointer-events:none;">₱</span>
                    <input type="number" name="custom_downpayment_amount" class="js-custom-dp-input"
                        step="0.01" min="0" inputmode="decimal"
                        value="{{ old('custom_downpayment_amount') }}"
                        placeholder="Enter amount (min {{ $downPercent }}%)"
                        oninput="onCustomDownpaymentInput(this)"
                        style="width:100%;padding:0.52rem 0.75rem 0.52rem 1.7rem;border-radius:0.65rem;border:1.5px solid #cbd5e1;background:#fff;font-size:0.9rem;font-weight:700;color:#0f172a;">
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:0.35rem;">
                    <button type="button" class="js-dp-chip" data-dp-chip="min" onclick="pickCustomDownpaymentChip(this, 'min')"
                        style="border:1px solid #bae6fd;background:#e0f2fe;color:#0369a1;border-radius:999px;padding:0.32rem 0.65rem;font-size:0.72rem;font-weight:700;cursor:pointer;">
                        Min {{ $downPercent }}%
                    </button>
                    <button type="button" class="js-dp-chip" data-dp-chip="mid" data-mid-pct="{{ $midChipPct }}" onclick="pickCustomDownpaymentChip(this, 'mid')"
                        style="border:1px solid #cbd5e1;background:#fff;color:#334155;border-radius:999px;padding:0.32rem 0.65rem;font-size:0.72rem;font-weight:700;cursor:pointer;">
                        {{ $midChipPct }}%
                    </button>
                    <button type="button" class="js-dp-chip" data-dp-chip="full" onclick="pickCustomDownpaymentChip(this, 'full')"
                        style="border:1px solid #cbd5e1;background:#fff;color:#334155;border-radius:999px;padding:0.32rem 0.65rem;font-size:0.72rem;font-weight:700;cursor:pointer;">
                        Full 100%
                    </button>
                </div>
            </div>
            <p class="js-custom-dp-err" hidden role="alert"
                style="margin:0.45rem 0 0;font-size:0.76rem;font-weight:700;color:#be123c;"></p>
        </div>
        <div class="pay-quote lp-pay-quote" style="margin-top:0.65rem;">
            <div><span>Pay now</span><strong class="js-pay-now">₱0.00</strong></div>
        </div>
        <div class="pay-plan-summary" style="margin-top:0.65rem;padding-top:0.55rem;border-top:1px solid #f1f5f9;display:flex;justify-content:space-between;align-items:center;font-size:0.84rem;color:#334155;">
            <span>Remaining Balance</span><strong class="js-pay-balance" style="color:#0f172a;">₱0.00</strong>
        </div>
    </div>

    @if(!empty($chooseMethod))
        @if(!empty($methodList))
            <div class="lp-pay-pick lp-pay-list" role="radiogroup" aria-label="Payment method">
                @if($card || $gcash || $gotyme)
                    <label class="lp-pay-option {{ $onlineOpen ? 'is-on' : '' }}" data-online-option
                        data-hint="Card, GCash, or GoTyme">
                        <input type="radio" name="pay_group" value="online" @checked($onlineOpen)>
                        <i class="bi bi-wallet2" aria-hidden="true"></i>
                        <span class="lp-pay-option-copy"><strong>Online payment</strong><em>Card, GCash, or GoTyme</em></span>
                    </label>
                    <div class="lp-pay-online" @unless($onlineOpen) hidden @endunless>
                        <p class="lp-pay-online-label">Pay with <span class="req-star" aria-hidden="true">*</span></p>
                        <div class="lp-pay-wallet-list">
                            @if($card)
                                <button type="button" class="lp-pay-wallet {{ $pickedMethod === 'card' ? 'is-on' : '' }}"
                                    data-wallet="card" data-kind="card" data-account-name="{{ $cardAccount['name'] }}"
                                    data-account-number="{{ $cardAccount['number'] }}"
                                    data-instructions="{{ $card->instructions ?: 'Enter your card details to pay automatically to the resort admin card.' }}">
                                    <i class="bi bi-credit-card-fill" aria-hidden="true"></i>Card
                                </button>
                            @endif
                            @if($gcash)
                                <button type="button" class="lp-pay-wallet {{ $pickedMethod === 'gcash' ? 'is-on' : '' }}"
                                    data-wallet="gcash" data-kind="ewallet" data-account-name="{{ $gcashAccount['name'] }}"
                                    data-account-number="{{ $gcashAccount['number'] }}" data-instructions="{{ $gcash->instructions }}">
                                    <i class="bi bi-phone-fill" aria-hidden="true"></i>GCash
                                </button>
                            @endif
                            @if($gotyme)
                                <button type="button" class="lp-pay-wallet {{ $pickedMethod === 'gotyme' ? 'is-on' : '' }}"
                                    data-wallet="gotyme" data-kind="bank" data-account-name="{{ $gotymeAccount['name'] }}"
                                    data-account-number="{{ $gotymeAccount['number'] }}"
                                    data-instructions="{{ $gotyme->instructions }}">
                                    <i class="bi bi-bank" aria-hidden="true"></i>GoTyme
                                </button>
                            @endif
                        </div>
                        <div class="lp-pay-online-values" aria-hidden="true">
                            @if($card)
                                <input type="radio" name="payment_method" value="card" data-online-method
                                    @checked($pickedMethod === 'card') data-method="card" data-kind="card"
                                    data-account-name="{{ $cardAccount['name'] }}" data-account-number="{{ $cardAccount['number'] }}"
                                    data-instructions="{{ $card->instructions }}">
                            @endif
                            @if($gcash)
                                <input type="radio" name="payment_method" value="gcash" data-online-method
                                    @checked($pickedMethod === 'gcash') data-method="gcash" data-kind="ewallet"
                                    data-account-name="{{ $gcashAccount['name'] }}" data-account-number="{{ $gcashAccount['number'] }}"
                                    data-instructions="{{ $gcash->instructions }}">
                            @endif
                            @if($gotyme)
                                <input type="radio" name="payment_method" value="gotyme" data-online-method
                                    @checked($pickedMethod === 'gotyme') data-method="gotyme" data-kind="bank"
                                    data-account-name="{{ $gotymeAccount['name'] }}"
                                    data-account-number="{{ $gotymeAccount['number'] }}"
                                    data-instructions="{{ $gotyme->instructions }}">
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
                        <button type="button" role="option" data-method="{{ $method->code }}" data-kind="{{ $method->kind }}"
                            data-account-name="{{ $account['name'] }}" data-account-number="{{ $account['number'] }}"
                            data-instructions="{{ $account['instructions'] }}">{{ $method->code === 'card' ? 'Card' : ($method->code === 'gcash' ? 'GCash' : ($method->code === 'gotyme' ? 'GoTyme' : $method->name)) }}</button>
                    @endforeach
                </div>
                <input type="hidden" name="payment_method"
                    value="{{ in_array($pickedMethod, $methodCodes, true) ? $pickedMethod : '' }}">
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

    <div class="pay-panel pay-panel-plan hidden" style="display:none !important;" aria-hidden="true"></div>

    <div class="pay-panel pay-panel-card hidden">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:0.5rem;flex-wrap:wrap;">
            <div style="display:flex;align-items:center;gap:0.45rem;">
                <span><i class="bi bi-credit-card-fill" aria-hidden="true"></i></span>
                <strong>Card payment</strong>
            </div>
            <span
                style="display:inline-flex;align-items:center;gap:0.35rem;background:#ecfdf5;color:#15803d;border:1px solid #bbf7d0;border-radius:999px;padding:0.2rem 0.65rem;font-size:0.75rem;font-weight:700;">
                <i class="bi bi-shield-check"></i>Auto-pay to Admin Card
            </span>
        </div>
        <div
            style="margin:0.7rem 0;padding:0.75rem 0.9rem;background:#f8fafc;border:1px solid #e2e8f0;border-radius:0.65rem;">
            <p
                style="margin:0;font-size:0.72rem;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;color:#64748b;">
                Credited to Resort Admin Card</p>
            <p style="margin:0.2rem 0 0;font-size:0.95rem;font-weight:800;color:#0f172a;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;"
                class="js-card-admin-number">{{ $cardNumber }}</p>
            <p style="margin:0.1rem 0 0;font-size:0.82rem;font-weight:600;color:#334155;" class="js-card-admin-name">
                {{ $cardName }}
            </p>
        </div>
        <p class="lp-pay-panel-copy">Enter your card details below. <strong class="js-pay-now">₱0.00</strong> will be
            automatically paid and credited to the resort admin card above when you continue.</p>
        <label>
            <span>Card number <span class="req-star" aria-hidden="true">*</span></span>
            <input type="text" name="card_number_ui" inputmode="numeric" autocomplete="cc-number"
                placeholder="4532 •••• •••• ••••" maxlength="23" aria-label="Card number">
        </label>
        <div class="pay-card-row">
            <label>
                <span>Expiry <span class="req-star" aria-hidden="true">*</span></span>
                <input type="text" name="card_expiry_ui" inputmode="numeric" autocomplete="cc-exp" placeholder="MM/YY"
                    maxlength="5" aria-label="Card expiry">
            </label>
            <label>
                <span>CVC <span class="req-star" aria-hidden="true">*</span></span>
                <input type="password" name="card_cvc_ui" inputmode="numeric" autocomplete="cc-csc" placeholder="CVC"
                    maxlength="4" aria-label="Card CVC">
            </label>
        </div>
        <p>Only the last 4 digits are saved with the booking. The full card number and CVC are not stored.</p>
        <ol class="lp-pay-steps">
            <li>Enter your card number, expiry (MM/YY), and CVC.</li>
            <li>Press <strong>Continue</strong> to pay <strong class="js-pay-now">₱0.00</strong> automatically to the
                Admin Card (<strong class="js-card-admin-name">{{ $cardName }}</strong>).</li>
        </ol>
    </div>

    <input type="hidden" name="gcash_method" value="receipt">

    <div class="pay-panel pay-panel-qr hidden">
        <div
            style="display:flex;align-items:center;justify-content:space-between;gap:0.5rem;flex-wrap:wrap;margin-bottom:0.5rem;">
            <p class="lp-pay-panel-title js-pay-qr-title" style="margin:0;"><i class="bi bi-qr-code-scan me-1"></i>GCash
                Auto-Generated QR</p>
            <span
                style="display:inline-flex;align-items:center;gap:0.3rem;background:#eff6ff;color:#0369a1;border:1px solid #bae6fd;border-radius:999px;padding:0.15rem 0.6rem;font-size:0.72rem;font-weight:700;">
                <i class="bi bi-phone"></i>Scan to auto-open app
            </span>
        </div>
        <div class="pay-qr-row">
            <canvas class="js-gcash-qr" width="168" height="168"></canvas>
            <div class="pay-qr-meta">
                <p class="lp-pay-panel-kicker">Fixed amount</p>
                <p class="lp-pay-qr-amount js-qr-amount">₱0.00</p>
                <p class="lp-pay-panel-kicker js-pay-qr-number-label">GCash number</p>
                <p class="lp-pay-account-number js-pay-qr-number js-pay-account-number">{{ $gcashNumber }}</p>
                <p class="lp-pay-account-name js-pay-qr-name js-pay-account-name">{{ $gcashName }}</p>
                <div style="display:flex;flex-wrap:wrap;gap:0.45rem;margin-top:0.55rem;">
                    <a href="/pay/open/gcash" target="_blank" rel="noopener" class="js-open-wallet-app"
                        onclick="return openWalletAppFromForm(event, this)"
                        style="display:inline-flex;align-items:center;gap:0.35rem;background:#0284c7;color:#fff;font-size:0.76rem;font-weight:800;padding:0.42rem 0.78rem;border-radius:0.55rem;text-decoration:none;box-shadow:0 2px 6px rgba(2,132,199,0.22);">
                        <i class="bi bi-box-arrow-up-right"></i><span class="js-open-wallet-label">Open GCash App</span>
                    </a>
                    <button type="button" onclick="copyWalletNumberFromForm(this)"
                        style="display:inline-flex;align-items:center;gap:0.3rem;background:#fff;color:#0f172a;border:1px solid #cbd5e1;font-size:0.75rem;font-weight:700;padding:0.4rem 0.7rem;border-radius:0.55rem;cursor:pointer;">
                        <i class="bi bi-copy"></i><span>Copy Number</span>
                    </button>
                </div>
                <p class="lp-pay-panel-copy js-pay-qr-caption" style="margin-top:0.55rem;">Scan this QR code with your
                    phone camera to automatically open the GCash app, or tap <strong>Open GCash App</strong> above.</p>
            </div>
        </div>
        <ol class="lp-pay-steps js-pay-qr-steps" style="margin-top:0.85rem;">
            <li class="js-pay-qr-step-1">Scan the QR code above with your phone camera (or tap <strong>Open GCash
                    App</strong>) to open GCash and send ₱<span class="js-qr-amount-raw">0.00</span> to <strong
                    class="js-pay-qr-step-number">{{ $gcashNumber }}</strong>.</li>
            <li class="js-pay-qr-step-2">Copy the 13-digit reference number (<code>Ref. No.</code>) from your GCash
                receipt.</li>
            <li>Enter the reference number and upload your receipt screenshot below, then press
                <strong>Continue</strong>.
            </li>
        </ol>
    </div>

    <div class="pay-panel pay-panel-proof hidden">
        <p class="lp-pay-panel-title js-pay-proof-title">Payment verification proof</p>
        <p class="lp-pay-panel-copy js-pay-proof-copy">Both are required. Enter your Transaction Reference Number and upload a screenshot of your payment receipt. Your payment will be verified by the resort before it is counted as paid.</p>
        <div class="lp-pay-proof-fields">
            <label>
                <span>Transaction Reference Number <span class="req-star js-proof-star"
                        aria-hidden="true">*</span></span>
                <input type="text" name="reference_number" inputmode="numeric" maxlength="40" autocomplete="off"
                    placeholder="Enter 13-digit reference number">
                <small class="js-ref-helper" style="display:block;margin-top:4px;font-size:11.5px;color:#64748b;font-weight:500;">Enter the 13-digit reference number shown on your payment receipt.</small>
                <small class="js-ref-error" role="alert" hidden style="display:block;margin-top:4px;font-size:11.5px;color:#dc2626;font-weight:700;"></small>
            </label>
            <label>
                <span>Receipt screenshot <span class="req-star js-proof-star" aria-hidden="true">*</span></span>
                <input type="file" name="proof_image" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp">
            </label>
        </div>
        <p class="js-proof-status pay-lock-note" role="alert" hidden></p>
    </div>

    <label class="pay-terms">
        <input type="checkbox" name="agree_terms" value="1" required @checked(old('agree_terms'))>
        <span>I have read and agree to the <a href="{{ route('public.terms') }}" target="_blank" rel="noopener">Terms
                &amp; Conditions</a>, including the cancellation and refund policy and the resort rules. <span
                class="req-star" aria-hidden="true">*</span></span>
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
        if (method === 'gotyme') return 'bank';
        return '';
    }
    function payNeedsProof(form) {
        const kind = payKind(form);
        return kind === 'ewallet' || kind === 'bank' || kind === 'online';
    }
    function payDownPercent(form) {
        const root = form.querySelector('.pay-fields');
        if (!root) return 0;
        const cat = (form.dataset.bookingCategory || '').toLowerCase();
        if (cat === 'cottage' && root.dataset.downPercentCottage !== undefined) {
            return parseInt(root.dataset.downPercentCottage || '0', 10) || 0;
        }
        if (cat === 'exclusive' && root.dataset.downPercentExclusive !== undefined) {
            return parseInt(root.dataset.downPercentExclusive || '0', 10) || 0;
        }
        if (cat === 'room' && root.dataset.downPercentRoom !== undefined) {
            return parseInt(root.dataset.downPercentRoom || '0', 10) || 0;
        }
        return parseInt(root.dataset.downPercent || '0', 10) || 0;
    }
    function payAllowCustomDown(form) {
        return form.querySelector('.pay-fields')?.dataset.downAllowCustom !== '0';
    }
    function payAllowsDown(form) {
        return payDownPercent(form) > 0 && payKind(form) !== 'cash';
    }
    function payDue(form) {
        const total = readStayTotal(form);
        const plan = form.querySelector('input[name="payment_plan"]:checked')?.value || 'full';
        const online = payAllowsDown(form);
        const pct = payDownPercent(form);
        const allowCustom = payAllowCustomDown(form);
        const minDue = (online && pct > 0) ? Math.round(total * pct) / 100 : total;
        const customInput = form.querySelector('.js-custom-dp-input');
        const idLocked = Boolean(form.querySelector('[data-dp-id-lock-notice]') && !form.querySelector('[data-dp-id-lock-notice]').hidden);
        const maxAllowed = (idLocked && total > 0) ? Math.max(minDue, Math.round(total * 80) / 100) : total;

        let due = (online && plan === 'down') ? minDue : total;
        let invalidMin = false;
        let invalidMax = false;
        if (online && plan === 'down' && allowCustom && customInput && customInput.value.trim() !== '') {
            const parsed = Math.round(parseFloat(customInput.value) * 100) / 100;
            if (Number.isFinite(parsed)) {
                if (total > 0 && parsed < minDue - 0.005) {
                    invalidMin = true;
                    due = parsed;
                } else if (total > 0 && parsed > maxAllowed + 0.005) {
                    invalidMax = true;
                    due = maxAllowed;
                } else {
                    due = Math.min(maxAllowed, parsed);
                }
            }
        }
        const safeDue = Math.max(0, Math.min(total, due));
        const balance = Math.max(0, Math.round((total - safeDue) * 100) / 100);
        return {
            total,
            due: invalidMin ? due : safeDue,
            minDue,
            maxAllowed,
            balance: invalidMin ? Math.max(0, Math.round((total - minDue) * 100) / 100) : balance,
            plan: (safeDue < total - 0.005 && online && plan === 'down') ? 'down' : 'full',
            invalidMin,
            invalidMax,
            idLocked,
        };
    }
    function onCustomDownpaymentInput(inputEl) {
        const form = inputEl?.closest('form');
        if (!form) return;
        inputEl.dataset.userEdited = '1';
        refreshPayQuote(form);
    }
    function pickCustomDownpaymentChip(btnEl, mode) {
        const form = btnEl?.closest('form');
        if (!form) return;
        const quote = payDue(form);
        const customInput = form.querySelector('.js-custom-dp-input');
        const downRadio = form.querySelector('input[name="payment_plan"][value="down"]');
        const fullRadio = form.querySelector('input[name="payment_plan"][value="full"]');
        if (mode === 'full' && fullRadio && !fullRadio.disabled) {
            fullRadio.checked = true;
            if (customInput) { customInput.value = ''; delete customInput.dataset.userEdited; }
            refreshPayQuote(form);
            return;
        }
        if (downRadio && !downRadio.disabled) downRadio.checked = true;
        if (customInput && quote.total > 0) {
            const dpPct = payDownPercent(form);
            const midPct = (dpPct > 0 && dpPct < 90) ? Math.round((dpPct + 100) / 2) : 75;
            const target = (mode === 'mid' || mode === '75')
                ? Math.min(quote.maxAllowed, Math.max(quote.minDue, Math.round(quote.total * midPct) / 100))
                : (mode === 'full' ? quote.maxAllowed : quote.minDue);
            customInput.value = target.toFixed(2);
            customInput.dataset.userEdited = '1';
        }
        refreshPayQuote(form);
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
    function walletLaunchUrl(form) {
        const method = selectedPayMethod(form) === 'gotyme' ? 'gotyme' : 'gcash';
        const chosen = payOption(form);
        const quote = payDue(form);
        const payRoot = form.querySelector('.pay-fields');
        const isGotyme = method === 'gotyme';
        const number = chosen?.dataset.accountNumber || (isGotyme ? payRoot?.dataset.gotymeNumber : payRoot?.dataset.gcashNumber) || '';
        const name = chosen?.dataset.accountName || (isGotyme ? payRoot?.dataset.gotymeName : payRoot?.dataset.gcashName) || 'LOUIE JAY CALACAT';
        const base = (payRoot?.dataset.scannableBase || window.location.origin).replace(/\/+$/, '');
        const params = new URLSearchParams({
            amount: quote.due.toFixed(2),
            number: number,
            name: name,
            plan: quote.plan
        });
        return base + '/pay/open/' + method + '?' + params.toString();
    }
    function openWalletAppFromForm(event, linkEl) {
        const form = linkEl?.closest('form');
        if (!form) return true;
        const method = selectedPayMethod(form) === 'gotyme' ? 'gotyme' : 'gcash';
        const chosen = payOption(form);
        const payRoot = form.querySelector('.pay-fields');
        const isGotyme = method === 'gotyme';
        const number = chosen?.dataset.accountNumber || (isGotyme ? payRoot?.dataset.gotymeNumber : payRoot?.dataset.gcashNumber) || '';
        if (number && navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(number).catch(() => { });
        }
        const url = walletLaunchUrl(form);
        linkEl.href = url;
        const ua = navigator.userAgent || '';
        if (/Android/i.test(ua)) {
            event.preventDefault();
            const pkg = isGotyme ? 'ph.gotyme.app' : 'com.globe.gcash.android';
            const scheme = isGotyme ? 'gotyme' : 'gcash';
            window.location.href = 'intent://#Intent;scheme=' + scheme + ';package=' + pkg + ';S.browser_fallback_url=' + encodeURIComponent(url) + ';end';
            return false;
        }
        if (/iPhone|iPad|iPod/i.test(ua)) {
            event.preventDefault();
            window.location.href = isGotyme ? 'gotyme://' : 'gcash://';
            setTimeout(() => { if (!document.hidden) window.location.href = url; }, 1800);
            return false;
        }
        return true;
    }
    function copyWalletNumberFromForm(btnEl) {
        const form = btnEl?.closest('form');
        if (!form) return;
        const method = selectedPayMethod(form);
        const chosen = payOption(form);
        const payRoot = form.querySelector('.pay-fields');
        const isGotyme = method === 'gotyme';
        const number = chosen?.dataset.accountNumber || (isGotyme ? payRoot?.dataset.gotymeNumber : payRoot?.dataset.gcashNumber) || '09631180498';
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(number).catch(() => { });
        }
        const span = btnEl.querySelector('span');
        if (span) {
            const old = span.textContent;
            span.textContent = 'Copied ' + number + '!';
            setTimeout(() => { span.textContent = old; }, 1800);
        }
    }
    function renderGcashQr(form) {
        const canvas = form.querySelector('canvas.js-gcash-qr');
        if (!canvas) return;
        const text = walletLaunchUrl(form);
        const openLink = form.querySelector('.js-open-wallet-app');
        if (openLink) openLink.href = text;
        if (!window.QRCode) return;
        try {
            if (typeof QRCode.toCanvas === 'function') {
                QRCode.toCanvas(canvas, text, { width: 180, margin: 1, errorCorrectionLevel: 'M' }, function () { });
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
    function referenceValidation(form) {
        const refInput = form.querySelector('[name="reference_number"]');
        const raw = refInput ? String(refInput.value || '') : '';
        const method = form.dataset.proofRequired === '1' ? 'gcash' : selectedPayMethod(form);
        if (window.TalisayTourist && typeof window.TalisayTourist.validateTransactionReference === 'function') {
            return window.TalisayTourist.validateTransactionReference(method, raw);
        }
        const trimmed = raw.trim();
        if (method === 'gcash') {
            return /^[0-9]{13}$/.test(trimmed)
                ? { valid: true, value: trimmed, message: '' }
                : { valid: false, value: trimmed, message: 'Please enter exactly 13 digits.' };
        }
        return /^[A-Za-z0-9][A-Za-z0-9 \-]{4,38}[A-Za-z0-9]$/.test(trimmed)
            ? { valid: true, value: trimmed, message: '' }
            : { valid: false, value: trimmed, message: 'Enter a valid transaction reference number (6 to 40 letters or numbers).' };
    }
    function referenceOk(form) {
        return referenceValidation(form).valid;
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
        const qCheck = payDue(form);
        if (qCheck.invalidMin || qCheck.invalidMax) return false;
        if (form.dataset.proofRequired === '1') return referenceOk(form) && receiptOk(form);
        const kind = payKind(form);
        if (kind === 'card' || selectedPayMethod(form) === 'card') {
            return cardReady(form);
        }
        if (payNeedsProof(form)) {
            return proofLater(form) ? selectedPayMethod(form) !== '' : referenceOk(form) && receiptOk(form);
        }
        return kind === 'cash';
    }
    function proofMessage(form) {
        const qMsg = payDue(form);
        if (qMsg.invalidMin) {
            return 'Down payment cannot be less than the ' + payDownPercent(form) + '% minimum (' + peso(qMsg.minDue) + ').';
        }
        if (qMsg.invalidMax) {
            return 'Maximum upfront payment allowed right now is ' + peso(qMsg.maxAllowed) + '.';
        }
        const method = selectedPayMethod(form);
        if (onlineGroupOn(form) && !method) return 'Under Online payment, choose Card, GCash, or GoTyme.';
        if (!method) return 'Choose an online payment method.';
        if (method === 'card') {
            if (!cardReady(form)) return 'Enter a valid card number, expiry (MM/YY), and CVC to pay automatically.';
            if (!termsOk(form)) return 'Please read and agree to the Terms & Conditions.';
            return '';
        }
        if (!proofLater(form) && (form.dataset.proofRequired === '1' || payNeedsProof(form))) {
            const refCheck = referenceValidation(form);
            if (!refCheck.valid) {
                return refCheck.message || 'Please enter exactly 13 digits.';
            }
            if (!receiptOk(form)) return 'Upload a receipt screenshot (JPG, PNG, or WEBP, up to 5 MB).';
        }
        if (!termsOk(form)) return 'Please read and agree to the Terms & Conditions.';
        return '';
    }
    function syncPaySubmit(form) {
        if (!form) return;
        const kind = form.dataset.proofRequired === '1' ? 'ewallet' : payKind(form);
        const method = form.dataset.proofRequired === '1' ? 'gcash' : selectedPayMethod(form);
        const ready = paymentReady(form);
        const message = proofMessage(form);
        const note = form.querySelector('.js-proof-status');
        if (note) {
            note.textContent = message;
            note.hidden = message === '';
        }
        const proof = (kind === 'ewallet' || kind === 'bank' || kind === 'online') && (form.dataset.proofRequired === '1' || !proofLater(form));
        const reference = form.querySelector('[name="reference_number"]');
        const refHelper = form.querySelector('.js-ref-helper');
        const refError = form.querySelector('.js-ref-error');
        const receipt = form.querySelector('[name="proof_image"]');
        if (reference) {
            reference.required = proof;
            reference.disabled = !proof;
            const isGcash = method === 'gcash';
            reference.setAttribute('inputmode', isGcash ? 'numeric' : 'text');
            reference.maxLength = isGcash ? 13 : 40;
            reference.placeholder = isGcash
                ? 'Enter 13-digit reference number'
                : (method === 'gotyme' ? 'Enter GoTyme transaction reference number' : 'Transaction Reference Number');
            if (refHelper) {
                refHelper.textContent = isGcash
                    ? 'Enter the 13-digit reference number shown on your payment receipt.'
                    : 'Enter the transaction reference number shown on your payment receipt.';
            }
            if (refError) {
                const rawVal = String(reference.value || '').trim();
                const check = referenceValidation(form);
                if (proof && rawVal !== '' && !check.valid) {
                    refError.textContent = check.message;
                    refError.hidden = false;
                    reference.setAttribute('aria-invalid', 'true');
                    reference.style.borderColor = '#dc2626';
                } else {
                    refError.textContent = '';
                    refError.hidden = true;
                    reference.removeAttribute('aria-invalid');
                    reference.style.borderColor = '';
                }
            }
        }
        if (receipt) {
            receipt.required = proof;
            receipt.disabled = !proof;
        }
        const proofTitle = form.querySelector('.js-pay-proof-title');
        if (proofTitle) {
            proofTitle.textContent = 'Payment verification proof';
        }
        const proofCopy = form.querySelector('.js-pay-proof-copy');
        if (proofCopy) {
            proofCopy.textContent = method === 'gcash'
                ? 'Enter the 13-digit reference number shown on your GCash receipt and upload a clear screenshot. Payments are counted once verified.'
                : (method === 'gotyme'
                    ? 'Enter the transaction reference number shown on your GoTyme receipt and upload a clear screenshot. Payments are counted once verified.'
                    : 'Enter the transaction reference number shown on your receipt and upload a clear screenshot.');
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
        const dpPct = payDownPercent(form);
        const allowCustom = payAllowCustomDown(form);
        const dpAmt = dpPct > 0 ? Math.round(quote.total * dpPct) / 100 : 0;
        form.querySelectorAll('.js-dp-down-amt').forEach((node) => { node.textContent = peso(dpAmt); });
        form.querySelectorAll('.js-dp-full-amt').forEach((node) => { node.textContent = peso(quote.total); });
        form.querySelectorAll('.js-dp-pct-label').forEach((node) => { node.textContent = dpPct + '% Down Payment'; });
        form.querySelectorAll('.js-dp-lock-pct').forEach((node) => { node.textContent = dpPct + '%'; });
        const dpRadioTitle = form.querySelector('[data-dp-radio-title]');
        const dpRadioSub = form.querySelector('[data-dp-radio-sub]');
        if (dpRadioTitle && dpPct > 0) dpRadioTitle.textContent = dpPct + '% Down Payment';
        if (dpRadioSub && dpPct > 0) dpRadioSub.textContent = 'Pay ' + dpPct + '% now · Remaining balance at resort';
        const minChip = form.querySelector('[data-dp-chip="min"]');
        const midChip = form.querySelector('[data-dp-chip="mid"]');
        if (minChip && dpPct > 0) minChip.textContent = 'Min ' + dpPct + '%';
        if (midChip && dpPct > 0) {
            const midPct = dpPct < 90 ? Math.round((dpPct + 100) / 2) : 75;
            midChip.dataset.midPct = String(midPct);
            midChip.textContent = midPct + '%';
            midChip.hidden = dpPct >= 90;
        }

        // Sync adaptive custom downpayment box visibility, min/max, and inline error
        const planVal = form.querySelector('input[name="payment_plan"]:checked')?.value || 'full';
        const customWrap = form.querySelector('[data-custom-dp-wrap]');
        const customInput = form.querySelector('.js-custom-dp-input');
        const customRange = form.querySelector('.js-custom-dp-range');
        const customErr = form.querySelector('.js-custom-dp-err');
        const showCustom = allowCustom && dpPct > 0 && planVal === 'down' && quote.total > 0;
        if (customWrap) customWrap.hidden = !showCustom;
        if (customInput) {
            customInput.disabled = !showCustom;
            if (showCustom) {
                customInput.min = quote.minDue.toFixed(2);
                customInput.max = quote.maxAllowed.toFixed(2);
                if (!customInput.dataset.userEdited || customInput.value.trim() === '') {
                    customInput.placeholder = quote.minDue.toFixed(2) + ' (min ' + dpPct + '%)';
                }
                customInput.style.borderColor = (quote.invalidMin || quote.invalidMax) ? '#e11d48' : '#cbd5e1';
            }
        }
        if (customRange && showCustom) {
            customRange.textContent = 'Min ' + peso(quote.minDue) + ' (' + dpPct + '%) · Up to ' + peso(quote.maxAllowed);
        }
        if (customErr) {
            if (showCustom && quote.invalidMin) {
                customErr.textContent = 'Cannot send less than the ' + dpPct + '% minimum down payment (' + peso(quote.minDue) + ').';
                customErr.hidden = false;
            } else if (showCustom && quote.invalidMax) {
                customErr.textContent = 'Amount cannot exceed ' + peso(quote.maxAllowed) + (quote.idLocked ? ' while your discount request is under review.' : '.');
                customErr.hidden = false;
            } else {
                customErr.hidden = true;
            }
        }
        const fullChip = form.querySelector('[data-dp-chip="full"]');
        if (fullChip) fullChip.hidden = Boolean(quote.idLocked);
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
        const onlineOn = onlineGroupOn(form) || ['card', 'gcash', 'gotyme'].includes(method);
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
        const payRoot = form.querySelector('.pay-fields');
        const isGotyme = method === 'gotyme';
        const accountName = chosen?.dataset.accountName || (isGotyme ? payRoot?.dataset.gotymeName : payRoot?.dataset.gcashName) || '';
        const accountNumber = chosen?.dataset.accountNumber || (isGotyme ? payRoot?.dataset.gotymeNumber : payRoot?.dataset.gcashNumber) || '';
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
            if (method === 'gcash' || method === 'gotyme') {
                const qrTitle = form.querySelector('.js-pay-qr-title');
                const qrNumLabel = form.querySelector('.js-pay-qr-number-label');
                const qrNumber = form.querySelector('.js-pay-qr-number');
                const qrName = form.querySelector('.js-pay-qr-name');
                const qrCaption = form.querySelector('.js-pay-qr-caption');
                const step1 = form.querySelector('.js-pay-qr-step-1');
                const step2 = form.querySelector('.js-pay-qr-step-2');
                if (qrTitle) {
                    qrTitle.innerHTML = isGotyme
                        ? '<i class="bi bi-qr-code-scan me-1"></i>GoTyme Account &amp; QR'
                        : '<i class="bi bi-qr-code-scan me-1"></i>GCash Auto-Generated QR';
                }
                if (qrNumLabel) qrNumLabel.textContent = isGotyme ? 'GoTyme account / mobile' : 'GCash number';
                if (qrNumber) qrNumber.textContent = accountNumber || 'Account number will appear here';
                if (qrName) qrName.textContent = accountName || 'LOUIE JAY CALACAT';
                const openBtnLabel = form.querySelector('.js-open-wallet-label');
                if (openBtnLabel) openBtnLabel.textContent = isGotyme ? 'Open GoTyme App' : 'Open GCash App';
                if (qrCaption) {
                    qrCaption.innerHTML = isGotyme
                        ? 'Scan this QR code with your phone camera to automatically open the <strong>GoTyme</strong> app, or tap <strong>Open GoTyme App</strong> above.'
                        : 'Scan this QR code with your phone camera to automatically open the <strong>GCash</strong> app, or tap <strong>Open GCash App</strong> above.';
                }
                if (step1) {
                    const quote = payDue(form);
                    const amtStr = Number(quote.due || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    step1.innerHTML = isGotyme
                        ? 'Scan the QR code above with your phone camera (or tap <strong>Open GoTyme App</strong>) to open GoTyme and transfer ₱<span class="js-qr-amount-raw">' + amtStr + '</span> to <strong class="js-pay-qr-step-number">' + (accountNumber || '09631180498') + '</strong>.'
                        : 'Scan the QR code above with your phone camera (or tap <strong>Open GCash App</strong>) to open GCash and send ₱<span class="js-qr-amount-raw">' + amtStr + '</span> to <strong class="js-pay-qr-step-number">' + (accountNumber || '09631180498') + '</strong>.';
                }
                if (step2) {
                    step2.innerHTML = isGotyme
                        ? 'Copy the transaction reference number from your GoTyme receipt.'
                        : 'Copy the 13-digit reference number (<code>Ref. No.</code>) from your GCash receipt.';
                }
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
                if (!['card', 'gcash', 'gotyme'].includes(current)) {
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
        const note = form.querySelector('.js-proof-status');
        const showInline = (msg, focusEl) => {
            if (note) {
                note.textContent = msg;
                note.hidden = false;
                note.scrollIntoView({ block: 'center', behavior: 'smooth' });
            }
            if (focusEl && typeof focusEl.focus === 'function') focusEl.focus();
        };
        if (form.querySelector('.lp-pay-pick') && selectedPayMethod(form) === '') {
            showInline(onlineGroupOn(form) ? 'Under Online payment, choose Card, GCash, or GoTyme.' : 'Select a payment method first.');
            return false;
        }
        if (!paymentReady(form)) {
            const refInput = form.querySelector('[name="reference_number"]');
            const refError = form.querySelector('.js-ref-error');
            const refCheck = referenceValidation(form);
            if (refInput && !refInput.disabled && !refCheck.valid && refError) {
                refError.textContent = refCheck.message;
                refError.hidden = false;
                refInput.style.borderColor = '#dc2626';
            }
            const message = proofMessage(form);
            if (message) showInline(message, (!refCheck.valid && refInput && !refInput.disabled) ? refInput : null);
            return false;
        }
        // Never post full PAN / CVC — clear UI-only fields before submit.
        ['card_number_ui', 'card_expiry_ui', 'card_cvc_ui'].forEach((name) => {
            const field = form.querySelector('[name="' + name + '"]');
            if (field) field.value = '';
        });
        const terms = form.querySelector('input[name="agree_terms"]');
        if (terms && !terms.checked) {
            showInline('Please read and agree to the Terms & Conditions before booking.', terms);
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