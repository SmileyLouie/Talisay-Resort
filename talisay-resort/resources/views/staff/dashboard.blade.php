@extends('layouts.app')

@section('title', 'Staff Dashboard - Talisay Smart Tourism')

@section('content')
@php
    $knownModules = collect($assignedModules)
        ->filter(fn ($key) => isset($moduleRegistry[$key]))
        ->values();
@endphp

<div class="res-head">
    <div class="d-flex align-items-start gap-3">
        @if($staff->avatar)
            <img src="{{ '/storage/' . ltrim($staff->avatar, '/') }}" alt="{{ $staff->name }}" class="rounded-3 object-fit-cover border" style="width:3.25rem;height:3.25rem;">
        @else
            <div class="rounded-3 bg-ocean-800 text-white d-flex align-items-center justify-content-center fw-bold" style="width:3.25rem;height:3.25rem;font-size:1.25rem;">
                {{ strtoupper(substr($staff->name, 0, 1)) }}
            </div>
        @endif
        <div>
            <h1>Welcome back, {{ $staff->name }}</h1>
            <p class="mb-1">
                {{ $staff->staff_id ?? 'STAFF' }}
                · {{ $staff->position ?? 'Resort Staff Member' }}
                · {{ $staff->department ?? 'Resort Operations' }}
            </p>
            <p class="mb-0 text-slate-500" style="font-size:.85rem;">
                Duty: {{ ucfirst(str_replace('_', ' ', $staff->duty_status ?? 'available')) }}
                · {{ $staff->accountStatusLabel() }}
            </p>
        </div>
    </div>
    <div class="res-head-actions">
        @if($staff->hasModuleAccess('housekeeping'))
            <a href="{{ route('housekeeping.index') }}" class="btn-ocean btn-sm"><i class="bi bi-broom"></i> Housekeeping</a>
        @endif
        @if($staff->hasModuleAccess('bookings'))
            <a href="{{ route('bookings.index') }}" class="btn-ocean btn-sm"><i class="bi bi-calendar-check"></i> Bookings</a>
            <a href="{{ route('bookings.checkins') }}" class="rpt-chip"><i class="bi bi-door-open"></i> Check-In &amp; Out</a>
        @endif
        @if($staff->hasModuleAccess('payments'))
            <a href="{{ route('payments.index') }}" class="rpt-chip"><i class="bi bi-credit-card"></i> Payments</a>
            <a href="{{ route('refunds.index') }}" class="rpt-chip"><i class="bi bi-arrow-counterclockwise"></i> Refunds @if(($paymentStats['pending_refunds'] ?? 0) > 0)<span class="badge rounded-pill bg-warning text-dark ms-1">{{ $paymentStats['pending_refunds'] }}</span>@endif</a>
        @endif
        @if($staff->hasModuleAccess('activities'))
            <a href="{{ route('activities.manage') }}" class="rpt-chip"><i class="bi bi-water"></i> Activities</a>
        @endif
    </div>
</div>

@if(session('success'))
<div class="alert alert-success d-flex align-items-center gap-2 mb-4" role="alert">
    <i class="bi bi-check-circle"></i>
    <div class="flex-grow-1">{{ session('success') }}</div>
    <button type="button" class="btn-close" onclick="this.parentElement.remove()" aria-label="Dismiss"></button>
</div>
@endif

@if(session('error'))
<div class="alert alert-danger d-flex align-items-center gap-2 mb-4" role="alert">
    <i class="bi bi-shield-x"></i>
    <div class="flex-grow-1">{{ session('error') }}</div>
    <button type="button" class="btn-close" onclick="this.parentElement.remove()" aria-label="Dismiss"></button>
</div>
@endif

<div class="mb-4 d-flex flex-wrap align-items-center gap-2">
    <span class="text-uppercase text-slate-400 fw-bold" style="font-size:.7rem;letter-spacing:.06em;">Assigned modules</span>
    @forelse($knownModules as $modKey)
        @php $modInfo = $moduleRegistry[$modKey]; @endphp
        <span class="rpt-chip"><i class="bi {{ $modInfo['icon'] }}"></i> {{ $modInfo['name'] }}</span>
    @empty
        <span class="text-slate-500" style="font-size:.8rem;">No modules assigned. Access is limited to the staff dashboard and profile.</span>
    @endforelse
