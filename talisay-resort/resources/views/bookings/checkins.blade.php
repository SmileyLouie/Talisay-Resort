@extends('layouts.app')

@section('title', __('Check-In & Out Monitoring') . ' - Talisay Smart Tourism')

@section('content')
@php
    $canCheckInOut = auth()->user()->isAdmin() || auth()->user()->hasPermission('bookings', 'check_in_out');
    $canPay = auth()->user()->isAdmin() || auth()->user()->hasPermission('payments', 'verify');
    $selectedLabel = \Carbon\Carbon::parse($selectedDate)->format('m/d/Y');
    $todayLabel = \Carbon\Carbon::parse($todayStr)->format('m/d/Y');
@endphp

<div class="res-head">
    <div>
        <h1>{{ __('Check-In & Out Monitoring') }}</h1>
        <p>
            @if($scope === 'today')
                {{ __('Showing guests ready to check in, currently staying, or checked out today (:date).', ['date' => $todayLabel]) }}
            @elseif($scope === 'date')
                {{ __('Monitoring check-in and check-out activity for :date.', ['date' => $selectedLabel]) }}
            @else
                {{ __('All ready-to-check-in arrivals, checked-in stays, and checked-out records, ordered by latest activity first.') }}
            @endif
        </p>
    </div>
    <div class="res-head-actions">
        <div class="ci-scope-pills" role="group" aria-label="{{ __('Date scope') }}">
            <a href="{{ route('bookings.checkins', array_filter(['scope' => 'all', 'tab' => $tab !== 'all' ? $tab : null, 'type' => request('type'), 'search' => request('search')])) }}"
               class="ci-scope-btn {{ $scope === 'all' ? 'is-active' : '' }}">
                {{ __('All Records') }}
            </a>
            <a href="{{ route('bookings.checkins', array_filter(['scope' => 'today', 'tab' => $tab !== 'all' ? $tab : null, 'type' => request('type'), 'search' => request('search')])) }}"
               class="ci-scope-btn {{ $scope === 'today' ? 'is-active' : '' }}">
                {{ __('Today') }} ({{ $todayLabel }})
            </a>
        </div>
        <form method="GET" action="{{ route('bookings.checkins') }}" class="ci-date-form">
            <input type="hidden" name="scope" value="date">
            @if($tab !== 'all')<input type="hidden" name="tab" value="{{ $tab }}">@endif
            @if(request('type'))<input type="hidden" name="type" value="{{ request('type') }}">@endif
            @if(request('search'))<input type="hidden" name="search" value="{{ request('search') }}">@endif
            <input type="date" name="date" value="{{ $selectedDate }}"
                   class="form-control-clean ci-date-input" onchange="this.form.submit()" aria-label="{{ __('Monitor specific date') }}">
        </form>
        <a href="{{ route('bookings.index') }}" class="btn-secondary-clean">
            <i class="bi bi-calendar-check"></i> {{ __('Bookings') }}
        </a>
    </div>
</div>

{{-- 4 Summary KPI Cards (100% Native .unit-stats.dash-stats matching Dashboard & Refunds) --}}
<div class="unit-stats dash-stats mb-4">
    <div class="{{ $tab === 'checked_in' ? 'ci-card-active' : '' }}">
        <span>{{ __('Currently Checked In') }}</span>
        <strong>{{ $kpi['in_house'] }}</strong>
        <em>
            <a href="{{ route('bookings.checkins', ['scope' => $scope, 'date' => $scope === 'date' ? $selectedDate : null, 'tab' => 'checked_in']) }}" class="pay-link">
                @if(!empty($kpi['in_house_partial_arrival']) && ($kpi['in_house_guests_booked'] ?? $kpi['in_house_guests']) > $kpi['in_house_guests'])
                    {{ $kpi['in_house_guests'] }} arrived ({{ $kpi['in_house_guests_booked'] }} booked) · {{ __(':cap daily capacity', ['cap' => $kpi['resort_capacity']]) }}
                @else
                    {{ $kpi['in_house_guests'] }} {{ \Illuminate\Support\Str::plural('guest', $kpi['in_house_guests']) }} · {{ __(':cap daily capacity', ['cap' => $kpi['resort_capacity']]) }}
                @endif
            </a>
        </em>
    </div>
    <div class="{{ $tab === 'ready' ? 'ci-card-active' : '' }}">
        <span>{{ $scope === 'date' ? __('Checked In on :d', ['d' => $selectedLabel]) : __('Checked In Today') }}</span>
        <strong class="{{ $kpi['checked_in_date'] > 0 ? 'is-good' : '' }}">{{ $kpi['checked_in_date'] }}</strong>
        <em>
            <a href="{{ route('bookings.checkins', ['scope' => $scope === 'date' ? 'date' : 'today', 'date' => $scope === 'date' ? $selectedDate : null, 'tab' => ($kpi['ready_to_checkin'] ?? 0) > 0 && $kpi['checked_in_date'] === 0 ? 'ready' : 'checked_in']) }}" class="pay-link">
                @if(($kpi['ready_to_checkin'] ?? 0) > 0)
                    {{ __(':ready ready to check in · :date', ['ready' => $kpi['ready_to_checkin'], 'date' => $selectedLabel]) }}
                @else
                    {{ __('Arrived on :date', ['date' => $selectedLabel]) }}
                @endif
            </a>
        </em>
    </div>
    <div class="{{ $tab === 'due_out' ? 'ci-card-active' : '' }}">
        <span>{{ __('Due to Check Out') }}</span>
        <strong class="{{ $kpi['due_out'] > 0 ? 'is-warn' : '' }}">{{ $kpi['due_out'] }}</strong>
        <em>
            <a href="{{ route('bookings.checkins', ['scope' => $scope, 'date' => $scope === 'date' ? $selectedDate : null, 'tab' => 'due_out']) }}" class="pay-link">
                {{ __('Scheduled departure on or before :date', ['date' => $selectedLabel]) }}
            </a>
        </em>
    </div>
    <div class="{{ $tab === 'checked_out' ? 'ci-card-active' : '' }}">
        <span>{{ $scope === 'date' ? __('Checked Out on :d', ['d' => $selectedLabel]) : __('Checked Out Today') }}</span>
        <strong>{{ $kpi['checked_out_date'] }}</strong>
        <em>
            <a href="{{ route('bookings.checkins', ['scope' => $scope, 'date' => $scope === 'date' ? $selectedDate : null, 'tab' => 'checked_out']) }}" class="pay-link">
                {{ __(':total total checked out', ['total' => $kpi['total_checked_out']]) }}
            </a>
        </em>
    </div>
