{{-- Shared Alpine helper: keeps the notification badge and list current without a page refresh. --}}
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('notifBell', (cfg) => ({
        notifOpen: false,
        unread: cfg.unread || 0,
        latestId: cfg.latestId || 0,
        items: cfg.items || [],
        unreadClass: cfg.unreadClass || 'notif-item-unread',
        pulseUrl: cfg.pulseUrl,
        _timer: null,
        _busy: false,
        init() {
            const tick = () => this.pulse();
            this._timer = setInterval(tick, 5000);
            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) tick();
            });
            document.addEventListener('live-refresh-now', tick);
            window.addEventListener('booking-created', tick);
            window.addEventListener('booking-updated', tick);
            window.addEventListener('payment-received', tick);
        },
        destroy() {
            if (this._timer) clearInterval(this._timer);
        },
        async pulse() {
            if (this._busy || document.hidden || !this.pulseUrl) return;
            this._busy = true;
            try {
                const res = await fetch(this.pulseUrl, {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { 'Accept': 'application/json' },
                });
                if (!res.ok) return;
                const data = await res.json();
                const nextUnread = Number(data.unread || 0);
                const nextId = Number(data.latest_id || 0);
                const nextItems = Array.isArray(data.items) ? data.items : [];
                const sig = (list) => list.map((item) => item.id + ':' + (item.read ? '1' : '0')).join(',');
                const grew = nextId > this.latestId && this.latestId > 0;
                this.unread = nextUnread;
                if (nextId !== this.latestId || sig(nextItems) !== sig(this.items)) {
                    this.latestId = nextId;
                    this.items = nextItems;
                }
                if (grew) {
                    document.dispatchEvent(new CustomEvent('live-refresh-now'));
                }
                if (data.stamps?.tick) {
                    document.body.dataset.liveTick = String(data.stamps.tick);
                }
            } catch (e) {
            } finally {
                this._busy = false;
            }
        },
        iconFor(type) {
            const map = {
                booking: 'bi-calendar-check',
                payment: 'bi-credit-card-2-front',
                review: 'bi-star',
                system: 'bi-info-circle',
            };
            return map[type] || 'bi-bell';
        },
        toneFor(type) {
            const map = {
                booking: 'bg-sky-50 text-sky-600 border-sky-200',
                payment: 'bg-emerald-50 text-emerald-600 border-emerald-200',
                review: 'bg-amber-50 text-amber-600 border-amber-200',
                system: 'bg-purple-50 text-purple-600 border-purple-200',
            };
            return map[type] || 'bg-slate-50 text-slate-600 border-slate-200';
        },
        async markAllRead() {
            try {
                await fetch(@json(route('notifications.read-all')), {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        'Accept': 'application/json',
                    },
                });
                this.unread = 0;
                this.items = this.items.map((item) => ({ ...item, read: true }));
            } catch (e) {}
        },
        async markSingleRead(item) {
            const go = () => {
                if (item.url) {
                    window.location = item.url;
                }
            };
            try {
                await fetch('/notifications/' + item.id + '/read', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        'Accept': 'application/json',
                    },
                });
                if (!item.read && this.unread > 0) this.unread--;
                item.read = true;
            } catch (e) {
            } finally {
                go();
            }
        },
    }));
});
</script>
