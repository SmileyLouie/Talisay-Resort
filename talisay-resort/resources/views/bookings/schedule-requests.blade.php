@extends('layouts.app')

@section('title', 'Early / Late Schedule — Talisay Smart Tourism')

@section('content')
<div class="res-head">
    <div>
        <h1 class="detail-title">Early Check-in &amp; Late Check-out</h1>
        <p class="text-slate-500 text-sm mb-0">Review guest requests to arrive earlier or leave later, with availability and extra charges.</p>
    </div>
    <a href="{{ route('bookings.index') }}" class="btn-secondary-clean"><i class="bi bi-arrow-left"></i> All bookings</a>
</div>

@if(session('success'))
<div class="unit-modal-ok mb-3">{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="unit-modal-error mb-3">{{ session('error') }}</div>
@endif

<form method="GET" class="mb-4 flex flex-wrap gap-2 items-center">
    <label class="text-xs font-bold text-slate-600">Type</label>
    <select name="type" class="form-select form-select-sm" style="max-width: 180px;" onchange="this.form.submit()">
        <option value="all" @selected(($type ?? '') === '' || ($type ?? '') === 'all')>All</option>
        <option value="early_check_in" @selected(($type ?? '') === 'early_check_in')>Early check-in</option>
        <option value="late_check_out" @selected(($type ?? '') === 'late_check_out')>Late check-out</option>
    </select>
    <label class="text-xs font-bold text-slate-600 ms-2">Status</label>
    <select name="status" class="form-select form-select-sm" style="max-width: 200px;" onchange="this.form.submit()">
        <option value="all" @selected(($status ?? '') === '' || ($status ?? '') === 'all')>All</option>
        @foreach(['requested','awaiting_payment','under_review','approved','confirmed','rejected','cancelled','conflict'] as $st)
        <option value="{{ $st }}" @selected(($status ?? '') === $st)>{{ str_replace('_', ' ', ucfirst($st)) }} ({{ (int) ($statusCounts[$st] ?? 0) }})</option>
        @endforeach
    </select>
</form>

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-3 py-2">ID</th>
                    <th class="px-3 py-2">Booking</th>
                    <th class="px-3 py-2">Guest</th>
                    <th class="px-3 py-2">Unit</th>
                    <th class="px-3 py-2">Type</th>
                    <th class="px-3 py-2">Original</th>
                    <th class="px-3 py-2">Requested</th>
                    <th class="px-3 py-2">Hours</th>
                    <th class="px-3 py-2">Amount</th>
                    <th class="px-3 py-2">Payment</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2">Requested</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse($requests as $item)
                @php $booking = $item->booking; @endphp
                <tr>
                    <td class="px-3 py-2 text-xs font-bold">#{{ $item->id }}</td>
                    <td class="px-3 py-2 text-xs">
                        <a href="{{ route('bookings.index', ['search' => $booking?->reference_no]) }}" class="font-bold text-ocean-800 no-underline">{{ $booking?->reference_no ?? '—' }}</a>
                    </td>
                    <td class="px-3 py-2 text-xs">{{ $booking?->guest_name ?: ($booking?->user?->name ?? 'Guest') }}</td>
                    <td class="px-3 py-2 text-xs">{{ $item->unit?->unit_number ?? '—' }}</td>
                    <td class="px-3 py-2 text-xs">{{ $item->typeLabel() }}</td>
                    <td class="px-3 py-2 text-xs">{{ $item->original_at?->format('m/d/Y · g:i A') }}</td>
                    <td class="px-3 py-2 text-xs font-semibold">{{ $item->requested_at?->format('m/d/Y · g:i A') }}</td>
                    <td class="px-3 py-2 text-xs">{{ number_format((float) $item->additional_hours, 1) }}</td>
                    <td class="px-3 py-2 text-xs font-bold">₱{{ number_format((float) $item->amount_due, 2) }}</td>
                    <td class="px-3 py-2 text-xs">
                        @if($item->payment)
                            {{ ucfirst($item->payment->status) }}
                            @if($item->payment_id)
                            <a href="{{ route('payments.show', $item->payment) }}" class="text-ocean-700">view</a>
                            @endif
                        @else
                            —
                        @endif
                    </td>
                    <td class="px-3 py-2 text-xs"><span class="badge bg-slate-100 text-slate-700">{{ $item->statusLabel() }}</span></td>
                    <td class="px-3 py-2 text-xs text-slate-500">{{ $item->created_at?->format('m/d/Y · g:i A') }}</td>
                    <td class="px-3 py-2 text-end">
                        @if($item->isOpen())
                        <form method="POST" action="{{ route('bookings.schedule-requests.approve', $item) }}" class="d-inline-flex flex-column gap-1 align-items-end" onsubmit="return confirm('Approve and apply this schedule request?')">
                            @csrf
                            <input type="time" name="suggested_time" class="form-control form-control-sm" title="Optional alternative time" style="max-width: 130px;">
                            <button type="submit" class="btn btn-sm btn-ocean">Approve</button>
                        </form>
                        <form method="POST" action="{{ route('bookings.schedule-requests.reject', $item) }}" class="d-inline-flex gap-1 mt-1" onsubmit="return confirm('Reject this request? Original times stay the same.')">
                            @csrf
                            <input type="text" name="rejection_reason" class="form-control form-control-sm" placeholder="Reason" maxlength="500" style="max-width: 140px;" required>
                            <button type="submit" class="btn btn-sm btn-outline-danger">Reject</button>
                        </form>
                        @elseif($item->rejection_reason)
                        <span class="text-[11px] text-slate-500">{{ $item->rejection_reason }}</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="13" class="px-3 py-5 text-center text-slate-400 text-sm">No early check-in or late check-out requests yet.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="mt-3">{{ $requests->links() }}</div>
@endsection
