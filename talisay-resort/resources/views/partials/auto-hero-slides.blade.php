@php
    $tbrAutoHeroUrls = \App\Models\GalleryPhoto::heroUrls();
@endphp
<style>
    .tbr-bg-slides {
        position: absolute;
        inset: 0;
        overflow: hidden;
        z-index: 0;
        pointer-events: none;
    }
    .tbr-bg-slide {
        position: absolute;
        inset: 0;
        background-color: #082f49;
        background-position: center;
        background-size: cover;
        background-repeat: no-repeat;
        opacity: 0;
        transform: scale(1.03);
        backface-visibility: hidden;
        image-rendering: -webkit-optimize-contrast;
        transition: opacity 1.4s ease;
    }
    .tbr-bg-slide.is-active {
        opacity: 1;
        animation: tbrBgKen 8s ease-out forwards;
    }
    @keyframes tbrBgKen {
        from { transform: scale(1.03); }
        to   { transform: scale(1); }
    }
    @media (prefers-reduced-motion: reduce) {
        .tbr-bg-slide.is-active { animation: none; transform: none; }
    }
    .lp-banner.has-tbr-slides,
    .login-dialog-cover.has-tbr-slides,
    .hero-bg.has-tbr-slides,
    .auth-hero-bg.has-tbr-slides,
    .lp-about-media.has-tbr-slides {
        background-image: none !important;
        overflow: hidden;
    }
    .hero-bg.has-tbr-slides,
    .auth-hero-bg.has-tbr-slides {
        transform: none !important;
        animation: none !important;
    }
    .lp-banner.has-tbr-slides::before,
    .login-dialog-cover.has-tbr-slides::before {
        z-index: 1;
    }
    .lp-banner.has-tbr-slides > :not(.tbr-bg-slides),
    .login-dialog-cover.has-tbr-slides > :not(.tbr-bg-slides) {
        position: relative;
        z-index: 2;
    }
</style>
<script>
(function () {
    const urls = @json($tbrAutoHeroUrls);
    if (!Array.isArray(urls) || urls.length === 0) return;

    const initContainer = (el) => {
        if (!el || el.dataset.tbrSlidesInit === '1') return;
        // Keep unit/activity detail banners showing their own specific photo
        if (el.classList.contains('lp-banner')) {
            const inlineBg = (el.getAttribute('style') || '').toLowerCase();
            if (inlineBg && !inlineBg.includes('hero-landing.jpg') && !el.dataset.heroSlides) {
                return;
            }
        }
        el.dataset.tbrSlidesInit = '1';
        el.classList.add('has-tbr-slides');

        const wrap = document.createElement('div');
        wrap.className = 'tbr-bg-slides';
        wrap.setAttribute('aria-hidden', 'true');

        const slides = urls.map((src, i) => {
            const d = document.createElement('div');
            d.className = 'tbr-bg-slide' + (i === 0 ? ' is-active' : '');
            if (i === 0) {
                d.style.backgroundImage = "url('" + src + "')";
            } else {
                d.dataset.bg = src;
            }
            wrap.appendChild(d);
            return d;
        });

        el.insertBefore(wrap, el.firstChild);

        if (slides.length < 2) return;

        const load = (s) => {
            if (s && s.dataset.bg) {
                s.style.backgroundImage = "url('" + s.dataset.bg + "')";
                delete s.dataset.bg;
            }
        };

        let idx = 0;
        load(slides[1]);
        setInterval(() => {
            idx = (idx + 1) % slides.length;
            slides.forEach((s, i) => s.classList.toggle('is-active', i === idx));
            load(slides[(idx + 1) % slides.length]);
        }, 6000);
    };

    const scan = () => {
        document.querySelectorAll('.lp-banner, .login-dialog-cover, .hero-bg, .auth-hero-bg, .lp-about-media[data-hero-slides]').forEach(initContainer);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', scan);
    } else {
        scan();
    }
})();
</script>