</div>

{{-- Main Table Card (100% Native White Card matching Bookings & Refunds) --}}
<div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
    <div class="ci-toolbar">
        <div class="ci-tabs" role="tablist">
            @php
                $tabs = [
                    'all' => [__('All'), $tabCounts['all']],
                    'ready' => [__('Ready to Check-in'), $tabCounts['ready'] ?? 0],
                    'checked_in' => [__('Checked-in'), $tabCounts['checked_in']],
                    'due_out' => [__('Due to Check-out'), $tabCounts['due_out']],
                    'checked_out' => [__('Checked-out'), $tabCounts['checked_out']],
                ];
            @endphp
            @foreach($tabs as $key => [$label, $count])
                <a href="{{ route('bookings.checkins', array_filter([
                    'scope' => $scope,
                    'date' => $scope === 'date' ? $selectedDate : null,
                    'tab' => $key,
                    'type' => request('type'),
                    'search' => request('search'),
                ])) }}" class="ci-tab {{ $tab === $key ? 'is-active' : '' }}">
                    <span>{{ $label }}</span>
                    <span class="ci-tab-count">({{ $count }})</span>
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('bookings.checkins') }}" class="ci-filters">
            <input type="hidden" name="scope" value="{{ $scope }}">
            @if($scope === 'date')<input type="hidden" name="date" value="{{ $selectedDate }}">@endif
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="res-search">
                <i class="bi bi-search"></i>
                <input type="search" name="search" value="{{ request('search') }}"
                       class="form-control-clean" style="min-width:210px;"
                       placeholder="{{ __('Search ref, guest, or room...') }}"
                       aria-label="{{ __('Search check-ins') }}">
            </div>
            <select name="type" onchange="this.form.submit()" class="form-select-clean res-select" aria-label="{{ __('Filter by stay type') }}">
                <option value="">{{ __('Type: all') }}</option>
                <option value="nightly" {{ request('type') === 'nightly' ? 'selected' : '' }}>{{ __('Nightly') }}</option>
                <option value="hourly" {{ request('type') === 'hourly' ? 'selected' : '' }}>{{ __('Hourly') }}</option>
                <option value="exclusive" {{ request('type') === 'exclusive' ? 'selected' : '' }}>{{ __('Exclusive') }}</option>
            </select>
            @if(request('search') || request('type'))
                <a href="{{ route('bookings.checkins', array_filter(['scope' => $scope, 'date' => $scope === 'date' ? $selectedDate : null, 'tab' => $tab])) }}"
                   class="res-clear">{{ __('Clear') }}</a>
            @endif
        </form>
    </div>

    <div class="table-responsive">
        <table class="table-clean pay-table">
            <thead>
                <tr>
                    <th>{{ __('Ref') }}</th>
                    <th>{{ __('Guest') }}</th>
                    <th>{{ __('Room / Cottage') }}</th>
                    <th>{{ __('Stay Dates') }}</th>
                    <th>{{ __('Check-in Time') }}</th>
                    <th>{{ __('Check-out Time') }}</th>
                    <th>{{ __('Payment') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th class="text-end">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($bookings as $booking)
                    @php
                        $guestName = $booking->user?->name ?? $booking->guest_name_manual ?? 'Walk-in Guest';
                        $guestContact = $booking->user?->phone ?? $booking->user?->email ?? $booking->guest_contact_manual ?? '—';
                        $ciSiblings = $booking->groupSiblings();
                        $ciIsMulti = $ciSiblings->count() > 1;
                        $unitName = $booking->isSpecialResort()
                            ? 'Full Resort'
                            : ($ciIsMulti ? $booking->groupUnitsLabel() : ($booking->accommodationUnit?->unit_number ?? 'Unassigned'));
                        $unitSub = $booking->isSpecialResort()
                            ? 'Exclusive'
                            : $booking->groupVariantsLabel();
                        $inDate = $booking->checkInDate()->format('m/d/Y');
                        $outDate = $booking->checkOutDate()->format('m/d/Y');
                        $isReady = $booking->status === \App\Models\Booking::STATUS_PAID && in_array($booking->id, $readyIds ?? [], true);
                        $isCheckedIn = $booking->status === \App\Models\Booking::STATUS_CHECKED_IN;
                        $isDueOut = $isCheckedIn && in_array($booking->id, $dueOutIds, true);
                        $canCheckInToday = $booking->checkInDate()->lte(now('Asia/Manila')->startOfDay());
                        $derived = $booking->computeDerivedStatuses();
                        $payStatus = $derived['payment_status'];
                        $payLabel = match ($payStatus) {
                            \App\Models\Booking::PAY_FULLY_PAID => 'Fully Paid',
                            \App\Models\Booking::PAY_PARTIALLY_PAID => 'Partially Paid',
                            \App\Models\Booking::PAY_PENDING => 'Pending Verification',
                            \App\Models\Booking::PAY_REFUND_DUE => 'Refund Due',
                            \App\Models\Booking::PAY_REFUNDED => 'Refunded',
                            \App\Models\Booking::PAY_CANCELLED => 'Cancelled',
                            default => 'Unpaid',
                        };
                        $ciGroupTotal = $booking->groupTotalAmount();
                        $paidAmt = round((float) $ciSiblings->sum(fn($sb) => $sb->payment ? (float) $sb->payment->amountCollected() : 0.0), 2);
                        $balAmt = max(0, round($ciGroupTotal - $paidAmt, 2));
                        $ciGroupGuests = $booking->groupGuestsCount();
                        $stayTypeLabel = $booking->isSpecialResort()
                            ? 'Exclusive'
                            : ($booking->stay_type === 'hour' ? 'Hourly' : 'Nightly');
                        $scheduledInTime = $booking->arrivalAt()->format('g:i A');
                        $scheduledOutTime = $booking->departureAt()->format('g:i A');
                        $hourWindowLabel = ($booking->isHourly() && $booking->hour_start)
                            ? $scheduledInTime . ' – ' . $scheduledOutTime
                            : null;

                        $guestsList = \App\Models\BookingGuest::ready()
                            ? $ciSiblings->flatMap(fn($sb) => $sb->guests()->with(['discount', 'discountClaim'])->get())->map(fn($g) => $g->toAdminPayload())->values()->all()
                            : [];
                        $arrivedManifestCount = collect($guestsList)->where('is_checked_in', true)->count();

                        $blockedHkStatuses = [
                            \App\Support\HousekeepingStatus::DIRTY,
                            \App\Support\HousekeepingStatus::REQUESTED,
                            \App\Support\HousekeepingStatus::CLEANING,
                            \App\Support\HousekeepingStatus::INSPECTION,
                        ];
                        $dirtyUnitLabels = $ciSiblings->map(fn ($sb) => $sb->accommodationUnit)->filter()->filter(function ($u) use ($blockedHkStatuses) {
                            if (in_array((string) ($u->housekeeping_status ?? ''), $blockedHkStatuses, true)) {
                                return true;
                            }
                            return \App\Models\HousekeepingTask::query()
                                ->where('accommodation_unit_id', $u->id)
                                ->whereIn('status', ['pending', 'accepted', 'in_progress', 'inspection_required'])
                                ->exists();
                        })->pluck('unit_number')->unique()->values()->all();

                        $detailPayload = [
                            'id' => $booking->id,
                            'ref' => $booking->displayReference(),
                            'guest' => $guestName,
                            'contact' => $guestContact,
                            'guests_count' => $ciGroupGuests,
                            'guests_list' => $guestsList,
                            'arrived_count' => $arrivedManifestCount,
                            'dirty_units' => $dirtyUnitLabels,
                            'unit' => $unitName,
                            'variant' => $unitSub,
                            'stay_type' => $stayTypeLabel,
                            'in_date' => $inDate,
                            'out_date' => $outDate,
                            'scheduled_in' => $inDate . ' · ' . $scheduledInTime,
                            'checked_in_at' => $booking->checked_in_at ? $booking->checked_in_at->timezone('Asia/Manila')->format('m/d/Y g:i A') : ($isReady ? 'Not checked in yet' : '—'),
                            'checked_in_by' => $booking->checkedInBy?->name ?? ($isReady ? '—' : 'System'),
                            'checked_out_at' => $booking->checked_out_at ? $booking->checked_out_at->timezone('Asia/Manila')->format('m/d/Y g:i A') : ($isReady ? 'Scheduled ' . $outDate : 'Still Checked-in'),
                            'checked_out_by' => $booking->checkedOutBy?->name ?? '—',
                            'status' => $isReady ? 'Ready to Check-in' : ($isCheckedIn ? 'Checked-in' : 'Checked-out'),
                            'is_ready' => $isReady,
                            'is_checked_in' => $isCheckedIn,
                            'total' => number_format($ciGroupTotal, 2),
                            'paid' => number_format($paidAmt, 2),
                            'balance' => number_format($balAmt, 2),
                            'balance_raw' => $balAmt,
                            'payment_label' => $payLabel,
                            'payment_method' => $booking->payment?->gatewayLabel() ?? '—',
                            'checkin_url' => route('bookings.check-in', $booking),
                            'checkout_url' => route('bookings.check-out', $booking),
                            'noshow_url' => route('bookings.update-status', $booking),
                            'payment_url' => $booking->payment ? route('payments.show', $booking->payment) : null,
                            'bookings_url' => route('bookings.index', ['search' => $booking->displayReference()]),
                        ];
                        $encodedPayload = json_encode($detailPayload);
                    @endphp
                    <tr>
                        <td>
                            <div class="res-ref">{{ $booking->displayReference() }}</div>
                            <div class="res-note">{{ $stayTypeLabel }}</div>
                        </td>
                        <td>
                            <div class="res-guest">{{ $guestName }}</div>
                            <div class="res-note">
                                {{ $guestContact }} · {{ $booking->groupGuestsCount() }} {{ \Illuminate\Support\Str::plural('guest', $booking->groupGuestsCount()) }}@if(count($guestsList) > 0) · <strong class="text-sky-700">{{ $arrivedManifestCount > 0 ? ($arrivedManifestCount . '/' . count($guestsList) . ' arrived') : (count($guestsList) . ' in manifest') }}</strong>@endif
                            </div>
                        </td>
                        <td>
                            <div class="fw-semibold text-slate-900">{{ $unitName }}</div>
                            <div class="res-note">{{ $unitSub }}</div>
                        </td>
                        <td>
                            <div class="fw-semibold text-slate-800">{{ $inDate }}</div>
                            @if($hourWindowLabel)
                                <div class="res-note">{{ $hourWindowLabel }}</div>
                            @else
                                <div class="res-note">to {{ $outDate }}</div>
                            @endif
                        </td>
                        <td>
                            @if($booking->checked_in_at)
                                <div class="fw-semibold text-slate-800">{{ $booking->checked_in_at->timezone('Asia/Manila')->format('m/d/Y') }}</div>
                                <div class="res-note">{{ $booking->checked_in_at->timezone('Asia/Manila')->format('g:i A') }}@if($booking->checkedInBy) · {{ $booking->checkedInBy->name }}@endif</div>
                            @elseif($isReady)
                                <span class="res-status res-status-pending">{{ __('Awaiting Check-in') }}</span>
                                <div class="res-note">{{ __('Scheduled :time', ['time' => $scheduledInTime]) }}</div>
                            @else
                                <span class="res-note">—</span>
                            @endif
                        </td>
                        <td>
                            @if($booking->checked_out_at)
                                <div class="fw-semibold text-slate-800">{{ $booking->checked_out_at->timezone('Asia/Manila')->format('m/d/Y') }}</div>
                                <div class="res-note">{{ $booking->checked_out_at->timezone('Asia/Manila')->format('g:i A') }}@if($booking->checkedOutBy) · {{ $booking->checkedOutBy->name }}@endif</div>
                            @elseif($isReady)
                                <div class="res-note">{{ $outDate }} · {{ $scheduledOutTime }}</div>
                            @elseif($isDueOut)
                                <span class="res-status pay-status-pending">{{ __('Due to Check-out') }}</span>
                            @else
                                <span class="res-note">{{ __('In-house') }}</span>
                            @endif
                        </td>
                        <td>
                            @php
                                $payStatusClass = match ($payStatus) {
                                    'fully_paid' => 'pay-status-success',
                                    'partially_paid' => 'pay-status-partial',
                                    'refund_due' => 'pay-status-pending',
                                    'refunded' => 'res-status-checked_out',
                                    default => 'pay-status-pending',
                                };
                            @endphp
                            <span class="res-status {{ $payStatusClass }}">{{ $payLabel }}</span>
                            @if($balAmt > 0)
                                <div class="res-note"><span class="res-due">₱{{ number_format($balAmt, 2) }} due</span></div>
                            @else
                                <div class="res-note">₱{{ number_format($booking->groupTotalAmount(), 2) }}</div>
                            @endif
                        </td>
                        <td>
                            @if($isReady)
                                <span class="res-status res-status-paid">{{ __('Ready to Check-in') }}</span>
                            @elseif($isCheckedIn)
                                <span class="res-status res-status-check_in">{{ __('Checked-in') }}</span>
                            @else
                                <span class="res-status res-status-checked_out">{{ __('Checked-out') }}</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="ci-actions">
                                @if($isReady && $canCheckInOut && $canCheckInToday)
                                    <button type="button"
                                            class="btn-ocean btn-sm ci-action-btn"
                                            data-ci-action="checkin"
                                            data-ci-payload="{{ $encodedPayload }}">
                                        <i class="bi bi-box-arrow-in-right"></i> {{ __('Check In') }}
                                    </button>
                                    <button type="button"
                                            class="btn-secondary-clean btn-sm ci-action-btn"
                                            style="border-color:#fca5a5;color:#b91c1c;background:#fef2f2;"
                                            data-ci-action="noshow"
                                            data-ci-payload="{{ $encodedPayload }}"
                                            title="{{ __('Mark guest as No-Show and release unit') }}">
                                        <i class="bi bi-person-x"></i> {{ __('No-Show') }}
                                    </button>
                                @elseif($isCheckedIn && $canCheckInOut)
                                    <button type="button"
                                            class="btn-secondary-clean btn-sm ci-btn-checkout"
                                            data-ci-action="checkout"
                                            data-ci-payload="{{ $encodedPayload }}">
                                        <i class="bi bi-box-arrow-right"></i> {{ __('Check Out') }}
                                    </button>
                                @endif
                                <button type="button"
                                        class="res-icon-btn"
                                        title="{{ __('View stay details & guest manifest') }}"
                                        data-ci-action="detail"
                                        data-ci-payload="{{ $encodedPayload }}">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="text-center py-5 text-slate-400">
                            <i class="bi bi-door-open fs-2 d-block mb-2 text-slate-300"></i>
                            <div class="fw-semibold text-slate-700">{{ __('No check-in or check-out records match this filter.') }}</div>
                            <div class="res-note mt-1">{{ __('Try switching to "All Records" or clearing your search.') }}</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Pagination Footer (Strictly 8 per page) --}}
    <div class="ci-footer">
        <div class="res-note m-0">
            @if($bookings->total() > 0)
                {{ __('Showing :from to :to of :total records (8 per page)', [
                    'from' => $bookings->firstItem(),
                    'to' => $bookings->lastItem(),
                    'total' => $bookings->total(),
                ]) }}
            @else
                {{ __('0 records') }}
            @endif
        </div>
        <div class="ci-pagination">
            {{ $bookings->onEachSide(1)->links() }}
        </div>
    </div>
