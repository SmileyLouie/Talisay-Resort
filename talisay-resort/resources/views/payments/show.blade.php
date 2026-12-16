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
    $groupSiblings = $booking ? $booking->groupSiblings() : collect();
    $isMultiGroup = $groupSiblings->count() > 1;
    $displayRef = $booking ? $booking->displayReference() : 'booking';
    $groupUnitsLabel = $booking ? $booking->groupUnitsLabel() : '—';
    $groupVariantsLabel = $booking ? $booking->groupVariantsLabel() : '—';
    $groupGuestsCount = $booking ? $booking->groupGuestsCount() : 0;
    $paidAmount = $payment->groupAmountCollected();
    $refundableBalance = $payment->groupRefundableBalance();
    $refundEligibility = app(\App\Services\RefundEligibilityService::class)->evaluate($payment, null, auth()->user());
    $displayStatus = app(\App\Services\RefundEligibilityService::class)->displayStatus($payment);
    $refundState = $payment->refundState();
    $refundSent = $payment->refundSent();
    $canRefund = $refundEligibility['eligible'] && (auth()->user()->isAdmin() || auth()->user()->hasPermission('payments', 'refund'));
    $balanceParts = $payment->balancePayments();
    $cashParts = $payment->cashCollections();
    $balanceCollected = round(collect($balanceParts)->sum('amount'), 2);
    $balanceDue = $booking ? $booking->groupBalanceDue() : 0;
    $isCash = $payment->isCashStyle();
    $stayTotal = $booking ? $booking->groupTotalAmount() : round((float) (($meta['stay_total'] ?? null) ?: $payment->amount), 2);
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
    $downPctMeta = (int) ($meta['down_payment_percent'] ?? (\App\Support\BookingRules::downPaymentPercent() ?: 50));
    $finSummary = isset($financials) && is_array($financials)
        ? ['financials' => $financials, 'reservation_status' => $reservation_status ?? null, 'payment_status' => $payment_status ?? null]
        : ($booking && method_exists($booking, 'financialSummary') ? $booking->financialSummary(true) : null);
    $authFin = is_array($finSummary['financials'] ?? null) ? $finSummary['financials'] : null;
    $paidAmount = $authFin && isset($authFin['verified_payments_centavos']) ? ($authFin['verified_payments_centavos'] / 100) : $payment->groupAmountCollected();
    $completedRefundsAmt = $authFin && isset($authFin['completed_refunds_centavos']) ? ($authFin['completed_refunds_centavos'] / 100) : $payment->groupAmountRefunded();
    $netPaymentsAmt = $authFin && isset($authFin['net_payments_centavos']) ? ($authFin['net_payments_centavos'] / 100) : max(0.0, round($paidAmount - $completedRefundsAmt, 2));
    $stayTotal = $authFin && isset($authFin['booking_total_centavos']) ? ($authFin['booking_total_centavos'] / 100) : ($booking ? $booking->groupTotalAmount() : round((float) (($meta['stay_total'] ?? null) ?: $payment->amount), 2));
    $overpaymentAmt = $authFin && isset($authFin['overpayment_centavos']) ? ($authFin['overpayment_centavos'] / 100) : max(0.0, round($netPaymentsAmt - $stayTotal, 2));
    $authRemainingBal = $authFin && isset($authFin['remaining_balance_centavos']) ? ($authFin['remaining_balance_centavos'] / 100) : max(0.0, round($stayTotal - $netPaymentsAmt, 2));
    $coveragePill = match ($finSummary['payment_status'] ?? null) {
        'overpaid' => 'Overpaid',
        'fully_paid' => 'Fully Paid',
        'partially_paid' => 'Partially Paid',
        'pending_verification' => 'Pending Verification',
        'unpaid' => 'Unpaid',
        default => ($overpaymentAmt > 0.009
            ? 'Overpaid'
            : ($stayTotal > 0 && $netPaymentsAmt >= $stayTotal - 0.01
                ? 'Fully Paid'
                : (($plan === 'down' || ($netPaymentsAmt > 0.01 && $effectiveRemaining > 0.01))
                    ? 'Partially Paid'
                    : 'Unpaid'))),
    };
    $effectiveRemaining = $authFin ? $authRemainingBal : $effectiveRemaining;
    if ($isCash || ($meta['pay_timing'] ?? '') === 'pay_later' || ($meta['payment_timing'] ?? '') === 'pay_later') {
        $timingPill = 'Pay Later';
    } elseif ($plan === 'down' && $effectiveRemaining > 0.01) {
        $timingPill = 'Pay Later (Balance)';
    } elseif ($payment->status === 'pending' && ! $payment->proof_path && ! $payment->guestReference()) {
        $timingPill = 'Pay Later';
    } else {
        $timingPill = 'Pay Now';
    }
@endphp

<a href="{{ route('payments.index') }}" class="pay-back"><i class="bi bi-arrow-left"></i> Payments</a>

<div class="res-head pay-detail-head">
    <div>
        <h1 class="detail-title">
            Payment for {{ $displayRef }}
            @if($isMultiGroup)
            <span class="res-status" style="background:#e0f2fe;color:#0369a1;">{{ $groupSiblings->count() }} Units</span>
            @endif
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
        'financials' => $authFin,
        'amountPaid' => $paidAmount,
        'amountDue' => (float) $payment->chargeAmount(),
        'remainingBalance' => $effectiveRemaining,
        'title' => __('Booking financial breakdown'),
    ])
@endif

