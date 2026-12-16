@extends('layouts.app')

@section('title', 'Reports & Analytics — Talisay Smart Tourism')

@push('head-scripts')
<script src="{{ asset('vendor/chart/chart.umd.min.js') }}"></script>
@endpush

@section('content')

@php
    $periodLabels = [
        'today' => 'Today',
        'yesterday' => 'Yesterday',
        'week' => 'This week',
        'last_week' => 'Last week',
        'month' => 'This month',
        'last_month' => 'Last month',
        'six_months' => 'Last 6 months',
        'year' => 'This year',
        'custom' => 'Custom range',
        'all' => 'All time',
    ];
    $dateTypeLabels = [
        'payment' => 'Payment date',
        'booking' => 'Booking date',
        'arrival' => 'Arrival (check-in)',
    ];
    $payStatusLabels = ['pending' => 'Pending', 'success' => 'Paid', 'failed' => 'Failed', 'refunded' => 'Refunded'];
    $methodLabel = fn ($code) => $code ? \Illuminate\Support\Str::headline((string) $code) : '—';
    $unitInfo = function ($booking) {
        if (!$booking) {
            return ['type' => '—', 'name' => '—'];
        }
        if (($booking->booking_type ?? null) === 'special_resort') {
            return ['type' => 'Exclusive', 'name' => 'Full resort'];
        }
        $unit = $booking->accommodationUnit ?? null;
        if (!$unit) {
            return ['type' => '—', 'name' => '—'];
        }
        $type = match ($unit->unit_type) {
            'cottage' => 'Cottage',
            'room' => 'Room',
            default => 'Unit',
        };

        return ['type' => $type, 'name' => $unit->unit_number];
    };
    $activeTab = 'overview';
    $exportQuery = array_filter([
        'period' => $period,
        'date_type' => $dateType,
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
    ]);
    $paymentsLossesChart = [
        'labels' => [__('Paid'), __('Pending'), __('Failed'), __('Refunded')],
        'amounts' => [
            round((float) $totalRevenue, 2),
            round((float) $pendingAmount, 2),
            round((float) $failedAmount, 2),
            round((float) $lossAmount, 2),
        ],
        'counts' => [
            (int) ($paymentStatusCounts['success'] ?? 0),
            (int) ($paymentStatusCounts['pending'] ?? 0),
            (int) ($paymentStatusCounts['failed'] ?? 0),
            (int) ($paymentStatusCounts['refunded'] ?? 0),
        ],
        'colors' => ['#10b981', '#f59e0b', '#f43f5e', '#64748b'],
    ];
    $paymentsLossesHasData = collect($paymentsLossesChart['amounts'])->sum() > 0
        || collect($paymentsLossesChart['counts'])->sum() > 0;
@endphp

<div class="res-head no-print">
    <div>
        <h1>{{ __('Reports & Analytics') }}</h1>
        <p>{{ $revenueRange }} · {{ strtolower(__($dateTypeLabel)) }}. {{ __('Export the full overview as PDF or CSV.') }}</p>
    </div>
    <div class="res-head-actions" id="rptExportBar">
        <a href="{{ route('reports.export-pdf', $exportQuery + ['section' => 'full']) }}" class="btn-secondary-clean" id="rptPdfLink" data-base="{{ route('reports.export-pdf') }}">
            <i class="bi bi-file-earmark-pdf"></i>
            <span>PDF</span>
        </a>
        <a href="{{ route('reports.export-excel', $exportQuery + ['section' => 'full']) }}" class="btn-ocean" id="rptCsvLink" data-base="{{ route('reports.export-excel') }}">
            <i class="bi bi-filetype-csv"></i>
            <span>CSV</span>
        </a>
    </div>
</div>

