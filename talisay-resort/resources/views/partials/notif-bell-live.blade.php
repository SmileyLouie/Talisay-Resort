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
        _initialized: false,
        init() {
            const tick = () => this.pulse();
            this._initialized = true;
            tick();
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
        showToast(item) {
            if (!item || !item.title) return;
            let host = document.getElementById('liveNotifToastHost');
            if (!host) {
                host = document.createElement('div');
                host.id = 'liveNotifToastHost';
                host.style.cssText = 'position:fixed;top:76px;right:18px;z-index:9999;display:flex;flex-direction:column;gap:8px;max-width:340px;width:calc(100vw - 36px);pointer-events:none;';
                document.body.appendChild(host);
            }
            const card = document.createElement('div');
            card.style.cssText = 'pointer-events:auto;background:#fff;border:1px solid #dbe4ee;border-left:4px solid #0284c7;border-radius:12px;box-shadow:0 10px 28px rgba(15,23,42,.14);padding:12px 14px;display:flex;gap:10px;align-items:flex-start;cursor:pointer;font-family:inherit;';
            const esc = (s) => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
            card.innerHTML =
                '<div style="flex:1;min-width:0;">' +
                    '<div style="font-size:13px;font-weight:700;color:#0f172a;line-height:1.3;">' + esc(item.title) + '</div>' +
                    '<div style="font-size:12px;color:#475569;margin-top:3px;line-height:1.4;">' + esc(item.message || '') + '</div>' +
                '</div>' +
                '<button type="button" aria-label="Close" style="background:none;border:0;color:#94a3b8;font-size:16px;line-height:1;padding:0 2px;cursor:pointer;">&times;</button>';
            card.querySelector('button').addEventListener('click', (e) => {
                e.stopPropagation();
                card.remove();
            });
            card.addEventListener('click', () => {
                card.remove();
                this.markSingleRead(item);
            });
            host.appendChild(card);
            setTimeout(() => { if (card.parentNode) card.remove(); }, 6500);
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
                const grew = nextId > this.latestId && this._initialized;
                this.unread = nextUnread;
                if (nextId !== this.latestId || sig(nextItems) !== sig(this.items)) {
                    this.latestId = nextId;
                    this.items = nextItems;
                }
                if (grew) {
                    if (nextItems[0] && !nextItems[0].read) {
                        this.showToast(nextItems[0]);
                    }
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
