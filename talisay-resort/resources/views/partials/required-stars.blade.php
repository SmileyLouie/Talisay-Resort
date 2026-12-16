<style>
    .req-star { color: #dc2626; font-weight: 800; }
    .lp-field-label { display: inline; }
    .pay-lock-note { margin: 8px 0 0; color: #b45309; font-size: 12px; font-weight: 700; }
    button.is-locked {
        opacity: 0.45 !important;
        filter: blur(1px);
        cursor: not-allowed !important;
        pointer-events: none !important;
    }
</style>
<script>
function markRequiredStars(root) {
    const scope = root && root.querySelectorAll ? root : document;
    scope.querySelectorAll('input[required], select[required], textarea[required]').forEach((field) => {
        if (field.type === 'radio' || field.type === 'checkbox' || field.type === 'hidden' || field.disabled) return;
        if (field.closest('[data-no-required-stars]')) return;
        let label = field.id ? document.querySelector('label[for="' + CSS.escape(field.id) + '"]') : null;
        if (!label) label = field.closest('label');
        if (!label) {
            const wrap = field.parentElement;
            label = wrap ? wrap.querySelector('label') : null;
        }
        if (!label || label.querySelector('.req-star') || /\*/.test(label.textContent || '')) return;

        const mark = document.createElement('span');
        mark.className = 'req-star';
        mark.setAttribute('aria-hidden', 'true');
        mark.textContent = '*';

        // Prefer an existing title wrapper so grid/flex labels keep "*" on the same line.
        const title = label.querySelector(':scope > .lp-field-label, :scope > .lp-pay-option-copy > strong, :scope > span:not(.req-star):not(.hint)');
        if (title && !title.matches('small, input, select, textarea, button, a, i, .hint')) {
            title.appendChild(document.createTextNode(' '));
            title.appendChild(mark);
            return;
        }

        // Wrap leading text + star so CSS grid labels don't put "*" on its own row.
        const nodes = [];
        for (const node of Array.from(label.childNodes)) {
            if (node.nodeType === Node.ELEMENT_NODE && node.matches('input, select, textarea, small, button, .lp-pay-wallet-list, .lp-pay-online, .hint')) break;
            if (node.nodeType === Node.TEXT_NODE && node.textContent.trim() === '' && nodes.length === 0) continue;
            if (node.nodeType === Node.ELEMENT_NODE && node.matches('i.bi') && nodes.length === 0) {
                nodes.push(node);
                continue;
            }
            if (node.nodeType === Node.TEXT_NODE || (node.nodeType === Node.ELEMENT_NODE && !node.matches('input, select, textarea, small, button, .hint'))) {
                nodes.push(node);
                if (node.nodeType === Node.TEXT_NODE && node.textContent.trim() !== '') break;
                continue;
            }
            break;
        }

        if (nodes.length) {
            const wrap = document.createElement('span');
            wrap.className = 'lp-field-label';
            const first = nodes[0];
            label.insertBefore(wrap, first);
            nodes.forEach((node) => wrap.appendChild(node));
            wrap.appendChild(document.createTextNode(' '));
            wrap.appendChild(mark);
            return;
        }

        const firstControl = label.querySelector('input, select, textarea, small');
        if (firstControl) {
            const wrap = document.createElement('span');
            wrap.className = 'lp-field-label';
            wrap.appendChild(document.createTextNode('Required '));
            wrap.appendChild(mark);
            label.insertBefore(wrap, firstControl);
            return;
        }

        label.appendChild(document.createTextNode(' '));
        label.appendChild(mark);
    });
}
document.addEventListener('DOMContentLoaded', function () { markRequiredStars(document); });
document.addEventListener('change', function () { markRequiredStars(document); }, true);
</script>
