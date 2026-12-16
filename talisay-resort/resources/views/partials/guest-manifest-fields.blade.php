@php
    $gmUser = auth()->user();
    $gmNameParts = preg_split('/\s+/', trim((string) ($gmUser?->name ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $gmFirst = $gmNameParts[0] ?? '';
    $gmLast = count($gmNameParts) > 1 ? $gmNameParts[count($gmNameParts) - 1] : '';
    $gmMiddle = count($gmNameParts) > 2 ? implode(' ', array_slice($gmNameParts, 1, -1)) : '';
    $gmFreeAge = min(2, max(0, \App\Support\BookingRules::childFreeMaxAge()));
    $gmDiscountsPayload = collect($activeDiscounts ?? [])->map(fn ($d) => [
        'id'            => (int) $d->id,
        'name'          => (string) $d->name,
        'type'          => (string) $d->type,
        'value'         => (float) $d->value,
        'formatted'     => $d->formattedValue(),
        'requires_id'   => (bool) $d->requires_id,
        'id_label'      => $d->requiredIdSummary() ?: 'Valid ID',
        'applies_to'    => (string) ($d->applies_to ?? 'all'),
        'is_senior'     => str_contains(strtolower((string) $d->name), 'senior'),
    ])->values()->all();
@endphp

<div id="guestManifestCard" data-no-required-stars
    style="margin:14px 0;border-radius:14px;border:1px solid #dbe4ee;background:#f8fafc;overflow:hidden;">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;padding:13px 16px;background:#fff;border-bottom:1px solid #e2e8f0;">
        <div style="min-width:0;">
            <div style="display:flex;align-items:center;gap:7px;flex-wrap:wrap;font-size:13px;font-weight:700;color:#0f172a;">
                <i class="bi bi-people-fill" style="color:#0284c7;"></i>
                <span>Guest Details &amp; Individual Discounts</span>
                <span style="font-size:11px;font-weight:700;padding:2px 8px;border-radius:999px;background:#e0f2fe;color:#0369a1;">Optional</span>
            </div>
            <div id="gmSummaryLine" style="font-size:11.5px;color:#64748b;margin-top:3px;">
                Optional: list who is joining (Name, Middle Name, Age) and select which guests have a Senior, PWD, or Student discount.
            </div>
        </div>
        <button type="button" id="gmToggleBtn"
            style="border:1px solid #bae6fd;background:#f0f9ff;color:#0369a1;border-radius:10px;padding:7px 12px;font-size:12px;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:6px;white-space:nowrap;">
            <i class="bi bi-person-plus"></i>
            <span id="gmToggleLabel">Add Guest List</span>
        </button>
    </div>

    <div id="gmBody" hidden style="padding:14px 16px;">
        <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
            <div id="gmLiveStats" style="display:flex;flex-wrap:wrap;gap:6px;font-size:11.5px;font-weight:700;color:#334155;"></div>
            <div style="display:flex;align-items:center;gap:6px;">
                <button type="button" id="gmAddOneBtn"
                    style="border:1px solid #cbd5e1;background:#fff;color:#0f172a;border-radius:8px;padding:5px 10px;font-size:11.5px;font-weight:700;cursor:pointer;">
                    <i class="bi bi-plus-lg"></i> Add Guest Row
                </button>
                <button type="button" id="gmFillAllBtn"
                    style="border:1px solid #bae6fd;background:#e0f2fe;color:#0369a1;border-radius:8px;padding:5px 10px;font-size:11.5px;font-weight:700;cursor:pointer;">
                    Show All <span id="gmPartyCountSpan">1</span> Slots
                </button>
            </div>
        </div>

        <div id="gmRowsWrap"
            style="display:flex;flex-direction:column;gap:10px;max-height:460px;overflow-y:auto;padding-right:2px;"></div>

        <div id="gmExtraAgeAlert" hidden
            style="margin-top:10px;padding:10px 12px;border-radius:10px;border:1px solid #fecdd3;background:#fff1f2;font-size:12px;color:#9f1239;font-weight:600;line-height:1.45;"></div>

        <div id="gmDiscountEstimateBar" hidden
            style="margin-top:10px;padding:10px 12px;border-radius:10px;border:1px solid #bae6fd;background:#f0f9ff;font-size:12px;color:#0c4a6e;line-height:1.45;"></div>

        <p style="margin:10px 0 0;font-size:11px;color:#64748b;line-height:1.45;">
            <i class="bi bi-info-circle"></i>
            All companion fields are optional — leave blank rows empty if you only want to register discounted guests or list everyone later. Any guest claiming a Senior Citizen, PWD, or Student discount must enter their name, age, ID number, and upload a clear photo of their valid ID for admin verification.
        </p>
    </div>
</div>

<script>
(function () {
    const DISCOUNTS = @json($gmDiscountsPayload);
    const FREE_AGE = @json($gmFreeAge);
    const PRIMARY_DEFAULT = @json(['first' => $gmFirst, 'middle' => $gmMiddle, 'last' => $gmLast]);

    const card = document.getElementById('guestManifestCard');
    const toggleBtn = document.getElementById('gmToggleBtn');
    const toggleLabel = document.getElementById('gmToggleLabel');
    const body = document.getElementById('gmBody');
    const rowsWrap = document.getElementById('gmRowsWrap');
    const liveStats = document.getElementById('gmLiveStats');
    const summaryLine = document.getElementById('gmSummaryLine');
    const partyCountSpan = document.getElementById('gmPartyCountSpan');
    const addOneBtn = document.getElementById('gmAddOneBtn');
    const fillAllBtn = document.getElementById('gmFillAllBtn');
    const estBar = document.getElementById('gmDiscountEstimateBar');
    const extraAgeAlert = document.getElementById('gmExtraAgeAlert');
    if (!card || !toggleBtn || !body || !rowsWrap) return;

    const esc = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    let visibleCount = 0;

    function currentPartyTotal() {
        const a = Math.max(1, parseInt(document.getElementById('payAdults')?.value || '1', 10) || 1);
        const c = Math.max(0, parseInt(document.getElementById('payChildren')?.value || '0', 10) || 0);
        return Math.min(100, a + c);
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
        const row = document.createElement('div');
        row.className = 'gm-guest-row';
        row.dataset.gmIndex = String(idx);
        row.style.cssText = 'border:1px solid #dbe4ee;border-radius:12px;background:#fff;padding:11px 12px;';

        const defFirst = isPrimary ? PRIMARY_DEFAULT.first : '';
        const defMiddle = isPrimary ? PRIMARY_DEFAULT.middle : '';
        const defLast = isPrimary ? PRIMARY_DEFAULT.last : '';

        row.innerHTML =
            '<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:6px;margin-bottom:8px;">'
            + '<div style="display:flex;align-items:center;gap:6px;">'
            + '<span style="font-size:12px;font-weight:800;color:#0f172a;">Guest #' + num + (isPrimary ? ' · Primary Booker' : '') + '</span>'
            + '<span class="gm-cat-badge" style="font-size:10.5px;font-weight:700;padding:2px 8px;border-radius:999px;background:#f1f5f9;color:#475569;">Adult</span>'
            + '</div>'
            + (!isPrimary
                ? '<button type="button" class="gm-remove-row" style="border:0;background:transparent;color:#94a3b8;font-size:11.5px;font-weight:700;cursor:pointer;padding:2px 6px;" title="Clear/remove row">✕ Remove</button>'
                : '')
            + '</div>'
            + '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:8px;">'
            + '<div>'
            + '<label style="display:block;font-size:11px;font-weight:600;color:#475569;margin-bottom:3px;">First Name</label>'
            + '<input type="text" name="guests[' + idx + '][first_name]" value="' + esc(defFirst) + '" maxlength="80" placeholder="First name" class="gm-first" style="width:100%;padding:7px 9px;border-radius:8px;border:1px solid #cbd5e1;font-size:12.5px;">'
            + '</div>'
            + '<div>'
            + '<label style="display:block;font-size:11px;font-weight:600;color:#475569;margin-bottom:3px;">Middle Name <span style="font-weight:400;color:#94a3b8;">(opt.)</span></label>'
            + '<input type="text" name="guests[' + idx + '][middle_name]" value="' + esc(defMiddle) + '" maxlength="80" placeholder="Middle name" class="gm-middle" style="width:100%;padding:7px 9px;border-radius:8px;border:1px solid #cbd5e1;font-size:12.5px;">'
            + '</div>'
            + '<div>'
            + '<label style="display:block;font-size:11px;font-weight:600;color:#475569;margin-bottom:3px;">Last Name</label>'
            + '<input type="text" name="guests[' + idx + '][last_name]" value="' + esc(defLast) + '" maxlength="80" placeholder="Last name" class="gm-last" style="width:100%;padding:7px 9px;border-radius:8px;border:1px solid #cbd5e1;font-size:12.5px;">'
            + '</div>'
            + '<div style="max-width:100px;">'
            + '<label style="display:block;font-size:11px;font-weight:600;color:#475569;margin-bottom:3px;">Age</label>'
            + '<input type="number" name="guests[' + idx + '][age]" min="0" max="120" inputmode="numeric" placeholder="Age" class="gm-age" style="width:100%;padding:7px 9px;border-radius:8px;border:1px solid #cbd5e1;font-size:12.5px;">'
            + '</div>'
            + '<div>'
            + '<label style="display:block;font-size:11px;font-weight:600;color:#475569;margin-bottom:3px;">Discount (Optional)</label>'
            + '<select name="guests[' + idx + '][discount_id]" class="gm-discount" style="width:100%;padding:7px 9px;border-radius:8px;border:1px solid #cbd5e1;font-size:12.5px;background:#fff;">' + discountOptionsHtml() + '</select>'
            + '</div>'
            + '</div>'
            + '<div class="gm-age-warn" hidden style="margin-top:6px;font-size:11.5px;font-weight:700;color:#be123c;"></div>'
            + '<div class="gm-id-wrap" hidden style="margin-top:8px;padding:9px 10px;border-radius:9px;border:1px solid #bae6fd;background:#f0f9ff;">'
            + '<div class="gm-id-title" style="font-size:11.5px;font-weight:700;color:#0369a1;margin-bottom:6px;"><i class="bi bi-person-vcard-fill"></i> Valid ID Required</div>'
            + '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:8px;">'
            + '<div>'
            + '<label style="display:block;font-size:11px;font-weight:600;color:#334155;margin-bottom:3px;">ID Number <span style="color:#dc2626;">*</span></label>'
            + '<input type="text" name="guests[' + idx + '][id_number]" maxlength="80" placeholder="Enter ID number" class="gm-id-num" style="width:100%;padding:6px 9px;border-radius:8px;border:1px solid #cbd5e1;font-size:12px;background:#fff;">'
            + '</div>'
            + '<div>'
            + '<label style="display:block;font-size:11px;font-weight:600;color:#334155;margin-bottom:3px;"><span class="gm-id-file-lbl">Upload Valid ID Photo</span> <span style="color:#dc2626;">*</span></label>'
            + '<input type="file" name="guests[' + idx + '][proof_image]" accept="image/jpeg,image/png,image/webp" class="gm-id-file" style="width:100%;padding:5px 8px;border-radius:8px;border:1px dashed #94a3b8;font-size:11.5px;background:#fff;">'
            + '</div>'
            + '</div>'
            + '</div>';

        const ageEl = row.querySelector('.gm-age');
        const discEl = row.querySelector('.gm-discount');
        const removeBtn = row.querySelector('.gm-remove-row');

        const syncRow = () => {
            const ageVal = ageEl.value.trim() !== '' ? parseInt(ageEl.value, 10) : null;
            const badge = row.querySelector('.gm-cat-badge');
            const warn = row.querySelector('.gm-age-warn');
            const idWrap = row.querySelector('.gm-id-wrap');
            const idNum = row.querySelector('.gm-id-num');
            const idFile = row.querySelector('.gm-id-file');
            const idTitle = row.querySelector('.gm-id-title');
            const idFileLbl = row.querySelector('.gm-id-file-lbl');
            const firstInp = row.querySelector('.gm-first');
            const lastInp = row.querySelector('.gm-last');

            let isInfant = false;
            if (ageVal !== null && !Number.isNaN(ageVal)) {
                if (ageVal <= FREE_AGE) {
                    isInfant = true;
                    badge.textContent = 'Infant · Free (Age 0–' + FREE_AGE + ')';
                    badge.style.background = '#dcfce7';
                    badge.style.color = '#15803d';
                } else if (ageVal <= 17) {
                    badge.textContent = 'Child (Age ' + ageVal + ')';
                    badge.style.background = '#fef3c7';
                    badge.style.color = '#b45309';
                } else if (ageVal >= 60) {
                    badge.textContent = 'Senior (Age ' + ageVal + ')';
                    badge.style.background = '#e0f2fe';
                    badge.style.color = '#0369a1';
                } else {
                    badge.textContent = 'Adult (Age ' + ageVal + ')';
                    badge.style.background = '#f1f5f9';
                    badge.style.color = '#475569';
                }
            } else {
                badge.textContent = 'Adult';
                badge.style.background = '#f1f5f9';
                badge.style.color = '#475569';
            }

            if (isInfant && discEl.value) {
                discEl.value = '';
            }
            discEl.disabled = isInfant;

            const disc = DISCOUNTS.find((d) => String(d.id) === String(discEl.value)) || null;
            let warnMsg = '';
            if (disc && disc.is_senior && ageVal !== null && ageVal < 60) {
                warnMsg = 'Senior Citizen discount requires age 60 or above.';
            }
            warn.textContent = warnMsg;
            warn.hidden = !warnMsg;

            const needsId = Boolean(disc && disc.requires_id);
            idWrap.hidden = !needsId;
            idNum.required = needsId;
            idFile.required = needsId;
            firstInp.required = needsId;
            lastInp.required = needsId;
            if (needsId && disc) {
                idTitle.innerHTML = '<i class="bi bi-person-vcard-fill"></i> ' + esc(disc.id_label) + ' Required for ' + esc(disc.name);
                idFileLbl.textContent = 'Upload ' + disc.id_label + ' Photo';
            }
            updateManifestSummary();
        };

        ageEl.addEventListener('input', syncRow);
        discEl.addEventListener('change', syncRow);
        row.querySelector('.gm-first').addEventListener('input', updateManifestSummary);
        row.querySelector('.gm-last').addEventListener('input', updateManifestSummary);
        if (removeBtn) {
            removeBtn.addEventListener('click', () => {
                row.remove();
                visibleCount = rowsWrap.querySelectorAll('.gm-guest-row').length;
                updateManifestSummary();
            });
        }

        return row;
    }

    function ensureRows(targetCount) {
        const cap = Math.max(1, Math.min(100, targetCount));
        while (rowsWrap.querySelectorAll('.gm-guest-row').length < cap) {
            const idx = rowsWrap.querySelectorAll('.gm-guest-row').length;
            rowsWrap.appendChild(buildRow(idx));
        }
        visibleCount = rowsWrap.querySelectorAll('.gm-guest-row').length;
        updateManifestSummary();
    }

    function updateManifestSummary() {
        const partyTotal = currentPartyTotal();
        if (partyCountSpan) partyCountSpan.textContent = String(partyTotal);

        const rows = Array.from(rowsWrap.querySelectorAll('.gm-guest-row'));
        let filled = 0, adults = 0, children = 0, infants = 0, discClaims = 0;
        const claimNames = [];

        rows.forEach((row) => {
            const f = (row.querySelector('.gm-first')?.value || '').trim();
            const l = (row.querySelector('.gm-last')?.value || '').trim();
            const aRaw = (row.querySelector('.gm-age')?.value || '').trim();
            const dVal = row.querySelector('.gm-discount')?.value || '';
            if (f || l || dVal) {
                filled++;
                const age = aRaw !== '' ? parseInt(aRaw, 10) : null;
                if (age !== null && age <= FREE_AGE) infants++;
                else if (age !== null && age <= 17) children++;
                else adults++;
            }
            if (dVal) {
                discClaims++;
                const dObj = DISCOUNTS.find((d) => String(d.id) === String(dVal));
                if (dObj) claimNames.push(dObj.name + ' (' + dObj.formatted + ')');
            }
        });

        liveStats.innerHTML =
            '<span style="padding:3px 9px;border-radius:999px;background:#fff;border:1px solid #cbd5e1;">' + filled + ' / ' + partyTotal + ' Guests Listed</span>'
            + (adults ? '<span style="padding:3px 9px;border-radius:999px;background:#f1f5f9;">' + adults + ' Adult' + (adults === 1 ? '' : 's') + '</span>' : '')
            + (children ? '<span style="padding:3px 9px;border-radius:999px;background:#fef3c7;color:#b45309;">' + children + ' Child' + (children === 1 ? '' : 'ren') + '</span>' : '')
            + (infants ? '<span style="padding:3px 9px;border-radius:999px;background:#dcfce7;color:#15803d;">' + infants + ' Infant' + (infants === 1 ? '' : 's') + ' (Free)</span>' : '')
            + (discClaims ? '<span style="padding:3px 9px;border-radius:999px;background:#e0f2fe;color:#0369a1;">' + discClaims + ' Guest Discount' + (discClaims === 1 ? '' : 's') + '</span>' : '');

        if (filled > 0) {
            summaryLine.textContent = filled + ' of ' + partyTotal + ' guests listed' + (discClaims ? ' · ' + discClaims + ' individual discount' + (discClaims === 1 ? '' : 's') + ' selected' : '') + '.';
        } else {
            summaryLine.textContent = 'Optional: list who is joining (Name, Middle Name, Age) and select which guests have a Senior, PWD, or Student discount.';
        }

        if (extraAgeAlert) {
            const ctx = window.__bookingExtraGuestContext || null;
            const enteredAges = rows
                .map((row) => (row.querySelector('.gm-age')?.value || '').trim())
                .filter((raw) => raw !== '' && !Number.isNaN(Number(raw)))
                .map((raw) => parseInt(raw, 10));
            let ageIssue = '';
            if (ctx && ctx.overBase > 0 && Array.isArray(ctx.ageRules) && ctx.ageRules.length > 0 && enteredAges.length > 0) {
                const strictRule = ctx.ageRules.reduce((best, r) => (!best || r.maxAge < best.maxAge) ? r : best, null);
                if (strictRule) {
                    const qualifyingKids = enteredAges.filter((a) => a <= strictRule.maxAge).length;
                    const expectedKids = Math.min(ctx.overBase, strictRule.extraSlots);
                    if (enteredAges.length >= ctx.total && qualifyingKids < expectedKids) {
                        ageIssue = strictRule.name + ' allows ' + expectedKids + ' extra ' + (expectedKids === 1 ? 'kid' : 'kids')
                            + ' aged ' + strictRule.maxAge + ' & below, but only ' + qualifyingKids + ' registered '
                            + (qualifyingKids === 1 ? 'guest meets' : 'guests meet') + ' that age limit.';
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

        if (estBar) {
            if (discClaims > 0) {
                estBar.innerHTML = '<strong><i class="bi bi-shield-check"></i> ' + discClaims + ' Per-Guest Discount' + (discClaims === 1 ? '' : 's') + ' Selected:</strong> '
                    + esc(claimNames.join(', '))
                    + '. Each guest\'s ID will be verified by the resort admin and deducted proportionally from your remaining balance at check-in.';
                estBar.hidden = false;
            } else {
                estBar.hidden = true;
            }
        }
    }

    toggleBtn.addEventListener('click', () => {
        const opening = body.hidden;
        body.hidden = !opening;
        toggleLabel.textContent = opening ? 'Hide Guest List' : 'Add Guest List';
        if (opening && rowsWrap.querySelectorAll('.gm-guest-row').length === 0) {
            ensureRows(Math.min(currentPartyTotal(), 5));
        } else {
            updateManifestSummary();
        }
    });

    addOneBtn?.addEventListener('click', () => {
        const nextIdx = rowsWrap.querySelectorAll('.gm-guest-row').length;
        if (nextIdx >= 100) return;
        rowsWrap.appendChild(buildRow(nextIdx));
        visibleCount = rowsWrap.querySelectorAll('.gm-guest-row').length;
        updateManifestSummary();
    });

    fillAllBtn?.addEventListener('click', () => {
        ensureRows(currentPartyTotal());
    });

    ['payAdults', 'payChildren'].forEach((id) => {
        const el = document.getElementById(id);
        if (!el) return;
        el.addEventListener('input', updateManifestSummary);
        el.addEventListener('change', updateManifestSummary);
    });
    ['payAdultsMinus', 'payAdultsPlus', 'payChildrenMinus', 'payChildrenPlus'].forEach((id) => {
        document.getElementById(id)?.addEventListener('click', () => setTimeout(updateManifestSummary, 30));
    });
    window.addEventListener('booking:party-changed', updateManifestSummary);
    updateManifestSummary();
})();
</script>
