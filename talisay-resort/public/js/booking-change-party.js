(function () {
    'use strict';

    const UNASSIGNED = '';
    const REMOVED = 'removed';
    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[char]);

    const categoryForAge = (age) => {
        if (age === null || age === '' || Number.isNaN(Number(age))) return 'adult';
        const n = Number(age);
        if (n <= 2) return 'infant';
        if (n < 18) return 'child';
        return 'adult';
    };

    const categoryLabel = (age, isAdultFallback) => {
        if (age !== null && age !== '' && !Number.isNaN(Number(age))) {
            const n = Number(age);
            if (n <= 2) return `Infant (${n}) · Free`;
            if (n < 18) return `Child (${n})`;
            return `Adult (${n})`;
        }
        return isAdultFallback ? 'Adult' : 'Child';
    };

    const fullNameOf = (g) => {
        const parts = [g.first_name, g.middle_name, g.last_name]
            .map((v) => String(v ?? '').trim())
            .filter(Boolean);
        return parts.length ? parts.join(' ') : (g.name || 'New Guest');
    };

    window.createBookingChangeParty = function (root, meta, catalog, onChange, guestDiscounts = []) {
        const units = new Map(catalog.map((unit) => [Number(unit.id), unit]));
        const booked = new Map(meta.group_units.map((unit) => [Number(unit.unit_id), Number(unit.booking_id)]));
        const discounts = Array.isArray(guestDiscounts) ? guestDiscounts : [];
        const discountById = new Map(discounts.map((d) => [Number(d.id), d]));

        let stays = [...booked].map(([unit_id, booking_id]) => ({ booking_id, unit_id }));
        const results = new Map();
        const money = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });

        // Stateful guest list initialized from authoritative server roster (preserving all existing fields & claims)
        const initialGuests = Object.entries(meta.guest_roster || {}).map(([key, g]) => {
            const ageVal = (g.age !== null && g.age !== undefined && g.age !== '') ? Number(g.age) : null;
            return {
                key,
                id: g.id ?? null,
                booking_id: g.booking_id ?? null,
                original_unit_id: g.unit_id !== null && g.unit_id !== undefined ? Number(g.unit_id) : null,
                first_name: String(g.first_name ?? ''),
                middle_name: String(g.middle_name ?? ''),
                last_name: String(g.last_name ?? ''),
                name: String(g.name ?? ''),
                age: ageVal,
                adult: ageVal !== null ? ageVal >= 18 : Boolean(g.adult),
                claim_id: g.claim_id ?? null,
                primary: Boolean(g.primary),
                discount_id: g.discount_id ? Number(g.discount_id) : null,
                discount_name: g.discount_name || null,
                discount_status: g.discount_status || null,
                discount_id_number: g.discount_id_number || '',
                is_new: false,
                edited: false,
                // Newly declared discount state (only for new guests or existing guests without an active claim)
                new_discount_id: '',
                new_id_number: '',
            };
        });

        // Preserve immutable original values for clean dirty detection & badge display
        const originalSnapshot = new Map(initialGuests.map((g) => [g.key, {
            first_name: g.first_name,
            middle_name: g.middle_name,
            last_name: g.last_name,
            age: g.age,
            unit_id: g.original_unit_id,
        }]));

        let guests = initialGuests.map((g) => ({ ...g }));
        const assignments = new Map(guests.map((g) => [g.key, g.original_unit_id ? String(g.original_unit_id) : UNASSIGNED]));
        const expandedKeys = new Set();
        const proofFiles = new Map(); // key -> File
        let newGuestSeq = 1;

        const unitLabel = (unit) => (unit ? unit.name : 'Accommodation');
        const unitNameById = (id) => {
            const u = units.get(Number(id));
            if (u) return u.name;
            const orig = (meta.group_units || []).find((gu) => Number(gu.unit_id) === Number(id));
            return orig?.unit_name || `Unit #${id}`;
        };
        const blocked = (unitId) => results.get(Number(unitId)) === false;
        const occupants = (unitId) => guests.filter((g) => assignments.get(g.key) === String(unitId));
        const hasActiveExistingClaim = (g) => !g.is_new && Boolean(g.claim_id || g.discount_name) && g.discount_status !== 'rejected';

        function isGuestEdited(g) {
            if (g.is_new) return false;
            const orig = originalSnapshot.get(g.key);
            if (!orig) return false;
            const curAge = g.age === '' || g.age === null || Number.isNaN(Number(g.age)) ? null : Number(g.age);
            return String(g.first_name || '').trim() !== String(orig.first_name || '').trim()
                || String(g.middle_name || '').trim() !== String(orig.middle_name || '').trim()
                || String(g.last_name || '').trim() !== String(orig.last_name || '').trim()
                || curAge !== orig.age;
        }

        function unitOccupancyError(unit, assigned) {
            const name = unitLabel(unit);
            const total = assigned.length;
            const capacity = Number(unit.capacity || 0);
            if (total === 0) {
                return `${name} has 0 guests assigned — add a guest or transfer at least 1 adult to ${name}.`;
            }
            if (total > capacity) {
                return `${name} exceeds maximum capacity (${total} of ${capacity} guests). Transfer or remove a guest, or choose a larger accommodation.`;
            }
            const adults = assigned.filter((g) => g.adult).length;
            const children = total - adults;
            if (adults === 0) {
                return `${name} requires at least 1 adult guest (currently ${children} ${children === 1 ? 'child' : 'children'} only).`;
            }
            if (unit.type === 'cottage') {
                return '';
            }
            const adultLimit = Number(unit.max_adults || capacity);
            const childLimit = Number(unit.max_children || 0);
            const extraCap = Number(unit.extra_capacity || 0);
            const extraMaxAge = unit.extra_max_age !== null && unit.extra_max_age !== undefined && unit.extra_max_age !== ''
                ? Number(unit.extra_max_age) : null;
            const extraAdultsAllowed = extraMaxAge === null ? extraCap : 0;

            if (adults > adultLimit + extraAdultsAllowed) {
                if (extraCap > 0 && extraMaxAge !== null) {
                    return `${name} allows up to ${adultLimit} ${adultLimit === 1 ? 'adult' : 'adults'} (the +${extraCap} extra ${extraCap === 1 ? 'slot is' : 'slots are'} for kids aged ${extraMaxAge} & below only).`;
                }
                return `${name} allows up to ${adultLimit + extraAdultsAllowed} ${(adultLimit + extraAdultsAllowed) === 1 ? 'adult' : 'adults'}.`;
            }
            const usedExtraByAdults = Math.max(0, adults - adultLimit);
            const remainingExtra = Math.max(0, extraCap - usedExtraByAdults);
            const unusedAdultSlots = Math.max(0, adultLimit - adults);
            const maxChildrenAllowed = childLimit + unusedAdultSlots + remainingExtra;
            if (children > maxChildrenAllowed) {
                return `${name} allows up to ${maxChildrenAllowed} ${maxChildrenAllowed === 1 ? 'child' : 'children'} with ${adults} ${adults === 1 ? 'adult' : 'adults'}.`;
            }
            const extraChildrenNeeded = Math.max(0, children - (childLimit + unusedAdultSlots));
            if (extraChildrenNeeded > 0 && extraMaxAge !== null) {
                const kidAges = assigned
                    .filter((g) => g.age !== null && g.age !== '' && !Number.isNaN(Number(g.age)) && Number(g.age) < 18)
                    .map((g) => Number(g.age));
                const qualifying = kidAges.filter((a) => a <= extraMaxAge).length;
                if (kidAges.length > 0 && qualifying < extraChildrenNeeded) {
                    return `${name}'s extra kid slot${extraCap === 1 ? '' : 's'} only allow children aged ${extraMaxAge} & below.`;
                }
            }
            return '';
        }

        function guestValidationError(g) {
            const assigned = assignments.get(g.key);
            if (assigned === REMOVED) return '';
            const label = fullNameOf(g);

            // Validate required fields on new guests or edited existing guests
            if (g.is_new || g.edited || isGuestEdited(g)) {
                if (!String(g.first_name || '').trim() || !String(g.last_name || '').trim()) {
                    return `Enter First Name and Last Name for ${g.is_new ? (label || 'newly added guest') : label}.`;
                }
                if (g.age === null || g.age === '' || Number.isNaN(Number(g.age)) || Number(g.age) < 0 || Number(g.age) > 120) {
                    return `Enter a valid age (0–120) for ${label}.`;
                }
            }

            // Existing senior claim age guard when edited
            if (hasActiveExistingClaim(g) && g.age !== null && g.age !== '' && !Number.isNaN(Number(g.age))) {
                if (String(g.discount_name || '').toLowerCase().includes('senior') && Number(g.age) < 60) {
                    return `Senior Citizen discount for ${label} requires age 60 or above.`;
                }
            }

            // Newly declared discount validation
            if (!hasActiveExistingClaim(g) && g.new_discount_id) {
                const disc = discountById.get(Number(g.new_discount_id));
                if (!disc) return `Selected discount for ${label} is unavailable.`;
                const ageNum = (g.age !== null && g.age !== '' && !Number.isNaN(Number(g.age))) ? Number(g.age) : null;
                if (ageNum === null) {
                    return `Enter age for ${label} before declaring ${disc.name}.`;
                }
                if (ageNum <= 2) {
                    return `Free infants (age 0–2) like ${label} already have free admission and cannot stack ${disc.name}.`;
                }
                if (disc.is_senior && ageNum < 60) {
                    return `Senior Citizen discount for ${label} requires age 60 or above.`;
                }
                if (disc.requires_id) {
                    const idNum = String(g.new_id_number || '').trim();
                    if (idNum.length < 3) {
                        return `Enter the ${disc.required_id_label || 'ID'} number for ${label}.`;
                    }
                    if (!proofFiles.has(g.key)) {
                        return `Upload a supporting ${disc.required_id_label || 'ID'} photo for ${label}.`;
                    }
                }
            }
            return '';
        }

        function error() {
            if (!stays.length) return 'Select at least one accommodation.';
            const unassignedList = guests.filter((g) => assignments.get(g.key) === UNASSIGNED);
            if (unassignedList.length) {
                const names = unassignedList.slice(0, 2).map((g) => fullNameOf(g)).join(', ');
                return `Assign or remove every guest before reviewing changes (${names}).`;
            }

            // Per-guest field & discount validation + duplicate ID check
            const seenIds = new Set();
            for (const g of guests) {
                if (assignments.get(g.key) === REMOVED) continue;
                if (hasActiveExistingClaim(g) && g.discount_id_number) {
                    seenIds.add(String(g.discount_id_number).trim().toLowerCase());
                }
            }
            for (const g of guests) {
                const gErr = guestValidationError(g);
                if (gErr) return gErr;
                if (assignments.get(g.key) !== REMOVED && !hasActiveExistingClaim(g) && g.new_discount_id) {
                    const disc = discountById.get(Number(g.new_discount_id));
                    if (disc?.requires_id) {
                        const norm = String(g.new_id_number || '').trim().toLowerCase();
                        if (seenIds.has(norm)) {
                            return `Duplicate ID number (${g.new_id_number.trim()}) detected across guests in this reservation.`;
                        }
                        seenIds.add(norm);
                    }
                }
            }

            // Accommodation availability, minimum occupancy, adult requirement & capacity
            for (const stay of stays) {
                const unit = units.get(stay.unit_id);
                const name = unitLabel(unit);
                if (!unit || blocked(stay.unit_id)) {
                    return `${name} is unavailable for the selected dates.`;
                }
                const occErr = unitOccupancyError(unit, occupants(stay.unit_id));
                if (occErr) return occErr;
            }
            return '';
        }

        function options(current, addOnly) {
            const selected = new Set(stays.map((stay) => stay.unit_id));
            return catalog.filter((unit) => unit.id === current || (!selected.has(unit.id)
                && unit.available && (!meta.stay_type || meta.stay_type !== 'hour' || unit.hourly)
                && (!addOnly || meta.can_add_room))).map((unit) => {
                const label = `${unit.name} · up to ${unit.capacity} guests · ${money.format(unit.rate)}`
                    + (blocked(unit.id) ? ' · Unavailable' : '');
                return `<option value="${unit.id}" ${unit.id === current ? 'selected' : ''} ${blocked(unit.id) && unit.id !== current ? 'disabled' : ''}>${esc(label)}</option>`;
            }).join('');
        }

        function addNewGuest(preferredUnitId) {
            let targetUnitId = preferredUnitId ? Number(preferredUnitId) : null;
            if (!targetUnitId || !stays.some((s) => s.unit_id === targetUnitId)) {
                const withRoom = stays.find((s) => occupants(s.unit_id).length < (units.get(s.unit_id)?.capacity ?? 0));
                targetUnitId = withRoom ? withRoom.unit_id : (stays[0]?.unit_id ?? null);
            }
            const key = `new:g${newGuestSeq++}`;
            const newGuest = {
                key,
                id: null,
                booking_id: null,
                original_unit_id: null,
                first_name: '',
                middle_name: '',
                last_name: '',
                name: `New Guest #${guests.length + 1}`,
                age: '',
                adult: true,
                claim_id: null,
                primary: false,
                discount_id: null,
                discount_name: null,
                discount_status: null,
                discount_id_number: '',
                is_new: true,
                edited: true,
                new_discount_id: '',
                new_id_number: '',
            };
            guests.push(newGuest);
            assignments.set(key, targetUnitId ? String(targetUnitId) : UNASSIGNED);
            expandedKeys.add(key);
            render(`[data-guest-field="first_name"][data-guest-key="${key}"]`);
            onChange();
        }

        function guestStatusBadges(g, currentAssign) {
            const badges = [];
            if (currentAssign === REMOVED) {
                badges.push('<span class="inline-flex items-center rounded-full bg-rose-50 px-2 py-0.5 text-[10px] font-bold text-rose-700 border border-rose-200">Removed</span>');
            } else if (g.is_new) {
                badges.push('<span class="inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-700 border border-emerald-200">New</span>');
            } else if (currentAssign === UNASSIGNED) {
                badges.push('<span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-bold text-amber-800 border border-amber-200">Unassigned</span>');
            } else if (g.original_unit_id && Number(currentAssign) !== g.original_unit_id) {
                badges.push(`<span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-[10px] font-bold text-sky-700 border border-sky-200">Transferred · from ${esc(unitNameById(g.original_unit_id))}</span>`);
            } else {
                badges.push('<span class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600 border border-slate-200">Existing</span>');
            }

            if (!g.is_new && isGuestEdited(g) && currentAssign !== REMOVED) {
                badges.push('<span class="inline-flex items-center rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-bold text-indigo-700 border border-indigo-200">Edited</span>');
            }

            if (hasActiveExistingClaim(g)) {
                const approved = g.discount_status === 'approved';
                badges.push(`<span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold ${approved ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-800 border border-amber-200'}">${esc(g.discount_name || 'Discount')} · ${approved ? 'Verified' : 'Pending'}</span>`);
            } else if (g.new_discount_id && currentAssign !== REMOVED) {
                const disc = discountById.get(Number(g.new_discount_id));
                if (disc) {
                    const hasProof = !disc.requires_id || proofFiles.has(g.key);
                    badges.push(`<span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold ${hasProof ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'bg-rose-50 text-rose-700 border border-rose-200'}">${esc(disc.name)} · ${hasProof ? 'For Review' : 'ID Photo Needed'}</span>`);
                }
            }
            return badges.join('');
        }

        function renderGuestEditor(g) {
            const activeExistingClaim = hasActiveExistingClaim(g);
            const selectedDisc = !activeExistingClaim && g.new_discount_id ? discountById.get(Number(g.new_discount_id)) : null;
            const ageNum = g.age !== null && g.age !== '' && !Number.isNaN(Number(g.age)) ? Number(g.age) : null;
            const isInfant = ageNum !== null && ageNum <= 2;
            const attachedFile = proofFiles.get(g.key);

            const discountOptions = discounts.map((d) => {
                const disabledInfant = isInfant;
                const disabledSenior = d.is_senior && ageNum !== null && ageNum < 60;
                const disabled = disabledInfant || disabledSenior;
                const suffix = disabledSenior ? ' (Requires age 60+)' : (d.requires_id ? ` · ${d.required_id_label || 'ID required'}` : '');
                return `<option value="${d.id}" ${String(g.new_discount_id) === String(d.id) ? 'selected' : ''} ${disabled ? 'disabled' : ''}>${esc(d.name)} (${esc(d.formatted_value)})${esc(suffix)}</option>`;
            }).join('');

            const discountBlock = activeExistingClaim
                ? `<div class="rounded-lg border border-emerald-200 bg-emerald-50/70 px-3 py-2 text-[11px] text-emerald-800 flex items-start gap-2">
                        <i class="bi bi-shield-check mt-0.5 shrink-0"></i>
                        <span><strong>${esc(g.discount_name || 'Guest Discount')} (${g.discount_status === 'approved' ? 'Verified' : 'Pending Review'})</strong> is automatically preserved for this guest — no document resubmission needed.</span>
                   </div>`
                : (discounts.length > 0 ? `
                    <div class="space-y-2.5 pt-2 border-t border-slate-200/80">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Guest Discount <span class="font-normal text-slate-400">(Senior Citizen / PWD — Optional)</span></label>
                            <select class="form-select form-select-sm text-xs rounded-lg" data-guest-field="new_discount_id" data-guest-key="${esc(g.key)}" ${isInfant ? 'disabled' : ''}>
                                <option value="">${isInfant ? 'Free Admission (Age 0–2 — cannot stack discount)' : 'No guest discount'}</option>
                                ${discountOptions}
                            </select>
                        </div>
                        ${selectedDisc ? `
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 rounded-lg border border-sky-200 bg-sky-50/60 p-2.5">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-700 mb-1">${esc(selectedDisc.required_id_label || 'ID')} Number <span class="text-rose-600">*</span></label>
                                    <input type="text" class="form-control form-control-sm text-xs rounded-lg" maxlength="60"
                                        placeholder="Enter ID number"
                                        value="${esc(g.new_id_number || '')}"
                                        data-guest-field="new_id_number" data-guest-key="${esc(g.key)}">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Supporting ${esc(selectedDisc.required_id_label || 'ID')} Photo <span class="text-rose-600">*</span></label>
                                    <input type="file" accept="image/jpeg,image/png,image/webp,application/pdf"
                                        class="form-control form-control-sm text-xs rounded-lg"
                                        data-guest-proof="${esc(g.key)}">
                                    <p class="mb-0 mt-1 text-[10px] ${attachedFile ? 'text-emerald-700 font-semibold' : 'text-slate-500'}">
                                        ${attachedFile ? `<i class="bi bi-paperclip"></i> Attached: ${esc(attachedFile.name)}` : 'JPG, PNG, WebP, or PDF (max 5 MB). Verified after submission.'}
                                    </p>
                                </div>
                            </div>
                        ` : ''}
                    </div>
                ` : '');

            const rowErr = guestValidationError(g);

            return `<div class="mt-2.5 rounded-xl border border-slate-200 bg-slate-50/80 p-3 space-y-2.5" data-guest-editor="${esc(g.key)}">
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5">
                    <div class="sm:col-span-4">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">First Name <span class="text-rose-600">*</span></label>
                        <input type="text" class="form-control form-control-sm text-xs rounded-lg" maxlength="80" placeholder="First name"
                            value="${esc(g.first_name)}" data-guest-field="first_name" data-guest-key="${esc(g.key)}">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Middle <span class="font-normal text-slate-400">(opt.)</span></label>
                        <input type="text" class="form-control form-control-sm text-xs rounded-lg" maxlength="80" placeholder="Middle"
                            value="${esc(g.middle_name)}" data-guest-field="middle_name" data-guest-key="${esc(g.key)}">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Last Name <span class="text-rose-600">*</span></label>
                        <input type="text" class="form-control form-control-sm text-xs rounded-lg" maxlength="80" placeholder="Last name"
                            value="${esc(g.last_name)}" data-guest-field="last_name" data-guest-key="${esc(g.key)}">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Age <span class="text-rose-600">*</span></label>
                        <input type="number" min="0" max="120" class="form-control form-control-sm text-xs rounded-lg" placeholder="Age"
                            value="${g.age !== null && g.age !== undefined ? esc(g.age) : ''}" data-guest-field="age" data-guest-key="${esc(g.key)}">
                    </div>
                </div>
                ${discountBlock}
                ${rowErr ? `<p class="mb-0 text-[11px] font-semibold text-rose-700"><i class="bi bi-exclamation-circle me-1"></i>${esc(rowErr)}</p>` : ''}
                <div class="flex justify-end">
                    <button type="button" class="btn btn-sm btn-light border border-slate-200 text-[11px] font-bold px-2.5 py-1 rounded-lg"
                        data-guest-toggle-edit="${esc(g.key)}">Done</button>
                </div>
            </div>`;
        }

        function render(focusSelector) {
            const staysHost = root.querySelector('[data-party-stays]');
            staysHost.innerHTML = stays.map((stay, index) => {
                const unit = units.get(stay.unit_id);
                const assigned = occupants(stay.unit_id);
                const count = assigned.length;
                const adultsCount = assigned.filter((g) => g.adult).length;
                const capacity = unit?.capacity ?? 0;
                const slotsLeft = Math.max(0, capacity - count);
                const isAddedUnit = stay.booking_id === null;
                const isBlocked = blocked(stay.unit_id);
                const occErr = unit ? unitOccupancyError(unit, assigned) : '';
                const hasIssue = Boolean(isBlocked || occErr);

                const cardTitle = isAddedUnit
                    ? 'Additional Accommodation'
                    : (meta.can_change ? `Change ${unitLabel(unit)}` : unitLabel(unit));

                const statusPill = isAddedUnit
                    ? '<span class="inline-flex items-center rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 px-2 py-0.5 text-[10px] font-bold">Added</span>'
                    : '<span class="inline-flex items-center rounded-full bg-slate-100 text-slate-600 border border-slate-200 px-2 py-0.5 text-[10px] font-bold">Current</span>';

                return `<div class="rounded-2xl border ${hasIssue ? 'border-rose-300 bg-rose-50/30' : 'border-slate-200 bg-white'} p-3.5 space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            ${statusPill}
                            <span class="text-xs font-extrabold text-slate-800">${esc(cardTitle)}</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <button type="button"
                                class="inline-flex items-center gap-1 rounded-lg border border-sky-200 bg-sky-50 hover:bg-sky-100 px-2.5 py-1 text-[11px] font-bold text-sky-800 disabled:opacity-45 disabled:cursor-not-allowed"
                                data-party-add-guest-unit="${stay.unit_id}"
                                ${slotsLeft <= 0 || isBlocked ? 'disabled' : ''}
                                title="${slotsLeft <= 0 ? 'Accommodation is at full capacity' : 'Register a new guest in ' + esc(unitLabel(unit))}">
                                <i class="bi bi-person-plus-fill"></i> Add Guest
                            </button>
                            ${meta.can_change && (stays.length > 1 || isAddedUnit) ? `
                                <button type="button" class="inline-flex items-center gap-1 rounded-lg border border-rose-200 bg-white hover:bg-rose-50 px-2.5 py-1 text-[11px] font-bold text-rose-700"
                                    data-party-remove="${index}" aria-label="Remove ${esc(unitLabel(unit))}">
                                    <i class="bi bi-trash3"></i> Remove
                                </button>
                            ` : ''}
                        </div>
                    </div>
                    <div>
                        <select class="form-select text-sm rounded-xl" data-party-stay="${index}" ${meta.can_change ? '' : 'disabled'} aria-label="${esc(cardTitle)}">
                            ${options(stay.unit_id, false)}
                        </select>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span class="font-semibold ${hasIssue ? 'text-rose-700' : 'text-slate-600'}">
                            ${count} of ${capacity} guests · ${slotsLeft} ${slotsLeft === 1 ? 'slot' : 'slots'} left (${adultsCount} ${adultsCount === 1 ? 'adult' : 'adults'}${slotsLeft === 0 ? ' · Full' : ''})${isBlocked ? ' · Unavailable' : ''}
                        </span>
                        ${unit?.extra_capacity > 0 && unit?.extra_max_age !== null && unit?.extra_max_age !== undefined ? `
                            <span class="text-[11px] text-slate-500">Max ${unit.max_adults} adults · +${unit.extra_capacity} kids ≤${unit.extra_max_age} yrs</span>
                        ` : ''}
                    </div>
                    ${occErr ? `<p class="mb-0 text-[11px] font-semibold text-rose-700 flex items-start gap-1.5"><i class="bi bi-exclamation-triangle-fill mt-0.5 shrink-0"></i><span>${esc(occErr)}</span></p>` : ''}
                </div>`;
            }).join('');

            const add = root.querySelector('[data-party-add]');
            if (add) {
                add.innerHTML = '<option value="">Choose another accommodation to add…</option>' + options(null, true);
                add.disabled = stays.length >= 16;
            }
            const addRow = root.querySelector('[data-party-add-row]');
            if (addRow) addRow.hidden = !meta.can_add_room;

            const guestCountEl = root.querySelector('[data-party-guest-count]');
            if (guestCountEl) {
                const activeCount = guests.filter((g) => assignments.get(g.key) !== REMOVED).length;
                const newCount = guests.filter((g) => g.is_new && assignments.get(g.key) !== REMOVED).length;
                const removedCount = guests.filter((g) => !g.is_new && assignments.get(g.key) === REMOVED).length;
                const parts = [`${activeCount} active`];
                if (newCount > 0) parts.push(`${newCount} new`);
                if (removedCount > 0) parts.push(`${removedCount} removed`);
                guestCountEl.textContent = parts.join(' · ');
            }

            const guestsHost = root.querySelector('[data-party-guests]');
            guestsHost.innerHTML = guests.map((g, i) => {
                const current = assignments.get(g.key);
                const isRemoved = current === REMOVED;
                const isExpanded = expandedKeys.has(g.key) && !isRemoved;
                const displayName = fullNameOf(g);
                const rowErr = guestValidationError(g);

                const destinations = stays.map((stay) => {
                    const unit = units.get(stay.unit_id);
                    const full = occupants(stay.unit_id).length >= (unit?.capacity ?? 0);
                    const unavailable = blocked(stay.unit_id);
                    const selected = current === String(stay.unit_id);
                    return `<option value="${stay.unit_id}" ${selected ? 'selected' : ''} ${!selected && (full || unavailable) ? 'disabled' : ''}>
                        ${esc(unitLabel(unit))}${unavailable ? ' · Unavailable' : full && !selected ? ' · Full' : ''}
                    </option>`;
                });

                return `<div class="rounded-xl border ${rowErr ? 'border-rose-300 bg-rose-50/30' : (isRemoved ? 'border-slate-200 bg-slate-50/80 opacity-80' : 'border-slate-200 bg-white')} p-3">
                    <div class="flex flex-wrap items-center justify-between gap-2.5">
                        <div class="min-w-0 flex-1 space-y-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="text-xs font-extrabold ${isRemoved ? 'line-through text-slate-500' : 'text-slate-900'}">${esc(displayName)}</span>
                                <span class="text-[11px] font-medium text-slate-500">· ${esc(categoryLabel(g.age, g.adult))}</span>
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                ${guestStatusBadges(g, current)}
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                            ${!isRemoved ? `
                                <button type="button"
                                    class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 px-2 py-1 text-[11px] font-bold text-slate-700"
                                    data-guest-toggle-edit="${esc(g.key)}" aria-expanded="${isExpanded ? 'true' : 'false'}">
                                    <i class="bi ${isExpanded ? 'bi-chevron-up' : 'bi-pencil-square'}"></i> ${isExpanded ? 'Hide' : 'Edit'}
                                </button>
                            ` : ''}
                            <select class="form-select form-select-sm w-auto text-xs rounded-lg" data-party-guest="${i}" aria-label="Accommodation for ${esc(displayName)}">
                                <option value="" ${current === UNASSIGNED ? 'selected' : ''}>Unassigned</option>
                                ${destinations.join('')}
                                ${!g.is_new ? `<option value="removed" ${isRemoved ? 'selected' : ''}>No longer joining</option>` : ''}
                            </select>
                            ${g.is_new ? `
                                <button type="button" class="inline-flex items-center rounded-lg border border-rose-200 bg-white hover:bg-rose-50 px-2 py-1 text-[11px] font-bold text-rose-700"
                                    data-guest-delete-new="${esc(g.key)}" title="Remove newly added guest">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            ` : ''}
                        </div>
                    </div>
                    ${!isExpanded && rowErr ? `<p class="mb-0 mt-1.5 text-[11px] font-semibold text-rose-700"><i class="bi bi-exclamation-circle me-1"></i>${esc(rowErr)}</p>` : ''}
                    ${isExpanded ? renderGuestEditor(g) : ''}
                </div>`;
            }).join('');

            const errMsg = error();
            const messageEl = root.querySelector('[data-party-error]');
            if (messageEl) {
                messageEl.textContent = errMsg;
                messageEl.hidden = !errMsg;
            }
            if (focusSelector) {
                const target = root.querySelector(focusSelector);
                if (target) {
                    target.focus({ preventScroll: true });
                    if (target.tagName === 'INPUT' && target.type === 'text' && typeof target.setSelectionRange === 'function') {
                        const len = target.value.length;
                        target.setSelectionRange(len, len);
                    }
                }
            }
        }

        function activeFocusSelector(excludeEl) {
            const active = typeof document !== 'undefined' ? document.activeElement : null;
            if (!active || active === excludeEl || (typeof root.contains === 'function' && !root.contains(active))) return null;
            if (active.dataset?.guestField && active.dataset?.guestKey) {
                return `[data-guest-field="${active.dataset.guestField}"][data-guest-key="${active.dataset.guestKey}"]`;
            }
            if (active.dataset?.guestProof) {
                return `[data-guest-proof="${active.dataset.guestProof}"]`;
            }
            if ('partyGuest' in (active.dataset || {})) {
                return `[data-party-guest="${active.dataset.partyGuest}"]`;
            }
            return null;
        }

        function handleFieldUpdate(input, shouldRerender) {
            const key = input.dataset.guestKey;
            const field = input.dataset.guestField;
            const g = guests.find((item) => item.key === key);
            if (!g) return;

            const prevAgeWasInfant = g.age !== '' && g.age !== null && Number(g.age) <= 2;
            const prevAdult = g.adult;
            if (field === 'age') {
                const raw = input.value.trim();
                g.age = raw === '' ? '' : Number(raw);
                g.adult = raw === '' ? true : Number(raw) >= 18;
                if (g.age !== '' && Number(g.age) <= 2) {
                    g.new_discount_id = '';
                    g.new_id_number = '';
                    proofFiles.delete(g.key);
                }
            } else if (field === 'new_discount_id') {
                g.new_discount_id = input.value;
                if (!input.value) {
                    g.new_id_number = '';
                    proofFiles.delete(g.key);
                }
            } else {
                g[field] = input.value;
            }
            g.edited = g.is_new || isGuestEdited(g);

            const isTextLikeInput = input.tagName === 'INPUT';
            const ageChangedStructure = field === 'age' && (
                (g.age !== '' && g.age !== null && Number(g.age) <= 2) !== prevAgeWasInfant
                || g.adult !== prevAdult
            );

            if (shouldRerender && (!isTextLikeInput || ageChangedStructure)) {
                // QA-17: Never steal focus back to a blurring text/number input; preserve focus on the user's next target.
                const activeEl = typeof document !== 'undefined' ? document.activeElement : null;
                const nextSelector = isTextLikeInput
                    ? activeFocusSelector(input)
                    : (activeEl === input ? `[data-guest-field="${field}"][data-guest-key="${key}"]` : activeFocusSelector(input));
                render(nextSelector);
            } else {
                const card = typeof input.closest === 'function' ? input.closest('.rounded-xl') : null;
                if (card) {
                    const nameEl = card.querySelector('.text-xs.font-extrabold');
                    if (nameEl) nameEl.textContent = guestDisplayName(g);
                }
                const errMsg = error();
                const messageEl = root.querySelector('[data-party-error]');
                if (messageEl) {
                    messageEl.textContent = errMsg;
                    messageEl.hidden = !errMsg;
                }
            }
            onChange();
        }

        root.oninput = (event) => {
            const input = event.target;
            if (input.dataset?.guestField && input.tagName === 'INPUT') {
                handleFieldUpdate(input, false);
            }
        };

        root.onchange = (event) => {
            const input = event.target;
            if (input.dataset?.guestProof) {
                const key = input.dataset.guestProof;
                const file = input.files && input.files[0] ? input.files[0] : null;
                if (file) proofFiles.set(key, file);
                else proofFiles.delete(key);
                render(`[data-guest-proof="${key}"]`);
                onChange();
                return;
            }
            if (input.dataset?.guestField) {
                handleFieldUpdate(input, true);
                return;
            }
            if ('partyGuest' in input.dataset) {
                const index = Number(input.dataset.partyGuest);
                const g = guests[index];
                if (!g) return;
                assignments.set(g.key, input.value);
                if (input.value === REMOVED) expandedKeys.delete(g.key);
                render(`[data-party-guest="${index}"]`);
            } else if ('partyStay' in input.dataset && input.value) {
                const index = Number(input.dataset.partyStay);
                const stay = stays[index];
                const old = stay.unit_id;
                stay.unit_id = Number(input.value);
                for (const g of occupants(old)) assignments.set(g.key, String(stay.unit_id));
                render(`[data-party-stay="${index}"]`);
            } else if ('partyAdd' in input.dataset && input.value) {
                const unit_id = Number(input.value);
                const original = booked.get(unit_id);
                const booking_id = stays.some((stay) => stay.booking_id === original) ? null : original ?? null;
                stays.push({ booking_id, unit_id });
                render('[data-party-add]');
            } else {
                return;
            }
            onChange();
        };

        root.onclick = (event) => {
            const addGuestBtn = event.target.closest('[data-party-add-guest-unit], [data-party-add-guest]');
            if (addGuestBtn && ('partyAddGuestUnit' in (addGuestBtn.dataset || {}) || 'partyAddGuest' in (addGuestBtn.dataset || {}))) {
                const unitId = addGuestBtn.dataset.partyAddGuestUnit || null;
                addNewGuest(unitId);
                return;
            }
            const toggleEditBtn = event.target.closest('[data-guest-toggle-edit]');
            if (toggleEditBtn && 'guestToggleEdit' in (toggleEditBtn.dataset || {})) {
                const key = toggleEditBtn.dataset.guestToggleEdit;
                if (expandedKeys.has(key)) expandedKeys.delete(key);
                else expandedKeys.add(key);
                render(`[data-guest-toggle-edit="${key}"]`);
                return;
            }
            const delNewBtn = event.target.closest('[data-guest-delete-new]');
            if (delNewBtn && 'guestDeleteNew' in (delNewBtn.dataset || {})) {
                const key = delNewBtn.dataset.guestDeleteNew;
                guests = guests.filter((g) => g.key !== key);
                assignments.delete(key);
                expandedKeys.delete(key);
                proofFiles.delete(key);
                render();
                onChange();
                return;
            }
            const removeBtn = event.target.closest('[data-party-remove]');
            if (!removeBtn || !('partyRemove' in (removeBtn.dataset || {}))) return;
            const index = Number(removeBtn.dataset.partyRemove);
            for (const g of occupants(stays[index].unit_id)) assignments.set(g.key, UNASSIGNED);
            stays = stays.filter((_, i) => i !== index);
            render(stays[index] ? `[data-party-stay="${index}"]` : '[data-party-add]');
            onChange();
        };

        function buildGuestDetailsPayload() {
            const list = [];
            for (const g of guests) {
                const assigned = assignments.get(g.key);
                if (assigned === REMOVED) continue;
                const needsDetails = g.is_new || isGuestEdited(g) || (!hasActiveExistingClaim(g) && Boolean(g.new_discount_id));
                if (!needsDetails) continue;
                const entry = {
                    guest_key: g.key,
                    first_name: String(g.first_name || '').trim(),
                    middle_name: String(g.middle_name || '').trim() || null,
                    last_name: String(g.last_name || '').trim(),
                    age: g.age === '' || g.age === null ? null : Number(g.age),
                };
                if (!hasActiveExistingClaim(g) && g.new_discount_id) {
                    entry.discount_id = Number(g.new_discount_id);
                    entry.id_number = String(g.new_id_number || '').trim() || null;
                }
                list.push(entry);
            }
            return list;
        }

        function summary() {
            const added = [];
            const transferred = [];
            const edited = [];
            const removedList = [];
            const newDiscounts = [];
            for (const g of guests) {
                const assigned = assignments.get(g.key);
                const name = fullNameOf(g);
                if (assigned === REMOVED) {
                    removedList.push(name);
                    continue;
                }
                if (g.is_new) {
                    added.push(`${name} → ${unitNameById(assigned)}`);
                } else {
                    if (g.original_unit_id && Number(assigned) !== g.original_unit_id) {
                        transferred.push(`${name}: ${unitNameById(g.original_unit_id)} → ${unitNameById(assigned)}`);
                    }
                    if (isGuestEdited(g)) {
                        edited.push(name);
                    }
                }
                if (!hasActiveExistingClaim(g) && g.new_discount_id) {
                    const disc = discountById.get(Number(g.new_discount_id));
                    if (disc) newDiscounts.push(`${name} (${disc.name} · Pending review)`);
                }
            }
            return { added, transferred, edited, removed: removedList, newDiscounts };
        }

        render();
        return {
            error,
            dirty: () => stays.length !== booked.size
                || stays.some((stay) => booked.get(stay.unit_id) !== stay.booking_id)
                || guests.some((g) => g.is_new || isGuestEdited(g) || (!hasActiveExistingClaim(g) && Boolean(g.new_discount_id))
                    || assignments.get(g.key) !== (g.original_unit_id ? String(g.original_unit_id) : UNASSIGNED)),
            payload: () => {
                const data = {
                    accommodations: stays.map((stay) => ({ ...stay })),
                    guest_assignments: guests.map((g) => {
                        const value = assignments.get(g.key);
                        return {
                            guest_key: g.key,
                            unit_id: (value === REMOVED || value === UNASSIGNED) ? null : Number(value),
                        };
                    }),
                };
                const details = buildGuestDetailsPayload();
                if (details.length > 0) {
                    data.guest_details = details;
                }
                return data;
            },
            proofFiles: () => {
                const active = new Map();
                for (const g of guests) {
                    if (assignments.get(g.key) === REMOVED) continue;
                    if (!hasActiveExistingClaim(g) && g.new_discount_id && proofFiles.has(g.key)) {
                        active.set(g.key, proofFiles.get(g.key));
                    }
                }
                return active;
            },
            summary,
            applyAvailability: (data) => {
                results.clear();
                for (const [id, available] of data) results.set(Number(id), available);
                render();
            },
        };
    };
})();
