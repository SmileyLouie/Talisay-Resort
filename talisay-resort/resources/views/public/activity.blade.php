@extends('layouts.public')

@section('title', $activity->title.' – Activities – '.$resortInfo['name'])
@section('meta_description', Str::limit($activity->description ?: $activity->title.' at '.$resortInfo['name'].': schedule, price, and what to bring.', 160))

@section('content')
@php
    $photo = $activity->imageUrl();
    $icon = $activity->icon ?: 'bi-water';
    $bookUrl = route('public.booking', ['activity' => $activity->id]);
@endphp

<section class="lp-banner lp-banner-short" style="background-image:url('{{ $photo ?? $bannerImage }}')">
    <div class="lp-banner-box">
        <div class="lp-eyebrow"><a href="{{ route('public.activities') }}" style="color:inherit;text-decoration:none;"><i class="bi bi-arrow-left"></i> All activities</a></div>
        <h1>{{ $activity->title }}</h1>
        <p>{{ $activity->schedule ?: 'By arrangement' }}@if($activity->duration) · {{ $activity->duration }}@endif · {{ $activity->price !== null ? '₱'.number_format($activity->price, 0).' per person' : 'Included with your stay' }}</p>
    </div>
</section>

<section class="lp-section lp-reveal is-in">
    <div class="lp-detail">
        <div class="lp-detail-main">
            <div class="lp-detail-media">
                @if($photo)
                    <img src="{{ $photo }}" alt="{{ $activity->title }}">
                @else
                    <div class="lp-ph"><i class="bi {{ $icon }}"></i></div>
                @endif
            </div>

            <div class="lp-label" style="margin-top:28px;">About this activity</div>
            <h2 class="lp-title">{{ $activity->title }}</h2>
            <p class="lp-copy">{{ $activity->description ?: 'An activity arranged by the staff at '.$resortInfo['name'].'. Ask the front desk for more about it.' }}</p>

            <div class="lp-facts">
                <div class="lp-fact"><i class="bi bi-clock"></i><div><strong>{{ $activity->schedule ?: 'By arrangement' }}</strong><span>Schedule</span></div></div>
                @if($activity->duration)
                    <div class="lp-fact"><i class="bi bi-hourglass-split"></i><div><strong>{{ $activity->duration }}</strong><span>Duration</span></div></div>
                @endif
                @if($activity->max_guests)
                    <div class="lp-fact"><i class="bi bi-people"></i><div><strong>Up to {{ $activity->max_guests }}</strong><span>People per booking</span></div></div>
                @endif
                @if($activity->daily_limit)
                    <div class="lp-fact"><i class="bi bi-calendar-check"></i><div><strong>{{ $activity->daily_limit }} spots</strong><span>Each day</span></div></div>
                @endif
                @if($activity->meeting_point)
                    <div class="lp-fact"><i class="bi bi-geo-alt"></i><div><strong>{{ $activity->meeting_point }}</strong><span>Meeting point</span></div></div>
                @endif
            </div>

            @if($activity->included)
                <div class="lp-label" style="margin-top:28px;">What is included</div>
                <p class="lp-copy">{{ $activity->included }}</p>
            @endif

            @if($activity->what_to_bring)
                <div class="lp-label" style="margin-top:28px;">What to bring</div>
                <p class="lp-copy">{{ $activity->what_to_bring }}</p>
            @endif

            <div class="lp-label" style="margin-top:28px;">Good to know</div>
            <ul class="lp-amenities lp-amenities-plain">
                @if($activity->is_bookable)
                    <li><i class="bi bi-house-heart"></i> Add it when you book a room or cottage. It is booked for your check-in day.</li>
                    <li><i class="bi bi-cash-coin"></i> {{ $activity->price !== null ? 'The price is per person and is added to your booking total.' : 'It is included with your stay at no extra cost.' }}</li>
                @else
                    <li><i class="bi bi-chat-dots"></i> This activity is arranged at the resort. Ask the front desk to reserve a slot.</li>
                @endif
                <li><i class="bi bi-door-open"></i> The resort is open daily {{ $resortInfo['opens'] }} – {{ $resortInfo['closes'] }}.</li>
                <li><i class="bi bi-cloud-sun"></i> Water activities may move or stop in bad weather. The staff will tell you on the day.</li>
            </ul>
        </div>

        <aside class="lp-detail-side">
            <div class="lp-book-card">
                <div class="lp-book-price">
                    @if($activity->price !== null)
                        <strong>₱{{ number_format($activity->price, 0) }}</strong><span>per person</span>
                    @else
                        <strong>Included</strong><span>with your stay</span>
                    @endif
                </div>
                <ul class="lp-book-list">
                    <li><i class="bi bi-clock"></i> {{ $activity->schedule ?: 'By arrangement' }}</li>
                    @if($activity->max_guests)<li><i class="bi bi-people"></i> Up to {{ $activity->max_guests }} people per booking</li>@endif
                    <li><i class="bi bi-house-heart"></i> Booked together with a room or cottage</li>
                </ul>
                @if($activity->is_bookable)
                    <a class="lp-btn lp-btn-sand full" href="{{ $bookUrl }}" data-book><i class="bi bi-plus-lg"></i> Add to a booking</a>
                    <p class="lp-form-note">Choose your dates and a room or cottage first. This activity is added for you once you pick one.</p>
                @else
                    <a class="lp-btn lp-btn-sand full" href="{{ route('public.contact') }}"><i class="bi bi-chat-dots"></i> Ask the resort</a>
                    <a class="lp-btn lp-btn-outline full" href="{{ route('public.booking') }}" data-book><i class="bi bi-calendar-check"></i> Book a stay</a>
                @endif
            </div>
            <div class="lp-contact-card">
                <i class="bi bi-telephone-fill"></i>
                <div><strong>Questions?</strong>
                    @if($resortInfo['phone'])<a href="tel:{{ preg_replace('/[^0-9+]/', '', $resortInfo['phone']) }}">{{ $resortInfo['phone'] }}</a>@endif
                    <a href="mailto:{{ $resortInfo['email'] }}">{{ $resortInfo['email'] }}</a>
                </div>
            </div>
        </aside>
    </div>
