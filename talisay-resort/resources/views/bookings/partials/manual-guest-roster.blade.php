@php
    $mgnFreeAge = min(2, max(0, \App\Support\BookingRules::childFreeMaxAge()));
    $mgnDiscountsPayload = collect($manualDiscounts ?? [])->map(fn ($d) => [
        'id'            => (int) $d->id,
        'name'          => (string) $d->name,
        'type'          => (string) $d->type,
        'value'         => (float) $d->value,
        'formatted'     => $d->formattedValue(),
        'requires_id'   => (bool) $d->requires_id,
        'id_label'      => $d->requiredIdSummary() ?: 'Valid ID',
        'applies_to'    => (string) ($d->applies_to ?? 'all'),
        'scope'         => (string) $d->effectiveScope(),
        'max_cap'       => (float) ($d->max_discount_amount ?? 0),
        'min_amount'    => (float) ($d->min_amount ?? 0),
        'is_senior'     => str_contains(strtolower((string) $d->name), 'senior'),
    ])->values()->all();
@endphp

<div id="manualGuestRosterCard" data-no-required-stars
    style="margin:6px 0 12px;border-radius:12px;border:1px solid #dbe4ee;background:#f8fafc;overflow:hidden;">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;padding:11px 14px;background:#fff;border-bottom:1px solid #e2e8f0;">
        <div style="min-width:0;">
            <div style="display:flex;align-items:center;gap:7px;flex-wrap:wrap;font-size:12.5px;font-weight:700;color:#0f172a;">
                <i class="bi bi-people-fill" style="color:#0284c7;"></i>
                <span>Guest List &amp; Individual Discounts</span>
                <span style="font-size:10.5px;font-weight:700;padding:1px 8px;border-radius:999px;background:#e0f2fe;color:#0369a1;">Optional</span>
            </div>
            <div id="mgnSummaryLine" style="font-size:11.5px;color:#64748b;margin-top:2px;">
                List joining guests (Name, Middle Name, Age) and assign Senior, PWD, or Student discounts per guest.
            </div>
        </div>
        <button type="button" id="mgnToggleBtn"
            style="border:1px solid #bae6fd;background:#f0f9ff;color:#0369a1;border-radius:9px;padding:6px 11px;font-size:12px;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:5px;white-space:nowrap;">
            <i class="bi bi-person-plus"></i>
            <span id="mgnToggleLabel">Add Guest List</span>
        </button>
    </div>

    <div id="mgnBody" hidden style="padding:12px 14px;">
        <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:9px;">
            <div id="mgnLiveStats" style="display:flex;flex-wrap:wrap;gap:5px;font-size:11px;font-weight:700;color:#334155;"></div>
            <div style="display:flex;align-items:center;gap:6px;">
                <button type="button" id="mgnAddOneBtn"
                    style="border:1px solid #cbd5e1;background:#fff;color:#0f172a;border-radius:8px;padding:4px 9px;font-size:11.5px;font-weight:700;cursor:pointer;">
                    <i class="bi bi-plus-lg"></i> Add Row
                </button>
                <button type="button" id="mgnFillAllBtn"
                    style="border:1px solid #bae6fd;background:#e0f2fe;color:#0369a1;border-radius:8px;padding:4px 9px;font-size:11.5px;font-weight:700;cursor:pointer;">
                    Show All <span id="mgnPartyCountSpan">1</span> Slots
                </button>
            </div>
        </div>

        <div id="mgnRowsWrap"
            style="display:flex;flex-direction:column;gap:8px;max-height:360px;overflow-y:auto;padding-right:2px;"></div>

        <div id="mgnExtraAgeAlert" hidden
            style="margin-top:8px;padding:8px 11px;border-radius:9px;border:1px solid #fecdd3;background:#fff1f2;font-size:11.5px;color:#9f1239;font-weight:600;line-height:1.45;"></div>

        <div id="mgnDiscountBar" hidden
            style="margin-top:8px;padding:8px 11px;border-radius:9px;border:1px solid #bae6fd;background:#f0f9ff;font-size:11.5px;color:#0c4a6e;line-height:1.45;"></div>
    </div>
