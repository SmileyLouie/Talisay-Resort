<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GCash Express Pay – {{ $resortInfo['name'] ?? 'Talisay Beach Resort' }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background: linear-gradient(180deg, #0057d9 0%, #007dfe 38%, #eef4ff 38.1%, #f8fafc 100%);
            color: #0f172a;
            display: flex;
            align-items: flex-start;
            justify-content: center;
            padding: 24px 14px 48px;
        }
        .gc-shell {
            width: 100%;
            max-width: 430px;
            display: flex;
            flex-direction: column;
            gap: 14px;
        }
        .gc-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            color: #fff;
            padding: 4px 4px 2px;
        }
        .gc-brand {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-weight: 900;
            font-size: 1.35rem;
            letter-spacing: -0.02em;
        }
        .gc-brand-icon {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            background: #fff;
            color: #007dfe;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
            font-weight: 900;
        }
        .gc-env-pill {
            font-size: 0.7rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.18);
            border: 1px solid rgba(255, 255, 255, 0.35);
            color: #fff;
        }
        .gc-card {
            background: #fff;
            border-radius: 22px;
            box-shadow: 0 22px 50px rgba(0, 62, 168, 0.18);
            overflow: hidden;
            border: 1px solid rgba(226, 232, 240, 0.9);
        }
        .gc-merchant-bar {
            background: linear-gradient(135deg, #007dfe 0%, #005ce6 100%);
            color: #fff;
            padding: 20px 22px 22px;
            text-align: center;
        }
        .gc-merchant-bar .kicker {
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            opacity: 0.85;
        }
        .gc-merchant-bar .merchant {
            font-size: 1.1rem;
            font-weight: 800;
            margin: 4px 0 2px;
        }
        .gc-merchant-bar .sub {
            font-size: 0.78rem;
            opacity: 0.9;
        }
        .gc-amount-box {
            margin: 14px auto 0;
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.25);
            border-radius: 14px;
            padding: 10px 22px;
        }
        .gc-amount-box span { font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.08em; opacity: 0.9; }
        .gc-amount-box strong { font-size: 1.9rem; font-weight: 900; letter-spacing: -0.02em; line-height: 1.15; }
        .gc-body {
            padding: 22px;
            display: flex;
            flex-direction: column;
            gap: 14px;
        }
        .gc-alert {
            padding: 11px 13px;
            border-radius: 12px;
            font-size: 0.82rem;
            line-height: 1.45;
            display: flex;
            gap: 8px;
            align-items: flex-start;
        }
        .gc-alert.is-err { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
        .gc-alert.is-info { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
        .gc-field { display: flex; flex-direction: column; gap: 6px; }
        .gc-field label { font-size: 0.78rem; font-weight: 800; color: #334155; }
        .gc-input-wrap {
            display: flex;
            align-items: center;
            border: 1.5px solid #cbd5e1;
            border-radius: 12px;
            background: #f8fafc;
            overflow: hidden;
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        .gc-input-wrap:focus-within {
            border-color: #007dfe;
            background: #fff;
            box-shadow: 0 0 0 3px rgba(0, 125, 254, 0.14);
        }
        .gc-prefix {
            padding: 0 12px;
            font-size: 0.88rem;
            font-weight: 800;
            color: #475569;
            border-right: 1px solid #e2e8f0;
            background: #f1f5f9;
            align-self: stretch;
            display: inline-flex;
            align-items: center;
        }
        .gc-input {
            width: 100%;
            border: 0;
            outline: 0;
            background: transparent;
            padding: 12px 13px;
            font-size: 0.96rem;
            font-weight: 700;
            color: #0f172a;
        }
        .gc-input.is-pin {
            letter-spacing: 0.55em;
            text-align: center;
            font-size: 1.25rem;
        }
        .gc-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .gc-chip {
            border: 1px solid #bfdbfe;
            background: #eff6ff;
            color: #005ce6;
            border-radius: 999px;
            padding: 5px 10px;
            font-size: 0.72rem;
            font-weight: 700;
            cursor: pointer;
        }
        .gc-chip:hover { background: #dbeafe; }
        .gc-summary {
            margin: 0;
            padding: 12px 14px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            display: grid;
            gap: 8px;
        }
        .gc-summary div {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            font-size: 0.82rem;
        }
        .gc-summary dt { color: #64748b; font-weight: 600; }
        .gc-summary dd { margin: 0; color: #0f172a; font-weight: 700; text-align: right; }
        .gc-summary .gc-sum-total {
            padding-top: 8px;
            border-top: 1px dashed #cbd5e1;
            font-size: 0.94rem;
        }
        .gc-summary .gc-sum-total dd { color: #007dfe; font-weight: 900; }
        .gc-btn {
            width: 100%;
            border: 0;
            border-radius: 14px;
            padding: 14px 18px;
            font-size: 0.96rem;
            font-weight: 800;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
            transition: transform .1s ease, background-color .15s ease;
        }
        .gc-btn:active { transform: scale(0.99); }
        .gc-btn-primary {
            background: #007dfe;
            color: #fff;
            box-shadow: 0 10px 24px rgba(0, 125, 254, 0.3);
        }
        .gc-btn-primary:hover { background: #0066d6; }
        .gc-btn-primary:disabled { opacity: 0.65; cursor: wait; }
        .gc-btn-outline {
            background: #fff;
            color: #0f172a;
            border: 1.5px solid #cbd5e1;
        }
        .gc-btn-outline:hover { background: #f8fafc; }
        .gc-success-head {
            text-align: center;
            padding: 6px 0 4px;
        }
        .gc-check-circle {
            width: 62px;
            height: 62px;
            margin: 0 auto 10px;
            border-radius: 999px;
            background: #ecfdf5;
            color: #059669;
            border: 2px solid #a7f3d0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.9rem;
        }
        .gc-success-head h2 { margin: 0; font-size: 1.25rem; font-weight: 900; color: #065f46; }
        .gc-success-head p { margin: 4px 0 0; font-size: 0.82rem; color: #475569; }
        .gc-ref-pill {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            background: #eff6ff;
            border: 1.5px solid #93c5fd;
            border-radius: 12px;
            padding: 10px 14px;
        }
        .gc-ref-pill span { font-size: 0.72rem; color: #1d4ed8; font-weight: 700; display: block; }
        .gc-ref-pill strong { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.05rem; color: #0f172a; }
        .gc-receipt-img {
            width: 100%;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            display: block;
        }
        .gc-foot {
            text-align: center;
            font-size: 0.74rem;
            color: #64748b;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }
    </style>
</head>
<body>
@php
    $booking = $payment->booking;
    $paid = $payment->status === 'success';
    $cancelled = $booking?->status === \App\Models\Booking::STATUS_CANCELLED;
    $amountFormatted = number_format((float) $qr['amount'], 2);
    $gcashMeta = $payment->metadata['gcash_qr'] ?? [];
    $submitted = ! $paid && ! empty($gcashMeta['paid_at']) && ($payment->metadata['proof_status'] ?? '') === 'submitted';
    $showReceipt = $paid || $submitted;
    $guestPhone = preg_replace('/\D+/', '', (string) ($booking?->user?->phone ?? ''));
    if (strlen($guestPhone) === 10 && str_starts_with($guestPhone, '9')) {
        $guestPhone = '0'.$guestPhone;
    }
    $defaultMobile = old('mobile_number', preg_match('/^09\d{9}$/', $guestPhone) ? $guestPhone : '09171230001');
@endphp

<div class="gc-shell">
    <div class="gc-top">
        <div class="gc-brand">
            <span class="gc-brand-icon">G</span>
            <span>GCash</span>
        </div>
        <span class="gc-env-pill"><i class="bi bi-qr-code-scan"></i> Localhost QR Pay</span>
    </div>

    <div class="gc-card">
        <div class="gc-merchant-bar">
            <div class="kicker">{{ $paid ? 'Paid to Merchant' : ($submitted ? 'Submitted to Merchant' : 'Pay Merchant via QR') }}</div>
            <div class="merchant">{{ $resortInfo['name'] ?? 'Talisay Beach Resort' }}</div>
            <div class="sub">{{ $qr['account_name'] }} · {{ $qr['account_number'] }}</div>
            <div class="gc-amount-box">
                <span>{{ $showReceipt ? 'Amount Paid' : 'Fixed Amount Due' }}</span>
                <strong>₱{{ $amountFormatted }}</strong>
            </div>
        </div>

        <div class="gc-body">
            @if($showReceipt)
                <div class="gc-success-head">
                    <div class="gc-check-circle"><i class="bi bi-check-lg"></i></div>
                    <h2>{{ $paid ? 'Successfully Paid!' : 'Payment Submitted!' }}</h2>
                    <p>
                        @if($paid)
                            Your reservation <strong>{{ $qr['booking_ref'] }}</strong> is now confirmed.
                        @else
                            Your GCash payment for <strong>{{ $qr['booking_ref'] }}</strong> was submitted and is waiting for Admin/Staff approval.
                        @endif
                    </p>
                </div>

                <div class="gc-ref-pill">
                    <div>
                        <span>GCash Reference Number</span>
                        <strong id="gcRefNo">{{ $payment->transaction_id }}</strong>
                    </div>
                    <button type="button" class="gc-chip" onclick="copyGcRef(this)"><i class="bi bi-copy"></i> Copy</button>
                </div>

                <dl class="gc-summary">
                    <div><dt>Booking</dt><dd>{{ $qr['booking_ref'] }} · {{ $qr['unit'] }}</dd></div>
                    <div><dt>Merchant</dt><dd>{{ $qr['account_name'] }}</dd></div>
                    <div><dt>GCash Number</dt><dd>{{ $qr['account_number'] }}</dd></div>
                    @if(!empty($gcashMeta['payer_masked']))
                    <div><dt>Paid From</dt><dd>{{ $gcashMeta['payer_masked'] }}</dd></div>
                    @endif
                    <div><dt>Date &amp; Time</dt><dd>{{ !empty($gcashMeta['paid_at']) ? \Carbon\Carbon::parse($gcashMeta['paid_at'])->format('m/d/Y · g:i A') : now()->format('m/d/Y · g:i A') }}</dd></div>
                    <div class="gc-sum-total"><dt>Total Paid</dt><dd>₱{{ $amountFormatted }}</dd></div>
                </dl>

                @if($payment->proof_path)
                    <details>
                        <summary style="font-size:0.8rem;font-weight:700;color:#007dfe;cursor:pointer;">View auto-generated GCash receipt image</summary>
                        <div style="margin-top:10px;">
                            <img src="/storage/{{ ltrim($payment->proof_path, '/') }}" alt="GCash Receipt" class="gc-receipt-img">
                        </div>
                    </details>
                @endif

                @if($isOwner && $booking)
                    <a href="{{ route('tourist.bookings.receipt', $booking) }}" class="gc-btn gc-btn-primary">
                        <i class="bi bi-receipt"></i> View Payment Receipt &amp; Summary
                    </a>
                    <a href="{{ route('tourist.bookings') }}" class="gc-btn gc-btn-outline">
                        Go to My Bookings
                    </a>
                @else
                    <div class="gc-alert is-info">
                        <i class="bi bi-check-circle-fill"></i>
                        <span>Payment verified! Your desktop booking page updates automatically within 2 seconds. You may safely close this screen.</span>
                    </div>
                @endif

            @elseif($cancelled)
                <div class="gc-alert is-err">
                    <i class="bi bi-x-octagon-fill"></i>
                    <span>This booking ({{ $qr['booking_ref'] }}) was cancelled and can no longer accept payments.</span>
                </div>
                @if($isOwner)
                    <a href="{{ route('public.booking') }}" class="gc-btn gc-btn-primary">Make a New Booking</a>
                @endif

            @else
                @if($errors->any())
                    <div class="gc-alert is-err" role="alert">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <div>
                            @foreach($errors->all() as $err)
                                <div>{{ $err }}</div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <form method="POST" action="{{ route('gcash.qr.confirm', ['token' => $token]) }}" id="gcPayForm" autocomplete="off" style="display:flex;flex-direction:column;gap:14px;">
                    @csrf
                    <div class="gc-field">
                        <label for="gcMobile">Your GCash Mobile Number</label>
                        <div class="gc-input-wrap">
                            <span class="gc-prefix">+63</span>
                            <input type="tel" id="gcMobile" name="mobile_number" class="gc-input" inputmode="numeric" maxlength="15" value="{{ $defaultMobile }}" placeholder="Mobile number" required>
                        </div>
                        <div class="gc-chips">
                            <button type="button" class="gc-chip" onclick="fillGcDemo('09171230001', '1234')">Quick fill: 0917 123 0001</button>
                            <button type="button" class="gc-chip" onclick="fillGcDemo('09171230002', '2345')">0917 123 0002</button>
                        </div>
                    </div>

                    <div class="gc-field">
                        <label for="gcPin">4-Digit GCash MPIN</label>
                        <div class="gc-input-wrap">
                            <input type="password" id="gcPin" name="mpin" class="gc-input is-pin" inputmode="numeric" pattern="\d{4}" maxlength="4" value="1234" placeholder="••••" required>
                        </div>
                    </div>

                    <dl class="gc-summary">
                        <div><dt>Booking Ref.</dt><dd>{{ $qr['booking_ref'] }}</dd></div>
                        <div><dt>Room / Cottage</dt><dd>{{ $qr['unit'] }}</dd></div>
                        <div><dt>Transfer Fee</dt><dd style="color:#059669;">FREE (₱0.00)</dd></div>
                        <div class="gc-sum-total"><dt>Total to Pay</dt><dd>₱{{ $amountFormatted }}</dd></div>
                    </dl>

                    <button type="submit" class="gc-btn gc-btn-primary" id="gcSubmitBtn">
                        <i class="bi bi-shield-lock-fill"></i> Pay ₱{{ $amountFormatted }} Now
                    </button>

                    @if($isOwner)
                        <a href="{{ route('tourist.payments.send', $payment) }}" class="gc-btn gc-btn-outline">
                            Back to QR Checkout
                        </a>
                    @endif
                </form>
            @endif
        </div>
    </div>

    <div class="gc-foot">
        <i class="bi bi-lock-fill"></i>
        <span>Secured by Talisay Beach Resort Integrated GCash QR (Localhost)</span>
    </div>
</div>

<script>
function fillGcDemo(num, pin) {
    const m = document.getElementById('gcMobile');
    const p = document.getElementById('gcPin');
    if (m) m.value = num;
    if (p) p.value = pin;
}
function copyGcRef(btn) {
    const text = document.getElementById('gcRefNo')?.textContent?.trim() || '';
    if (!text || !navigator.clipboard) return;
    navigator.clipboard.writeText(text).then(() => {
        const old = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-check2"></i> Copied';
        setTimeout(() => { btn.innerHTML = old; }, 1500);
    });
}
document.getElementById('gcPayForm')?.addEventListener('submit', function () {
    const btn = document.getElementById('gcSubmitBtn');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Processing GCash payment…';
    }
});
</script>
</body>
</html>
