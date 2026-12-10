@extends('layouts.public')

@section('title', $resortInfo['name'].' – Baybay City, Leyte')
@section('meta_description', 'Book rooms and cottages at Talisay Beach Resort in Baybay City, Leyte. Night or hourly stays, GCash payment, and a 360° virtual tour before you arrive.')

@section('content')
@php
    $roomUnits = $roomUnits ?? collect();
    $cottageUnits = $cottageUnits ?? collect();
    $heroSlides = ($heroSlides ?? collect())->values();
    $landingReviews = $landingReviews ?? collect();
    $allUnits = $roomUnits->concat($cottageUnits);
    $lowestNight = $allUnits->map(fn ($u) => (float) $u->price_per_night)->filter(fn ($p) => $p > 0)->min();
    $lowestHour = $allUnits->filter(fn ($u) => $u->allowsHourly())->map(fn ($u) => $u->hourlyRate())->filter(fn ($p) => $p > 0)->min();
    $unitMedia = function ($unit) {
        if ($unit->first_image) {
            return ['type' => 'image', 'src' => '/storage/'.ltrim($unit->first_image, '/')];
        }
        if ($unit->tour_video_path) {
            return ['type' => 'video', 'src' => '/storage/'.ltrim($unit->tour_video_path, '/')];
        }
        return ['type' => 'none', 'src' => null];
    };
    // Slides with a photo or video come first so a slideshow never opens on a placeholder.
    $slideOrder = fn ($units) => $units->sortBy(fn ($u) => $unitMedia($u)['type'] === 'none' ? 1 : 0)->values();
    $roomSlides = $slideOrder($roomUnits);
    $cottageSlides = $slideOrder($cottageUnits);
@endphp
<section class="lp-hero" id="top">
    <div class="lp-slides" id="lpSlides">
        @forelse($heroSlides as $i => $slide)
            @if($slide['type'] === 'video')
                <div class="lp-slide lp-slide-video {{ $i === 0 ? 'is-active' : '' }}">
                    <video data-src="{{ $slide['src'] }}" muted loop playsinline preload="none"></video>
                </div>
            @else
                <div class="lp-slide {{ $i === 0 ? 'is-active' : '' }}"
                     @if($i === 0) style="background-image:url('{{ $slide['src'] }}')" @else data-bg="{{ $slide['src'] }}" @endif></div>
            @endif
        @empty
            <div class="lp-slide is-active" style="background-image:url('/images/hero-landing.jpg')"></div>
        @endforelse
    </div>
    <div class="lp-hero-content">
        @auth
            <div class="lp-eyebrow">Hello, {{ \Illuminate\Support\Str::before(trim(auth()->user()->name), ' ') ?: auth()->user()->name }}! Good to see you again.</div>
        @else
            <div class="lp-eyebrow">{{ $resortInfo['name'] }} · Baybay City, Leyte</div>
        @endauth
        <h1>Welcome to Talisay<br><em>Beach Resort.</em></h1>
        <p>Rooms and cottages by the beach, a 360° look at the grounds before you arrive, and booking by the night, by the hour, or exclusive full-resort with GCash or Card.</p>
        @if($heroSlides->count() > 1)
            <div class="lp-dots" id="lpHeroDots" aria-label="Slideshow">
                @foreach($heroSlides as $i => $slide)
                    <button type="button" class="lp-dot {{ $i === 0 ? 'is-active' : '' }}" data-go="{{ $i }}" aria-label="Photo {{ $i + 1 }}"></button>
                @endforeach
            </div>
        @endif
        </div>
</section>

@include('partials.public-smart-search')

