@extends('layouts.app')

@section('title', 'Activities - Talisay Smart Tourism')

@push('styles')
<style>
    .modal-dialog.unit-modal-dialog { max-width: 760px; max-height: calc(100vh - 2.5rem); margin: 1.25rem auto; }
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
    #activityStatusModal .modal-dialog { max-width: 600px; }
    #activityStatusModal .modal-body { padding: 1.2rem 1.4rem; display: flex; flex-direction: column; gap: 0.95rem; overflow-x: hidden; }
    #activityStatusModal .manual-row { grid-template-columns: 140px minmax(0, 1fr); gap: 0.85rem; align-items: start; }
    @media (max-width: 576px) { #activityStatusModal .manual-row { grid-template-columns: 1fr; gap: 0.35rem; } }
    #activityStatusModal .manual-row > label { padding-top: 0.45rem; font-size: 12.5px; font-weight: 700; color: #334155; }
    #activityStatusModal .manual-row > div,
    #activityStatusModal select,
    #activityStatusModal textarea { width: 100% !important; max-width: 100% !important; min-width: 0; box-sizing: border-box; }
    #activityStatusModal .us-date-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.65rem; }
    @media (max-width: 480px) { #activityStatusModal .us-date-grid { grid-template-columns: 1fr; } }
    #activityStatusModal .us-sub-lbl { display: block; font-size: 11.5px; font-weight: 700; color: #64748b; margin-bottom: 4px; }
    #activityStatusModal #actStatusReason { min-height: 76px; resize: vertical; }
    #activityStatusModal .us-dp-wrap { position: relative; width: 100%; }
    #activityStatusModal .us-dp-btn {
        width: 100%; min-height: 38px; padding: 7px 10px; border: 1px solid #cbd5e1; border-radius: 10px;
        background: #fff; color: #0f172a; font-size: 12.5px; display: flex; align-items: center;
        justify-content: space-between; gap: 6px; cursor: pointer; text-align: left;
    }
    #activityStatusModal .us-dp-btn:hover { border-color: #94a3b8; }
    #activityStatusModal .us-dp-btn.is-active { border-color: #0284c7; box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.14); }
    #activityStatusModal .us-dp-btn .is-placeholder { color: #94a3b8; }
    #activityStatusModal .us-dp-pop { margin-top: 8px; padding: 10px; border: 1px solid #cbd5e1; border-radius: 12px; background: #fff; box-shadow: 0 12px 26px rgba(15, 23, 42, 0.12); }
    #activityStatusModal .us-dp-head { display: flex; align-items: center; justify-content: space-between; gap: 6px; margin-bottom: 8px; }
    #activityStatusModal .us-dp-title { font-size: 12.5px; font-weight: 800; color: #0f172a; }
    #activityStatusModal .us-dp-nav { width: 26px; height: 26px; border: 1px solid #e2e8f0; border-radius: 7px; background: #fff; color: #334155; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; }
    #activityStatusModal .us-dp-nav:hover { background: #f1f5f9; }
    #activityStatusModal .us-dp-wk { display: grid; grid-template-columns: repeat(7, 1fr); gap: 3px; margin-bottom: 4px; text-align: center; font-size: 10px; font-weight: 700; color: #64748b; }
    #activityStatusModal .us-dp-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 3px; }
    #activityStatusModal .us-dp-day { height: 30px; border: 1px solid transparent; border-radius: 7px; background: transparent; color: #0f172a; font-size: 12px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; }
    #activityStatusModal .us-dp-day:hover:not(:disabled) { background: #e0f2fe; color: #0369a1; }
    #activityStatusModal .us-dp-day.is-outside { color: #cbd5e1; }
    #activityStatusModal .us-dp-day.is-today { border-color: #94a3b8; font-weight: 800; }
    #activityStatusModal .us-dp-day.is-selected { background: #0284c7; color: #fff; font-weight: 800; }
    #activityStatusModal .us-dp-day.is-in-range { background: #e0f2fe; color: #0369a1; }
    #activityStatusModal .us-dp-day.is-booked { opacity: 0.36; filter: blur(0.65px); background: #fee2e2; color: #991b1b; text-decoration: line-through; cursor: not-allowed; }
    #activityStatusModal .us-dp-day.is-past { opacity: 0.32; color: #94a3b8; cursor: not-allowed; }
    #activityStatusModal .us-dp-foot { margin-top: 8px; padding-top: 6px; border-top: 1px solid #f1f5f9; display: flex; align-items: center; justify-content: space-between; font-size: 10.5px; color: #64748b; }

    #activityScheduleModal .modal-body { padding: 20px 24px 22px !important; background: #f8fafc; }
    .usched-layout { display: grid; grid-template-columns: minmax(0, 1.7fr) minmax(310px, 1fr); gap: 18px; align-items: start; }
    @media (max-width: 980px) { .usched-layout { grid-template-columns: 1fr; } }
    .usched-cal-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 16px; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04); }
    .usched-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding-bottom: 12px; margin-bottom: 12px; border-bottom: 1px solid #f1f5f9; }
    .usched-nav { display: inline-flex; align-items: center; gap: 6px; }
    .usched-month-lbl { font-size: 0.96rem; font-weight: 800; color: #0f172a; min-width: 138px; text-align: center; }
    .usched-legend { display: flex; flex-wrap: wrap; gap: 10px; font-size: 11px; font-weight: 700; color: #475569; }
    .usched-legend span { display: inline-flex; align-items: center; gap: 5px; }
    .usched-dot { width: 8px; height: 8px; border-radius: 999px; display: inline-block; }
    .usched-dot.is-nightly { background: #0284c7; }
    .usched-dot.is-hourly { background: #7c3aed; }
    .usched-dot.is-exclusive { background: #d97706; }
    .usched-dot.is-unavail { background: #dc2626; }
    .usched-grid-head { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; margin-bottom: 6px; }
    .usched-grid-head div { text-align: center; font-size: 10.5px; font-weight: 800; color: #64748b; padding: 3px 0; text-transform: uppercase; letter-spacing: 0.05em; }
    .usched-grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; }
    .usched-cell { min-height: 70px; padding: 6px; border: 1px solid #e2e8f0; border-radius: 10px; background: #fff; text-align: left; display: flex; flex-direction: column; gap: 4px; cursor: pointer; outline: none; overflow: hidden; }
    .usched-cell:hover { border-color: #94a3b8; background: #f8fafc; }
    .usched-cell.is-outside { opacity: 0.4; background: #f8fafc; }
    .usched-cell.has-booking { background: #f0f9ff; border-color: #bae6fd; }
    .usched-cell.has-hourly { background: #f5f3ff; border-color: #ddd6fe; }
    .usched-cell.has-exclusive { background: #fffbeb; border-color: #fde68a; }
    .usched-cell.has-unavail { background: #fef2f2; border-color: #fecaca; }
    .usched-cell.is-today { border-color: #94a3b8; }
    .usched-cell.is-selected { border: 2px solid #0284c7 !important; box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.15); background: #e0f2fe; opacity: 1; }
    .usched-day-num { font-size: 11.5px; font-weight: 800; color: #0f172a; display: flex; align-items: center; justify-content: space-between; line-height: 1.1; }
    .usched-today-tag { font-size: 9px; font-weight: 800; color: #0284c7; background: #e0f2fe; padding: 1px 5px; border-radius: 999px; }
    .usched-pill { font-size: 10px; line-height: 1.15; padding: 3px 5px; border-radius: 6px; display: flex; flex-direction: column; gap: 1px; overflow: hidden; border-left: 2.5px solid transparent; }
    .usched-pill strong { font-size: 10px; font-weight: 800; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: block; }
    .usched-pill small { font-size: 8.5px; font-weight: 700; opacity: 0.85; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: block; }
    .usched-pill.is-nightly { background: #e0f2fe; color: #0369a1; border-left-color: #0284c7; }
    .usched-pill.is-hourly { background: #ede9fe; color: #6d28d9; border-left-color: #7c3aed; }
    .usched-pill.is-exclusive { background: #fef3c7; color: #b45309; border-left-color: #d97706; }
    .usched-pill.is-unavail { background: #fee2e2; color: #b91c1c; border-left-color: #dc2626; }
    .usched-detail-card { border: 1px solid #e2e8f0; border-radius: 14px; background: #fff; padding: 16px; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04); display: flex; flex-direction: column; gap: 14px; }
    .usched-detail-head { padding-bottom: 10px; border-bottom: 1px solid #f1f5f9; }
    .usched-upcoming-bar { display: flex; flex-direction: column; gap: 6px; max-height: 210px; overflow-y: auto; padding-right: 2px; }
    .usched-jump-row { width: 100%; display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 10px; border: 1px solid #e2e8f0; border-radius: 10px; background: #f8fafc; color: #0f172a; font-size: 12px; text-align: left; cursor: pointer; }
    .usched-jump-row:hover { background: #f0f9ff; border-color: #7dd3fc; }
    .usched-jump-meta { min-width: 0; display: flex; flex-direction: column; gap: 1px; }
    .usched-jump-meta strong { font-size: 12px; font-weight: 700; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .usched-jump-meta span { font-size: 11px; color: #64748b; font-weight: 600; }
    .usched-booking-item { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 12px 14px; font-size: 12.5px; display: flex; flex-direction: column; gap: 6px; }
    .usched-badge { display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 999px; font-size: 10.5px; font-weight: 700; flex-shrink: 0; }
    .usched-badge.is-nightly { background: #e0f2fe; color: #0369a1; }
    .usched-badge.is-hourly { background: #ede9fe; color: #6d28d9; }
    .usched-badge.is-exclusive { background: #fef3c7; color: #b45309; }
    .usched-badge.is-unavail { background: #fee2e2; color: #b91c1c; }
    .unit-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 11.5px;
        font-weight: 700;
        border: 1px solid transparent;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .unit-status-pill.is-available { background: #ecfdf5; color: #065f46; border-color: #a7f3d0; }
    .unit-status-pill.is-maintenance { background: #fffbeb; color: #92400e; border-color: #fde68a; }
    .unit-status-pill.is-unavailable { background: #fff1f2; color: #9f1239; border-color: #fecdd3; }
    .unit-thumb-btn { border: 0; padding: 0; background: transparent; cursor: pointer; border-radius: 10px; overflow: hidden; display: block; width: 100%; height: 100%; }
    .unit-thumb-btn img { width: 100%; height: 100%; object-fit: cover; display: block; transition: transform .18s ease; }
    .unit-thumb-btn:hover img { transform: scale(1.06); }
    .unit-file-bar {
        position: relative; display: flex; align-items: center; gap: 10px; min-height: 44px;
        padding: 6px 10px; border: 1px solid #cbd5e1; border-radius: 10px; background: #fff;
        width: 100%; box-sizing: border-box;
    }
    .unit-file-bar:focus-within { border-color: #0284c7; box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.14); }
    .unit-file-native { position: absolute; width: 1px; height: 1px; opacity: 0; pointer-events: none; overflow: hidden; }
    .unit-file-btn {
        display: inline-flex !important; align-items: center; justify-content: center; padding: 6px 12px;
        border: 1px solid #cbd5e1; border-radius: 8px; background: #f8fafc; color: #0f172a;
        font-size: 12.5px !important; font-weight: 700 !important; cursor: pointer; white-space: nowrap;
        flex-shrink: 0; margin: 0 !important;
    }
    .unit-file-btn:hover { background: #e2e8f0; border-color: #94a3b8; }
    .unit-file-list { flex: 1 1 auto; min-width: 0; display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
    .unit-file-empty { font-size: 12.5px; color: #64748b; font-weight: 500; }
    .unit-file-pill {
        display: inline-flex; align-items: center; gap: 6px; max-width: 100%; padding: 3px 8px;
        border-radius: 7px; background: #f1f5f9; border: 1px solid #e2e8f0; font-size: 12px; color: #0f172a;
    }
    .unit-file-pill.is-new { background: #e0f2fe; border-color: #bae6fd; color: #0369a1; }
    .unit-file-name {
        border: 0; background: transparent; padding: 0; font-size: 12px; font-weight: 600; color: inherit;
        max-width: 170px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; text-align: left;
    }
    button.unit-file-name { cursor: pointer; }
    button.unit-file-name:hover { color: #0284c7; text-decoration: underline; }
    .unit-file-rm { border: 0; background: transparent; padding: 0 2px; color: #64748b; font-size: 15px; line-height: 1; font-weight: 700; cursor: pointer; flex-shrink: 0; }
    .unit-file-rm:hover { color: #dc2626; }
</style>
@endpush

@section('content')
<div class="res-head">
    <div>
        <h1>{{ __('Activities') }}</h1>
        <p>{{ __('Manage resort activities with consistent add, edit, and delete controls, pricing, and daily guest limits.') }}</p>
    </div>
    <div class="res-head-actions">
        <button type="button" class="btn-ocean" data-bs-toggle="modal" data-bs-target="#createActivityModal">
            <i class="bi bi-plus-lg"></i>
            <span>{{ __('Add activity') }}</span>
        </button>
    </div>
</div>

@if(session('success'))
    <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-800">{{ session('error') }}</div>
@endif
@if(isset($errors) && $errors->any())
    <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-800">{{ $errors->first() }}</div>
@endif

<div class="unit-stats unit-stats-variants">
    <div><span>{{ __('Activities') }}</span><strong>{{ $activities->count() }}</strong></div>
    <div><span>{{ __('Available') }}</span><strong class="is-good">{{ $showing }}</strong></div>
    <div><span>{{ __('Unavailable') }}</span><strong class="{{ $activities->count() - $showing > 0 ? 'is-bad' : '' }}">{{ $activities->count() - $showing }}</strong></div>
</div>

<div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden mb-6">
    <div class="res-toolbar">
        <select id="activityStatusFilter" class="form-select-clean res-select" aria-label="{{ __('Filter by status') }}">
            <option value="all">{{ __('Status: all') }}</option>
            <option value="active">{{ __('Available') }}</option>
            <option value="inactive">{{ __('Unavailable') }}</option>
        </select>
        <div class="res-search unit-search">
            <i class="bi bi-search"></i>
            <input type="search" id="activitySearch" class="form-control-clean" placeholder="{{ __('Find an activity...') }}" aria-label="{{ __('Find an activity') }}">
        </div>
        <span class="unit-count" id="activityCount">{{ $activities->count() }} {{ $activities->count() === 1 ? __('activity') : __('activities') }}</span>
    </div>

    <div class="table-responsive">
        <table class="table-clean unit-table">
            <thead>
                <tr>
                    <th>{{ __('Activity') }}</th>
                    <th>{{ __('Price') }}</th>
                    <th class="text-center">{{ __('Available') }}</th>
                    <th class="text-center">{{ __('Max guests / booking') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th class="text-center"></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($activities as $activity)
                    @php
                        $payload = [
                            'id' => $activity->id,
                            'title' => $activity->title,
                            'description' => $activity->description,
                            'schedule' => $activity->schedule,
                            'duration' => $activity->duration,
                            'price' => $activity->price,
                            'max_guests' => $activity->max_guests,
                            'daily_limit' => $activity->daily_limit,
                            'icon' => $activity->icon ?: 'bi-water',
                            'image_url' => $activity->imageUrl(),
                            'is_active' => (bool) $activity->is_active,
                            'is_bookable' => (bool) $activity->is_bookable,
                        ];
                    @endphp
                    <tr class="activity-row"
                        data-search="{{ strtolower($activity->title.' '.$activity->description) }}"
                        data-status="{{ $activity->is_active ? 'active' : 'inactive' }}">
                        <td>
                            <div class="unit-cell">
                                <div class="unit-thumb">
                                    @if($activity->imageUrl())
                                        <button type="button" class="unit-thumb-btn"
                                            title="{{ __('View photo of') }} {{ $activity->title }}"
                                            onclick="openActPhotoPreview({{ Js::from($activity->title) }}, {{ Js::from($activity->imageUrl()) }})">
                                            <img src="{{ $activity->imageUrl() }}" alt="{{ $activity->title }}" loading="lazy">
                                        </button>
                                    @else
                                        <i class="bi {{ $activity->icon ?: 'bi-water' }}"></i>
                                    @endif
                                </div>
                                <div>
                                    <div class="unit-name">{{ $activity->title }}</div>
                                    <div class="res-note">{{ \Illuminate\Support\Str::limit($activity->description ?: __('Resort activity'), 65) }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="res-money">
                            <strong>{{ $activity->price !== null ? '₱'.number_format((float) $activity->price, 2) : __('Free') }}</strong>
                        </td>
                        <td class="text-center font-semibold text-slate-700">{{ $activity->daily_limit ?: '—' }}</td>
                        <td class="text-center font-semibold text-slate-700">{{ $activity->max_guests ?: '—' }}</td>
                        <td>
                            @php
                                $aStatus = $activity->effectiveStatus();
                                $aHasActive = $activity->hasActiveOrUpcomingBookings();
                                $aHasSched = $activity->hasScheduledUnavailability();
                                $aPillClass = ($aStatus === \App\Models\ResortActivity::STATUS_UNDER_MAINTENANCE || ($aHasSched && $activity->status === \App\Models\ResortActivity::STATUS_UNDER_MAINTENANCE))
                                    ? 'is-maintenance'
                                    : (($aStatus === \App\Models\ResortActivity::STATUS_UNAVAILABLE || $aHasSched) ? 'is-unavailable' : 'is-available');
                            @endphp
                            <button type="button"
                                class="unit-status-pill {{ $aPillClass }}"
                                onclick="openActivityStatusModal({{ Js::from([
                                    'id' => $activity->id,
                                    'title' => $activity->title,
                                    'status' => $aHasSched ? $activity->status : $aStatus,
                                    'reason' => $activity->status_reason ?? '',
                                    'has_bookings' => $aHasActive,
                                    'unavailable_from' => $activity->unavailable_from?->format('Y-m-d') ?? '',
                                    'unavailable_until' => $activity->unavailableUntilDate()?->format('Y-m-d') ?? '',
                                ]) }})"
                                title="{{ __('Change status or schedule/reschedule unavailability') }}">
                                <i class="bi {{ $aPillClass === 'is-available' ? 'bi-check-circle-fill' : ($aPillClass === 'is-maintenance' ? 'bi-tools' : 'bi-slash-circle') }}"></i>
                                <span>{{ $activity->statusLabel() }}</span>
                            </button>
                            @if($aHasSched)
                                <div class="res-note mt-1 text-rose-700 font-semibold" title="{{ $activity->status_reason }}">
                                    <i class="bi bi-calendar-x me-1"></i>{{ $activity->unavailableDateRangeLabel() }}
                                </div>
                            @elseif(!$activity->is_active && $activity->status_reason)
                                <div class="res-note mt-1" title="{{ $activity->status_reason }}">{{ \Illuminate\Support\Str::limit($activity->status_reason, 45) }}</div>
                            @endif
                            @if($aHasActive)
                                <div class="res-note mt-1 text-sky-700">{{ __('Has active booking') }}</div>
                            @endif
                        </td>
                        <td class="text-center">
                            <button type="button" class="font-medium text-slate-500 hover:text-sky-700 hover:underline bg-transparent border-0 p-0" style="font-size:11px;white-space:nowrap;cursor:pointer;"
                                title="Booking calendar & schedule for {{ $activity->title }}"
                                onclick="openActivityScheduleModal({{ $activity->id }}, {{ Js::from($activity->title) }})">
                                {{ __('View calendar') }}
                            </button>
                        </td>
                        <td class="text-end">
                            <div class="unit-actions">
                                <button type="button"
                                        class="res-icon-btn"
                                        title="{{ __('Edit') }} {{ $activity->title }}"
                                        aria-label="{{ __('Edit') }} {{ $activity->title }}"
                                        data-activity='@json($payload)'
                                        onclick="openEditActivityModal(this)">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <button type="button"
                                        class="res-icon-btn unit-delete"
                                        title="{{ __('Delete') }} {{ $activity->title }}"
                                        aria-label="{{ __('Delete') }} {{ $activity->title }}"
                                        data-id="{{ $activity->id }}"
                                        data-title="{{ $activity->title }}"
                                        onclick="openDeleteActivityModal(this)">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center py-12 text-slate-400">
                            <p class="text-sm mb-0">{{ __('No activities yet. Use Add activity to create the first one.') }}</p>
                        </td>
                    </tr>
                @endforelse
                @if($activities->isNotEmpty())
                    <tr id="activityNoMatch" hidden>
                        <td colspan="7" class="text-center py-10 text-slate-400">
                            <p class="text-sm mb-0">{{ __('No activities match your search or filter.') }}</p>
                        </td>
                    </tr>
                @endif
            </tbody>
        </table>
    </div>
</div>

{{-- Add Activity Modal --}}
<div class="modal fade" id="createActivityModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered unit-modal-dialog">
        <div class="modal-content manual-modal unit-modal-content">
            <form action="{{ route('activities.store') }}" method="POST" enctype="multipart/form-data" class="unit-modal-form">
                @csrf
                <div class="manual-head">
                    <div>
                        <h5>{{ __('Add activity') }}</h5>
                        <p>{{ __('Fill in the activity details, pricing, and guest limits.') }}</p>
                    </div>
                    <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="modal-body unit-modal-body">
                    @if($errors->any() && ! old('_method'))
                    <div class="unit-modal-error" role="alert">{{ $errors->first() }}</div>
                    @endif
                    @include('activities.fields', ['activity' => null, 'mode' => 'create'])
                </div>
                <div class="manual-foot">
                    <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn-ocean">{{ __('Add activity') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Edit Activity Modal --}}
<div class="modal fade" id="editActivityModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered unit-modal-dialog">
        <div class="modal-content manual-modal unit-modal-content">
            <form id="editActivityForm" action="{{ old('editing_id') ? url('/activities-manage/'.old('editing_id')) : '' }}" method="POST" enctype="multipart/form-data" class="unit-modal-form">
                @csrf
                @method('PUT')
                <input type="hidden" name="editing_id" id="editActivityId" value="{{ old('editing_id') }}">
                <div class="manual-head">
                    <div>
                        <h5 id="editActivityTitle">{{ __('Edit activity') }}</h5>
                        <p>{{ __('Update the title, description, price, photo, or availability.') }}</p>
                    </div>
                    <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="modal-body unit-modal-body">
                    @if($errors->any() && old('_method') === 'PUT')
                    <div class="unit-modal-error" role="alert">{{ $errors->first() }}</div>
                    @endif
                    @include('activities.fields', ['activity' => null, 'mode' => 'edit'])
                </div>
                <div class="manual-foot">
                    <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn-ocean">{{ __('Save changes') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Delete Activity Confirmation Modal --}}
<div class="modal fade" id="deleteActivityModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content manual-modal">
            <form id="deleteActivityForm" action="" method="POST">
                @csrf
                @method('DELETE')
                <div class="manual-head">
                    <div>
                        <h5 id="deleteActivityTitle">{{ __('Delete activity') }}</h5>
                        <p>{{ __('Confirm removal of this activity from the resort catalog.') }}</p>
                    </div>
                    <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="modal-body text-sm text-slate-600">
                    <p class="mb-0" id="deleteActivityMessage">{{ __('Are you sure you want to delete this activity? This action cannot be undone.') }}</p>
                </div>
                <div class="manual-foot">
                    <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn-ocean" style="background:#dc2626;border-color:#dc2626;">{{ __('Delete activity') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Activity Status & Schedule Modal --}}
<div class="modal fade" id="activityStatusModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content manual-modal">
            <form id="activityStatusForm" method="POST" action="">
                @csrf
                <div class="manual-head">
                    <div>
                        <h5 id="actStatusModalTitle">{{ __('Update Activity Status') }}</h5>
                        <p>{{ __('Set availability or maintenance status. Guests will see the reason when unavailable.') }}</p>
                    </div>
                    <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="modal-body space-y-3">
                    <div id="actStatusBookingWarn" class="hidden rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs font-semibold text-amber-900">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        {{ __('This activity has active or upcoming bookings. You cannot block all dates indefinitely — choose "Schedule / Reschedule for specific dates" below instead.') }}
                    </div>
                    <div class="manual-row">
                        <label for="actStatusSelect">{{ __('Status') }} <span class="req-star">*</span></label>
                        <select name="status" id="actStatusSelect" class="form-select-clean text-xs" required>
                            <option value="available">{{ __('Available (Bookable)') }}</option>
                            <option value="under_maintenance">{{ __('Under Maintenance') }}</option>
                            <option value="unavailable">{{ __('Unavailable') }}</option>
                        </select>
                    </div>
                    <div id="actStatusReasonWrap" class="space-y-3">
                        <div class="manual-row manual-row-top">
                            <label>{{ __('Schedule') }}</label>
                            <div class="space-y-2 w-full">
                                <select name="unavailable_mode" id="actUnavailableMode" class="form-select-clean text-xs">
                                    <option value="scheduled">{{ __('Schedule / Reschedule for specific dates') }}</option>
                                    <option value="immediate">{{ __('Immediately (all dates until set back to Available)') }}</option>
                                </select>
                                <div id="actUnavailableDatesWrap" class="us-dp-wrap">
                                    <input type="hidden" name="unavailable_from" id="actUnavailableFrom" value="">
                                    <input type="hidden" name="unavailable_until" id="actUnavailableUntil" value="">
                                    <div class="us-date-grid">
                                        <div>
                                            <span class="us-sub-lbl">{{ __('From date') }}</span>
                                            <button type="button" id="actDpFromBtn" class="us-dp-btn" aria-label="{{ __('Unavailable from') }}">
                                                <span id="actDpFromText" class="is-placeholder">mm/dd/yyyy</span>
                                                <i class="bi bi-calendar3 text-slate-400"></i>
                                            </button>
                                        </div>
                                        <div>
                                            <span class="us-sub-lbl">{{ __('Until date') }}</span>
                                            <button type="button" id="actDpUntilBtn" class="us-dp-btn" aria-label="{{ __('Unavailable until') }}">
                                                <span id="actDpUntilText" class="is-placeholder">mm/dd/yyyy</span>
                                                <i class="bi bi-calendar3 text-slate-400"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div id="actDpPop" class="us-dp-pop" hidden>
                                        <div class="us-dp-head">
                                            <button type="button" class="us-dp-nav" id="actDpPrev" aria-label="{{ __('Previous month') }}"><i class="bi bi-chevron-left"></i></button>
                                            <span class="us-dp-title" id="actDpMonthTitle"></span>
                                            <button type="button" class="us-dp-nav" id="actDpNext" aria-label="{{ __('Next month') }}"><i class="bi bi-chevron-right"></i></button>
                                        </div>
                                        <div class="us-dp-wk"><div>Su</div><div>Mo</div><div>Tu</div><div>We</div><div>Th</div><div>Fr</div><div>Sa</div></div>
                                        <div class="us-dp-grid" id="actDpGrid"></div>
                                        <div class="us-dp-foot">
                                            <span><span style="display:inline-block;width:8px;height:8px;border-radius:999px;background:#fca5a5;margin-right:4px;"></span>{{ __('Blurred dates are already booked') }}</span>
                                            <button type="button" id="actDpClear" class="bg-transparent border-0 p-0 text-sky-700 font-bold" style="font-size:11px;cursor:pointer;">{{ __('Clear') }}</button>
                                        </div>
                                    </div>
                                </div>
                                <span class="manual-hint m-0" id="actScheduleModeHint">{{ __('Only the selected dates are blocked; booked dates are blurred and cannot be selected.') }}</span>
                            </div>
                        </div>
                        <div class="manual-row manual-row-top">
                            <label for="actStatusReason">{{ __('Reason (shown to guests)') }} <span class="req-star">*</span></label>
                            <div>
                                <textarea name="status_reason" id="actStatusReason" rows="3" maxlength="500" class="form-control-clean text-xs" placeholder="{{ __('Explain why this activity is under maintenance or unavailable') }}"></textarea>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="manual-foot" style="justify-content:space-between;">
                    <button type="button" id="actStatusOpenCalendarBtn" class="btn-secondary-clean text-xs" style="width:auto;">
                        <i class="bi bi-calendar3 me-1"></i>{{ __('View Calendar') }}
                    </button>
                    <div class="flex items-center gap-2">
                        <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="submit" id="actStatusSubmitBtn" class="btn-ocean">{{ __('Save status') }}</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Activity Booking & Availability Calendar Modal --}}
<div class="modal fade" id="activityScheduleModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered unit-modal-dialog" style="max-width: 1120px;">
        <div class="modal-content manual-modal unit-modal-content">
            <div class="manual-head">
                <div>
                    <h5 id="actScheduleTitle">{{ __('Booking & Availability Calendar') }}</h5>
                    <p id="actScheduleSubtitle">{{ __('Click any date to view booked guest details, booking type, or schedule/reschedule unavailability.') }}</p>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" id="actScheduleEditStatusBtn" class="btn-secondary-clean text-xs" style="width:auto;">
                        <i class="bi bi-sliders me-1"></i>{{ __('Set / Reschedule Status') }}
                    </button>
                    <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
            </div>
            <div class="modal-body unit-modal-body">
                <div id="actScheduleLoading" class="text-center py-8 text-sm text-slate-500">
                    <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>
                    {{ __('Loading booking calendar...') }}
                </div>
                <div id="actScheduleContent" class="usched-layout" hidden>
                    <div class="usched-cal-card">
                        <div class="usched-toolbar">
                            <div class="usched-nav">
                                <button type="button" class="btn-secondary-clean text-xs py-1 px-2.5" id="actSchedPrevBtn" style="width:auto;" aria-label="{{ __('Previous month') }}"><i class="bi bi-chevron-left"></i></button>
                                <span class="usched-month-lbl" id="actSchedMonthLabel"></span>
                                <button type="button" class="btn-secondary-clean text-xs py-1 px-2.5" id="actSchedNextBtn" style="width:auto;" aria-label="{{ __('Next month') }}"><i class="bi bi-chevron-right"></i></button>
                                <button type="button" class="btn-secondary-clean text-xs py-1 px-2.5" id="actSchedTodayBtn" style="width:auto;">{{ __('Today') }}</button>
                            </div>
                            <div class="usched-legend">
                                <span><i class="usched-dot is-nightly"></i>{{ __('Nightly') }}</span>
                                <span><i class="usched-dot is-hourly"></i>{{ __('Hourly') }}</span>
                                <span><i class="usched-dot is-exclusive"></i>{{ __('Exclusive') }}</span>
                                <span><i class="usched-dot is-unavail"></i>{{ __('Unavailable') }}</span>
                            </div>
                        </div>
                        <div class="usched-grid-head"><div>Sun</div><div>Mon</div><div>Tue</div><div>Wed</div><div>Thu</div><div>Fri</div><div>Sat</div></div>
                        <div class="usched-grid" id="actSchedCalendarGrid"></div>
                    </div>
                    <div class="usched-detail-card">
                        <div class="usched-detail-head">
                            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">{{ __('Selected Date') }}</div>
                            <h6 class="text-base font-extrabold text-slate-900 mb-0 mt-0.5" id="actSchedSelectedDateTitle">—</h6>
                        </div>
                        <div id="actSchedSelectedBody" class="space-y-2.5"></div>
                        <div id="actSchedUpcomingWrap" hidden>
                            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2">{{ __('Upcoming Reservations') }}</div>
                            <div class="usched-upcoming-bar" id="actSchedUpcomingList"></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="manual-foot">
                <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Close') }}</button>
            </div>
        </div>
    </div>
</div>
{{-- Activity Photo Preview Modal --}}
<div class="modal fade" id="actPhotoPreviewModal" tabindex="-1" aria-hidden="true" style="z-index: 1070;">
    <div class="modal-dialog modal-lg modal-dialog-centered" style="max-width: 760px;">
        <div class="modal-content manual-modal">
            <div class="manual-head">
                <div>
                    <h5 id="actPhotoPreviewTitle">{{ __('Activity Photo') }}</h5>
                    <p>{{ __('Uploaded activity photo preview.') }}</p>
                </div>
                <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
            <div class="modal-body" style="padding: 18px 20px;">
                <div style="background:#0b1220;border-radius:12px;overflow:hidden;display:flex;align-items:center;justify-content:center;min-height:280px;max-height:66vh;">
                    <img id="actPhotoPreviewStageImg" src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7" alt="" style="max-width:100%;max-height:66vh;width:auto;height:auto;display:block;">
                </div>
            </div>
            <div class="manual-foot">
                <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Close') }}</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function openEditActivityModal(btn) {
    let activity = {};
    try {
        activity = JSON.parse(btn.getAttribute('data-activity') || '{}');
    } catch (e) {
        activity = {};
    }

    const form = document.getElementById('editActivityForm');
    const modal = document.getElementById('editActivityModal');
    if (!form || !modal) return;

    form.action = '/activities-manage/' + encodeURIComponent(activity.id || '');
    const idInput = document.getElementById('editActivityId');
    if (idInput) idInput.value = activity.id || '';
    document.getElementById('editActivityTitle').textContent = activity.title
        ? ('Edit ' + activity.title)
        : 'Edit activity';

    const setVal = (name, value) => {
        const el = form.querySelector('[name="' + name + '"]:not([type="hidden"])')
            || form.querySelector('[name="' + name + '"]');
        if (!el) return;
        if (el.type === 'checkbox') {
            el.checked = !!value;
            return;
        }
        el.value = value == null ? '' : value;
    };

    setVal('title', activity.title || '');
    setVal('description', activity.description || '');
    setVal('schedule', activity.schedule || '');
    setVal('duration', activity.duration || '');
    setVal('price', activity.price ?? '');
    setVal('max_guests', activity.max_guests ?? '');
    setVal('daily_limit', activity.daily_limit ?? '');
    setVal('is_active', activity.is_active !== false);

    const image = form.querySelector('input[name="image"]');
    if (image) image.value = '';
    const rmImg = document.getElementById('editActRemoveImage');
    if (rmImg) rmImg.value = '0';
    window.__editActPhoto = { title: activity.title || 'Activity', url: activity.image_url || null };
    if (typeof syncActPhotoFileBars === 'function') syncActPhotoFileBars();

    if (window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }
}

function openDeleteActivityModal(btn) {
    const id = btn.getAttribute('data-id') || '';
    const title = btn.getAttribute('data-title') || 'this activity';
    const form = document.getElementById('deleteActivityForm');
    const modal = document.getElementById('deleteActivityModal');
    if (!form || !modal) return;

    form.action = '/activities-manage/' + encodeURIComponent(id);
    document.getElementById('deleteActivityTitle').textContent = 'Delete ' + title;
    document.getElementById('deleteActivityMessage').textContent = 'Delete "' + title + '"? It will be removed from the public Activities page and booking form. Activities with active upcoming bookings cannot be deleted.';

    if (window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }
}

document.addEventListener('DOMContentLoaded', function () {
    const search = document.getElementById('activitySearch');
    const filter = document.getElementById('activityStatusFilter');
    const count = document.getElementById('activityCount');
    const noMatch = document.getElementById('activityNoMatch');
    const rows = Array.from(document.querySelectorAll('.activity-row'));

    function applyFilter() {
        const term = (search?.value || '').trim().toLowerCase();
        const status = filter?.value || 'all';
        let shown = 0;
        rows.forEach((row) => {
            const matchTerm = !term || (row.dataset.search || '').includes(term);
            const matchStatus = status === 'all' || row.dataset.status === status;
            const visible = matchTerm && matchStatus;
            row.hidden = !visible;
            if (visible) shown++;
        });
        if (noMatch) noMatch.hidden = rows.length === 0 || shown > 0;
        if (count) count.textContent = shown + ' ' + (shown === 1 ? 'activity' : 'activities');
    }

    search?.addEventListener('input', applyFilter);
    filter?.addEventListener('change', applyFilter);

    @if($errors->any() && ! old('_method'))
    const createModal = document.getElementById('createActivityModal');
    if (createModal && window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(createModal).show();
    }
    @elseif($errors->any() && old('_method') === 'PUT')
    const editModal = document.getElementById('editActivityModal');
    if (editModal && window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(editModal).show();
    }
    @endif
});

(function () {
    let currentStatusAct = null;
    const dpState = { bookedMap: {}, activePart: 'from', year: new Date().getFullYear(), month: new Date().getMonth() };
    const pad2 = (n) => String(n).padStart(2, '0');
    const toIso = (y, m, d) => `${y}-${pad2(m + 1)}-${pad2(d)}`;
    const prettyIso = (iso) => { const p = String(iso || '').split('-'); return p.length === 3 ? `${p[1]}/${p[2]}/${p[0]}` : 'mm/dd/yyyy'; };
    const weekdayOf = (iso) => { const d = new Date(iso + 'T00:00:00'); return isNaN(d.getTime()) ? '' : d.toLocaleDateString('en-US', { weekday: 'long' }); };
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (m) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
    const kindClass = (k) => k === 'Hourly' ? 'is-hourly' : (k === 'Exclusive' ? 'is-exclusive' : 'is-nightly');
    const shortGuest = (name) => String(name || 'Guest').trim().split(/\s+/)[0].slice(0, 12);

    function syncActStatusFields() {
        const sel = document.getElementById('actStatusSelect');
        const wrap = document.getElementById('actStatusReasonWrap');
        const modeSel = document.getElementById('actUnavailableMode');
        const datesWrap = document.getElementById('actUnavailableDatesWrap');
        const hintEl = document.getElementById('actScheduleModeHint');
        const reason = document.getElementById('actStatusReason');
        const submitBtn = document.getElementById('actStatusSubmitBtn');
        const warn = document.getElementById('actStatusBookingWarn');
        if (!sel || !wrap || !reason) return;
        const isAvail = sel.value === 'available';
        const hasBookings = sel.dataset.hasBookings === '1';
        const isScheduled = !isAvail && modeSel?.value === 'scheduled';
        const blockedImmediate = !isAvail && !isScheduled && hasBookings;
        wrap.hidden = isAvail;
        reason.required = !isAvail;
        if (datesWrap) datesWrap.style.display = isScheduled ? 'block' : 'none';
        if (!isScheduled) { const pop = document.getElementById('actDpPop'); if (pop) pop.hidden = true; }
        if (hintEl) hintEl.textContent = isScheduled ? 'Only the selected dates are blocked; booked dates are blurred and cannot be selected.' : 'Blocks the activity on all dates until you set it back to Available.';
        if (warn) warn.classList.toggle('hidden', !blockedImmediate);
        if (submitBtn) submitBtn.disabled = blockedImmediate;
    }

    function syncDpButtons() {
        const fVal = document.getElementById('actUnavailableFrom')?.value || '';
        const uVal = document.getElementById('actUnavailableUntil')?.value || '';
        const fTxt = document.getElementById('actDpFromText');
        const uTxt = document.getElementById('actDpUntilText');
        if (fTxt) { fTxt.textContent = fVal ? prettyIso(fVal) : 'mm/dd/yyyy'; fTxt.classList.toggle('is-placeholder', !fVal); }
        if (uTxt) { uTxt.textContent = uVal ? prettyIso(uVal) : 'mm/dd/yyyy'; uTxt.classList.toggle('is-placeholder', !uVal); }
        const popOpen = !document.getElementById('actDpPop')?.hidden;
        document.getElementById('actDpFromBtn')?.classList.toggle('is-active', popOpen && dpState.activePart === 'from');
        document.getElementById('actDpUntilBtn')?.classList.toggle('is-active', popOpen && dpState.activePart === 'until');
    }

    function rangeCrossesBooking(startIso, endIso) {
        if (!startIso || !endIso || endIso < startIso) return false;
        const d = new Date(startIso + 'T00:00:00');
        const end = new Date(endIso + 'T00:00:00');
        while (d <= end) {
            if (dpState.bookedMap[toIso(d.getFullYear(), d.getMonth(), d.getDate())]) return true;
            d.setDate(d.getDate() + 1);
        }
        return false;
    }

    function renderDp() {
        const titleEl = document.getElementById('actDpMonthTitle');
        const gridEl = document.getElementById('actDpGrid');
        if (!titleEl || !gridEl) return;
        const months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
        titleEl.textContent = `${months[dpState.month]} ${dpState.year}`;
        const now = new Date();
        const todayIso = toIso(now.getFullYear(), now.getMonth(), now.getDate());
        const fVal = document.getElementById('actUnavailableFrom')?.value || '';
        const uVal = document.getElementById('actUnavailableUntil')?.value || '';
        const firstDay = new Date(dpState.year, dpState.month, 1).getDay();
        const daysInMonth = new Date(dpState.year, dpState.month + 1, 0).getDate();
        const prevDays = new Date(dpState.year, dpState.month, 0).getDate();
        const totalCells = Math.ceil((firstDay + daysInMonth) / 7) * 7;
        let html = '';
        for (let i = 0; i < totalCells; i++) {
            let y = dpState.year, m = dpState.month, d = 1, outside = false;
            if (i < firstDay) { outside = true; m = dpState.month - 1; if (m < 0) { m = 11; y--; } d = prevDays - (firstDay - 1 - i); }
            else if (i >= firstDay + daysInMonth) { outside = true; m = dpState.month + 1; if (m > 11) { m = 0; y++; } d = i - (firstDay + daysInMonth) + 1; }
            else { d = i - firstDay + 1; }
            const iso = toIso(y, m, d);
            const bookedInfo = dpState.bookedMap[iso] || '';
            const isPast = iso < todayIso;
            const crosses = dpState.activePart === 'until' && fVal && iso >= fVal && rangeCrossesBooking(fVal, iso);
            const beforeFrom = dpState.activePart === 'until' && fVal && iso < fVal;
            const disabled = !!bookedInfo || isPast || crosses || beforeFrom;
            const isSel = iso === fVal || iso === uVal;
            const inRange = fVal && uVal && iso > fVal && iso < uVal;
            const cls = ['us-dp-day', outside ? 'is-outside' : '', iso === todayIso ? 'is-today' : '', bookedInfo ? 'is-booked' : (disabled ? 'is-past' : ''), isSel ? 'is-selected' : (inRange ? 'is-in-range' : '')].filter(Boolean).join(' ');
            const tip = bookedInfo ? `Booked by ${bookedInfo}` : (crosses ? 'Range crosses a booked date' : '');
            html += `<button type="button" class="${cls}" data-iso="${iso}" ${disabled ? 'disabled' : ''} ${tip ? `title="${esc(tip)}"` : ''}>${d}</button>`;
        }
        gridEl.innerHTML = html;
        gridEl.querySelectorAll('.us-dp-day:not(:disabled)').forEach((btn) => {
            btn.addEventListener('click', () => {
                const picked = btn.dataset.iso;
                const fEl = document.getElementById('actUnavailableFrom');
                const uEl = document.getElementById('actUnavailableUntil');
                if (dpState.activePart === 'from') {
                    if (fEl) fEl.value = picked;
                    if (uEl && (!uEl.value || uEl.value < picked || rangeCrossesBooking(picked, uEl.value))) uEl.value = picked;
                    dpState.activePart = 'until';
                } else {
                    if (uEl) uEl.value = picked;
                    const pop = document.getElementById('actDpPop');
                    if (pop) pop.hidden = true;
                }
                syncDpButtons();
                renderDp();
            });
        });
    }

    async function loadBookedDates(actId) {
        dpState.bookedMap = {};
        try {
            const res = await fetch('/activities-manage/' + encodeURIComponent(actId) + '/schedule', { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
            const data = await res.json();
            (data?.bookings || []).forEach((b) => {
                const lbl = `${b.guest_name || 'Guest'} (${b.kind || 'Booking'})`;
                (b.dates || []).forEach((iso) => { dpState.bookedMap[iso] = lbl; });
            });
        } catch (e) {}
        renderDp();
    }

    window.openActivityStatusModal = function (act) {
        currentStatusAct = act;
        const form = document.getElementById('activityStatusForm');
        const title = document.getElementById('actStatusModalTitle');
        const sel = document.getElementById('actStatusSelect');
        const modeSel = document.getElementById('actUnavailableMode');
        const fEl = document.getElementById('actUnavailableFrom');
        const uEl = document.getElementById('actUnavailableUntil');
        const reason = document.getElementById('actStatusReason');
        const pop = document.getElementById('actDpPop');
        if (!form || !sel || !reason) return;
        form.action = '/activities-manage/' + encodeURIComponent(act.id) + '/toggle-availability';
        if (title) title.textContent = 'Status for ' + act.title;
        sel.value = act.status || 'available';
        sel.dataset.hasBookings = act.has_bookings ? '1' : '0';
        const hasDates = !!(act.unavailable_from);
        if (modeSel) modeSel.value = (hasDates || act.has_bookings || act.force_scheduled) ? 'scheduled' : 'immediate';
        if (fEl) fEl.value = act.unavailable_from || '';
        if (uEl) uEl.value = act.unavailable_until || act.unavailable_from || '';
        reason.value = act.reason || '';
        if (pop) pop.hidden = true;
        const initDate = (fEl?.value || '').split('-').map(Number);
        if (initDate.length === 3 && initDate[0] > 2000) { dpState.year = initDate[0]; dpState.month = initDate[1] - 1; }
        else { const now = new Date(); dpState.year = now.getFullYear(); dpState.month = now.getMonth(); }
        syncDpButtons();
        syncActStatusFields();
        loadBookedDates(act.id);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('activityStatusModal')).show();
    };

    document.getElementById('actStatusSelect')?.addEventListener('change', syncActStatusFields);
    document.getElementById('actUnavailableMode')?.addEventListener('change', syncActStatusFields);
    document.getElementById('actDpFromBtn')?.addEventListener('click', () => { const pop = document.getElementById('actDpPop'); const off = !pop.hidden && dpState.activePart === 'from'; dpState.activePart = 'from'; pop.hidden = off; syncDpButtons(); if (!off) renderDp(); });
    document.getElementById('actDpUntilBtn')?.addEventListener('click', () => { const pop = document.getElementById('actDpPop'); const off = !pop.hidden && dpState.activePart === 'until'; dpState.activePart = 'until'; pop.hidden = off; syncDpButtons(); if (!off) renderDp(); });
    document.getElementById('actDpPrev')?.addEventListener('click', () => { dpState.month--; if (dpState.month < 0) { dpState.month = 11; dpState.year--; } renderDp(); });
    document.getElementById('actDpNext')?.addEventListener('click', () => { dpState.month++; if (dpState.month > 11) { dpState.month = 0; dpState.year++; } renderDp(); });
    document.getElementById('actDpClear')?.addEventListener('click', () => { document.getElementById('actUnavailableFrom').value = ''; document.getElementById('actUnavailableUntil').value = ''; dpState.activePart = 'from'; syncDpButtons(); renderDp(); });
    document.getElementById('activityStatusForm')?.addEventListener('submit', function (e) {
        const sel = document.getElementById('actStatusSelect');
        const modeSel = document.getElementById('actUnavailableMode');
        const fEl = document.getElementById('actUnavailableFrom');
        if (sel && sel.value !== 'available' && modeSel?.value === 'scheduled' && !fEl?.value) {
            e.preventDefault();
            dpState.activePart = 'from';
            document.getElementById('actDpPop').hidden = false;
            syncDpButtons();
            renderDp();
        }
    });
    document.getElementById('actStatusOpenCalendarBtn')?.addEventListener('click', () => {
        if (!currentStatusAct) return;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('activityStatusModal')).hide();
        openActivityScheduleModal(currentStatusAct.id, currentStatusAct.title);
    });

    // ── Activity Schedule Calendar ──
    const calModal = document.getElementById('activityScheduleModal');
    const titleEl = document.getElementById('actScheduleTitle');
    const loadingEl = document.getElementById('actScheduleLoading');
    const contentEl = document.getElementById('actScheduleContent');
    const monthLabel = document.getElementById('actSchedMonthLabel');
    const gridEl = document.getElementById('actSchedCalendarGrid');
    const selTitle = document.getElementById('actSchedSelectedDateTitle');
    const selBody = document.getElementById('actSchedSelectedBody');
    let schedData = null, viewYear = new Date().getFullYear(), viewMonth = new Date().getMonth(), selectedIso = '';

    const bksForDate = (iso) => (schedData?.bookings || []).filter((b) => Array.isArray(b.dates) && b.dates.includes(iso));
    const isUnavOn = (iso) => Array.isArray(schedData?.unavailable_block?.dates) && schedData.unavailable_block.dates.includes(iso);

    function renderSelected(iso) {
        selectedIso = iso;
        if (selTitle) selTitle.textContent = `${prettyIso(iso)} · ${weekdayOf(iso)}`;
        if (!selBody) return;
        const dayBks = bksForDate(iso);
        const unav = isUnavOn(iso) ? schedData.unavailable_block : null;
        let html = '';
        if (unav) {
            html += `<div class="usched-booking-item" style="border-color:#fecaca;background:#fef2f2;">
                <div class="flex items-center justify-between gap-2">
                    <span class="usched-badge is-unavail"><i class="bi bi-slash-circle me-1"></i>${esc(unav.status_label)}</span>
                    <span class="text-[11px] font-bold text-rose-700">${esc(unav.from_display)} – ${esc(unav.until_display)}</span>
                </div>
                <div class="text-xs text-rose-900 mt-1">${esc(unav.reason || 'Scheduled unavailable by management.')}</div>
                <div class="mt-2"><button type="button" class="btn-secondary-clean text-xs py-1 px-2.5" style="width:auto;" onclick="openActRescheduleFromCal()"><i class="bi bi-calendar-event me-1"></i>Reschedule / Edit Status</button></div>
            </div>`;
        }
        if (dayBks.length > 0) {
            dayBks.forEach((b) => {
                html += `<div class="usched-booking-item">
                    <div class="flex items-center justify-between gap-2">
                        <strong class="text-slate-900">${esc(b.reference_no)}</strong>
                        <span class="usched-badge ${kindClass(b.kind)}">${esc(b.kind)}</span>
                    </div>
                    <div><span class="text-slate-500">Booked by:</span> <strong>${esc(b.guest_name)}</strong></div>
                    ${b.guest_contact ? `<div><span class="text-slate-500">Contact:</span> ${esc(b.guest_contact)}</div>` : ''}
                    <div><span class="text-slate-500">Date:</span> ${esc(b.check_in_display)}</div>
                    <div class="flex items-center justify-between text-xs pt-1 border-t border-slate-100 mt-1">
                        <span>${b.guests_count} ${b.guests_count === 1 ? 'person' : 'people'} · <strong>₱${esc(b.total_amount)}</strong></span>
                        <span class="font-bold text-sky-700">${esc(b.stage_label)}</span>
                    </div>
                    <div class="mt-1.5"><a href="/bookings?search=${encodeURIComponent(b.reference_no)}" class="btn-secondary-clean text-xs py-1 px-2.5 no-underline" style="width:auto;"><i class="bi bi-box-arrow-up-right me-1"></i>Open Booking</a></div>
                </div>`;
            });
        } else if (!unav) {
            html += `<div class="usched-booking-item">
                <div class="text-emerald-700 font-bold"><i class="bi bi-check-circle-fill me-1"></i>Available on ${prettyIso(iso)}</div>
                <div class="text-xs text-slate-500">No bookings for this activity on this date. You can schedule unavailability or maintenance.</div>
                <div class="mt-2"><button type="button" class="btn-ocean text-xs py-1.5 px-3" style="width:auto;" onclick="openActRescheduleFromCal('${esc(iso)}')"><i class="bi bi-calendar-x me-1"></i>Schedule Unavailability</button></div>
            </div>`;
        }
        selBody.innerHTML = html;
        gridEl?.querySelectorAll('.usched-cell').forEach((c) => c.classList.toggle('is-selected', c.dataset.iso === iso));
    }

    function renderCal() {
        if (!gridEl || !monthLabel) return;
        const months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
        monthLabel.textContent = `${months[viewMonth]} ${viewYear}`;
        const firstDay = new Date(viewYear, viewMonth, 1).getDay();
        const daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
        const prevDays = new Date(viewYear, viewMonth, 0).getDate();
        const now = new Date();
        const todayIso = toIso(now.getFullYear(), now.getMonth(), now.getDate());
        const totalCells = Math.ceil((firstDay + daysInMonth) / 7) * 7;
        let cells = '';
        for (let idx = 0; idx < totalCells; idx++) {
            let y = viewYear, m = viewMonth, d = 1, outside = false;
            if (idx < firstDay) { outside = true; m = viewMonth - 1; if (m < 0) { m = 11; y--; } d = prevDays - (firstDay - 1 - idx); }
            else if (idx >= firstDay + daysInMonth) { outside = true; m = viewMonth + 1; if (m > 11) { m = 0; y++; } d = idx - (firstDay + daysInMonth) + 1; }
            else { d = idx - firstDay + 1; }
            const iso = toIso(y, m, d);
            const bks = bksForDate(iso);
            const unav = isUnavOn(iso);
            const fk = bks[0]?.kind || '';
            const tint = unav ? 'has-unavail' : (fk === 'Hourly' ? 'has-hourly' : (fk === 'Exclusive' ? 'has-exclusive' : (fk ? 'has-booking' : '')));
            const cls = ['usched-cell', outside ? 'is-outside' : '', tint, iso === todayIso ? 'is-today' : '', iso === selectedIso ? 'is-selected' : ''].filter(Boolean).join(' ');
            let pills = '';
            if (unav) { const lbl = schedData?.unavailable_block?.status === 'under_maintenance' ? 'Maintenance' : 'Unavailable'; pills += `<span class="usched-pill is-unavail"><strong>${lbl}</strong><small>Blocked</small></span>`; }
            bks.slice(0, 2).forEach((b) => { pills += `<span class="usched-pill ${kindClass(b.kind)}" title="${esc(b.guest_name)} · ${esc(b.kind)}"><strong>${esc(shortGuest(b.guest_name))}</strong><small>${esc(b.kind)}</small></span>`; });
            if (bks.length > 2) pills += `<span class="usched-pill is-nightly"><strong>+${bks.length - 2} more</strong></span>`;
            cells += `<button type="button" class="${cls}" data-iso="${iso}"><span class="usched-day-num"><span>${d}</span>${iso === todayIso ? '<span class="usched-today-tag">Today</span>' : ''}</span>${pills}</button>`;
        }
        gridEl.innerHTML = cells;
        gridEl.querySelectorAll('.usched-cell').forEach((c) => c.addEventListener('click', () => renderSelected(c.dataset.iso)));
    }

    window.openActRescheduleFromCal = function (prefillIso) {
        if (!schedData?.activity) return;
        const a = schedData.activity;
        bootstrap.Modal.getOrCreateInstance(calModal).hide();
        openActivityStatusModal({
            id: a.id, title: a.title,
            status: prefillIso ? 'unavailable' : (a.raw_status !== 'available' ? a.raw_status : 'unavailable'),
            reason: a.status_reason || '', has_bookings: !!a.has_bookings,
            unavailable_from: prefillIso || a.unavailable_from || '',
            unavailable_until: prefillIso || a.unavailable_until || a.unavailable_from || '',
            force_scheduled: true,
        });
    };

    window.openActivityScheduleModal = async function (actId, actTitle) {
        if (!calModal) return;
        if (titleEl) titleEl.textContent = (actTitle || 'Activity') + ' · Booking & Availability Calendar';
        if (loadingEl) loadingEl.hidden = false;
        if (contentEl) contentEl.hidden = true;
        bootstrap.Modal.getOrCreateInstance(calModal).show();
        try {
            const res = await fetch('/activities-manage/' + encodeURIComponent(actId) + '/schedule', { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
            schedData = await res.json();
            const now = new Date();
            const todayIso = toIso(now.getFullYear(), now.getMonth(), now.getDate());
            viewYear = now.getFullYear(); viewMonth = now.getMonth(); selectedIso = todayIso;
            const upWrap = document.getElementById('actSchedUpcomingWrap');
            const upList = document.getElementById('actSchedUpcomingList');
            if (upWrap && upList) {
                const allBks = Array.isArray(schedData?.bookings) ? schedData.bookings : [];
                const upcoming = allBks.filter((b) => (b.check_out || b.check_in) >= todayIso);
                const listBks = upcoming.length > 0 ? upcoming : allBks;
                if (listBks.length > 0) {
                    upWrap.hidden = false;
                    upList.innerHTML = listBks.slice(0, 8).map((b) => `<button type="button" class="usched-jump-row" data-jump-iso="${esc(b.check_in)}"><span class="usched-jump-meta"><strong>${esc(b.guest_name)}</strong><span>${esc(b.check_in_display)} · ${b.guests_count} ${b.guests_count === 1 ? 'person' : 'people'}</span></span><span class="usched-badge ${kindClass(b.kind)}">${esc(b.kind)}</span></button>`).join('');
                    upList.querySelectorAll('.usched-jump-row').forEach((btn) => btn.addEventListener('click', () => {
                        const iso = btn.dataset.jumpIso; const p = iso.split('-').map(Number);
                        if (p.length === 3) { viewYear = p[0]; viewMonth = p[1] - 1; selectedIso = iso; renderCal(); renderSelected(iso); }
                    }));
                } else { upWrap.hidden = true; upList.innerHTML = ''; }
            }
            if (loadingEl) loadingEl.hidden = true;
            if (contentEl) contentEl.hidden = false;
            renderCal();
            renderSelected(selectedIso);
        } catch (e) {
            if (loadingEl) loadingEl.textContent = 'Could not load schedule. Please try again.';
        }
    };

    document.getElementById('actSchedPrevBtn')?.addEventListener('click', () => { viewMonth--; if (viewMonth < 0) { viewMonth = 11; viewYear--; } renderCal(); });
    document.getElementById('actSchedNextBtn')?.addEventListener('click', () => { viewMonth++; if (viewMonth > 11) { viewMonth = 0; viewYear++; } renderCal(); });
    document.getElementById('actSchedTodayBtn')?.addEventListener('click', () => { const n = new Date(); viewYear = n.getFullYear(); viewMonth = n.getMonth(); renderCal(); renderSelected(toIso(viewYear, viewMonth, n.getDate())); });
    document.getElementById('actScheduleEditStatusBtn')?.addEventListener('click', () => openActRescheduleFromCal());
})();
(function () {
    const baseName = (p) => String(p || '').split('?')[0].split('/').pop() || 'photo.jpg';
    const previewModal = document.getElementById('actPhotoPreviewModal');

    if (previewModal) {
        previewModal.addEventListener('hidden.bs.modal', () => {
            if (document.querySelector('.modal.show')) document.body.classList.add('modal-open');
        });
    }

    window.openActPhotoPreview = function (title, url) {
        if (!previewModal || !url) return;
        const tEl = document.getElementById('actPhotoPreviewTitle');
        const imgEl = document.getElementById('actPhotoPreviewStageImg');
        if (tEl) tEl.textContent = (title || 'Activity') + ' · Photo';
        if (imgEl) { imgEl.src = url; imgEl.alt = title || 'Activity photo'; }
        bootstrap.Modal.getOrCreateInstance(previewModal).show();
        setTimeout(() => {
            const bgs = document.querySelectorAll('.modal-backdrop');
            if (bgs.length > 1) bgs[bgs.length - 1].style.zIndex = '1065';
        }, 60);
    };

    function renderActPhotoBar(prefix, state) {
        const list = document.getElementById(prefix + 'PhotoList');
        const input = document.getElementById(prefix + 'Photo');
        const rmInput = prefix === 'editAct' ? document.getElementById('editActRemoveImage') : null;
        if (!list || !input) return;
        list.innerHTML = '';
        const picked = input.files && input.files[0] ? input.files[0] : null;
        const hasExisting = !!(state && state.url && (!rmInput || rmInput.value !== '1'));

        if (picked) {
            if (rmInput) rmInput.value = '0';
            const pill = document.createElement('span');
            pill.className = 'unit-file-pill is-new';
            const ns = document.createElement('span');
            ns.className = 'unit-file-name';
            ns.textContent = picked.name;
            ns.title = picked.name;
            const rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'unit-file-rm';
            rm.innerHTML = '&times;';
            rm.title = 'Remove selected file';
            rm.addEventListener('click', () => { input.value = ''; renderActPhotoBar(prefix, state); });
            pill.appendChild(ns);
            pill.appendChild(rm);
            list.appendChild(pill);
        } else if (hasExisting) {
            const fname = baseName(state.url);
            const pill = document.createElement('span');
            pill.className = 'unit-file-pill';
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'unit-file-name';
            btn.textContent = fname;
            btn.title = 'Click to view ' + fname;
            btn.addEventListener('click', () => openActPhotoPreview(state.title, state.url));
            const rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'unit-file-rm';
            rm.innerHTML = '&times;';
            rm.title = 'Remove photo';
            rm.addEventListener('click', () => { if (rmInput) rmInput.value = '1'; renderActPhotoBar(prefix, state); });
            pill.appendChild(btn);
            pill.appendChild(rm);
            list.appendChild(pill);
        } else {
            const empty = document.createElement('span');
            empty.className = 'unit-file-empty';
            empty.textContent = 'No file chosen';
            list.appendChild(empty);
        }
    }

    window.syncActPhotoFileBars = function () {
        renderActPhotoBar('editAct', window.__editActPhoto || { title: 'Activity', url: null });
    };

    document.getElementById('editActPhoto')?.addEventListener('change', () => window.syncActPhotoFileBars());
    document.getElementById('createActPhoto')?.addEventListener('change', () => renderActPhotoBar('createAct', null));
    document.getElementById('createActivityModal')?.addEventListener('show.bs.modal', () => renderActPhotoBar('createAct', null));
})();
</script>
@endpush