</div>

@if($staff->hasModuleAccess('housekeeping') && isset($hkStats))
<div class="dash-group mb-4">
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-2">
        <div>
            <h2 class="dash-group-title mb-0">Housekeeping floor</h2>
            <p class="mb-0 text-slate-500" style="font-size:.8rem;">Your assigned tasks, dirty rooms, and guest requests.</p>
        </div>
        <div class="res-head-actions">
            <a href="{{ route('housekeeping.index', ['tab' => 'map']) }}" class="rpt-chip"><i class="bi bi-map"></i> Map</a>
            <a href="{{ route('housekeeping.index', ['tab' => 'tasks']) }}" class="rpt-chip">Task board</a>
        </div>
    </div>

    <div class="unit-stats dash-stats">
        <div>
            <span>My open tasks</span>
            <strong class="{{ ($hkStats['my_open_tasks'] ?? 0) > 0 ? 'is-warn' : 'is-good' }}">{{ $hkStats['my_open_tasks'] }}</strong>
            <em>Assigned to you</em>
        </div>
        <div>
            <span>Needs cleaning</span>
            <strong class="{{ ($hkStats['needs_cleaning'] ?? 0) > 0 ? 'is-warn' : '' }}">{{ $hkStats['needs_cleaning'] }}</strong>
            <em>Dirty / requested</em>
        </div>
        <div>
            <span>Pending requests</span>
            <strong class="{{ ($hkStats['pending_requests'] ?? 0) > 0 ? 'is-warn' : '' }}">{{ $hkStats['pending_requests'] }}</strong>
            <em>Awaiting assign</em>
        </div>
        <div>
            <span>Done today</span>
            <strong class="{{ ($hkStats['completed_tasks_today'] ?? 0) > 0 ? 'is-good' : '' }}">{{ $hkStats['completed_tasks_today'] }}</strong>
            <em>Completed / inspected</em>
        </div>
    </div>
</div>

<section class="rpt-panel mb-4">
    <div class="rpt-panel-head">
        <div>
            <h2>My housekeeping tasks</h2>
            <p>Open cleaning and inspection work on your board.</p>
        </div>
        <a href="{{ route('housekeeping.index', ['tab' => 'tasks']) }}" class="rpt-chip">Open board</a>
    </div>
    <div class="table-responsive">
        <table class="table-clean">
            <thead>
                <tr>
                    <th>Task</th>
                    <th>Unit</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse(($hkTasks ?? collect()) as $task)
                <tr>
                    <td>
                        <strong>{{ $task->task_code }}</strong>
                        <div class="text-slate-500" style="font-size:.75rem;">{{ $task->title }}</div>
                    </td>
                    <td>{{ $task->unit?->unit_number ?? '—' }}</td>
                    <td class="text-capitalize">{{ $task->priority }}</td>
                    <td class="text-capitalize">{{ str_replace('_', ' ', $task->status) }}</td>
                    <td class="text-end">
                        <a href="{{ route('housekeeping.index', ['tab' => 'tasks', 'task' => $task->id]) }}" class="pay-link">Open</a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="text-center text-slate-400 py-4">No open housekeeping tasks assigned to you.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endif