</div>

{{-- Check-In Confirmation Modal --}}
<div id="ciCheckInModal" class="ci-modal-backdrop" style="display:none;" onclick="if(event.target===this) closeCiModal('ciCheckInModal')">
    <div class="ci-modal-card manual-modal">
        <div class="manual-head">
            <div>
                <h5 class="m-0">{{ __('Confirm Guest Check-In') }}</h5>
                <p id="ciCiRefSub" class="m-0"></p>
            </div>
            <button type="button" class="manual-close" onclick="closeCiModal('ciCheckInModal')" aria-label="Close">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <div class="ci-modal-body">
            <div class="ci-info-grid">
                <div><span>{{ __('Guest') }}</span><strong id="ciCiGuest"></strong></div>
                <div><span>{{ __('Room / Cottage') }}</span><strong id="ciCiUnit"></strong></div>
                <div><span>{{ __('Stay Dates') }}</span><strong id="ciCiDates"></strong></div>
                <div><span>{{ __('Payment Status') }}</span><strong id="ciCiPayStatus"></strong></div>
            </div>
            <div id="ciCiBalanceWarn" class="ci-warn-box" style="display:none;">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <div>
                    <strong>{{ __('Balance Due at Front Desk:') }} <span id="ciCiBalanceAmt"></span></strong>
                    <p>{{ __('You can check the guest in now and collect the remaining balance in Bookings or Payments.') }}</p>
                </div>
            </div>
            <div id="ciCiDirtyWarn" class="ci-warn-box" style="display:none;background:#fef2f2;border-color:#fecaca;color:#991b1b;">
                <i class="bi bi-brush-fill"></i>
                <div style="flex:1;">
                    <strong>{{ __('Housekeeping Required:') }} <span id="ciCiDirtyUnits"></span></strong>
                    <p>{{ __('This unit still requires housekeeping cleaning or inspection before check-in. Complete housekeeping first, or authorize a supervisor override below.') }}</p>
                    <label style="display:flex;align-items:center;gap:7px;margin-top:8px;font-weight:700;cursor:pointer;">
                        <input type="checkbox" id="ciCiDirtyOverrideChk" onchange="syncCiDirtyOverride()">
                        <span>{{ __('Authorize supervisor override for dirty/un-inspected room') }}</span>
                    </label>
                    <input type="text" id="ciCiDirtyOverrideReason" class="form-control-clean mt-2" style="display:none;width:100%;" placeholder="{{ __('Required override reason (e.g., Inspected visually by supervisor)') }}" oninput="syncCiDirtyOverride()">
                </div>
            </div>
        </div>
        <form id="ciCheckInForm" method="POST" action="" class="manual-foot">
            @csrf
            <input type="hidden" name="allow_dirty_checkin" id="ciCiDirtyHidden" value="0">
            <input type="hidden" name="override_reason" id="ciCiDirtyReasonHidden" value="">
            <button type="button" class="btn-secondary-clean" onclick="closeCiModal('ciCheckInModal')">{{ __('Cancel') }}</button>
            <button type="submit" id="ciCheckInSubmitBtn" class="btn-ocean">
                <i class="bi bi-box-arrow-in-right"></i> {{ __('Confirm Check-In') }}
            </button>
        </form>
    </div>
