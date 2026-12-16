/*
 * Admin & Staff frontend helpers for Talisay Beach Resort revision.
 * Owned by Agent B (revision/admin-frontend).
 * Provides:
 *  - Centavo-safe currency formatting (authoritative backend financials consumer)
 *  - Separate Reservation Status & Payment Status label/badge helpers
 *  - Body-portal modal helper (prevents modals inside tables/cards from losing focus)
 *  - 13-digit GCash Transaction Reference Number inline validation
 *  - Percentage policy fee inline validation (0..100%)
 *  - Searchable dropdown enhancement for selects & checkbox/radio menus
 */
(function () {
    'use strict';

    const PHP_FMT = new Intl.NumberFormat('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });

    function esc(value) {
        return String(value ?? '').replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function formatPesos(amount) {
        const num = Number(amount || 0);
        const safe = Number.isFinite(num) ? num : 0;
        return '₱' + PHP_FMT.format(safe);
    }

    function formatCentavos(centavos) {
        if (centavos === null || centavos === undefined || centavos === '') return '—';
        const c = Number(centavos);
        if (!Number.isFinite(c)) return '—';
        return formatPesos(c / 100);
    }

    function reservationStatusMeta(raw) {
        const key = String(raw || 'pending').toLowerCase().trim();
        const normalized = key === 'paid' ? 'confirmed' : key;
        const map = {
            pending: { code: 'pending', label: 'Pending', tone: 'warn', css: 'res-status-pending' },
            confirmed: { code: 'confirmed', label: 'Confirmed', tone: 'good', css: 'res-status-paid' },
            waiting: { code: 'confirmed', label: 'Confirmed', tone: 'good', css: 'res-status-paid' },
            checked_in: { code: 'checked_in', label: 'Checked In', tone: 'info', css: 'res-status-checked_in' },
            check_in: { code: 'checked_in', label: 'Checked In', tone: 'info', css: 'res-status-checked_in' },
            checked_out: { code: 'completed', label: 'Completed', tone: 'neutral', css: 'res-status-checked_out' },
            check_out: { code: 'completed', label: 'Completed', tone: 'neutral', css: 'res-status-checked_out' },
            completed: { code: 'completed', label: 'Completed', tone: 'neutral', css: 'res-status-completed' },
            cancelled: { code: 'cancelled', label: 'Cancelled', tone: 'bad', css: 'res-status-cancelled' },
            no_show: { code: 'no_show', label: 'No-Show', tone: 'bad', css: 'res-status-no_show' },
        };
        return map[normalized] || { code: normalized, label: normalized.replace(/_/g, ' '), tone: 'neutral', css: 'res-status-pending' };
    }

    function paymentStatusMeta(raw) {
        const key = String(raw || 'unpaid').toLowerCase().trim();
        const map = {
            unpaid: { code: 'unpaid', label: 'Unpaid', bg: '#f1f5f9', color: '#475569', border: '#cbd5e1' },
            pending_verification: { code: 'pending_verification', label: 'Pending Verification', bg: '#fef3c7', color: '#b45309', border: '#fde68a' },
            partially_paid: { code: 'partially_paid', label: 'Partially Paid', bg: '#e0f2fe', color: '#0369a1', border: '#bae6fd' },
            fully_paid: { code: 'fully_paid', label: 'Fully Paid', bg: '#dcfce7', color: '#15803d', border: '#bbf7d0' },
            overpaid: { code: 'overpaid', label: 'Overpaid', bg: '#f3e8ff', color: '#7e22ce', border: '#d8b4fe' },
        };
        return map[key] || map.unpaid;
    }

    /**
     * Moves a Bootstrap modal directly under document.body so no table cell,
     * .table-responsive container, or card stacking context can trap focus or
     * place .modal-backdrop above modal inputs.
     */
    function portalModalToBody(modalEl) {
        if (!modalEl || modalEl.parentElement === document.body) return modalEl;
        document.body.appendChild(modalEl);
        return modalEl;
    }

    /**
     * Safely opens a Bootstrap modal teleported to <body> and focuses the first
     * requested input once the modal transition finishes.
     */
    function openModalSafely(modalEl, focusSelector) {
        if (!modalEl || !window.bootstrap) return null;
        portalModalToBody(modalEl);

        // Remove any orphaned backdrops when no modal is currently visible.
        if (!document.querySelector('.modal.show')) {
            document.querySelectorAll('.modal-backdrop').forEach(function (b) { b.remove(); });
            document.body.classList.remove('modal-open');
            document.body.style.removeProperty('padding-right');
            document.body.style.removeProperty('overflow');
        }

        const inst = bootstrap.Modal.getOrCreateInstance(modalEl, {
            backdrop: true,
            keyboard: true,
            focus: true,
        });

        if (focusSelector) {
            modalEl.addEventListener('shown.bs.modal', function onShown() {
                const target = modalEl.querySelector(focusSelector);
                if (target && !target.disabled) {
                    target.readOnly = false;
                    target.focus();
                    if (typeof target.setSelectionRange === 'function' && typeof target.value === 'string') {
                        const len = target.value.length;
                        try { target.setSelectionRange(len, len); } catch (_) {}
                    }
                }
            }, { once: true });
        }

        inst.show();
        return inst;
    }

    /**
     * Inline validation helper that shows an error right below the input and
     * removes it immediately once corrected.
     */
    function setFieldError(input, message) {
        if (!input) return;
        const container = input.parentElement;
        let errEl = container ? container.querySelector('.tbr-inline-err[data-for="' + (input.id || input.name || '') + '"]') : null;
        if (!message) {
            input.setCustomValidity('');
            input.classList.remove('is-invalid', 'av-bad');
            input.removeAttribute('aria-invalid');
            if (errEl) errEl.remove();
            return;
        }
        input.setCustomValidity(message);
        input.classList.add('is-invalid');
        input.setAttribute('aria-invalid', 'true');
        if (!errEl && container) {
            errEl = document.createElement('div');
            errEl.className = 'tbr-inline-err';
            errEl.setAttribute('role', 'alert');
            errEl.dataset.for = input.id || input.name || '';
            input.insertAdjacentElement('afterend', errEl);
        }
        if (errEl) errEl.textContent = message;
    }

    /**
     * Binds 13-digit ASCII Transaction Reference Number validation for GCash
     * (preserving leading zeroes as string; does not apply to unrelated methods).
     */
    function bindGcashReferenceValidation(opts) {
        const input = typeof opts.input === 'string' ? document.querySelector(opts.input) : opts.input;
        const methodEl = typeof opts.methodSelect === 'string' ? document.querySelector(opts.methodSelect) : opts.methodSelect;
        const helperEl = typeof opts.helper === 'string' ? document.querySelector(opts.helper) : opts.helper;
        const labelEl = typeof opts.label === 'string' ? document.querySelector(opts.label) : opts.label;
        const requiredWhenGcash = Boolean(opts.requiredWhenGcash);
        if (!input) return;

        const isGcashMethod = function () {
            if (!methodEl) return Boolean(opts.forceGcash);
            const val = String(methodEl.value || '').toLowerCase();
            return val === 'gcash' || val === 'gcash_manual' || val.includes('gcash');
        };

        const validate = function (fromSubmit) {
            const gcash = isGcashMethod();
            if (gcash) {
                input.setAttribute('inputmode', 'numeric');
                input.setAttribute('autocomplete', 'off');
                input.setAttribute('maxlength', '13');
                if (labelEl) labelEl.textContent = 'Transaction Reference Number';
                if (helperEl) {
                    helperEl.textContent = 'Enter the 13-digit reference number shown on your payment receipt.';
                    helperEl.hidden = false;
                }
            } else {
                input.removeAttribute('inputmode');
                input.setAttribute('maxlength', '120');
                if (labelEl && opts.defaultLabel) labelEl.textContent = opts.defaultLabel;
                if (helperEl) {
                    if (opts.defaultHelper) {
                        helperEl.textContent = opts.defaultHelper;
                        helperEl.hidden = false;
                    } else {
                        helperEl.hidden = true;
                    }
                }
            }

            const raw = String(input.value || '').trim();
            if (!gcash) {
                setFieldError(input, '');
                return true;
            }
            if (!raw) {
                if (requiredWhenGcash && fromSubmit) {
                    setFieldError(input, 'Please enter exactly 13 digits.');
                    return false;
                }
                setFieldError(input, '');
                return !requiredWhenGcash;
            }
            if (!/^[0-9]{13}$/.test(raw)) {
                setFieldError(input, 'Please enter exactly 13 digits.');
                return false;
            }
            setFieldError(input, '');
            return true;
        };

        input.addEventListener('input', function () { validate(false); });
        input.addEventListener('blur', function () { validate(false); });
        if (methodEl) {
            methodEl.addEventListener('change', function () { validate(false); });
        }
        if (input.form) {
            input.form.addEventListener('submit', function (event) {
                if (!validate(true)) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    input.focus();
                }
            }, true);
        }
        validate(false);
        return { validate: validate };
    }

    /**
     * Binds live inline percentage validation (0..100%) on fee inputs.
     * Accepts 0, rejects negative and >100, and clears error immediately on fix.
     */
    function bindPercentValidation(input, minVal, maxVal) {
        if (!input) return;
        const min = typeof minVal === 'number' ? minVal : 0;
        const max = typeof maxVal === 'number' ? maxVal : 100;

        const check = function () {
            const raw = String(input.value ?? '').trim();
            if (raw === '') {
                setFieldError(input, input.required ? 'Enter a percentage between ' + min + '% and ' + max + '%.' : '');
                return !input.required;
            }
            const num = Number(raw);
            if (!Number.isFinite(num)) {
                setFieldError(input, 'Enter a valid percentage number.');
                return false;
            }
            if (num < min) {
                setFieldError(input, 'Percentage cannot be negative (minimum ' + min + '%).');
                return false;
            }
            if (num > max) {
                setFieldError(input, 'Percentage cannot exceed ' + max + '%.');
                return false;
            }
            setFieldError(input, '');
            return true;
        };

        input.addEventListener('input', check);
        input.addEventListener('change', check);
        if (input.form) {
            input.form.addEventListener('submit', function (event) {
                if (!check()) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    input.focus();
                }
            }, true);
        }
        return { check: check };
    }

    /**
     * Enhances a native <select> with a clean, design-consistent searchable
     * input dropdown that preserves the selected value while searching and
     * shows a clear empty-state message when nothing matches.
     */
    function enhanceSearchableSelect(selectEl, options) {
        if (!selectEl || selectEl.dataset.tbrSearchable === '1') return null;
        selectEl.dataset.tbrSearchable = '1';

        const cfg = Object.assign({
            placeholder: 'Search options...',
            emptyText: 'No matching options found.',
        }, options || {});

        const wrap = document.createElement('div');
        wrap.className = 'tbr-ss-wrap';

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'tbr-ss-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');

        const triggerText = document.createElement('span');
        triggerText.className = 'tbr-ss-trigger-text';
        const caret = document.createElement('i');
        caret.className = 'bi bi-chevron-down tbr-ss-caret';
        trigger.appendChild(triggerText);
        trigger.appendChild(caret);

        const panel = document.createElement('div');
        panel.className = 'tbr-ss-panel';
        panel.hidden = true;

        const searchWrap = document.createElement('div');
        searchWrap.className = 'tbr-ss-search-wrap';
        const searchIcon = document.createElement('i');
        searchIcon.className = 'bi bi-search';
        const searchInput = document.createElement('input');
        searchInput.type = 'search';
        searchInput.className = 'tbr-ss-search';
        searchInput.placeholder = cfg.placeholder;
        searchInput.setAttribute('autocomplete', 'off');
        searchInput.setAttribute('data-no-validate', '1');
        searchWrap.appendChild(searchIcon);
        searchWrap.appendChild(searchInput);

        const list = document.createElement('div');
        list.className = 'tbr-ss-list';
        list.setAttribute('role', 'listbox');

        panel.appendChild(searchWrap);
        panel.appendChild(list);

        selectEl.parentNode.insertBefore(wrap, selectEl);
        wrap.appendChild(selectEl);
        wrap.appendChild(trigger);
        wrap.appendChild(panel);
        selectEl.classList.add('tbr-ss-native-hidden');

        const syncTrigger = function () {
            const opt = selectEl.selectedOptions && selectEl.selectedOptions[0];
            const label = opt ? opt.textContent.trim() : cfg.placeholder;
            triggerText.textContent = label;
            triggerText.classList.toggle('is-placeholder', !selectEl.value);
            trigger.disabled = Boolean(selectEl.disabled);
        };

        const renderList = function () {
            const q = searchInput.value.trim().toLowerCase();
            const currentVal = String(selectEl.value ?? '');
            list.innerHTML = '';
            let shown = 0;

            Array.from(selectEl.options).forEach(function (opt) {
                const text = opt.textContent.trim();
                if (q && !text.toLowerCase().includes(q) && !String(opt.value).toLowerCase().includes(q)) {
                    return;
                }
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'tbr-ss-option' + (String(opt.value) === currentVal ? ' is-selected' : '');
                btn.disabled = Boolean(opt.disabled);
                btn.setAttribute('role', 'option');
                btn.setAttribute('aria-selected', String(opt.value) === currentVal ? 'true' : 'false');
                btn.innerHTML = '<span>' + esc(text) + '</span>'
                    + (String(opt.value) === currentVal ? '<i class="bi bi-check2 tbr-ss-check"></i>' : '');
                btn.addEventListener('click', function () {
                    selectEl.value = opt.value;
                    selectEl.dispatchEvent(new Event('change', { bubbles: true }));
                    syncTrigger();
                    close();
                });
                list.appendChild(btn);
                shown++;
            });

            if (shown === 0) {
                const empty = document.createElement('div');
                empty.className = 'tbr-ss-empty';
                empty.textContent = q ? ('No matches for "' + searchInput.value.trim() + '".') : cfg.emptyText;
                list.appendChild(empty);
            }
        };

        const open = function () {
            if (selectEl.disabled) return;
            document.querySelectorAll('.tbr-ss-wrap.is-open').forEach(function (other) {
                if (other !== wrap) {
                    other.classList.remove('is-open');
                    const p = other.querySelector('.tbr-ss-panel');
                    const t = other.querySelector('.tbr-ss-trigger');
                    if (p) p.hidden = true;
                    if (t) t.setAttribute('aria-expanded', 'false');
                }
            });
            panel.hidden = false;
            wrap.classList.add('is-open');
            trigger.setAttribute('aria-expanded', 'true');
            renderList();
            setTimeout(function () { searchInput.focus(); }, 10);
        };

        const close = function () {
            panel.hidden = true;
            wrap.classList.remove('is-open');
            trigger.setAttribute('aria-expanded', 'false');
        };

        trigger.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            if (panel.hidden) open();
            else close();
        });

        searchInput.addEventListener('input', renderList);
        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                e.stopPropagation();
                close();
                trigger.focus();
            }
        });

        document.addEventListener('click', function (e) {
            if (!wrap.contains(e.target)) close();
        });

        selectEl.addEventListener('change', syncTrigger);
        const mo = new MutationObserver(function () { syncTrigger(); });
        mo.observe(selectEl, { attributes: true, attributeFilter: ['disabled'], childList: true });
        syncTrigger();

        return { sync: syncTrigger, open: open, close: close };
    }

    /**
     * Adds an inline search bar to any checkbox/radio dropdown menu container
     * (e.g. Booking Editor Room/Cottage/Activity menus or Manual Booking pickers),
     * preserving all checked selections while filtering and showing an empty state.
     */
    function bindMenuSearch(menuEl, itemSelector, placeholder) {
        if (!menuEl || menuEl.dataset.tbrMenuSearch === '1') return;
        menuEl.dataset.tbrMenuSearch = '1';

        const box = document.createElement('div');
        box.className = 'tbr-menu-search-box';
        const icon = document.createElement('i');
        icon.className = 'bi bi-search';
        const inp = document.createElement('input');
        inp.type = 'search';
        inp.className = 'tbr-menu-search-input';
        inp.placeholder = placeholder || 'Search...';
        inp.setAttribute('autocomplete', 'off');
        inp.setAttribute('data-no-validate', '1');
        inp.addEventListener('click', function (e) { e.stopPropagation(); });
        inp.addEventListener('keydown', function (e) { e.stopPropagation(); });
        box.appendChild(icon);
        box.appendChild(inp);

        const emptyEl = document.createElement('div');
        emptyEl.className = 'tbr-ss-empty';
        emptyEl.hidden = true;

        menuEl.insertBefore(box, menuEl.firstChild);
        menuEl.appendChild(emptyEl);

        const filter = function () {
            const q = inp.value.trim().toLowerCase();
            const items = Array.from(menuEl.querySelectorAll(itemSelector));
            let visible = 0;
            items.forEach(function (item) {
                const text = (item.textContent || '').toLowerCase() + ' ' + String(item.dataset.name || item.dataset.actTitle || '').toLowerCase();
                const match = !q || text.includes(q);
                item.style.display = match ? '' : 'none';
                if (match) visible++;
            });
            emptyEl.hidden = visible > 0 || items.length === 0;
            if (!emptyEl.hidden) {
                emptyEl.textContent = 'No matches found for "' + inp.value.trim() + '".';
            }
        };

        inp.addEventListener('input', filter);
        inp.addEventListener('search', filter);
    }

    /**
     * Parses a user-entered peso amount string into exact integer centavos
     * without IEEE-754 float drift. Returns:
     *  - null when the input is blank
     *  - NaN when malformed, negative, zero, or has >2 decimal places
     *  - positive integer centavos otherwise
     */
    function parsePesosToCentavos(raw) {
        const s = String(raw ?? '').trim().replace(/,/g, '');
        if (s === '') return null;
        if (!/^\d+(?:\.\d{1,2})?$/.test(s)) return NaN;
        const parts = s.split('.');
        const pesos = parseInt(parts[0], 10);
        const cents = parseInt((parts[1] || '').padEnd(2, '0'), 10);
        const total = (pesos * 100) + cents;
        return total > 0 ? total : NaN;
    }

    /**
     * Authoritative client-side mirror of DiscountClaimPricing::basis() validation.
     * Single-occupancy fully qualifying bookings require no manual eligible charge or basis note;
     * mixed-occupancy bookings require a verified eligible charge and basis note.
     */
    function validateDiscountClaimApproval(params) {
        const guestsCount = Math.max(1, parseInt(params.guestsCount || 1, 10) || 1);
        const isMixed = params.isMixed !== undefined ? Boolean(params.isMixed) : (guestsCount > 1);
        const maxCentavos = Math.max(0, parseInt(params.maxQualifyingCentavos || 0, 10) || 0);
        const guestAssigned = params.guestAssigned !== false;
        const rawAmount = String(params.qualifyingPesosRaw ?? '').trim();
        const note = String(params.noteRaw ?? '').trim();

        const fieldErrors = {};

        if (!guestAssigned) {
            fieldErrors.form = 'Assign this claim to a guest on this reservation first.';
        } else if (maxCentavos <= 0) {
            fieldErrors.form = 'This discount does not apply to this reservation\'s charges.';
        }

        let qualifyingCentavos = null;

        if (isMixed) {
            if (rawAmount === '') {
                fieldErrors.amount = 'Enter the eligible charge amount for this mixed-occupancy stay.';
            } else {
                const parsed = parsePesosToCentavos(rawAmount);
                if (!Number.isInteger(parsed) || parsed <= 0) {
                    fieldErrors.amount = 'Enter a valid amount greater than ₱0.00 (up to 2 decimal places).';
                } else if (maxCentavos > 0 && parsed > maxCentavos) {
                    fieldErrors.amount = 'Eligible charge cannot exceed ' + formatCentavos(maxCentavos) + '.';
                } else {
                    qualifyingCentavos = parsed;
                }
            }

            if (note === '') {
                fieldErrors.note = 'Enter the calculation basis for the eligible charge.';
            } else if (note.length > 300) {
                fieldErrors.note = 'Calculation basis note must be 300 characters or fewer.';
            }
        }

        const valid = !fieldErrors.form && !fieldErrors.amount && !fieldErrors.note;
        return {
            valid: valid,
            qualifyingCentavos: qualifyingCentavos,
            note: note,
            fieldErrors: fieldErrors,
        };
    }

    function renderDiscountClaimPreviewHtml(preview, fallbackLabel) {
        if (!preview || typeof preview !== 'object') {
            return '<div style="font-size:11.5px;color:#64748b;">Preview unavailable.</div>';
        }
        if (preview.blocked_reason) {
            return '<div style="font-size:11.5px;color:#b45309;font-weight:600;">' + esc(preview.blocked_reason) + '</div>';
        }
        if (preview.needs_qualifying_amount) {
            return ''
                + '<div style="display:flex;justify-content:space-between;font-size:11.5px;color:#334155;"><span>Accommodation price</span><strong>' + esc(formatCentavos(preview.accommodation_price_centavos)) + '</strong></div>'
                + '<div style="display:flex;justify-content:space-between;font-size:11.5px;color:#334155;"><span>Total paid</span><strong style="color:#047857;">' + esc(formatCentavos(preview.total_paid_centavos)) + '</strong></div>'
                + '<div style="font-size:11.5px;color:#64748b;margin-top:2px;">Enter the eligible charge above to preview the discount, VAT exemption, and updated total.</div>';
        }

        const vatExC = Number(preview.vat_exemption_centavos || 0);
        const statC = Number(preview.statutory_discount_centavos || 0);
        const promoC = Number(preview.promotion_discount_centavos || 0);
        const savingsC = Number(preview.total_savings_centavos || 0);
        const updatedTotalC = Number(preview.updated_booking_total_centavos || 0);
        const paidC = Number(preview.total_paid_centavos || 0);
        const remC = Number(preview.remaining_balance_centavos || 0);
        const overC = Number(preview.overpayment_centavos || 0);
        const dLabel = esc(preview.discount_label || fallbackLabel || 'Discount');

        let html = ''
            + '<div style="display:flex;justify-content:space-between;font-size:11.5px;color:#334155;"><span>Accommodation price</span><strong style="color:#0f172a;">' + esc(formatCentavos(preview.accommodation_price_centavos)) + '</strong></div>';
        if (Number(preview.additional_charges_centavos || 0) > 0) {
            html += '<div style="display:flex;justify-content:space-between;font-size:11.5px;color:#334155;"><span>Additional services</span><strong style="color:#0f172a;">' + esc(formatCentavos(preview.additional_charges_centavos)) + '</strong></div>';
        }
        html += '<div style="display:flex;justify-content:space-between;font-size:11.5px;color:' + (vatExC > 0 ? '#047857' : '#64748b') + ';"><span>VAT exemption' + (preview.is_vat_waived ? ' (VAT waived)' : '') + '</span><strong>' + (vatExC > 0 ? '−' + esc(formatCentavos(vatExC)) : '₱0.00') + '</strong></div>';
        html += '<div style="display:flex;justify-content:space-between;font-size:11.5px;color:' + (statC > 0 ? '#047857' : '#64748b') + ';"><span>' + dLabel + '</span><strong>' + (statC > 0 ? '−' + esc(formatCentavos(statC)) : '₱0.00') + '</strong></div>';
        if (promoC > 0) {
            html += '<div style="display:flex;justify-content:space-between;font-size:11.5px;color:#047857;"><span>Applied promotion</span><strong>−' + esc(formatCentavos(promoC)) + '</strong></div>';
        }
        html += '<div style="display:flex;justify-content:space-between;font-size:11.5px;font-weight:700;color:#047857;padding-top:3px;border-top:1px dashed rgba(148,163,184,0.4);"><span>Total savings</span><strong>' + (savingsC > 0 ? '−' + esc(formatCentavos(savingsC)) : '₱0.00') + '</strong></div>';
        html += '<div style="display:flex;justify-content:space-between;font-size:12px;font-weight:700;color:#0f172a;padding-top:3px;border-top:1px solid rgba(148,163,184,0.35);"><span>Updated booking total</span><strong>' + esc(formatCentavos(updatedTotalC)) + '</strong></div>';
        html += '<div style="display:flex;justify-content:space-between;font-size:11.5px;color:#047857;"><span>Total paid</span><strong>' + esc(formatCentavos(paidC)) + '</strong></div>';
        if (overC > 0) {
            html += '<div style="display:flex;justify-content:space-between;font-size:12px;font-weight:800;color:#7e22ce;"><span>Overpayment</span><strong>' + esc(formatCentavos(overC)) + '</strong></div>';
        } else {
            html += '<div style="display:flex;justify-content:space-between;font-size:12px;font-weight:800;color:' + (remC > 0 ? '#c2410c' : '#047857') + ';"><span>Remaining balance</span><strong>' + esc(formatCentavos(remC)) + '</strong></div>';
        }
        if (preview.policy_note) {
            html += '<div style="margin-top:4px;font-size:11px;color:#9a3412;background:#fff7ed;border:1px solid #fed7aa;border-radius:6px;padding:4px 7px;">' + esc(preview.policy_note) + '</div>';
        }
        return html;
    }

    /**
     * Binds immediate validation, exact centavo syncing, and live authoritative
     * backend preview updates on a discount claim approval form.
     */
    function bindDiscountClaimApprovalForm(formEl) {
        if (!formEl || formEl.dataset.tbrClaimBound === '1') return null;
        formEl.dataset.tbrClaimBound = '1';

        const amountInput = formEl.querySelector('.js-claim-amount-pesos');
        const hiddenCents = formEl.querySelector('input[name="qualifying_amount_centavos"]');
        const noteInput = formEl.querySelector('input[name="note"], textarea[name="note"]');
        const formErrEl = formEl.querySelector('.js-claim-form-error');
        const previewBox = formEl.querySelector('.js-claim-preview-box');
        const submitBtn = formEl.querySelector('button[type="submit"]');
        const previewUrl = formEl.dataset.previewUrl || '';
        const discountLabel = formEl.dataset.discountLabel || 'Discount';
        let previewTimer = null;
        let previewSeq = 0;

        const readParams = function () {
            const guests = parseInt(formEl.dataset.guestsCount || '1', 10) || 1;
            return {
                guestsCount: guests,
                isMixed: formEl.dataset.isMixed !== undefined ? formEl.dataset.isMixed === '1' : guests > 1,
                maxQualifyingCentavos: parseInt(formEl.dataset.maxQualifyingCentavos || '0', 10) || 0,
                guestAssigned: formEl.dataset.guestAssigned !== '0',
                qualifyingPesosRaw: amountInput ? amountInput.value : '',
                noteRaw: noteInput ? noteInput.value : '',
            };
        };

        const syncHidden = function (cents) {
            if (!hiddenCents) return;
            if (cents === null || cents === undefined) {
                hiddenCents.value = '';
                hiddenCents.disabled = true;
            } else {
                hiddenCents.disabled = false;
                hiddenCents.value = String(cents);
            }
        };

        const requestAuthoritativePreview = function (centavos) {
            if (!previewBox || !previewUrl || typeof window.fetch !== 'function') return;
            const seq = ++previewSeq;
            const url = centavos !== null && centavos !== undefined
                ? (previewUrl + '?qualifying_amount_centavos=' + encodeURIComponent(String(centavos)))
                : previewUrl;
            window.fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            })
                .then(function (resp) {
                    return resp.json().then(function (data) { return { ok: resp.ok, data: data }; });
                })
                .then(function (result) {
                    if (seq !== previewSeq) return;
                    if (result.ok && result.data && result.data.preview) {
                        previewBox.innerHTML = renderDiscountClaimPreviewHtml(result.data.preview, discountLabel);
                    } else if (result.data && result.data.message && formErrEl) {
                        formErrEl.textContent = result.data.message;
                        formErrEl.hidden = false;
                    }
                })
                .catch(function () {
                    // Keep last rendered server preview on transient network errors.
                });
        };

        const schedulePreview = function (centavos) {
            if (!previewBox || !previewUrl) return;
            if (previewTimer) window.clearTimeout(previewTimer);
            previewTimer = window.setTimeout(function () {
                requestAuthoritativePreview(centavos);
            }, 180);
        };

        const validate = function (showAll) {
            const params = readParams();
            const res = validateDiscountClaimApproval(params);
            if (amountInput) {
                setFieldError(amountInput, (showAll || amountInput.value.trim() !== '') ? (res.fieldErrors.amount || '') : '');
            }
            if (noteInput) {
                setFieldError(noteInput, (showAll || noteInput.value.trim() !== '') ? (res.fieldErrors.note || '') : '');
            }
            if (formErrEl) {
                if (res.fieldErrors.form && (showAll || !params.guestAssigned || params.maxQualifyingCentavos <= 0)) {
                    formErrEl.textContent = res.fieldErrors.form;
                    formErrEl.hidden = false;
                } else {
                    formErrEl.textContent = '';
                    formErrEl.hidden = true;
                }
            }
            syncHidden(!res.fieldErrors.amount ? res.qualifyingCentavos : null);
            return res;
        };

        if (amountInput) {
            amountInput.addEventListener('input', function () {
                const res = validate(false);
                if (!res.fieldErrors.amount && res.qualifyingCentavos !== null) {
                    schedulePreview(res.qualifyingCentavos);
                } else if (amountInput.value.trim() === '') {
                    schedulePreview(null);
                }
            });
            amountInput.addEventListener('blur', function () { validate(true); });
        }
        if (noteInput) {
            noteInput.addEventListener('input', function () { validate(false); });
            noteInput.addEventListener('blur', function () { validate(false); });
        }

        formEl.addEventListener('submit', function (event) {
            const res = validate(true);
            if (!res.valid) {
                event.preventDefault();
                event.stopImmediatePropagation();
                if (res.fieldErrors.amount && amountInput) amountInput.focus();
                else if (res.fieldErrors.note && noteInput) noteInput.focus();
                return;
            }
            if (formEl.dataset.tbrSubmitting === '1') {
                event.preventDefault();
                return;
            }
            const confirmMsg = formEl.dataset.confirmMessage;
            if (confirmMsg && !window.confirm(confirmMsg)) {
                event.preventDefault();
                return;
            }
            formEl.dataset.tbrSubmitting = '1';
            if (submitBtn) {
                submitBtn.disabled = true;
            }
        }, true);

        validate(false);
        return { validate: validate, refreshPreview: requestAuthoritativePreview };
    }

    /**
     * Reveals the decline reason form only when Decline Discount is selected,
     * validates immediately, and clears errors once corrected.
     */
    function bindDiscountClaimDeclineWidget(cardEl) {
        if (!cardEl || cardEl.dataset.tbrDeclineBound === '1') return null;
        cardEl.dataset.tbrDeclineBound = '1';

        const declineForm = cardEl.querySelector('form[data-tbr-claim-decline="1"]');
        const openBtns = cardEl.querySelectorAll('.js-claim-decline-open');
        const cancelBtn = declineForm ? declineForm.querySelector('.js-claim-decline-cancel') : null;
        const reasonInput = declineForm ? declineForm.querySelector('.js-claim-decline-reason') : null;
        const errEl = declineForm ? declineForm.querySelector('.js-claim-decline-error') : null;
        const submitBtn = declineForm ? declineForm.querySelector('button[type="submit"]') : null;

        if (!declineForm) return null;

        const validateReason = function (showEmpty) {
            const val = reasonInput ? reasonInput.value.trim() : '';
            let msg = '';
            if (val === '') {
                if (showEmpty) msg = 'Please enter a reason for declining this discount.';
            } else if (val.length < 3) {
                msg = 'Decline reason must be at least 3 characters.';
            } else if (val.length > 300) {
                msg = 'Decline reason must be 300 characters or fewer.';
            }
            if (reasonInput) setFieldError(reasonInput, msg);
            if (errEl) {
                errEl.textContent = msg;
                errEl.hidden = !msg;
            }
            return msg === '' && val.length >= 3;
        };

        const openDrawer = function () {
            declineForm.hidden = false;
            declineForm.style.display = 'flex';
            if (reasonInput) {
                reasonInput.focus();
            }
        };

        const closeDrawer = function () {
            declineForm.hidden = true;
            declineForm.style.display = 'none';
            if (reasonInput) {
                reasonInput.value = '';
                setFieldError(reasonInput, '');
            }
            if (errEl) {
                errEl.textContent = '';
                errEl.hidden = true;
            }
        };

        openBtns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (declineForm.hidden) openDrawer();
                else closeDrawer();
            });
        });

        if (cancelBtn) {
            cancelBtn.addEventListener('click', closeDrawer);
        }

        if (reasonInput) {
            reasonInput.addEventListener('input', function () { validateReason(false); });
            reasonInput.addEventListener('blur', function () { validateReason(false); });
        }

        declineForm.addEventListener('submit', function (event) {
            if (!validateReason(true)) {
                event.preventDefault();
                event.stopImmediatePropagation();
                if (reasonInput) reasonInput.focus();
                return;
            }
            if (declineForm.dataset.tbrSubmitting === '1') {
                event.preventDefault();
                return;
            }
            declineForm.dataset.tbrSubmitting = '1';
            if (submitBtn) submitBtn.disabled = true;
        }, true);

        return { open: openDrawer, close: closeDrawer, validate: validateReason };
    }

    window.AdminRev = {
        esc: esc,
        formatPesos: formatPesos,
        formatCentavos: formatCentavos,
        parsePesosToCentavos: parsePesosToCentavos,
        reservationStatusMeta: reservationStatusMeta,
        paymentStatusMeta: paymentStatusMeta,
        portalModalToBody: portalModalToBody,
        openModalSafely: openModalSafely,
        setFieldError: setFieldError,
        bindGcashReferenceValidation: bindGcashReferenceValidation,
        bindPercentValidation: bindPercentValidation,
        validateDiscountClaimApproval: validateDiscountClaimApproval,
        renderDiscountClaimPreviewHtml: renderDiscountClaimPreviewHtml,
        bindDiscountClaimApprovalForm: bindDiscountClaimApprovalForm,
        bindDiscountClaimDeclineWidget: bindDiscountClaimDeclineWidget,
        enhanceSearchableSelect: enhanceSearchableSelect,
        bindMenuSearch: bindMenuSearch,
    };
})();
