@php
    $openExtensions = $openExtensions ?? collect();
    $openSchedule = $openSchedule ?? collect();
    $activeHolds = $activeHolds ?? collect();
    $tabCounts = $tabCounts ?? ['extensions' => 0, 'schedule' => 0, 'expirations' => 0];
    $focus = $focus ?? '';
    $canReview = auth()->user()->isAdmin() || auth()->user()->hasPermission('bookings', 'edit');
    $hasInbox = $openExtensions->isNotEmpty() || $activeHolds->isNotEmpty();
@endphp

@if($hasInbox)
<div class="stay-inbox mb-4" data-live-region="stay-inbox">
    <div class="stay-inbox-head">
        <div>
            <h2 class="stay-inbox-title">{{ __('Stay requests & holds') }}</h2>
            <p class="stay-inbox-sub">{{ __('Extensions and temporary payment holds — review them here without leaving Bookings.') }}</p>
        </div>
        <div class="stay-inbox-actions">
            <a href="{{ route('settings.index', ['tab' => 'holds']) }}" class="btn-secondary-clean" style="padding:6px 12px;font-size:12px;">
                <i class="bi bi-sliders"></i>
                <span>{{ __('Hold settings') }}</span>
            </a>
            @if($canReview)
            <form method="POST" action="{{ route('bookings.expirations.run') }}" onsubmit="return confirm('Run the expiration processor now?')">
                @csrf
                <button type="submit" class="btn-secondary-clean" style="padding:6px 12px;font-size:12px;">
                    <i class="bi bi-arrow-repeat"></i>
                    <span>{{ __('Run expirations') }}</span>
                </button>
            </form>
            @endif
        </div>
    </div>

    <div class="stay-inbox-nav">
        <a href="#stay-extensions" class="stay-inbox-chip {{ $focus === 'extensions' ? 'is-on' : '' }}">
            <i class="bi bi-calendar-plus"></i> Extensions
            @if(($tabCounts['extensions'] ?? 0) > 0)<span>{{ $tabCounts['extensions'] }}</span>@endif
        </a>
        <a href="#stay-holds" class="stay-inbox-chip {{ in_array($focus, ['expirations', 'schedule'], true) ? 'is-on' : '' }}">
            <i class="bi bi-hourglass-split"></i> Holds
            @if(($tabCounts['expirations'] ?? 0) > 0)<span>{{ $tabCounts['expirations'] }}</span>@endif
        </a>
    </div>

    <div class="stay-inbox-grid" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
        <section id="stay-extensions" class="stay-inbox-panel {{ $focus === 'extensions' ? 'is-focus' : '' }}">
            <header>
                <strong><i class="bi bi-calendar-plus"></i> Extensions</strong>
                <em>{{ $openExtensions->count() }} open</em>
            </header>
            <div class="stay-inbox-list">
                @forelse($openExtensions as $extension)
                @php $booking = $extension->booking; @endphp
                <article class="stay-inbox-item">
                    <div class="stay-inbox-item-main">
                        <a href="{{ route('bookings.index', ['search' => $booking?->reference_no]) }}" class="res-ref no-underline">{{ $booking?->reference_no ?? '—' }}</a>
                        <span class="stay-inbox-guest">{{ $booking?->guest_name ?: ($booking?->user?->name ?? 'Guest') }}</span>
                        <span class="stay-inbox-meta">
                            {{ $extension->additional_nights }} night(s)
                            · {{ $extension->extension_start?->format('m/d/Y') }} → {{ $extension->extension_end?->format('m/d/Y') }}
                            · ₱{{ number_format((float) $extension->amount_due, 2) }}
                        </span>
                        <span class="res-status res-status-waiting" style="font-size:10px;">{{ $extension->statusLabel() }}</span>
                    </div>
                    @if($canReview && $extension->isOpen())
                    <div class="stay-inbox-item-actions">
                        <form method="POST" action="{{ route('bookings.extensions.approve', $extension) }}" onsubmit="return confirm('Approve and apply this extension?')">
                            @csrf
                            <button type="submit" class="btn-ocean" style="padding:5px 10px;font-size:11px;">Approve</button>
                        </form>
                        <form method="POST" action="{{ route('bookings.extensions.reject', $extension) }}" class="stay-inbox-reject" onsubmit="return confirm('Reject this extension?')">
                            @csrf
                            <input type="text" name="rejection_reason" class="form-control-clean" placeholder="Reason" maxlength="500" required aria-label="Rejection reason">
                            <button type="submit" class="btn-secondary-clean" style="padding:5px 10px;font-size:11px;color:#be123c;border-color:#fecdd3;">Reject</button>
                        </form>
                    </div>
                    @endif
                </article>
                @empty
                <p class="stay-inbox-empty">No open extension requests.</p>
                @endforelse
            </div>
        </section>

        <section id="stay-holds" class="stay-inbox-panel {{ in_array($focus, ['expirations', 'schedule'], true) ? 'is-focus' : '' }}">
            <header>
                <strong><i class="bi bi-hourglass-split"></i> Active holds</strong>
                <em>{{ $activeHolds->count() }} active</em>
            </header>
            <div class="stay-inbox-list">
                @forelse($activeHolds as $hold)
                @php
                    $booking = $hold->booking;
                    $remaining = $hold->hold_expiration ? max(0, now()->diffInSeconds($hold->hold_expiration, false)) : 0;
                    if ($hold->hold_expiration && $hold->hold_expiration->isPast()) { $remaining = 0; }
                @endphp
                <article class="stay-inbox-item">
                    <div class="stay-inbox-item-main">
                        <a href="{{ route('bookings.index', ['search' => $booking?->reference_no]) }}" class="res-ref no-underline">{{ $booking?->reference_no ?? '—' }}</a>
                        <span class="stay-inbox-guest">{{ $booking?->guest_name ?? '—' }}</span>
                        <span class="stay-inbox-meta">
                            {{ str_replace('_', ' ', $hold->hold_type) }}
                            · ends {{ $hold->hold_expiration?->format('m/d/Y · g:i A') }}
                            · {{ sprintf('%d:%02d left', intdiv($remaining, 60), $remaining % 60) }}
                        </span>
                        <span class="res-status res-status-pending" style="font-size:10px;">Active</span>
                    </div>
                    @if($canReview)
                    <div class="stay-inbox-item-actions">
                        <form method="POST" action="{{ route('bookings.expirations.release', $hold) }}" onsubmit="return confirm('Release this temporary hold?')">
                            @csrf
                            <input type="hidden" name="reason" value="Manual release from Bookings">
                            <button type="submit" class="btn-secondary-clean" style="padding:5px 10px;font-size:11px;color:#be123c;border-color:#fecdd3;">Release</button>
                        </form>
                    </div>
                    @endif
                </article>
                @empty
                <p class="stay-inbox-empty">No active holds.</p>
                @endforelse
            </div>
        </section>
    </div>
</div>
@endif
