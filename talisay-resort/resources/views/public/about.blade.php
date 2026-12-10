@extends('layouts.public')

@section('title', 'About '.$resortInfo['name'])
@section('meta_description', 'Learn about '.$resortInfo['name'].' in '.$resortInfo['address'].': our story, vision, mission, and photos of the resort.')

@section('content')
<section class="lp-banner" style="background-image:url('{{ $bannerImage }}')">
    <div class="lp-banner-box lp-reveal is-in">
        <div class="lp-eyebrow">{{ $resortInfo['address'] }}</div>
        <h1>About {{ $resortInfo['name'] }}</h1>
        <p>Our story, what we stand for, and a look around the resort before you arrive.</p>
    </div>
</section>

{{-- Story --}}
<section class="lp-section lp-about-page lp-center lp-reveal" id="story">
    <div style="max-width:860px;margin:0 auto;">
        <div class="lp-label">Our story</div>
        <h2 class="lp-title">A beach stay the way it should be</h2>
        <div class="lp-story-paragraphs" style="display:flex;flex-direction:column;gap:18px;max-width:780px;margin:0 auto;text-align:center;">
            <p class="lp-copy" style="margin:0;">{{ $about['story'] }}</p>
            <p class="lp-copy" style="margin:0;">Named after the coastal talisay trees that naturally shade the shoreline of Baybay City, Leyte, {{ $resortInfo['name'] }} began as a peaceful family seaside haven where locals and visiting travelers could gather by calm turquoise waters, listen to the gentle surf, and unwind beneath golden Leyte sunsets.</p>
            <p class="lp-copy" style="margin:0;">Today, the resort is designed for every kind of coastal getaway — from quiet overnight stays and flexible hourly rests in clean, breezy rooms to sunlit family gatherings in open-air beachfront cottages and exclusive full-resort reservations for reunions, birthdays, and private celebrations.</p>
            <p class="lp-copy" style="margin:0;">Powered by our Smart Tourism System, planning your trip is effortless from the very start. Walk through the grounds in our interactive 360° virtual tour, check real-time availability, add snorkeling, island hopping, crystal kayaking, or a sunset bonfire to your itinerary, and book online with transparent pricing, verified Senior Citizen, PWD, and Student discounts, and 24/7 AI concierge support.</p>
        </div>
    </div>
</section>

{{-- Vision and gallery --}}
<section class="lp-section lp-vm lp-reveal" id="vision" style="padding-top:0;">
    <div class="lp-vm-grid">
        <div class="lp-vm-card">
            <div class="lp-info-icon"><i class="bi bi-eye"></i></div>
            <h2 class="lp-title">Vision</h2>
            <p class="lp-copy">{{ $about['vision'] }}</p>
        </div>
        <div class="lp-vm-card">
            <div class="lp-info-icon"><i class="bi bi-compass"></i></div>
            <h2 class="lp-title">Mission</h2>
            <p class="lp-copy">{{ $about['mission'] }}</p>
        </div>
    </div>
</section>

{{-- Views and attractions. Room and cottage tours stay on their own pages. --}}
<section class="lp-section lp-reveal" id="gallery" style="padding-top:0;">
    <div class="lp-center">
        <div class="lp-label">Gallery</div>
        <h2 class="lp-title">Around the resort</h2>
        <p class="lp-copy">The shore, the sunset, and the places guests come to see. These are the views and attractions of the resort.</p>
    </div>
    @include('public.partials.about-gallery')
    <dialog class="lp-gallery-view" id="galleryView">
        <figure>
            <img alt="" id="galleryViewImage">
            <figcaption id="galleryViewText" hidden></figcaption>
        </figure>
        <button type="button" class="lp-gallery-close" id="galleryViewClose" aria-label="Close photo">×</button>
    </dialog>
</section>



@endsection

