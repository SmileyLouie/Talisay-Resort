<script id="bookingsDetailModalScript">
            function escapeBookingHtml(value) {
                return String(value ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            function toggleDetailActDropdown(btn) {
                const dd = btn?.closest('.detail-act-dropdown');
                if (!dd) return;
                const willOpen = !dd.classList.contains('is-open');
                document.querySelectorAll('.detail-act-dropdown.is-open').forEach(el => {
                    if (el !== dd) el.classList.remove('is-open');
                });
                dd.classList.toggle('is-open', willOpen);
                btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            }

            function syncDetailActSummary(el) {
                const dd = el?.classList?.contains('detail-act-dropdown') ? el : el?.closest('.detail-act-dropdown');
                if (!dd) return;
                const updateOne = (box) => {
                    const labelEl = box.querySelector('.detail-act-trigger-text');
                    if (!labelEl) return;
                    const placeholder = box.getAttribute('data-placeholder') || 'Select activities';
                    const selected = [];
                    box.querySelectorAll('.detail-act-item').forEach(row => {
                        const inp = row.querySelector('input[type="checkbox"], input[type="radio"]');
                        if (!inp || !inp.checked) return;
                        const title = row.getAttribute('data-act-title') || '';
                        const qtyInput = row.querySelector('.detail-activity-qty');
                        const qty = qtyInput ? Math.max(1, parseInt(qtyInput.value || '1', 10) || 1) : 1;
                        selected.push(qty > 1 ? `${title} (×${qty})` : title);
                    });
                    if (selected.length) {
                        labelEl.textContent = selected.join(', ');
                        labelEl.classList.remove('is-placeholder');
                    } else {
                        labelEl.textContent = placeholder;
                        labelEl.classList.add('is-placeholder');
                    }
                };
                updateOne(dd);
                recalcEditorPreview(dd);
                // If this was a radio selection, also refresh sibling radio dropdowns in the same form (Room <-> Cottage)
                const form = dd.closest('form');
                if (form && el && el.type === 'radio') {
                    form.querySelectorAll('.detail-act-dropdown').forEach(other => {
                        if (other !== dd) updateOne(other);
                    });
                    dd.classList.remove('is-open');
                }
            }

            function validateAddUnitsForm(form) {
                const checked = form.querySelectorAll('input[name="accommodation_unit_ids[]"]:checked, input[name="activity_ids[]"]:checked');
                const err = form.querySelector('.js-add-unit-err');
                if (!checked.length) {
                    if (err) err.hidden = false;
                    return false;
                }
                if (err) err.hidden = true;
                return true;
            }

            function switchDetailTab(tabName) {
                const saveStatusBtn = document.querySelector('#bookingDetailModal button[form="bookingStatusForm"]');
                const hasStatusForm = Boolean(document.getElementById('bookingStatusForm'));
                if (saveStatusBtn) saveStatusBtn.style.display = hasStatusForm ? '' : 'none';
            }

            function fmtPeso(n) {
                return '₱' + (Number(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }

            function fmtCents(centavos) {
                if (window.AdminRev?.formatCentavos) return window.AdminRev.formatCentavos(centavos);
                if (centavos == null || centavos === '' || !Number.isFinite(Number(centavos))) return '—';
                return fmtPeso(Number(centavos) / 100);
            }

            function recalcEditorPreview(el) {
                const m = window.__activeBookingMoney;
                if (!m) return;
                const root = el?.closest ? (el.closest('form') || document.getElementById('bookingEditorContent')) : document.getElementById('bookingEditorContent');
                if (!root) return;
                const box = root.querySelector('.js-editor-calc');
                if (!box) return;
                const mode = box.getAttribute('data-calc-mode') || '';

                let addedAmt = 0;
                let newTotal = m.total;

                if (mode === 'add-items') {
                    const mult = m.isHourly ? 1 : m.nights;
                    root.querySelectorAll('input[name="accommodation_unit_ids[]"]:checked').forEach(cb => {
                        const rate = parseFloat(cb.getAttribute('data-price') || '0') || 0;
                        addedAmt += rate * mult;
                    });
                    root.querySelectorAll('input[name="activity_ids[]"]:checked').forEach(cb => {
                        const rate = parseFloat(cb.getAttribute('data-price') || '0') || 0;
                        addedAmt += rate;
                    });
                    addedAmt = Math.round(addedAmt * 100) / 100;
                    newTotal = Math.round((m.total + addedAmt) * 100) / 100;
                } else if (mode === 'change-unit') {
                    let baseStay = m.unitPrice * (m.isHourly ? m.hours : m.nights);
                    const pickedUnit = root.querySelector('input[name="accommodation_unit_id"]:checked');
                    if (pickedUnit) {
                        const uRate = parseFloat(pickedUnit.getAttribute('data-price') || '0') || 0;
                        baseStay = uRate * (m.isHourly ? m.hours : m.nights);
                    }
                    let actSum = m.customAddonsTotal;
                    root.querySelectorAll('input[name="activity_ids[]"]:checked').forEach(cb => {
                        const rate = parseFloat(cb.getAttribute('data-price') || '0') || 0;
                        const qtyEl = cb.closest('.detail-act-item')?.querySelector('.detail-activity-qty');
                        const qty = qtyEl ? Math.max(1, parseInt(qtyEl.value || '1', 10) || 1) : 1;
                        actSum += rate * qty;
                    });
                    const extraFee = (!m.isHourly && m.extraHours > 0) ? (m.unitHourPrice * m.extraHours) : 0;
                    newTotal = Math.round((baseStay + extraFee + actSum) * 100) / 100;
                    addedAmt = Math.round((newTotal - m.total) * 100) / 100;
                } else if (mode === 'stay-change') {
                    if (m.isHourly) {
                        const hrs = Math.max(1, parseInt(root.querySelector('select[name="hours_count"]')?.value || String(m.hours), 10) || m.hours);
                        newTotal = Math.round(((m.unitPrice * hrs) + m.currentAddonsTotal) * 100) / 100;
                    } else {
                        const cin = root.querySelector('input[name="check_in"]')?.value || m.checkIn;
                        const cout = root.querySelector('input[name="check_out"]')?.value || m.checkOut;
                        const n = exclusiveNights(cin, cout);
                        const extraFee = m.extraHours > 0 ? (m.unitHourPrice * m.extraHours) : 0;
                        newTotal = Math.round(((m.unitPrice * n) + extraFee + m.currentAddonsTotal) * 100) / 100;
                    }
                    addedAmt = Math.round((newTotal - m.total) * 100) / 100;
                } else if (mode === 'stay-extend') {
                    if (m.isHourly) {
                        const addH = Math.max(0, parseInt(root.querySelector('select[name="extra_hours"]')?.value || '0', 10) || 0);
                        const newH = Math.min(12, m.hours + Math.max(0, addH - m.extraHours));
                        newTotal = Math.round(((m.unitPrice * newH) + m.currentAddonsTotal) * 100) / 100;
                    } else {
                        const cin = m.checkIn;
                        const cout = root.querySelector('input[name="check_out"]')?.value || m.checkOut;
                        const n = exclusiveNights(cin, cout);
                        const exH = Math.max(0, parseInt(root.querySelector('select[name="extra_hours"]')?.value || '0', 10) || 0);
                        const extraFee = exH > 0 ? (m.unitHourPrice * exH) : 0;
                        newTotal = Math.round(((m.unitPrice * n) + extraFee + m.currentAddonsTotal) * 100) / 100;
                    }
                    addedAmt = Math.round((newTotal - m.total) * 100) / 100;
                }

                const needToPay = Math.max(0, Math.round((newTotal - m.paid) * 100) / 100);
                const overpayAmt = Math.max(0, Math.round((m.paid - newTotal) * 100) / 100);
                const curEl = box.querySelector('.js-calc-current');
                const diffRow = box.querySelector('.js-calc-diff-row');
                const diffEl = box.querySelector('.js-calc-diff');
                const newEl = box.querySelector('.js-calc-new');
                const paidEl = box.querySelector('.js-calc-paid');
                const dueRow = box.querySelector('.js-calc-due-row');
                const dueEl = box.querySelector('.js-calc-due');

                if (curEl) curEl.textContent = fmtPeso(m.total);
                if (diffEl) diffEl.textContent = (addedAmt >= 0 ? '+' : '-') + fmtPeso(Math.abs(addedAmt));
                if (diffRow) diffRow.style.display = addedAmt !== 0 ? '' : 'none';
                if (newEl) newEl.textContent = fmtPeso(newTotal);
                if (paidEl) paidEl.textContent = fmtPeso(m.paid);
                if (dueEl) {
                    dueEl.textContent = overpayAmt > 0
                        ? ('₱0.00 (Overpayment: ' + fmtPeso(overpayAmt) + ')')
                        : fmtPeso(needToPay);
                }
                if (dueRow) dueRow.classList.toggle('is-settled', needToPay <= 0);
            }

            function editorBlockedRanges() {
                const m = window.__activeBookingMoney;
                if (!m) return [];
                const selfId = Number(m.bookingId || 0);
                const keepOther = (r) => !r || Number(r.booking_id || 0) !== selfId;
                if (m.isSpecial) {
                    return (MB_EXCLUSIVE_BLOCKED || []).filter(keepOther);
                }
                const unitList = (MB_UNIT_RANGES && m.unitId && MB_UNIT_RANGES[String(m.unitId)]) ? MB_UNIT_RANGES[String(m.unitId)] : [];
                return [...(MB_FULL_RESORT || []), ...unitList].filter(keepOther);
            }

            function applyEditorUnitAvailability(root) {
                const m = window.__activeBookingMoney;
                if (!m || !root) return;
                const selfId = Number(m.bookingId || 0);
                const cin = m.checkIn;
                const cout = m.checkOut || (cin ? mbAddDays(cin, 1) : '');
                const fullOther = (MB_FULL_RESORT || []).filter(r => Number(r.booking_id || 0) !== selfId);

                root.querySelectorAll('.detail-act-item[data-unit-id]').forEach(row => {
                    const uid = String(row.getAttribute('data-unit-id') || '');
                    const isAvail = row.getAttribute('data-avail') !== '0';
                    const statusLbl = row.getAttribute('data-status-label') || 'Unavailable';
                    const inp = row.querySelector('input[type="checkbox"], input[type="radio"]');
                    if (!inp) return;
                    const isAddMode = inp.name === 'accommodation_unit_ids[]';
                    const isCurrentUnit = uid !== '' && uid === String(m.unitId || '');

                    let blockReason = '';
                    if (!isAvail && !isCurrentUnit) {
                        blockReason = statusLbl;
                    } else if (isAddMode && isCurrentUnit) {
                        blockReason = 'Current';
                    } else if (cin && cout && !isCurrentUnit) {
                        const unitOther = ((MB_UNIT_RANGES && MB_UNIT_RANGES[uid]) || []).filter(r => Number(r.booking_id || 0) !== selfId);
                        if (mbRangeClash(cin, cout, [...fullOther, ...unitOther])) {
                            blockReason = 'Booked';
                        }
                    }

                    row.querySelector('.detail-act-unavail-badge')?.remove();
                    if (blockReason) {
                        row.classList.add('is-unavailable');
                        inp.disabled = true;
                        if (isAddMode) inp.checked = false;
                        const badge = document.createElement('span');
                        badge.className = 'detail-act-unavail-badge';
                        badge.textContent = blockReason;
                        row.appendChild(badge);
                    } else {
                        row.classList.remove('is-unavailable');
                        inp.disabled = false;
                    }
                });
            }

            function initEditorStayPickers(root) {
                if (!root || typeof createNativeLookStayPicker !== 'function') return;
                const changeNdp = root.querySelector('[data-ndp="editor-change"]');
                if (changeNdp) {
                    const form = changeNdp.closest('form');
                    createNativeLookStayPicker(changeNdp, {
                        inSelector: '.js-ed-in',
                        outSelector: '.js-ed-out',
                        rangesProvider: editorBlockedRanges,
                        onChange() {
                            if (form) recalcEditorPreview(form);
                        },
                    });
                }
                const extendNdp = root.querySelector('[data-ndp="editor-extend"]');
                if (extendNdp) {
                    const form = extendNdp.closest('form');
                    createNativeLookStayPicker(extendNdp, {
                        inSelector: '.js-ed-ext-in',
                        outSelector: '.js-ed-ext-out',
                        rangesProvider: editorBlockedRanges,
                        onChange() {
                            if (form) recalcEditorPreview(form);
                        },
                    });
                }
            }

            function openBookingEditorCard(defaultPane) {
                const detailEl = document.getElementById('bookingDetailModal');
                const editorEl = document.getElementById('bookingEditorModal');
                const editorBody = document.getElementById('bookingEditorContent');
                if (!editorEl || !editorBody) return;

                document.getElementById('editorModalTitle').textContent = window.__editorTitle || 'Edit Booking';
                document.getElementById('editorModalSubtitle').textContent = window.__editorSubtitle || '';
                editorBody.innerHTML = window.__editorHtml || '';
                applyEditorUnitAvailability(editorBody);
                if (window.AdminRev && typeof window.AdminRev.bindMenuSearch === 'function') {
                    editorBody.querySelectorAll('.detail-act-menu').forEach(menu => {
                        window.AdminRev.bindMenuSearch(menu, '.detail-act-item', 'Search rooms, cottages, or activities...');
                    });
                }
                editorBody.querySelectorAll('.detail-act-dropdown').forEach(dd => syncDetailActSummary(dd));
                editorBody.querySelectorAll('form').forEach(f => recalcEditorPreview(f));
                bindExclusivePreview(editorBody);
                if (defaultPane) switchEditorPane(defaultPane);

                const detailModal = bootstrap.Modal.getInstance(detailEl);
                const showEditor = () => {
                    bootstrap.Modal.getOrCreateInstance(editorEl).show();
                };
                if (detailModal) {
                    detailEl.addEventListener('hidden.bs.modal', showEditor, { once: true });
                    detailModal.hide();
                } else {
                    showEditor();
                }
            }

            function openStayEditorCard() {
                const detailEl = document.getElementById('bookingDetailModal');
                const editorEl = document.getElementById('bookingEditorModal');
                const editorBody = document.getElementById('bookingEditorContent');
                if (!editorEl || !editorBody) return;

                document.getElementById('editorModalTitle').textContent = window.__stayEditorTitle || 'Edit / Extend Stay';
                document.getElementById('editorModalSubtitle').textContent = window.__stayEditorSubtitle || '';
                editorBody.innerHTML = window.__stayEditorHtml || '';
                bindExclusivePreview(editorBody);
                initEditorStayPickers(editorBody);
                editorBody.querySelectorAll('form').forEach(f => recalcEditorPreview(f));

                const detailModal = bootstrap.Modal.getInstance(detailEl);
                const showEditor = () => {
                    bootstrap.Modal.getOrCreateInstance(editorEl).show();
                };
                if (detailModal) {
                    detailEl.addEventListener('hidden.bs.modal', showEditor, { once: true });
                    detailModal.hide();
                } else {
                    showEditor();
                }
            }

            @if(session('reopen_booking_id'))
            document.addEventListener('DOMContentLoaded', function () {
                const btn = document.querySelector('button.res-icon-btn[data-id="{{ (int) session('reopen_booking_id') }}"]');
                if (btn && typeof viewBooking === 'function') {
                    viewBooking(btn);
                }
            });
            @endif

            function syncEditGuestsParty() {
                const aEl = document.getElementById('editGuestsAdults');
                const cEl = document.getElementById('editGuestsChildren');
                const hEl = document.getElementById('editGuestsTotalHidden');
                const hintEl = document.getElementById('editGuestsPartyHint');
                if (!aEl || !cEl || !hEl) return;
                const a = Math.max(1, parseInt(aEl.value, 10) || 1);
                const c = Math.max(0, parseInt(cEl.value, 10) || 0);
                const total = a + c;
                hEl.value = String(total);
                if (hintEl) {
                    const maxG = (parseInt(cEl.max, 10) || 19) + 1;
                    const maxA = parseInt(aEl.max, 10) || maxG;
                    hintEl.textContent = `Total: ${total} ${total === 1 ? 'guest' : 'guests'} · Maximum ${maxG} guests (up to ${maxA} ${maxA === 1 ? 'adult' : 'adults'}).`;
                }
            }

            function openGuestsEditorCard() {
                const detailEl = document.getElementById('bookingDetailModal');
                const editorEl = document.getElementById('bookingEditorModal');
                const editorBody = document.getElementById('bookingEditorContent');
                if (!editorEl || !editorBody) return;

                document.getElementById('editorModalTitle').textContent = window.__guestsEditorTitle || 'Edit Guests';
                document.getElementById('editorModalSubtitle').textContent = window.__guestsEditorSubtitle || '';
                editorBody.innerHTML = window.__guestsEditorHtml || '';

                const detailModal = bootstrap.Modal.getInstance(detailEl);
                const showEditor = () => {
                    bootstrap.Modal.getOrCreateInstance(editorEl).show();
                };
                if (detailModal) {
                    detailEl.addEventListener('hidden.bs.modal', showEditor, { once: true });
                    detailModal.hide();
                } else {
                    showEditor();
                }
            }

            function openNotesEditorCard() {
                const detailEl = document.getElementById('bookingDetailModal');
                const editorEl = document.getElementById('bookingEditorModal');
                const editorBody = document.getElementById('bookingEditorContent');
                if (!editorEl || !editorBody) return;

                document.getElementById('editorModalTitle').textContent = window.__notesEditorTitle || 'Edit Notes';
                document.getElementById('editorModalSubtitle').textContent = window.__notesEditorSubtitle || '';
                editorBody.innerHTML = window.__notesEditorHtml || '';

                const detailModal = bootstrap.Modal.getInstance(detailEl);
                const showEditor = () => {
                    bootstrap.Modal.getOrCreateInstance(editorEl).show();
                };
                if (detailModal) {
                    detailEl.addEventListener('hidden.bs.modal', showEditor, { once: true });
                    detailModal.hide();
                } else {
                    showEditor();
                }
            }

            function switchEditorPane(paneName) {
                const root = document.getElementById('bookingEditorContent');
                if (!root) return;
                root.querySelectorAll('[data-editor-tab]').forEach(btn => {
                    btn.classList.toggle('is-active', btn.getAttribute('data-editor-tab') === paneName);
                });
                root.querySelectorAll('[data-editor-pane]').forEach(pane => {
                    pane.classList.toggle('is-active', pane.getAttribute('data-editor-pane') === paneName);
                });
            }

            function backToBookingDetail() {
                const detailEl = document.getElementById('bookingDetailModal');
                const editorEl = document.getElementById('bookingEditorModal');
                const editorModal = bootstrap.Modal.getInstance(editorEl);
                const showDetail = () => {
                    bootstrap.Modal.getOrCreateInstance(detailEl).show();
                };
                if (editorModal) {
                    editorEl.addEventListener('hidden.bs.modal', showDetail, { once: true });
                    editorModal.hide();
                } else {
                    showDetail();
                }
            }

            function viewBooking(button) {
                const id = escapeBookingHtml(button.getAttribute('data-id'));
                const ref = escapeBookingHtml(button.getAttribute('data-ref'));
                const userId = button.getAttribute('data-user-id') || '';
                const source = button.getAttribute('data-source') || 'online';
                const type = button.getAttribute('data-type');
                const approval = button.getAttribute('data-approval');
                const nameRaw = button.getAttribute('data-name') || '';
                const phoneRaw = button.getAttribute('data-phone') || '';
                const emailRaw = button.getAttribute('data-email') || '';
                const name = escapeBookingHtml(nameRaw);
                const phone = escapeBookingHtml(phoneRaw);
                const email = escapeBookingHtml(emailRaw);
                const unit = escapeBookingHtml(button.getAttribute('data-unit'));
                const unitId = button.getAttribute('data-unit-id') || '';
                const hourStart = escapeBookingHtml(button.getAttribute('data-hour-start') || '');
                const hoursCount = parseInt(button.getAttribute('data-hours-count') || '1', 10) || 1;
                const extraHours = parseInt(button.getAttribute('data-extra-hours') || '0', 10) || 0;
                const effOut = escapeBookingHtml(button.getAttribute('data-eff-out') || '');
                let bookingActivityIds = [];
                try { bookingActivityIds = (JSON.parse(button.getAttribute('data-activity-ids') || '[]') || []).map(v => Number(v)); } catch (e) { bookingActivityIds = []; }
                let bookingActivities = [];
                try { bookingActivities = JSON.parse(button.getAttribute('data-activities') || '[]') || []; } catch (e) { bookingActivities = []; }
                const activityQtyMap = {};
                bookingActivities.forEach(a => { if (a.resort_activity_id) activityQtyMap[Number(a.resort_activity_id)] = Number(a.quantity || 1); });
                const customAddons = bookingActivities.filter(a => !a.resort_activity_id);

                let bookingGuestManifest = [];
                try { bookingGuestManifest = JSON.parse(button.getAttribute('data-guest-manifest') || '[]') || []; } catch (e) { bookingGuestManifest = []; }
                let bookingDiscountClaims = [];
                try { bookingDiscountClaims = JSON.parse(button.getAttribute('data-discount-claims') || '[]') || []; } catch (e) { bookingDiscountClaims = []; }

                const taxableAmt = escapeBookingHtml(button.getAttribute('data-taxable') || '0.00');
                const taxAmt = escapeBookingHtml(button.getAttribute('data-tax') || '0.00');
                const taxRate = escapeBookingHtml(button.getAttribute('data-tax-rate') || '12');
                const taxMethod = button.getAttribute('data-tax-method') || 'inclusive';
                const discountAmtStr = escapeBookingHtml(button.getAttribute('data-discount') || '0.00');
                const discountLbl = escapeBookingHtml(button.getAttribute('data-discount-label') || '');
                const discountHolder = escapeBookingHtml(button.getAttribute('data-discount-holder') || '');
                const discountIdNum = escapeBookingHtml(button.getAttribute('data-discount-id-number') || button.getAttribute('data-discount-id-num') || '');
                const discountVerifStatus = (button.getAttribute('data-discount-verification-status') || '').toLowerCase();
                const discountProof = button.getAttribute('data-discount-proof') || '';
                const payCoverage = escapeBookingHtml(button.getAttribute('data-pay-coverage') || '');
                const payTiming = escapeBookingHtml(button.getAttribute('data-pay-timing') || '');
                const payBalance = escapeBookingHtml(button.getAttribute('data-pay-balance') || '0.00');
                const paidRaw = parseFloat(button.getAttribute('data-pay-paid') || '0') || 0;
                const totalRaw = parseFloat(button.getAttribute('data-total-raw') || '0') || 0;
                const balanceRaw = Math.max(0, Math.round((totalRaw - paidRaw) * 100) / 100);
                const downpaymentRaw = parseFloat(button.getAttribute('data-pay-downpayment') || '0') || 0;
                const downpaymentPct = parseInt(button.getAttribute('data-pay-downpayment-pct') || '0', 10) || 0;
                let groupUnits = [];
                try { groupUnits = JSON.parse(button.getAttribute('data-group-units') || '[]') || []; } catch (e) { groupUnits = []; }
                const currentUnitPrice = parseFloat(button.getAttribute('data-unit-price') || '0') || 0;
                const currentUnitHourPrice = parseFloat(button.getAttribute('data-unit-hour-price') || '0') || 0;
                const date = escapeBookingHtml(button.getAttribute('data-date'));
                const checkin = escapeBookingHtml(button.getAttribute('data-checkin'));
                const checkout = escapeBookingHtml(button.getAttribute('data-checkout'));
                const nights = escapeBookingHtml(button.getAttribute('data-nights'));
                const guests = escapeBookingHtml(button.getAttribute('data-guests'));
                const adultsCount = Math.max(1, parseInt(button.getAttribute('data-adults') || guests || '1', 10) || 1);
                const childrenCount = Math.max(0, parseInt(button.getAttribute('data-children') || '0', 10) || 0);
                const maxAdults = Math.max(1, parseInt(button.getAttribute('data-max-adults') || button.getAttribute('data-max-guests') || '20', 10) || 20);
                const maxChildren = Math.max(0, parseInt(button.getAttribute('data-max-children') || button.getAttribute('data-max-guests') || '20', 10) || 20);
                const amount = escapeBookingHtml(button.getAttribute('data-amount'));
                const status = escapeBookingHtml(button.getAttribute('data-status'));
                const payId = escapeBookingHtml(button.getAttribute('data-pay-id'));
                const payMethod = escapeBookingHtml(button.getAttribute('data-pay-method'));
                const payRef = escapeBookingHtml(button.getAttribute('data-pay-ref'));
                const payProof = button.getAttribute('data-pay-proof') || '';
                const requests = escapeBookingHtml(button.getAttribute('data-requests') || '');
                const guestManual = escapeBookingHtml(button.getAttribute('data-guest-manual') || '');
                const contactManual = escapeBookingHtml(button.getAttribute('data-contact-manual') || '');
                const reason = escapeBookingHtml(button.getAttribute('data-reason'));
                const termsAt = escapeBookingHtml(button.getAttribute('data-terms') || '');
                const accountDeleted = button.getAttribute('data-account-deleted') === '1';

                const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

                const kind = button.getAttribute('data-kind') || '';
                const staySummary = escapeBookingHtml(button.getAttribute('data-stay-summary') || '');
                const payLabel = escapeBookingHtml(button.getAttribute('data-pay-label') || '');
                const payStatusRaw = button.getAttribute('data-pay-status') || '';
                const payPaid = ['success', 'paid', 'completed'].includes(payStatusRaw);
                const payStatus = payPaid ? 'Verified' : payStatusRaw.replace(/_/g, ' ');

                let finData = null;
                try { finData = JSON.parse(button.getAttribute('data-financials') || 'null'); } catch (e) { finData = null; }
                let cancelReqData = null;
                try { cancelReqData = JSON.parse(button.getAttribute('data-cancellation-request') || 'null'); } catch (e) { cancelReqData = null; }

                const resStatusCode = button.getAttribute('data-reservation-status') || (status === 'paid' ? 'confirmed' : status);
                const payStatusCode = button.getAttribute('data-payment-status') || (payPaid && balanceRaw <= 0.009 ? 'fully_paid' : (paidRaw > 0 ? 'partially_paid' : 'unpaid'));
                const resMeta = window.AdminRev ? window.AdminRev.reservationStatusMeta(resStatusCode) : { label: button.getAttribute('data-stage-label') || status, css: 'res-status-' + (button.getAttribute('data-stage') || status) };
                const payMeta = window.AdminRev ? window.AdminRev.paymentStatusMeta(payStatusCode) : { label: payStatusCode.replace(/_/g, ' '), code: payStatusCode };

                document.getElementById('detailRef').textContent = button.getAttribute('data-ref');
                const stageEl = document.getElementById('detailStage');
                stageEl.className = `res-status ${resMeta.css}`;
                stageEl.textContent = resMeta.label;
                const payPillEl = document.getElementById('detailPayStatus');
                if (payPillEl) {
                    payPillEl.className = `tbr-pay-pill tbr-pay-${payMeta.code}`;
                    payPillEl.textContent = payMeta.label;
                    payPillEl.hidden = false;
                }
                document.getElementById('detailSubtitle').textContent = `${kind} booking · ${source === 'manual' ? 'Created at the front desk' : 'Booked online'}`;

                const canApproveSpecialBooking = @json(auth()->user()->isAdmin() || auth()->user()->hasPermission('bookings', 'confirm'));
                const canCancelBooking = @json(auth()->user()->isAdmin() || auth()->user()->hasPermission('bookings', 'cancel'));
                const canCreateBooking = @json(auth()->user()->isAdmin() || auth()->user()->hasPermission('bookings', 'create'));
                const canEditExclusive = @json(auth()->user()->isAdmin() || auth()->user()->hasPermission('bookings', 'edit'));
                const canRemoveBooking = @json(auth()->user()->isAdmin() || auth()->user()->hasPermission('bookings', 'delete'));
                const canReviewStay = @json(auth()->user()->isAdmin() || auth()->user()->hasPermission('bookings', 'edit'));
                const isWalkIn = button.getAttribute('data-walkin') === '1';
                const maxGuests = escapeBookingHtml(button.getAttribute('data-max-guests') || '200');
                const bookingOpen = status !== 'cancelled' && status !== 'checked_out' && status !== 'completed';

                let stayData = { extensions: [], schedule: [], holds: [] };
                try { stayData = JSON.parse(button.getAttribute('data-stay') || '{}') || stayData; } catch (e) { }

                let stayRequestsHtml = '';
                const extRows = Array.isArray(stayData.extensions) ? stayData.extensions : [];
                const schedRows = Array.isArray(stayData.schedule) ? stayData.schedule : [];
                const holdRows = Array.isArray(stayData.holds) ? stayData.holds : [];
                if (extRows.length || schedRows.length || holdRows.length) {
                    stayRequestsHtml = `<div class="manual-row manual-row-top"><label>Stay requests</label><div>`;
                    extRows.forEach((item) => {
                        stayRequestsHtml += `
                            <div class="detail-stay-box">
                                <strong>Extension #${escapeBookingHtml(item.id)} · ${escapeBookingHtml(item.status)}</strong>
                                <span>${escapeBookingHtml(item.range)} · ${escapeBookingHtml(item.nights)} night(s) · ₱${Number(item.amount || 0).toLocaleString('en-US', { minimumFractionDigits: 2 })}</span>
                                ${item.reason ? `<span>Note: ${escapeBookingHtml(item.reason)}</span>` : ''}
                                ${(canReviewStay && item.status === 'pending') ? `
                                <div class="detail-stay-actions">
                                    <form method="POST" action="${escapeBookingHtml(item.approve_url)}" onsubmit="return confirm('Approve this extension and update booking total?')">
                                        <input type="hidden" name="_token" value="${csrfToken}">
                                        <button type="submit" class="btn-ocean" style="padding:6px 12px;font-size:12px;">Approve</button>
                                    </form>
                                    <form method="POST" action="${escapeBookingHtml(item.reject_url)}" class="d-flex gap-1 align-items-center" onsubmit="return confirm('Reject this extension request?')">
                                        <input type="hidden" name="_token" value="${csrfToken}">
                                        <input type="text" name="rejection_reason" class="form-control-clean" style="max-width:170px;padding:5px 8px;font-size:12px;" placeholder="Reason">
                                        <button type="submit" class="btn-secondary-clean" style="padding:6px 10px;font-size:12px;color:#be123c;border-color:#fecdd3;">Reject</button>
                                    </form>
                                </div>` : ''}
                            </div>`;
                    });
                    schedRows.forEach((item) => {
                        stayRequestsHtml += `
                            <div class="detail-stay-box">
                                <strong>${escapeBookingHtml(item.type)} #${escapeBookingHtml(item.id)} · ${escapeBookingHtml(item.status)}</strong>
                                <span>Requested: ${escapeBookingHtml(item.requested_time || '—')}${item.suggested_time ? ` · Suggested: ${escapeBookingHtml(item.suggested_time)}` : ''} · Fee: ₱${Number(item.fee || 0).toLocaleString('en-US', { minimumFractionDigits: 2 })}</span>
                                ${item.reason ? `<span>Note: ${escapeBookingHtml(item.reason)}</span>` : ''}
                                ${(canReviewStay && item.status === 'pending') ? `
                                <div class="detail-stay-actions">
                                    <form method="POST" action="${escapeBookingHtml(item.approve_url)}" class="d-flex gap-1 align-items-center" onsubmit="return confirm('Approve this schedule request?')">
                                        <input type="hidden" name="_token" value="${csrfToken}">
                                        <input type="time" name="suggested_time" class="form-control-clean" style="max-width:130px;padding:5px 8px;font-size:12px;" title="Optional adjusted time">
                                        <button type="submit" class="btn-ocean" style="padding:6px 12px;font-size:12px;">Approve</button>
                                    </form>
                                    <form method="POST" action="${escapeBookingHtml(item.reject_url)}" class="d-flex gap-1 align-items-center" onsubmit="return confirm('Reject this schedule request?')">
                                        <input type="hidden" name="_token" value="${csrfToken}">
                                        <input type="text" name="rejection_reason" class="form-control-clean" style="max-width:150px;padding:5px 8px;font-size:12px;" placeholder="Reason">
                                        <input type="time" name="suggested_time" class="form-control-clean" style="max-width:120px;padding:5px 8px;font-size:12px;" title="Suggest alternate time">
                                        <button type="submit" class="btn-secondary-clean" style="padding:6px 10px;font-size:12px;color:#be123c;border-color:#fecdd3;">Reject</button>
                                    </form>
                                </div>` : ''}
                            </div>`;
                    });
                    holdRows.forEach((item) => {
                        stayRequestsHtml += `
                            <div class="detail-stay-box">
                                <strong>Hold #${escapeBookingHtml(item.id)}</strong>
                                <span>${escapeBookingHtml(item.type)} · ends ${escapeBookingHtml(item.ends || '—')}</span>
                                ${canReviewStay ? `
                                <div class="detail-stay-actions">
                                    <form method="POST" action="${escapeBookingHtml(item.release_url)}" onsubmit="return confirm('Release this temporary hold?')">
                                        <input type="hidden" name="_token" value="${csrfToken}">
                                        <input type="hidden" name="reason" value="Manual release from booking details">
                                        <button type="submit" class="btn-secondary-clean" style="padding:6px 10px;font-size:12px;color:#be123c;border-color:#fecdd3;">Release hold</button>
                                    </form>
                                </div>` : ''}
                            </div>`;
                    });
                    stayRequestsHtml += `</div></div>`;
                }

                let specialApprovalHtml = '';
                if (type === 'special_resort') {
                    if (approval === 'pending' && canApproveSpecialBooking) {
                        specialApprovalHtml = `
                            <div class="detail-approval-card">
                                <div class="detail-approval-copy">
                                    <i class="bi bi-shield-exclamation"></i>
                                    <div>
                                        <strong>Approval required</strong>
                                        <span>Approving reserves the whole resort for these dates.</span>
                                    </div>
                                </div>
                                <div class="detail-actions">
                                    <form method="POST" action="/bookings/${id}/approve-special">
                                        <input type="hidden" name="_token" value="${csrfToken}">
                                        <button type="submit" class="btn-ocean">Approve</button>
                                    </form>
                                    <form method="POST" action="/bookings/${id}/reject-special" onsubmit="return confirm('Decline this exclusive booking?');">
                                        <input type="hidden" name="_token" value="${csrfToken}">
                                        <button type="submit" class="btn-secondary-clean detail-danger">Decline</button>
                                    </form>
                                </div>
                            </div>
                        `;
                    } else if (approval === 'pending') {
                        specialApprovalHtml = `
                            <div class="detail-approval-card">
                                <div class="detail-approval-copy">
                                    <i class="bi bi-hourglass-split"></i>
                                    <div>
                                        <strong>Pending approval</strong>
                                        <span>Waiting for a staff member who can confirm bookings.</span>
                                    </div>
                                </div>
                            </div>
                        `;
                    } else if (approval === 'approved') {
                        specialApprovalHtml = `
                            <div class="manual-row">
                                <label>Approval</label>
                                <span class="detail-value detail-ok"><i class="bi bi-check-circle me-1"></i>Approved · The whole resort is reserved for these dates.</span>
                            </div>
                        `;
                    }
                }

                const needsProof = payMethod && payMethod !== 'cash';
                const coverageClass = payCoverage === 'Fully Paid'
                    ? ' is-paid'
                    : (payCoverage && payCoverage.toLowerCase().includes('down') ? ' is-info' : ' is-warn');
                const payStatusClass = payPaid ? ' is-paid' : ' is-warn';
                const isCancelled = status === 'cancelled';
                const isClosedStatus = isCancelled || status === 'completed';
                const showBalance = !isCancelled && payBalance !== '0.00';
                const hasPayMeta = showBalance || (taxAmt !== '0.00') || (discountAmtStr !== '0.00') || (needsProof && !isCancelled);

                @php
                    $editActivitiesList = \App\Models\ResortActivity::query()->where('is_active', true)->orderBy('title')->get();
                    $upgradeUnits = \App\Models\AccommodationUnit::query()->orderBy('unit_type')->orderBy('unit_number')->get();
                    $upgradeRooms = $upgradeUnits->where('unit_type', 'room')->values();
                    $upgradeCottages = $upgradeUnits->where('unit_type', 'cottage')->values();
                    $openUnitsForAdd = \App\Models\AccommodationUnit::query()->where('is_available', true)->orderBy('unit_type')->orderBy('unit_number')->get();
                    $openRoomsForAdd = $openUnitsForAdd->where('unit_type', 'room')->values();
                    $openCottagesForAdd = $openUnitsForAdd->where('unit_type', 'cottage')->values();
                    $deskPayMethods = \App\Models\PaymentMethod::deskCatalog();
                @endphp

                let cancelRequestHtml = '';
                if (cancelReqData && cancelReqData.id) {
                    const crStatus = String(cancelReqData.status || 'pending_review').toLowerCase();
                    const crPending = crStatus === 'pending_review' || crStatus === 'pending';
                    const crLabel = crPending ? 'Pending Review' : (crStatus === 'approved' ? 'Approved' : (crStatus === 'declined' ? 'Declined' : crStatus.replace(/_/g, ' ')));
                    const crTone = crPending ? 'background:#fffbeb;border:1px solid #fde68a;color:#92400e;' : (crStatus === 'approved' ? 'background:#fff1f2;border:1px solid #fecdd3;color:#9f1239;' : 'background:#f8fafc;border:1px solid #e2e8f0;color:#334155;');
                    cancelRequestHtml = `
                        <div style="border-radius:12px;padding:12px 14px;margin-bottom:10px;${crTone}">
                            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
                                <strong style="font-size:12.5px;"><i class="bi bi-calendar-x me-1"></i>Guest Cancellation Request #${escapeBookingHtml(cancelReqData.id)}</strong>
                                <span style="font-size:11px;font-weight:700;padding:2px 8px;border-radius:999px;background:#fff;border:1px solid currentColor;">${escapeBookingHtml(crLabel)}</span>
                            </div>
                            ${cancelReqData.reason ? `<div style="font-size:12px;margin-top:4px;">Reason: "${escapeBookingHtml(cancelReqData.reason)}"</div>` : ''}
                            ${cancelReqData.requested_at ? `<div style="font-size:11px;opacity:.8;margin-top:2px;">Requested: ${escapeBookingHtml(cancelReqData.requested_at)}</div>` : ''}
                            ${cancelReqData.decision_reason ? `<div style="font-size:11.5px;margin-top:4px;">Decision note: ${escapeBookingHtml(cancelReqData.decision_reason)}</div>` : ''}
                            ${(crPending && canCancelBooking) ? `
                                <div style="font-size:11px;margin-top:5px;">The reservation and accommodation remain active until this request is approved.</div>
                                <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:8px;">
                                    <form method="POST" action="/bookings/${id}/cancellation-requests/${escapeBookingHtml(cancelReqData.id)}/approve" style="display:inline;" onsubmit="return confirm('Approve this cancellation request? Inventory will be released and final settlement recorded.');">
                                        <input type="hidden" name="_token" value="${csrfToken}">
                                        <button type="submit" class="btn-ocean" style="padding:5px 11px;font-size:11.5px;">Approve Cancellation</button>
                                    </form>
                                    <form method="POST" action="/bookings/${id}/cancellation-requests/${escapeBookingHtml(cancelReqData.id)}/decline" style="display:inline-flex;gap:5px;align-items:center;flex-wrap:wrap;">
                                        <input type="hidden" name="_token" value="${csrfToken}">
                                        <input type="text" name="reason" required minlength="3" maxlength="400" placeholder="Decline reason (required)" class="form-control-clean" style="padding:4px 8px;font-size:11.5px;min-width:170px;">
                                        <button type="submit" class="btn-secondary-clean" style="padding:5px 10px;font-size:11.5px;color:#be123c;border-color:#fecdd3;">Decline Request</button>
                                    </form>
                                </div>` : ''}
                        </div>`;
                }

                document.getElementById('bookingDetailsContent').innerHTML = `
                    ${specialApprovalHtml}
                    ${cancelRequestHtml}

                    <div class="manual-row">
                        <label>Guest</label>
                        <span class="detail-value"><strong>${name}</strong>${accountDeleted ? ' <span class="detail-chip">Account deleted</span>' : ''}</span>
                    </div>
                    <div class="manual-row manual-row-top">
                        <label>Contact</label>
                        <div class="detail-contact-stack">
                            ${phone ? `<div class="detail-contact-line"><i class="bi bi-telephone"></i><span class="detail-contact-label">Number</span><span>${phone}</span></div>` : ''}
                            ${email && email !== 'N/A' ? `<div class="detail-contact-line"><i class="bi bi-envelope"></i><span class="detail-contact-label">Email</span><span>${email}</span></div>` : ''}
                            ${(!phone && (!email || email === 'N/A')) ? `<span class="detail-value detail-muted">—</span>` : ''}
                        </div>
                    </div>
                    <div class="manual-row">
                        <label>Guests</label>
                        <div class="detail-booked-row">
                            <span class="detail-value">${type === 'special_resort' ? `${guests} ${guests === '1' ? 'guest' : 'guests'}` : `${adultsCount} ${adultsCount === 1 ? 'adult' : 'adults'} · ${childrenCount} ${childrenCount === 1 ? 'child' : 'children'}`}</span>
                            ${(canEditExclusive && bookingOpen) ? `
                            <button type="button" class="detail-inline-edit-btn" onclick="openGuestsEditorCard()">
                                <i class="bi bi-pencil-square"></i> Edit
                            </button>` : ''}
                        </div>
                    </div>
                    <div class="manual-row">
                        <label>Booked</label>
                        <div class="detail-booked-row">
                            <span class="detail-value">${unit}</span>
                            ${(type !== 'special_resort' && ((canEditExclusive && bookingOpen) || canCreateBooking)) ? `
                            <button type="button" class="detail-inline-edit-btn" onclick="openBookingEditorCard('${(canEditExclusive && bookingOpen) ? 'edit' : 'add'}')">
                                <i class="bi bi-pencil-square"></i> Edit
                            </button>` : ''}
                        </div>
                    </div>
                    <div class="manual-row">
                        <label>Stay</label>
                        <div class="detail-booked-row">
                            <span class="detail-value">
                                ${staySummary}${extraHours > 0 ? ` · +${extraHours} extra ${extraHours === 1 ? 'hour' : 'hours'}` : ''}${effOut ? ` · Check-out ${effOut}` : ''}
                            </span>
                            ${(canEditExclusive && bookingOpen) ? `
                            <button type="button" class="detail-inline-edit-btn" onclick="openStayEditorCard()">
                                <i class="bi bi-pencil-square"></i> Edit
                            </button>` : ''}
                        </div>
                    </div>
                    ${(type !== 'special_resort' && bookingActivities.length) ? `
                    <div class="manual-row manual-row-top">
                        <label>Add-ons</label>
                        <div class="detail-addon-list">
                            ${bookingActivities.map(a => {
                                const lineAmt = Number(a.price || 0) * Number(a.quantity || 1);
                                const priceTxt = lineAmt > 0 ? '₱' + lineAmt.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : 'Included';
                                const remBtn = (canEditExclusive && bookingOpen && a.id)
                                    ? `<form method="POST" action="/bookings/${id}/items/${a.id}" class="detail-addon-remove-form" onsubmit="return confirm('Remove ${escapeBookingHtml(a.title)} from this booking?');">
                                        <input type="hidden" name="_token" value="${csrfToken}">
                                        <input type="hidden" name="_method" value="DELETE">
                                        <button type="submit" class="detail-addon-remove" title="Remove add-on" aria-label="Remove ${escapeBookingHtml(a.title)}">&times;</button>
                                       </form>`
                                    : '';
                                return `<span class="detail-addon-pill">${escapeBookingHtml(a.title)}${Number(a.quantity) > 1 ? ' ×' + Number(a.quantity) : ''} <strong>${priceTxt}</strong>${remBtn}</span>`;
                            }).join('')}
                        </div>
                    </div>` : ''}
                    ${stayRequestsHtml}

                    ${bookingGuestManifest.length > 0 ? `
                    <div class="manual-row manual-row-top">
                        <label>Guest List (${bookingGuestManifest.length})</label>
                        <div class="detail-value" style="width:100%;">
                            <div style="display:flex;flex-direction:column;gap:5px;max-height:190px;overflow-y:auto;">
                                ${bookingGuestManifest.map((g) => `
                                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:6px 9px;border:1px solid #e2e8f0;border-radius:8px;background:#f8fafc;font-size:12px;">
                                        <div>
                                            <strong>#${escapeBookingHtml(g.index)} ${escapeBookingHtml(g.name)}</strong>
                                            <span class="manual-hint" style="margin-left:4px;">${g.age !== null && g.age !== undefined ? ('Age ' + escapeBookingHtml(g.age) + ' · ') : ''}${escapeBookingHtml(g.category || '')}</span>
                                            ${g.unit_label ? `<span class="manual-hint" style="margin-left:4px;">· ${escapeBookingHtml(g.unit_label)}</span>` : ''}
                                        </div>
                                        <div style="display:flex;align-items:center;gap:6px;white-space:nowrap;">
                                            ${g.discount ? `<span style="padding:1px 7px;border-radius:999px;background:#e0f2fe;color:#0369a1;font-weight:700;font-size:11px;">${escapeBookingHtml(g.discount)}${g.claim_status ? ' · ' + escapeBookingHtml(g.claim_status) : ''}</span>` : ''}
                                            ${g.checked_in ? `<span style="padding:1px 7px;border-radius:999px;background:#dcfce7;color:#15803d;font-weight:700;font-size:11px;">Checked in</span>` : ''}
                                        </div>
                                    </div>
                                `).join('')}
                            </div>
                        </div>
                    </div>` : ''}

                    ${bookingDiscountClaims.length > 0 ? `
                    <div class="manual-row manual-row-top">
                        <label>Discount Claims (${bookingDiscountClaims.length})</label>
                        <div class="detail-value" style="width:100%;">
                            <div style="display:flex;flex-direction:column;gap:8px;">
                                ${bookingDiscountClaims.map((c) => {
                                    const claimBookingId = c.booking_id || id;
                                    const claimGuests = Math.max(1, Number(c.guests_count || 1));
                                    const isMixedOccupancy = Boolean(c.is_mixed_occupancy !== undefined ? c.is_mixed_occupancy : (claimGuests > 1));
                                    const maxCents = Math.max(0, Number(c.max_qualifying_centavos || 0));
                                    const maxPesosStr = (maxCents / 100).toFixed(2);
                                    const guestAssigned = c.guest_assigned !== false;
                                    const hasApprovedInBucket = Boolean(c.has_approved_in_bucket);
                                    const canReviewClaim = c.can_review !== false;
                                    const claimStatus = String(c.status || 'pending').toLowerCase();
                                    const statusBadge = claimStatus === 'approved'
                                        ? 'background:#dcfce7;color:#15803d;border:1px solid #bbf7d0;'
                                        : (claimStatus === 'rejected'
                                            ? 'background:#ffe4e6;color:#be123c;border:1px solid #fecdd3;'
                                            : 'background:#fef3c7;color:#b45309;border:1px solid #fde68a;');
                                    const statusText = claimStatus === 'approved'
                                        ? 'Approved'
                                        : (claimStatus === 'rejected' ? 'Declined' : 'Pending Review');
                                    const basis = (c.verification_basis && typeof c.verification_basis === 'object') ? c.verification_basis : null;
                                    const basisHtml = basis && basis.amount_centavos
                                        ? `<div class="manual-hint" style="margin-top:3px;color:#0f766e;"><strong>Verified eligible charge:</strong> ${fmtCents(basis.amount_centavos)}${basis.note ? ' · <strong>Basis:</strong> ' + escapeBookingHtml(basis.note) : ''}</div>`
                                        : '';
                                    const pv = (c.preview && typeof c.preview === 'object') ? c.preview : null;
                                    const blockedMsg = (pv && pv.blocked_reason)
                                        ? pv.blocked_reason
                                        : (!canReviewClaim
                                            ? 'Discount review is unavailable for this reservation.'
                                            : (!guestAssigned
                                                ? 'Assign this claim to a guest on this reservation first.'
                                                : (maxCents <= 0
                                                    ? 'This discount does not apply to this reservation\'s charges.'
                                                    : '')));
                                    const discountTitle = `${c.name || 'Discount'}${c.formatted_value ? ' (' + c.formatted_value + ')' : ''}`;
                                    const renderPreviewInner = (p) => {
                                        if (!p) {
                                            return `<div style="font-size:11.5px;color:#64748b;">Preview will appear here.</div>`;
                                        }
                                        if (p.needs_qualifying_amount) {
                                            return `
                                            <div style="display:flex;justify-content:space-between;font-size:11.5px;color:#334155;">
                                                <span>Accommodation price</span>
                                                <strong>${fmtCents(p.accommodation_price_centavos)}</strong>
                                            </div>
                                            <div style="display:flex;justify-content:space-between;font-size:11.5px;color:#334155;">
                                                <span>Total paid</span>
                                                <strong style="color:#047857;">${fmtCents(p.total_paid_centavos)}</strong>
                                            </div>
                                            <div style="font-size:11.5px;color:#64748b;margin-top:2px;">Enter the eligible charge above to preview the discount, VAT exemption, and updated total.</div>`;
                                        }
                                        const vatExC = Number(p.vat_exemption_centavos || 0);
                                        const statC = Number(p.statutory_discount_centavos || 0);
                                        const promoC = Number(p.promotion_discount_centavos || 0);
                                        const savingsC = Number(p.total_savings_centavos || 0);
                                        const updatedTotalC = Number(p.updated_booking_total_centavos || 0);
                                        const paidC = Number(p.total_paid_centavos || 0);
                                        const remC = Number(p.remaining_balance_centavos || 0);
                                        const overC = Number(p.overpayment_centavos || 0);
                                        const dLabel = escapeBookingHtml(p.discount_label || discountTitle);
                                        return `
                                        <div style="display:flex;justify-content:space-between;font-size:11.5px;color:#334155;">
                                            <span>Accommodation price</span>
                                            <strong style="color:#0f172a;">${fmtCents(p.accommodation_price_centavos)}</strong>
                                        </div>
                                        ${Number(p.additional_charges_centavos || 0) > 0 ? `
                                        <div style="display:flex;justify-content:space-between;font-size:11.5px;color:#334155;">
                                            <span>Additional services</span>
                                            <strong style="color:#0f172a;">${fmtCents(p.additional_charges_centavos)}</strong>
                                        </div>` : ''}
                                        <div style="display:flex;justify-content:space-between;font-size:11.5px;color:${vatExC > 0 ? '#047857' : '#64748b'};">
                                            <span>VAT exemption${p.is_vat_waived ? ' (VAT waived)' : ''}</span>
                                            <strong>${vatExC > 0 ? '−' + fmtCents(vatExC) : '₱0.00'}</strong>
                                        </div>
                                        <div style="display:flex;justify-content:space-between;font-size:11.5px;color:${statC > 0 ? '#047857' : '#64748b'};">
                                            <span>${dLabel}</span>
                                            <strong>${statC > 0 ? '−' + fmtCents(statC) : '₱0.00'}</strong>
                                        </div>
                                        ${promoC > 0 ? `
                                        <div style="display:flex;justify-content:space-between;font-size:11.5px;color:#047857;">
                                            <span>Applied promotion</span>
                                            <strong>−${fmtCents(promoC)}</strong>
                                        </div>` : ''}
                                        <div style="display:flex;justify-content:space-between;font-size:11.5px;font-weight:700;color:#047857;padding-top:3px;border-top:1px dashed rgba(148,163,184,0.4);">
                                            <span>Total savings</span>
                                            <strong>${savingsC > 0 ? '−' + fmtCents(savingsC) : '₱0.00'}</strong>
                                        </div>
                                        <div style="display:flex;justify-content:space-between;font-size:12px;font-weight:700;color:#0f172a;padding-top:3px;border-top:1px solid rgba(148,163,184,0.35);">
                                            <span>Updated booking total</span>
                                            <strong>${fmtCents(updatedTotalC)}</strong>
                                        </div>
                                        <div style="display:flex;justify-content:space-between;font-size:11.5px;color:#047857;">
                                            <span>Total paid</span>
                                            <strong>${fmtCents(paidC)}</strong>
                                        </div>
                                        ${overC > 0 ? `
                                        <div style="display:flex;justify-content:space-between;font-size:12px;font-weight:800;color:#7e22ce;">
                                            <span>Overpayment</span>
                                            <strong>${fmtCents(overC)}</strong>
                                        </div>` : `
                                        <div style="display:flex;justify-content:space-between;font-size:12px;font-weight:800;color:${remC > 0 ? '#c2410c' : '#047857'};">
                                            <span>Remaining balance</span>
                                            <strong>${fmtCents(remC)}</strong>
                                        </div>`}
                                        ${p.policy_note ? `<div style="margin-top:4px;font-size:11px;color:#9a3412;background:#fff7ed;border:1px solid #fed7aa;border-radius:6px;padding:4px 7px;">${escapeBookingHtml(p.policy_note)}</div>` : ''}`;
                                    };
                                    return `
                                    <div data-tbr-claim-card="1" style="padding:10px 12px;border:1px solid #bae6fd;border-radius:10px;background:#f8fafc;font-size:12px;">
                                        <div style="display:flex;justify-content:space-between;gap:8px;align-items:center;flex-wrap:wrap;">
                                            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                                                <strong>${escapeBookingHtml(discountTitle)}</strong>
                                                ${c.unit_label && (groupUnits.length > 1 || bookingDiscountClaims.length > 1) ? `<span style="padding:1px 6px;border-radius:999px;background:#e2e8f0;color:#334155;font-size:10.5px;font-weight:700;">${escapeBookingHtml(c.unit_label)}</span>` : ''}
                                            </div>
                                            <span style="padding:1px 7px;border-radius:999px;font-size:11px;font-weight:700;${statusBadge}">${statusText}</span>
                                        </div>
                                        <div class="manual-hint" style="margin-top:3px;">
                                            ${c.holder ? 'Guest: ' + escapeBookingHtml(c.holder) : ''}${c.id_number ? ' · ID #: ' + escapeBookingHtml(c.id_number) : ''}${claimStatus === 'approved' && c.amount > 0 ? ' · −₱' + Number(c.amount).toLocaleString('en-US', { minimumFractionDigits: 2 }) : ''}
                                            ${claimStatus === 'rejected' && c.rejection_reason ? ' · Reason: ' + escapeBookingHtml(c.rejection_reason) : ''}
                                        </div>
                                        ${basisHtml}
                                        ${c.proof ? `<a href="${escapeBookingHtml(c.proof)}" target="_blank" rel="noopener" class="pay-proof" style="margin-top:5px;display:inline-flex;align-items:center;gap:5px;"><i class="bi bi-person-vcard"></i> View ID proof</a>` : ''}
                                        ${(claimStatus === 'pending' && canApproveSpecialBooking) ? `
                                        <div style="margin-top:8px;padding:10px 11px;border-radius:9px;background:#ffffff;border:1px solid #e2e8f0;display:flex;flex-direction:column;gap:8px;">
                                            ${blockedMsg ? `
                                            <div style="font-size:11.5px;color:#b45309;font-weight:600;"><i class="bi bi-exclamation-triangle me-1"></i>${escapeBookingHtml(blockedMsg)}</div>
                                            ` : `
                                            <form method="POST" action="/bookings/${claimBookingId}/discount-claims/${c.id}/verify"
                                                  data-tbr-claim-approve="1"
                                                  data-preview-url="/bookings/${claimBookingId}/discount-claims/${c.id}/preview"
                                                  data-guests-count="${claimGuests}"
                                                  data-is-mixed="${isMixedOccupancy ? '1' : '0'}"
                                                  data-max-qualifying-centavos="${maxCents}"
                                                  data-guest-assigned="${guestAssigned ? '1' : '0'}"
                                                  data-has-approved-in-bucket="${hasApprovedInBucket ? '1' : '0'}"
                                                  data-discount-label="${escapeBookingHtml(discountTitle)}"
                                                  data-confirm-message="Approve ${escapeBookingHtml(discountTitle)} for ${escapeBookingHtml(c.holder || 'this guest')}?"
                                                  style="display:flex;flex-direction:column;gap:8px;">
                                                <input type="hidden" name="_token" value="${csrfToken}">
                                                <input type="hidden" name="decision" value="approved">
                                                ${isMixedOccupancy ? `
                                                <input type="hidden" name="qualifying_amount_centavos" value="">
                                                <div style="font-size:11.5px;color:#475569;">
                                                    <strong>Mixed occupancy (${claimGuests} guests):</strong> Enter the eligible charge (up to <strong>${fmtCents(maxCents)}</strong>) and calculation basis.
                                                </div>
                                                <div style="display:grid;grid-template-columns:minmax(135px,170px) 1fr;gap:6px;align-items:start;">
                                                    <div>
                                                        <label style="display:block;font-size:11px;font-weight:700;color:#334155;margin-bottom:2px;">Eligible Charge (₱) <span style="color:#be123c;">*</span></label>
                                                        <input type="number" step="0.01" min="0.01" max="${maxPesosStr}" inputmode="decimal"
                                                               class="form-control-clean js-claim-amount-pesos"
                                                               placeholder="Up to ${maxPesosStr}"
                                                               required
                                                               style="padding:5px 8px;font-size:11.5px;width:100%;">
                                                    </div>
                                                    <div>
                                                        <label style="display:block;font-size:11px;font-weight:700;color:#334155;margin-bottom:2px;">Calculation Basis Note <span style="color:#be123c;">*</span></label>
                                                        <input type="text" name="note" maxlength="300"
                                                               class="form-control-clean"
                                                               placeholder="e.g., 1 of ${claimGuests} guests per resort policy"
                                                               required
                                                               style="padding:5px 8px;font-size:11.5px;width:100%;">
                                                    </div>
                                                </div>` : ''}
                                                <div class="js-claim-preview-box" style="padding:8px 10px;border-radius:8px;background:#f8fafc;border:1px solid #e2e8f0;display:flex;flex-direction:column;gap:4px;">
                                                    ${renderPreviewInner(pv)}
                                                </div>
                                                <div class="tbr-inline-err js-claim-form-error" role="alert" hidden></div>
                                                <div class="js-claim-primary-actions" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                                    <button type="submit" class="btn-ocean" style="padding:5px 13px;font-size:12px;">Approve Discount</button>
                                                    ${canReviewClaim ? `<button type="button" class="btn-secondary-clean js-claim-decline-open" style="padding:5px 12px;font-size:12px;color:#be123c;border-color:#fecdd3;">Decline Discount</button>` : ''}
                                                </div>
                                            </form>`}
                                            ${canReviewClaim ? `
                                            <form method="POST" action="/bookings/${claimBookingId}/discount-claims/${c.id}/verify"
                                                  data-tbr-claim-decline="1"
                                                  hidden
                                                  style="display:none;flex-direction:column;gap:6px;padding-top:8px;border-top:1px dashed #fecdd3;">
                                                <input type="hidden" name="_token" value="${csrfToken}">
                                                <input type="hidden" name="decision" value="rejected">
                                                <div>
                                                    <label style="display:block;font-size:11px;font-weight:700;color:#9f1239;margin-bottom:2px;">Decline Reason <span style="color:#be123c;">*</span></label>
                                                    <input type="text" name="note" required minlength="3" maxlength="300"
                                                           placeholder="Enter reason for declining this discount"
                                                           class="form-control-clean js-claim-decline-reason"
                                                           style="padding:5px 8px;font-size:11.5px;width:100%;">
                                                </div>
                                                <div class="tbr-inline-err js-claim-decline-error" role="alert" hidden></div>
                                                <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                                                    <button type="submit" class="btn-secondary-clean" style="padding:5px 12px;font-size:11.5px;color:#ffffff;background:#be123c;border-color:#be123c;">Confirm Decline</button>
                                                    <button type="button" class="btn-secondary-clean js-claim-decline-cancel" style="padding:5px 10px;font-size:11.5px;">Cancel</button>
                                                </div>
                                            </form>` : ''}
                                            ${blockedMsg && canReviewClaim ? `
                                            <div class="js-claim-blocked-decline-row" style="display:flex;align-items:center;gap:8px;">
                                                <button type="button" class="btn-secondary-clean js-claim-decline-open" style="padding:5px 12px;font-size:12px;color:#be123c;border-color:#fecdd3;">Decline Discount</button>
                                            </div>` : ''}
                                        </div>` : ''}
                                    </div>`;
                                }).join('')}
                            </div>
                        </div>
                    </div>` : ((discountHolder || discountIdNum || discountProof || discountVerifStatus === 'pending') ? `
                    <div class="manual-row manual-row-top">
                        <label>Discount ID</label>
                        <div class="detail-value">
                            <strong>${discountLbl || 'Verified Discount'}</strong>
                            ${discountVerifStatus ? `<span style="margin-left:6px;padding:1px 7px;border-radius:999px;background:${discountVerifStatus === 'approved' ? '#dcfce7;color:#15803d' : (discountVerifStatus === 'rejected' ? '#ffe4e6;color:#be123c' : '#fef3c7;color:#b45309')};font-size:11px;font-weight:700;text-transform:capitalize;">${escapeBookingHtml(discountVerifStatus)}</span>` : ''}
                            <div class="manual-hint">${discountHolder ? 'Holder: ' + discountHolder : ''}${(discountHolder && discountIdNum) ? ' · ' : ''}${discountIdNum ? 'ID #: ' + discountIdNum : ''}</div>
                            ${discountProof ? `<a href="${escapeBookingHtml(discountProof)}" target="_blank" rel="noopener" class="pay-proof" style="margin-top:4px;display:inline-flex;align-items:center;gap:5px;"><i class="bi bi-person-vcard"></i> View ID proof</a>` : ''}
                            ${(discountVerifStatus === 'pending' && canApproveSpecialBooking) ? `
                            <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:6px;">
                                <form method="POST" action="/bookings/${id}/discount-verify" style="display:inline;">
                                    <input type="hidden" name="_token" value="${csrfToken}">
                                    <input type="hidden" name="decision" value="approved">
                                    <button type="submit" class="btn-ocean" style="padding:4px 10px;font-size:11.5px;">Approve ID &amp; Apply Discount</button>
                                </form>
                                <form method="POST" action="/bookings/${id}/discount-verify" style="display:inline;" onsubmit="return confirm('Reject this discount ID?');">
                                    <input type="hidden" name="_token" value="${csrfToken}">
                                    <input type="hidden" name="decision" value="rejected">
                                    <button type="submit" class="btn-secondary-clean" style="padding:4px 10px;font-size:11.5px;color:#be123c;border-color:#fecdd3;">Reject ID</button>
                                </form>
                            </div>` : ''}
                        </div>
                    </div>` : '')}

                    <div class="manual-row manual-row-top">
                        <label>Notes</label>
                        <div class="detail-booked-row">
                            <span class="detail-value detail-notes">${requests || '<span class="detail-muted">None</span>'}</span>
                            ${(canEditExclusive && bookingOpen) ? `
                            <button type="button" class="detail-inline-edit-btn" onclick="openNotesEditorCard()">
                                <i class="bi bi-pencil-square"></i> Edit
                            </button>` : ''}
                        </div>
                    </div>

                    ${isCancelled ? `
                    <div class="detail-cancelled-card">
                        <div class="detail-cancelled-copy">
                            <i class="bi bi-x-octagon"></i>
                            <div>
                                <strong>Booking cancelled</strong>
                                <span>${reason && reason !== 'None' ? reason : 'No cancellation reason recorded.'}</span>
                                ${canRemoveBooking ? '<em>You can remove this cancelled record from the list once any refund is settled.</em>' : ''}
                            </div>
                        </div>
                        ${canRemoveBooking ? `
                        <form method="POST" action="/bookings/${id}" onsubmit="return confirm('Remove booking ${ref} from the list?');">
                            <input type="hidden" name="_token" value="${csrfToken}">
                            <input type="hidden" name="_method" value="DELETE">
                            <button type="submit" class="btn-secondary-clean detail-danger"><i class="bi bi-trash3 me-1"></i>Remove</button>
                        </form>` : ''}
                    </div>` : ''}

                    ${!isClosedStatus ? `
                    <form method="POST" action="/bookings/${id}/status" id="bookingStatusForm" class="manual-row manual-row-top">
                        <input type="hidden" name="_token" value="${csrfToken}">
                        <input type="hidden" name="_method" value="PATCH">
                        <label for="detailStatus">Update status</label>
                        <div class="detail-status-wrap">
                            <select name="status" id="detailStatus" class="form-select-clean" onchange="toggleCancelField(this, ${id})">
                                <option value="pending" ${status === 'pending' ? 'selected' : ''}>Pending</option>
                                <option value="paid" ${(status === 'paid' || status === 'confirmed') ? 'selected' : ''}>Confirmed</option>
                                <option value="checked_in" ${status === 'checked_in' ? 'selected' : ''}>Checked In</option>
                                <option value="checked_out" ${status === 'checked_out' ? 'selected' : ''}>Checked Out</option>
                                <option value="completed" ${status === 'completed' ? 'selected' : ''}>Completed</option>
                                <option value="cancelled" ${status === 'cancelled' ? 'selected' : ''}>Cancelled</option>
                            </select>
                            <input type="text" name="cancellation_reason" id="cancelReasonWrapper_${id}" class="form-control-clean" placeholder="Cancellation reason" aria-label="Cancellation reason" style="display:none;">
                        </div>
                    </form>` : ''}

                    ${(() => {
                        const f = finData || {};
                        const accomSubC = Number.isFinite(f.accommodation_subtotal_centavos) ? f.accommodation_subtotal_centavos : Math.round((parseFloat(button.getAttribute('data-subtotal-raw') || '0') || totalRaw) * 100);
                        const addlC = Number.isFinite(f.additional_charges_centavos) ? f.additional_charges_centavos : 0;
                        const promoDiscC = Number.isFinite(f.promotion_discount_centavos) ? f.promotion_discount_centavos : Math.round((parseFloat(String(discountAmtStr).replace(/,/g, '')) || 0) * 100);
                        const statDiscC = Number.isFinite(f.statutory_discount_centavos) ? f.statutory_discount_centavos : 0;
                        const taxAddedC = Number.isFinite(f.tax_added_centavos) ? f.tax_added_centavos : 0;
                        const taxExC = Number.isFinite(f.tax_exemption_centavos) ? f.tax_exemption_centavos : 0;
                        const vatWaivedC = Number.isFinite(f.vat_waived_centavos) ? f.vat_waived_centavos : 0;
                        const vatExemptSalesC = Number.isFinite(f.vat_exempt_sales_centavos) ? f.vat_exempt_sales_centavos : 0;
                        const modFeeC = Number.isFinite(f.modification_fee_centavos) ? f.modification_fee_centavos : 0;
                        const reschFeeC = Number.isFinite(f.reschedule_fee_centavos) ? f.reschedule_fee_centavos : 0;
                        const cancelSettleC = Number.isFinite(f.cancellation_settlement_centavos) ? f.cancellation_settlement_centavos : 0;
                        const bookingTotalC = Number.isFinite(f.booking_total_centavos) ? f.booking_total_centavos : Math.round(totalRaw * 100);
                        const origTotalC = Number.isFinite(f.original_booking_total_centavos) ? f.original_booking_total_centavos : bookingTotalC;
                        const finAdjustments = Array.isArray(f.financial_adjustments) ? f.financial_adjustments : [];
                        const payTransactions = Array.isArray(f.payment_transactions) ? f.payment_transactions : [];
                        const reqDepC = Number.isFinite(f.required_deposit_centavos) ? f.required_deposit_centavos : Math.round(downpaymentRaw * 100);
                        const verifiedPaidC = Number.isFinite(f.verified_payments_centavos) ? f.verified_payments_centavos : Math.round(paidRaw * 100);
                        const completedRefC = Number.isFinite(f.completed_refunds_centavos) ? f.completed_refunds_centavos : 0;
                        const netPaidC = Number.isFinite(f.net_payments_centavos) ? f.net_payments_centavos : (verifiedPaidC - completedRefC);
                        const remBalC = Number.isFinite(f.remaining_balance_centavos) ? f.remaining_balance_centavos : (isCancelled ? 0 : Math.max(0, bookingTotalC - netPaidC));
                        const overpayC = Number.isFinite(f.overpayment_centavos) ? f.overpayment_centavos : Math.max(0, netPaidC - bookingTotalC);
                        const refundDueC = Number.isFinite(f.refund_due_centavos) ? f.refund_due_centavos : 0;
                        const addlDepC = Number.isFinite(f.additional_deposit_centavos) ? f.additional_deposit_centavos : 0;
                        const pendingDiscounts = Array.isArray(f.pending_discounts) ? f.pending_discounts : [];
                        const projBalC = (f.projected_remaining_balance_centavos !== undefined && f.projected_remaining_balance_centavos !== null) ? Number(f.projected_remaining_balance_centavos) : null;
                        const taxAmtNum = parseFloat(String(taxAmt).replace(/,/g, '')) || 0;

                        const isSettled = !isCancelled && remBalC === 0 && bookingTotalC > 0 && netPaidC >= bookingTotalC;
                        const cardBg = overpayC > 0
                            ? 'background:#faf5ff;border:1px solid #d8b4fe;'
                            : (isSettled
                                ? 'background:#ecfdf5;border:1px solid #a7f3d0;'
                                : (!isCancelled && remBalC > 0 ? 'background:#fffbeb;border:1px solid #fde68a;' : 'background:#f8fafc;border:1px solid #e2e8f0;'));
                        const kickerColor = overpayC > 0 ? '#7e22ce' : (isSettled ? '#047857' : (!isCancelled ? '#92400e' : '#475569'));

                        return `
                    <div style="border-radius:14px;padding:14px 16px;margin-top:12px;${cardBg}">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
                            <span style="font-size:10.5px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:${kickerColor};">
                                ${isCancelled ? 'Final Settlement & Payment Summary' : 'Financial Summary'}
                            </span>
                            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                                <span class="tbr-pay-pill tbr-pay-${payMeta.code}">${escapeBookingHtml(payMeta.label)}</span>
                                ${payLabel ? `<span style="font-size:11px;font-weight:600;color:#475569;">${payLabel}${payRef ? ` · ${payRef}` : ''}</span>` : ''}
                            </div>
                        </div>
                        ${groupUnits.map((gu) => `
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;padding:6px 0;border-bottom:1px solid rgba(148,163,184,0.22);">
                            <div>
                                <div style="font-size:13px;font-weight:700;color:#0f172a;">${escapeBookingHtml(gu.name)}</div>
                                ${gu.meta ? `<div style="font-size:11.5px;color:#64748b;margin-top:1px;">${escapeBookingHtml(gu.meta)}</div>` : (gu.variant ? `<div style="font-size:11.5px;color:#64748b;margin-top:1px;">${escapeBookingHtml(gu.variant)}</div>` : '')}
                            </div>
                            <strong style="font-size:13px;font-weight:700;color:#0f172a;white-space:nowrap;">${fmtPeso(gu.total)}</strong>
                        </div>`).join('')}
                        ${bookingActivities.map((act) => {
                            const actTotal = (Number(act.price) || 0) * Math.max(1, Number(act.quantity || 1));
                            return `
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;padding:6px 0;border-bottom:1px solid rgba(148,163,184,0.22);">
                            <div>
                                <div style="font-size:13px;font-weight:700;color:#0f172a;">${escapeBookingHtml(act.title || 'Activity')}</div>
                                <div style="font-size:11.5px;color:#64748b;margin-top:1px;">Qty ${Math.max(1, Number(act.quantity || 1))}</div>
                            </div>
                            <strong style="font-size:13px;font-weight:700;color:#0f172a;white-space:nowrap;">${actTotal > 0 ? fmtPeso(actTotal) : 'Included'}</strong>
                        </div>`;
                        }).join('')}
                        <div style="padding-top:9px;display:flex;flex-direction:column;gap:4px;font-size:12.5px;color:#334155;">
                            <div style="display:flex;justify-content:space-between;">
                                <span>Accommodation Subtotal</span>
                                <strong style="font-weight:600;color:#0f172a;">${fmtCents(accomSubC)}</strong>
                            </div>
                            ${addlC > 0 ? `
                            <div style="display:flex;justify-content:space-between;">
                                <span>Additional Services</span>
                                <strong style="font-weight:600;color:#0f172a;">${fmtCents(addlC)}</strong>
                            </div>` : ''}
                            ${promoDiscC > 0 ? `
                            <div style="display:flex;justify-content:space-between;color:#047857;">
                                <span>Applied Promotion${discountLbl ? ` (${discountLbl})` : ''}</span>
                                <strong>−${fmtCents(promoDiscC)}</strong>
                            </div>` : ''}
                            ${taxExC > 0 ? `
                            <div style="display:flex;justify-content:space-between;color:#047857;">
                                <span>VAT Exemption</span>
                                <strong>−${fmtCents(taxExC)}</strong>
                            </div>` : (vatWaivedC > 0 ? `
                            <div style="display:flex;justify-content:space-between;color:#047857;">
                                <span>VAT Exemption (VAT-exclusive waived)</span>
                                <strong>${fmtCents(vatWaivedC)} waived</strong>
                            </div>` : '')}
                            ${statDiscC > 0 ? `
                            <div style="display:flex;justify-content:space-between;color:#047857;">
                                <span>Approved Statutory Discount</span>
                                <strong>−${fmtCents(statDiscC)}</strong>
                            </div>` : ''}
                            ${vatExemptSalesC > 0 ? `
                            <div style="display:flex;justify-content:space-between;font-size:11.5px;color:#64748b;">
                                <span>VAT-Exempt Sales</span>
                                <span>${fmtCents(vatExemptSalesC)}</span>
                            </div>` : ''}
                            ${modFeeC > 0 ? `
                            <div style="display:flex;justify-content:space-between;color:#92400e;">
                                <span>Modification Fee</span>
                                <strong>+${fmtCents(modFeeC)}</strong>
                            </div>` : ''}
                            ${reschFeeC > 0 ? `
                            <div style="display:flex;justify-content:space-between;color:#92400e;">
                                <span>Rescheduling Fee</span>
                                <strong>+${fmtCents(reschFeeC)}</strong>
                            </div>` : ''}
                            ${cancelSettleC > 0 ? `
                            <div style="display:flex;justify-content:space-between;color:#9f1239;">
                                <span>Cancellation Settlement Charge</span>
                                <strong>${fmtCents(cancelSettleC)}</strong>
                            </div>` : ''}
                            ${taxAddedC > 0 ? `
                            <div style="display:flex;justify-content:space-between;">
                                <span>Applicable Tax (${taxRate}%)</span>
                                <strong style="font-weight:600;color:#0f172a;">+${fmtCents(taxAddedC)}</strong>
                            </div>` : (taxAmtNum > 0 ? `
                            <div style="display:flex;justify-content:space-between;font-size:11.5px;color:#64748b;">
                                <span>VATable Sales: ₱${taxableAmt} · VAT (${taxRate}% included)</span>
                                <span>₱${taxAmt}</span>
                            </div>` : '')}

                            <div style="display:flex;justify-content:space-between;margin-top:4px;padding-top:6px;border-top:1px solid rgba(148,163,184,0.28);font-weight:700;color:#0f172a;">
                                <span>${isCancelled ? 'Final Settlement Total' : (finAdjustments.length > 0 ? 'Updated Booking Total' : 'Booking Total')}</span>
                                <strong>${fmtCents(bookingTotalC)}</strong>
                            </div>
                            ${(finAdjustments.length > 0 || origTotalC !== bookingTotalC) ? `
                            <div style="display:flex;justify-content:space-between;font-size:11.5px;color:#475569;">
                                <span>Original Booking Total</span>
                                <span>${fmtCents(origTotalC)}</span>
                            </div>` : ''}
                            ${reqDepC > 0 && reqDepC < bookingTotalC && !isCancelled ? `
                            <div style="display:flex;justify-content:space-between;color:#0369a1;font-size:12px;">
                                <span>Required Down Payment${downpaymentPct > 0 && downpaymentPct < 100 ? ` (${downpaymentPct}%)` : ''}</span>
                                <strong>${fmtCents(reqDepC)}</strong>
                            </div>` : ''}
                            <div style="display:flex;justify-content:space-between;color:#047857;">
                                <span>Verified Payments</span>
                                <strong>${fmtCents(verifiedPaidC)}</strong>
                            </div>
                            ${completedRefC > 0 ? `
                            <div style="display:flex;justify-content:space-between;color:#be123c;">
                                <span>Completed Refunds</span>
                                <strong>−${fmtCents(completedRefC)}</strong>
                            </div>
                            <div style="display:flex;justify-content:space-between;font-weight:600;color:#0f172a;">
                                <span>Net Payments</span>
                                <strong>${fmtCents(netPaidC)}</strong>
                            </div>` : ''}

                            <div style="display:flex;justify-content:space-between;align-items:baseline;margin-top:4px;padding-top:6px;border-top:1px solid rgba(148,163,184,0.28);">
                                <span style="font-size:14px;font-weight:800;color:${remBalC > 0 ? '#c2410c' : '#047857'};">Remaining Balance</span>
                                <strong style="font-size:15.5px;font-weight:800;color:${remBalC > 0 ? '#c2410c' : '#047857'};">${fmtCents(remBalC)}</strong>
                            </div>

                            ${addlDepC > 0 && !isCancelled ? `
                            <div style="display:flex;justify-content:space-between;color:#0369a1;font-weight:700;font-size:12px;">
                                <span>Additional Down Payment Required</span>
                                <strong>${fmtCents(addlDepC)}</strong>
                            </div>` : ''}
                            ${overpayC > 0 ? `
                            <div style="display:flex;justify-content:space-between;color:#7e22ce;font-weight:700;font-size:12.5px;">
                                <span>Overpayment (Customer Credit)</span>
                                <strong>${fmtCents(overpayC)}</strong>
                            </div>` : ''}
                            ${(finAdjustments.length > 0 || payTransactions.length > 1) ? `
                            <div style="margin-top:8px;padding-top:8px;border-top:1px dashed rgba(148,163,184,0.45);display:flex;flex-direction:column;gap:5px;font-size:11.5px;color:#334155;">
                                ${finAdjustments.length > 0 ? `
                                <div style="font-size:10.5px;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:#475569;">Financial Adjustments (${finAdjustments.length})</div>
                                ${finAdjustments.map((adj) => {
                                    const d = Number(adj.delta_centavos || 0);
                                    const pC = Number(adj.previous?.booking_total_centavos || 0);
                                    const uC = Number(adj.updated?.booking_total_centavos || 0);
                                    const sign = d >= 0 ? '+' : '−';
                                    const clr = d < 0 ? '#047857' : (d > 0 ? '#b45309' : '#475569');
                                    return `<div style="display:flex;justify-content:space-between;gap:8px;background:#ffffff;border:1px solid #e2e8f0;border-radius:7px;padding:4px 7px;">
                                        <div><strong>${escapeBookingHtml(adj.label || 'Adjustment')}</strong><div style="font-size:10.5px;color:#64748b;">${fmtCents(pC)} → ${fmtCents(uC)}${adj.reason ? ' · ' + escapeBookingHtml(adj.reason) : ''}</div></div>
                                        <strong style="color:${clr};white-space:nowrap;">${sign}${fmtCents(Math.abs(d))}</strong>
                                    </div>`;
                                }).join('')}` : ''}
                                ${payTransactions.length > 1 ? `
                                <div style="font-size:10.5px;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:#475569;margin-top:2px;">Payment Transactions (${payTransactions.length})</div>
                                ${payTransactions.map((tx) => {
                                    const amtC = Number(tx.collected_centavos || 0) > 0 ? Number(tx.collected_centavos) : Number(tx.amount_centavos || 0);
                                    const lbl = tx.kind === 'modification_deposit' ? 'Modification Deposit' : 'Reservation Payment';
                                    return `<div style="display:flex;justify-content:space-between;gap:8px;">
                                        <span>${lbl} (${escapeBookingHtml(String(tx.gateway || '').toUpperCase())}${tx.reference ? ' · ' + escapeBookingHtml(tx.reference) : ''})</span>
                                        <strong>${fmtCents(amtC)} · ${escapeBookingHtml(String(tx.status || '').replace(/_/g, ' '))}</strong>
                                    </div>`;
                                }).join('')}` : ''}
                            </div>` : ''}
                            ${refundDueC > 0 ? `
                            <div style="display:flex;justify-content:space-between;color:#b45309;font-weight:700;font-size:12.5px;">
                                <span>Refund Due</span>
                                <strong>${fmtCents(refundDueC)}</strong>
                            </div>` : ''}
                            ${pendingDiscounts.length > 0 ? `
                            <div style="margin-top:6px;padding:7px 9px;border-radius:8px;background:#fffbeb;border:1px solid #fde68a;font-size:11.5px;color:#92400e;">
                                <strong>Pending Discount (${pendingDiscounts.length})</strong> — Not yet deducted from Booking Total:
                                ${pendingDiscounts.map((pd) => {
                                    const matchedClaim = bookingDiscountClaims.find((c) => Number(c.id) === Number(pd.claim_id));
                                    const pdName = pd.name || matchedClaim?.name || 'Discount Claim';
                                    const pdHolder = pd.holder || matchedClaim?.holder || '';
                                    return `<div style="margin-top:2px;">• ${escapeBookingHtml(pdName)}${pdHolder ? ' (' + escapeBookingHtml(pdHolder) + ')' : ''}: ${pd.additional_savings_centavos !== null && pd.additional_savings_centavos !== undefined ? ('Est. additional savings ' + fmtCents(pd.additional_savings_centavos)) : 'Pending calculation basis review'}</div>`;
                                }).join('')}
                                ${projBalC !== null ? `<div style="margin-top:3px;font-weight:700;">Projected Remaining Balance after approval: ${fmtCents(projBalC)}</div>` : ''}
                            </div>` : ''}
                            ${payId ? `
                            <div class="d-flex justify-content-end mt-2">
                                <a href="/payments/${payId}" class="detail-inline-edit-btn text-decoration-none" style="background:#ffffff;">
                                    <i class="bi ${remBalC > 0 ? 'bi-cash-coin' : 'bi-receipt'}"></i> ${remBalC > 0 ? 'Collect / Verify Payment' : 'View Payment Details'}
                                </a>
                            </div>` : ''}
                        </div>
                    </div>`;
                    })()}
                `;

                const currentAddonsTotal = bookingActivities.reduce((s, a) => s + ((Number(a.price) || 0) * Math.max(1, Number(a.quantity || 1))), 0);
                window.__activeBookingMoney = {
                    bookingId: Number(id),
                    unitId: String(unitId || ''),
                    total: totalRaw,
                    paid: paidRaw,
                    balance: balanceRaw,
                    nights: Math.max(1, parseInt(nights || '1', 10) || 1),
                    hours: Math.max(1, hoursCount || 1),
                    isHourly: kind === 'Hourly',
                    isSpecial: type === 'special_resort',
                    unitPrice: currentUnitPrice,
                    unitHourPrice: currentUnitHourPrice,
                    currentAddonsTotal: currentAddonsTotal,
                    customAddonsTotal: customAddons.reduce((s, a) => s + ((Number(a.price) || 0) * Math.max(1, Number(a.quantity || 1))), 0),
                    extraHours: extraHours,
                    checkIn: checkin || date,
                    checkOut: checkout,
                };

                window.__guestsEditorTitle = `Edit Guests · ${ref}`;
                window.__guestsEditorSubtitle = `${name} · ${unit}`;
                window.__guestsEditorHtml = (canEditExclusive && bookingOpen) ? `
                    <form method="POST" action="${type === 'special_resort' ? `/bookings/${id}/exclusive` : `/bookings/${id}`}" class="detail-edit">
                        <input type="hidden" name="_token" value="${csrfToken}">
                        <input type="hidden" name="_method" value="PUT">
                        ${type === 'special_resort' ? `
                        <input type="hidden" name="check_in" value="${checkin || date}">
                        <input type="hidden" name="check_out" value="${checkout}">
                        <div class="manual-row">
                            <label>Guests</label>
                            <div>
                                <input type="number" name="guests_count" min="1" max="{{ \App\Models\CapacitySchedule::visitorCap() }}" value="${guests || 1}" class="form-control-clean detail-narrow" required aria-label="Number of guests">
                                <span class="manual-hint">Maximum {{ \App\Models\CapacitySchedule::visitorCap() }} guests for this exclusive booking.</span>
                            </div>
                        </div>
                        ` : `
                        <input type="hidden" name="guests_count" id="editGuestsTotalHidden" value="${adultsCount + childrenCount}">
                        <div class="manual-row manual-row-top">
                            <label>Guests</label>
                            <div>
                                <div class="manual-split">
                                    <div>
                                        <span class="manual-sub">Adults</span>
                                        <input type="number" name="adults" id="editGuestsAdults" min="1" max="${maxAdults}" value="${adultsCount}" class="form-control-clean" required aria-label="Adults" oninput="syncEditGuestsParty()">
                                    </div>
                                    <div>
                                        <span class="manual-sub">Children</span>
                                        <input type="number" name="children" id="editGuestsChildren" min="0" max="${Math.max(0, maxGuests - 1)}" value="${childrenCount}" class="form-control-clean" required aria-label="Children" oninput="syncEditGuestsParty()">
                                    </div>
                                </div>
                                <span class="manual-hint" id="editGuestsPartyHint">Total: ${adultsCount + childrenCount} ${(adultsCount + childrenCount) === 1 ? 'guest' : 'guests'} · Maximum ${maxGuests} guests (up to ${maxAdults} ${maxAdults === 1 ? 'adult' : 'adults'}).</span>
                            </div>
                        </div>
                        `}
                        <div class="manual-row detail-edit-foot">
                            <span class="detail-value">${type === 'special_resort' ? 'Updates the guest count' : 'Updates adults and children count'}</span>
                            <button type="submit" class="btn-ocean">Save Guests</button>
                        </div>
                    </form>
                ` : '';

                window.__notesEditorTitle = `Edit Notes · ${ref}`;
                window.__notesEditorSubtitle = `${name}`;
                window.__notesEditorHtml = (canEditExclusive && bookingOpen) ? `
                    <form method="POST" action="${type === 'special_resort' ? `/bookings/${id}/exclusive` : `/bookings/${id}`}" class="detail-edit">
                        <input type="hidden" name="_token" value="${csrfToken}">
                        <input type="hidden" name="_method" value="PUT">
                        ${type === 'special_resort' ? `<input type="hidden" name="check_in" value="${checkin || date}"><input type="hidden" name="check_out" value="${checkout}">` : ''}
                        <input type="hidden" name="guests_count" value="${guests || 1}">
                        <div class="manual-row manual-row-top">
                            <label>Notes</label>
                            <textarea name="special_requests" rows="4" class="form-control-clean" maxlength="1000" placeholder="Enter booking notes">${requests}</textarea>
                        </div>
                        <div class="manual-row detail-edit-foot">
                            <span class="detail-value">Updates the reservation notes</span>
                            <button type="submit" class="btn-ocean">Save Notes</button>
                        </div>
                    </form>
                ` : '';

                window.__stayEditorTitle = `Edit / Extend Stay · ${ref}`;
                window.__stayEditorSubtitle = `${name} · ${staySummary}`;
                window.__stayEditorHtml = (canEditExclusive && bookingOpen) ? `
                    <div class="detail-tabs" role="tablist">
                        <button type="button" class="detail-tab-btn is-active" data-editor-tab="stay-change" onclick="switchEditorPane('stay-change')">
                            <i class="bi bi-calendar-event"></i> Change Reservation
                        </button>
                        <button type="button" class="detail-tab-btn" data-editor-tab="stay-extend" onclick="switchEditorPane('stay-extend')">
                            <i class="bi bi-clock-history"></i> Extend Stay
                        </button>
                    </div>

                    <div class="detail-tab-pane is-active" data-editor-pane="stay-change">
                        <form method="POST" action="${type === 'special_resort' ? `/bookings/${id}/exclusive` : `/bookings/${id}`}" class="detail-edit">
                            <input type="hidden" name="_token" value="${csrfToken}">
                            <input type="hidden" name="_method" value="PUT">
                            <input type="hidden" name="guests_count" value="${guests || 1}">
                            ${kind === 'Hourly' ? `
                            <div class="manual-row">
                                <label>Date &amp; start</label>
                                <div class="manual-split">
                                    <input type="date" name="booking_date" value="${date}" class="form-control-clean" aria-label="Booking date" required>
                                    <input type="time" name="hour_start" value="${hourStart}" class="form-control-clean" aria-label="Start time">
                                </div>
                            </div>
                            <div class="manual-row">
                                <label>Duration</label>
                                <select name="hours_count" class="form-select-clean detail-narrow" aria-label="Hours" onchange="recalcEditorPreview(this)">
                                    ${[1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12].map(h => `<option value="${h}" ${hoursCount === h ? 'selected' : ''}>${h} ${h === 1 ? 'hour' : 'hours'}</option>`).join('')}
                                </select>
                            </div>` : `
                            <div class="manual-row manual-row-top">
                                <label>Stay dates</label>
                                <div class="ndp-wrap">
                                    <div class="ndp" data-ndp="editor-change">
                                        <div class="ndp-fields">
                                            <button type="button" class="ndp-field" data-part="in" aria-haspopup="dialog" aria-expanded="false" aria-label="Check-in">
                                                <span class="ndp-field-text">${mbPretty(checkin || date)}</span>
                                                <i class="bi bi-calendar3" aria-hidden="true"></i>
                                            </button>
                                            <button type="button" class="ndp-field" data-part="out" aria-haspopup="dialog" aria-expanded="false" aria-label="Check-out">
                                                <span class="ndp-field-text">${mbPretty(checkout)}</span>
                                                <i class="bi bi-calendar3" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                        <input type="hidden" name="check_in" class="js-ed-in${type === 'special_resort' ? ' js-ex-in' : ''}" value="${checkin || date}" required>
                                        <input type="hidden" name="check_out" class="js-ed-out${type === 'special_resort' ? ' js-ex-out' : ''}" value="${checkout}" required>
                                        <div class="ndp-pop" hidden>
                                            <div class="ndp-head">
                                                <div class="ndp-head-selects">
                                                    <select class="ndp-month" aria-label="Month"></select>
                                                    <select class="ndp-year" aria-label="Year"></select>
                                                </div>
                                                <div class="ndp-arrows">
                                                    <button type="button" class="ndp-nav" data-nav="-1" aria-label="Previous month"><i class="bi bi-chevron-left"></i></button>
                                                    <button type="button" class="ndp-nav" data-nav="1" aria-label="Next month"><i class="bi bi-chevron-right"></i></button>
                                                </div>
                                            </div>
                                            <div class="ndp-grid"></div>
                                        </div>
                                    </div>
                                    <span class="manual-hint">Blurred dates are already booked and cannot be selected.</span>
                                </div>
                            </div>`}
                            <div class="detail-calc-box js-editor-calc" data-calc-mode="stay-change">
                                <div class="detail-calc-row">
                                    <span>Current Booking Total</span>
                                    <strong class="js-calc-current">₱0.00</strong>
                                </div>
                                <div class="detail-calc-row is-added js-calc-diff-row" style="display:none;">
                                    <span>Added / Price Change</span>
                                    <strong class="js-calc-diff">+₱0.00</strong>
                                </div>
                                <div class="detail-calc-row">
                                    <span>New Booking Total</span>
                                    <strong class="js-calc-new">₱0.00</strong>
                                </div>
                                <div class="detail-calc-row is-paid">
                                    <span>Already Paid by Client</span>
                                    <strong class="js-calc-paid">₱0.00</strong>
                                </div>
                                <div class="detail-calc-row is-due js-calc-due-row">
                                    <span>Estimated Remaining Balance</span>
                                    <strong class="js-calc-due">₱0.00</strong>
                                </div>
                            </div>
                            <div class="manual-row detail-edit-foot">
                                <span class="detail-value">Estimate only — final discounts, fees &amp; taxes are confirmed on save</span>
                                <button type="submit" class="btn-ocean">Save Changes</button>
                            </div>
                        </form>
                    </div>

                    <div class="detail-tab-pane" data-editor-pane="stay-extend">
                        <form method="POST" action="${type === 'special_resort' ? `/bookings/${id}/exclusive` : `/bookings/${id}`}" class="detail-edit">
                            <input type="hidden" name="_token" value="${csrfToken}">
                            <input type="hidden" name="_method" value="PUT">
                            <input type="hidden" name="guests_count" value="${guests || 1}">
                            ${kind === 'Hourly' ? `
                            <div class="manual-row">
                                <label>Extra hours</label>
                                <select name="extra_hours" class="form-select-clean detail-narrow" aria-label="Extra hours" onchange="recalcEditorPreview(this)">
                                    ${[1, 2, 3, 4, 5, 6, 8, 10, 12].map(h => `<option value="${h}" ${extraHours === h ? 'selected' : ''}>+${h} ${h === 1 ? 'extra hour' : 'extra hours'}</option>`).join('')}
                                </select>
                            </div>` : `
                            <div class="manual-row manual-row-top">
                                <label>Extend until</label>
                                <div class="ndp-wrap">
                                    <div class="ndp" data-ndp="editor-extend">
                                        <div class="ndp-fields" style="grid-template-columns:1fr;">
                                            <button type="button" class="ndp-field" data-part="out" aria-haspopup="dialog" aria-expanded="false" aria-label="New check-out date">
                                                <span class="ndp-field-text">${mbPretty(checkout)}</span>
                                                <i class="bi bi-calendar3" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                        <input type="hidden" name="check_in" class="js-ed-ext-in" value="${checkin || date}" required>
                                        <input type="hidden" name="check_out" class="js-ed-ext-out${type === 'special_resort' ? ' js-ex-out' : ''}" value="${checkout}" required>
                                        <div class="ndp-pop" hidden>
                                            <div class="ndp-head">
                                                <div class="ndp-head-selects">
                                                    <select class="ndp-month" aria-label="Month"></select>
                                                    <select class="ndp-year" aria-label="Year"></select>
                                                </div>
                                                <div class="ndp-arrows">
                                                    <button type="button" class="ndp-nav" data-nav="-1" aria-label="Previous month"><i class="bi bi-chevron-left"></i></button>
                                                    <button type="button" class="ndp-nav" data-nav="1" aria-label="Next month"><i class="bi bi-chevron-right"></i></button>
                                                </div>
                                            </div>
                                            <div class="ndp-grid"></div>
                                        </div>
                                    </div>
                                    <span class="manual-hint">Blurred dates are already booked by another reservation.</span>
                                </div>
                            </div>
                            <div class="manual-row">
                                <label>Extra time</label>
                                <div class="manual-split">
                                    <select name="extra_hours" class="form-select-clean" aria-label="Extra hours" onchange="recalcEditorPreview(this)">
                                        ${[0, 1, 2, 3, 4, 5, 6, 8, 10, 12].map(h => `<option value="${h}" ${extraHours === h ? 'selected' : ''}>${h === 0 ? 'No extra hours' : '+' + h + (h === 1 ? ' extra hour' : ' extra hours')}</option>`).join('')}
                                    </select>
                                    <input type="time" name="effective_check_out_time" value="${effOut}" class="form-control-clean" aria-label="Extended check-out time">
                                </div>
                            </div>`}
                            <div class="detail-calc-box js-editor-calc" data-calc-mode="stay-extend">
                                <div class="detail-calc-row">
                                    <span>Current Booking Total</span>
                                    <strong class="js-calc-current">₱0.00</strong>
                                </div>
                                <div class="detail-calc-row is-added js-calc-diff-row" style="display:none;">
                                    <span>Added / Price Change</span>
                                    <strong class="js-calc-diff">+₱0.00</strong>
                                </div>
                                <div class="detail-calc-row">
                                    <span>New Booking Total</span>
                                    <strong class="js-calc-new">₱0.00</strong>
                                </div>
                                <div class="detail-calc-row is-paid">
                                    <span>Already Paid by Client</span>
                                    <strong class="js-calc-paid">₱0.00</strong>
                                </div>
                                <div class="detail-calc-row is-due js-calc-due-row">
                                    <span>Client Needs to Pay (Balance)</span>
                                    <strong class="js-calc-due">₱0.00</strong>
                                </div>
                            </div>
                            <div class="manual-row detail-edit-foot">
                                <span class="detail-value">Total &amp; 12% VAT recalculate automatically</span>
                                <button type="submit" class="btn-ocean">Extend &amp; Notify Guest</button>
                            </div>
                        </form>
                    </div>
                ` : '';

                window.__editorTitle = `Edit Booking · ${ref}`;
                window.__editorSubtitle = `${name} · ${unit}`;
                window.__editorHtml = `
                    <div class="detail-tabs" role="tablist">
                        ${(canEditExclusive && bookingOpen) ? `
                        <button type="button" class="detail-tab-btn is-active" data-editor-tab="edit" onclick="switchEditorPane('edit')">
                            <i class="bi bi-pencil-square"></i> Change Room / Cottage
                        </button>` : ''}
                        ${canCreateBooking ? `
                        <button type="button" class="detail-tab-btn ${(canEditExclusive && bookingOpen) ? '' : 'is-active'}" data-editor-tab="add" onclick="switchEditorPane('add')">
                            <i class="bi bi-plus-circle"></i> Add New Room / Cottage
                        </button>` : ''}
                    </div>

                    ${(canEditExclusive && bookingOpen) ? `
                    <div class="detail-tab-pane is-active" data-editor-pane="edit">
                        ${type === 'special_resort' ? `
                        <form method="POST" action="/bookings/${id}/exclusive" class="detail-edit">
                            <input type="hidden" name="_token" value="${csrfToken}">
                            <input type="hidden" name="_method" value="PUT">
                            <input type="hidden" name="sync_activities" value="1">
                            <input type="hidden" name="check_in" value="${checkin || date}">
                            <input type="hidden" name="check_out" value="${checkout}">
                            <input type="hidden" name="guests_count" value="${guests || 1}">
                            <div class="manual-row">
                                <label>Booked</label>
                                <span class="detail-value"><strong>${unit}</strong></span>
                            </div>
                            @if($editActivitiesList->isNotEmpty())
                            <div class="manual-row manual-row-top">
                                <label>Activities</label>
                                <div class="detail-act-dropdown" data-placeholder="Select activities">
                                    <button type="button" class="detail-act-trigger" aria-expanded="false" onclick="toggleDetailActDropdown(this)">
                                        <span class="detail-act-trigger-text is-placeholder">Select activities</span>
                                        <i class="bi bi-chevron-down"></i>
                                    </button>
                                    <div class="detail-act-menu">
                                        @foreach($editActivitiesList as $actOpt)
                                            <label class="detail-act-item" data-act-title="{{ $actOpt->title }}">
                                                <input type="checkbox" name="activity_ids[]" value="{{ $actOpt->id }}" data-price="{{ (float) $actOpt->price }}" ${bookingActivityIds.includes({{ $actOpt->id }}) ? 'checked' : ''} onchange="syncDetailActSummary(this)">
                                                <span class="detail-act-item-name">{{ $actOpt->title }}</span>
                                                <span class="detail-act-item-price">₱{{ number_format((float) $actOpt->price, 0) }}</span>
                                                <input type="number" name="activity_quantities[{{ $actOpt->id }}]" class="detail-activity-qty" min="1" max="50" value="${activityQtyMap[{{ $actOpt->id }}] || 1}" aria-label="Quantity" onclick="event.stopPropagation()" oninput="syncDetailActSummary(this)">
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            @endif
                            <div class="detail-calc-box js-editor-calc" data-calc-mode="change-unit">
                                <div class="detail-calc-row">
                                    <span>Current Booking Total</span>
                                    <strong class="js-calc-current">₱0.00</strong>
                                </div>
                                <div class="detail-calc-row is-added js-calc-diff-row" style="display:none;">
                                    <span>Added / Price Change</span>
                                    <strong class="js-calc-diff">+₱0.00</strong>
                                </div>
                                <div class="detail-calc-row">
                                    <span>New Booking Total</span>
                                    <strong class="js-calc-new">₱0.00</strong>
                                </div>
                                <div class="detail-calc-row is-paid">
                                    <span>Already Paid by Client</span>
                                    <strong class="js-calc-paid">₱0.00</strong>
                                </div>
                                <div class="detail-calc-row is-due js-calc-due-row">
                                    <span>Estimated Remaining Balance</span>
                                    <strong class="js-calc-due">₱0.00</strong>
                                </div>
                            </div>
                            <div class="manual-row detail-edit-foot">
                                <span class="detail-value">Estimate only — final discounts, fees &amp; taxes are confirmed on save</span>
                                <button type="submit" class="btn-ocean">Save Changes</button>
                            </div>
                        </form>
                        ` : `
                        <form method="POST" action="/bookings/${id}" class="detail-edit">
                            <input type="hidden" name="_token" value="${csrfToken}">
                            <input type="hidden" name="_method" value="PUT">
                            <input type="hidden" name="sync_activities" value="1">
                            <input type="hidden" name="guests_count" value="${guests || 1}">
                            <div class="manual-row manual-row-top">
                                <label>Room</label>
                                <div class="detail-act-dropdown" data-placeholder="Select room">
                                    <button type="button" class="detail-act-trigger" aria-expanded="false" onclick="toggleDetailActDropdown(this)">
                                        <span class="detail-act-trigger-text is-placeholder">Select room</span>
                                        <i class="bi bi-chevron-down"></i>
                                    </button>
                                    <div class="detail-act-menu">
                                        @foreach($upgradeRooms as $uOpt)
                                            <label class="detail-act-item" data-unit-id="{{ $uOpt->id }}" data-avail="{{ $uOpt->is_available ? '1' : '0' }}" data-status-label="{{ $uOpt->statusLabel() }}" data-act-title="{{ $uOpt->unit_number }} · {{ $uOpt->variant_label }}">
                                                <input type="radio" name="accommodation_unit_id" value="{{ $uOpt->id }}" data-price="{{ (float) $uOpt->price_per_night }}" ${String(unitId) === '{{ $uOpt->id }}' ? 'checked' : ''} onchange="syncDetailActSummary(this)">
                                                <span class="detail-act-item-name">{{ $uOpt->unit_number }} · {{ $uOpt->variant_label }}{{ !$uOpt->is_available ? ' — ' . $uOpt->statusLabel() : '' }}</span>
                                                <span class="detail-act-item-price">₱{{ number_format((float) $uOpt->price_per_night, 0) }}/night</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            <div class="manual-row manual-row-top">
                                <label>Cottage</label>
                                <div class="detail-act-dropdown" data-placeholder="Select cottage">
                                    <button type="button" class="detail-act-trigger" aria-expanded="false" onclick="toggleDetailActDropdown(this)">
                                        <span class="detail-act-trigger-text is-placeholder">Select cottage</span>
                                        <i class="bi bi-chevron-down"></i>
                                    </button>
                                    <div class="detail-act-menu">
                                        @foreach($upgradeCottages as $uOpt)
                                            <label class="detail-act-item" data-unit-id="{{ $uOpt->id }}" data-avail="{{ $uOpt->is_available ? '1' : '0' }}" data-status-label="{{ $uOpt->statusLabel() }}" data-act-title="{{ $uOpt->unit_number }} · {{ $uOpt->variant_label }}">
                                                <input type="radio" name="accommodation_unit_id" value="{{ $uOpt->id }}" data-price="{{ (float) $uOpt->price_per_night }}" ${String(unitId) === '{{ $uOpt->id }}' ? 'checked' : ''} onchange="syncDetailActSummary(this)">
                                                <span class="detail-act-item-name">{{ $uOpt->unit_number }} · {{ $uOpt->variant_label }}{{ !$uOpt->is_available ? ' — ' . $uOpt->statusLabel() : '' }}</span>
                                                <span class="detail-act-item-price">₱{{ number_format((float) $uOpt->price_per_night, 0) }}/day</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            @if($editActivitiesList->isNotEmpty())
                            <div class="manual-row manual-row-top">
                                <label>Activities</label>
                                <div class="detail-act-dropdown" data-placeholder="Select activities">
                                    <button type="button" class="detail-act-trigger" aria-expanded="false" onclick="toggleDetailActDropdown(this)">
                                        <span class="detail-act-trigger-text is-placeholder">Select activities</span>
                                        <i class="bi bi-chevron-down"></i>
                                    </button>
                                    <div class="detail-act-menu">
                                        @foreach($editActivitiesList as $actOpt)
                                            <label class="detail-act-item" data-act-title="{{ $actOpt->title }}">
                                                <input type="checkbox" name="activity_ids[]" value="{{ $actOpt->id }}" data-price="{{ (float) $actOpt->price }}" ${bookingActivityIds.includes({{ $actOpt->id }}) ? 'checked' : ''} onchange="syncDetailActSummary(this)">
                                                <span class="detail-act-item-name">{{ $actOpt->title }}</span>
                                                <span class="detail-act-item-price">₱{{ number_format((float) $actOpt->price, 0) }}</span>
                                                <input type="number" name="activity_quantities[{{ $actOpt->id }}]" class="detail-activity-qty" min="1" max="50" value="${activityQtyMap[{{ $actOpt->id }}] || 1}" aria-label="Quantity" onclick="event.stopPropagation()" oninput="syncDetailActSummary(this)">
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            @endif
                            <div class="detail-calc-box js-editor-calc" data-calc-mode="change-unit">
                                <div class="detail-calc-row">
                                    <span>Current Booking Total</span>
                                    <strong class="js-calc-current">₱0.00</strong>
                                </div>
                                <div class="detail-calc-row is-added js-calc-diff-row" style="display:none;">
                                    <span>Added / Price Change</span>
                                    <strong class="js-calc-diff">+₱0.00</strong>
                                </div>
                                <div class="detail-calc-row">
                                    <span>New Booking Total</span>
                                    <strong class="js-calc-new">₱0.00</strong>
                                </div>
                                <div class="detail-calc-row is-paid">
                                    <span>Already Paid by Client</span>
                                    <strong class="js-calc-paid">₱0.00</strong>
                                </div>
                                <div class="detail-calc-row is-due js-calc-due-row">
                                    <span>Estimated Remaining Balance</span>
                                    <strong class="js-calc-due">₱0.00</strong>
                                </div>
                            </div>
                            <div class="manual-row detail-edit-foot">
                                <span class="detail-value">Estimate only — final discounts, fees &amp; taxes are confirmed on save</span>
                                <button type="submit" class="btn-ocean">Save Changes</button>
                            </div>
                        </form>
                        `}
                    </div>` : ''}

                    ${canCreateBooking ? `
                    <div class="detail-tab-pane ${(canEditExclusive && bookingOpen) ? '' : 'is-active'}" data-editor-pane="add">
                        <form method="POST" action="/bookings/${id}/add-items" class="detail-edit" onsubmit="return validateAddUnitsForm(this)">
                            <input type="hidden" name="_token" value="${csrfToken}">
                            <div class="manual-row manual-row-top">
                                <label>Room</label>
                                <div class="detail-act-dropdown" data-placeholder="Select rooms">
                                    <button type="button" class="detail-act-trigger" aria-expanded="false" onclick="toggleDetailActDropdown(this)">
                                        <span class="detail-act-trigger-text is-placeholder">Select rooms</span>
                                        <i class="bi bi-chevron-down"></i>
                                    </button>
                                    <div class="detail-act-menu">
                                        @foreach($openRoomsForAdd as $uAdd)
                                            <label class="detail-act-item" data-unit-id="{{ $uAdd->id }}" data-avail="{{ $uAdd->is_available ? '1' : '0' }}" data-status-label="{{ $uAdd->statusLabel() }}" data-act-title="{{ $uAdd->unit_number }} · {{ $uAdd->variant_label }}">
                                                <input type="checkbox" name="accommodation_unit_ids[]" value="{{ $uAdd->id }}" data-price="{{ (float) $uAdd->price_per_night }}" onchange="syncDetailActSummary(this)">
                                                <span class="detail-act-item-name">{{ $uAdd->unit_number }} · {{ $uAdd->variant_label }}</span>
                                                <span class="detail-act-item-price">₱{{ number_format((float) $uAdd->price_per_night, 0) }}/night</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            <div class="manual-row manual-row-top">
                                <label>Cottage</label>
                                <div>
                                    <div class="detail-act-dropdown" data-placeholder="Select cottages">
                                        <button type="button" class="detail-act-trigger" aria-expanded="false" onclick="toggleDetailActDropdown(this)">
                                            <span class="detail-act-trigger-text is-placeholder">Select cottages</span>
                                            <i class="bi bi-chevron-down"></i>
                                        </button>
                                        <div class="detail-act-menu">
                                            @foreach($openCottagesForAdd as $uAdd)
                                                <label class="detail-act-item" data-unit-id="{{ $uAdd->id }}" data-avail="{{ $uAdd->is_available ? '1' : '0' }}" data-status-label="{{ $uAdd->statusLabel() }}" data-act-title="{{ $uAdd->unit_number }} · {{ $uAdd->variant_label }}">
                                                    <input type="checkbox" name="accommodation_unit_ids[]" value="{{ $uAdd->id }}" data-price="{{ (float) $uAdd->price_per_night }}" onchange="syncDetailActSummary(this)">
                                                    <span class="detail-act-item-name">{{ $uAdd->unit_number }} · {{ $uAdd->variant_label }}</span>
                                                    <span class="detail-act-item-price">₱{{ number_format((float) $uAdd->price_per_night, 0) }}/day</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </div>
                                    <span class="manual-hint text-danger js-add-unit-err" hidden>Select at least one room, cottage, or activity.</span>
                                </div>
                            </div>
                            @if($editActivitiesList->isNotEmpty())
                            <div class="manual-row manual-row-top">
                                <label>Activities</label>
                                <div class="detail-act-dropdown" data-placeholder="Select activities">
                                    <button type="button" class="detail-act-trigger" aria-expanded="false" onclick="toggleDetailActDropdown(this)">
                                        <span class="detail-act-trigger-text is-placeholder">Select activities</span>
                                        <i class="bi bi-chevron-down"></i>
                                    </button>
                                    <div class="detail-act-menu">
                                        @foreach($editActivitiesList as $actOpt)
                                            <label class="detail-act-item" data-act-title="{{ $actOpt->title }}">
                                                <input type="checkbox" name="activity_ids[]" value="{{ $actOpt->id }}" data-price="{{ (float) $actOpt->price }}" onchange="syncDetailActSummary(this)">
                                                <span class="detail-act-item-name">{{ $actOpt->title }}</span>
                                                <span class="detail-act-item-price">₱{{ number_format((float) $actOpt->price, 0) }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            @endif
                            <div class="detail-calc-box js-editor-calc" data-calc-mode="add-items">
                                <div class="detail-calc-row">
                                    <span>Current Booking Total</span>
                                    <strong class="js-calc-current">₱0.00</strong>
                                </div>
                                <div class="detail-calc-row is-added js-calc-diff-row" style="display:none;">
                                    <span>Added / Price Change</span>
                                    <strong class="js-calc-diff">+₱0.00</strong>
                                </div>
                                <div class="detail-calc-row">
                                    <span>New Booking Total</span>
                                    <strong class="js-calc-new">₱0.00</strong>
                                </div>
                                <div class="detail-calc-row is-paid">
                                    <span>Already Paid by Client</span>
                                    <strong class="js-calc-paid">₱0.00</strong>
                                </div>
                                <div class="detail-calc-row is-due js-calc-due-row">
                                    <span>Client Needs to Pay (Balance)</span>
                                    <strong class="js-calc-due">₱0.00</strong>
                                </div>
                            </div>
                            <div class="manual-row detail-edit-foot">
                                <span class="detail-value">Linked to <strong>${name}</strong></span>
                                <button type="submit" class="btn-ocean"><i class="bi bi-plus-circle me-1"></i>Add Room / Cottage</button>
                            </div>
                        </form>
                    </div>` : ''}
                `;

                document.querySelectorAll('#bookingDetailsContent .detail-act-dropdown').forEach(dd => syncDetailActSummary(dd));
                switchDetailTab('overview');
                const modalObj = bootstrap.Modal.getOrCreateInstance(document.getElementById('bookingDetailModal'));
                modalObj.show();
                bindExclusivePreview(document.getElementById('bookingDetailsContent'));
                if (window.AdminRev && typeof window.AdminRev.bindDiscountClaimApprovalForm === 'function') {
                    document.querySelectorAll('#bookingDetailsContent form[data-tbr-claim-approve="1"]').forEach(function (f) {
                        window.AdminRev.bindDiscountClaimApprovalForm(f);
                    });
                }
                if (window.AdminRev && typeof window.AdminRev.bindDiscountClaimDeclineWidget === 'function') {
                    document.querySelectorAll('#bookingDetailsContent [data-tbr-claim-card="1"]').forEach(function (card) {
                        window.AdminRev.bindDiscountClaimDeclineWidget(card);
                    });
                }
            }

            function exclusiveNightlyRate() {
                return {{ (float) ($exclusiveNightlyRate ?? 0) }};
            }
            function exclusiveNights(checkIn, checkOut) {
                const inn = new Date(checkIn);
                const out = new Date(checkOut);
                if (!checkIn || !checkOut || Number.isNaN(inn.getTime()) || Number.isNaN(out.getTime()) || out <= inn) return 1;
                return Math.round((out - inn) / 86400000);
            }
            function previewExclusiveTotal() {
                const inn = document.getElementById('exclusiveCheckIn')?.value;
                const out = document.getElementById('exclusiveCheckOut')?.value;
                const node = document.getElementById('exclusiveCreateTotal');
                if (!node) return;
                const nights = exclusiveNights(inn, out);
                node.textContent = '₱' + (exclusiveNightlyRate() * nights).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                const nightsNode = document.getElementById('exclusiveCreateNights');
                if (nightsNode) nightsNode.textContent = `${nights} night${nights === 1 ? '' : 's'}`;
            }
            function syncExclusiveCheckoutMin() {
                const inn = document.getElementById('exclusiveCheckIn');
                const out = document.getElementById('exclusiveCheckOut');
                if (!inn?.value || !out) return;
                const next = mbAddDays(inn.value, 1);
                if (!out.value || out.value <= inn.value) out.value = next;
            }

            const MB_EXCLUSIVE_BLOCKED = @json($exclusiveBlockedRanges ?? []);
            const MB_FULL_RESORT = @json($fullResortRanges ?? []);
            const MB_UNIT_RANGES = @json($unitBookedRanges ?? []);
            const NDP_MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

            function mbIso(date) {
                return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
            }
            function mbPretty(iso) {
                if (!iso) return 'Select date';
                const [y, m, d] = iso.split('-');
                if (!y || !m || !d) return iso;
                return `${String(m).padStart(2, '0')}/${String(d).padStart(2, '0')}/${y}`;
            }
            function mbNightBlocked(day, ranges) {
                return (ranges || []).some((r) => r.check_in <= day && day < r.check_out);
            }
            function mbRangeClash(inn, out, ranges) {
                return !!(inn && out && (ranges || []).some((r) => r.check_in < out && r.check_out > inn));
            }
            function mbAddDays(iso, days) {
                const d = new Date(iso + 'T12:00:00');
                d.setDate(d.getDate() + days);
                return mbIso(d);
            }
            function mbNextOpenNight(fromIso, ranges, maxLook = 400) {
                let day = fromIso;
                for (let i = 0; i < maxLook; i++) {
                    if (!mbNightBlocked(day, ranges)) return day;
                    day = mbAddDays(day, 1);
                }
                return fromIso;
            }
            function manualBlockedRanges() {
                const ranges = [...MB_FULL_RESORT];
                document.querySelectorAll('#manualBookingForm input[name="accommodation_unit_ids[]"]:checked').forEach((el) => {
                    (MB_UNIT_RANGES[String(el.value)] || []).forEach((r) => ranges.push(r));
                });
                return ranges;
            }

            function createNativeLookStayPicker(root, options) {
                if (!root) return null;
                const inInput = root.querySelector(options.inSelector);
                const outInput = root.querySelector(options.outSelector);
                const pop = root.querySelector('.ndp-pop');
                const grid = root.querySelector('.ndp-grid');
                const monthSel = root.querySelector('.ndp-month');
                const yearSel = root.querySelector('.ndp-year');
                const fields = {
                    in: root.querySelector('.ndp-field[data-part="in"]'),
                    out: root.querySelector('.ndp-field[data-part="out"]'),
                };
                const today = new Date(); today.setHours(0, 0, 0, 0);
                const maxDate = new Date(today.getFullYear() + 1, today.getMonth(), today.getDate());
                const minMonth = new Date(today.getFullYear(), today.getMonth(), 1);
                const maxMonth = new Date(maxDate.getFullYear(), maxDate.getMonth(), 1);
                const todayIso = mbIso(today);
                const maxIso = mbIso(maxDate);
                let cursor = new Date(today.getFullYear(), today.getMonth(), 1);
                let active = null;
                let ranges = options.rangesProvider ? options.rangesProvider() : (options.ranges || []);

                const clampCursor = () => {
                    if (cursor < minMonth) cursor = new Date(minMonth.getTime());
                    if (cursor > maxMonth) cursor = new Date(maxMonth.getTime());
                };

                const fillMonthsForYear = (year) => {
                    const startM = year === today.getFullYear() ? today.getMonth() : 0;
                    const endM = year === maxDate.getFullYear() ? maxDate.getMonth() : 11;
                    monthSel.innerHTML = NDP_MONTHS
                        .map((name, i) => (i >= startM && i <= endM) ? `<option value="${i}">${name}</option>` : '')
                        .join('');
                };

                const fillSelects = () => {
                    const years = [];
                    for (let y = today.getFullYear(); y <= maxDate.getFullYear(); y++) years.push(y);
                    yearSel.innerHTML = years.map((y) => `<option value="${y}">${y}</option>`).join('');
                    fillMonthsForYear(cursor.getFullYear());
                };
                fillSelects();

                const paintFields = () => {
                    const inText = fields.in?.querySelector('.ndp-field-text');
                    const outText = fields.out?.querySelector('.ndp-field-text');
                    if (inText) inText.textContent = mbPretty(inInput.value);
                    if (outText) outText.textContent = mbPretty(outInput.value);
                    Object.entries(fields).forEach(([part, btn]) => {
                        if (!btn) return;
                        const open = active === part && !pop.hidden;
                        btn.classList.toggle('is-open', open);
                        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                    });
                };

                const ensureValid = () => {
                    ranges = options.rangesProvider ? options.rangesProvider() : ranges;
                    let inn = inInput.value || todayIso;
                    if (inn < todayIso || mbNightBlocked(inn, ranges)) inn = mbNextOpenNight(inn < todayIso ? todayIso : inn, ranges);
                    let out = outInput.value || mbAddDays(inn, 1);
                    if (out <= inn || mbRangeClash(inn, out, ranges)) {
                        out = mbAddDays(inn, 1);
                        while (mbRangeClash(inn, out, ranges) && out < mbAddDays(inn, 90)) out = mbAddDays(out, 1);
                    }
                    inInput.value = inn;
                    outInput.value = out;
                    paintFields();
                };

                const close = () => {
                    pop.hidden = true;
                    active = null;
                    paintFields();
                };

                const draw = () => {
                    ranges = options.rangesProvider ? options.rangesProvider() : ranges;
                    clampCursor();
                    fillMonthsForYear(cursor.getFullYear());
                    monthSel.value = String(cursor.getMonth());
                    yearSel.value = String(cursor.getFullYear());
                    const names = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];
                    grid.innerHTML = names.map((n) => `<div class="ndp-dow">${n}</div>`).join('');
                    const first = new Date(cursor.getFullYear(), cursor.getMonth(), 1);
                    const daysInMonth = new Date(cursor.getFullYear(), cursor.getMonth() + 1, 0).getDate();
                    const startPad = first.getDay();
                    const prevDays = new Date(cursor.getFullYear(), cursor.getMonth(), 0).getDate();
                    const inn = inInput.value;
                    const out = outInput.value;
                    const cells = [];
                    for (let i = startPad - 1; i >= 0; i--) {
                        cells.push({ day: prevDays - i, muted: true, date: new Date(cursor.getFullYear(), cursor.getMonth() - 1, prevDays - i) });
                    }
                    for (let day = 1; day <= daysInMonth; day++) {
                        cells.push({ day, muted: false, date: new Date(cursor.getFullYear(), cursor.getMonth(), day) });
                    }
                    let nextDay = 1;
                    while (cells.length % 7 !== 0) {
                        cells.push({ day: nextDay, muted: true, date: new Date(cursor.getFullYear(), cursor.getMonth() + 1, nextDay) });
                        nextDay += 1;
                    }
                    cells.forEach((cell) => {
                        const key = mbIso(cell.date);
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'ndp-day';
                        btn.textContent = String(cell.day);
                        if (cell.muted) btn.classList.add('is-muted');
                        const past = cell.date < today || cell.date > maxDate;
                        const locked = active === 'out' && inn && key <= inn;
                        const booked = !past && !locked && (
                            active === 'out' && inn ? mbRangeClash(inn, key, ranges) : mbNightBlocked(key, ranges)
                        );
                        if (key === todayIso) btn.classList.add('is-today');
                        if ((active === 'in' && key === inn) || (active === 'out' && key === out) || (!active && key === inn)) btn.classList.add('is-selected');
                        if (inn && out && key > inn && key < out) btn.classList.add('is-in-range');
                        if (past) { btn.classList.add('is-past'); btn.disabled = true; }
                        else if (locked) { btn.classList.add('is-locked'); btn.disabled = true; }
                        else if (booked) {
                            btn.classList.add('is-booked');
                            btn.disabled = true;
                            btn.title = 'Already booked';
                        } else {
                            btn.addEventListener('click', () => pick(key));
                        }
                        grid.appendChild(btn);
                    });
                    const prevBtn = root.querySelector('.ndp-nav[data-nav="-1"]');
                    if (prevBtn) prevBtn.disabled = cursor <= new Date(today.getFullYear(), today.getMonth(), 1);
                    const nextBtn = root.querySelector('.ndp-nav[data-nav="1"]');
                    if (nextBtn) nextBtn.disabled = cursor >= new Date(today.getFullYear() + 1, today.getMonth(), 1);
                };

                const pick = (key) => {
                    if (active === 'out') {
                        outInput.value = key;
                        close();
                        options.onChange?.();
                        return;
                    }
                    inInput.value = key;
                    if (!outInput.value || outInput.value <= key || mbRangeClash(key, outInput.value, ranges)) {
                        let next = mbAddDays(key, 1);
                        while (mbRangeClash(key, next, ranges) && next < mbAddDays(key, 90)) next = mbAddDays(next, 1);
                        outInput.value = next;
                    }
                    paintFields();
                    if (root.classList.contains('is-hourly')) {
                        close();
                        options.onChange?.();
                        return;
                    }
                    active = 'out';
                    draw();
                    paintFields();
                    options.onChange?.();
                };

                const open = (part) => {
                    ranges = options.rangesProvider ? options.rangesProvider() : ranges;
                    active = part;
                    const seed = (part === 'out' ? outInput.value : inInput.value) || todayIso;
                    const [y, m] = seed.split('-').map(Number);
                    cursor = new Date(y, m - 1, 1);
                    pop.hidden = false;
                    draw();
                    paintFields();
                };

                root.querySelectorAll('.ndp-field').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const part = btn.dataset.part;
                        if (active === part && !pop.hidden) close();
                        else open(part);
                    });
                });
                root.querySelectorAll('.ndp-nav').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        cursor = new Date(cursor.getFullYear(), cursor.getMonth() + Number(btn.dataset.nav), 1);
                        draw();
                    });
                });
                monthSel.addEventListener('change', () => {
                    cursor = new Date(Number(yearSel.value), Number(monthSel.value), 1);
                    draw();
                });
                yearSel.addEventListener('change', () => {
                    cursor = new Date(Number(yearSel.value), Number(monthSel.value), 1);
                    draw();
                });
                document.addEventListener('click', (event) => {
                    if (!pop.hidden && !root.contains(event.target)) close();
                });

                ensureValid();
                return {
                    setValues(inn, out) {
                        if (inn) inInput.value = inn;
                        if (out) outInput.value = out;
                        ensureValid();
                        if (!pop.hidden) draw();
                    },
                    refresh() {
                        ensureValid();
                        if (!pop.hidden) draw();
                        else paintFields();
                    },
                    close,
                };
            }

            window.exclusiveStayPicker = null;
            window.manualStayPicker = null;

            document.addEventListener('DOMContentLoaded', () => {
                window.exclusiveStayPicker = createNativeLookStayPicker(document.querySelector('[data-ndp="exclusive"]'), {
                    inSelector: '#exclusiveCheckIn',
                    outSelector: '#exclusiveCheckOut',
                    ranges: MB_EXCLUSIVE_BLOCKED,
                    onChange() {
                        syncExclusiveCheckoutMin();
                        previewExclusiveTotal();
                        window.exclusiveStayPicker?.refresh();
                    },
                });
                window.manualStayPicker = createNativeLookStayPicker(document.querySelector('[data-ndp="manual"]'), {
                    inSelector: '#manualCheckInDate',
                    outSelector: '#manualCheckOutDate',
                    rangesProvider: manualBlockedRanges,
                    onChange() {
                        syncCheckoutMin();
                        window.manualStayPicker?.refresh();
                        syncManualHourOptions();
                        calculateManualTotal();
                        refreshManualAvailability();
                    },
                });
            });
            function toggleExclusiveGuest() {
                const registered = document.querySelector('#exclusiveBookingForm input[name="guest_type"]:checked')?.value === 'registered';
                const walkIn = document.getElementById('exclusiveWalkIn');
                const account = document.getElementById('exclusiveRegistered');
                if (!walkIn || !account) return;
                walkIn.style.display = registered ? 'none' : '';
                account.style.display = registered ? '' : 'none';
                walkIn.querySelectorAll('input').forEach(field => { field.disabled = registered; });
                syncWalkInContact('exclusivePhone', 'exclusiveEmail');
                const search = document.getElementById('exclusiveUserSearch');
                search.required = registered;
                search.disabled = !registered;
                if (typeof markRequiredStars === 'function') markRequiredStars(document.getElementById('exclusiveBookingForm'));
            }
            function bindExclusivePreview(root) {
                if (!root) return;
                const inn = root.querySelector('.js-ex-in');
                const out = root.querySelector('.js-ex-out');
                const total = root.querySelector('.js-ex-total');
                const paint = () => {
                    if (!inn || !out || !total) return;
                    const nights = exclusiveNights(inn.value, out.value);
                    total.textContent = 'PHP ' + (exclusiveNightlyRate() * nights).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                };
                inn?.addEventListener('change', paint);
                out?.addEventListener('change', paint);
                paint();
            }

            function toggleCancelField(select, id) {
                const field = document.getElementById(`cancelReasonWrapper_${id}`);
                if (field) field.style.display = select.value === 'cancelled' ? '' : 'none';
            }

            document.addEventListener('DOMContentLoaded', () => {
                const focus = @json($focus ?? '');
                if (!focus) return;
                const map = { extensions: 'stay-extensions', schedule: 'stay-schedule', expirations: 'stay-holds' };
                const el = document.getElementById(map[focus] || '');
                if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });

            window.viewBooking = viewBooking;
            document.addEventListener('click', (event) => {
                const btn = event.target.closest('[data-booking-view-btn="1"]');
                if (!btn || event.defaultPrevented || btn.hasAttribute('onclick')) return;
                if (typeof window.viewBooking === 'function') window.viewBooking(btn);
            });
</script>
