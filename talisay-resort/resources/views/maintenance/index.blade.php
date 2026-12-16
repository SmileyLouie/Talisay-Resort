@extends('layouts.app')

@section('title', 'File Maintenance - Talisay Smart Tourism')

@section('content')
@php
    $section = $section ?? 'variants';
    $rows = $rows ?? collect();
    $lists = [
        'variants'   => ['Room/Cottage Variants', 'bi-stars'],
        'payments'   => ['Payments', 'bi-wallet2'],
        'discounts'  => ['Discounts', 'bi-tag'],
        'vat'        => ['VAT / Tax', 'bi-percent'],
        'amenities'  => ['Amenities', 'bi-check2-square'],
        'replies'    => ['Chat replies', 'bi-chat-left-text'],
        'exclusive'  => ['Exclusive booking', 'bi-gem'],
        'roles'      => ['Staff Roles', 'bi-person-badge'],
        'policies'    => ['Cancellation & Reschedule', 'bi-calendar-x'],
        'downpayment' => ['Downpayment Policy', 'bi-wallet2'],
        'terms'       => ['Terms & Conditions', 'bi-file-text'],
    ];
    $copy = [
        'variants'   => 'Add a style for rooms only, cottages only, or both.',
        'payments'   => 'Guests pay online with Card, GCash, or GoTyme.',
        'discounts'  => 'Manage Senior Citizen, PWD, seasonal, and promotional discounts applied to bookings.',
        'exclusive'  => 'Edit the exclusive booking guests see: the title, description, information, nightly rate, and occasion choices.',
        'amenities'  => 'Wi-Fi, air-conditioning, and other features offered on a unit.',
        'replies'    => 'Questions the AI chatbot should answer. Separate words with commas. Guests hear the reply when their message matches.',
    ];
    $noun = [
        'variants'   => 'variant',
        'payments'   => 'payment method',
        'discounts'  => 'discount',
        'amenities'  => 'amenity',
        'replies'    => 'chat reply',
    ];
    $openCreate = $errors->any() && ! old('editing_id') && in_array($section, ['variants', 'amenities', 'discounts'], true);
@endphp