{{-- ── Resort information ── --}}
@php
    $aboutSentences = [
        $resortInfo['name'].' sits on the tranquil shore of '.$resortInfo['address'].', where gentle ocean breezes, calm turquoise waters, and warm Leyteño hospitality welcome every guest.',
        'Whether you are planning an overnight getaway in a cozy coastal room, a relaxing day trip in an open-air beachfront cottage, a flexible hourly stay by the water, or an exclusive full-resort celebration, every space is prepared with comfort and care.',
        'Explore the grounds ahead of time with our interactive 360° virtual tour, check live room and cottage availability online, and add snorkeling, island hopping, crystal kayaking, or a sunset bonfire to make your stay unforgettable.',
        'With seamless online reservations, secure digital payments, verified Senior Citizen, PWD, and Student discounts, and a 24/7 AI concierge ready to assist you, your coastal escape begins the moment you book.',
        'Wake up to golden sunrises over the bay, unwind beneath swaying palms, and create lasting seaside memories with family and friends at '.$resortInfo['name'].'.',
    ];
@endphp
<section class="lp-section lp-about lp-center lp-reveal" id="about">
    <div class="lp-label">About the resort</div>
    <div class="lp-about-scroll-box" id="lpAboutScrollBox" aria-label="About {{ $resortInfo['name'] }}">
        <div class="lp-about-scroll-track">
            @for($copy = 0; $copy < 2; $copy++)
                <div class="lp-about-scroll-group" @if($copy === 1) aria-hidden="true" @endif>
                    @foreach($aboutSentences as $sentence)
                        <p>{{ $sentence }}</p>
                    @endforeach
                </div>
            @endfor
        </div>
    </div>
    <a class="lp-btn lp-btn-navy" href="{{ route('public.about') }}">More about the resort <i class="bi bi-arrow-right"></i></a>
</section>

{{-- ── Full-width tour section (infinite side-scrolling resort gallery) ── --}}
@php
    $tourSourceSlides = (isset($stripSlides) && $stripSlides->isNotEmpty()) ? $stripSlides : $heroSlides;
    $tourGalleryImages = $tourSourceSlides->pluck('src')->filter()->values();
    if ($tourGalleryImages->isEmpty()) {
        $tourGalleryImages = collect(['/images/hero-landing.jpg']);
    }
    $tourStrip = $tourGalleryImages;
    while ($tourStrip->count() < 6) {
        $tourStrip = $tourStrip->concat($tourGalleryImages)->values();
    }
    $tourMarqueeDuration = max(24, $tourStrip->count() * 6);
@endphp
<section class="lp-video" id="tour">
    <div class="lp-tour-marquee" id="lpTourMarquee" data-gallery='@json($tourGalleryImages->values())'>
        <div class="lp-tour-marquee-track" style="--marquee-duration: {{ $tourMarqueeDuration }}s;">
            @for($loopCopy = 0; $loopCopy < 2; $loopCopy++)
                <div class="lp-tour-marquee-group">
                    @foreach($tourStrip as $imgSrc)
                        <div class="lp-tour-marquee-item" data-gallery-idx="{{ $loop->index % $tourGalleryImages->count() }}" role="button" tabindex="0" aria-label="View gallery photo">
                            <img src="{{ $imgSrc }}" alt="Talisay Beach Resort gallery" loading="eager">
                        </div>
                    @endforeach
                </div>
            @endfor
        </div>
    </div>
</section>

<div class="lp-gallery-lightbox" id="lpGalleryLightbox" role="dialog" aria-modal="true" aria-label="Gallery photo viewer" hidden>
    <button type="button" class="lp-gallery-lightbox-close" data-lb-close aria-label="Close photo"><i class="bi bi-x-lg"></i></button>
    <div class="lp-gallery-lightbox-stage">
        <img id="lpGalleryLightboxImg" src="" alt="Talisay Beach Resort gallery photo">
    </div>
</div>

