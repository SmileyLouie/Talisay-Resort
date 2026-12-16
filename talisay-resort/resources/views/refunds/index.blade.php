@extends('layouts.app')

@section('title', 'Refunds Queue - Talisay Smart Tourism')

@section('content')
<div class="res-head">
    <div>
        <h1>{{ __('Refunds & Payout Queue') }}</h1>
        <p>{{ __('Review guest refund requests, approve or apply force majeure overrides, and record payout proof. Current SLA:') }} <strong>{{ $refundSla }}</strong>.</p>
    </div>
    <div class="res-head-actions">
        <a href="{{ route('utilities.index', ['tab' => 'refund_policy']) }}" class="btn-secondary-clean">
            <i class="bi bi-sliders"></i>
            <span>{{ __('Refund Policy Settings') }}</span>
        </a>
    </div>
</div>

@if(session('success'))
    <div class="fm-alert-success mb-3">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="fm-alert-error mb-3">{{ session('error') }}</div>
@endif
@if($errors->any())
    <div class="fm-alert-error mb-3">{{ $errors->first() }}</div>
@endif

{{-- Native System Stats Strip (matches Payments, VAT / Tax, and Dashboard) --}}
<div class="unit-stats dash-stats">
    <div>
        <span>{{ __('Pending Review') }}</span>
        <strong class="{{ $counts['pending'] > 0 ? 'is-warn' : '' }}">₱{{ number_format($stats['pending_amount'], 2) }}</strong>
        <em>{{ $counts['pending'] }} {{ $counts['pending'] === 1 ? 'request' : 'requests' }} waiting</em>
    </div>
    <div>
        <span>{{ __('Approved · Ready to Send') }}</span>
        <strong>₱{{ number_format($stats['approved_amount'], 2) }}</strong>
        <em>{{ $counts['approved'] }} ready for payout</em>
    </div>
    <div>
        <span>{{ __('Refunded (This Month)') }}</span>
        <strong class="is-good">₱{{ number_format($stats['refunded_month'], 2) }}</strong>
        <em>{{ $counts['refunded'] }} completed total</em>
    </div>
    <div>
        <span>{{ __('Retained by Resort') }}</span>
        <strong>₱{{ number_format($stats['retained_total'], 2) }}</strong>
        <em>Non-refundable &amp; processing fees</em>
    </div>
</div>