<form method="GET" action="{{ route('reports.index') }}" class="rpt-datebar no-print" id="rptDateForm">
    <input type="hidden" name="tab" value="{{ $activeTab }}">

    <div class="rpt-datebar-group">
        <label for="rptPeriod">{{ __('Period') }}</label>
        <select name="period" id="rptPeriod" class="form-control-clean rpt-date-select" onchange="onReportPeriodChange(this)">
            @foreach($periodLabels as $value => $label)
                <option value="{{ $value }}" @selected($period === $value)>{{ __($label) }}</option>
            @endforeach
        </select>
    </div>

    <div class="rpt-datebar-group">
        <label for="rptDateType">{{ __('Date type') }}</label>
        <select name="date_type" id="rptDateType" class="form-control-clean rpt-date-select" onchange="document.getElementById('rptDateForm').submit()">
            @foreach($dateTypeLabels as $value => $label)
                <option value="{{ $value }}" @selected($dateType === $value)>{{ __($label) }}</option>
            @endforeach
        </select>
    </div>

    <div class="rpt-datebar-group rpt-date-range {{ $period === 'custom' ? 'is-open' : '' }}" id="rptCustomDates">
        <label for="rptDateFrom">{{ __('From') }}</label>
        <input type="date" name="date_from" id="rptDateFrom" class="form-control-clean rpt-date-input" value="{{ $dateFrom ?? now()->startOfMonth()->toDateString() }}" onchange="if(document.getElementById('rptPeriod').value==='custom') document.getElementById('rptDateForm').submit()">
    </div>
    <div class="rpt-datebar-group rpt-date-range {{ $period === 'custom' ? 'is-open' : '' }}">
        <label for="rptDateTo">{{ __('To') }}</label>
        <input type="date" name="date_to" id="rptDateTo" class="form-control-clean rpt-date-input" value="{{ $dateTo ?? now()->toDateString() }}" onchange="if(document.getElementById('rptPeriod').value==='custom') document.getElementById('rptDateForm').submit()">
    </div>

    @if($period !== 'six_months' || $dateType !== 'payment' || request()->anyFilled(['period', 'date_type', 'date_from', 'date_to']))
    <a href="{{ route('reports.index') }}" class="res-clear rpt-date-clear">{{ __('Clear') }}</a>
    @endif
    <span class="unit-count rpt-date-hint">{{ $dateTypeLabel }}</span>
</form>

@include('reports.partials.guest-and-sales')

<div class="unit-stats rpt-stats no-print" data-live-region="rpt-stats">
    <div>
        <span>{{ __('Revenue received') }}</span>
        <strong class="{{ $totalRevenue > 0 ? 'is-good' : '' }}">₱{{ number_format($totalRevenue, 2) }}</strong>
        <em>{{ $revenueChoice }}</em>
    </div>
    <div>
        <span>{{ __('Pending inflows') }}</span>
        <strong class="{{ $pendingAmount > 0 ? 'is-warn' : '' }}">₱{{ number_format($pendingAmount, 2) }}</strong>
        <em>{{ __('Awaiting confirmation') }}</em>
    </div>
    <div>
        <span>{{ __('Refunded') }}</span>
        <strong class="{{ $lossAmount > 0 ? 'is-bad' : '' }}">₱{{ number_format($lossAmount, 2) }}</strong>
        <em>{{ __('Money returned to guests') }}</em>
    </div>
    <div>
        <span>{{ __('Receivables') }}</span>
        <strong class="{{ ($receivablesTotal ?? 0) > 0 ? 'is-warn' : 'is-good' }}">₱{{ number_format($receivablesTotal ?? 0, 2) }}</strong>
        <em>{{ __('Unpaid balances due') }}</em>
    </div>
    <div>
        <span>{{ __('VAT (12%)') }}</span>
        <strong>₱{{ number_format($vatTotal ?? 0, 2) }}</strong>
        <em>{{ __('Tax on confirmed stays') }}</em>
    </div>
    <div>
        <span>{{ __('Approved Discounts') }}</span>
        <strong>₱{{ number_format($approvedDiscountsTotal ?? 0, 2) }}</strong>
        <em>{{ __('Statutory & promo savings') }}</em>
    </div>
    <div>
        <span>{{ __('Reservations') }}</span>
        <strong>{{ number_format($totalBookings) }}</strong>
        <em>{{ __(':rate% cancelled (:count)', ['rate' => rtrim(rtrim(number_format($stayStats['cancel_rate'], 1), '0'), '.'), 'count' => $cancelledCount]) }}</em>
    </div>
    <div>
        <span>{{ __('Average stay') }}</span>
        <strong>
            @if($stayStats['nightly_count'] > 0)
                {{ trans_choice(':count night|:count nights', $stayStats['avg_nights'] == 1 ? 1 : 2, ['count' => rtrim(rtrim(number_format($stayStats['avg_nights'], 1), '0'), '.')]) }}
            @elseif($stayStats['hourly_count'] > 0)
                {{ trans_choice(':count hour|:count hours', $stayStats['avg_hours'] == 1 ? 1 : 2, ['count' => rtrim(rtrim(number_format($stayStats['avg_hours'], 1), '0'), '.')]) }}
            @else
                —
            @endif
        </strong>
        <em>
            @if($stayStats['avg_rate'] > 0)
                ₱{{ number_format($stayStats['avg_rate'], 2) }} {{ __('a night on average') }}
            @else
                {{ __('No overnight stays yet') }}
            @endif
        </em>
    </div>
    <div>
        <span>{{ __('Guest satisfaction') }}</span>
        <strong class="rpt-rating">{{ number_format((float) $avgRating, 1) }} <i class="bi bi-star-fill"></i></strong>
        <em>{{ __('Average out of 5') }}</em>
    </div>
