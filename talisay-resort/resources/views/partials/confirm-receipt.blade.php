@php
    $bookings = collect($doneBookings ?? [])->filter()->values();
    $taxCfg = app(\App\Services\Tax\TaxConfigurationService::class)->current();
@endphp
@if($bookings->isNotEmpty())
@php
    $primary = $bookings->first();
    $pay = $primary->payment;
    $methodLabel = match ($pay?->gateway) {
        'gcash' => 'Online payment · GCash',
        'gotyme' => 'Online payment · GoTyme',
        'card' => 'Online payment · Card',
        'cash' => 'Cash on arrival',
        default => ucfirst((string) ($pay?->gateway ?? '—')),
    };
    $exclusive = $primary->isSpecialResort();
    $unitTitles = $exclusive
        ? 'Exclusive full resort'
        : $bookings->map(fn ($b) => $b->accommodationUnit?->unit_number ?? 'Booking')->implode(', ');
    $allRefs = $bookings->pluck('reference_no')->filter()->implode(', ');
    $allActs = $bookings->flatMap(fn ($b) => $b->activities ?? collect())->values();
    $actsTotal = (float) $allActs->sum(fn ($row) => (float) $row->price * max(1, (int) $row->quantity));
    $grandTotal = round((float) $bookings->sum(fn ($b) => (float) $b->total_amount), 2);
    $subtotalBase = round((float) $bookings->sum(fn ($b) => (float) ($b->subtotal_amount ?? 0) > 0 ? (float) $b->subtotal_amount : (float) $b->total_amount), 2);
    $dueNow = round((float) ($pay?->chargeAmount() ?? $grandTotal), 2);
    $balance = round((float) $bookings->sum(fn ($b) => (float) ($b->payment?->metadata['balance'] ?? 0)), 2);
    if ($balance <= 0 && $dueNow < $grandTotal) {
        $balance = round(max(0, $grandTotal - $dueNow), 2);
    }
    $taxRate = (float) ($primary->tax_rate_applied ?? ($taxCfg->vat_rate ?? 12));
    $taxMethod = $primary->tax_pricing_method ?? ($taxCfg->pricing_method ?? 'inclusive');
    $taxAmt = round((float) $bookings->sum(fn ($b) => (float) ($b->tax_amount ?? 0)), 2);
    $taxableAmt = round((float) $bookings->sum(fn ($b) => (float) ($b->taxable_amount ?? 0)), 2);
    if ($taxAmt <= 0 && $grandTotal > 0 && ($taxCfg->chargesGuestVat() ?? true) && $taxRate > 0) {
        $taxableAmt = round($grandTotal / (1 + $taxRate / 100), 2);
        $taxAmt = round($grandTotal - $taxableAmt, 2);
        $taxMethod = 'inclusive';
    }
    $taxRateLabel = rtrim(rtrim(number_format($taxRate, 2), '0'), '.');
    $taxIncludedLabel = $taxMethod === 'inclusive' ? ' included' : '';
    $planLabel = (($pay?->metadata['payment_plan'] ?? 'full') === 'down')
        ? 'Down payment (' . (int) ($pay?->metadata['down_payment_percent'] ?? 50) . '%)'
        : 'Full payment';
    $allCottages = ! $exclusive && $bookings->every(fn ($b) => $b->accommodationUnit?->unit_type === 'cottage');
    $stayPeriodWord = $allCottages
        ? (($primary->nights_count ?? 1) === 1 ? 'day' : 'days')
        : (($primary->nights_count ?? 1) === 1 ? 'night' : 'nights');
    $totalGuests = (int) $bookings->sum('guests_count');
    $cleanNote = preg_replace('/\s*Booked together with [^.]+\.?/i', '', (string) ($primary->special_requests ?? ''));
    $cleanNote = trim($cleanNote);