</div>

{{-- Check-Out Confirmation Modal --}}
<div id="ciCheckOutModal" class="ci-modal-backdrop" style="display:none;" onclick="if(event.target===this) closeCiModal('ciCheckOutModal')">
    <div class="ci-modal-card manual-modal">
        <div class="manual-head">
            <div>
                <h5 class="m-0">{{ __('Confirm Guest Check-Out') }}</h5>
                <p id="ciCoRefSub" class="m-0"></p>
            </div>
            <button type="button" class="manual-close" onclick="closeCiModal('ciCheckOutModal')" aria-label="Close">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <div class="ci-modal-body">
            <div class="ci-info-grid">
                <div><span>{{ __('Guest') }}</span><strong id="ciCoGuest"></strong></div>
                <div><span>{{ __('Room / Cottage') }}</span><strong id="ciCoUnit"></strong></div>
                <div><span>{{ __('Checked-in At') }}</span><strong id="ciCoInTime"></strong></div>
                <div><span>{{ __('Payment Status') }}</span><strong id="ciCoPayStatus"></strong></div>
            </div>
            <div id="ciCoBalanceWarn" class="ci-warn-box" style="display:none;background:#fef2f2;border-color:#fecaca;color:#991b1b;">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <div style="flex:1;">
                    <strong>{{ __('Unpaid Balance Remaining:') }} <span id="ciCoBalanceAmt"></span></strong>
                    <p>{{ __('Checkout is blocked until the remaining balance is collected in Payments, unless an authorized receivable override is logged.') }}</p>
                    <div style="margin-top:8px;">
                        <a id="ciCoCollectLink" href="#" class="btn-secondary-clean btn-sm" style="display:none;">{{ __('Open Payment to Collect Balance') }}</a>
                    </div>
                    <label style="display:flex;align-items:center;gap:7px;margin-top:8px;font-weight:700;cursor:pointer;">
                        <input type="checkbox" id="ciCoUnpaidOverrideChk" onchange="syncCiUnpaidOverride()">
                        <span>{{ __('Authorize checkout with unpaid balance (receivable)') }}</span>
                    </label>
                    <input type="text" id="ciCoUnpaidOverrideReason" class="form-control-clean mt-2" style="display:none;width:100%;" placeholder="{{ __('Required reason (e.g., Corporate billing / Approved deferred receivable)') }}" oninput="syncCiUnpaidOverride()">
                </div>
            </div>
        </div>
        <form id="ciCheckOutForm" method="POST" action="" class="manual-foot">
            @csrf
            <input type="hidden" name="allow_unpaid_checkout" id="ciCoUnpaidHidden" value="0">
            <input type="hidden" name="override_reason" id="ciCoUnpaidReasonHidden" value="">
            <button type="button" class="btn-secondary-clean" onclick="closeCiModal('ciCheckOutModal')">{{ __('Cancel') }}</button>
            <button type="submit" id="ciCheckOutSubmitBtn" class="btn-ocean">
                <i class="bi bi-box-arrow-right"></i> {{ __('Confirm Check-Out') }}
            </button>
        </form>
    </div>
