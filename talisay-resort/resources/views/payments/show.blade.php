@extends('layouts.app')

@section('title', 'Payment Detail — Talisay Smart Tourism')

@section('content')

@php
    $booking = $payment->booking;
    $meta = $payment->metadata ?? [];
    $statusLabels = ['pending' => 'Pending', 'success' => 'Paid', 'failed' => 'Failed', 'refunded' => 'Refunded'];
    $method = \App\Models\PaymentMethod::lookup($payment->gateway);
    $methodName = $method->name ?? (\App\Models\PaymentMethod::labels()[$payment->gateway] ?? \Illuminate\Support\Str::headline((string) ($payment->gateway ?: 'Unknown')));
    $methodIcon = $method->icon ?? (collect(\App\Models\PaymentMethod::gatewayMethods())->firstWhere('code', $payment->gateway)['icon'] ?? 'bi-credit-card');
    $receiptNo = $payment->guestReference();
    $proof = $payment->proofUrl();
    $canVerify = auth()->user()->isAdmin() || auth()->user()->hasPermission('payments', 'verify');
    $plan = $meta['payment_plan'] ?? null;
    $paidAmount = $payment->amountCollected();
    $refundableBalance = $payment->refundableBalance();
    $refundEligibility = app(\App\Services\RefundEligibilityService::class)->evaluate($payment, null, auth()->user());
    $displayStatus = app(\App\Services\RefundEligibilityService::class)->displayStatus($payment);
    $refundState = $payment->refundState();
    $refundSent = $payment->refundSent();
    $canRefund = $refundEligibility['eligible'] && (auth()->user()->isAdmin() || auth()->user()->hasPermission('payments', 'refund'));
    $balanceParts = $payment->balancePayments();
    $cashParts = $payment->cashCollections();
    $balanceCollected = round(collect($balanceParts)->sum('amount'), 2);
    $balanceDue = $booking ? $booking->balanceDue() : 0;
    $isCash = $payment->isCashStyle();
    $stayTotal = round((float) (($meta['stay_total'] ?? null) ?: ($booking->total_amount ?? $payment->amount)), 2);
    $cashRemaining = max(0, round($stayTotal - $paidAmount, 2));
    $canCollectCash = $canVerify && $isCash && $booking && $booking->status !== \App\Models\Booking::STATUS_CANCELLED
        && in_array($payment->status, ['pending', 'success'], true) && $cashRemaining > 0;
    $canCollect = $canVerify && $booking && $payment->status === 'success' && $booking->status !== \App\Models\Booking::STATUS_CANCELLED && $balanceDue > 0 && ! $canCollectCash;
    $xendit = $meta['xendit'] ?? null;
    $isGateway = \App\Models\PaymentMethod::isGateway($payment->gateway) || $xendit;
    $xenditStatusLabels = ['ACTIVE' => 'Waiting for the guest to pay', 'REQUIRES_ACTION' => 'Waiting for GCash', 'PENDING' => 'Waiting for GCash', 'COMPLETED' => 'Paid', 'FAILED' => 'GCash payment failed', 'EXPIRED' => 'Expired without payment', 'CANCELED' => 'Link cancelled'];
    $xenditTime = fn ($value) => $value ? \Carbon\Carbon::parse($value)->timezone(config('app.timezone'))->format('m/d/Y · g:i A') : null;

    $stay = null;
    if ($booking) {
        if ($booking->isHourly() && $booking->hour_start) {
            [$in, $out] = $booking->stayWindow();
            $hours = max(1, (int) $booking->hours_count);
            $stay = $in->format('m/d/Y').' · '.$in->format('g:i A').' – '.$out->format('g:i A').' ('.$hours.' '.($hours === 1 ? 'hour' : 'hours').')';
        } else {
            $nights = max(1, (int) $booking->nights_count);
            $stay = $booking->checkInDate()->format('m/d/Y').' → '.$booking->checkOutDate()->format('m/d/Y').' · '.$nights.' '.($nights === 1 ? 'night' : 'nights');
        }
    }
    $guestName = $booking?->guest_name ?: ($booking?->user?->name ?? 'Guest');
    $guestEmail = $booking?->user?->email;
    $guestPhone = $booking?->guest_contact_manual ?: $booking?->user?->phone;
    $initials = collect(preg_split('/\s+/', trim($guestName)))->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
    $effectiveRemaining = $balanceDue > 0 ? $balanceDue : $cashRemaining;
    $isUnpaidCash = $isCash && $paidAmount <= 0 && $cashRemaining > 0;
    $coveragePill = $booking ? ($booking->paymentCoverageStatus()['label'] ?? 'Unpaid') : ($paidAmount > 0 ? 'Paid' : 'Unpaid');
    $timingPill = $booking ? ($booking->paymentTimingStatus()['label'] ?? ($isCash ? 'Pay Later' : 'Pay Now')) : ($isCash ? 'Pay Later' : 'Pay Now');
