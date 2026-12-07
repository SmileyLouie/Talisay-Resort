@extends('layouts.public')

@section('title', 'Pay with GCash – '.$resortInfo['name'])

@php
    $booking = $payment->booking;
    $amount = number_format((float) $payment->amount, 2);
    $what = $booking?->isSpecialResort() ? 'Full-resort booking' : ($booking?->accommodationUnit->unit_number ?? 'Stay');
    $cancelUrl = route('tourist.payments.xendit-return', ['payment' => $payment->id, 'result' => 'cancelled', 'from' => $from]);
    $firstName = $wallet ? explode(' ', $wallet->name)[0] : null;
@endphp

@section('content')
<section class="pgc-page">
    <div class="pgc-phone">
        <header class="pgc-top">
            <div class="pgc-brand"><i class="bi bi-phone-fill"></i> GCash</div>
            <div class="pgc-merchant">
                <span>{{ __('Paying') }} {{ $resortInfo['name'] }}</span>
                <strong>₱{{ $amount }}</strong>
                <em>{{ $booking->reference_no ?? '' }} · {{ $what }}</em>
            </div>
        </header>

        <div class="pgc-test" role="note">
            <i class="bi bi-cone-striped"></i>
            <span>{{ __('Practice wallet for Xendit test mode. No real money moves. Never type your real GCash MPIN here.') }}</span>
        </div>

        <div class="pgc-body">
            @if($step === 'number')
                <h1>{{ __('Log in to pay') }}</h1>
                <p>{{ __('Enter your GCash mobile number.') }}</p>
                <form method="POST" action="{{ route('tourist.payments.gcash.number', ['payment' => $payment, 'from' => $from]) }}" class="pgc-form" autocomplete="off">
                    @csrf
                    <label for="pgcNumber" class="pgc-label">{{ __('Mobile number') }}</label>
                    <div class="pgc-number">
                        <span>+63</span>
                        <input type="tel" id="pgcNumber" name="number" inputmode="numeric" maxlength="13" placeholder="Mobile number" value="{{ old('number') }}" required autofocus>
                    </div>
                    @error('number')<div class="pgc-error">{{ $message }}</div>@enderror
                    <button type="submit" class="pgc-btn">{{ __('Next') }}</button>
                </form>
                <details class="pgc-hint">
                    <summary>{{ __('Practice numbers') }}</summary>
                    <ul>
                        @foreach(\App\Support\PracticeGcash::ACCOUNTS as [$number, $name])
                            <li><span>{{ \App\Support\PracticeGcash::display($number) }}</span> {{ $name }}</li>
                        @endforeach
                    </ul>
                    <small>{{ __('Ask the resort for the MPIN of a practice number.') }}</small>
                </details>
            @elseif($step === 'pin')
                <h1>{{ __('Hi, :name!', ['name' => $firstName]) }}</h1>
                <p>{{ __('Enter your 4-digit MPIN for') }} <strong>{{ \App\Support\PracticeGcash::masked($wallet->number) }}</strong>.</p>
                <form method="POST" action="{{ route('tourist.payments.gcash.pin', ['payment' => $payment, 'from' => $from]) }}" class="pgc-form" autocomplete="off">
                    @csrf
                    <label for="pgcPin" class="pgc-label">{{ __('MPIN') }}</label>
                    <input type="password" id="pgcPin" name="pin" class="pgc-pin" inputmode="numeric" pattern="\d{4}" maxlength="4" autocomplete="one-time-code" required autofocus>
                    @error('pin')<div class="pgc-error">{{ $message }}</div>@enderror
                    <button type="submit" class="pgc-btn">{{ __('Log in') }}</button>
                </form>
                <form method="POST" action="{{ route('tourist.payments.gcash.reset', ['payment' => $payment, 'from' => $from]) }}" class="pgc-switch">
                    @csrf
                    <button type="submit">{{ __('Not you? Use another number') }}</button>
                </form>
            @else
                <h1>{{ __('Confirm payment') }}</h1>
                <dl class="pgc-summary">
                    <div><dt>{{ __('Pay to') }}</dt><dd>{{ $resortInfo['name'] }}</dd></div>
                    <div><dt>{{ __('For') }}</dt><dd>{{ $booking->reference_no ?? '' }} · {{ $what }}</dd></div>
                    <div><dt>{{ __('From') }}</dt><dd>{{ $wallet->name }} · {{ \App\Support\PracticeGcash::masked($wallet->number) }}</dd></div>
                    <div><dt>{{ __('Available balance') }}</dt><dd>₱{{ number_format((float) $wallet->balance, 2) }}</dd></div>
                    <div class="pgc-total"><dt>{{ __('Amount') }}</dt><dd>₱{{ $amount }}</dd></div>
                </dl>
                @error('pay')<div class="pgc-error">{{ $message }}</div>@enderror
                <form method="POST" action="{{ route('tourist.payments.gcash.pay', ['payment' => $payment, 'from' => $from]) }}" class="pgc-form" onsubmit="const b = this.querySelector('button'); b.disabled = true; b.textContent = @js(__('Paying… please wait'));">
                    @csrf
                    <button type="submit" class="pgc-btn">{{ __('Pay ₱:amount', ['amount' => $amount]) }}</button>
                </form>
                <form method="POST" action="{{ route('tourist.payments.gcash.reset', ['payment' => $payment, 'from' => $from]) }}" class="pgc-switch">
                    @csrf
                    <button type="submit">{{ __('Log out and use another number') }}</button>
                </form>
            @endif

            <a href="{{ $cancelUrl }}" class="pgc-cancel">{{ __('Cancel and go back') }}</a>
        </div>

        <footer class="pgc-foot"><i class="bi bi-shield-lock-fill"></i> {{ __('Processed by Xendit · test mode') }}</footer>
    </div>
</section>
@endsection
