@php
    $gmUser = auth()->user();
    $gmFullName = trim((string) ($gmUser?->name ?? ''));
    $gmEmail = trim((string) ($gmUser?->email ?? ''));
    $gmPhone = trim((string) ($gmUser?->phone ?? ''));
    $gmNameParts = preg_split('/\s+/', $gmFullName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $gmFirst = $gmNameParts[0] ?? '';
    $gmLast = count($gmNameParts) > 1 ? $gmNameParts[count($gmNameParts) - 1] : '';
    $gmMiddle = count($gmNameParts) > 2 ? implode(' ', array_slice($gmNameParts, 1, -1)) : '';
    $gmFreeAge = min(2, max(0, \App\Support\BookingRules::childFreeMaxAge()));
    $gmDiscountsPayload = collect($activeDiscounts ?? [])
        ->filter(fn ($d) => $d->isGuestClassificationDiscount())
        ->map(fn ($d) => [
            'id'            => (int) $d->id,
            'name'          => (string) $d->name,
            'type'          => (string) $d->type,
            'value'         => (float) $d->value,
            'formatted'     => $d->formattedValue(),
            'requires_id'   => (bool) $d->requires_id,
            'id_label'      => $d->requiredIdSummary() ?: 'Valid ID',
            'applies_to'    => (string) ($d->applies_to ?? 'all'),
            'scope'         => (string) $d->effectiveScope(),
            'is_senior'     => $d->isSeniorCitizen(),
            'is_pwd'        => $d->isPwd(),
        ])->values()->all();
@endphp

<div id="guestManifestCard" data-no-required-stars
    style="margin:14px 0;border-radius:14px;border:1px solid #dbe4ee;background:#f8fafc;overflow:hidden;">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;padding:13px 16px;background:#fff;border-bottom:1px solid #e2e8f0;">
        <div style="min-width:0;">
            <div style="display:flex;align-items:center;gap:7px;flex-wrap:wrap;font-size:13px;font-weight:700;color:#0f172a;">
                <i class="bi bi-people-fill" style="color:#0284c7;"></i>
                <span>Guest Information &amp; Guest Classification</span>
            </div>
            <div id="gmSummaryLine" style="font-size:11.5px;color:#64748b;margin-top:3px;">
                Guest fields match your declared guest count. Regular guests do not need discount IDs.
            </div>
        </div>
        <button type="button" id="gmToggleBtn"
            style="border:1px solid #bae6fd;background:#f0f9ff;color:#0369a1;border-radius:10px;padding:7px 12px;font-size:12px;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:6px;white-space:nowrap;">
            <i class="bi bi-chevron-up" id="gmToggleIcon"></i>
            <span id="gmToggleLabel">Hide Guest Details</span>
        </button>
    </div>

    <div id="gmBody" style="padding:14px 16px;">
        {{-- Authenticated Reservation Holder Card (auto-retrieved, no unnecessary re-entry) --}}
        @if($gmUser)
            <div style="margin-bottom:12px;padding:11px 13px;border-radius:11px;border:1px solid #bae6fd;background:#f0f9ff;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;">
                <div style="font-size:12px;color:#0c4a6e;line-height:1.45;">
                    <div style="font-weight:800;font-size:12.5px;color:#0f172a;">
                        <i class="bi bi-person-check-fill" style="color:#0284c7;margin-right:4px;"></i>
                        Reservation Holder: {{ $gmFullName ?: 'Authenticated Guest' }}
                    </div>
                    <div style="color:#334155;font-size:11.5px;">
                        {{ collect([$gmEmail, $gmPhone])->filter()->implode(' · ') ?: 'Account contact on file' }}
                    </div>
                </div>
                <label style="display:inline-flex;align-items:center;gap:7px;font-size:12px;font-weight:700;color:#0f172a;cursor:pointer;background:#fff;padding:6px 11px;border-radius:9px;border:1px solid #cbd5e1;margin:0;">
                    <input type="hidden" name="booker_is_staying" value="0">
                    <input type="checkbox" id="gmBookerJoining" name="booker_is_staying" value="1" checked style="width:15px;height:15px;">
                    <span>I am joining this reservation</span>
                </label>
            </div>
        @endif

        <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
            <div id="gmLiveStats" style="display:flex;flex-wrap:wrap;gap:6px;font-size:11.5px;font-weight:700;color:#334155;"></div>
            <span style="font-size:11px;color:#64748b;font-weight:600;">
                Showing <strong id="gmPartyCountSpan">1</strong> guest slot(s)
            </span>
        </div>

        <div id="gmRowsWrap"
            style="display:flex;flex-direction:column;gap:10px;max-height:500px;overflow-y:auto;padding-right:2px;"></div>

        <div id="gmValidationAlert" hidden role="alert"
            style="margin-top:10px;padding:10px 12px;border-radius:10px;border:1px solid #fecdd3;background:#fff1f2;font-size:12px;color:#9f1239;font-weight:600;line-height:1.45;"></div>

        <div id="gmExtraAgeAlert" hidden role="alert"
            style="margin-top:10px;padding:10px 12px;border-radius:10px;border:1px solid #fecdd3;background:#fff1f2;font-size:12px;color:#9f1239;font-weight:600;line-height:1.45;"></div>

        <div id="gmDiscountEstimateBar" hidden
            style="margin-top:10px;padding:10px 12px;border-radius:10px;border:1px solid #fde68a;background:#fffbeb;font-size:12px;color:#78350f;line-height:1.45;"></div>

        <p style="margin:10px 0 0;font-size:11px;color:#64748b;line-height:1.45;">
            <i class="bi bi-info-circle"></i>
            Eligible guest discounts require a valid ID and apply once per qualifying charge.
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
    const toggleIcon = document.getElementById('gmToggleIcon');
    const body = document.getElementById('gmBody');
    const rowsWrap = document.getElementById('gmRowsWrap');
    const liveStats = document.getElementById('gmLiveStats');
    const summaryLine = document.getElementById('gmSummaryLine');
    const partyCountSpan = document.getElementById('gmPartyCountSpan');
    const estBar = document.getElementById('gmDiscountEstimateBar');
    const extraAgeAlert = document.getElementById('gmExtraAgeAlert');
    const valAlert = document.getElementById('gmValidationAlert');
    const bookerCheck = document.getElementById('gmBookerJoining');
    if (!card || !toggleBtn || !body || !rowsWrap) return;

    const esc = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const seniorDiscount = DISCOUNTS.find((d) => d.is_senior) || null;
    const pwdDiscount = DISCOUNTS.find((d) => d.is_pwd) || null;
    const otherGuestDiscounts = DISCOUNTS.filter((d) => d !== seniorDiscount && d !== pwdDiscount);

    function currentPartyTotal() {
        const a = Math.max(1, parseInt(document.getElementById('payAdults')?.value || '1', 10) || 1);
        const c = Math.max(0, parseInt(document.getElementById('payChildren')?.value || '0', 10) || 0);
        return Math.min(100, a + c);
    }

    function pickedUnitsList() {
        return Array.isArray(window.__bookingPickedUnits) ? window.__bookingPickedUnits : [];
    }

    function isBookerJoining() {
        return !bookerCheck || bookerCheck.checked;
    }

    function classificationOptionsHtml() {
        let html = '<option value="regular">Regular Guest</option>';
        if (seniorDiscount) {
            html += '<option value="senior_citizen" data-discount-id="' + seniorDiscount.id + '">Senior Citizen (' + esc(seniorDiscount.formatted) + ')</option>';
        } else {
            html += '<option value="senior_citizen">Senior Citizen</option>';
        }
        if (pwdDiscount) {
            html += '<option value="pwd" data-discount-id="' + pwdDiscount.id + '">Person with Disability (PWD · ' + esc(pwdDiscount.formatted) + ')</option>';
        } else {
            html += '<option value="pwd">Person with Disability (PWD)</option>';
        }
        otherGuestDiscounts.forEach((d) => {
            html += '<option value="other_' + d.id + '" data-discount-id="' + d.id + '">' + esc(d.name) + ' (' + esc(d.formatted) + ')</option>';
        });
        return html;
    }

    function unitOptionsHtml(selectedVal) {
        const units = pickedUnitsList();
        if (units.length <= 1) {
            const u = units[0];
            return u ? '<option value="' + esc(u.id) + '" selected>' + esc(u.name) + '</option>' : '<option value="">Assigned automatically</option>';
        }
        let html = '<option value="">Select accommodation</option>';
        units.forEach((u) => {
            const sel = String(selectedVal || '') === String(u.id) ? ' selected' : '';
            html += '<option value="' + esc(u.id) + '"' + sel + '>' + esc(u.name) + ' (max ' + Number(u.totalOccupancy || u.occupancy || 1) + ')</option>';
        });
        return html;
    }

    function refreshUnitSelectors() {
        const units = pickedUnitsList();
        const showSelect = units.length > 1;
        rowsWrap.querySelectorAll('.gm-guest-row').forEach((row, idx) => {
            const wrap = row.querySelector('.gm-unit-wrap');
            const sel = row.querySelector('.gm-unit');
            if (!wrap || !sel) return;
            const prev = sel.value;
            const prevStillValid = units.some((u) => String(u.id) === String(prev));
            const fallbackId = units[idx % Math.max(1, units.length)]?.id || '';
            sel.innerHTML = unitOptionsHtml(prevStillValid ? prev : fallbackId);
            wrap.hidden = !showSelect;
        });
    }

    function buildRow(idx) {
        const num = idx + 1;
        const isFirst = idx === 0;
        const useBooker = isFirst && isBookerJoining();
        const units = pickedUnitsList();
        const defaultUnitId = units.length ? String(units[idx % units.length].id) : '';

        const row = document.createElement('div');
        row.className = 'gm-guest-row';
        row.dataset.gmIndex = String(idx);
        row.style.cssText = 'border:1px solid #dbe4ee;border-radius:12px;background:#fff;padding:11px 12px;';

        const defFirst = useBooker ? PRIMARY_DEFAULT.first : '';
        const defMiddle = useBooker ? PRIMARY_DEFAULT.middle : '';
        const defLast = useBooker ? PRIMARY_DEFAULT.last : '';

        row.innerHTML =
            '<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:6px;margin-bottom:8px;">'
            + '<div style="display:flex;align-items:center;gap:6px;">'
            + '<span class="gm-row-title" style="font-size:12px;font-weight:800;color:#0f172a;">Guest #' + num + (useBooker ? ' · Reservation Holder' : '') + '</span>'
            + '<span class="gm-cat-badge" style="font-size:10.5px;font-weight:700;padding:2px 8px;border-radius:999px;background:#f1f5f9;color:#475569;">Regular</span>'
            + '</div>'
            + '</div>'
            + '<input type="hidden" name="guests[' + idx + '][discount_id]" class="gm-discount-hidden" value="">'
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
            + '<div style="max-width:92px;">'
            + '<label style="display:block;font-size:11px;font-weight:600;color:#475569;margin-bottom:3px;">Age <span style="font-weight:400;color:#94a3b8;">(opt.)</span></label>'
            + '<input type="number" name="guests[' + idx + '][age]" min="0" max="120" inputmode="numeric" placeholder="Age" class="gm-age" style="width:100%;padding:7px 9px;border-radius:8px;border:1px solid #cbd5e1;font-size:12.5px;">'
            + '</div>'
            + '<div>'
            + '<label style="display:block;font-size:11px;font-weight:600;color:#475569;margin-bottom:3px;">Guest Classification</label>'
            + '<select name="guests[' + idx + '][classification]" class="gm-class" style="width:100%;padding:7px 9px;border-radius:8px;border:1px solid #cbd5e1;font-size:12.5px;background:#fff;">' + classificationOptionsHtml() + '</select>'
            + '</div>'
            + '<div class="gm-unit-wrap"' + (units.length <= 1 ? ' hidden' : '') + '>'
            + '<label style="display:block;font-size:11px;font-weight:600;color:#475569;margin-bottom:3px;">Assigned Accommodation</label>'
            + '<select name="guests[' + idx + '][assigned_unit_id]" class="gm-unit" style="width:100%;padding:7px 9px;border-radius:8px;border:1px solid #cbd5e1;font-size:12.5px;background:#fff;">' + unitOptionsHtml(defaultUnitId) + '</select>'
            + '</div>'
            + '</div>'
            + '<div class="gm-row-err" hidden role="alert" style="margin-top:6px;font-size:11.5px;font-weight:700;color:#be123c;"></div>'
            + '<div class="gm-id-wrap" hidden style="margin-top:8px;padding:9px 10px;border-radius:9px;border:1px solid #bae6fd;background:#f0f9ff;">'
            + '<div class="gm-id-title" style="font-size:11.5px;font-weight:700;color:#0369a1;margin-bottom:6px;"><i class="bi bi-person-vcard-fill"></i> Supporting Identification Required (Pending Verification)</div>'
            + '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:8px;">'
            + '<div>'
            + '<label style="display:block;font-size:11px;font-weight:600;color:#334155;margin-bottom:3px;">ID Number <span style="color:#dc2626;">*</span></label>'
            + '<input type="text" name="guests[' + idx + '][id_number]" maxlength="80" placeholder="Enter valid ID number" class="gm-id-num" style="width:100%;padding:6px 9px;border-radius:8px;border:1px solid #cbd5e1;font-size:12px;background:#fff;">'
            + '</div>'
            + '<div>'
            + '<label style="display:block;font-size:11px;font-weight:600;color:#334155;margin-bottom:3px;"><span class="gm-id-file-lbl">Upload Valid ID Photo</span> <span style="color:#dc2626;">*</span></label>'
            + '<input type="file" name="guests[' + idx + '][proof_image]" accept="image/jpeg,image/png,image/webp" class="gm-id-file" style="width:100%;padding:5px 8px;border-radius:8px;border:1px dashed #94a3b8;font-size:11.5px;background:#fff;">'
            + '</div>'
            + '</div>'
            + '</div>';

        const syncRow = () => {
            const ageEl = row.querySelector('.gm-age');
            const classEl = row.querySelector('.gm-class');
            const discHidden = row.querySelector('.gm-discount-hidden');
            const badge = row.querySelector('.gm-cat-badge');
            const idWrap = row.querySelector('.gm-id-wrap');
            const idNum = row.querySelector('.gm-id-num');
            const idFile = row.querySelector('.gm-id-file');
            const idTitle = row.querySelector('.gm-id-title');
            const idFileLbl = row.querySelector('.gm-id-file-lbl');
            const firstInp = row.querySelector('.gm-first');
            const lastInp = row.querySelector('.gm-last');

            const ageVal = ageEl.value.trim() !== '' ? parseInt(ageEl.value, 10) : null;
            const isInfant = ageVal !== null && !Number.isNaN(ageVal) && ageVal <= FREE_AGE;
            const underSeniorAge = ageVal !== null && !Number.isNaN(ageVal) && ageVal < 60;
            if (isInfant && classEl.value !== 'regular') {
                classEl.value = 'regular';
            }
            classEl.disabled = isInfant;

            const seniorOpt = classEl.querySelector('option[value="senior_citizen"]');
            if (seniorOpt) {
                seniorOpt.disabled = underSeniorAge && classEl.value !== 'senior_citizen';
            }

            const chosenOpt = classEl.selectedOptions[0];
            const cls = classEl.value || 'regular';
            const mappedDiscId = chosenOpt?.dataset?.discountId || '';
            discHidden.value = mappedDiscId;

            const rowErrEl = row.querySelector('.gm-row-err');
            if (rowErrEl) {
                if (cls === 'senior_citizen' && underSeniorAge) {
                    rowErrEl.textContent = 'Guest #' + num + ': Senior Citizen discount requires age 60 or above.';
                    rowErrEl.hidden = false;
                } else if (rowErrEl.textContent && rowErrEl.textContent.includes('Senior Citizen discount requires age 60')) {
                    rowErrEl.textContent = '';
                    rowErrEl.hidden = true;
                }
            }

            if (isInfant) {
                badge.textContent = 'Infant · Free (Age 0–' + FREE_AGE + ')';
                badge.style.background = '#dcfce7';
                badge.style.color = '#15803d';
            } else if (cls === 'senior_citizen') {
                badge.textContent = 'Senior Citizen · Pending Review';
                badge.style.background = '#fef3c7';
                badge.style.color = '#92400e';
            } else if (cls === 'pwd') {
                badge.textContent = 'PWD · Pending Review';
                badge.style.background = '#fef3c7';
                badge.style.color = '#92400e';
            } else if (cls !== 'regular') {
                badge.textContent = 'Discount Claim · Pending Review';
                badge.style.background = '#fef3c7';
                badge.style.color = '#92400e';
            } else if (ageVal !== null && !Number.isNaN(ageVal) && ageVal <= 17) {
                badge.textContent = 'Child (Age ' + ageVal + ')';
                badge.style.background = '#f1f5f9';
                badge.style.color = '#475569';
            } else {
                badge.textContent = 'Regular';
                badge.style.background = '#f1f5f9';
                badge.style.color = '#475569';
            }

            const disc = DISCOUNTS.find((d) => String(d.id) === String(mappedDiscId)) || null;
            const needsId = cls !== 'regular' && (!disc || disc.requires_id);
            idWrap.hidden = !needsId;
            idNum.required = needsId;
            idFile.required = needsId;
            firstInp.required = needsId;
            lastInp.required = needsId;
            if (needsId) {
                const lbl = disc ? disc.id_label : (cls === 'senior_citizen' ? 'Senior Citizen ID' : (cls === 'pwd' ? 'PWD ID' : 'Valid ID'));
                idTitle.innerHTML = '<i class="bi bi-person-vcard-fill"></i> ' + esc(lbl) + ' Required';
                idFileLbl.textContent = 'Upload ' + lbl + ' Photo';
            }
            updateManifestSummary();
        };

        ['input', 'change'].forEach((ev) => {
            row.querySelector('.gm-age').addEventListener(ev, syncRow);
            row.querySelector('.gm-class').addEventListener(ev, syncRow);
            row.querySelector('.gm-first').addEventListener(ev, updateManifestSummary);
            row.querySelector('.gm-last').addEventListener(ev, updateManifestSummary);
            row.querySelector('.gm-id-num').addEventListener(ev, updateManifestSummary);
            row.querySelector('.gm-id-file').addEventListener(ev, updateManifestSummary);
            row.querySelector('.gm-unit').addEventListener(ev, updateManifestSummary);
        });

        return row;
    }

    function syncRowsToPartyCount() {
        const target = currentPartyTotal();
        while (rowsWrap.querySelectorAll('.gm-guest-row').length < target) {
            const idx = rowsWrap.querySelectorAll('.gm-guest-row').length;
            rowsWrap.appendChild(buildRow(idx));
        }
        while (rowsWrap.querySelectorAll('.gm-guest-row').length > target) {
            rowsWrap.lastElementChild?.remove();
        }
        refreshUnitSelectors();
        updateManifestSummary();
    }

    function collectGuestsPayload() {
        const rows = Array.from(rowsWrap.querySelectorAll('.gm-guest-row'));
        return rows.map((row, idx) => {
            const cls = row.querySelector('.gm-class')?.value || 'regular';
            const discId = row.querySelector('.gm-discount-hidden')?.value || '';
            const disc = DISCOUNTS.find((d) => String(d.id) === String(discId)) || null;
            return {
                first_name: (row.querySelector('.gm-first')?.value || '').trim(),
                middle_name: (row.querySelector('.gm-middle')?.value || '').trim(),
                last_name: (row.querySelector('.gm-last')?.value || '').trim(),
                age: (row.querySelector('.gm-age')?.value || '').trim(),
                classification: cls,
                discount_id: discId,
                requires_id: cls !== 'regular' && (!disc || disc.requires_id),
                id_number: (row.querySelector('.gm-id-num')?.value || '').trim(),
                has_proof: (row.querySelector('.gm-id-file')?.files?.length || 0) > 0,
                assigned_unit_id: row.querySelector('.gm-unit')?.value || '',
                is_booker: idx === 0 && isBookerJoining(),
            };
        });
    }

    function validateManifest(showErrors) {
        const guests = collectGuestsPayload();
        const units = pickedUnitsList();
        const declared = currentPartyTotal();
        const rows = Array.from(rowsWrap.querySelectorAll('.gm-guest-row'));

        rows.forEach((row) => {
            const errEl = row.querySelector('.gm-row-err');
            if (errEl) { errEl.textContent = ''; errEl.hidden = true; }
        });

        let result = { valid: true, errors: [] };
        if (window.TalisayTourist && typeof window.TalisayTourist.validateGuestManifest === 'function') {
            const isMultiUnit = units.length > 1;
            result = window.TalisayTourist.validateGuestManifest(guests, units, declared, {
                bookerIsStaying: isBookerJoining(),
                requireFullMatch: isMultiUnit,
                requireAdultPerUnit: isMultiUnit,
            });
        }

        const generalMsgs = [];
        result.errors.forEach((err) => {
            if (err.index >= 0 && rows[err.index]) {
                const errEl = rows[err.index].querySelector('.gm-row-err');
                const isLiveConflict = err.field === 'age' || /Senior Citizen discount requires age 60/i.test(String(err.message || ''));
                if (errEl && (showErrors || isLiveConflict)) {
                    errEl.textContent = err.message;
                    errEl.hidden = false;
                }
            } else {
                generalMsgs.push(err.message);
            }
        });

        if (valAlert) {
            if (showErrors && (!result.valid)) {
                const topMsg = generalMsgs.length ? generalMsgs.join(' ') : result.errors[0]?.message || 'Please complete all required guest details.';
                valAlert.innerHTML = '<i class="bi bi-exclamation-triangle-fill"></i> ' + esc(topMsg);
                valAlert.hidden = false;
            } else {
                valAlert.hidden = true;
            }
        }
        return result;
    }

    function updateManifestSummary() {
        const partyTotal = currentPartyTotal();
        if (partyCountSpan) partyCountSpan.textContent = String(partyTotal);

        const guests = collectGuestsPayload();
        let filled = 0, regularCount = 0, statutoryClaims = 0;
        const unitClaimCounts = new Map();

        guests.forEach((g) => {
            if (g.first_name || g.last_name || g.classification !== 'regular') {
                filled++;
                if (g.classification === 'regular') regularCount++;
            }
            if (g.classification !== 'regular') {
                statutoryClaims++;
                const uKey = g.assigned_unit_id || 'primary';
                unitClaimCounts.set(uKey, (unitClaimCounts.get(uKey) || 0) + 1);
            }
        });

        liveStats.innerHTML =
            '<span style="padding:3px 9px;border-radius:999px;background:#fff;border:1px solid #cbd5e1;">' + filled + ' / ' + partyTotal + ' Guests Entered</span>'
            + (regularCount ? '<span style="padding:3px 9px;border-radius:999px;background:#f1f5f9;">' + regularCount + ' Regular</span>' : '')
            + (statutoryClaims ? '<span style="padding:3px 9px;border-radius:999px;background:#fef3c7;color:#92400e;">' + statutoryClaims + ' Pending Discount Claim' + (statutoryClaims === 1 ? '' : 's') + '</span>' : '');

        summaryLine.textContent = filled > 0
            ? (filled + ' of ' + partyTotal + ' guest(s) entered' + (statutoryClaims ? ' · ' + statutoryClaims + ' discount claim(s)' : '') + '.')
            : 'Guest fields match your declared guest count. Regular guests do not need discount IDs.';

        if (extraAgeAlert) {
            const ctx = window.__bookingExtraGuestContext || null;
            const enteredAges = guests
                .map((g) => g.age)
                .filter((raw) => raw !== '' && !Number.isNaN(Number(raw)))
                .map((raw) => parseInt(raw, 10));
            let ageIssue = '';
            if (ctx && ctx.overBase > 0 && Array.isArray(ctx.ageRules) && ctx.ageRules.length > 0 && enteredAges.length > 0) {
                const strictRule = ctx.ageRules.reduce((best, r) => (!best || r.maxAge < best.maxAge) ? r : best, null);
                if (strictRule) {
                    const qualifyingKids = enteredAges.filter((a) => a <= strictRule.maxAge).length;
                    const expectedKids = Math.min(ctx.overBase, strictRule.extraSlots);
                    if (enteredAges.length >= ctx.total && qualifyingKids < expectedKids) {
                        ageIssue = strictRule.name + ' allows ' + expectedKids + ' extra ' + (expectedKids === 1 ? 'child' : 'children')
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
            if (statutoryClaims > 0) {
                const hasMultiSameUnit = Array.from(unitClaimCounts.values()).some((c) => c > 1);
                estBar.innerHTML = '<strong><i class="bi bi-hourglass-split"></i> Discount Review:</strong> '
                    + 'Your discount will be reviewed after submission.'
                    + (hasMultiSameUnit ? ' Multiple eligible guests in the same accommodation do not multiply the discount rate; it applies once per qualifying charge.' : '');
                estBar.hidden = false;
            } else {
                estBar.hidden = true;
            }
        }

        const activeGuestDiscounts = guests
            .filter((g) => g.classification !== 'regular')
            .map((g) => {
                const found = DISCOUNTS.find((d) => String(d.id) === String(g.discount_id));
                return found ? { id: found.id, name: found.name, applies_to: found.applies_to || 'all' } : { id: 0, name: g.classification, applies_to: 'all' };
            });
        window.__getActiveGuestDiscounts = () => activeGuestDiscounts;
        window.dispatchEvent(new CustomEvent('booking:guest-discounts-changed', { detail: { discounts: activeGuestDiscounts } }));

        // Clear errors immediately as soon as fixed; only show inline row errors if user already triggered validation or entered conflicting values.
        const check = validateManifest(false);
        if (check.valid && valAlert) valAlert.hidden = true;
    }

    if (bookerCheck) {
        bookerCheck.addEventListener('change', () => {
            const firstRow = rowsWrap.querySelector('.gm-guest-row[data-gm-index="0"]');
            if (firstRow) {
                const joining = isBookerJoining();
                const title = firstRow.querySelector('.gm-row-title');
                if (title) title.textContent = joining ? 'Guest #1 · Reservation Holder' : 'Guest #1 · Staying Guest';
                const f = firstRow.querySelector('.gm-first');
                const m = firstRow.querySelector('.gm-middle');
                const l = firstRow.querySelector('.gm-last');
                if (joining) {
                    if (f && !f.value.trim()) f.value = PRIMARY_DEFAULT.first;
                    if (m && !m.value.trim()) m.value = PRIMARY_DEFAULT.middle;
                    if (l && !l.value.trim()) l.value = PRIMARY_DEFAULT.last;
                } else {
                    if (f && f.value.trim() === PRIMARY_DEFAULT.first) f.value = '';
                    if (m && m.value.trim() === PRIMARY_DEFAULT.middle) m.value = '';
                    if (l && l.value.trim() === PRIMARY_DEFAULT.last) l.value = '';
                }
            }
            updateManifestSummary();
        });
    }

    toggleBtn.addEventListener('click', () => {
        const opening = body.hidden;
        body.hidden = !opening;
        toggleLabel.textContent = opening ? 'Hide Guest Details' : 'Show Guest Details';
        if (toggleIcon) toggleIcon.className = opening ? 'bi bi-chevron-up' : 'bi bi-chevron-down';
    });

    window.__validateGuestManifestBeforePayment = function () {
        const res = validateManifest(true);
        if (!res.valid) {
            if (body.hidden) {
                body.hidden = false;
                toggleLabel.textContent = 'Hide Guest Details';
            }
            card.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        return res;
    };

    ['payAdults', 'payChildren'].forEach((id) => {
        const el = document.getElementById(id);
        if (!el) return;
        el.addEventListener('input', syncRowsToPartyCount);
        el.addEventListener('change', syncRowsToPartyCount);
    });
    ['payAdultsMinus', 'payAdultsPlus', 'payChildrenMinus', 'payChildrenPlus'].forEach((id) => {
        document.getElementById(id)?.addEventListener('click', () => setTimeout(syncRowsToPartyCount, 30));
    });
    window.addEventListener('booking:party-changed', syncRowsToPartyCount);
    window.addEventListener('booking:units-changed', () => { refreshUnitSelectors(); updateManifestSummary(); });
    syncRowsToPartyCount();
})();
</script>