{{-- ── Rooms slideshow ── --}}
<section class="lp-section lp-reveal" id="rooms">
    <div class="lp-split">
        <div class="lp-split-text">
            <div class="lp-label">Time to reconnect</div>
            <h2 class="lp-title">Our Rooms</h2>
            <p class="lp-copy">Clean, quiet rooms a short walk from the sand. Every room shows its rate, occupancy, and a 360° look inside, and can be booked for a night or for a stay of 1 to 12 hours.</p>
            @if($roomUnits->isNotEmpty())
                <ul class="lp-unit-list">
                    @foreach($roomUnits as $unit)
                        <li data-slide-key="unit-{{ $unit->id }}" role="button" tabindex="0">{{ $unit->unit_number }} · {{ $unit->variant_label }}</li>
                    @endforeach
                </ul>
            @endif
            <a class="lp-btn lp-btn-navy" href="{{ route('public.rooms') }}">See all rooms <i class="bi bi-arrow-right"></i></a>
        </div>
        @if($roomUnits->isNotEmpty())
            <div class="lp-slider" data-slider data-interval="5000" aria-label="Room photos">
                @foreach($roomSlides as $i => $unit)
                    @php $media = $unitMedia($unit); @endphp
                    <div class="lp-slider-item {{ $i === 0 ? 'is-active' : '' }}" data-slide-key="unit-{{ $unit->id }}">
                        @if($media['type'] === 'image')
                            <img src="{{ $media['src'] }}" alt="{{ $unit->unit_number }}" loading="lazy">
                        @elseif($media['type'] === 'video')
                            <video data-src="{{ $media['src'] }}" muted loop playsinline preload="none"></video>
                        @else
                            <div class="lp-ph"><i class="bi bi-door-open"></i></div>
                        @endif
                        <div class="lp-slider-cap">
                            <div>
                                <small>{{ $unit->type_label }} · {{ $unit->variant_label }} · up to {{ $unit->partyLabel() }}</small>
                                <h3><a href="{{ route('public.unit', $unit) }}">{{ $unit->unit_number }} <i class="bi bi-arrow-up-right"></i></a></h3>
                            </div>
                            <div class="lp-rate">
                                <strong>₱{{ number_format($unit->price_per_night, 0) }}</strong>
                                <span>per night{{ $unit->allowsHourly() ? ' · ₱'.number_format($unit->hourlyRate(), 0).' per hour' : '' }}</span>
                            </div>
                        </div>
                    </div>
                @endforeach
                @if($roomUnits->count() > 1)
                    <button type="button" class="lp-arrow prev" data-prev aria-label="Previous room"><i class="bi bi-chevron-left"></i></button>
                    <button type="button" class="lp-arrow next" data-next aria-label="Next room"><i class="bi bi-chevron-right"></i></button>
                    <div class="lp-slider-dots" data-dots></div>
                @endif
            </div>
        @else
            <div class="lp-slider-empty">Rooms will appear here as soon as they are added by the resort.</div>
        @endif
    </div>
</section>

{{-- ── Cottages slideshow ── --}}
<section class="lp-section lp-reveal" id="cottages" style="padding-top:0;">
    <div class="lp-split reverse">
        <div class="lp-split-text">
            <div class="lp-label">By the water</div>
            <h2 class="lp-title">Our Cottages</h2>
            <p class="lp-copy">Open-air cottages for families and groups, right on the beachfront. Book a day stay and pay online with GCash, by card, or in cash when you arrive.</p>
            @if($cottageUnits->isNotEmpty())
                <ul class="lp-unit-list">
                    @foreach($cottageUnits as $unit)
                        <li data-slide-key="unit-{{ $unit->id }}" role="button" tabindex="0">{{ $unit->unit_number }} · {{ $unit->variant_label }}</li>
                    @endforeach
                </ul>
            @endif
            <a class="lp-btn lp-btn-navy" href="{{ route('public.cottages') }}">See all cottages <i class="bi bi-arrow-right"></i></a>
        </div>
        @if($cottageUnits->isNotEmpty())
            <div class="lp-slider" data-slider data-interval="5600" aria-label="Cottage photos">
                @foreach($cottageSlides as $i => $unit)
                    @php $media = $unitMedia($unit); @endphp
                    <div class="lp-slider-item {{ $i === 0 ? 'is-active' : '' }}" data-slide-key="unit-{{ $unit->id }}">
                        @if($media['type'] === 'image')
                            <img src="{{ $media['src'] }}" alt="{{ $unit->unit_number }}" loading="lazy">
                        @elseif($media['type'] === 'video')
                            <video data-src="{{ $media['src'] }}" muted loop playsinline preload="none"></video>
                        @else
                            <div class="lp-ph"><i class="bi bi-house-heart"></i></div>
                        @endif
                        <div class="lp-slider-cap">
                            <div>
                                <small>{{ $unit->type_label }} · {{ $unit->variant_label }} · up to {{ $unit->partyLabel() }}</small>
                                <h3><a href="{{ route('public.unit', $unit) }}">{{ $unit->unit_number }} <i class="bi bi-arrow-up-right"></i></a></h3>
                            </div>
                            <div class="lp-rate">
                                <strong>₱{{ number_format($unit->price_per_night, 0) }}</strong>
                                <span>{{ $unit->ratePeriodLabel() }}{{ $unit->allowsHourly() ? ' · ₱'.number_format($unit->hourlyRate(), 0).' per hour' : '' }}</span>
                            </div>
                        </div>
                    </div>
                @endforeach
                @if($cottageUnits->count() > 1)
                    <button type="button" class="lp-arrow prev" data-prev aria-label="Previous cottage"><i class="bi bi-chevron-left"></i></button>
                    <button type="button" class="lp-arrow next" data-next aria-label="Next cottage"><i class="bi bi-chevron-right"></i></button>
                    <div class="lp-slider-dots" data-dots></div>
                @endif
            </div>
        @else
            <div class="lp-slider-empty">Cottages will appear here as soon as they are added by the resort.</div>
        @endif
        </div>
