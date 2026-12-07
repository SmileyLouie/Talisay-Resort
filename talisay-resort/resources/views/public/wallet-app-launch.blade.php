<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Open {{ $shortLabel }} – {{ $resortInfo['name'] ?? 'Talisay Beach Resort' }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    @php
        $isGotyme = $code === 'gotyme';
        $primary = $isGotyme ? '#00B4D8' : '#007DFE';
        $primaryDark = $isGotyme ? '#0077B6' : '#0056CC';
        $bgSoft = $isGotyme ? '#ECFEFF' : '#EFF6FF';
        $borderSoft = $isGotyme ? '#A5F3FC' : '#BFDBFE';
        $schemeUrl = $isGotyme ? 'gotyme://' : 'gcash://';
        $androidPackage = $isGotyme ? 'ph.gotyme.app' : 'com.globe.gcash.android';
        $playStoreUrl = 'https://play.google.com/store/apps/details?id='.$androidPackage;
        $appStoreUrl = $isGotyme
            ? 'https://apps.apple.com/ph/app/gotyme-bank/id1622917315'
            : 'https://apps.apple.com/ph/app/gcash/id520020791';
        $androidIntentUrl = 'intent://#Intent;scheme='.($isGotyme ? 'gotyme' : 'gcash').';package='.$androidPackage.';S.browser_fallback_url='.rawurlencode($playStoreUrl).';end';
    @endphp
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: linear-gradient(160deg, {{ $primary }} 0%, {{ $primaryDark }} 100%);
            color: #0f172a;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 18px;
        }
        .sheet {
            width: 100%;
            max-width: 420px;
            background: #ffffff;
            border-radius: 26px;
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.35);
            overflow: hidden;
        }
        .sheet-head {
            background: linear-gradient(135deg, {{ $primary }} 0%, {{ $primaryDark }} 100%);
            color: #ffffff;
            padding: 22px 22px 20px;
            text-align: center;
        }
        .brand-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 56px;
            height: 56px;
            border-radius: 18px;
            background: rgba(255, 255, 255, 0.18);
            backdrop-filter: blur(8px);
            font-size: 28px;
            margin-bottom: 10px;
        }
        .sheet-head h1 {
            margin: 0;
            font-size: 1.3rem;
            font-weight: 900;
            letter-spacing: -0.01em;
        }
        .sheet-head p {
            margin: 4px 0 0;
            font-size: 0.82rem;
            opacity: 0.92;
        }
        .sheet-body {
            padding: 20px 22px 24px;
        }
        .amount-card {
            background: {{ $bgSoft }};
            border: 1.5px solid {{ $borderSoft }};
            border-radius: 18px;
            padding: 14px 16px;
            text-align: center;
            margin-bottom: 14px;
        }
        .amount-card .kicker {
            font-size: 0.7rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: {{ $primaryDark }};
        }
        .amount-card .val {
            font-size: 1.85rem;
            font-weight: 900;
            color: #0f172a;
            margin-top: 2px;
        }
        .amount-card .sub {
            font-size: 0.76rem;
            color: #475569;
            margin-top: 2px;
        }
        .account-box {
            border: 1.5px solid #e2e8f0;
            border-radius: 16px;
            padding: 13px 15px;
            background: #f8fafc;
            margin-bottom: 16px;
        }
        .account-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .account-row + .account-row {
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid #e2e8f0;
        }
        .account-label {
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #64748b;
        }
        .account-val {
            font-size: 1rem;
            font-weight: 900;
            color: #0f172a;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        }
        .account-name {
            font-size: 0.9rem;
            font-weight: 800;
            color: #0f172a;
        }
        .copy-btn {
            border: 1px solid {{ $borderSoft }};
            background: #fff;
            color: {{ $primaryDark }};
            font-size: 0.76rem;
            font-weight: 800;
            padding: 6px 11px;
            border-radius: 999px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .copy-btn:active { transform: scale(0.97); }
        .launch-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            width: 100%;
            border: none;
            border-radius: 16px;
            background: linear-gradient(135deg, {{ $primary }} 0%, {{ $primaryDark }} 100%);
            color: #ffffff;
            font-size: 1rem;
            font-weight: 900;
            padding: 15px 18px;
            cursor: pointer;
            text-decoration: none;
            box-shadow: 0 10px 24px rgba(0, 125, 254, 0.28);
        }
        .launch-btn:active { transform: scale(0.99); }
        .status-toast {
            margin-top: 12px;
            padding: 10px 12px;
            border-radius: 12px;
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            color: #065f46;
            font-size: 0.78rem;
            font-weight: 700;
            text-align: center;
            display: none;
        }
        .status-toast.is-on { display: block; }
        .steps {
            margin: 16px 0 0;
            padding-left: 18px;
            font-size: 0.79rem;
            color: #475569;
            line-height: 1.55;
        }
        .steps li + li { margin-top: 4px; }
        .store-links {
            margin-top: 14px;
            padding-top: 12px;
            border-top: 1px solid #f1f5f9;
            display: flex;
            justify-content: center;
            gap: 14px;
            font-size: 0.75rem;
        }
        .store-links a {
            color: #64748b;
            text-decoration: none;
            font-weight: 700;
        }
        .store-links a:hover { color: #0f172a; text-decoration: underline; }
    </style>
</head>
<body>
    <div class="sheet">
        <div class="sheet-head">
            <div class="brand-badge">
                <i class="bi {{ $isGotyme ? 'bi-bank2' : 'bi-wallet2' }}"></i>
            </div>
            <h1>Opening {{ $label }}…</h1>
            <p>{{ $resortInfo['name'] ?? 'Talisay Beach Resort' }}</p>
        </div>

        <div class="sheet-body">
            @if($amount > 0)
            <div class="amount-card">
                <div class="kicker">Amount to Send</div>
                <div class="val">₱{{ number_format($amount, 2) }}</div>
                <div class="sub">
                    {{ $plan === 'down' ? 'Down payment' : 'Full payment' }}
                    @if($ref !== '') · Ref {{ $ref }} @endif
                </div>
            </div>
            @endif

            <div class="account-box">
                <div class="account-row">
                    <div>
                        <div class="account-label">{{ $shortLabel }} Account Number</div>
                        <div class="account-val" id="accNumText">{{ $accountNumber }}</div>
                    </div>
                    <button type="button" class="copy-btn" id="copyNumBtn" onclick="copyText('{{ $accountNumber }}', 'Account number copied!')">
                        <i class="bi bi-copy"></i> Copy
                    </button>
                </div>
                <div class="account-row">
                    <div>
                        <div class="account-label">Account Name</div>
                        <div class="account-name">{{ $accountName }}</div>
                    </div>
                    @if($amount > 0)
                    <button type="button" class="copy-btn" onclick="copyText('{{ number_format($amount, 2, '.', '') }}', 'Exact amount copied!')">
                        <i class="bi bi-copy"></i> Copy ₱{{ number_format($amount, 2) }}
                    </button>
                    @endif
                </div>
            </div>

            <a href="{{ $schemeUrl }}" class="launch-btn" id="openAppBtn" onclick="launchWalletApp(event)">
                <i class="bi bi-box-arrow-up-right"></i>
                <span>Open {{ $label }} App</span>
            </a>

            <div class="status-toast" id="copyToast">
                <i class="bi bi-check-circle-fill me-1"></i>
                <span id="copyToastText">{{ $shortLabel }} number copied! Opening {{ $shortLabel }} app…</span>
            </div>

            <ol class="steps">
                <li>Tap <strong>Open {{ $label }} App</strong> above (or wait for it to open automatically).</li>
                <li>Your phone copied <strong>{{ $accountNumber }}</strong> — paste it in {{ $shortLabel }} and send <strong>{{ $amount > 0 ? '₱'.number_format($amount, 2) : 'the exact amount' }}</strong> to <strong>{{ $accountName }}</strong>.</li>
                <li>Save your receipt screenshot and enter the reference number on the booking page.</li>
            </ol>
            <div style="margin-top:12px;padding:10px 12px;border-radius:12px;background:#fffbeb;border:1px solid #fde68a;color:#92400e;font-size:0.74rem;line-height:1.45;">
                <i class="bi bi-info-circle-fill me-1"></i>
                <strong>Tip:</strong> Scan this QR code using your phone's <strong>normal Camera app</strong> to open {{ $shortLabel }} automatically. (If you want to scan inside the {{ $shortLabel }} app's built-in QR scanner, upload your official {{ $shortLabel }} QR Ph screenshot in <em>Admin → File Maintenance → Payments</em>.)
            </div>

            <div class="store-links">
                <a href="{{ $playStoreUrl }}" target="_blank" rel="noopener"><i class="bi bi-google-play"></i> Google Play</a>
                <a href="{{ $appStoreUrl }}" target="_blank" rel="noopener"><i class="bi bi-apple"></i> App Store</a>
            </div>
        </div>
    </div>

    <script>
        const ACCOUNT_NUMBER = @json($accountNumber);
        const SCHEME_URL = @json($schemeUrl);
        const ANDROID_INTENT_URL = @json($androidIntentUrl);
        const PLAY_STORE_URL = @json($playStoreUrl);
        const APP_STORE_URL = @json($appStoreUrl);
        const SHORT_LABEL = @json($shortLabel);

        function showToast(msg) {
            const toast = document.getElementById('copyToast');
            const text = document.getElementById('copyToastText');
            if (toast && text) {
                text.textContent = msg;
                toast.classList.add('is-on');
            }
        }

        function copyText(value, msg) {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(value).then(() => {
                    showToast(msg || (SHORT_LABEL + ' number copied!'));
                }).catch(() => fallbackCopy(value, msg));
            } else {
                fallbackCopy(value, msg);
            }
        }

        function fallbackCopy(value, msg) {
            try {
                const ta = document.createElement('textarea');
                ta.value = value;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
                showToast(msg || (SHORT_LABEL + ' number copied!'));
            } catch (e) {}
        }

        function launchWalletApp(event) {
            if (event) event.preventDefault();
            copyText(ACCOUNT_NUMBER, SHORT_LABEL + ' number (' + ACCOUNT_NUMBER + ') copied! Launching ' + SHORT_LABEL + '…');

            const ua = navigator.userAgent || '';
            const isAndroid = /Android/i.test(ua);
            const isIOS = /iPhone|iPad|iPod/i.test(ua);

            if (isAndroid) {
                window.location.href = ANDROID_INTENT_URL;
                return;
            }

            window.location.href = SCHEME_URL;

            if (isIOS) {
                setTimeout(() => {
                    if (!document.hidden) {
                        window.location.href = APP_STORE_URL;
                    }
                }, 2200);
            }
        }

        // Automatically trigger app launch when scanned from a mobile phone camera
        window.addEventListener('DOMContentLoaded', () => {
            const ua = navigator.userAgent || '';
            if (/Android|iPhone|iPad|iPod/i.test(ua)) {
                setTimeout(() => launchWalletApp(null), 350);
            }
        });
    </script>
</body>
</html>
