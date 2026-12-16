<!DOCTYPE html>
<html lang="{{ app()->getLocale() === 'en' ? 'en-US' : str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="@yield('meta_description', 'Talisay Beach Resort in Baybay City, Leyte. Rooms, cottages, a 360° tour, and online booking by the night or by the hour.')">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', $resortInfo['name'])</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=Playfair+Display:ital,wght@0,400;0,600;0,700;0,800;1,400;1,600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/client-resort.css') }}?v=61">

    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        html { height: 100%; overscroll-behavior: none; }
        body { min-height: 100%; font-family: 'Inter', sans-serif; overscroll-behavior: none; }
    </style>
    @include('partials.mdy-date-inputs')
    @stack('styles')
</head>
<body class="resort-page @yield('body_class')"
      data-live-interval="5000"
      @auth data-live-pulse="{{ route('notifications.pulse') }}" data-live-tick="{{ \App\Support\Realtime::stamps()['tick'] }}" @endauth
      @if(auth()->check() && method_exists(auth()->user(), 'isTourist') && auth()->user()->isTourist()) data-signed-in="1" @endif>

@include('partials.public-nav')

@yield('content')

@include('partials.public-footer')
@include('partials.public-login-modal')
@include('partials.public-chatbot')

<script>
(function () {
    // Stop accidental drag of images / media across the guest site.
    const lockDrag = (root) => {
        (root || document).querySelectorAll('img, svg, picture, video, a').forEach((el) => {
            el.setAttribute('draggable', 'false');
        });
    };
    lockDrag(document);
    document.addEventListener('dragstart', (event) => {
        const t = event.target;
        if (!(t instanceof Element)) return;
        if (t.closest('input, textarea, select, [contenteditable="true"]')) return;
        event.preventDefault();
    }, true);
    document.addEventListener('DOMContentLoaded', () => lockDrag(document));

    // Navigation: solid after scrolling, mobile menu.
    const nav = document.getElementById('lpNav');
    const links = document.getElementById('lpLinks');
    const menuBtn = document.getElementById('lpMenuBtn');
    if (!nav) return;
    const solid = nav.classList.contains('lp-nav-solid');
    const onScroll = () => nav.classList.toggle('scrolled', solid || window.scrollY > 40);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
    menuBtn.addEventListener('click', () => {
        const open = links.classList.toggle('open');
        nav.classList.toggle('menu-open', open);
        menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    links.querySelectorAll('a').forEach(a => a.addEventListener('click', () => {
        links.classList.remove('open');
        nav.classList.remove('menu-open');
        menuBtn.setAttribute('aria-expanded', 'false');
    }));

    // Scroll reveal.
    if ('IntersectionObserver' in window) {
        const reveal = new IntersectionObserver(entries => {
            entries.forEach(e => { if (e.isIntersecting) { e.target.classList.add('is-in'); reveal.unobserve(e.target); } });
        }, { threshold: .12 });
        document.querySelectorAll('.lp-reveal').forEach(el => reveal.observe(el));
    } else {
        document.querySelectorAll('.lp-reveal').forEach(el => el.classList.add('is-in'));
    }

    // Video tiles (gallery and unit cards): load and play only while on screen.
    const tiles = document.querySelectorAll('.lp-gallery-item video, .lp-unit-media video');
    if (tiles.length) {
        const startTile = (v) => { if (!v.getAttribute('src') && v.dataset.src) v.setAttribute('src', v.dataset.src); v.play().catch(() => {}); };
        if ('IntersectionObserver' in window) {
            const io = new IntersectionObserver(entries => entries.forEach(e => {
                if (e.isIntersecting) startTile(e.target); else if (!e.target.paused) e.target.pause();
            }), { threshold: .3 });
            tiles.forEach(v => io.observe(v));
        } else {
            tiles.forEach(startTile);
        }
    }

    // Generic slideshows: any element with [data-slider].
    document.querySelectorAll('[data-slider]').forEach(slider => {
        const items = Array.from(slider.querySelectorAll('.lp-slider-item'));
        if (!items.length) return;
        const dotsWrap = slider.querySelector('[data-dots]');
        const interval = Number(slider.dataset.interval) || 5000;
        let index = 0, timer = null;
        const dots = [];
        const splitWrap = slider.closest('.lp-split');
        const pills = splitWrap ? Array.from(splitWrap.querySelectorAll('.lp-unit-list [data-slide-key]')) : [];
        const syncPills = () => {
            if (!pills.length) return;
            const activeKey = items[index]?.dataset.slideKey || '';
            pills.forEach(p => p.classList.toggle('is-active', activeKey !== '' && p.dataset.slideKey === activeKey));
        };
        pills.forEach(p => {
            const go = () => {
                const target = items.findIndex(it => it.dataset.slideKey === p.dataset.slideKey);
                if (target >= 0) { show(target); restart(); }
            };
            p.addEventListener('click', go);
            p.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); go(); }
            });
        });
        if (dotsWrap && items.length > 1) {
            items.forEach((_, i) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'lp-dot' + (i === 0 ? ' is-active' : '');
                b.setAttribute('aria-label', 'Slide ' + (i + 1));
                b.addEventListener('click', () => { show(i); restart(); });
                dotsWrap.appendChild(b);
                dots.push(b);
            });
        }
        const playVideo = (item) => {
            const v = item.querySelector('video');
            if (!v) return;
            if (!v.getAttribute('src') && v.dataset.src) v.setAttribute('src', v.dataset.src);
            v.play().catch(() => {});
        };
        const pauseVideo = (item) => { const v = item.querySelector('video'); if (v && !v.paused) v.pause(); };
        const show = (n) => {
            index = (n + items.length) % items.length;
            items.forEach((it, i) => {
                const active = i === index;
                it.classList.toggle('is-active', active);
                active ? playVideo(it) : pauseVideo(it);
            });
            dots.forEach((d, i) => d.classList.toggle('is-active', i === index));
            syncPills();
        };
        const restart = () => {
            clearInterval(timer);
            if (items.length > 1) timer = setInterval(() => show(index + 1), interval);
        };
        slider.querySelector('[data-prev]')?.addEventListener('click', () => { show(index - 1); restart(); });
        slider.querySelector('[data-next]')?.addEventListener('click', () => { show(index + 1); restart(); });
        slider.addEventListener('mouseenter', () => clearInterval(timer));
        slider.addEventListener('mouseleave', restart);
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(entries => {
                entries.forEach(e => { if (e.isIntersecting) { show(index); restart(); } else { clearInterval(timer); pauseVideo(items[index]); } });
            }, { threshold: .25 }).observe(slider);
        } else {
            show(0);
        syncPills(); restart();
        }
    });
})();