<div class="pay-detail">
    <div class="pay-detail-main">
        <section class="pay-card">
            @php
                $downPct = (int) ($meta['down_payment_percent'] ?? 50);
                $downDueAmt = round((float) $payment->chargeAmount(), 2);
                $isDownPlan = $plan === 'down' && $downDueAmt > 0 && $downDueAmt < $stayTotal;
                $checkInBalance = ($isDownPlan && $paidAmount <= 0)
                    ? max(0.0, round($stayTotal - $downDueAmt, 2))
                    : $effectiveRemaining;
            @endphp
            <div class="pay-amount-box">
                <div class="pay-amount-head">
                    <span>{{ __('Amount collected') }}</span>
                    <div class="pay-pill-row">
                        <span class="pay-pill {{ $effectiveRemaining <= 0 && $paidAmount > 0 ? 'is-good' : ($paidAmount > 0 ? 'is-info' : 'is-warn') }}">{{ $coveragePill }}</span>
                        <span class="pay-pill">{{ $timingPill }}</span>
                    </div>
                </div>
                <strong>₱{{ number_format($paidAmount, 2) }}</strong>
                @if($paidAmount <= 0 && $isDownPlan)
                    <em>{{ $isCash ? 'Cash on arrival' : 'Pending verification' }} · {{ $downPct }}% down payment ₱{{ number_format($downDueAmt, 2) }} · Remaining balance ₱{{ number_format($checkInBalance, 2) }} · Booking total ₱{{ number_format($stayTotal, 2) }}.</em>
                @elseif($isCash && $paidAmount <= 0)
                    <em>Cash on arrival · payment will be collected at the resort. Booking total ₱{{ number_format($stayTotal, 2) }}.</em>
                @elseif($overpaymentAmt > 0)
                    <em>Overpayment of ₱{{ number_format($overpaymentAmt, 2) }} · ₱{{ number_format($paidAmount, 2) }} verified vs ₱{{ number_format($stayTotal, 2) }} booking total.</em>
                @elseif($paidAmount > 0 && $effectiveRemaining > 0)
                    <em>₱{{ number_format($paidAmount, 2) }} verified of ₱{{ number_format($stayTotal, 2) }} · Remaining balance ₱{{ number_format($effectiveRemaining, 2) }}.</em>
                @elseif($paidAmount > 0 && $effectiveRemaining <= 0)
                    <em>Fully paid · ₱{{ number_format($paidAmount, 2) }} verified of ₱{{ number_format($stayTotal, 2) }}.</em>
                @elseif($balanceParts)
                    <em>
                        Includes ₱{{ number_format($balanceCollected, 2) }} balance collected
                        {{ \Carbon\Carbon::parse(end($balanceParts)['at'])->timezone(config('app.timezone'))->format('m/d/Y') }}.
                        {{ $balanceDue > 0 ? '₱'.number_format($balanceDue, 2).' is still owed.' : 'The stay is fully paid.' }}
                    </em>
                @elseif($plan === 'full')
                    <em>Full payment{{ ($meta['gcash_method'] ?? null) === 'qr' ? ' · guest paid through the GCash QR' : '' }}</em>
                @elseif(($meta['gcash_method'] ?? null) === 'qr')
                    <em>Guest paid through the GCash QR</em>
                @endif
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:8px;margin-top:12px;padding-top:10px;border-top:1px solid #e2e8f0;">
                    <div>
                        <span style="display:block;font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#64748b;">Booking Total</span>
                        <span style="font-size:13.5px;font-weight:700;color:#0f172a;">₱{{ number_format($stayTotal, 2) }}</span>
                    </div>
                    <div>
                        <span style="display:block;font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#64748b;">{{ $isDownPlan ? 'Down Payment ('.$downPct.'%)' : 'Verified Payments' }}</span>
                        <span style="font-size:13.5px;font-weight:700;color:#0369a1;">₱{{ number_format($isDownPlan ? $downDueAmt : $paidAmount, 2) }}</span>
                    </div>
                    @if($completedRefundsAmt > 0)
                    <div>
                        <span style="display:block;font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#64748b;">Completed Refunds</span>
                        <span style="font-size:13.5px;font-weight:700;color:#be123c;">−₱{{ number_format($completedRefundsAmt, 2) }}</span>
                    </div>
                    @endif
                    <div>
                        <span style="display:block;font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#64748b;">Remaining Balance</span>
                        <span style="font-size:13.5px;font-weight:700;color:{{ $checkInBalance > 0 ? '#c2410c' : '#15803d' }};">₱{{ number_format($checkInBalance, 2) }}</span>
                    </div>
                    @if($overpaymentAmt > 0)
                    <div>
                        <span style="display:block;font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#7e22ce;">Overpayment</span>
                        <span style="font-size:13.5px;font-weight:700;color:#7e22ce;">₱{{ number_format($overpaymentAmt, 2) }}</span>
                    </div>
                    @endif
                </div>
            </div>

            @php
                $payChangeQuote = ! empty($meta['booking_change_quote_id'])
                    ? \App\Models\BookingChangeQuote::find((int) $meta['booking_change_quote_id'])
                    : null;
                $payChangeProp = is_array($payChangeQuote?->result['proposed_summary'] ?? null)
                    ? $payChangeQuote->result['proposed_summary']
                    : null;
                $payChangeStatus = $payChangeQuote?->result['status'] ?? null;
            @endphp
            @if($payChangeQuote)
                <div style="margin:12px 0;padding:12px 14px;border-radius:12px;border:1px solid {{ $payChangeStatus === 'review_required' ? '#fcd34d' : '#bfdbfe' }};background:{{ $payChangeStatus === 'review_required' ? '#fffbeb' : '#eff6ff' }};font-size:12.5px;color:#0f172a;">
                    <div style="font-weight:700;margin-bottom:4px;">
                        @if($payChangeStatus === 'committed')
                            Modification Deposit Applied (Quote #{{ $payChangeQuote->id }})
                        @elseif($payChangeStatus === 'review_required')
                            Deposit Verified — Modification Requires Reconfirmation (Quote #{{ $payChangeQuote->id }})
                        @elseif($payChangeStatus === 'payment_declined')
                            Modification Deposit Declined (Quote #{{ $payChangeQuote->id }})
                        @else
                            Pending Modification Deposit (Quote #{{ $payChangeQuote->id }} — Original Reservation Active Until Verified)
                        @endif
                    </div>
                    @if($payChangeProp)
                        <div style="display:flex;flex-wrap:wrap;gap:6px 14px;font-size:12px;color:#334155;">
                            <span>Proposed stay: <strong>{{ \Carbon\Carbon::parse($payChangeProp['check_in'])->format('m/d/Y') }} – {{ \Carbon\Carbon::parse($payChangeProp['check_out'])->format('m/d/Y') }}</strong></span>
                            @if(!empty($payChangeProp['units']))
                                <span>Units: <strong>{{ implode(', ', $payChangeProp['units']) }}</strong></span>
                            @endif
                            @if(($payChangeProp['tax_exemption_centavos'] ?? 0) > 0)
                                <span style="color:#047857;">VAT Exemption: <strong>−₱{{ number_format($payChangeProp['tax_exemption_centavos'] / 100, 2) }}</strong></span>
                            @endif
                            @if(($payChangeProp['statutory_discount_centavos'] ?? 0) > 0)
                                <span style="color:#047857;">Statutory Discount: <strong>−₱{{ number_format($payChangeProp['statutory_discount_centavos'] / 100, 2) }}</strong></span>
                            @endif
                            <span>Updated Total: <strong>₱{{ number_format(($payChangeProp['booking_total_centavos'] ?? 0) / 100, 2) }}</strong></span>
                        </div>
                    @endif
                    @if(!empty($payChangeQuote->result['message']) && $payChangeStatus === 'review_required')
                        <div style="margin-top:6px;font-size:12px;color:#92400e;font-weight:600;">{{ $payChangeQuote->result['message'] }}</div>
                    @endif
                </div>
            @endif

            @php
                $payFinSummary = $booking && method_exists($booking, 'financialSummary') ? ($booking->financialSummary(true)['financials'] ?? null) : null;
                $payFinAdj = is_array($payFinSummary['financial_adjustments'] ?? null) ? $payFinSummary['financial_adjustments'] : [];
                $payOrigCents = isset($payFinSummary['original_booking_total_centavos']) ? (int) $payFinSummary['original_booking_total_centavos'] : null;
                $payTxList = is_array($payFinSummary['payment_transactions'] ?? null) ? $payFinSummary['payment_transactions'] : [];
            @endphp
            @if(!empty($payFinAdj) || count($payTxList) > 1)
                <div style="margin:12px 0;padding:12px 14px;border-radius:12px;border:1px solid #e2e8f0;background:#f8fafc;font-size:12px;color:#334155;">
                    @if($payOrigCents !== null && (!empty($payFinAdj) || $payOrigCents !== (int) ($payFinSummary['booking_total_centavos'] ?? 0)))
                        <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:8px;padding-bottom:6px;border-bottom:1px solid #e2e8f0;">
                            <span>Original Booking Total: <strong>₱{{ number_format($payOrigCents / 100, 2) }}</strong></span>
                            <span>Updated Total: <strong>₱{{ number_format(((int) ($payFinSummary['booking_total_centavos'] ?? 0)) / 100, 2) }}</strong></span>
                        </div>
                    @endif
                    @if(!empty($payFinAdj))
                        <div style="font-size:10.5px;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:#475569;margin-bottom:5px;">Itemized Financial Adjustments ({{ count($payFinAdj) }})</div>
                        <div style="display:flex;flex-direction:column;gap:5px;margin-bottom:{{ count($payTxList) > 1 ? '8px' : '0' }};">
                            @foreach($payFinAdj as $adj)
                                @php $adjD = (int) ($adj['delta_centavos'] ?? 0); @endphp
                                <div style="display:flex;justify-content:space-between;gap:8px;background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:6px 8px;">
                                    <div>
                                        <strong>{{ $adj['label'] ?? 'Adjustment' }}</strong>
                                        <div style="font-size:11px;color:#64748b;">
                                            ₱{{ number_format(((int) ($adj['previous']['booking_total_centavos'] ?? 0)) / 100, 2) }} → ₱{{ number_format(((int) ($adj['updated']['booking_total_centavos'] ?? 0)) / 100, 2) }}
                                            @if(!empty($adj['reason'])) · {{ $adj['reason'] }}@endif
                                        </div>
                                    </div>
                                    <strong style="color:{{ $adjD < 0 ? '#047857' : ($adjD > 0 ? '#b45309' : '#475569') }};white-space:nowrap;">{{ $adjD >= 0 ? '+' : '−' }}₱{{ number_format(abs($adjD) / 100, 2) }}</strong>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    @if(count($payTxList) > 1)
                        <div style="font-size:10.5px;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:#475569;margin-bottom:4px;">Individual Payment Transactions ({{ count($payTxList) }})</div>
                        @foreach($payTxList as $ptx)
                            <div style="display:flex;justify-content:space-between;gap:8px;padding:3px 0;border-bottom:1px dashed #e2e8f0;">
                                <span>{{ ($ptx['kind'] ?? '') === 'modification_deposit' ? 'Modification Deposit' : 'Reservation Payment' }} ({{ strtoupper((string) ($ptx['gateway'] ?? '')) }}@if(!empty($ptx['reference'])) · {{ $ptx['reference'] }}@endif)</span>
                                <strong>₱{{ number_format(((int) (($ptx['collected_centavos'] ?? 0) > 0 ? $ptx['collected_centavos'] : ($ptx['amount_centavos'] ?? 0))) / 100, 2) }} · {{ ucfirst(str_replace('_', ' ', (string) ($ptx['status'] ?? ''))) }}</strong>
                            </div>
                        @endforeach
                    @endif
                </div>
            @endif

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
                <label>Transaction Reference Number</label>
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
            @if(!empty($meta['cash_tendered']) && is_numeric($meta['cash_tendered']))
            <div class="manual-row">
                <label>Cash tendered</label>
                <div class="detail-value">
                    <strong>₱{{ number_format((float) $meta['cash_tendered'], 2) }}</strong>
                    @if(isset($meta['cash_change']) && is_numeric($meta['cash_change']))
                        <span class="detail-muted ms-1">· Change given: ₱{{ number_format((float) $meta['cash_change'], 2) }}</span>
                    @endif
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
                        @php $grpRefundedAmt = $payment->groupAmountRefunded() ?: (float) ($refundSent['amount'] ?? 0); $keptDisplay = max(0.0, round($paidAmount - $grpRefundedAmt, 2)); @endphp
                        <strong class="detail-ok">₱{{ number_format($grpRefundedAmt, 2) }} refunded</strong>
                        <span class="manual-hint">
                            {{ \Carbon\Carbon::parse($refundSent['at'])->timezone(config('app.timezone'))->format('m/d/Y · g:i A') }}{{ $refundSent['by'] ? ' by '.$refundSent['by'] : '' }}{{ $refundSent['reference'] ? ' · ref '.$refundSent['reference'] : '' }}
                            @if($keptDisplay > 0)
                                · the resort keeps ₱{{ number_format($keptDisplay, 2) }}
                            @endif
                        </span>
                        @if(! empty($refundSent['note']))<span class="manual-hint detail-notes">{{ $refundSent['note'] }}</span>@endif
                    @elseif($refundState === 'due')
                        <strong class="pay-refund-due">₱{{ number_format($payment->groupSuggestedRefund(), 2) }} owed to the guest</strong>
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
                    <a href="{{ route('bookings.index', ['search' => $displayRef]) }}" class="pay-link">{{ $displayRef }}</a>
                    <span class="res-status res-status-{{ $booking->displayStage() }} ms-1">{{ $booking->listStageLabel() }}</span>
                </div>
            </div>
            @php
                $payGuestManifest = \App\Models\BookingGuest::ready()
                    ? $groupSiblings->flatMap(fn ($sb) => $sb->guests()->with(['discount', 'discountClaim'])->get())
                    : collect();
            @endphp
            @if($payGuestManifest->isNotEmpty())
            <div class="manual-row manual-row-top">
                <label>Guest List<br><span class="text-[11px] font-semibold text-sky-600">{{ $payGuestManifest->count() }} registered</span></label>
                <div style="width:100%;max-height:240px;overflow:auto;border:1px solid #e2e8f0;border-radius:10px;background:#fff;">
                    <table style="width:100%;border-collapse:collapse;font-size:12px;">
                        <thead style="background:#f8fafc;position:sticky;top:0;">
                            <tr>
                                <th style="padding:6px 8px;text-align:left;color:#64748b;font-size:10.5px;border-bottom:1px solid #e2e8f0;">#</th>
                                <th style="padding:6px 8px;text-align:left;color:#64748b;font-size:10.5px;border-bottom:1px solid #e2e8f0;">Full Name</th>
                                <th style="padding:6px 8px;text-align:left;color:#64748b;font-size:10.5px;border-bottom:1px solid #e2e8f0;">Age / Category</th>
                                <th style="padding:6px 8px;text-align:left;color:#64748b;font-size:10.5px;border-bottom:1px solid #e2e8f0;">Discount</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($payGuestManifest as $pg)
                            <tr>
                                <td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;font-weight:700;color:#64748b;">#{{ $pg->guest_index }}</td>
                                <td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;font-weight:700;color:#0f172a;">
                                    {{ $pg->fullName() }}
                                    @if($pg->is_primary)
                                        <span style="font-size:10px;padding:1px 6px;border-radius:999px;background:#e0f2fe;color:#0369a1;font-weight:700;">Primary</span>
                                    @endif
                                </td>
                                <td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;color:#334155;">
                                    {{ $pg->age !== null ? $pg->age . ' yrs' : '—' }} · {{ $pg->categoryLabel() }}
                                </td>
                                <td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;">
                                    @if($pg->discountClaim)
                                        <strong style="color:#0f172a;">{{ $pg->discountClaim->discount_name }}</strong>
                                        <span style="font-size:10.5px;color:#64748b;">({{ ucfirst($pg->discountClaim->status) }} · #{{ $pg->discountClaim->id_number }})</span>
                                    @elseif($pg->discount)
                                        {{ $pg->discount->name }}
                                    @else
                                        <span style="color:#94a3b8;">—</span>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @endif
            <div class="manual-row">
                <label>{{ $booking->isSpecialResort() ? 'Booking' : ($isMultiGroup ? 'Rooms / Cottages' : 'Room') }}</label>
                <div class="detail-value">
                    @if($booking->isSpecialResort())
                        Exclusive full-resort booking
                    @else
                        {{ $groupUnitsLabel }}
                        @if($groupVariantsLabel && $groupVariantsLabel !== '—')
                        <span class="detail-muted">· {{ $groupVariantsLabel }}</span>
                        @endif
                        @if($isMultiGroup)
                        <div class="mt-1 space-y-0.5 text-xs text-slate-600">
                            @foreach($groupSiblings as $gs)
                                <div>{{ $gs->accommodationUnit?->unit_number ?? 'Unit' }} ({{ $gs->accommodationUnit?->variant_label ?? '—' }}) · <strong>₱{{ number_format((float) $gs->total_amount, 2) }}</strong></div>
                            @endforeach
                        </div>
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
                <div class="detail-value">{{ $groupGuestsCount }} {{ $groupGuestsCount === 1 ? 'guest' : 'guests' }}</div>
            </div>
            @php
                $groupDiscountBookings = collect([$payment])
                    ->merge($payment->groupPayments())
                    ->map(fn ($p) => $p->booking)
                    ->filter(fn ($b) => $b && ($b->discount_holder_name || $b->discount_id_number || $b->discount_proof_path || $b->discount_id))
                    ->unique('id')
                    ->values();
                if ($groupDiscountBookings->isEmpty() && ($booking->discount_holder_name || $booking->discount_id_number || $booking->discount_proof_path || $booking->discount_id)) {
                    $groupDiscountBookings = collect([$booking]);
                }
                if (\App\Models\BookingDiscountClaim::ready()) {
                    $groupDiscountBookings->each(fn ($b) => $b->loadMissing(['discountClaims', 'guests', 'activities', 'accommodationUnit']));
                }
                $allDiscountClaims = \App\Models\BookingDiscountClaim::ready()
                    ? $groupDiscountBookings->flatMap(fn ($b) => $b->discountClaims->map(fn ($c) => ['booking' => $b, 'claim' => $c]))
                    : collect();
                $canVerifyDiscount = auth()->user()->isAdmin() || auth()->user()->hasPermission('bookings', 'confirm');

                $calcBookingClaimContext = function ($b) {
                    $toCents = fn ($v) => (int) round((float) $v * 100);
                    $extraCents = (int) ($b->activities ?? collect())->sum(fn ($line) => $toCents((float) $line->price * max(1, (int) $line->quantity)));
                    $feesCents = (int) ($b->policy_snapshot['reschedule_fee_centavos'] ?? 0)
                        + (int) ($b->policy_snapshot['modification_fee_centavos'] ?? 0);
                    $exclTaxCents = (($b->tax_pricing_method ?? '') === 'exclusive') ? $toCents($b->tax_amount ?? 0) : 0;
                    $grossCents = $toCents($b->total_amount ?? 0) + $toCents($b->discount_amount ?? 0) - $exclTaxCents - $feesCents;
                    $stayCents = max(0, $grossCents - $extraCents);
                    $actCents = min($extraCents, max(0, $grossCents));
                    $unitType = $b->accommodationUnit?->unit_type;
                    $guests = $b->guests ?? collect();
                    $hasGuests = $guests->isNotEmpty();
                    $linkedClaimIds = $guests->pluck('booking_discount_claim_id')->filter()->map(fn ($v) => (int) $v)->all();
                    $hasPendingCancel = method_exists($b, 'cancellationRequest')
                        ? (($b->cancellationRequest()?->status ?? '') === 'pending_review')
                        : false;
                    $canReview = (! method_exists($b, 'isActive') || $b->isActive()) && ! $hasPendingCancel;

                    $resolveBucket = function ($claim) use ($unitType) {
                        $applies = (string) ($claim->discount_applies_to ?? '');
                        return match ($applies) {
                            'activity' => 'activity',
                            'room', 'cottage' => $unitType === $applies ? 'stay' : null,
                            default => 'all',
                        };
                    };

                    $approvedBuckets = ($b->discountClaims ?? collect())
                        ->filter(fn ($cl) => strtolower((string) ($cl->status ?? '')) === 'approved')
                        ->map(fn ($cl) => $resolveBucket($cl))
                        ->filter()
                        ->values()
                        ->all();

                    return [
                        'guests_count' => max(1, (int) ($b->guests_count ?? 1)),
                        'stay_cents' => $stayCents,
                        'act_cents' => $actCents,
                        'has_guests' => $hasGuests,
                        'linked_claim_ids' => $linkedClaimIds,
                        'can_review' => $canReview,
                        'resolve_bucket' => $resolveBucket,
                        'approved_buckets' => $approvedBuckets,
                    ];
                };

                $bookingClaimContexts = $groupDiscountBookings->mapWithKeys(fn ($b) => [(int) $b->id => $calcBookingClaimContext($b)]);
            @endphp
            @if($allDiscountClaims->isNotEmpty())
            <div class="manual-row manual-row-top">
                <label>Discount Claims ({{ $allDiscountClaims->count() }})</label>
                <div class="detail-value" style="width:100%;display:flex;flex-direction:column;gap:10px;">
                    @foreach($groupDiscountBookings as $grpB)
                        @php
                            $grpCtx = $bookingClaimContexts[(int) $grpB->id] ?? null;
                            $pendingClaimsForB = $grpB->discountClaims->where('status', \App\Models\BookingDiscountClaim::STATUS_PENDING);
                            $pendingForB = $pendingClaimsForB->count();
                            $grpIsShared = ($grpCtx['guests_count'] ?? 1) > 1;
                            $bulkEligible = false;
                            $bulkReason = '';
                            if ($pendingForB > 1 && $canVerifyDiscount && $grpCtx) {
                                if (! $grpCtx['can_review']) {
                                    $bulkReason = 'Discount review is unavailable while this reservation is inactive or has a pending cancellation request.';
                                } elseif ($grpIsShared) {
                                    $bulkReason = 'Shared accommodation (' . $grpCtx['guests_count'] . ' guests): verify each statutory discount claim individually with its eligible charge amount and calculation basis.';
                                } else {
                                    $seenBuckets = [];
                                    $allClaimsSupported = true;
                                    $hasBucketOverlap = false;
                                    foreach ($pendingClaimsForB as $pClaim) {
                                        $pBucket = ($grpCtx['resolve_bucket'])($pClaim);
                                        $pMax = match ($pBucket) {
                                            'stay' => $grpCtx['stay_cents'],
                                            'activity' => $grpCtx['act_cents'],
                                            'all' => $grpCtx['stay_cents'] + $grpCtx['act_cents'],
                                            default => 0,
                                        };
                                        $pAssigned = ! $grpCtx['has_guests'] || in_array((int) $pClaim->id, $grpCtx['linked_claim_ids'], true);
                                        if ($pMax <= 0 || ! $pAssigned) {
                                            $allClaimsSupported = false;
                                            break;
                                        }
                                        $overlapsApproved = collect($grpCtx['approved_buckets'])->contains(fn ($ab) => $ab === $pBucket || $ab === 'all' || $pBucket === 'all');
                                        $overlapsPending = collect($seenBuckets)->contains(fn ($sb) => $sb === $pBucket || $sb === 'all' || $pBucket === 'all');
                                        if ($overlapsApproved || $overlapsPending) {
                                            $hasBucketOverlap = true;
                                        }
                                        $seenBuckets[] = $pBucket;
                                    }
                                    if (! $allClaimsSupported) {
                                        $bulkReason = 'One or more pending claims cannot be bulk-approved because the guest is unassigned or the charge type is unsupported. Review each claim below.';
                                    } elseif ($hasBucketOverlap) {
                                        $bulkReason = 'Multiple claims target the same charge bucket. Verify claims individually — only the single highest qualifying benefit is applied (no stacking).';
                                    } else {
                                        $bulkEligible = true;
                                    }
                                }
                            }
                        @endphp
                        @if($pendingForB > 1 && $canVerifyDiscount)
                            @if($bulkEligible)
                            <div style="display:flex;justify-content:flex-end;">
                                <form method="POST" action="{{ route('bookings.discount-claims-approve-all', $grpB) }}"
                                      onsubmit="return confirm('Approve all {{ $pendingForB }} eligible single-guest pending discount IDs for {{ $grpB->reference_no }}?');">
                                    @csrf
                                    <button type="submit" class="btn-ocean" style="padding:5px 12px;font-size:12px;">
                                        <i class="bi bi-check2-all me-1"></i> Approve All Eligible Pending IDs ({{ $pendingForB }})
                                    </button>
                                </form>
                            </div>
                            @elseif($bulkReason !== '')
                            <div style="padding:7px 10px;border-radius:8px;background:#f8fafc;border:1px solid #cbd5e1;font-size:11.5px;color:#475569;">
                                <i class="bi bi-info-circle me-1"></i> {{ $bulkReason }}
                            </div>
                            @endif
                        @endif
                    @endforeach

                    @foreach($allDiscountClaims as $entry)
                        @php
                            $cBooking = $entry['booking'];
                            $claim = $entry['claim'];
                            $cCtx = $bookingClaimContexts[(int) $cBooking->id];
                            $cGuestsCount = $cCtx['guests_count'];
                            $cIsShared = $cGuestsCount > 1;
                            $cBucket = ($cCtx['resolve_bucket'])($claim);
                            $cMaxCentavos = match ($cBucket) {
                                'stay' => $cCtx['stay_cents'],
                                'activity' => $cCtx['act_cents'],
                                'all' => $cCtx['stay_cents'] + $cCtx['act_cents'],
                                default => 0,
                            };
                            $cMaxPesosStr = number_format($cMaxCentavos / 100, 2, '.', '');
                            $cGuestAssigned = ! $cCtx['has_guests'] || in_array((int) $claim->id, $cCtx['linked_claim_ids'], true);
                            $cHasApprovedInBucket = $cBucket !== null && collect($cCtx['approved_buckets'])->contains(
                                fn ($ab) => $ab === $cBucket || $ab === 'all' || $cBucket === 'all'
                            );
                            $cCanReview = $cCtx['can_review'];
                            $cBasis = is_array($claim->verification_basis ?? null) ? $claim->verification_basis : null;
                            $cBadgeClass = match ($claim->status) {
                                'approved' => 'background:#dcfce7;color:#15803d;border:1px solid #bbf7d0;',
                                'rejected' => 'background:#ffe4e6;color:#be123c;border:1px solid #fecdd3;',
                                default    => 'background:#fef3c7;color:#b45309;border:1px solid #fde68a;',
                            };
                            $cBadgeText = match ($claim->status) {
                                'approved' => 'Approved · −₱' . number_format((float) $claim->computed_amount, 2),
                                'rejected' => 'Declined · ₱0.00',
                                default    => 'Pending Discount (Not Yet Applied)',
                            };
                            $cUnitLabel = $cBooking->accommodationUnit?->unit_number ?: $cBooking->reference_no;
                            $cBlockedMsg = ! $cCanReview
                                ? 'Discount review is unavailable while this reservation is inactive or has a pending cancellation request.'
                                : (! $cGuestAssigned
                                    ? 'Assign this discount claim to a guest on this reservation before approving.'
                                    : ($cMaxCentavos <= 0
                                        ? 'This discount does not apply to this reservation\'s charge type (₱0.00 eligible charge).'
                                        : ''));
                        @endphp
                        <div style="padding:10px 12px;border-radius:10px;border:1px solid #e2e8f0;background:#f8fafc;">
                            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-bottom:4px;">
                                <strong>{{ $claim->discount_name }} ({{ $claim->formattedValue() }})</strong>
                                @if($groupDiscountBookings->count() > 1)
                                    <span style="font-size:11px;font-weight:700;color:#475569;background:#e2e8f0;padding:2px 7px;border-radius:999px;">{{ $cUnitLabel }}</span>
                                @endif
                                <span style="display:inline-flex;align-items:center;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;{{ $cBadgeClass }}">
                                    {{ $cBadgeText }}
                                </span>
                            </div>
                            <span class="manual-hint" style="display:block;margin-bottom:4px;">
                                Holder: {{ $claim->holder_name }} · ID #: {{ $claim->id_number }}
                                @if($claim->status === 'rejected' && $claim->rejection_reason)
                                    · Reason: {{ $claim->rejection_reason }}
                                @endif
                            </span>
                            @if($cBasis && !empty($cBasis['amount_centavos']))
                                <div class="manual-hint" style="display:block;margin-bottom:6px;color:#0f766e;">
                                    <strong>Verified eligible charge:</strong> ₱{{ number_format(((int) $cBasis['amount_centavos']) / 100, 2) }}
                                    @if(!empty($cBasis['note']))
                                        · <strong>Basis:</strong> {{ $cBasis['note'] }}
                                    @endif
                                </div>
                            @endif
                            @if($claim->proofUrl())
                                <div style="margin:6px 0 8px;">
                                    <a href="{{ $claim->proofUrl() }}" target="_blank" rel="noopener" style="display:inline-block;margin-bottom:4px;">
                                        <img src="{{ $claim->proofUrl() }}" alt="Discount ID Proof"
                                             style="max-width:200px;max-height:120px;object-fit:cover;border-radius:8px;border:1px solid #cbd5e1;display:block;">
                                    </a>
                                    <a href="{{ $claim->proofUrl() }}" target="_blank" rel="noopener" class="pay-proof" style="display:inline-flex;align-items:center;gap:5px;font-size:12px;">
                                        <i class="bi bi-person-vcard"></i> Open full ID photo
                                    </a>
                                </div>
                            @endif
                            @if($claim->status === 'pending' && $canVerifyDiscount)
                                <div style="margin-top:8px;padding:10px 12px;border-radius:8px;background:#fffbeb;border:1px solid #fde68a;display:flex;flex-direction:column;gap:8px;">
                                    @if($cBlockedMsg !== '')
                                        <div style="font-size:12px;color:#b45309;font-weight:600;">
                                            <i class="bi bi-exclamation-triangle me-1"></i> {{ $cBlockedMsg }}
                                        </div>
                                    @else
                                        <form method="POST" action="{{ route('bookings.discount-claim-verify', [$cBooking, $claim]) }}"
                                              data-tbr-claim-approve="1"
                                              data-guests-count="{{ $cGuestsCount }}"
                                              data-max-qualifying-centavos="{{ $cMaxCentavos }}"
                                              data-guest-assigned="{{ $cGuestAssigned ? '1' : '0' }}"
                                              data-has-approved-in-bucket="{{ $cHasApprovedInBucket ? '1' : '0' }}"
                                              data-confirm-message="Approve {{ $claim->discount_name }} ID for {{ $claim->holder_name }}?"
                                              style="display:flex;flex-direction:column;gap:8px;">
                                            @csrf
                                            <input type="hidden" name="decision" value="approved">
                                            <input type="hidden" name="qualifying_amount_centavos" value="">
                                            <div style="font-size:12px;color:#475569;line-height:1.4;">
                                                @if($cIsShared)
                                                    <strong>Shared accommodation ({{ $cGuestsCount }} guests):</strong> Enter the verified eligible charge amount (up to <strong>₱{{ number_format($cMaxCentavos / 100, 2) }}</strong>) and the calculation basis before approving.
                                                @else
                                                    <strong>Single-guest qualifying charge:</strong> Up to <strong>₱{{ number_format($cMaxCentavos / 100, 2) }}</strong>. Leave blank to use the full qualifying charge, or enter a verified amount with a basis note.
                                                @endif
                                            </div>
                                            @if($cHasApprovedInBucket)
                                                <div style="padding:7px 9px;border-radius:6px;background:#fff7ed;border:1px solid #fdba74;font-size:11.5px;color:#9a3412;">
                                                    <label style="display:flex;align-items:flex-start;gap:6px;margin:0;cursor:pointer;font-weight:600;">
                                                        <input type="checkbox" class="js-claim-dup-confirm" style="margin-top:2px;">
                                                        <span>Another discount is already approved for this accommodation charge. Only the single highest qualifying benefit will apply (no stacking) — confirm re-evaluation.</span>
                                                    </label>
                                                </div>
                                            @endif
                                            <div style="display:grid;grid-template-columns:minmax(150px,195px) 1fr;gap:8px;align-items:start;">
                                                <div>
                                                    <label style="display:block;font-size:11.5px;font-weight:700;color:#334155;margin-bottom:3px;">
                                                        Eligible Charge (₱) @if($cIsShared)<span style="color:#be123c;">*</span>@endif
                                                    </label>
                                                    <input type="number" step="0.01" min="0.01" max="{{ $cMaxPesosStr }}" inputmode="decimal"
                                                           class="form-control-clean js-claim-amount-pesos"
                                                           placeholder="{{ $cIsShared ? '0.01 – ' . $cMaxPesosStr : 'Full (' . $cMaxPesosStr . ')' }}"
                                                           @if($cIsShared) required @endif
                                                           style="padding:5px 8px;font-size:12px;width:100%;">
                                                </div>
                                                <div>
                                                    <label style="display:block;font-size:11.5px;font-weight:700;color:#334155;margin-bottom:3px;">
                                                        Calculation Basis Note @if($cIsShared)<span style="color:#be123c;">*</span>@endif
                                                    </label>
                                                    <input type="text" name="note" maxlength="300"
                                                           class="form-control-clean"
                                                           placeholder="{{ $cIsShared ? 'e.g., Pro-rata 1 of ' . $cGuestsCount . ' guests per approved resort basis' : 'Required only if entering a custom eligible amount' }}"
                                                           @if($cIsShared) required @endif
                                                           style="padding:5px 8px;font-size:12px;width:100%;">
                                                </div>
                                            </div>
                                            <div class="tbr-inline-err js-claim-form-error" role="alert" hidden></div>
                                            <div style="display:flex;justify-content:flex-start;">
                                                <button type="submit" class="btn-ocean" style="padding:5px 12px;font-size:12px;">
                                                    <i class="bi bi-check-circle me-1"></i> Approve Discount Claim
                                                </button>
                                            </div>
                                        </form>
                                    @endif
                                    @if($cCanReview)
                                        <form method="POST" action="{{ route('bookings.discount-claim-verify', [$cBooking, $claim]) }}"
                                              style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;padding-top:6px;border-top:1px dashed #fde68a;"
                                              onsubmit="return confirm('Decline {{ $claim->discount_name }} claim for {{ $claim->holder_name }}?');">
                                            @csrf
                                            <input type="hidden" name="decision" value="rejected">
                                            <input type="text" name="note" required minlength="3" placeholder="Decline reason (required)" maxlength="300" class="form-control-clean" style="padding:5px 8px;font-size:11.5px;min-width:180px;flex:1;">
                                            <button type="submit" class="btn-secondary-clean" style="padding:5px 10px;font-size:12px;color:#be123c;border-color:#fecdd3;">
                                                <i class="bi bi-x-circle me-1"></i> Decline
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
            @elseif($groupDiscountBookings->isNotEmpty())
            <div class="manual-row manual-row-top">
                <label>{{ $groupDiscountBookings->count() > 1 ? 'Discount IDs (' . $groupDiscountBookings->count() . ')' : 'Discount ID' }}</label>
                <div class="detail-value" style="width:100%;display:flex;flex-direction:column;gap:12px;">
                    @foreach($groupDiscountBookings as $discBooking)
                        @php
                            $discStatus = strtolower(trim((string) ($discBooking->discount_verification_status ?? '')));
                            $needsDiscApproval = $discBooking->needsDiscountApproval();
                            $discBadgeClass = match ($discStatus) {
                                'approved' => 'background:#dcfce7;color:#15803d;border:1px solid #bbf7d0;',
                                'rejected' => 'background:#ffe4e6;color:#be123c;border:1px solid #fecdd3;',
                                default    => 'background:#fef3c7;color:#b45309;border:1px solid #fde68a;',
                            };
                            $discBadgeText = match ($discStatus) {
                                'approved' => 'Approved · Discount Applied',
                                'rejected' => 'Rejected · No Discount',
                                default    => $needsDiscApproval ? 'Pending ID Approval (Discount Not Yet Applied)' : 'Applied',
                            };
                            $discUnitLabel = $discBooking->accommodationUnit?->unit_number ?: $discBooking->reference_no;
                        @endphp
                        <div style="{{ $groupDiscountBookings->count() > 1 ? 'padding:10px 12px;border-radius:10px;border:1px solid #e2e8f0;background:#f8fafc;' : '' }}">
                            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-bottom:4px;">
                                <strong>{{ $discBooking->discount_label ?: 'Verified Discount' }}</strong>
                                @if($groupDiscountBookings->count() > 1)
                                    <span style="font-size:11px;font-weight:700;color:#475569;background:#e2e8f0;padding:2px 7px;border-radius:999px;">{{ $discUnitLabel }}</span>
                                @endif
                                <span style="display:inline-flex;align-items:center;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;{{ $discBadgeClass }}">
                                    {{ $discBadgeText }}
                                </span>
                            </div>
                            @if($discBooking->discount_holder_name || $discBooking->discount_id_number)
                                <span class="manual-hint" style="display:block;margin-bottom:6px;">
                                    {{ $discBooking->discount_holder_name ? 'Holder: '.$discBooking->discount_holder_name : '' }}{{ ($discBooking->discount_holder_name && $discBooking->discount_id_number) ? ' · ' : '' }}{{ $discBooking->discount_id_number ? 'ID #: '.$discBooking->discount_id_number : '' }}
                                </span>
                            @endif
                            @if($discBooking->discountProofUrl())
                                <div style="margin:6px 0 8px;">
                                    <a href="{{ $discBooking->discountProofUrl() }}" target="_blank" rel="noopener" style="display:inline-block;margin-bottom:6px;">
                                        <img src="{{ $discBooking->discountProofUrl() }}" alt="Uploaded Discount ID"
                                             style="max-width:220px;max-height:140px;object-fit:cover;border-radius:10px;border:1px solid #cbd5e1;display:block;">
                                    </a>
                                    <div>
                                        <a href="{{ $discBooking->discountProofUrl() }}" target="_blank" rel="noopener" class="pay-proof" style="display:inline-flex;align-items:center;gap:5px;">
                                            <i class="bi bi-person-vcard"></i> Open full ID photo
                                        </a>
                                    </div>
                                </div>
                            @endif
                            @if($needsDiscApproval && $canVerifyDiscount)
                                <div style="margin-top:8px;padding:10px 12px;border-radius:10px;background:#fffbeb;border:1px solid #fde68a;display:flex;flex-wrap:wrap;align-items:center;gap:8px;">
                                    <form method="POST" action="{{ route('bookings.discount-verify', $discBooking) }}" class="d-inline"
                                          onsubmit="return confirm('Approve this Senior/PWD ID and apply the discount to booking {{ $discBooking->reference_no }}?');">
                                        @csrf
                                        <input type="hidden" name="decision" value="approved">
                                        <button type="submit" class="btn-ocean" style="padding:6px 12px;font-size:12px;">
                                            <i class="bi bi-check-circle me-1"></i> Approve ID &amp; Apply Discount
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('bookings.discount-verify', $discBooking) }}" class="d-inline"
                                          onsubmit="return confirm('Reject this ID? The booking will remain at full undiscounted price.');">
                                        @csrf
                                        <input type="hidden" name="decision" value="rejected">
                                        <button type="submit" class="btn-secondary-clean" style="padding:6px 12px;font-size:12px;color:#be123c;border-color:#fecdd3;">
                                            <i class="bi bi-x-circle me-1"></i> Reject ID
                                        </button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
            @endif
            <div class="manual-total">
                <span>Booking total{{ $isMultiGroup ? ' (' . $groupSiblings->count() . ' units)' : '' }}</span>
                <strong>₱{{ number_format($stayTotal, 2) }}</strong>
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
                        @case('pending') {{ $isCash ? 'Cash on arrival — record the cash received below once the guest pays at the resort.' : ($isGateway ? 'Xendit confirms this automatically once the guest pays. Approve by hand only if Xendit\'s dashboard shows the money arrived.' : 'Match the amount and receipt number with your '.$methodName.' records.') }} @break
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
                      onsubmit="return confirm('Approve ₱{{ number_format($payment->chargeAmount(), 2) }} and mark {{ $displayRef }} as paid?')">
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
                <form method="POST" action="{{ route('payments.reject', $payment) }}" class="pay-resend"
                      onsubmit="return confirm('{{ $payChangeQuote ? 'Decline this modification payment? The original confirmed booking remains active and the proposed changes will not be applied.' : 'Reject this booking? A pending booking is cancelled and its room or cottage is freed.' }}')">
                    @csrf
                    <label for="declineReasonCode" class="manual-hint m-0">Rejection reason <span class="text-danger">*</span></label>
                    <select name="reason_code" id="declineReasonCode" class="form-select form-select-sm" required>
                        <option value="" disabled selected>Select a rejection reason...</option>
                        @foreach(\App\Models\Booking::REJECTION_REASONS as $rCode => $rLabel)
                            <option value="{{ $rCode }}">{{ $rLabel }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="reason" maxlength="300" class="form-control form-control-sm" placeholder="Additional notes (optional)">
                    <button type="submit" class="btn-secondary-clean detail-danger w-100 justify-content-center">
                        <i class="bi bi-x-circle"></i>
                        <span>{{ $payChangeQuote ? 'Decline modification payment' : 'Reject and cancel booking' }}</span>
                    </button>
                </form>
                <span class="manual-hint m-0">{{ $payChangeQuote ? 'Approving verifies this deposit and applies the proposed reservation changes.' : 'Approving confirms the booking and notifies the guest.' }}</span>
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
                @php
                    $defaultCashInput = ($isDownPlan && $paidAmount <= 0 && $downDueAmt > 0 && $downDueAmt <= $cashRemaining)
                        ? $downDueAmt
                        : $cashRemaining;
                @endphp
                <div class="pay-cash-summary">
                    <div class="pay-cash-summary-head">
                        <span>Booking</span>
                        <strong>{{ $displayRef }} · {{ $guestName }}</strong>
                        @if($booking)
                            <div style="font-size:11.5px;color:#64748b;margin-top:2px;">{{ $groupUnitsLabel }}@if($groupVariantsLabel && $groupVariantsLabel !== '—') · {{ $groupVariantsLabel }}@endif</div>
                        @endif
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
                            <span>{{ $isDownPlan && $paidAmount <= 0 ? 'Unpaid' : 'Remaining' }}</span>
                            <strong class="is-warn">₱{{ number_format($cashRemaining, 2) }}</strong>
                        </div>
                    </div>
                    @if($isDownPlan && $paidAmount <= 0)
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;padding-top:8px;border-top:1px dashed #cbd5e1;font-size:12px;">
                        <span style="color:#0369a1;font-weight:700;">Down Payment ({{ $downPct }}%): ₱{{ number_format($downDueAmt, 2) }}</span>
                        <span style="color:#c2410c;font-weight:700;">Remaining Balance: ₱{{ number_format($checkInBalance, 2) }}</span>
                    </div>
                    @endif
                </div>
                <div class="pay-field">
                    <div class="pay-field-head">
                        <label for="cashAmount">Amount received</label>
                        <span class="pay-field-meta">Max ₱{{ number_format($cashRemaining, 2) }}</span>
                    </div>
                    @if($isDownPlan && $paidAmount <= 0 && $downDueAmt > 0 && $downDueAmt < $cashRemaining)
                    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:6px;">
                        <button type="button" class="btn-secondary-clean" style="padding:4px 10px;font-size:11.5px;border-color:#bae6fd;color:#0369a1;background:#f0f9ff;"
                                onclick="document.getElementById('cashAmount').value='{{ number_format($downDueAmt, 2, '.', '') }}'">
                            {{ $downPct }}% Down Payment (₱{{ number_format($downDueAmt, 2) }})
                        </button>
                        <button type="button" class="btn-secondary-clean" style="padding:4px 10px;font-size:11.5px;"
                                onclick="document.getElementById('cashAmount').value='{{ number_format($cashRemaining, 2, '.', '') }}'">
                            Full (₱{{ number_format($cashRemaining, 2) }})
                        </button>
                    </div>
                    @endif
                    <span class="unit-affix pay-amount-input">
                        <span>₱</span>
                        <input type="number" id="cashAmount" name="cash_amount" class="form-control-clean" step="0.01" min="0.01" max="{{ $cashRemaining }}"
                               value="{{ old('cash_amount', number_format($defaultCashInput, 2, '.', '')) }}" required>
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
                @php
                    $cashByDisplay = null;
                    if (!empty($row['by'])) {
                        $cashByDisplay = is_numeric($row['by'])
                            ? (\App\Models\User::find((int) $row['by'])?->name ?? 'Front desk')
                            : (string) $row['by'];
                    } elseif (!empty($row['by_id'])) {
                        $cashByDisplay = \App\Models\User::find((int) $row['by_id'])?->name ?? 'Front desk';
                    }
                @endphp
                <span class="manual-hint">₱{{ number_format((float) ($row['amount'] ?? 0), 2) }}
                    · {{ isset($row['at']) ? \Carbon\Carbon::parse($row['at'])->timezone(config('app.timezone'))->format('m/d/Y · g:i A') : '' }}
                    {{ $cashByDisplay ? ' · '.$cashByDisplay : '' }}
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
                <span>The guest still owes ₱{{ number_format($balanceDue, 2) }} of the ₱{{ number_format($stayTotal, 2) }} stay. Record it here when they pay, usually at check-in.</span>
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
                    <span id="balanceRefLabel">Transaction Reference Number <small>(optional)</small></span>
                    <input type="text" id="balanceReferenceInput" name="balance_reference" data-no-validate="1" class="form-control-clean" maxlength="100" value="{{ old('balance_reference') }}" placeholder="Enter transaction reference number" autocomplete="off">
                    <span class="manual-hint m-0" id="balanceRefHelper">Enter the receipt reference number when paying via e-wallet or bank.</span>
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
            <form method="POST" action="{{ route('payments.refund', $payment) }}" enctype="multipart/form-data" class="pay-actions"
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
                               value="{{ old('refund_amount', number_format($payment->groupSuggestedRefund() ?: $refundableBalance, 2, '.', '')) }}" required>
                    </span>
                </div>
                <label class="pay-field">
                    <span>Transaction Reference Number <small>(optional)</small></span>
                    <input type="text" name="refund_reference" class="form-control-clean" maxlength="100" value="{{ old('refund_reference') }}" placeholder="Refund transaction reference number">
                </label>
                <label class="pay-field">
                    <span>Attach Refund Receipt <small>(JPG/PNG/WEBP, optional)</small></span>
                    <input type="file" name="refund_proof" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm">
                </label>
                <label class="pay-field">
                    <span>Note <small>(optional)</small></span>
                    <textarea name="refund_note" rows="2" class="form-control-clean" maxlength="500" placeholder="Refund note">{{ old('refund_note') }}</textarea>
                </label>
                <button type="submit" class="btn-ocean w-100 justify-content-center">
                    <i class="bi bi-arrow-counterclockwise"></i>
                    <span>Record Refund Completion</span>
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

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.AdminRev && typeof window.AdminRev.bindGcashReferenceValidation === 'function') {
        const refInput = document.getElementById('balanceReferenceInput');
        const methodSel = document.getElementById('balanceMethod');
        if (refInput && methodSel) {
            window.AdminRev.bindGcashReferenceValidation({
                input: refInput,
                methodSelect: methodSel,
                helper: document.getElementById('balanceRefHelper'),
                label: document.getElementById('balanceRefLabel'),
                defaultLabel: 'Transaction Reference Number',
                defaultHelper: 'Enter the receipt reference number when paying via e-wallet or bank.',
                requiredWhenGcash: false,
            });
        }
    }
    if (window.AdminRev && typeof window.AdminRev.bindDiscountClaimApprovalForm === 'function') {
        document.querySelectorAll('form[data-tbr-claim-approve="1"]').forEach(function (f) {
            window.AdminRev.bindDiscountClaimApprovalForm(f);
        });
    }
});
</script>
@endpush

@endsection
