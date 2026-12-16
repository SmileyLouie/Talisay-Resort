@extends('layouts.app')

@section('title', __('Dashboard') . ' - Talisay Smart Tourism')

@push('head-scripts')
    <script src="{{ asset('vendor/chart/chart.umd.min.js') }}"></script>
@endpush

@section('content')
    @php
        $revenueHasData = collect($revenueTrends)->sum('total') > 0;
        $occupancyHasData = collect($occupancyData)->contains(fn($day) => (float) $day['utilization'] > 0);
        $sentimentHasData = $reviewCount > 0;
        $ratingColors = [5 => '#10b981', 4 => '#0ea5e9', 3 => '#f59e0b', 2 => '#f97316', 1 => '#f43f5e'];
    @endphp

    <div class="res-head">
        <div>
            <h1>{{ __('Dashboard') }}</h1>
        </div>
    </div>

    <div class="dash-boards" style="grid-template-columns: 1fr;">
        <div class="dash-group dash-board" data-live-region="dash-today">
            <h2 class="dash-group-title">{{ __('Today') }} <small>{{ ph_date(now(), 'l, m/d/Y') }}</small></h2>
            <div class="unit-stats dash-stats">
                <div>
                    <span>{{ __('Arrivals') }}</span>
                    <strong data-dash="arrivals">{{ $todayStats['to_arrive'] }}</strong>
                    <em><a href="{{ route('bookings.index', ['today' => 'arrivals']) }}"
                            class="pay-link">{{ __(':left to arrive', ['left' => $todayStats['to_arrive']]) }}</a></em>
                </div>
                <div>
                    <span>{{ __('Check-outs') }}</span>
                    <strong data-dash="departures">{{ $todayStats['to_checkout'] }}</strong>
                    <em><a href="{{ route('bookings.checkins', ['tab' => 'due_out', 'scope' => 'today']) }}"
                            class="pay-link">{{ __(':left to check out', ['left' => $todayStats['to_checkout']]) }}</a></em>
                </div>
                <div>
                    <span>{{ __('Checked In') }}</span>
                    <strong data-dash="in-house">{{ $todayStats['in_house'] }}</strong>
                    <em><a href="{{ route('bookings.checkins', ['tab' => 'checked_in', 'scope' => 'today']) }}"
                            class="pay-link">{{ __(':count checked in', ['count' => $todayStats['in_house']]) }}</a></em>
                </div>
                <div>
                    <span>{{ __('New Bookings') }}</span>
                    <strong data-dash="new-bookings">{{ $todayStats['new'] }}</strong>
                    <em><a href="{{ route('bookings.index', ['status' => 'pending']) }}"
                            class="pay-link">{{ __(':count pending approval', ['count' => $pendingCount]) }}</a></em>
                </div>
            </div>
        </div>
    </div>

    <div class="dash-tables">
        <section class="rpt-panel">
            <div class="rpt-panel-head">
                <div>
                    <h2>{{ __('Bookings') }} & {{ __('Payments') }}</h2>
                    <p>{{ __('The 5 newest bookings with the payment recorded for each one.') }}</p>
                </div>
                <div class="res-head-actions">
                    <a href="{{ route('bookings.index') }}" class="rpt-chip">{{ __('Bookings') }}</a>
                    <a href="{{ route('payments.index') }}" class="rpt-chip">{{ __('Payments') }}</a>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table-clean" id="bookingFeedTable">
                    <thead>
                        <tr>
                            <th>{{ __('Ref') }}</th>
                            <th>{{ __('Guest') }}</th>
                            <th>{{ __('Room/Cottage') }}</th>
                            <th>{{ __('In') }}</th>
                            <th>{{ __('Out') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Type') }}</th>
                            <th>{{ __('Amount') }}</th>
                            <th>{{ __('Method') }}</th>
                            <th>{{ __('Payment') }}</th>
                        </tr>
                    </thead>
                    <tbody data-live-region="dash-bookings">
                        @forelse($recentBookings as $booking)
                            @php
                                $hourIn = $hourOut = null;
                                if ($booking->isHourly() && $booking->hour_start) {
                                    [$hourIn, $hourOut] = $booking->stayWindow();
                                }
                                $payment = $booking->payment;
                                $payStatusLabels = ['pending' => __('Pending'), 'success' => __('Paid'), 'failed' => __('Failed'), 'refunded' => __('Refunded')];
                                $balanceDue = $booking->balanceDue();
                            @endphp
                            <tr class="booking-row {{ $payment && $payment->status === 'pending' ? 'pay-row-pending' : '' }}"
                                data-id="{{ $booking->id }}">
                                @php
                                    $dashSiblings = $booking->groupSiblings();
                                    $dashIsMulti = $dashSiblings->count() > 1;
                                    $dashUnitsLabel = $booking->groupUnitsLabel();
                                    $dashVariantsLabel = $booking->groupVariantsLabel();
                                    $dashGroupTotal = $booking->groupTotalAmount();
                                @endphp
                                <td>
                                    <button type="button" class="dash-cell-trigger" data-dash-modal="booking" data-booking-id="{{ $booking->id }}" title="{{ __('View booking details') }}">
                                        <span class="res-ref">{{ $booking->displayReference() }}</span>
                                        @if($dashIsMulti)
                                            <div class="res-note">{{ $dashSiblings->count() }} Units</div>
                                        @endif
                                    </button>
                                </td>
                                <td>
                                    <button type="button" class="dash-cell-trigger" data-dash-modal="guest" data-booking-id="{{ $booking->id }}" title="{{ __('View guest details') }}">
                                        <span class="res-guest">{{ $booking->guest_name }}</span>
                                        @if($booking->guest_contact)
                                            <div class="res-note">{{ $booking->guest_contact }}</div>
                                        @elseif($booking->user?->email)
                                            <div class="res-note">{{ $booking->user->email }}</div>
                                        @endif
                                    </button>
                                </td>
                                <td>
                                    @if(!$booking->isSpecialResort() && $booking->accommodation_unit_id)
                                        <button type="button" class="dash-cell-trigger" data-dash-modal="unit" data-unit-id="{{ $booking->accommodation_unit_id }}" data-booking-id="{{ $booking->id }}" title="{{ __('View unit info & full booked dates') }}">
                                            <span class="dash-unit-link">{{ $dashUnitsLabel }}</span>
                                            <div class="res-note">{{ $dashVariantsLabel }}</div>
                                        </button>
                                    @else
                                        <button type="button" class="dash-cell-trigger" data-dash-modal="booking" data-booking-id="{{ $booking->id }}" title="{{ __('View exclusive booking details') }}">
                                            <span class="dash-unit-link">{{ __('Full resort') }}</span>
                                        </button>
                                    @endif
                                </td>
                                <td>
                                    <button type="button" class="dash-cell-trigger" data-dash-modal="booking" data-booking-id="{{ $booking->id }}" title="{{ __('View stay schedule') }}">
                                        {{ ph_date($hourIn ?? $booking->checkInDate()) }}
                                        @if($hourIn)
                                            <div class="res-note">{{ ph_date($hourIn, 'g:i A') }}</div>
                                        @endif
                                    </button>
                                </td>
                                <td>
                                    <button type="button" class="dash-cell-trigger" data-dash-modal="booking" data-booking-id="{{ $booking->id }}" title="{{ __('View stay schedule') }}">
                                        {{ ph_date($hourOut ?? $booking->checkOutDate()) }}
                                        @if($hourOut)
                                            <div class="res-note">{{ ph_date($hourOut, 'g:i A') }}</div>
                                        @endif
                                    </button>
                                </td>
                                <td>
                                    <button type="button" class="dash-cell-trigger" data-dash-modal="booking" data-booking-id="{{ $booking->id }}" title="{{ __('View booking status & details') }}">
                                        <span class="res-status res-status-{{ $booking->displayStage() }}">{{ __($booking->listStageLabel()) }}</span>
                                    </button>
                                </td>
                                <td>
                                    @if($booking->isSpecialResort())
                                        <span class="res-exclusive">{{ __('Exclusive') }}</span>
                                    @else
                                        {{ $booking->isHourly() ? __('Hourly') : __('Nightly') }}
                                    @endif
                                </td>
                                <td class="res-money">
                                    @php
                                        $dashDet = $dashboardBookingDetails[(string) $booking->id] ?? null;
                                        $dashPaid = $dashDet ? (float) $dashDet['amount_paid'] : ($booking->payment ? $booking->payment->groupAmountCollected() : $booking->amountReceived());
                                        $dashTotal = $dashDet ? (float) $dashDet['total_amount'] : $booking->groupTotalAmount();
                                        $dashRefAmt = $dashDet ? (float) ($dashDet['refunded_amount'] ?? 0) : 0.0;
                                        $dashOverAmt = $dashDet ? (float) ($dashDet['overpaid_amount'] ?? 0) : 0.0;
                                    @endphp
                                    <button type="button" class="dash-cell-trigger" data-dash-modal="payment" data-booking-id="{{ $booking->id }}" title="{{ __('View full payment breakdown') }}">
                                        <span>₱{{ number_format($dashTotal, 2) }}</span>
                                        @if($dashRefAmt > 0)
                                            <div class="res-note">₱{{ number_format($dashRefAmt, 2) }} {{ __('refunded') }}</div>
                                        @elseif($dashOverAmt > 0.005)
                                            <div class="res-note text-indigo-700">+₱{{ number_format($dashOverAmt, 2) }} {{ __('credit') }}</div>
                                        @elseif($balanceDue > 0 && $dashPaid > 0 && $booking->status !== \App\Models\Booking::STATUS_CANCELLED)
                                            <div class="res-note">₱{{ number_format($dashPaid, 2) }} {{ __('paid') }} ·
                                                <span class="res-due">₱{{ number_format($balanceDue, 2) }} {{ __('due') }}</span></div>
                                        @endif
                                    </button>
                                </td>
                                <td>
                                    @if($payment)
                                        <button type="button" class="dash-cell-trigger" data-dash-modal="payment" data-booking-id="{{ $booking->id }}" title="{{ __('View payment details') }}">
                                            <span class="pay-method">
                                                <i class="bi {{ $paymentMethodIcons[$payment->gateway] ?? 'bi-credit-card' }}"></i>
                                                {{ $paymentMethodNames[$payment->gateway] ?? \Illuminate\Support\Str::headline((string) $payment->gateway) }}
                                            </span>
                                        </button>
                                    @else
                                        <span class="res-note">—</span>
                                    @endif
                                </td>
                                <td>
                                    <button type="button" class="dash-cell-trigger" data-dash-modal="payment" data-booking-id="{{ $booking->id }}" title="{{ __('View payment status & receipt') }}">
                                        @if($dashDet && !empty($dashDet['payment_exists']))
                                            <span class="res-status pay-status-{{ $dashDet['payment_class'] }}">{{ $dashDet['payment_status'] }}</span>
                                        @elseif($payment)
                                            <span class="res-status pay-status-{{ $payment->status }}">{{ $payStatusLabels[$payment->status] ?? ucfirst((string) $payment->status) }}</span>
                                        @else
                                            <span class="res-note">—</span>
                                        @endif
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="dash-empty">{{ __('No reservations yet.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <script type="application/json" id="dashBookingDetailsData" data-live-region="dash-booking-details">{!! json_encode($dashboardBookingDetails ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
    <script type="application/json" id="dashUnitDetailsData" data-live-region="dash-unit-details">{!! json_encode($dashboardUnitDetails ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>

    <style>
        .dash-cell-trigger {
            background: transparent;
            border: 0;
            padding: 2px 4px;
            margin: -2px -4px;
            border-radius: 7px;
            text-align: left;
            color: inherit;
            font: inherit;
            cursor: pointer;
            display: inline-block;
            transition: background 0.15s ease, color 0.15s ease;
        }
        .dash-cell-trigger:hover {
            background: rgba(2, 132, 199, 0.08);
        }
        .dash-cell-trigger:hover .res-ref,
        .dash-cell-trigger:hover .res-guest,
        .dash-cell-trigger:hover .dash-unit-link {
            color: #0284c7;
            text-decoration: underline;
            text-underline-offset: 2px;
        }
        .dash-unit-link {
            font-weight: 700;
            color: #0f172a;
        }
        .dash-detail-dialog {
            max-width: 720px;
            margin: 1.25rem auto;
            height: calc(100vh - 2.5rem);
            display: flex;
            align-items: center;
        }
        .dash-detail-content {
            width: 100%;
            max-height: calc(100vh - 2.5rem);
            display: flex;
            flex-direction: column;
            overflow: hidden;
            border-radius: 16px !important;
            border: 1px solid #e2e8f0;
        }
        .dash-detail-head {
            flex-shrink: 0;
            padding: 18px 22px 14px;
            border-bottom: 1px solid #eef2f7;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
        }
        .dash-detail-tabs {
            display: flex;
            gap: 6px;
            padding: 10px 22px;
            border-bottom: 1px solid #eef2f7;
            background: #f8fafc;
            flex-shrink: 0;
            flex-wrap: wrap;
        }
        .dash-detail-tab {
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #475569;
            font-size: 12px;
            font-weight: 600;
            padding: 5px 12px;
            border-radius: 999px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.15s ease;
        }
        .dash-detail-tab.is-active {
            background: #0284c7;
            border-color: #0284c7;
            color: #ffffff;
        }
        .dash-detail-body {
            flex: 1 1 auto;
            min-height: 0;
            overflow-y: auto;
            padding: 18px 22px;
        }
        .dash-detail-foot {
            flex-shrink: 0;
            padding: 14px 22px;
            border-top: 1px solid #eef2f7;
            background: #ffffff;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
        }
        .dash-kv-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px 16px;
            margin-bottom: 16px;
        }
        .dash-kv-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 11px 14px;
        }
        .dash-kv-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
            margin-bottom: 3px;
        }
        .dash-kv-value {
            font-size: 13.5px;
            font-weight: 700;
            color: #0f172a;
            word-break: break-word;
        }
        .dash-kv-sub {
            font-size: 11.5px;
            color: #64748b;
            margin-top: 2px;
        }
        .dash-section-title {
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #475569;
            margin: 14px 0 8px;
        }
        .dash-sched-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12.5px;
        }
        .dash-sched-table th {
            text-align: left;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
            padding: 8px 10px;
            border-bottom: 1px solid #e2e8f0;
            background: #f8fafc;
        }
        .dash-sched-table td {
            padding: 9px 10px;
            border-bottom: 1px solid #f1f5f9;
            color: #1e293b;
            vertical-align: middle;
        }
        .dash-pill-list {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .dash-pill {
            font-size: 11.5px;
            font-weight: 600;
            padding: 3px 10px;
            border-radius: 999px;
            background: #f0f9ff;
            color: #0369a1;
            border: 1px solid #bae6fd;
        }
        .dash-proof-img {
            max-width: 100%;
            max-height: 240px;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
            object-fit: contain;
            background: #f8fafc;
        }
        @media (max-width: 600px) {
            .dash-kv-grid { grid-template-columns: 1fr; }
        }
        html[data-theme="dark"] .dash-unit-link { color: #e2e8f0; }
        html[data-theme="dark"] .dash-detail-content { background: #181f28; border-color: #2c3440; }
        html[data-theme="dark"] .dash-detail-head,
        html[data-theme="dark"] .dash-detail-foot { border-color: #2c3440; background: #181f28; }
        html[data-theme="dark"] .dash-detail-tabs { background: #131820; border-color: #2c3440; }
        html[data-theme="dark"] .dash-detail-tab { background: #1a222d; border-color: #334155; color: #cbd5e1; }
        html[data-theme="dark"] .dash-detail-tab.is-active { background: #0284c7; border-color: #0284c7; color: #fff; }
        html[data-theme="dark"] .dash-kv-card { background: #131820; border-color: #2c3440; }
        html[data-theme="dark"] .dash-kv-value { color: #f1f5f9; }
        html[data-theme="dark"] .dash-sched-table th { background: #131820; border-color: #2c3440; color: #94a3b8; }
        html[data-theme="dark"] .dash-sched-table td { border-color: #232b36; color: #e2e8f0; }
        html[data-theme="dark"] .dash-pill { background: rgba(14, 165, 233, 0.14); color: #7dd3fc; border-color: rgba(56, 189, 248, 0.3); }
    </style>

    <div class="modal fade" id="dashDetailModal" tabindex="-1" aria-labelledby="dashDetailModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered dash-detail-dialog">
            <div class="modal-content dash-detail-content">
                <div class="dash-detail-head">
                    <div>
                        <h5 class="modal-title mb-0 font-bold" id="dashDetailModalTitle">Details</h5>
                        <p class="fm-lead mb-0 text-xs mt-0.5" id="dashDetailModalSub"></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="dash-detail-body" id="dashDetailBody"></div>
                <div class="dash-detail-foot">
                    <div class="flex flex-wrap gap-2" id="dashDetailActions"></div>
                    <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Close') }}</button>
                </div>
            </div>
        </div>
    </div>

    <div class="rpt-grid">
        <section class="rpt-panel">
            <div class="rpt-panel-head">
                <div>
                    <h2>{{ __('Revenue') }}</h2>
                    <p>{{ __('Money received in the last 6 months, by the day it was confirmed.') }}</p>
                </div>
                <span class="rpt-chip">PHP</span>
            </div>
            <div class="rpt-chart">
                @if($revenueHasData)
                    <canvas id="revenueChart" aria-label="{{ __('Revenue') }}"></canvas>
                @else
                    <div class="rpt-empty">
                        <i class="bi bi-graph-up-arrow"></i>
                        <p>{{ __('No confirmed payments in the last 6 months.') }}</p>
                    </div>
                @endif
            </div>
        </section>

        <section class="rpt-panel">
            <div class="rpt-panel-head">
                <div>
                    <h2>{{ __('Occupancy') }}</h2>
                    <p>{{ __('Share of rooms and cottages booked for the next 7 days.') }}</p>
                </div>
                <span class="rpt-chip">%</span>
            </div>
            <div class="rpt-chart">
                @if($occupancyHasData)
                    <canvas id="occupancyChart" aria-label="{{ __('Occupancy') }}"></canvas>
                @else
                    <div class="rpt-empty">
                        <i class="bi bi-bar-chart-line"></i>
                        <p>{{ __('No rooms or cottages are in use this week.') }}</p>
                    </div>
                @endif
            </div>
        </section>

        <section class="rpt-panel">
            <div class="rpt-panel-head">
                <div>
                    <h2>{{ __('Bookings per room & cottage') }}</h2>
                    <p>{{ __('Upcoming and completed stays. Click a slice to open that room or cottage.') }}</p>
                </div>
                <div class="rpt-switch" role="group" aria-label="{{ __('Show rooms or cottages') }}">
                    <button type="button" data-unit-type="room" aria-pressed="true">{{ __('Rooms') }}</button>
                    <button type="button" data-unit-type="cottage" aria-pressed="false">{{ __('Cottages') }}</button>
                </div>
            </div>
            <script type="application/json" id="unitChartData"
                data-live-region="unit-chart">{!! json_encode($unitChart, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
            <div class="rpt-chart rpt-chart-ring">
                <canvas id="accommodationsChart" aria-label="{{ __('Bookings per room & cottage') }}"></canvas>
                <div class="rpt-empty" id="unitChartEmpty" hidden>
                    <i class="bi bi-pie-chart"></i>
                    <p>{{ __('No bookings yet.') }}</p>
                </div>
            </div>
            <ul class="rpt-legend" id="unitChartLegend"></ul>
        </section>

        <section class="rpt-panel">
            <div class="rpt-panel-head">
                <div>
                    <h2>{{ __('Guest feedback') }}</h2>
                    <p>{{ __('Approved reviews only.') }}</p>
                </div>
            </div>
            <div class="rpt-chart rpt-chart-ring">
                @if($sentimentHasData)
                    <canvas id="sentimentChart" aria-label="{{ __('Guest feedback') }}"></canvas>
                @else
                    <div class="rpt-empty">
                        <i class="bi bi-chat-heart"></i>
                        <p>{{ __('No approved reviews yet.') }}</p>
                    </div>
                @endif
            </div>
            @if($sentimentHasData)
                <ul class="rpt-legend">
                    @foreach($ratingColors as $stars => $color)
                        <li><i style="background:{{ $color }}"></i><span>{{ $stars }} {{ $stars === 1 ? __('star') : __('stars') }}
                                ({{ $sentimentData[$stars] ?? 0 }})</span></li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        const chartDark = document.documentElement.getAttribute('data-theme') === 'dark';
        const chartGrid = chartDark ? '#2c3440' : '#f1f5f9';
        const chartTick = chartDark ? '#a3adba' : '#64748b';
        const chartEdge = chartDark ? '#1c232d' : '#ffffff';
        const chartLegend = chartDark ? '#e7edf5' : '#334155';

        const occupancyCanvas = document.getElementById('occupancyChart');
        if (occupancyCanvas) {
            new Chart(occupancyCanvas.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: {{ Js::from($occupancyData->pluck('date')) }},
                    datasets: [{
                        label: @json(__('Occupancy')),
                        data: {{ Js::from($occupancyData->pluck('utilization')) }},
                        backgroundColor: 'rgba(14, 165, 233, 0.75)',
                        borderColor: '#0284c7',
                        borderWidth: 1.5,
                        borderRadius: 8,
                        hoverBackgroundColor: '#0ea5e9'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        y: {
                            beginAtZero: true,
                            max: 100,
                            ticks: { color: chartTick, callback: v => v + '%' },
                            grid: { color: chartGrid }
                        },
                        x: { ticks: { color: chartTick }, grid: { display: false } }
                    }
                }
            });
        }

        const revenueCanvas = document.getElementById('revenueChart');
        if (revenueCanvas) {
            const revenueCtx = revenueCanvas.getContext('2d');
            const revGradient = revenueCtx.createLinearGradient(0, 0, 0, 200);
            revGradient.addColorStop(0, 'rgba(14, 165, 233, 0.35)');
            revGradient.addColorStop(1, 'rgba(14, 165, 233, 0.0)');
            new Chart(revenueCtx, {
                type: 'line',
                data: {
                    labels: {{ Js::from(collect($revenueTrends)->pluck('month')) }},
                    datasets: [{
                        label: @json(__('Revenue')),
                        data: {{ Js::from(collect($revenueTrends)->pluck('total')) }},
                        backgroundColor: revGradient,
                        borderColor: '#0284c7',
                        borderWidth: 2.5,
                        pointBackgroundColor: '#0ea5e9',
                        pointBorderColor: chartEdge,
                        pointBorderWidth: 2,
                        pointRadius: 4,
                        tension: 0.35,
                        fill: true
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function (context) {
                                    return '₱' + Number(context.parsed.y).toLocaleString('en-US', { minimumFractionDigits: 2 });
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: { color: chartGrid },
                            ticks: { color: chartTick, callback: v => '₱' + Number(v).toLocaleString() }
                        },
                        x: { ticks: { color: chartTick }, grid: { display: false } }
                    }
                }
            });
        }

        const accommodationsCanvas = document.getElementById('accommodationsChart');
        if (accommodationsCanvas) {
            const unitPalette = ['#0284c7', '#f97316', '#10b981', '#8b5cf6', '#ec4899', '#06b6d4', '#eab308', '#ef4444',
                '#84cc16', '#6366f1', '#f59e0b', '#14b8a6', '#f43f5e', '#a855f7', '#22c55e', '#3b82f6'];
            const unitColor = i => unitPalette[i] || 'hsl(' + ((i * 47) % 360) + ', 65%, 52%)';
            const unitLegend = document.getElementById('unitChartLegend');
            const unitEmpty = document.getElementById('unitChartEmpty');
            const unitSwitch = document.querySelectorAll('.rpt-switch [data-unit-type]');
            const emptyText = { room: @json(__('No room bookings yet.')), cottage: @json(__('No cottage bookings yet.')) };
            let unitType = localStorage.getItem('dashboardUnitType') === 'cottage' ? 'cottage' : 'room';
            let units = [];
            let slices = [];

            const unitChart = new Chart(accommodationsCanvas.getContext('2d'), {
                type: 'pie',
                data: { labels: [], datasets: [{ data: [], backgroundColor: [], borderColor: chartEdge }] },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                title: items => {
                                    const unit = slices[items[0].dataIndex];
                                    return unit ? unit.label + ' · ' + unit.variant : '';
                                },
                                label: context => {
                                    const unit = slices[context.dataIndex];
                                    return [
                                        @json(__('Upcoming')) + ': ' + unit.upcoming,
                                        @json(__('Stayed')) + ': ' + unit.stayed,
                                        @json(__('Cancelled')) + ': ' + unit.cancelled
                                    ];
                                },
                                footer: () => @json(__('Click to open'))
                            }
                        }
                    },
                    onHover: (event, elements) => {
                        event.native.target.style.cursor = elements.length ? 'pointer' : 'default';
                    },
                    onClick: (event, elements) => {
                        const unit = elements.length ? slices[elements[0].index] : null;
                        if (unit && unit.url) window.location.href = unit.url;
                    }
                }
            });

            const renderUnits = () => {
                unitSwitch.forEach(btn => btn.setAttribute('aria-pressed', String(btn.dataset.unitType === unitType)));
                unitEmpty.querySelector('p').textContent = emptyText[unitType];
                units = JSON.parse(document.getElementById('unitChartData')?.textContent || '[]')
                    .filter(u => u.type === unitType)
                    .map((u, i) => ({ ...u, total: u.upcoming + u.stayed, color: unitColor(i) }));
                slices = units.filter(u => u.total > 0);

                const dataset = unitChart.data.datasets[0];
                unitChart.data.labels = slices.map(u => u.label);
                dataset.data = slices.map(u => u.total);
                dataset.backgroundColor = slices.map(u => u.color);
                dataset.borderWidth = slices.length > 1 ? 2 : 0;
                unitChart.update();

                accommodationsCanvas.hidden = slices.length === 0;
                unitEmpty.hidden = slices.length > 0;

                unitLegend.replaceChildren(...units.map(u => {
                    const li = document.createElement('li');
                    const link = document.createElement('a');
                    const swatch = document.createElement('i');
                    const text = document.createElement('span');
                    link.href = u.url;
                    link.title = u.label + ' · ' + u.variant;
                    swatch.style.background = u.color;
                    text.textContent = u.label + ' (' + u.total + ')';
                    link.append(swatch, text);
                    li.append(link);
                    return li;
                }));
            };

            unitSwitch.forEach(btn => btn.addEventListener('click', () => {
                unitType = btn.dataset.unitType;
                localStorage.setItem('dashboardUnitType', unitType);
                renderUnits();
            }));

            renderUnits();
            document.addEventListener('live-region-updated', (event) => {
                if (event.detail?.name === 'unit-chart') renderUnits();
            });
        }

        const sentimentCanvas = document.getElementById('sentimentChart');
        if (sentimentCanvas) {
            const sentimentData = {{ Js::from($sentimentData) }};
            const ratingColors = {{ Js::from($ratingColors) }};
            const sentimentSlices = [5, 4, 3, 2, 1].map(function (stars) {
                return {
                    label: stars + (stars === 1 ? ' star' : ' stars'),
                    value: Number(sentimentData[stars] || 0),
                    color: ratingColors[stars]
                };
            }).filter(function (slice) { return slice.value > 0; });
            new Chart(sentimentCanvas.getContext('2d'), {
                type: 'pie',
                data: {
                    labels: sentimentSlices.map(function (slice) { return slice.label; }),
                    datasets: [{
                        data: sentimentSlices.map(function (slice) { return slice.value; }),
                        backgroundColor: sentimentSlices.map(function (slice) { return slice.color; }),
                        borderWidth: sentimentSlices.length > 1 ? 2 : 0,
                        borderColor: chartEdge
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false }
                    }
                }
            });
        }

        ['booking-created', 'booking-updated'].forEach(function (name) {
            window.addEventListener(name, function () {
                document.dispatchEvent(new CustomEvent('live-refresh-now'));
            });
        });

        (function () {
            const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            const peso = (n) => '₱' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

            function readJson(id) {
                try {
                    return JSON.parse(document.getElementById(id)?.textContent || '{}') || {};
                } catch (e) {
                    return {};
                }
            }

            function renderDashModal(mode, bookingId, unitId) {
                const bookings = readJson('dashBookingDetailsData');
                const units = readJson('dashUnitDetailsData');
                const b = bookingId ? bookings[String(bookingId)] : null;
                const uId = unitId || (b ? b.unit_id : null);
                const u = uId ? units[String(uId)] : null;

                const titleEl = document.getElementById('dashDetailModalTitle');
                const subEl = document.getElementById('dashDetailModalSub');
                const bodyEl = document.getElementById('dashDetailBody');
                const actionsEl = document.getElementById('dashDetailActions');

                if (mode === 'unit' && u) {
                    titleEl.textContent = `${u.unit_number} — ${u.unit_type} (${u.variant_label})`;
                    subEl.textContent = `Status: ${u.status_label} · Max ${u.max_occupancy} guests · ${peso(u.price_per_night)} / night`;

                    const amenitiesHtml = (u.amenities && u.amenities.length)
                        ? `<div class="dash-section-title">Amenities</div><div class="dash-pill-list">${u.amenities.map(a => `<span class="dash-pill">${esc(a)}</span>`).join('')}</div>`
                        : '';

                    const rowsHtml = (u.bookings && u.bookings.length)
                        ? u.bookings.map(item => `
                            <tr>
                                <td><a href="${esc(item.booking_url)}" class="pay-link font-bold">${esc(item.ref)}</a></td>
                                <td>${esc(item.guest_name)}<div class="text-[11px] text-slate-400">${item.guests_count} guest${item.guests_count === 1 ? '' : 's'}</div></td>
                                <td><strong>${esc(item.check_in)}</strong>${item.time_range ? `<div class="text-[11px] text-slate-400">${esc(item.time_range)}</div>` : ''}</td>
                                <td><strong>${esc(item.check_out)}</strong></td>
                                <td><span class="res-status res-status-${esc(item.status_stage)}">${esc(item.status_label)}</span></td>
                                <td class="font-semibold">${peso(item.total_amount)}</td>
                            </tr>`).join('')
                        : `<tr><td colspan="6" class="text-center text-slate-400 py-3">No active or upcoming bookings for this unit.</td></tr>`;

                    bodyEl.innerHTML = `
                        <div class="dash-kv-grid">
                            <div class="dash-kv-card">
                                <div class="dash-kv-label">Unit & Variant</div>
                                <div class="dash-kv-value">${esc(u.unit_number)} · ${esc(u.variant_label)}</div>
                                <div class="dash-kv-sub">${esc(u.unit_type)} · ${esc(u.status_label)}</div>
                            </div>
                            <div class="dash-kv-card">
                                <div class="dash-kv-label">Rates & Capacity</div>
                                <div class="dash-kv-value">${peso(u.price_per_night)} / night</div>
                                <div class="dash-kv-sub">${u.hourly_rate ? (peso(u.hourly_rate) + ' / hour · ') : ''}Up to ${u.max_occupancy} guests</div>
                            </div>
                        </div>
                        ${amenitiesHtml}
                        <div class="dash-section-title">All Booked Dates for ${esc(u.unit_number)} (${u.bookings?.length || 0})</div>
                        <div class="table-responsive">
                            <table class="dash-sched-table">
                                <thead>
                                    <tr>
                                        <th>Ref</th>
                                        <th>Guest</th>
                                        <th>Check-in</th>
                                        <th>Check-out</th>
                                        <th>Status</th>
                                        <th>Amount</th>
                                    </tr>
                                </thead>
                                <tbody>${rowsHtml}</tbody>
                            </table>
                        </div>`;

                    actionsEl.innerHTML = `
                        <a href="${esc(u.manage_url)}" class="btn-ocean" style="font-size:12.5px;padding:7px 14px;">
                            <i class="bi bi-door-open"></i> <span>Open ${esc(u.unit_number)}</span>
                        </a>`;
                    return;
                }

                if (mode === 'guest' && b) {
                    titleEl.textContent = `Guest — ${b.guest_name}`;
                    subEl.textContent = `Booking ${b.ref} · ${b.guests_count} guest${b.guests_count === 1 ? '' : 's'}`;

                    const partyText = (b.adults || b.children)
                        ? `${b.adults || 0} adult${(b.adults || 0) === 1 ? '' : 's'}${b.children ? ', ' + b.children + ' child' + (b.children === 1 ? '' : 'ren') : ''}`
                        : `${b.guests_count} guest${b.guests_count === 1 ? '' : 's'}`;

                    const reqHtml = b.special_requests
                        ? `<div class="dash-section-title">Special Requests / Notes</div><div class="dash-kv-card text-xs">${esc(b.special_requests)}</div>`
                        : '';

                    bodyEl.innerHTML = `
                        <div class="dash-kv-grid">
                            <div class="dash-kv-card">
                                <div class="dash-kv-label">Full Name</div>
                                <div class="dash-kv-value">${esc(b.guest_name)}</div>
                                <div class="dash-kv-sub">Source: ${esc(b.booking_source)}</div>
                            </div>
                            <div class="dash-kv-card">
                                <div class="dash-kv-label">Contact Number</div>
                                <div class="dash-kv-value">${esc(b.guest_contact)}</div>
                                <div class="dash-kv-sub">Mobile / Phone</div>
                            </div>
                            <div class="dash-kv-card">
                                <div class="dash-kv-label">Email Address</div>
                                <div class="dash-kv-value">${esc(b.guest_email)}</div>
                                <div class="dash-kv-sub">Account email</div>
                            </div>
                            <div class="dash-kv-card">
                                <div class="dash-kv-label">Party Size</div>
                                <div class="dash-kv-value">${esc(partyText)}</div>
                                <div class="dash-kv-sub">Staying in ${esc(b.unit_name)} (${esc(b.check_in)} → ${esc(b.check_out)})</div>
                            </div>
                        </div>
                        ${reqHtml}`;

                    actionsEl.innerHTML = `
                        <a href="${esc(b.booking_url)}" class="btn-ocean" style="font-size:12.5px;padding:7px 14px;">
                            <i class="bi bi-calendar-check"></i> <span>Open in Bookings</span>
                        </a>`;
                    return;
                }

                if (mode === 'payment' && b) {
                    titleEl.textContent = `Payment Details — ${b.ref}`;
                    subEl.textContent = `${b.guest_name} · ${b.unit_name} (${b.check_in} to ${b.check_out})`;

                    const proofHtml = b.payment_proof
                        ? `<div class="dash-section-title">Uploaded Receipt / Proof</div>
                           <div class="mb-2">
                               <a href="${esc(b.payment_proof)}" target="_blank" rel="noopener">
                                   <img src="${esc(b.payment_proof)}" alt="Payment receipt" class="dash-proof-img">
                               </a>
                           </div>
                           <a href="${esc(b.payment_proof)}" target="_blank" rel="noopener" class="pay-link text-xs"><i class="bi bi-box-arrow-up-right"></i> Open full receipt image</a>`
                        : `<div class="dash-section-title">Receipt</div><div class="text-xs text-slate-400">No receipt image uploaded yet.</div>`;

                    bodyEl.innerHTML = `
                        <div class="dash-kv-grid">
                            <div class="dash-kv-card">
                                <div class="dash-kv-label">Total Booking Amount</div>
                                <div class="dash-kv-value">${peso(b.total_amount)}</div>
                                <div class="dash-kv-sub">Plan: ${esc(b.payment_plan)}${b.discount_amount > 0 ? ' · Discount: -' + peso(b.discount_amount) : ''}${b.tax_amount > 0 ? ' · VAT: ' + peso(b.tax_amount) : ''}</div>
                            </div>
                            <div class="dash-kv-card">
                                <div class="dash-kv-label">Paid vs Balance Due</div>
                                <div class="dash-kv-value">${peso(b.amount_paid)} paid</div>
                                <div class="dash-kv-sub">${b.balance_due > 0 ? '<span class="res-due font-semibold">' + peso(b.balance_due) + ' remaining due</span>' : 'Settled in full'}</div>
                            </div>
                            <div class="dash-kv-card">
                                <div class="dash-kv-label">Payment Method & Status</div>
                                <div class="dash-kv-value">${esc(b.payment_method)}</div>
                                <div class="dash-kv-sub"><span class="res-status pay-status-${esc(b.payment_class)}">${esc(b.payment_status)}</span></div>
                            </div>
                            <div class="dash-kv-card">
                                <div class="dash-kv-label">Transaction / Reference No.</div>
                                <div class="dash-kv-value">${esc(b.payment_ref || 'None yet')}</div>
                                <div class="dash-kv-sub">Booked on ${esc(b.created_at)}</div>
                            </div>
                        </div>
                        ${proofHtml}`;

                    actionsEl.innerHTML = `
                        <a href="${esc(b.payment_url)}" class="btn-ocean" style="font-size:12.5px;padding:7px 14px;">
                            <i class="bi bi-credit-card"></i> <span>Open Payment Page</span>
                        </a>`;
                    return;
                }

                if (b) {
                    titleEl.textContent = `Booking ${b.ref}`;
                    subEl.textContent = `Created ${b.created_at} · Source: ${b.booking_source}`;

                    const actsHtml = (b.activities && b.activities.length)
                        ? `<div class="dash-section-title">Included Activities</div><div class="dash-pill-list">${b.activities.map(a => `<span class="dash-pill">${esc(a.title)} (${peso(a.amount)})</span>`).join('')}</div>`
                        : '';
                    const reqHtml = b.special_requests
                        ? `<div class="dash-section-title">Special Requests / Notes</div><div class="dash-kv-card text-xs">${esc(b.special_requests)}</div>`
                        : '';

                    bodyEl.innerHTML = `
                        <div class="dash-kv-grid">
                            <div class="dash-kv-card">
                                <div class="dash-kv-label">Booking Status</div>
                                <div class="dash-kv-value"><span class="res-status res-status-${esc(b.status_stage)}">${esc(b.status_label)}</span></div>
                                <div class="dash-kv-sub">${esc(b.stay_type)} · ${b.guests_count} guest${b.guests_count === 1 ? '' : 's'}</div>
                            </div>
                            <div class="dash-kv-card">
                                <div class="dash-kv-label">Stay Dates (${esc(b.duration_label)})</div>
                                <div class="dash-kv-value">${esc(b.check_in)} → ${esc(b.check_out)}</div>
                                <div class="dash-kv-sub">${b.time_range ? esc(b.time_range) : 'Standard check-in / check-out'}</div>
                            </div>
                            <div class="dash-kv-card">
                                <div class="dash-kv-label">Room / Cottage</div>
                                <div class="dash-kv-value">${esc(b.unit_name)}</div>
                                <div class="dash-kv-sub">${esc(b.unit_variant)}</div>
                            </div>
                            <div class="dash-kv-card">
                                <div class="dash-kv-label">Guest</div>
                                <div class="dash-kv-value">${esc(b.guest_name)}</div>
                                <div class="dash-kv-sub">${esc(b.guest_contact)}</div>
                            </div>
                        </div>
                        ${actsHtml}
                        ${reqHtml}`;

                    actionsEl.innerHTML = `
                        <a href="${esc(b.booking_url)}" class="btn-ocean" style="font-size:12.5px;padding:7px 14px;">
                            <i class="bi bi-calendar-check"></i> <span>Open in Bookings</span>
                        </a>`;
                }
            }
            document.addEventListener('click', function (event) {
                const trigger = event.target.closest('[data-dash-modal]');
                if (trigger) {
                    const mode = trigger.getAttribute('data-dash-modal') || 'booking';
                    const bId = trigger.getAttribute('data-booking-id');
                    const uId = trigger.getAttribute('data-unit-id');
                    renderDashModal(mode, bId, uId);
                    const modalEl = document.getElementById('dashDetailModal');
                    if (modalEl && window.bootstrap) {
                        bootstrap.Modal.getOrCreateInstance(modalEl).show();
                    }
                    return;
                }

                const tabBtn = event.target.closest('[data-switch-tab]');
                if (tabBtn) {
                    renderDashModal(tabBtn.getAttribute('data-switch-tab'), currentBookingId, currentUnitId);
                }
            });
        })();
    </script>
@endpush