<style>
    .admin-top-search-wrap {
        position: relative;
        display: flex;
        align-items: center;
    }
    @media (max-width: 767px) {
        .admin-top-search-wrap {
            display: none;
        }
    }
    .admin-top-search-dropdown {
        position: absolute;
        top: calc(100% + 8px);
        left: 0;
        width: min(520px, 92vw);
        max-height: 72vh;
        overflow-y: auto;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 20px 44px rgba(15, 23, 42, 0.16);
        z-index: 1050;
        padding: 8px;
    }
    html[data-theme="dark"] .admin-top-search-dropdown {
        background: #0f172a;
        border-color: #1e293b;
        box-shadow: 0 20px 44px rgba(0, 0, 0, 0.5);
    }
    .ags-group-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 8px 10px 4px;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
    }
    .ags-group-head a {
        font-size: 11px;
        font-weight: 700;
        text-transform: none;
        letter-spacing: 0;
        color: #0284c7;
        text-decoration: none;
    }
    .ags-group-head a:hover { text-decoration: underline; }
    .ags-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 9px 10px;
        border-radius: 10px;
        text-decoration: none;
        color: #0f172a;
        transition: background .12s ease;
    }
    .ags-item:hover,
    .ags-item.is-active {
        background: #f0f9ff;
        color: #0f172a;
    }
    html[data-theme="dark"] .ags-item { color: #e2e8f0; }
    html[data-theme="dark"] .ags-item:hover,
    html[data-theme="dark"] .ags-item.is-active { background: rgba(14, 165, 233, 0.14); color: #f8fafc; }
    .ags-item-title {
        font-size: 13px;
        font-weight: 700;
        line-height: 1.25;
    }
    .ags-item-sub {
        font-size: 11.5px;
        color: #64748b;
        margin-top: 2px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        max-width: 310px;
    }
    .ags-item-right {
        text-align: right;
        flex-shrink: 0;
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        gap: 3px;
    }
    .ags-item-meta {
        font-size: 12px;
        font-weight: 800;
        color: #0f172a;
    }
    html[data-theme="dark"] .ags-item-meta { color: #f1f5f9; }
    .ags-badge {
        display: inline-block;
        padding: 2px 8px;
        border-radius: 999px;
        font-size: 10px;
        font-weight: 700;
    }
    .ags-badge.good { background: #dcfce7; color: #15803d; }
    .ags-badge.warn { background: #fef3c7; color: #b45309; }
    .ags-badge.bad  { background: #ffe4e6; color: #be123c; }
    .ags-badge.info { background: #e0f2fe; color: #0369a1; }
    .ags-badge.neutral { background: #f1f5f9; color: #475569; }
    .ags-empty {
        padding: 18px 12px;
        text-align: center;
        font-size: 12.5px;
        color: #64748b;
    }
    .ags-footer {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 7px 10px 4px;
        margin-top: 4px;
        border-top: 1px solid #f1f5f9;
        font-size: 11px;
        color: #94a3b8;
    }
    html[data-theme="dark"] .ags-footer { border-top-color: #1e293b; }
    .ags-mark {
        background: #fef08a;
        color: #0f172a;
        border-radius: 3px;
        padding: 0 2px;
    }
    .ags-kbd {
        font-family: ui-monospace, SFMono-Regular, monospace;
        font-size: 10px;
        padding: 1px 5px;
        border-radius: 5px;
        border: 1px solid #cbd5e1;
        background: #f8fafc;
        color: #64748b;
        margin-left: 6px;
        flex-shrink: 0;
    }
</style>

<script>
(function () {
    const esc = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const highlight = (text, q) => {
        const safe = esc(text);
        if (!q) return safe;
        const pattern = q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        try {
            return safe.replace(new RegExp('(' + pattern + ')', 'ig'), '<mark class="ags-mark">$1</mark>');
        } catch (e) {
            return safe;
        }
    };

    // ------------------------------------------------------------------
    // 1. TOP-BAR GLOBAL INSTANT LIVE SEARCH
    // ------------------------------------------------------------------
    const gForm = document.getElementById('adminGlobalSearchForm');
    const gInput = document.getElementById('adminGlobalSearchInput');
    const gDrop = document.getElementById('adminGlobalSearchDropdown');
    const gEndpoint = gForm?.dataset.searchEndpoint || '';

    if (gForm && gInput && gDrop && gEndpoint) {
        let timer = null;
        let ctrl = null;
        let activeIdx = -1;

        const closeDrop = () => {
            gDrop.hidden = true;
            activeIdx = -1;
        };

        const setActive = (idx) => {
            const links = Array.from(gDrop.querySelectorAll('.ags-item'));
            if (!links.length) { activeIdx = -1; return; }
            activeIdx = ((idx % links.length) + links.length) % links.length;
            links.forEach((el, i) => el.classList.toggle('is-active', i === activeIdx));
            links[activeIdx]?.scrollIntoView({ block: 'nearest' });
        };

        const renderResults = (data) => {
            const q = data.query || '';
            const groups = Array.isArray(data.groups) ? data.groups : [];
            if (!groups.length) {
                gDrop.innerHTML = '<div class="ags-empty"><i class="bi bi-search me-1"></i>No matches found for <strong>' + esc(q) + '</strong>.</div>';
                gDrop.hidden = false;
                activeIdx = -1;
                return;
            }
            let html = '';
            groups.forEach((grp) => {
                html += '<div class="ags-group-head">'
                    + '<span><i class="bi ' + esc(grp.icon || 'bi-search') + ' me-1"></i>' + esc(grp.label) + ' (' + grp.items.length + ')</span>'
                    + (grp.view_all ? '<a href="' + esc(grp.view_all) + '">View all &rarr;</a>' : '')
                    + '</div>';
                grp.items.forEach((item) => {
                    html += '<a class="ags-item" href="' + esc(item.url) + '">'
                        + '<div style="min-width:0;flex:1;">'
                        + '<div class="ags-item-title">' + highlight(item.title, q) + '</div>'
                        + (item.subtitle ? '<div class="ags-item-sub">' + highlight(item.subtitle, q) + '</div>' : '')
                        + '</div>'
                        + '<div class="ags-item-right">'
                        + (item.meta ? '<span class="ags-item-meta">' + esc(item.meta) + '</span>' : '')
                        + (item.badge ? '<span class="ags-badge ' + esc(item.badge_tone || 'neutral') + '">' + esc(item.badge) + '</span>' : '')
                        + '</div>'
                        + '</a>';
                });
            });
            html += '<div class="ags-footer">'
                + '<span>' + data.total + ' quick ' + (data.total === 1 ? 'result' : 'results') + '</span>'
                + '<span>↑↓ Navigate · Enter Open · Esc Close</span>'
                + '</div>';
            gDrop.innerHTML = html;
            gDrop.hidden = false;
            activeIdx = -1;
        };

        const runGlobalSearch = async (raw) => {
            const q = raw.trim();
            if (!q) {
                if (ctrl) ctrl.abort();
                closeDrop();
                return;
            }
            if (ctrl) ctrl.abort();
            ctrl = new AbortController();
            gDrop.innerHTML = '<div class="ags-empty">Searching for <strong>' + esc(q) + '</strong>...</div>';
            gDrop.hidden = false;
            try {
                const res = await fetch(gEndpoint + '?q=' + encodeURIComponent(q), {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: ctrl.signal,
                });
                if (!res.ok) return;
                const data = await res.json();
                renderResults(data);
            } catch (e) {
                if (e.name !== 'AbortError') closeDrop();
            }
        };

        gInput.addEventListener('input', () => {
            clearTimeout(timer);
            const val = gInput.value;
            if (!val.trim()) { closeDrop(); return; }
            timer = setTimeout(() => runGlobalSearch(val), 180);
        });

        gInput.addEventListener('focus', () => {
            if (gInput.value.trim() && gDrop.innerHTML.trim()) {
                gDrop.hidden = false;
            } else if (gInput.value.trim()) {
                runGlobalSearch(gInput.value);
            }
        });

        gInput.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeDrop();
                gInput.blur();
                return;
            }
            if (gDrop.hidden) return;
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                setActive(activeIdx + 1);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                setActive(activeIdx - 1);
            } else if (e.key === 'Enter' && activeIdx >= 0) {
                const links = gDrop.querySelectorAll('.ags-item');
                if (links[activeIdx]) {
                    e.preventDefault();
                    window.location.href = links[activeIdx].href;
                }
            }
        });

        document.addEventListener('click', (e) => {
            if (!gForm.parentElement?.contains(e.target)) closeDrop();
        });

        document.addEventListener('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                gInput.focus();
                gInput.select();
            }
        });
    }

    // ------------------------------------------------------------------
    // 2. PAGE-LEVEL AUTOMATIC LIVE SEARCH FOR ALL ADMIN TABLES / LISTS
    // ------------------------------------------------------------------
    const mainEl = document.querySelector('main');
    if (!mainEl) return;

    const searchInputs = Array.from(mainEl.querySelectorAll('form[method="GET"] input[name="search"], form[method="get"] input[name="search"], form:not([method]) input[name="search"]'));
    searchInputs.forEach((input) => {
        const form = input.closest('form');
        if (!form || form.id === 'adminGlobalSearchForm' || form.dataset.noAutoSearch === '1' || input.dataset.autoSearchBound === '1') return;
        input.dataset.autoSearchBound = '1';

        let timer = null;
        let ctrl = null;
        let lastQuery = input.value;

        const findSwapTarget = (doc) => {
            const selectors = [
                '[data-live-search-target]',
                '.table-responsive',
                '.res-table-wrap',
                '.fm-table-wrap tbody',
                '.unit-grid',
                '.pay-table-wrap',
            ];
            for (const sel of selectors) {
                const cur = mainEl.querySelector(sel);
                const next = doc.querySelector('main ' + sel) || doc.querySelector(sel);
                if (cur && next && !cur.contains(input)) {
                    return { cur, next };
                }
            }
            return null;
        };

        const runPageSearch = async () => {
            const action = form.getAttribute('action') || window.location.pathname;
            const params = new URLSearchParams(new FormData(form));
            const url = action + (params.toString() ? '?' + params.toString() : '');
            if (ctrl) ctrl.abort();
            ctrl = new AbortController();
            try {
                const res = await fetch(url, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    signal: ctrl.signal,
                });
                if (!res.ok) return;
                const html = await res.text();
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const swap = findSwapTarget(doc);
                if (swap) {
                    swap.cur.innerHTML = swap.next.innerHTML;
                    // Also sync live count badges & pagination if present
                    mainEl.querySelectorAll('[data-live-region]').forEach((el) => {
                        const key = el.getAttribute('data-live-region');
                        if (!key || el.contains(input)) return;
                        const fresh = doc.querySelector('[data-live-region="' + key + '"]');
                        if (fresh) el.innerHTML = fresh.innerHTML;
                    });
                    const curPager = mainEl.querySelector('nav[aria-label*="Pagination"], .pagination');
                    const nextPager = doc.querySelector('main nav[aria-label*="Pagination"], main .pagination');
                    if (curPager && nextPager && curPager.parentElement && !curPager.parentElement.contains(input)) {
                        curPager.parentElement.innerHTML = nextPager.parentElement.innerHTML;
                    }
                    try { window.history.replaceState({}, '', url); } catch (e) { }
                } else {
                    form.submit();
                }
            } catch (e) {
                if (e.name !== 'AbortError') { /* ignore transient network error */ }
            }
        };

        const schedule = () => {
            if (input.value === lastQuery) return;
            lastQuery = input.value;
            clearTimeout(timer);
            timer = setTimeout(runPageSearch, 240);
        };

        input.addEventListener('input', schedule);
        input.addEventListener('search', schedule);
    });
})();
</script>