{{-- Native Filter Tabs & Table Card (matches Payments & Bookings) --}}
<div class="res-card mt-4" style="overflow: visible;">
    <div class="p-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-1.5">
            @foreach([
                'pending'  => 'Pending',
                'approved' => 'Approved',
                'refunded' => 'Refunded',
                'rejected' => 'Rejected',
                'all'      => 'All',
            ] as $key => $label)
                <a href="{{ route('refunds.index', ['status' => $key, 'search' => $search]) }}"
                   class="px-3 py-1.5 rounded-lg text-xs font-semibold no-underline inline-flex items-center gap-1.5 {{ $tab === $key ? 'bg-sky-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                    <span>{{ $label }}</span>
                    <span class="text-[11px] opacity-85">({{ $counts[$key] ?? 0 }})</span>
                </a>
            @endforeach
        </div>
        <form method="GET" action="{{ route('refunds.index') }}" class="flex items-center gap-2">
            <input type="hidden" name="status" value="{{ $tab }}">
            <div class="res-search">
                <i class="bi bi-search"></i>
                <input type="search" name="search" value="{{ $search }}" placeholder="Search ref, guest, account..."
                       class="form-control-clean" style="min-width:220px;" aria-label="Search refunds">
            </div>
            @if($search !== '')
                <a href="{{ route('refunds.index', ['status' => $tab]) }}" class="res-clear">Clear</a>
            @endif
        </form>
    </div>

    <div class="table-responsive" style="overflow: visible;">
        <table class="table-clean pay-table">
            <thead>
                <tr>
                    <th>Booking / Guest</th>
                    <th>Trigger &amp; Policy</th>
                    <th>Payout Account</th>
                    <th>Refund Amount</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($refunds as $r)
                    @php
                        $b = $r->booking;
                        $guestName = $r->user?->name ?: ($b?->guest_name_manual ?: 'Guest');
                        $badgeStyle = match ($r->status) {
                            'approved' => 'background:#e0f2fe;color:#0369a1;',
                            'refunded' => 'background:#dcfce7;color:#15803d;',
                            'rejected' => 'background:#ffe4e6;color:#be123c;',
                            default    => 'background:#fef3c7;color:#b45309;',
                        };
                        $rawReason = trim((string) ($r->reason ?? ''));
                        $cleanReason = ($rawReason !== '' && ! str_starts_with($rawReason, '{') && ! str_starts_with($rawReason, '['))
                            ? $rawReason
                            : '';
                    @endphp
                    <tr>
                        <td>
                            <div class="font-bold text-slate-900">{{ $b?->displayReference() ?? 'Booking #' . $r->booking_id }}</div>
                            <div class="text-xs text-slate-600">{{ $guestName }}</div>
                            @if($b)
                                <div class="text-[11px] text-slate-500">{{ $b->groupUnitsLabel() }}@if($b->groupVariantsLabel() !== '—') · {{ $b->groupVariantsLabel() }}@endif</div>
                            @endif
                            <div class="text-[11px] text-slate-400">{{ $r->created_at?->format('m/d/Y · g:i A') }}</div>
                        </td>
                        <td>
                            <div class="font-semibold text-slate-800">{{ $r->triggerLabel() }} · {{ $r->policy_percent }}%</div>
                            <div class="text-[11px] text-slate-500">
                                Paid: ₱{{ number_format((float) $r->paid_amount, 2) }} · Kept: ₱{{ number_format((float) $r->kept_amount, 2) }}
                            </div>
                            @if((float) $r->processing_fee > 0)
                                <div class="text-[11px] text-amber-700">Fee: −₱{{ number_format((float) $r->processing_fee, 2) }}</div>
                            @endif
                            @if($cleanReason !== '')
                                <div class="text-[11px] text-slate-500 mt-0.5">“{{ \Illuminate\Support\Str::limit($cleanReason, 75) }}”</div>
                            @endif
                        </td>
                        <td>
                            <div class="font-semibold text-slate-800">{{ $r->methodLabel() }}</div>
                            @if($r->recipient_name || $r->recipient_account)
                                <div class="text-xs text-slate-600">{{ $r->recipient_name }}</div>
                                <div class="text-[11px] font-mono text-slate-500">{{ $r->recipient_account }}</div>
                            @else
                                <div class="text-[11px] text-slate-400">Front desk / original channel</div>
                            @endif
                        </td>
                        <td>
                            <div class="font-bold text-slate-900">₱{{ number_format((float) $r->refund_amount, 2) }}</div>
                            @if($r->is_force_majeure_override)
                                <span class="inline-block text-[10px] font-bold px-2 py-0.5 rounded-full bg-purple-100 text-purple-800 mt-0.5">Force Majeure 100%</span>
                            @endif
                            @if($r->payout_reference)
                                <div class="text-[11px] text-emerald-700 font-mono mt-0.5">Ref: {{ $r->payout_reference }}</div>
                            @endif
                            @if($r->proofUrl())
                                <a href="{{ $r->proofUrl() }}" target="_blank" rel="noopener" class="text-[11px] font-semibold text-sky-600">View proof</a>
                            @endif
                        </td>
                        <td>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold" style="{{ $badgeStyle }}">
                                {{ $r->statusLabel() }}
                            </span>
                            @if($r->admin_notes)
                                <div class="text-[11px] text-slate-500 mt-1" style="max-width:180px;">{{ \Illuminate\Support\Str::limit($r->admin_notes, 60) }}</div>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="inline-flex items-center justify-end gap-1.5 flex-wrap">
                                @if($r->status === 'pending')
                                    <form method="POST" action="{{ route('refunds.approve', $r) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn-ocean" style="padding:5px 11px;font-size:11.5px;">Approve</button>
                                    </form>
                                    <button type="button" class="btn-secondary-clean" style="padding:5px 10px;font-size:11.5px;color:#be123c;"
                                            data-bs-toggle="modal" data-bs-target="#rejectRefundModal{{ $r->id }}">
                                        Reject
                                    </button>
                                    <div class="dropdown d-inline-block">
                                        <button type="button" class="btn-secondary-clean dropdown-toggle" style="padding:5px 9px;font-size:11.5px;outline:none;box-shadow:none;" data-bs-toggle="dropdown" aria-expanded="false">
                                            More
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-slate-200 text-xs">
                                            <li>
                                                <button type="button" class="dropdown-item text-emerald-700 font-semibold"
                                                        data-bs-toggle="modal" data-bs-target="#sendRefundModal{{ $r->id }}">
                                                    <i class="bi bi-send-check me-1.5"></i> Mark as Refunded
                                                </button>
                                            </li>
                                            @if($allowForceMajeure && $r->policy_percent < 100)
                                                <li>
                                                    <button type="button" class="dropdown-item text-purple-700 font-semibold"
                                                            data-bs-toggle="modal" data-bs-target="#fmOverrideModal{{ $r->id }}">
                                                        <i class="bi bi-lightning-charge me-1.5"></i> Force Majeure 100%
                                                    </button>
                                                </li>
                                            @endif
                                        </ul>
                                    </div>
                                @elseif($r->status === 'approved')
                                    <button type="button" class="btn-ocean" style="padding:5px 11px;font-size:11.5px;"
                                            data-bs-toggle="modal" data-bs-target="#sendRefundModal{{ $r->id }}">
                                        Mark Refunded
                                    </button>
                                    <button type="button" class="btn-secondary-clean" style="padding:5px 10px;font-size:11.5px;color:#be123c;"
                                            data-bs-toggle="modal" data-bs-target="#rejectRefundModal{{ $r->id }}">
                                        Reject
                                    </button>
                                @elseif($r->status === 'rejected')
                                    <form method="POST" action="{{ route('refunds.approve', $r) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn-secondary-clean" style="padding:5px 10px;font-size:11.5px;">Re-Approve</button>
                                    </form>
                                @else
                                    <span class="text-xs font-semibold text-emerald-700">Completed</span>
                                @endif
                            </div>

                            {{-- Mark as Refunded Modal --}}
                            @if(in_array($r->status, ['pending', 'approved'], true))
                            <div class="modal fade text-start" id="sendRefundModal{{ $r->id }}" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered">
                                    <form method="POST" action="{{ route('refunds.mark-refunded', $r) }}" enctype="multipart/form-data" class="modal-content rounded-4 border-0 shadow">
                                        @csrf
                                        <div class="modal-header border-bottom">
                                            <h5 class="modal-title text-sm font-bold text-slate-900">Record Refund Payout — ₱{{ number_format((float) $r->refund_amount, 2) }}</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body space-y-3 text-xs">
                                            <p class="text-slate-600 mb-0">
                                                Send <strong>₱{{ number_format((float) $r->refund_amount, 2) }}</strong> via <strong>{{ $r->methodLabel() }}</strong>
                                                @if($r->recipient_name || $r->recipient_account)
                                                    to <strong>{{ $r->recipient_name }}</strong> ({{ $r->recipient_account }})
                                                @endif.
                                            </p>
                                            <div>
                                                <label class="block font-semibold text-slate-700 mb-1">Payout Reference # <span class="req-star">*</span></label>
                                                <input type="text" name="payout_reference" required maxlength="120" placeholder="e.g., GCash Ref 9023817263" class="form-control-clean text-xs w-full">
                                            </div>
                                            <div>
                                                <label class="block font-semibold text-slate-700 mb-1">Upload Transfer Receipt Screenshot (optional)</label>
                                                <input type="file" name="payout_proof_image" accept="image/jpeg,image/png,image/webp" class="form-control-clean text-xs w-full">
                                            </div>
                                            <div>
                                                <label class="block font-semibold text-slate-700 mb-1">Notes (optional)</label>
                                                <input type="text" name="admin_notes" maxlength="500" placeholder="Optional note for guest/audit" class="form-control-clean text-xs w-full">
                                            </div>
                                        </div>
                                        <div class="modal-footer border-top">
                                            <button type="button" class="btn-secondary-clean text-xs" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" class="btn-ocean text-xs">Confirm Refund Sent</button>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            {{-- Reject Modal --}}
                            <div class="modal fade text-start" id="rejectRefundModal{{ $r->id }}" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered">
                                    <form method="POST" action="{{ route('refunds.reject', $r) }}" class="modal-content rounded-4 border-0 shadow">
                                        @csrf
                                        <div class="modal-header border-bottom">
                                            <h5 class="modal-title text-sm font-bold text-rose-700">Reject Refund #{{ $r->id }}</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body space-y-3 text-xs">
                                            <label class="block font-semibold text-slate-700 mb-1">Reason for rejection <span class="req-star">*</span></label>
                                            <textarea name="admin_notes" rows="3" required minlength="3" maxlength="500" placeholder="Explain why this refund request cannot be approved..." class="form-control-clean text-xs w-full"></textarea>
                                        </div>
                                        <div class="modal-footer border-top">
                                            <button type="button" class="btn-secondary-clean text-xs" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" class="btn-secondary-clean text-xs" style="color:#be123c;border-color:#fecdd3;">Confirm Reject</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            @endif

                            {{-- Force Majeure Override Modal --}}
                            @if($r->status === 'pending' && $allowForceMajeure && $r->policy_percent < 100)
                            <div class="modal fade text-start" id="fmOverrideModal{{ $r->id }}" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered">
                                    <form method="POST" action="{{ route('refunds.approve', $r) }}" class="modal-content rounded-4 border-0 shadow">
                                        @csrf
                                        <input type="hidden" name="force_majeure_override" value="1">
                                        <div class="modal-header border-bottom">
                                            <h5 class="modal-title text-sm font-bold text-purple-800">Force Majeure 100% Refund Override</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body space-y-3 text-xs">
                                            <p class="text-slate-600 mb-0">
                                                This overrides the {{ $r->policy_percent }}% policy tier and approves a full <strong>100% refund (₱{{ number_format((float) $r->paid_amount, 2) }})</strong> with ₱0 processing fee.
                                            </p>
                                            <div>
                                                <label class="block font-semibold text-slate-700 mb-1">Override Reason <span class="req-star">*</span></label>
                                                <input type="text" name="admin_notes" required maxlength="500" placeholder="e.g., Typhoon signal #2 in Baybay City, Leyte" class="form-control-clean text-xs w-full">
                                            </div>
                                        </div>
                                        <div class="modal-footer border-top">
                                            <button type="button" class="btn-secondary-clean text-xs" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" class="btn-ocean text-xs">Approve 100% Override</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center py-5 text-slate-400">
                            <i class="bi bi-check2-circle text-2xl d-block mb-1"></i>
                            No refund requests in this tab.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($refunds->hasPages())
        <div class="p-3 border-t border-slate-200">
            {{ $refunds->links() }}
        </div>
    @endif
</div>
@endsection