@endphp

<a href="{{ route('payments.index') }}" class="pay-back"><i class="bi bi-arrow-left"></i> Payments</a>

<div class="res-head pay-detail-head">
    <div>
        <h1 class="detail-title">
            Payment for {{ $booking->reference_no ?? 'booking' }}
            @if($refundState === 'due')
            <span class="res-status pay-status-pending">Refund due</span>
            @elseif($isUnpaidCash)
            <span class="res-status pay-status-pending">Unpaid · Cash on arrival</span>
            @else
            <span class="res-status pay-status-{{ $payment->status }}">{{ $displayStatus }}</span>
            @endif
        </h1>
        <p>{{ $methodName }} · logged {{ $payment->created_at->format('m/d/Y · g:i A') }}</p>
    </div>
</div>

@if($booking)
    @include('partials.price-breakdown', [
        'booking' => $booking,
        'amountPaid' => $paidAmount,
        'amountDue' => (float) $payment->amount,
        'remainingBalance' => $effectiveRemaining,
        'title' => __('Booking financial breakdown'),
    ])
@endif

<div class="pay-detail">
    <div class="pay-detail-main">
        <section class="pay-card">
            <div class="pay-amount-box">
                <div class="pay-amount-head">
                    <span>{{ $isUnpaidCash ? 'Amount collected' : ($plan === 'down' && ! $balanceParts ? 'Down payment' : 'Amount collected') }}</span>
                    <div class="pay-pill-row">
                        <span class="pay-pill {{ $effectiveRemaining <= 0 && $paidAmount > 0 ? 'is-good' : ($paidAmount > 0 ? 'is-info' : 'is-warn') }}">{{ $coveragePill }}</span>
                        <span class="pay-pill">{{ $timingPill }}</span>
                    </div>
                </div>
                <strong>₱{{ number_format($paidAmount, 2) }}</strong>
                @if($isCash && $paidAmount <= 0)
                    <em>Cash on arrival · payment will be collected at the resort. Booking total ₱{{ number_format($stayTotal, 2) }}.</em>
                @elseif($isCash && $cashRemaining > 0)
                    <em>₱{{ number_format($paidAmount, 2) }} collected of ₱{{ number_format($stayTotal, 2) }}. ₱{{ number_format($cashRemaining, 2) }} remaining.</em>
                @elseif($balanceParts)
                    <em>
                        Includes ₱{{ number_format($balanceCollected, 2) }} balance collected
                        {{ \Carbon\Carbon::parse(end($balanceParts)['at'])->timezone(config('app.timezone'))->format('m/d/Y') }}.
                        {{ $balanceDue > 0 ? '₱'.number_format($balanceDue, 2).' is still owed.' : 'The stay is fully paid.' }}
                    </em>
                @elseif($plan === 'down')
                    <em>{{ (int) ($meta['down_payment_percent'] ?? 50) }}% down payment. Balance of ₱{{ number_format((float) ($meta['balance'] ?? 0), 2) }} is paid at the resort.</em>
                @elseif($plan === 'full')
                    <em>Full payment{{ ($meta['gcash_method'] ?? null) === 'qr' ? ' · guest paid through the GCash QR' : '' }}</em>
                @elseif(($meta['gcash_method'] ?? null) === 'qr')
                    <em>Guest paid through the GCash QR</em>
                @endif
            </div>

            <div class="manual-row">
                <label>Method</label>
                <div class="detail-value">
                    <span class="pay-method"><i class="bi {{ $methodIcon }}"></i> {{ $methodName }}</span>
                    @if($method && (\App\Models\PaymentMethod::needsProof($payment->gateway) || \App\Models\PaymentMethod::isCard($payment->gateway)) && $method->receivingNumber() !== '')
                    <span class="manual-hint">
                        Paid to {{ $method->receivingName() !== '' ? $method->receivingName() : $method->name }}
                        · {{ $method->receivingNumber() }}
                        @if($payment->card_last_four)
                            · Client card ending {{ $payment->card_last_four }}
                        @endif
                    </span>
                    @endif
                </div>
            </div>
            <div class="manual-row">
                <label>Receipt no.</label>
                <div class="detail-value">
                    @if($receiptNo)
                        <strong class="pay-receipt-no">{{ $receiptNo }}</strong>
                    @elseif($isGateway)
                        <span class="detail-muted">Filled in when Xendit confirms the payment</span>
                    @else
                        <span class="detail-muted">The guest has not entered one yet</span>
                    @endif
                </div>
            </div>
            @if(isset($meta['amount_sent']))
            <div class="manual-row">
                <label>Guest says they sent</label>
                <div class="detail-value">
                    <strong>₱{{ number_format((float) $meta['amount_sent'], 2) }}</strong>
                    @if(! empty($meta['proof_submitted_at']))
                    <span class="detail-muted">· {{ \Illuminate\Support\Carbon::parse($meta['proof_submitted_at'])->timezone(config('app.timezone'))->format('m/d/Y · g:i A') }}</span>
                    @endif
                </div>
            </div>
            @endif
            @if(($meta['proof_status'] ?? '') === 'rejected' && $payment->status === 'failed')
            <div class="manual-row">
                <label>Sent back</label>
                <div class="detail-value">
                    Waiting for the guest to send a new reference and receipt.
                    @if(! empty($meta['proof_rejected_reason']))<span class="detail-muted">Reason: {{ $meta['proof_rejected_reason'] }}</span>@endif
                </div>
            </div>
            @endif
            <div class="manual-row">
                <label>Logged</label>
                <div class="detail-value">{{ $payment->created_at->format('m/d/Y · g:i A') }}</div>
            </div>
            @if($refundState || isset($meta['refund_rule']))
            <div class="manual-row manual-row-top">
                <label>Refund</label>
                <div class="detail-value">
                    @if($refundState === 'sent')
                        <strong class="detail-ok">₱{{ number_format($refundSent['amount'], 2) }} refunded</strong>
                        <span class="manual-hint">
                            {{ \Carbon\Carbon::parse($refundSent['at'])->timezone(config('app.timezone'))->format('m/d/Y · g:i A') }}{{ $refundSent['by'] ? ' by '.$refundSent['by'] : '' }}{{ $refundSent['reference'] ? ' · ref '.$refundSent['reference'] : '' }}
                            @if((float) ($meta['kept_amount'] ?? 0) > 0)
                                · the resort keeps ₱{{ number_format((float) $meta['kept_amount'], 2) }}
                            @endif
                        </span>
                        @if($refundSent['note'])<span class="manual-hint detail-notes">{{ $refundSent['note'] }}</span>@endif
                    @elseif($refundState === 'due')
                        <strong class="pay-refund-due">₱{{ number_format($payment->suggestedRefund(), 2) }} owed to the guest</strong>
                        <span class="manual-hint">The booking was cancelled. The policy refunds {{ (int) ($meta['refund_percent'] ?? 0) }}% of the ₱{{ number_format($paidAmount, 2) }} paid. Record it here once you send the money.</span>
                    @elseif($refundState === 'available' && $payment->status === 'failed')
                        Declined. If the money did reach the resort, you can refund it to the guest.
                    @elseif(($meta['refund_rule'] ?? '') === 'unpaid')
                        Cancelled before the payment was confirmed. Nothing was refunded.
                    @elseif(isset($meta['refund_rule']))
                        Cancelled too close to the stay for a refund under the <a href="{{ route('settings.index', ['tab' => 'policies']) }}">cancellation policy</a>, so the resort keeps the payment.
                        @if($refundState === 'available')<span class="manual-hint">You can still refund it if you decide to.</span>@endif
                    @endif
                </div>
            </div>
            @endif
        </section>

        <section class="pay-card">
            <div class="detail-section">
                <strong>Booking</strong>
                <span>The reservation this payment is for.</span>
            </div>
            @if($booking)
            <div class="manual-row">
                <label>Reference</label>
                <div class="detail-value">
                    <a href="{{ route('bookings.index', ['search' => $booking->reference_no]) }}" class="pay-link">{{ $booking->reference_no }}</a>
                    <span class="res-status res-status-{{ $booking->listStage() }} ms-1">{{ $booking->listStageLabel() }}</span>
                </div>
            </div>
            <div class="manual-row">
                <label>{{ $booking->isSpecialResort() ? 'Booking' : 'Room' }}</label>
                <div class="detail-value">
                    @if($booking->isSpecialResort())
                        Exclusive full-resort booking
                    @else
                        {{ $booking->accommodationUnit->unit_number ?? '—' }}
                        @if($booking->accommodationUnit?->variant_label)
                        <span class="detail-muted">· {{ $booking->accommodationUnit->variant_label }}</span>
                        @endif
                    @endif
                </div>
            </div>
            <div class="manual-row">
                <label>{{ $booking->isHourly() ? 'Date & time' : 'Stay' }}</label>
                <div class="detail-value">{{ $stay }}</div>
            </div>
            <div class="manual-row">
                <label>Guests</label>
                <div class="detail-value">{{ $booking->guests_count }} {{ (int) $booking->guests_count === 1 ? 'guest' : 'guests' }}</div>
            </div>
            @if($booking->discount_holder_name || $booking->discount_id_number || $booking->discount_proof_path)
            <div class="manual-row manual-row-top">
                <label>Discount ID</label>
                <div class="detail-value">
                    <strong>{{ $booking->discount_label ?: 'Verified Discount' }}</strong>
                    <span class="manual-hint">
                        {{ $booking->discount_holder_name ? 'Holder: '.$booking->discount_holder_name : '' }}{{ ($booking->discount_holder_name && $booking->discount_id_number) ? ' · ' : '' }}{{ $booking->discount_id_number ? 'ID #: '.$booking->discount_id_number : '' }}
                    </span>
                    @if($booking->discountProofUrl())
                        <a href="{{ $booking->discountProofUrl() }}" target="_blank" rel="noopener" class="pay-proof" style="margin-top:4px;display:inline-flex;align-items:center;gap:5px;">
                            <i class="bi bi-person-vcard"></i> View ID proof
                        </a>
                    @endif
                </div>
            </div>
            @endif
            <div class="manual-total">
                <span>Booking total</span>
                <strong>₱{{ number_format((float) $booking->total_amount, 2) }}</strong>
            </div>
            @else
            <div class="manual-row"><div class="detail-value detail-muted">This payment is not linked to a booking.</div></div>
            @endif
        </section>

        @if($isGateway)
        <section class="pay-card">
            <div class="detail-section">
                <strong>Xendit</strong>
                <span>The guest pays on Xendit's page. Xendit's record decides whether this payment is confirmed.</span>
            </div>
            @if($xendit)
            <div class="manual-row">
                <label>Status</label>
                <div class="detail-value">
                    <strong class="{{ ($xendit['status'] ?? '') === 'COMPLETED' ? 'detail-ok' : '' }}">{{ $xenditStatusLabels[$xendit['status'] ?? ''] ?? ($xendit['status'] ?? 'Unknown') }}</strong>
                    @if(($xendit['mode'] ?? null) === 'test')
                    <span class="manual-hint">Test mode — no real money moved</span>
                    @endif
                    @if(! empty($xendit['mismatch_notice']))
                    <span class="manual-hint">The amount Xendit received does not match what is due. Check it in Xendit.</span>
                    @endif
                </div>
            </div>
            @if(! empty($xendit['channel']))
            <div class="manual-row">
                <label>Paid with</label>
                <div class="detail-value">@if(! empty($meta['practice_gcash']['number']))GCash via QR Ph <span class="detail-muted">· practice wallet {{ \App\Support\PracticeGcash::masked($meta['practice_gcash']['number']) }}</span>@else{{ str_replace('_', ' ', $xendit['channel']) }}@endif</div>
            </div>
            @endif
            @if(! empty($xendit['paid_at']))
            <div class="manual-row">
                <label>Paid at</label>
                <div class="detail-value">{{ $xenditTime($xendit['paid_at']) }}@if(isset($xendit['paid_amount'])) <span class="detail-muted">· ₱{{ number_format((float) $xendit['paid_amount'], 2) }}</span>@endif</div>
            </div>
            @elseif(! empty($xendit['expires_at']) && ($xendit['status'] ?? '') === 'ACTIVE')
            <div class="manual-row">
                <label>Link expires</label>
                <div class="detail-value">{{ $xenditTime($xendit['expires_at']) }}</div>
            </div>
            @endif
            @if(! empty($meta['guest_proof']))
            <div class="manual-row">
                <label>Guest receipt</label>
                <div class="detail-value">
                    Ref. <strong class="pay-receipt-no">{{ $meta['guest_proof']['reference'] }}</strong>
                    <span class="detail-muted">· ₱{{ number_format((float) ($meta['guest_proof']['amount_sent'] ?? 0), 2) }} sent</span>
                    @if($proof)<a href="{{ $proof }}" target="_blank" rel="noopener" class="pay-proof"><i class="bi bi-image"></i> View receipt</a>@endif
                </div>
            </div>
            @elseif($payment->status === 'pending' && ($meta['proof_status'] ?? '') === 'awaiting')
            <div class="manual-row">
                <label>Guest receipt</label>
                <div class="detail-value"><span class="manual-hint m-0">Xendit received the money. Waiting for the guest to enter the reference number and upload the receipt.</span></div>
            </div>
            @endif
            <div class="manual-row">
                <label>Xendit reference</label>
                <div class="detail-value"><span class="pay-receipt-no">{{ $xendit['payment_id'] ?? $xendit['session_id'] ?? $xendit['payment_request_id'] ?? '—' }}</span></div>
            </div>
            @if(! empty($xendit['synced_at']))
            <div class="manual-row">
                <label>Last checked</label>
                <div class="detail-value detail-muted">{{ $xenditTime($xendit['synced_at']) }}</div>
            </div>
            @endif
            <form method="POST" action="{{ route('payments.xendit-sync', $payment) }}" class="pay-actions">
                @csrf
                <button type="submit" class="btn-secondary-clean w-100 justify-content-center">
                    <i class="bi bi-arrow-repeat"></i>
                    <span>Check with Xendit</span>
                </button>
            </form>
            @else
            <p class="detail-muted mb-0">The guest has not opened the payment page yet. A "Pay now" button waits on their My Bookings page.</p>
            @endif
        </section>
        @else
        <section class="pay-card">
            <div class="detail-section">
                <strong>Receipt</strong>
                <span>The screenshot the guest uploaded.</span>
            </div>
            <div class="pay-proof-wrap">
                @if($proof)
                    <a href="{{ $proof }}" target="_blank" rel="noopener" class="pay-proof-frame">
                        <img src="{{ $proof }}" alt="Payment receipt for {{ $booking->reference_no ?? 'this booking' }}">
                    </a>
                    <a href="{{ $proof }}" target="_blank" rel="noopener" class="pay-proof"><i class="bi bi-box-arrow-up-right"></i> Open full size</a>
                @else
                    <p class="detail-muted mb-0">
                        No receipt was uploaded.
                        @if(\App\Models\PaymentMethod::needsProof($payment->gateway) && $receiptNo)
                            Check the receipt number above before approving.
                        @endif
                    </p>
                @endif
            </div>
        </section>
        @endif
    </div>

    <aside class="pay-detail-side">
        <section class="pay-card">
            <div class="detail-section">
                <strong>{{ $payment->status === 'pending' ? 'Review this payment' : 'Verification' }}</strong>
                <span>
                    @switch($payment->status)
                        @case('pending') {{ $isGateway ? 'Xendit confirms this automatically once the guest pays. Approve by hand only if Xendit\'s dashboard shows the money arrived.' : 'Match the amount and receipt number with your '.$methodName.' records.' }} @break
                        @case('success') {{ $isUnpaidCash ? 'Booking is confirmed. Cash payment of ₱'.number_format($cashRemaining, 2).' will be collected at the resort.' : ($refundState === 'sent' ? 'This payment was approved, then partly refunded after the booking was cancelled.' : ($refundState === 'due' ? 'This payment was approved, but the booking was cancelled and part of it is owed back.' : 'This payment was approved.')) }} @break
                        @case('failed') This payment was declined or not completed. @break
                        @case('refunded') {{ $refundState === 'sent' ? 'The money was returned to the guest.' : 'A full refund is owed to the guest.' }} @break
                        @default Status: {{ ucfirst($payment->status) }}.
                    @endswitch
                </span>
            </div>
            @if($payment->status === 'pending' && ! $isCash)
            <div class="pay-actions">
                @if($canVerify)
                <form method="POST" action="{{ route('payments.approve', $payment) }}"
                      onsubmit="return confirm('Approve ₱{{ number_format($payment->amount, 2) }} and mark {{ $booking->reference_no ?? 'the booking' }} as paid?')">
                    @csrf
                    <button type="submit" class="btn-ocean w-100 justify-content-center">
                        <i class="bi bi-check2-circle"></i>
                        <span>Approve payment</span>
                    </button>
                </form>
                @if(\App\Models\PaymentMethod::needsProof($payment->gateway) && $booking?->status === \App\Models\Booking::STATUS_PENDING)
                <form method="POST" action="{{ route('payments.reject', $payment) }}" class="pay-resend"
                      onsubmit="return confirm('Send this back? The booking stays pending and the guest is asked for the correct reference number and receipt.')">
                    @csrf
                    <input type="hidden" name="ask_again" value="1">
                    <label for="rejectReason" class="manual-hint m-0">Why it did not match (the guest sees this)</label>
                    <select name="reason" id="rejectReason" class="form-select form-select-sm">
                        <option value="The reference number does not match any payment we received">Reference number not found</option>
                        <option value="The amount received does not match the amount due">Wrong amount</option>
                        <option value="The receipt is unclear or does not show the reference number">Receipt unclear</option>
                        <option value="The payment was sent to a different account">Sent to another account</option>
                    </select>
                    <button type="submit" class="btn-secondary-clean w-100 justify-content-center">
                        <i class="bi bi-arrow-counterclockwise"></i>
                        <span>Ask guest to send again</span>
                    </button>
                </form>
                @endif
                <form method="POST" action="{{ route('payments.reject', $payment) }}"
                      onsubmit="return confirm('Decline this payment? A pending booking is cancelled and its room or cottage is freed.')">
                    @csrf
                    <button type="submit" class="btn-secondary-clean detail-danger w-100 justify-content-center">
                        <i class="bi bi-x-circle"></i>
                        <span>Decline and cancel booking</span>
                    </button>
                </form>
                <span class="manual-hint m-0">Approving confirms the booking and notifies the guest.</span>
                @else
                <p class="detail-muted mb-0">You can view this payment. Someone with payment verification access has to approve it.</p>
                @endif
            </div>
            @elseif($payment->status === 'pending' && $isCash && ! $canVerify)
            <p class="detail-muted mb-0">You can view this payment. Someone with payment verification access has to record the cash collection.</p>
            @elseif($payment->status === 'success' && ! $isUnpaidCash && $refundState !== 'due')
            <div class="pay-verify-state is-good">
                <i class="bi bi-check-circle-fill"></i>
                <span>{{ $refundState === 'sent' ? 'Approved · Partial refund recorded' : 'Verified and approved' }}</span>
            </div>
            @elseif($payment->status === 'success' && $refundState === 'due')
            <div class="pay-verify-state is-warn">
                <i class="bi bi-exclamation-circle-fill"></i>
                <span>Approved · Refund owed to guest</span>
            </div>
            @elseif($payment->status === 'failed')
            <div class="pay-verify-state is-bad">
                <i class="bi bi-x-circle-fill"></i>
                <span>Declined or incomplete</span>
            </div>
            @elseif($payment->status === 'refunded')
            <div class="pay-verify-state {{ $refundState === 'sent' ? 'is-good' : 'is-warn' }}">
                <i class="bi {{ $refundState === 'sent' ? 'bi-arrow-counterclockwise' : 'bi-exclamation-circle-fill' }}"></i>
                <span>{{ $refundState === 'sent' ? 'Refund completed' : 'Full refund owed' }}</span>
            </div>
            @endif
        </section>

        @if($canCollectCash)
        <section class="pay-card" id="cash-collect">
            <div class="detail-section">
                <strong>Record cash payment</strong>
                <span>Confirm the cash was physically received at the resort before saving. Unpaid Cash on Arrival bookings are not refundable.</span>
            </div>
            <form method="POST" action="{{ route('payments.collect-cash', $payment) }}" class="pay-actions"
                  onsubmit="return this.cash_received_confirm.checked && confirm('Record ₱' + Number(this.cash_amount.value || 0).toLocaleString('en-PH', { minimumFractionDigits: 2 }) + ' cash received?')">
                @csrf
                @if($errors->has('cash_amount') || $errors->has('cash_received_confirm'))
                <div class="unit-modal-error m-0">{{ $errors->first('cash_amount') ?: $errors->first('cash_received_confirm') }}</div>
                @endif
                <div class="pay-cash-summary">
                    <div class="pay-cash-summary-head">
                        <span>Booking</span>
                        <strong>{{ $booking->reference_no ?? ('#'.$payment->booking_id) }} · {{ $guestName }}</strong>
                    </div>
                    <div class="pay-cash-metrics">
                        <div>
                            <span>Total</span>
                            <strong>₱{{ number_format($stayTotal, 2) }}</strong>
                        </div>
                        <div>
                            <span>Paid</span>
                            <strong class="{{ $paidAmount > 0 ? 'is-good' : '' }}">₱{{ number_format($paidAmount, 2) }}</strong>
                        </div>
                        <div>
                            <span>Remaining</span>
                            <strong class="is-warn">₱{{ number_format($cashRemaining, 2) }}</strong>
                        </div>
                    </div>
                </div>
                <div class="pay-field">
                    <div class="pay-field-head">
                        <label for="cashAmount">Amount received</label>
                        <span class="pay-field-meta">Max ₱{{ number_format($cashRemaining, 2) }}</span>
                    </div>
                    <span class="unit-affix pay-amount-input">
                        <span>₱</span>
                        <input type="number" id="cashAmount" name="cash_amount" class="form-control-clean" step="0.01" min="0.01" max="{{ $cashRemaining }}"
                               value="{{ old('cash_amount', number_format($cashRemaining, 2, '.', '')) }}" required>
                    </span>
                </div>
                <label class="pay-field">
                    <span>Payment date</span>
                    <input type="text" class="form-control-clean" value="{{ now()->timezone(config('app.timezone'))->format('m/d/Y · g:i A') }}" readonly>
                </label>
                <label class="pay-field">
                    <span>Receipt / reference <small>(optional)</small></span>
                    <input type="text" name="cash_reference" class="form-control-clean" maxlength="100" value="{{ old('cash_reference') }}" placeholder="Official receipt number">
                </label>
                <label class="pay-field">
                    <span>Received by</span>
                    <input type="text" class="form-control-clean" value="{{ auth()->user()->name }}" readonly>
                </label>
                <label class="pay-field">
                    <span>Remarks <small>(optional)</small></span>
                    <textarea name="cash_remarks" rows="2" class="form-control-clean" maxlength="500" placeholder="Payment remarks">{{ old('cash_remarks') }}</textarea>
                </label>
                <label class="pay-confirm-check">
                    <input type="checkbox" name="cash_received_confirm" value="1" {{ old('cash_received_confirm') ? 'checked' : '' }} required>
                    <span>I confirm the cash was physically received.</span>
                </label>
                <button type="submit" class="btn-ocean w-100 justify-content-center">
                    <i class="bi bi-cash-coin"></i>
                    <span>Record cash payment</span>
                </button>
            </form>
            @if($cashParts)
            <div class="detail-section mt-3">
                <strong>Cash collections</strong>
                @foreach(array_reverse($cashParts) as $row)
                <span class="manual-hint">₱{{ number_format((float) ($row['amount'] ?? 0), 2) }}
                    · {{ isset($row['at']) ? \Carbon\Carbon::parse($row['at'])->timezone(config('app.timezone'))->format('m/d/Y · g:i A') : '' }}
                    {{ !empty($row['by']) ? ' · '.$row['by'] : '' }}
                    {{ !empty($row['reference']) ? ' · ref '.$row['reference'] : '' }}
                </span>
                @endforeach
            </div>
            @endif
        </section>
        @endif

        @if($canCollect)
        <section class="pay-card" id="balance">
            <div class="detail-section">
                <strong>Record balance payment</strong>
                <span>The guest still owes ₱{{ number_format($balanceDue, 2) }} of the ₱{{ number_format((float) $booking->total_amount, 2) }} stay. Record it here when they pay, usually at check-in.</span>
            </div>
            <form method="POST" action="{{ route('payments.collect-balance', $payment) }}" class="pay-actions"
                  onsubmit="return confirm('Record ₱' + Number(this.balance_amount.value || 0).toLocaleString('en-PH', { minimumFractionDigits: 2 }) + ' paid by the guest?')">
                @csrf
                @if($errors->has('balance_amount') || $errors->has('balance_method'))
                <div class="unit-modal-error m-0">{{ $errors->first('balance_amount') ?: $errors->first('balance_method') }}</div>
                @endif
                <div class="pay-field">
                    <div class="pay-field-head">
                        <label for="balanceAmount">Amount received</label>
                        <span class="pay-field-meta">Max ₱{{ number_format($balanceDue, 2) }}</span>
                    </div>
                    <span class="unit-affix pay-amount-input">
                        <span>₱</span>
                        <input type="number" id="balanceAmount" name="balance_amount" class="form-control-clean" step="0.01" min="0.01" max="{{ $balanceDue }}"
                               value="{{ old('balance_amount', number_format($balanceDue, 2, '.', '')) }}" required>
                    </span>
                </div>
                <div class="pay-field">
                    <label for="balanceMethod">Paid with</label>
                    <select id="balanceMethod" name="balance_method" class="form-control-clean" required>
                        @foreach(\App\Models\PaymentMethod::labels() as $code => $label)
                        <option value="{{ $code }}" {{ old('balance_method', \App\Models\PaymentMethod::isCash($code) ? $code : null) === $code ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <label class="pay-field">
                    <span>Reference <small>(optional)</small></span>
                    <input type="text" name="balance_reference" class="form-control-clean" maxlength="100" value="{{ old('balance_reference') }}" placeholder="GCash reference number">
                </label>
                <button type="submit" class="btn-ocean w-100 justify-content-center">
                    <i class="bi bi-cash-coin"></i>
                    <span>Record payment</span>
                </button>
            </form>
        </section>
        @endif

        @if($paidAmount <= 0 && $isCash && in_array($booking?->status, [\App\Models\Booking::STATUS_CANCELLED], true))
        <section class="pay-card">
            <div class="detail-section">
                <strong>Refund unavailable</strong>
                <span>{{ \App\Services\RefundEligibilityService::MSG_NO_COLLECTION }}</span>
            </div>
        </section>
        @endif

        @if(in_array($refundState, ['due', 'available'], true) && $canRefund && $refundableBalance > 0)
        <section class="pay-card" id="refund">
            <div class="detail-section">
                <strong>Refund the guest</strong>
                <span>
                    @if($payment->status === 'failed')
                        Use this only if the guest's money actually reached the resort.
                    @else
                        The booking was cancelled after the guest paid.
                    @endif
                    Refundable balance: ₱{{ number_format($refundableBalance, 2) }} (collected ₱{{ number_format($paidAmount, 2) }}).
                    @if($isGateway)
                        Pay it from the resort funds below, or refund it from your Xendit dashboard or in cash first, then record it here.
                    @else
                        Send the money first through {{ $methodName }} or cash, then record it here.
                    @endif
                </span>
            </div>
            <form method="POST" action="{{ route('payments.refund', $payment) }}" class="pay-actions"
                  onsubmit="return confirm('Record a refund of ₱' + Number(this.refund_amount.value || 0).toLocaleString('en-PH', { minimumFractionDigits: 2 }) + ' to the guest? This cannot be undone.')">
                @csrf
                @if($errors->has('refund_amount'))
                <div class="unit-modal-error m-0">{{ $errors->first('refund_amount') }}</div>
                @endif
                <div class="pay-field">
                    <div class="pay-field-head">
                        <label for="refundAmount">Amount</label>
                        <span class="pay-field-meta">Max ₱{{ number_format($refundableBalance, 2) }}</span>
                    </div>
                    <span class="unit-affix pay-amount-input">
                        <span>₱</span>
                        <input type="number" id="refundAmount" name="refund_amount" class="form-control-clean" step="0.01" min="0.01" max="{{ $refundableBalance }}"
                               value="{{ old('refund_amount', number_format($payment->suggestedRefund() ?: $refundableBalance, 2, '.', '')) }}" required>
                    </span>
                </div>
                <label class="pay-field">
                    <span>Refund reference <small>(optional)</small></span>
                    <input type="text" name="refund_reference" class="form-control-clean" maxlength="100" value="{{ old('refund_reference') }}" placeholder="Refund reference number">
                </label>
                <label class="pay-field">
                    <span>Note <small>(optional)</small></span>
                    <textarea name="refund_note" rows="2" class="form-control-clean" maxlength="500" placeholder="Refund note">{{ old('refund_note') }}</textarea>
                </label>
                <button type="submit" class="btn-ocean w-100 justify-content-center">
                    <i class="bi bi-arrow-counterclockwise"></i>
                    <span>Record refund</span>
                </button>
                <span class="manual-hint m-0">The guest gets a notification with the amount and reference.</span>
            </form>
        </section>
        @endif

        <section class="pay-card">
            <div class="detail-section">
                <strong>Guest</strong>
                <span>{{ $booking?->user ? 'Registered account' : 'Walk-in guest' }}</span>
            </div>
            <div class="pay-guest">
                <div class="pay-avatar">{{ $initials ?: 'G' }}</div>
                <div class="min-w-0">
                    <div class="pay-guest-name">{{ $guestName }}</div>
                    @if($guestEmail)<div class="res-note text-truncate">{{ $guestEmail }}</div>@endif
                </div>
            </div>
            <div class="manual-row">
                <label>Phone</label>
                <div class="detail-value">
                    @if($guestPhone)
                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $guestPhone) }}" class="pay-link">{{ $guestPhone }}</a>
                    @else
                        <span class="detail-muted">Not recorded</span>
                    @endif
                </div>
            </div>
        </section>
    </aside>
</div>

@endsection
