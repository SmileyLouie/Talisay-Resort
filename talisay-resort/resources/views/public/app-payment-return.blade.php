@php($paid = request()->query('result') !== 'cancelled')
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $paid ? 'Go back to the app' : 'Payment not finished' }} · {{ setting('resort_name', 'Talisay Beach Resort') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f4efe6; font-family: system-ui, -apple-system, 'Segoe UI', sans-serif; color: #12304a; }
        .card { max-width: 380px; margin: 24px; padding: 32px 26px; background: #fff; border-radius: 22px; box-shadow: 0 14px 40px rgba(18, 48, 74, .12); text-align: center; }
        .icon { width: 64px; height: 64px; margin: 0 auto 16px; border-radius: 50%; display: grid; place-items: center; font-size: 30px; color: #fff; background: {{ $paid ? '#1f7a5c' : '#b4532a' }}; }
        h1 { margin: 0 0 10px; font-size: 22px; }
        p { margin: 0 0 10px; line-height: 1.55; color: #4a5d6e; font-size: 15px; }
        .steps { text-align: left; background: #f7f3ec; border-radius: 14px; padding: 14px 16px; margin-top: 16px; font-size: 14px; }
        .steps b { color: #12304a; }
    </style>
</head>
<body>
    <main class="card">
        <div class="icon" aria-hidden="true">{{ $paid ? '✓' : '!' }}</div>
        @if($paid)
            <h1>Go back to the Talisay app</h1>
            <p>Close this page and return to the app to finish your booking.</p>
            <div class="steps">
                <p>In the app, open <b>Confirm your payment</b> and enter:</p>
                <p><b>Reference number *</b>, <b>Amount you sent *</b>, and a photo of your <b>Receipt *</b>.</p>
                <p>Your booking is confirmed only after the resort's system checks them with Xendit.</p>
            </div>
        @else
            <h1>Payment not finished</h1>
            <p>Your booking is still on hold. Go back to the Talisay app and tap <b>Pay now</b> on My Bookings to try again.</p>
        @endif
    </main>
</body>
</html>
