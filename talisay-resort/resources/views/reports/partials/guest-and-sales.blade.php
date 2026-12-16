{{-- Phase 4: Guest Reports (High Priority) + Daily/Weekly/Monthly Sales & Peak Revenue Graph --}}
<style>
    .rpt-p4-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-bottom: 16px; }
    .rpt-p4-kpi {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 14px 16px;
    }
    .rpt-p4-kpi-lbl { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b; }
    .rpt-p4-kpi-val { font-size: 24px; font-weight: 800; color: #0f172a; margin: 2px 0; }
    .rpt-p4-kpi-sub { font-size: 11.5px; color: #64748b; }
    .rpt-peak-cards { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-bottom: 14px; }
    .rpt-peak-card {
        border: 1px solid #bae6fd;
        background: #f0f9ff;
        border-radius: 12px;
        padding: 10px 13px;
    }
    .rpt-peak-card strong { display: block; font-size: 14px; color: #0369a1; }
    .rpt-peak-card span { font-size: 11px; font-weight: 700; text-transform: uppercase; color: #0284c7; letter-spacing: 0.03em; }
    .rpt-peak-card small { display: block; font-size: 11.5px; color: #475569; margin-top: 2px; }
    .rpt-peak-row { background: rgba(14, 165, 233, 0.09) !important; font-weight: 700; }
    .rpt-peak-badge {
        display: inline-flex; align-items: center; gap: 4px;
        font-size: 10.5px; font-weight: 700; padding: 2px 8px; border-radius: 999px;
        background: #0284c7; color: #ffffff; margin-left: 6px;
    }
    @media (max-width: 768px) {
        .rpt-p4-grid, .rpt-peak-cards { grid-template-columns: 1fr; }
    }
    html[data-theme="dark"] .rpt-p4-kpi { background: #181f28; border-color: #2c3440; }
    html[data-theme="dark"] .rpt-p4-kpi-val { color: #f1f5f9; }
    html[data-theme="dark"] .rpt-peak-card { background: rgba(14, 165, 233, 0.12); border-color: rgba(56, 189, 248, 0.3); }
    html[data-theme="dark"] .rpt-peak-card strong { color: #7dd3fc; }
    html[data-theme="dark"] .rpt-peak-card small { color: #cbd5e1; }
</style>

{{-- 1. GUEST REPORTS (HIGH PRIORITY) --}}
<div class="rpt-p4-grid">
    <div class="rpt-p4-kpi">
        <div class="rpt-p4-kpi-lbl">{{ __('Currently Staying (Checked-in)') }}</div>
        <div class="rpt-p4-kpi-val text-sky-600">{{ $currentlyStayingGuestCount ?? 0 }}</div>
        <div class="rpt-p4-kpi-sub">{{ ($currentlyStayingBookings ?? collect())->count() }} {{ __('active stays at the resort right now') }}</div>
    </div>
    <div class="rpt-p4-kpi">
        <div class="rpt-p4-kpi-lbl">{{ __('Total Guests This Month') }} ({{ now('Asia/Manila')->format('m/Y') }})</div>
        <div class="rpt-p4-kpi-val text-emerald-600">{{ $currentMonthTotalGuests ?? 0 }}</div>
        <div class="rpt-p4-kpi-sub">{{ $currentMonthRoomGuests ?? 0 }} {{ __('in rooms') }} · {{ $currentMonthCottageGuests ?? 0 }} {{ __('in cottages') }} ({{ $currentMonthBookingCount ?? 0 }} {{ __('bookings') }})</div>
    </div>
    <div class="rpt-p4-kpi">
        <div class="rpt-p4-kpi-lbl">{{ __('Returning Guests') }}</div>
        <div class="rpt-p4-kpi-val text-amber-600">{{ ($returningGuests ?? collect())->count() }}</div>
        <div class="rpt-p4-kpi-sub">{{ __('Frequent guests with 2+ room or cottage stays') }}</div>
    </div>
</div>

<div class="rpt-grid mb-4">
    <section class="rpt-panel">
        <div class="rpt-panel-head">
            <div>
                <h2>{{ __('Guests Currently Staying') }}</h2>
                <p>{{ __('Live list of guests currently Checked-in at the resort.') }}</p>
            </div>
            <span class="rpt-chip">{{ $currentlyStayingGuestCount ?? 0 }} {{ __('guests') }}</span>
        </div>
        <div class="table-responsive">
            <table class="table-clean">
                <thead>
                    <tr>
                        <th>{{ __('Guest') }}</th>
                        <th>{{ __('Room / Cottage') }}</th>
                        <th>{{ __('Checked-in') }}</th>
                        <th>{{ __('Due to Check-out') }}</th>
                        <th>{{ __('Party') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse(($currentlyStayingBookings ?? collect()) as $stay)
                        <tr>
                            <td>
                                <div class="font-semibold text-slate-800">{{ $stay->guest_name }}</div>
                                <div class="res-note">{{ $stay->reference_no }}</div>
                            </td>
                            <td class="text-xs font-semibold">{{ $stay->isSpecialResort() ? __('Full resort') : ($stay->accommodationUnit->unit_number ?? '—') }}</td>
                            <td class="text-xs">{{ ph_date($stay->checkInDate(), 'm/d/Y') }}</td>
                            <td class="text-xs">{{ ph_date($stay->checkOutDate(), 'm/d/Y') }}</td>
                            <td class="text-xs font-semibold">{{ (int) $stay->guests_count }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-xs text-slate-400 py-4">{{ __('No guests are currently checked in.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="rpt-panel">
        <div class="rpt-panel-head">
            <div>
                <h2>{{ __('Returning & Frequent Guests') }}</h2>
                <p>{{ __('Guests who have booked rooms or cottages multiple times.') }}</p>
            </div>
            <span class="rpt-chip">{{ __('Top') }} {{ ($returningGuests ?? collect())->count() }}</span>
        </div>
        <div class="table-responsive">
            <table class="table-clean">
                <thead>
                    <tr>
                        <th>{{ __('Guest') }}</th>
                        <th>{{ __('Stays') }}</th>
                        <th>{{ __('Rooms / Cottages') }}</th>
                        <th>{{ __('Total Spend') }}</th>
                        <th>{{ __('Last Stay') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse(($returningGuests ?? collect()) as $rg)
                        <tr>
                            <td>
                                <div class="font-semibold text-slate-800">{{ $rg['name'] }}</div>
                                <div class="res-note">{{ $rg['contact'] }}</div>
                            </td>
                            <td class="text-xs font-bold text-sky-600">{{ $rg['bookings_count'] }}x</td>
                            <td class="text-xs">{{ $rg['rooms_count'] }}R · {{ $rg['cottages_count'] }}C</td>
                            <td class="text-xs font-semibold">₱{{ number_format($rg['total_spent'], 2) }}</td>
                            <td class="text-xs">{{ $rg['last_stay'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-xs text-slate-400 py-4">{{ __('No returning guests recorded yet.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>

{{-- 2. SALES & REVENUE REPORTS (DAILY / WEEKLY / MONTHLY + PEAK SALES HIGHLIGHTING) --}}
<section class="rpt-panel mb-4">
    <div class="rpt-panel-head">
        <div>
            <h2>{{ __('Sales & Revenue Breakdown (Daily, Weekly, Monthly)') }}</h2>
            <p>{{ __('Visual revenue graph highlighting the specific day, week, and month with the highest sales.') }}</p>
        </div>
        <div class="rpt-switch" role="group" aria-label="{{ __('Sales period') }}">
            <button type="button" data-sales-period="daily" aria-pressed="true">{{ __('Daily') }}</button>
            <button type="button" data-sales-period="weekly" aria-pressed="false">{{ __('Weekly') }}</button>
            <button type="button" data-sales-period="monthly" aria-pressed="false">{{ __('Monthly') }}</button>
        </div>
    </div>

    <div class="rpt-peak-cards">
        <div class="rpt-peak-card">
            <span><i class="bi bi-trophy-fill me-1"></i>{{ __('Highest Sales Day') }}</span>
            <strong>{{ !empty($peakSales['daily']) ? '₱'.number_format($peakSales['daily']['total'], 2) : '₱0.00' }}</strong>
            <small>{{ !empty($peakSales['daily']) ? ($peakSales['daily']['label'].' · '.$peakSales['daily']['count'].' payments') : __('No sales in last 14 days') }}</small>
        </div>
        <div class="rpt-peak-card">
            <span><i class="bi bi-trophy-fill me-1"></i>{{ __('Highest Sales Week') }}</span>
            <strong>{{ !empty($peakSales['weekly']) ? '₱'.number_format($peakSales['weekly']['total'], 2) : '₱0.00' }}</strong>
            <small>{{ !empty($peakSales['weekly']) ? ($peakSales['weekly']['label'].' · '.$peakSales['weekly']['count'].' payments') : __('No sales in last 8 weeks') }}</small>
        </div>
        <div class="rpt-peak-card">
            <span><i class="bi bi-trophy-fill me-1"></i>{{ __('Highest Sales Month') }}</span>
            <strong>{{ !empty($peakSales['monthly']) ? '₱'.number_format($peakSales['monthly']['total'], 2) : '₱0.00' }}</strong>
            <small>{{ !empty($peakSales['monthly']) ? ($peakSales['monthly']['label'].' · '.$peakSales['monthly']['count'].' payments') : __('No sales in last 6 months') }}</small>
        </div>
    </div>

    <div class="rpt-chart" style="height: 240px; margin-bottom: 14px;">
        <canvas id="phase4SalesChart" aria-label="{{ __('Sales and Revenue Graph') }}"></canvas>
    </div>

    <div class="table-responsive">
        <table class="table-clean">
            <thead>
                <tr>
                    <th>{{ __('Period') }}</th>
                    <th>{{ __('Confirmed Payments') }}</th>
                    <th class="text-end">{{ __('Total Sales (PHP)') }}</th>
                </tr>
            </thead>
            <tbody id="phase4SalesTableBody"></tbody>
        </table>
    </div>
    <script type="application/json" id="phase4SalesData">{!! json_encode($salesBreakdownData ?? ['daily' => [], 'weekly' => [], 'monthly' => [], 'peaks' => []], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
</section>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const canvas = document.getElementById('phase4SalesChart');
    const dataEl = document.getElementById('phase4SalesData');
    const tbody = document.getElementById('phase4SalesTableBody');
    const buttons = document.querySelectorAll('[data-sales-period]');
    if (!canvas || !dataEl || !window.Chart) return;

    const payload = JSON.parse(dataEl.textContent || '{}');
    const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    const tickColor = isDark ? '#94a3b8' : '#64748b';
    const gridColor = isDark ? '#2c3440' : '#f1f5f9';
    const peso = (v) => '₱' + Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    let activePeriod = 'daily';
    const chart = new Chart(canvas.getContext('2d'), {
        type: 'bar',
        data: { labels: [], datasets: [{ label: 'Sales (PHP)', data: [], backgroundColor: [], borderRadius: 8 }] },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (ctx) => peso(ctx.parsed.y)
                    }
                }
            },
            scales: {
                y: { beginAtZero: true, grid: { color: gridColor }, ticks: { color: tickColor, callback: (v) => '₱' + Number(v).toLocaleString() } },
                x: { grid: { display: false }, ticks: { color: tickColor } }
            }
        }
    });

    function renderSales(period) {
        activePeriod = period;
        buttons.forEach(btn => btn.setAttribute('aria-pressed', String(btn.dataset.salesPeriod === period)));
        const rows = payload[period] || [];
        const peak = (payload.peaks || {})[period] || null;
        const peakKey = peak ? peak.key : null;

        chart.data.labels = rows.map(r => r.short);
        chart.data.datasets[0].data = rows.map(r => r.total);
        chart.data.datasets[0].backgroundColor = rows.map(r => (peakKey && r.key === peakKey && r.total > 0) ? '#0284c7' : 'rgba(14, 165, 233, 0.42)');
        chart.update();

        if (tbody) {
            tbody.innerHTML = rows.slice().reverse().map(r => {
                const isPeak = peakKey && r.key === peakKey && r.total > 0;
                return `<tr class="${isPeak ? 'rpt-peak-row' : ''}">` +
                    `<td>${r.label}${isPeak ? '<span class="rpt-peak-badge"><i class="bi bi-trophy-fill"></i> Highest Sales</span>' : ''}</td>` +
                    `<td>${r.count}</td>` +
                    `<td class="text-end font-semibold">${peso(r.total)}</td>` +
                    `</tr>`;
            }).join('') || '<tr><td colspan="3" class="text-center text-xs text-slate-400 py-3">No sales data available.</td></tr>';
        }
    }

    buttons.forEach(btn => btn.addEventListener('click', () => renderSales(btn.dataset.salesPeriod)));
    renderSales(activePeriod);
});
</script>
@endpush