@if($staff->hasModuleAccess('bookings'))
<div class="dash-group mb-4">
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-2">
        <div>
            <h2 class="dash-group-title mb-0">Booking operations</h2>
            <p class="mb-0 text-slate-500" style="font-size:.8rem;">Today’s reservations, pending confirms, and recent schedule.</p>
        </div>
        <div class="res-head-actions">
            @if($staff->hasPermission('bookings', 'create'))
                <a href="{{ route('bookings.index') }}" class="btn-ocean btn-sm"><i class="bi bi-plus-circle"></i> New booking</a>
            @endif
            <a href="{{ route('bookings.index') }}" class="rpt-chip">View all</a>
        </div>
    </div>

    <div class="unit-stats dash-stats">
        <div>
            <span>Today’s Arrivals</span>
            <strong>{{ $bookingStats['today_count'] }}</strong>
            <em><a href="{{ route('bookings.index', ['today' => 'arrivals']) }}" class="pay-link">{{ ph_date(now(), 'm/d/Y') }} · view arrivals</a></em>
        </div>
        <div>
            <span>Pending Approval</span>
            <strong class="{{ $bookingStats['pending_count'] > 0 ? 'is-warn' : '' }}">{{ $bookingStats['pending_count'] }}</strong>
            <em><a href="{{ route('bookings.index', ['status' => 'pending']) }}" class="pay-link">Waiting for approval</a></em>
        </div>
        <div>
            <span>Checked In</span>
            <strong class="{{ $bookingStats['checked_in'] > 0 ? 'is-good' : '' }}">{{ $bookingStats['checked_in'] }}</strong>
            <em><a href="{{ route('bookings.checkins', ['tab' => 'checked_in']) }}" class="pay-link">Currently in-house</a></em>
        </div>
        <div>
            <span>Expected Guests Today</span>
            <strong>{{ $bookingStats['total_guests'] }}</strong>
            <em><a href="{{ route('bookings.checkins') }}" class="pay-link">Open Check-In &amp; Out</a></em>
        </div>
    </div>
</div>

<section class="rpt-panel mb-4">
    <div class="rpt-panel-head">
        <div>
            <h2>Recent Bookings</h2>
            <p>{{ ph_date(now(), 'm/d/Y') }} · newest reservations for quick front-desk follow-up.</p>
        </div>
        <div class="res-head-actions">
            <a href="{{ route('bookings.checkins') }}" class="rpt-chip">Check-In &amp; Out</a>
            <a href="{{ route('bookings.index') }}" class="rpt-chip">Bookings</a>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table-clean">
            <thead>
                <tr>
                    <th>Ref #</th>
                    <th>Guest</th>
                    <th>Room / Cottage</th>
                    <th>Check-in</th>
                    <th>Check-out</th>
                    <th>Guests</th>
                    <th>Status</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recentReservations as $b)
                @php
                    $stRef = $b->displayReference();
                    $stUnits = $b->isSpecialResort() ? 'Full Resort' : $b->groupUnitsLabel();
                    $stVariants = $b->isSpecialResort() ? 'Exclusive' : $b->groupVariantsLabel();
                @endphp
                <tr>
                    <td class="font-monospace fw-semibold text-sky-700">{{ $stRef }}</td>
                    <td>
                        <div class="fw-semibold">{{ $b->guest_name ?? $b->user?->name ?? 'Guest' }}</div>
                        @if($b->guest_contact)
                            <div class="res-note">{{ $b->guest_contact }}</div>
                        @endif
                    </td>
                    <td>
                        <span class="fw-semibold">{{ $stUnits }}</span>
                        <div class="res-note">{{ $stVariants ?: ($b->accommodationUnit?->type_label ?? '—') }}</div>
                    </td>
                    <td>{{ ph_date($b->checkInDate()) }}</td>
                    <td>{{ ph_date($b->checkOutDate()) }}</td>
                    <td>
                        <span>{{ $b->groupGuestsCount() }}</span>
                        @if($b->guests && $b->guests->isNotEmpty())
                            <div class="res-note">{{ $b->guests->count() }} listed</div>
                        @endif
                    </td>
                    <td>
                        <span class="res-status res-status-{{ $b->displayStage() }}">{{ __($b->listStageLabel()) }}</span>
                    </td>
                    <td class="text-end">
                        <a href="{{ route('bookings.index', ['search' => $stRef]) }}" class="pay-link">View</a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="text-center text-slate-400 py-4">No bookings recorded yet.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endif

