@php
    $bookings = collect($doneBookings ?? [])->filter()->values();
    if ($bookings->count() === 1 && method_exists($bookings->first(), 'groupSiblings')) {
        $expanded = $bookings->first()->groupSiblings();
        if ($expanded->count() > 1) {
            $bookings = $expanded;
        }
    }
    $taxCfg = app(\App\Services\Tax\TaxConfigurationService::class)->current();
@endphp
@if($bookings->isNotEmpty())
@php
    $primary = $bookings->first();
    $pay = $primary->payment;
    $payMeta = is_array($pay?->metadata) ? $pay->metadata : [];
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
    $displayRef = method_exists($primary, 'displayReference') ? $primary->displayReference() : $primary->reference_no;
    $allActs = $bookings->flatMap(fn ($b) => $b->activities ?? collect())->values();
    $actsTotal = (float) $allActs->sum(fn ($row) => (float) $row->price * max(1, (int) $row->quantity));
    $grandTotal = round((float) $bookings->sum(fn ($b) => (float) $b->total_amount), 2);
    $discountAmt = round((float) $bookings->sum(fn ($b) => (float) ($b->discount_amount ?? 0)), 2);
    $subtotalBase = round($grandTotal + $discountAmt, 2);
    $isDownpaymentPlan = ($payMeta['payment_plan'] ?? 'full') === 'down'
        || ! empty($payMeta['is_downpayment'])
        || ! empty($payMeta['custom_downpayment']);
    $dpPercent = (int) ($payMeta['down_payment_percent'] ?? ($isDownpaymentPlan ? 50 : 0));
    $dueNow = round((float) ($pay?->chargeAmount() ?? $grandTotal), 2);
    $collectedTotal = round((float) ($pay?->groupAmountCollected() ?? 0), 2);
    $paidOk = $collectedTotal >= $grandTotal - 0.01 && $grandTotal > 0;
    if ($isDownpaymentPlan && $dueNow > 0 && $dueNow < $grandTotal && ($dpPercent <= 0 || $dpPercent >= 100)) {
        $dpPercent = (int) round(($dueNow / $grandTotal) * 100);
    }
    $balance = $collectedTotal > 0
        ? round(max(0, $grandTotal - $collectedTotal), 2)
        : ($isDownpaymentPlan ? round(max(0, $grandTotal - $dueNow), 2) : 0.0);

    $taxRate = (float) ($primary->tax_rate_applied ?? ($taxCfg->vat_rate ?? 12));
    if ($taxRate <= 0) {
        $taxRate = 12.0;
    }
    $taxMethod = $primary->tax_pricing_method ?? ($taxCfg->pricing_method ?? 'inclusive');
    $taxAmt = round((float) $bookings->sum(fn ($b) => (float) ($b->tax_amount ?? 0)), 2);
    $taxableAmt = round((float) $bookings->sum(fn ($b) => (float) ($b->taxable_amount ?? 0)), 2);
    if ($taxMethod !== 'exclusive' && $grandTotal > 0 && ($taxAmt > 0 || ($taxCfg->chargesGuestVat() ?? true))) {
        $taxableAmt = round($grandTotal / (1 + $taxRate / 100), 2);
        $taxAmt = round($grandTotal - $taxableAmt, 2);
        $taxMethod = 'inclusive';
    }
    $taxRateLabel = rtrim(rtrim(number_format($taxRate, 2), '0'), '.');
    $taxIncludedLabel = $taxMethod === 'inclusive' ? ' included' : '';
    $planLabel = $isDownpaymentPlan
        ? 'Down payment (' . ($dpPercent > 0 ? $dpPercent : 50) . '%)'
        : 'Full payment';
    $allCottages = ! $exclusive && $bookings->every(fn ($b) => $b->accommodationUnit?->unit_type === 'cottage');
    $stayPeriodWord = $allCottages
        ? (($primary->nights_count ?? 1) === 1 ? 'day' : 'days')
        : (($primary->nights_count ?? 1) === 1 ? 'night' : 'nights');
    $totalGuests = (int) $bookings->sum('guests_count');
    $cleanNote = preg_replace('/\s*Booked together with [^.]+\.?/i', '', (string) ($primary->special_requests ?? ''));
    $cleanNote = trim($cleanNote);
    $cardBg = $paidOk
        ? 'background:#ecfdf5;border:1px solid #a7f3d0;'
        : 'background:#fffbeb;border:1px solid #fde68a;';
    $kickerColor = $paidOk ? '#047857' : '#92400e';
    $grandColor = $paidOk ? '#047857' : '#d97706';
