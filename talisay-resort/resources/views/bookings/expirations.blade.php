@extends('layouts.app')

@section('title', 'Expiration Management — Talisay Smart Tourism')

@section('content')
<div class="res-head">
    <div>
        <h1 class="detail-title">Expiration Management</h1>
        <p class="text-slate-500 text-sm mb-0">Temporary holds, pending payments, and automatic releases.</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('utilities.index', ['tab' => 'holds']) }}" class="btn-secondary-clean"><i class="bi bi-sliders"></i> Expiration settings</a>
        <form method="POST" action="{{ route('bookings.expirations.run') }}" onsubmit="return confirm('Run the expiration processor now?')">
            @csrf
            <button type="submit" class="btn-ocean"><i class="bi bi-arrow-repeat"></i> Run now</button>
        </form>
    </div>
</div>

@if(session('success'))
<div class="unit-modal-ok mb-3">{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="unit-modal-error mb-3">{{ session('error') }}</div>
@endif

<div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4">
    @foreach([
        ['Active holds', $stats['active_holds'] ?? 0],
        ['Pending bookings', $stats['pending_bookings'] ?? 0],
        ['Pending extensions', $stats['pending_extensions'] ?? 0],
        ['Near expiration', $stats['near_expiration'] ?? 0],
        ['Expired bookings', $stats['expired_bookings'] ?? 0],
        ['Expired extensions', $stats['expired_extensions'] ?? 0],
        ['Released holds', $stats['released_holds'] ?? 0],
        ['Events (7d)', $stats['events_week'] ?? 0],
    ] as [$label, $value])
    <div class="bg-white rounded-2xl border border-slate-200 px-4 py-3">
        <div class="text-[11px] uppercase tracking-wider text-slate-400 font-bold">{{ $label }}</div>
        <div class="text-2xl font-extrabold text-slate-800">{{ $value }}</div>
    </div>
    @endforeach
</div>

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden mb-4">
    <div class="px-4 py-3 border-b border-slate-100 font-bold text-sm">Active &amp; recent holds</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-3 py-2">Hold</th>
                    <th class="px-3 py-2">Booking</th>
                    <th class="px-3 py-2">Client</th>
                    <th class="px-3 py-2">Unit</th>
                    <th class="px-3 py-2">Type</th>
                    <th class="px-3 py-2">Started</th>
                    <th class="px-3 py-2">Deadline</th>
                    <th class="px-3 py-2">Remaining</th>
                    <th class="px-3 py-2">Payment</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2"></th>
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
                    <td class="px-3 py-2 text-xs font-bold">#{{ $hold->id }}</td>
                    <td class="px-3 py-2 text-xs">
                        @if($booking)
                        <a href="{{ route('bookings.index', ['search' => $booking->reference_no]) }}" class="font-bold text-ocean-800 no-underline">{{ $booking->reference_no }}</a>
                        @else — @endif
                        @if($hold->extension_id)<span class="text-slate-400"> · ext #{{ $hold->extension_id }}</span>@endif
                    </td>
                    <td class="px-3 py-2 text-xs">{{ $booking?->guest_name ?? '—' }}</td>
                    <td class="px-3 py-2 text-xs">{{ $hold->unit?->unit_number ?? '—' }}</td>
                    <td class="px-3 py-2 text-xs">{{ str_replace('_', ' ', $hold->hold_type) }}</td>
                    <td class="px-3 py-2 text-xs">{{ $hold->hold_start?->format('m/d/Y · g:i A') }}</td>
                    <td class="px-3 py-2 text-xs">{{ $hold->hold_expiration?->format('m/d/Y · g:i A') }}</td>
                    <td class="px-3 py-2 text-xs font-mono">{{ $hold->status === 'active' ? sprintf('%d:%02d', intdiv($remaining, 60), $remaining % 60) : '—' }}</td>
                    <td class="px-3 py-2 text-xs">{{ $payment ? ucfirst($payment->status) : '—' }}</td>
                    <td class="px-3 py-2 text-xs"><span class="badge bg-slate-100 text-slate-700">{{ $hold->status }}</span></td>
                    <td class="px-3 py-2 text-end">
                        @if($hold->status === 'active')
                        <form method="POST" action="{{ route('bookings.expirations.release', $hold) }}" onsubmit="return confirm('Manually release this temporary hold?')">
                            @csrf
                            <input type="hidden" name="reason" value="Manual release from Expiration Management">
                            <button type="submit" class="btn btn-sm btn-outline-danger">Release</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="11" class="px-3 py-4 text-center text-slate-400 text-sm">No holds recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="px-4 py-3 border-b border-slate-100 font-bold text-sm">Expiration history</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-3 py-2">ID</th>
                    <th class="px-3 py-2">Type</th>
                    <th class="px-3 py-2">Booking</th>
                    <th class="px-3 py-2">Extension</th>
                    <th class="px-3 py-2">Deadline</th>
                    <th class="px-3 py-2">Expired at</th>
                    <th class="px-3 py-2">Reason</th>
                </tr>
            </thead>
            <tbody>
                @forelse($events as $event)
                <tr>
                    <td class="px-3 py-2 text-xs font-bold">#{{ $event->id }}</td>
                    <td class="px-3 py-2 text-xs">{{ str_replace('_', ' ', $event->expiration_type) }}</td>
                    <td class="px-3 py-2 text-xs">{{ $event->booking?->reference_no ?? '—' }}</td>
                    <td class="px-3 py-2 text-xs">{{ $event->extension_id ? '#'.$event->extension_id : '—' }}</td>
                    <td class="px-3 py-2 text-xs">{{ $event->expiration_deadline?->format('m/d/Y · g:i A') }}</td>
                    <td class="px-3 py-2 text-xs">{{ $event->expired_at?->format('m/d/Y · g:i A') }}</td>
                    <td class="px-3 py-2 text-xs text-slate-500">{{ $event->release_reason }}</td>
                </tr>
                @empty
                <tr><td colspan="7" class="px-3 py-4 text-center text-slate-400 text-sm">No expiration events yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="mt-3">{{ $events->links() }}</div>
@endsection