</div>

{{-- No-Show Confirmation Modal (QA-21) --}}
<div id="ciNoShowModal" class="ci-modal-backdrop" style="display:none;" onclick="if(event.target===this) closeCiModal('ciNoShowModal')">
    <div class="ci-modal-card manual-modal">
        <div class="manual-head">
            <div>
                <h5 class="m-0">{{ __('Mark Reservation as No-Show') }}</h5>
                <p id="ciNsRefSub" class="m-0"></p>
            </div>
            <button type="button" class="manual-close" onclick="closeCiModal('ciNoShowModal')" aria-label="Close">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <div class="ci-modal-body">
            <div class="ci-info-grid">
                <div><span>{{ __('Guest') }}</span><strong id="ciNsGuest"></strong></div>
                <div><span>{{ __('Room / Cottage') }}</span><strong id="ciNsUnit"></strong></div>
                <div><span>{{ __('Stay Dates') }}</span><strong id="ciNsDates"></strong></div>
                <div><span>{{ __('No-Show Grace Period') }}</span><strong>{{ \App\Support\BookingRules::noShowGraceMinutes() }} min</strong></div>
            </div>
            <div class="ci-warn-box" style="background:#fef2f2;border-color:#fecaca;color:#991b1b;">
                <i class="bi bi-person-x-fill"></i>
                <div>
                    <strong>{{ __('Marking No-Show releases the accommodation') }}</strong>
                    <p>{{ __('Only mark No-Show if the guest failed to arrive past the resort cutoff. Any recorded payment history is preserved for policy settlement.') }}</p>
                </div>
            </div>
            <div>
                <label for="ciNsReasonInput" style="display:block;font-size:12px;font-weight:700;color:#334155;margin-bottom:4px;">{{ __('No-Show Reason') }}</label>
                <input type="text" id="ciNsReasonInput" class="form-control-clean" style="width:100%;" maxlength="255"
                    value="Guest did not arrive within the no-show grace period."
                    oninput="document.getElementById('ciNsReasonHidden').value = this.value;">
            </div>
        </div>
        <form id="ciNoShowForm" method="POST" action="" class="manual-foot">
            @csrf
            @method('PATCH')
            <input type="hidden" name="status" value="{{ \App\Models\Booking::STATUS_NO_SHOW }}">
            <input type="hidden" name="cancellation_reason" id="ciNsReasonHidden" value="Guest did not arrive within the no-show grace period.">
            <button type="button" class="btn-secondary-clean" onclick="closeCiModal('ciNoShowModal')">{{ __('Cancel') }}</button>
            <button type="submit" class="btn-ocean" style="background:#dc2626;border-color:#dc2626;">
                <i class="bi bi-person-x"></i> {{ __('Confirm No-Show') }}
            </button>
        </form>
    </div>
