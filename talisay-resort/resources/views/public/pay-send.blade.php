@extends('layouts.public')

@section('title', 'Send your payment – ' . $resortInfo['name'])

@php
    $booking = $payment->booking;
    $meta = $payment->metadata ?? [];
    $methodName = $method->name ?? \App\Models\PaymentMethod::labels()[$payment->gateway] ?? 'Online payment';
    $qr = $method?->qrUrl();
    $amount = number_format($payment->chargeAmount(), 2, '.', '');
    $together = $payment->groupPayments()->filter(fn($other) => $other->booking && $other->booking->status !== \App\Models\Booking::STATUS_CANCELLED);
    $what = $booking?->isSpecialResort() ? 'Full-resort booking' : collect([$booking?->accommodationUnit->unit_number ?? 'Stay'])->merge($together->map(fn($other) => $other->booking->accommodationUnit->unit_number ?? 'Stay'))->implode(', ');
    $refs = collect([$booking->reference_no ?? ''])->merge($together->map(fn($other) => $other->booking->reference_no))->implode(', ');
    $cancelled = $booking?->status === \App\Models\Booking::STATUS_CANCELLED;
    $state = match (true) {
        $payment->status === 'success' => 'paid',
        $cancelled => 'cancelled',
        $payment->status === 'failed' && ($meta['proof_status'] ?? '') === 'rejected' => 'rejected',
        $payment->status === 'pending' && $payment->proof_path && $payment->transaction_id => 'checking',
        default => 'send',
    };
    $isChangeDeposit = ! empty($meta['booking_change_quote_id']);
    $holdEnds = $state === 'send' && $booking && !$viaXendit && !$isChangeDeposit
        ? $booking->created_at?->copy()->addMinutes($holdMinutes)
        : null;
    $isGcash = $payment->gateway === 'gcash';
    $xenditInfo = $meta['xendit'] ?? [];
    $xenditChannel = str_replace('_', ' ', (string) ($xenditInfo['channel'] ?? ''));
@endphp

