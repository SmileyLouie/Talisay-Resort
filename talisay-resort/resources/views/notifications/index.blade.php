@extends('layouts.app')

@section('title', __('Notifications') . ' - Talisay Smart Tourism')

@section('content')
@php
    $viewer = auth()->user();
    $typeMeta = function (?string $t): array {
        return match (strtolower((string) $t)) {
            'payment'      => ['bi-credit-card-fill', 'nf-tone-green', 'Payment'],
            'refund'       => ['bi-arrow-counterclockwise', 'nf-tone-amber', 'Refund'],
            'booking'      => ['bi-calendar-check-fill', 'nf-tone-blue', 'Booking'],
            'cancellation' => ['bi-calendar-x-fill', 'nf-tone-rose', 'Cancellation'],
            'review'       => ['bi-star-fill', 'nf-tone-amber', 'Review'],
            'housekeeping' => ['bi-brush-fill', 'nf-tone-purple', 'Housekeeping'],
            default        => ['bi-bell-fill', 'nf-tone-slate', \Illuminate\Support\Str::headline($t ?: 'System')],
        };
    };
@endphp

<div class="res-head">
    <div>
        <h1>{{ __('Notifications') }}</h1>
        <p>{{ __('All resort alerts, booking updates, payment verifications, and activity notices.') }}</p>
    </div>
    <div class="res-head-actions">
        @if(($kpi['unread'] ?? 0) > 0)
            <form method="POST" action="{{ route('admin.notifications.read-all') }}">
                @csrf
                <button type="submit" class="btn-ocean">
                    <i class="bi bi-check2-all"></i> {{ __('Mark all as read') }} ({{ $kpi['unread'] }})
                </button>
            </form>
        @endif
    </div>
</div>

{{-- 4 Summary KPI Cards (100% Native .unit-stats.dash-stats matching Dashboard, Check-In & Out, and Refunds) --}}
<div class="unit-stats dash-stats mb-4">
    <div class="{{ $tab === 'all' ? 'nf-card-active' : '' }}">
        <span>{{ __('Total Notifications') }}</span>
        <strong>{{ $kpi['total'] }}</strong>
        <em>
            <a href="{{ route('admin.notifications.index', array_filter(['tab' => 'all', 'type' => $type, 'search' => $search])) }}" class="pay-link">
                {{ __('All recorded alerts') }}
            </a>
        </em>
    </div>
    <div class="{{ $tab === 'unread' ? 'nf-card-active' : '' }}">
        <span>{{ __('Unread') }}</span>
        <strong class="{{ ($kpi['unread'] ?? 0) > 0 ? 'is-warn' : '' }}">{{ $kpi['unread'] }}</strong>
        <em>
            <a href="{{ route('admin.notifications.index', array_filter(['tab' => 'unread', 'type' => $type, 'search' => $search])) }}" class="pay-link">
                {{ ($kpi['unread'] ?? 0) > 0 ? __('Needs your attention') : __('All caught up') }}
            </a>
        </em>
    </div>
    <div class="{{ $tab === 'read' ? 'nf-card-active' : '' }}">
        <span>{{ __('Read') }}</span>
        <strong class="is-good">{{ $kpi['read'] }}</strong>
        <em>
            <a href="{{ route('admin.notifications.index', array_filter(['tab' => 'read', 'type' => $type, 'search' => $search])) }}" class="pay-link">
                {{ __('Reviewed alerts') }}
            </a>
        </em>
    </div>
    <div>
        <span>{{ __('Received Today') }}</span>
        <strong>{{ $kpi['today'] }}</strong>
        <em>
            <a href="{{ route('admin.notifications.index', array_filter(['type' => $type, 'search' => $search])) }}" class="pay-link">
                {{ now('Asia/Manila')->format('m/d/Y') }}
            </a>
        </em>
    </div>
</div>

