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
                <li>You need a guest account to book. The details on your account must be true and belong to you.</li>
                <li>A booking reserves a room or cottage for the dates or hours you choose. It is confirmed once the resort receives or approves your payment.</li>
                <li>Overnight stays: check-in from {{ $checkIn }}, check-out by {{ $checkOut }}. Hourly stays must end by closing time, {{ $resortInfo['closes'] }}.</li>
                <li>Keep the number of guests within the capacity shown for the room or cottage.</li>
                @if($holdMinutes > 0)
                    <li>An unpaid online booking holds its room or cottage for {{ $holdMinutes }} minutes. After that it may be released to other guests.</li>
                @endif
                @if($graceMinutes > 0)
                    <li>If you have not arrived or paid {{ $graceMinutes }} minutes after your check-in time, the booking may be cancelled as a no-show.</li>
                @endif
                <li>An exclusive full-resort booking is a request. Management reviews it before the whole resort is reserved for you.</li>
            </ul>

            <h2 id="payment">2. Payments &amp; Downpayment Policy</h2>
            <ul>
                <li>Prices are in Philippine pesos (₱) and are shown before you confirm.</li>
                @if($paymentNames !== [])
                    <li>Accepted payment methods: {{ implode(', ', $paymentNames) }}.</li>
                @endif
                @if($downPercent > 0)
                    <li><strong>{{ $downPolicyTitle ?? \App\Support\BookingRules::downPaymentPolicyTitle() }} ({{ $downPercent }}%):</strong> {{ $downPolicyNotice ?? \App\Support\BookingRules::downPaymentPolicyNotice() }}</li>
                    @foreach(($downPolicyRules ?? \App\Support\BookingRules::downPaymentPolicyRules()) as $dpRule)
                        <li>{{ $dpRule }}</li>
                    @endforeach
                @endif
                @if($receiptUpload)
                    <li>For a receipt upload, the reference number and screenshot must match a real payment. The resort may reject a receipt it cannot verify.</li>
                @endif
            </ul>

            <h2 id="cancellation">3. Cancellation &amp; refunds</h2>
            <ul>
                @foreach($cancellationRules as $rule)
                    <li>{{ $rule }}</li>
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
            </ul>

            <h2 id="privacy">5. Your information</h2>
            <ul>
                <li>The resort uses your name, contact details, and booking history to manage your stay and to contact you about it.</li>
                <li>Booking and payment records are kept for {{ $retentionMonths }} months. If you delete your account, past bookings and payments stay in the resort's records.</li>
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