@section('content')
    <section class="lp-banner lp-banner-book" style="background-image:url('/images/hero-landing.jpg')">
        <div class="lp-banner-box">
            <div class="lp-eyebrow">Payment</div>
            <h1>{{ $viaXendit ? 'Confirm your payment' : 'Pay with ' . $methodName }}</h1>
            <p>{{ $together->isNotEmpty() ? 'Bookings' : 'Booking' }} {{ $refs }} · {{ $what }}</p>
        </div>
    </section>

    <section class="lp-book-page lp-paysend">
        <div class="lp-section">
            @if(session('success'))
                <div class="lp-note lp-note-ok"><i class="bi bi-check-circle-fill"></i> {{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="lp-note lp-note-bad" role="alert"><i class="bi bi-exclamation-triangle-fill"></i>
                    {{ session('error') }}
                </div>
            @endif
            @if($errors->any())
                <div class="lp-note lp-note-bad" role="alert">
                    <ul>@foreach($errors->all() as $error)
                    <li>{{ $error }}</li>@endforeach
                    </ul>
                </div>
            @endif

            @php
                $singleGcashQr = $isGcash && !empty($localGcash) && $state === 'send';
            @endphp
            <div class="lp-paysend-grid" @if($singleGcashQr) style="grid-template-columns:minmax(0, 520px);justify-content:center;" @endif>
                @if($viaXendit)
                    <div class="lp-paysend-card lp-paysend-account">
                        <div class="lp-label">Step 1</div>
                        <h2>Pay ₱{{ number_format($payment->chargeAmount(), 2) }} on Xendit</h2>
                        <div class="lp-paysend-state {{ $xenditReceived || $state === 'paid' ? 'is-ok' : 'is-wait' }}">
                            <i
                                class="bi {{ $xenditReceived || $state === 'paid' ? 'bi-check-circle-fill' : 'bi-hourglass-split' }}"></i>
                            <p>
                                @if($xenditReceived || $state === 'paid')
                                    Xendit received your payment.
                                @else
                                    Xendit has not received your payment yet. If you already paid, wait a minute and refresh this
                                    page.
                                @endif
                            </p>
                        </div>
                        <dl class="lp-paysend-details">
                            <div>
                                <dt>Amount due</dt>
                                <dd><strong>₱{{ number_format($payment->chargeAmount(), 2) }}</strong></dd>
                            </div>
                            @if(isset($xenditInfo['paid_amount']))
                                <div>
                                    <dt>Xendit received</dt>
                                    <dd>₱{{ number_format((float) $xenditInfo['paid_amount'], 2) }}</dd>
                                </div>
                            @endif
                            @if($xenditChannel !== '')
                                <div>
                                    <dt>Paid with</dt>
                                    <dd>{{ $xenditChannel }}</dd>
                                </div>
                            @endif
                        </dl>
                        @if(!$xenditReceived && in_array($state, ['send', 'rejected'], true))
                            <a href="{{ route('tourist.payments.pay-online', $payment) }}" class="lp-btn lp-btn-navy">Pay on Xendit
                                <i class="bi bi-box-arrow-up-right"></i></a>
                        @endif
                    </div>
                @else
                    <div class="lp-paysend-card lp-paysend-account">
                        <div class="lp-label">Step 1</div>
                        <h2>Send exactly ₱{{ number_format($payment->chargeAmount(), 2) }}</h2>
                        @if($isGcash && !empty($localGcash))
                            <div class="gc-qr-stage"
                                style="background:linear-gradient(180deg,#007dfe 0%,#005ce6 100%);border-radius:18px;padding:18px;color:#fff;text-align:center;margin:10px 0 14px;box-shadow:0 14px 32px rgba(0,125,254,.22);">
                                <div
                                    style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;font-size:.76rem;font-weight:800;">
                                    <span style="display:inline-flex;align-items:center;gap:6px;"><i class="bi bi-phone-fill"></i>
                                        GCash Express Pay</span>
                                    <span style="background:rgba(255,255,255,.18);padding:3px 9px;border-radius:999px;font-size:.68rem;">Auto-Generated QR</span>
                                </div>
                                <div
                                    style="background:#fff;border-radius:14px;padding:14px;display:inline-flex;flex-direction:column;align-items:center;gap:8px;box-shadow:0 8px 20px rgba(0,0,0,.14);">
                                    <div id="localGcashQrBox" data-qr-url="{{ $localGcash['checkout_url'] }}"
                                        style="width:200px;height:200px;display:flex;align-items:center;justify-content:center;">
                                    </div>
                                    <span
                                        style="color:#0f172a;font-size:.74rem;font-weight:800;">₱{{ number_format($payment->chargeAmount(), 2) }}
                                        · {{ $localGcash['booking_ref'] }}</span>
                                </div>
                                <p style="margin:12px 0 10px;font-size:.78rem;line-height:1.45;color:rgba(255,255,255,.92);">
                                    Scan this QR code with your phone or click below to open the integrated GCash payment screen on
                                    localhost.
                                </p>
                                @if(in_array($state, ['send', 'rejected'], true))
                                    <div style="display:flex;flex-direction:column;gap:8px;">
                                        <a href="{{ $localGcash['checkout_url'] }}" target="_blank" rel="noopener"
                                            style="display:inline-flex;align-items:center;justify-content:center;gap:8px;background:#fff;color:#005ce6;font-weight:800;font-size:.88rem;padding:12px 16px;border-radius:12px;text-decoration:none;box-shadow:0 6px 14px rgba(0,0,0,.12);">
                                            <i class="bi bi-qr-code-scan"></i> Pay with GCash Now (Open Screen) <i
                                                class="bi bi-box-arrow-up-right"></i>
                                        </a>
                                        <a href="{{ route('wallet.app.launch', ['method' => 'gcash', 'amount' => $amount, 'number' => $account['number'], 'name' => $account['name'], 'ref' => $refs]) }}" target="_blank" rel="noopener"
                                            style="display:inline-flex;align-items:center;justify-content:center;gap:8px;background:rgba(255,255,255,.22);color:#fff;border:1px solid rgba(255,255,255,.45);font-weight:800;font-size:.82rem;padding:10px 14px;border-radius:12px;text-decoration:none;">
                                            <i class="bi bi-phone-fill"></i> Open GCash App on Phone <i class="bi bi-box-arrow-up-right"></i>
                                        </a>
                                        <button type="button" class="lp-paysend-copy" data-copy="{{ $localGcash['checkout_url'] }}"
                                            style="background:rgba(255,255,255,.16);color:#fff;border:1px solid rgba(255,255,255,.32);border-radius:10px;padding:7px 12px;font-size:.74rem;font-weight:700;cursor:pointer;">
                                            <i class="bi bi-link-45deg"></i> Copy QR Payment Link
                                        </button>
                                    </div>
                                    <div id="gcashLivePollNote"
                                        style="margin-top:10px;font-size:.74rem;font-weight:700;color:#dbeafe;display:inline-flex;align-items:center;gap:6px;">
                                        <i class="bi bi-arrow-repeat"></i> Waiting for GCash payment… this page confirms automatically.
                                    </div>
                                @elseif($state === 'paid')
                                    <div
                                        style="margin-top:6px;background:rgba(16,185,129,.22);border:1px solid rgba(167,243,208,.5);border-radius:10px;padding:8px 12px;font-size:.8rem;font-weight:800;color:#ecfdf5;">
                                        <i class="bi bi-check-circle-fill"></i> Paid · Ref. No. {{ $payment->transaction_id }}
                                    </div>
                                @endif
                            </div>
                        @elseif($qr)
                            <img src="{{ $qr }}" alt="{{ $methodName }} QR code of {{ $account['name'] }}" class="lp-paysend-qr">
                            <p class="lp-paysend-tip">Scan this QR code in your {{ $methodName }} app, or send to the number below.
                            </p>
                            @if(in_array($payment->gateway, ['gcash', 'gotyme'], true))
                                @php
                                    $scannableLaunch = rtrim(\App\Support\PortalSites::mobileScannableBase(), '/').route('wallet.app.launch', ['method' => $payment->gateway, 'amount' => $amount, 'number' => $account['number'], 'name' => $account['name'], 'ref' => $refs], false);
                                @endphp
                                <div style="margin:10px 0 14px;">
                                    <a href="{{ $scannableLaunch }}" target="_blank" rel="noopener" class="lp-btn lp-btn-navy" style="width:100%;justify-content:center;">
                                        <i class="bi bi-phone-fill"></i> Open {{ $methodName }} App <i class="bi bi-box-arrow-up-right"></i>
                                    </a>
                                </div>
                            @endif
                        @else
                            @if(in_array($payment->gateway, ['gcash', 'gotyme'], true))
                                @php
                                    $walletLaunchLink = rtrim(\App\Support\PortalSites::mobileScannableBase(), '/').route('wallet.app.launch', ['method' => $payment->gateway, 'amount' => $amount, 'number' => $account['number'], 'name' => $account['name'], 'ref' => $refs], false);
                                @endphp
                                <div style="background:#f8fafc;border:1.5px solid #bae6fd;border-radius:16px;padding:16px;text-align:center;margin:10px 0 14px;">
                                    <div id="localGcashQrBox" data-qr-url="{{ $walletLaunchLink }}" style="width:200px;height:200px;margin:0 auto 10px;display:flex;align-items:center;justify-content:center;background:#fff;padding:10px;border-radius:12px;border:1px solid #e2e8f0;"></div>
                                    <p style="margin:0 0 10px;font-size:.78rem;color:#334155;">Scan this QR code with your phone camera to automatically open the <strong>{{ $methodName }}</strong> app.</p>
                                    <a href="{{ $walletLaunchLink }}" target="_blank" rel="noopener" class="lp-btn lp-btn-navy" style="width:100%;justify-content:center;">
                                        <i class="bi bi-box-arrow-up-right"></i> Open {{ $methodName }} App
                                    </a>
                                </div>
                            @else
                                <p class="lp-paysend-tip">Send the money in your {{ $methodName }} app to this account.</p>
                            @endif
                        @endif
                        <dl class="lp-paysend-details">
                            <div>
                                <dt>Account name</dt>
                                <dd>{{ $account['name'] ?: $resortInfo['name'] }}</dd>
                            </div>
                            <div>
                                <dt>Account number</dt>
                                <dd>
                                    <span id="paysendNumber">{{ $account['number'] }}</span>
                                    <button type="button" class="lp-paysend-copy" data-copy="{{ $account['number'] }}"><i
                                            class="bi bi-copy"></i> Copy</button>
                                </dd>
                            </div>
                            <div>
                                <dt>Amount</dt>
                                <dd>
                                    <strong>₱{{ number_format($payment->chargeAmount(), 2) }}</strong>
                                    <button type="button" class="lp-paysend-copy" data-copy="{{ $amount }}"><i
                                            class="bi bi-copy"></i> Copy</button>
                                </dd>
                            </div>
                        </dl>
                        @if(trim($account['instructions']) !== '')
                            <p class="lp-paysend-tip">{{ $account['instructions'] }}</p>
                        @endif
                        @if($singleGcashQr)
                            @if($holdEnds)
                                <p class="lp-paysend-tip" style="margin-top:10px;">Your dates are held until <strong>{{ $holdEnds->format('m/d/Y · g:i A') }}</strong>. Complete payment before then or the booking is released.</p>
                            @endif
                            <div style="margin-top:14px;">
                                <a href="{{ route('tourist.bookings') }}" class="lp-btn lp-btn-outline" style="width:100%;justify-content:center;">View my bookings <i class="bi bi-arrow-right"></i></a>
                            </div>
                        @endif
                    </div>
                @endif

                @if(!$singleGcashQr)
                <div class="lp-paysend-card" id="paysendRightCard">
                    @if($state === 'paid')
                        <div class="lp-paysend-state is-ok">
                            <i class="bi bi-patch-check-fill"></i>
                            <h2>Payment verified</h2>
                            <p>
                                Your payment has been verified.
                                @if(!empty($meta['gcash_qr']['auto_verified']))
                                    GCash QR payment verified (Ref. No. <strong>{{ $payment->transaction_id }}</strong>).
                                @elseif($viaXendit)
                                    Xendit confirmed the payment and your reference number and receipt were received.
                                @endif
                                {{ $booking?->isSpecialResort() ? 'Management will review your exclusive booking and confirm your dates.' : 'Your reservation is confirmed.' }}
                            </p>
                            <div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:center;margin-top:8px;">
                                @if($booking)
                                    <a href="{{ route('tourist.bookings.receipt', $booking) }}" class="lp-btn lp-btn-navy">View
                                        receipt <i class="bi bi-receipt"></i></a>
                                @endif
                                <a href="{{ route('tourist.bookings') }}" class="lp-btn lp-btn-sand">View my bookings <i
                                        class="bi bi-arrow-right"></i></a>
                            </div>
                        </div>
                    @elseif($state === 'cancelled')
                        <div class="lp-paysend-state is-bad">
                            <i class="bi bi-x-octagon-fill"></i>
                            <h2>This booking was cancelled</h2>
                            <p>It no longer takes payments. Please make a new booking.</p>
                            <a href="{{ route('public.booking') }}" class="lp-btn lp-btn-sand">Book again <i
                                    class="bi bi-arrow-right"></i></a>
                        </div>
                    @elseif($state === 'checking')
                        <div class="lp-paysend-state is-wait">
                            <i class="bi bi-hourglass-split"></i>
                            <h2>Payment submitted for verification</h2>
                            <p>Your payment has been submitted for verification (Transaction Reference Number
                                <strong>{{ $payment->transaction_id }}</strong>@if(isset($meta['amount_sent'])) for
                                ₱{{ number_format((float) $meta['amount_sent'], 2) }}@endif). Pending payments are not counted as paid until verified by the resort. You will be notified once verified.
                            </p>
                            <a href="{{ route('tourist.bookings') }}" class="lp-btn lp-btn-sand">View my bookings <i
                                    class="bi bi-arrow-right"></i></a>
                        </div>
                    @else
                        @if($state === 'rejected')
                            <div class="lp-paysend-alert is-err" role="alert" style="margin-bottom:12px;">
                                <strong>Your last payment proof was not accepted.</strong>
                                @if(!empty($meta['proof_rejected_reason']))
                                    <div>{{ $meta['proof_rejected_reason'] }}</div>
                                @endif
                            </div>
                        @endif
                        @if($holdEnds)
                            <p class="lp-paysend-tip">Your dates are held until <strong>{{ $holdEnds->format('m/d/Y · g:i A') }}</strong>. Complete payment before then or the booking is released.</p>
                        @endif
                        @if($isChangeDeposit)
                            <p class="lp-paysend-tip">Your original reservation stays in place while the resort verifies this deposit and checks availability for the requested changes.</p>
                        @endif
                    <p class="lp-paysend-tip">Fields marked <span class="req-star" aria-hidden="true">*</span> are required. {{ $viaXendit ? 'The system checks them with Xendit before your payment is marked successful.' : 'Manual uploads are confirmed after the resort verifies the receipt.' }}</p>

                        <form method="POST" action="{{ route('tourist.payments.upload-proof', $payment) }}"
                            enctype="multipart/form-data" class="lp-paysend-form" id="paysendForm" novalidate>
                            @csrf
                            <input type="hidden" name="from" value="page">

                            <label for="paysendRef">Transaction Reference Number <span class="req-star" aria-hidden="true">*</span></label>
                            <input type="text" id="paysendRef" name="reference_number" value="{{ old('reference_number') }}"
                                maxlength="{{ $isGcash ? 13 : 40 }}" required autocomplete="off" @if($isGcash) inputmode="numeric"
                                placeholder="Enter 13-digit reference number" @else
                                placeholder="Enter transaction reference number" @endif>
                            <small>{{ $isGcash ? 'Enter the 13-digit reference number shown on your payment receipt.' : 'Enter the transaction reference number shown on your payment receipt.' }}</small>
                            <small id="paysendRefErr" role="alert" hidden style="display:block;margin-top:4px;color:#dc2626;font-weight:700;"></small>

                            <label for="paysendAmount">Amount you sent <span class="req-star"
                                    aria-hidden="true">*</span></label>
                            <div class="lp-paysend-peso">
                                <span>₱</span>
                                <input type="number" id="paysendAmount" name="amount_sent" value="{{ old('amount_sent') }}"
                                    min="1" step="0.01" required inputmode="decimal" placeholder="{{ $amount }}">
                            </div>
                            <small>Must be exactly ₱{{ number_format($payment->chargeAmount(), 2) }}.</small>

                            <label for="paysendProof">Receipt screenshot <span class="req-star"
                                    aria-hidden="true">*</span></label>
                            <input type="file" id="paysendProof" name="proof_image" accept="image/jpeg,image/png,image/webp"
                                required>
                            <small>JPG, PNG, or WEBP, up to 5 MB.</small>
                            <img id="paysendPreview" class="lp-paysend-preview" alt="Receipt preview" hidden>

                            <div class="lp-paysend-error" id="paysendError" role="alert" hidden></div>
                            <button type="submit"
                                class="lp-btn lp-btn-sand">{{ $viaXendit ? 'Verify and confirm payment' : 'Submit for verification' }}
                                <i class="bi bi-arrow-right"></i></button>
                        </form>
                    @endif
                </div>
                @endif
            </div>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="/js/qrcode.min.js"></script>
    <script>
        (function () {
            const qrBox = document.getElementById('localGcashQrBox');
            if (qrBox && qrBox.dataset.qrUrl && window.QRCode) {
                qrBox.innerHTML = '';
                try {
                    new QRCode(qrBox, {
                        text: qrBox.dataset.qrUrl,
                        width: 200,
                        height: 200,
                        colorDark: '#0f172a',
                        colorLight: '#ffffff',
                        correctLevel: QRCode.CorrectLevel ? QRCode.CorrectLevel.M : 0
                    });
                } catch (err) {
                    console.warn('Could not render localhost GCash QR', err);
                }
            }

            const shouldPoll = {!! json_encode($isGcash && !$viaXendit && in_array($state, ['send', 'rejected'], true)) !!};
            const statusUrl = {!! json_encode(route('tourist.payments.gcash-status', $payment)) !!};
            if (shouldPoll && statusUrl) {
                let timer = setInterval(function () {
                    fetch(statusUrl, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                        .then((res) => res.ok ? res.json() : null)
                        .then((data) => {
                            if (!data) return;
                            if (data.paid) {
                                clearInterval(timer);
                                window.location.reload();
                            } else if (data.cancelled) {
                                clearInterval(timer);
                                window.location.reload();
                            }
                        })
                        .catch(() => { });
                }, 2000);
            }

            document.querySelectorAll('.lp-paysend-copy').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (!navigator.clipboard) return;
                    navigator.clipboard.writeText(btn.dataset.copy).then(function () {
                        const old = btn.innerHTML;
                        btn.innerHTML = '<i class="bi bi-check2"></i> Copied';
                        setTimeout(function () { btn.innerHTML = old; }, 1500);
                    });
                });
            });

            const form = document.getElementById('paysendForm');
            if (!form) return;
            const isGcash = @json($isGcash);
            const due = @json($payment->chargeAmount());
            const ref = form.querySelector('#paysendRef');
            const amount = form.querySelector('#paysendAmount');
            const proof = form.querySelector('#paysendProof');
            const preview = document.getElementById('paysendPreview');
            const error = document.getElementById('paysendError');

            const refErr = document.getElementById('paysendRefErr');
            const channel = @json($payment->gateway);

            function checkRefInline(showEmpty) {
                const raw = String(ref.value || '');
                const res = window.TalisayTourist
                    ? window.TalisayTourist.validateTransactionReference(channel, raw)
                    : (isGcash
                        ? (/^[0-9]{13}$/.test(raw.trim()) ? { valid: true, message: '' } : { valid: false, message: 'Please enter exactly 13 digits.' })
                        : (/^[A-Za-z0-9][A-Za-z0-9 \-]{4,38}[A-Za-z0-9]$/.test(raw.trim()) ? { valid: true, message: '' } : { valid: false, message: 'Enter a valid transaction reference number (6 to 40 letters or numbers).' }));
                if (refErr) {
                    const show = !res.valid && (showEmpty || raw.trim() !== '');
                    refErr.textContent = show ? res.message : '';
                    refErr.hidden = !show;
                    ref.style.borderColor = show ? '#dc2626' : '';
                }
                return res;
            }

            ref.addEventListener('input', function () {
                const res = checkRefInline(false);
                if (res.valid && error && !error.hidden) {
                    const msg = problem();
                    error.hidden = msg === '';
                    error.textContent = msg;
                }
            });
            amount.addEventListener('input', function () {
                if (error && !error.hidden) {
                    const msg = problem();
                    error.hidden = msg === '';
                    error.textContent = msg;
                }
            });
            proof.addEventListener('change', function () {
                const file = proof.files[0];
                if (!file || !file.type.startsWith('image/')) { preview.hidden = true; return; }
                preview.src = URL.createObjectURL(file);
                preview.hidden = false;
                if (error && !error.hidden) {
                    const msg = problem();
                    error.hidden = msg === '';
                    error.textContent = msg;
                }
            });

            function problem() {
                const refCheck = checkRefInline(true);
                if (!refCheck.valid) return refCheck.message;
                if (amount.value.trim() === '') return 'Enter the amount you sent.';
                if (Math.abs(Number(amount.value) - due) > 0.004) return 'The amount must be exactly ₱' + due.toLocaleString('en-PH', { minimumFractionDigits: 2 }) + '.';
                if (!proof.files.length) return 'Upload the screenshot of your payment receipt.';
                if (proof.files[0].size > 5 * 1024 * 1024) return 'The receipt image must be 5 MB or smaller.';
                return '';
            }

            form.addEventListener('submit', function (event) {
                const message = problem();
                error.hidden = message === '';
                error.textContent = message;
                if (message) event.preventDefault();
            });
        })();
    </script>
@endpush