{{-- Main Notifications Card (100% Native White Card matching Bookings, Check-In & Out & Refunds) --}}
<div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden nf-shell">
    <div class="nf-toolbar">
        <div class="nf-tabs" role="tablist">
            @php
                $tabs = [
                    'all'    => [__('All'), $tabCounts['all']],
                    'unread' => [__('Unread'), $tabCounts['unread']],
                    'read'   => [__('Read'), $tabCounts['read']],
                ];
            @endphp
            @foreach($tabs as $key => [$label, $count])
                <a href="{{ route('admin.notifications.index', array_filter([
                    'tab' => $key !== 'all' ? $key : null,
                    'type' => $type !== '' ? $type : null,
                    'search' => $search !== '' ? $search : null,
                ])) }}" class="nf-tab {{ $tab === $key ? 'is-active' : '' }}">
                    <span>{{ $label }}</span>
                    <span class="nf-tab-count">({{ $count }})</span>
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('admin.notifications.index') }}" class="nf-filters">
            @if($tab !== 'all')<input type="hidden" name="tab" value="{{ $tab }}">@endif
            <div class="res-search">
                <i class="bi bi-search"></i>
                <input type="search" name="search" value="{{ $search }}"
                       class="form-control-clean" style="min-width:210px;"
                       placeholder="{{ __('Search notifications...') }}"
                       data-auto-search="true">
            </div>
            <select name="type" onchange="this.form.submit()" class="form-select-clean" style="width:auto;min-width:128px;">
                <option value="">{{ __('Type: all') }}</option>
                @foreach($types as $tOpt)
                    <option value="{{ $tOpt }}" @selected($type === $tOpt)>{{ \Illuminate\Support\Str::headline($tOpt) }}</option>
                @endforeach
            </select>
            @if($search !== '' || $type !== '' || $tab !== 'all')
                <a href="{{ route('admin.notifications.index') }}" class="res-clear">{{ __('Clear') }}</a>
            @endif
        </form>
    </div>

    <div class="nf-list">
        @forelse($notifications as $notif)
            @php
                [$icon, $toneClass, $typeLabel] = $typeMeta($notif->type);
                $isUnread = ! $notif->isRead();
                $targetUrl = $notif->actionUrl($viewer);
                $createdManila = $notif->created_at ? $notif->created_at->timezone('Asia/Manila') : null;
            @endphp
            <div class="nf-item {{ $isUnread ? 'is-unread' : '' }}">
                <div class="nf-icon {{ $toneClass }}">
                    <i class="bi {{ $icon }}"></i>
                </div>
                <div class="nf-body">
                    <div class="nf-top-row">
                        <div class="nf-title-wrap">
                            @if($isUnread)
                                <span class="nf-dot" title="{{ __('Unread') }}"></span>
                            @endif
                            <strong class="nf-item-title">{{ $notif->title }}</strong>
                            <span class="nf-type-chip">{{ $typeLabel }}</span>
                            @if($isUnread)
                                <span class="nf-status-chip is-unread">{{ __('Unread') }}</span>
                            @else
                                <span class="nf-status-chip is-read">{{ __('Read') }}</span>
                            @endif
                        </div>
                        <span class="nf-time" title="{{ $createdManila?->format('m/d/Y g:i A') }}">
                            {{ $createdManila?->format('m/d/Y · g:i A') }}
                            @if($createdManila)
                                · {{ $createdManila->diffForHumans() }}
                            @endif
                        </span>
                    </div>
                    <p class="nf-msg">{{ $notif->message }}</p>
                </div>
                <div class="nf-actions">
                    @if($targetUrl)
                        <form method="POST" action="{{ route('admin.notifications.read', $notif) }}">
                            @csrf
                            <input type="hidden" name="redirect" value="1">
                            <button type="submit" class="btn-ocean nf-action-btn">
                                <i class="bi bi-box-arrow-up-right"></i> {{ __('Open') }}
                            </button>
                        </form>
                    @endif
                    @if($isUnread)
                        <form method="POST" action="{{ route('admin.notifications.read', $notif) }}">
                            @csrf
                            <button type="submit" class="btn-secondary-clean nf-action-btn" title="{{ __('Mark as read') }}">
                                <i class="bi bi-check2"></i> {{ __('Mark read') }}
                            </button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('admin.notifications.destroy', $notif) }}"
                          onsubmit="return confirm('Remove this notification?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="nf-btn-del" title="{{ __('Delete notification') }}">
                            <i class="bi bi-trash3"></i>
                        </button>
                    </form>
                </div>
            </div>
        @empty
            <div class="nf-empty">
                <i class="bi bi-bell-slash text-3xl text-slate-300 block mb-2"></i>
                <div class="font-semibold text-slate-700">{{ __('No notifications found.') }}</div>
                <div class="text-xs text-slate-400 mt-1">{{ __('You are all caught up, or try clearing your filters.') }}</div>
            </div>
        @endforelse
    </div>

    {{-- Pagination Footer (Strictly 8 per page) --}}
    <div class="nf-footer">
        <div class="nf-footer-info">
            @if($notifications->total() > 0)
                {{ __('Showing :from to :to of :total notifications (8 per page)', [
                    'from'  => $notifications->firstItem(),
                    'to'    => $notifications->lastItem(),
                    'total' => $notifications->total(),
                ]) }}
            @else
                {{ __('0 notifications') }}
            @endif
        </div>
        <div class="nf-pagination">
            {{ $notifications->onEachSide(1)->links() }}
        </div>
    </div>
</div>

<style>
.unit-stats.dash-stats > div.nf-card-active {
    border-color: #0284c7;
    box-shadow: 0 0 0 2px rgba(2, 132, 199, .12);
}

