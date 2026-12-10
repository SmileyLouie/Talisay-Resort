{{-- Extends the primary layout template designed for dashboard panels --}}
@extends('layouts.app')

@php
    $section = $section ?? 'all';
    $tabCounts = $tabCounts ?? ['extensions' => 0, 'schedule' => 0, 'expirations' => 0];
@endphp

{{-- Sets the HTML document title for the bookings list view page --}}
@section('title', 'Bookings - Talisay Smart Tourism')

{{-- Defines the main content area section of the template --}}
@section('content')

    <div class="res-head">
        <div>
            <h1>{{ __('Bookings') }}</h1>
            <p>{{ __('All reservations in one place. Create a walk-in with Manual Booking, or a full-resort stay with Exclusive Booking.') }}
            </p>
        </div>
        <div class="res-head-actions">
            @if(auth()->user()->isAdmin() || auth()->user()->hasPermission('bookings', 'create'))
                <button type="button" class="btn-secondary-clean" data-bs-toggle="modal"
                    data-bs-target="#exclusiveBookingModal">
                    <i class="bi bi-stars"></i>
                    <span>{{ __('Exclusive') }}</span>
                </button>
            @endif
            <button type="button" class="btn-ocean" data-bs-toggle="modal" data-bs-target="#manualBookingModal">
                <i class="bi bi-plus-lg"></i>
                <span>{{ __('Manual Booking') }}</span>
            </button>
        </div>
    </div>

    {{-- Validation Errors Alert --}}
    @if(isset($errors) && $errors->any())
        <div class="mb-6 bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3.5 rounded-2xl shadow-sm">
            <div class="flex items-start gap-3">
                <i class="bi bi-exclamation-triangle text-rose-500 text-lg flex-shrink-0 mt-0.5"></i>
                <div>
                    <span class="text-sm font-bold block mb-1">{{ __('Please correct the following errors:') }}</span>
                    <ul class="text-xs list-disc list-inside space-y-0.5 mb-0 font-medium text-rose-700">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
        <form method="GET" action="{{ route('bookings.index') }}" id="filterForm" class="res-toolbar">
            <div class="res-search">
                <i class="bi bi-search"></i>
                <input type="search" name="search" class="form-control-clean"
                    placeholder="{{ __('Search booking reference or guest name') }}" value="{{ request('search') }}"
                    aria-label="{{ __('Search bookings') }}">
            </div>
            <select name="status" class="form-select-clean res-select" aria-label="{{ __('Status') }}"
                onchange="this.form.submit()">
                <option value="">{{ __('Status: all') }}</option>
                <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>{{ __('Pending') }}</option>
                <option value="waiting" {{ request('status') === 'waiting' ? 'selected' : '' }}>{{ __('Waiting') }}</option>
                <option value="check_in" {{ request('status') === 'check_in' ? 'selected' : '' }}>{{ __('Check in') }}
                </option>
                <option value="check_out" {{ request('status') === 'check_out' ? 'selected' : '' }}>{{ __('Check out') }}
                </option>
                <option value="no_show" {{ request('status') === 'no_show' ? 'selected' : '' }}>{{ __('No-show') }}</option>
                <option value="cancelled" {{ request('status') === 'cancelled' ? 'selected' : '' }}>{{ __('Cancelled') }}
                </option>
            </select>
            <select name="type" class="form-select-clean res-select" aria-label="{{ __('Type') }}"
                onchange="this.form.submit()">
                <option value="">{{ __('Type: all') }}</option>
                <option value="nightly" {{ request('type') === 'nightly' ? 'selected' : '' }}>{{ __('Nightly') }}</option>
                <option value="hourly" {{ request('type') === 'hourly' ? 'selected' : '' }}>{{ __('Hourly') }}</option>
                <option value="exclusive" {{ request('type') === 'exclusive' ? 'selected' : '' }}>{{ __('Exclusive') }}
                </option>
            </select>
            @if(request()->anyFilled(['status', 'search', 'type', 'focus']))
                <a href="{{ route('bookings.index') }}" class="res-clear">{{ __('Clear') }}</a>
            @endif
        </form>
        <div class="table-responsive">
            <table class="table-clean">
                <thead>
                    <tr>
                        <th>{{ __('Ref') }}</th>
                        <th>{{ __('Guest') }}</th>
                        <th>{{ __('Room/Cottage') }}</th>
                        <th>{{ __('Variant') }}</th>
                        <th>{{ __('In') }}</th>
                        <th>{{ __('Out') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th>Type</th>
                        <th>Total</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody data-live-region="booking-rows">
                    @php
                        $paymentMethodNames = collect($paymentMethods ?? [])->mapWithKeys(
                            fn($method) => [($method->code ?? $method['code'] ?? '') => ($method->name ?? $method['name'] ?? '')]
                        )->filter()->all();
                        if ($paymentMethodNames === []) {
                            $paymentMethodNames = \App\Models\PaymentMethod::labels();
                        }
                        $termsAccepted = \App\Models\Booking::termsAcceptedAt($bookings->pluck('id'));
                    @endphp
                    @forelse($bookings as $booking)
                                @php
                                    $stayPayload = [
                                        'extensions' => $booking->extensions->map(fn($e) => [
                                            'id' => $e->id,
                                            'status' => $e->statusLabel(),
                                            'nights' => (int) $e->additional_nights,
                                            'amount' => (float) $e->amount_due,
                                            'range' => ($e->extension_start?->format('m/d/Y') ?? '—') . ' → ' . ($e->extension_end?->format('m/d/Y') ?? '—'),
                                            'open' => $e->isOpen(),
                                            'approve_url' => route('bookings.extensions.approve', $e),
                                            'reject_url' => route('bookings.extensions.reject', $e),
                                        ])->values(),
                                        'schedule' => $booking->scheduleRequests->map(fn($s) => [
                                            'id' => $s->id,
                                            'type' => $s->typeLabel(),
                                            'status' => $s->statusLabel(),
                                            'time' => $s->requested_at?->format('g:i A'),
                                            'hours' => (float) $s->additional_hours,
                                            'amount' => (float) $s->amount_due,
                                            'open' => $s->isOpen(),
                                            'approve_url' => route('bookings.schedule-requests.approve', $s),
                                            'reject_url' => route('bookings.schedule-requests.reject', $s),
                                        ])->values(),
                                        'holds' => $booking->holds->map(fn($h) => [
                                            'id' => $h->id,
                                            'type' => str_replace('_', ' ', (string) $h->hold_type),
                                            'ends' => $h->hold_expiration?->format('m/d/Y · g:i A'),
                                            'release_url' => route('bookings.expirations.release', $h),
                                        ])->values(),
                                    ];
                                @endphp
                                <tr class="booking-row" data-id="{{ $booking->id }}">
                                    <td><span class="res-ref">{{ $booking->reference_no }}</span></td>
                                    <td>
                                        <span class="res-guest">{{ $booking->guest_name }}</span>
                                        @if($booking->user?->trashed())
                                            <div class="res-note">Account deleted</div>
                                        @endif
                                    </td>
                                    <td>
                                        {{ $booking->booking_type === 'special_resort' ? 'Full resort' : ($booking->accommodationUnit->unit_number ?? '—') }}
                                        @if($booking->modified_at)
                                            <div class="res-note">Modified</div>
                                        @endif
                                    </td>
                                    <td>{{ $booking->booking_type === 'special_resort' ? '—' : ($booking->accommodationUnit->variant_label ?? '—') }}
                                    </td>
                                    @php
                                        $hourIn = $hourOut = null;
                                        if ($booking->isHourly() && $booking->hour_start) {
                                            [$hourIn, $hourOut] = $booking->stayWindow();
                                        }
                                    @endphp
                                    <td>
                                        {{ ph_date($hourIn ?? $booking->checkInDate()) }}
                                        @if($hourIn)
                                            <div class="res-note">{{ $hourIn->format('g:i A') }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        {{ ph_date($hourOut ?? $booking->checkOutDate()) }}
                                        @if($hourOut)
                                            <div class="res-note">{{ $hourOut->format('g:i A') }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <span
                                            class="res-status res-status-{{ $booking->listStage() }}">{{ $booking->listStageLabel() }}</span>
                                        @if($booking->booking_type === 'special_resort' && $booking->admin_approval_status === 'pending')
                                            <div class="res-note">Needs approval</div>
                                        @endif
                                        @php
                                            $rowExt = $booking->extensions->first();
                                            $rowSched = $booking->scheduleRequests;
                                            $rowHold = $booking->holds->first();
                                        @endphp
                                        @if($rowExt || $rowSched->isNotEmpty() || $rowHold)
                                            <div class="stay-row-chips">
                                                @if($rowExt)
                                                    <span class="stay-chip stay-chip-ext" title="Open extension request">Ext</span>
                                                @endif
                                                @foreach($rowSched as $schedItem)
                                                    <span class="stay-chip stay-chip-sched"
                                                        title="{{ $schedItem->typeLabel() }}">{{ $schedItem->request_type === 'early_check_in' ? 'Early' : 'Late' }}</span>
                                                @endforeach
                                                @if($rowHold)
                                                    <span class="stay-chip stay-chip-hold" title="Active hold">Hold</span>
                                                @endif
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        @if($booking->isSpecialResort())
                                            <span class="res-exclusive">Exclusive</span>
                                        @else
                                            {{ $booking->isHourly() ? 'Hourly' : 'Nightly' }}
                                        @endif
                                    </td>
                                    <td class="res-money">₱{{ number_format($booking->total_amount, 2) }}</td>
                                    <td class="text-end">
                                        <button class="res-icon-btn" type="button" aria-label="Details" title="Details"
                                            data-id="{{ $booking->id }}" data-ref="{{ $booking->reference_no }}"
                                            data-user-id="{{ $booking->user_id ?? '' }}"
                                            data-hour-start="{{ $booking->hour_start ? substr((string) $booking->hour_start, 0, 5) : '' }}"
                                            data-hours-count="{{ (int) ($booking->hours_count ?? 1) }}"
                                            @php
                                                $rowActIds = $booking->activities->pluck('resort_activity_id')->filter()->map(fn ($v) => (int) $v)->values()->all();
                                                $rowActsPayload = $booking->activities->map(fn ($a) => [
                                                    'id' => (int) $a->id,
                                                    'resort_activity_id' => $a->resort_activity_id ? (int) $a->resort_activity_id : null,
                                                    'title' => (string) $a->title,
                                                    'price' => (float) $a->price,
                                                    'quantity' => max(1, (int) $a->quantity),
                                                ])->values()->all();
                                            @endphp
                                            data-activity-ids='@json($rowActIds)'
                                            data-activities='@json($rowActsPayload)'
                                            data-source="{{ $booking->booking_source ?? 'online' }}"
                                            data-type="{{ $booking->booking_type }}"
                                            data-approval="{{ $booking->admin_approval_status }}" data-name="{{ $booking->guest_name }}"
                                            data-phone="{{ $booking->guest_contact }}" data-email="{{ $booking->user->email ?? 'N/A' }}"
                                            data-unit="{{ $booking->booking_type === 'special_resort' ? 'Exclusive Full-Resort Booking (All ' . $openUnitCount . ' ' . ($openUnitCount === 1 ? 'Unit' : 'Units') . ')' : trim(($booking->accommodationUnit->unit_number ?? 'Accommodation Unit') . ($booking->accommodationUnit?->variant_label ? ' · ' . $booking->accommodationUnit->variant_label : '')) }}"
                                            data-unit-id="{{ $booking->accommodation_unit_id ?? '' }}"
                                            data-extra-hours="{{ (int) ($booking->extra_hours ?? 0) }}"
                                            data-eff-out="{{ $booking->effective_check_out_time ?? '' }}"
                                            data-taxable="{{ number_format((float) ($booking->taxable_amount ?? 0), 2) }}"
                                            data-tax="{{ number_format((float) ($booking->tax_amount ?? 0), 2) }}"
                                            data-tax-rate="{{ rtrim(rtrim(number_format((float) ($booking->tax_rate_applied ?? 12), 2), '0'), '.') }}"
                                            data-tax-method="{{ $booking->tax_pricing_method ?? 'inclusive' }}"
                                            data-discount="{{ number_format((float) ($booking->discount_amount ?? 0), 2) }}"
                                            data-discount-label="{{ $booking->discount_label ?? '' }}"
                                            data-discount-holder="{{ $booking->discount_holder_name ?? '' }}"
                                            data-discount-id-num="{{ $booking->discount_id_number ?? '' }}"
                                            data-discount-proof="{{ $booking->discountProofUrl() ?? '' }}" @php
                                                $rowCov = $booking->paymentCoverageStatus();
                                                $rowTim = $booking->paymentTimingStatus();
                                            @endphp
                                            data-pay-coverage="{{ $rowCov['label'] }}" data-pay-timing="{{ $rowTim['label'] }}"
                                            data-pay-balance="{{ number_format((float) $rowCov['balance'], 2) }}"
                                            data-pay-paid="{{ number_format((float) $booking->amountReceived(), 2, '.', '') }}"
                                            data-total-raw="{{ number_format((float) $booking->total_amount, 2, '.', '') }}"
                                            data-unit-price="{{ number_format((float) ($booking->isSpecialResort() ? ($exclusiveNightlyRate ?? 0) : ($booking->isHourly() ? ($booking->accommodationUnit?->hourlyRate() ?? 0) : ($booking->accommodationUnit?->price_per_night ?? 0))), 2, '.', '') }}"
                                            data-unit-hour-price="{{ number_format((float) ($booking->isSpecialResort() ? round(($exclusiveNightlyRate ?? 0) / 24, 2) : ($booking->accommodationUnit?->hourlyRate() ?? 0)), 2, '.', '') }}"
                                            data-date="{{ $booking->booking_date->format('Y-m-d') }}"
                                            data-checkin="{{ $booking->check_in_date ? $booking->check_in_date->format('Y-m-d') : '' }}"
                                            data-checkout="{{ $booking->check_out_date ? $booking->check_out_date->format('Y-m-d') : '' }}"
                                            @php
                                                $rowParty = $booking->partyBreakdown();
                                                $rowCleanNotes = \App\Models\Booking::stripPartyPrefix($booking->special_requests);
                                            @endphp
                                            data-nights="{{ $booking->nights_count ?? 1 }}" data-guests="{{ $booking->guests_count }}"
                                            data-adults="{{ $rowParty['adults'] }}" data-children="{{ $rowParty['children'] }}"
                                            data-max-adults="{{ $booking->accommodationUnit?->adultLimit() ?? ($booking->accommodationUnit?->max_occupancy ?? 200) }}"
                                            data-max-children="{{ $booking->accommodationUnit?->childLimit() ?? ($booking->accommodationUnit?->max_occupancy ?? 200) }}"
                                            data-amount="{{ number_format($booking->total_amount, 2) }}"
                                            data-status="{{ $booking->status }}" data-pay-id="{{ $booking->payment->id ?? '' }}"
                                            data-pay-method="{{ $booking->payment->gateway ?? '' }}"
                                            data-pay-ref="{{ $booking->payment?->guestReference() ?? '' }}"
                                            data-pay-proof="{{ $booking->payment?->proofUrl() ?? '' }}"
                                            data-requests="{{ $rowCleanNotes }}"
                                            data-walkin="{{ $booking->user_id ? '0' : '1' }}"
                                            data-max-guests="{{ $booking->accommodationUnit->max_occupancy ?? 200 }}"
                                            data-guest-manual="{{ $booking->guest_name_manual }}"
                                            data-contact-manual="{{ $booking->guest_contact_manual }}"
                                            data-reason="{{ $booking->cancellation_reason ?? 'None' }}"
                                            data-stage="{{ $booking->listStage() }}" data-stage-label="{{ $booking->listStageLabel() }}"
                                            data-kind="{{ $booking->isSpecialResort() ? 'Exclusive' : ($booking->isHourly() ? 'Hourly' : 'Nightly') }}"
                                            data-stay-summary="{{ $hourIn
                        ? $hourIn->format('m/d/Y') . ' · ' . $hourIn->format('g:i A') . ' – ' . $hourOut->format('g:i A') . ' (' . (int) $booking->hours_count . ' ' . ((int) $booking->hours_count === 1 ? 'hour' : 'hours') . ')'
                        : $booking->checkInDate()->format('m/d/Y') . ' → ' . $booking->checkOutDate()->format('m/d/Y') . ' · ' . ($booking->nights_count ?: 1) . ' ' . (($booking->nights_count ?: 1) == 1 ? 'night' : 'nights') }}"
                                            data-pay-label="{{ $booking->payment ? ($paymentMethodNames[$booking->payment->gateway] ?? \Illuminate\Support\Str::headline((string) $booking->payment->gateway)) : '' }}"
                                            data-pay-status="{{ $booking->payment->status ?? '' }}"
                                            data-terms="{{ isset($termsAccepted[$booking->id]) ? $termsAccepted[$booking->id]->timezone(config('app.timezone'))->format('m/d/Y · g:i A') : '' }}"
                                            data-account-deleted="{{ $booking->user?->trashed() ? '1' : '0' }}"
                                            data-stay='@json($stayPayload)' onclick="viewBooking(this)">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </td>
                                </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center py-12 text-slate-400">
                                <i class="bi bi-calendar-x text-3xl block mb-2 text-slate-300"></i>
                                <p class="text-xs font-semibold mb-0">No booking records match your criteria.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        <div data-live-region="booking-pages">
            @if($bookings->hasPages())
                <div class="p-4 border-t border-slate-100 bg-slate-50/50 flex justify-end">
                    {{ $bookings->links() }}
                </div>
            @endif
        </div>
    </div>

    {{-- Create Manual Booking Modal --}}
    <div class="modal fade" id="manualBookingModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content manual-modal">
                <div class="manual-head">
                    <div>
                        <h5>Manual booking</h5>
                        <p>Create a walk-in or a stay for a registered guest.</p>
                    </div>
                    <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="Close">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>

                {{-- Form Body --}}
                <form method="POST" action="{{ route('bookings.manual-store') }}" id="manualBookingForm" data-loading
                    data-av-who="other">
                    @csrf
                    <div class="manual-body">
                        <div class="manual-row">
                            <label>Guest</label>
                            <div class="manual-choice">
                                <label>
                                    <input type="radio" name="guest_type" value="walk_in" checked
                                        onchange="toggleGuestTypeFields()">
                                    <span>Walk-in</span>
                                </label>
                                <label>
                                    <input type="radio" name="guest_type" value="registered"
                                        onchange="toggleGuestTypeFields()">
                                    <span>Registered guest</span>
                                </label>
                            </div>
                        </div>

                        @php
                            $manualOld = (bool) old('booking_date');
                            $unitKind = old('unit_kind', 'room');
                            $bookKind = in_array(old('book_kind'), ['room', 'cottage', 'activity'], true) ? old('book_kind') : $unitKind;
                            $stayType = old('stay_type', 'night');
                            $manualActivities = \App\Models\ResortActivity::bookable();
                            $oldActivityIds = collect(old('activity_ids', []))->map(fn($id) => (int) $id)->all();
                            $oldAdults = (int) old('adults', max(1, (int) old('guests_count', 1)));
                            $oldChildren = (int) old('children', 0);
                        @endphp
                        @php $oldUnitIds = collect(old('accommodation_unit_ids', []))->map(fn($id) => (int) $id)->all(); @endphp
                        <div class="manual-row manual-row-top">
                            <label>Book <span class="req-star" id="manualUnitReqStar">*</span></label>
                            <div class="manual-book-stack">
                                <input type="hidden" name="unit_kind" id="manualUnitKind"
                                    value="{{ $unitKind === 'activity' ? 'room' : $unitKind }}">
                                <input type="hidden" id="manualBookKind"
                                    value="{{ $bookKind === 'activity' ? 'activity' : ($unitKind === 'cottage' ? 'cottage' : 'room') }}">
                                <input type="hidden" id="manualUnitVariant" value="">
                                <span id="manualUnitLabel"
                                    class="visually-hidden">{{ $bookKind === 'activity' ? 'Activities' : ($unitKind === 'cottage' ? 'Cottage' : 'Room') }}</span>
                                <div class="manual-choice manual-kind-tabs" id="manualKindTabs">
                                    @foreach(['room' => 'Room', 'cottage' => 'Cottage'] as $kind => $kindLabel)
                                        <div class="dropdown">
                                            <button type="button"
                                                class="manual-kind-btn {{ ($bookKind !== 'activity' && $unitKind === $kind) ? 'is-active' : '' }}"
                                                data-kind="{{ $kind }}" data-bs-toggle="dropdown" data-bs-auto-close="outside"
                                                data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">
                                                <span class="manual-kind-text">{{ $kindLabel }}</span>
                                            </button>
                                            <div class="dropdown-menu manual-nested-menu" data-kind="{{ $kind }}">
                                                <div class="manual-nested-variants">
                                                    <button type="button" class="dropdown-item" data-show-units
                                                        data-kind="{{ $kind }}" data-variant=""
                                                        data-label="All {{ strtolower($kindLabel) }}s">All
                                                        {{ strtolower($kindLabel) }}s</button>
                                                    @foreach(\App\Models\UnitVariant::forKind($kind) as $variant)
                                                        <button type="button" class="dropdown-item" data-show-units
                                                            data-kind="{{ $kind }}" data-variant="{{ $variant->slug }}"
                                                            data-label="{{ $variant->label }}">{{ $variant->label }}</button>
                                                    @endforeach
                                                </div>
                                                <div class="manual-nested-units" hidden>
                                                    <div class="manual-nested-head">
                                                        <button type="button" class="manual-nested-back">← Back</button>
                                                        <span class="manual-nested-title"></span>
                                                    </div>
                                                    <div class="manual-nested-unit-list" data-mount-kind="{{ $kind }}"></div>
                                                </div>
                                            </div>
                                        </div>
                                    @endforeach
                                    <div class="dropdown">
                                        <button type="button"
                                            class="manual-kind-btn {{ $bookKind === 'activity' ? 'is-active' : '' }}"
                                            data-kind="activity" id="manualActivityKindBtn" data-bs-toggle="dropdown"
                                            data-bs-auto-close="outside" data-bs-popper-config='{"strategy":"fixed"}'
                                            aria-expanded="false">
                                            <span class="manual-kind-text">Activities</span>
                                        </button>
                                        <div class="dropdown-menu manual-nested-menu" data-kind="activity">
                                            <div class="manual-nested-variants">
                                                <button type="button" class="dropdown-item" data-show-units
                                                    data-kind="activity" data-variant="" data-label="All activities">All
                                                    activities</button>
                                                @foreach($manualActivities as $activity)
                                                    <button type="button" class="dropdown-item" data-show-units
                                                        data-kind="activity" data-variant="{{ $activity->id }}"
                                                        data-label="{{ $activity->title }}">
                                                        {{ $activity->title }}@if($activity->price !== null) ·
                                                        ₱{{ number_format($activity->price, 0) }}@endif
                                                    </button>
                                                @endforeach
                                                @if($manualActivities->isEmpty())
                                                    <span class="dropdown-item disabled">No bookable activities</span>
                                                @endif
                                            </div>
                                            <div class="manual-nested-units" hidden>
                                                <div class="manual-nested-head">
                                                    <button type="button" class="manual-nested-back">← Back</button>
                                                    <span class="manual-nested-title"></span>
                                                </div>
                                                <div class="manual-nested-unit-list" data-mount-kind="activity"></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div id="manualUnitPicker" class="manual-unit-pool" hidden>
                                    @foreach($accommodationUnits as $unit)
                                        <label class="unit-pick" data-price="{{ $unit->price_per_night }}"
                                            data-hour-price="{{ $unit->hourlyRate() }}"
                                            data-capacity="{{ $unit->max_occupancy }}" data-adults="{{ $unit->adultLimit() }}"
                                            data-children="{{ $unit->childLimit() }}" data-type="{{ $unit->unit_type }}"
                                            data-variant="{{ $unit->variant }}" data-name="{{ $unit->unit_number }}">
                                            <input type="checkbox" name="accommodation_unit_ids[]" value="{{ $unit->id }}" {{ in_array($unit->id, $oldUnitIds, true) ? 'checked' : '' }}
                                                onchange="calculateManualTotal(); syncManualUnitSelectLabel(); syncManualBookingGates(); window.manualStayPicker?.refresh();">
                                            <span class="unit-pick-body">
                                                <span class="unit-pick-name">{{ $unit->unit_number }}</span>
                                                <span class="unit-pick-meta">{{ $unit->variant_label }} ·
                                                    {{ $unit->partyLabel() }} · <span
                                                        class="js-unit-rate">₱{{ number_format($unit->price_per_night, 0) }}{{ $unit->ratePeriodShort() }}</span></span>
                                                <span class="unit-pick-status" hidden></span>
                                            </span>
                                        </label>
                                    @endforeach
                                    @foreach($manualActivities as $activity)
                                        <label class="unit-pick activity-pick" data-type="activity"
                                            data-variant="{{ $activity->id }}" data-name="{{ $activity->title }}"
                                            data-price="{{ (float) ($activity->price ?? 0) }}">
                                            <input type="checkbox" class="js-activity-addon" name="activity_ids[]"
                                                value="{{ $activity->id }}" data-price="{{ (float) ($activity->price ?? 0) }}"
                                                {{ in_array($activity->id, $oldActivityIds, true) ? 'checked' : '' }}
                                                onchange="calculateManualTotal(); syncManualActivityButton(); syncManualUnitSelectLabel()">
                                            <span class="unit-pick-body">
                                                <span class="unit-pick-name">{{ $activity->title }}</span>
                                                <span
                                                    class="unit-pick-meta">{{ $activity->schedule ?: 'By arrangement' }}@if($activity->duration)
                                                    · {{ $activity->duration }}@endif ·
                                                    {{ $activity->price !== null ? '₱' . number_format($activity->price, 0) : 'Included' }}</span>
                                            </span>
                                        </label>
                                    @endforeach
                                    <div class="unit-pick-empty" id="manualUnitEmpty" hidden></div>
                                </div>
                                <span class="manual-hint" id="manualUnitHint">Choose one or more rooms, cottages, or
                                    activities.</span>
                            </div>
                        </div>
                        <div class="manual-row" id="manualRateRow">
                            <label>Rate</label>
                            <div>
                                <div class="manual-choice" id="manualRateChoice">
                                    <label>
                                        <input type="radio" name="stay_type" value="night" {{ $stayType !== 'hour' ? 'checked' : '' }} onchange="toggleManualStayType()">
                                        <span>Per night</span>
                                    </label>
                                    <label>
                                        <input type="radio" name="stay_type" value="hour" id="manualHourlyChoice" {{ $stayType === 'hour' ? 'checked' : '' }} onchange="toggleManualStayType()">
                                        <span>Per hour</span>
                                    </label>
                                    <span class="manual-hint m-0" id="manualCottageNightly" style="display:none">Cottages
                                        are booked by the day only.</span>
                                </div>
                                <span class="manual-hint" id="manualRateHint">Choose per night or per hour for rooms.
                                    Cottages are per day only.</span>
                            </div>
                        </div>
                        <div class="manual-row">
                            <label id="manualStayLabel">Stay <span class="req-star">*</span></label>
                            <div class="ndp" id="manualStaySplit" data-ndp="manual">
                                <div class="ndp-fields">
                                    <button type="button" class="ndp-field" data-part="in" aria-haspopup="dialog"
                                        aria-expanded="false" aria-label="Check-in">
                                        <span
                                            class="ndp-field-text">{{ \Carbon\Carbon::parse(old('booking_date', now()))->format('m/d/Y') }}</span>
                                        <i class="bi bi-calendar3" aria-hidden="true"></i>
                                    </button>
                                    <button type="button" class="ndp-field" data-part="out" aria-haspopup="dialog"
                                        aria-expanded="false" aria-label="Check-out">
                                        <span
                                            class="ndp-field-text">{{ \Carbon\Carbon::parse(old('check_out_date', now()->addDay()))->format('m/d/Y') }}</span>
                                        <i class="bi bi-calendar3" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <input type="hidden" name="booking_date" id="manualCheckInDate"
                                    value="{{ old('booking_date', now()->format('Y-m-d')) }}" required>
                                <input type="hidden" name="check_out_date" id="manualCheckOutDate"
                                    value="{{ old('check_out_date', now()->addDay()->format('Y-m-d')) }}" required>
                                <div class="ndp-pop" hidden>
                                    <div class="ndp-head">
                                        <div class="ndp-head-selects">
                                            <select class="ndp-month" aria-label="Month"></select>
                                            <select class="ndp-year" aria-label="Year"></select>
                                        </div>
                                        <div class="ndp-arrows">
                                            <button type="button" class="ndp-nav" data-nav="-1"
                                                aria-label="Previous month"><i class="bi bi-chevron-left"></i></button>
                                            <button type="button" class="ndp-nav" data-nav="1" aria-label="Next month"><i
                                                    class="bi bi-chevron-right"></i></button>
                                        </div>
                                    </div>
                                    <div class="ndp-grid"></div>
                                    <p class="ndp-note"><span class="ndp-note-swatch"></span> Already booked — blurred,
                                        cannot select</p>
                                </div>
                                <span class="manual-hint" id="manualStayHint">Blurred dates are already booked and cannot be
                                    selected.</span>
                            </div>
                        </div>
                        <div class="manual-row" id="manualNightTimeRow">
                            <label for="manualCheckInTime">Time</label>
                            <div>
                                <div class="manual-split">
                                    <div>
                                        <input type="time" name="check_in_time" id="manualCheckInTime"
                                            class="form-control-clean"
                                            value="{{ old('check_in_time', now()->format('H:i')) }}"
                                            aria-label="Arrival / Check-in time"
                                            oninput="updateManualNightTimeHint();"
                                            onchange="updateManualNightTimeHint();">
                                        <span class="manual-hint">Check-in / arrival time</span>
                                    </div>
                                    <div>
                                        <input type="time" id="manualCheckOutTime"
                                            class="form-control-clean"
                                            aria-label="Calculated check-out time"
                                            readonly tabindex="-1"
                                            style="background:#f8fafc;color:#475569;cursor:default;">
                                        <span class="manual-hint">Check-out time (auto)</span>
                                    </div>
                                </div>
                                <span class="manual-hint" id="manualNightTimeHint"
                                    data-std-in="{{ \App\Support\BookingRules::checkInTime() }}"
                                    data-std-out="{{ \App\Support\BookingRules::checkOutTime() }}"></span>
                            </div>
                        </div>
                        <div class="manual-row" id="manualHourRow" style="display: none;">
                            <label for="manualHourStart">Time <span class="req-star">*</span></label>
                            <div>
                                <div class="manual-split">
                                    <div>
                                        <input type="time" name="hour_start" id="manualHourStart"
                                            class="form-control-clean"
                                            value="{{ old('hour_start', now()->format('H:i')) }}"
                                            aria-label="Arrival / Start time"
                                            oninput="calculateManualTotal(); refreshManualAvailability(); updateManualHourHint();"
                                            onchange="calculateManualTotal(); refreshManualAvailability(); updateManualHourHint();">
                                        <span class="manual-hint">Arrival / start time</span>
                                    </div>
                                    <div>
                                        <select name="hours_count" id="manualHoursCount" class="form-select-clean"
                                            aria-label="Hours"
                                            onchange="calculateManualTotal(); refreshManualAvailability(); updateManualHourHint();">
                                            @foreach (range(1, 12) as $h)
                                                <option value="{{ $h }}" {{ (int) old('hours_count', 1) === $h ? 'selected' : '' }}>
                                                    {{ $h }} {{ $h === 1 ? 'hour' : 'hours' }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <span class="manual-hint">Duration</span>
                                    </div>
                                </div>
                                <span class="manual-hint" id="manualHourHint"
                                    data-opens="{{ \App\Support\BookingRules::openingTime() }}"
                                    data-closes="{{ \App\Support\BookingRules::closingTime() }}"
                                    data-closes-label="{{ \App\Support\BookingRules::display(\App\Support\BookingRules::closingTime()) }}"
                                    data-opens-label="{{ \App\Support\BookingRules::display(\App\Support\BookingRules::openingTime()) }}"></span>
                            </div>
                        </div>
                        <div class="manual-row">
                            <label>Guests <span class="req-star">*</span></label>
                            <div>
                                <div class="manual-split">
                                    <div>
                                        <input type="number" name="adults" id="manualAdultsCount" class="form-control-clean"
                                            min="1" max="200" value="{{ $oldAdults }}" required aria-label="Adults"
                                            oninput="syncManualGuestTotal(); calculateManualTotal()">
                                        <span class="manual-hint m-0">Adults</span>
                                    </div>
                                    <div>
                                        <input type="number" name="children" id="manualChildrenCount"
                                            class="form-control-clean" min="0" max="200" value="{{ $oldChildren }}" required
                                            aria-label="Children" oninput="syncManualGuestTotal(); calculateManualTotal()">
                                        <span class="manual-hint m-0">Children</span>
                                    </div>
                                </div>
                                <input type="hidden" name="guests_count" id="manualGuestsCount"
                                    value="{{ max(1, $oldAdults + $oldChildren) }}">
                                <span class="manual-hint" id="unitCapacityHint">Guest limit updates when a room or cottage
                                    is selected.</span>
                            </div>
                        </div>

                        <div id="walkInFields">
                            <div class="manual-row">
                                <label>Name <span class="req-star">*</span></label>
                                <div class="manual-split manual-split-3">
                                    <input type="text" name="first_name" id="guestFirstName" class="form-control-clean"
                                        placeholder="First name" aria-label="First name" maxlength="60"
                                        value="{{ $manualOld ? old('first_name') : '' }}" required>
                                    <input type="text" name="middle_name" id="guestMiddleName" class="form-control-clean"
                                        placeholder="Middle name" aria-label="Middle name" maxlength="60"
                                        value="{{ $manualOld ? old('middle_name') : '' }}">
                                    <input type="text" name="last_name" id="guestLastName" class="form-control-clean"
                                        placeholder="Last name" aria-label="Last name" maxlength="60"
                                        value="{{ $manualOld ? old('last_name') : '' }}" required>
                                </div>
                            </div>
                            <div class="manual-row">
                                <label>Contact <span class="req-star">*</span></label>
                                <div>
                                    <div class="manual-split">
                                        <input type="tel" name="guest_phone" id="guestPhone"
                                            class="form-control-clean js-digits-only" placeholder="Mobile number"
                                            aria-label="Contact number" inputmode="numeric" autocomplete="tel"
                                            maxlength="13" value="{{ $manualOld ? old('guest_phone') : '' }}"
                                            oninput="digitsOnlyPhone(this); syncWalkInContact()">
                                        <input type="email" name="guest_email" id="guestEmail" class="form-control-clean"
                                            placeholder="Email address" aria-label="Email address" maxlength="120"
                                            value="{{ $manualOld ? old('guest_email') : '' }}"
                                            oninput="syncWalkInContact()">
                                    </div>
                                    <span class="manual-hint">Enter a contact number, an email address, or both.</span>
                                </div>
                            </div>
                        </div>

                        <div id="registeredFields" style="display: none;">
                            <div class="manual-row">
                                <label for="registeredUserSearch">Account</label>
                                @php $oldGuest = $tourists->firstWhere('id', (int) old('user_id')); @endphp
                                <div class="guest-lookup">
                                    <input type="hidden" name="user_id" id="registeredUserId" value="{{ $oldGuest?->id }}">
                                    <input type="text" id="registeredUserSearch" class="form-control-clean"
                                        autocomplete="off" placeholder="Guest name or mobile number"
                                        value="{{ $oldGuest ? $oldGuest->name . ' · ' . $oldGuest->email : '' }}">
                                    <div id="registeredUserResults" class="guest-lookup-results" hidden></div>
                                </div>
                            </div>
                        </div>

                        <div class="manual-row">
                            <label for="manualPaymentMethod">Payment <span class="req-star">*</span></label>
                            <select name="payment_method" id="manualPaymentMethod" class="form-select-clean" required
                                aria-label="Payment method">
                                @foreach(\App\Models\PaymentMethod::deskCatalog() as $method)
                                    <option value="{{ $method->code }}" {{ old('payment_method', 'cash') === $method->code ? 'selected' : '' }}>{{ $method->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        @php
                            $manualDiscounts = \App\Models\Discount::ready()
                                ? \App\Models\Discount::activeValid()->orderBy('name')->get()
                                : collect();
                            $manualTaxCfg = app(\App\Services\Tax\TaxConfigurationService::class)->current();
                        @endphp
                        <div class="manual-row">
                            <label for="manualDiscountSelect">Discount</label>
                            <div>
                                <select name="discount_id" id="manualDiscountSelect" class="form-select-clean"
                                    onchange="calculateManualTotal()">
                                    <option value="">No discount (optional)</option>
                                    @foreach($manualDiscounts as $disc)
                                        <option value="{{ $disc->id }}" data-type="{{ $disc->type }}"
                                            data-value="{{ (float) $disc->value }}" data-min="{{ (float) $disc->min_amount }}" data-applies-to="{{ $disc->applies_to }}"
                                            @selected((string) old('discount_id') === (string) $disc->id)>
                                            {{ $disc->name }} ({{ $disc->formattedValue() }}){{ $disc->code ? ' · ' . $disc->code : '' }}
                                        </option>
                                    @endforeach
                                </select>
                                @if($manualDiscounts->isEmpty())
                                    <span class="manual-hint" id="manualDiscountHint">
                                        No active discounts yet.
                                        @if(auth()->user()->isAdmin())
                                            <a href="{{ route('maintenance.section', ['section' => 'vat', 'tab' => 'discounts']) }}" class="text-sky-600 font-semibold no-underline">Add discounts in VAT / Tax &amp; Discounts</a>
                                        @endif
                                    </span>
                                @else
                                    <span class="manual-hint" id="manualDiscountHint">Optional. Select a discount to apply to this booking.</span>
                                @endif
                            </div>
                        </div>
                        <div class="manual-row manual-row-top">
                            <label for="manualNotes">Notes</label>
                            <textarea name="special_requests" id="manualNotes" rows="2" class="form-control-clean"
                                placeholder="Special requests (optional)">{{ old('special_requests') }}</textarea>
                        </div>
                        <div class="manual-total" style="flex-direction:column;align-items:stretch;gap:4px;">
                            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                                <span>Rate <strong id="calcRate">₱0</strong> · <strong id="calcNights">1 night</strong><span
                                        id="calcActivityNote"></span></span>
                                <strong id="calcTotal">₱0</strong>
                            </div>
                            <div id="calcTaxLine" class="text-[11px] text-slate-500"
                                style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:6px;">
                                <span id="calcDiscountInfo"></span>
                                <span id="calcVatInfo"></span>
                            </div>
                        </div>
                    </div>
                    <div class="manual-foot">
                        <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-ocean">Create booking</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Exclusive full-resort booking --}}
    <div class="modal fade" id="exclusiveBookingModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content manual-modal">
                <div class="manual-head">
                    <div>
                        <h5>Exclusive booking</h5>
                        <p>Reserve every room and cottage for the selected nights.</p>
                    </div>
                    <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="Close">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                @php
                    $exclusiveOld = old('check_in') && !old('booking_date');
                    $exclusiveGuest = $exclusiveOld ? $tourists->firstWhere('id', (int) old('user_id')) : null;
                    $exclusiveRegisteredOld = $exclusiveOld && old('guest_type') === 'registered';
                @endphp
                <form method="POST" action="{{ route('bookings.exclusive-store') }}" id="exclusiveBookingForm"
                    data-av-who="other">
                    @csrf
                    <div class="manual-body">
                        <div class="manual-row">
                            <label>Guest</label>
                            <div class="manual-choice">
                                <label>
                                    <input type="radio" name="guest_type" value="walk_in" {{ $exclusiveRegisteredOld ? '' : 'checked' }} onchange="toggleExclusiveGuest()">
                                    <span>Walk-in</span>
                                </label>
                                <label>
                                    <input type="radio" name="guest_type" value="registered" {{ $exclusiveRegisteredOld ? 'checked' : '' }} onchange="toggleExclusiveGuest()">
                                    <span>Registered guest</span>
                                </label>
                            </div>
                        </div>

                        <div id="exclusiveWalkIn">
                            <div class="manual-row">
                                <label>Name <span class="req-star">*</span></label>
                                <div class="manual-split manual-split-3">
                                    <input type="text" name="first_name" id="exclusiveFirstName" class="form-control-clean"
                                        placeholder="First name" aria-label="First name" maxlength="60"
                                        value="{{ $exclusiveOld ? old('first_name') : '' }}" required>
                                    <input type="text" name="middle_name" id="exclusiveMiddleName"
                                        class="form-control-clean" placeholder="Middle name" aria-label="Middle name"
                                        maxlength="60" value="{{ $exclusiveOld ? old('middle_name') : '' }}">
                                    <input type="text" name="last_name" id="exclusiveLastName" class="form-control-clean"
                                        placeholder="Last name" aria-label="Last name" maxlength="60"
                                        value="{{ $exclusiveOld ? old('last_name') : '' }}" required>
                                </div>
                            </div>
                            <div class="manual-row">
                                <label>Contact <span class="req-star">*</span></label>
                                <div>
                                    <div class="manual-split">
                                        <input type="tel" name="guest_phone" id="exclusivePhone"
                                            class="form-control-clean js-digits-only" placeholder="Mobile number"
                                            aria-label="Contact number" inputmode="numeric" autocomplete="tel"
                                            maxlength="13" value="{{ $exclusiveOld ? old('guest_phone') : '' }}"
                                            oninput="digitsOnlyPhone(this); syncWalkInContact('exclusivePhone', 'exclusiveEmail')">
                                        <input type="email" name="guest_email" id="exclusiveEmail"
                                            class="form-control-clean" placeholder="Email address"
                                            aria-label="Email address" maxlength="120"
                                            value="{{ $exclusiveOld ? old('guest_email') : '' }}"
                                            oninput="syncWalkInContact('exclusivePhone', 'exclusiveEmail')">
                                    </div>
                                    <span class="manual-hint">Enter a contact number, an email address, or both.</span>
                                </div>
                            </div>
                        </div>

                        <div id="exclusiveRegistered" style="display: none;">
                            <div class="manual-row">
                                <label for="exclusiveUserSearch">Account</label>
                                <div class="guest-lookup">
                                    <input type="hidden" name="user_id" id="exclusiveUserId"
                                        value="{{ $exclusiveGuest?->id }}">
                                    <input type="text" id="exclusiveUserSearch" class="form-control-clean"
                                        autocomplete="off" placeholder="Guest name or mobile number"
                                        value="{{ $exclusiveGuest ? $exclusiveGuest->name . ' · ' . $exclusiveGuest->email : '' }}">
                                    <div id="exclusiveUserResults" class="guest-lookup-results" hidden></div>
                                </div>
                            </div>
                        </div>

                        <div class="manual-row">
                            <label>Stay <span class="req-star">*</span></label>
                            <div class="ndp" data-ndp="exclusive">
                                <div class="ndp-fields">
                                    <button type="button" class="ndp-field" data-part="in" aria-haspopup="dialog"
                                        aria-expanded="false" aria-label="Check-in">
                                        <span
                                            class="ndp-field-text">{{ \Carbon\Carbon::parse(old('check_in', now()))->format('m/d/Y') }}</span>
                                        <i class="bi bi-calendar3" aria-hidden="true"></i>
                                    </button>
                                    <button type="button" class="ndp-field" data-part="out" aria-haspopup="dialog"
                                        aria-expanded="false" aria-label="Check-out">
                                        <span
                                            class="ndp-field-text">{{ \Carbon\Carbon::parse(old('check_out', now()->addDay()))->format('m/d/Y') }}</span>
                                        <i class="bi bi-calendar3" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <input type="hidden" name="check_in" id="exclusiveCheckIn"
                                    value="{{ old('check_in', now()->format('Y-m-d')) }}" required>
                                <input type="hidden" name="check_out" id="exclusiveCheckOut"
                                    value="{{ old('check_out', now()->addDay()->format('Y-m-d')) }}" required>
                                <div class="ndp-pop" hidden>
                                    <div class="ndp-head">
                                        <div class="ndp-head-selects">
                                            <select class="ndp-month" aria-label="Month"></select>
                                            <select class="ndp-year" aria-label="Year"></select>
                                        </div>
                                        <div class="ndp-arrows">
                                            <button type="button" class="ndp-nav" data-nav="-1"
                                                aria-label="Previous month"><i class="bi bi-chevron-left"></i></button>
                                            <button type="button" class="ndp-nav" data-nav="1" aria-label="Next month"><i
                                                    class="bi bi-chevron-right"></i></button>
                                        </div>
                                    </div>
                                    <div class="ndp-grid"></div>
                                    <p class="ndp-note"><span class="ndp-note-swatch"></span> Already booked — blurred,
                                        cannot select</p>
                                </div>
                                <span class="manual-hint" id="exclusiveStayHint">Blurred dates are already booked and cannot
                                    be selected.</span>
                            </div>
                        </div>
                        <div class="manual-row">
                            <label for="exclusiveGuestsCount">Guests</label>
                            <div>
                                <input type="number" name="guests_count" id="exclusiveGuestsCount"
                                    class="form-control-clean" min="1"
                                    max="{{ \App\Models\CapacitySchedule::visitorCap() }}"
                                    value="{{ $exclusiveOld ? old('guests_count', 20) : 20 }}" required>
                                <span class="manual-hint">Up to {{ \App\Models\CapacitySchedule::visitorCap() }} guests, the
                                    daily visitor cap.</span>
                            </div>
                        </div>
                        <div class="manual-row">
                            <label for="exclusivePaymentMethod">Payment <span class="req-star">*</span></label>
                            <div>
                                <select name="payment_method" id="exclusivePaymentMethod" class="form-select-clean" required
                                    aria-label="Payment method">
                                    @foreach(($paymentMethods ?? \App\Models\PaymentMethod::catalog()) as $method)
                                        <option value="{{ $method->code }}" {{ $exclusiveOld && old('payment_method') === $method->code ? 'selected' : '' }}>{{ $method->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <span class="manual-hint">Manual exclusive bookings are approved automatically.</span>
                            </div>
                        </div>
                        <div class="manual-row">
                            <label for="exclusiveOccasion">What is this booking for?</label>
                            <select name="occasion" id="exclusiveOccasion" class="form-select-clean" required>
                                <option value="">Choose the occasion</option>
                                @foreach(\App\Models\Booking::occasions() as $choice)
                                    <option value="{{ $choice }}" {{ $exclusiveOld && old('occasion') === $choice ? 'selected' : '' }}>{{ $choice }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="manual-row manual-row-top">
                            <label for="exclusiveNotes">Notes</label>
                            <textarea name="special_requests" id="exclusiveNotes" rows="2" class="form-control-clean"
                                placeholder="Event details or special requests">{{ $exclusiveOld ? old('special_requests') : '' }}</textarea>
                        </div>
                        <div class="manual-total">
                            <span>Rate <strong>₱{{ number_format($exclusiveNightlyRate ?? 0, 2) }}/night</strong> · <strong
                                    id="exclusiveCreateNights">1 night</strong></span>
                            <strong id="exclusiveCreateTotal">₱{{ number_format($exclusiveNightlyRate ?? 0, 2) }}</strong>
                        </div>
                    </div>
                    <div class="manual-foot">
                        <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-ocean">Create exclusive booking</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Booking Details Modal --}}
    <div class="modal fade" id="bookingDetailModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content manual-modal">
                <div class="manual-head">
                    <div>
                        <h5 class="detail-title"><span id="detailRef">Booking</span> <span class="res-status"
                                id="detailStage"></span></h5>
                        <p id="detailSubtitle"></p>
                    </div>
                    <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="Close">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="manual-body" id="bookingDetailsContent"></div>
                <div class="manual-foot">
                    <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn-ocean" form="bookingStatusForm">Save status</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Edit / Add Room & Add-ons Card Modal --}}
    <div class="modal fade" id="bookingEditorModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content manual-modal">
                <div class="manual-head">
                    <div>
                        <h5 class="detail-title"><span id="editorModalTitle">Edit Booking</span></h5>
                        <p id="editorModalSubtitle"></p>
                    </div>
                    <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="Close">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="manual-body" id="bookingEditorContent"></div>
                <div class="manual-foot">
                    <button type="button" class="btn-secondary-clean" onclick="backToBookingDetail()">
                        <i class="bi bi-arrow-left me-1"></i>Back to Details
                    </button>
                    <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

@endsection

@push('styles')
    <style>
        .stay-inbox {
            background: #fff;
            border: 1px solid rgba(226, 232, 240, .9);
            border-radius: 1rem;
            box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
            padding: 1rem 1.1rem 1.15rem;
        }

        .stay-inbox-head {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem 1rem;
            align-items: flex-start;
            justify-content: space-between;
            margin-bottom: 0.85rem;
        }

        .stay-inbox-title {
            margin: 0;
            font-size: 0.95rem;
            font-weight: 800;
            color: #0f172a;
        }

        .stay-inbox-sub {
            margin: 0.2rem 0 0;
            font-size: 0.75rem;
            color: #64748b;
            max-width: 42rem;
        }

        .stay-inbox-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.4rem;
        }

        .stay-inbox-nav {
            display: flex;
            flex-wrap: wrap;
            gap: 0.4rem;
            margin-bottom: 0.85rem;
        }

        .stay-inbox-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.35rem 0.7rem;
            border-radius: 999px;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            color: #334155;
            font-size: 0.72rem;
            font-weight: 700;
            text-decoration: none;
        }

        .stay-inbox-chip span {
            background: #0284c7;
            color: #fff;
            border-radius: 999px;
            min-width: 1.15rem;
            padding: 0 0.3rem;
            font-size: 0.65rem;
            line-height: 1.15rem;
            text-align: center;
        }

        .stay-inbox-chip.is-on {
            border-color: #7dd3fc;
            background: #f0f9ff;
            color: #0c4a6e;
        }

        .stay-inbox-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.75rem;
        }

        @media (max-width: 1100px) {
            .stay-inbox-grid {
                grid-template-columns: 1fr;
            }
        }

        .stay-inbox-panel {
            border: 1px solid #e2e8f0;
            border-radius: 0.85rem;
            background: #f8fafc;
            overflow: hidden;
            min-height: 8rem;
        }

        .stay-inbox-panel.is-focus {
            border-color: #38bdf8;
            box-shadow: 0 0 0 3px rgba(14, 165, 233, .12);
        }

        .stay-inbox-panel header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            padding: 0.55rem 0.75rem;
            border-bottom: 1px solid #e2e8f0;
            background: #fff;
        }

        .stay-inbox-panel header strong {
            font-size: 0.78rem;
            color: #0f172a;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
        }

        .stay-inbox-panel header em {
            font-style: normal;
            font-size: 0.68rem;
            color: #64748b;
            font-weight: 600;
        }

        .stay-inbox-list {
            max-height: 16rem;
            overflow-y: auto;
            padding: 0.45rem;
        }

        .stay-inbox-item {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 0.7rem;
            padding: 0.55rem 0.65rem;
            margin-bottom: 0.4rem;
        }

        .stay-inbox-item:last-child {
            margin-bottom: 0;
        }

        .stay-inbox-item-main {
            display: flex;
            flex-direction: column;
            gap: 0.15rem;
        }

        .stay-inbox-guest {
            font-size: 0.78rem;
            font-weight: 700;
            color: #0f172a;
        }

        .stay-inbox-meta {
            font-size: 0.68rem;
            color: #64748b;
        }

        .stay-inbox-item-actions {
            display: flex;
            flex-direction: column;
            gap: 0.35rem;
            margin-top: 0.45rem;
        }

        .stay-inbox-reject {
            display: flex;
            flex-wrap: wrap;
            gap: 0.3rem;
            align-items: center;
        }

        .stay-inbox-reject .form-control-clean {
            min-width: 0;
            flex: 1 1 110px;
            padding: 5px 8px;
            font-size: 11px;
        }

        .stay-inbox-empty {
            margin: 0.75rem 0.35rem;
            font-size: 0.72rem;
            color: #94a3b8;
            text-align: center;
        }

        .stay-row-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 0.25rem;
            margin-top: 0.3rem;
        }

        .stay-chip {
            display: inline-flex;
            align-items: center;
            padding: 0.1rem 0.4rem;
            border-radius: 0.35rem;
            font-size: 0.62rem;
            font-weight: 800;
            letter-spacing: .02em;
            text-transform: uppercase;
        }

        .stay-chip-ext {
            background: #e0f2fe;
            color: #0369a1;
        }

        .stay-chip-sched {
            background: #fef3c7;
            color: #b45309;
        }

        .stay-chip-hold {
            background: #ffe4e6;
            color: #be123c;
        }

        .detail-stay-box {
            border: 1px solid #e2e8f0;
            border-radius: 0.75rem;
            background: #f8fafc;
            padding: 0.65rem 0.75rem;
            margin-top: 0.35rem;
        }

        .detail-stay-box+.detail-stay-box {
            margin-top: 0.5rem;
        }

        .detail-stay-box strong {
            display: block;
            font-size: 0.78rem;
            color: #0f172a;
        }

        .detail-stay-box span {
            display: block;
            font-size: 0.72rem;
            color: #64748b;
            margin-top: 0.15rem;
        }

        .detail-stay-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.35rem;
            margin-top: 0.45rem;
        }

        /* Native-look date picker (custom so booked days can blur/disable) */
        .ndp {
            position: relative;
            width: 100%;
        }

        .ndp-fields {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.55rem;
        }

        .ndp.is-hourly .ndp-fields {
            grid-template-columns: 1fr;
        }

        .ndp.is-hourly .ndp-field[data-part="out"] {
            display: none;
        }

        .ndp-field {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            width: 100%;
            min-height: 2.45rem;
            padding: 0.45rem 0.7rem;
            border: 1px solid #cbd5e1;
            border-radius: 0.65rem;
            background: #fff;
            color: #0f172a;
            font-size: 0.875rem;
            font-weight: 600;
            font-family: "Segoe UI", system-ui, sans-serif;
            text-align: left;
            cursor: pointer;
        }

        .ndp-field:hover {
            border-color: #94a3b8;
        }

        .ndp-field.is-open {
            border-color: #0078d4;
            box-shadow: 0 0 0 1px #0078d4;
        }

        .ndp-field i {
            color: #64748b;
            font-size: 0.95rem;
        }

        .ndp-pop {
            position: absolute;
            z-index: 40;
            left: 0;
            top: calc(100% + 0.35rem);
            width: min(100%, 19.5rem);
            padding: 0.75rem 0.8rem 0.65rem;
            border: 1px solid #e5e7eb;
            border-radius: 0.5rem;
            background: #fff;
            box-shadow: 0 8px 28px rgba(15, 23, 42, 0.14);
            font-family: "Segoe UI", system-ui, sans-serif;
        }

        .ndp-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            margin-bottom: 0.55rem;
        }

        .ndp-head-selects {
            display: flex;
            gap: 0.35rem;
            min-width: 0;
        }

        .ndp-month,
        .ndp-year {
            appearance: none;
            border: 0;
            background: transparent;
            color: #1f2937;
            font-size: 0.92rem;
            font-weight: 600;
            padding: 0.15rem 1.1rem 0.15rem 0.2rem;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='6' viewBox='0 0 10 6'%3E%3Cpath fill='%234b5563' d='M0 0l5 6 5-6z'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 0.15rem center;
            cursor: pointer;
        }

        .ndp-arrows {
            display: flex;
            gap: 0.15rem;
        }

        .ndp-nav {
            width: 1.7rem;
            height: 1.7rem;
            border: 0;
            border-radius: 0.35rem;
            background: transparent;
            color: #4b5563;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .ndp-nav:hover {
            background: #f3f4f6;
        }

        .ndp-nav:disabled {
            opacity: 0.35;
            cursor: not-allowed;
        }

        .ndp-grid {
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
            gap: 0.1rem;
        }

        .ndp-dow {
            text-align: center;
            font-size: 0.72rem;
            font-weight: 600;
            color: #6b7280;
            padding: 0.25rem 0 0.35rem;
        }

        .ndp-day {
            appearance: none;
            border: 0;
            background: transparent;
            width: 100%;
            aspect-ratio: 1;
            border-radius: 999px;
            font-size: 0.82rem;
            font-weight: 500;
            color: #111827;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .ndp-day:hover:not(:disabled):not(.is-booked) {
            background: #f3f4f6;
        }

        .ndp-day.is-muted {
            color: #9ca3af;
        }

        .ndp-day.is-today {
            box-shadow: inset 0 0 0 1px #0078d4;
        }

        .ndp-day.is-selected {
            background: #0078d4;
            color: #fff;
            font-weight: 600;
        }

        .ndp-day.is-in-range {
            background: #e8f3fc;
            color: #0b5cab;
            border-radius: 0.35rem;
        }

        .ndp-day.is-past,
        .ndp-day.is-locked {
            color: #d1d5db;
            cursor: default;
        }

        .ndp-day.is-booked {
            color: #9ca3af;
            opacity: 0.42;
            filter: blur(0.65px);
            text-decoration: line-through;
            cursor: not-allowed;
            pointer-events: none;
        }

        .ndp-note {
            display: flex;
            align-items: center;
            gap: 0.4rem;
            margin: 0.55rem 0 0;
            font-size: 0.68rem;
            color: #6b7280;
        }

        .ndp-note-swatch {
            width: 0.7rem;
            height: 0.7rem;
            border-radius: 999px;
            background: #9ca3af;
            opacity: 0.5;
            filter: blur(0.5px);
            flex-shrink: 0;
        }
    </style>
@endpush

@push('scripts')
    <script>
        function toggleGuestTypeFields() {
            const selected = document.querySelector('#manualBookingForm input[name="guest_type"]:checked')?.value;
            const walkInFields = document.getElementById('walkInFields');
            const registeredFields = document.getElementById('registeredFields');
            const userSelect = document.getElementById('registeredUserSearch');
            const walkIn = selected === 'walk_in';

            walkInFields.style.display = walkIn ? 'block' : 'none';
            registeredFields.style.display = walkIn ? 'none' : 'block';
            walkInFields.querySelectorAll('input').forEach(field => { field.disabled = !walkIn; });
            userSelect.required = !walkIn;
            userSelect.disabled = walkIn;
            syncWalkInContact();
            if (typeof markRequiredStars === 'function') markRequiredStars(document.getElementById('manualBookingForm'));
        }

        function digitsOnlyPhone(input) {
            if (!input) return;
            const start = input.selectionStart;
            const before = input.value;
            input.value = before.replace(/\D/g, '').slice(0, 13);
            if (typeof start === 'number' && document.activeElement === input) {
                const delta = before.length - input.value.length;
                const pos = Math.max(0, start - delta);
                try { input.setSelectionRange(pos, pos); } catch (e) { }
            }
            input.setCustomValidity('');
            input.classList.remove('av-bad');
            input.removeAttribute('aria-invalid');
            const shell = input.closest('.av-field');
            const msgs = shell
                ? shell.querySelectorAll('.av-msg')
                : (input.nextElementSibling?.classList?.contains('av-msg') ? [input.nextElementSibling] : []);
            msgs.forEach(msg => {
                const described = (input.getAttribute('aria-describedby') || '').split(' ').filter(id => id && id !== msg.id);
                msg.remove();
                if (described.length) input.setAttribute('aria-describedby', described.join(' '));
                else input.removeAttribute('aria-describedby');
            });
        }

        function bindDigitsOnly(field) {
            if (!field || field.dataset.digitsBound === '1') return;
            field.dataset.digitsBound = '1';
            field.addEventListener('beforeinput', (event) => {
                if (event.inputType && event.inputType.startsWith('delete')) return;
                const data = event.data ?? '';
                if (data && /\D/.test(data)) event.preventDefault();
            });
            field.addEventListener('keypress', (event) => {
                if (event.ctrlKey || event.metaKey || event.altKey || !event.key || event.key.length !== 1) return;
                if (/\D/.test(event.key)) event.preventDefault();
            });
            field.addEventListener('paste', (event) => {
                event.preventDefault();
                const text = (event.clipboardData || window.clipboardData).getData('text') || '';
                const digits = text.replace(/\D/g, '');
                const start = field.selectionStart ?? field.value.length;
                const end = field.selectionEnd ?? field.value.length;
                const next = (field.value.slice(0, start) + digits + field.value.slice(end)).replace(/\D/g, '').slice(0, 13);
                field.value = next;
                digitsOnlyPhone(field);
                field.dispatchEvent(new Event('input', { bubbles: true }));
            });
        }

        function syncWalkInContact(phoneId = 'guestPhone', emailId = 'guestEmail') {
            const phone = document.getElementById(phoneId);
            const email = document.getElementById(emailId);
            if (phone) digitsOnlyPhone(phone);
            const missing = !phone.value.trim() && !email.value.trim();
            phone.setCustomValidity(missing ? 'Enter a contact number or an email address.' : '');
        }

        function manualUnitPool() {
            return document.getElementById('manualUnitPicker');
        }

        function resetManualNestedMenus(exceptMenu = null) {
            const pool = manualUnitPool();
            document.querySelectorAll('#manualBookingForm .manual-nested-menu').forEach(menu => {
                if (exceptMenu && menu === exceptMenu) return;
                const units = menu.querySelector('.manual-nested-units');
                const variants = menu.querySelector('.manual-nested-variants');
                const list = menu.querySelector('.manual-nested-unit-list');
                if (list && pool) {
                    Array.from(list.querySelectorAll('.unit-pick, .unit-pick-empty')).forEach(node => pool.appendChild(node));
                }
                if (units) units.hidden = true;
                if (variants) variants.hidden = false;
            });
        }

        function showManualUnitChoices(kind, variant = '', label = '') {
            chooseManualKind(kind, variant, label);
            const menu = document.querySelector(`#manualBookingForm .manual-nested-menu[data-kind="${kind}"]`);
            const pool = manualUnitPool();
            if (!menu || !pool) return;

            resetManualNestedMenus(menu);

            const variants = menu.querySelector('.manual-nested-variants');
            const units = menu.querySelector('.manual-nested-units');
            const list = menu.querySelector('.manual-nested-unit-list');
            const title = menu.querySelector('.manual-nested-title');
            if (title) title.textContent = label || (kind === 'activity' ? 'All activities' : (kind === 'cottage' ? 'All cottages' : 'All rooms'));

            filterManualUnits();
            Array.from(pool.querySelectorAll('.unit-pick, .unit-pick-empty')).forEach(node => {
                if (node.classList.contains('unit-pick-empty')) {
                    list.appendChild(node);
                    return;
                }
                if (!node.hidden) list.appendChild(node);
            });

            if (variants) variants.hidden = true;
            if (units) units.hidden = false;
            refreshManualAvailability();
        }

        function syncManualUnitSelectLabel() {
            const activityMode = manualBookKind() === 'activity';
            const unitKind = document.getElementById('manualUnitKind')?.value || 'room';
            const roomNames = selectedManualUnits().filter(pick => pick.dataset.type === 'room').map(pick => pick.dataset.name);
            const cottageNames = selectedManualUnits().filter(pick => pick.dataset.type === 'cottage').map(pick => pick.dataset.name);
            const activityNames = Array.from(document.querySelectorAll('#manualUnitPicker .js-activity-addon:checked, .manual-nested-unit-list .js-activity-addon:checked'))
                .map(box => box.closest('.unit-pick')?.dataset.name)
                .filter(Boolean);

            const paint = (kind, base, names) => {
                const btn = document.querySelector(`#manualBookingForm .manual-kind-btn[data-kind="${kind}"] .manual-kind-text`);
                if (!btn) return;
                if (!names.length) {
                    btn.textContent = base;
                    return;
                }
                btn.textContent = names.length <= 1
                    ? `${base} · ${names[0]}`
                    : `${base} · ${names.length} selected`;
            };

            paint('room', 'Room', roomNames);
            paint('cottage', 'Cottage', cottageNames);
            paint('activity', 'Activities', activityNames);

            // Keep activity button count helper in sync when activities are chosen from nested list.
            if (!activityMode && !activityNames.length) {
                const btn = document.getElementById('manualActivityKindBtn');
                const text = btn?.querySelector('.manual-kind-text');
                if (text && text.textContent.startsWith('Activities')) {
                    // leave as painted
                }
            }
        }

        @php $registeredGuestList = collect($tourists ?? [])->map->only(['id', 'name', 'email', 'phone'])->values(); @endphp
        const registeredGuests = @json($registeredGuestList);

        function escapeGuestText(value) {
            return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        }

        function setupGuestLookup(searchId, hiddenId, resultsId) {
            const search = document.getElementById(searchId);
            const hidden = document.getElementById(hiddenId);
            const results = document.getElementById(resultsId);
            if (!search) return;

            const syncValidity = () => search.setCustomValidity(hidden.value ? '' : 'Choose a registered guest from the list.');

            const render = () => {
                const term = search.value.trim().toLowerCase();
                if (!term) {
                    results.hidden = true;
                    return;
                }
                const digits = term.replace(/\D/g, '');
                const matches = registeredGuests.filter(g =>
                    g.name.toLowerCase().includes(term) ||
                    g.email.toLowerCase().includes(term) ||
                    (digits && (g.phone || '').replace(/\D/g, '').includes(digits))
                ).slice(0, 8);

                if (!matches.length) {
                    results.innerHTML = '<div class="guest-lookup-empty">No registered guest found.</div>';
                    results.hidden = false;
                    return;
                }
                results.innerHTML = matches.map(g => `
                    <button type="button" class="guest-lookup-item" data-id="${g.id}">
                        <strong>${escapeGuestText(g.name)}</strong>
                        <span>${escapeGuestText(g.email)}${g.phone ? ' · ' + escapeGuestText(g.phone) : ''}</span>
                    </button>`).join('');
                results.hidden = false;
            };

            search.addEventListener('input', () => {
                hidden.value = '';
                syncValidity();
                render();
            });
            search.addEventListener('focus', render);
            search.addEventListener('blur', () => setTimeout(() => { results.hidden = true; }, 150));
            results.addEventListener('mousedown', e => e.preventDefault());
            results.addEventListener('click', e => {
                const item = e.target.closest('.guest-lookup-item');
                if (!item) return;
                const guest = registeredGuests.find(g => String(g.id) === item.dataset.id);
                hidden.value = guest.id;
                search.value = guest.name + ' · ' + guest.email;
                results.hidden = true;
                syncValidity();
            });
            syncValidity();
        }

        function syncCheckoutMin() {
            const cin = document.getElementById('manualCheckInDate').value;
            const coutInput = document.getElementById('manualCheckOutDate');
            if (cin && coutInput) {
                const nextDayStr = mbAddDays(cin, 1);
                if (!coutInput.value || coutInput.value <= cin) {
                    coutInput.value = nextDayStr;
                }
            }
        }

        function manualStayType() {
            return document.querySelector('#manualBookingForm input[name="stay_type"]:checked')?.value || 'night';
        }

        function manualPickNodes(selector) {
            return document.querySelectorAll(`#manualUnitPicker ${selector}, #manualBookingForm .manual-nested-unit-list ${selector}`);
        }

        function refreshManualUnitLabels() {
            const hourly = manualStayType() === 'hour';
            manualPickNodes('.unit-pick:not(.activity-pick)').forEach(pick => {
                const rateEl = pick.querySelector('.js-unit-rate');
                if (!rateEl) return;
                const rate = parseFloat(hourly ? pick.dataset.hourPrice : pick.dataset.price) || 0;
                rateEl.textContent = `₱${rate.toLocaleString('en-US', {maximumFractionDigits: 2})}/${hourly ? 'hour' : 'night'}`;
            });
        }

        function selectedManualUnits() {
            return Array.from(manualPickNodes('.unit-pick:not(.activity-pick)'))
                .filter(pick => pick.querySelector('input')?.checked);
        }

        function manualBookKind() {
            return document.getElementById('manualBookKind')?.value || document.getElementById('manualUnitKind')?.value || 'room';
        }

        function syncManualActivityButton() {
            const btn = document.getElementById('manualActivityKindBtn');
            if (!btn) return;
            const count = manualPickNodes('.js-activity-addon:checked').length;
            const active = manualBookKind() === 'activity';
            const text = btn.querySelector('.manual-kind-text');
            text.textContent = count > 0 ? `Activities · ${count}` : 'Activities';
            btn.classList.toggle('is-active', active || count > 0);
        }

            function syncManualBookingGates() {
                const rateHint = document.getElementById('manualRateHint');
                if (rateHint && !rateHint.classList.contains('is-error')) {
                    rateHint.textContent = document.getElementById('manualUnitKind')?.value === 'cottage'
                        ? 'Cottages are booked by the day only.'
                        : 'Choose per night or per hour for rooms. Cottages are per day only.';
                }
                syncManualActivityButton();
            }

            function chooseManualKind(kind, variant = '', variantLabel = '') {
                const bookKind = document.getElementById('manualBookKind');
                bookKind.value = kind;
                if (kind === 'room' || kind === 'cottage') {
                    document.getElementById('manualUnitKind').value = kind;
                }
                document.getElementById('manualUnitVariant').value = variant || '';

                document.querySelectorAll('#manualBookingForm .manual-kind-btn').forEach(btn => {
                    btn.classList.toggle('is-active', btn.dataset.kind === kind);
                });
                filterManualUnits();
                syncManualActivityButton();
                syncManualUnitSelectLabel();
            }

            function filterManualUnits() {
                const kind = manualBookKind();
                const unitKind = document.getElementById('manualUnitKind').value || 'room';
                const variant = document.getElementById('manualUnitVariant').value;
                const activityMode = kind === 'activity';
                const label = activityMode ? 'Activities' : (unitKind === 'cottage' ? 'Cottage' : 'Room');
                const unitLabel = document.getElementById('manualUnitLabel');
                if (unitLabel) unitLabel.textContent = label;
                const reqStar = document.getElementById('manualUnitReqStar');
                if (reqStar) reqStar.style.display = activityMode ? 'none' : '';

                const hourlyChoice = document.getElementById('manualHourlyChoice');
                const cottage = !activityMode && unitKind === 'cottage';
                hourlyChoice.disabled = cottage;
                hourlyChoice.closest('label').style.display = cottage ? 'none' : '';
                document.getElementById('manualCottageNightly').style.display = cottage ? '' : 'none';
                if (cottage && hourlyChoice.checked) {
                    document.querySelector('#manualBookingForm input[name="stay_type"][value="night"]').checked = true;
                    toggleManualStayType();
                }

                let visible = 0;
                manualPickNodes('.unit-pick').forEach(pick => {
                    let match = false;
                    if (activityMode) {
                        match = pick.dataset.type === 'activity' && (!variant || String(pick.dataset.variant) === String(variant));
                    } else {
                        match = pick.dataset.type === unitKind && (!variant || pick.dataset.variant === variant);
                    }
                    pick.hidden = !match;
                    if (match) visible++;
                });
                const empty = document.getElementById('manualUnitEmpty');
                if (empty) {
                    empty.hidden = visible > 0;
                    empty.textContent = activityMode
                        ? 'No bookable activities are available.'
                        : `No ${label.toLowerCase()} available for this type.`;
                }

                const hint = document.getElementById('manualUnitHint');
                if (activityMode) {
                    hint.classList.remove('is-error');
                    hint.textContent = 'Optional. Open Activities, choose a type, then tick what to add.';
                } else {
                    hint.classList.remove('is-error');
                    hint.textContent = `Open ${label}, choose a type, then pick available ${label.toLowerCase()}s.`;
                }
                syncManualUnitSelectLabel();
                calculateManualTotal();
            }

            function manualNowHHMM() {
                const now = new Date();
                return `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
            }

            function updateManualNightTimeHint() {
                const inEl = document.getElementById('manualCheckInTime');
                const outEl = document.getElementById('manualCheckOutTime');
                const hint = document.getElementById('manualNightTimeHint');
                if (!inEl || !outEl || !hint) return;
                const val = inEl.value || manualNowHHMM();
                if (!inEl.value) inEl.value = val;

                const toMins = (c) => { const [h, m] = String(c || '00:00').split(':').map(Number); return (h || 0) * 60 + (m || 0); };
                const fmt12 = (total) => {
                    const mod = ((total % 1440) + 1440) % 1440;
                    const h = Math.floor(mod / 60);
                    return ((h % 12) || 12) + ':' + String(mod % 60).padStart(2, '0') + ' ' + (h < 12 ? 'AM' : 'PM');
                };
                const fmt24 = (total) => {
                    const mod = ((total % 1440) + 1440) % 1440;
                    return String(Math.floor(mod / 60)).padStart(2, '0') + ':' + String(mod % 60).padStart(2, '0');
                };

                const stdIn = toMins(hint.dataset.stdIn || '14:00');
                const stdOut = toMins(hint.dataset.stdOut || '12:00');
                let stdNightMins = 1440 - stdIn + stdOut;
                if (stdNightMins <= 0 || stdNightMins > 1440) stdNightMins = 22 * 60;

                const cinStr = document.getElementById('manualCheckInDate')?.value || '';
                const coutStr = document.getElementById('manualCheckOutDate')?.value || '';
                let nights = 1;
                if (cinStr && coutStr) {
                    const d1 = new Date(cinStr + 'T00:00:00');
                    const d2 = new Date(coutStr + 'T00:00:00');
                    const diff = Math.round((d2 - d1) / 86400000);
                    if (diff >= 1) nights = diff;
                }

                const totalStayMins = (nights - 1) * 1440 + stdNightMins;
                const beginMins = toMins(val);
                const endMins = beginMins + totalStayMins;
                outEl.value = fmt24(endMins);

                let outDateLabel = '';
                if (cinStr) {
                    const startDt = new Date(cinStr + 'T00:00:00');
                    startDt.setMinutes(startDt.getMinutes() + endMins);
                    outDateLabel = `${String(startDt.getMonth() + 1).padStart(2, '0')}/${String(startDt.getDate()).padStart(2, '0')}/${startDt.getFullYear()} · `;
                }
                const totalHours = Math.round(totalStayMins / 60);
                hint.textContent = `Auto check-out: ${outDateLabel}${fmt12(endMins)} (${totalHours} ${totalHours === 1 ? 'hour' : 'hours'}).`;
            }

            function syncManualHourOptions() {
                const start = document.getElementById('manualHourStart');
                if (start && !start.value) {
                    start.value = manualNowHHMM();
                }
                updateManualHourHint();
            }

            function updateManualHourHint() {
                const hint = document.getElementById('manualHourHint');
                const start = document.getElementById('manualHourStart')?.value;
                if (!hint || !start) return;
                const minutes = (clock) => { const [h, m] = clock.split(':').map(Number); return h * 60 + (m || 0); };
                const hours = parseInt(document.getElementById('manualHoursCount').value || '1', 10);
                const begin = minutes(start);
                const end = begin + 60 * hours;
                const clock = (total) => { const mod = ((total % 1440) + 1440) % 1440; const h = Math.floor(mod / 60); return ((h % 12) || 12) + ':' + String(mod % 60).padStart(2, '0') + ' ' + (h < 12 ? 'AM' : 'PM'); };
                const outside = begin < minutes(hint.dataset.opens) || end > minutes(hint.dataset.closes);
                hint.textContent = outside
                    ? `Auto check-out: ${clock(end)} (${hours} ${hours === 1 ? 'hour' : 'hours'}) — outside standard hours (${hint.dataset.opensLabel} – ${hint.dataset.closesLabel}). Allowed for desk walk-ins.`
                    : `Auto check-out: ${clock(end)} (${hours} ${hours === 1 ? 'hour' : 'hours'}). Resort closes at ${hint.dataset.closesLabel}.`;
                hint.classList.toggle('is-warn', outside);
            }

            function toggleManualStayType() {
                const hourly = manualStayType() === 'hour';
                const checkOut = document.getElementById('manualCheckOutDate');
                const hourRow = document.getElementById('manualHourRow');
                const nightTimeRow = document.getElementById('manualNightTimeRow');
                const nightInTime = document.getElementById('manualCheckInTime');
                const stayLabel = document.getElementById('manualStayLabel');
                const stayWrap = document.getElementById('manualStaySplit');
                const inField = stayWrap?.querySelector('.ndp-field[data-part="in"]');

                checkOut.disabled = hourly;
                checkOut.required = !hourly;
                stayWrap?.classList.toggle('is-hourly', hourly);
                stayWrap?.classList.toggle('manual-split-single', hourly);
                if (inField) inField.setAttribute('aria-label', hourly ? 'Date' : 'Check-in');
                stayLabel.firstChild.textContent = hourly ? 'Date ' : 'Stay ';

                if (nightTimeRow) nightTimeRow.style.display = hourly ? 'none' : '';
                if (nightInTime) nightInTime.disabled = hourly;

                hourRow.style.display = hourly ? '' : 'none';
                ['manualHourStart', 'manualHoursCount'].forEach(id => {
                    const field = document.getElementById(id);
                    field.disabled = !hourly;
                    field.required = hourly;
                });

                if (hourly) syncManualHourOptions();
                else updateManualNightTimeHint();
                refreshManualUnitLabels();
                calculateManualTotal();
                refreshManualAvailability();
                window.manualStayPicker?.refresh();
            }

            let manualAvailabilityTimer = null;
            let manualAvailabilitySeq = 0;

            function refreshManualAvailability() {
                clearTimeout(manualAvailabilityTimer);
                manualAvailabilityTimer = setTimeout(loadManualAvailability, 150);
            }

            async function loadManualAvailability() {
                const date = document.getElementById('manualCheckInDate').value;
                if (!date) return applyManualAvailability({});

                const hourly = manualStayType() === 'hour';
                const params = new URLSearchParams({ date, stay_type: hourly ? 'hour' : 'night' });
                if (hourly) {
                    params.set('hour_start', document.getElementById('manualHourStart').value);
                    params.set('hours', document.getElementById('manualHoursCount').value);
                } else {
                    params.set('check_out', document.getElementById('manualCheckOutDate').value);
                }

                const seq = ++manualAvailabilitySeq;
                const menus = document.querySelectorAll('#manualBookingForm .manual-nested-menu');
                menus.forEach(menu => menu.classList.add('is-loading'));
                try {
                    const res = await fetch(`{{ route('bookings.unit-availability') }}?${params}`, {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    if (!res.ok) throw new Error(res.status);
                    const data = await res.json();
                    if (seq === manualAvailabilitySeq) applyManualAvailability(data.unavailable || {}, data.holds || {});
                } catch (e) {
                    if (seq === manualAvailabilitySeq) applyManualAvailability({}, {});
                } finally {
                    if (seq === manualAvailabilitySeq) menus.forEach(menu => menu.classList.remove('is-loading'));
                }
            }

            function applyManualAvailability(unavailable, holds = {}) {
                const removed = [];
                manualPickNodes('.unit-pick:not(.activity-pick)').forEach(pick => {
                    const box = pick.querySelector('input');
                    if (!box) return;
                    const reason = unavailable[box.value];
                    const status = pick.querySelector('.unit-pick-status');
                    const isHold = !!(holds[box.value] || (reason && String(reason).toLowerCase().includes('extension')));
                    pick.classList.toggle('is-booked', !!reason && !isHold);
                    pick.classList.toggle('is-extension-hold', !!isHold);
                    box.disabled = !!reason;
                    if (status) {
                        status.hidden = !reason;
                        status.textContent = reason || '';
                    }
                    pick.title = reason ? `${pick.dataset.name} is not available — ${reason.toLowerCase()}` : '';
                    if (reason && box.checked) {
                        box.checked = false;
                        removed.push(pick.dataset.name);
                    }
                });
                syncManualUnitSelectLabel();
                calculateManualTotal();
                if (removed.length) {
                    const hint = document.getElementById('manualUnitHint');
                    hint.textContent = `${removed.join(', ')} ${removed.length > 1 ? 'are' : 'is'} already booked for that time and ${removed.length > 1 ? 'were' : 'was'} unselected.`;
                    hint.classList.add('is-error');
                }
            }

            function syncManualGuestTotal() {
                const adults = Math.max(0, parseInt(document.getElementById('manualAdultsCount')?.value, 10) || 0);
                const children = Math.max(0, parseInt(document.getElementById('manualChildrenCount')?.value, 10) || 0);
                const total = document.getElementById('manualGuestsCount');
                if (total) total.value = String(Math.max(1, adults + children));
                return { adults, children, total: adults + children };
            }

            function calculateManualTotal() {
                const picks = selectedManualUnits();
                const hourly = manualStayType() === 'hour';
                const price = picks.reduce((sum, pick) => sum + (parseFloat(hourly ? pick.dataset.hourPrice : pick.dataset.price) || 0), 0);
                const capacity = picks.reduce((sum, pick) => sum + (parseInt(pick.dataset.capacity, 10) || 0), 0);
                const adultCap = picks.reduce((sum, pick) => sum + (parseInt(pick.dataset.adults, 10) || parseInt(pick.dataset.capacity, 10) || 0), 0);
                const childCap = picks.reduce((sum, pick) => sum + (parseInt(pick.dataset.children, 10) || 0), 0);
                const activityBoxes = Array.from(manualPickNodes('.js-activity-addon:checked'));
                const activityTotal = activityBoxes.reduce((sum, box) => sum + (parseFloat(box.dataset.price) || 0), 0);

                const unitHint = document.getElementById('manualUnitHint');
                if (manualBookKind() === 'activity') {
                    unitHint.classList.remove('is-error');
                    unitHint.textContent = activityBoxes.length
                        ? `${activityBoxes.length} activit${activityBoxes.length > 1 ? 'ies' : 'y'} selected`
                        : 'Optional. Tick activities to add to this booking. Choose Room or Cottage for the stay unit.';
                } else {
                    unitHint.classList.remove('is-error');
                    unitHint.textContent = picks.length
                        ? `${picks.length} selected: ${picks.map(pick => pick.dataset.name).join(', ')}`
                        : 'Pick one or more from the list. Booked ones show as unavailable.';
                }
                syncManualUnitSelectLabel();
                syncManualBookingGates();

                const cinVal = document.getElementById('manualCheckInDate').value;
                const coutVal = document.getElementById('manualCheckOutDate').value;

                const adultsInput = document.getElementById('manualAdultsCount');
                const childrenInput = document.getElementById('manualChildrenCount');
                const hint = document.getElementById('unitCapacityHint');
                const { adults, children, total: guestCount } = syncManualGuestTotal();
                const clearParty = () => {
                    adultsInput?.setCustomValidity('');
                    childrenInput?.setCustomValidity('');
                };
                if (!picks.length) {
                    hint.textContent = 'Guest limit updates when a room or cottage is selected.';
                    clearParty();
                } else if (adults < picks.length) {
                    hint.textContent = 'Enter at least one adult for each room or cottage.';
                    adultsInput.setCustomValidity('Enter at least one adult for each room or cottage.');
                    childrenInput.setCustomValidity('');
                } else if (adults > adultCap) {
                    hint.textContent = `Up to ${adultCap} adult${adultCap === 1 ? '' : 's'} for the selected units.`;
                    adultsInput.setCustomValidity(`Up to ${adultCap} adults for the selected rooms and cottages.`);
                    childrenInput.setCustomValidity('');
                } else if (children > childCap + Math.max(0, adultCap - adults)) {
                    hint.textContent = childCap > 0
                        ? `Up to ${childCap} child${childCap === 1 ? '' : 'ren'} (extra adult spots may be used).`
                        : `These units fit up to ${capacity} guests in total.`;
                    adultsInput.setCustomValidity('');
                    childrenInput.setCustomValidity('Choose fewer children or another room or cottage.');
                } else if (guestCount > capacity) {
                    hint.textContent = `The selected ${picks.length > 1 ? 'units hold' : 'unit holds'} up to ${capacity} guests.`;
                    adultsInput.setCustomValidity(`Up to ${capacity} guests for the selected rooms and cottages.`);
                    childrenInput.setCustomValidity('');
                } else {
                    const parts = [`Up to ${adultCap} adult${adultCap === 1 ? '' : 's'}`];
                    if (childCap > 0) parts.push(`${childCap} child${childCap === 1 ? '' : 'ren'}`);
                    else parts.push(`${capacity} guests total`);
                    hint.textContent = parts.join(' · ') + (picks.length > 1 ? ' across the selected units.' : '.');
                    clearParty();
                }

                let nights = 1;
                if (cinVal && coutVal) {
                    const d1 = new Date(cinVal);
                    const d2 = new Date(coutVal);
                    const diffTime = d2 - d1;
                    const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
                    nights = diffDays > 0 ? diffDays : 1;
                }

                const units = hourly ? (parseInt(document.getElementById('manualHoursCount').value, 10) || 1) : nights;
                const stayTotal = price * units;
                const grossSubtotal = Math.round((stayTotal + activityTotal) * 100) / 100;
                let discountAmt = 0;
                const discSel = document.getElementById('manualDiscountSelect');
                const discOpt = discSel?.selectedOptions?.[0];
                if (discOpt && discOpt.value) {
                    const minAmt = parseFloat(discOpt.dataset.min || '0') || 0;
                    const val = parseFloat(discOpt.dataset.value || '0') || 0;
                    const appliesTo = discOpt.dataset.appliesTo || 'all';
                    let eligibleSub = grossSubtotal;
                    if (appliesTo === 'room' || appliesTo === 'cottage') {
                        const matchRate = picks
                            .filter((pick) => pick.dataset.type === appliesTo)
                            .reduce((sum, pick) => sum + (parseFloat(hourly ? pick.dataset.hourPrice : pick.dataset.price) || 0), 0);
                        eligibleSub = Math.round(matchRate * units * 100) / 100;
                    } else if (appliesTo === 'activity') {
                        eligibleSub = Math.round(activityTotal * 100) / 100;
                    }
                    const discHint = document.getElementById('manualDiscountHint');
                    if (eligibleSub > 0 && eligibleSub >= minAmt) {
                        discountAmt = discOpt.dataset.type === 'fixed'
                            ? Math.min(eligibleSub, val)
                            : Math.round(eligibleSub * (Math.min(100, val) / 100) * 100) / 100;
                        if (discHint) {
                            discHint.textContent = `−₱${discountAmt.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} discount applied.`;
                            discHint.classList.remove('is-warn');
                        }
                    } else if (discHint) {
                        if (eligibleSub <= 0 && grossSubtotal > 0) {
                            discHint.textContent = appliesTo === 'room' ? 'Applies to rooms only.' : (appliesTo === 'cottage' ? 'Applies to cottages only.' : 'Applies to activities only.');
                            discHint.classList.add('is-warn');
                        } else if (minAmt > 0 && eligibleSub < minAmt) {
                            discHint.textContent = `Minimum booking of ₱${minAmt.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} required.`;
                            discHint.classList.add('is-warn');
                        } else {
                            discHint.textContent = 'Select a room, cottage, or activity to calculate discount.';
                            discHint.classList.remove('is-warn');
                        }
                    }
                } else {
                    const discHint = document.getElementById('manualDiscountHint');
                    if (discHint && discSel && discSel.options.length > 1) {
                        discHint.textContent = 'Optional. Select a discount to apply to this booking.';
                        discHint.classList.remove('is-warn');
                    }
                }
                const netAfterDiscount = Math.max(0, Math.round((grossSubtotal - discountAmt) * 100) / 100);
                @php
                    $manualTaxJs = [
                        'active' => $manualTaxCfg->chargesGuestVat(),
                        'rate' => (float) ($manualTaxCfg->vat_rate ?? 12),
                        'exclusive' => $manualTaxCfg->pricing_method === \App\Models\TaxConfiguration::METHOD_EXCLUSIVE,
                    ];
                @endphp
                const MANUAL_TAX = @json($manualTaxJs);
                let taxable = netAfterDiscount, vat = 0, total = netAfterDiscount;
                if (MANUAL_TAX.active && MANUAL_TAX.rate > 0 && netAfterDiscount > 0) {
                    if (MANUAL_TAX.exclusive) {
                        taxable = netAfterDiscount;
                        vat = Math.round(netAfterDiscount * (MANUAL_TAX.rate / 100) * 100) / 100;
                        total = Math.round((netAfterDiscount + vat) * 100) / 100;
                    } else {
                        taxable = Math.round((netAfterDiscount / (1 + MANUAL_TAX.rate / 100)) * 100) / 100;
                        vat = Math.round((netAfterDiscount - taxable) * 100) / 100;
                        total = netAfterDiscount;
                    }
                }
                const cottageOnly = !hourly && picks.length > 0 && picks.every((pick) => pick.dataset.type === 'cottage');
                const period = hourly ? '/hour' : (cottageOnly ? '/day' : '/night');
                const stayLabel = hourly ? `hour${units > 1 ? 's' : ''}` : (cottageOnly ? `day${nights > 1 ? 's' : ''}` : `night${nights > 1 ? 's' : ''}`);
                document.getElementById('calcRate').textContent = `₱${price.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}${period}`;
                document.getElementById('calcNights').textContent = hourly
                    ? `${units} ${stayLabel}`
                    : `${nights} ${stayLabel}`;
                const note = document.getElementById('calcActivityNote');
                if (note) {
                    note.textContent = activityTotal > 0
                        ? ` · activities ₱${activityTotal.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
                        : '';
                }
                const discInfo = document.getElementById('calcDiscountInfo');
                if (discInfo) {
                    discInfo.textContent = discountAmt > 0
                        ? `Discount: -₱${discountAmt.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
                        : '';
                }
                const vatInfo = document.getElementById('calcVatInfo');
                if (vatInfo) {
                    vatInfo.textContent = MANUAL_TAX.active && MANUAL_TAX.rate > 0 && total > 0
                        ? `VATable Sales: ₱${taxable.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} · VAT (${MANUAL_TAX.rate}%): ₱${vat.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}${MANUAL_TAX.exclusive ? '' : ' (included)'}`
                        : '';
                }
                document.getElementById('calcTotal').textContent = `₱${total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
            }

            // Initialize listeners on DOM ready
            document.addEventListener('DOMContentLoaded', function () {
                syncCheckoutMin();
                document.querySelectorAll('#manualBookingForm .manual-kind-btn').forEach(btn => {
                    const menu = btn.parentElement?.querySelector('.manual-nested-menu');
                    btn.addEventListener('show.bs.dropdown', () => {
                        resetManualNestedMenus();
                        if (menu) {
                            const variants = menu.querySelector('.manual-nested-variants');
                            const units = menu.querySelector('.manual-nested-units');
                            if (variants) variants.hidden = false;
                            if (units) units.hidden = true;
                        }
                        chooseManualKind(btn.dataset.kind);
                        refreshManualAvailability();
                    });
                    btn.addEventListener('hide.bs.dropdown', () => resetManualNestedMenus());
                });
                document.querySelectorAll('#manualBookingForm [data-show-units]').forEach(item => {
                    item.addEventListener('click', (event) => {
                        event.preventDefault();
                        event.stopPropagation();
                        showManualUnitChoices(item.dataset.kind, item.dataset.variant || '', item.dataset.label || '');
                    });
                });
                document.querySelectorAll('#manualBookingForm .manual-nested-back').forEach(btn => {
                    btn.addEventListener('click', (event) => {
                        event.preventDefault();
                        event.stopPropagation();
                        const menu = btn.closest('.manual-nested-menu');
                        resetManualNestedMenus();
                        if (menu) {
                            const variants = menu.querySelector('.manual-nested-variants');
                            const units = menu.querySelector('.manual-nested-units');
                            if (variants) variants.hidden = false;
                            if (units) units.hidden = true;
                        }
                    });
                });
                document.querySelectorAll('.js-digits-only').forEach(bindDigitsOnly);
                filterManualUnits();
                syncManualUnitSelectLabel();
                syncManualGuestTotal();
                syncManualBookingGates();
                syncManualActivityButton();
                toggleManualStayType();
                toggleGuestTypeFields();
                syncManualBookingGates();
                setupGuestLookup('registeredUserSearch', 'registeredUserId', 'registeredUserResults');
                setupGuestLookup('exclusiveUserSearch', 'exclusiveUserId', 'exclusiveUserResults');
                toggleExclusiveGuest();
                syncExclusiveCheckoutMin();
                previewExclusiveTotal();
                @if($errors->any() && old('check_in') && !old('booking_date'))
                    const exclusiveModal = document.getElementById('exclusiveBookingModal');
                    if (exclusiveModal && window.bootstrap) {
                        bootstrap.Modal.getOrCreateInstance(exclusiveModal).show();
                    }
                @endif
                                                                                    const manualModal = document.getElementById('manualBookingModal');
                @if(old('booking_date') && ($errors->any() || session('error')))
                    if (manualModal && window.bootstrap) {
                        bootstrap.Modal.getOrCreateInstance(manualModal).show();
                    }
                @endif
                                                                                    if (manualModal) {
                    manualModal.addEventListener('hidden.bs.modal', () => resetManualBookingForm());
                }
                document.getElementById('manualBookingForm').addEventListener('submit', function (event) {
                    if (!selectedManualUnits().length) {
                        event.preventDefault();
                        event.stopImmediatePropagation();
                        const hint = document.getElementById('manualUnitHint');
                        hint.textContent = 'Choose at least one room or cottage.';
                        hint.classList.add('is-error');
                        document.getElementById('manualUnitPicker').scrollIntoView({ block: 'center', behavior: 'smooth' });
                    }
                }, true);
            });

            function resetManualBookingForm() {
                const form = document.getElementById('manualBookingForm');
                if (!form) return;

                form.reset();
                resetManualNestedMenus();

                const walkIn = form.querySelector('input[name="guest_type"][value="walk_in"]');
                if (walkIn) walkIn.checked = true;

                const night = form.querySelector('input[name="stay_type"][value="night"]');
                if (night) night.checked = true;

                document.getElementById('manualBookKind').value = 'room';
                document.getElementById('manualUnitKind').value = 'room';
                document.getElementById('manualUnitVariant').value = '';

                manualPickNodes('input[type="checkbox"]').forEach(box => { box.checked = false; box.disabled = false; });
                manualPickNodes('.unit-pick').forEach(pick => {
                    pick.classList.remove('is-booked', 'is-extension-hold');
                    pick.removeAttribute('title');
                    const status = pick.querySelector('.unit-pick-status');
                    if (status) {
                        status.hidden = true;
                        status.textContent = '';
                    }
                });

                const today = new Date();
                const yyyy = today.getFullYear();
                const mm = String(today.getMonth() + 1).padStart(2, '0');
                const dd = String(today.getDate()).padStart(2, '0');
                const todayStr = `${yyyy}-${mm}-${dd}`;
                const tomorrow = new Date(today);
                tomorrow.setDate(tomorrow.getDate() + 1);
                const outStr = `${tomorrow.getFullYear()}-${String(tomorrow.getMonth() + 1).padStart(2, '0')}-${String(tomorrow.getDate()).padStart(2, '0')}`;

                const checkIn = document.getElementById('manualCheckInDate');
                const checkOut = document.getElementById('manualCheckOutDate');
                const stayWrap = document.getElementById('manualStaySplit');
                if (checkIn) checkIn.value = todayStr;
                if (checkOut) {
                    checkOut.value = outStr;
                    checkOut.disabled = false;
                    checkOut.required = true;
                }
                stayWrap?.classList.remove('is-hourly');
                window.manualStayPicker?.setValues(todayStr, outStr);

                const adults = document.getElementById('manualAdultsCount');
                const children = document.getElementById('manualChildrenCount');
                if (adults) adults.value = '1';
                if (children) children.value = '0';
                syncManualGuestTotal();

                ['guestFirstName', 'guestMiddleName', 'guestLastName', 'guestPhone', 'guestEmail', 'manualNotes'].forEach(id => {
                    const field = document.getElementById(id);
                    if (field) field.value = '';
                });

                const registeredId = document.getElementById('registeredUserId');
                const registeredSearch = document.getElementById('registeredUserSearch');
                if (registeredId) registeredId.value = '';
                if (registeredSearch) {
                    registeredSearch.value = '';
                    registeredSearch.setCustomValidity('');
                }

                const payMethod = form.querySelector('select[name="payment_method"]');
                if (payMethod) payMethod.selectedIndex = 0;

                ['manualUnitHint', 'manualRateHint', 'unitCapacityHint', 'manualHourHint'].forEach(id => {
                    const hint = document.getElementById(id);
                    if (!hint) return;
                    hint.classList.remove('is-error', 'is-warn');
                });
                const unitHint = document.getElementById('manualUnitHint');
                if (unitHint) unitHint.textContent = 'Choose one or more rooms, cottages, or activities.';
                const rateHint = document.getElementById('manualRateHint');
                if (rateHint) rateHint.textContent = 'Choose per night or per hour for rooms. Cottages are per day only.';
                const guestsHint = document.getElementById('unitCapacityHint');
                if (guestsHint) guestsHint.textContent = 'Guest limit updates when a room or cottage is selected.';

                document.querySelectorAll('#manualBookingForm .manual-kind-btn').forEach(btn => {
                    btn.classList.toggle('is-active', btn.dataset.kind === 'room');
                    const text = btn.querySelector('.manual-kind-text');
                    if (!text) return;
                    if (btn.dataset.kind === 'room') text.textContent = 'Room';
                    if (btn.dataset.kind === 'cottage') text.textContent = 'Cottage';
                    if (btn.dataset.kind === 'activity') text.textContent = 'Activities';
                });

                document.getElementById('calcRate').textContent = '₱0';
                document.getElementById('calcNights').textContent = '1 night';
                document.getElementById('calcTotal').textContent = '₱0';
                const note = document.getElementById('calcActivityNote');
                if (note) note.textContent = '';

                form.querySelectorAll('.av-msg').forEach(msg => msg.remove());
                form.querySelectorAll('.av-bad, .av-good').forEach(field => {
                    field.classList.remove('av-bad', 'av-good');
                    field.removeAttribute('aria-invalid');
                    field.removeAttribute('aria-describedby');
                    field.setCustomValidity('');
                });

                toggleGuestTypeFields();
                toggleManualStayType();
                syncCheckoutMin();
                syncManualHourOptions();
                filterManualUnits();
                syncManualUnitSelectLabel();
                syncManualBookingGates();
                syncManualActivityButton();
                calculateManualTotal();
                if (typeof markRequiredStars === 'function') markRequiredStars(form);
            }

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

                const taxableAmt = escapeBookingHtml(button.getAttribute('data-taxable') || '0.00');
                const taxAmt = escapeBookingHtml(button.getAttribute('data-tax') || '0.00');
                const taxRate = escapeBookingHtml(button.getAttribute('data-tax-rate') || '12');
                const taxMethod = button.getAttribute('data-tax-method') || 'inclusive';
                const discountAmtStr = escapeBookingHtml(button.getAttribute('data-discount') || '0.00');
                const discountLbl = escapeBookingHtml(button.getAttribute('data-discount-label') || '');
                const discountHolder = escapeBookingHtml(button.getAttribute('data-discount-holder') || '');
                const discountIdNum = escapeBookingHtml(button.getAttribute('data-discount-id-num') || '');
                const discountProof = button.getAttribute('data-discount-proof') || '';
                const payCoverage = escapeBookingHtml(button.getAttribute('data-pay-coverage') || '');
                const payTiming = escapeBookingHtml(button.getAttribute('data-pay-timing') || '');
                const payBalance = escapeBookingHtml(button.getAttribute('data-pay-balance') || '0.00');
                const paidRaw = parseFloat(button.getAttribute('data-pay-paid') || '0') || 0;
                const totalRaw = parseFloat(button.getAttribute('data-total-raw') || '0') || 0;
                const balanceRaw = Math.max(0, Math.round((totalRaw - paidRaw) * 100) / 100);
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

                    ${(discountHolder || discountIdNum || discountProof) ? `
                    <div class="manual-row manual-row-top">
                        <label>Discount ID</label>
                        <div class="detail-value">
                            <strong>${discountLbl || 'Verified Discount'}</strong>
                            <div class="manual-hint">${discountHolder ? 'Holder: ' + discountHolder : ''}${(discountHolder && discountIdNum) ? ' · ' : ''}${discountIdNum ? 'ID #: ' + discountIdNum : ''}</div>
                            ${discountProof ? `<a href="${escapeBookingHtml(discountProof)}" target="_blank" rel="noopener" class="pay-proof" style="margin-top:4px;display:inline-flex;align-items:center;gap:5px;"><i class="bi bi-person-vcard"></i> View ID proof</a>` : ''}
                        </div>
                    </div>` : ''}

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

                    <div class="detail-total-breakdown">
                        <div class="detail-total-line is-main">
                            <span>Booking Total (${kind} · ${guests} ${guests === '1' ? 'guest' : 'guests'})</span>
                            <strong>₱${amount}</strong>
                        </div>
                        ${!isCancelled ? `
                        <div class="detail-total-line is-paid">
                            <span>Already Paid</span>
                            <strong>${fmtPeso(paidRaw)}</strong>
                        </div>
                        <div class="detail-total-line is-due">
                            <span>${balanceRaw > 0 ? 'Additional / Balance to Pay' : 'Balance'}</span>
                            <strong>${balanceRaw > 0 ? fmtPeso(balanceRaw) : '₱0.00 (Paid)'}</strong>
                        </div>
                        ${(balanceRaw > 0 && payId) ? `
                        <div class="d-flex justify-content-end mt-1">
                            <a href="/payments/${payId}" class="detail-inline-edit-btn text-decoration-none">
                                <i class="bi bi-cash-coin"></i> Collect / Record Payment
                            </a>
                        </div>` : ''}
                        ` : ''}
                    </div>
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
    </script>
@endpush