</section>

@if(($activities ?? collect())->isNotEmpty())
<section class="lp-section lp-reveal" id="activities" style="padding-top:0;">
    <div class="lp-split">
        <div class="lp-split-text">
            <div class="lp-label">Things to do</div>
            <h2 class="lp-title">Resort activities</h2>
            <p class="lp-copy">Snorkeling, island hopping, and other activities arranged at the resort. Add one when you book a room or cottage.</p>
            <ul class="lp-unit-list">
                @foreach($activities as $activity)
                    <li data-slide-key="act-{{ $activity->id }}" role="button" tabindex="0">{{ $activity->title }}@if($activity->price !== null) · ₱{{ number_format($activity->price, 0) }}@endif</li>
                @endforeach
            </ul>
            <a class="lp-btn lp-btn-navy" href="{{ route('public.activities') }}">See all activities <i class="bi bi-arrow-right"></i></a>
        </div>
        <div class="lp-slider" data-slider data-interval="5200" aria-label="Activity photos">
            @foreach($activities as $i => $activity)
                <div class="lp-slider-item {{ $i === 0 ? 'is-active' : '' }}" data-slide-key="act-{{ $activity->id }}">
                    @if($activity->imageUrl())
                        <img src="{{ $activity->imageUrl() }}" alt="{{ $activity->title }}" loading="lazy">
                    @else
                        <div class="lp-ph"><i class="bi {{ $activity->icon ?: 'bi-water' }}"></i></div>
                    @endif
                    <div class="lp-slider-cap">
                        <div>
                            <small>Activity{{ $activity->is_bookable ? ' · Bookable' : '' }}@if($activity->schedule) · {{ $activity->schedule }}@endif</small>
                            <h3><a href="{{ route('public.activity', $activity) }}">{{ $activity->title }} <i class="bi bi-arrow-up-right"></i></a></h3>
                        </div>
                        <div class="lp-rate">
                            @if($activity->price !== null)
                                <strong>₱{{ number_format($activity->price, 0) }}</strong>
                                <span>per guest</span>
                            @else
                                <strong>Included</strong>
                                <span>with stay</span>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
            @if($activities->count() > 1)
                <button type="button" class="lp-arrow prev" data-prev aria-label="Previous activity"><i class="bi bi-chevron-left"></i></button>
                <button type="button" class="lp-arrow next" data-next aria-label="Next activity"><i class="bi bi-chevron-right"></i></button>
                <div class="lp-slider-dots" data-dots></div>
            @endif
        </div>
    </div>
</section>
@endif