@if($staff->hasModuleAccess('payments'))
<div class="dash-group mb-4">
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-2">
        <div>
            <h2 class="dash-group-title mb-0">Payment verification</h2>
            <p class="mb-0 text-slate-500" style="font-size:.8rem;">GCash proofs, cash collections, and today’s totals.</p>
        </div>
        <div class="res-head-actions">
            <a href="{{ route('payments.index') }}" class="rpt-chip">View all payments</a>
            <a href="{{ route('refunds.index') }}" class="rpt-chip">Refunds queue</a>
        </div>
    </div>

    <div class="unit-stats dash-stats">
        <div>
            <span>Pending Proofs</span>
            <strong class="{{ $paymentStats['pending_count'] > 0 ? 'is-warn' : '' }}">{{ $paymentStats['pending_count'] }}</strong>
            <em><a href="{{ route('payments.index', ['status' => 'pending']) }}" class="pay-link">Awaiting verification</a></em>
        </div>
        <div>
            <span>Verified Today</span>
            <strong class="{{ $paymentStats['verified_today'] > 0 ? 'is-good' : '' }}">{{ $paymentStats['verified_today'] }}</strong>
            <em>Marked successful today</em>
        </div>
        <div>
            <span>Today’s Collections</span>
            <strong>₱{{ number_format($paymentStats['today_collected'], 2) }}</strong>
            <em>Verified revenue today</em>
        </div>
        <div>
            <span>Pending Refunds</span>
            <strong class="{{ ($paymentStats['pending_refunds'] ?? 0) > 0 ? 'is-warn' : '' }}">{{ $paymentStats['pending_refunds'] ?? 0 }}</strong>
            <em><a href="{{ route('refunds.index', ['status' => 'pending']) }}" class="pay-link">Open refunds queue</a></em>
        </div>
    </div>
</div>

<section class="rpt-panel mb-4">
    <div class="rpt-panel-head">
        <div>
            <h2>Payment queue</h2>
            <p>Pending GCash / cash proofs waiting for review.</p>
        </div>
        <span class="rpt-chip {{ $paymentStats['pending_count'] > 0 ? 'is-warn' : '' }}">{{ $paymentStats['pending_count'] }} awaiting</span>
    </div>
    <div class="table-responsive">
        <table class="table-clean">
            <thead>
                <tr>
                    <th>Booking ref</th>
                    <th>Payer / guest</th>
                    <th>Amount</th>
                    <th>Method</th>
                    <th>Receipt proof</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($pendingPayments as $p)
                <tr>
                    <td class="font-monospace fw-semibold text-sky-700">{{ $p->booking?->displayReference() }}</td>
                    <td>{{ $p->booking?->guest_name ?? $p->booking?->user?->name ?? 'Guest' }}</td>
                    <td class="fw-semibold">₱{{ number_format($p->chargeAmount(), 2) }}</td>
                    <td class="text-uppercase">{{ $p->gateway ?? $p->payment_channel ?? 'GCash' }}</td>
                    <td>
                        @php $pendingClaimCount = $p->booking?->discountClaims?->where('verification_status', 'pending')->count() ?? 0; @endphp
                        @if($p->proofUrl())
                            <a href="{{ $p->proofUrl() }}" target="_blank" class="pay-link"><i class="bi bi-image"></i> View receipt</a>
                        @endif
                        @if($p->guestReference())
                            <div class="res-note font-monospace">Ref: {{ $p->guestReference() }}</div>
                        @endif
                        @if($pendingClaimCount > 0)
                            <div class="mt-1">
                                <a href="{{ route('payments.show', $p->id) }}" class="pay-link">
                                    <i class="bi bi-person-vcard"></i> {{ $pendingClaimCount }} {{ $pendingClaimCount === 1 ? 'discount ID' : 'discount IDs' }} pending
                                </a>
                            </div>
                        @elseif($p->booking?->discountProofUrl())
                            <div class="mt-1">
                                <a href="{{ $p->booking->discountProofUrl() }}" target="_blank" rel="noopener" class="pay-link">
                                    <i class="bi bi-person-vcard"></i> View discount ID
                                </a>
                                @if($p->booking->discount_holder_name || $p->booking->discount_id_number)
                                    <span class="res-note">({{ trim(($p->booking->discount_holder_name ?? '').' '.($p->booking->discount_id_number ? '#'.$p->booking->discount_id_number : '')) }})</span>
                                @endif
                            </div>
                        @endif
                        @if(!$p->proofUrl() && !$p->guestReference() && $pendingClaimCount === 0 && !$p->booking?->discountProofUrl())
                            <span class="text-slate-400">Waiting for guest proof</span>
                        @endif
                    </td>
                    <td class="text-end">
                        <a href="{{ route('payments.show', $p->id) }}" class="btn-ocean btn-sm">Verify</a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="text-center text-slate-400 py-4">No pending payments in queue.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endif

