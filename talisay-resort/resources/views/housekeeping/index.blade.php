@extends('layouts.app')

@section('title', 'Housekeeping - Talisay Smart Tourism')

@if(($tab ?? request('tab')) === 'map')
@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
@endpush
@endif

@section('content')
@php
    // Task assignment lives in File Maintenance (admin only).
    $canInspect = auth()->user()->isAdmin() || auth()->user()->hasPermission('housekeeping', 'inspect');
    $canManage = auth()->user()->isAdmin() || auth()->user()->hasPermission('housekeeping', 'manage_tasks');
    $canReports = auth()->user()->isAdmin() || auth()->user()->hasPermission('housekeeping', 'view_reports');
    $tabs = [
        'dashboard' => ['Dashboard', 'bi-grid-1x2'],
        'map' => ['Resort Map', 'bi-map'],
        'requests' => ['Requests', 'bi-bell'],
        'tasks' => ['Tasks', 'bi-clipboard-check'],
        'reports' => ['Reports', 'bi-bar-chart'],
    ];
@endphp

<div class="hk-page">
    <div class="res-head">
        <div>
            <h1>{{ __('Housekeeping') }}</h1>
            <p>{{ __('Guest requests, cleaning tasks, and live room readiness across the resort.') }}</p>
        </div>
        <div class="res-head-actions">
            <a href="{{ route('housekeeping.index', ['tab' => 'map']) }}" class="rpt-chip"><i class="bi bi-map"></i> {{ __('Map') }}</a>
            <a href="{{ route('housekeeping.index', ['tab' => 'tasks']) }}" class="btn-ocean btn-sm"><i class="bi bi-clipboard-check"></i> {{ __('Task board') }}</a>
        </div>
    </div>

    <nav class="staff-tabs hk-tabs" aria-label="{{ __('Housekeeping') }}">
        @foreach($tabs as $key => [$label, $icon])
            @if($key !== 'reports' || $canReports)
            <a href="{{ route('housekeeping.index', ['tab' => $key]) }}" class="staff-tab {{ $tab === $key ? 'active' : '' }}" @if($tab === $key) aria-current="page" @endif>
                <i class="bi {{ $icon }}"></i>
                <span>{{ __($label) }}</span>
            </a>
            @endif
        @endforeach
    </nav>

    @if($tab === 'dashboard')
    <div class="unit-stats dash-stats hk-stats">
        <div>
            <span>{{ __('Needs cleaning') }}</span>
            <strong class="{{ ($stats['needs_cleaning'] ?? 0) > 0 ? 'is-warn' : 'is-good' }}">{{ $stats['needs_cleaning'] }}</strong>
            <em>{{ __('Dirty / requested units') }}</em>
        </div>
        <div>
            <span>{{ __('Pending requests') }}</span>
            <strong class="{{ ($stats['pending_requests'] ?? 0) > 0 ? 'is-warn' : '' }}">{{ $stats['pending_requests'] }}</strong>
            <em>{{ __('Awaiting assign') }}</em>
        </div>
        <div>
            <span>{{ __('In progress') }}</span>
            <strong class="{{ ($stats['in_progress_tasks'] ?? 0) > 0 ? 'is-info' : '' }}">{{ $stats['in_progress_tasks'] }}</strong>
            <em>{{ __('Active cleaning') }}</em>
        </div>
        <div>
            <span>{{ __('Done today') }}</span>
            <strong class="{{ ($stats['completed_tasks_today'] ?? 0) > 0 ? 'is-good' : '' }}">{{ $stats['completed_tasks_today'] }}</strong>
            <em>{{ __('Completed / inspected') }}</em>
        </div>
    </div>

    <div class="unit-stats dash-stats hk-stats hk-stats-secondary">
        <div>
            <span>{{ __('Total units') }}</span>
            <strong>{{ $stats['total_units'] }}</strong>
            <em>{{ __('Rooms & cottages') }}</em>
        </div>
        <div>
            <span>{{ __('Available') }}</span>
            <strong class="is-good">{{ $stats['available_units'] }}</strong>
            <em>{{ __('Ready to sell') }}</em>
        </div>
        <div>
            <span>{{ __('Occupied') }}</span>
            <strong>{{ $stats['occupied_units'] }}</strong>
            <em>{{ __('Checked in now') }}</em>
        </div>
        <div>
            <span>{{ __('Urgent') }}</span>
            <strong class="{{ ($stats['urgent_requests'] ?? 0) > 0 ? 'is-bad' : '' }}">{{ $stats['urgent_requests'] }}</strong>
            <em>{{ __('Priority requests') }}</em>
        </div>
    </div>

    <div class="rpt-grid">
        <section class="rpt-panel">
            <div class="rpt-panel-head">
                <div>
                    <h2>{{ __('Open tasks') }}</h2>
                    <p>{{ __('Cleaning work still open across the floor.') }}</p>
                </div>
                <a href="{{ route('housekeeping.index', ['tab' => 'tasks']) }}" class="rpt-chip">{{ __('View all') }}</a>
            </div>
            <div class="table-responsive">
                <table class="table-clean">
                    <thead>
                        <tr>
                            <th>{{ __('Task') }}</th>
                            <th>{{ __('Unit') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Staff') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse(($openTasks ?? $tasks)->take(8) as $task)
                        <tr>
                            <td>
                                <strong>{{ $task->task_code }}</strong>
                                <div class="hk-sub">{{ $task->title }}</div>
                            </td>
                            <td>{{ $task->unit?->unit_number }}</td>
                            <td><span class="hk-pill hk-{{ $task->status }}">{{ str_replace('_', ' ', $task->status) }}</span></td>
                            <td>{{ $task->assignee?->name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">
                                <div class="hk-empty">
                                    <i class="bi bi-clipboard-check"></i>
                                    <strong>{{ __('No open tasks') }}</strong>
                                    <span>{{ __('Assigned cleaning work will appear here.') }}</span>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rpt-panel">
            <div class="rpt-panel-head">
                <div>
                    <h2>{{ __('Recent activity') }}</h2>
                    <p>{{ __('Latest status changes from the floor.') }}</p>
                </div>
            </div>
            @if($history->isEmpty())
                <div class="hk-empty hk-empty-pad">
                    <i class="bi bi-activity"></i>
                    <strong>{{ __('No activity yet today') }}</strong>
                    <span>{{ __('Task updates and inspections will show up here.') }}</span>
                </div>
            @else
                <ul class="hk-activity">
                    @foreach($history as $row)
                        <li>
                            <div class="hk-activity-main">
                                <strong>{{ $row->event }}</strong>
                                <span>{{ $row->task?->task_code }} · {{ $row->task?->unit?->unit_number }}</span>
                            </div>
                            <small>{{ $row->actor?->name ?? 'System' }} · {{ $row->created_at?->diffForHumans() }}</small>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
    @endif

    @if($tab === 'map')
    <div class="hk-map-shell" x-data="hkMap(@js($map), @js($focusUnit))">
        <div class="hk-map-toolbar">
            <div class="hk-map-filters">
                <input type="search" class="form-control-clean" placeholder="{{ __('Search room or cottage') }}" x-model="q" @input="filter()">
                <select class="form-select-clean" x-model="status" @change="filter()">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach($map['legend'] as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="hk-map-toolbar-meta">
                <span class="hk-map-place">
                    <i class="bi bi-geo-alt-fill"></i>
                    {{ $map['place']['address'] ?? 'Barangay Maslug, Baybay City, Leyte' }}
                </span>
                <div class="hk-zoom">
                    <button type="button" class="res-icon-btn" @click="setZoom(-1)" aria-label="{{ __('Zoom out') }}">−</button>
                    <span class="hk-zoom-label" x-text="zoomLabel"></span>
                    <button type="button" class="res-icon-btn" @click="setZoom(1)" aria-label="{{ __('Zoom in') }}">+</button>
                    <button type="button" class="btn-secondary-clean hk-map-fit" @click="fitResort()">{{ __('Fit resort') }}</button>
                </div>
            </div>
        </div>

        <div class="hk-map-layout">
            <div class="hk-map-canvas-wrap">
                <div id="hkLeafletMap" class="hk-leaflet-map" wire:ignore></div>
                <div class="hk-map-badge">
                    <strong>{{ __('Satellite map') }}</strong>
                    <span>{{ __('Talisay Beach Resort · Maslug shoreline layout') }}</span>
                </div>
            </div>

            <aside class="hk-map-detail">
                <template x-if="selected">
                    <div class="hk-detail-body">
                        <div class="hk-detail-top">
                            <div>
                                <h3 x-text="selected.unit_number"></h3>
                                <p x-text="selected.map_zone + ' · ' + selected.unit_type"></p>
                            </div>
                            <button type="button" class="res-icon-btn" @click="clearSelection()" aria-label="{{ __('Close') }}">×</button>
                        </div>

                        <div class="hk-detail-grid">
                            <div>
                                <span>{{ __('Housekeeping') }}</span>
                                <strong x-text="selected.housekeeping_label"></strong>
                            </div>
                            <div>
                                <span>{{ __('Inventory') }}</span>
                                <strong x-text="selected.is_available ? 'Online' : 'Held offline'"></strong>
                            </div>
                        </div>

                        <template x-if="selected.occupancy">
                            <div class="hk-card">
                                <h4>{{ __('Current guest') }}</h4>
                                <p x-text="selected.occupancy.guest_name"></p>
                                <small x-text="selected.occupancy.reference_no"></small>
                                <div class="hk-sub" x-text="(selected.occupancy.check_in || '') + ' → ' + (selected.occupancy.check_out || '')"></div>
                            </div>
                        </template>

                        <div class="hk-card" x-show="selected.pending_requests?.length">
                            <h4>{{ __('Pending requests') }}</h4>
                            <template x-for="req in selected.pending_requests" :key="req.id">
                                <div class="hk-mini"><strong x-text="req.service"></strong><span x-text="req.priority"></span></div>
                            </template>
                        </div>

                        <div class="hk-card" x-show="selected.active_tasks?.length">
                            <h4>{{ __('Active tasks') }}</h4>
                            <template x-for="t in selected.active_tasks" :key="t.id">
                                <div class="hk-mini"><strong x-text="t.task_code"></strong><span x-text="t.status"></span></div>
                            </template>
                        </div>

                        <a class="btn-ocean hk-detail-cta" :href="'{{ route('housekeeping.index', ['tab' => 'tasks']) }}&unit=' + selected.id">{{ __('Open tasks') }}</a>
                    </div>
                </template>

                <template x-if="!selected">
                    <div class="hk-empty hk-empty-pad">
                        <i class="bi bi-geo-alt"></i>
                        <strong>{{ __('Select a unit') }}</strong>
                        <span>{{ __('Tap a room or cottage pin on the satellite map to see guest, requests, and tasks.') }}</span>
                    </div>
                </template>
            </aside>
        </div>

        <div class="hk-legend">
            @foreach($map['colors'] as $status => $color)
                <span class="hk-legend-item"><i class="hk-dot hk-color-{{ $color }}"></i>{{ $map['legend'][$status] }}</span>
            @endforeach
        </div>
    </div>
    @endif

    @if($tab === 'requests')
    <section class="rpt-panel">
        <div class="rpt-panel-head">
            <div>
                <h2>{{ __('Guest housekeeping requests') }}</h2>
                <p>{{ __('Requests from checked-in guests. Update status directly or assign tasks in File Maintenance.') }}</p>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table-clean">
                <thead>
                    <tr>
                        <th>{{ __('Ref') }}</th>
                        <th>{{ __('Guest') }}</th>
                        <th>{{ __('Unit') }}</th>
                        <th>{{ __('Service') }}</th>
                        <th>{{ __('Priority') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th>{{ __('When') }}</th>
                        <th>{{ __('Action') }}</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($requests as $req)
                    <tr class="{{ $focusRequest === $req->id ? 'is-focus' : '' }}">
                        <td class="font-monospace fw-semibold">{{ $req->reference_no }}</td>
                        <td>{{ $req->guest?->name }}</td>
                        <td>{{ $req->unit?->unit_number }}</td>
                        <td>{{ $req->serviceLabel() }}</td>
                        <td><span class="hk-priority hk-priority-{{ $req->priority }}">{{ $req->priority }}</span></td>
                        <td><span class="hk-pill hk-{{ $req->status }}">{{ $requestStatuses[$req->status] ?? str_replace('_', ' ', $req->status) }}</span></td>
                        <td>{{ $req->created_at?->diffForHumans() }}</td>
                        <td>
                            <form method="POST" action="{{ route('housekeeping.requests.status', $req) }}" class="hk-actions">
                                @csrf
                                <select name="status" class="form-select-clean">
                                    @foreach($requestStatuses as $stKey => $stLabel)
                                        <option value="{{ $stKey }}" @selected($req->status === $stKey)>{{ $stLabel }}</option>
                                    @endforeach
                                </select>
                                <button class="btn-secondary-clean" type="submit">{{ __('Update') }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8">
                            <div class="hk-empty">
                                <i class="bi bi-bell"></i>
                                <strong>{{ __('No housekeeping requests yet') }}</strong>
                                <span>{{ __('Guest requests from checked-in stays will land here.') }}</span>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $requests->links() }}
    </section>
    @endif

    @if($tab === 'tasks')
    <div class="rpt-grid hk-tasks-grid hk-tasks-solo">
        <section class="rpt-panel rpt-panel-wide">
            <div class="rpt-panel-head">
                <div>
                    <h2>{{ __('Task board') }}</h2>
                    <p>{{ __('Update status and complete assigned cleaning work.') }}</p>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table-clean">
                    <thead>
                        <tr>
                            <th>{{ __('Task') }}</th>
                            <th>{{ __('Unit') }}</th>
                            <th>{{ __('Staff') }}</th>
                            <th>{{ __('Priority') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse($tasks as $task)
                        <tr class="{{ $focusTask === $task->id ? 'is-focus' : '' }}">
                            <td>
                                <strong>{{ $task->task_code }}</strong>
                                <div class="hk-sub">{{ $task->title }}</div>
                            </td>
                            <td>{{ $task->unit?->unit_number }}</td>
                            <td>{{ $task->assignee?->name ?? '—' }}</td>
                            <td><span class="hk-priority hk-priority-{{ $task->priority }}">{{ $task->priority }}</span></td>
                            <td><span class="hk-pill hk-{{ $task->status }}">{{ str_replace('_', ' ', $task->status) }}</span></td>
                            <td>
                                @if($canManage)
                                <form method="POST" action="{{ route('housekeeping.tasks.status', $task) }}" enctype="multipart/form-data" class="hk-actions">
                                    @csrf
                                    <select name="status" class="form-select-clean">
                                        @foreach(['accepted','in_progress','completed','reassigned'] as $st)
                                            <option value="{{ $st }}">{{ str_replace('_',' ', $st) }}</option>
                                        @endforeach
                                    </select>
                                    <input type="file" name="after_photos[]" accept="image/*" multiple class="form-control-clean hk-file">
                                    <button class="btn-secondary-clean" type="submit">{{ __('Update') }}</button>
                                </form>
                                @endif
                                @if($canInspect && $task->status === 'inspection_required')
                                <form method="POST" action="{{ route('housekeeping.tasks.inspect', $task) }}" class="hk-actions">
                                    @csrf
                                    <select name="result" class="form-select-clean">
                                        <option value="approved">{{ __('Approve') }}</option>
                                        <option value="rejected">{{ __('Reject') }}</option>
                                    </select>
                                    <input type="text" name="notes" class="form-control-clean" placeholder="{{ __('Inspection notes') }}">
                                    <button class="btn-ocean" type="submit">{{ __('Inspect') }}</button>
                                </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="hk-empty">
                                    <i class="bi bi-clipboard-check"></i>
                                    <strong>{{ __('No housekeeping tasks yet') }}</strong>
                                    <span>{{ __('Tasks assigned by admin in File Maintenance will show here.') }}</span>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            {{ $tasks->links() }}
        </section>
    </div>
    @endif

    @if($tab === 'reports' && $report)
    <div class="unit-stats dash-stats hk-stats">
        <div>
            <span>{{ __('Completed') }}</span>
            <strong class="{{ ($report['completed'] ?? 0) > 0 ? 'is-good' : '' }}">{{ $report['completed'] }}</strong>
            <em>{{ __('In selected range') }}</em>
        </div>
        <div>
            <span>{{ __('Pending requests') }}</span>
            <strong class="{{ ($report['pending_requests'] ?? 0) > 0 ? 'is-warn' : '' }}">{{ $report['pending_requests'] }}</strong>
            <em>{{ __('Still open') }}</em>
        </div>
        <div>
            <span>{{ __('Rejected') }}</span>
            <strong class="{{ ($report['rejected'] ?? 0) > 0 ? 'is-bad' : '' }}">{{ $report['rejected'] }}</strong>
            <em>{{ __('Failed inspection') }}</em>
        </div>
        <div>
            <span>{{ __('Avg completion') }}</span>
            <strong>{{ $report['avg_minutes'] }}</strong>
            <em>{{ __('Minutes') }}</em>
        </div>
    </div>

    <form method="GET" class="rpt-datebar hk-datebar">
        <input type="hidden" name="tab" value="reports">
        <label>{{ __('From') }} <input type="date" name="from" value="{{ $report['from'] }}" class="form-control-clean"></label>
        <label>{{ __('To') }} <input type="date" name="to" value="{{ $report['to'] }}" class="form-control-clean"></label>
        <button class="btn-ocean" type="submit">{{ __('Filter') }}</button>
    </form>

    <section class="rpt-panel">
        <div class="rpt-panel-head">
            <div>
                <h2>{{ __('Tasks per staff') }}</h2>
                <p>{{ __('Workload in the selected date range.') }}</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table-clean">
                <thead>
                    <tr>
                        <th>{{ __('Staff') }}</th>
                        <th>{{ __('Tasks') }}</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($report['by_staff'] as $row)
                    <tr>
                        <td>{{ $row->assignee?->name ?? '—' }}</td>
                        <td><strong>{{ $row->total }}</strong></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="2">
                            <div class="hk-empty">
                                <i class="bi bi-bar-chart"></i>
                                <strong>{{ __('No staff task data') }}</strong>
                                <span>{{ __('Try a wider date range once tasks start flowing.') }}</span>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @endif
</div>

<style>
.hk-page { display:flex; flex-direction:column; gap:0; }
.hk-tabs { margin-bottom:16px; scrollbar-width:none; -ms-overflow-style:none; }
.hk-tabs::-webkit-scrollbar { display:none; }
.hk-stats { margin-bottom:14px; }
.hk-stats-secondary { margin-bottom:16px; opacity:.98; }
.hk-stats strong.is-info { color:#0369a1; }
.hk-sub { font-size:12px; color:var(--admin-muted); margin-top:2px; }
.hk-empty {
    display:flex; flex-direction:column; align-items:center; justify-content:center;
    gap:6px; text-align:center; padding:28px 16px; color:var(--admin-muted);
}
.hk-empty i { font-size:22px; color:#94a3b8; }
.hk-empty strong { color:var(--admin-ink); font-size:14px; font-weight:650; }
.hk-empty span { font-size:12.5px; max-width:280px; line-height:1.45; }
.hk-empty-pad { padding:40px 20px; }
.hk-activity { list-style:none; margin:0; padding:8px 16px 16px; display:flex; flex-direction:column; gap:0; }
.hk-activity li {
    display:flex; flex-direction:column; gap:2px;
    padding:12px 0; border-bottom:1px solid #eef2f7;
}
.hk-activity li:last-child { border-bottom:0; }
.hk-activity-main { display:flex; flex-wrap:wrap; gap:6px 10px; align-items:baseline; }
.hk-activity-main span { font-size:12.5px; color:var(--admin-muted); }
.hk-activity small { color:#94a3b8; font-size:11.5px; }
.hk-pill {
    display:inline-flex; align-items:center; color:#fff; border-radius:999px;
    padding:3px 9px; font-size:11px; font-weight:700; text-transform:capitalize; letter-spacing:.01em;
}
.hk-priority {
    display:inline-flex; align-items:center; border-radius:999px; padding:2px 8px;
    font-size:11px; font-weight:700; text-transform:capitalize; background:#f1f5f9; color:#475569;
}
.hk-priority-urgent, .hk-priority-high { background:#fff1f2; color:#be123c; }
.hk-priority-normal { background:#eff6ff; color:#1d4ed8; }
.hk-priority-low { background:#f8fafc; color:#64748b; }
.hk-color-green, .hk-pill.hk-approved, .hk-pill.hk-completed { background:#16a34a; }
.hk-color-red { background:#dc2626; }
.hk-color-orange, .hk-pill.hk-pending, .hk-pill.hk-requested { background:#ea580c; }
.hk-color-yellow, .hk-pill.hk-in_progress, .hk-pill.hk-accepted { background:#ca8a04; color:#111 !important; }
.hk-color-blue, .hk-pill.hk-inspection_required, .hk-pill.hk-assigned { background:#2563eb; }
.hk-color-gray, .hk-pill.hk-rejected, .hk-pill.hk-cancelled { background:#64748b; }
.hk-map-shell {
    border:1px solid var(--admin-line); border-radius:14px;
    background:var(--admin-surface, #fff); overflow:hidden; color:var(--admin-ink);
}
.hk-map-toolbar {
    display:flex; gap:12px; padding:12px 14px; border-bottom:1px solid var(--admin-line);
    flex-wrap:wrap; align-items:center; justify-content:space-between;
    background:var(--admin-surface, #fff);
}
.hk-map-filters { display:flex; gap:8px; flex-wrap:wrap; flex:1; min-width:0; }
.hk-map-filters .form-control-clean { min-width:220px; max-width:320px; }
.hk-map-filters .form-select-clean { min-width:160px; }
.hk-zoom { display:inline-flex; align-items:center; gap:6px; }
.hk-zoom-label { font-size:12px; font-weight:650; color:var(--admin-muted); min-width:40px; text-align:center; }
.hk-map-layout { display:grid; grid-template-columns:minmax(0,1fr) 300px; min-height:560px; }
.hk-map-toolbar-meta { display:flex; flex-wrap:wrap; align-items:center; gap:10px; justify-content:flex-end; }
.hk-map-place {
    display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:600;
    color:var(--admin-muted); max-width:280px;
}
.hk-map-place i { color:#0ea5e9; }
.hk-map-fit { height:32px; padding:0 10px; font-size:12px; }
.hk-map-canvas-wrap {
    position:relative; overflow:hidden; min-height:560px; background:#0f172a;
}
.hk-leaflet-map { width:100%; height:560px; min-height:560px; }
.hk-map-badge {
    position:absolute; left:12px; top:12px; z-index:500;
    display:flex; flex-direction:column; gap:1px; padding:8px 12px;
    border-radius:10px; background:rgba(15,23,42,.72); color:#e2e8f0;
    border:1px solid rgba(148,163,184,.25); backdrop-filter:blur(6px); pointer-events:none;
}
.hk-map-badge strong { font-size:11px; letter-spacing:.04em; text-transform:uppercase; }
.hk-map-badge span { font-size:12px; color:#cbd5e1; }
.hk-pin {
    border:2px solid rgba(255,255,255,.9); border-radius:12px; min-width:72px; height:34px;
    padding:0 10px; color:#fff; font-size:11px; font-weight:750; letter-spacing:.02em;
    box-shadow:0 8px 18px rgba(15,23,42,.28); white-space:nowrap; display:inline-flex;
    align-items:center; justify-content:center; cursor:pointer;
}
.hk-pin.is-selected { outline:3px solid rgba(56,189,248,.55); transform:scale(1.06); }
.hk-facility-marker {
    text-align:center; color:#e2e8f0; font-size:11px; max-width:92px; line-height:1.15;
}
.hk-facility-marker i {
    display:grid; place-items:center; width:34px; height:34px; margin:0 auto 4px;
    border-radius:12px; background:rgba(15,23,42,.78); border:1px solid rgba(148,163,184,.35);
    color:#7dd3fc; box-shadow:0 6px 14px rgba(0,0,0,.28);
}
.hk-facility-marker em { font-style:normal; font-weight:650; display:block; text-shadow:0 1px 2px rgba(0,0,0,.55); }
.leaflet-container { background:#0f172a; font: inherit; }
.hk-map-shell .leaflet-control-attribution {
    background:rgba(15,23,42,.7); color:#94a3b8; font-size:10px;
}
.hk-map-shell .leaflet-control-attribution a { color:#7dd3fc; }
.hk-map-detail {
    border-left:1px solid var(--admin-line);
    background:var(--admin-surface, #fbfcfd); min-height:100%;
}
.hk-detail-body { padding:16px; }
.hk-detail-top { display:flex; align-items:flex-start; justify-content:space-between; gap:8px; }
.hk-detail-top h3 { margin:0 0 2px; font-size:18px; color:var(--admin-ink); }
.hk-detail-top p { margin:0; font-size:12px; color:var(--admin-muted); text-transform:capitalize; }
.hk-detail-grid { display:grid; grid-template-columns:1fr 1fr; gap:8px; margin:14px 0; }
.hk-detail-grid > div {
    background:var(--admin-surface, #fff); border:1px solid var(--admin-line);
    border-radius:10px; padding:10px;
}
.hk-detail-grid span { display:block; font-size:11px; color:var(--admin-muted); margin-bottom:2px; }
.hk-detail-grid strong { font-size:13px; color:var(--admin-ink); }
.hk-card {
    border:1px solid var(--admin-line); border-radius:10px; padding:10px 12px; margin:10px 0;
    background:var(--admin-surface, #fff);
}
.hk-card h4 { margin:0 0 6px; font-size:13px; color:var(--admin-ink); }
.hk-card p { margin:0; font-size:13px; font-weight:600; color:var(--admin-ink); }
.hk-card small { color:var(--admin-muted); }
.hk-mini {
    display:flex; justify-content:space-between; gap:8px; font-size:12px; padding:6px 0;
    border-bottom:1px dashed var(--admin-line); color:var(--admin-ink);
}
.hk-mini:last-child { border-bottom:0; }
.hk-detail-cta { display:inline-flex; margin-top:8px; }
.hk-legend {
    display:flex; flex-wrap:wrap; gap:10px 14px; padding:10px 14px;
    border-top:1px solid var(--admin-line); font-size:12px;
    background:var(--admin-surface, #fff);
}
.hk-legend-item { display:inline-flex; align-items:center; gap:6px; color:var(--admin-muted); }
.hk-dot { width:10px; height:10px; border-radius:999px; display:inline-block; }

html[data-theme="dark"] .hk-map-shell,
html[data-theme="dark"] .hk-map-toolbar,
html[data-theme="dark"] .hk-map-detail,
html[data-theme="dark"] .hk-legend,
html[data-theme="dark"] .hk-detail-grid > div,
html[data-theme="dark"] .hk-card {
    background: var(--admin-surface) !important;
    border-color: var(--admin-line) !important;
    color: var(--admin-ink);
}
html[data-theme="dark"] .hk-map-place { color: var(--admin-muted); }
html[data-theme="dark"] .hk-activity li { border-bottom-color: var(--admin-line); }
html[data-theme="dark"] tr.is-focus td { background: #1a3148 !important; }
.hk-create { position:relative; }
.hk-create > summary { list-style:none; cursor:pointer; }
.hk-create > summary::-webkit-details-marker { display:none; }
.hk-create-form, .hk-task-form { padding:0 16px 16px; }
.hk-inline-form { display:inline-flex; gap:6px; align-items:center; flex-wrap:wrap; }
.hk-inline-form .form-select-clean { max-width:150px; }
.hk-actions { display:flex; flex-wrap:wrap; gap:6px; align-items:center; margin-top:4px; }
.hk-actions .form-select-clean { max-width:140px; }
.hk-file { max-width:180px; }
.hk-check { display:inline-flex; align-items:center; gap:8px; font-weight:600; }
.hk-datebar { margin-bottom:14px; }
.hk-tasks-solo { grid-template-columns:1fr; }
tr.is-focus td { background:#eff6ff; }
@media (max-width: 960px) {
    .hk-map-layout { grid-template-columns:1fr; }
    .hk-map-detail { border-left:0; border-top:1px solid var(--admin-line); }
    .hk-leaflet-map { height:420px; min-height:420px; }
    .hk-map-canvas-wrap { min-height:420px; }
}
</style>

@push('scripts')
<script>
function hkMap(payload, focusUnit) {
    return {
        units: payload.units || [],
        facilities: payload.facilities || [],
        visibleUnits: payload.units || [],
        selected: null,
        q: '',
        status: '',
        zoomLabel: '18',
        map: null,
        unitLayer: null,
        facilityLayer: null,
        unitMarkers: {},
        init() {
            this.$nextTick(() => this.waitForLeaflet(focusUnit));
        },
        waitForLeaflet(focusUnit, tries = 0) {
            if (typeof L !== 'undefined') {
                this.bootMap(focusUnit);
                return;
            }
            if (tries > 40) return;
            setTimeout(() => this.waitForLeaflet(focusUnit, tries + 1), 50);
        },
        bootMap(focusUnit) {
            const el = document.getElementById('hkLeafletMap');
            if (!el || this.map) return;

            const center = payload.center || { lat: 10.5807, lng: 124.7656 };
            this.map = L.map(el, {
                center: [center.lat, center.lng],
                zoom: 18,
                zoomControl: false,
                attributionControl: true,
            });

            L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
                attribution: 'Tiles &copy; Esri · Resort footprint aligned to Maslug, Baybay City',
                maxZoom: 19,
            }).addTo(this.map);

            L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}', {
                maxZoom: 19,
                opacity: 0.85,
            }).addTo(this.map);

            this.facilityLayer = L.layerGroup().addTo(this.map);
            this.unitLayer = L.layerGroup().addTo(this.map);

            (this.facilities || []).forEach((fac) => {
                if (fac.lat == null || fac.lng == null) return;
                const icon = L.divIcon({
                    className: 'hk-leaflet-facility',
                    html: `<div class="hk-facility-marker"><i class="bi ${fac.icon || 'bi-geo'}"></i><em>${this.escape(fac.name)}</em></div>`,
                    iconSize: [88, 54],
                    iconAnchor: [44, 27],
                });
                L.marker([fac.lat, fac.lng], { icon, interactive: false, keyboard: false }).addTo(this.facilityLayer);
            });

            this.renderUnits();
            this.fitResort();
            this.map.on('zoomend', () => { this.zoomLabel = String(this.map.getZoom()); });
            this.zoomLabel = String(this.map.getZoom());

            if (focusUnit) {
                const unit = this.units.find(u => Number(u.id) === Number(focusUnit));
                if (unit) this.selectUnit(unit, true);
            }

            setTimeout(() => this.map.invalidateSize(), 80);
        },
        escape(value) {
            return String(value ?? '').replace(/[&<>"']/g, ch => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
            }[ch]));
        },
        renderUnits() {
            if (!this.unitLayer) return;
            this.unitLayer.clearLayers();
            this.unitMarkers = {};
            this.visibleUnits.forEach((unit) => {
                if (unit.lat == null || unit.lng == null) return;
                const selected = this.selected && Number(this.selected.id) === Number(unit.id);
                const icon = L.divIcon({
                    className: 'hk-leaflet-pin',
                    html: `<button type="button" class="hk-pin hk-color-${unit.color}${selected ? ' is-selected' : ''}">${this.escape(unit.unit_number)}</button>`,
                    iconSize: [84, 36],
                    iconAnchor: [42, 18],
                });
                const marker = L.marker([unit.lat, unit.lng], { icon, riseOnHover: true })
                    .on('click', () => this.selectUnit(unit, true))
                    .addTo(this.unitLayer);
                this.unitMarkers[unit.id] = marker;
            });
        },
        selectUnit(unit, fly = false) {
            this.selected = unit;
            this.renderUnits();
            if (fly && this.map && unit.lat != null) {
                this.map.panTo([unit.lat, unit.lng], { animate: true });
            }
        },
        clearSelection() {
            this.selected = null;
            this.renderUnits();
        },
        filter() {
            const q = this.q.trim().toLowerCase();
            this.visibleUnits = this.units.filter(u => {
                const okQ = !q || String(u.unit_number).toLowerCase().includes(q) || String(u.map_zone || '').toLowerCase().includes(q);
                const okS = !this.status || u.housekeeping_status === this.status;
                return okQ && okS;
            });
            if (this.selected && !this.visibleUnits.some(u => Number(u.id) === Number(this.selected.id))) {
                this.selected = null;
            }
            this.renderUnits();
        },
        setZoom(delta) {
            if (!this.map) return;
            this.map.setZoom(this.map.getZoom() + delta);
        },
        fitResort() {
            if (!this.map) return;
            const points = [
                ...this.visibleUnits.map(u => [u.lat, u.lng]),
                ...this.facilities.map(f => [f.lat, f.lng]),
            ].filter(p => p[0] != null && p[1] != null);
            if (points.length) {
                this.map.fitBounds(points, { padding: [36, 36], maxZoom: 19 });
            } else if (payload.center) {
                this.map.setView([payload.center.lat, payload.center.lng], 18);
            }
            this.zoomLabel = String(this.map.getZoom());
        },
    }
}
</script>
@endpush
@endsection
