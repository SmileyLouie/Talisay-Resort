@php
    $holdStatusClass = function (?string $status): string {
        return match ($status) {
            'active' => 'pending',
            'released' => 'waiting',
            'expired' => 'cancelled',
            'converted' => 'paid',
            default => 'waiting',
        };
    };
@endphp

<div class="px-4 py-3 border-b border-slate-100 font-bold text-sm text-slate-700">Active &amp; recent holds</div>
<div class="table-responsive">
    <table class="table-clean">
        <thead>
            <tr>
                <th>{{ __('Hold') }}</th>
                <th>{{ __('Booking') }}</th>
                <th>{{ __('Client') }}</th>
                <th>{{ __('Unit') }}</th>
                <th>{{ __('Type') }}</th>
                <th>{{ __('Started') }}</th>
                <th>{{ __('Deadline') }}</th>
                <th>{{ __('Remaining') }}</th>
                <th>{{ __('Payment') }}</th>
                <th>{{ __('Status') }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse($holds as $hold)
            @php
                $booking = $hold->booking;
                $payment = $hold->extension_id ? $hold->extension?->payment : $booking?->payment;
                $remaining = $hold->hold_expiration ? max(0, now()->diffInSeconds($hold->hold_expiration, false)) : 0;
                if ($hold->hold_expiration && $hold->hold_expiration->isPast()) { $remaining = 0; }
            @endphp
            <tr>
                <td><span class="res-ref">#{{ $hold->id }}</span></td>
                <td>
                    @if($booking)
                    <a href="{{ route('bookings.index', ['section' => 'all', 'search' => $booking->reference_no]) }}" class="res-ref no-underline">{{ $booking->reference_no }}</a>
                    @else — @endif
                    @if($hold->extension_id)<div class="res-note">ext #{{ $hold->extension_id }}</div>@endif
                </td>
                <td><span class="res-guest">{{ $booking?->guest_name ?? '—' }}</span></td>
                <td>{{ $hold->unit?->unit_number ?? '—' }}</td>
                <td>{{ str_replace('_', ' ', $hold->hold_type) }}</td>
                <td>
                    {{ $hold->hold_start?->format('M/j/y') }}
                    <div class="res-note">{{ $hold->hold_start?->format('g:i A') }}</div>
                </td>
                <td>
                    {{ $hold->hold_expiration?->format('M/j/y') }}
                    <div class="res-note">{{ $hold->hold_expiration?->format('g:i A') }}</div>
                </td>
                <td class="font-mono text-xs">{{ $hold->status === 'active' ? sprintf('%d:%02d', intdiv($remaining, 60), $remaining % 60) : '—' }}</td>
                <td>{{ $payment ? ucfirst($payment->status) : '—' }}</td>
                <td><span class="res-status res-status-{{ $holdStatusClass($hold->status) }}">{{ ucfirst($hold->status) }}</span></td>
                <td class="text-end">
                    @if($hold->status === 'active')
                    <form method="POST" action="{{ route('bookings.expirations.release', $hold) }}" onsubmit="return confirm('Manually release this temporary hold?')">
                        @csrf
                        <input type="hidden" name="reason" value="Manual release from Bookings → Expirations">
                        <button type="submit" class="btn-secondary-clean" style="padding:6px 10px;font-size:12px;color:#be123c;border-color:#fecdd3;">Release</button>
                    </form>
                    @endif
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="11" class="text-center py-10 text-slate-400">
                    <i class="bi bi-hourglass text-3xl block mb-2 text-slate-300"></i>
                    <p class="text-xs font-semibold mb-0">No holds recorded yet.</p>
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="px-4 py-3 border-y border-slate-100 font-bold text-sm text-slate-700 bg-slate-50/40">Expiration history</div>
<div class="table-responsive">
    <table class="table-clean">
        <thead>
            <tr>
                <th>{{ __('ID') }}</th>
                <th>{{ __('Type') }}</th>
                <th>{{ __('Booking') }}</th>
                <th>{{ __('Extension') }}</th>
                <th>{{ __('Deadline') }}</th>
                <th>{{ __('Expired at') }}</th>
                <th>{{ __('Reason') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($events as $event)
            <tr>
                <td><span class="res-ref">#{{ $event->id }}</span></td>
                <td>{{ str_replace('_', ' ', $event->expiration_type) }}</td>
                <td>{{ $event->booking?->reference_no ?? '—' }}</td>
                <td>{{ $event->extension_id ? '#'.$event->extension_id : '—' }}</td>
                <td>
                    {{ $event->expiration_deadline?->format('M/j/y') }}
                    <div class="res-note">{{ $event->expiration_deadline?->format('g:i A') }}</div>
                </td>
                <td>
                    {{ $event->expired_at?->format('M/j/y') }}
                    <div class="res-note">{{ $event->expired_at?->format('g:i A') }}</div>
                </td>
                <td><span class="res-note">{{ $event->release_reason }}</span></td>
            </tr>
            @empty
            <tr>
                <td colspan="7" class="text-center py-10 text-slate-400">
                    <p class="text-xs font-semibold mb-0">No expiration events yet.</p>
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if($events->hasPages())
<div class="p-4 border-t border-slate-100 bg-slate-50/50 flex justify-end">
    {{ $events->appends(['section' => 'expirations'])->links() }}
</div>
@endif