@if($staff->hasModuleAccess('accommodations') && isset($units))
<div class="dash-group mb-4">
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-2">
        <div>
            <h2 class="dash-group-title mb-0">Rooms &amp; cottages</h2>
            <p class="mb-0 text-slate-500" style="font-size:.8rem;">Availability glance across resort units.</p>
        </div>
        <div class="res-head-actions">
            <a href="{{ route('accommodations.index') }}" class="rpt-chip">Rooms</a>
            <a href="{{ route('accommodations.cottages') }}" class="rpt-chip">Cottages</a>
        </div>
    </div>

    @if(isset($unitStats))
    <div class="unit-stats dash-stats mb-3">
        <div>
            <span>Total units</span>
            <strong>{{ $unitStats['total'] }}</strong>
        </div>
        <div>
            <span>Available</span>
            <strong class="is-good">{{ $unitStats['available'] }}</strong>
        </div>
        <div>
            <span>Occupied</span>
            <strong class="{{ $unitStats['occupied'] > 0 ? 'is-warn' : '' }}">{{ $unitStats['occupied'] }}</strong>
        </div>
    </div>
    @endif

    <div class="unit-stats unit-stats-variants">
        @foreach($units as $unit)
        @php
            $uStatus = $unit->effectiveStatus();
            $uStatusText = $unit->statusLabel();
            $uStatusClass = $uStatus === 'available' ? 'text-emerald-600' : ($uStatus === 'under_maintenance' ? 'text-amber-600' : 'text-rose-600');
        @endphp
        <div>
            <span>{{ $unit->unit_number }}</span>
            <strong style="font-size:1rem;">{{ $unit->variant_label ?: ucfirst($unit->unit_type) }}</strong>
            <em class="{{ $uStatusClass }}">{{ $uStatusText }}</em>
            <div class="text-slate-500 mt-1" style="font-size:.73rem;line-height:1.3;">{{ $unit->partyLabel() }}</div>
        </div>
        @endforeach
    </div>
</div>
@endif

@if($staff->hasModuleAccess('reviews') && isset($pendingReviews))
<section class="rpt-panel mb-4">
    <div class="rpt-panel-head">
        <div>
            <h2>Recent guest reviews</h2>
            <p>Latest ratings. Open the feedback hub to moderate comments.</p>
        </div>
        <a href="{{ route('reviews.index') }}" class="rpt-chip">Feedback hub</a>
    </div>
    <div class="table-responsive">
        <table class="table-clean">
            <thead>
                <tr>
                    <th>Guest</th>
                    <th>Rating</th>
                    <th>Comment</th>
                    <th>When</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($pendingReviews as $rev)
                <tr>
                    <td class="fw-semibold">{{ $rev->user?->name ?? 'Guest' }}</td>
                    <td>
                        <span class="text-amber-500">
                            @for($i = 1; $i <= 5; $i++)
                                <i class="bi bi-star{{ $i <= $rev->rating ? '-fill' : '' }}"></i>
                            @endfor
                        </span>
                    </td>
                    <td>{{ \Illuminate\Support\Str::limit($rev->comment, 80) }}</td>
                    <td>{{ $rev->created_at->diffForHumans() }}</td>
                    <td class="text-end">
                        <form method="POST" action="{{ route('reviews.approve', $rev->id) }}" class="d-inline">
                            @csrf @method('PUT')
                            <button type="submit" class="btn-ocean btn-sm">Approve</button>
                        </form>
                        <form method="POST" action="{{ route('reviews.reject', $rev->id) }}" class="d-inline">
                            @csrf @method('PUT')
                            <button type="submit" class="btn-secondary-clean btn-sm">Reject</button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="text-center text-slate-400 py-4">No reviews to show right now.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endif

@endsection