@push('scripts')
<script>
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-gallery-open]');
    if (!button) return;
    const dialog = document.getElementById('galleryView');
    const image = document.getElementById('galleryViewImage');
    const text = document.getElementById('galleryViewText');
    if (!dialog || !image) return;
    image.src = button.dataset.src || '';
    image.alt = button.dataset.title || 'Resort view';
    const lines = [button.dataset.title, button.dataset.caption].filter(Boolean);
    text.hidden = lines.length === 0;
    text.textContent = lines.join(' — ');
    dialog.showModal();
});
document.getElementById('galleryViewClose')?.addEventListener('click', () => document.getElementById('galleryView')?.close());
document.getElementById('galleryView')?.addEventListener('click', (event) => {
    if (event.target === event.currentTarget) event.currentTarget.close();
});

// New, edited, reordered, or removed photos show up without reloading the page.
(function () {
    const url = @js(route('public.about.gallery', [], false));
    let busy = false;

    async function refreshGallery() {
        const current = document.getElementById('aboutGallery');
        if (!current || busy || document.hidden || document.getElementById('galleryView')?.open) return;
        busy = true;
        try {
            const response = await fetch(url + '?stamp=' + encodeURIComponent(current.dataset.galleryStamp || ''), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                cache: 'no-store',
            });
            if (response.status !== 200) return;
            const holder = document.createElement('div');
            holder.innerHTML = (await response.text()).trim();
            const next = holder.firstElementChild;
            if (next && next.id === 'aboutGallery') current.replaceWith(next);
        } catch (error) {
            // Offline for a moment; the next check tries again.
        } finally {
            busy = false;
        }
    }

        setInterval(refreshGallery, 15000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshGallery(); });

    // Smoothly rotate which photo appears in the big featured tile every 4.5 seconds.
    let swapCursor = 1;
    setInterval(() => {
        if (document.hidden || document.getElementById('galleryView')?.open) return;
        const items = Array.from(document.querySelectorAll('#aboutGallery .lp-gallery .lp-gallery-item'));
        if (items.length < 2) return;
        const featured = items[0];
        if (swapCursor >= items.length || swapCursor < 1) swapCursor = 1;
        const partner = items[swapCursor++];

        const fImg = featured.querySelector('img');
        const pImg = partner.querySelector('img');
        if (!fImg || !pImg) return;

        featured.classList.add('is-swapping');
        partner.classList.add('is-swapping');

        setTimeout(() => {
            const snap = {
                src: featured.dataset.src || fImg.src,
                title: featured.dataset.title || '',
                caption: featured.dataset.caption || '',
                alt: fImg.alt || 'Resort view',
                capHtml: featured.querySelector('.lp-gallery-cap')?.outerHTML || '',
            };
            const pCapHtml = partner.querySelector('.lp-gallery-cap')?.outerHTML || '';

            featured.dataset.src = partner.dataset.src || pImg.src;
            featured.dataset.title = partner.dataset.title || '';
            featured.dataset.caption = partner.dataset.caption || '';
            fImg.src = featured.dataset.src;
            fImg.alt = pImg.alt || 'Resort view';
            featured.querySelector('.lp-gallery-cap')?.remove();
            if (pCapHtml) featured.insertAdjacentHTML('beforeend', pCapHtml);

            partner.dataset.src = snap.src;
            partner.dataset.title = snap.title;
            partner.dataset.caption = snap.caption;
            pImg.src = snap.src;
            pImg.alt = snap.alt;
            partner.querySelector('.lp-gallery-cap')?.remove();
            if (snap.capHtml) partner.insertAdjacentHTML('beforeend', snap.capHtml);

            requestAnimationFrame(() => {
                featured.classList.remove('is-swapping');
                partner.classList.remove('is-swapping');
            });
        }, 420);
    }, 4500);
})();
</script>
@endpush

@push('scripts')
<script>
(function () {
    // Play gallery videos only while they are on screen.
    const tiles = document.querySelectorAll('.lp-gallery-item video');
    if (!tiles.length) return;
    const start = (v) => { if (!v.getAttribute('src') && v.dataset.src) v.setAttribute('src', v.dataset.src); v.play().catch(() => {}); };
    if ('IntersectionObserver' in window) {
        const io = new IntersectionObserver(entries => entries.forEach(e => {
            if (e.isIntersecting) start(e.target); else if (!e.target.paused) e.target.pause();
        }), { threshold: .3 });
        tiles.forEach(v => io.observe(v));
    } else {
        tiles.forEach(start);
    }
})();
</script>
@endpush
