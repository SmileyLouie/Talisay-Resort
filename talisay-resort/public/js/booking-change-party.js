(function () {
    'use strict';

    const unmatched = '';
    const removed = 'removed';
    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[char]);

    window.createBookingChangeParty = function (root, meta, catalog, onChange) {
        const units = new Map(catalog.map(unit => [unit.id, unit]));
        const booked = new Map(meta.group_units.map(unit => [Number(unit.unit_id), Number(unit.booking_id)]));
        const guests = Object.entries(meta.guest_roster);
        let stays = [...booked].map(([unit_id, booking_id]) => ({ booking_id, unit_id }));
        const assignments = new Map(guests.map(([key, guest]) => [key, String(guest.unit_id)]));
        const results = new Map();
        const money = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });

        const occupants = unitId => guests.filter(([key]) => assignments.get(key) === String(unitId));
        const blocked = unitId => results.get(unitId) === false;
        const unitLabel = unit => unit ? unit.name : 'Accommodation';

        function error() {
            if (!stays.length) return 'Select at least one accommodation.';
            if (guests.some(([key]) => assignments.get(key) === unmatched)) return 'Assign or remove every guest before reviewing changes.';
            for (const stay of stays) {
                const unit = units.get(stay.unit_id);
                const assigned = occupants(stay.unit_id);
                const name = unitLabel(unit);
                if (!unit || blocked(stay.unit_id)) return name + ' is unavailable for these dates.';
                if (assigned.length > unit.capacity) return name + ' is full. Move a guest or choose a larger accommodation.';
                if (!assigned.some(([, guest]) => guest.adult)) return 'Assign at least one adult to ' + name + '.';
            }
            return '';
        }

        function options(current, addOnly) {
            const selected = new Set(stays.map(stay => stay.unit_id));
            return catalog.filter(unit => unit.id === current || (!selected.has(unit.id)
                && unit.available && (!meta.stay_type || meta.stay_type !== 'hour' || unit.hourly)
                && (!addOnly || meta.can_add_room))).map(unit => {
                const label = unit.name + ' · ' + unit.capacity + ' guests · ' + money.format(unit.rate)
                    + (blocked(unit.id) ? ' · Unavailable' : '');
                return `<option value="${unit.id}" ${unit.id === current ? 'selected' : ''} ${blocked(unit.id) && unit.id !== current ? 'disabled' : ''}>${esc(label)}</option>`;
            }).join('');
        }

        function render(focus) {
            root.querySelector('[data-party-stays]').innerHTML = stays.map((stay, index) => {
                const unit = units.get(stay.unit_id);
                const count = occupants(stay.unit_id).length;
                const capacity = unit?.capacity ?? 0;
                return `<div class="rounded-xl border border-slate-200 p-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <label class="grow text-xs font-bold">${meta.can_change ? 'Replace ' : ''}${esc(unitLabel(unit))}
                            <select class="form-select mt-1 text-sm" data-party-stay="${index}" ${meta.can_change ? '' : 'disabled'}>
                                ${options(stay.unit_id, false)}
                            </select>
                        </label>
                        ${meta.can_change ? `<button type="button" class="btn btn-outline-danger btn-sm" data-party-remove="${index}" aria-label="Remove ${esc(unitLabel(unit))}">Remove</button>` : ''}
                    </div>
                    <p class="mb-0 mt-1 text-xs ${count > capacity || blocked(stay.unit_id) ? 'text-rose-700' : 'text-slate-600'}">
                        ${count} of ${capacity} guests · ${Math.max(0, capacity - count)} slots left${blocked(stay.unit_id) ? ' · Unavailable' : ''}
                    </p>
                </div>`;
            }).join('');
            const add = root.querySelector('[data-party-add]');
            add.innerHTML = '<option value="">Choose another accommodation</option>' + options(null, true);
            add.disabled = stays.length >= 16;
            root.querySelector('[data-party-add-row]').hidden = !meta.can_add_room;
            root.querySelector('[data-party-guests]').innerHTML = guests.map(([key, guest], i) => {
                const current = assignments.get(key);
                const destinations = stays.map(stay => {
                    const unit = units.get(stay.unit_id);
                    const full = occupants(stay.unit_id).length >= (unit?.capacity ?? 0);
                    const unavailable = blocked(stay.unit_id);
                    const selected = current === String(stay.unit_id);
                    return `<option value="${stay.unit_id}" ${selected ? 'selected' : ''} ${!selected && (full || unavailable) ? 'disabled' : ''}>
                        ${esc(unitLabel(unit))}${unavailable ? ' · Unavailable' : full && !selected ? ' · Full' : ''}
                    </option>`;
                });
                const discBadge = guest.discount_name
                    ? `<span class="inline-flex items-center rounded-full px-1.5 py-0.5 text-[10px] font-semibold ${guest.discount_status === 'approved' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200'}">${esc(guest.discount_name)}${guest.discount_status === 'approved' ? ' · Verified' : ' · Pending'}</span>`
                    : '';
                return `<label class="flex flex-wrap items-center gap-2 rounded-lg border border-slate-200 p-2 text-xs">
                    <span class="grow font-semibold">${esc(guest.name)} <span class="font-normal text-slate-500">· ${guest.adult ? 'Adult' : 'Child'}</span> ${discBadge}</span>
                    <select class="form-select w-auto text-sm" data-party-guest="${i}" aria-label="Accommodation for ${esc(guest.name)}">
                        <option value="" ${current === unmatched ? 'selected' : ''}>Unassigned</option>
                        ${destinations.join('')}
                        <option value="removed" ${current === removed ? 'selected' : ''}>No longer joining</option>
                    </select>
                </label>`;
            }).join('');
            const message = root.querySelector('[data-party-error]');
            message.textContent = error();
            message.hidden = !message.textContent;
            if (focus) root.querySelector(focus)?.focus({preventScroll: true});
        }

        root.onchange = (event) => {
            const input = event.target;
            if ('partyGuest' in input.dataset) {
                const index = Number(input.dataset.partyGuest);
                assignments.set(guests[index][0], input.value);
                render(`[data-party-guest="${index}"]`);
            } else if ('partyStay' in input.dataset && input.value) {
                const index = Number(input.dataset.partyStay);
                const stay = stays[index];
                const old = stay.unit_id;
                stay.unit_id = Number(input.value);
                for (const [key] of occupants(old)) assignments.set(key, String(stay.unit_id));
                render(`[data-party-stay="${index}"]`);
            } else if ('partyAdd' in input.dataset && input.value) {
                const unit_id = Number(input.value);
                const original = booked.get(unit_id);
                const booking_id = stays.some(stay => stay.booking_id === original) ? null : original ?? null;
                stays.push({ booking_id, unit_id });
                render('[data-party-add]');
            } else {
                return;
            }
            onChange();
        };

        root.onclick = (event) => {
            const button = event.target.closest('[data-party-remove]');
            if (!button) return;
            const index = Number(button.dataset.partyRemove);
            for (const [key] of occupants(stays[index].unit_id)) assignments.set(key, unmatched);
            stays = stays.filter((_, i) => i !== index);
            render(stays[index] ? `[data-party-stay="${index}"]` : '[data-party-add]');
            onChange();
        };

        render();
        return {
            error,
            dirty: () => stays.length !== booked.size || stays.some(stay => booked.get(stay.unit_id) !== stay.booking_id)
                || guests.some(([key, guest]) => assignments.get(key) !== String(guest.unit_id)),
            payload: () => ({
                accommodations: stays.map(stay => ({ ...stay })),
                guest_assignments: [...assignments].map(([guest_key, value]) => ({
                    guest_key, unit_id: (value === removed || value === unmatched) ? null : Number(value)
                }))
            }),
            applyAvailability: data => {
                results.clear();
                for (const [id, available] of data) results.set(id, available);
                render();
            },
        };
    };
})();
