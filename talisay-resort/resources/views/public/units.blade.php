@extends('layouts.public')

@section('title', $pageTitle.' – '.$resortInfo['name'])
@section('meta_description', $pageIntro)

@section('content')
@php
    $isRoom = $unitType === 'room';
@endphp

<section class="lp-banner" style="background-image:url('{{ $bannerImage }}')">
    <div class="lp-banner-box">
        <div class="lp-eyebrow">{{ $pageLabel }}</div>
        <h1>{{ $pageTitle }}</h1>
        <p>{{ $pageIntro }}</p>
    </div>
</section>

<section class="lp-section lp-reveal is-in">
    <div class="lp-list-head">
        <div>
            <div class="lp-label" id="unitCount">
                {{ $availableCount ?? $units->count() }} of {{ $units->count() }} {{ Str::plural($isRoom ? 'room' : 'cottage', $units->count()) }} available today
            </div>
            <h2 class="lp-title">Pick your {{ $isRoom ? 'room' : 'cottage' }}</h2>
        </div>
        <div class="lp-list-meta">
            <form method="GET" action="{{ url()->current() }}" style="display:inline-flex;align-items:center;gap:6px;">
                <label for="lpGuestsFilter" class="sr-only">Guests</label>
                <input type="number" id="lpGuestsFilter" name="guests" min="1" max="50" value="{{ request('guests') }}"
                    placeholder="Guests (people)"
                    style="width:140px;padding:9px 12px;border-radius:10px;border:1px solid #cbd5e1;font-size:13px;background:#fff;color:#0f172a;">
                <button type="submit" class="lp-btn lp-btn-outline" style="padding:9px 14px;font-size:13px;">
                    <i class="bi bi-search"></i> Filter
                </button>
                @if(request()->filled('guests'))
                    <a href="{{ url()->current() }}" class="lp-btn lp-btn-outline" style="padding:9px 12px;font-size:12px;">Reset</a>
                @endif
            </form>
            <div class="lp-style-pick" data-kind="{{ $isRoom ? 'room' : 'cottage' }}">
                <button type="button" class="lp-style-trigger" aria-expanded="false" aria-haspopup="listbox">
                    <span class="lp-style-label">All {{ $isRoom ? 'rooms' : 'cottages' }}</span>
                    <i class="bi bi-chevron-down" aria-hidden="true"></i>
                </button>
                <div class="lp-style-menu" role="listbox" hidden>
                    <button type="button" role="option" data-style="all" class="is-on">All {{ $isRoom ? 'rooms' : 'cottages' }}</button>
                    @foreach(($unitVariants ?? collect()) as $variantOption)
                        <button type="button" role="option" data-style="{{ $variantOption->slug }}" data-label="{{ $variantOption->label }}">{{ $variantOption->label }}</button>
                    @endforeach
                </div>
            </div>
            <a class="lp-btn lp-btn-outline" href="{{ $isRoom ? route('public.cottages') : route('public.rooms') }}">{{ $isRoom ? 'See cottages' : 'See rooms' }} <i class="bi bi-arrow-right"></i></a>
        </div>
    </div>

    @if($units->isEmpty())
        <div class="lp-slider-empty">{{ request()->filled('guests') ? ('No ' . ($isRoom ? 'rooms' : 'cottages') . ' can accommodate ' . (int) request('guests') . ' guests in a single unit. Try a smaller group size or book multiple units.') : (($isRoom ? 'Rooms' : 'Cottages') . ' will appear here as soon as they are added by the resort.') }}</div>
    @else
        <div class="lp-unit-grid">
            @foreach($units as $unit)
                @php
                    $photos = collect($unit->images ?? [])->map(fn ($p) => '/storage/'.ltrim($p, '/'))->values();
                    $video = $unit->tour_video_path ? '/storage/'.ltrim($unit->tour_video_path, '/') : null;
                    $amenities = collect($unit->amenities ?? [])->filter()->values();
                    $availInfo = ($availabilityMap ?? collect())[$unit->id] ?? [
                        'status' => $unit->effectiveStatus(),
                        'status_label' => $unit->statusLabel(),
                        'status_reason' => $unit->status_reason,
                        'occupied_today' => false,
                        'next_available' => $unit->nextAvailableDate(),
                        'booked_ranges' => [],
                    ];
                    $isOpenUnit = (bool) $unit->is_available;
                    $statusBg = ! $isOpenUnit
                        ? ($availInfo['status'] === 'under_maintenance' ? 'background:#fef3c7;color:#92400e;border:1px solid #fcd34d;' : 'background:#fee2e2;color:#991b1b;border:1px solid #fecaca;')
                        : ($availInfo['occupied_today'] ? 'background:#e0f2fe;color:#075985;border:1px solid #bae6fd;' : 'background:#dcfce7;color:#166534;border:1px solid #bbf7d0;');
                @endphp
                <article class="lp-unit-card" data-style="{{ $unit->variant }}" style="{{ !$isOpenUnit ? 'opacity:0.82;' : '' }}">
                    <a class="lp-unit-media" href="{{ $isOpenUnit ? route('public.unit', $unit) : 'javascript:void(0)' }}">
                        @if($photos->isNotEmpty())
                            <img src="{{ $photos->first() }}" alt="{{ $unit->unit_number }}" loading="lazy">
                        @elseif($video)
                            <video data-src="{{ $video }}" muted loop playsinline preload="none" poster="{{ $bannerImage }}"></video>
                            <span class="lp-gallery-badge"><i class="bi bi-badge-vr"></i> 360° video</span>
                        @else
                            <div class="lp-ph"><i class="bi {{ $isRoom ? 'bi-door-open' : 'bi-house-heart' }}"></i></div>
                        @endif
                        @if(filled($unit->variant_label))
                        <span class="lp-unit-tag {{ $unit->isDeluxeVariant() ? 'is-premium' : '' }}">{{ $unit->variant_label }}</span>
                        @endif
                    </a>
                    <div class="lp-unit-body">
                        <div class="lp-unit-top">
                            <div>
                                <small>{{ $unit->type_label }}</small>
                                <h3><a href="{{ route('public.unit', $unit) }}">{{ $unit->unit_number }}</a></h3>
                            </div>
                            <div class="lp-unit-price">
                                <strong>₱{{ number_format($unit->price_per_night, 0) }}</strong><span>{{ $unit->ratePeriodLabel() }}</span>
                                <em>{{ $unit->allowsHourly() ? '₱'.number_format($unit->hourlyRate(), 0).' per hour' : 'Nightly only' }}</em>
                            </div>
                        </div>
                        <ul class="lp-unit-facts">
                            <li><i class="bi bi-people"></i> Up to {{ $unit->partyLabel() }}</li>
                            @if($unit->floor_area_sqm)<li><i class="bi bi-aspect-ratio"></i> {{ rtrim(rtrim(number_format((float) $unit->floor_area_sqm, 1), '0'), '.') }} sqm</li>@endif
                            @if($unit->bed_configuration)<li><i class="bi bi-moon"></i> {{ $unit->bed_configuration }}</li>@endif
                            @if($video)<li><i class="bi bi-badge-vr"></i> 360° video</li>@endif
                        </ul>
                        @if($unit->description)
                            <p class="lp-unit-desc">{{ Str::limit($unit->description, 90) }}</p>
                        @endif
                        @if($amenities->isNotEmpty())
                            <div class="lp-chips">
                                @foreach($amenities->take(3) as $amenity)
                                    <span class="lp-chip">{{ $amenity }}</span>
                                @endforeach
                                @if($amenities->count() > 3)
                                    <span class="lp-chip lp-chip-more">+{{ $amenities->count() - 3 }} more</span>
                                @endif
                            </div>
                        @endif
                        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:6px;margin:8px 0;">
                            <span style="display:inline-flex;align-items:center;gap:4px;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:800;{{ $statusBg }}">
                                <i class="bi {{ !$isOpenUnit ? ($availInfo['status'] === 'under_maintenance' ? 'bi-tools' : 'bi-slash-circle') : ($availInfo['occupied_today'] ? 'bi-calendar-event' : 'bi-check-circle-fill') }}"></i>
                                {{ $availInfo['status_label'] }}
                            </span>
                            @if($isOpenUnit && !empty($availInfo['next_available']))
                                <span style="font-size:11.5px;font-weight:600;color:#0369a1;">
                                    <i class="bi bi-calendar3"></i>
                                    Available from {{ \Carbon\Carbon::parse($availInfo['next_available'])->format('m/d/Y') }}
                                </span>
                            @endif
                        </div>
                        @if(!$isOpenUnit)
                            <p style="margin:0 0 8px;padding:7px 10px;border-radius:8px;background:#fff7ed;border:1px solid #fed7aa;color:#9a3412;font-size:12px;font-weight:600;">
                                <i class="bi bi-info-circle-fill"></i>
                                {{ $availInfo['status_reason'] ?: 'Temporarily unavailable by management.' }}
                            </p>
                        @elseif(!empty($availInfo['booked_ranges']))
                            <p style="margin:0 0 8px;font-size:11.5px;color:#64748b;">
                                <strong>Booked dates:</strong>
                                {{ collect($availInfo['booked_ranges'])->map(fn ($r) => \Carbon\Carbon::parse($r['check_in'])->format('m/d/Y').'–'.\Carbon\Carbon::parse($r['check_out'])->format('m/d/Y'))->implode(', ') }}
                            </p>
                        @endif
                        <div class="lp-unit-actions">
                            @if($isOpenUnit)
                                <a class="lp-btn lp-btn-outline" href="{{ route('public.unit', $unit) }}">View details</a>
                                <a class="lp-btn lp-btn-navy" href="{{ route('public.booking', ['unit' => $unit->id]) }}" data-book><i class="bi bi-calendar-check"></i> Book</a>
                            @else
                                <span class="lp-btn lp-btn-outline" style="opacity:.65;cursor:not-allowed;width:100%;justify-content:center;">
                                    <i class="bi bi-lock-fill"></i> {{ $availInfo['status_label'] }}
                                </span>
                            @endif
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
        <p class="lp-style-empty" id="unitStyleEmpty" hidden></p>
        <p class="lp-form-note lp-center" style="margin-top:22px;">Booking opens the date calendar. After you choose a {{ $isRoom ? 'room' : 'cottage' }}, sign in to confirm the reservation.</p>
    @endif