</script>
<script>
(function () {
    // A button that still needs input looks blurred; pressing it says what is missing instead of moving on.
    let needTimer = null;
    window.lpNeed = function (message) {
        let toast = document.getElementById('lpNeedToast');
        if (!toast) {
            toast = document.createElement('div');
            toast.id = 'lpNeedToast';
            toast.className = 'lp-need-toast';
            toast.setAttribute('role', 'alert');
            toast.innerHTML = '<i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i><span></span>';
            document.body.appendChild(toast);
        }
        toast.querySelector('span').textContent = message;
        toast.classList.remove('is-on');
        void toast.offsetWidth;
        toast.classList.add('is-on');
        clearTimeout(needTimer);
        needTimer = setTimeout(() => toast.classList.remove('is-on'), 4000);
    };
    window.lpLock = function (button, locked, message, onLocked) {
        if (!button) return;
        button.disabled = false;
        button.classList.remove('is-locked');
        button.classList.toggle('lp-needs-input', !!locked);
        button.setAttribute('aria-disabled', locked ? 'true' : 'false');
        button.dataset.need = locked ? (message || '') : '';
        button.lpOnLocked = locked ? (onLocked || null) : null;
    };
    document.addEventListener('click', (event) => {
        const button = event.target.closest('.lp-needs-input[aria-disabled="true"]');
        if (!button) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        lpNeed(button.dataset.need || 'Please fill in the required details first.');
        button.classList.remove('is-shake');
        void button.offsetWidth;
        button.classList.add('is-shake');
        if (typeof button.lpOnLocked === 'function') button.lpOnLocked();
    }, true);
})();
</script>
@include('partials.required-stars')
@include('partials.auto-validate')
@auth
@if(config('broadcasting.default') === 'pusher' && method_exists(auth()->user(), 'isTourist') && auth()->user()->isTourist())
<script src="https://js.pusher.com/8.2.0/pusher.min.js"></script>
<script>
(function () {
    try {
        var pusher = new Pusher(@json(config('broadcasting.connections.pusher.key')), {
            cluster: @json(config('broadcasting.connections.pusher.options.cluster')),
            wsHost: @json(config('broadcasting.connections.pusher.options.host')),
            wsPort: {{ (int) config('broadcasting.connections.pusher.options.port') }},
            wssPort: {{ (int) config('broadcasting.connections.pusher.options.port') }},
            forceTLS: {{ config('broadcasting.connections.pusher.options.scheme') === 'https' ? 'true' : 'false' }},
            disableStats: true,
            enabledTransports: ['ws', 'wss'],
            authEndpoint: '/broadcasting/auth',
            auth: {
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/json'
                }
            }
        });
        var ch = pusher.subscribe('private-guest-booking-{{ auth()->id() }}');
        ch.bind('booking.updated', function () {
            document.dispatchEvent(new CustomEvent('live-refresh-now'));
            window.dispatchEvent(new CustomEvent('booking-updated'));
        });
    } catch (e) {}
})();
</script>
@endif
@endauth
@include('partials.live-refresh')
<script src="{{ asset('js/tourist-financials.js') }}?v=1"></script>
@stack('scripts')

@include('partials.auto-hero-slides')
</body>
</html>
