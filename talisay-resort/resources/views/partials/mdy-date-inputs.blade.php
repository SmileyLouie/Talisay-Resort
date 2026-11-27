<style>
    input[type="date"].tbr-mdy-date {
        position: relative;
        color: transparent !important;
        -webkit-text-fill-color: transparent !important;
        min-width: 150px;
    }
    input[type="date"].tbr-mdy-date::-webkit-datetime-edit,
    input[type="date"].tbr-mdy-date::-webkit-datetime-edit-fields-wrapper,
    input[type="date"].tbr-mdy-date::-webkit-datetime-edit-text,
    input[type="date"].tbr-mdy-date::-webkit-datetime-edit-month-field,
    input[type="date"].tbr-mdy-date::-webkit-datetime-edit-day-field,
    input[type="date"].tbr-mdy-date::-webkit-datetime-edit-year-field {
        color: transparent !important;
        -webkit-text-fill-color: transparent !important;
    }
    input[type="date"].tbr-mdy-date::before {
        content: attr(data-mdy);
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: #0f172a;
        -webkit-text-fill-color: #0f172a;
        pointer-events: none;
        white-space: nowrap;
        font: inherit;
        font-weight: 600;
        letter-spacing: -0.01em;
    }
    input[type="date"].tbr-mdy-date:not([data-has-value="1"])::before,
    input[type="date"].tbr-mdy-date:disabled::before {
        color: #94a3b8;
        -webkit-text-fill-color: #94a3b8;
        font-weight: 500;
    }
    input[type="date"].tbr-mdy-date::-webkit-calendar-picker-indicator {
        cursor: pointer;
        position: relative;
        z-index: 2;
        opacity: 0.72;
    }
</style>
<script>
    (function () {
        if (window.__tbrMdyDatesInit) return;
        window.__tbrMdyDatesInit = true;
        var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

        function formatMdy(iso) {
            if (!iso || typeof iso !== 'string') return '';
            var m = iso.match(/^(\d{4})-(\d{2})-(\d{2})/);
            if (!m) return '';
            var mon = parseInt(m[2], 10);
            var day = parseInt(m[3], 10);
            var yr = m[1].slice(-2);
            if (mon < 1 || mon > 12 || day < 1 || day > 31) return '';
            return MONTHS[mon - 1] + '/' + day + '/' + yr;
        }

        function syncDateInput(el) {
            if (!el || el.tagName !== 'INPUT' || el.type !== 'date') return;
            el.classList.add('tbr-mdy-date');
            var formatted = formatMdy(el.value);
            if (formatted) {
                el.setAttribute('data-mdy', formatted);
                el.setAttribute('data-has-value', '1');
            } else {
                el.setAttribute('data-mdy', 'Mon/D/YY');
                el.removeAttribute('data-has-value');
            }
        }

        function enhanceAll(root) {
            var scope = root && root.querySelectorAll ? root : document;
            var list = scope.querySelectorAll('input[type="date"]');
            for (var i = 0; i < list.length; i++) syncDateInput(list[i]);
            if (root && root.tagName === 'INPUT' && root.type === 'date') syncDateInput(root);
        }

        var valDesc = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
        if (valDesc && valDesc.set && valDesc.get) {
            Object.defineProperty(HTMLInputElement.prototype, 'value', {
                configurable: true,
                enumerable: true,
                get: function () { return valDesc.get.call(this); },
                set: function (v) {
                    valDesc.set.call(this, v);
                    if (this.type === 'date') syncDateInput(this);
                }
            });
        }

        document.addEventListener('input', function (e) {
            if (e.target && e.target.type === 'date') syncDateInput(e.target);
        }, true);
        document.addEventListener('change', function (e) {
            if (e.target && e.target.type === 'date') syncDateInput(e.target);
        }, true);
        document.addEventListener('click', function (e) {
            var el = e.target;
            if (el && el.tagName === 'INPUT' && el.type === 'date' && !el.disabled && !el.readOnly) {
                if (typeof el.showPicker === 'function') {
                    try { el.showPicker(); } catch (_) {}
                }
            }
        }, true);

        function boot() {
            enhanceAll(document);
            if (typeof MutationObserver !== 'undefined' && document.body) {
                new MutationObserver(function (muts) {
                    for (var i = 0; i < muts.length; i++) {
                        var nodes = muts[i].addedNodes;
                        for (var j = 0; j < nodes.length; j++) {
                            if (nodes[j].nodeType === 1) enhanceAll(nodes[j]);
                        }
                    }
                }).observe(document.body, { childList: true, subtree: true });
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', boot);
        } else {
            boot();
        }
    })();
</script>