</section>

@if($others->isNotEmpty())
    <section class="lp-section lp-reveal" style="padding-top:0;">
        <div class="lp-label">More activities</div>
        <h2 class="lp-title">You may also like</h2>
        <div class="lp-unit-grid lp-unit-grid-3">
            @foreach($others as $other)
                <article class="lp-unit-card">
                    <a class="lp-unit-media" href="{{ route('public.activity', $other) }}">
                        @if($other->imageUrl())
                            <img src="{{ $other->imageUrl() }}" alt="{{ $other->title }}" loading="lazy">
                        @else
                            <div class="lp-ph"><i class="bi {{ $other->icon ?: 'bi-water' }}"></i></div>
                        @endif
                    </a>
                    <div class="lp-unit-body">
                        <div class="lp-unit-top">
                            <div><small>Activity</small><h3><a href="{{ route('public.activity', $other) }}">{{ $other->title }}</a></h3></div>
                            <div class="lp-unit-price">
                                @if($other->price !== null)
                                    <strong>₱{{ number_format($other->price, 0) }}</strong><span>per person</span>
                                @else
                                    <strong>Included</strong><span>with stay</span>
                                @endif
                            </div>
                        </div>
                        <div class="lp-unit-actions">
                            <a class="lp-btn lp-btn-outline" href="{{ route('public.activity', $other) }}">View details</a>
                            @if($other->is_bookable)
                                <a class="lp-btn lp-btn-navy" href="{{ route('public.booking', ['activity' => $other->id]) }}" data-book><i class="bi bi-plus-lg"></i> Add</a>
                            @endif
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    </section>
@endif
@endsection
