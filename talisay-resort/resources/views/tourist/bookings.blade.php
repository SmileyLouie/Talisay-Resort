@extends('layouts.public')

@section('title', 'My bookings – ' . $resortInfo['name'])

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <style>
        .lp-stay-banner .lp-banner-box p {
            margin-bottom: 8px;
        }

        .lp-stay-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: center;
            margin: 0 0 22px;
        }

        .lp-stay-page .rounded-3xl {
            border-radius: 26px;
        }

        /* Keep Tailwind `hidden` winning over `flex` / Bootstrap `.btn` (otherwise overlays & Back stay visible). */
        .lp-stay-page .hidden,
        #newBookingModal.hidden,
        #specialBookingModal.hidden,
        #modifyBookingModal.hidden,
        #uploadProofModal.hidden,
        #cancelBookingModal.hidden,
        #housekeepingRequestModal.hidden,
        #modifyBookingModal .hidden {
            display: none !important;
        }

        #newBookingModal,
        #specialBookingModal,
        #modifyBookingModal,
        #uploadProofModal,
        #cancelBookingModal,
        #housekeepingRequestModal {
            z-index: 1100;
        }

        /* Keep booking card actions consistent with Modify / Cancel */
        .lp-stay-page .stay-action-btn {
            background: #f0f9ff;
            color: #075985;
            border: 1px solid #bae6fd;
            border-radius: 0.75rem;
            font-size: 0.75rem;
            font-weight: 700;
            padding: 0.375rem 0.75rem;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            transition: background-color .15s ease, border-color .15s ease, color .15s ease;
        }

        .lp-stay-page .stay-action-btn:hover {
            background: #e0f2fe;
            color: #0c4a6e;
        }

        .lp-stay-page .stay-action-btn i {
            color: #0284c7;
        }

        .lp-stay-page .stay-action-btn.is-muted {
            background: #f1f5f9;
            color: #64748b;
            border-color: #e2e8f0;
        }

        .lp-stay-page .stay-action-btn.is-muted:hover {
            background: #fef2f2;
            color: #dc2626;
            border-color: #fecaca;
        }

        .lp-stay-page .stay-action-btn.is-muted:hover i {
            color: #dc2626;
        }

        .lp-stay-page .stay-action-btn.is-housekeeping {
            background: #ecfdf5;
            color: #065f46;
            border-color: #a7f3d0;
        }

        .lp-stay-page .stay-action-btn.is-housekeeping:hover {
            background: #d1fae5;
            color: #064e3b;
            border-color: #6ee7b7;
        }

        .lp-stay-page .stay-action-btn.is-housekeeping i {
            color: #059669;
        }

        .lp-stay-page .stay-request-panel {
            margin-top: 0.5rem;
            border-radius: 0.75rem;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            padding: 0.625rem 0.75rem;
        }

        .lp-stay-page .stay-request-panel>.stay-request-label {
            display: block;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: .06em;
            text-transform: uppercase;
            color: #0369a1;
            margin-bottom: 0.35rem;
        }

        .lp-stay-page .stay-hold-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            font-size: 0.75rem;
            font-weight: 700;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            border: 1px solid #fde68a;
            background: #fffbeb;
            color: #92400e;
        }
    </style>
@endpush