{{-- ── Arrival and registration information (100% live from Settings & Payment Methods) ── --}}
@php
    $livePayNames = \App\Models\PaymentMethod::catalog()->pluck('name')->filter()->values();
    $livePayList = match ($livePayNames->count()) {
        0 => 'online payment',
        1 => $livePayNames->first(),
        2 => $livePayNames->get(0).' or '.$livePayNames->get(1),
        default => $livePayNames->slice(0, -1)->implode(', ').', or '.$livePayNames->last(),
    };
    $liveOpens = \App\Support\BookingRules::display(\App\Support\BookingRules::openingTime());
    $liveCloses = \App\Support\BookingRules::display(\App\Support\BookingRules::closingTime());
    $liveCheckIn = \App\Support\BookingRules::display(\App\Support\BookingRules::checkInTime());
    $liveCheckOut = \App\Support\BookingRules::display(\App\Support\BookingRules::checkOutTime());
    $liveHourlyEnabled = \App\Support\BookingRules::hourlyStaysEnabled();
    $liveHourlyStarts = array_values(\App\Support\BookingRules::hourlyStartTimes());
    $liveHourlyRange = count($liveHourlyStarts) >= 2
        ? $liveHourlyStarts[0].' to '.end($liveHourlyStarts)
        : $liveOpens.' to '.$liveCloses;
    $liveDownEnabled = \App\Support\BookingRules::downPaymentEnabled();
    $liveDownPct = \App\Support\BookingRules::downPaymentPercent();
    $liveCancelDays = \App\Support\ResortPolicy::cancellationCutoffDays();
@endphp
<section class="lp-info" id="info">
    <div class="lp-section lp-reveal">
        <div class="lp-label">Convenience</div>
        <h2 class="lp-title">Arrival and Registration at the Resort</h2>
        <div class="lp-info-grid">
            <div class="lp-info-item">
                <div class="lp-info-icon"><i class="bi bi-receipt-cutoff"></i></div>
                <div class="lp-info-body">
                    <div class="lp-info-head">
                        <h4>Bring your booking reference</h4>
                        <span class="lp-info-badge">Check-in {{ $liveCheckIn }}</span>
                    </div>
                    <p>Show your reservation reference and payment confirmation at the front desk when you arrive. Standard check-in starts at {{ $liveCheckIn }} and check-out is at {{ $liveCheckOut }} — your My Bookings page keeps everything ready on your phone.</p>
                </div>
            </div>
            <div class="lp-info-item">
                <div class="lp-info-icon"><i class="bi bi-clock-history"></i></div>
                <div class="lp-info-body">
                    <div class="lp-info-head">
                        <h4>Opening &amp; stay hours</h4>
                        <span class="lp-info-badge">{{ $liveOpens }} – {{ $liveCloses }}</span>
                    </div>
                    <p>The resort welcomes guests daily from {{ $liveOpens }} to {{ $liveCloses }}.@if($liveHourlyEnabled) Hourly stays can start between {{ $liveHourlyRange }} and end by {{ $liveCloses }}.@endif Online reservations are open from tomorrow up to 1 year in advance.</p>
                </div>
            </div>
            <div class="lp-info-item">
                <div class="lp-info-icon"><i class="bi bi-wallet2"></i></div>
                <div class="lp-info-body">
                    <div class="lp-info-head">
                        <h4>Payment options</h4>
                        <span class="lp-info-badge">{{ $liveDownEnabled ? $liveDownPct.'% Downpayment' : 'Full Payment' }}</span>
                    </div>
                    <p>Pay online via {{ $livePayList }}, {{ $liveDownEnabled ? 'either in full or with a '.$liveDownPct.'% downpayment and settle the remaining balance at the front desk upon check-in.' : 'in full to confirm your reservation.' }}</p>
                </div>
            </div>
            <div class="lp-info-item">
                <div class="lp-info-icon"><i class="bi bi-arrow-counterclockwise"></i></div>
                <div class="lp-info-body">
                    <div class="lp-info-head">
                        <h4>Changes and cancellations</h4>
                        <span class="lp-info-badge">{{ $liveCancelDays }}-Day Free Cutoff</span>
                    </div>
                    <p>{{ \App\Support\ResortPolicy::cancellationSummary() }} <a href="{{ route('public.terms') }}">Read the full terms</a>.</p>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- ── Guest reviews slideshow ── --}}
