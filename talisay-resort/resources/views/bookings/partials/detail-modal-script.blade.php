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
                if (dueEl) dueEl.textContent = fmtPeso(needToPay);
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
                const payStatus = payPaid ? 'Paid' : payStatusRaw.replace(/_/g, ' ');

                document.getElementById('detailRef').textContent = button.getAttribute('data-ref');
                const stageEl = document.getElementById('detailStage');
                stageEl.className = `res-status res-status-${button.getAttribute('data-stage') || status}`;
                stageEl.textContent = button.getAttribute('data-stage-label') || status;
                document.getElementById('detailSubtitle').textContent = `${kind} booking · ${source === 'manual' ? 'Created at the front desk' : 'Booked online'}`;

                const canApproveSpecialBooking = @json(auth()->user()->isAdmin() || auth()->user()->hasPermission('bookings', 'confirm'));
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

                document.getElementById('bookingDetailsContent').innerHTML = `
                    ${specialApprovalHtml}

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
                            <div style="display:flex;flex-direction:column;gap:5px;">
                                ${bookingDiscountClaims.map((c) => `
                                    <div style="padding:7px 9px;border:1px solid #bae6fd;border-radius:8px;background:#f0f9ff;font-size:12px;">
                                        <div style="display:flex;justify-content:space-between;gap:8px;align-items:center;">
                                            <strong>${escapeBookingHtml(c.name)}</strong>
                                            <span style="padding:1px 7px;border-radius:999px;background:#fff;border:1px solid #bae6fd;font-size:11px;font-weight:700;text-transform:capitalize;">${escapeBookingHtml(c.status || 'pending')}</span>
                                        </div>
                                        <div class="manual-hint">${c.holder ? 'Holder: ' + escapeBookingHtml(c.holder) : ''}${c.id_number ? ' · ID #: ' + escapeBookingHtml(c.id_number) : ''}${c.amount > 0 ? ' · −₱' + Number(c.amount).toLocaleString('en-US', { minimumFractionDigits: 2 }) : ''}</div>
                                        ${c.proof ? `<a href="${escapeBookingHtml(c.proof)}" target="_blank" rel="noopener" class="pay-proof" style="margin-top:4px;display:inline-flex;align-items:center;gap:5px;"><i class="bi bi-person-vcard"></i> View ID proof</a>` : ''}
                                        ${(c.status === 'pending' && canApproveSpecialBooking) ? `
                                        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:6px;">
                                            <form method="POST" action="/bookings/${id}/discount-claims/${c.id}/verify" style="display:inline;">
                                                <input type="hidden" name="_token" value="${csrfToken}">
                                                <input type="hidden" name="decision" value="approved">
                                                <button type="submit" class="btn-ocean" style="padding:4px 10px;font-size:11.5px;">Approve ID &amp; Apply Discount</button>
                                            </form>
                                            <form method="POST" action="/bookings/${id}/discount-claims/${c.id}/verify" style="display:inline;" onsubmit="return confirm('Reject this discount ID claim?');">
                                                <input type="hidden" name="_token" value="${csrfToken}">
                                                <input type="hidden" name="decision" value="rejected">
                                                <button type="submit" class="btn-secondary-clean" style="padding:4px 10px;font-size:11.5px;color:#be123c;border-color:#fecdd3;">Reject ID</button>
                                            </form>
                                        </div>` : ''}
                                    </div>
                                `).join('')}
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
                                <option value="paid" ${status === 'paid' ? 'selected' : ''}>Paid</option>
                                <option value="checked_in" ${status === 'checked_in' ? 'selected' : ''}>Checked in</option>
                                <option value="checked_out" ${status === 'checked_out' ? 'selected' : ''}>Checked out</option>
                                <option value="completed" ${status === 'completed' ? 'selected' : ''}>Completed</option>
                                <option value="cancelled" ${status === 'cancelled' ? 'selected' : ''}>Cancelled</option>
                            </select>
                            <input type="text" name="cancellation_reason" id="cancelReasonWrapper_${id}" class="form-control-clean" placeholder="Cancellation reason" aria-label="Cancellation reason" style="display:none;">
                        </div>
                    </form>` : ''}

                    ${(() => {
                        const subtotalRaw = parseFloat(button.getAttribute('data-subtotal-raw') || '') || (totalRaw + (parseFloat(String(discountAmtStr).replace(/,/g, '')) || 0));
                        const taxAmtNum = parseFloat(String(taxAmt).replace(/,/g, '')) || 0;
                        const discountNum = parseFloat(String(discountAmtStr).replace(/,/g, '')) || 0;
                        const isDownPlan = downpaymentRaw > 0 && downpaymentRaw < totalRaw;
                        const isPaidOk = paidRaw > 0 && balanceRaw <= 0.009;
                        const dueNowVal = paidRaw > 0 ? paidRaw : (isDownPlan ? downpaymentRaw : totalRaw);
                        const balanceAtCheckIn = paidRaw > 0
                            ? Math.max(0, Math.round((totalRaw - paidRaw) * 100) / 100)
                            : (isDownPlan ? Math.max(0, Math.round((totalRaw - downpaymentRaw) * 100) / 100) : 0);
                        const cardBg = isPaidOk
                            ? 'background:#ecfdf5;border:1px solid #a7f3d0;'
                            : (!isCancelled && dueNowVal > 0 ? 'background:#fffbeb;border:1px solid #fde68a;' : 'background:#f8fafc;border:1px solid #e2e8f0;');
                        const kickerColor = isPaidOk ? '#047857' : (!isCancelled ? '#92400e' : '#475569');
                        const grandColor = isPaidOk ? '#047857' : '#d97706';
                        return `
                    <div style="border-radius:14px;padding:14px 16px;margin-top:12px;${cardBg}">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                            <span style="font-size:10.5px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:${kickerColor};">
                                ${isPaidOk ? 'Amount paid' : 'Charges'}
                            </span>
                            ${payLabel ? `<span style="font-size:11px;font-weight:600;color:#475569;">${payLabel}${payStatus ? ` · <span style="text-transform:capitalize;">${payStatus}</span>` : ''}${payRef ? ` · ${payRef}` : ''}</span>` : ''}
                        </div>
                        ${groupUnits.map((gu) => `
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;padding:7px 0;border-bottom:1px solid rgba(148,163,184,0.22);">
                            <div>
                                <div style="font-size:13px;font-weight:700;color:#0f172a;">${escapeBookingHtml(gu.name)}</div>
                                ${gu.meta ? `<div style="font-size:11.5px;color:#64748b;margin-top:1px;">${escapeBookingHtml(gu.meta)}</div>` : (gu.variant ? `<div style="font-size:11.5px;color:#64748b;margin-top:1px;">${escapeBookingHtml(gu.variant)}</div>` : '')}
                            </div>
                            <strong style="font-size:13.5px;font-weight:700;color:#0f172a;white-space:nowrap;">${fmtPeso(gu.total)}</strong>
                        </div>`).join('')}
                        ${bookingActivities.map((act) => {
                            const actTotal = (Number(act.price) || 0) * Math.max(1, Number(act.quantity || 1));
                            return `
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;padding:7px 0;border-bottom:1px solid rgba(148,163,184,0.22);">
                            <div>
                                <div style="font-size:13px;font-weight:700;color:#0f172a;">${escapeBookingHtml(act.title || 'Activity')}</div>
                                <div style="font-size:11.5px;color:#64748b;margin-top:1px;">Qty ${Math.max(1, Number(act.quantity || 1))}</div>
                            </div>
                            <strong style="font-size:13.5px;font-weight:700;color:#0f172a;white-space:nowrap;">${actTotal > 0 ? fmtPeso(actTotal) : 'Free'}</strong>
                        </div>`;
                        }).join('')}
                        <div style="padding-top:9px;display:flex;flex-direction:column;gap:4px;font-size:12.5px;color:#334155;">
                            <div style="display:flex;justify-content:space-between;">
                                <span>Subtotal</span>
                                <strong style="font-weight:600;color:#0f172a;">${fmtPeso(subtotalRaw)}</strong>
                            </div>
                            ${discountNum > 0 ? `
                            <div style="display:flex;justify-content:space-between;color:#047857;">
                                <span>Discount${discountLbl ? ` (${discountLbl})` : ''}</span>
                                <strong>-₱${discountAmtStr}</strong>
                            </div>` : ''}
                            ${taxAmtNum > 0 ? `
                            <div style="display:flex;justify-content:space-between;">
                                <span>VATable sales</span>
                                <strong style="font-weight:600;color:#0f172a;">₱${taxableAmt}</strong>
                            </div>
                            <div style="display:flex;justify-content:space-between;">
                                <span>VAT (${taxRate}% of VATable sales)${taxMethod === 'inclusive' ? ' included' : ''}</span>
                                <strong style="font-weight:600;color:#0f172a;">₱${taxAmt}</strong>
                            </div>` : ''}
                            <div style="display:flex;justify-content:space-between;">
                                <span>Total charge</span>
                                <strong style="font-weight:600;color:#0f172a;">₱${amount}</strong>
                            </div>
                            ${isDownPlan ? `
                            <div style="display:flex;justify-content:space-between;color:#0369a1;font-weight:700;">
                                <span>Downpayment${downpaymentPct > 0 && downpaymentPct < 100 ? ` (${downpaymentPct}%)` : ''}${paidRaw > 0 ? ' · Paid' : ''}</span>
                                <span>${fmtPeso(downpaymentRaw)}</span>
                            </div>` : ''}
                            ${taxAmtNum > 0 && taxMethod === 'inclusive' ? `
                            <p style="margin:4px 0 2px;font-size:11px;color:#64748b;font-weight:600;">
                                Advertised prices include ${taxRate}% VAT. VAT is shown for transparency and is not added again.
                            </p>` : ''}
                            ${!isCancelled ? `
                            ${(paidRaw > 0 || !isDownPlan) ? `
                            <div style="display:flex;justify-content:space-between;align-items:baseline;margin-top:4px;padding-top:6px;border-top:1px solid rgba(148,163,184,0.22);">
                                <span style="font-size:15px;font-weight:800;color:${grandColor};">${paidRaw > 0 ? 'Amount paid' : 'Amount due now'}</span>
                                <strong style="font-size:16px;font-weight:800;color:${grandColor};">${fmtPeso(dueNowVal)}</strong>
                            </div>` : ''}
                            ${balanceAtCheckIn > 0 ? `
                            <div style="display:flex;justify-content:space-between;align-items:baseline;${(paidRaw <= 0 && isDownPlan) ? 'margin-top:4px;padding-top:6px;border-top:1px solid rgba(148,163,184,0.22);font-size:14px;' : 'font-size:12.5px;'}font-weight:700;color:#d97706;">
                                <span>Balance at check-in</span>
                                <span>${fmtPeso(balanceAtCheckIn)}</span>
                            </div>` : (isPaidOk ? `
                            <div style="display:flex;justify-content:space-between;align-items:baseline;font-size:12.5px;font-weight:700;color:#047857;">
                                <span>Balance at check-in</span>
                                <span>₱0.00 (Paid)</span>
                            </div>` : '')}
                            ${payId ? `
                            <div class="d-flex justify-content-end mt-2">
                                <a href="/payments/${payId}" class="detail-inline-edit-btn text-decoration-none" style="background:#ffffff;">
                                    <i class="bi ${balanceRaw > 0 ? 'bi-cash-coin' : 'bi-receipt'}"></i> ${balanceRaw > 0 ? 'Collect / Record Payment' : 'View Payment & Receipt'}
                                </a>
                            </div>` : ''}
                            ` : ''}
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
                                    <span>Client Needs to Pay (Balance)</span>
                                    <strong class="js-calc-due">₱0.00</strong>
                                </div>
                            </div>
                            <div class="manual-row detail-edit-foot">
                                <span class="detail-value">Total recalculates automatically</span>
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
                                    <span>Client Needs to Pay (Balance)</span>
                                    <strong class="js-calc-due">₱0.00</strong>
                                </div>
                            </div>
                            <div class="manual-row detail-edit-foot">
                                <span class="detail-value">Total recalculates automatically</span>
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
                                    <span>Client Needs to Pay (Balance)</span>
                                    <strong class="js-calc-due">₱0.00</strong>
                                </div>
                            </div>
                            <div class="manual-row detail-edit-foot">
                                <span class="detail-value">Total recalculates automatically</span>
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