<style>
    .modal-dialog.unit-modal-dialog { max-width: 640px; max-height: calc(100vh - 2.5rem); margin: 1.25rem auto; }
    .unit-modal-content {
        max-height: calc(100vh - 2rem);
        overflow: hidden;
        display: flex;
        flex-direction: column;
    }
    .unit-modal-form {
        display: flex;
        flex-direction: column;
        min-height: 0;
        flex: 1 1 auto;
        overflow: hidden;
    }
    .unit-modal-form .modal-body { overflow-y: auto; min-height: 0; }
    .ex-occasions-editor {
        position: relative;
        display: flex;
        flex-direction: column;
        gap: 8px;
        width: 100%;
        max-width: 420px;
    }
    .ex-occasion-add {
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .ex-occasion-add input {
        flex: 1 1 auto;
        min-width: 0;
    }
    .ex-occasion-list {
        display: flex;
        flex-direction: column;
        gap: 6px;
        max-height: 220px;
        overflow-y: auto;
        padding-right: 2px;
    }
    .ex-occasion-item {
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .ex-occasion-num {
        width: 24px;
        height: 24px;
        border-radius: 6px;
        background: #f1f5f9;
        color: #475569;
        font-size: 11.5px;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .ex-occasion-item input {
        flex: 1 1 auto;
        min-width: 0;
    }
    .ex-occasion-remove {
        width: 32px;
        height: 32px;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        background: #fff;
        color: #ef4444;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .ex-occasion-remove:hover {
        background: #fff1f2;
        border-color: #fecdd3;
        color: #be123c;
    }
    html[data-theme="dark"] .ex-occasion-num { background: #232a34; color: #cbd5e1; }
    html[data-theme="dark"] .ex-occasion-remove { background: #1a2029; border-color: #2c3440; color: #fb7185; }
    html[data-theme="dark"] .ex-occasion-remove:hover { background: #3b1620; border-color: #6b2333; }
</style>

<div class="fm-page">
    <div class="fm-main">
        @if(!empty($onlyTab))
            @include('maintenance.records')
        @elseif($section === 'payments')
            @include('maintenance.payments')
        @elseif($section === 'vat')
            @include('maintenance.vat')
        @elseif($section === 'roles')
            @include('maintenance.roles')
        @elseif($section === 'policies')
            @include('maintenance.policies')
        @elseif($section === 'downpayment')
            @include('maintenance.downpayment')
        @elseif($section === 'terms')
            @include('maintenance.terms')
        @elseif($section === 'exclusive')
            @php
                $occasionLines = collect(preg_split('/\r\n|\r|\n/', (string) ($exclusiveOccasions ?? '')))
                    ->map(fn ($line) => trim($line))
                    ->filter()
                    ->values();
                $exclusiveRows = [
                    ['key' => 'Title', 'value' => $exclusiveTitle ?? ''],
                    ['key' => 'Description', 'value' => $exclusiveDescription ?? ''],
                    ['key' => 'Information', 'value' => $exclusiveInformation ?? ''],
                    ['key' => 'Nightly price', 'value' => filled($exclusiveRate ?? null)
                        ? '₱'.number_format((float) $exclusiveRate, 2).' / night'
                        : 'Auto · ₱'.number_format((float) ($exclusiveComputed ?? 0), 2).' / night'],
                    ['key' => 'Occasions', 'value' => $occasionLines->isEmpty() ? 'None set' : $occasionLines->count().' choices'],
                ];
            @endphp
            <div class="res-head" style="margin-bottom: 1rem;">
                <div>
                    <h1 class="fm-title mb-1">Exclusive booking</h1>
                    <p class="fm-lead mb-0">{{ $copy['exclusive'] }}</p>
                </div>
                <div class="res-head-actions">
                    <button type="button" class="btn-ocean" data-bs-toggle="modal" data-bs-target="#editExclusiveModal">
                        <i class="bi bi-pencil"></i>
                        <span>Edit exclusive booking</span>
                    </button>
                </div>
            </div>

            <div class="fm-table-wrap mb-4">
                <div class="table-responsive">
                    <table class="table-clean">
                        <thead>
                            <tr>
                                <th>Setting</th>
                                <th>Value</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($exclusiveRows as $item)
                            <tr>
                                <td><strong>{{ $item['key'] }}</strong></td>
                                <td style="white-space: pre-wrap;">{{ \Illuminate\Support\Str::limit($item['value'], 160) }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <h2 class="fm-title">Occasion choices</h2>
            <p class="fm-lead">These appear on the exclusive booking form.</p>
            <div class="fm-table-wrap">
                <div class="table-responsive">
                    <table class="table-clean">
                        <thead>
                            <tr>
                                <th style="width:4rem;">#</th>
                                <th>Occasion</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($occasionLines as $i => $line)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td><strong>{{ $line }}</strong></td>
                                <td>
                                    <div class="fm-table-actions">
                                        @php
                                            $remainingOccasions = $occasionLines->reject(fn ($_, $idx) => $idx === $i)->implode("\n");
                                        @endphp
                                        <form method="POST" action="{{ route('settings.save') }}" onsubmit="return confirm('Remove &quot;{{ addslashes($line) }}&quot; from occasion choices?')">
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="return_section" value="exclusive">
                                            <input type="hidden" name="settings[exclusive_occasions]" value="{{ $remainingOccasions }}">
                                            <button type="submit" class="font-semibold text-rose-600 bg-transparent border-0 p-0 text-xs">Remove</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="3" class="text-slate-400">No occasions saved yet. Use Edit exclusive booking to add them.</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="modal fade" id="editExclusiveModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered unit-modal-dialog">
                    <div class="modal-content manual-modal unit-modal-content">
                        <form method="POST" action="{{ route('settings.save') }}" class="unit-modal-form">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="return_section" value="exclusive">
                            <div class="manual-head">
                                <div>
                                    <h5>Edit exclusive booking</h5>
                                    <p>Update what guests see on the exclusive booking page and form.</p>
                                </div>
                                <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="Close">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                            <div class="modal-body unit-modal-body">
                                @if($errors->any())
                                    <div class="unit-modal-error" role="alert">{{ $errors->first() }}</div>
                                @endif
                                <div class="fm-row">
                                    <label>Title <span class="req-star">*</span><span class="hint">Shown as the heading on the exclusive booking page and in the booking form.</span></label>
                                    <input type="text" name="settings[exclusive_title]" value="{{ old('settings.exclusive_title', $exclusiveTitle) }}" class="form-control-clean text-xs" minlength="3" maxlength="120" required aria-label="Title">
                                </div>
                                <div class="fm-row">
                                    <label>Description <span class="req-star">*</span><span class="hint">The paragraph under the heading. This is what guests read first.</span></label>
                                    <textarea name="settings[exclusive_description]" rows="4" class="form-control-clean text-xs" minlength="10" maxlength="3000" required aria-label="Description">{{ old('settings.exclusive_description', $exclusiveDescription) }}</textarea>
                                </div>
                                <div class="fm-row">
                                    <label>Information <span class="req-star">*</span><span class="hint">The details in “What this booking is.” Rate, dates, and the visitor cap stay live.</span></label>
                                    <textarea name="settings[exclusive_information]" rows="4" class="form-control-clean text-xs" minlength="10" maxlength="3000" required aria-label="Information">{{ old('settings.exclusive_information', $exclusiveInformation) }}</textarea>
                                </div>
                                <div class="fm-row">
                                    <label>Nightly price<span class="hint">Leave blank to use the sum of room and cottage nightly rates (₱{{ number_format($exclusiveComputed ?? 0, 2) }} right now).</span></label>
                                    <div class="flex items-center gap-2">
                                        <input type="number" step="0.01" min="0" max="10000000" name="settings[exclusive_nightly_rate]" value="{{ old('settings.exclusive_nightly_rate', $exclusiveRate) }}" class="form-control-clean text-xs" style="max-width: 180px;" placeholder="Nightly rate" aria-label="Nightly price">
                                        <span class="text-xs text-slate-400">PHP / night</span>
                                    </div>
                                </div>
                                <div class="fm-row">
                                    <label>What is this booking for?<span class="hint">Add a new occasion choice to the exclusive booking form.</span></label>
                                    <div class="ex-occasions-editor" id="exOccasionsEditor">
                                        <div class="ex-occasion-add">
                                            <input type="text" id="exOccasionAddInput" class="form-control-clean text-xs" maxlength="80" placeholder="Occasion name" data-no-validate="true">
                                            <button type="button" class="btn-ocean text-xs" id="exOccasionAddBtn" style="flex-shrink:0;white-space:nowrap;">
                                                <i class="bi bi-plus-lg"></i>
                                                <span>Add occasion</span>
                                            </button>
                                        </div>
                                        <div id="exOccasionAddError" class="av-msg" hidden></div>
                                        <div id="exOccasionAddedChips" class="flex flex-wrap gap-1.5" hidden></div>
                                        <textarea name="settings[exclusive_occasions]" id="exOccasionsHidden" rows="2" class="form-control-clean text-xs" maxlength="3000" data-no-validate="true" aria-label="Occasion choices" style="position:absolute;opacity:0;pointer-events:none;height:1px;width:1px;padding:0;border:0;">{{ old('settings.exclusive_occasions', $exclusiveOccasions) }}</textarea>
                                    </div>
                                </div>
                            </div>
                            <div class="manual-foot">
                                <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn-ocean">Save exclusive booking</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            @if($errors->any())
            <script>
            document.addEventListener('DOMContentLoaded', function () {
                const modal = document.getElementById('editExclusiveModal');
                if (modal && window.bootstrap) bootstrap.Modal.getOrCreateInstance(modal).show();
            });
            </script>
            @endif
            <script>
            document.addEventListener('DOMContentLoaded', function () {
                const addInput = document.getElementById('exOccasionAddInput');
                const addBtn = document.getElementById('exOccasionAddBtn');
                const addError = document.getElementById('exOccasionAddError');
                const chipsEl = document.getElementById('exOccasionAddedChips');
                const hiddenEl = document.getElementById('exOccasionsHidden');
                if (!addInput || !addBtn || !hiddenEl) return;

                const baseLines = @json($occasionLines->values()->all());
                const newlyAdded = [];

                function showError(msg) {
                    if (!addError) return;
                    if (!msg) {
                        addError.textContent = '';
                        addError.hidden = true;
                        addInput.classList.remove('av-bad');
                    } else {
                        addError.textContent = msg;
                        addError.hidden = false;
                        addInput.classList.add('av-bad');
                    }
                }

                function canonical(val) {
                    return String(val || '').toLowerCase().replace(/[^a-z0-9]+/g, '');
                }

                function syncOccasions() {
                    const pendingInput = addInput.value.trim().replace(/\s+/g, ' ');
                    const all = baseLines.concat(newlyAdded);
                    if (pendingInput && !all.some((x) => canonical(x) === canonical(pendingInput))) {
                        const letters = (pendingInput.match(/[A-Za-zÀ-ÖØ-öø-ÿÑñ]/g) || []).length;
                        if (letters >= 2 && /[aeiouyAEIOUYÀ-ÖØ-öø-ÿ]/.test(pendingInput) && !/(.)\1{3,}/.test(pendingInput)) {
                            all.push(pendingInput);
                        }
                    }
                    hiddenEl.value = all.join('\n');
                }

                function renderChips() {
                    if (!chipsEl) return;
                    chipsEl.innerHTML = '';
                    if (!newlyAdded.length) {
                        chipsEl.hidden = true;
                        return;
                    }
                    chipsEl.hidden = false;
                    newlyAdded.forEach((item, idx) => {
                        const badge = document.createElement('span');
                        badge.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold bg-sky-50 text-sky-700 border border-sky-200';
                        badge.textContent = '+ ' + item + ' ';
                        const rm = document.createElement('button');
                        rm.type = 'button';
                        rm.className = 'bg-transparent border-0 p-0 text-sky-500 hover:text-rose-600 font-bold leading-none';
                        rm.innerHTML = '&times;';
                        rm.title = 'Remove';
                        rm.addEventListener('click', function () {
                            newlyAdded.splice(idx, 1);
                            renderChips();
                            syncOccasions();
                        });
                        badge.appendChild(rm);
                        chipsEl.appendChild(badge);
                    });
                }

                function addOccasion() {
                    const val = addInput.value.trim().replace(/\s+/g, ' ');
                    if (!val) {
                        showError('Type an occasion name first.');
                        addInput.focus();
                        return;
                    }
                    const letters = (val.match(/[A-Za-zÀ-ÖØ-öø-ÿÑñ]/g) || []).length;
                    if (letters < 2 || !/[aeiouyAEIOUYÀ-ÖØ-öø-ÿ]/.test(val) || /(.)\1{3,}/.test(val)) {
                        showError('Enter a clear, valid occasion name.');
                        addInput.focus();
                        return;
                    }
                    const key = canonical(val);
                    const all = baseLines.concat(newlyAdded);
                    if (all.some((x) => canonical(x) === key)) {
                        showError('This occasion is already in the list.');
                        addInput.focus();
                        return;
                    }
                    showError('');
                    newlyAdded.push(val);
                    addInput.value = '';
                    renderChips();
                    syncOccasions();
                    addInput.focus();
                }

                addBtn.addEventListener('click', addOccasion);
                addInput.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        addOccasion();
                    }
                });
                addInput.addEventListener('input', function () {
                    if (addError && !addError.hidden) showError('');
                    syncOccasions();
                });
            });
            </script>
        @else
            <div class="res-head" style="margin-bottom: 1rem;">
                <div>
                    <h1 class="fm-title mb-1">{{ $lists[$section][0] ?? \Illuminate\Support\Str::headline((string) $section) }}</h1>
                    <p class="fm-lead mb-0">{{ $copy[$section] ?? '' }}</p>
                </div>
                @if(in_array($section, ['variants', 'amenities', 'discounts'], true))
                <div class="res-head-actions">
                    <button type="button" class="btn-ocean" data-bs-toggle="modal" data-bs-target="#createFmModal">
                        <i class="bi bi-plus-lg"></i>
                        <span>Add {{ $noun[$section] }}</span>
                    </button>
                </div>
                @endif
            </div>

            @if(isset($errors) && $errors->any() && ! old('editing_id'))
                <div class="fm-alert-error">{{ $errors->first() }}</div>
            @endif

            @if($section === 'amenities')
            @php
                $amenityTab = request()->query('type', 'all');
                if (! in_array($amenityTab, ['all', 'room', 'cottage'], true)) {
                    $amenityTab = 'all';
                }
                $roomAmenityCount = $rows->filter(fn ($r) => in_array($r->applies_to ?? 'both', ['room', 'both'], true))->count();
                $cottageAmenityCount = $rows->filter(fn ($r) => in_array($r->applies_to ?? 'both', ['cottage', 'both'], true))->count();
                $displayRows = match ($amenityTab) {
                    'room' => $rows->filter(fn ($r) => in_array($r->applies_to ?? 'both', ['room', 'both'], true))->values(),
                    'cottage' => $rows->filter(fn ($r) => in_array($r->applies_to ?? 'both', ['cottage', 'both'], true))->values(),
                    default => $rows,
                };
            @endphp
            <div class="flex flex-wrap items-center gap-2 mb-3">
                <a href="{{ route('maintenance.section', ['section' => 'amenities']) }}"
                   class="btn-secondary-clean text-xs no-underline {{ $amenityTab === 'all' ? 'is-active' : '' }}"
                   style="width:auto;{{ $amenityTab === 'all' ? 'background:#0284c7;color:#fff;border-color:#0284c7;' : '' }}">
                    {{ __('All amenities') }} ({{ $rows->count() }})
                </a>
                <a href="{{ route('maintenance.section', ['section' => 'amenities', 'type' => 'room']) }}"
                   class="btn-secondary-clean text-xs no-underline {{ $amenityTab === 'room' ? 'is-active' : '' }}"
                   style="width:auto;{{ $amenityTab === 'room' ? 'background:#0284c7;color:#fff;border-color:#0284c7;' : '' }}">
                    <i class="bi bi-door-closed me-1"></i>{{ __('Room amenities') }} ({{ $roomAmenityCount }})
                </a>
                <a href="{{ route('maintenance.section', ['section' => 'amenities', 'type' => 'cottage']) }}"
                   class="btn-secondary-clean text-xs no-underline {{ $amenityTab === 'cottage' ? 'is-active' : '' }}"
                   style="width:auto;{{ $amenityTab === 'cottage' ? 'background:#0284c7;color:#fff;border-color:#0284c7;' : '' }}">
                    <i class="bi bi-house-door me-1"></i>{{ __('Cottage amenities') }} ({{ $cottageAmenityCount }})
                </a>
            </div>
            @else
                @php $displayRows = $rows; @endphp
            @endif

            <div class="fm-table-wrap">
                <div class="table-responsive">
                    <table class="table-clean">
                        <thead>
                            <tr>
                                @if($section === 'variants')
                                    <th>Variant</th>
                                    <th>Applies to</th>
                                    <th>Status</th>
                                    <th></th>
                                @elseif($section === 'discounts')
                                    <th>Discount</th>
                                    <th>Code</th>
                                    <th>Rate / Amount</th>
                                    <th>Applies to</th>
                                    <th>Validity</th>
                                    <th>Status</th>
                                    <th></th>
                                @elseif($section === 'amenities')
                                    <th>Amenity</th>
                                    <th>Applies to</th>
                                    <th>Status</th>
                                    <th></th>
                                @else
                                    <th>Name</th>
                                    <th>Status</th>
                                    <th></th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($displayRows as $row)
                            <tr>
                                @if($section === 'variants')
                                    <td><strong>{{ $row->label }}</strong></td>
                                    <td>{{ $row->applies_to === 'room' ? 'Rooms only' : ($row->applies_to === 'cottage' ? 'Cottages only' : 'Rooms and cottages') }}</td>
                                    <td><span class="{{ $row->is_active ? 'fm-status-on' : 'fm-status-off' }}">{{ $row->is_active ? 'Active' : 'Hidden' }}</span></td>
                                @elseif($section === 'discounts')
                                    <td>
                                        <strong>{{ $row->name }}</strong>
                                        @if($row->requires_id)
                                            <div class="text-[11px] text-sky-700 font-semibold">Valid ID required</div>
                                        @endif
                                        @if($row->description)
                                            <div class="text-[11px] text-slate-500">{{ \Illuminate\Support\Str::limit($row->description, 70) }}</div>
                                        @endif
                                    </td>
                                    <td>{!! $row->code ? '<code class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-xs font-bold">'.e($row->code).'</code>' : '<span class="text-slate-400">—</span>' !!}</td>
                                    <td>
                                        <strong class="text-emerald-700">{{ $row->formattedValue() }}</strong>
                                        @if((float) $row->min_amount > 0)
                                            <div class="text-[11px] text-slate-500">Min ₱{{ number_format((float) $row->min_amount, 2) }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $row->appliesToLabel() }}</td>
                                    <td class="text-xs text-slate-600">
                                        @if($row->valid_from || $row->valid_until)
                                            {{ $row->valid_from ? $row->valid_from->format('m/d/Y') : 'Any' }} – {{ $row->valid_until ? $row->valid_until->format('m/d/Y') : 'No expiry' }}
                                        @else
                                            Always valid
                                        @endif
                                    </td>
                                    <td><span class="{{ $row->is_active ? 'fm-status-on' : 'fm-status-off' }}">{{ $row->is_active ? 'Active' : 'Inactive' }}</span></td>
                                @elseif($section === 'amenities')
                                    <td><strong>{{ $row->name }}</strong></td>
                                    <td>{{ ($row->applies_to ?? 'both') === 'room' ? 'Rooms only' : (($row->applies_to ?? 'both') === 'cottage' ? 'Cottages only' : 'Rooms and cottages') }}</td>
                                    <td><span class="{{ $row->is_active ? 'fm-status-on' : 'fm-status-off' }}">{{ $row->is_active ? 'Active' : 'Hidden' }}</span></td>
                                @else
                                    <td><strong>{{ $row->name ?? $row->keyword ?? $row->title ?? 'Item' }}</strong></td>
                                    <td><span class="{{ ($row->is_active ?? true) ? 'fm-status-on' : 'fm-status-off' }}">{{ ($row->is_active ?? true) ? 'Active' : 'Hidden' }}</span></td>
                                @endif
                                <td>
                                    <div class="fm-table-actions">
                                        <button type="button" class="btn-secondary-clean text-xs" style="width:auto;" data-bs-toggle="modal" data-bs-target="#editFmModal-{{ $row->id }}">Edit</button>
                                        @if($section === 'variants' || !($row->is_system ?? false))
                                        <form action="{{ route('maintenance.destroy', [$section, $row->id]) }}" method="POST" onsubmit="return confirm({{ $section === 'variants' ? "'Remove this variant? Any rooms or cottages using it will be updated automatically.'" : "'Remove this record?'" }})">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="font-semibold text-rose-600 bg-transparent border-0 p-0 text-xs">Remove</button>
                                        </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="7" class="text-slate-400">Nothing saved here yet. Use Add {{ $noun[$section] ?? 'item' }} to create one.</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @if(in_array($section, ['variants', 'amenities', 'discounts'], true))
            <div class="modal fade" id="createFmModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered unit-modal-dialog">
                    <div class="modal-content manual-modal unit-modal-content">
                        <form method="POST" action="{{ route('maintenance.store', $section) }}" enctype="multipart/form-data" class="unit-modal-form">
                            @csrf
                            <div class="manual-head">
                                <div>
                                    <h5>Add {{ $noun[$section] }}</h5>
                                    <p>It shows up on the matching page as soon as you save it.</p>
                                </div>
                                <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="Close">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                            <div class="modal-body unit-modal-body">
                                @if($errors->any() && ! old('editing_id'))
                                    <div class="unit-modal-error" role="alert">{{ $errors->first() }}</div>
                                @endif
                                @include('maintenance.fields', ['row' => null, 'section' => $section])
                            </div>
                            <div class="manual-foot">
                                <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn-ocean">Save</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            @foreach($rows as $row)
            <div class="modal fade" id="editFmModal-{{ $row->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered unit-modal-dialog">
                    <div class="modal-content manual-modal unit-modal-content">
                        <form method="POST" action="{{ route('maintenance.update', [$section, $row->id]) }}" enctype="multipart/form-data" class="unit-modal-form">
                            @csrf @method('PUT')
                            <input type="hidden" name="editing_id" value="{{ $row->id }}">
                            <div class="manual-head">
                                <div>
                                    <h5>Edit {{ $noun[$section] }}</h5>
                                    <p>Update this {{ $noun[$section] }} and save your changes.</p>
                                </div>
                                <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="Close">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                            <div class="modal-body unit-modal-body">
                                @if($errors->any() && (int) old('editing_id') === (int) $row->id)
                                    <div class="unit-modal-error" role="alert">{{ $errors->first() }}</div>
                                @endif
                                @include('maintenance.fields', ['row' => $row, 'section' => $section])
                            </div>
                            <div class="manual-foot">
                                <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn-ocean">Save changes</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            @endforeach

            @if($openCreate || ($errors->any() && old('editing_id')))
            <script>
            document.addEventListener('DOMContentLoaded', function () {
                @if($openCreate)
                const createModal = document.getElementById('createFmModal');
                if (createModal && window.bootstrap) bootstrap.Modal.getOrCreateInstance(createModal).show();
                @endif
                @if($errors->any() && old('editing_id'))
                const editModal = document.getElementById('editFmModal-' + @json((string) old('editing_id')));
                if (editModal && window.bootstrap) bootstrap.Modal.getOrCreateInstance(editModal).show();
                @endif
            });
            </script>
            @endif
            @endif
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    function showVerMsg(wrap, msg) {
        const el = wrap?.querySelector('[data-ver-msg]');
        if (!el) return;
        if (!msg) { el.textContent = ''; el.classList.add('hidden'); return; }
        el.textContent = msg;
        el.classList.remove('hidden');
    }

    function buildVerRow(record) {
        const div = document.createElement('div');
        div.className = 'flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5';
        div.setAttribute('data-ver-row', String(record.id));
        const safeName = String(record.name || '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        div.innerHTML =
            `<label class="flex items-center gap-2 text-xs font-medium text-slate-700 mb-0 cursor-pointer flex-1 min-w-0">` +
            `<input type="checkbox" name="required_verification_ids[]" value="${record.id}" checked onchange="if(this.checked){ var req=this.closest('[data-ver-maint]').querySelector('input[type=checkbox][name=requires_id]'); if(req) req.checked=true; }">` +
            `<span class="truncate" data-ver-name>${safeName}</span></label>` +
            `<div class="flex items-center gap-1.5 shrink-0">` +
            `<button type="button" class="text-[11px] font-semibold text-sky-600 hover:underline border-0 bg-transparent p-0" onclick="editVerificationType(${record.id}, this)">Edit</button>` +
            `<button type="button" class="text-[11px] font-semibold text-rose-600 hover:underline border-0 bg-transparent p-0" onclick="deleteVerificationType(${record.id}, this)">Remove</button>` +
            `</div>`;
        return div;
    }

    window.addVerificationType = async function (btn) {
        const wrap = btn.closest('[data-ver-maint]');
        const input = wrap?.querySelector('[data-ver-new-input]');
        const name = (input?.value || '').trim();
        if (name.length < 2) { showVerMsg(wrap, 'Enter at least 2 characters for the verification document name.'); return; }
        showVerMsg(wrap, '');
        btn.disabled = true;
        try {
            const res = await fetch('/file-maintenance/verification-types', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                body: JSON.stringify({ name: name, is_active: 1 })
            });
            const data = await res.json();
            if (!res.ok || !data.record) throw new Error(data.message || 'Could not add verification document.');
            document.querySelectorAll('[data-ver-items]').forEach(list => {
                const row = buildVerRow(data.record);
                if (list !== wrap.querySelector('[data-ver-items]')) {
                    const cb = row.querySelector('input[type="checkbox"]');
                    if (cb) cb.checked = false;
                }
                list.appendChild(row);
            });
            const req = wrap.querySelector('input[type="checkbox"][name="requires_id"]');
            if (req) req.checked = true;
            if (input) input.value = '';
        } catch (err) {
            showVerMsg(wrap, err.message || 'Failed to add verification document.');
        } finally {
            btn.disabled = false;
        }
    };

    window.editVerificationType = async function (id, btn) {
        const row = btn.closest('[data-ver-row]');
        const wrap = btn.closest('[data-ver-maint]');
        const nameEl = row?.querySelector('[data-ver-name]');
        const current = nameEl ? nameEl.textContent.trim() : '';
        const updated = window.prompt('Edit verification document / valid ID name:', current);
        if (updated === null || updated.trim() === '' || updated.trim() === current) return;
        showVerMsg(wrap, '');
        try {
            const res = await fetch('/file-maintenance/verification-types/' + encodeURIComponent(id), {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                body: JSON.stringify({ name: updated.trim(), is_active: 1 })
            });
            const data = await res.json();
            if (!res.ok) throw new Error(data.message || 'Could not update verification document.');
            document.querySelectorAll(`[data-ver-row="${id}"] [data-ver-name]`).forEach(el => {
                el.textContent = data.record?.name || updated.trim();
            });
        } catch (err) {
            showVerMsg(wrap, err.message || 'Failed to update verification document.');
        }
    };

    window.deleteVerificationType = async function (id, btn) {
        if (!window.confirm('Remove this verification document option?')) return;
        const wrap = btn.closest('[data-ver-maint]');
        showVerMsg(wrap, '');
        try {
            const res = await fetch('/file-maintenance/verification-types/' + encodeURIComponent(id), {
                method: 'DELETE',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() }
            });
            if (!res.ok) throw new Error('Could not remove verification document.');
            document.querySelectorAll(`[data-ver-row="${id}"]`).forEach(el => el.remove());
        } catch (err) {
            showVerMsg(wrap, err.message || 'Failed to remove verification document.');
        }
    };
})();
</script>
@endpush