<section class="lp-reviews" id="reviews">
    <div class="lp-section lp-reveal">
        <div class="lp-label">Testimonials</div>
        <h2 class="lp-title">Guest reviews</h2>
        @if($reviewCount > 0)
            <div class="lp-review-summary">
                <span class="lp-stars">{!! str_repeat('<i class="bi bi-star-fill"></i>', (int) round($averageRating)) !!}</span>
                {{ number_format($averageRating, 1) }} / 5 from {{ $reviewCount }} {{ $reviewCount === 1 ? 'guest' : 'guests' }}
            </div>
        @endif
        <div class="lp-review-track" id="lpReviewTrack" data-per-view="2" data-interval="6000">
            @forelse($landingReviews as $review)
                @php
                    $author = trim((string) ($review->user?->name ?? ''));
                    $parts = $author !== '' ? preg_split('/\s+/', $author) : [];
                    $shown = $author === '' ? 'Resort guest' : $parts[0].(count($parts) > 1 ? ' '.mb_substr(end($parts), 0, 1).'.' : '');
                    $author = $author !== '' ? $author : 'Resort guest';
                    $avatar = $review->user?->avatar;
                @endphp
                <article class="lp-review">
                    <div class="lp-review-head">
                        @if($avatar)
                            <img class="lp-avatar" src="/storage/{{ ltrim($avatar, '/') }}" alt="">
                        @else
                            <div class="lp-avatar">{{ mb_strtoupper(mb_substr($author, 0, 1)) }}</div>
                        @endif
                        <div>
                            <strong>{{ $shown }}</strong>
                            <small>{{ $review->created_at?->format('m/d/Y') }}</small>
                        </div>
                        <span class="lp-stars" aria-label="{{ $review->rating }} out of 5">{!! str_repeat('<i class="bi bi-star-fill"></i>', (int) $review->rating) !!}</span>
                    </div>
                    <p>{{ $review->comment }}</p>
                    @if($review->booking?->accommodationUnit)
                        <div class="lp-review-unit">Stayed in {{ $review->booking->accommodationUnit->unit_number }}</div>
                    @endif
                </article>
            @empty
                <div class="lp-review-empty">
                    Guest reviews appear here automatically after a stay is completed and the guest leaves a comment on My Bookings.
                </div>
            @endforelse
        </div>
        @if($landingReviews->count() > 2)
            <div class="lp-review-dots" id="lpReviewDots"></div>
        @endif
        <div class="lp-center" style="margin-top:28px;">
            <a class="lp-btn lp-btn-ghost" href="{{ route('public.reviews') }}">Read all reviews <i class="bi bi-arrow-right"></i></a>
        </div>
    </div>
</section>



{{-- ── Find us / How to get here ── --}}
@php $mapQuery = urlencode($resortInfo['name'].', '.$resortInfo['address']); @endphp
<section class="lp-section lp-reveal" id="location">
    <div class="lp-label">Find us</div>
    <h2 class="lp-title">How to get here</h2>
    <div class="lp-map">
        <iframe title="Map of {{ $resortInfo['name'] }}" src="https://www.google.com/maps?q={{ $mapQuery }}&output=embed" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
    </div>
    <div class="lp-info-grid">
        <div class="lp-info-item">
            <div class="lp-info-icon"><i class="bi bi-signpost-2"></i></div>
            <div class="lp-info-body">
                <h4>By road</h4>
                <p>The resort is in {{ $resortInfo['address'] }}. Tricycles and habal-habal from Baybay City proper know the way to Maslug beach.</p>
            </div>
        </div>
        <div class="lp-info-item">
            <div class="lp-info-icon"><i class="bi bi-badge-vr"></i></div>
            <div class="lp-info-body">
                <h4>See it first</h4>
                <p>Not sure what to expect? <a href="{{ route('tour.viewer') }}">Open the 360° tour</a> and walk the grounds from your phone.</p>
            </div>
        </div>
    </div>
