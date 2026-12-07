@extends('layouts.app')

@section('title', 'Booking Extensions — Talisay Smart Tourism')

@section('content')
<div class="res-head">
    <div>
        <h1 class="detail-title">Booking Extensions</h1>
        <p class="text-slate-500 text-sm mb-0">Review guest requests to stay longer, including transfers and additional charges.</p>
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
    <label class="text-xs font-bold text-slate-600">Status</label>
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
                    <th class="px-3 py-2">Extension</th>
                    <th class="px-3 py-2">Nights</th>
                    <th class="px-3 py-2">Amount</th>
                    <th class="px-3 py-2">Payment</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2">Requested</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse($extensions as $extension)
                @php
                    $booking = $extension->booking;
                    $isTransfer = $extension->isTransfer();
                @endphp
                <tr>
                    <td class="px-3 py-2 text-xs font-bold">#{{ $extension->id }}</td>
                    <td class="px-3 py-2 text-xs">
                        <a href="{{ route('bookings.index', ['search' => $booking?->reference_no]) }}" class="font-bold text-ocean-800 no-underline">{{ $booking?->reference_no ?? '—' }}</a>
                    </td>
                    <td class="px-3 py-2 text-xs">{{ $booking?->guest_name ?: ($booking?->user?->name ?? 'Guest') }}</td>
                    <td class="px-3 py-2 text-xs">
                        {{ $extension->originalUnit?->unit_number ?? '—' }}
                        @if($isTransfer)
                        <span class="text-amber-700">→ {{ $extension->requestedUnit?->unit_number }}</span>
                        @endif
                    </td>
                    <td class="px-3 py-2 text-xs">
                        {{ $extension->extension_start?->format('m/d/Y') }} → {{ $extension->extension_end?->format('m/d/Y') }}
                    </td>
                    <td class="px-3 py-2 text-xs">{{ $extension->additional_nights }}</td>
                    <td class="px-3 py-2 text-xs font-bold">₱{{ number_format((float) $extension->amount_due, 2) }}</td>
                    <td class="px-3 py-2 text-xs">
                        @if($extension->payment)
                            {{ ucfirst($extension->payment->status) }}
                            @if($extension->payment_id)
                            <a href="{{ route('payments.show', $extension->payment) }}" class="text-ocean-700">view</a>
                            @endif
                        @else
                            —
                        @endif
                    </td>
                    <td class="px-3 py-2 text-xs"><span class="badge bg-slate-100 text-slate-700">{{ $extension->statusLabel() }}</span></td>
                    <td class="px-3 py-2 text-xs text-slate-500">{{ $extension->created_at?->format('m/d/Y · g:i A') }}</td>
                    <td class="px-3 py-2 text-end">
                        @if($extension->isOpen())
                        <form method="POST" action="{{ route('bookings.extensions.approve', $extension) }}" class="d-inline" onsubmit="return confirm('Approve and apply this extension?')">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-ocean">Approve</button>
                        </form>
                        <form method="POST" action="{{ route('bookings.extensions.reject', $extension) }}" class="d-inline-flex gap-1 mt-1" onsubmit="return confirm('Reject this extension? The original booking stays the same.')">
                            @csrf
                            <input type="text" name="rejection_reason" class="form-control form-control-sm" placeholder="Reason" maxlength="500" style="max-width: 140px;">
                            <button type="submit" class="btn btn-sm btn-outline-danger">Reject</button>
                        </form>
                        @elseif($extension->rejection_reason)
                        <span class="text-[11px] text-slate-500">{{ $extension->rejection_reason }}</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="11" class="px-3 py-5 text-center text-slate-400 text-sm">No extension requests yet.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="mt-3">{{ $extensions->links() }}</div>
@endsection
