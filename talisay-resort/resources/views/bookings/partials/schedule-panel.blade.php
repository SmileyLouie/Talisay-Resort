@php
    $requestStatusClass = function (?string $status): string {
        return match ($status) {
            'requested', 'awaiting_payment' => 'pending',
            'under_review', 'approved' => 'waiting',
            'confirmed' => 'paid',
            'rejected', 'cancelled' => 'cancelled',
            'conflict' => 'no_show',
            default => 'waiting',
        };
    };
@endphp

<form method="GET" action="{{ route('bookings.index') }}" class="res-toolbar">
    <input type="hidden" name="section" value="schedule">
    <select name="type" class="form-select-clean res-select" aria-label="{{ __('Type') }}" onchange="this.form.submit()">
        <option value="all" @selected(($type ?? '') === '' || ($type ?? '') === 'all')>{{ __('Type: all') }}</option>
        <option value="early_check_in" @selected(($type ?? '') === 'early_check_in')>{{ __('Early check-in') }}</option>
        <option value="late_check_out" @selected(($type ?? '') === 'late_check_out')>{{ __('Late check-out') }}</option>
    </select>
    <select name="status" class="form-select-clean res-select" aria-label="{{ __('Status') }}" onchange="this.form.submit()">
        <option value="all" @selected(($status ?? '') === '' || ($status ?? '') === 'all')>{{ __('Status: all') }}</option>
        @foreach(['requested','awaiting_payment','under_review','approved','confirmed','rejected','cancelled','conflict'] as $st)
        <option value="{{ $st }}" @selected(($status ?? '') === $st)>{{ str_replace('_', ' ', ucfirst($st)) }} ({{ (int) ($statusCounts[$st] ?? 0) }})</option>
        @endforeach
    </select>
    @if((($status ?? '') !== '' && ($status ?? '') !== 'all') || (($type ?? '') !== '' && ($type ?? '') !== 'all'))
    <a href="{{ route('bookings.index', ['section' => 'schedule']) }}" class="res-clear">{{ __('Clear') }}</a>
    @endif
</form>

<div class="table-responsive">
    <table class="table-clean">
        <thead>
            <tr>
                <th>{{ __('ID') }}</th>
                <th>{{ __('Booking') }}</th>
                <th>{{ __('Guest') }}</th>
                <th>{{ __('Unit') }}</th>
                <th>{{ __('Type') }}</th>
                <th>{{ __('Original') }}</th>
                <th>{{ __('Requested') }}</th>
                <th>{{ __('Hours') }}</th>
                <th>{{ __('Amount') }}</th>
                <th>{{ __('Payment') }}</th>
                <th>{{ __('Status') }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse($requests as $item)
            @php $booking = $item->booking; @endphp
            <tr>
                <td><span class="res-ref">#{{ $item->id }}</span></td>
                <td>
                    <a href="{{ route('bookings.index', ['section' => 'all', 'search' => $booking?->reference_no]) }}" class="res-ref no-underline">{{ $booking?->reference_no ?? '—' }}</a>
                </td>
                <td><span class="res-guest">{{ $booking?->guest_name ?: ($booking?->user?->name ?? 'Guest') }}</span></td>
                <td>{{ $item->unit?->unit_number ?? '—' }}</td>
                <td>{{ $item->typeLabel() }}</td>
                <td>
                    {{ $item->original_at?->format('m/d/Y') }}
                    <div class="res-note">{{ $item->original_at?->format('g:i A') }}</div>
                </td>
                <td>
                    {{ $item->requested_at?->format('m/d/Y') }}
                    <div class="res-note">{{ $item->requested_at?->format('g:i A') }}</div>
                </td>
                <td>{{ number_format((float) $item->additional_hours, 1) }}</td>
                <td class="res-money">₱{{ number_format((float) $item->amount_due, 2) }}</td>
                <td>
                    @if($item->payment)
                        {{ ucfirst($item->payment->status) }}
                        @if($item->payment_id)
                        <div class="res-note"><a href="{{ route('payments.show', $item->payment) }}" class="no-underline">view</a></div>
                        @endif
                    @else
                        —
                    @endif
                </td>
                <td><span class="res-status res-status-{{ $requestStatusClass($item->status) }}">{{ $item->statusLabel() }}</span></td>
                <td class="text-end">
                    @if($item->isOpen())
                    <div class="flex flex-col items-end gap-1.5">
                        <form method="POST" action="{{ route('bookings.schedule-requests.approve', $item) }}" class="flex flex-wrap justify-end gap-1" onsubmit="return confirm('Approve and apply this schedule request?')">
                            @csrf
                            <input type="time" name="suggested_time" class="form-control-clean" title="Optional alternative time" style="min-width:110px;max-width:130px;padding:6px 10px;font-size:12px;">
                            <button type="submit" class="btn-ocean" style="padding:6px 12px;font-size:12px;">Approve</button>
                        </form>
                        <form method="POST" action="{{ route('bookings.schedule-requests.reject', $item) }}" class="flex flex-wrap justify-end gap-1" onsubmit="return confirm('Reject this request? Original times stay the same.')">
                            @csrf
                            <input type="text" name="rejection_reason" class="form-control-clean" placeholder="Reason" maxlength="500" style="min-width:120px;max-width:160px;padding:6px 10px;font-size:12px;" required>
                            <button type="submit" class="btn-secondary-clean" style="padding:6px 10px;font-size:12px;color:#be123c;border-color:#fecdd3;">Reject</button>
                        </form>
                    </div>
                    @elseif($item->rejection_reason)
                    <span class="res-note">{{ $item->rejection_reason }}</span>
                    @endif
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="12" class="text-center py-12 text-slate-400">
                    <i class="bi bi-clock-history text-3xl block mb-2 text-slate-300"></i>
                    <p class="text-xs font-semibold mb-0">No early check-in or late check-out requests yet.</p>
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if($requests->hasPages())
<div class="p-4 border-t border-slate-100 bg-slate-50/50 flex justify-end">
    {{ $requests->links() }}
</div>
@endif
