{{-- Keeps every [data-live-region] on this page current. Uses stamp polling first, then swaps HTML only when data changed. --}}
<script>
(function () {
    if (!document.querySelector('[data-live-region]')) return;

    const busy = () => document.hidden
        || document.querySelector('.modal.show, .dropdown-menu.show, .sm-modal-backdrop.open, [data-live-modal]:not(.hidden)')
        || (document.activeElement && document.activeElement.matches('input, textarea, select, [contenteditable="true"]'))
        || Array.from(document.querySelectorAll('[data-live-pause-if-filled]')).some((el) => el.value && el.value.trim() !== '');

    let running = false;
    let lastTick = Number(document.body?.dataset?.liveTick || 0) || 0;
    const pulseUrl = document.body?.dataset?.livePulse || '';

    async function refreshHtml() {
        if (running || busy()) return;
        running = true;
        try {
            const res = await fetch(window.location.href, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'X-Live-Refresh': '1', 'Accept': 'text/html' },
            });
            if (!res.ok || res.redirected) return;
            const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
            if (busy()) return;
            document.querySelectorAll('[data-live-region]').forEach((el) => {
                const name = el.dataset.liveRegion;
                const fresh = doc.querySelector('[data-live-region="' + name + '"]');
                if (fresh && fresh.outerHTML !== el.outerHTML) {
                    el.replaceWith(document.importNode(fresh, true));
                    document.dispatchEvent(new CustomEvent('live-region-updated', { detail: { name } }));
                }
            });
            const nextTick = Number(doc.body?.dataset?.liveTick || 0);
            if (Number.isFinite(nextTick) && nextTick > 0) {
                lastTick = nextTick;
                document.body.dataset.liveTick = String(nextTick);
            }
        } catch (e) {
        } finally {
            running = false;
        }
    }

    async function checkStampsThenRefresh() {
        if (busy()) return;
        if (!pulseUrl) {
            await refreshHtml();
            return;
        }
        try {
            const res = await fetch(pulseUrl, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!res.ok) {
                await refreshHtml();
                return;
            }
            const data = await res.json();
            const tick = Number(data?.stamps?.tick || 0);
            if (!Number.isFinite(tick) || tick <= 0) {
                await refreshHtml();
                return;
            }
            if (tick !== lastTick) {
                lastTick = tick;
                document.body.dataset.liveTick = String(tick);
                await refreshHtml();
                document.dispatchEvent(new CustomEvent('realtime-stamps', { detail: data.stamps || {} }));
            }
        } catch (e) {
            await refreshHtml();
        }
    }

    const configured = Number(document.body?.dataset?.liveInterval || 5000);
    const intervalMs = Number.isFinite(configured) && configured >= 3000 ? configured : 5000;
    setInterval(checkStampsThenRefresh, intervalMs);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) checkStampsThenRefresh(); });
    document.addEventListener('live-refresh-now', () => { refreshHtml(); });
    window.addEventListener('booking-created', () => { document.dispatchEvent(new CustomEvent('live-refresh-now')); });
    window.addEventListener('booking-updated', () => { document.dispatchEvent(new CustomEvent('live-refresh-now')); });
    window.addEventListener('payment-received', () => { document.dispatchEvent(new CustomEvent('live-refresh-now')); });
})();
</script>
