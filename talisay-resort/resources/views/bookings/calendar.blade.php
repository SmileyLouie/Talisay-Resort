@extends('layouts.app')

@section('title', 'Booking Calendar — Talisay Beach Resort')

@section('content')
<div class="res-page">
    <div class="res-head" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:18px;">
        <div>
            <h1 class="m-0" style="font-size:22px;font-weight:800;color:#0f172a;">{{ __('Booking Calendar') }}</h1>
            <p class="m-0" style="font-size:13px;color:#64748b;">{{ __('Visual room & cottage occupancy grid for :month.', ['month' => $cursor->format('F Y')]) }}</p>
        </div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <a href="{{ route('bookings.calendar', ['month' => $prevMonth, 'type' => $typeFilter]) }}" class="btn-secondary-clean btn-sm">
                <i class="bi bi-chevron-left"></i> {{ __('Previous') }}
            </a>
            <span style="font-size:13.5px;font-weight:800;color:#0f172a;padding:6px 12px;border-radius:10px;background:#fff;border:1px solid #e2e8f0;">
                {{ $cursor->format('F Y') }}
            </span>
            <a href="{{ route('bookings.calendar', ['month' => $nextMonth, 'type' => $typeFilter]) }}" class="btn-secondary-clean btn-sm">
                {{ __('Next') }} <i class="bi bi-chevron-right"></i>
            </a>
            <a href="{{ route('bookings.calendar', ['type' => $typeFilter]) }}" class="btn-secondary-clean btn-sm">
                {{ __('Today') }}
            </a>
            <a href="{{ route('bookings.index') }}" class="btn-ocean btn-sm">
                <i class="bi bi-list-ul"></i> {{ __('All Bookings') }}
            </a>
        </div>
    </div>

    <div class="card-clean" style="padding:14px 16px;margin-bottom:16px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;">
        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
            @foreach(['all' => 'All Units', 'room' => 'Rooms Only', 'cottage' => 'Cottages Only'] as $tKey => $tLabel)
                <a href="{{ route('bookings.calendar', ['month' => $cursor->format('Y-m'), 'type' => $tKey]) }}"
                   class="ci-tab {{ $typeFilter === $tKey ? 'is-active' : '' }}"
                   style="padding:6px 12px;border-radius:8px;font-size:12px;font-weight:700;text-decoration:none;{{ $typeFilter === $tKey ? 'background:#0284c7;color:#fff;' : 'background:#f1f5f9;color:#475569;' }}">
                    {{ __($tLabel) }}
                </a>
            @endforeach
        </div>
        <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;font-size:11.5px;font-weight:600;color:#475569;">
            <span><i style="display:inline-block;width:10px;height:10px;border-radius:3px;background:#0284c7;margin-right:4px;"></i>Confirmed</span>
            <span><i style="display:inline-block;width:10px;height:10px;border-radius:3px;background:#10b981;margin-right:4px;"></i>Checked-In</span>
            <span><i style="display:inline-block;width:10px;height:10px;border-radius:3px;background:#f59e0b;margin-right:4px;"></i>Pending</span>
            <span><i style="display:inline-block;width:10px;height:10px;border-radius:3px;background:#7c3aed;margin-right:4px;"></i>Exclusive Resort</span>
            <span><i style="display:inline-block;width:10px;height:10px;border-radius:3px;background:#94a3b8;margin-right:4px;"></i>Checked-Out</span>
        </div>
    </div>

    <div class="card-clean" style="overflow:hidden;">
        <div style="overflow-x:auto;">
            <table class="bcal-table">
                <thead>
                    <tr>
                        <th class="bcal-unit-col">{{ __('Accommodation') }}</th>
                        @foreach($days as $day)
                            @php $dKey = $day->toDateString(); $isToday = $dKey === $todayStr; @endphp
                            <th class="bcal-day-col {{ $isToday ? 'is-today' : '' }} {{ $day->isWeekend() ? 'is-wknd' : '' }}">
                                <div>{{ $day->format('D') }}</div>
                                <strong>{{ $day->format('j') }}</strong>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse($units as $unit)
                        <tr>
                            <td class="bcal-unit-cell">
                                <strong>{{ $unit->unit_number }}</strong>
                                <small>{{ ucfirst($unit->unit_type) }} · {{ \App\Models\UnitVariant::labelFor($unit->variant) }}</small>
                            </td>
                            @foreach($days as $day)
                                @php
                                    $dKey = $day->toDateString();
                                    $ex = $exclusiveByDay[$dKey] ?? null;
                                    $cellBookings = $grid[$unit->id][$dKey] ?? [];
                                    $isToday = $dKey === $todayStr;
                                @endphp
                                <td class="bcal-cell {{ $isToday ? 'is-today' : '' }}">
                                    @if($ex)
                                        <a href="{{ route('bookings.index', ['search' => $ex->displayReference()]) }}"
                                           class="bcal-pill is-exclusive"
                                           title="Exclusive Full Resort · {{ $ex->displayReference() }} ({{ $ex->guest_name }})">
                                            EX
                                        </a>
                                    @elseif($cellBookings !== [])
                                        @foreach($cellBookings as $cb)
                                            @php
                                                $cls = match ($cb->status) {
                                                    \App\Models\Booking::STATUS_CHECKED_IN => 'is-in',
                                                    \App\Models\Booking::STATUS_PENDING => 'is-pending',
                                                    \App\Models\Booking::STATUS_CHECKED_OUT, \App\Models\Booking::STATUS_COMPLETED => 'is-out',
                                                    default => 'is-paid',
                                                };
                                            @endphp
                                            <a href="{{ route('bookings.index', ['search' => $cb->displayReference()]) }}"
                                               class="bcal-pill {{ $cls }}"
                                               title="{{ $cb->displayReference() }} · {{ $cb->guest_name ?: ($cb->user?->name ?? 'Guest') }} ({{ ucfirst(str_replace('_', ' ', $cb->status)) }})">
                                                {{ \Illuminate\Support\Str::limit($cb->guest_name ?: ($cb->user?->name ?? $cb->displayReference()), 5, '') }}
                                            </a>
                                        @endforeach
                                    @else
                                        <span class="bcal-open">·</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $days->count() + 1 }}" class="text-center py-8 text-slate-400">
                                {{ __('No accommodation units configured.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
.bcal-table { width: 100%; border-collapse: collapse; font-size: 11.5px; }
.bcal-table th, .bcal-table td { border: 1px solid #e2e8f0; text-align: center; vertical-align: middle; }
.bcal-unit-col, .bcal-unit-cell { position: sticky; left: 0; z-index: 2; background: #fff; text-align: left !important; min-width: 155px; padding: 8px 12px; }
.bcal-unit-col { background: #f8fafc; font-weight: 800; color: #334155; z-index: 3; }
.bcal-unit-cell strong { display: block; font-size: 12.5px; color: #0f172a; }
.bcal-unit-cell small { display: block; font-size: 10.5px; color: #64748b; }
.bcal-day-col { min-width: 42px; padding: 6px 4px; background: #f8fafc; color: #475569; }
.bcal-day-col div { font-size: 9.5px; text-transform: uppercase; letter-spacing: .04em; color: #64748b; }
.bcal-day-col strong { font-size: 12px; color: #0f172a; }
.bcal-day-col.is-wknd { background: #f1f5f9; }
.bcal-day-col.is-today, .bcal-cell.is-today { background: #f0f9ff; }
.bcal-cell { padding: 3px 2px; height: 36px; }
.bcal-open { color: #cbd5e1; font-weight: 700; }
.bcal-pill { display: block; padding: 2px 3px; border-radius: 5px; font-size: 9.5px; font-weight: 700; color: #fff !important; text-decoration: none; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin: 1px 0; }
.bcal-pill.is-paid { background: #0284c7; }
.bcal-pill.is-in { background: #10b981; }
.bcal-pill.is-pending { background: #f59e0b; color: #fff !important; }
.bcal-pill.is-out { background: #94a3b8; }
.bcal-pill.is-exclusive { background: #7c3aed; }
.bcal-pill:hover { opacity: .88; }
</style>
@endsection
