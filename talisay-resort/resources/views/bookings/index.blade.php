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

    {{-- Post-Create Manual Booking Quick Actions --}}
    @if(session('manual_created_booking'))
        @php $mcb = session('manual_created_booking'); @endphp
        <div class="mb-4 bg-sky-50 border border-sky-200 text-sky-900 px-4 py-3 rounded-2xl shadow-sm d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2 text-sm">
                <i class="bi bi-check-circle-fill text-sky-600 fs-5"></i>
                <div>
                    <strong>{{ $mcb['ref'] }}</strong> · {{ $mcb['guest'] }}
                    <span class="text-slate-600 ms-1">{{ __('Manual booking saved.') }}</span>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <button type="button" class="btn-ocean btn-sm"
                    onclick="const b = document.querySelector('button[data-booking-view-btn=\'1\'][data-id=\'{{ (int) $mcb['id'] }}\']'); if (b && typeof window.viewBooking === 'function') window.viewBooking(b);">
                    <i class="bi bi-eye"></i> {{ __('View Details') }}
                </button>
                @if(!empty($mcb['payment_id']))
                    <a href="{{ route('payments.show', $mcb['payment_id']) }}" class="btn-secondary-clean btn-sm">
                        <i class="bi bi-receipt"></i> {{ __('Payment / Receipt') }}
                    </a>
                @endif
                @if(!empty($mcb['is_today']))
                    <a href="{{ route('bookings.checkins', ['search' => $mcb['ref']]) }}" class="btn-secondary-clean btn-sm">
                        <i class="bi bi-door-open"></i> {{ __('Check-In & Out') }}
                    </a>
                @endif
            </div>
        </div>
    @endif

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
                <option value="waiting" {{ request('status') === 'waiting' ? 'selected' : '' }}>{{ __('Confirmed') }}</option>
                <option value="check_in" {{ request('status') === 'check_in' ? 'selected' : '' }}>{{ __('Checked In') }}
                </option>
                <option value="check_out" {{ request('status') === 'check_out' ? 'selected' : '' }}>{{ __('Completed') }}
                </option>
                <option value="no_show" {{ request('status') === 'no_show' ? 'selected' : '' }}>{{ __('No-Show') }}</option>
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
                        <th>{{ __('Reservation') }}</th>
                        <th>{{ __('Payment') }}</th>
                        <th>{{ __('Type') }}</th>
                        <th>{{ __('Total / Balance') }}</th>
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
                                @php
                                    $rowSiblings = $booking->groupSiblings();
                                    $rowIsMulti = $rowSiblings->count() > 1;
                                    $rowUnitsLabel = $booking->groupUnitsLabel();
                                    $rowVariantsLabel = $booking->groupVariantsLabel();
                                    $rowGroupTotal = $booking->groupTotalAmount();

                                    // Consume authoritative backend BookingFinancials contract when available,
                                    // falling back to exact integer-centavo calculations from existing fields.
                                    $toCents = fn ($v) => (int) round((float) $v * 100);
                                    $finSummary = method_exists($booking, 'financialSummary')
                                        ? $booking->financialSummary(true)
                                        : null;
                                    $contractFin = is_array($finSummary['financials'] ?? null)
                                        ? $finSummary['financials']
                                        : (is_array($booking->financials ?? null) ? $booking->financials : null);
                                    $rowAllActsTmp = $rowSiblings->flatMap(fn ($sb) => $sb->activities ?? collect());
                                    $rowActsCents = $toCents($rowAllActsTmp->sum(fn ($a) => (float) $a->price * max(1, (int) $a->quantity)));
                                    $rowDiscCents = $toCents($rowSiblings->sum(fn ($sb) => (float) ($sb->discount_amount ?? 0)));
                                    $rowTotalCents = $contractFin['booking_total_centavos'] ?? $toCents($rowGroupTotal);
                                    $rowVerifiedCents = $contractFin['verified_payments_centavos'] ?? $toCents($rowSiblings->sum(fn ($sb) => (float) $sb->amountReceived()));
                                    $rowCompletedRefCents = $contractFin['completed_refunds_centavos'] ?? $toCents($booking->payment?->groupAmountRefunded() ?? 0);
                                    $rowNetPaidCents = $contractFin['net_payments_centavos'] ?? ($rowVerifiedCents - $rowCompletedRefCents);
                                    $rowRemBalCents = $contractFin['remaining_balance_centavos'] ?? max(0, $rowTotalCents - $rowNetPaidCents);
                                    $rowOverpayCents = $contractFin['overpayment_centavos'] ?? max(0, $rowNetPaidCents - $rowTotalCents);
                                    $rowRefundDueCents = $contractFin['refund_due_centavos'] ?? $toCents($booking->payment?->groupSuggestedRefund() ?? 0);
                                    $rowAccomSubCents = $contractFin['accommodation_subtotal_centavos'] ?? max(0, ($rowTotalCents + $rowDiscCents) - $rowActsCents);

                                    // Separate Reservation Status (mapping legacy 'paid' -> 'confirmed')
                                    $rowResStatus = $finSummary['reservation_status'] ?? $booking->reservation_status ?? match (strtolower((string) $booking->status)) {
                                        'paid', 'confirmed' => 'confirmed',
                                        'checked_in' => 'checked_in',
                                        'checked_out', 'completed' => 'completed',
                                        'cancelled' => 'cancelled',
                                        'no_show' => 'no_show',
                                        default => 'pending',
                                    };
                                    $rowResMeta = match ($rowResStatus) {
                                        'confirmed' => ['Confirmed', 'res-status-paid'],
                                        'checked_in' => ['Checked In', 'res-status-checked_in'],
                                        'completed' => ['Completed', 'res-status-completed'],
                                        'cancelled' => ['Cancelled', 'res-status-cancelled'],
                                        'no_show' => ['No-Show', 'res-status-no_show'],
                                        default => ['Pending', 'res-status-pending'],
                                    };

                                    // Separate Payment Status (independent of reservation confirmation)
                                    $hasPendingProof = $booking->payment
                                        && $booking->payment->status === 'pending'
                                        && ($booking->payment->proof_path || $booking->payment->guestReference());
                                    $rowPayStatus = $finSummary['payment_status'] ?? $booking->payment_status ?? (
                                        $rowOverpayCents > 0
                                            ? 'overpaid'
                                            : ($rowNetPaidCents >= $rowTotalCents && $rowTotalCents > 0
                                                ? 'fully_paid'
                                                : ($rowNetPaidCents > 0
                                                    ? 'partially_paid'
                                                    : ($hasPendingProof ? 'pending_verification' : 'unpaid')))
                                    );
                                    $rowPayMetaBadge = match ($rowPayStatus) {
                                        'overpaid' => ['Overpaid', 'tbr-pay-overpaid'],
                                        'fully_paid' => ['Fully Paid', 'tbr-pay-fully_paid'],
                                        'partially_paid' => ['Partially Paid', 'tbr-pay-partially_paid'],
                                        'pending_verification' => ['Pending Verification', 'tbr-pay-pending_verification'],
                                        default => ['Unpaid', 'tbr-pay-unpaid'],
                                    };

                                    $rowCancelReq = null;
                                    if (method_exists($booking, 'cancellationRequest')) {
                                        try {
                                            $latestCr = $booking->cancellationRequest();
                                            if ($latestCr) {
                                                $rowCancelReq = [
                                                    'id' => (int) $latestCr->id,
                                                    'status' => (string) $latestCr->status,
                                                    'reason' => (string) ($latestCr->reason ?? ''),
                                                    'requested_at' => optional($latestCr->requested_at ?? $latestCr->created_at)->format('m/d/Y · g:i A'),
                                                    'decided_at' => optional($latestCr->decided_at)->format('m/d/Y · g:i A'),
                                                    'decision_reason' => (string) ($latestCr->decision_reason ?? ''),
                                                ];
                                            }
                                        } catch (\Throwable) {
                                            $rowCancelReq = null;
                                        }
                                    } elseif (isset($booking->cancellation_request) && is_array($booking->cancellation_request)) {
                                        $rowCancelReq = $booking->cancellation_request;
                                    }
                                @endphp
                                <tr class="booking-row" data-id="{{ $booking->id }}">
                                    <td>
                                        <span class="res-ref">{{ $booking->displayReference() }}</span>
                                        @if($rowIsMulti)
                                            <div class="res-note">{{ $rowSiblings->count() }} Units</div>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="res-guest">{{ $booking->guest_name }}</span>
                                        @if($booking->user?->trashed())
                                            <div class="res-note">Account deleted</div>
                                        @endif
                                    </td>
                                    <td>
                                        {{ $booking->booking_type === 'special_resort' ? 'Full resort' : $rowUnitsLabel }}
                                        @if($booking->modified_at)
                                            <div class="res-note">Modified</div>
                                        @endif
                                    </td>
                                    <td>{{ $booking->booking_type === 'special_resort' ? '—' : $rowVariantsLabel }}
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
                                        <span class="res-status {{ $rowResMeta[1] }}">{{ $rowResMeta[0] }}</span>
                                        @if($booking->booking_type === 'special_resort' && $booking->admin_approval_status === 'pending')
                                            <div class="res-note">Needs approval</div>
                                        @endif
                                        @if($rowCancelReq && ($rowCancelReq['status'] ?? '') === 'pending_review')
                                            <div class="res-note" style="color:#be123c;font-weight:700;">Cancellation requested</div>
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
                                        <span class="tbr-pay-pill {{ $rowPayMetaBadge[1] }}">{{ $rowPayMetaBadge[0] }}</span>
                                        @if($rowRefundDueCents > 0)
                                            <div class="res-note" style="color:#b45309;font-weight:600;">Refund due ₱{{ number_format($rowRefundDueCents / 100, 2) }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        @if($booking->isSpecialResort())
                                            <span class="res-exclusive">Exclusive</span>
                                        @else
                                            {{ $booking->isHourly() ? 'Hourly' : 'Nightly' }}
                                        @endif
                                    </td>
                                    <td class="res-money">
                                        <div>₱{{ number_format($rowTotalCents / 100, 2) }}</div>
                                        @if($rowResStatus !== 'cancelled' && $rowRemBalCents > 0)
                                            <div class="res-note res-due">Bal ₱{{ number_format($rowRemBalCents / 100, 2) }}</div>
                                        @elseif($rowOverpayCents > 0)
                                            <div class="res-note" style="color:#7e22ce;font-weight:700;">Overpaid ₱{{ number_format($rowOverpayCents / 100, 2) }}</div>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <button class="res-icon-btn" type="button" aria-label="Details" title="Details"
                                            data-id="{{ $booking->id }}" data-ref="{{ $booking->displayReference() }}"
                                            data-user-id="{{ $booking->user_id ?? '' }}"
                                            data-hour-start="{{ $booking->hour_start ? substr((string) $booking->hour_start, 0, 5) : '' }}"
                                            data-hours-count="{{ (int) ($booking->hours_count ?? 1) }}"
                                            @php
                                                $rowAllActs = $rowSiblings->flatMap(fn ($sb) => $sb->activities ?? collect());
                                                $rowActIds = $rowAllActs->pluck('resort_activity_id')->filter()->map(fn ($v) => (int) $v)->values()->all();
                                                $rowActsPayload = $rowAllActs->map(fn ($a) => [
                                                    'id' => (int) $a->id,
                                                    'resort_activity_id' => $a->resort_activity_id ? (int) $a->resort_activity_id : null,
                                                    'title' => (string) $a->title,
                                                    'price' => (float) $a->price,
                                                    'quantity' => max(1, (int) $a->quantity),
                                                ])->values()->all();
                                                $guestUnitLabels = $rowIsMulti ? $rowSiblings->mapWithKeys(fn ($sb) => [$sb->id => $sb->accommodationUnit?->unit_number])->all() : [];
                                                $rowGuestManifest = $rowSiblings->flatMap(fn ($sb) => $sb->guests ?? collect())->values()->map(fn ($g, $gi) => [
                                                    'index' => $gi + 1,
                                                    'name' => $g->fullName(),
                                                    'age' => $g->age,
                                                    'category' => $g->categoryLabel(),
                                                    'unit_label' => $guestUnitLabels[$g->booking_id] ?? null,
                                                    'discount' => $g->discount?->name,
                                                    'claim_status' => $g->discountClaim?->status ?? $g->discountClaim?->verification_status,
                                                    'checked_in' => $g->checked_in_at !== null,
                                                ])->values()->all();
                                                $rowHasPendingCancel = ($rowCancelReq['status'] ?? '') === 'pending_review';
                                                $rowDiscountClaims = $rowSiblings->flatMap(function ($sb) use ($toCents, $rowHasPendingCancel) {
                                                    $sbClaims = $sb->discountClaims ?? collect();
                                                    if ($sbClaims->isEmpty()) {
                                                        return collect();
                                                    }
                                                    $sbGuests = $sb->guests ?? collect();
                                                    $sbHasGuests = $sbGuests->isNotEmpty();
                                                    $sbLinkedClaimIds = $sbGuests->pluck('booking_discount_claim_id')->filter()->map(fn ($v) => (int) $v)->all();
                                                    $sbPricing = app(\App\Services\Pricing\DiscountClaimPricing::class);
                                                    [$sbStayCents, $sbActCents] = $sbPricing->chargeBases($sb);
                                                    $sbUnitType = $sb->accommodationUnit?->unit_type;
                                                    $sbUnitLabel = (string) ($sb->accommodationUnit?->unit_number ?: $sb->reference_no);
                                                    $sbGuestsCount = max(1, (int) ($sb->guests_count ?? 1));
                                                    $sbCanReview = (! method_exists($sb, 'isActive') || $sb->isActive()) && ! $rowHasPendingCancel;

                                                    $resolveBucket = function ($claim) use ($sbUnitType) {
                                                        $applies = (string) ($claim->discount_applies_to ?? '');
                                                        return match ($applies) {
                                                            'activity' => 'activity',
                                                            'room', 'cottage' => $sbUnitType === $applies ? 'stay' : null,
                                                            default => 'all',
                                                        };
                                                    };

                                                    $approvedBuckets = $sbClaims
                                                        ->filter(fn ($cl) => strtolower((string) ($cl->status ?? $cl->verification_status ?? '')) === 'approved')
                                                        ->map(fn ($cl) => $resolveBucket($cl))
                                                        ->filter()
                                                        ->values()
                                                        ->all();

                                                    return $sbClaims->map(function ($c) use ($sb, $sbPricing, $sbStayCents, $sbActCents, $sbHasGuests, $sbLinkedClaimIds, $sbUnitLabel, $sbGuestsCount, $sbCanReview, $resolveBucket, $approvedBuckets) {
                                                        $cBucket = $resolveBucket($c);
                                                        $cMaxCentavos = match ($cBucket) {
                                                            'stay' => $sbStayCents,
                                                            'activity' => $sbActCents,
                                                            'all' => $sbStayCents + $sbActCents,
                                                            default => 0,
                                                        };
                                                        $cStatus = strtolower((string) ($c->status ?? $c->verification_status ?? 'pending'));
                                                        $cHasApprovedInBucket = $cBucket !== null && collect($approvedBuckets)->contains(
                                                            fn ($b) => $b === $cBucket || $b === 'all' || $cBucket === 'all'
                                                        );
                                                        $cPreview = null;
                                                        if ($cStatus === 'pending') {
                                                            try {
                                                                $cPreview = $sbPricing->previewApproval($sb, $c, null);
                                                            } catch (\Throwable) {
                                                                $cPreview = null;
                                                            }
                                                        }
                                                        return [
                                                            'id' => (int) $c->id,
                                                            'booking_id' => (int) $sb->id,
                                                            'booking_ref' => (string) $sb->reference_no,
                                                            'unit_label' => $sbUnitLabel,
                                                            'guests_count' => $sbGuestsCount,
                                                            'is_mixed_occupancy' => $sbGuestsCount > 1,
                                                            'name' => $c->discount_name ?: ($c->discount_label ?: ($c->discount?->name ?? 'Discount')),
                                                            'formatted_value' => method_exists($c, 'formattedValue') ? $c->formattedValue() : '',
                                                            'holder' => $c->holder_name,
                                                            'id_number' => $c->id_number,
                                                            'status' => $cStatus,
                                                            'proof' => $c->proofUrl(),
                                                            'amount' => (float) ($c->computed_amount ?? 0),
                                                            'bucket' => $cBucket,
                                                            'max_qualifying_centavos' => $cMaxCentavos,
                                                            'guest_assigned' => ! $sbHasGuests || in_array((int) $c->id, $sbLinkedClaimIds, true),
                                                            'has_approved_in_bucket' => $cHasApprovedInBucket,
                                                            'verification_basis' => is_array($c->verification_basis ?? null) ? $c->verification_basis : null,
                                                            'rejection_reason' => (string) ($c->rejection_reason ?? ''),
                                                            'can_review' => $sbCanReview,
                                                            'preview' => $cPreview,
                                                        ];
                                                    });
                                                })->values()->all();
                                                $rowGroupGuests = $booking->groupGuestsCount();
                                                $rowGroupAdults = (int) $rowSiblings->sum(fn ($sb) => (int) ($sb->partyBreakdown()['adults'] ?? 0));
                                                $rowGroupChildren = (int) $rowSiblings->sum(fn ($sb) => (int) ($sb->partyBreakdown()['children'] ?? 0));
                                                $rowGroupTaxable = round((float) $rowSiblings->sum(fn ($sb) => (float) ($sb->taxable_amount ?? 0)), 2);
                                                $rowGroupTax = round((float) $rowSiblings->sum(fn ($sb) => (float) ($sb->tax_amount ?? 0)), 2);
                                                $rowGroupDiscount = round((float) $rowSiblings->sum(fn ($sb) => (float) ($sb->discount_amount ?? 0)), 2);
                                                $rowGroupTaxEx = round($rowSiblings->sum(fn ($sb) => ($sb->tax_pricing_method === 'exclusive') ? 0 : (int) ($sb->policy_snapshot['tax_exemption_centavos'] ?? 0)) / 100, 2);
                                                $rowGroupVatExemptSales = round($rowSiblings->sum(fn ($sb) => (int) ($sb->policy_snapshot['vat_exempt_sales_centavos'] ?? 0)) / 100, 2);
                                                $rowGroupSubtotal = round($rowGroupTotal + $rowGroupDiscount + $rowGroupTaxEx, 2);
                                                $rowTaxRate = (float) ($booking->tax_rate_applied ?? 12);
                                                if ($rowTaxRate <= 0) {
                                                    $rowTaxRate = 12.0;
                                                }
                                                $rowTaxMethod = (string) ($booking->tax_pricing_method ?? 'inclusive');
                                                if ($rowTaxMethod !== 'exclusive' && $rowGroupTotal > 0 && $rowGroupTaxEx <= 0 && $rowGroupVatExemptSales <= 0 && ($rowGroupTax <= 0 || abs(($rowGroupTaxable + $rowGroupTax) - $rowGroupTotal) > 0.05)) {
                                                    $rowDivisor = 1 + ($rowTaxRate / 100);
                                                    $rowGroupTaxable = round($rowGroupTotal / $rowDivisor, 2);
                                                    $rowGroupTax = round($rowGroupTotal - $rowGroupTaxable, 2);
                                                }
                                                $rowGroupPaid = round((float) $rowSiblings->sum(fn ($sb) => (float) $sb->amountReceived()), 2);
                                                $rowGroupBalance = $booking->groupBalanceDue();
                                                $rowGroupUnitsPayload = $rowSiblings->map(function ($sb) {
                                                    $sbActs = (float) ($sb->activities ?? collect())->sum(fn ($a) => (float) $a->price * max(1, (int) $a->quantity));
                                                    $sbTaxEx = ($sb->tax_pricing_method === 'exclusive') ? 0.0 : round(((int) ($sb->policy_snapshot['tax_exemption_centavos'] ?? 0)) / 100, 2);
                                                    $sbExclTax = ($sb->tax_pricing_method === 'exclusive') ? round((float) ($sb->tax_amount ?? 0), 2) : 0.0;
                                                    $sbExpectedSub = round((float) $sb->total_amount + (float) ($sb->discount_amount ?? 0) + $sbTaxEx - $sbExclTax, 2);
                                                    $sbUnitAmt = max(0, round($sbExpectedSub - $sbActs, 2));
                                                    $sbIsCottage = ! $sb->isSpecialResort() && ($sb->accommodationUnit?->unit_type === 'cottage');
                                                    $sbDur = $sb->isHourly()
                                                        ? (($sb->hours_count ?? 1) . ' hour(s)')
                                                        : (($sb->nights_count ?? 1) . ($sbIsCottage ? ' day(s)' : ' night(s)'));
                                                    $sbMeta = $sb->accommodationUnit
                                                        ? trim(($sb->accommodationUnit->variant_label ?? '') . ' ' . ($sb->accommodationUnit->type_label ?? ''))
                                                        : '';
                                                    return [
                                                        'name' => $sb->isSpecialResort() ? 'Exclusive full resort' : (string) ($sb->accommodationUnit?->unit_number ?? 'Stay'),
                                                        'variant' => (string) ($sb->accommodationUnit?->variant_label ?? ''),
                                                        'meta' => trim($sbDur . ($sbMeta !== '' ? ' · ' . $sbMeta : '')),
                                                        'total' => $sbUnitAmt,
                                                    ];
                                                })->values()->all();
                                                $rowPayMeta = is_array($booking->payment?->metadata) ? $booking->payment->metadata : [];
                                                $rowIsDownPlan = ($rowPayMeta['payment_plan'] ?? 'full') === 'down'
                                                    || ! empty($rowPayMeta['is_downpayment'])
                                                    || ! empty($rowPayMeta['custom_downpayment']);
                                                $rowDownPct = (int) ($rowPayMeta['down_payment_percent'] ?? ($rowIsDownPlan ? 50 : 0));
                                                $rowDownAmt = 0.0;
                                                if ($rowIsDownPlan) {
                                                    if (! empty($rowPayMeta['downpayment_amount']) && (float) $rowPayMeta['downpayment_amount'] > 0) {
                                                        $rowDownAmt = round((float) $rowPayMeta['downpayment_amount'], 2);
                                                    } elseif ($booking->payment) {
                                                        $rowDownAmt = round((float) $booking->payment->chargeAmount(), 2);
                                                    } elseif ($rowDownPct > 0 && $rowDownPct < 100) {
                                                        $rowDownAmt = round($rowGroupTotal * ($rowDownPct / 100), 2);
                                                    }
                                                }
                                                $rowTaxExCents = $rowTaxMethod === 'exclusive'
                                                    ? 0
                                                    : (int) ($booking->policy_snapshot['tax_exemption_centavos'] ?? 0);
                                                $rowVatWaivedCents = $rowTaxMethod === 'exclusive'
                                                    ? (int) ($booking->policy_snapshot['vat_waived_centavos'] ?? 0)
                                                    : 0;
                                                $rowVatExemptSalesCents = (int) ($booking->policy_snapshot['vat_exempt_sales_centavos'] ?? 0);
                                                $rowStatDiscCents = min($rowDiscCents, (int) ($booking->policy_snapshot['statutory_discount_centavos'] ?? 0));
                                                $rowFinancialsPayload = $contractFin ?: [
                                                    'currency' => 'PHP',
                                                    'accommodation_subtotal_centavos' => $rowAccomSubCents,
                                                    'additional_charges_centavos' => $rowActsCents,
                                                    'tax_added_centavos' => $rowTaxMethod === 'exclusive' ? $toCents($rowGroupTax) : 0,
                                                    'tax_exemption_centavos' => $rowTaxExCents,
                                                    'vat_waived_centavos' => $rowVatWaivedCents,
                                                    'vat_exempt_sales_centavos' => $rowVatExemptSalesCents,
                                                    'promotion_discount_centavos' => max(0, $rowDiscCents - $rowStatDiscCents),
                                                    'statutory_discount_centavos' => $rowStatDiscCents,
                                                    'modification_fee_centavos' => 0,
                                                    'reschedule_fee_centavos' => 0,
                                                    'cancellation_settlement_centavos' => 0,
                                                    'booking_total_centavos' => $rowTotalCents,
                                                    'required_deposit_centavos' => $toCents($rowDownAmt),
                                                    'verified_payments_centavos' => $rowVerifiedCents,
                                                    'completed_refunds_centavos' => $rowCompletedRefCents,
                                                    'net_payments_centavos' => $rowNetPaidCents,
                                                    'remaining_balance_centavos' => $rowResStatus === 'cancelled' ? 0 : $rowRemBalCents,
                                                    'overpayment_centavos' => $rowOverpayCents,
                                                    'refund_due_centavos' => $rowRefundDueCents,
                                                    'additional_deposit_centavos' => 0,
                                                    'pending_discounts' => collect($rowDiscountClaims)
                                                        ->filter(fn ($c) => strtolower((string) ($c['status'] ?? '')) === 'pending')
                                                        ->map(fn ($c) => [
                                                            'claim_id' => $c['id'],
                                                            'name' => $c['name'],
                                                            'holder' => $c['holder'],
                                                            'status' => 'pending',
                                                            'additional_savings_centavos' => ($c['amount'] ?? 0) > 0 ? $toCents($c['amount']) : null,
                                                        ])->values()->all(),
                                                    'projected_remaining_balance_centavos' => null,
                                                ];
                                            @endphp
                                            data-booking-view-btn="1"
                                            data-financials="{{ json_encode($rowFinancialsPayload) }}"
                                            data-reservation-status="{{ $rowResStatus }}"
                                            data-payment-status="{{ $rowPayStatus }}"
                                            data-cancellation-request="{{ json_encode($rowCancelReq) }}"
                                            data-group-units="{{ json_encode($rowGroupUnitsPayload) }}"
                                            data-subtotal-raw="{{ number_format($rowGroupSubtotal, 2, '.', '') }}"
                                            data-pay-downpayment="{{ number_format($rowDownAmt, 2, '.', '') }}"
                                            data-pay-downpayment-pct="{{ $rowDownPct }}"
                                            data-activity-ids="{{ json_encode($rowActIds) }}"
                                            data-activities="{{ json_encode($rowActsPayload) }}"
                                            data-guest-manifest="{{ json_encode($rowGuestManifest) }}"
                                            data-discount-claims="{{ json_encode($rowDiscountClaims) }}"
                                            data-source="{{ $booking->booking_source ?? 'online' }}"
                                            data-type="{{ $booking->booking_type }}"
                                            data-approval="{{ $booking->admin_approval_status }}" data-name="{{ $booking->guest_name }}"
                                            data-phone="{{ $booking->guest_contact }}" data-email="{{ $booking->user->email ?? 'N/A' }}"
                                            data-unit="{{ $booking->booking_type === 'special_resort' ? 'Exclusive Full-Resort Booking (All ' . $openUnitCount . ' ' . ($openUnitCount === 1 ? 'Unit' : 'Units') . ')' : ($rowIsMulti ? ($rowUnitsLabel . ' · ' . $rowVariantsLabel) : trim(($booking->accommodationUnit->unit_number ?? 'Accommodation Unit') . ($booking->accommodationUnit?->variant_label ? ' · ' . $booking->accommodationUnit->variant_label : ''))) }}"
                                            data-unit-id="{{ $booking->accommodation_unit_id ?? '' }}"
                                            data-extra-hours="{{ (int) ($booking->extra_hours ?? 0) }}"
                                            data-eff-out="{{ $booking->effective_check_out_time ?? '' }}"
                                            data-taxable="{{ number_format($rowGroupTaxable, 2) }}"
                                            data-tax="{{ number_format($rowGroupTax, 2) }}"
                                            data-tax-rate="{{ rtrim(rtrim(number_format((float) ($booking->tax_rate_applied ?? 12), 2), '0'), '.') }}"
                                            data-tax-method="{{ $booking->tax_pricing_method ?? 'inclusive' }}"
                                            data-discount="{{ number_format($rowGroupDiscount, 2) }}"
                                            data-discount-label="{{ $booking->discount_label ?? '' }}"
                                            data-discount-holder="{{ $booking->discount_holder_name ?? '' }}"
                                            data-discount-id-num="{{ $booking->discount_id_number ?? '' }}"
                                            data-discount-id-number="{{ $booking->discount_id_number ?? '' }}"
                                            data-discount-verification-status="{{ $booking->discount_verification_status ?? '' }}"
                                            data-discount-proof="{{ $booking->discount_proof_path ? (str_starts_with($booking->discount_proof_path, 'http') ? $booking->discount_proof_path : '/storage/' . ltrim($booking->discount_proof_path, '/')) : '' }}" @php
                                                $rowCov = $booking->paymentCoverageStatus();
                                                $rowTim = $booking->paymentTimingStatus();
                                            @endphp
                                            data-pay-coverage="{{ $rowCov['label'] }}" data-pay-timing="{{ $rowTim['label'] }}"
                                            data-pay-balance="{{ number_format($rowGroupBalance, 2) }}"
                                            data-pay-paid="{{ number_format($rowGroupPaid, 2, '.', '') }}"
                                            data-total-raw="{{ number_format($rowGroupTotal, 2, '.', '') }}"
                                            data-unit-price="{{ number_format((float) ($booking->isSpecialResort() ? ($exclusiveNightlyRate ?? 0) : ($booking->isHourly() ? ($booking->accommodationUnit?->hourlyRate() ?? 0) : ($booking->accommodationUnit?->price_per_night ?? 0))), 2, '.', '') }}"
                                            data-unit-hour-price="{{ number_format((float) ($booking->isSpecialResort() ? round(($exclusiveNightlyRate ?? 0) / 24, 2) : ($booking->accommodationUnit?->hourlyRate() ?? 0)), 2, '.', '') }}"
                                            data-date="{{ $booking->booking_date->format('Y-m-d') }}"
                                            data-checkin="{{ $booking->check_in_date ? $booking->check_in_date->format('Y-m-d') : '' }}"
                                            data-checkout="{{ $booking->check_out_date ? $booking->check_out_date->format('Y-m-d') : '' }}"
                                            @php
                                                $rowParty = $booking->partyBreakdown();
                                                $rowCleanNotes = \App\Models\Booking::stripPartyPrefix($booking->special_requests);
                                            @endphp
                                            data-nights="{{ $booking->nights_count ?? 1 }}" data-guests="{{ $rowGroupGuests }}"
                                            data-adults="{{ $rowGroupAdults }}" data-children="{{ $rowGroupChildren }}"
                                            data-max-adults="{{ $booking->accommodationUnit?->adultLimit() ?? ($booking->accommodationUnit?->max_occupancy ?? 200) }}"
                                            data-max-children="{{ $booking->accommodationUnit?->childLimit() ?? ($booking->accommodationUnit?->max_occupancy ?? 200) }}"
                                            data-amount="{{ number_format($rowGroupTotal, 2) }}"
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
                                            data-stage="{{ $booking->displayStage() }}" data-stage-label="{{ $booking->listStageLabel() }}"
                                            data-kind="{{ $booking->isSpecialResort() ? 'Exclusive' : ($booking->isHourly() ? 'Hourly' : 'Nightly') }}"
                                            data-stay-summary="{{ $hourIn
                        ? $hourIn->format('m/d/Y') . ' · ' . $hourIn->format('g:i A') . ' – ' . $hourOut->format('g:i A') . ' (' . (int) $booking->hours_count . ' ' . ((int) $booking->hours_count === 1 ? 'hour' : 'hours') . ')'
                        : $booking->checkInDate()->format('m/d/Y') . ' → ' . $booking->checkOutDate()->format('m/d/Y') . ' · ' . ($booking->nights_count ?: 1) . ' ' . (($booking->nights_count ?: 1) == 1 ? 'night' : 'nights') }}"
                                            data-pay-label="{{ $booking->payment ? ($paymentMethodNames[$booking->payment->gateway] ?? \Illuminate\Support\Str::headline((string) $booking->payment->gateway)) : '' }}"
                                            data-pay-status="{{ $booking->payment->status ?? '' }}"
                                            data-terms="{{ isset($termsAccepted[$booking->id]) ? $termsAccepted[$booking->id]->timezone(config('app.timezone'))->format('m/d/Y · g:i A') : '' }}"
                                            data-account-deleted="{{ $booking->user?->trashed() ? '1' : '0' }}"
                                            data-stay="{{ json_encode($stayPayload) }}" onclick="if (typeof window.viewBooking === 'function') window.viewBooking(this)">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </td>
                                </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="text-center py-12 text-slate-400">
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
                <form method="POST" action="{{ route('bookings.manual-store') }}" id="manualBookingForm"
                    enctype="multipart/form-data" data-loading data-av-who="other">
                    @csrf
                    <div class="manual-body">
                        <div class="mgn-sec-head">
                            <span>1</span>
                            <strong>Stay &amp; Units</strong>
                        </div>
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
                                {{-- Searchable quick dropdown for Rooms, Cottages & Activities --}}
                                <div class="tbr-ss-wrap mb-2" id="manualQuickUnitSearchWrap">
                                    <div class="tbr-ss-search-wrap" style="padding:0;border:0;background:transparent;">
                                        <i class="bi bi-search" style="left:11px;"></i>
                                        <input type="search" id="manualQuickUnitSearch" class="form-control-clean"
                                            style="width:100%;padding-left:32px !important;height:36px;"
                                            placeholder="Search rooms, cottages, variants, or activities..."
                                            autocomplete="off" data-no-validate="1"
                                            aria-label="Search accommodations and activities">
                                    </div>
                                    <div id="manualQuickUnitResults" class="tbr-ss-panel" hidden>
                                        <div id="manualQuickUnitList" class="tbr-ss-list"></div>
                                    </div>
                                    <div id="manualSelectedUnitChips" class="flex flex-wrap gap-1.5 mt-1.5" hidden></div>
                                </div>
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
                                            data-capacity="{{ $unit->max_occupancy }}"
                                            data-total-capacity="{{ $unit->totalCapacityWithExtras() }}"
                                            data-adults="{{ $unit->adultLimit() }}"
                                            data-children="{{ $unit->childLimit() }}"
                                            data-extra-guests="{{ $unit->extraGuestLimit() }}"
                                            data-extra-max-age="{{ $unit->extraGuestMaxAge() ?? '' }}"
                                            data-extra-fee="{{ $unit->extraGuestFee() }}"
                                            data-extra-rule="{{ $unit->extraGuestRuleLabel() ?? '' }}"
                                            data-type="{{ $unit->unit_type }}"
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
                        @php
                            $cfgOpenTime = \App\Support\BookingRules::openingTime();
                            $cfgCloseTime = \App\Support\BookingRules::closingTime();
                            $cfgCheckInTime = \App\Support\BookingRules::checkInTime();
                            $cfgCheckOutTime = \App\Support\BookingRules::checkOutTime();
                            $manilaNowClock = now('Asia/Manila')->format('H:i');
                            $latestHourStart = \Carbon\Carbon::createFromFormat('H:i', $cfgCloseTime)->subHour()->format('H:i');
                            $defaultHourlyStart = ($manilaNowClock >= $cfgOpenTime && $manilaNowClock <= $latestHourStart)
                                ? $manilaNowClock
                                : $cfgOpenTime;
                        @endphp
                        <div class="manual-row" id="manualNightTimeRow">
                            <label for="manualCheckInTime">Time</label>
                            <div>
                                <div class="manual-split">
                                    <div>
                                        <input type="time" name="check_in_time" id="manualCheckInTime"
                                            class="form-control-clean"
                                            min="{{ $cfgOpenTime }}" max="{{ $cfgCloseTime }}"
                                            value="{{ old('check_in_time', $cfgCheckInTime) }}"
                                            aria-label="Arrival / Check-in time"
                                            oninput="updateManualNightTimeHint();"
                                            onchange="updateManualNightTimeHint();">
                                        <span class="manual-hint">Check-in / arrival time ({{ \App\Support\BookingRules::display($cfgOpenTime) }} – {{ \App\Support\BookingRules::display($cfgCloseTime) }})</span>
                                    </div>
                                    <div>
                                        <input type="time" id="manualCheckOutTime"
                                            class="form-control-clean"
                                            value="{{ $cfgCheckOutTime }}"
                                            aria-label="Standard check-out time"
                                            readonly tabindex="-1"
                                            style="background:#f8fafc;color:#475569;cursor:default;">
                                        <span class="manual-hint">Standard check-out time</span>
                                    </div>
                                </div>
                                <span class="manual-hint" id="manualNightTimeHint"
                                    data-std-in="{{ $cfgCheckInTime }}"
                                    data-std-out="{{ $cfgCheckOutTime }}"
                                    data-open="{{ $cfgOpenTime }}"
                                    data-close="{{ $cfgCloseTime }}"></span>
                            </div>
                        </div>
                        <div class="manual-row" id="manualHourRow" style="display: none;">
                            <label for="manualHourStart">Time <span class="req-star">*</span></label>
                            <div>
                                <div class="manual-split">
                                    <div>
                                        <input type="time" name="hour_start" id="manualHourStart"
                                            class="form-control-clean"
                                            min="{{ $cfgOpenTime }}" max="{{ $latestHourStart }}"
                                            value="{{ old('hour_start', $defaultHourlyStart) }}"
                                            data-default-start="{{ $defaultHourlyStart }}"
                                            aria-label="Arrival / Start time"
                                            oninput="calculateManualTotal(); refreshManualAvailability(); updateManualHourHint();"
                                            onchange="calculateManualTotal(); refreshManualAvailability(); updateManualHourHint();">
                                        <span class="manual-hint">Arrival / start time ({{ \App\Support\BookingRules::display($cfgOpenTime) }} – {{ \App\Support\BookingRules::display($latestHourStart) }})</span>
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
                        <div class="mgn-sec-head" style="margin-top:8px;">
                            <span>2</span>
                            <strong>Guest Details &amp; Roster</strong>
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
                                    <div id="walkInMatchBanner" hidden
                                        style="margin-top:7px;padding:8px 11px;border-radius:9px;border:1px solid #bae6fd;background:#f0f9ff;font-size:12px;color:#0c4a6e;">
                                        <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
                                            <span><i class="bi bi-person-check-fill text-sky-600 me-1"></i>Matches registered account <strong id="walkInMatchName"></strong></span>
                                            <button type="button" id="walkInMatchLinkBtn"
                                                style="border:1px solid #0284c7;background:#0284c7;color:#fff;border-radius:7px;padding:3px 10px;font-size:11.5px;font-weight:700;cursor:pointer;">
                                                Link account
                                            </button>
                                        </div>
                                    </div>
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

                        @php
                            $manualDiscounts = \App\Models\Discount::ready()
                                ? \App\Models\Discount::activeValid()->orderBy('name')->get()
                                : collect();
                            $manualReservationPromotions = $manualDiscounts
                                ->filter(fn ($d) => $d->isReservationPromotion())
                                ->values();
                            $manualTaxCfg = app(\App\Services\Tax\TaxConfigurationService::class)->current();
                        @endphp

                        @include('bookings.partials.manual-guest-roster')

                        <div class="mgn-sec-head" style="margin-top:8px;">
                            <span>3</span>
                            <strong>Payment, Cashier &amp; Discounts</strong>
                        </div>

                        <div class="manual-row">
                            <label for="manualPaymentMethod">Payment <span class="req-star">*</span></label>
                            <select name="payment_method" id="manualPaymentMethod" class="form-select-clean" required
                                aria-label="Payment method">
                                @foreach(\App\Models\PaymentMethod::deskCatalog() as $method)
                                    @php
                                        $deskMethodLabel = in_array(strtolower((string) $method->code), ['cash', 'cash_on_arrival'], true)
                                            ? 'Cash (Front Desk)'
                                            : $method->name;
                                    @endphp
                                    <option value="{{ $method->code }}" {{ old('payment_method', 'cash') === $method->code ? 'selected' : '' }}>{{ $deskMethodLabel }}</option>
                                @endforeach
                            </select>
                        </div>

                        @include('bookings.partials.manual-cashier-fields')

                        <div class="manual-row">
                            <label for="manualDiscountSelect">Reservation Promotions (Optional)</label>
                            <div>
                                <select name="discount_id" id="manualDiscountSelect" class="form-select-clean"
                                    onchange="calculateManualTotal()">
                                    <option value="">No promotion</option>
                                    @foreach($manualReservationPromotions as $disc)
                                        @php
                                            $mPromoText = $disc->name . ' (' . $disc->formattedValue() . ')' . ($disc->code ? ' · ' . $disc->code : '');
                                        @endphp
                                        <option value="{{ $disc->id }}" data-type="{{ $disc->type }}"
                                            data-name="{{ $disc->name }}"
                                            data-base-text="{{ $mPromoText }}"
                                            data-value="{{ (float) $disc->value }}" data-min="{{ (float) $disc->min_amount }}" data-applies-to="{{ $disc->applies_to }}"
                                            data-max-cap="{{ (float) ($disc->max_discount_amount ?? 0) }}"
                                            @selected((string) old('discount_id') === (string) $disc->id)>
                                            {{ $mPromoText }}
                                        </option>
                                    @endforeach
                                </select>
                                @if($manualReservationPromotions->isEmpty())
                                    <span class="manual-hint" id="manualDiscountHint">
                                        No active reservation promotions yet.
                                        @if(auth()->user()->isAdmin())
                                            <a href="{{ route('maintenance.section', ['section' => 'vat', 'tab' => 'discounts']) }}" class="text-sky-600 font-semibold no-underline">Manage promotions in VAT / Tax &amp; Discounts</a>
                                        @endif
                                    </span>
                                @else
                                    <span class="manual-hint" id="manualDiscountHint">Select an eligible reservation-wide promotion.</span>
                                @endif
                            </div>
                        </div>
                        <div class="manual-row manual-row-top">
                            <label for="manualNotes">Notes</label>
                            <textarea name="special_requests" id="manualNotes" rows="2" class="form-control-clean"
                                placeholder="Special requests (optional)">{{ old('special_requests') }}</textarea>
                        </div>
                    </div>
                    <div class="manual-sticky-foot">
                        <div class="manual-total" style="margin:0;border-radius:0;border-left:0;border-right:0;flex-direction:column;align-items:stretch;gap:4px;">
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
                            <div id="calcCashierLine" class="text-[11.5px]"
                                style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:6px;padding-top:4px;border-top:1px dashed #cbd5e1;"></div>
                        </div>
                        <div class="manual-foot">
                            <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn-ocean">Create booking</button>
                        </div>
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
                                id="detailStage"></span> <span class="tbr-pay-pill" id="detailPayStatus" hidden></span></h5>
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

        (function setupWalkInAccountMatcher() {
            const phoneEl = document.getElementById('guestPhone');
            const emailEl = document.getElementById('guestEmail');
            const banner = document.getElementById('walkInMatchBanner');
            const nameEl = document.getElementById('walkInMatchName');
            const linkBtn = document.getElementById('walkInMatchLinkBtn');
            if (!banner || !nameEl || !linkBtn) return;

            let matchedGuest = null;
            const normPhone = (s) => String(s || '').replace(/\D+/g, '').replace(/^63/, '0');

            const checkMatch = () => {
                const isWalkIn = document.querySelector('#manualBookingForm input[name="guest_type"]:checked')?.value !== 'registered';
                if (!isWalkIn) { banner.hidden = true; matchedGuest = null; return; }
                const pVal = normPhone(phoneEl?.value || '');
                const eVal = String(emailEl?.value || '').trim().toLowerCase();
                matchedGuest = registeredGuests.find((g) => {
                    if (pVal.length >= 10 && normPhone(g.phone) === pVal) return true;
                    if (eVal.length >= 5 && String(g.email || '').trim().toLowerCase() === eVal) return true;
                    return false;
                }) || null;
                if (matchedGuest) {
                    nameEl.textContent = matchedGuest.name + (matchedGuest.email ? ' (' + matchedGuest.email + ')' : '');
                    banner.hidden = false;
                } else {
                    banner.hidden = true;
                }
            };

            phoneEl?.addEventListener('input', checkMatch);
            emailEl?.addEventListener('input', checkMatch);
            linkBtn.addEventListener('click', () => {
                if (!matchedGuest) return;
                const regRadio = document.querySelector('#manualBookingForm input[name="guest_type"][value="registered"]');
                const regId = document.getElementById('registeredUserId');
                const regSearch = document.getElementById('registeredUserSearch');
                if (regRadio) regRadio.checked = true;
                if (regId) regId.value = String(matchedGuest.id);
                if (regSearch) {
                    regSearch.value = matchedGuest.name + (matchedGuest.email ? ' · ' + matchedGuest.email : '');
                    regSearch.setCustomValidity('');
                }
                banner.hidden = true;
                if (typeof toggleGuestTypeFields === 'function') toggleGuestTypeFields();
                regSearch?.dispatchEvent(new Event('input', { bubbles: true }));
            });
        })();

        function escapeGuestText(value) {
            return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        }

        function setupGuestLookup(searchId, hiddenId, resultsId) {
            const search = document.getElementById(searchId);
            const hidden = document.getElementById(hiddenId);
            const results = document.getElementById(resultsId);
            if (!search || !hidden || !results) return;

            let selectedLabel = search.value || '';

            const syncValidity = () => search.setCustomValidity(hidden.value ? '' : 'Choose a registered guest from the list.');

            const render = () => {
                const raw = search.value.trim();
                const term = raw.toLowerCase();
                const isShowingSelected = Boolean(hidden.value && raw === selectedLabel);
                const queryTerm = isShowingSelected ? '' : term;
                const digits = queryTerm.replace(/\D/g, '');
                const matches = (queryTerm
                    ? registeredGuests.filter(g =>
                        g.name.toLowerCase().includes(queryTerm) ||
                        (g.email || '').toLowerCase().includes(queryTerm) ||
                        (digits && (g.phone || '').replace(/\D/g, '').includes(digits))
                    )
                    : registeredGuests
                ).slice(0, 12);

                if (!matches.length) {
                    results.innerHTML = `<div class="guest-lookup-empty">No registered guest matches "${escapeGuestText(raw)}".</div>`;
                    results.hidden = false;
                    return;
                }
                results.innerHTML = matches.map(g => {
                    const isPicked = String(g.id) === String(hidden.value);
                    return `
                    <button type="button" class="guest-lookup-item${isPicked ? ' is-selected' : ''}" data-id="${g.id}" style="${isPicked ? 'background:#e0f2fe;' : ''}">
                        <strong>${escapeGuestText(g.name)}${isPicked ? ' <i class="bi bi-check2 text-sky-700"></i>' : ''}</strong>
                        <span>${escapeGuestText(g.email)}${g.phone ? ' · ' + escapeGuestText(g.phone) : ''}</span>
                    </button>`;
                }).join('');
                results.hidden = false;
            };

            search.addEventListener('input', () => {
                if (!search.value.trim()) {
                    hidden.value = '';
                    selectedLabel = '';
                } else if (search.value.trim() !== selectedLabel) {
                    // Preserve selected ID while typing a search term only if unchanged;
                    // clear if user erased or altered away from the chosen customer.
                    hidden.value = '';
                }
                syncValidity();
                render();
            });
            search.addEventListener('focus', render);
            search.addEventListener('blur', () => setTimeout(() => {
                results.hidden = true;
                if (hidden.value && selectedLabel && !search.value.trim()) {
                    search.value = selectedLabel;
                }
            }, 160));
            results.addEventListener('mousedown', e => e.preventDefault());
            results.addEventListener('click', e => {
                const item = e.target.closest('.guest-lookup-item');
                if (!item) return;
                const guest = registeredGuests.find(g => String(g.id) === item.dataset.id);
                if (!guest) return;
                hidden.value = guest.id;
                selectedLabel = guest.name + (guest.email ? ' · ' + guest.email : '');
                search.value = selectedLabel;
                results.hidden = true;
                syncValidity();
                search.dispatchEvent(new Event('change', { bubbles: true }));
            });
            syncValidity();
        }

        function setupManualQuickUnitSearch() {
            const wrap = document.getElementById('manualQuickUnitSearchWrap');
            const input = document.getElementById('manualQuickUnitSearch');
            const panel = document.getElementById('manualQuickUnitResults');
            const list = document.getElementById('manualQuickUnitList');
            const chipsWrap = document.getElementById('manualSelectedUnitChips');
            if (!wrap || !input || !panel || !list) return;

            const renderChips = () => {
                if (!chipsWrap) return;
                const checked = Array.from(manualPickNodes('.unit-pick input[type="checkbox"]:checked'));
                if (!checked.length) {
                    chipsWrap.hidden = true;
                    chipsWrap.innerHTML = '';
                    return;
                }
                chipsWrap.innerHTML = checked.map((cb) => {
                    const pick = cb.closest('.unit-pick');
                    const name = pick?.dataset.name || 'Item';
                    const kind = pick?.dataset.type || '';
                    const isAct = kind === 'activity';
                    return `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold" style="background:${isAct ? '#fef3c7;color:#92400e' : '#e0f2fe;color:#0369a1'};">
                        <span>${escapeGuestText(name)}</span>
                        <button type="button" data-uncheck-val="${escapeGuestText(cb.value)}" data-uncheck-act="${isAct ? '1' : '0'}" style="border:0;background:transparent;color:inherit;font-weight:800;cursor:pointer;padding:0 2px;" aria-label="Remove ${escapeGuestText(name)}">&times;</button>
                    </span>`;
                }).join('');
                chipsWrap.hidden = false;
            };

            const renderResults = () => {
                const q = input.value.trim().toLowerCase();
                const picks = Array.from(manualPickNodes('.unit-pick'));
                const matches = picks.filter((pick) => {
                    const txt = [
                        pick.dataset.name || '',
                        pick.dataset.variant || '',
                        pick.dataset.type || '',
                        pick.textContent || '',
                    ].join(' ').toLowerCase();
                    return !q || txt.includes(q);
                });

                if (!matches.length) {
                    list.innerHTML = `<div class="tbr-ss-empty">No rooms, cottages, or activities match "${escapeGuestText(input.value.trim())}".</div>`;
                    panel.hidden = false;
                    return;
                }

                list.innerHTML = matches.slice(0, 30).map((pick, idx) => {
                    const cb = pick.querySelector('input[type="checkbox"]');
                    if (!cb) return '';
                    const isChecked = cb.checked;
                    const isDisabled = cb.disabled;
                    const kind = pick.dataset.type || 'room';
                    const kindBadge = kind === 'activity' ? 'Activity' : (kind === 'cottage' ? 'Cottage' : 'Room');
                    const statusText = pick.querySelector('.unit-pick-status')?.textContent?.trim() || (isDisabled ? 'Unavailable' : '');
                    const meta = pick.querySelector('.unit-pick-meta')?.textContent?.trim() || '';
                    return `<button type="button" class="tbr-ss-option${isChecked ? ' is-selected' : ''}" data-pick-val="${escapeGuestText(cb.value)}" data-pick-act="${kind === 'activity' ? '1' : '0'}" ${isDisabled ? 'disabled' : ''}>
                        <span style="min-width:0;flex:1;">
                            <strong style="display:block;font-size:12.5px;">${escapeGuestText(pick.dataset.name || '')} <span style="font-size:10.5px;font-weight:700;color:#64748b;">· ${kindBadge}</span></strong>
                            <small style="display:block;font-size:11px;color:#64748b;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${escapeGuestText(meta)}</small>
                        </span>
                        ${isDisabled
                            ? `<span style="font-size:10.5px;font-weight:700;padding:1px 7px;border-radius:999px;background:#ffe4e6;color:#be123c;flex-shrink:0;">${escapeGuestText(statusText || 'Unavailable')}</span>`
                            : (isChecked ? '<i class="bi bi-check-square-fill text-sky-600"></i>' : '<i class="bi bi-square text-slate-300"></i>')}
                    </button>`;
                }).join('');
                panel.hidden = false;
            };

            input.addEventListener('focus', () => {
                refreshManualAvailability();
                renderResults();
            });
            input.addEventListener('input', renderResults);
            input.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') {
                    e.stopPropagation();
                    panel.hidden = true;
                }
            });
            list.addEventListener('mousedown', (e) => e.preventDefault());
            list.addEventListener('click', (e) => {
                const btn = e.target.closest('.tbr-ss-option');
                if (!btn || btn.disabled) return;
                const val = btn.dataset.pickVal;
                const isAct = btn.dataset.pickAct === '1';
                const selector = isAct ? '.js-activity-addon' : 'input[name="accommodation_unit_ids[]"]';
                const cb = Array.from(manualPickNodes(selector)).find((el) => String(el.value) === String(val));
                if (!cb || cb.disabled) return;
                cb.checked = !cb.checked;
                cb.dispatchEvent(new Event('change', { bubbles: true }));
                renderResults();
                renderChips();
            });
            chipsWrap?.addEventListener('click', (e) => {
                const btn = e.target.closest('[data-uncheck-val]');
                if (!btn) return;
                const val = btn.getAttribute('data-uncheck-val');
                const isAct = btn.getAttribute('data-uncheck-act') === '1';
                const selector = isAct ? '.js-activity-addon' : 'input[name="accommodation_unit_ids[]"]';
                const cb = Array.from(manualPickNodes(selector)).find((el) => String(el.value) === String(val));
                if (cb) {
                    cb.checked = false;
                    cb.dispatchEvent(new Event('change', { bubbles: true }));
                }
                renderChips();
                if (!panel.hidden) renderResults();
            });
            document.addEventListener('click', (e) => {
                if (!wrap.contains(e.target)) panel.hidden = true;
            });
            document.getElementById('manualBookingForm')?.addEventListener('change', (e) => {
                if (e.target && e.target.matches('input[name="accommodation_unit_ids[]"], .js-activity-addon')) {
                    renderChips();
                    if (!panel.hidden) renderResults();
                }
            });

            window.refreshManualQuickUnitChips = renderChips;
            window.refreshManualQuickUnitResults = () => { if (!panel.hidden) renderResults(); renderChips(); };
            renderChips();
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
                const stdInClock = hint.dataset.stdIn || '14:00';
                const stdOutClock = hint.dataset.stdOut || '12:00';
                const val = inEl.value || stdInClock;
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

                const stdIn = toMins(stdInClock);
                const stdOut = toMins(stdOutClock);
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

                if (val === stdInClock) {
                    outEl.value = stdOutClock;
                    let outDateLabel = '';
                    if (coutStr) {
                        const outDt = new Date(coutStr + 'T00:00:00');
                        outDateLabel = `${String(outDt.getMonth() + 1).padStart(2, '0')}/${String(outDt.getDate()).padStart(2, '0')}/${outDt.getFullYear()} · `;
                    }
                    hint.textContent = `Standard check-in: ${fmt12(toMins(val))} · Standard check-out: ${outDateLabel}${fmt12(toMins(stdOutClock))}.`;
                    return;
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
                    start.value = start.dataset.defaultStart || manualNowHHMM();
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
                    hint.textContent = `${removed.join(', ')} ${removed.length > 1 ? 'are' : 'is'} unavailable for your selected dates and ${removed.length > 1 ? 'were' : 'was'} unselected.`;
                    hint.classList.add('is-error');
                }
                if (typeof window.refreshManualQuickUnitResults === 'function') {
                    window.refreshManualQuickUnitResults();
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
                const baseCapacity = picks.reduce((sum, pick) => sum + (parseInt(pick.dataset.capacity, 10) || 0), 0);
                const capacity = picks.reduce((sum, pick) => sum + (parseInt(pick.dataset.totalCapacity, 10) || parseInt(pick.dataset.capacity, 10) || 0), 0);
                const adultCap = picks.reduce((sum, pick) => {
                    const baseA = parseInt(pick.dataset.adults, 10) || parseInt(pick.dataset.capacity, 10) || 0;
                    const ex = parseInt(pick.dataset.extraGuests, 10) || 0;
                    const hasAgeCap = String(pick.dataset.extraMaxAge ?? '').trim() !== '';
                    return sum + baseA + (hasAgeCap ? 0 : ex);
                }, 0);
                const childCap = picks.reduce((sum, pick) => {
                    const baseC = parseInt(pick.dataset.children, 10) || 0;
                    const ex = parseInt(pick.dataset.extraGuests, 10) || 0;
                    const hasAgeCap = String(pick.dataset.extraMaxAge ?? '').trim() !== '';
                    return sum + baseC + (hasAgeCap ? ex : 0);
                }, 0);
                const extraRules = picks.map((p) => (p.dataset.extraRule || '').trim()).filter(Boolean);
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
                    if (extraRules.length > 0) {
                        parts.push(extraRules.join(', '));
                    } else if (childCap > 0) {
                        parts.push(`${childCap} child${childCap === 1 ? '' : 'ren'}`);
                    } else {
                        parts.push(`${capacity} guests total`);
                    }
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
                let extraGuestFeeTotal = 0;
                if (picks.length > 0 && guestCount > baseCapacity) {
                    const stayMult = hourly ? 1 : nights;
                    const splitA = picks.map(() => 1);
                    const splitC = picks.map(() => 0);
                    let remA = Math.max(0, adults - picks.length);
                    picks.forEach((p, idx) => {
                        const hasAgeCap = String(p.dataset.extraMaxAge ?? '').trim() !== '';
                        const ex = parseInt(p.dataset.extraGuests, 10) || 0;
                        const aCap = (parseInt(p.dataset.adults, 10) || parseInt(p.dataset.capacity, 10) || 1) + (hasAgeCap ? 0 : ex);
                        const add = Math.min(remA, Math.max(0, aCap - 1));
                        splitA[idx] += add;
                        remA -= add;
                    });
                    let remC = children;
                    picks.forEach((p, idx) => {
                        const totCap = parseInt(p.dataset.totalCapacity, 10) || parseInt(p.dataset.capacity, 10) || 1;
                        const add = Math.min(remC, Math.max(0, totCap - splitA[idx]));
                        splitC[idx] += add;
                        remC -= add;
                    });
                    picks.forEach((p, idx) => {
                        const fee = parseFloat(p.dataset.extraFee) || 0;
                        const exAllow = parseInt(p.dataset.extraGuests, 10) || 0;
                        if (fee > 0 && exAllow > 0) {
                            const bCap = Math.max(parseInt(p.dataset.capacity, 10) || 1, (parseInt(p.dataset.adults, 10) || 1) + (parseInt(p.dataset.children, 10) || 0));
                            const exUsed = Math.min(exAllow, Math.max(0, (splitA[idx] + splitC[idx]) - bCap));
                            extraGuestFeeTotal += exUsed * fee * stayMult;
                        }
                    });
                    extraGuestFeeTotal = Math.round(extraGuestFeeTotal * 100) / 100;
                }
                const grossSubtotal = Math.round((stayTotal + extraGuestFeeTotal + activityTotal) * 100) / 100;
                const roomSubtotal = Math.round(picks.filter((p) => p.dataset.type === 'room').reduce((s, p) => s + (parseFloat(hourly ? p.dataset.hourPrice : p.dataset.price) || 0), 0) * units * 100) / 100;
                const cottageSubtotal = Math.round(picks.filter((p) => p.dataset.type === 'cottage').reduce((s, p) => s + (parseFloat(hourly ? p.dataset.hourPrice : p.dataset.price) || 0), 0) * units * 100) / 100;
                const cottageOnly = !hourly && picks.length > 0 && picks.every((pick) => pick.dataset.type === 'cottage');
                let discountAmt = 0;
                let rosterDiscountSummary = '';
                const rosterRes = typeof window.computeManualRosterDiscount === 'function'
                    ? window.computeManualRosterDiscount({ grossSubtotal, roomSubtotal, cottageSubtotal, activityTotal, guestCount, cottageOnly })
                    : { hasClaims: false, amount: 0, summary: '' };
                const discSel = document.getElementById('manualDiscountSelect');
                const discHint = document.getElementById('manualDiscountHint');
                const guestClaimsList = typeof window.getManualGuestDiscountClaims === 'function' ? window.getManualGuestDiscountClaims() : [];
                const hasManualRoom = picks.some((p) => p.dataset.type === 'room');
                const hasManualCottage = picks.some((p) => p.dataset.type === 'cottage');
                const unavailableManualReasons = [];
                let clearedManualReason = '';

                if (discSel) {
                    const prevManualVal = discSel.value;
                    Array.from(discSel.options).forEach((opt) => {
                        if (!opt.value) return;
                        const promoName = opt.dataset.name || opt.textContent.trim();
                        const baseText = opt.dataset.baseText || opt.textContent.trim();
                        const appliesTo = (opt.dataset.appliesTo || 'all').toLowerCase();
                        const minAmt = parseFloat(opt.dataset.min || '0') || 0;
                        const qualSub = appliesTo === 'room' ? roomSubtotal : (appliesTo === 'cottage' ? cottageSubtotal : (appliesTo === 'activity' ? activityTotal : grossSubtotal));

                        let reason = '';
                        if (picks.length > 0 && appliesTo === 'room' && !hasManualRoom) {
                            reason = 'Applies to room bookings only.';
                        } else if (picks.length > 0 && appliesTo === 'cottage' && !hasManualCottage) {
                            reason = 'Applies to cottage bookings only.';
                        } else if (appliesTo === 'activity' && activityTotal <= 0) {
                            reason = 'Add a paid activity to use this promotion.';
                        } else if (minAmt > 0 && grossSubtotal > 0 && qualSub < minAmt) {
                            reason = `Requires a minimum booking amount of ₱${minAmt.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}.`;
                        } else if (guestClaimsList.length > 0) {
                            const conflict = guestClaimsList.find((gc) => {
                                const ga = (gc.applies_to || 'all').toLowerCase();
                                return appliesTo === 'all' || ga === 'all' || appliesTo === ga;
                            });
                            if (conflict) {
                                reason = 'Cannot be combined with guest classification discounts on the same qualifying charge.';
                            }
                        }

                        opt.disabled = Boolean(reason);
                        opt.textContent = reason ? `${baseText} — Unavailable` : baseText;
                        if (reason) {
                            unavailableManualReasons.push(`${promoName}: ${reason}`);
                            if (prevManualVal && String(opt.value) === String(prevManualVal)) {
                                discSel.value = '';
                                clearedManualReason = `${promoName}: ${reason}`;
                            }
                        }
                    });
                }

                const discOpt = discSel?.selectedOptions?.[0];
                if (rosterRes.hasClaims) {
                    discountAmt = rosterRes.amount;
                    rosterDiscountSummary = rosterRes.summary;
                }
                if (discOpt && discOpt.value && !discOpt.disabled && !rosterRes.hasClaims) {
                    const minAmt = parseFloat(discOpt.dataset.min || '0') || 0;
                    const val = parseFloat(discOpt.dataset.value || '0') || 0;
                    const maxCap = parseFloat(discOpt.dataset.maxCap || '0') || 0;
                    const appliesTo = (discOpt.dataset.appliesTo || 'all').toLowerCase();
                    let eligibleSub = grossSubtotal;
                    if (appliesTo === 'room') {
                        eligibleSub = Math.round(roomSubtotal * 100) / 100;
                    } else if (appliesTo === 'cottage') {
                        eligibleSub = Math.round(cottageSubtotal * 100) / 100;
                    } else if (appliesTo === 'activity') {
                        eligibleSub = Math.round(activityTotal * 100) / 100;
                    }
                    if (eligibleSub > 0 && eligibleSub >= minAmt) {
                        discountAmt = discOpt.dataset.type === 'fixed'
                            ? Math.min(eligibleSub, val)
                            : Math.round(eligibleSub * (Math.min(100, val) / 100) * 100) / 100;
                        if (maxCap > 0) {
                            discountAmt = Math.min(discountAmt, maxCap);
                        }
                        if (discHint) {
                            discHint.textContent = `−₱${discountAmt.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} promotion applied.`;
                            discHint.classList.remove('is-warn');
                        }
                    }
                } else if (discHint && discSel && discSel.options.length > 1) {
                    if (clearedManualReason) {
                        discHint.textContent = `Promotion cleared — ${clearedManualReason}`;
                        discHint.classList.add('is-warn');
                    } else if (unavailableManualReasons.length > 0) {
                        discHint.textContent = unavailableManualReasons.join(' ');
                        discHint.classList.remove('is-warn');
                    } else {
                        discHint.textContent = 'Select an eligible reservation-wide promotion.';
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
                const period = hourly ? '/hour' : (cottageOnly ? '/day' : '/night');
                const stayLabel = hourly ? `hour${units > 1 ? 's' : ''}` : (cottageOnly ? `day${nights > 1 ? 's' : ''}` : `night${nights > 1 ? 's' : ''}`);
                document.getElementById('calcRate').textContent = `₱${price.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}${period}`;
                document.getElementById('calcNights').textContent = hourly
                    ? `${units} ${stayLabel}`
                    : `${nights} ${stayLabel}`;
                const note = document.getElementById('calcActivityNote');
                if (note) {
                    const extraBits = [];
                    if (extraGuestFeeTotal > 0) {
                        extraBits.push(`extra guests ₱${extraGuestFeeTotal.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`);
                    }
                    if (activityTotal > 0) {
                        extraBits.push(`activities ₱${activityTotal.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`);
                    }
                    note.textContent = extraBits.length ? (' · ' + extraBits.join(' · ')) : '';
                }
                const discInfo = document.getElementById('calcDiscountInfo');
                if (discInfo) {
                    if (rosterRes.pendingBackend) {
                        discInfo.textContent = 'Individual discount claims: calculated on save';
                    } else if (discountAmt > 0) {
                        discInfo.textContent = `Discount: -₱${discountAmt.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
                    } else {
                        discInfo.textContent = '';
                    }
                }
                const vatInfo = document.getElementById('calcVatInfo');
                if (vatInfo) {
                    vatInfo.textContent = MANUAL_TAX.active && MANUAL_TAX.rate > 0 && total > 0
                        ? `VATable Sales: ₱${taxable.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} · VAT (${MANUAL_TAX.rate}%): ₱${vat.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}${MANUAL_TAX.exclusive ? '' : ' (included)'}`
                        : '';
                }
                document.getElementById('calcTotal').textContent = `₱${total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
                if (typeof window.syncManualCashierSummary === 'function') {
                    window.syncManualCashierSummary(total);
                }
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
                setupManualQuickUnitSearch();
                if (window.AdminRev && typeof window.AdminRev.enhanceSearchableSelect === 'function') {
                    window.AdminRev.enhanceSearchableSelect(document.getElementById('manualDiscountSelect'), {
                        placeholder: 'Search reservation promotions...',
                        emptyText: 'No reservation promotions match.',
                    });
                    window.AdminRev.enhanceSearchableSelect(document.getElementById('manualPaymentMethod'), {
                        placeholder: 'Search payment method...',
                        emptyText: 'No payment methods match.',
                    });
                    window.AdminRev.enhanceSearchableSelect(document.getElementById('exclusivePaymentMethod'), {
                        placeholder: 'Search payment method...',
                        emptyText: 'No payment methods match.',
                    });
                    window.AdminRev.enhanceSearchableSelect(document.getElementById('exclusiveOccasion'), {
                        placeholder: 'Search occasion...',
                        emptyText: 'No matching occasions.',
                    });
                }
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
                if (typeof window.resetManualGuestRoster === 'function') window.resetManualGuestRoster();
                const fullPlanRadio = form.querySelector('input[name="manual_payment_plan"][value="full"]');
                if (fullPlanRadio) fullPlanRadio.checked = true;
                ['manualAmountPaid', 'manualCashTendered', 'manualPayRef', 'manualCardLast4', 'manualPayProof'].forEach((id) => {
                    const el = document.getElementById(id);
                    if (el) el.value = '';
                });
                calculateManualTotal();
                if (typeof window.refreshManualQuickUnitChips === 'function') window.refreshManualQuickUnitChips();
                const quickSearch = document.getElementById('manualQuickUnitSearch');
                if (quickSearch) quickSearch.value = '';
                if (typeof window.syncManualCashierUI === 'function') window.syncManualCashierUI();
                if (typeof markRequiredStars === 'function') markRequiredStars(form);
            }

    </script>

    @include('bookings.partials.detail-modal-script')
@endpush