</section>

@endsection

@push('scripts')
<script>
(function () {
    // Hero slideshow (photos and short video clips of the resort).
    const slides = Array.from(document.querySelectorAll('#lpSlides .lp-slide'));
    const heroDots = Array.from(document.querySelectorAll('#lpHeroDots .lp-dot'));
    let heroIndex = 0, heroTimer = null;
    const loadSlide = (el) => {
        if (!el) return;
        if (el.dataset.bg) { el.style.backgroundImage = "url('" + el.dataset.bg + "')"; delete el.dataset.bg; }
        const v = el.querySelector('video');
        if (v && !v.getAttribute('src') && v.dataset.src) { v.setAttribute('src', v.dataset.src); v.load(); }
    };
    const showHero = (n) => {
        heroIndex = (n + slides.length) % slides.length;
        slides.forEach((s, i) => {
            const active = i === heroIndex;
            s.classList.toggle('is-active', active);
            const v = s.querySelector('video');
            if (!v) return;
            if (active) { loadSlide(s); v.currentTime = 0; v.play().catch(() => {}); }
            else if (!v.paused) { v.pause(); }
        });
        heroDots.forEach((d, i) => d.classList.toggle('is-active', i === heroIndex));
        loadSlide(slides[(heroIndex + 1) % slides.length]);
    };
    const startHero = () => {
        if (slides.length < 2) return;
        clearInterval(heroTimer);
        heroTimer = setInterval(() => showHero(heroIndex + 1), 6000);
    };
    if (slides.length > 1) {
        loadSlide(slides[1]);
        heroDots.forEach(d => d.addEventListener('click', () => { showHero(Number(d.dataset.go)); startHero(); }));
        startHero();
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) { clearInterval(heroTimer); } else { startHero(); }
        });
    } else if (slides.length === 1) {
        showHero(0);
    }

    // Review slideshow: two cards at a time, auto-advancing.
    const track = document.getElementById('lpReviewTrack');
    if (track) {
        const cards = Array.from(track.querySelectorAll('.lp-review'));
        const dotsWrap = document.getElementById('lpReviewDots');
        const perView = () => window.matchMedia('(max-width: 960px)').matches ? 1 : (Number(track.dataset.perView) || 2);
        let page = 0, timer = null;
        const pages = () => Math.max(1, Math.ceil(cards.length / perView()));
        const render = () => {
            const n = perView();
            page = (page + pages()) % pages();
            cards.forEach((c, i) => c.classList.toggle('is-active', i >= page * n && i < page * n + n));
            if (dotsWrap) {
                dotsWrap.innerHTML = '';
                for (let i = 0; i < pages(); i++) {
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'lp-dot' + (i === page ? ' is-active' : '');
                    b.setAttribute('aria-label', 'Reviews page ' + (i + 1));
                    b.addEventListener('click', () => { page = i; render(); restart(); });
                    dotsWrap.appendChild(b);
                }
            }
        };
        const restart = () => {
            clearInterval(timer);
            if (pages() > 1) timer = setInterval(() => { page++; render(); }, Number(track.dataset.interval) || 6000);
        };
        if (cards.length) { render(); restart(); window.addEventListener('resize', render); }
    }

    // Tour video sound toggle.
    const video = document.getElementById('lpTourVideo');
    const soundBtn = document.getElementById('lpSoundBtn');
    if (video && soundBtn) {
        soundBtn.addEventListener('click', () => {
            video.muted = !video.muted;
            soundBtn.innerHTML = video.muted ? '<i class="bi bi-volume-mute-fill"></i>' : '<i class="bi bi-volume-up-fill"></i>';
            soundBtn.setAttribute('aria-label', video.muted ? 'Turn sound on' : 'Turn sound off');
            if (video.paused) video.play().catch(() => {});
        });
    }

    // Infinite gallery strip: stays scrolling on hover, pauses & opens lightbox on click.
    const marquee = document.getElementById('lpTourMarquee');
    const lightbox = document.getElementById('lpGalleryLightbox');
    const lbImg = document.getElementById('lpGalleryLightboxImg');
    const lbCounter = document.getElementById('lpGalleryLightboxCounter');
    if (marquee && lightbox && lbImg) {
        let galleryList = [];
        try { galleryList = JSON.parse(marquee.dataset.gallery || '[]'); } catch (e) { galleryList = []; }
        let lbIdx = 0;

        const showLightbox = (idx) => {
            if (!galleryList.length) return;
            lbIdx = ((idx % galleryList.length) + galleryList.length) % galleryList.length;
            lbImg.src = galleryList[lbIdx];
            if (lbCounter) lbCounter.textContent = (lbIdx + 1) + ' / ' + galleryList.length;
            marquee.classList.add('is-paused');
            lightbox.hidden = false;
            document.body.style.overflow = 'hidden';
        };

        const closeLightbox = () => {
            lightbox.hidden = true;
            marquee.classList.remove('is-paused');
            document.body.style.overflow = '';
        };

        marquee.addEventListener('click', (e) => {
            const item = e.target.closest('.lp-tour-marquee-item');
            if (!item) return;
            showLightbox(Number(item.dataset.galleryIdx) || 0);
        });

        marquee.addEventListener('keydown', (e) => {
            if (e.key !== 'Enter' && e.key !== ' ') return;
            const item = e.target.closest('.lp-tour-marquee-item');
            if (!item) return;
            e.preventDefault();
            showLightbox(Number(item.dataset.galleryIdx) || 0);
        });

        lightbox.querySelector('[data-lb-close]')?.addEventListener('click', closeLightbox);
        lightbox.querySelector('[data-lb-prev]')?.addEventListener('click', () => showLightbox(lbIdx - 1));
        lightbox.querySelector('[data-lb-next]')?.addEventListener('click', () => showLightbox(lbIdx + 1));
        lightbox.addEventListener('click', (e) => {
            if (e.target === lightbox) closeLightbox();
        });
        document.addEventListener('keydown', (e) => {
            if (lightbox.hidden) return;
            if (e.key === 'Escape') closeLightbox();
            else if (e.key === 'ArrowLeft') showLightbox(lbIdx - 1);
            else if (e.key === 'ArrowRight') showLightbox(lbIdx + 1);
        });
    }

    // About story box: smooth upward auto-scroll + manual mouse-wheel / touch scroll up & down.
    const aboutBox = document.getElementById('lpAboutScrollBox');
    if (aboutBox && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        let userActive = false;
        let resumeTimer = null;
        let lastTime = performance.now();
        let carry = 0;

        const pauseBriefly = (ms) => {
            userActive = true;
            clearTimeout(resumeTimer);
            resumeTimer = setTimeout(() => { userActive = false; }, ms);
        };

        aboutBox.addEventListener('wheel', () => pauseBriefly(2200), { passive: true });
        aboutBox.addEventListener('touchstart', () => pauseBriefly(3000), { passive: true });
        aboutBox.addEventListener('pointerdown', () => pauseBriefly(3000), { passive: true });
        aboutBox.addEventListener('scroll', () => {
            const half = aboutBox.scrollHeight / 2;
            if (half > 0) {
                if (aboutBox.scrollTop >= half) aboutBox.scrollTop -= half;
                else if (aboutBox.scrollTop <= 0 && userActive) aboutBox.scrollTop += half;
            }
        }, { passive: true });

        const tick = (now) => {
            const dt = Math.min(0.05, (now - lastTime) / 1000);
            lastTime = now;
            if (!userActive && !document.hidden) {
                const half = aboutBox.scrollHeight / 2;
                if (half > 0) {
                    carry += dt * 24; // smooth 24px/sec upward glide
                    if (carry >= 1) {
                        const step = Math.floor(carry);
                        carry -= step;
                        aboutBox.scrollTop += step;
                        if (aboutBox.scrollTop >= half) {
                            aboutBox.scrollTop -= half;
                        }
                    }
                }
            }
            requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
    }
})();
</script>
@endpush