@endphp
<div class="lp-confirm-receipts">
    <article class="lp-confirm-receipt">
        <div class="lp-confirm-receipt-head">
            <div>
                <h3>{{ $unitTitles }}</h3>
                <p>Official Booking Receipt · Reference <strong>{{ $allRefs }}</strong></p>
                @if($taxCfg->business_name || $taxCfg->tin)
                    <p style="font-size:12px;color:#64748b;margin-top:2px;">
                        {{ $taxCfg->business_name ?: 'Talisay Beach Resort' }}
                        @if($taxCfg->tin) · TIN {{ $taxCfg->tin }} @endif
                    </p>
                @endif
            </div>
            <span class="lp-confirm-badge">{{ str_replace('_', ' ', $primary->status) }}</span>
        </div>

        <div class="lp-confirm-meta">
            <div><strong>Guest</strong>{{ $primary->guest_name ?: ($primary->user?->name ?? 'Guest') }}</div>
            <div><strong>Stay</strong>
                @if($exclusive)
                    {{ $primary->checkInDate()->format('m/d/Y') }} – {{ $primary->checkOutDate()->format('m/d/Y') }}
                    ({{ $primary->nights_count ?? 1 }} {{ ($primary->nights_count ?? 1) === 1 ? 'night' : 'nights' }} · exclusive)
                @elseif($primary->isHourly())
                    {{ $primary->checkInDate()->format('m/d/Y') }} · {{ $primary->time_slot }}
                @else
                    {{ $primary->checkInDate()->format('m/d/Y') }} – {{ $primary->checkOutDate()->format('m/d/Y') }}
                    ({{ $primary->nights_count ?? 1 }} {{ $stayPeriodWord }})
                @endif
            </div>
            <div><strong>Guests</strong>{{ $totalGuests }}</div>
            <div><strong>Payment</strong>{{ $methodLabel }} · {{ $planLabel }} · {{ ucfirst(str_replace('_', ' ', $pay?->status ?? 'pending')) }}</div>
            @if($pay?->transaction_id)
                <div><strong>Txn / reference</strong>{{ $pay->transaction_id }}</div>
            @endif
            @if($pay?->proof_path)
                <div><strong>Receipt proof</strong>Uploaded (pending admin verification)</div>
            @endif
        </div>

        <table class="lp-confirm-table">
            <thead>
                <tr>
                    <th>Description</th>
                    <th>Qty</th>
                    <th>Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach($bookings as $booking)
                    @php
                        $bActsTotal = (float) ($booking->activities ?? collect())->sum(fn ($row) => (float) $row->price * max(1, (int) $row->quantity));
                        $bSub = (float) ($booking->subtotal_amount ?? 0) > 0 ? (float) $booking->subtotal_amount : (float) $booking->total_amount;
                        $bUnitAmt = max(0, $bSub - $bActsTotal);
                        $bIsCottage = ! $booking->isSpecialResort() && ($booking->accommodationUnit?->unit_type === 'cottage');
                    @endphp
                    <tr>
                        <td>
                            @if($booking->isSpecialResort())
                                Exclusive full resort
                            @else
                                {{ $booking->accommodationUnit->unit_number ?? 'Stay' }}
                                @if($booking->accommodationUnit)
                                    <small>{{ $booking->accommodationUnit->variant_label }} {{ $booking->accommodationUnit->type_label }}</small>
                                @endif
                            @endif
                        </td>
                        <td>
                            @if($booking->isHourly())
                                {{ $booking->hours_count }} hour(s)
                            @else
                                {{ $booking->nights_count ?? 1 }} {{ $bIsCottage ? 'day(s)' : 'night(s)' }}
                            @endif
                        </td>
                        <td>₱{{ number_format($bUnitAmt, 2) }}</td>
                    </tr>
                @endforeach
                @foreach($allActs as $addon)
                    <tr>
                        <td>{{ $addon->title }} <small>Add-on / activity</small></td>
                        <td>{{ $addon->quantity }}</td>
                        <td>{{ $addon->lineTotal() > 0 ? '₱'.number_format($addon->lineTotal(), 2) : 'Free' }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                @if($actsTotal > 0 || $bookings->count() > 1)
                    <tr>
                        <td colspan="2">Subtotal</td>
                        <td>₱{{ number_format($subtotalBase, 2) }}</td>
                    </tr>
                @endif
                @if($taxAmt > 0)
                    <tr>
                        <td colspan="2">VATable sales</td>
                        <td>₱{{ number_format($taxableAmt, 2) }}</td>
                    </tr>
                    <tr>
                        <td colspan="2">VAT ({{ $taxRateLabel }}%){{ $taxIncludedLabel }}</td>
                        <td>₱{{ number_format($taxAmt, 2) }}</td>
                    </tr>
                @endif
                <tr>
                    <td colspan="2"><strong>Full total</strong></td>
                    <td><strong>₱{{ number_format($grandTotal, 2) }}</strong></td>
                </tr>
                <tr>
                    <td colspan="2">Amount paid / due now ({{ $planLabel }})</td>
                    <td>₱{{ number_format($dueNow, 2) }}</td>
                </tr>
                @if($balance > 0)
                    <tr>
                        <td colspan="2">Balance at check-in</td>
                        <td>₱{{ number_format($balance, 2) }}</td>
                    </tr>
                @endif
            </tfoot>
        </table>

        @if($cleanNote !== '')
            <p class="lp-confirm-note"><strong>Special request:</strong> {{ $cleanNote }}</p>
        @endif
        <div style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap;">
            <a class="lp-btn lp-btn-outline" href="{{ route('tourist.bookings.receipt', $primary) }}" style="font-size:13px;padding:8px 14px;display:inline-flex;align-items:center;gap:6px;">
                <i class="bi bi-receipt" style="font-size:15px;margin:0;display:inline;color:inherit;"></i> Open printable receipt
            </a>
        </div>
    </article>
</div>
@endif