</div>

{{-- Stay Details & Guest Manifest Modal --}}
<div id="ciDetailModal" class="ci-modal-backdrop" style="display:none;" onclick="if(event.target===this) closeCiModal('ciDetailModal')">
    <div class="ci-modal-card manual-modal" style="max-width:580px;">
        <div class="manual-head">
            <div>
                <h5 id="ciDetRef" class="m-0"></h5>
                <p id="ciDetStatus" class="m-0"></p>
            </div>
            <button type="button" class="manual-close" onclick="closeCiModal('ciDetailModal')" aria-label="Close">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <div class="ci-modal-body">
            <div class="ci-info-grid">
                <div><span>{{ __('Guest') }}</span><strong id="ciDetGuest"></strong></div>
                <div><span>{{ __('Contact') }}</span><strong id="ciDetContact"></strong></div>
                <div><span>{{ __('Room / Cottage') }}</span><strong id="ciDetUnit"></strong></div>
                <div><span>{{ __('Stay Dates') }}</span><strong id="ciDetDates"></strong></div>
                <div><span>{{ __('Checked-in At') }}</span><strong id="ciDetIn"></strong></div>
                <div><span>{{ __('Checked-in By') }}</span><strong id="ciDetInBy"></strong></div>
                <div><span>{{ __('Checked-out At') }}</span><strong id="ciDetOut"></strong></div>
                <div><span>{{ __('Checked-out By') }}</span><strong id="ciDetOutBy"></strong></div>
                <div><span>{{ __('Total Amount') }}</span><strong id="ciDetTotal"></strong></div>
                <div><span>{{ __('Paid / Balance') }}</span><strong id="ciDetPay"></strong></div>
            </div>
            <div id="ciDetManifestWrap" style="display:none;margin-top:4px;">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-uppercase fw-bold text-slate-800" style="font-size:11.5px;letter-spacing:.04em;">{{ __('Registered Guest Manifest') }}</span>
                    <span id="ciDetManifestSummary" class="fw-bold text-sky-700" style="font-size:11.5px;"></span>
                </div>
                <div id="ciDetManifestBody" style="max-height:220px;overflow-y:auto;border:1px solid #e2e8f0;border-radius:10px;background:#fff;"></div>
            </div>
        </div>
        <div class="manual-foot">
            <a id="ciDetPayLink" href="#" class="btn-secondary-clean" style="display:none;">{{ __('Payment Details') }}</a>
            <a id="ciDetBookLink" href="#" class="btn-secondary-clean">{{ __('Open in Bookings') }}</a>
            <button type="button" class="btn-ocean" onclick="closeCiModal('ciDetailModal')">{{ __('Close') }}</button>
        </div>
    </div>
</div>