@endphp
<div class="lp-confirm-receipts">
    <article class="lp-confirm-receipt">
        <div class="lp-confirm-receipt-head">
            <div>
                <h3>{{ $unitTitles }}</h3>
                <p>Official Booking Receipt · Reference <strong>{{ $displayRef }}</strong></p>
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

        <div style="border-radius:14px;padding:14px 16px;margin-top:14px;{{ $cardBg }}">
            <div style="font-size:10.5px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:{{ $kickerColor }};margin-bottom:8px;">
                {{ $paidOk ? 'Amount paid' : 'Charges' }}
            </div>
            @foreach($bookings as $booking)
                @php
                    $bActsTotal = (float) ($booking->activities ?? collect())->sum(fn ($row) => (float) $row->price * max(1, (int) $row->quantity));
                    $bExpectedSub = round((float) $booking->total_amount + (float) ($booking->discount_amount ?? 0), 2);
                    $bUnitAmt = max(0, round($bExpectedSub - $bActsTotal, 2));
                    $bIsCottage = ! $booking->isSpecialResort() && ($booking->accommodationUnit?->unit_type === 'cottage');
                    $bUnitMeta = $booking->accommodationUnit
                        ? trim(($booking->accommodationUnit->variant_label ?? '') . ' ' . ($booking->accommodationUnit->type_label ?? ''))
                        : '';
                @endphp
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;padding:7px 0;border-bottom:1px solid rgba(148,163,184,0.22);">
                    <div>
                        <div style="font-size:13.5px;font-weight:700;color:#0f172a;">
                            {{ $booking->isSpecialResort() ? 'Exclusive full resort' : ($booking->accommodationUnit->unit_number ?? 'Stay') }}
                        </div>
                        <div style="font-size:11.5px;color:#64748b;margin-top:1px;">
                            @if($booking->isHourly())
                                {{ $booking->hours_count }} hour(s)
                            @else
                                {{ $booking->nights_count ?? 1 }} {{ $bIsCottage ? 'day(s)' : 'night(s)' }}
                            @endif
                            @if($bUnitMeta) · {{ $bUnitMeta }} @endif
                        </div>
                    </div>
                    <strong style="font-size:13.5px;font-weight:700;color:#0f172a;white-space:nowrap;">₱{{ number_format($bUnitAmt, 2) }}</strong>
                </div>
            @endforeach
            @foreach($allActs as $addon)
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;padding:7px 0;border-bottom:1px solid rgba(148,163,184,0.22);">
                    <div>
                        <div style="font-size:13.5px;font-weight:700;color:#0f172a;">{{ $addon->title }}</div>
                        <div style="font-size:11.5px;color:#64748b;margin-top:1px;">Qty {{ $addon->quantity }}</div>
                    </div>
                    <strong style="font-size:13.5px;font-weight:700;color:#0f172a;white-space:nowrap;">{{ $addon->lineTotal() > 0 ? '₱'.number_format($addon->lineTotal(), 2) : 'Free' }}</strong>
                </div>
            @endforeach
            <div style="padding-top:9px;display:flex;flex-direction:column;gap:4px;font-size:12.5px;color:#334155;">
                <div style="display:flex;justify-content:space-between;">
                    <span>Subtotal</span>
                    <strong style="font-weight:600;color:#0f172a;">₱{{ number_format($subtotalBase, 2) }}</strong>
                </div>
                @if($discountAmt > 0)
                    <div style="display:flex;justify-content:space-between;color:#047857;">
                        <span>Discount{{ $primary->discount_label ? ' (' . $primary->discount_label . ')' : '' }}</span>
                        <strong>-₱{{ number_format($discountAmt, 2) }}</strong>
                    </div>
                @endif
                @if($taxAmt > 0)
                    <div style="display:flex;justify-content:space-between;">
                        <span>VATable sales</span>
                        <strong style="font-weight:600;color:#0f172a;">₱{{ number_format($taxableAmt, 2) }}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;">
                        <span>VAT ({{ $taxRateLabel }}% of VATable sales){{ $taxIncludedLabel }}</span>
                        <strong style="font-weight:600;color:#0f172a;">₱{{ number_format($taxAmt, 2) }}</strong>
                    </div>
                @endif
                <div style="display:flex;justify-content:space-between;">
                    <span>Total charge</span>
                    <strong style="font-weight:600;color:#0f172a;">₱{{ number_format($grandTotal, 2) }}</strong>
                </div>
                @if($isDownpaymentPlan && $dueNow > 0 && $dueNow < $grandTotal)
                    <div style="display:flex;justify-content:space-between;color:#0369a1;font-weight:700;">
                        <span>Downpayment{{ $dpPercent > 0 && $dpPercent < 100 ? " ({$dpPercent}%)" : '' }}{{ $collectedTotal > 0 ? ' · Paid' : '' }}</span>
                        <span>₱{{ number_format($dueNow, 2) }}</span>
                    </div>
                @endif
                @if($taxAmt > 0 && $taxMethod === 'inclusive')
                    <p style="margin:4px 0 2px;font-size:11px;color:#64748b;font-weight:600;">
                        Advertised prices include {{ $taxRateLabel }}% VAT. VAT is shown for transparency and is not added again.
                    </p>
                @endif
                @if($collectedTotal > 0 || ! $isDownpaymentPlan)
                <div style="display:flex;justify-content:space-between;align-items:baseline;margin-top:4px;padding-top:6px;border-top:1px solid rgba(148,163,184,0.22);">
                    <span style="font-size:15px;font-weight:800;color:{{ $grandColor }};">{{ $collectedTotal > 0 ? 'Amount paid' : 'Amount due now' }}</span>
                    <strong style="font-size:16px;font-weight:800;color:{{ $grandColor }};">₱{{ number_format($collectedTotal > 0 ? $collectedTotal : $dueNow, 2) }}</strong>
                </div>
                @endif
                @if($balance > 0)
                    <div style="display:flex;justify-content:space-between;align-items:baseline;{{ ($collectedTotal <= 0 && $isDownpaymentPlan) ? 'margin-top:4px;padding-top:6px;border-top:1px solid rgba(148,163,184,0.22);font-size:14px;' : 'font-size:12.5px;' }}font-weight:700;color:#d97706;">
                        <span>Balance at check-in</span>
                        <span>₱{{ number_format($balance, 2) }}</span>
                    </div>
                @endif
            </div>
        </div>

        @php
            $confirmGuests = \App\Models\BookingGuest::ready()
                ? $bookings->flatMap(fn ($b) => $b->guests()->with(['discount', 'discountClaim'])->get())
                : collect();
        @endphp
        @if($confirmGuests->isNotEmpty())
            <div style="margin-top:12px;padding:10px 12px;border-radius:10px;border:1px solid #e2e8f0;background:#f8fafc;">
                <div style="font-size:11.5px;font-weight:800;color:#0f172a;text-transform:uppercase;letter-spacing:.04em;margin-bottom:6px;">
                    Registered Guest List ({{ $confirmGuests->count() }})
                </div>
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:6px;font-size:12px;">
                    @foreach($confirmGuests as $cg)
                        <div style="padding:6px 8px;border-radius:8px;background:#fff;border:1px solid #e2e8f0;">
                            <div style="font-weight:700;color:#0f172a;">#{{ $cg->guest_index }} {{ $cg->fullName() }}</div>
                            <div style="font-size:11px;color:#64748b;">
                                {{ $cg->age !== null ? $cg->age . ' yrs · ' : '' }}{{ $cg->categoryLabel() }}
                                @if($cg->discountClaim)
                                    · <strong style="color:#0369a1;">{{ $cg->discountClaim->discount_name }}</strong>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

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