</section>

@endsection

@push('scripts')
<script>
(function () {
    const pick = document.querySelector('.lp-style-pick');
    if (!pick) return;
    const room = pick.dataset.kind === 'room';
    const plural = room ? 'rooms' : 'cottages';
    const singular = room ? 'room' : 'cottage';
    const trigger = pick.querySelector('.lp-style-trigger');
    const menu = pick.querySelector('.lp-style-menu');
    const label = pick.querySelector('.lp-style-label');
    const cards = Array.from(document.querySelectorAll('.lp-unit-card'));
    const count = document.getElementById('unitCount');
    const empty = document.getElementById('unitStyleEmpty');
    const closeMenu = () => {
        menu.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
    };
    trigger.addEventListener('click', () => {
        const open = menu.hidden;
        menu.hidden = !open;
        trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    document.addEventListener('click', (event) => {
        if (!pick.contains(event.target)) closeMenu();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeMenu();
    });
    menu.querySelectorAll('[data-style]').forEach((item) => {
        item.addEventListener('click', () => {
            const style = item.dataset.style;
            menu.querySelectorAll('[data-style]').forEach((other) => other.classList.toggle('is-on', other === item));
            label.textContent = item.textContent.trim();
            let shown = 0;
            cards.forEach((card) => {
                const match = style === 'all' || card.dataset.style === style;
                card.classList.toggle('is-filtered', !match);
                if (match) shown += 1;
            });
            if (count) count.textContent = shown + ' ' + (shown === 1 ? singular : plural) + ' available';
            if (empty) {
                empty.hidden = shown !== 0;
                const chosenLabel = (item.dataset.label || item.textContent || style).trim().toLowerCase();
                empty.textContent = style === 'all' ? ('No ' + plural + ' to show.') : ('No ' + chosenLabel + ' ' + plural + ' to show.');
            }
            closeMenu();
        });
    });
})();
</script>
@endpush

@push('scripts')
<script>
(function () {
    const vids = document.querySelectorAll('.lp-unit-media video');
    if (!vids.length) return;
    const start = (v) => { if (!v.getAttribute('src') && v.dataset.src) v.setAttribute('src', v.dataset.src); v.play().catch(() => {}); };
    if ('IntersectionObserver' in window) {
        const io = new IntersectionObserver(entries => entries.forEach(e => {
            if (e.isIntersecting) start(e.target); else if (!e.target.paused) e.target.pause();
        }), { threshold: .3 });
        vids.forEach(v => io.observe(v));
    } else {
        vids.forEach(start);
    }
})();
</script>
@endpush