.nf-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 18px;
    border-bottom: 1px solid var(--admin-line, #e2e8f0);
}
.nf-tabs {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
}
.nf-tab {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 6px 13px;
    border-radius: 999px;
    font-size: 12.5px;
    font-weight: 600;
    color: var(--admin-muted, #475569);
    background: var(--admin-bg, #f8fafc);
    border: 1px solid var(--admin-line, #e2e8f0);
    text-decoration: none;
    transition: all .15s ease;
}
.nf-tab:hover {
    color: #0284c7;
    border-color: #bae6fd;
    background: #f0f9ff;
}
.nf-tab.is-active {
    background: #0284c7;
    color: #fff;
    border-color: #0284c7;
}
.nf-tab-count {
    font-size: 11.5px;
    font-weight: 700;
    opacity: .85;
}

.nf-filters {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}

.nf-list {
    display: flex;
    flex-direction: column;
}
.nf-item {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding: 14px 18px;
    border-bottom: 1px solid var(--admin-line, #f1f5f9);
    border-left: 3px solid transparent;
    transition: background .12s ease;
}
.nf-item:last-child {
    border-bottom: 0;
}
.nf-item:hover {
    background: #f8fafc;
}
.nf-item.is-unread {
    background: #f0f9ff;
    border-left-color: #0284c7;
}
.nf-item.is-unread:hover {
    background: #e0f2fe;
}
@media (max-width: 720px) {
    .nf-item {
        flex-direction: column;
    }
}

.nf-icon {
    width: 38px;
    height: 38px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
    flex-shrink: 0;
    border: 1px solid transparent;
}
.nf-tone-blue { background: #e0f2fe; color: #0369a1; border-color: #bae6fd; }
.nf-tone-green { background: #dcfce7; color: #15803d; border-color: #bbf7d0; }
.nf-tone-amber { background: #fef3c7; color: #b45309; border-color: #fde68a; }
.nf-tone-rose { background: #ffe4e6; color: #be123c; border-color: #fecdd3; }
.nf-tone-purple { background: #f3e8ff; color: #7e22ce; border-color: #e9d5ff; }
.nf-tone-slate { background: #f1f5f9; color: #475569; border-color: #e2e8f0; }

.nf-body {
    flex: 1 1 auto;
    min-width: 0;
}
.nf-top-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 4px;
}
.nf-title-wrap {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 7px;
}
.nf-dot {
    width: 7px;
    height: 7px;
    border-radius: 999px;
    background: #0284c7;
    display: inline-block;
}
.nf-item-title {
    font-size: 13.5px;
    font-weight: 700;
    color: var(--admin-ink, #0f172a);
}
.nf-type-chip {
    font-size: 10.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .03em;
    padding: 2px 8px;
    border-radius: 999px;
    background: #f1f5f9;
    color: #475569;
}
.nf-status-chip {
    font-size: 10.5px;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: 999px;
}
.nf-status-chip.is-unread {
    background: #e0f2fe;
    color: #0369a1;
}
.nf-status-chip.is-read {
    background: #f1f5f9;
    color: #64748b;
}
.nf-time {
    font-size: 11.5px;
    color: var(--admin-muted, #64748b);
    white-space: nowrap;
}
.nf-msg {
    margin: 0;
    font-size: 13px;
    color: var(--admin-muted, #334155);
    line-height: 1.45;
}

.nf-actions {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    flex-shrink: 0;
}
.nf-action-btn {
    padding: 5px 11px !important;
    font-size: 12px !important;
    border-radius: 8px !important;
    height: 30px;
}
.nf-btn-del {
    width: 30px;
    height: 30px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    border: 1px solid var(--admin-line, #e2e8f0);
    background: var(--admin-surface, #fff);
    color: #64748b;
    cursor: pointer;
    transition: all .15s ease;
}
.nf-btn-del:hover {
    background: #fff1f2;
    border-color: #fecdd3;
    color: #be123c;
}

.nf-empty {
    text-align: center;
    padding: 48px 16px;
}
.nf-footer {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 12px 18px;
    background: var(--admin-bg, #f8fafc);
    border-top: 1px solid var(--admin-line, #e2e8f0);
}
.nf-footer-info {
    font-size: 12px;
    font-weight: 600;
    color: var(--admin-muted, #64748b);
}
.nf-pagination nav {
    display: flex;
    align-items: center;
}

html[data-theme="dark"] .nf-shell {
    background: var(--admin-surface, #0f172a) !important;
    border-color: var(--admin-line, #1e293b) !important;
}
html[data-theme="dark"] .nf-item:hover {
    background: rgba(148, 163, 184, 0.08);
}
html[data-theme="dark"] .nf-item.is-unread {
    background: rgba(2, 132, 199, 0.14);
}
html[data-theme="dark"] .nf-item.is-unread:hover {
    background: rgba(2, 132, 199, 0.22);
}
html[data-theme="dark"] .nf-type-chip,
html[data-theme="dark"] .nf-status-chip.is-read {
    background: rgba(148, 163, 184, 0.16);
    color: #cbd5e1;
}
</style>
@endsection