@section('content')

    <section class="lp-banner lp-banner-short lp-stay-banner" style="background-image:url('/images/hero-landing.jpg')">
        <div class="lp-banner-box">
            <div class="lp-eyebrow">Your stays</div>
            <h1>My bookings</h1>
            <p>Track a reservation, send a GCash receipt, change the room, or extend a stay. These are the same bookings the
                resort desk sees.</p>
        </div>
    </section>

    <section class="lp-account-wrap lp-stay-page">
        <div class="lp-section">

            @if(session('success'))
                <div class="lp-note lp-note-ok"><i class="bi bi-check-circle-fill"></i> {{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="lp-note lp-note-bad"><i class="bi bi-exclamation-triangle-fill"></i> {{ session('error') }}</div>
            @endif

            <div class="lp-stay-actions">
                <a class="lp-btn lp-btn-sand" href="{{ route('public.booking') }}"><i class="bi bi-plus-circle-fill"></i>
                    New reservation</a>
                <a class="lp-btn lp-btn-outline" href="{{ route('public.booking', ['exclusive' => 1]) }}"><i
                        class="bi bi-stars"></i> Full-resort booking</a>
            </div>

            <div class="space-y-6" data-live-region="my-bookings">

                {{-- Bookings List --}}
                @if($bookings->isEmpty())
                    <div class="bg-white rounded-3xl p-12 text-center border border-slate-200 shadow-sm">
                        <div
                            class="w-16 h-16 bg-sky-50 text-ocean-600 rounded-full flex items-center justify-center mx-auto mb-4 text-2xl font-bold">
                            <i class="bi bi-calendar2-x"></i>
                        </div>
                        <h3 class="text-lg font-bold text-slate-800 mb-1">No Reservations Found</h3>
                        <p class="text-xs text-slate-500 max-w-sm mx-auto mb-6">You haven't made any resort reservations yet.
                            Reserve your favorite room or cottage today!</p>
                        <a class="lp-btn lp-btn-sand" href="{{ route('public.booking') }}"><i
                                class="bi bi-plus-circle-fill"></i> Book a room or cottage</a>
                    </div>
                @else

                    @php
                        // Collapse multi-unit group bookings (same group_reference_no or paid_with lead payment)
                        // into ONE card with ONE shared booking reference.
                        $byPaymentId = $bookings->filter(fn ($b) => $b->payment)->keyBy(fn ($b) => $b->payment->id);
                        $groupedCards = [];
                        $groupedIndex = [];
                        foreach ($bookings as $bItem) {
                            $leadPayId = (int) ($bItem->payment?->metadata['paid_with'] ?? 0);
                            $gKey = null;
                            if ($leadPayId > 0 && $byPaymentId->has($leadPayId)) {
                                $gKey = 'pay:' . $leadPayId;
                            } elseif ($bItem->payment && ! empty($bItem->payment->metadata['group_payment_ids'])) {
                                $gKey = 'pay:' . $bItem->payment->id;
                            } elseif (! empty($bItem->group_reference_no)) {
                                $gKey = 'ref:' . $bItem->group_reference_no;
                            } else {
                                $gKey = 'single:' . $bItem->id;
                            }

                            if (! isset($groupedIndex[$gKey])) {
                                $groupedIndex[$gKey] = count($groupedCards);
                                $groupedCards[] = ['lead' => $bItem, 'items' => collect([$bItem])];
                            } else {
                                $idx = $groupedIndex[$gKey];
                                $groupedCards[$idx]['items']->push($bItem);
                                // Prefer the lead payer booking as the card's primary record
                                if ($bItem->payment && empty($bItem->payment->metadata['paid_with'])) {
                                    $groupedCards[$idx]['lead'] = $bItem;
                                }
                            }
                        }
                    @endphp
                    <div class="space-y-4">
                        @foreach($groupedCards as $cardGroup)
                            @php
                                $booking = $cardGroup['lead'];
                                $groupItems = $cardGroup['items'];
                                $isMultiUnitGroup = $groupItems->count() > 1;
                                $combinedTotal = (float) $groupItems->sum('total_amount');
                                $combinedGuests = (int) $groupItems->sum('guests_count');
                            @endphp
                            <div
                                class="bg-white rounded-3xl p-6 shadow-sm border border-slate-200 hover:border-sky-300 transition flex flex-col md:flex-row md:items-center justify-between gap-6">

                                <div class="space-y-2 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span
                                            class="text-xs font-mono font-extrabold text-ocean-900 bg-ocean-50 px-2.5 py-1 rounded-md border border-ocean-200">
                                            {{ $booking->displayReference() }}
                                        </span>
                                        @if($isMultiUnitGroup)
                                            <span
                                                class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-sky-100 text-sky-800 border border-sky-200 inline-flex items-center gap-1">
                                                <i class="bi bi-grid-fill"></i> {{ $groupItems->count() }} Units
                                            </span>
                                        @endif

                                        {{-- Admin Approval Badge for Special Bookings --}}
                                        @if($booking->booking_type === 'special_resort')
                                            @if($booking->admin_approval_status === 'pending')
                                                <span
                                                    class="text-xs font-bold px-3 py-1 rounded-full bg-amber-100 text-amber-800 border border-amber-200 inline-flex items-center">
                                                    <i class="bi bi-clock-history me-1"></i> Pending Admin Review
                                                </span>
                                            @elseif($booking->admin_approval_status === 'approved')
                                                <span
                                                    class="text-xs font-bold px-3 py-1 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-200 inline-flex items-center">
                                                    <i class="bi bi-check-circle me-1"></i> Admin Approved
                                                </span>
                                            @elseif($booking->admin_approval_status === 'rejected')
                                                <span
                                                    class="text-xs font-bold px-3 py-1 rounded-full bg-red-100 text-red-800 border border-red-200 inline-flex items-center">
                                                    <i class="bi bi-x-circle me-1"></i> Declined by Management
                                                </span>
                                            @endif
                                        @endif

                                        {{-- Lifecycle Status Badge --}}
                                        @php
                                            $badgeClasses = [
                                                'pending' => 'bg-amber-100 text-amber-800 border-amber-200',
                                                'paid' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                                'checked_in' => 'bg-sky-100 text-sky-800 border-sky-200',
                                                'checked_out' => 'bg-purple-100 text-purple-800 border-purple-200',
                                                'completed' => 'bg-slate-100 text-slate-700 border-slate-200',
                                                'cancelled' => 'bg-red-100 text-red-800 border-red-200',
                                                'expired' => 'bg-slate-100 text-slate-600 border-slate-300',
                                            ];
                                        @endphp
                                        <span
                                            class="text-xs font-bold px-3 py-1 rounded-full border uppercase tracking-wider {{ $badgeClasses[$booking->status] ?? 'bg-slate-100 text-slate-800' }}">
                                            {{ str_replace('_', ' ', $booking->status) }}
                                        </span>
                                        @if($booking->status === 'pending' && $booking->hold_expires_at && $booking->hold_expires_at->isFuture() && $booking->payment && !$booking->payment->is_cash_on_arrival)
                                            @php
                                                $holdSecs = max(0, now()->diffInSeconds($booking->hold_expires_at, false));
                                                if ($booking->hold_expires_at->isPast()) {
                                                    $holdSecs = 0;
                                                }
                                            @endphp
                                            <span class="stay-hold-pill" data-hold-countdown
                                                data-expires-at="{{ $booking->hold_expires_at->toIso8601String() }}">
                                                <i class="bi bi-hourglass-split"></i>
                                                Complete payment within <span
                                                    data-hold-label>{{ sprintf('%d:%02d', intdiv($holdSecs, 60), $holdSecs % 60) }}</span>
                                            </span>
                                        @endif

                                        {{-- Payment Channel Pill --}}
                                        @php
                                            $payCov = $booking->paymentCoverageStatus();
                                            $payTim = $booking->paymentTimingStatus();
                                            $covClass = $payCov['key'] === 'fully_paid'
                                                ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                                : ($payCov['key'] === 'downpayment' ? 'bg-sky-50 text-sky-800 border-sky-200' : 'bg-amber-50 text-amber-800 border-amber-200');
                                            $timClass = $payTim['key'] === 'pay_now'
                                                ? 'bg-indigo-50 text-indigo-800 border-indigo-200'
                                                : 'bg-orange-50 text-orange-800 border-orange-200';
                                        @endphp
                                        <span
                                            class="text-[11px] font-bold px-2.5 py-0.5 rounded-full border {{ $covClass }} inline-flex items-center gap-1">
                                            <i
                                                class="bi {{ $payCov['key'] === 'fully_paid' ? 'bi-patch-check-fill' : 'bi-pie-chart-fill' }}"></i>
                                            {{ $payCov['label'] }}
                                        </span>
                                        <span
                                            class="text-[11px] font-bold px-2.5 py-0.5 rounded-full border {{ $timClass }} inline-flex items-center gap-1">
                                            <i
                                                class="bi {{ $payTim['key'] === 'pay_now' ? 'bi-lightning-charge-fill' : 'bi-clock-history' }}"></i>
                                            {{ $payTim['label'] }}
                                        </span>
                                        @if($booking->payment)
                                            <span
                                                class="text-[11px] font-semibold px-2.5 py-0.5 rounded-md bg-slate-100 text-slate-600 border border-slate-200 flex items-center gap-1">
                                                <i class="bi bi-credit-card-2-front text-ocean-600"></i>
                                                {{ strtoupper($booking->payment->payment_channel ?? $booking->payment->gateway) }}
                                            </span>
                                        @endif
                                    </div>

                                    <div>
                                        <h3 class="text-lg font-extrabold text-slate-900 mb-0">
                                            @if($isMultiUnitGroup)
                                                {{ $groupItems->map(fn ($gi) => $gi->accommodationUnit?->unit_number ?? 'Unit')->implode(', ') }}
                                                <span class="text-xs font-semibold text-slate-500 font-normal">({{ $groupItems->map(fn ($gi) => $gi->accommodationUnit?->variant_label ?? '—')->implode(', ') }})</span>
                                            @else
                                                {{ $booking->booking_type === 'special_resort' ? 'Exclusive Full-Resort Private Reservation' : ($booking->accommodationUnit->unit_number ?? 'Room / Cottage Reservation') }}
                                            @endif
                                            @if($booking->activities->isNotEmpty())
                                                <span class="block text-xs font-semibold text-slate-500 mt-1">Add-ons:
                                                    {{ $booking->activities->map(fn($a) => $a->title . ((float) $a->price > 0 ? ' (₱' . number_format((float) $a->price * max(1, (int) $a->quantity), 2) . ')' : ''))->join(', ') }}</span>
                                            @endif
                                            @if(!$isMultiUnitGroup && $booking->accommodationUnit && $booking->booking_type !== 'special_resort')
                                                <span
                                                    class="text-xs font-semibold text-slate-500 font-normal">({{ $booking->accommodationUnit->variant_label }}
                                                    {{ $booking->accommodationUnit->type_label }})</span>
                                            @endif
                                        </h3>

                                        @if($booking->modified_at)
                                            <p class="text-[11px] text-amber-700 font-semibold mb-0 flex items-center gap-1 mt-0.5">
                                                <i class="bi bi-arrow-repeat"></i> Modified on
                                                {{ $booking->modified_at->format('m/d/Y') }}
                                                @if($booking->modification_notes)
                                                    — "{{ $booking->modification_notes }}"
                                                @endif
                                            </p>
                                        @endif

                                        @if($booking->scheduleRequests->isNotEmpty())
                                            <div class="stay-request-panel space-y-1.5">
                                                <span class="stay-request-label">Early / late schedule</span>
                                                @foreach($booking->scheduleRequests->sortByDesc('id') as $sched)
                                                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
                                                        <span>
                                                            {{ $sched->typeLabel() }}
                                                            · {{ $sched->original_at?->format('g:i A') }} →
                                                            {{ $sched->requested_at?->format('g:i A') }}
                                                            · {{ number_format((float) $sched->additional_hours, 1) }} hr
                                                            · ₱{{ number_format((float) $sched->amount_due, 2) }}
                                                            <span class="font-semibold text-ocean-800">({{ $sched->statusLabel() }})</span>
                                                        </span>
                                                        @if($sched->isOpen())
                                                            <form method="POST" action="{{ route('tourist.schedule-requests.cancel', $sched) }}"
                                                                onsubmit="return confirm('Cancel this schedule request?')">
                                                                @csrf
                                                                <button type="submit" class="stay-action-btn is-muted"><i
                                                                        class="bi bi-x-circle"></i>Cancel</button>
                                                            </form>
                                                        @elseif($sched->payment && $sched->payment->status === 'pending' && \App\Models\PaymentMethod::isGateway($sched->payment->gateway))
                                                            <a href="{{ route('tourist.payments.pay-online', $sched->payment) }}"
                                                                class="stay-action-btn no-underline"><i class="bi bi-shield-lock-fill"></i>Pay
                                                                charge</a>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif

                                        @if($booking->housekeepingRequests->isNotEmpty())
                                            <div class="stay-request-panel space-y-1.5">
                                                <span class="stay-request-label">Housekeeping requests</span>
                                                @foreach($booking->housekeepingRequests->sortByDesc('id')->take(5) as $hkReq)
                                                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
                                                        <span>
                                                            {{ $hkReq->serviceLabel() }}
                                                            · {{ ucfirst($hkReq->priority) }}
                                                            <span
                                                                class="font-semibold text-ocean-800">({{ str_replace('_', ' ', $hkReq->status) }})</span>
                                                            <span class="text-slate-400">· {{ $hkReq->created_at?->diffForHumans() }}</span>
                                                        </span>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif

                                        @if($booking->extensions->isNotEmpty())
                                            <div class="stay-request-panel space-y-1.5">
                                                <span class="stay-request-label">Extension requests</span>
                                                @foreach($booking->extensions->sortByDesc('id') as $ext)
                                                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
                                                        <span>
                                                            {{ $ext->extension_start?->format('m/d/Y') }} →
                                                            {{ $ext->extension_end?->format('m/d/Y') }}
                                                            · {{ $ext->additional_nights }}
                                                            night{{ $ext->additional_nights === 1 ? '' : 's' }}
                                                            · ₱{{ number_format((float) $ext->amount_due, 2) }}
                                                            @if($ext->isTransfer())
                                                                · transfer to {{ $ext->requestedUnit?->unit_number }}
                                                            @endif
                                                            <span class="font-semibold text-ocean-800">({{ $ext->statusLabel() }})</span>
                                                            @if($ext->isOpen() && $ext->hold_expires_at && $ext->hold_expires_at->isFuture())
                                                                @php
                                                                    $extSecs = max(0, now()->diffInSeconds($ext->hold_expires_at, false));
                                                                    if ($ext->hold_expires_at->isPast()) {
                                                                        $extSecs = 0;
                                                                    }
                                                                @endphp
                                                                <span class="stay-hold-pill ms-1" data-hold-countdown
                                                                    data-expires-at="{{ $ext->hold_expires_at->toIso8601String() }}">
                                                                    Hold <span
                                                                        data-hold-label>{{ sprintf('%d:%02d', intdiv($extSecs, 60), $extSecs % 60) }}</span>
                                                                </span>
                                                            @endif
                                                        </span>
                                                        @if($ext->isOpen())
                                                            <form method="POST" action="{{ route('tourist.extensions.cancel', $ext) }}"
                                                                onsubmit="return confirm('Cancel this extension request?')">
                                                                @csrf
                                                                <button type="submit" class="stay-action-btn is-muted"><i
                                                                        class="bi bi-x-circle"></i>Cancel</button>
                                                            </form>
                                                        @elseif($ext->payment && $ext->payment->status === 'pending' && \App\Models\PaymentMethod::isGateway($ext->payment->gateway))
                                                            <a href="{{ route('tourist.payments.pay-online', $ext->payment) }}"
                                                                class="stay-action-btn no-underline"><i class="bi bi-shield-lock-fill"></i>Pay
                                                                extension</a>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>

                                    <div class="flex flex-wrap gap-4 text-xs text-slate-500 pt-1">
                                        @if($booking->isHourly())
                                            <span><i
                                                    class="bi bi-clock me-1 text-ocean-600"></i>{{ $booking->check_in_date?->format('m/d/Y') }}
                                                · {{ $booking->time_slot }}</span>
                                        @elseif($booking->check_in_date && $booking->check_out_date)
                                            <span><i
                                                    class="bi bi-calendar-range me-1 text-ocean-600"></i>{{ $booking->check_in_date->format('m/d/Y') }}
                                                to {{ $booking->check_out_date->format('m/d/Y') }} ({{ $booking->nights_count }}
                                                Nights)</span>
                                        @else
                                            <span><i
                                                    class="bi bi-calendar-event me-1 text-ocean-600"></i>{{ \Carbon\Carbon::parse($booking->booking_date)->format('m/d/Y') }}</span>
                                        @endif
                                        <span><i class="bi bi-people me-1 text-ocean-600"></i>{{ $combinedGuests }}
                                            Guests</span>
                                        @unless($booking->isHourly())
                                            <span><i class="bi bi-clock me-1 text-ocean-600"></i>{{ $booking->time_slot }}</span>
                                        @endunless
                                    </div>

                                    @if($booking->special_requests)
                                        <p class="text-xs text-slate-500 bg-slate-50 p-2.5 rounded-xl border border-slate-100 mb-0">
                                            <strong>Special Requests:</strong> {{ $booking->special_requests }}
                                        </p>
                                    @endif
                                </div>

                                <div
                                    class="text-left md:text-right space-y-2 border-t md:border-t-0 pt-4 md:pt-0 border-slate-100 flex flex-col md:items-end justify-between">
                                    <div>
                                        <span class="text-xs text-slate-400 block font-semibold">Total Cost</span>
                                        <span
                                            class="text-2xl font-extrabold text-ocean-900 block">₱{{ number_format($combinedTotal, 2) }}</span>
                                        @php $payMethod = $booking->payment ? \App\Models\PaymentMethod::lookup($booking->payment->gateway) : null; @endphp
                                        @if($booking->status === 'pending' && $payMethod && \App\Models\PaymentMethod::needsProof($booking->payment->gateway) && $payMethod->receivingNumber() !== '')
                                            <div
                                                class="mt-2 rounded-xl border border-sky-200 bg-sky-50 px-3 py-2 text-left md:text-right">
                                                <span class="text-[11px] font-bold uppercase tracking-wider text-sky-700 block">Send
                                                    {{ $payMethod->name }} to</span>
                                                <span
                                                    class="text-xs font-bold text-slate-800 block">{{ $payMethod->receivingName() !== '' ? $payMethod->receivingName() : 'Talisay Beach Resort' }}</span>
                                                <span
                                                    class="text-sm font-black text-ocean-800 block">{{ $payMethod->receivingNumber() }}</span>
                                            </div>
                                        @endif
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2">
                                        @php
                                            $canChangeUnit = in_array($booking->status, ['pending', 'paid', 'checked_in'], true) && $booking->booking_type !== 'special_resort';
                                            $canExtendStay = ($extensionService ?? null) && $extensionService->isEligible($booking);
                                            $canAddRoom = $canChangeUnit;
                                            $canRescheduleBase = $canChangeUnit && ($booking->stay_type ?? 'night') !== 'hour' && $booking->status !== 'checked_in';
                                            $rescheduleEval = $canRescheduleBase
                                                ? app(\App\Services\CancellationPolicyService::class)->evaluateReschedule($booking)
                                                : ['allowed' => false, 'min_days' => 3, 'days_before' => 0, 'reason' => null];
                                            $maxReschedules = \App\Support\ResortPolicy::maxReschedulesPerBooking();
                                            $rescheduleLimitHit = $maxReschedules > 0 && (int) ($booking->reschedule_count ?? 0) >= $maxReschedules;
                                            $canRescheduleNow = $canRescheduleBase && ($rescheduleEval['allowed'] ?? false) && ! $rescheduleLimitHit;
                                            $rescheduleBlockedReason = $rescheduleLimitHit
                                                ? "Maximum allowed reschedules ({$maxReschedules}) reached."
                                                : ($rescheduleEval['reason'] ?? null);
                                        @endphp
                                        @if($canChangeUnit || $canExtendStay || $canAddRoom)
                                                            <button type="button" onclick="openModifyModal({{ Js::from([
                                                'id' => $booking->id,
                                                'ref' => $booking->displayReference(),
                                                'unit_id' => $booking->accommodation_unit_id,
                                                'unit_name' => $booking->accommodationUnit->unit_number ?? '',
                                                'unit_type' => $booking->accommodationUnit->unit_type ?? 'room',
                                                'guests' => $combinedGuests,
                                                'nights' => $booking->nights_count ?? 1,
                                                'amount' => (float) $booking->total_amount,
                                                'group_units_label' => $isMultiUnitGroup ? $groupItems->map(fn ($gi) => $gi->accommodationUnit?->unit_number ?? 'Unit')->implode(', ') : ($booking->accommodationUnit->unit_number ?? ''),
                                                'group_total' => $combinedTotal,
                                                'group_units' => $groupItems->map(fn ($gi) => [
                                                    'booking_id' => $gi->id,
                                                    'unit_id' => $gi->accommodation_unit_id,
                                                    'unit_name' => $gi->accommodationUnit?->unit_number ?? 'Unit',
                                                    'variant' => $gi->accommodationUnit?->variant_label ?? '',
                                                    'unit_type' => $gi->accommodationUnit?->unit_type ?? 'room',
                                                    'price_per_night' => (float) ($gi->accommodationUnit?->price_per_night ?? 0),
                                                    'amount' => (float) $gi->total_amount,
                                                    'guests' => (int) $gi->guests_count,
                                                ])->values()->all(),
                                                'activity_ids' => $booking->activities->pluck('resort_activity_id')->filter()->values(),
                                                'can_change' => $canChangeUnit,
                                                'can_extend' => $canExtendStay,
                                                'can_reschedule' => $canRescheduleNow,
                                                'reschedule_eligible_base' => $canRescheduleBase,
                                                'reschedule_blocked_reason' => $rescheduleBlockedReason,
                                                'reschedule_min_days' => (int) ($rescheduleEval['min_days'] ?? 3),
                                                'can_add_room' => $canAddRoom,
                                                'price_per_night' => (float) ($booking->accommodationUnit->price_per_night ?? 0),
                                                'stay_type' => $booking->stay_type ?? 'night',
                                                'hour_start' => $booking->hour_start,
                                                'hours_count' => $booking->hours_count,
                                                'check_in' => optional($booking->checkInDate())->toDateString(),
                                                'check_out' => optional($booking->checkOutDate())->toDateString(),
                                            ]) }})" class="stay-action-btn">
                                                                <i class="bi bi-pencil-square"></i>Modify Booking
                                                            </button>
                                        @endif

                                        @php
                                            $canRequestHk = $booking->accommodation_unit_id && (
                                                in_array($booking->status, [\App\Models\Booking::STATUS_CHECKED_IN, 'check_in'], true)
                                                || ($booking->listStage() === 'check_in')
                                                || (in_array($booking->status, [\App\Models\Booking::STATUS_PAID, \App\Models\Booking::STATUS_CHECKED_IN], true)
                                                    && optional($booking->checkInDate())->lte(now()->endOfDay())
                                                    && !$booking->stayHasEnded())
                                            );
                                        @endphp
                                        @if($canRequestHk)
                                                            <button type="button" onclick="openHousekeepingModal({{ Js::from([
                                                'id' => $booking->id,
                                                'ref' => $booking->reference_no,
                                                'unit' => $booking->accommodationUnit->unit_number ?? 'your room',
                                            ]) }})" class="stay-action-btn is-housekeeping">
                                                                <i class="bi bi-broom"></i>Request housekeeping
                                                            </button>
                                        @endif

                                        {{-- Online payment proof --}}
                                        @if($booking->payment && \App\Models\PaymentMethod::isGateway($booking->payment->gateway))
                                            @if($booking->status === 'pending' && $booking->payment->status === 'pending' && app(\App\Services\XenditService::class)->moneyReceived($booking->payment))
                                                <a href="{{ route('tourist.payments.send', $booking->payment) }}"
                                                    class="bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold px-3 py-1.5 rounded-xl shadow-sm transition flex items-center gap-1 no-underline">
                                                    <i class="bi bi-receipt"></i>Confirm payment · send reference &amp; receipt
                                                </a>
                                            @elseif($booking->status === 'pending' && $booking->payment->status === 'pending')
                                                <a href="{{ route('tourist.payments.pay-online', $booking->payment) }}"
                                                    class="bg-ocean-600 hover:bg-ocean-700 text-white text-xs font-bold px-3 py-1.5 rounded-xl shadow-sm transition flex items-center gap-1 no-underline">
                                                    <i class="bi bi-shield-lock-fill"></i>Pay now ·
                                                    ₱{{ number_format((float) $booking->payment->amount, 2) }}
                                                </a>
                                            @elseif($booking->payment->status === 'success')
                                                <span
                                                    class="inline-flex items-center text-xs font-semibold text-emerald-800 bg-emerald-50 px-2.5 py-1 rounded-lg border border-emerald-200">
                                                    <i class="bi bi-patch-check-fill me-1"></i>Paid
                                                    online{{ ($booking->payment->metadata['xendit']['channel'] ?? '') !== '' ? ' · ' . str_replace('_', ' ', $booking->payment->metadata['xendit']['channel']) : '' }}
                                                </span>
                                            @endif
                                        @elseif($booking->status === 'pending' && $booking->payment && \App\Models\PaymentMethod::needsProof($booking->payment->gateway))
                                            @php
                                                $guestReference = $booking->payment->transaction_id;
                                                $hasGuestReference = $guestReference && !preg_match('/^(TXN|CASH|MNL)-/', $guestReference);
                                                $hasProof = $booking->payment->proof_path || $hasGuestReference;
                                                $proofSentBack = $booking->payment->status === 'failed' && ($booking->payment->metadata['proof_status'] ?? '') === 'rejected';
                                            @endphp
                                            @if($proofSentBack)
                                                <a href="{{ route('tourist.payments.send', $booking->payment) }}"
                                                    class="bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold px-3 py-1.5 rounded-xl shadow-sm transition flex items-center gap-1 no-underline">
                                                    <i class="bi bi-exclamation-triangle-fill"></i>Payment not accepted · Send again
                                                </a>
                                            @elseif(!$hasProof && $booking->payment->gateway === 'gcash')
                                                <a href="{{ route('tourist.payments.send', $booking->payment) }}"
                                                    style="background:#007dfe;"
                                                    class="hover:opacity-95 text-white text-xs font-bold px-3 py-1.5 rounded-xl shadow-sm transition flex items-center gap-1 no-underline">
                                                    <i class="bi bi-qr-code-scan"></i>Pay with GCash QR ·
                                                    ₱{{ number_format((float) $booking->payment->chargeAmount(), 2) }}
                                                </a>
                                            @elseif(!$hasProof)
                                                <a href="{{ route('tourist.payments.send', $booking->payment) }}"
                                                    class="bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold px-3 py-1.5 rounded-xl shadow-sm transition flex items-center gap-1 no-underline">
                                                    <i class="bi bi-upload"></i>Send payment proof
                                                </a>
                                            @else
                                                <span
                                                    class="inline-flex items-center text-xs font-semibold text-emerald-800 bg-emerald-50 px-2.5 py-1 rounded-lg border border-emerald-200">
                                                    <i class="bi bi-hourglass-split me-1"></i>Waiting for admin approval
                                                </span>
                                            @endif
                                        @elseif($booking->payment && $booking->payment->is_cash_on_arrival)
                                            <span
                                                class="inline-flex items-center text-xs font-semibold text-amber-700 bg-amber-50 px-2.5 py-1 rounded-lg border border-amber-200">
                                                <i class="bi bi-cash-coin me-1"></i>
                                                @if($booking->payment->amountCollected() > 0)
                                                    Paid ₱{{ number_format($booking->payment->amountCollected(), 2) }}
                                                @else
                                                    Payment will be collected upon arrival at the resort.
                                                @endif
                                            </span>
                                        @elseif($booking->payment && $booking->payment->status === 'pending')
                                            <a href="{{ route('tourist.payments.checkout', $booking->payment) }}"
                                                class="bg-ocean-600 hover:bg-ocean-700 text-white text-xs font-bold px-3 py-1.5 rounded-xl shadow-sm transition flex items-center gap-1 no-underline">
                                                <i class="bi bi-wallet2"></i>Pay now ·
                                                ₱{{ number_format((float) $booking->payment->amount, 2) }}
                                            </a>
                                        @endif

                                        @if($booking->payment)
                                            <a href="{{ route('tourist.bookings.receipt', $booking) }}"
                                                class="stay-action-btn no-underline">
                                                <i class="bi bi-receipt"></i>Receipt
                                            </a>
                                        @endif

                                        @if(in_array($booking->status, ['checked_out', 'completed'], true))
                                            @if(!$booking->review)
                                                <a href="{{ route('tourist.reviews') }}" class="stay-action-btn no-underline">
                                                    <i class="bi bi-star-fill text-amber-500"></i>Write a review
                                                </a>
                                            @else
                                                <span
                                                    class="inline-flex items-center text-xs font-semibold text-amber-800 bg-amber-50 px-2.5 py-1 rounded-lg border border-amber-200">
                                                    <i class="bi bi-star-fill text-amber-500 me-1"></i>Reviewed
                                                    ({{ $booking->review->rating }}/5)
                                                </span>
                                            @endif
                                        @endif

                                        {{-- Cancel Stay Option --}}
                                        @if(in_array($booking->status, ['pending', 'paid']))
                                            @php
                                                $cancelGate = \App\Support\ResortPolicy::canGuestCancelBooking($booking);
                                                $cancelPreview = app(\App\Services\BookingService::class)->previewCancellation($booking);
                                            @endphp
                                            @if($cancelGate['allowed'])
                                                <button type="button"
                                                    onclick="openCancelModal({{ $booking->id }}, {{ Js::from($booking->displayReference()) }}, {{ Js::from($cancelPreview['message']) }}, {{ (float) ($cancelPreview['refund'] ?? 0) }}, {{ (float) ($cancelPreview['paid'] ?? 0) }})"
                                                    class="stay-action-btn is-muted">
                                                    <i class="bi bi-x-circle" aria-hidden="true"></i>Cancel
                                                </button>
                                            @else
                                                <span
                                                    class="inline-flex items-center gap-1 text-[11px] font-semibold text-slate-500 bg-slate-100 border border-slate-200 px-2.5 py-1 rounded-lg"
                                                    title="{{ $cancelGate['reason'] }}">
                                                    <i class="bi bi-lock-fill text-slate-400"></i>Cannot cancel (date arrived)
                                                </span>
                                            @endif
                                        @endif
                                    </div>
                                </div>
                                @php
                                    $guestRefundReq = \App\Models\RefundRequest::ready()
                                        ? $booking->latestRefundRequest()->first()
                                        : null;
                                @endphp
                                @if($guestRefundReq)
                                    @php
                                        $rfBadge = match ($guestRefundReq->status) {
                                            'approved' => 'bg-sky-100 text-sky-800 border-sky-200',
                                            'refunded' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                            'rejected' => 'bg-rose-100 text-rose-800 border-rose-200',
                                            default    => 'bg-amber-100 text-amber-800 border-amber-200',
                                        };
                                    @endphp
                                    <div class="mt-3 pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-xs">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-bold text-slate-700"><i class="bi bi-arrow-counterclockwise text-sky-600 me-1"></i>Refund Tracker:</span>
                                            <span class="px-2.5 py-0.5 rounded-full font-bold border {{ $rfBadge }}">
                                                {{ $guestRefundReq->statusLabel() }}
                                            </span>
                                            <span class="font-extrabold text-slate-900">₱{{ number_format((float) $guestRefundReq->refund_amount, 2) }}</span>
                                            <span class="text-slate-500">via {{ $guestRefundReq->methodLabel() }}</span>
                                            @if($guestRefundReq->payout_reference)
                                                <span class="font-mono text-emerald-700">Ref: {{ $guestRefundReq->payout_reference }}</span>
                                            @endif
                                        </div>
                                        <div class="flex items-center gap-2">
                                            @if($guestRefundReq->proofUrl())
                                                <a href="{{ $guestRefundReq->proofUrl() }}" target="_blank" rel="noopener" class="font-bold text-sky-600 hover:underline">
                                                    <i class="bi bi-receipt me-1"></i>View Refund Receipt
                                                </a>
                                            @elseif($guestRefundReq->status === 'rejected' && $guestRefundReq->admin_notes)
                                                <span class="text-rose-600">Reason: {{ $guestRefundReq->admin_notes }}</span>
                                            @elseif(in_array($guestRefundReq->status, ['pending', 'approved'], true))
                                                <span class="text-slate-500">SLA: {{ \App\Support\ResortPolicy::refundProcessingDays() }}</span>
                                            @endif
                                        </div>
                                    </div>
                                @endif
                            </div>

                        @endforeach
                    </div>

                    {{-- Pagination --}}
                    <div class="pt-4">
                        {{ $bookings->links() }}
                    </div>

                @endif
            </div>
        </div>
    </section>

    {{-- ── 1. New Booking Modal (with Multi-Channel Payment) ────────────────── --}}
    <style>
        #newBookingModal,
        #specialBookingModal,
        #modifyBookingModal,
        #uploadProofModal,
        #cancelBookingModal,
        #housekeepingRequestModal {
            z-index: 1100;
        }

        #newBookingModal .reservation-sheet,
        #specialBookingModal .reservation-sheet {
            max-height: calc(100vh - 1.5rem);
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        #newBookingModal .reservation-form,
        #specialBookingModal .reservation-form {
            min-height: 0;
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
        }

        #newBookingModal .reservation-scroll,
        #specialBookingModal .reservation-scroll {
            min-height: 0;
            flex: 1 1 auto;
            overflow-y: auto;
        }

        #newBookingModal .reservation-actions,
        #specialBookingModal .reservation-actions {
            flex-shrink: 0;
        }

        #newBookingModal .pay-choices {
            display: grid;
            grid-template-columns: 1fr;
            gap: 0.5rem;
        }

        @media (min-width: 640px) {
            #newBookingModal .pay-choices {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        /* Modify Booking: keep sheet in viewport; body scrolls */
        #modifyBookingModal {
            overflow-y: auto;
            overscroll-behavior: contain;
            -webkit-overflow-scrolling: touch;
            align-items: flex-start;
            padding-top: 1rem;
            padding-bottom: 1rem;
        }

        @media (min-height: 720px) {
            #modifyBookingModal {
                align-items: center;
            }
        }

        #modifyBookingModal .modify-sheet {
            max-height: calc(100vh - 2rem);
            height: auto;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            margin: auto;
        }

        #modifyBookingModal .modify-form {
            min-height: 0;
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        #modifyBookingModal .modify-scroll {
            min-height: 0;
            flex: 1 1 auto;
            overflow-y: auto;
            overscroll-behavior: contain;
            -webkit-overflow-scrolling: touch;
        }

        #modifyBookingModal .modify-actions {
            flex-shrink: 0;
        }

        #modifySubmitBtn.is-pay-locked {
            opacity: 0.45 !important;
            filter: blur(0.65px);
            cursor: not-allowed !important;
            pointer-events: none;
            box-shadow: none !important;
        }

        #modifyBookingModal .modify-pick-row {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.55rem;
            align-items: start;
        }

        @media (max-width: 560px) {

            #modifyBookingModal .modify-pick-row,
            #modifyBookingModal #modifyAddPickRow {
                grid-template-columns: 1fr !important;
            }

            #modifyBookingModal .modify-stay-grid {
                grid-template-columns: 1fr !important;
            }

            #modifyPayStep .modify-stay-grid {
                grid-template-columns: 1fr !important;
            }
        }

        #modifyPayStep .modify-pay-option {
            cursor: pointer;
            width: 100%;
        }

        #modifyPayStep #modifyPayOnlineMenu .modify-dd-item {
            flex-direction: row;
            align-items: center;
            gap: 0.55rem;
            border-radius: 0.75rem;
            margin: 0 0.25rem;
            width: calc(100% - 0.5rem);
        }

        #modifyPayStep #modifyPayOnlineMenu .modify-dd-item.is-on {
            background: #f0f9ff;
        }

        #modifyPayStep .pay-panel {
            margin: 0;
            padding: 0.95rem 1rem;
            border: 1.5px solid #e2e8f0;
            border-radius: 0.95rem;
            background: #fff;
        }

        #modifyPayStep .pay-panel-card {
            border-color: #bae6fd;
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
        }

        #modifyPayStep .pay-panel-card>div:first-child {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            margin-bottom: 0.45rem;
        }

        #modifyPayStep .pay-panel-card>div:first-child span {
            width: 1.85rem;
            height: 1.85rem;
            border-radius: 0.55rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #0284c7;
            color: #fff;
        }

        #modifyPayStep .pay-panel-card strong {
            font-size: 0.85rem;
            font-weight: 800;
            color: #0f172a;
        }

        #modifyPayStep .pay-panel-card p,
        #modifyPayStep .pay-panel-gcash p,
        #modifyPayStep .pay-panel-qr p,
        #modifyPayStep .pay-panel-proof p {
            margin: 0 0 0.45rem;
            font-size: 0.75rem;
            color: #475569;
            line-height: 1.4;
        }

        #modifyPayStep .pay-panel label {
            display: block;
            margin: 0.55rem 0 0.3rem;
            font-size: 0.72rem;
            font-weight: 800;
            color: #0c4a6e;
        }

        #modifyPayStep .pay-panel input[type="text"],
        #modifyPayStep .pay-panel input[type="file"] {
            width: 100%;
            border: 1.5px solid #cbd5e1;
            border-radius: 0.75rem;
            padding: 0.55rem 0.7rem;
            font-size: 0.85rem;
            background: #fff;
        }

        #modifyPayStep .pay-card-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.55rem;
        }

        #modifyPayStep .pay-panel-gcash,
        #modifyPayStep .pay-panel-qr {
            border-color: #bae6fd;
            background: #f0f9ff;
        }

        #modifyPayStep .lp-pay-account-name {
            margin: 0 0 0.1rem;
            font-size: 0.85rem;
            font-weight: 800;
            color: #0f172a;
        }

        #modifyPayStep .lp-pay-account-number {
            margin: 0 0 0.45rem;
            font-size: 1.15rem;
            font-weight: 900;
            color: #0c4a6e;
        }

        #modifyPayStep .lp-pay-panel-kicker {
            margin: 0 0 0.2rem;
            font-size: 0.62rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #64748b;
        }

        #modifyPayStep .lp-pay-panel-title {
            margin: 0 0 0.45rem;
            font-size: 0.85rem;
            font-weight: 800;
            color: #0f172a;
        }

        #modifyPayStep .lp-pay-steps {
            margin: 0.35rem 0 0;
            padding-left: 1.1rem;
            font-size: 0.72rem;
            color: #475569;
        }

        #modifyPayStep .pay-qr-row {
            display: grid;
            grid-template-columns: 168px 1fr;
            gap: 0.85rem;
            align-items: center;
        }

        #modifyPayStep .js-gcash-qr {
            width: 168px;
            height: 168px;
            border-radius: 0.75rem;
            background: #fff;
        }

        #modifyPayStep .lp-pay-qr-amount {
            margin: 0 0 0.45rem;
            font-size: 1.2rem;
            font-weight: 900;
            color: #0c4a6e;
        }

        #modifyPayStep .lp-pay-proof-fields {
            display: grid;
            gap: 0.55rem;
        }

        @media (max-width: 560px) {
            #modifyPayStep .pay-qr-row {
                grid-template-columns: 1fr;
                justify-items: center;
            }

            #modifyPayStep .pay-qr-meta {
                width: 100%;
            }
        }

        #modifyBookingModal .modify-dd {
            position: relative;
            min-width: 0;
        }

        #modifyBookingModal .modify-dd-btn {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.35rem;
            min-height: 2.75rem;
            padding: 0.65rem 0.75rem;
            border: 1.5px solid #e2e8f0;
            border-radius: 0.9rem;
            background: #fff;
            font-size: 0.78rem;
            font-weight: 700;
            color: #334155;
            line-height: 1.2;
            text-align: left;
            transition: border-color .15s ease, background .15s ease, box-shadow .15s ease;
        }

        #modifyBookingModal .modify-dd-btn:hover {
            border-color: #7dd3fc;
            box-shadow: 0 0 0 3px rgba(14, 165, 233, .08);
        }

        #modifyBookingModal .modify-dd-btn.is-active {
            border-color: #0284c7;
            background: #f0f9ff;
            color: #0c4a6e;
            box-shadow: 0 0 0 3px rgba(2, 132, 199, .12);
        }

        #modifyBookingModal .modify-dd-btn>span {
            display: flex;
            align-items: center;
            gap: 0.4rem;
            min-width: 0;
        }

        #modifyBookingModal .modify-dd-btn>span i {
            color: #0284c7;
            font-size: 0.95rem;
        }

        #modifyBookingModal .modify-dd-btn .modify-dd-label {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        #modifyBookingModal .modify-dd-menu {
            display: none;
            position: absolute;
            top: calc(100% + 0.35rem);
            left: 0;
            right: 0;
            z-index: 40;
            max-height: 13rem;
            overflow-y: auto;
            border: 1px solid #e2e8f0;
            border-radius: 0.9rem;
            background: #fff;
            box-shadow: 0 14px 32px rgba(15, 23, 42, 0.16);
            padding: 0.3rem 0;
        }

        #modifyBookingModal .modify-dd-menu.is-open {
            display: block;
        }

        #modifyBookingModal .modify-dd-menu.modify-dd-menu-wide {
            left: auto;
            right: 0;
            width: min(18rem, 78vw);
            min-width: 100%;
        }

        #modifyBookingModal .modify-dd-item {
            width: 100%;
            display: flex;
            flex-direction: column;
            gap: 0.1rem;
            padding: 0.6rem 0.85rem;
            border: 0;
            background: transparent;
            text-align: left;
            font-size: 0.75rem;
            color: #0f172a;
        }

        #modifyBookingModal .modify-dd-item:hover,
        #modifyBookingModal .modify-dd-check:hover {
            background: #f0f9ff;
        }

        #modifyBookingModal .modify-dd-item.is-unavailable,
        #modifyBookingModal .modify-dd-check.is-unavailable,
        #modifyBookingModal .modify-add-unit.is-unavailable {
            opacity: 0.42;
            filter: blur(0.35px) grayscale(0.35);
            pointer-events: none;
            cursor: not-allowed;
            background: #f8fafc;
        }

        #modifyBookingModal .modify-dd-item.is-unavailable:hover,
        #modifyBookingModal .modify-dd-check.is-unavailable:hover {
            background: #f8fafc;
        }

        #modifyBookingModal .modify-footer {
            flex-shrink: 0;
            background: #fff;
            box-shadow: 0 -8px 24px rgba(15, 23, 42, 0.04);
        }

        #modifyBookingModal .modify-price-box {
            margin-left: 0;
            margin-right: 0;
        }

        #modifyBookingModal .modify-dd-item strong {
            font-size: 0.8rem;
        }

        #modifyBookingModal .modify-dd-item small,
        #modifyBookingModal .modify-dd-check small {
            color: #64748b;
            font-size: 0.68rem;
        }

        #modifyBookingModal .modify-add-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.5rem;
        }

        @media (max-width: 520px) {
            #modifyBookingModal .modify-add-grid {
                grid-template-columns: 1fr;
            }
        }

        #modifyBookingModal .modify-add-unit {
            display: flex;
            flex-direction: column;
            gap: 0.15rem;
            margin: 0;
            padding: 0.7rem 0.75rem;
            border: 1.5px solid #e2e8f0;
            border-radius: 0.85rem;
            background: #fff;
            cursor: pointer;
            text-align: left;
            transition: border-color .15s ease, background .15s ease, box-shadow .15s ease;
        }

        #modifyBookingModal .modify-add-unit:hover {
            border-color: #7dd3fc;
        }

        #modifyBookingModal .modify-add-unit.is-on {
            border-color: #0284c7;
            background: #f0f9ff;
            box-shadow: 0 0 0 3px rgba(2, 132, 199, .1);
        }

        #modifyBookingModal .modify-add-unit input {
            position: absolute;
            opacity: 0;
            pointer-events: none;
        }

        #modifyBookingModal .modify-add-unit strong {
            font-size: 0.78rem;
            font-weight: 800;
            color: #0f172a;
        }

        #modifyBookingModal .modify-add-unit small {
            font-size: 0.65rem;
            color: #64748b;
        }

        #modifyBookingModal .modify-add-unit .mod-badge {
            display: inline-flex;
            align-self: flex-start;
            margin-top: 0.2rem;
            font-size: 0.58rem;
            font-weight: 800;
            letter-spacing: .04em;
            text-transform: uppercase;
            color: #9f1239;
            background: #ffe4e6;
            border-radius: 999px;
            padding: 0.12rem 0.45rem;
        }

        #modifyBookingModal .modify-dd-check {
            display: flex;
            align-items: flex-start;
            gap: 0.5rem;
            padding: 0.6rem 0.85rem;
            margin: 0;
            cursor: pointer;
            font-size: 0.75rem;
        }

        #modifyBookingModal .modify-dd-check input {
            margin-top: 0.15rem;
            flex-shrink: 0;
        }

        #modifyBookingModal .modify-hint {
            margin: 0.45rem 0 0;
            font-size: 0.7rem;
            color: #64748b;
        }

        #modifyBookingModal .modify-summary {
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 0.75rem 1rem;
            align-items: center;
            padding: 0.95rem 1rem;
            border-radius: 1rem;
            border: 1px solid #e2e8f0;
            background: linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%);
        }

        #modifyBookingModal .modify-summary-kicker {
            font-size: 0.65rem;
            font-weight: 800;
            letter-spacing: .08em;
            text-transform: uppercase;
            color: #94a3b8;
        }

        #modifyBookingModal .modify-stay-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.55rem;
        }

        #modifyBookingModal .modify-stay-card {
            position: relative;
            display: flex;
            flex-direction: column;
            gap: 0.15rem;
            margin: 0;
            padding: 0.85rem 0.75rem;
            border: 1.5px solid #e2e8f0;
            border-radius: 0.95rem;
            background: #fff;
            cursor: pointer;
            transition: border-color .15s ease, background .15s ease, box-shadow .15s ease;
            user-select: none;
        }

        #modifyBookingModal .modify-stay-card:hover {
            border-color: #7dd3fc;
        }

        #modifyBookingModal .modify-stay-card.is-on {
            border-color: #0284c7;
            background: #f0f9ff;
            box-shadow: 0 0 0 3px rgba(2, 132, 199, .12);
        }

        #modifyBookingModal .modify-stay-card input {
            position: absolute;
            opacity: 0;
            pointer-events: none;
        }

        #modifyBookingModal .modify-stay-card .stay-ico {
            width: 1.85rem;
            height: 1.85rem;
            border-radius: 0.55rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #e0f2fe;
            color: #0369a1;
            margin-bottom: 0.25rem;
            font-size: 0.95rem;
        }

        #modifyBookingModal .modify-stay-card.is-on .stay-ico {
            background: #0284c7;
            color: #fff;
        }

        #modifyBookingModal .modify-stay-card strong {
            font-size: 0.78rem;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.25;
        }

        #modifyBookingModal .modify-stay-card em {
            font-style: normal;
            font-size: 0.65rem;
            color: #64748b;
            line-height: 1.3;
        }

        #modifyBookingModal .modify-stay-fields {
            margin-top: 0.65rem;
            padding: 0.85rem;
            border-radius: 0.9rem;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
        }

        #modifyBookingModal .modify-price-box {
            padding: 1rem 1.05rem;
            border-radius: 1rem;
            border: 1.5px solid #bae6fd;
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
        }

        #modifyBookingModal .modify-price-box.is-due {
            border-color: #fcd34d;
            background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
        }

        #modifyBookingModal .modify-price-box.is-refund {
            border-color: #6ee7b7;
            background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
        }

        #modifyBookingModal .modify-price-box.is-flat {
            border-color: #e2e8f0;
            background: #f8fafc;
        }
    </style>
    <div id="newBookingModal" data-live-modal
        class="hidden fixed inset-0 flex items-center justify-center bg-slate-900/80 p-3 sm:p-6">
        <div class="reservation-sheet bg-white rounded-3xl shadow-2xl w-full max-w-xl">
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-5 sm:px-6 py-4 shrink-0">
                <div>
                    <h3 class="text-xl font-extrabold text-slate-900 mb-0">Create New Reservation</h3>
                    <p class="text-xs text-slate-400 mb-0">Choose a room or cottage, the stay, and how to pay</p>
                </div>
                <button type="button" onclick="document.getElementById('newBookingModal').classList.add('hidden')"
                    class="text-slate-400 hover:text-slate-700" aria-label="Close"><i class="bi bi-x-lg"></i></button>
            </div>

            <form action="{{ route('tourist.bookings.store') }}" method="POST" enctype="multipart/form-data"
                class="reservation-form" data-loading
                onsubmit="return bookingGuestsAllowed() && prepareResortPayment(this)">
                @csrf
                <div class="reservation-scroll px-5 sm:px-6 py-4 space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Select Accommodation</label>
                        <select name="accommodation_unit_id" id="bookingUnitSelect"
                            class="w-full form-select text-sm rounded-xl" onchange="calculateBookingTotal()" required>
                            @if($accommodationUnits->where('unit_type', 'room')->isNotEmpty())
                                <optgroup label="Rooms">
                                    @foreach($accommodationUnits->where('unit_type', 'room') as $unit)
                                        <option value="{{ $unit->id }}" data-price="{{ $unit->price_per_night }}"
                                            data-hour="{{ $unit->allowsHourly() ? $unit->hourlyRate() : '' }}"
                                            data-nights-only="{{ $unit->allowsHourly() ? '0' : '1' }}"
                                            data-cap="{{ $unit->max_occupancy }}">
                                            {{ $unit->unit_number }} — {{ $unit->variant_label }} Room
                                            (₱{{ number_format($unit->price_per_night, 2) }}/night · {{ $unit->partyLabel() }})
                                        </option>
                                    @endforeach
                                </optgroup>
                            @endif
                            @if($accommodationUnits->where('unit_type', 'cottage')->isNotEmpty())
                                <optgroup label="Cottages">
                                    @foreach($accommodationUnits->where('unit_type', 'cottage') as $unit)
                                        <option value="{{ $unit->id }}" data-price="{{ $unit->price_per_night }}"
                                            data-hour="{{ $unit->allowsHourly() ? $unit->hourlyRate() : '' }}"
                                            data-nights-only="{{ $unit->allowsHourly() ? '0' : '1' }}"
                                            data-cap="{{ $unit->max_occupancy }}">
                                            {{ $unit->unit_number }} — {{ $unit->variant_label }} Cottage
                                            (₱{{ number_format($unit->price_per_night, 2) }}/day · {{ $unit->partyLabel() }})
                                        </option>
                                    @endforeach
                                </optgroup>
                            @endif
                        </select>
                    </div>

                    <input type="hidden" name="stay_type" id="bookingStayType" value="night">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-2">Book this room</label>
                        <div class="grid grid-cols-2 gap-2">
                            <label
                                class="border border-ocean-600 bg-ocean-50/40 rounded-xl p-3 flex items-center gap-2 cursor-pointer text-xs font-bold"
                                onclick="setBookingStay('night', this)">
                                <input type="radio" name="stay_type_choice" value="night" checked
                                    class="form-check-input text-ocean-600">
                                <span>Per night</span>
                            </label>
                            @if(\App\Support\BookingRules::hourlyStaysEnabled())
                                <label
                                    class="border border-slate-200 rounded-xl p-3 flex items-center gap-2 cursor-pointer text-xs font-bold"
                                    id="bookingHourChoice" onclick="setBookingStay('hour', this)">
                                    <input type="radio" name="stay_type_choice" value="hour"
                                        class="form-check-input text-ocean-600">
                                    <span>Per hour</span>
                                </label>
                            @endif
                        </div>
                        <p id="bookingNightsOnly" class="hidden text-[11px] text-slate-500 mt-2 mb-0">Cottages are booked by
                            the day only.</p>
                        <p id="bookingHourHint" class="hidden text-[11px] text-slate-500 mt-2 mb-0">The hourly rate is the
                            amount saved for this room. A stay can be 1 to 12 hours.</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1" id="bookingDateLabel">Check-in
                                Date</label>
                            <input type="date" name="booking_date" id="bookingDateInput"
                                max="{{ \App\Support\BookingRules::maxBookingDateString() }}"
                                min="{{ date('Y-m-d', strtotime('+1 day')) }}"
                                value="{{ date('Y-m-d', strtotime('+1 day')) }}"
                                class="w-full form-control rounded-xl text-sm" onchange="calculateBookingTotal()" required>
                        </div>
                        <div id="bookingCheckOutWrap">
                            <label class="block text-xs font-bold text-slate-700 mb-1">Check-out Date</label>
                            <input type="date" name="check_out_date" id="bookingCheckOutInput"
                                max="{{ \App\Support\BookingRules::maxBookingDateString() }}"
                                min="{{ date('Y-m-d', strtotime('+2 days')) }}"
                                value="{{ date('Y-m-d', strtotime('+2 days')) }}"
                                class="w-full form-control rounded-xl text-sm" onchange="calculateBookingTotal()" required>
                        </div>
                    </div>
                    <div id="bookingHourFields" class="hidden grid grid-cols-2 gap-3" data-hour-guard>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Start time</label>
                            <select name="hour_start" id="bookingHourStart" class="w-full form-select rounded-xl text-sm"
                                onchange="calculateBookingTotal()" disabled>
                                @foreach (\App\Support\BookingRules::hourlyStartTimes() as $value => $label)
                                    <option value="{{ $value }}" @selected($value === '14:00')>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Hours</label>
                            <input type="number" name="hours_count" id="bookingHours" min="1" max="12" value="1"
                                class="w-full form-control rounded-xl text-sm" oninput="calculateBookingTotal()" disabled>
                        </div>
                    </div>
                    @include('partials.hour-guard')

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Number of Guests (Pax)</label>
                        <input type="number" name="guests_count" id="bookingGuestsCount" min="1" value="1"
                            class="w-full form-control rounded-xl text-sm" required oninput="clampBookingGuests()">
                        <p class="text-xs text-slate-400 mt-1" id="bookingGuestsHint">This room or cottage allows a limited
                            number of guests.</p>
                        <p class="hidden text-xs font-bold text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-3 py-2 mt-2 mb-0"
                            id="bookingGuestsNotice"></p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Special Requests (optional)</label>
                        <textarea name="special_requests" rows="2" class="w-full form-control rounded-xl text-sm"
                            placeholder="Special requests (optional)"></textarea>
                    </div>

                    @include('partials.activity-addon-picks')

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-2">Select Payment Channel</label>
                        @include('partials.payment-method-radios')
                        @include('partials.guest-payment-fields')
                    </div>

                    {{-- Real-time Availability Feedback Box --}}
                    <div id="bookingAvailabilityFeedback" class="hidden p-3 rounded-xl text-xs flex items-center gap-2">
                        <i id="bookingAvailIcon" class="bi bi-check-circle-fill text-sm"></i>
                        <span id="bookingAvailText"></span>
                    </div>

                    <div class="bg-slate-50 p-4 rounded-2xl border border-slate-100 flex items-center justify-between">
                        <div>
                            <span class="text-xs font-bold text-slate-600 block">Total Reservation Cost</span>
                            <span class="text-[11px] text-slate-400" id="bookingNightsText">1 Night</span>
                        </div>
                        <span class="text-xl font-extrabold text-ocean-900 js-stay-total"
                            id="bookingEstimatedTotal">₱0.00</span>
                    </div>

                </div>
                <div class="reservation-actions flex gap-2 border-t border-slate-100 px-5 sm:px-6 py-4">
                    <button type="button" onclick="document.getElementById('newBookingModal').classList.add('hidden')"
                        class="flex-1 btn btn-light rounded-xl font-bold text-sm">Cancel</button>
                    <button type="submit" id="bookingSubmitBtn"
                        class="flex-1 bg-ocean-600 hover:bg-ocean-800 disabled:opacity-50 disabled:cursor-not-allowed text-white font-bold text-sm py-2.5 rounded-xl shadow">Confirm
                        &amp; Proceed</button>
                </div>
            </form>
        </div>
    </div>

    {{-- ── 2. Modify Booking (room + stay add-ons) ─────────────────────────── --}}
    <div id="modifyBookingModal" data-live-modal
        class="hidden fixed inset-0 bg-slate-900/80 backdrop-blur-sm z-50 flex items-center justify-center p-3 sm:p-6">
        <div class="modify-sheet bg-white rounded-3xl shadow-2xl max-w-2xl w-full">
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-5 sm:px-6 py-4 shrink-0">
                <div>
                    <h3 class="text-xl font-extrabold text-slate-900 mb-0">Modify Booking</h3>
                    <p class="text-xs text-slate-400 mb-0" id="modifyModalRefHeader">Reference TBR-XXXX</p>
                </div>
                <button type="button" onclick="closeModifyModal()" class="text-slate-400 hover:text-slate-700 mt-0.5"
                    aria-label="Close"><i class="bi bi-x-lg"></i></button>
            </div>

            <form id="modifyBookingForm" action="" method="POST" enctype="multipart/form-data" class="modify-form"
                data-auto-validate="off" onsubmit="return submitModifyBooking(event)">
                @csrf
                <input type="hidden" name="confirm_transfer" id="modifyConfirmTransfer" value="0">
                <input type="hidden" name="card_last_four" id="modifyCardLastFour" value="">
                <input type="hidden" name="gcash_method" id="modifyGcashMethod" value="qr" disabled>

                <div class="modify-scroll px-5 sm:px-6 py-4 space-y-4">
                    <div class="modify-summary">
                        <div>
                            <span class="modify-summary-kicker">Current reservation</span>
                            <p class="text-base font-extrabold text-slate-900 mb-0.5 mt-0.5" id="modifyCurrentUnitName">Room
                                01</p>
                            <p class="text-xs text-slate-500 mb-0" id="modifyCurrentDates">—</p>
                        </div>
                        <div class="text-right">
                            <span class="modify-summary-kicker">Paid total</span>
                            <p class="text-lg font-black text-ocean-900 mb-0 mt-0.5" id="modifyCurrentTotal">₱0.00</p>
                        </div>
                    </div>

                    @php
                        $modifyRooms = $accommodationUnits->where('unit_type', 'room');
                        $modifyCottages = $accommodationUnits->where('unit_type', 'cottage');
                        $modifyActivities = \App\Models\ResortActivity::bookable();
                    @endphp

                    <input type="hidden" name="new_accommodation_unit_id" id="modifyNewUnitId" value="" required>
                    {{-- Hidden catalog used by availability + add-room logic --}}
                    <div id="modifyUnitCatalog" class="hidden" aria-hidden="true">
                        @foreach($modifyRooms as $unit)
                            <button type="button" class="modify-unit-option" data-id="{{ $unit->id }}" data-type="room"
                                data-price="{{ $unit->price_per_night }}" data-label="{{ $unit->unit_number }}"></button>
                        @endforeach
                        @foreach($modifyCottages as $unit)
                            <button type="button" class="modify-unit-option" data-id="{{ $unit->id }}" data-type="cottage"
                                data-price="{{ $unit->price_per_night }}" data-label="{{ $unit->unit_number }}"></button>
                        @endforeach
                    </div>

                    <div id="modifyStayDateBlock" class="hidden space-y-2">
                        <div class="modify-stay-grid" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
                            <div id="modifyExtendBlock" class="hidden">
                                <label class="modify-stay-card" id="modifyExtendCard"
                                    style="flex-direction:row; align-items:center; gap:0.75rem;">
                                    <input type="checkbox" id="modifyExtendToggle" onchange="toggleModifyExtend()">
                                    <span class="stay-ico mb-0"><i class="bi bi-calendar-plus"></i></span>
                                    <span>
                                        <strong class="block">Extend stay</strong>
                                        <em>Add more nights</em>
                                    </span>
                                </label>
                            </div>
                            <div id="modifyRescheduleBlock" class="hidden">
                                <label class="modify-stay-card" id="modifyRescheduleCard"
                                    style="flex-direction:row; align-items:center; gap:0.75rem;">
                                    <input type="checkbox" id="modifyRescheduleToggle" onchange="toggleModifyReschedule()">
                                    <span class="stay-ico mb-0"><i class="bi bi-calendar2-week"></i></span>
                                    <span>
                                        <strong class="block">Reschedule</strong>
                                        <em id="modifyRescheduleSubtitle">Change stay dates</em>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <div id="modifyExtendFields" class="modify-stay-fields hidden">
                            <label class="block text-xs font-bold text-slate-700 mb-1">New check-out date</label>
                            <input type="date" name="new_check_out" id="modifyNewCheckOut"
                                class="w-full form-control rounded-xl text-sm" disabled onchange="previewModifyExtend()">
                            <p class="text-[11px] text-slate-400 mt-1 mb-0" id="modifyExtendHint">Extension starts on your
                                current check-out date.</p>
                            <div id="modifyExtendPreview" class="hidden mt-2 rounded-xl border p-2.5 text-xs space-y-1">
                            </div>
                            <label id="modifyTransferWrap"
                                class="hidden flex items-start gap-2 text-xs text-amber-900 bg-amber-50 border border-amber-200 rounded-xl p-2.5 cursor-pointer mb-0 mt-2">
                                <input type="checkbox" id="modifyTransferCheck" class="mt-0.5"
                                    onchange="document.getElementById('modifyConfirmTransfer').value = this.checked ? '1' : '0'; recalculateModifyTotals();">
                                <span id="modifyTransferText">Confirm accommodation transfer for the extension
                                    nights.</span>
                            </label>
                        </div>

                        <div id="modifyRescheduleFields" class="modify-stay-fields hidden">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 mb-1"
                                        for="modifyRescheduleCheckIn">New check-in</label>
                                    <input type="date" name="reschedule_check_in" id="modifyRescheduleCheckIn"
                                        class="w-full form-control rounded-xl text-sm" disabled
                                        onchange="previewModifyReschedule()">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 mb-1"
                                        for="modifyRescheduleCheckOut">New check-out</label>
                                    <input type="date" name="reschedule_check_out" id="modifyRescheduleCheckOut"
                                        class="w-full form-control rounded-xl text-sm" disabled
                                        onchange="previewModifyReschedule()">
                                </div>
                            </div>
                            <p class="text-[11px] text-slate-400 mt-1 mb-0">Pick new dates if plans changed. We’ll check if
                                your room is free.</p>
                            <div id="modifyReschedulePreview" class="hidden mt-2 rounded-xl border p-2.5 text-xs space-y-1">
                            </div>
                        </div>
                    </div>

                    <div id="modifyChangeSection" class="hidden">
                        <div id="modifyGroupUnitSwitcher" class="hidden mb-3">
                            <label class="block text-xs font-bold text-slate-700 mb-1.5">Select which booked unit to change</label>
                            <div id="modifyGroupUnitPills" class="flex flex-wrap gap-1.5"></div>
                        </div>
                        <label class="block text-xs font-bold text-slate-700 mb-2">Change room or cottage</label>
                        <div class="modify-pick-row" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
                            <div class="modify-dd" data-modify-dd="room">
                                <button type="button" id="modifyRoomBtn" class="modify-dd-btn"
                                    onclick="toggleModifyDropdown('room')">
                                    <span><i class="bi bi-door-open"></i><span id="modifyRoomBtnLabel"
                                            class="modify-dd-label">Rooms</span></span>
                                    <i class="bi bi-chevron-down text-slate-400"></i>
                                </button>
                                <div id="modifyRoomMenu" class="modify-dd-menu">
                                    @forelse($modifyRooms as $unit)
                                        <label class="modify-dd-check modify-change-option"
                                            data-id="{{ $unit->id }}" data-type="room" data-price="{{ $unit->price_per_night }}"
                                            data-label="{{ $unit->unit_number }}">
                                            <input type="checkbox" class="js-change-unit" value="{{ $unit->id }}"
                                                onchange="pickModifyUnit(this.closest('.modify-change-option'), this)">
                                            <span>
                                                <strong>{{ $unit->unit_number }}</strong>
                                                <small>{{ $unit->variant_label }} ·
                                                    ₱{{ number_format($unit->price_per_night, 2) }}/night</small>
                                            </span>
                                        </label>
                                    @empty
                                        <p class="modify-hint px-3">No rooms available</p>
                                    @endforelse
                                </div>
                            </div>
                            <div class="modify-dd" data-modify-dd="cottage">
                                <button type="button" id="modifyCottageBtn" class="modify-dd-btn"
                                    onclick="toggleModifyDropdown('cottage')">
                                    <span><i class="bi bi-house-door"></i><span id="modifyCottageBtnLabel"
                                            class="modify-dd-label">Cottages</span></span>
                                    <i class="bi bi-chevron-down text-slate-400"></i>
                                </button>
                                <div id="modifyCottageMenu" class="modify-dd-menu">
                                    @forelse($modifyCottages as $unit)
                                        <label class="modify-dd-check modify-change-option"
                                            data-id="{{ $unit->id }}" data-type="cottage"
                                            data-price="{{ $unit->price_per_night }}" data-label="{{ $unit->unit_number }}">
                                            <input type="checkbox" class="js-change-unit" value="{{ $unit->id }}"
                                                onchange="pickModifyUnit(this.closest('.modify-change-option'), this)">
                                            <span>
                                                <strong>{{ $unit->unit_number }}</strong>
                                                <small>{{ $unit->variant_label }} ·
                                                    ₱{{ number_format($unit->price_per_night, 2) }}/day</small>
                                            </span>
                                        </label>
                                    @empty
                                        <p class="modify-hint px-3">No cottages available</p>
                                    @endforelse
                                </div>
                            </div>
                        </div>
                        <p class="modify-hint" id="modifySelectionHint">Unavailable rooms are blurred. Pick a free room or
                            cottage to switch.</p>
                    </div>

                    <div id="modifyAddRoomBlock" class="hidden">
                        <label class="block text-xs font-bold text-slate-700 mb-2">Add another room <span
                                class="font-semibold text-slate-400">(optional)</span></label>
                        <div class="modify-pick-row" id="modifyAddPickRow">
                            <div class="modify-dd" data-modify-dd="add-room">
                                <button type="button" id="modifyAddRoomBtn" class="modify-dd-btn"
                                    onclick="toggleModifyDropdown('add-room')">
                                    <span><i class="bi bi-door-open"></i><span id="modifyAddRoomBtnLabel"
                                            class="modify-dd-label">Rooms</span></span>
                                    <i class="bi bi-chevron-down text-slate-400"></i>
                                </button>
                                <div id="modifyAddRoomMenu" class="modify-dd-menu"></div>
                            </div>
                            <div class="modify-dd" data-modify-dd="add-cottage">
                                <button type="button" id="modifyAddCottageBtn" class="modify-dd-btn"
                                    onclick="toggleModifyDropdown('add-cottage')">
                                    <span><i class="bi bi-house-door"></i><span id="modifyAddCottageBtnLabel"
                                            class="modify-dd-label">Cottages</span></span>
                                    <i class="bi bi-chevron-down text-slate-400"></i>
                                </button>
                                <div id="modifyAddCottageMenu" class="modify-dd-menu"></div>
                            </div>
                            <div class="modify-dd" data-modify-dd="activity" id="modifyActivitiesBlock">
                                <button type="button" id="modifyActivityBtn" class="modify-dd-btn"
                                    onclick="toggleModifyDropdown('activity')">
                                    <span><i class="bi bi-water"></i><span id="modifyActivityBtnLabel"
                                            class="modify-dd-label">Activities</span></span>
                                    <i class="bi bi-chevron-down text-slate-400"></i>
                                </button>
                                <div id="modifyActivityMenu" class="modify-dd-menu modify-dd-menu-wide">
                                    @forelse($modifyActivities as $activity)
                                        <label class="modify-dd-check">
                                            <input type="checkbox" class="js-activity-addon" name="activity_ids[]"
                                                value="{{ $activity->id }}" data-price="{{ (float) ($activity->price ?? 0) }}"
                                                data-title="{{ $activity->title }}"
                                                onchange="updateModifyActivityLabel(); recalculateModifyTotals();">
                                            <span>
                                                <strong>{{ $activity->title }}</strong><br>
                                                <small>{{ $activity->price !== null ? '₱' . number_format($activity->price, 0) : 'Included' }}</small>
                                            </span>
                                        </label>
                                    @empty
                                        <p class="modify-hint px-3">No activities available</p>
                                    @endforelse
                                </div>
                            </div>
                        </div>
                        <p class="modify-hint" id="modifyAddRoomHint">Select extra rooms or cottages for these dates.
                            Unavailable options are blurred.</p>
                        <div id="modifyAddRoomPreview"
                            class="hidden mt-2 rounded-xl border border-sky-200 bg-sky-50 p-2.5 text-xs text-sky-900"></div>
                        <input type="checkbox" id="modifyAddRoomToggle" class="hidden" tabindex="-1" aria-hidden="true">
                        <div id="modifyAddRoomGrid" class="hidden"></div>
                        <p id="modifyAddRoomEmpty" class="hidden"></p>
                    </div>

                    <p id="modifyStayOptionsEmpty" class="text-xs text-slate-400 mb-0 hidden">No stay changes are available
                        for this booking right now.</p>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Notes <span
                                class="font-semibold text-slate-400">(optional)</span></label>
                        <textarea name="modification_notes" rows="2" class="w-full form-control rounded-xl text-sm"
                            placeholder="Modification notes (optional)"></textarea>
                    </div>

                    <p id="modifyPayHint" class="hidden text-[11px] text-slate-500 mb-0">If there is an amount due, Confirm
                        Change opens payment cards here — the booking is confirmed after you pay.</p>
                </div>

                {{-- Step 2: payment stays inside this same modal --}}
                <div id="modifyPayStep" class="hidden modify-scroll px-5 sm:px-6 py-4 space-y-4">
                    <div class="modify-stay-card is-on"
                        style="flex-direction:row; align-items:center; gap:0.75rem; cursor:default;">
                        <span class="stay-ico mb-0"><i class="bi bi-wallet2"></i></span>
                        <span>
                            <strong class="block">Choose how to pay for these changes</strong>
                            <em>Pay online now (Card, GCash, or GoTyme) or choose Pay Later to settle the balance at the
                                resort front desk.</em>
                        </span>
                    </div>
                    <div class="modify-price-box is-due space-y-2">
                        <div class="flex items-end justify-between gap-3">
                            <div>
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500 block">Amount
                                    due</span>
                                <span class="text-xl font-black text-slate-900" id="modifyPayDueTotal">₱0.00</span>
                            </div>
                            <div class="text-right">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500 block"
                                    id="modifyPayDueLabel">Pay now</span>
                                <span class="text-xl font-black text-amber-600" id="modifyPayDueNow">+₱0.00</span>
                            </div>
                        </div>
                        <ul class="mb-0 ps-0 list-none text-[11px] text-slate-600 space-y-0.5 border-t border-black/5 pt-2"
                            id="modifyPayFeeLines"></ul>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-2">Payment option</label>
                        <input type="hidden" name="payment_timing" id="modifyPaymentTiming" value="pay_now" disabled>
                        <input type="hidden" name="payment_method" id="modifyPaymentMethod" value="" disabled>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 mb-3">
                            <button type="button" class="modify-stay-card modify-pay-option text-left w-full is-on"
                                id="modifyPayNowChoice" data-modify-timing="pay_now">
                                <span class="stay-ico"><i class="bi bi-lightning-charge-fill"></i></span>
                                <strong>Pay Now</strong>
                                <em>Pay online via Card, GCash, or GoTyme</em>
                            </button>
                            <button type="button" class="modify-stay-card modify-pay-option text-left w-full"
                                id="modifyPayLaterChoice" data-modify-timing="pay_later">
                                <span class="stay-ico"><i class="bi bi-building-check"></i></span>
                                <strong>Pay Later</strong>
                                <em>Settle at the resort front desk upon arrival</em>
                            </button>
                        </div>
                        <div id="modifyPayValidationMsg"
                            class="hidden mb-3 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs font-semibold text-amber-800 flex items-start gap-2">
                            <i class="bi bi-exclamation-circle-fill mt-0.5 shrink-0"></i>
                            <span id="modifyPayValidationText"></span>
                        </div>
                        <div id="modifyPayLaterPanel"
                            class="hidden rounded-xl border border-emerald-200 bg-emerald-50/90 px-4 py-3 text-xs text-emerald-900 space-y-1">
                            <div class="flex items-center gap-2 font-extrabold text-emerald-800">
                                <i class="bi bi-check-circle-fill"></i>
                                <span>Pay Later at Resort Selected</span>
                            </div>
                            <p class="mb-0 leading-relaxed">Your booking changes (including any added room or cottage) will
                                be confirmed immediately. Please settle <strong id="modifyPayLaterDue">₱0.00</strong> at the
                                resort front desk upon check-in or arrival.</p>
                        </div>
                        <div id="modifyOnlineMethodWrap" class="modify-stay-grid" style="grid-template-columns: 1fr;">
                            <div class="modify-dd" data-modify-dd="pay-online">
                                <button type="button" class="modify-stay-card modify-pay-option text-left w-full"
                                    id="modifyPayOnlineBtn" data-pay-mode="online" aria-expanded="false"
                                    aria-haspopup="listbox">
                                    <span class="stay-ico"><i class="bi bi-phone-fill"></i></span>
                                    <strong id="modifyPayOnlineLabel">Online payment</strong>
                                    <em id="modifyPayOnlineHint">Choose Card, GCash, or GoTyme <i
                                            class="bi bi-chevron-down text-[10px]"></i></em>
                                </button>
                                <div class="modify-dd-menu" id="modifyPayOnlineMenu" role="listbox">
                                    <button type="button" class="modify-dd-item" data-online-method="card" role="option">
                                        <span class="stay-ico"
                                            style="width:1.4rem;height:1.4rem;font-size:0.75rem;margin:0;"><i
                                                class="bi bi-credit-card-fill"></i></span>
                                        <span>
                                            <strong class="block text-[12px]">Card</strong>
                                            <em class="block text-[10px] text-slate-500 not-italic">Auto-pay to Admin
                                                Card</em>
                                        </span>
                                    </button>
                                    <button type="button" class="modify-dd-item" data-online-method="gcash" role="option">
                                        <span class="stay-ico"
                                            style="width:1.4rem;height:1.4rem;font-size:0.75rem;margin:0;"><i
                                                class="bi bi-phone-fill"></i></span>
                                        <span>
                                            <strong class="block text-[12px]">GCash</strong>
                                            <em class="block text-[10px] text-slate-500 not-italic">GCash + upload
                                                receipt</em>
                                        </span>
                                    </button>
                                    <button type="button" class="modify-dd-item" data-online-method="gotyme" role="option">
                                        <span class="stay-ico"
                                            style="width:1.4rem;height:1.4rem;font-size:0.75rem;margin:0;"><i
                                                class="bi bi-bank"></i></span>
                                        <span>
                                            <strong class="block text-[12px]">GoTyme</strong>
                                            <em class="block text-[10px] text-slate-500 not-italic">GoTyme + upload
                                                receipt</em>
                                        </span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    @php
                        \App\Models\PaymentMethod::ensureGuestMethods();
                        $modifyCard = \App\Models\PaymentMethod::lookup('card');
                        $modifyCardName = $modifyCard?->receivingName() ?: \App\Models\PaymentMethod::DEFAULT_CARD_NAME;
                        $modifyCardNumber = $modifyCard?->receivingNumber() ?: \App\Models\PaymentMethod::DEFAULT_CARD_NUMBER;
                        $modifyGcash = \App\Models\PaymentMethod::lookup('gcash');
                        $modifyGcashName = $modifyGcash?->receivingName() ?: \App\Models\PaymentMethod::DEFAULT_GCASH_NAME;
                        $modifyGcashNumber = $modifyGcash?->receivingNumber() ?: \App\Models\PaymentMethod::DEFAULT_GCASH_NUMBER;
                        $modifyGcashQr = $modifyGcash?->qrUrl();
                        $modifyGotyme = \App\Models\PaymentMethod::lookup('gotyme');
                        $modifyGotymeName = $modifyGotyme?->receivingName() ?: \App\Models\PaymentMethod::DEFAULT_GOTYME_NAME;
                        $modifyGotymeNumber = $modifyGotyme?->receivingNumber() ?: \App\Models\PaymentMethod::DEFAULT_GOTYME_NUMBER;
                        $modifyGotymeQr = $modifyGotyme?->qrUrl();
                        $modifyScannableBase = \App\Support\PortalSites::mobileScannableBase();
                    @endphp
                    <div id="modifyPayDetails" class="hidden space-y-3" data-scannable-base="{{ $modifyScannableBase }}"
                        data-card-name="{{ $modifyCardName }}" data-card-number="{{ $modifyCardNumber }}"
                        data-gcash-name="{{ $modifyGcashName }}" data-gcash-number="{{ $modifyGcashNumber }}"
                        data-gcash-qr="{{ $modifyGcashQr }}" data-gotyme-name="{{ $modifyGotymeName }}"
                        data-gotyme-number="{{ $modifyGotymeNumber }}" data-gotyme-qr="{{ $modifyGotymeQr }}">
                        <div id="modifyPayCardPanel" class="pay-panel pay-panel-card hidden">
                            <div
                                style="display:flex;align-items:center;justify-content:space-between;gap:0.5rem;flex-wrap:wrap;">
                                <div style="display:flex;align-items:center;gap:0.45rem;">
                                    <span><i class="bi bi-credit-card-fill" aria-hidden="true"></i></span>
                                    <strong>Card payment</strong>
                                </div>
                                <span
                                    style="display:inline-flex;align-items:center;gap:0.3rem;background:#ecfdf5;color:#15803d;border:1px solid #bbf7d0;border-radius:999px;padding:0.15rem 0.55rem;font-size:0.7rem;font-weight:700;">
                                    <i class="bi bi-shield-check"></i>Auto-pay to Admin Card
                                </span>
                            </div>
                            <div
                                style="margin:0.55rem 0;padding:0.65rem 0.8rem;background:#f8fafc;border:1px solid #e2e8f0;border-radius:0.6rem;">
                                <p
                                    style="margin:0;font-size:0.68rem;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;color:#64748b;">
                                    Credited to Resort Admin Card</p>
                                <p
                                    style="margin:0.15rem 0 0;font-size:0.88rem;font-weight:800;color:#0f172a;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;">
                                    {{ $modifyCardNumber }}
                                </p>
                                <p style="margin:0.05rem 0 0;font-size:0.78rem;font-weight:600;color:#334155;">
                                    {{ $modifyCardName }}
                                </p>
                            </div>
                            <p class="lp-pay-panel-copy">Enter your card details below. <strong
                                    id="modifyPayCardDue">₱0.00</strong> will be paid automatically to the Admin Card when
                                you press Pay &amp; confirm.</p>
                            <label>
                                <span>Card number <span class="req-star" aria-hidden="true">*</span></span>
                                <input type="text" id="modifyCardNumber" name="card_number_ui" inputmode="numeric"
                                    autocomplete="cc-number" placeholder="Card number" maxlength="23"
                                    aria-label="Card number" disabled>
                            </label>
                            <div class="pay-card-row">
                                <label>
                                    <span>Expiry <span class="req-star" aria-hidden="true">*</span></span>
                                    <input type="text" id="modifyCardExpiry" name="card_expiry_ui" inputmode="numeric"
                                        autocomplete="cc-exp" placeholder="MM/YY" maxlength="5" aria-label="Card expiry"
                                        disabled>
                                </label>
                                <label>
                                    <span>CVC <span class="req-star" aria-hidden="true">*</span></span>
                                    <input type="password" id="modifyCardCvc" name="card_cvc_ui" inputmode="numeric"
                                        autocomplete="cc-csc" placeholder="CVC" maxlength="4" aria-label="Card CVC"
                                        disabled>
                                </label>
                            </div>
                            <p>Only the last 4 digits are saved. The full card number and CVC are not stored.</p>
                            <ol class="lp-pay-steps">
                                <li>Enter your card number, expiry (MM/YY), and CVC.</li>
                                <li>Press <strong>Pay &amp; confirm</strong> to pay automatically to the Admin Card
                                    (<strong>{{ $modifyCardName }}</strong>).</li>
                            </ol>
                        </div>

                        <div id="modifyPayGcashPanel" class="pay-panel pay-panel-gcash hidden">
                            <p class="lp-pay-panel-kicker" id="modifyPayAccountKicker">GCash account</p>
                            <p class="lp-pay-account-name" id="modifyPayAccountName">{{ $modifyGcashName }}</p>
                            <p class="lp-pay-account-number" id="modifyPayAccountNumber">{{ $modifyGcashNumber }}</p>
                            <p class="lp-pay-panel-copy">Send the amount shown, then upload the receipt below.</p>
                            <ol class="lp-pay-steps" id="modifyPayAccountSteps">
                                <li>Open GCash and send the exact amount to the number above.</li>
                                <li>Copy the 13-digit reference from your GCash receipt.</li>
                                <li>Upload a screenshot of that receipt, then press Pay &amp; confirm.</li>
                            </ol>
                        </div>

                        <div id="modifyPayQrPanel" class="pay-panel pay-panel-qr hidden">
                            <div
                                style="display:flex;align-items:center;justify-content:space-between;gap:0.4rem;flex-wrap:wrap;margin-bottom:0.45rem;">
                                <p class="lp-pay-panel-title" id="modifyPayQrTitle" style="margin:0;">GCash QR</p>
                                <span
                                    style="display:inline-flex;align-items:center;gap:0.25rem;background:#eff6ff;color:#0369a1;border:1px solid #bae6fd;border-radius:999px;padding:0.12rem 0.5rem;font-size:0.68rem;font-weight:700;">
                                    <i class="bi bi-phone"></i>Scan to auto-open app
                                </span>
                            </div>
                            <div class="pay-qr-row">
                                @if($modifyGcashQr)
                                    <img src="{{ $modifyGcashQr }}" alt="Payment QR" class="js-gcash-qr" width="168"
                                        height="168">
                                @else
                                    <canvas id="modifyGcashQrCanvas" class="js-gcash-qr" width="168" height="168"></canvas>
                                @endif
                                <div class="pay-qr-meta">
                                    <p class="lp-pay-panel-kicker">Fixed amount</p>
                                    <p class="lp-pay-qr-amount" id="modifyPayQrAmount">₱0.00</p>
                                    <p class="lp-pay-panel-kicker" id="modifyPayQrKicker">GCash number</p>
                                    <p class="lp-pay-account-number" id="modifyPayQrNumber">{{ $modifyGcashNumber }}</p>
                                    <p class="lp-pay-account-name" id="modifyPayQrName">{{ $modifyGcashName }}</p>
                                    <div style="display:flex;flex-wrap:wrap;gap:0.4rem;margin-top:0.5rem;">
                                        <a href="/pay/open/gcash" target="_blank" rel="noopener" id="modifyOpenWalletBtn"
                                            style="display:inline-flex;align-items:center;gap:0.3rem;background:#0284c7;color:#fff;font-size:0.72rem;font-weight:800;padding:0.38rem 0.7rem;border-radius:0.5rem;text-decoration:none;">
                                            <i class="bi bi-box-arrow-up-right"></i><span id="modifyOpenWalletLabel">Open
                                                GCash App</span>
                                        </a>
                                    </div>
                                    <p class="lp-pay-panel-copy" style="margin-top:0.45rem;">Scan this QR code with your
                                        phone camera to automatically open the app, or tap the button above.</p>
                                </div>
                            </div>
                        </div>

                        <div id="modifyPayProofPanel" class="pay-panel pay-panel-proof hidden">
                            <p class="lp-pay-panel-title">Payment proof</p>
                            <p class="lp-pay-panel-copy" id="modifyPayProofCopy">Enter the transaction reference and upload
                                a photo of the receipt.</p>
                            <div class="lp-pay-proof-fields">
                                <label>
                                    <span>Transaction reference number <span class="req-star"
                                            aria-hidden="true">*</span></span>
                                    <input type="number" name="reference_number" id="modifyPayReference" maxlength="40"
                                        autocomplete="off" placeholder="Transaction reference number" disabled>
                                </label>
                                <label>
                                    <span>Receipt screenshot <span class="req-star" aria-hidden="true">*</span></span>
                                    <input type="file" name="proof_image" id="modifyPayProof"
                                        accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp" disabled>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modify-footer shrink-0 border-t border-slate-100 bg-white">
                    <div id="modifyPriceDiffBox" class="modify-price-box space-y-2 mx-5 sm:mx-6 mt-3 mb-0">
                        <div class="flex items-end justify-between gap-3">
                            <div>
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500 block">Estimated
                                    stay total</span>
                                <span class="text-xl font-black text-slate-900" id="modifyNewTotalDisplay">₱0.00</span>
                                <span class="text-[11px] text-slate-500 block mt-0.5" id="modifyBreakdownHint">Stay +
                                    activities</span>
                            </div>
                            <div class="text-right">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500 block"
                                    id="modifyDiffLabel">Due now</span>
                                <span class="text-xl font-black text-slate-700" id="modifyDiffAmount">₱0.00</span>
                            </div>
                        </div>
                        <ul class="mb-0 ps-0 list-none text-[11px] text-slate-600 space-y-0.5 border-t border-black/5 pt-2"
                            id="modifyFeeLines"></ul>
                    </div>
                    <div class="modify-actions flex gap-2 px-5 sm:px-6 py-4">
                        <button type="button" id="modifyBackBtn"
                            class="hidden flex-1 btn btn-light rounded-xl font-bold text-sm py-2.5"
                            onclick="refreshModifyModal()">Back</button>
                        <button type="button" id="modifySubmitBtn"
                            class="flex-1 bg-ocean-600 hover:bg-ocean-800 text-white font-bold text-sm py-2.5 rounded-xl shadow"
                            onclick="handleModifyConfirmClick()">Confirm Change</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- ── 3. Special Full-Resort Exclusive Booking Modal ──────────────────── --}}
    <div id="specialBookingModal" data-live-modal
        class="hidden fixed inset-0 flex items-center justify-center bg-slate-900/80 p-3 sm:p-6">
        <div class="reservation-sheet bg-white rounded-3xl shadow-2xl w-full max-w-xl">
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-5 sm:px-6 py-4 shrink-0">
                <div>
                    <div
                        class="inline-flex items-center gap-1 text-[10px] font-black uppercase tracking-wider text-amber-700 bg-amber-100 px-2.5 py-0.5 rounded-md mb-1">
                        <i class="bi bi-stars"></i> Exclusive Reservation
                    </div>
                    <h3 class="text-xl font-extrabold text-slate-900 mb-0">Special Full-Resort Booking</h3>
                    <p class="text-xs text-slate-400 mb-0">Book the entire Talisay Beach Resort for a private event</p>
                </div>
                <button type="button" onclick="document.getElementById('specialBookingModal').classList.add('hidden')"
                    class="text-slate-400 hover:text-slate-700" aria-label="Close"><i class="bi bi-x-lg"></i></button>
            </div>

            <form action="{{ route('tourist.bookings.special-resort') }}" method="POST" enctype="multipart/form-data"
                class="reservation-form" data-loading onsubmit="return prepareResortPayment(this)">
                @csrf
                <div class="reservation-scroll px-5 sm:px-6 py-4 space-y-4">

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Check-in Date</label>
                            <input type="date" name="check_in_date" id="specialCheckIn"
                                max="{{ \App\Support\BookingRules::maxBookingDateString() }}"
                                min="{{ date('Y-m-d', strtotime('+1 day')) }}"
                                value="{{ date('Y-m-d', strtotime('+1 day')) }}"
                                class="w-full form-control rounded-xl text-sm" onchange="calculateSpecialTotal()" required>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Check-out Date</label>
                            <input type="date" name="check_out_date" id="specialCheckOut"
                                max="{{ \App\Support\BookingRules::maxBookingDateString() }}"
                                min="{{ date('Y-m-d', strtotime('+2 days')) }}"
                                value="{{ date('Y-m-d', strtotime('+2 days')) }}"
                                class="w-full form-control rounded-xl text-sm" onchange="calculateSpecialTotal()" required>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Estimated Guest Count (Up to
                            {{ \App\Models\CapacitySchedule::visitorCap() }} guests)</label>
                        <input type="number" name="guests_count" min="1"
                            max="{{ \App\Models\CapacitySchedule::visitorCap() }}"
                            value="{{ min(30, \App\Models\CapacitySchedule::visitorCap()) }}"
                            class="w-full form-control rounded-xl text-sm" required>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">What is this booking for?</label>
                        <select name="occasion" class="w-full form-select rounded-xl text-sm" required>
                            <option value="">Choose the occasion</option>
                            @foreach(\App\Models\Booking::occasions() as $choice)
                                <option value="{{ $choice }}">{{ $choice }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Event details</label>
                        <textarea name="special_requests" rows="3" class="w-full form-control rounded-xl text-sm"
                            placeholder="Event details or special requests" required></textarea>
                    </div>

                    @include('partials.exclusive-free-activities')

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-2">Preferred Payment Method</label>
                        @include('partials.payment-method-radios')
                        @include('partials.guest-payment-fields')
                    </div>

                    <div class="bg-amber-50 p-4 rounded-2xl border border-amber-200 flex items-center justify-between">
                        <div>
                            <span class="text-xs font-bold text-amber-900 block">Exclusive Rate (<span
                                    id="specialDurationText">1 Night</span>)</span>
                            <span class="text-[10px] text-amber-700">Includes all {{ $openUnitCount }} open
                                {{ $openUnitCount === 1 ? 'room or cottage' : 'rooms and cottages' }}. Activities are
                                free.</span>
                        </div>
                        <span class="text-xl font-extrabold text-amber-900 js-stay-total"
                            id="specialCalculatedTotal">₱0.00</span>
                    </div>

                </div>
                <div class="reservation-actions flex gap-2 border-t border-slate-100 px-5 sm:px-6 py-4">
                    <button type="button" onclick="document.getElementById('specialBookingModal').classList.add('hidden')"
                        class="flex-1 btn btn-light rounded-xl font-bold text-sm">Cancel</button>
                    <button type="submit"
                        class="flex-1 bg-amber-500 hover:bg-amber-600 text-white font-bold text-sm py-2.5 rounded-xl shadow">Request
                        Reservation</button>
                </div>
            </form>
        </div>
    </div>

    {{-- ── 4. Upload GCash Proof Modal ────────────────────────────────────── --}}
    <div id="uploadProofModal" data-live-modal
        class="hidden fixed inset-0 bg-slate-900/80 backdrop-blur-sm z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl shadow-2xl max-w-md w-full p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h3 class="text-lg font-extrabold text-slate-900 mb-0">Upload Payment Proof</h3>
                <button onclick="document.getElementById('uploadProofModal').classList.add('hidden')"
                    class="text-slate-400 hover:text-slate-700"><i class="bi bi-x-lg"></i></button>
            </div>

            <form id="uploadProofForm" action="" method="POST" enctype="multipart/form-data" class="space-y-4"
                data-proof-required="1">
                @csrf
                @if(trim((string) setting('gcash_number', '')) !== '')
                    <div class="rounded-2xl border border-sky-200 bg-sky-50 p-3">
                        <p class="text-[11px] font-bold text-sky-900 mb-1">Send GCash to</p>
                        <p class="text-sm font-black text-slate-900 mb-0">{{ setting('gcash_name', 'Talisay Beach Resort') }}
                        </p>
                        <p class="text-base font-black text-ocean-800 mb-0">{{ setting('gcash_number') }}</p>
                    </div>
                @endif
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">GCash reference number <span class="req-star"
                            aria-hidden="true">*</span></label>
                    <input type="text" name="reference_number" inputmode="numeric" maxlength="16"
                        class="w-full form-control rounded-xl text-sm" placeholder="GCash reference number" required>
                </div>
                <div
                    class="border-2 border-dashed border-slate-200 rounded-2xl p-6 text-center hover:border-ocean-400 transition">
                    <i class="bi bi-cloud-arrow-up text-3xl text-ocean-600 block mb-2"></i>
                    <label class="block text-xs font-bold text-slate-700 mb-1 cursor-pointer">
                        Receipt screenshot <span class="req-star" aria-hidden="true">*</span>
                        <input type="file" name="proof_image" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
                            class="hidden" onchange="previewUpload(event)" required>
                    </label>
                    <p class="text-[10px] text-slate-400 mb-0">Both the 13-digit reference and a JPG, PNG, or WEBP
                        screenshot (up to 5 MB) are required.</p>
                    <p class="js-proof-status pay-lock-note" hidden></p>
                    <div id="uploadPreviewWrap" class="hidden mt-3">
                        <img id="uploadPreview" src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7" alt="Proof Preview" class="max-h-40 mx-auto rounded-lg shadow-sm">
                    </div>
                </div>

                <div class="flex gap-2">
                    <button type="button" onclick="document.getElementById('uploadProofModal').classList.add('hidden')"
                        class="flex-1 btn btn-light rounded-xl font-bold text-sm">Cancel</button>
                    <button type="submit"
                        class="flex-1 bg-ocean-600 hover:bg-ocean-800 text-white font-bold text-sm py-2.5 rounded-xl shadow">Submit
                        Receipt</button>
                </div>
            </form>
        </div>
    </div>

    <div id="cancelBookingModal" data-live-modal
        class="hidden fixed inset-0 bg-slate-900/80 backdrop-blur-sm z-50 flex items-center justify-center p-4"
        role="dialog" aria-modal="true" aria-labelledby="cancelBookingTitle">
        <div class="bg-white rounded-3xl shadow-2xl max-w-md w-full p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h3 id="cancelBookingTitle" class="text-lg font-extrabold text-slate-900 mb-0">Cancel Reservation</h3>
                <button type="button" onclick="document.getElementById('cancelBookingModal').classList.add('hidden')"
                    class="text-slate-400 hover:text-slate-700" aria-label="Close"><i class="bi bi-x-lg"
                        aria-hidden="true"></i></button>
            </div>
            <p class="text-sm text-slate-600 mb-0">Cancel reservation <strong id="cancelBookingRef"></strong>? This releases
                the room or cottage for other guests.</p>
            <p id="cancelRefundNote"
                class="text-sm font-semibold text-slate-800 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2 mb-0">
            </p>
            <form id="cancelBookingForm" method="POST" class="space-y-4" data-loading
                onsubmit="return confirm('Confirm cancellation of this reservation?');">
                @csrf
                <div>
                    <label for="cancellation_reason" class="block text-xs font-bold text-slate-700 mb-1">Reason
                        (optional)</label>
                    <textarea id="cancellation_reason" name="cancellation_reason" rows="3" maxlength="500"
                        class="w-full form-control rounded-xl text-sm" placeholder="Cancellation reason"></textarea>
                </div>
                @php
                    $guestRefundCatalog = \App\Support\ResortPolicy::refundMethodCatalog();
                    $guestRefundEnabled = \App\Support\ResortPolicy::refundMethodsEnabled();
                @endphp
                <div id="cancelPayoutFields" class="hidden rounded-xl border border-sky-200 bg-sky-50/70 p-3 space-y-2.5">
                    <div class="text-xs font-bold text-sky-900">
                        <i class="bi bi-wallet2 me-1"></i>Where should we send your refund?
                        <span class="block font-normal text-[11px] text-sky-700 mt-0.5">Processing time: {{ \App\Support\ResortPolicy::refundProcessingDays() }}</span>
                    </div>
                    <div>
                        <label for="cancelRefundMethod" class="block text-[11px] font-bold text-slate-700 mb-1">Refund Channel</label>
                        <select id="cancelRefundMethod" name="refund_method" class="w-full form-select rounded-xl text-xs">
                            @foreach($guestRefundEnabled as $mCode)
                                <option value="{{ $mCode }}">{{ $guestRefundCatalog[$mCode] ?? ucfirst($mCode) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div>
                            <label for="cancelRecipientName" class="block text-[11px] font-bold text-slate-700 mb-1">Account / Recipient Name</label>
                            <input type="text" id="cancelRecipientName" name="recipient_name" maxlength="120"
                                value="{{ auth()->user()?->name }}" placeholder="Full name on account" class="w-full form-control rounded-xl text-xs">
                        </div>
                        <div>
                            <label for="cancelRecipientAccount" class="block text-[11px] font-bold text-slate-700 mb-1">Mobile / Account Number</label>
                            <input type="text" id="cancelRecipientAccount" name="recipient_account" maxlength="120"
                                value="{{ auth()->user()?->phone }}" placeholder="09XX XXX XXXX or Acct #" class="w-full form-control rounded-xl text-xs">
                        </div>
                    </div>
                </div>
                @if(\App\Support\ResortPolicy::refundAllowForceMajeure())
                <label id="cancelForceMajeureWrap" class="hidden flex items-start gap-2 text-xs text-slate-700 bg-purple-50 border border-purple-200 rounded-xl p-2.5">
                    <input type="checkbox" name="request_force_majeure" value="1" class="mt-0.5"
                        onchange="document.getElementById('cancelPayoutFields').classList.toggle('hidden', !this.checked && Number(this.dataset.refundAmt || 0) <= 0)">
                    <span><strong>Request Force Majeure / Weather Review</strong><span class="block text-[11px] text-slate-500">Check this only for typhoon/weather emergencies so management can review for a 100% override refund.</span></span>
                </label>
                @endif
                <div class="flex gap-2">
                    <button type="button" onclick="document.getElementById('cancelBookingModal').classList.add('hidden')"
                        class="flex-1 btn btn-light rounded-xl font-bold text-sm">Keep Booking</button>
                    <button type="submit"
                        class="flex-1 bg-rose-600 hover:bg-rose-700 text-white font-bold text-sm py-2.5 rounded-xl shadow">Cancel
                        Reservation</button>
                </div>
            </form>
        </div>
    </div>

    <div id="housekeepingRequestModal" data-live-modal
        class="hidden fixed inset-0 bg-slate-900/80 backdrop-blur-sm z-50 flex items-center justify-center p-4"
        role="dialog" aria-modal="true" aria-labelledby="housekeepingRequestTitle">
        <div class="bg-white rounded-3xl shadow-2xl max-w-md w-full p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                    <h3 id="housekeepingRequestTitle" class="text-lg font-extrabold text-slate-900 mb-0">Request
                        housekeeping</h3>
                    <p class="text-xs text-slate-500 mb-0 mt-1">For <strong id="hkBookingRef"></strong> · <span
                            id="hkBookingUnit"></span></p>
                </div>
                <button type="button" onclick="closeHousekeepingModal()" class="text-slate-400 hover:text-slate-700"
                    aria-label="Close"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            </div>
            <form id="housekeepingRequestForm" method="POST" enctype="multipart/form-data" class="space-y-3" data-loading>
                @csrf
                <div>
                    <label for="hk_service_type" class="block text-xs font-bold text-slate-700 mb-1">Service needed</label>
                    <select id="hk_service_type" name="service_type" class="w-full form-control rounded-xl text-sm"
                        required>
                        @foreach(($housekeepingServices ?? []) as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="hk_priority" class="block text-xs font-bold text-slate-700 mb-1">Priority</label>
                    <select id="hk_priority" name="priority" class="w-full form-control rounded-xl text-sm">
                        @foreach(($housekeepingPriorities ?? ['normal' => 'Normal']) as $key => $label)
                            <option value="{{ $key }}" @selected($key === 'normal')>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="hk_notes" class="block text-xs font-bold text-slate-700 mb-1">Notes (optional)</label>
                    <textarea id="hk_notes" name="notes" rows="3" maxlength="2000"
                        class="w-full form-control rounded-xl text-sm" placeholder="Tell staff what you need"></textarea>
                </div>
                <div>
                    <label for="hk_photos" class="block text-xs font-bold text-slate-700 mb-1">Photos (optional)</label>
                    <input id="hk_photos" type="file" name="photos[]" accept="image/*" multiple
                        class="w-full form-control rounded-xl text-sm">
                </div>
                <div class="flex gap-2 pt-1">
                    <button type="button" onclick="closeHousekeepingModal()"
                        class="flex-1 btn btn-light rounded-xl font-bold text-sm">Close</button>
                    <button type="submit"
                        class="flex-1 bg-ocean-600 hover:bg-ocean-800 text-white font-bold text-sm py-2.5 rounded-xl shadow">Send
                        request</button>
                </div>
            </form>
        </div>
    </div>

@endsection

@push('scripts')
    <script src="/js/qrcode.min.js"></script>
    <script>
        const unitTotalSum = {{ $accommodationUnits->sum('price_per_night') }};
        const exclusiveNightly = {{ (float) app(\App\Services\BookingService::class)->exclusiveNightlyRate() }};

        function openHousekeepingModal(meta) {
            const modal = document.getElementById('housekeepingRequestModal');
            const form = document.getElementById('housekeepingRequestForm');
            if (!modal || !form) return;
            form.action = @js(url('/tourist/bookings')) + '/' + meta.id + '/housekeeping';
            document.getElementById('hkBookingRef').textContent = meta.ref || '';
            document.getElementById('hkBookingUnit').textContent = meta.unit || '';
            form.reset();
            const priority = document.getElementById('hk_priority');
            if (priority) priority.value = 'normal';
            modal.classList.remove('hidden');
        }

        function closeHousekeepingModal() {
            const modal = document.getElementById('housekeepingRequestModal');
            if (modal) modal.classList.add('hidden');
        }

        document.getElementById('housekeepingRequestModal')?.addEventListener('click', (e) => {
            if (e.target.id === 'housekeepingRequestModal') closeHousekeepingModal();
        });

        function activityAddonTotal(root) {
            let extra = 0;
            (root || document).querySelectorAll('.js-activity-addon:checked').forEach((box) => {
                extra += Number(box.dataset.price || 0);
            });
            return extra;
        }
        document.addEventListener('change', (event) => {
            if (!event.target.classList.contains('js-activity-addon')) return;
            if (event.target.closest('#modifyBookingModal')) {
                recalculateModifyTotals();
                return;
            }
            calculateBookingTotal();
        });
        let modifyCurrentCost = 0;
        let modifyNightsCount = 1;
        let modifyUnitType = 'room';
        let modifyUnitPrice = 0;

        function selectPaymentMethod(el) {
            (el.closest('form') || document).querySelectorAll('.payment-option').forEach(opt => {
                opt.classList.remove('border-ocean-600', 'bg-ocean-50/40');
                opt.classList.add('border-slate-200');
            });
            el.classList.add('border-ocean-600', 'bg-ocean-50/40');
            el.classList.remove('border-slate-200');
            el.querySelector('input[type="radio"]').checked = true;
            if (typeof showPayPanels === 'function') showPayPanels(el.closest('form'));
        }

        function bookingGuestCap() {
            const select = document.getElementById('bookingUnitSelect');
            return Math.max(1, parseInt(select?.options[select.selectedIndex]?.dataset?.cap || '1', 10) || 1);
        }
        function showBookingGuestNotice(cap) {
            const notice = document.getElementById('bookingGuestsNotice');
            if (!notice) return;
            notice.textContent = 'This room only allows ' + cap + ' guests.';
            notice.classList.remove('hidden');
        }
        function clampBookingGuests() {
            const input = document.getElementById('bookingGuestsCount');
            const hint = document.getElementById('bookingGuestsHint');
            const notice = document.getElementById('bookingGuestsNotice');
            if (!input) return;
            const cap = bookingGuestCap();
            const typed = parseInt(input.value, 10);
            if (Number.isFinite(typed) && typed > cap) {
                showBookingGuestNotice(cap);
            } else if (notice) {
                notice.classList.add('hidden');
            }
            if (hint) hint.textContent = 'This room or cottage allows up to ' + cap + ' guests.';
        }
        function bookingGuestsAllowed() {
            clampBookingGuests();
            const input = document.getElementById('bookingGuestsCount');
            const typed = parseInt(input?.value, 10);
            if (Number.isFinite(typed) && typed > bookingGuestCap()) {
                showBookingGuestNotice(bookingGuestCap());
                return false;
            }
            return true;
        }

        function setBookingStay(type, label) {
            document.getElementById('bookingStayType').value = type;
            const hourly = type === 'hour';
            document.getElementById('bookingHourFields').classList.toggle('hidden', !hourly);
            document.getElementById('bookingHourHint').classList.toggle('hidden', !hourly);
            document.getElementById('bookingCheckOutWrap').classList.toggle('hidden', hourly);
            const checkout = document.getElementById('bookingCheckOutInput');
            checkout.required = !hourly;
            checkout.disabled = hourly;
            document.getElementById('bookingHourStart').disabled = !hourly;
            document.getElementById('bookingHours').disabled = !hourly;
            document.getElementById('bookingDateLabel').textContent = hourly ? 'Date' : 'Check-in Date';
            const group = label.closest('.grid');
            group.querySelectorAll('label').forEach((item) => {
                item.classList.remove('border-ocean-600', 'bg-ocean-50/40');
                item.classList.add('border-slate-200');
            });
            label.classList.add('border-ocean-600', 'bg-ocean-50/40');
            label.classList.remove('border-slate-200');
            calculateBookingTotal();
        }

        function syncBookingNightsOnly() {
            const select = document.getElementById('bookingUnitSelect');
            const hourChoice = document.getElementById('bookingHourChoice');
            if (!select || !hourChoice) return;
            const nightsOnly = select.options[select.selectedIndex]?.dataset?.nightsOnly === '1';
            hourChoice.classList.toggle('hidden', nightsOnly);
            document.getElementById('bookingNightsOnly').classList.toggle('hidden', !nightsOnly);
            if (nightsOnly && document.getElementById('bookingStayType').value === 'hour') {
                const nightChoice = hourChoice.parentElement.querySelector('input[value="night"]');
                nightChoice.checked = true;
                setBookingStay('night', nightChoice.closest('label'));
            }
        }

        async function calculateBookingTotal() {
            syncBookingNightsOnly();
            clampBookingGuests();
            const select = document.getElementById('bookingUnitSelect');
            const unitId = select.value;
            const price = parseFloat(select.options[select.selectedIndex]?.dataset?.price || 0);

            const checkInInput = document.getElementById('bookingDateInput');
            const checkOutInput = document.getElementById('bookingCheckOutInput');

            if (!checkInInput.value) checkInInput.value = '{{ date('Y-m-d') }}';
            if (!checkOutInput.value || checkOutInput.value <= checkInInput.value) {
                const d = new Date(checkInInput.value);
                d.setDate(d.getDate() + 1);
                checkOutInput.value = d.toISOString().split('T')[0];
            }
            checkOutInput.min = checkInInput.value;

            const checkIn = new Date(checkInInput.value);
            const checkOut = new Date(checkOutInput.value);

            let nights = Math.round((checkOut - checkIn) / (1000 * 60 * 60 * 24));
            if (isNaN(nights) || nights < 1) nights = 1;

            const hourly = document.getElementById('bookingStayType')?.value === 'hour';
            const bookedHours = Math.max(1, Math.min(12, parseInt(document.getElementById('bookingHours')?.value || '1', 10) || 1));
            const hourRate = parseFloat(select.options[select.selectedIndex]?.dataset?.hour || 0) || Math.round(price / 12 * 100) / 100;
            document.getElementById('bookingNightsText').textContent = hourly
                ? (bookedHours + (bookedHours === 1 ? ' Hour' : ' Hours'))
                : (nights + (nights === 1 ? ' Night' : ' Nights'));
            const stayTotal = hourly ? hourRate * bookedHours : price * nights;
            const total = stayTotal + activityAddonTotal(document.getElementById('newBookingModal'));
            document.getElementById('bookingEstimatedTotal').textContent = '₱' + total.toLocaleString('en-US', { minimumFractionDigits: 2 });

            // Live conflict verification
            const feedback = document.getElementById('bookingAvailabilityFeedback');
            const icon = document.getElementById('bookingAvailIcon');
            const text = document.getElementById('bookingAvailText');
            const submitBtn = document.getElementById('bookingSubmitBtn');

            if (unitId && checkInInput.value && checkOutInput.value) {
                try {
                    const hourlyStay = document.getElementById('bookingStayType')?.value === 'hour';
                    const hourStart = document.getElementById('bookingHourStart')?.value || '14:00';
                    const hourCount = document.getElementById('bookingHours')?.value || '1';
                    const stayQuery = hourlyStay
                        ? `check_in=${checkInInput.value}&stay_type=hour&hour_start=${hourStart}&hours=${hourCount}`
                        : `check_in=${checkInInput.value}&check_out=${checkOutInput.value}`;
                    const res = await fetch(`/tourist/accommodations/${unitId}/check-availability?${stayQuery}`);
                    const data = await res.json();
                    feedback.classList.remove('hidden');
                    if (data.available) {
                        feedback.className = 'p-3 rounded-xl text-xs flex items-center gap-2 bg-emerald-50 border border-emerald-200 text-emerald-800';
                        icon.className = 'bi bi-check-circle-fill text-emerald-600 text-sm';
                        text.textContent = 'Available. No conflicting reservations for these dates.';
                        submitBtn.disabled = false;
                    } else {
                        feedback.className = 'p-3 rounded-xl text-xs flex items-center gap-2 bg-red-50 border border-red-200 text-red-700';
                        icon.className = 'bi bi-exclamation-octagon-fill text-red-500 text-sm';
                        text.textContent = data.conflict_message || 'This room or cottage is already booked for these dates.';
                        submitBtn.disabled = true;
                    }
                } catch (e) {
                    submitBtn.disabled = false;
                }
            }
        }

        function closeAllModifyDropdowns() {
            ['modifyRoomMenu', 'modifyCottageMenu', 'modifyActivityMenu', 'modifyAddRoomMenu', 'modifyAddCottageMenu', 'modifyPayOnlineMenu'].forEach((id) => {
                document.getElementById(id)?.classList.remove('is-open');
            });
            document.getElementById('modifyPayOnlineBtn')?.setAttribute('aria-expanded', 'false');
        }

        function toggleModifyDropdown(kind) {
            const menuMap = {
                room: 'modifyRoomMenu',
                cottage: 'modifyCottageMenu',
                activity: 'modifyActivityMenu',
                'add-room': 'modifyAddRoomMenu',
                'add-cottage': 'modifyAddCottageMenu',
            };
            const menu = document.getElementById(menuMap[kind] || '');
            const wasOpen = menu && menu.classList.contains('is-open');
            closeAllModifyDropdowns();
            if (menu && !wasOpen) menu.classList.add('is-open');
        }

        function styleModifyUnitButtons() {
            const roomBtn = document.getElementById('modifyRoomBtn');
            const cottageBtn = document.getElementById('modifyCottageBtn');
            const activityBtn = document.getElementById('modifyActivityBtn');
            const addRoomBtn = document.getElementById('modifyAddRoomBtn');
            const addCottageBtn = document.getElementById('modifyAddCottageBtn');
            if (roomBtn) roomBtn.classList.toggle('is-active', modifyUnitType === 'room');
            if (cottageBtn) cottageBtn.classList.toggle('is-active', modifyUnitType === 'cottage');

            const checked = document.querySelectorAll('#modifyActivitiesBlock .js-activity-addon:checked').length;
            if (activityBtn) activityBtn.classList.toggle('is-active', checked > 0);

            const addRooms = document.querySelectorAll('#modifyAddRoomMenu .js-add-unit:checked').length;
            const addCottages = document.querySelectorAll('#modifyAddCottageMenu .js-add-unit:checked').length;
            if (addRoomBtn) addRoomBtn.classList.toggle('is-active', addRooms > 0);
            if (addCottageBtn) addCottageBtn.classList.toggle('is-active', addCottages > 0);
            const toggle = document.getElementById('modifyAddRoomToggle');
            if (toggle) toggle.checked = (addRooms + addCottages) > 0;
        }

        function pickModifyUnit(el, checkboxEl) {
            if (!el) return;
            const id = el.dataset.id;
            const type = el.dataset.type;
            const price = parseFloat(el.dataset.price || 0);
            const label = el.dataset.label || (type === 'cottage' ? 'Cottage' : 'Room');
            const currentId = String(modifyMeta?.unit_id || '');
            const info = modifyUnitAvailability[String(id)];
            if (String(id) !== currentId && info && !info.available) {
                if (checkboxEl) checkboxEl.checked = false;
                alert(info.message || (label + ' is not available for these dates.'));
                return;
            }

            // Sync checkboxes cleanly (single-selected unit with checkbox UI matching Add another room)
            document.querySelectorAll('.modify-change-option .js-change-unit').forEach((cb) => {
                cb.checked = String(cb.value) === String(id);
            });

            modifyUnitType = type;
            modifyUnitPrice = price;
            document.getElementById('modifyNewUnitId').value = id;

            document.getElementById('modifyRoomBtnLabel').textContent = type === 'room' ? label : 'Rooms';
            document.getElementById('modifyCottageBtnLabel').textContent = type === 'cottage' ? label : 'Cottages';
            document.getElementById('modifySelectionHint').textContent =
                'Selected ' + (type === 'cottage' ? 'cottage' : 'room') + ': ' + label + '. Unavailable options stay blurred.';

            styleModifyUnitButtons();
            closeAllModifyDropdowns();
            buildModifyAddRoomMenus();
            recalculateModifyTotals();
        }

        function updateModifyActivityLabel() {
            const boxes = [...document.querySelectorAll('#modifyActivitiesBlock .js-activity-addon:checked')];
            const label = document.getElementById('modifyActivityBtnLabel');
            if (!label) return;
            if (boxes.length === 0) {
                label.textContent = 'Activities';
            } else if (boxes.length === 1) {
                label.textContent = boxes[0].dataset.title || '1 activity';
            } else {
                label.textContent = boxes.length + ' activities';
            }
            styleModifyUnitButtons();
        }

        let modifyMeta = null;
        let modifyFees = { upgrade: 0, extend: 0, refund: 0, addRooms: 0 };
        let modifyExtendOk = true;
        let modifyRescheduleOk = true;
        let modifyAddRoomOk = true;
        let modifyPreviewTimer = null;
        let modifyAvailTimer = null;
        let modifyUnitAvailability = {};

        function peso(n) {
            return '₱' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2 });
        }

        function formatStayDate(iso) {
            if (!iso) return '—';
            const d = new Date(iso + 'T00:00:00');
            if (Number.isNaN(d.getTime())) return iso;
            return String(d.getMonth() + 1).padStart(2, '0') + '/' + String(d.getDate()).padStart(2, '0') + '/' + d.getFullYear();
        }

        function syncModifyStayCard(toggleId, cardId) {
            const on = !!document.getElementById(toggleId)?.checked;
            document.getElementById(cardId)?.classList.toggle('is-on', on);
        }

        let modifyPayStepOpen = false;

        function clearModifySubmitLock() {
            const btn = document.getElementById('modifySubmitBtn');
            if (!btn) return;
            btn.disabled = false;
            btn.removeAttribute('aria-busy');
            btn.classList.remove('is-locked', 'opacity-50');
            btn.querySelectorAll('.spinner-border').forEach((el) => el.remove());
            btn.textContent = modifyPayStepOpen ? 'Pay & confirm' : 'Confirm Change';
        }

        function refreshModifyModal() {
            const meta = modifyMeta && modifyMeta.id ? modifyMeta : null;
            closeAllModifyDropdowns();
            clearModifySubmitLock();
            if (meta) {
                openModifyModal(meta);
                return;
            }
            showModifyEditStep();
            clearModifySubmitLock();
        }

        function closeModifyModal() {
            document.getElementById('modifyBookingModal')?.classList.add('hidden');
            closeAllModifyDropdowns();
            clearModifySubmitLock();
            if (modifyMeta && modifyMeta.id) {
                // Fully reset for the next open without leaving pay-step / Back visible.
                openModifyModal(modifyMeta);
                document.getElementById('modifyBookingModal')?.classList.add('hidden');
            } else {
                showModifyEditStep();
            }
            clearModifySubmitLock();
        }

        function modifyPayDueAmount() {
            return modifyFees.upgrade + modifyFees.extend + modifyFees.reschedule + modifyFees.addRooms;
        }

        function syncModifyCardLastFour() {
            const digits = (document.getElementById('modifyCardNumber')?.value || '').replace(/\D/g, '');
            const field = document.getElementById('modifyCardLastFour');
            if (field) field.value = digits.length >= 4 ? digits.slice(-4) : '';
        }

        function modifyCardReady() {
            const digits = (document.getElementById('modifyCardNumber')?.value || '').replace(/\D/g, '');
            const expiry = (document.getElementById('modifyCardExpiry')?.value || '').trim();
            const cvc = (document.getElementById('modifyCardCvc')?.value || '').replace(/\D/g, '');
            return digits.length >= 12 && digits.length <= 19 && /^\d{2}\/\d{2}$/.test(expiry) && cvc.length >= 3;
        }

        function modifyProofReady(method) {
            const raw = (document.getElementById('modifyPayReference')?.value || '').trim();
            const refOk = method === 'gcash'
                ? /^\d{13}$/.test(raw.replace(/\D/g, ''))
                : /^[A-Za-z0-9][A-Za-z0-9 \-]{4,38}[A-Za-z0-9]$/.test(raw);
            const file = document.getElementById('modifyPayProof')?.files?.[0];
            const type = (file?.type || '').toLowerCase();
            const name = (file?.name || '').toLowerCase();
            const fileOk = !!file && file.size > 0 && file.size <= 5 * 1024 * 1024
                && (type === 'image/jpeg' || type === 'image/png' || type === 'image/webp' || /\.(jpe?g|png|webp)$/.test(name));
            return refOk && fileOk;
        }
        function modifyGcashReady() {
            return modifyProofReady('gcash');
        }

        function renderModifyGcashQr() {
            const details = document.getElementById('modifyPayDetails');
            const canvas = document.getElementById('modifyGcashQrCanvas');
            if (!details) return;
            const method = document.getElementById('modifyPaymentMethod')?.value === 'gotyme' ? 'gotyme' : 'gcash';
            const isGotyme = method === 'gotyme';
            const due = modifyPayDueAmount();
            const number = (isGotyme ? details.dataset.gotymeNumber : details.dataset.gcashNumber) || '';
            const name = (isGotyme ? details.dataset.gotymeName : details.dataset.gcashName) || 'Talisay Beach Resort';
            const base = (details.dataset.scannableBase || window.location.origin).replace(/\/+$/, '');
            const params = new URLSearchParams({
                amount: due.toFixed(2),
                number: number,
                name: name,
                plan: 'full'
            });
            const text = base + '/pay/open/' + method + '?' + params.toString();
            const openBtn = document.getElementById('modifyOpenWalletBtn');
            const openLabel = document.getElementById('modifyOpenWalletLabel');
            if (openBtn) openBtn.href = text;
            if (openLabel) openLabel.textContent = isGotyme ? 'Open GoTyme App' : 'Open GCash App';
            if (!canvas || !window.QRCode) return;
            try {
                if (typeof QRCode.toCanvas === 'function') {
                    QRCode.toCanvas(canvas, text, { width: 168, margin: 1, errorCorrectionLevel: 'M' }, function () { });
                    return;
                }
                const holder = document.createElement('div');
                new QRCode(holder, { text: text, width: canvas.width, height: canvas.height, correctLevel: QRCode.CorrectLevel ? QRCode.CorrectLevel.M : 0 });
                const drawn = holder.querySelector('canvas');
                const ctx = canvas.getContext('2d');
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
                if (drawn) ctx.drawImage(drawn, 0, 0, canvas.width, canvas.height);
            } catch (error) {
                console.warn('Modify QR could not be drawn', error);
            }
        }

        function setModifyPayFieldState(enabledIds, disabledIds) {
            enabledIds.forEach((id) => {
                const el = document.getElementById(id);
                if (el) el.disabled = false;
            });
            disabledIds.forEach((id) => {
                const el = document.getElementById(id);
                if (el) {
                    el.disabled = true;
                    if (el.type === 'file') el.value = '';
                    else if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') el.value = '';
                }
            });
        }

        function syncModifyPaySubmitState() {
            const btn = document.getElementById('modifySubmitBtn');
            const msgBox = document.getElementById('modifyPayValidationMsg');
            const msgText = document.getElementById('modifyPayValidationText');
            if (!btn) return;

            if (!modifyPayStepOpen) {
                btn.disabled = false;
                btn.classList.remove('is-pay-locked');
                msgBox?.classList.add('hidden');
                return;
            }

            const timing = document.getElementById('modifyPaymentTiming')?.value || 'pay_now';
            if (timing === 'pay_later') {
                btn.disabled = false;
                btn.classList.remove('is-pay-locked');
                btn.textContent = 'Confirm (Pay Later)';
                msgBox?.classList.add('hidden');
                return;
            }

            const method = document.getElementById('modifyPaymentMethod')?.value || '';
            let ready = false;
            let reason = 'Select Card, GCash, or GoTyme and complete your payment details to enable Pay & confirm.';

            if (method === 'card') {
                ready = modifyCardReady();
                reason = ready
                    ? 'Card details complete — click Pay & confirm to process payment.'
                    : 'Enter a valid card number (12–19 digits), expiry (MM/YY), and CVC to enable Pay & confirm.';
            } else if (method === 'gcash') {
                ready = modifyProofReady('gcash');
                reason = ready
                    ? 'GCash reference and receipt uploaded — click Pay & confirm to submit.'
                    : 'Enter your 13-digit GCash reference number and upload your receipt screenshot to enable Pay & confirm.';
            } else if (method === 'gotyme') {
                ready = modifyProofReady('gotyme');
                reason = ready
                    ? 'GoTyme reference and receipt uploaded — click Pay & confirm to submit.'
                    : 'Enter your GoTyme reference number and upload your receipt screenshot to enable Pay & confirm.';
            }

            btn.textContent = 'Pay & confirm';
            btn.disabled = !ready;
            btn.classList.toggle('is-pay-locked', !ready);

            if (msgBox && msgText) {
                msgBox.classList.remove('hidden');
                msgText.textContent = reason;
                const icon = msgBox.querySelector('i');
                if (ready) {
                    msgBox.className = 'mb-3 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-semibold text-emerald-800 flex items-start gap-2';
                    if (icon) icon.className = 'bi bi-check-circle-fill mt-0.5 shrink-0';
                } else {
                    msgBox.className = 'mb-3 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs font-semibold text-amber-800 flex items-start gap-2';
                    if (icon) icon.className = 'bi bi-exclamation-circle-fill mt-0.5 shrink-0';
                }
            }
        }

        function setModifyPaymentTiming(timing) {
            const isLater = timing === 'pay_later';
            const timingField = document.getElementById('modifyPaymentTiming');
            const nowBtn = document.getElementById('modifyPayNowChoice');
            const laterBtn = document.getElementById('modifyPayLaterChoice');
            const laterPanel = document.getElementById('modifyPayLaterPanel');
            const onlineWrap = document.getElementById('modifyOnlineMethodWrap');
            const dueLabel = document.getElementById('modifyPayDueLabel');
            const dueNow = document.getElementById('modifyPayDueNow');
            const laterDue = document.getElementById('modifyPayLaterDue');
            const submitBtn = document.getElementById('modifySubmitBtn');
            const due = modifyPayDueAmount();

            if (timingField) {
                timingField.value = isLater ? 'pay_later' : 'pay_now';
                timingField.disabled = false;
            }
            nowBtn?.classList.toggle('is-on', !isLater);
            laterBtn?.classList.toggle('is-on', isLater);
            laterPanel?.classList.toggle('hidden', !isLater);
            onlineWrap?.classList.toggle('hidden', isLater);
            if (laterDue) laterDue.textContent = peso(due);
            if (dueLabel) dueLabel.textContent = isLater ? 'Pay later (at resort)' : 'Pay now';
            if (dueNow) {
                dueNow.textContent = '+' + peso(due);
                dueNow.classList.toggle('text-emerald-600', isLater);
                dueNow.classList.toggle('text-amber-600', !isLater);
            }
            if (submitBtn && modifyPayStepOpen) {
                submitBtn.textContent = isLater ? 'Confirm (Pay Later)' : 'Pay & confirm';
            }
            closeAllModifyDropdowns();
            if (isLater) {
                setModifyPaymentMethod('cash');
            } else {
                const cur = document.getElementById('modifyPaymentMethod')?.value || '';
                setModifyPaymentMethod(cur === 'cash' ? '' : cur);
            }
        }

        function setModifyPaymentMethod(method) {
            const field = document.getElementById('modifyPaymentMethod');
            const onlineBtn = document.getElementById('modifyPayOnlineBtn');
            const onlineLabel = document.getElementById('modifyPayOnlineLabel');
            const onlineHint = document.getElementById('modifyPayOnlineHint');
            const details = document.getElementById('modifyPayDetails');
            const cardPanel = document.getElementById('modifyPayCardPanel');
            const gcashPanel = document.getElementById('modifyPayGcashPanel');
            const qrPanel = document.getElementById('modifyPayQrPanel');
            const proofPanel = document.getElementById('modifyPayProofPanel');
            const gcashMethod = document.getElementById('modifyGcashMethod');
            const due = modifyPayDueAmount();
            const isWallet = method === 'gcash' || method === 'gotyme';
            const isOnline = method === 'card' || isWallet;

            if (field) {
                field.value = method || '';
                field.disabled = !method;
            }
            onlineBtn?.classList.toggle('is-on', isOnline);
            document.querySelectorAll('#modifyPayOnlineMenu [data-online-method]').forEach((item) => {
                item.classList.toggle('is-on', item.getAttribute('data-online-method') === method);
            });

            if (method === 'card') {
                if (onlineLabel) onlineLabel.textContent = 'Card';
                if (onlineHint) onlineHint.innerHTML = 'Online payment · auto-pay to Admin Card <i class="bi bi-chevron-down text-[10px]"></i>';
            } else if (method === 'gcash') {
                if (onlineLabel) onlineLabel.textContent = 'GCash';
                if (onlineHint) onlineHint.innerHTML = 'Online payment · upload receipt <i class="bi bi-chevron-down text-[10px]"></i>';
            } else if (method === 'gotyme') {
                if (onlineLabel) onlineLabel.textContent = 'GoTyme';
                if (onlineHint) onlineHint.innerHTML = 'Online payment · upload receipt <i class="bi bi-chevron-down text-[10px]"></i>';
            } else {
                if (onlineLabel) onlineLabel.textContent = 'Online payment';
                if (onlineHint) onlineHint.innerHTML = 'Choose Card, GCash, or GoTyme <i class="bi bi-chevron-down text-[10px]"></i>';
            }

            details?.classList.toggle('hidden', !isOnline);
            cardPanel?.classList.toggle('hidden', method !== 'card');
            gcashPanel?.classList.toggle('hidden', !isWallet);
            qrPanel?.classList.toggle('hidden', !isWallet);
            proofPanel?.classList.toggle('hidden', !isWallet);

            if (isWallet && details) {
                const isGotyme = method === 'gotyme';
                const accName = (isGotyme ? details.dataset.gotymeName : details.dataset.gcashName) || 'Talisay Beach Resort';
                const accNum = (isGotyme ? details.dataset.gotymeNumber : details.dataset.gcashNumber) || '';
                const kicker = document.getElementById('modifyPayAccountKicker');
                const nameEl = document.getElementById('modifyPayAccountName');
                const numEl = document.getElementById('modifyPayAccountNumber');
                const stepsEl = document.getElementById('modifyPayAccountSteps');
                const qrTitle = document.getElementById('modifyPayQrTitle');
                const qrKicker = document.getElementById('modifyPayQrKicker');
                const qrNum = document.getElementById('modifyPayQrNumber');
                const qrName = document.getElementById('modifyPayQrName');
                if (kicker) kicker.textContent = isGotyme ? 'GoTyme account' : 'GCash account';
                if (nameEl) nameEl.textContent = accName;
                if (numEl) numEl.textContent = accNum;
                if (stepsEl) {
                    stepsEl.innerHTML = isGotyme
                        ? '<li>Open GoTyme and transfer the exact amount to the account above.</li><li>Copy the transaction reference from your GoTyme receipt.</li><li>Upload a screenshot of that receipt, then press Pay &amp; confirm.</li>'
                        : '<li>Open GCash and send the exact amount to the number above.</li><li>Copy the 13-digit reference from your GCash receipt.</li><li>Upload a screenshot of that receipt, then press Pay &amp; confirm.</li>';
                }
                if (qrTitle) qrTitle.textContent = isGotyme ? 'GoTyme QR' : 'GCash QR';
                if (qrKicker) qrKicker.textContent = isGotyme ? 'GoTyme account' : 'GCash number';
                if (qrNum) qrNum.textContent = accNum;
                if (qrName) qrName.textContent = accName;
            }

            document.getElementById('modifyPayCardDue') && (document.getElementById('modifyPayCardDue').textContent = peso(due));
            document.getElementById('modifyPayQrAmount') && (document.getElementById('modifyPayQrAmount').textContent = peso(due));

            const proofCopy = document.getElementById('modifyPayProofCopy');
            const proofRef = document.getElementById('modifyPayReference');
            if (method === 'gcash') {
                if (proofCopy) proofCopy.textContent = 'Enter the 13-digit GCash reference and upload a photo of the receipt.';
                if (proofRef) proofRef.placeholder = 'GCash reference number';
            } else if (method === 'gotyme') {
                if (proofCopy) proofCopy.textContent = 'Enter the GoTyme transaction reference and upload a photo of the receipt.';
                if (proofRef) proofRef.placeholder = 'GoTyme reference number';
            } else {
                if (proofCopy) proofCopy.textContent = 'Enter the transaction reference and upload a photo of the receipt.';
                if (proofRef) proofRef.placeholder = 'Transaction reference number';
            }

            if (isOnline) {
                if (method === 'card') {
                    setModifyPayFieldState(
                        ['modifyCardNumber', 'modifyCardExpiry', 'modifyCardCvc'],
                        ['modifyPayReference', 'modifyPayProof']
                    );
                } else {
                    setModifyPayFieldState(
                        ['modifyPayReference', 'modifyPayProof'],
                        ['modifyCardNumber', 'modifyCardExpiry', 'modifyCardCvc']
                    );
                }
                if (gcashMethod) {
                    gcashMethod.disabled = !isWallet;
                    if (isWallet) gcashMethod.value = 'qr';
                }
                const lastFour = document.getElementById('modifyCardLastFour');
                if (lastFour) lastFour.value = '';
                if (isWallet) renderModifyGcashQr();
            } else {
                setModifyPayFieldState([], ['modifyPayReference', 'modifyPayProof', 'modifyCardNumber', 'modifyCardExpiry', 'modifyCardCvc']);
                if (gcashMethod) gcashMethod.disabled = true;
                const lastFour = document.getElementById('modifyCardLastFour');
                if (lastFour) lastFour.value = '';
            }
            syncModifyPaySubmitState();
        }

        function showModifyEditStep() {
            modifyPayStepOpen = false;
            document.getElementById('modifyPayStep')?.classList.add('hidden');
            document.querySelector('#modifyBookingForm .modify-scroll:not(#modifyPayStep)')?.classList.remove('hidden');
            document.getElementById('modifyPriceDiffBox')?.classList.remove('hidden');
            document.getElementById('modifyBackBtn')?.classList.add('hidden');
            closeAllModifyDropdowns();
            const tf = document.getElementById('modifyPaymentTiming');
            if (tf) { tf.value = 'pay_now'; tf.disabled = true; }
            setModifyPaymentMethod('');
            clearModifySubmitLock();
            const btn = document.getElementById('modifySubmitBtn');
            if (btn) btn.textContent = 'Confirm Change';
            recalculateModifyTotals();
        }

        function showModifyPayStep() {
            modifyPayStepOpen = true;
            const due = modifyPayDueAmount();
            document.getElementById('modifyPayDueTotal').textContent = peso(due);
            document.getElementById('modifyPayDueNow').textContent = '+' + peso(due);
            document.getElementById('modifyPayFeeLines').innerHTML = document.getElementById('modifyFeeLines').innerHTML;
            document.querySelector('#modifyBookingForm .modify-scroll:not(#modifyPayStep)')?.classList.add('hidden');
            document.getElementById('modifyPayStep')?.classList.remove('hidden');
            document.getElementById('modifyPriceDiffBox')?.classList.add('hidden');
            document.getElementById('modifyBackBtn')?.classList.remove('hidden');
            closeAllModifyDropdowns();
            setModifyPaymentTiming('pay_now');
            clearModifySubmitLock();
            const btn = document.getElementById('modifySubmitBtn');
            if (btn) btn.textContent = 'Pay & confirm';
            syncModifyPaySubmitState();
        }

        function handleModifyConfirmClick() {
            const submitBtn = document.getElementById('modifySubmitBtn');
            if (submitBtn && (submitBtn.disabled || submitBtn.classList.contains('is-pay-locked'))) return;
            clearModifySubmitLock();
            const form = document.getElementById('modifyBookingForm');
            if (!form) return;
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
                return;
            }
            const fakeEvent = { preventDefault() { }, target: form };
            if (submitModifyBooking(fakeEvent) !== false) form.submit();
        }

        function openModifyModal(meta) {
            modifyMeta = meta || {};
            modifyFees = { upgrade: 0, extend: 0, reschedule: 0, rescheduleRefund: 0, refund: 0, addRooms: 0 };
            modifyExtendOk = true;
            modifyRescheduleOk = true;
            modifyAddRoomOk = true;
            modifyUnitAvailability = {};
            showModifyEditStep();

            document.getElementById('modifyModalRefHeader').textContent = 'Reference ' + (meta.ref || '');
            document.getElementById('modifyCurrentUnitName').textContent = meta.group_units_label || meta.unit_name || '—';
            document.getElementById('modifyCurrentDates').textContent =
                formatStayDate(meta.check_in) + ' – ' + formatStayDate(meta.check_out)
                + ' · ' + (meta.guests || '—') + ' guests';
            const groupTotal = Number(meta.group_total ?? meta.amount ?? 0);
            document.getElementById('modifyCurrentTotal').textContent = peso(groupTotal);
            document.getElementById('modifyBookingForm').action = `/tourist/bookings/${meta.id}/modify`;

            modifyCurrentCost = parseFloat(meta.amount) || 0;
            modifyNightsCount = parseInt(meta.nights) > 0 ? parseInt(meta.nights) : 1;
            modifyUnitType = (meta.unit_type === 'cottage') ? 'cottage' : 'room';

            const groupUnits = Array.isArray(meta.group_units) ? meta.group_units : [];
            const switcherWrap = document.getElementById('modifyGroupUnitSwitcher');
            const pillsHost = document.getElementById('modifyGroupUnitPills');
            if (switcherWrap && pillsHost) {
                if (groupUnits.length > 1) {
                    switcherWrap.classList.remove('hidden');
                    pillsHost.innerHTML = groupUnits.map((gu, idx) => {
                        const active = String(gu.booking_id) === String(meta.id);
                        return `<button type="button" data-group-unit-idx="${idx}" onclick="selectModifyGroupUnit(${idx})"
                            class="px-3 py-1.5 rounded-xl text-xs font-bold border transition ${active ? 'bg-sky-600 text-white border-sky-600' : 'bg-white text-slate-700 border-slate-200 hover:border-sky-300'}">
                            ${gu.unit_name}${gu.variant ? ' (' + gu.variant + ')' : ''} · ${peso(gu.amount)}
                        </button>`;
                    }).join('');
                } else {
                    switcherWrap.classList.add('hidden');
                    pillsHost.innerHTML = '';
                }
            }

            const showRescheduleCard = !!(meta.can_reschedule || meta.reschedule_eligible_base);
            document.getElementById('modifyChangeSection')?.classList.toggle('hidden', !meta.can_change);
            document.getElementById('modifyAddRoomBlock')?.classList.toggle('hidden', !meta.can_add_room);
            document.getElementById('modifyExtendBlock')?.classList.toggle('hidden', !meta.can_extend);
            document.getElementById('modifyRescheduleBlock')?.classList.toggle('hidden', !showRescheduleCard);
            document.getElementById('modifyStayDateBlock')?.classList.toggle('hidden', !(meta.can_extend || showRescheduleCard));
            const hasAny = !!(meta.can_change || meta.can_add_room || meta.can_extend || meta.can_reschedule);
            document.getElementById('modifyStayOptionsEmpty')?.classList.toggle('hidden', hasAny);

            const resToggle = document.getElementById('modifyRescheduleToggle');
            const resCard = document.getElementById('modifyRescheduleCard');
            const resSub = document.getElementById('modifyRescheduleSubtitle');
            const minDays = Number(meta.reschedule_min_days ?? 3);
            if (resToggle && resCard && resSub) {
                if (meta.can_reschedule) {
                    resToggle.disabled = false;
                    resCard.classList.remove('opacity-60', 'cursor-not-allowed', 'bg-slate-50');
                    resSub.textContent = minDays > 0
                        ? `Change stay dates (at least ${minDays} ${minDays === 1 ? 'day' : 'days'} before check-in)`
                        : 'Change stay dates';
                    resSub.classList.remove('text-rose-600');
                } else {
                    resToggle.disabled = true;
                    resToggle.checked = false;
                    resCard.classList.add('opacity-60', 'cursor-not-allowed', 'bg-slate-50');
                    resSub.textContent = meta.reschedule_blocked_reason || `Only available at least ${minDays} days before check-in.`;
                    resSub.classList.add('text-rose-600');
                }
            }

            const selectedActivities = Array.isArray(meta.activity_ids) ? meta.activity_ids.map(String) : [];
            document.querySelectorAll('#modifyActivitiesBlock .js-activity-addon').forEach((box) => {
                box.checked = selectedActivities.includes(String(box.value));
            });
            updateModifyActivityLabel();

            const option = document.querySelector(`.modify-change-option[data-id="${meta.unit_id}"]`)
                || document.querySelector(`#modifyUnitCatalog .modify-unit-option[data-id="${meta.unit_id}"]`);
            if (option && option.classList.contains('modify-change-option')) {
                pickModifyUnit(option);
            } else {
                document.getElementById('modifyNewUnitId').value = meta.unit_id || '';
                document.getElementById('modifyRoomBtnLabel').textContent = modifyUnitType === 'room' ? (meta.unit_name || 'Rooms') : 'Rooms';
                document.getElementById('modifyCottageBtnLabel').textContent = modifyUnitType === 'cottage' ? (meta.unit_name || 'Cottages') : 'Cottages';
                styleModifyUnitButtons();
            }

            document.getElementById('modifyExtendToggle').checked = false;
            syncModifyStayCard('modifyExtendToggle', 'modifyExtendCard');
            document.getElementById('modifyExtendFields').classList.add('hidden');
            document.getElementById('modifyNewCheckOut').disabled = true;
            document.getElementById('modifyNewCheckOut').value = '';
            document.getElementById('modifyExtendPreview').classList.add('hidden');
            document.getElementById('modifyTransferWrap').classList.add('hidden');
            document.getElementById('modifyTransferCheck').checked = false;
            document.getElementById('modifyConfirmTransfer').value = '0';

            document.getElementById('modifyRescheduleToggle').checked = false;
            syncModifyStayCard('modifyRescheduleToggle', 'modifyRescheduleCard');
            document.getElementById('modifyRescheduleFields').classList.add('hidden');
            document.getElementById('modifyRescheduleCheckIn').disabled = true;
            document.getElementById('modifyRescheduleCheckOut').disabled = true;
            document.getElementById('modifyRescheduleCheckIn').value = '';
            document.getElementById('modifyRescheduleCheckOut').value = '';
            document.getElementById('modifyReschedulePreview').classList.add('hidden');
            modifyFees.reschedule = 0;

            document.getElementById('modifyAddRoomToggle').checked = false;
            document.getElementById('modifyAddRoomPreview').classList.add('hidden');
            document.getElementById('modifyAddRoomBtnLabel').textContent = 'Rooms';
            document.getElementById('modifyAddCottageBtnLabel').textContent = 'Cottages';
            document.querySelectorAll('#modifyBookingForm .js-add-unit').forEach((box) => { box.checked = false; });
            const notes = document.querySelector('#modifyBookingForm textarea[name="modification_notes"]');
            if (notes) notes.value = '';
            setModifyPaymentMethod('');

            if (meta.can_extend && meta.check_out) {
                const checkout = new Date(meta.check_out + 'T00:00:00');
                checkout.setDate(checkout.getDate() + 1);
                const minOut = checkout.toISOString().slice(0, 10);
                const outInput = document.getElementById('modifyNewCheckOut');
                outInput.min = minOut;
            }

            closeAllModifyDropdowns();
            buildModifyAddRoomMenus();
            recalculateModifyTotals();
            clearModifySubmitLock();
            document.getElementById('modifyBookingModal').classList.remove('hidden');
            refreshModifyUnitAvailability();
        }

        function toggleModifyExtend() {
            const on = document.getElementById('modifyExtendToggle').checked;
            if (on && document.getElementById('modifyRescheduleToggle')?.checked) {
                document.getElementById('modifyRescheduleToggle').checked = false;
                toggleModifyReschedule(true);
            }
            syncModifyStayCard('modifyExtendToggle', 'modifyExtendCard');
            document.getElementById('modifyExtendFields').classList.toggle('hidden', !on);
            const input = document.getElementById('modifyNewCheckOut');
            input.disabled = !on;
            if (on && !input.value && input.min) input.value = input.min;
            if (!on) {
                modifyFees.extend = 0;
                modifyExtendOk = true;
                document.getElementById('modifyExtendPreview').classList.add('hidden');
                document.getElementById('modifyTransferWrap').classList.add('hidden');
                document.getElementById('modifyConfirmTransfer').value = '0';
                recalculateModifyTotals();
                return;
            }
            previewModifyExtend();
        }

        function toggleModifyReschedule(skipMutual) {
            const toggleEl = document.getElementById('modifyRescheduleToggle');
            if (!modifyMeta?.can_reschedule) {
                if (toggleEl) toggleEl.checked = false;
                return;
            }
            const on = toggleEl?.checked;
            if (on && !skipMutual && document.getElementById('modifyExtendToggle')?.checked) {
                document.getElementById('modifyExtendToggle').checked = false;
                toggleModifyExtend();
            }
            syncModifyStayCard('modifyRescheduleToggle', 'modifyRescheduleCard');
            document.getElementById('modifyRescheduleFields')?.classList.toggle('hidden', !on);
            const inEl = document.getElementById('modifyRescheduleCheckIn');
            const outEl = document.getElementById('modifyRescheduleCheckOut');
            if (inEl) inEl.disabled = !on;
            if (outEl) outEl.disabled = !on;
            if (!on) {
                modifyFees.reschedule = 0;
                modifyFees.rescheduleRefund = 0;
                modifyRescheduleOk = true;
                if (inEl) inEl.value = '';
                if (outEl) outEl.value = '';
                document.getElementById('modifyReschedulePreview')?.classList.add('hidden');
                recalculateModifyTotals();
                return;
            }
            const tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            const pad2 = (n) => String(n).padStart(2, '0');
            const minIn = `${tomorrow.getFullYear()}-${pad2(tomorrow.getMonth() + 1)}-${pad2(tomorrow.getDate())}`;
            if (inEl) {
                inEl.min = minIn;
                if (!inEl.value) inEl.value = modifyMeta?.check_in || minIn;
            }
            if (outEl) {
                const base = inEl?.value || modifyMeta?.check_in || minIn;
                const next = new Date(base + 'T00:00:00');
                next.setDate(next.getDate() + Math.max(1, modifyNightsCount || 1));
                outEl.min = next.toISOString().slice(0, 10);
                if (!outEl.value) outEl.value = modifyMeta?.check_out || outEl.min;
            }
            previewModifyReschedule();
        }

        async function previewModifyReschedule() {
            const inEl = document.getElementById('modifyRescheduleCheckIn');
            const outEl = document.getElementById('modifyRescheduleCheckOut');
            const box = document.getElementById('modifyReschedulePreview');
            if (!inEl || !outEl || !box || !modifyMeta?.id) return;
            const checkIn = inEl.value;
            const checkOut = outEl.value;
            if (!checkIn || !checkOut) return;
            if (checkOut <= checkIn) {
                modifyRescheduleOk = false;
                modifyFees.reschedule = 0;
                box.classList.remove('hidden');
                box.className = 'mt-2 rounded-xl border border-rose-200 bg-rose-50 p-2.5 text-xs text-rose-800 space-y-1';
                box.innerHTML = '<p class="mb-0 font-bold">Check-out must be after check-in.</p>';
                recalculateModifyTotals();
                return;
            }
            const nights = Math.max(1, Math.round((new Date(checkOut + 'T00:00:00') - new Date(checkIn + 'T00:00:00')) / 86400000));
            const unitId = document.getElementById('modifyNewUnitId')?.value || modifyMeta.unit_id;
            const unitOpt = document.querySelector(`#modifyUnitCatalog .modify-unit-option[data-id="${unitId}"]`);
            const rate = parseFloat(unitOpt?.dataset.price || modifyMeta.price_per_night || 0) || 0;
            const activitiesTotal = activityAddonTotal(document.getElementById('modifyActivitiesBlock'));
            const newTotal = rate * nights + activitiesTotal;
            const diff = Math.round((newTotal - modifyCurrentCost) * 100) / 100;

            box.classList.remove('hidden');
            box.className = 'mt-2 rounded-xl border border-slate-200 bg-slate-50 p-2.5 text-xs text-slate-700 space-y-1';
            box.innerHTML = '<p class="mb-0 font-semibold">Checking availability…</p>';

            try {
                const res = await fetch(`/tourist/accommodations/${unitId}/check-availability?check_in=${encodeURIComponent(checkIn)}&check_out=${encodeURIComponent(checkOut)}&exclude_booking_id=${modifyMeta.id}`);
                const data = await res.json();
                modifyRescheduleOk = !!data.available;
                if (!data.available) {
                    modifyFees.reschedule = 0;
                    box.className = 'mt-2 rounded-xl border border-rose-200 bg-rose-50 p-2.5 text-xs text-rose-800 space-y-1';
                    box.innerHTML = `<p class="mb-0 font-bold">${data.conflict_message || 'Those dates are not available for this room.'}</p>`;
                } else {
                    modifyFees.reschedule = Math.max(0, diff);
                    modifyFees.rescheduleRefund = diff < 0 ? Math.abs(diff) : 0;
                    box.className = 'mt-2 rounded-xl border border-emerald-200 bg-emerald-50 p-2.5 text-xs text-emerald-900 space-y-1';
                    box.innerHTML = `<p class="mb-0 font-bold">Available · ${nights} night${nights === 1 ? '' : 's'}</p>`
                        + `<p class="mb-0">New stay total ${peso(newTotal)}`
                        + (diff > 0 ? ` · due now +${peso(diff)}` : (diff < 0 ? ` · refund −${peso(Math.abs(diff))}` : ' · no price change'))
                        + '</p>';
                }
            } catch (e) {
                modifyRescheduleOk = false;
                modifyFees.reschedule = 0;
                box.className = 'mt-2 rounded-xl border border-rose-200 bg-rose-50 p-2.5 text-xs text-rose-800 space-y-1';
                box.innerHTML = '<p class="mb-0 font-bold">Could not check availability. Try again.</p>';
            }
            recalculateModifyTotals();
        }

        function modifyStayQuery(extra = {}) {
            const params = new URLSearchParams();
            const hourly = (modifyMeta?.stay_type || 'night') === 'hour';
            params.set('check_in', modifyMeta?.check_in || '');
            params.set('check_out', modifyMeta?.check_out || '');
            params.set('stay_type', hourly ? 'hour' : 'night');
            if (hourly) {
                params.set('hour_start', modifyMeta?.hour_start || '');
                params.set('hours', modifyMeta?.hours_count || 1);
            }
            if (modifyMeta?.id) params.set('exclude_booking_id', modifyMeta.id);
            Object.entries(extra).forEach(([k, v]) => {
                if (v !== undefined && v !== null && v !== '') params.set(k, v);
            });
            return params.toString();
        }

        async function refreshModifyUnitAvailability() {
            if (!modifyMeta?.check_in) return;
            clearTimeout(modifyAvailTimer);
            modifyAvailTimer = setTimeout(runModifyUnitAvailability, 80);
        }

        async function runModifyUnitAvailability() {
            const options = [...document.querySelectorAll('#modifyUnitCatalog .modify-unit-option')];
            if (!options.length) return;
            const query = modifyStayQuery();
            const results = await Promise.all(options.map(async (btn) => {
                const id = btn.dataset.id;
                try {
                    const res = await fetch(`/tourist/accommodations/${id}/check-availability?${query}`, {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    const data = await res.json();
                    return { id, available: !!data.available, total: Number(data.total_amount || 0), message: data.conflict_message || '' };
                } catch (_) {
                    return { id, available: false, total: 0, message: 'Could not check availability' };
                }
            }));

            modifyUnitAvailability = {};
            results.forEach((row) => { modifyUnitAvailability[row.id] = row; });
            applyModifyUnitAvailability();
            buildModifyAddRoomMenus();
            recalculateModifyTotals();
        }

        function applyModifyUnitAvailability() {
            const currentId = String(modifyMeta?.unit_id || '');
            document.querySelectorAll('.modify-change-option').forEach((btn) => {
                const id = String(btn.dataset.id || '');
                const info = modifyUnitAvailability[id];
                const isCurrent = id === currentId;
                const available = isCurrent || !info || info.available;
                btn.classList.toggle('is-unavailable', !available);
                const cb = btn.querySelector('.js-change-unit');
                if (cb) cb.disabled = !available;
                btn.disabled = !available;
                btn.title = available ? '' : (info?.message || 'Not available for these dates');
                let badge = btn.querySelector('.mod-badge');
                if (!available) {
                    if (!badge) {
                        badge = document.createElement('small');
                        badge.className = 'mod-badge';
                        badge.style.cssText = 'color:#9f1239;font-weight:800;';
                        btn.appendChild(badge);
                    }
                    badge.textContent = 'Unavailable';
                } else if (badge) {
                    badge.remove();
                }
            });

            const selectedId = document.getElementById('modifyNewUnitId')?.value;
            if (selectedId && selectedId !== currentId) {
                const info = modifyUnitAvailability[String(selectedId)];
                if (info && !info.available) {
                    const fallback = document.querySelector(`.modify-change-option[data-id="${currentId}"]`);
                    if (fallback) pickModifyUnit(fallback);
                }
            }
        }

        function buildModifyAddRoomMenus() {
            const roomMenu = document.getElementById('modifyAddRoomMenu');
            const cottageMenu = document.getElementById('modifyAddCottageMenu');
            if (!roomMenu || !cottageMenu) return;

            const currentId = String(modifyMeta?.unit_id || '');
            const selectedId = String(document.getElementById('modifyNewUnitId')?.value || currentId);
            const groupUnitIds = new Set(
                (Array.isArray(modifyMeta?.group_units) ? modifyMeta.group_units : [])
                    .map((gu) => String(gu.unit_id || ''))
                    .filter(Boolean)
            );
            const previouslyChecked = new Set([...document.querySelectorAll('.js-add-unit:checked')].map((b) => String(b.value)));
            const hourly = (modifyMeta?.stay_type || 'night') === 'hour';

            const fillMenu = (menu, type) => {
                const units = [...document.querySelectorAll('#modifyUnitCatalog .modify-unit-option')]
                    .map((btn) => ({
                        id: String(btn.dataset.id || ''),
                        label: btn.dataset.label || 'Unit',
                        type: btn.dataset.type || 'room',
                        price: parseFloat(btn.dataset.price || 0),
                    }))
                    .filter((u) => u.type === type && u.id && u.id !== currentId && u.id !== selectedId && !groupUnitIds.has(u.id))
                    .filter((u) => !hourly || u.type === 'room');

                menu.innerHTML = '';
                if (!units.length) {
                    menu.innerHTML = '<p class="modify-hint px-3">No ' + (type === 'cottage' ? 'cottages' : 'rooms') + ' available</p>';
                    return;
                }

                units.forEach((unit) => {
                    const info = modifyUnitAvailability[unit.id];
                    const available = !info || info.available;
                    const liveTotal = info?.total != null
                        ? info.total
                        : (hourly ? unit.price : unit.price * modifyNightsCount);

                    const label = document.createElement('label');
                    label.className = 'modify-dd-check' + (available ? '' : ' is-unavailable');
                    label.title = available ? '' : (info?.message || 'Not available for these dates');
                    label.innerHTML = `
                                            <input type="checkbox" class="js-add-unit" name="add_unit_ids[]" value="${unit.id}"
                                                   data-price="${unit.price}" data-total="${liveTotal}" data-label="${unit.label}"
                                                   ${available && previouslyChecked.has(unit.id) ? 'checked' : ''} ${available ? '' : 'disabled'}>
                                            <span>
                                                <strong>${unit.label}</strong><br>
                                                <small>${peso(liveTotal)} · ${available ? 'Available' : 'Unavailable'}</small>
                                            </span>
                                        `;
                    const box = label.querySelector('input');
                    box.addEventListener('change', () => {
                        updateModifyAddRoomPreview();
                        styleModifyUnitButtons();
                        recalculateModifyTotals();
                    });
                    menu.appendChild(label);
                });
            };

            fillMenu(roomMenu, 'room');
            fillMenu(cottageMenu, 'cottage');
            updateModifyAddRoomPreview();
            styleModifyUnitButtons();
        }

        function updateModifyAddRoomPreview() {
            const boxes = [...document.querySelectorAll('.js-add-unit:checked')];
            const preview = document.getElementById('modifyAddRoomPreview');
            modifyFees.addRooms = boxes.reduce((sum, box) => sum + Number(box.dataset.total || 0), 0);
            modifyAddRoomOk = boxes.length > 0;
            const toggle = document.getElementById('modifyAddRoomToggle');
            if (toggle) toggle.checked = boxes.length > 0;

            const roomCount = document.querySelectorAll('#modifyAddRoomMenu .js-add-unit:checked').length;
            const cottageCount = document.querySelectorAll('#modifyAddCottageMenu .js-add-unit:checked').length;
            document.getElementById('modifyAddRoomBtnLabel').textContent = roomCount > 0 ? (roomCount + ' room' + (roomCount > 1 ? 's' : '')) : 'Rooms';
            document.getElementById('modifyAddCottageBtnLabel').textContent = cottageCount > 0 ? (cottageCount + ' cottage' + (cottageCount > 1 ? 's' : '')) : 'Cottages';

            if (!boxes.length) {
                preview?.classList.add('hidden');
                return;
            }
            const names = boxes.map((b) => b.dataset.label || 'Room').join(', ');
            preview.classList.remove('hidden');
            preview.innerHTML = `<p class="mb-0 font-semibold">${boxes.length} extra ${boxes.length === 1 ? 'unit' : 'units'}: ${names}</p>
                                    <p class="mb-0">Additional charge ${peso(modifyFees.addRooms)} for your current stay dates.</p>`;
        }

        async function previewModifyExtend() {
            if (!modifyMeta?.id || !document.getElementById('modifyExtendToggle').checked) return;
            const newOut = document.getElementById('modifyNewCheckOut').value;
            if (!newOut) return;
            const token = document.querySelector('#modifyBookingForm input[name="_token"]')?.value;
            const body = new FormData();
            body.append('_token', token);
            body.append('new_check_out', newOut);
            const unitId = document.getElementById('modifyNewUnitId').value;
            if (unitId) body.append('requested_unit_id', unitId);

            const box = document.getElementById('modifyExtendPreview');
            try {
                const res = await fetch(`/tourist/bookings/${modifyMeta.id}/extend/preview`, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body,
                });
                const data = await res.json();
                box.classList.remove('hidden');
                modifyExtendOk = !!data.available;
                modifyFees.extend = data.available ? Number(data.amount_due || 0) : 0;
                box.className = 'rounded-xl border p-2.5 text-xs space-y-1 ' + (data.available
                    ? 'border-sky-200 bg-sky-50 text-sky-900'
                    : 'border-amber-200 bg-amber-50 text-amber-900');
                box.innerHTML = `<p class="mb-0 font-semibold">${data.message || ''}</p>`
                    + (data.available
                        ? `<p class="mb-0">${data.additional_nights} night(s) · ${peso(data.amount_due)}</p>`
                        : '');

                const transferWrap = document.getElementById('modifyTransferWrap');
                if (data.is_transfer && data.transfer_schedule) {
                    const o = data.transfer_schedule.original;
                    const e = data.transfer_schedule.extension;
                    document.getElementById('modifyTransferText').textContent =
                        `Confirm transfer: ${o.unit} (${o.start} → ${o.end}) then ${e.unit} (${e.start} → ${e.end}).`;
                    transferWrap.classList.remove('hidden');
                    modifyExtendOk = modifyExtendOk && document.getElementById('modifyTransferCheck').checked;
                } else {
                    transferWrap.classList.add('hidden');
                    document.getElementById('modifyTransferCheck').checked = false;
                    document.getElementById('modifyConfirmTransfer').value = '0';
                }
            } catch (e) {
                modifyExtendOk = false;
                modifyFees.extend = 0;
                box.classList.remove('hidden');
                box.className = 'rounded-xl border border-rose-200 bg-rose-50 p-2.5 text-xs';
                box.textContent = 'Could not preview extension.';
            }
            recalculateModifyTotals();
        }

        function selectModifyGroupUnit(idx) {
            const groupUnits = Array.isArray(modifyMeta?.group_units) ? modifyMeta.group_units : [];
            const gu = groupUnits[idx];
            if (!gu) return;
            modifyMeta.id = gu.booking_id;
            modifyMeta.unit_id = gu.unit_id;
            modifyMeta.unit_name = gu.unit_name;
            modifyMeta.unit_type = gu.unit_type;
            modifyMeta.price_per_night = gu.price_per_night;
            modifyMeta.amount = gu.amount;
            modifyCurrentCost = parseFloat(gu.amount) || 0;
            modifyUnitType = (gu.unit_type === 'cottage') ? 'cottage' : 'room';
            document.getElementById('modifyBookingForm').action = `/tourist/bookings/${gu.booking_id}/modify`;

            document.querySelectorAll('#modifyGroupUnitPills [data-group-unit-idx]').forEach((btn) => {
                const active = Number(btn.getAttribute('data-group-unit-idx')) === Number(idx);
                btn.className = `px-3 py-1.5 rounded-xl text-xs font-bold border transition ${active ? 'bg-sky-600 text-white border-sky-600' : 'bg-white text-slate-700 border-slate-200 hover:border-sky-300'}`;
            });

            const opt = document.querySelector(`.modify-change-option[data-id="${gu.unit_id}"]`);
            if (opt) {
                pickModifyUnit(opt);
            } else {
                document.getElementById('modifyNewUnitId').value = gu.unit_id || '';
                document.getElementById('modifyRoomBtnLabel').textContent = modifyUnitType === 'room' ? (gu.unit_name || 'Rooms') : 'Rooms';
                document.getElementById('modifyCottageBtnLabel').textContent = modifyUnitType === 'cottage' ? (gu.unit_name || 'Cottages') : 'Cottages';
                styleModifyUnitButtons();
                buildModifyAddRoomMenus();
                recalculateModifyTotals();
            }
        }

        function recalculateModifyTotals() {
            const activitiesTotal = activityAddonTotal(document.getElementById('modifyActivitiesBlock'));
            const selectedId = document.getElementById('modifyNewUnitId')?.value;
            const selectedOpt = selectedId ? document.querySelector(`.modify-unit-option[data-id="${selectedId}"]`) : null;
            const livePrice = selectedOpt ? parseFloat(selectedOpt.dataset.price || 0) : modifyUnitPrice;
            const liveStay = livePrice * modifyNightsCount;
            const liveTotal = liveStay + activitiesTotal;
            const unitDiff = liveTotal - modifyCurrentCost;

            const rescheduleOn = !!document.getElementById('modifyRescheduleToggle')?.checked;
            if (rescheduleOn) {
                // Reschedule preview already priced the new dates vs current total.
                modifyFees.upgrade = 0;
                modifyFees.refund = modifyFees.rescheduleRefund || 0;
            } else {
                modifyFees.upgrade = unitDiff > 0 ? unitDiff : 0;
                modifyFees.refund = unitDiff < 0 ? Math.abs(unitDiff) : 0;
                modifyFees.reschedule = 0;
                modifyFees.rescheduleRefund = 0;
            }

            if (document.getElementById('modifyExtendToggle')?.checked) {
                const needsTransfer = !document.getElementById('modifyTransferWrap').classList.contains('hidden');
                const confirmed = document.getElementById('modifyTransferCheck').checked;
                document.getElementById('modifyConfirmTransfer').value = (needsTransfer && confirmed) ? '1' : '0';
            }

            updateModifyAddRoomPreview();

            const dueNow = modifyPayDueAmount();
            const groupTotalBase = Number(modifyMeta?.group_total ?? modifyCurrentCost) || modifyCurrentCost;
            const otherUnitsBase = Math.max(0, Math.round((groupTotalBase - modifyCurrentCost) * 100) / 100);
            const displayStay = rescheduleOn
                ? (modifyCurrentCost + modifyFees.reschedule - (modifyFees.rescheduleRefund || 0))
                : liveStay;
            const combinedEst = otherUnitsBase + (rescheduleOn ? displayStay : liveTotal) + modifyFees.extend + modifyFees.addRooms;
            document.getElementById('modifyNewTotalDisplay').textContent = peso(combinedEst);
            document.getElementById('modifyBreakdownHint').textContent =
                'Stay ' + peso(otherUnitsBase + (rescheduleOn ? displayStay : liveStay))
                + (!rescheduleOn && activitiesTotal > 0 ? ' + Activities ' + peso(activitiesTotal) : '')
                + (modifyFees.extend > 0 ? ' + Extension ' + peso(modifyFees.extend) : '')
                + (modifyFees.reschedule > 0 ? ' + Reschedule ' + peso(modifyFees.reschedule) : '')
                + (modifyFees.addRooms > 0 ? ' + Extra rooms ' + peso(modifyFees.addRooms) : '');

            const lines = [];
            if (modifyFees.upgrade > 0) lines.push('Room/activity upgrade: +' + peso(modifyFees.upgrade));
            if (modifyFees.refund > 0) lines.push('Refund: −' + peso(modifyFees.refund));
            if (modifyFees.extend > 0) lines.push('Extension: +' + peso(modifyFees.extend));
            if (modifyFees.reschedule > 0) lines.push('Reschedule: +' + peso(modifyFees.reschedule));
            if (modifyFees.addRooms > 0) lines.push('Extra rooms: +' + peso(modifyFees.addRooms));
            document.getElementById('modifyFeeLines').innerHTML = lines.map(t => `<li>${t}</li>`).join('');

            const diffEl = document.getElementById('modifyDiffAmount');
            const labelEl = document.getElementById('modifyDiffLabel');
            const box = document.getElementById('modifyPriceDiffBox');
            const payHint = document.getElementById('modifyPayHint');
            const submitBtn = document.getElementById('modifySubmitBtn');

            clearModifySubmitLock();
            if (dueNow > 0) {
                labelEl.textContent = 'Due now';
                diffEl.textContent = '+' + peso(dueNow);
                diffEl.className = 'text-xl font-black text-amber-600';
                box.className = 'modify-price-box is-due space-y-2';
                payHint?.classList.remove('hidden');
                if (submitBtn && !modifyPayStepOpen) submitBtn.textContent = 'Confirm Change';
            } else if (modifyFees.refund > 0) {
                labelEl.textContent = 'Refund';
                diffEl.textContent = '−' + peso(modifyFees.refund);
                diffEl.className = 'text-xl font-black text-emerald-600';
                box.className = 'modify-price-box is-refund space-y-2';
                payHint?.classList.add('hidden');
                if (submitBtn && !modifyPayStepOpen) submitBtn.textContent = 'Confirm Change';
            } else {
                labelEl.textContent = 'Due now';
                diffEl.textContent = '₱0.00';
                diffEl.className = 'text-xl font-black text-slate-600';
                box.className = 'modify-price-box is-flat space-y-2';
                payHint?.classList.add('hidden');
                if (submitBtn && !modifyPayStepOpen) submitBtn.textContent = 'Confirm Change';
            }
        }

        function submitModifyBooking(event) {
            const extendOn = document.getElementById('modifyExtendToggle')?.checked;
            const rescheduleOn = document.getElementById('modifyRescheduleToggle')?.checked;
            const unitId = document.getElementById('modifyNewUnitId')?.value;
            const sameUnit = String(unitId) === String(modifyMeta?.unit_id || '');
            const activityChanged = (() => {
                const selected = [...document.querySelectorAll('#modifyActivitiesBlock .js-activity-addon:checked')].map(b => String(b.value)).sort();
                const original = (modifyMeta?.activity_ids || []).map(String).sort();
                return selected.join(',') !== original.join(',');
            })();
            const addCount = document.querySelectorAll('.js-add-unit:checked').length;
            const addRoomOn = addCount > 0;
            const dueNow = modifyPayDueAmount();

            if (!modifyPayStepOpen) {
                if (!extendOn && !rescheduleOn && !addRoomOn && sameUnit && !activityChanged) {
                    event.preventDefault();
                    alert('Change a room/cottage, add another room, update activities, extend, or reschedule the stay.');
                    return false;
                }
                if (extendOn) {
                    const needsTransfer = !document.getElementById('modifyTransferWrap').classList.contains('hidden');
                    if (needsTransfer && !document.getElementById('modifyTransferCheck').checked) {
                        event.preventDefault();
                        alert('Please confirm the accommodation transfer for the extension nights.');
                        return false;
                    }
                    if (!modifyExtendOk) {
                        event.preventDefault();
                        alert('Extension is not available for that date. Choose another check-out date.');
                        return false;
                    }
                }
                if (rescheduleOn) {
                    const checkIn = document.getElementById('modifyRescheduleCheckIn')?.value;
                    const checkOut = document.getElementById('modifyRescheduleCheckOut')?.value;
                    if (!checkIn || !checkOut || checkOut <= checkIn) {
                        event.preventDefault();
                        alert('Choose valid new check-in and check-out dates to reschedule.');
                        return false;
                    }
                    if (!modifyRescheduleOk) {
                        event.preventDefault();
                        alert('Those dates are not available. Pick different dates.');
                        return false;
                    }
                }
                if (addRoomOn && addCount < 1) {
                    event.preventDefault();
                    alert('Select at least one available room or cottage to add.');
                    return false;
                }

                // Stay in this modal and show payment cards when money is due.
                if (dueNow > 0) {
                    event.preventDefault();
                    showModifyPayStep();
                    return false;
                }
            } else {
                const timing = document.getElementById('modifyPaymentTiming')?.value || 'pay_now';
                const method = timing === 'pay_later' ? 'cash' : (document.getElementById('modifyPaymentMethod')?.value || '');
                if (!method) {
                    event.preventDefault();
                    alert('Choose Card, GCash, or GoTyme — or select Pay Later to pay at the resort.');
                    return false;
                }
                if (timing === 'pay_later') {
                    const mf = document.getElementById('modifyPaymentMethod');
                    if (mf) { mf.value = 'cash'; mf.disabled = false; }
                }
                if (['card', 'gcash', 'gotyme'].includes(method)) {
                    if (method === 'card') {
                        if (!modifyCardReady()) {
                            event.preventDefault();
                            alert('Enter a valid card number, expiry (MM/YY), and CVC to pay automatically.');
                            return false;
                        }
                        syncModifyCardLastFour();
                        ['modifyCardNumber', 'modifyCardExpiry', 'modifyCardCvc'].forEach((id) => {
                            const field = document.getElementById(id);
                            if (field) field.value = '';
                        });
                    } else if (!modifyProofReady(method)) {
                        event.preventDefault();
                        alert(method === 'gcash'
                            ? 'Enter the 13-digit GCash reference and upload a receipt screenshot (JPG, PNG, or WEBP, up to 5 MB).'
                            : 'Enter the transaction reference and upload a receipt screenshot (JPG, PNG, or WEBP, up to 5 MB).');
                        return false;
                    }
                }
                document.getElementById('modifyPaymentMethod').disabled = false;
            }

            if (!extendOn) document.getElementById('modifyNewCheckOut').disabled = true;
            if (!rescheduleOn) {
                const inEl = document.getElementById('modifyRescheduleCheckIn');
                const outEl = document.getElementById('modifyRescheduleCheckOut');
                if (inEl) inEl.disabled = true;
                if (outEl) outEl.disabled = true;
            }
            if (!addRoomOn) {
                document.querySelectorAll('.js-add-unit').forEach((box) => { box.disabled = true; });
            }

            return true;
        }

        document.addEventListener('input', (event) => {
            if (event.target.id === 'modifyCardNumber') {
                let digits = event.target.value.replace(/\D/g, '').slice(0, 19);
                event.target.value = digits.replace(/(\d{4})(?=\d)/g, '$1 ').trim();
                syncModifyCardLastFour();
            }
            if (event.target.id === 'modifyCardExpiry') {
                let digits = event.target.value.replace(/\D/g, '').slice(0, 4);
                if (digits.length >= 3) digits = digits.slice(0, 2) + '/' + digits.slice(2);
                event.target.value = digits;
            }
            if (['modifyCardNumber', 'modifyCardExpiry', 'modifyCardCvc', 'modifyPayReference'].includes(event.target.id)) {
                syncModifyPaySubmitState();
            }
        });
        document.addEventListener('change', (event) => {
            if (['modifyPayProof', 'modifyPayReference'].includes(event.target.id)) {
                syncModifyPaySubmitState();
            }
        });

        document.addEventListener('click', (event) => {
            const timingBtn = event.target.closest('[data-modify-timing]');
            if (timingBtn) {
                setModifyPaymentTiming(timingBtn.getAttribute('data-modify-timing'));
                return;
            }

            const onlineBtn = event.target.closest('#modifyPayOnlineBtn');
            if (onlineBtn) {
                const menu = document.getElementById('modifyPayOnlineMenu');
                const willOpen = !menu?.classList.contains('is-open');
                closeAllModifyDropdowns();
                if (willOpen) {
                    menu?.classList.add('is-open');
                    onlineBtn.setAttribute('aria-expanded', 'true');
                    if (!['card', 'gcash', 'gotyme'].includes(document.getElementById('modifyPaymentMethod')?.value || '')) {
                        document.getElementById('modifyPayOnlineBtn')?.classList.add('is-on');
                    }
                }
                return;
            }

            const onlinePick = event.target.closest('#modifyPayOnlineMenu [data-online-method]');
            if (onlinePick) {
                setModifyPaymentMethod(onlinePick.getAttribute('data-online-method'));
                closeAllModifyDropdowns();
                return;
            }

            if (!event.target.closest('[data-modify-dd]')) {
                closeAllModifyDropdowns();
            }
        });

        function openSpecialBookingModal() {
            calculateSpecialTotal();
            document.getElementById('specialBookingModal').classList.remove('hidden');
        }

        function calculateSpecialTotal() {
            const checkIn = new Date(document.getElementById('specialCheckIn').value);
            const checkOut = new Date(document.getElementById('specialCheckOut').value);

            let days = Math.round((checkOut - checkIn) / (1000 * 60 * 60 * 24));
            if (isNaN(days) || days < 1) days = 1;

            document.getElementById('specialDurationText').textContent = days + (days === 1 ? ' Night' : ' Nights');
            const nightly = exclusiveNightly > 0 ? exclusiveNightly : unitTotalSum;
            const total = nightly * days;
            document.getElementById('specialCalculatedTotal').textContent = '₱' + total.toLocaleString('en-US', { minimumFractionDigits: 2 });
        }

        function openCancelModal(bookingId, refNo, refundNote, refundAmt, paidAmt) {
            const form = document.getElementById('cancelBookingForm');
            form.action = '/tourist/bookings/' + bookingId + '/cancel';
            document.getElementById('cancelBookingRef').textContent = refNo || '';
            document.getElementById('cancelRefundNote').textContent = refundNote || 'The room or cottage is released for other guests.';
            document.getElementById('cancellation_reason').value = '';
            const payoutBox = document.getElementById('cancelPayoutFields');
            const fmWrap = document.getElementById('cancelForceMajeureWrap');
            const rAmt = Number(refundAmt || 0);
            const pAmt = Number(paidAmt || 0);
            if (payoutBox) payoutBox.classList.toggle('hidden', rAmt <= 0);
            if (fmWrap) {
                const cb = fmWrap.querySelector('input[type="checkbox"]');
                if (cb) { cb.checked = false; cb.dataset.refundAmt = String(rAmt); }
                fmWrap.classList.toggle('hidden', !(pAmt > 0 && rAmt <= 0));
            }
            document.getElementById('cancelBookingModal').classList.remove('hidden');
        }

        function openUploadModal(paymentId) {
            const form = document.getElementById('uploadProofForm');
            form.action = `/tourist/payments/${paymentId}/upload-proof`;
            document.getElementById('uploadProofModal').classList.remove('hidden');
        }

        function previewUpload(event) {
            const reader = new FileReader();
            reader.onload = function () {
                const preview = document.getElementById('uploadPreview');
                preview.src = reader.result;
                document.getElementById('uploadPreviewWrap').classList.remove('hidden');
            };
            reader.readAsDataURL(event.target.files[0]);
        }

        document.addEventListener('DOMContentLoaded', function () {
            calculateBookingTotal();
            document.querySelectorAll('[data-hold-countdown]').forEach((el) => {
                const expires = Date.parse(el.dataset.expiresAt || '');
                const label = el.querySelector('[data-hold-label]');
                if (!expires || !label) return;
                const tick = () => {
                    const left = Math.max(0, Math.floor((expires - Date.now()) / 1000));
                    label.textContent = Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0');
                };
                tick();
                setInterval(tick, 1000);
            });
        });
    </script>
@endpush