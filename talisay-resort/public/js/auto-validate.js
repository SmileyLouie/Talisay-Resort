/*
 * Automatic form checks for every POST form on the website and the admin portal.
 * Shows a message under each field as people type, locks "confirm password" until the
 * password is filled, checks names, emails and phone numbers with the server, and stops
 * a submit on the first problem. Add data-auto-validate="off" to a form to leave it alone.
 */
(function () {
    'use strict';

    const cfg = window.AUTO_VALIDATE || {};
    const NAME_FIELDS = ['first_name', 'middle_name', 'last_name', 'full_name', 'guest_name', 'guest_first_name', 'guest_middle_name', 'guest_last_name'];
    const PHONE_FIELDS = ['phone', 'guest_phone', 'contact_number', 'contact_phone', 'mobile', 'mobile_number', 'gcash_number'];
    const CONFIRM_FIELDS = { password_confirmation: 'password', new_password_confirmation: 'new_password', confirm_password: 'password' };
    const DATE_PAIRS = [
        ['check_in', 'check_out', true], ['check_in_date', 'check_out_date', true],
        ['start_date', 'end_date', false], ['date_from', 'date_to', false],
    ];
    const SKIP_TYPES = ['hidden', 'submit', 'button', 'reset', 'image'];
    const LOCK_NOTE = 'Fill in your password first (at least 8 characters with letters and numbers).';

    const state = new WeakMap();
    const cache = new Map();
    let seq = 0;

    function info(field) {
        let s = state.get(field);
        if (!s) {
            s = { timer: null, msg: null };
            state.set(field, s);
        }
        return s;
    }

    function enabled(form) {
        return !!form && form.tagName === 'FORM'
            && (form.getAttribute('method') || 'get').toLowerCase() === 'post'
            && !form.closest('[data-auto-validate="off"]');
    }

    function visible(el) {
        return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
    }

    function checkable(field) {
        if (!field || !field.name || field.disabled || SKIP_TYPES.includes(field.type)) return false;
        if (!enabled(field.form) || field.closest('[data-auto-validate="off"]')) return false;
        if (field.readOnly) return false;
        return visible(field) || ((field.type === 'radio' || field.type === 'checkbox') && field.closest('label') && visible(field.closest('label')));
    }

    function fieldsOf(form) {
        const seen = new Set();
        return Array.from(form.elements).filter((field) => {
            if (!checkable(field)) return false;
            if (field.type === 'radio') {
                if (seen.has(field.name)) return false;
                seen.add(field.name);
            }
            return true;
        });
    }

    function labelOf(field) {
        let text = '';
        if (field.id) {
            const label = document.querySelector('label[for="' + CSS.escape(field.id) + '"]');
            if (label) text = label.textContent;
        }
        if (!text && field.closest('label')) text = field.closest('label').textContent;
        if (!text) text = field.getAttribute('aria-label') || '';
        if (!text && field.parentElement) {
            const label = field.parentElement.querySelector('label');
            if (label) text = label.textContent;
        }
        if (!text) text = field.placeholder || field.name.replace(/[_\[\]]+/g, ' ');
        text = text.replace(/\*/g, '').replace(/\(optional\)/ig, '').replace(/\s+/g, ' ').trim().replace(/:$/, '');
        if (!text) return 'this field';
        return /^[A-Z][a-z]/.test(text) ? text.charAt(0).toLowerCase() + text.slice(1) : text;
    }

    function prettyDate(value) {
        const date = new Date(String(value).length <= 10 ? value + 'T00:00' : value);
        return isNaN(date) ? value : date.toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' });
    }

    function confirmTarget(field) {
        const source = CONFIRM_FIELDS[field.name];
        return source && field.form ? field.form.elements.namedItem(source) : null;
    }

    function confirmFor(field) {
        if (!field.form || field.type !== 'password') return null;
        for (const [confirm, source] of Object.entries(CONFIRM_FIELDS)) {
            if (source === field.name) {
                const found = field.form.elements.namedItem(confirm);
                if (found) return found;
            }
        }
        return null;
    }

    function isNewPassword(field) {
        return field.type === 'password' && ['password', 'new_password'].includes(field.name)
            && field.getAttribute('autocomplete') !== 'current-password'
            && (!!confirmFor(field) || field.getAttribute('autocomplete') === 'new-password');
    }

    function nativeMessage(field) {
        const v = field.validity;
        const label = labelOf(field);
        const other = whoFor(field) === 'other';
        if (v.customError && field.validationMessage) return field.validationMessage;
        if (v.valueMissing) {
            if (field.type === 'checkbox') return 'Select this option to continue.';
            if (field.type === 'radio') return 'Choose one of the options.';
            if (field.type === 'file') return 'Attach ' + label + '.';
            if (field.type === 'email') return other ? 'Enter the email address.' : 'Enter your email address.';
            if (field.type === 'password') return 'Enter your password.';
            if (field.tagName === 'SELECT' || /date|time|month|week/.test(field.type)) return 'Choose ' + label + '.';
            if (/phone|mobile|contact/i.test(field.name || '') || /phone|mobile/i.test(label)) {
                return other ? 'Enter the mobile number.' : 'Enter your mobile number.';
            }
            return 'Enter ' + label + '.';
        }
        if (v.typeMismatch) {
            if (field.type === 'email') return 'Enter a valid email address.';
            if (field.type === 'url') return 'Enter a valid web address starting with https://.';
            return 'Enter a valid ' + label + '.';
        }
        if (v.badInput) {
            if (field.type === 'number') return 'Enter numbers only.';
            return 'Enter a complete ' + label + '.';
        }
        if (v.tooShort) return 'Use at least ' + field.minLength + ' characters.';
        if (v.tooLong) return 'Use ' + field.maxLength + ' characters or fewer.';
        if (v.rangeUnderflow) {
            return /date|time|month|week/.test(field.type) ? 'Choose a date on or after ' + prettyDate(field.min) + '.' : 'Enter ' + field.min + ' or more.';
        }
        if (v.rangeOverflow) {
            return /date|time|month|week/.test(field.type) ? 'Choose a date on or before ' + prettyDate(field.max) + '.' : 'Enter ' + field.max + ' or less.';
        }
        if (v.stepMismatch) {
            const step = Number(field.step || 1);
            return Number.isInteger(step) && step === 1 ? 'Enter a whole number.' : 'Use steps of ' + field.step + '.';
        }
        if (v.patternMismatch) return field.title || 'Check the format of ' + label + '.';
        return null;
    }

    function localMessage(field) {
        const value = typeof field.value === 'string' ? field.value : '';
        const textLike = field.tagName === 'TEXTAREA' || (field.tagName === 'INPUT' && !['checkbox', 'radio', 'file', 'range', 'color'].includes(field.type));

        if (field.required && textLike && field.type !== 'password' && value !== '' && value.trim() === '') {
            return 'Enter ' + labelOf(field) + '.';
        }

        const confirmSource = confirmTarget(field);
        if (confirmSource) {
            if (!confirmSource.value && value) return 'Fill in your password first.';
            if (confirmSource.value && !value) return 'Type the same password again.';
            if (value !== confirmSource.value) return 'The passwords do not match.';
            return null;
        }

        const native = nativeMessage(field);
        if (native) return native;

        if (field.type === 'email' && value.trim() && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value.trim())) {
            return 'Enter a valid email address.';
        }

        if (isNewPassword(field) && value) {
            if (value.length < 8) return 'Use at least 8 characters.';
            if (!/[A-Za-z]/.test(value) || !/\d/.test(value)) return 'Use both letters and numbers in your password.';
        }

        for (const [start, end, strict] of DATE_PAIRS) {
            if (field.name !== end || !value || !field.form) continue;
            const from = field.form.elements.namedItem(start);
            if (!from || !from.value) continue;
            if (strict ? value <= from.value : value < from.value) {
                return labelOf(field).replace(/^./, (c) => c.toUpperCase()) + ' must be ' + (strict ? 'after ' : 'on or after ') + labelOf(from) + '.';
            }
        }

        return null;
    }

    function serverField(field) {
        const name = field.name;
        const form = field.form;
        if (field.type === 'password' || !field.value.trim()) return null;
        if (field.value.trim() === String(field.defaultValue || '').trim()) return null;
        if (NAME_FIELDS.includes(name)) return name;
        if (name === 'name' && form && (form.querySelector('input[type="email"]') || form.querySelector('input[type="tel"]'))) return 'name';
        if (field.type === 'email' || name === 'email' || name === 'guest_email') return 'email';
        if (PHONE_FIELDS.includes(name) || field.type === 'tel') return 'phone';
        return null;
    }

    function whoFor(field) {
        const form = field.form;
        const marked = field.closest('[data-av-who]') || (form && form.closest('[data-av-who]'));
        if (marked) return marked.getAttribute('data-av-who') || 'self';
        if (/^guest_/.test(field.name)) return 'other';
        if (form && /manualBookingForm|exclusiveBookingForm|createUserForm/.test(form.id || '')
            && ['first_name', 'middle_name', 'last_name', 'email', 'phone'].includes(field.name)) {
            return 'other';
        }
        return cfg.who || 'self';
    }

    function serverCheck(field) {
        const kind = serverField(field);
        if (!kind || !cfg.checkUrl) return Promise.resolve(null);
        const who = whoFor(field);
        const value = field.value.trim();
        const key = kind + '|' + who + '|' + value;
        if (cache.has(key)) return Promise.resolve(cache.get(key));

        const body = new FormData();
        body.append('field', kind);
        body.append('value', value);
        body.append('signup', '0');
        body.append('required', field.required ? '1' : '0');
        body.append('who', who);

        return fetch(cfg.checkUrl, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': cfg.csrf || '', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body,
        })
            .then((response) => (response.ok ? response.json() : null))
            .then((data) => {
                const message = data && data.ok === false ? data.message || 'Check this field.' : null;
                if (data) cache.set(key, message);
                return message;
            })
            .catch(() => null);
    }

    function fieldShell(field) {
        if (field.type === 'radio' || field.type === 'checkbox') {
            const group = field.closest('fieldset, [role="radiogroup"]');
            if (group) return group;
            return field.closest('label') || field;
        }

        const parent = field.parentElement;
        if (parent && parent.classList.contains('av-field')) return parent;

        // In a multi-field flex/grid row, wrap each control so its message stays under it
        // instead of stacking under the whole row.
        if (parent && parent.tagName !== 'FORM' && parent.tagName !== 'LABEL') {
            const display = getComputedStyle(parent).display;
            const peers = parent.querySelectorAll('input:not([type="hidden"]):not([type="radio"]):not([type="checkbox"]), select, textarea');
            if (/flex|grid/.test(display) && peers.length > 1) {
                const shell = document.createElement('div');
                shell.className = 'av-field';
                parent.insertBefore(shell, field);
                shell.appendChild(field);
                return shell;
            }
        }

        return field;
    }

    function show(field, message, good) {
        const s = info(field);
        if (!message) {
            if (s.msg) {
                s.msg.remove();
                s.msg = null;
            }
            field.classList.remove('av-bad');
            field.removeAttribute('aria-invalid');
            field.classList.toggle('av-good', !!good);
            return;
        }
        if (!s.msg) {
            s.msg = document.createElement('div');
            s.msg.className = 'av-msg';
            s.msg.id = 'av-msg-' + (++seq);
            s.msg.setAttribute('role', 'alert');
            const shell = fieldShell(field);
            if (shell.classList && shell.classList.contains('av-field')) {
                shell.appendChild(s.msg);
            } else {
                let after = shell;
                while (after.nextElementSibling && after.nextElementSibling.classList.contains('av-msg')) {
                    after = after.nextElementSibling;
                }
                after.insertAdjacentElement('afterend', s.msg);
            }
            const described = (field.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
            described.push(s.msg.id);
            field.setAttribute('aria-describedby', described.join(' '));
        } else if (s.msg.parentElement && field.parentElement && s.msg.parentElement !== field.parentElement
            && !(field.parentElement.classList && field.parentElement.classList.contains('av-field') && s.msg.parentElement === field.parentElement)) {
            // Move a misplaced message under the field's shell.
            const shell = fieldShell(field);
            if (shell.classList && shell.classList.contains('av-field')) shell.appendChild(s.msg);
            else field.insertAdjacentElement('afterend', s.msg);
        }
        s.msg.textContent = message;
        field.classList.add('av-bad');
        field.classList.remove('av-good');
        field.setAttribute('aria-invalid', 'true');
    }

    function deservesGood(field) {
        return !!field.value && (isNewPassword(field) || !!confirmTarget(field) || ['email', 'tel'].includes(field.type) || NAME_FIELDS.includes(field.name) || field.name === 'name');
    }

    function check(field) {
        const local = localMessage(field);
        if (local) {
            show(field, local);
            return Promise.resolve(false);
        }
        if (!serverField(field)) {
            show(field, null, deservesGood(field));
            return Promise.resolve(true);
        }
        const value = field.value;
        field.classList.add('av-checking');
        return serverCheck(field).then((message) => {
            field.classList.remove('av-checking');
            if (field.value !== value) return true;
            show(field, message, !message);
            return !message;
        });
    }

    function syncLock(password) {
        const confirm = confirmFor(password);
        if (!confirm || confirm.disabled) return;
        const locked = password.value.length < 8;
        if (locked && !confirm.dataset.avLocked) {
            confirm.dataset.avLocked = '1';
            confirm.dataset.avPlaceholder = confirm.placeholder || '';
            confirm.readOnly = true;
            confirm.value = '';
            confirm.placeholder = 'Fill in your password first';
            confirm.classList.add('av-locked');
            confirm.classList.remove('av-good', 'av-bad');
            show(confirm, null);
        } else if (!locked && confirm.dataset.avLocked) {
            delete confirm.dataset.avLocked;
            confirm.readOnly = false;
            confirm.placeholder = confirm.dataset.avPlaceholder || '';
            confirm.classList.remove('av-locked');
            show(confirm, null);
        } else if (locked) {
            confirm.value = '';
        }
    }

    function prepare(root) {
        const forms = root.tagName === 'FORM' ? [root] : Array.from(root.querySelectorAll('form'));
        forms.forEach((form) => {
            if (!enabled(form)) return;
            form.noValidate = true;
            Array.from(form.elements).forEach((field) => {
                if (field.type === 'password' && confirmFor(field) && isNewPassword(field)) syncLock(field);
            });
        });
    }

    function schedule(field, wait) {
        const s = info(field);
        clearTimeout(s.timer);
        s.timer = setTimeout(() => check(field), wait);
    }

    document.addEventListener('input', (event) => {
        const field = event.target;
        if (!field.form || !enabled(field.form)) return;
        if (field.type === 'password' && isNewPassword(field)) {
            syncLock(field);
            const confirm = confirmFor(field);
            if (confirm && confirm.value) schedule(confirm, 300);
        }
        if (!checkable(field)) return;
        const pair = DATE_PAIRS.find(([start]) => start === field.name);
        if (pair && field.form.elements.namedItem(pair[1]) && field.form.elements.namedItem(pair[1]).value) {
            schedule(field.form.elements.namedItem(pair[1]), 300);
        }
        schedule(field, serverField(field) === 'email' ? 900 : 600);
    }, true);

    document.addEventListener('change', (event) => {
        const field = event.target;
        if (!checkable(field)) return;
        if (['checkbox', 'radio', 'file'].includes(field.type) || field.tagName === 'SELECT' || /date|time/.test(field.type)) {
            schedule(field, 0);
        }
    }, true);

    document.addEventListener('focusout', (event) => {
        const field = event.target;
        if (!checkable(field) || (!field.value && !info(field).msg)) return;
        schedule(field, 0);
    }, true);

    document.addEventListener('focusin', (event) => {
        const field = event.target;
        if (!field || !field.dataset || !field.dataset.avLocked) return;
        show(field, LOCK_NOTE);
        const password = confirmTarget(field);
        if (password) setTimeout(() => password.focus(), 0);
    }, true);

    function focusFirst(field) {
        field.scrollIntoView({ behavior: 'smooth', block: 'center' });
        setTimeout(() => field.focus({ preventScroll: true }), 250);
    }

    window.addEventListener('submit', (event) => {
        const form = event.target;
        if (!enabled(form)) return;
        if (form.dataset.avPassed) {
            delete form.dataset.avPassed;
            return;
        }

        let firstBad = null;
        const pending = [];
        fieldsOf(form).forEach((field) => {
            clearTimeout(info(field).timer);
            const local = localMessage(field);
            if (local) {
                show(field, local);
                firstBad = firstBad || field;
                return;
            }
            if (serverField(field)) {
                pending.push(field);
            } else {
                show(field, null, deservesGood(field));
            }
        });

        if (firstBad) {
            event.preventDefault();
            event.stopImmediatePropagation();
            focusFirst(firstBad);
            return;
        }
        if (!pending.length) return;

        event.preventDefault();
        event.stopImmediatePropagation();
        const submitter = event.submitter && event.submitter.form === form ? event.submitter : null;
        if (submitter) submitter.classList.add('av-wait');
        Promise.all(pending.map((field) => check(field).then((ok) => (ok ? null : field)))).then((results) => {
            if (submitter) submitter.classList.remove('av-wait');
            const bad = results.find(Boolean);
            if (bad) {
                focusFirst(bad);
                return;
            }
            form.dataset.avPassed = '1';
            if (typeof form.requestSubmit === 'function') {
                submitter ? form.requestSubmit(submitter) : form.requestSubmit();
            } else {
                form.submit();
            }
        });
    }, true);

    function start() {
        prepare(document);
        new MutationObserver((mutations) => {
            mutations.forEach((mutation) => {
                mutation.addedNodes.forEach((node) => {
                    if (node.nodeType === 1 && (node.tagName === 'FORM' || node.querySelector('form'))) prepare(node);
                });
            });
        }).observe(document.documentElement, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
