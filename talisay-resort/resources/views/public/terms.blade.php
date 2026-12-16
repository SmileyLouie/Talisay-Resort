@extends('layouts.public')

@section('title', 'Terms & Conditions – '.$resortInfo['name'])
@section('meta_description', 'Booking terms, payment, cancellation and refund policy, and resort rules for '.$resortInfo['name'].'.')

@section('content')
<section class="lp-banner" style="background-image:url('{{ $bannerImage }}')">
    <div class="lp-banner-box">
        <div class="lp-eyebrow">Before you book</div>
        <h1>Terms &amp; Conditions</h1>
        <p>Booking, payment, cancellation, and resort rules. You agree to these when you book.</p>
    </div>
</section>

<section class="lp-section lp-reveal is-in">
    <div class="lp-terms">
        <nav class="lp-terms-toc" aria-label="On this page">
            <a href="#booking">Bookings</a>
            <a href="#payment">Payments</a>
            <a href="#cancellation">Cancellation &amp; refunds</a>
            <a href="#rules">Resort policies</a>
            <a href="#privacy">Your information</a>
            <a href="#contact">Contact</a>
        </nav>

        <article class="lp-terms-body">
            @if($updatedAt)
                <p class="lp-terms-updated">Last updated {{ \Carbon\Carbon::parse($updatedAt)->format('m/d/Y') }}</p>
            @endif

            <h2 id="booking">1. Bookings</h2>
            <ul>
                @foreach(($bookingsRules ?? \App\Support\ResortPolicy::bookingsRules()) as $bRule)
                    <li>{{ $bRule }}</li>
                @endforeach
            </ul>

            <h2 id="payment">2. Payments &amp; Down Payment Policy</h2>
            <ul>
                @foreach(($paymentsRules ?? \App\Support\ResortPolicy::paymentsRules($paymentNames ?? [], $receiptUpload ?? true)) as $pRule)
                    <li>{{ $pRule }}</li>
                @endforeach
                @if($downPercent > 0)
                    <li><strong>{{ $downPolicyTitle ?? \App\Support\BookingRules::downPaymentPolicyTitle() }} ({{ $downPercent }}%):</strong> {{ $downPolicyNotice ?? \App\Support\BookingRules::downPaymentPolicyNotice() }}</li>
                    @foreach(($downPolicyRules ?? \App\Support\BookingRules::downPaymentPolicyRules()) as $dpRule)
                        <li>{{ $dpRule }}</li>
                    @endforeach
                @endif
            </ul>

            <h2 id="cancellation">3. Cancellation &amp; refunds</h2>
            <ul>
                @foreach($cancellationRules as $rule)
                    <li>{{ $rule }}</li>
                @endforeach
                @foreach(\App\Support\ResortPolicy::refundPolicySummaryLines() as $rLine)
                    <li>{{ $rLine }}</li>
                @endforeach
                <li>Refunds are returned by the resort through the method you paid with, or as agreed with the front desk.</li>
            </ul>
            @if($cancellationNote !== '')
                <p class="lp-terms-note">{!! nl2br(e($cancellationNote)) !!}</p>
            @endif

            <h2 id="rules">4. Resort policies</h2>
            <ul>
                @foreach($houseRules as $rule)
                    <li>{{ $rule }}</li>
                @endforeach
                @foreach(\App\Support\ResortPolicy::stayAndPropertyPolicyLines() as $spLine)
                    <li>{{ $spLine }}</li>
                @endforeach
            </ul>

            <h2 id="privacy">5. Your information</h2>
            <ul>
                @foreach(($privacyRules ?? \App\Support\ResortPolicy::privacyRules()) as $privRule)
                    <li>{{ $privRule }}</li>
                @endforeach
                <li>{{ \App\Support\ResortPolicy::idPrivacyNotice() }}</li>
            </ul>

            @if($extraTerms !== '')
                <h2>6. Other terms</h2>
                <p>{!! nl2br(e($extraTerms)) !!}</p>
            @endif

            <h2 id="contact">{{ $extraTerms !== '' ? '7' : '6' }}. Contact</h2>
            <ul class="lp-terms-contact">
                @if($resortInfo['hotline'] !== '')
                    <li><i class="bi bi-headset"></i> Hotline: <a href="tel:{{ preg_replace('/[^0-9+]/', '', $resortInfo['hotline']) }}">{{ $resortInfo['hotline'] }}</a></li>
                @endif
                <li><i class="bi bi-envelope"></i> <a href="mailto:{{ $resortInfo['email'] }}">{{ $resortInfo['email'] }}</a></li>
                <li><i class="bi bi-geo-alt"></i> {{ $resortInfo['address'] }}</li>
                <li><i class="bi bi-clock"></i> Open daily {{ $resortInfo['opens'] }} – {{ $resortInfo['closes'] }}</li>
            </ul>

            <div class="lp-terms-actions">
                <a class="lp-btn lp-btn-navy" href="{{ route('public.booking') }}" data-book><i class="bi bi-calendar-check"></i> Book a stay</a>
                <button type="button" class="lp-btn lp-btn-outline" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
            </div>
        </article>
    </div>
</section>
@endsection
