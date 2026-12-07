@extends('layouts.public')

@section('title', 'Booking receipt – '.$resortInfo['name'])

@push('styles')
<style>
    .rc-page { max-width: 640px; margin: 0 auto; padding: 0 16px 70px; }
    .rc-sheet {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 1.5rem;
        box-shadow: 0 20px 50px rgba(15, 23, 42, 0.12);
        overflow: hidden;
        margin-top: -1.5rem;
        position: relative;
        z-index: 1;
    }
    .rc-head {
        display: flex; align-items: flex-start; justify-content: space-between; gap: 12px;
        padding: 1.15rem 1.35rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .rc-head h1 { margin: 0; font-size: 1.25rem; font-weight: 800; color: #0f172a; }
    .rc-head p { margin: 0.2rem 0 0; font-size: 0.72rem; color: #94a3b8; line-height: 1.45; }
    .rc-badge {
        flex-shrink: 0;
        display: inline-flex; align-items: center;
        padding: 0.28rem 0.7rem;
        border-radius: 999px;
        font-size: 0.65rem;
        font-weight: 800;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        border: 1px solid transparent;
    }
    .rc-badge.is-pending { background: #fef9c3; color: #854d0e; border-color: #fde68a; }
    .rc-badge.is-paid, .rc-badge.is-success, .rc-badge.is-checked_in { background: #dcfce7; color: #166534; border-color: #bbf7d0; }
    .rc-badge.is-cancelled, .rc-badge.is-failed, .rc-badge.is-expired { background: #fee2e2; color: #991b1b; border-color: #fecaca; }
    .rc-badge.is-checked_out, .rc-badge.is-completed { background: #e2e8f0; color: #334155; border-color: #cbd5e1; }
    .rc-body { padding: 1.15rem 1.35rem 1.35rem; display: grid; gap: 0.85rem; }
    .rc-ref {
        display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;
        padding: 0.65rem 0.85rem;
        border-radius: 0.85rem;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
    }
    .rc-ref strong { font-size: 0.62rem; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; color: #94a3b8; display: block; }
    .rc-ref span { font-size: 0.95rem; font-weight: 800; color: #0284c7; letter-spacing: 0.02em; }
    .rc-card {
        margin: 0;
        padding: 0.95rem 0.95rem;
        border: 1.5px solid #e2e8f0;
        border-radius: 0.95rem;
        background: #fff;
    }
    .rc-card.is-sky {
        border-color: #bae6fd;
        background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
    }
    .rc-card.is-due {
        border-color: #fcd34d;
        background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
    }
    .rc-card.is-ok {
        border-color: #6ee7b7;
        background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
    }
    .rc-kicker {
        display: block;
        font-size: 0.62rem;
        font-weight: 800;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: #94a3b8;
        margin-bottom: 0.45rem;
    }
    .rc-card.is-due .rc-kicker { color: #92400e; }
    .rc-card.is-ok .rc-kicker { color: #166534; }
    .rc-ico {
        width: 1.85rem; height: 1.85rem; border-radius: 0.55rem;
        display: inline-flex; align-items: center; justify-content: center;
        background: #e0f2fe; color: #0369a1; margin-bottom: 0.35rem; font-size: 0.95rem;
    }
    .rc-card.is-ok .rc-ico { background: #059669; color: #fff; }
    .rc-facts {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.7rem 0.85rem;
    }
    .rc-fact strong {
        display: block;
        font-size: 0.62rem;
        font-weight: 800;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: #64748b;
        margin-bottom: 0.15rem;
    }
    .rc-fact span { font-size: 0.86rem; font-weight: 700; color: #0f172a; line-height: 1.35; }
    .rc-fact small { display: block; margin-top: 0.12rem; font-size: 0.7rem; font-weight: 600; color: #64748b; }
    .rc-line {
        display: flex; justify-content: space-between; align-items: flex-start; gap: 12px;
        padding: 0.55rem 0;
        border-bottom: 1px solid rgba(15,23,42,.06);
    }
    .rc-line:last-of-type { border-bottom: 0; }
    .rc-line .desc { font-size: 0.84rem; font-weight: 700; color: #0f172a; }
    .rc-line .desc small { display: block; margin-top: 0.15rem; font-size: 0.7rem; font-weight: 600; color: #64748b; }
    .rc-line .amt { font-size: 0.86rem; font-weight: 800; color: #0f172a; white-space: nowrap; }
    .rc-totals { display: grid; gap: 0.4rem; margin-top: 0.35rem; padding-top: 0.7rem; border-top: 1px solid rgba(15,23,42,.08); }
    .rc-totals .row { display: flex; justify-content: space-between; gap: 12px; font-size: 0.8rem; color: #475569; font-weight: 700; }
    .rc-totals .row.grand { font-size: 1.2rem; font-weight: 900; color: #0f172a; }
    .rc-totals .row.due { color: #d97706; }
    .rc-note {
        margin: 0;
        font-size: 0.75rem;
        color: #64748b;
        line-height: 1.45;
    }
    .rc-actions { display: flex; flex-wrap: wrap; gap: 0.55rem; margin-top: 0.15rem; }
    .rc-actions .lp-btn {
        flex: 1;
        min-width: 130px;
        justify-content: center;
        text-align: center;
        border-radius: 0.9rem;
        font-weight: 800;
        padding: 0.7rem 1rem;
    }
    .rc-flash {
        margin: 1rem 0 0;
        padding: 0.85rem 1rem;
        border-radius: 0.95rem;
        font-size: 0.82rem;
        font-weight: 700;
        line-height: 1.4;
        display: flex; gap: 0.55rem; align-items: flex-start;
    }
    .rc-flash.ok { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
    .rc-flash.bad { background: #fff1f2; border: 1px solid #fecdd3; color: #9f1239; }
    @media (max-width: 560px) {
        .rc-facts { grid-template-columns: 1fr; }
    }
    @media print {
        .rc-actions, .lp-banner, nav, footer, .lp-chat, [data-live-modal], .rc-flash { display: none !important; }
        .rc-page { padding: 0; max-width: none; }
        .rc-sheet { box-shadow: none; border: 0; margin-top: 0; }
    }
</style>
@endpush

@section('content')
@php
    $pay = $payment;
    $groupPayments = $pay ? $pay->groupPayments() : collect();
    $groupBookings = new \Illuminate\Database\Eloquent\Collection(
        collect([$booking])
            ->merge($groupPayments->map(fn ($p) => $p->booking)->filter())
            ->unique('id')
            ->values()
            ->all()
    );
    $groupBookings->loadMissing(['accommodationUnit', 'activities', 'payment']);
    $payStatus = $pay?->status ?? 'pending';
    $methodLabel = match ($pay?->gateway) {
        'gcash' => 'GCash',
        'gotyme' => 'GoTyme',
        'card' => 'Card',
        'cash' => 'Cash on arrival',
        default => ucfirst((string) ($pay?->gateway ?? '—')),
    };
    $allActs = $groupBookings->flatMap(fn ($b) => $b->activities ?? collect())->values();
    $activitiesTotal = (float) $allActs->sum(fn ($row) => (float) $row->price * max(1, (int) $row->quantity));
    $grandTotal = round((float) $groupBookings->sum(fn ($b) => (float) $b->total_amount), 2);
    $subtotalBase = round((float) $groupBookings->sum(fn ($b) => (float) ($b->subtotal_amount ?? 0) > 0 ? (float) $b->subtotal_amount : (float) $b->total_amount), 2);
    $roomAmount = max(0, $subtotalBase - $activitiesTotal);
    $dueNow = round((float) ($pay?->chargeAmount() ?? $grandTotal), 2);
    $balance = round((float) $groupBookings->sum(fn ($b) => (float) ($b->payment?->metadata['balance'] ?? 0)), 2);
    if ($balance <= 0 && $dueNow < $grandTotal) {
        $balance = round(max(0, $grandTotal - $dueNow), 2);
    }
    $paidOk = in_array($payStatus, ['success', 'paid'], true) || in_array($booking->status, ['paid', 'checked_in', 'checked_out', 'completed'], true);
    $badgeStatus = $paidOk ? 'paid' : $booking->status;
    $unitName = $booking->isSpecialResort()
        ? 'Exclusive full resort'
        : $groupBookings->map(fn ($b) => $b->accommodationUnit?->unit_number ?? 'Stay')->implode(', ');
    $unitMeta = $groupBookings->count() === 1 && $booking->accommodationUnit
        ? trim(($booking->accommodationUnit->variant_label ?? '').' '.($booking->accommodationUnit->type_label ?? ''))
        : '';
    $stayLabel = $booking->isHourly()
        ? ($booking->checkInDate()->format('m/d/Y').' · '.$booking->time_slot)
        : ($booking->checkInDate()->format('m/d/Y').' – '.$booking->checkOutDate()->format('m/d/Y').' · '.($booking->nights_count ?? 1).' '.(($booking->nights_count ?? 1) === 1 ? 'night' : 'nights'));
    $hasProofSubmitted = $pay && ((bool) $pay->proof_path || trim((string) ($pay->transaction_id ?? '')) !== '');
    $isFullPaidSubmitted = $hasProofSubmitted && (($pay->metadata['payment_plan'] ?? 'full') !== 'down') && $balance <= 0.009;
    $canContinuePay = $pay
        && $pay->status === 'pending'
        && ! ($pay->is_cash_on_arrival || $pay->gateway === 'cash')
        && ! $isFullPaidSubmitted;
    $taxCfg = app(\App\Services\Tax\TaxConfigurationService::class)->current();
    $snap = is_array($booking->price_breakdown ?? null) ? $booking->price_breakdown : [];
    $taxSnap = is_array($snap['tax'] ?? null) ? $snap['tax'] : [];
    $bizName = $taxSnap['business_name'] ?? ($taxCfg->business_name ?: ($resortInfo['name'] ?? 'Talisay Beach Resort'));
    $bizAddress = $taxSnap['business_address'] ?? ($taxCfg->business_address ?: ($resortInfo['address'] ?? 'Barangay Maslug, Baybay City, Leyte'));
    $bizTin = $taxSnap['tin'] ?? $taxCfg->tin;
    $regLabel = $taxSnap['registration_label'] ?? $taxCfg->registrationLabel();
@endphp

<section class="lp-banner lp-banner-book" style="background-image:url('/images/hero-landing.jpg')">
    <div class="lp-banner-box">
        <div class="lp-eyebrow">Receipt</div>
        <h1>Booking receipt</h1>
        <p>{{ $booking->reference_no }} · {{ $unitName }}</p>
    </div>
</section>

<section class="lp-book-page">
    <div class="rc-page">
        @if(session('success'))
            <p class="rc-flash ok"><i class="bi bi-check-circle-fill"></i><span>{{ session('success') }}</span></p>
        @endif
        @if(session('error'))
            <p class="rc-flash bad"><i class="bi bi-exclamation-triangle-fill"></i><span>{{ session('error') }}</span></p>
        @endif

        <article class="rc-sheet">
            <header class="rc-head">
                <div>
                    <h1>{{ $bizName }}</h1>
                    <p>
                        {{ $bizAddress }}
                        @if(!empty($resortInfo['email']) || setting('contact_email', ''))
                            · {{ $resortInfo['email'] ?? setting('contact_email', '') }}
                        @endif
                        @if(!empty($resortInfo['phone']) || setting('contact_phone', ''))
                            · {{ $resortInfo['phone'] ?? setting('contact_phone', '') }}
                        @endif
                    </p>
                    <p style="margin-top:.25rem;font-weight:700;color:#bae6fd;">
                        {{ $regLabel }}@if($bizTin) · TIN: {{ $bizTin }}@endif
                    </p>
                </div>
                <span class="rc-badge is-{{ $badgeStatus }}">{{ str_replace('_', ' ', $badgeStatus) }}</span>
            </header>

            <div class="rc-body">
                <div class="rc-ref">
                    <div>
                        <strong>Booking reference</strong>
                        <span>{{ $booking->reference_no }}</span>
                    </div>
                </div>

                <div class="rc-card">
                    <span class="rc-kicker">Stay summary</span>
                    <div class="rc-facts">
                        <div class="rc-fact"><strong>Guest</strong><span>{{ $booking->guest_name ?: ($booking->user->name ?? '—') }}</span></div>
                        <div class="rc-fact"><strong>Contact</strong><span>{{ $booking->guest_contact ?: ($booking->user->email ?? $booking->user->phone ?? '—') }}</span></div>
                        <div class="rc-fact">
                            <strong>Room / cottage</strong>
                            <span>{{ $unitName }}@if($unitMeta)<small>{{ $unitMeta }}</small>@endif</span>
                        </div>
                        <div class="rc-fact"><strong>Guests</strong><span>{{ $booking->guests_count }}</span></div>
                        <div class="rc-fact" style="grid-column: 1 / -1;"><strong>Stay</strong><span>{{ $stayLabel }}</span></div>
                    </div>
                </div>

                <div class="rc-card {{ $paidOk ? 'is-ok' : 'is-sky' }}">
                    <span class="rc-ico"><i class="bi {{ $paidOk ? 'bi-patch-check-fill' : 'bi-wallet2' }}"></i></span>
                    <span class="rc-kicker">Payment</span>
                    @php
                        $cov = $booking->paymentCoverageStatus();
                        $tim = $booking->paymentTimingStatus();
                    @endphp
                    <div class="rc-facts">
                        <div class="rc-fact"><strong>Method</strong><span>{{ $methodLabel }}</span></div>
                        <div class="rc-fact"><strong>Payment Status</strong><span>{{ $cov['label'] }} · {{ $tim['label'] }}</span></div>
                        <div class="rc-fact"><strong>Verification</strong><span>{{ ucfirst(str_replace('_', ' ', $payStatus)) }}</span></div>
                        <div class="rc-fact"><strong>Transaction</strong><span>{{ $pay?->transaction_id ?: '—' }}</span></div>
                    </div>
                </div>

                <div class="rc-card {{ $dueNow > 0 && ! $paidOk ? 'is-due' : ($paidOk ? 'is-ok' : 'is-sky') }}">
                    <span class="rc-kicker">{{ $paidOk ? 'Amount paid' : 'Charges' }}</span>
                    @foreach($groupBookings as $gb)
                        @php
                            $gbActs = (float) ($gb->activities ?? collect())->sum(fn ($row) => (float) $row->price * max(1, (int) $row->quantity));
                            $gbSub = (float) ($gb->subtotal_amount ?? 0) > 0 ? (float) $gb->subtotal_amount : (float) $gb->total_amount;
                            $gbUnitAmt = max(0, $gbSub - $gbActs);
                            $gbIsCottage = ! $gb->isSpecialResort() && ($gb->accommodationUnit?->unit_type === 'cottage');
                            $gbUnitMeta = $gb->accommodationUnit
                                ? trim(($gb->accommodationUnit->variant_label ?? '').' '.($gb->accommodationUnit->type_label ?? ''))
                                : '';
                        @endphp
                    <div class="rc-line">
                        <div class="desc">
                            {{ $gb->isSpecialResort() ? 'Exclusive full resort' : ($gb->accommodationUnit?->unit_number ?? 'Stay') }}
                            <small>
                                @if($gb->isHourly())
                                    {{ $gb->hours_count }} hour(s)
                                @else
                                    {{ $gb->nights_count ?? 1 }} {{ $gbIsCottage ? 'day(s)' : 'night(s)' }}
                                @endif
                                @if($gbUnitMeta) · {{ $gbUnitMeta }} @endif
                            </small>
                        </div>
                        <div class="amt">₱{{ number_format($gbUnitAmt, 2) }}</div>
                    </div>
                    @endforeach
                    @foreach($allActs as $addon)
                    <div class="rc-line">
                        <div class="desc">
                            {{ $addon->title }}
                            <small>Qty {{ $addon->quantity }}</small>
                        </div>
                        <div class="amt">{{ $addon->lineTotal() > 0 ? '₱'.number_format($addon->lineTotal(), 2) : 'Free' }}</div>
                    </div>
                    @endforeach
                    @php
                        $taxAmt = round((float) $groupBookings->sum(fn ($b) => (float) ($b->tax_amount ?? 0)), 2);
                        $taxableAmt = round((float) $groupBookings->sum(fn ($b) => (float) ($b->taxable_amount ?? 0)), 2);
                        $discountAmt = round((float) $groupBookings->sum(fn ($b) => (float) ($b->discount_amount ?? 0)), 2);
                        $taxRateVal = (float) ($booking->tax_rate_applied ?? 0);
                        $taxPricing = (string) ($booking->tax_pricing_method ?? '');
                        $taxNote = is_array($booking->price_breakdown ?? null)
                            ? ($booking->price_breakdown['tax_note'] ?? null)
                            : null;

                        // For legacy bookings created before VAT snapshot columns were populated,
                        // display inclusive VAT breakdown when resort is VAT-registered.
                        if ($taxAmt <= 0 && empty($booking->tax_registration_type) && $taxCfg->chargesGuestVat()) {
                            $taxRateVal = (float) ($taxCfg->vat_rate ?? 12);
                            $taxPricing = 'inclusive';
                            $divisor = 1 + ($taxRateVal / 100);
                            $taxableAmt = round($grandTotal / $divisor, 2);
                            $taxAmt = round($grandTotal - $taxableAmt, 2);
                            $taxNote = 'Prices include '.rtrim(rtrim(number_format($taxRateVal, 2), '0'), '.').'% VAT.';
                        }
                        $taxRateLabel = rtrim(rtrim(number_format($taxRateVal, 2), '0'), '.');
                        $taxIncludedLabel = $taxPricing === 'inclusive' ? ' included' : '';
                    @endphp
                    <div class="rc-totals">
                        <div class="row"><span>Subtotal</span><span>₱{{ number_format($subtotalBase, 2) }}</span></div>
                        @if($discountAmt > 0)
                            <div class="row"><span>Discount{{ $booking->discount_label ? ' ('.$booking->discount_label.')' : '' }}</span><span>-₱{{ number_format($discountAmt, 2) }}</span></div>
                        @endif
                        @if($taxAmt > 0)
                            <div class="row"><span>VATable sales <small style="color:#94a3b8;font-weight:500;">({{ $taxPricing === 'inclusive' ? 'Total ÷ '.number_format(1 + ($taxRateVal / 100), 2) : 'Subtotal' }})</small></span><span>₱{{ number_format($taxableAmt, 2) }}</span></div>
                            <div class="row">
                                <span>{{ $taxSnap['name'] ?? 'VAT' }} ({{ $taxRateLabel }}% of VATable sales){{ $taxIncludedLabel }}</span>
                                <span>₱{{ number_format($taxAmt, 2) }}</span>
                            </div>
                        @endif
                        <div class="row"><span>Total charge</span><span>₱{{ number_format($grandTotal, 2) }}</span></div>
                        @if($taxNote)
                            <p style="margin:.35rem 0 0;font-size:.72rem;color:#64748b;font-weight:600;">{{ $taxNote }}</p>
                        @endif
                        <div class="row {{ $dueNow > 0 && ! $paidOk ? 'due' : '' }} grand">
                            <span>{{ $paidOk ? 'Paid' : 'Amount due now' }}</span>
                            <span>₱{{ number_format($dueNow, 2) }}</span>
                        </div>
                        @if($balance > 0)
                        <div class="row"><span>Balance at check-in</span><span>₱{{ number_format($balance, 2) }}</span></div>
                        @endif
                    </div>
                </div>

                @if($booking->special_requests)
                <div class="rc-card">
                    <span class="rc-kicker">Notes</span>
                    <p class="rc-note">{{ $booking->special_requests }}</p>
                </div>
                @endif

                @if($pay && \App\Models\PaymentMethod::needsProof($pay->gateway) && $payStatus !== 'success')
                <p class="rc-note">Your reference and receipt were sent for approval. Keep this under My bookings.</p>
                @elseif(($pay?->is_cash_on_arrival || $pay?->gateway === 'cash') && ! $paidOk)
                <p class="rc-note">Pay this amount at the front desk on arrival and show this receipt.</p>
                @endif

                <div class="rc-actions">
                    <a class="lp-btn lp-btn-sand" href="{{ route('tourist.bookings') }}">My bookings</a>
                    <button type="button" class="lp-btn lp-btn-outline" onclick="window.print()">Print</button>
                    @if($canContinuePay)
                    <a class="lp-btn lp-btn-navy" href="{{ route('tourist.payments.checkout', $pay) }}">Continue payment</a>
                    @endif
                </div>
            </div>
        </article>
    </div>
</section>
@endsection
