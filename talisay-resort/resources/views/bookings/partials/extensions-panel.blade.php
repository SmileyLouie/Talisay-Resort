@php
    $requestStatusClass = function (?string $status): string {
        return match ($status) {
            'requested', 'awaiting_payment' => 'pending',
            'under_review', 'approved' => 'waiting',
            'confirmed' => 'paid',
            'rejected', 'cancelled' => 'cancelled',
            'conflict' => 'no_show',
            'expired' => 'check_out',
            default => 'waiting',
        };
    };
@endphp

<form method="GET" action="{{ route('bookings.index') }}" class="res-toolbar">
    <input type="hidden" name="section" value="extensions">
    <select name="status" class="form-select-clean res-select" aria-label="{{ __('Status') }}" onchange="this.form.submit()">
        <option value="all" @selected(($status ?? '') === '' || ($status ?? '') === 'all')>{{ __('Status: all') }}</option>
        @foreach(['requested','awaiting_payment','under_review','approved','confirmed','rejected','cancelled','conflict','expired'] as $st)
        <option value="{{ $st }}" @selected(($status ?? '') === $st)>{{ str_replace('_', ' ', ucfirst($st)) }} ({{ (int) ($statusCounts[$st] ?? 0) }})</option>
        @endforeach
    </select>
    @if(($status ?? '') !== '' && ($status ?? '') !== 'all')
    <a href="{{ route('bookings.index', ['section' => 'extensions']) }}" class="res-clear">{{ __('Clear') }}</a>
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
                <th>{{ __('Extension') }}</th>
                <th>{{ __('Nights') }}</th>
                <th>{{ __('Amount') }}</th>
                <th>{{ __('Payment') }}</th>
                <th>{{ __('Status') }}</th>
                <th>{{ __('Requested') }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse($extensions as $extension)
            @php
                $booking = $extension->booking;
                $isTransfer = $extension->isTransfer();
            @endphp
            <tr>
                <td><span class="res-ref">#{{ $extension->id }}</span></td>
                <td>
                    <a href="{{ route('bookings.index', ['section' => 'all', 'search' => $booking?->reference_no]) }}" class="res-ref no-underline">{{ $booking?->reference_no ?? '—' }}</a>
                </td>
                <td><span class="res-guest">{{ $booking?->guest_name ?: ($booking?->user?->name ?? 'Guest') }}</span></td>
                <td>
                    {{ $extension->originalUnit?->unit_number ?? '—' }}
                    @if($isTransfer)
                    <div class="res-note text-amber-700">→ {{ $extension->requestedUnit?->unit_number }}</div>
                    @endif
                </td>
                <td>
                    {{ $extension->extension_start?->format('M/j/y') }} → {{ $extension->extension_end?->format('M/j/y') }}
                </td>
                <td>{{ $extension->additional_nights }}</td>
                <td class="res-money">₱{{ number_format((float) $extension->amount_due, 2) }}</td>
                <td>
                    @if($extension->payment)
                        {{ ucfirst($extension->payment->status) }}
                        @if($extension->payment_id)
                        <div class="res-note"><a href="{{ route('payments.show', $extension->payment) }}" class="no-underline">view</a></div>
                        @endif
                    @else
                        —
                    @endif
                </td>
                <td><span class="res-status res-status-{{ $requestStatusClass($extension->status) }}">{{ $extension->statusLabel() }}</span></td>
                <td>
                    {{ $extension->created_at?->format('M/j/y') }}
                    <div class="res-note">{{ $extension->created_at?->format('g:i A') }}</div>
                </td>
                <td class="text-end">
                    @if($extension->isOpen())
                    <div class="flex flex-col items-end gap-1.5">
                        <form method="POST" action="{{ route('bookings.extensions.approve', $extension) }}" onsubmit="return confirm('Approve and apply this extension?')">
                            @csrf
                            <button type="submit" class="btn-ocean" style="padding:6px 12px;font-size:12px;">Approve</button>
                        </form>
                        <form method="POST" action="{{ route('bookings.extensions.reject', $extension) }}" class="flex flex-wrap justify-end gap-1" onsubmit="return confirm('Reject this extension? The original booking stays the same.')">
                            @csrf
                            <input type="text" name="rejection_reason" class="form-control-clean" placeholder="Reason" maxlength="500" style="min-width:120px;max-width:160px;padding:6px 10px;font-size:12px;">
                            <button type="submit" class="btn-secondary-clean" style="padding:6px 10px;font-size:12px;color:#be123c;border-color:#fecdd3;">Reject</button>
                        </form>
                    </div>
                    @elseif($extension->rejection_reason)
                    <span class="res-note">{{ $extension->rejection_reason }}</span>
                    @endif
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="11" class="text-center py-12 text-slate-400">
                    <i class="bi bi-calendar-plus text-3xl block mb-2 text-slate-300"></i>
                    <p class="text-xs font-semibold mb-0">No extension requests yet.</p>
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if($extensions->hasPages())
<div class="p-4 border-t border-slate-100 bg-slate-50/50 flex justify-end">
    {{ $extensions->links() }}
</div>
@endif