</div>

{{-- Overview charts --}}
<div class="rpt-tab-panel is-active" data-rpt-panel="overview" id="rpt-overview">
    <div class="rpt-grid">
        <section class="rpt-panel rpt-panel-wide">
            <div class="rpt-panel-head">
                <div>
                    <h2>{{ $revenueChartTitle }}</h2>
                    <p>{{ $period === 'six_months' ? __('Money received in the last 6 months, by the day it was confirmed.') : $revenueRange }}</p>
                </div>
                <span class="rpt-chip">PHP</span>
            </div>
            <div class="rpt-chart">
                <div class="rpt-empty" id="revenueEmpty" @if(! empty($revenueHasData)) hidden @endif>
                    <i class="bi bi-graph-up-arrow"></i>
                    <p>{{ __('No confirmed payments in this period.') }}</p>
                    @if(! in_array($period, ['six_months', 'all', 'year'], true))
                        <p>{{ __('Confirmed sales are in an earlier month. Choose Last 6 months to match the dashboard.') }}</p>
                    @endif
                </div>
                <canvas id="revenueChart" aria-label="Revenue chart" @if(empty($revenueHasData)) hidden @endif></canvas>
            </div>
        </section>

        <section class="rpt-panel rpt-panel-wide">
            <div class="rpt-panel-head">
                <div>
                    <h2>{{ __('Payments & losses') }}</h2>
                    <p>{{ __('Paid, pending, failed, and refunded amounts for') }} {{ $revenueRange }}</p>
                </div>
                <span class="rpt-chip">PHP</span>
            </div>
            <div class="rpt-chart">
                <div class="rpt-empty" id="paymentsLossesEmpty" @if($paymentsLossesHasData) hidden @endif>
                    <i class="bi bi-wallet2"></i>
                    <p>{{ __('No payment records in this period.') }}</p>
                </div>
                <canvas id="paymentsLossesChart" aria-label="{{ __('Payments & losses chart') }}" @if(! $paymentsLossesHasData) hidden @endif></canvas>
            </div>
            <ul class="rpt-legend" id="paymentsLossesLegend"></ul>
        </section>

        <section class="rpt-panel">
            <div class="rpt-panel-head">
                <div>
                    <h2>{{ __('Popular rooms & cottages') }}</h2>
                    <p>{{ __('Paid and completed stays. Click a slice to open that room or cottage.') }}</p>
                </div>
                <div class="rpt-switch" role="group" aria-label="{{ __('Show rooms or cottages') }}">
                    <button type="button" data-unit-type="room" aria-pressed="true">{{ __('Rooms') }}</button>
                    <button type="button" data-unit-type="cottage" aria-pressed="false">{{ __('Cottages') }}</button>
                </div>
            </div>
            <div class="rpt-chart rpt-chart-ring">
                <canvas id="popularUnitsChart" aria-label="{{ __('Popular rooms & cottages') }}"></canvas>
                <div class="rpt-empty" id="popularUnitsEmpty" hidden>
                    <i class="bi bi-pie-chart"></i>
                    <p></p>
                </div>
            </div>
            <ul class="rpt-legend" id="popularUnitsLegend"></ul>
        </section>

        <section class="rpt-panel">
            <div class="rpt-panel-head">
                <div>
                    <h2>{{ __('Rating breakdown') }}</h2>
                    <p>{{ __('How many reviews for each star score') }}</p>
                </div>
            </div>
            <div class="rpt-chart rpt-chart-ring">
                <div class="rpt-empty" id="satisfactionEmpty" @if(count($ratingDist) > 0) hidden @endif>
                    <i class="bi bi-star"></i>
                    <p>{{ __('No reviews submitted yet.') }}</p>
                </div>
                <canvas id="satisfactionChart" aria-label="Rating breakdown chart" @if(count($ratingDist) === 0) hidden @endif></canvas>
            </div>
            <ul class="rpt-legend" id="satisfactionLegend"></ul>
        </section>
    </div>
    <script type="application/json" id="rptChartData" data-live-region="rpt-charts">{!! json_encode([
        'revenue' => [
            'has_data' => ! empty($revenueHasData),
            'labels' => collect($monthlyRevenue)->pluck('month')->values(),
            'totals' => collect($monthlyRevenue)->pluck('total')->map(fn ($v) => (float) $v)->values(),
        ],
        'ratings' => collect(range(1, 5))->map(fn ($star) => (int) $ratingDist->get($star, 0))->values(),
        'popular' => ['room' => $popularRooms, 'cottage' => $popularCottages],
        'payments_losses' => [
            'has_data' => $paymentsLossesHasData,
            'labels' => $paymentsLossesChart['labels'],
            'amounts' => $paymentsLossesChart['amounts'],
            'counts' => $paymentsLossesChart['counts'],
            'colors' => $paymentsLossesChart['colors'],
        ],
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
</div>
@endsection

@push('scripts')
<script>
const rptPeriod = @json($period);
const rptDateType = @json($dateType);
const rptDateFrom = @json($dateFrom);
const rptDateTo = @json($dateTo);

function reportQuery(extra) {
    const params = new URLSearchParams();
    params.set('period', rptPeriod);
    params.set('date_type', rptDateType);
    if (rptDateFrom) params.set('date_from', rptDateFrom);
    if (rptDateTo) params.set('date_to', rptDateTo);
    Object.entries(extra || {}).forEach(([key, value]) => {
        if (value != null && value !== '') params.set(key, value);
    });
    return params.toString();
}

function syncReportExports() {
    const qs = reportQuery({ section: 'full', tab: 'overview' });
    const pdf = document.getElementById('rptPdfLink');
    const csv = document.getElementById('rptCsvLink');
    if (pdf) pdf.href = pdf.dataset.base + '?' + qs;
    if (csv) csv.href = csv.dataset.base + '?' + qs;
}

function onReportPeriodChange(select) {
    const custom = document.querySelectorAll('.rpt-date-range');
    custom.forEach((el) => el.classList.toggle('is-open', select.value === 'custom'));
    if (select.value !== 'custom') {
        document.getElementById('rptDateForm').submit();
    }
}

document.addEventListener('DOMContentLoaded', function () {
    syncReportExports();
    const chartDark = document.documentElement.getAttribute('data-theme') === 'dark';
    const chartGrid = chartDark ? '#2c3440' : '#eef2f7';
    const chartTick = chartDark ? '#a3adba' : '#64748b';
    const chartEdge = chartDark ? '#1c232d' : '#ffffff';
    const chartData = () => JSON.parse(document.getElementById('rptChartData').textContent);
    let charts = chartData();

    const revEl = document.getElementById('revenueChart');
    const revenueCtx = revEl.getContext('2d');
    const revGradient = revenueCtx.createLinearGradient(0, 0, 0, 200);
    revGradient.addColorStop(0, 'rgba(14, 165, 233, 0.35)');
    revGradient.addColorStop(1, 'rgba(14, 165, 233, 0.0)');
    const revenueChart = new Chart(revenueCtx, {
        type: 'line',
        data: {
            labels: charts.revenue.labels,
            datasets: [{
                label: 'Revenue (₱)',
                data: charts.revenue.totals,
                borderColor: '#0284c7',
                backgroundColor: revGradient,
                borderWidth: 2.5,
                tension: 0.35,
                fill: true,
                pointBackgroundColor: '#0ea5e9',
                pointBorderColor: chartEdge,
                pointBorderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: chartGrid },
                    ticks: {
                        color: chartTick,
                        callback: function (v) { return '₱' + Number(v).toLocaleString(); }
                    }
                },
                x: {
                    grid: { display: false },
                    ticks: { color: chartTick }
                }
            }
        }
    });

    function renderRevenue() {
        revenueChart.data.labels = charts.revenue.labels;
        revenueChart.data.datasets[0].data = charts.revenue.totals;
        revEl.hidden = !charts.revenue.has_data;
        document.getElementById('revenueEmpty').hidden = charts.revenue.has_data;
        revenueChart.update();
        if (charts.revenue.has_data) revenueChart.resize();
    }

    const ratingColors = { 5: '#10b981', 4: '#0ea5e9', 3: '#f59e0b', 2: '#f97316', 1: '#f43f5e' };
    const starsLabel = stars => stars + (stars === 1 ? ' star' : ' stars');
    const satEl = document.getElementById('satisfactionChart');
    const satisfactionChart = new Chart(satEl.getContext('2d'), {
        type: 'pie',
        data: { labels: [], datasets: [{ data: [], backgroundColor: [], borderColor: chartEdge }] },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: context => context.parsed + (context.parsed === 1 ? ' review' : ' reviews')
                    }
                }
            }
        }
    });

    function renderRatings() {
        const ratings = [5, 4, 3, 2, 1].map(stars => ({ stars, total: Number(charts.ratings[stars - 1] || 0) }));
        const rated = ratings.filter(r => r.total > 0);
        const hasReviews = rated.length > 0;

        const dataset = satisfactionChart.data.datasets[0];
        satisfactionChart.data.labels = rated.map(r => starsLabel(r.stars));
        dataset.data = rated.map(r => r.total);
        dataset.backgroundColor = rated.map(r => ratingColors[r.stars]);
        dataset.borderWidth = rated.length > 1 ? 2 : 0;
        satEl.hidden = !hasReviews;
        document.getElementById('satisfactionEmpty').hidden = hasReviews;
        satisfactionChart.update();
        if (hasReviews) satisfactionChart.resize();

        const legend = document.getElementById('satisfactionLegend');
        legend.hidden = !hasReviews;
        legend.replaceChildren(...ratings.map(r => {
            const li = document.createElement('li');
            const swatch = document.createElement('i');
            const text = document.createElement('span');
            swatch.style.background = ratingColors[r.stars];
            text.textContent = starsLabel(r.stars) + ' (' + r.total + ')';
            li.append(swatch, text);
            return li;
        }));
    }

    const unitPalette = ['#0284c7', '#f97316', '#10b981', '#8b5cf6', '#ec4899', '#06b6d4', '#eab308', '#ef4444',
        '#84cc16', '#6366f1', '#f59e0b', '#14b8a6', '#f43f5e', '#a855f7', '#22c55e', '#3b82f6'];
    const unitColor = i => unitPalette[i] || 'hsl(' + ((i * 47) % 360) + ', 65%, 52%)';

    const popularEmptyText = { room: @json(__('No paid room stays in this period.')), cottage: @json(__('No paid cottage stays in this period.')) };
    const popularCanvas = document.getElementById('popularUnitsChart');
    const popularEmpty = document.getElementById('popularUnitsEmpty');
    const popularSwitch = document.querySelectorAll('.rpt-switch [data-unit-type]');
    let popularType = localStorage.getItem('reportsUnitType') === 'cottage' ? 'cottage' : 'room';
    let slices = [];

    const popularChart = new Chart(popularCanvas.getContext('2d'), {
        type: 'pie',
        data: { labels: [], datasets: [{ data: [], backgroundColor: [], borderColor: chartEdge }] },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        title: items => slices[items[0].dataIndex].label + ' · ' + slices[items[0].dataIndex].variant,
                        label: context => context.parsed + (context.parsed === 1 ? ' stay' : ' stays'),
                        footer: () => @json(__('Click to open'))
                    }
                }
            },
            onHover: (event, elements) => {
                event.native.target.style.cursor = elements.length ? 'pointer' : 'default';
            },
            onClick: (event, elements) => {
                const unit = elements.length ? slices[elements[0].index] : null;
                if (unit) window.location.href = unit.url;
            }
        }
    });

    function renderPopular() {
        popularSwitch.forEach(btn => btn.setAttribute('aria-pressed', String(btn.dataset.unitType === popularType)));
        const units = (charts.popular[popularType] || []).map((u, i) => ({ ...u, color: unitColor(i) }));
        slices = units.filter(u => u.total > 0);

        const dataset = popularChart.data.datasets[0];
        popularChart.data.labels = slices.map(u => u.label);
        dataset.data = slices.map(u => u.total);
        dataset.backgroundColor = slices.map(u => u.color);
        dataset.borderWidth = slices.length > 1 ? 2 : 0;
        popularChart.update();

        popularCanvas.hidden = slices.length === 0;
        popularEmpty.hidden = slices.length > 0;
        popularEmpty.querySelector('p').textContent = popularEmptyText[popularType];

        document.getElementById('popularUnitsLegend').replaceChildren(...units.map(u => {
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
    }

    popularSwitch.forEach(btn => btn.addEventListener('click', () => {
        popularType = btn.dataset.unitType;
        localStorage.setItem('reportsUnitType', popularType);
        renderPopular();
    }));

    const payEl = document.getElementById('paymentsLossesChart');
    const paymentsLossesChart = new Chart(payEl.getContext('2d'), {
        type: 'bar',
        data: {
            labels: [],
            datasets: [{
                label: 'Amount (₱)',
                data: [],
                backgroundColor: [],
                borderRadius: 10,
                maxBarThickness: 56,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (context) => {
                            const amount = '₱' + Number(context.parsed.y || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                            const count = Number((charts.payments_losses?.counts || [])[context.dataIndex] || 0);
                            return amount + ' · ' + count + (count === 1 ? ' payment' : ' payments');
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: chartGrid },
                    ticks: {
                        color: chartTick,
                        callback: function (v) { return '₱' + Number(v).toLocaleString(); }
                    }
                },
                x: {
                    grid: { display: false },
                    ticks: { color: chartTick }
                }
            }
        }
    });

    function renderPaymentsLosses() {
        const pack = charts.payments_losses || { has_data: false, labels: [], amounts: [], counts: [], colors: [] };
        paymentsLossesChart.data.labels = pack.labels || [];
        paymentsLossesChart.data.datasets[0].data = pack.amounts || [];
        paymentsLossesChart.data.datasets[0].backgroundColor = pack.colors || [];
        payEl.hidden = !pack.has_data;
        document.getElementById('paymentsLossesEmpty').hidden = !!pack.has_data;
        paymentsLossesChart.update();
        if (pack.has_data) paymentsLossesChart.resize();

        const legend = document.getElementById('paymentsLossesLegend');
        legend.hidden = !pack.has_data;
        legend.replaceChildren(...(pack.labels || []).map((label, i) => {
            const li = document.createElement('li');
            const swatch = document.createElement('i');
            const text = document.createElement('span');
            swatch.style.background = (pack.colors || [])[i] || '#94a3b8';
            const amount = Number((pack.amounts || [])[i] || 0);
            const count = Number((pack.counts || [])[i] || 0);
            text.textContent = label + ' · ₱' + amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' (' + count + ')';
            li.append(swatch, text);
            return li;
        }));
    }

    renderRevenue();
    renderRatings();
    renderPaymentsLosses();
    renderPopular();

    document.addEventListener('live-region-updated', (event) => {
        if (event.detail?.name !== 'rpt-charts') return;
        charts = chartData();
        renderRevenue();
        renderRatings();
        renderPaymentsLosses();
        renderPopular();
    });
});
</script>
@endpush