</div>

<script id="manualGuestRosterScript">
(function () {
    const DISCOUNTS = @json($mgnDiscountsPayload);
    const FREE_AGE = @json($mgnFreeAge);

    const card = document.getElementById('manualGuestRosterCard');
    const toggleBtn = document.getElementById('mgnToggleBtn');
    const toggleLabel = document.getElementById('mgnToggleLabel');
    const body = document.getElementById('mgnBody');
    const rowsWrap = document.getElementById('mgnRowsWrap');
    const liveStats = document.getElementById('mgnLiveStats');
    const summaryLine = document.getElementById('mgnSummaryLine');
    const partyCountSpan = document.getElementById('mgnPartyCountSpan');
    const addOneBtn = document.getElementById('mgnAddOneBtn');
    const fillAllBtn = document.getElementById('mgnFillAllBtn');
    const extraAgeAlert = document.getElementById('mgnExtraAgeAlert');
    const discountBar = document.getElementById('mgnDiscountBar');
    if (!card || !toggleBtn || !body || !rowsWrap) return;

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function currentPartyTotal() {
        const a = Math.max(1, parseInt(document.getElementById('manualAdultsCount')?.value || '1', 10) || 1);
        const c = Math.max(0, parseInt(document.getElementById('manualChildrenCount')?.value || '0', 10) || 0);
        return Math.min(100, a + c);
    }

    function primaryNameParts() {
        const isReg = document.querySelector('#manualBookingForm input[name="guest_type"]:checked')?.value === 'registered';
        if (isReg) {
            const raw = (document.getElementById('registeredUserSearch')?.value || '').split('·')[0].trim();
            const parts = raw.split(/\s+/).filter(Boolean);
            return {
                first: parts[0] || '',
                middle: parts.length > 2 ? parts.slice(1, -1).join(' ') : '',
                last: parts.length > 1 ? parts[parts.length - 1] : '',
            };
        }
        return {
            first: (document.getElementById('guestFirstName')?.value || '').trim(),
            middle: (document.getElementById('guestMiddleName')?.value || '').trim(),
            last: (document.getElementById('guestLastName')?.value || '').trim(),
        };
    }

    function discountOptionsHtml() {
        let html = '<option value="">No discount</option>';
        DISCOUNTS.forEach((d) => {
            html += '<option value="' + d.id + '">' + esc(d.name) + ' (' + esc(d.formatted) + ')</option>';
        });
        return html;
    }

    function buildRow(idx) {
        const num = idx + 1;
        const isPrimary = idx === 0;
        const def = isPrimary ? primaryNameParts() : { first: '', middle: '', last: '' };
        const row = document.createElement('div');
        row.className = 'mgn-guest-row';
        row.dataset.mgnIndex = String(idx);
        row.style.cssText = 'border:1px solid #dbe4ee;border-radius:10px;background:#fff;padding:10px 11px;';

        row.innerHTML =
            '<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:6px;margin-bottom:7px;">'
            + '<div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">'
            + '<span style="font-size:11.5px;font-weight:800;color:#0f172a;">Guest #' + num + (isPrimary ? ' · Primary' : '') + '</span>'
            + '<span class="mgn-cat-badge" style="font-size:10px;font-weight:700;padding:1px 7px;border-radius:999px;background:#f1f5f9;color:#475569;">Adult</span>'
            + '<span class="mgn-disc-peso-badge" hidden style="font-size:10px;font-weight:800;padding:1px 7px;border-radius:999px;background:#dcfce7;color:#15803d;"></span>'
            + '</div>'
            + (!isPrimary
                ? '<button type="button" class="mgn-remove-row" style="border:0;background:transparent;color:#94a3b8;font-size:11px;font-weight:700;cursor:pointer;padding:1px 5px;" title="Remove row">✕ Remove</button>'
                : '')
            + '</div>'
            + '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(115px,1fr));gap:7px;">'
            + '<div>'
            + '<label style="display:block;font-size:10.5px;font-weight:600;color:#475569;margin-bottom:2px;">First Name</label>'
            + '<input type="text" name="guests[' + idx + '][first_name]" value="' + esc(def.first) + '" maxlength="80" placeholder="First name" class="form-control-clean mgn-first" style="padding:5px 8px;font-size:12px;">'
            + '</div>'
            + '<div>'
            + '<label style="display:block;font-size:10.5px;font-weight:600;color:#475569;margin-bottom:2px;">Middle Name</label>'
            + '<input type="text" name="guests[' + idx + '][middle_name]" value="' + esc(def.middle) + '" maxlength="80" placeholder="Optional" class="form-control-clean mgn-middle" style="padding:5px 8px;font-size:12px;">'
            + '</div>'
            + '<div>'
            + '<label style="display:block;font-size:10.5px;font-weight:600;color:#475569;margin-bottom:2px;">Last Name</label>'
            + '<input type="text" name="guests[' + idx + '][last_name]" value="' + esc(def.last) + '" maxlength="80" placeholder="Last name" class="form-control-clean mgn-last" style="padding:5px 8px;font-size:12px;">'
            + '</div>'
            + '<div style="max-width:84px;">'
            + '<label style="display:block;font-size:10.5px;font-weight:600;color:#475569;margin-bottom:2px;">Age</label>'
            + '<input type="number" name="guests[' + idx + '][age]" min="0" max="120" inputmode="numeric" placeholder="Age" class="form-control-clean mgn-age" style="padding:5px 8px;font-size:12px;">'
            + '</div>'
            + '<div>'
            + '<label style="display:block;font-size:10.5px;font-weight:600;color:#475569;margin-bottom:2px;">Discount</label>'
            + '<select name="guests[' + idx + '][discount_id]" class="form-select-clean mgn-discount" style="padding:5px 8px;font-size:12px;">' + discountOptionsHtml() + '</select>'
            + '</div>'
            + '</div>'
            + '<div class="mgn-age-warn" hidden style="margin-top:5px;font-size:11px;font-weight:700;color:#be123c;"></div>'
            + '<div class="mgn-id-wrap" hidden style="margin-top:7px;padding:8px 10px;border-radius:8px;border:1px solid #bae6fd;background:#f0f9ff;">'
            + '<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:6px;margin-bottom:6px;">'
            + '<span class="mgn-id-title" style="font-size:11px;font-weight:700;color:#0369a1;"><i class="bi bi-person-vcard-fill"></i> ID Verification</span>'
            + '<label style="display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:700;color:#0f172a;cursor:pointer;margin:0;">'
            + '<input type="hidden" name="guests[' + idx + '][verified_in_person]" value="0">'
            + '<input type="checkbox" name="guests[' + idx + '][verified_in_person]" value="1" class="mgn-verified" checked>'
            + '<span>Verified in person at desk (apply now)</span>'
            + '</label>'
            + '</div>'
            + '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:7px;">'
            + '<div>'
            + '<label style="display:block;font-size:10.5px;font-weight:600;color:#334155;margin-bottom:2px;">ID Number <span style="font-weight:400;color:#64748b;">(optional)</span></label>'
            + '<input type="text" name="guests[' + idx + '][id_number]" maxlength="80" placeholder="e.g. OSCA / PWD / Student ID #" class="form-control-clean mgn-id-num" style="padding:5px 8px;font-size:11.5px;background:#fff;">'
            + '</div>'
            + '<div>'
            + '<label style="display:block;font-size:10.5px;font-weight:600;color:#334155;margin-bottom:2px;"><span class="mgn-id-file-lbl">ID Photo</span> <span style="font-weight:400;color:#64748b;">(optional)</span></label>'
            + '<input type="file" name="guests[' + idx + '][proof_image]" accept="image/jpeg,image/png,image/webp" class="mgn-id-file" style="width:100%;padding:4px 7px;border-radius:7px;border:1px dashed #94a3b8;font-size:11px;background:#fff;">'
            + '<div class="mgn-id-preview" hidden style="margin-top:5px;display:flex;align-items:center;gap:7px;">'
            + '<img class="mgn-id-thumb" src="" alt="ID preview" style="width:36px;height:36px;object-fit:cover;border-radius:6px;border:1px solid #cbd5e1;">'
            + '<button type="button" class="mgn-id-clear" style="border:0;background:transparent;color:#be123c;font-size:11px;font-weight:700;cursor:pointer;padding:1px 3px;">Remove</button>'
            + '</div>'
            + '</div>'
            + '</div>'
            + '</div>';

        const ageEl = row.querySelector('.mgn-age');
        const discEl = row.querySelector('.mgn-discount');
        const verifEl = row.querySelector('.mgn-verified');
        const idFileEl = row.querySelector('.mgn-id-file');
        const idPrevEl = row.querySelector('.mgn-id-preview');
        const idThumbEl = row.querySelector('.mgn-id-thumb');
        const idClearEl = row.querySelector('.mgn-id-clear');
        const removeBtn = row.querySelector('.mgn-remove-row');

        if (idFileEl && idPrevEl && idThumbEl) {
            idFileEl.addEventListener('change', () => {
                const f = idFileEl.files && idFileEl.files[0];
                if (!f) { idPrevEl.hidden = true; idThumbEl.src = ''; return; }
                const reader = new FileReader();
                reader.onload = (e) => { idThumbEl.src = String(e.target?.result || ''); idPrevEl.hidden = false; };
                reader.readAsDataURL(f);
            });
            idClearEl?.addEventListener('click', () => {
                idFileEl.value = '';
                idThumbEl.src = '';
                idPrevEl.hidden = true;
            });
        }

        const syncRow = () => {
            const ageVal = ageEl.value.trim() !== '' ? parseInt(ageEl.value, 10) : null;
            const badge = row.querySelector('.mgn-cat-badge');
            const warn = row.querySelector('.mgn-age-warn');
            const idWrap = row.querySelector('.mgn-id-wrap');
            const idTitle = row.querySelector('.mgn-id-title');
            const idFileLbl = row.querySelector('.mgn-id-file-lbl');

            let isInfant = false;
            if (ageVal !== null && !Number.isNaN(ageVal)) {
                if (ageVal <= FREE_AGE) {
                    isInfant = true;
                    badge.textContent = 'Infant · Free (0–' + FREE_AGE + ')';
                    badge.style.background = '#dcfce7';
                    badge.style.color = '#15803d';
                } else if (ageVal <= 17) {
                    badge.textContent = 'Child (' + ageVal + ' yrs)';
                    badge.style.background = '#fef3c7';
                    badge.style.color = '#b45309';
                } else if (ageVal >= 60) {
                    badge.textContent = 'Senior (' + ageVal + ' yrs)';
                    badge.style.background = '#e0f2fe';
                    badge.style.color = '#0369a1';
                } else {
                    badge.textContent = 'Adult (' + ageVal + ' yrs)';
                    badge.style.background = '#f1f5f9';
                    badge.style.color = '#475569';
                }
            } else {
                badge.textContent = 'Adult';
                badge.style.background = '#f1f5f9';
                badge.style.color = '#475569';
            }

            if (isInfant && discEl.value) discEl.value = '';
            discEl.disabled = isInfant;

            const disc = DISCOUNTS.find((d) => String(d.id) === String(discEl.value)) || null;
            let warnMsg = '';
            if (disc && disc.is_senior && ageVal !== null && ageVal < 60) {
                warnMsg = 'Senior Citizen discount requires age 60 or above.';
            }
            warn.textContent = warnMsg;
            warn.hidden = !warnMsg;

            idWrap.hidden = !disc;
            if (disc) {
                idTitle.innerHTML = '<i class="bi bi-person-vcard-fill"></i> ' + esc(disc.id_label) + ' · ' + esc(disc.name);
                idFileLbl.textContent = disc.id_label + ' Photo';
            }

            syncRosterSummary();
            if (typeof calculateManualTotal === 'function') calculateManualTotal();
        };

        ageEl.addEventListener('input', syncRow);
        discEl.addEventListener('change', syncRow);
        verifEl.addEventListener('change', syncRow);
        row.querySelector('.mgn-first').addEventListener('input', () => { row.dataset.edited = '1'; syncRosterSummary(); });
        row.querySelector('.mgn-last').addEventListener('input', () => { row.dataset.edited = '1'; syncRosterSummary(); });
        if (removeBtn) {
            removeBtn.addEventListener('click', () => {
                row.remove();
                syncRosterSummary();
                if (typeof calculateManualTotal === 'function') calculateManualTotal();
            });
        }
        return row;
    }

    function ensureRows(targetCount) {
        const cap = Math.max(1, Math.min(100, targetCount));
        while (rowsWrap.querySelectorAll('.mgn-guest-row').length < cap) {
            rowsWrap.appendChild(buildRow(rowsWrap.querySelectorAll('.mgn-guest-row').length));
        }
        syncRosterSummary();
    }

    function syncPrimaryGuestFromMainForm() {
        const firstRow = rowsWrap.querySelector('.mgn-guest-row[data-mgn-index="0"]');
        if (!firstRow || firstRow.dataset.edited === '1') return;
        const p = primaryNameParts();
        const fEl = firstRow.querySelector('.mgn-first');
        const mEl = firstRow.querySelector('.mgn-middle');
        const lEl = firstRow.querySelector('.mgn-last');
        if (fEl) fEl.value = p.first;
        if (mEl) mEl.value = p.middle;
        if (lEl) lEl.value = p.last;
        syncRosterSummary();
    }

    function collectRosterClaims() {
        const rows = Array.from(rowsWrap.querySelectorAll('.mgn-guest-row'));
        const list = [];
        rows.forEach((row, idx) => {
            const dVal = row.querySelector('.mgn-discount')?.value || '';
            if (!dVal) return;
            const dObj = DISCOUNTS.find((d) => String(d.id) === String(dVal));
            if (!dObj) return;
            const f = (row.querySelector('.mgn-first')?.value || '').trim();
            const l = (row.querySelector('.mgn-last')?.value || '').trim();
            const holder = (f + ' ' + l).trim() || ('Guest #' + (idx + 1));
            const verified = Boolean(row.querySelector('.mgn-verified')?.checked);
            list.push({ row, discount: dObj, holder, verified });
        });
        return list;
    }

    function syncRosterSummary() {
        const partyTotal = currentPartyTotal();
        if (partyCountSpan) partyCountSpan.textContent = String(partyTotal);

        const rows = Array.from(rowsWrap.querySelectorAll('.mgn-guest-row'));
        let filled = 0, adults = 0, children = 0, infants = 0;
        const enteredAges = [];
        rows.forEach((row) => {
            const f = (row.querySelector('.mgn-first')?.value || '').trim();
            const l = (row.querySelector('.mgn-last')?.value || '').trim();
            const aRaw = (row.querySelector('.mgn-age')?.value || '').trim();
            const dVal = row.querySelector('.mgn-discount')?.value || '';
            if (aRaw !== '' && !Number.isNaN(Number(aRaw))) enteredAges.push(parseInt(aRaw, 10));
            if (f || l || aRaw !== '' || dVal) {
                filled++;
                const age = aRaw !== '' ? parseInt(aRaw, 10) : null;
                if (age !== null && age <= FREE_AGE) infants++;
                else if (age !== null && age <= 17) children++;
                else adults++;
            }
        });

        const claims = collectRosterClaims();
        liveStats.innerHTML =
            '<span style="padding:2px 8px;border-radius:999px;background:#fff;border:1px solid #cbd5e1;">' + filled + ' / ' + partyTotal + ' Listed</span>'
            + (adults ? '<span style="padding:2px 8px;border-radius:999px;background:#f1f5f9;">' + adults + ' Adult' + (adults === 1 ? '' : 's') + '</span>' : '')
            + (children ? '<span style="padding:2px 8px;border-radius:999px;background:#fef3c7;color:#b45309;">' + children + ' Child' + (children === 1 ? '' : 'ren') + '</span>' : '')
            + (infants ? '<span style="padding:2px 8px;border-radius:999px;background:#dcfce7;color:#15803d;">' + infants + ' Infant (Free)</span>' : '')
            + (claims.length ? '<span style="padding:2px 8px;border-radius:999px;background:#e0f2fe;color:#0369a1;">' + claims.length + ' Discount' + (claims.length === 1 ? '' : 's') + '</span>' : '');

        summaryLine.textContent = filled > 0
            ? (filled + ' of ' + partyTotal + ' guests listed' + (claims.length ? ' · ' + claims.length + ' individual discount' + (claims.length === 1 ? '' : 's') : '') + '.')
            : 'List joining guests (Name, Middle Name, Age) and assign Senior, PWD, or Student discounts per guest.';

        // Validate extra-kid max age against selected units
        if (extraAgeAlert) {
            let ageIssue = '';
            const picks = typeof selectedManualUnits === 'function' ? selectedManualUnits() : [];
            if (picks.length > 0 && enteredAges.length > 0) {
                const baseCap = picks.reduce((s, p) => s + (parseInt(p.dataset.capacity, 10) || 0), 0);
                const overBase = Math.max(0, partyTotal - baseCap);
                if (overBase > 0) {
                    const ageCapped = picks
                        .filter((p) => String(p.dataset.extraMaxAge ?? '').trim() !== '')
                        .map((p) => ({ name: p.dataset.name, maxAge: parseInt(p.dataset.extraMaxAge, 10), slots: parseInt(p.dataset.extraGuests, 10) || 0 }));
                    if (ageCapped.length > 0) {
                        const strict = ageCapped.reduce((b, r) => (!b || r.maxAge < b.maxAge) ? r : b, null);
                        const okKids = enteredAges.filter((a) => a <= strict.maxAge).length;
                        const needKids = Math.min(overBase, strict.slots);
                        if (enteredAges.length >= partyTotal && okKids < needKids) {
                            ageIssue = strict.name + ' allows ' + needKids + ' extra ' + (needKids === 1 ? 'kid' : 'kids')
                                + ' aged ' + strict.maxAge + ' & below, but only ' + okKids + ' listed guest meets that age limit.';
                        }
                    }
                }
            }
            if (ageIssue) {
                extraAgeAlert.innerHTML = '<i class="bi bi-exclamation-triangle-fill"></i> ' + esc(ageIssue);
                extraAgeAlert.hidden = false;
            } else {
                extraAgeAlert.hidden = true;
            }
        }

        // Prevent double-stacking with general discount dropdown
        const genSel = document.getElementById('manualDiscountSelect');
        const genHint = document.getElementById('manualDiscountHint');
        if (genSel) {
            if (claims.length > 0) {
                genSel.value = '';
                genSel.disabled = true;
                if (genHint) {
                    genHint.textContent = 'Managed per guest in the Guest List above (' + claims.length + ' individual discount' + (claims.length === 1 ? '' : 's') + ').';
                    genHint.classList.remove('is-warn');
                }
            } else {
                genSel.disabled = false;
            }
        }
    }

    window.computeManualRosterDiscount = function (ctx) {
        rowsWrap.querySelectorAll('.mgn-disc-peso-badge').forEach((b) => { b.hidden = true; b.textContent = ''; });
        const claims = collectRosterClaims();
        if (!claims.length) {
            if (discountBar) discountBar.hidden = true;
            return { hasClaims: false, amount: 0, summary: '' };
        }
        const totalGuests = Math.max(1, ctx.guestCount || 1);
        const isMixed = claims.length > 1;
        const unitType = ctx.cottageOnly ? 'cottage' : 'room';
        let totalDisc = 0;
        const bits = [];

        claims.forEach((c) => {
            const pesoBadge = c.row?.querySelector('.mgn-disc-peso-badge');
            if (!c.verified) {
                if (pesoBadge) {
                    pesoBadge.textContent = 'Pending ID';
                    pesoBadge.style.background = '#fef3c7';
                    pesoBadge.style.color = '#b45309';
                    pesoBadge.hidden = false;
                }
                bits.push(c.discount.name + ' (' + c.holder + ': pending ID)');
                return;
            }
            const app = c.discount.applies_to || 'all';
            let eligSub = ctx.grossSubtotal;
            if (app === 'room') eligSub = ctx.roomSubtotal;
            else if (app === 'cottage') eligSub = ctx.cottageSubtotal;
            else if (app === 'activity') eligSub = ctx.activityTotal;

            if (eligSub <= 0) return;

            const useProportional = isMixed || unitType === 'cottage' || c.discount.scope === 'per_eligible_guest_share';
            const shareBase = useProportional ? (eligSub / totalGuests) : eligSub;
            let amt = c.discount.type === 'fixed'
                ? Math.min(shareBase, c.discount.value)
                : Math.round(shareBase * (Math.min(100, c.discount.value) / 100) * 100) / 100;
            if (c.discount.max_cap > 0) amt = Math.min(amt, c.discount.max_cap);
            amt = Math.round(amt * 100) / 100;
            totalDisc = Math.round((totalDisc + amt) * 100) / 100;
            if (pesoBadge && amt > 0) {
                pesoBadge.textContent = '−₱' + amt.toLocaleString('en-US', { minimumFractionDigits: 2 });
                pesoBadge.style.background = '#dcfce7';
                pesoBadge.style.color = '#15803d';
                pesoBadge.hidden = false;
            }
            bits.push(c.discount.name + ' (' + c.holder + ': −₱' + amt.toLocaleString('en-US', { minimumFractionDigits: 2 }) + ')');
        });

        totalDisc = Math.min(ctx.grossSubtotal, totalDisc);
        if (discountBar) {
            discountBar.innerHTML = '<strong><i class="bi bi-tag-fill"></i> Per-Guest Discounts:</strong> ' + esc(bits.join(' · '));
            discountBar.hidden = false;
        }
        return { hasClaims: true, amount: totalDisc, summary: bits.join(' · ') };
    };

    window.resetManualGuestRoster = function () {
        rowsWrap.innerHTML = '';
        body.hidden = true;
        toggleLabel.textContent = 'Add Guest List';
        if (extraAgeAlert) extraAgeAlert.hidden = true;
        if (discountBar) discountBar.hidden = true;
        syncRosterSummary();
    };

    toggleBtn.addEventListener('click', () => {
        const opening = body.hidden;
        body.hidden = !opening;
        toggleLabel.textContent = opening ? 'Hide Guest List' : 'Add Guest List';
        if (opening && rowsWrap.querySelectorAll('.mgn-guest-row').length === 0) {
            ensureRows(Math.min(currentPartyTotal(), 4));
        } else {
            syncRosterSummary();
        }
    });

    addOneBtn?.addEventListener('click', () => {
        const idx = rowsWrap.querySelectorAll('.mgn-guest-row').length;
        if (idx >= 100) return;
        rowsWrap.appendChild(buildRow(idx));
        syncRosterSummary();
    });

    fillAllBtn?.addEventListener('click', () => {
        ensureRows(currentPartyTotal());
    });

    ['guestFirstName', 'guestMiddleName', 'guestLastName', 'registeredUserSearch'].forEach((id) => {
        document.getElementById(id)?.addEventListener('input', syncPrimaryGuestFromMainForm);
        document.getElementById(id)?.addEventListener('change', syncPrimaryGuestFromMainForm);
    });
    ['manualAdultsCount', 'manualChildrenCount'].forEach((id) => {
        document.getElementById(id)?.addEventListener('input', syncRosterSummary);
        document.getElementById(id)?.addEventListener('change', syncRosterSummary);
    });
    syncRosterSummary();
})();
</script>