<style>
.ci-scope-pills { display:inline-flex; background:#f1f5f9; border:1px solid #e2e8f0; border-radius:10px; padding:3px; gap:2px; }
.ci-scope-btn { font-size:12px; font-weight:600; color:#475569; padding:6px 12px; border-radius:8px; text-decoration:none; transition:.15s; white-space:nowrap; }
.ci-scope-btn:hover { color:#0f172a; }
.ci-scope-btn.is-active { background:#fff; color:#0c4a6e; box-shadow:0 1px 2px rgba(15,23,42,.08); }
.ci-date-form { margin:0; }
.ci-date-input { height:36px; padding:0 10px; font-size:12.5px; font-weight:600; width:auto; }
.ci-card-active { border-color:#0284c7 !important; box-shadow:0 0 0 2px rgba(2,132,199,.12); }

.ci-toolbar { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; padding:14px 18px; border-bottom:1px solid #e6e8ec; background:#fff; }
.ci-tabs { display:flex; flex-wrap:wrap; gap:6px; }
.ci-tab { display:inline-flex; align-items:center; gap:5px; padding:6px 12px; border-radius:8px; font-size:12px; font-weight:600; color:#475569; background:#f1f5f9; border:1px solid transparent; text-decoration:none; transition:.15s; }
.ci-tab:hover { background:#e2e8f0; color:#0f172a; }
.ci-tab.is-active { background:#0284c7; color:#fff; }
.ci-tab-count { font-size:11px; opacity:.85; font-weight:700; }

.ci-filters { display:flex; flex-wrap:wrap; align-items:center; gap:8px; }
.ci-actions { display:inline-flex; align-items:center; gap:6px; justify-content:flex-end; white-space:nowrap; }
.ci-action-btn { display:inline-flex; align-items:center; gap:5px; padding:5px 11px; font-size:12px; font-weight:600; border-radius:8px; }
.ci-btn-checkout { display:inline-flex; align-items:center; gap:5px; padding:5px 11px; font-size:12px; font-weight:600; border-radius:8px; border-color:#10b981; color:#047857; background:#ecfdf5; }
.ci-btn-checkout:hover { background:#10b981; color:#fff; border-color:#10b981; }

.ci-footer { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; padding:12px 18px; background:#f8fafc; border-top:1px solid #e6e8ec; }
.ci-pagination nav { display:flex; align-items:center; }

.ci-modal-backdrop { position:fixed; inset:0; background:rgba(15,23,42,.5); z-index:9990; display:flex; align-items:center; justify-content:center; padding:16px; }
.ci-modal-card { width:100%; max-width:520px; background:#fff; border-radius:16px; box-shadow:0 20px 45px rgba(15,23,42,.22); overflow:hidden; }
.ci-modal-body { padding:18px 20px; display:flex; flex-direction:column; gap:14px; }
.ci-info-grid { display:grid; grid-template-columns:repeat(2, minmax(0, 1fr)); gap:10px; }
.ci-info-grid > div { background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:10px 12px; display:flex; flex-direction:column; gap:2px; }
.ci-info-grid span { font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase; letter-spacing:.03em; }
.ci-info-grid strong { font-size:13px; color:#0f172a; }
.ci-warn-box { display:flex; gap:10px; padding:12px; border-radius:10px; background:#fffbeb; border:1px solid #fcd34d; color:#92400e; font-size:12.5px; }
.ci-warn-box p { margin:3px 0 0; font-size:12px; }
</style>

<script id="checkInsMonitoringScript">
function closeCiModal(id) {
    const el = document.getElementById(id);
    if (el) el.style.display = 'none';
}

function syncCiDirtyOverride() {
    const warn = document.getElementById('ciCiDirtyWarn');
    const chk = document.getElementById('ciCiDirtyOverrideChk');
    const reason = document.getElementById('ciCiDirtyOverrideReason');
    const hidAllow = document.getElementById('ciCiDirtyHidden');
    const hidReason = document.getElementById('ciCiDirtyReasonHidden');
    const submitBtn = document.getElementById('ciCheckInSubmitBtn');
    const needsDirtyOverride = warn && warn.style.display !== 'none';
    if (!needsDirtyOverride) {
        if (hidAllow) hidAllow.value = '0';
        if (hidReason) hidReason.value = '';
        if (submitBtn) submitBtn.disabled = false;
        return;
    }
    const checked = Boolean(chk && chk.checked);
    if (reason) reason.style.display = checked ? 'block' : 'none';
    const text = reason ? reason.value.trim() : '';
    if (hidAllow) hidAllow.value = checked ? '1' : '0';
    if (hidReason) hidReason.value = text;
    if (submitBtn) submitBtn.disabled = !(checked && text.length > 0);
}

function syncCiUnpaidOverride() {
    const warn = document.getElementById('ciCoBalanceWarn');
    const chk = document.getElementById('ciCoUnpaidOverrideChk');
    const reason = document.getElementById('ciCoUnpaidOverrideReason');
    const hidAllow = document.getElementById('ciCoUnpaidHidden');
    const hidReason = document.getElementById('ciCoUnpaidReasonHidden');
    const submitBtn = document.getElementById('ciCheckOutSubmitBtn');
    const needsUnpaidOverride = warn && warn.style.display !== 'none';
    if (!needsUnpaidOverride) {
        if (hidAllow) hidAllow.value = '0';
        if (hidReason) hidReason.value = '';
        if (submitBtn) submitBtn.disabled = false;
        return;
    }
    const checked = Boolean(chk && chk.checked);
    if (reason) reason.style.display = checked ? 'block' : 'none';
    const text = reason ? reason.value.trim() : '';
    if (hidAllow) hidAllow.value = checked ? '1' : '0';
    if (hidReason) hidReason.value = text;
    if (submitBtn) submitBtn.disabled = !(checked && text.length > 0);
}

function openCheckInConfirm(d) {
    document.getElementById('ciCiRefSub').textContent = d.ref + ' · ' + d.stay_type;
    const arrSuffix = (Array.isArray(d.guests_list) && d.guests_list.length > 0 && Number(d.arrived_count || 0) > 0)
        ? ' (' + d.arrived_count + '/' + d.guests_list.length + ' arrived)'
        : '';
    document.getElementById('ciCiGuest').textContent = d.guest + arrSuffix;
    document.getElementById('ciCiUnit').textContent = d.unit + (d.variant && d.variant !== '—' ? ' (' + d.variant + ')' : '');
    document.getElementById('ciCiDates').textContent = d.in_date + ' to ' + d.out_date;
    document.getElementById('ciCiPayStatus').textContent = d.payment_label;
    document.getElementById('ciCheckInForm').action = d.checkin_url;

    const warn = document.getElementById('ciCiBalanceWarn');
    if (Number(d.balance_raw || 0) > 0) {
        document.getElementById('ciCiBalanceAmt').textContent = '₱' + d.balance;
        warn.style.display = 'flex';
    } else {
        warn.style.display = 'none';
    }

    const dirtyWarn = document.getElementById('ciCiDirtyWarn');
    const dirtyChk = document.getElementById('ciCiDirtyOverrideChk');
    const dirtyReason = document.getElementById('ciCiDirtyOverrideReason');
    if (dirtyChk) dirtyChk.checked = false;
    if (dirtyReason) { dirtyReason.value = ''; dirtyReason.style.display = 'none'; }
    const dirtyUnits = Array.isArray(d.dirty_units) ? d.dirty_units : [];
    if (dirtyWarn && dirtyUnits.length > 0) {
        document.getElementById('ciCiDirtyUnits').textContent = dirtyUnits.join(', ');
        dirtyWarn.style.display = 'flex';
    } else if (dirtyWarn) {
        dirtyWarn.style.display = 'none';
    }
    syncCiDirtyOverride();

    document.getElementById('ciCheckInModal').style.display = 'flex';
}

function openCheckOutConfirm(d) {
    document.getElementById('ciCoRefSub').textContent = d.ref + ' · ' + d.stay_type;
    document.getElementById('ciCoGuest').textContent = d.guest;
    document.getElementById('ciCoUnit').textContent = d.unit + (d.variant && d.variant !== '—' ? ' (' + d.variant + ')' : '');
    document.getElementById('ciCoInTime').textContent = d.checked_in_at;
    document.getElementById('ciCoPayStatus').textContent = d.payment_label;
    document.getElementById('ciCheckOutForm').action = d.checkout_url;

    const warn = document.getElementById('ciCoBalanceWarn');
    const chk = document.getElementById('ciCoUnpaidOverrideChk');
    const reason = document.getElementById('ciCoUnpaidOverrideReason');
    const collectLink = document.getElementById('ciCoCollectLink');
    if (chk) chk.checked = false;
    if (reason) { reason.value = ''; reason.style.display = 'none'; }
    if (Number(d.balance_raw || 0) > 0) {
        document.getElementById('ciCoBalanceAmt').textContent = '₱' + d.balance;
        if (collectLink) {
            if (d.payment_url) {
                collectLink.href = d.payment_url;
                collectLink.style.display = 'inline-flex';
            } else {
                collectLink.style.display = 'none';
            }
        }
        warn.style.display = 'flex';
    } else {
        warn.style.display = 'none';
    }
    syncCiUnpaidOverride();
    document.getElementById('ciCheckOutModal').style.display = 'flex';
}

function openNoShowConfirm(d) {
    document.getElementById('ciNsRefSub').textContent = d.ref + ' · ' + d.stay_type;
    document.getElementById('ciNsGuest').textContent = d.guest;
    document.getElementById('ciNsUnit').textContent = d.unit + (d.variant && d.variant !== '—' ? ' (' + d.variant + ')' : '');
    document.getElementById('ciNsDates').textContent = d.in_date + ' to ' + d.out_date;
    document.getElementById('ciNoShowForm').action = d.noshow_url;
    const reasonEl = document.getElementById('ciNsReasonInput');
    const hidEl = document.getElementById('ciNsReasonHidden');
    const defMsg = 'Guest did not arrive within the no-show grace period.';
    if (reasonEl) reasonEl.value = defMsg;
    if (hidEl) hidEl.value = defMsg;
    document.getElementById('ciNoShowModal').style.display = 'flex';
}

function openCheckInDetail(d) {
    document.getElementById('ciDetRef').textContent = d.ref + ' — ' + d.stay_type;
    document.getElementById('ciDetStatus').textContent = d.status + ' · ' + d.payment_label + ' (' + d.payment_method + ')';
    document.getElementById('ciDetGuest').textContent = d.guest + ' (' + d.guests_count + ' guests)';
    document.getElementById('ciDetContact').textContent = d.contact;
    document.getElementById('ciDetUnit').textContent = d.unit + (d.variant && d.variant !== '—' ? ' · ' + d.variant : '');
    document.getElementById('ciDetDates').textContent = d.in_date + ' to ' + d.out_date;
    document.getElementById('ciDetIn').textContent = d.checked_in_at;
    document.getElementById('ciDetInBy').textContent = d.checked_in_by;
    document.getElementById('ciDetOut').textContent = d.checked_out_at;
    document.getElementById('ciDetOutBy').textContent = d.checked_out_by;
    document.getElementById('ciDetTotal').textContent = '₱' + d.total;
    document.getElementById('ciDetPay').textContent = '₱' + d.paid + ' paid · ₱' + d.balance + ' due';

    const mWrap = document.getElementById('ciDetManifestWrap');
    const mBody = document.getElementById('ciDetManifestBody');
    const mSum = document.getElementById('ciDetManifestSummary');
    const list = Array.isArray(d.guests_list) ? d.guests_list : [];
    if (mWrap && mBody && list.length > 0) {
        const arrived = list.filter((g) => g.is_checked_in).length;
        if (mSum) mSum.textContent = list.length + ' listed · ' + arrived + ' arrived';
        const esc = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        mBody.innerHTML = '<table style="width:100%;border-collapse:collapse;font-size:11.5px;"><tbody>' + list.map((g) => {
            const disc = g.discount_name ? ('<span style="font-size:10.5px;font-weight:700;color:#0369a1;">' + esc(g.discount_name) + '</span>') : '<span style="color:#94a3b8;">—</span>';
            return '<tr>'
                + '<td style="padding:7px 9px;border-bottom:1px solid #f1f5f9;font-weight:700;color:#64748b;">#' + g.guest_index + '</td>'
                + '<td style="padding:7px 9px;border-bottom:1px solid #f1f5f9;font-weight:700;color:#0f172a;">' + esc(g.full_name) + '</td>'
                + '<td style="padding:7px 9px;border-bottom:1px solid #f1f5f9;color:#475569;">' + (g.age !== null && g.age !== undefined ? g.age + ' yrs · ' : '') + esc(g.category_label) + '</td>'
                + '<td style="padding:7px 9px;border-bottom:1px solid #f1f5f9;">' + disc + '</td>'
                + '<td style="padding:7px 9px;border-bottom:1px solid #f1f5f9;text-align:right;"><button type="button" onclick="toggleCiGuestGate(' + d.id + ', ' + g.id + ', this)" style="padding:3px 9px;border-radius:999px;font-size:10.5px;font-weight:700;cursor:pointer;border:1px solid ' + (g.is_checked_in ? '#bbf7d0' : '#cbd5e1') + ';background:' + (g.is_checked_in ? '#dcfce7' : '#fff') + ';color:' + (g.is_checked_in ? '#15803d' : '#475569') + ';">' + (g.is_checked_in ? '✓ Arrived' : 'Check In') + '</button></td>'
                + '</tr>';
        }).join('') + '</tbody></table>';
        mWrap.style.display = 'block';
    } else if (mWrap) {
        mWrap.style.display = 'none';
    }

    const payLink = document.getElementById('ciDetPayLink');
    if (d.payment_url) {
        payLink.href = d.payment_url;
        payLink.style.display = '';
    } else {
        payLink.style.display = 'none';
    }
    document.getElementById('ciDetBookLink').href = d.bookings_url;
    document.getElementById('ciDetailModal').style.display = 'flex';
}

document.addEventListener('click', function (event) {
    const btn = event.target.closest('[data-ci-action][data-ci-payload]');
    if (!btn) return;
    let payload = null;
    try {
        payload = JSON.parse(btn.getAttribute('data-ci-payload') || '{}');
    } catch (e) {
        return;
    }
    if (!payload || !payload.id) return;
    const action = btn.getAttribute('data-ci-action');
    if (action === 'checkin') openCheckInConfirm(payload);
    else if (action === 'checkout') openCheckOutConfirm(payload);
    else if (action === 'noshow') openNoShowConfirm(payload);
    else if (action === 'detail') openCheckInDetail(payload);
});

document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
        closeCiModal('ciCheckInModal');
        closeCiModal('ciCheckOutModal');
        closeCiModal('ciNoShowModal');
        closeCiModal('ciDetailModal');
    }
});

async function toggleCiGuestGate(bookingId, guestId, btn) {
    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
    btn.disabled = true;
    try {
        const res = await fetch('/bookings/' + bookingId + '/guests/' + guestId + '/toggle-checkin', {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!res.ok) return;
        const data = await res.json();
        btn.textContent = data.checked_in ? '✓ Arrived' : 'Check In';
        btn.style.background = data.checked_in ? '#dcfce7' : '#fff';
        btn.style.color = data.checked_in ? '#15803d' : '#475569';
        btn.style.borderColor = data.checked_in ? '#bbf7d0' : '#cbd5e1';
        const mSum = document.getElementById('ciDetManifestSummary');
        if (mSum) mSum.textContent = data.total_count + ' listed · ' + data.checked_in_count + ' arrived';
    } finally {
        btn.disabled = false;
    }
}
</script>
@endsection
