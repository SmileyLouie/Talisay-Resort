@extends('layouts.public')

@section('title', 'Pay for your booking – '.$resortInfo['name'])

@php
    $checkoutMode = $checkoutMode ?? 'payment';
    $isModify = $checkoutMode === 'modify';
    $unit = $plan['summary']['unit'] ?? ($booking?->accommodationUnit?->unit_number ?? 'Stay');
    $ref = $plan['summary']['ref'] ?? ($booking->reference_no ?? '');
    $amount = number_format((float) ($isModify ? ($plan['due'] ?? 0) : ($payment?->amount ?? 0)), 2);
    $lines = $plan['lines'] ?? [];
    $formAction = $isModify
        ? route('tourist.bookings.modify-payment.confirm', $booking)
        : route('tourist.payments.checkout.choose', $payment);
@endphp

@push('styles')
<style>
    .lp-checkout { max-width: 640px; margin: 0 auto; padding: 36px 18px 64px; }
    .lp-checkout-sheet {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 1.5rem;
        box-shadow: 0 20px 50px rgba(15, 23, 42, 0.12);
        overflow: visible;
    }
    .lp-checkout-head {
        display: flex; align-items: flex-start; justify-content: space-between; gap: 12px;
        padding: 1.15rem 1.35rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .lp-checkout-head h1 { margin: 0; font-size: 1.35rem; font-weight: 800; color: #0f172a; }
    .lp-checkout-head p { margin: 0.2rem 0 0; font-size: 0.75rem; color: #94a3b8; }
    .lp-checkout-body { padding: 1.15rem 1.35rem 1.35rem; display: grid; gap: 0.9rem; }
    .lp-mod-card {
        display: flex; flex-direction: column; gap: 0.2rem;
        margin: 0; padding: 0.95rem 0.9rem;
        border: 1.5px solid #e2e8f0;
        border-radius: 0.95rem;
        background: #fff;
    }
    .lp-mod-card.is-on {
        border-color: #0284c7;
        background: #f0f9ff;
        box-shadow: 0 0 0 3px rgba(2,132,199,.12);
    }
    .lp-mod-card .stay-ico {
        width: 1.85rem; height: 1.85rem; border-radius: 0.55rem;
        display: inline-flex; align-items: center; justify-content: center;
        background: #e0f2fe; color: #0369a1; margin-bottom: 0.2rem; font-size: 0.95rem;
    }
    .lp-mod-card.is-on .stay-ico { background: #0284c7; color: #fff; }
    .lp-mod-card strong { font-size: 0.82rem; font-weight: 800; color: #0f172a; }
    .lp-mod-card em { font-style: normal; font-size: 0.68rem; color: #64748b; line-height: 1.35; }
    .lp-mod-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.75rem; }
    @media (max-width: 560px) { .lp-mod-grid { grid-template-columns: 1fr; } }
    .lp-mod-option {
        position: relative;
        display: flex; flex-direction: row; align-items: center; gap: 0.75rem;
        width: 100%; margin: 0; padding: 0.95rem 1rem;
        border: 1.5px solid #e2e8f0;
        border-radius: 0.95rem;
        background: #fff;
        text-align: left;
        cursor: pointer;
        transition: border-color .15s ease, background .15s ease, box-shadow .15s ease;
        user-select: none;
    }
    .lp-mod-option:hover { border-color: #7dd3fc; background: #f8fafc; }
    .lp-mod-option.is-on {
        border-color: #0284c7;
        background: #f0f9ff;
        box-shadow: 0 0 0 3px rgba(2,132,199,.14);
    }
    .lp-mod-option .stay-ico {
        flex-shrink: 0;
        width: 2.25rem; height: 2.25rem; border-radius: 0.65rem;
        display: inline-flex; align-items: center; justify-content: center;
        background: #e0f2fe; color: #0369a1; margin: 0; font-size: 1.05rem;
    }
    .lp-mod-option.is-on .stay-ico { background: #0284c7; color: #fff; }
    .lp-mod-option-copy { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
    .lp-mod-option strong { font-size: 0.88rem; font-weight: 800; color: #0f172a; }
    .lp-mod-option em { font-style: normal; font-size: 0.72rem; color: #64748b; line-height: 1.3; }
    .lp-mod-price {
        padding: 1rem 1.05rem;
        border-radius: 1rem;
        border: 1.5px solid #fcd34d;
        background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
    }
    .lp-mod-price .row { display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; }
    .lp-mod-price .kicker { font-size: 0.65rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #92400e; }
    .lp-mod-price .total { font-size: 1.35rem; font-weight: 900; color: #0f172a; }
    .lp-mod-price .due { font-size: 1.35rem; font-weight: 900; color: #d97706; text-align: right; }
    .lp-mod-price ul { margin: 0.55rem 0 0; padding: 0.55rem 0 0; list-style: none; border-top: 1px solid rgba(0,0,0,.06); }
    .lp-mod-price li { font-size: 0.7rem; color: #64748b; }
    .lp-checkout-actions { display: flex; gap: 0.75rem; margin-top: 1rem; }
    .lp-checkout-actions .lp-btn { flex: 1; justify-content: center; text-align: center; border-radius: 0.9rem; font-weight: 800; padding: 0.78rem 1rem; }
    .lp-checkout-actions .lp-btn-light { border: 1.5px solid #cbd5e1; background: #fff; color: #334155; }
    .lp-checkout-actions .lp-btn-light:hover { background: #f8fafc; border-color: #94a3b8; }
    .lp-checkout-actions button:disabled { opacity: .52; filter: blur(.6px); cursor: not-allowed; }
    .lp-checkout-note { margin: 0.85rem 0 0; font-size: 0.76rem; color: #64748b; line-height: 1.45; }
    .lp-checkout-label { display: block; font-size: 0.78rem; font-weight: 800; color: #334155; margin-bottom: 0.5rem; }
</style>
@endpush

@section('content')
<section class="lp-banner lp-banner-book" style="background-image:url('/images/hero-landing.jpg')">
    <div class="lp-banner-box">
        <div class="lp-eyebrow">{{ $isModify ? 'Confirm & pay' : 'Payment' }}</div>
        <h1>{{ $isModify ? 'Pay to confirm changes' : 'Choose how to pay' }}</h1>
        <p>Booking {{ $ref }} · {{ $unit }}</p>
    </div>
</section>

<section class="lp-book-page">
    <div class="lp-checkout">
        @if(session('success'))
            <div class="lp-note lp-note-ok"><i class="bi bi-check-circle-fill"></i> {{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="lp-note lp-note-bad" role="alert"><i class="bi bi-exclamation-triangle-fill"></i> {{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="lp-note lp-note-bad" role="alert">
                <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <div class="lp-checkout-sheet">
            <div class="lp-checkout-head">
                <div>
                    <h1>{{ $isModify ? 'Modify payment' : 'Payment checkout' }}</h1>
                    <p>Reference {{ $ref }}</p>
                </div>
            </div>

            <div class="lp-checkout-body">
                <div class="lp-mod-card is-on">
                    <span class="stay-ico"><i class="bi bi-receipt"></i></span>
                    <strong>{{ $isModify ? 'Changes are not confirmed yet' : 'Complete your payment' }}</strong>
                    <em>{{ $isModify
                        ? 'Choose a payment method below. Your booking updates only after you continue — and for online pay, after the payment is verified.'
                        : 'Select how you want to pay this balance.' }}</em>
                </div>

                <div class="lp-mod-price">
                    <div class="row">
                        <div>
                            <div class="kicker">Amount due</div>
                            <div class="total">₱{{ $amount }}</div>
                        </div>
                        <div>
                            <div class="kicker" style="text-align:right;">Pay now</div>
                            <div class="due">+₱{{ $amount }}</div>
                        </div>
                    </div>
                    @if(count($lines))
                    <ul>
                        @foreach($lines as $line)
                        <li>{{ $line }}</li>
                        @endforeach
                    </ul>
                    @endif
                </div>

                <form method="POST" action="{{ $formAction }}" id="checkoutForm">
                    @csrf
                    @php $oldMethod = old('payment_method', ''); @endphp
                    <label class="lp-checkout-label">Online payment method <span style="color:#dc2626;">*</span></label>
                    <input type="hidden" name="payment_method" id="checkoutPaymentMethod" value="{{ $oldMethod }}" required>
                    <div class="lp-mod-grid" role="radiogroup" aria-label="Payment method">
                        <button type="button" class="lp-mod-option {{ $oldMethod === 'gcash' ? 'is-on' : '' }}" data-online-method="gcash" role="radio" aria-checked="{{ $oldMethod === 'gcash' ? 'true' : 'false' }}">
                            <span class="stay-ico"><i class="bi bi-phone-fill"></i></span>
                            <span class="lp-mod-option-copy">
                                <strong>GCash</strong>
                                <em>Reference + receipt upload</em>
                            </span>
                        </button>
                        <button type="button" class="lp-mod-option {{ $oldMethod === 'card' ? 'is-on' : '' }}" data-online-method="card" role="radio" aria-checked="{{ $oldMethod === 'card' ? 'true' : 'false' }}">
                            <span class="stay-ico"><i class="bi bi-credit-card-fill"></i></span>
                            <span class="lp-mod-option-copy">
                                <strong>Card</strong>
                                <em>Reference + receipt upload</em>
                            </span>
                        </button>
                    </div>

                    <p class="lp-checkout-note">
                        @if($isModify)
                            Press <strong>Pay &amp; confirm</strong> to apply the changes and continue to payment. Online payments need a reference and receipt before the add-on is fully confirmed.
                        @else
                            Select <strong>GCash</strong> or <strong>Card</strong> above, then press <strong>Continue to pay</strong>. A receipt will be available on My Bookings after confirmation.
                        @endif
                    </p>

                    <div class="lp-checkout-actions">
                        <a href="{{ route('tourist.bookings') }}" class="lp-btn lp-btn-light"><i class="bi bi-arrow-left"></i> Back</a>
                        <button type="submit" class="lp-btn lp-btn-navy" id="checkoutSubmitBtn" @unless(in_array($oldMethod, ['card', 'gcash'], true)) disabled @endunless>{{ $isModify ? 'Pay & confirm' : 'Continue to pay' }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>
(function () {
    const field = document.getElementById('checkoutPaymentMethod');
    const submitBtn = document.getElementById('checkoutSubmitBtn');
    const options = document.querySelectorAll('#checkoutForm [data-online-method]');

    function setMethod(method) {
        if (field) field.value = method;
        options.forEach((btn) => {
            const on = btn.getAttribute('data-online-method') === method;
            btn.classList.toggle('is-on', on);
            btn.setAttribute('aria-checked', on ? 'true' : 'false');
        });
        if (submitBtn) submitBtn.disabled = !['card', 'gcash'].includes(method);
    }

    options.forEach((btn) => {
        btn.addEventListener('click', () => setMethod(btn.getAttribute('data-online-method')));
    });

    document.getElementById('checkoutForm')?.addEventListener('submit', (event) => {
        if (!['card', 'gcash'].includes(field?.value || '')) {
            event.preventDefault();
            alert('Choose GCash or Card to continue.');
        }
    });
})();
</script>
@endpush
