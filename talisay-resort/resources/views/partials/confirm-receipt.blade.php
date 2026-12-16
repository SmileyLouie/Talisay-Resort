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
    $bookings = new \Illuminate\Database\Eloquent\Collection($bookings->all());
    $bookings->loadMissing(['accommodationUnit', 'activities', 'payment', 'discountClaims']);
    $bookingsById = $bookings->keyBy('id');
    $unitNameFor = fn ($gb) => $gb?->isSpecialResort()
        ? 'Exclusive Full Resort'
        : ($gb?->accommodationUnit?->unit_number ?? 'Accommodation');
    $isMultiUnitGroup = $bookings->count() > 1;
    $pay = $primary->payment;
    $payMeta = is_array($pay?->metadata) ? $pay->metadata : [];
    $finSummary = method_exists($primary, 'financialSummary') ? $primary->financialSummary(true) : null;
    $fin = is_array($finSummary['financials'] ?? null)
        ? $finSummary['financials']
        : (is_array($primary->financials ?? null) ? $primary->financials : null);
    $fromC = fn (?int $c) => $c === null ? null : round($c / 100, 2);

    $rawRes = (string) ($finSummary['reservation_status'] ?? $primary->reservation_status ?? $primary->status ?? 'pending');
    $resKey = match (strtolower($rawRes)) {
        'paid', 'confirmed' => 'confirmed',
        'checked_in', 'check_in' => 'checked_in',
        'checked_out', 'completed' => 'completed',
        'cancelled' => 'cancelled',
        default => 'pending',
    };
    $resLabel = match ($resKey) {
        'confirmed' => 'Confirmed',
        'checked_in' => 'Checked In',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        default => 'Pending',
    };

    $methodLabel = match ($pay?->gateway) {
        'gcash' => 'GCash',
        'gotyme' => 'GoTyme',
        'card' => 'Card',
        'cash' => 'Cash on Arrival',
        default => ucfirst((string) ($pay?->gateway ?? '—')),
    };
    $exclusive = $primary->isSpecialResort();
    $unitTitles = $exclusive
        ? 'Exclusive Full Resort'
        : $bookings->map(fn ($b) => $b->accommodationUnit?->unit_number ?? 'Accommodation')->implode(', ');
    $displayRef = method_exists($primary, 'displayReference') ? $primary->displayReference() : $primary->reference_no;
    $allActs = $bookings->flatMap(fn ($b) => $b->activities ?? collect())->values();

    $legacyGrand = round((float) $bookings->sum(fn ($b) => (float) $b->total_amount), 2);
    $legacyDiscount = round((float) $bookings->sum(fn ($b) => (float) ($b->discount_amount ?? 0)), 2);
    $legacyCollected = round((float) ($pay?->groupAmountCollected() ?? 0), 2);

    $accommSubtotal = $fin && array_key_exists('accommodation_subtotal_centavos', $fin)
        ? ($fromC($fin['accommodation_subtotal_centavos']) ?? 0.0)
        : null;
    $additionalCharges = $fin && array_key_exists('additional_charges_centavos', $fin)
        ? ($fromC($fin['additional_charges_centavos']) ?? 0.0)
        : 0.0;
    $bookingTotal = $fin && array_key_exists('booking_total_centavos', $fin) ? ($fromC($fin['booking_total_centavos']) ?? 0.0) : $legacyGrand;
    $promoDiscount = $fin && array_key_exists('promotion_discount_centavos', $fin) ? ($fromC($fin['promotion_discount_centavos']) ?? 0.0) : $legacyDiscount;
    $statutoryDiscount = $fin && array_key_exists('statutory_discount_centavos', $fin) ? ($fromC($fin['statutory_discount_centavos']) ?? 0.0) : 0.0;
    $taxExemption = $fin && array_key_exists('tax_exemption_centavos', $fin) ? ($fromC($fin['tax_exemption_centavos']) ?? 0.0) : 0.0;
    $vatWaived = $fin && array_key_exists('vat_waived_centavos', $fin) ? ($fromC($fin['vat_waived_centavos']) ?? 0.0) : 0.0;
    $vatExemptSales = $fin && array_key_exists('vat_exempt_sales_centavos', $fin) ? ($fromC($fin['vat_exempt_sales_centavos']) ?? 0.0) : 0.0;
    $modFee = $fin && array_key_exists('modification_fee_centavos', $fin) ? ($fromC($fin['modification_fee_centavos']) ?? 0.0) : 0.0;
    $reschedFee = $fin && array_key_exists('reschedule_fee_centavos', $fin) ? ($fromC($fin['reschedule_fee_centavos']) ?? 0.0) : 0.0;
    $verifiedPayments = $fin && array_key_exists('verified_payments_centavos', $fin) ? ($fromC($fin['verified_payments_centavos']) ?? 0.0) : $legacyCollected;
    $completedRefunds = $fin && array_key_exists('completed_refunds_centavos', $fin) ? ($fromC($fin['completed_refunds_centavos']) ?? 0.0) : 0.0;
    $netPayments = $fin && array_key_exists('net_payments_centavos', $fin) ? ($fromC($fin['net_payments_centavos']) ?? 0.0) : round($verifiedPayments - $completedRefunds, 2);
    $remainingBalance = $fin && array_key_exists('remaining_balance_centavos', $fin) ? ($fromC($fin['remaining_balance_centavos']) ?? 0.0) : round(max(0, $bookingTotal - $netPayments), 2);
    $overpayment = $fin && array_key_exists('overpayment_centavos', $fin) ? ($fromC($fin['overpayment_centavos']) ?? 0.0) : round(max(0, $netPayments - $bookingTotal), 2);
    $pendingDiscounts = ($fin && is_array($fin['pending_discounts'] ?? null)) ? $fin['pending_discounts'] : [];
    $projectedBalance = ($fin && array_key_exists('projected_remaining_balance_centavos', $fin))
        ? $fromC($fin['projected_remaining_balance_centavos'])
        : null;
    $contractLines = ($fin && is_array($fin['lines'] ?? null)) ? $fin['lines'] : [];

    $subtotalBase = $accommSubtotal !== null
        ? round($accommSubtotal + $additionalCharges, 2)
        : round($bookingTotal + $promoDiscount + $statutoryDiscount, 2);
    $confirmGuestsWithUnit = \App\Models\BookingGuest::ready()
        ? $bookings->flatMap(function ($gb) use ($unitNameFor) {
            $unitLabel = $unitNameFor($gb);
            return $gb->guests()
                ->with(['discount', 'discountClaim'])
                ->orderBy('guest_index')
                ->orderBy('id')
                ->get()
                ->map(fn ($guest) => [
                    'guest' => $guest,
                    'booking_id' => $gb->id,
                    'unit_label' => $unitLabel,
                ]);
        })->values()
        : collect();
    $confirmGuestsById = $confirmGuestsWithUnit->keyBy(fn ($row) => $row['guest']->id);
    $confirmClaimsById = $bookings->flatMap(fn ($gb) => $gb->discountClaims ?? collect())->keyBy('id');
    $hasProof = (bool) ($pay?->proof_path) || (trim((string) ($pay?->transaction_id ?? '')) !== '' && ! preg_match('/^(TXN|CASH|MNL)-/', (string) $pay->transaction_id));
    $rawPayStatus = (string) ($finSummary['payment_status'] ?? $primary->payment_status ?? '');
    if ($rawPayStatus === '') {
        if ($overpayment > 0.009) $rawPayStatus = 'overpaid';
        elseif ($verifiedPayments > 0.009 && $remainingBalance <= 0.009) $rawPayStatus = 'fully_paid';
        elseif ($verifiedPayments > 0.009) $rawPayStatus = 'partially_paid';
        elseif ($hasProof && ($pay?->status ?? 'pending') === 'pending') $rawPayStatus = 'pending_verification';
        else $rawPayStatus = 'unpaid';
    }
    $payLabel = match (strtolower($rawPayStatus)) {
        'fully_paid' => 'Fully Paid',
        'partially_paid' => 'Partially Paid',
        'overpaid' => 'Overpaid',
        'pending_verification' => 'Pending Verification',
        default => 'Unpaid',
    };
    $isPaymentReceipt = $verifiedPayments > 0.009;

    $taxRate = (float) ($primary->tax_rate_applied ?? ($taxCfg->vat_rate ?? 12));
    $taxMethod = $primary->tax_pricing_method ?? ($taxCfg->pricing_method ?? 'inclusive');
    $taxAmt = round((float) $bookings->sum(fn ($b) => (float) ($b->tax_amount ?? 0)), 2);
    $taxableAmt = round((float) $bookings->sum(fn ($b) => (float) ($b->taxable_amount ?? 0)), 2);
    $taxRateLabel = rtrim(rtrim(number_format($taxRate, 2), '0'), '.');
    $taxIncludedLabel = $taxMethod === 'inclusive' ? ' · included' : '';

    $allCottages = ! $exclusive && $bookings->every(fn ($b) => $b->accommodationUnit?->unit_type === 'cottage');
    $stayPeriodWord = $allCottages
        ? (($primary->nights_count ?? 1) === 1 ? 'day' : 'days')
        : (($primary->nights_count ?? 1) === 1 ? 'night' : 'nights');
    $totalGuests = (int) $bookings->sum('guests_count');
    $cleanNote = trim((string) preg_replace('/\s*Booked together with [^.]+\.?/i', '', (string) ($primary->special_requests ?? '')));
    $cardBg = $remainingBalance <= 0.009 && $isPaymentReceipt
        ? 'background:#ecfdf5;border:1px solid #a7f3d0;'
        : 'background:#fffbeb;border:1px solid #fde68a;';
    $kickerColor = $remainingBalance <= 0.009 && $isPaymentReceipt ? '#047857' : '#92400e';
@endphp
<div class="lp-confirm-receipts">
    <article class="lp-confirm-receipt">
        <div class="lp-confirm-receipt-head">
            <div>
                <h3>{{ $unitTitles }}</h3>
                <p>{{ $isPaymentReceipt ? 'Payment Receipt & Booking Summary' : 'Booking Summary / Statement of Account' }} · Reference <strong>{{ $displayRef }}</strong></p>
                <p style="font-size:11.5px;color:#64748b;margin-top:2px;">
                    {{ $taxCfg->business_name ?: 'Talisay Beach Resort' }}
                    @if($taxCfg->tin) · TIN {{ $taxCfg->tin }} @endif
                    · Not an official BIR tax invoice
                </p>
            </div>
            <div style="display:flex;flex-direction:column;align-items:flex-end;gap:4px;">
                <span class="lp-confirm-badge">Reservation: {{ $resLabel }}</span>
                <span class="lp-confirm-badge" style="background:#e0f2fe;color:#075985;">Payment: {{ $payLabel }}</span>
            </div>
        </div>

        <div class="lp-confirm-meta">
            <div><strong>Reservation Holder</strong>{{ $primary->guest_name ?: ($primary->user?->name ?? 'Guest') }}</div>
            <div><strong>Reservation Dates</strong>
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
            <div><strong>Payment Method</strong>{{ $methodLabel }} · {{ $payLabel }}</div>
            @if($pay?->transaction_id)
                <div><strong>Transaction Reference Number</strong>{{ $pay->transaction_id }}</div>
            @endif
            @if($pay?->proof_path && $rawPayStatus === 'pending_verification')
                <div><strong>Verification</strong>Your payment has been submitted for verification.</div>
            @endif
        </div>

        <div style="border-radius:14px;padding:14px 16px;margin-top:14px;{{ $cardBg }}">
            <div style="font-size:10.5px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:{{ $kickerColor }};margin-bottom:8px;">
                Financial Summary
            </div>
            @if(!empty($contractLines))
                @foreach($contractLines as $line)
                    @php
                        $lAmt = round(((int) ($line['amount_centavos'] ?? 0)) / 100, 2);
                        $lBooking = isset($line['booking_id']) ? $bookingsById->get((int) $line['booking_id']) : null;
                        $lUnitLabel = $isMultiUnitGroup && $lBooking ? $unitNameFor($lBooking) : null;
                    @endphp
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;padding:7px 0;border-bottom:1px solid rgba(148,163,184,0.22);">
                        <div>
                            <div style="font-size:13.5px;font-weight:700;color:#0f172a;">{{ $line['label'] ?? 'Charge' }}</div>
                            @if($lUnitLabel)
                                <div style="font-size:11.5px;color:#64748b;margin-top:1px;">{{ $lUnitLabel }}</div>
                            @endif
                        </div>
                        <strong style="font-size:13.5px;font-weight:700;color:{{ $lAmt < 0 ? '#047857' : '#0f172a' }};white-space:nowrap;">
                            {{ $lAmt < 0 ? '−₱'.number_format(abs($lAmt), 2) : '₱'.number_format($lAmt, 2) }}
                        </strong>
                    </div>
                @endforeach
            @else
            @foreach($bookings as $gbItem)
                @php
                    $bActsTotal = (float) ($gbItem->activities ?? collect())->sum(fn ($row) => (float) $row->price * max(1, (int) $row->quantity));
                    $bExpectedSub = round((float) $gbItem->total_amount + (float) ($gbItem->discount_amount ?? 0), 2);
                    $bUnitAmt = max(0, round($bExpectedSub - $bActsTotal, 2));
                    $bIsCottage = ! $gbItem->isSpecialResort() && ($gbItem->accommodationUnit?->unit_type === 'cottage');
                    $bUnitMeta = $gbItem->accommodationUnit
                        ? trim(($gbItem->accommodationUnit->variant_label ?? '') . ' ' . ($gbItem->accommodationUnit->type_label ?? ''))
                        : '';
                @endphp
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;padding:7px 0;border-bottom:1px solid rgba(148,163,184,0.22);">
                    <div>
                        <div style="font-size:13.5px;font-weight:700;color:#0f172a;">
                            {{ $gbItem->isSpecialResort() ? 'Exclusive Full Resort' : ($gbItem->accommodationUnit->unit_number ?? 'Accommodation') }}
                        </div>
                        <div style="font-size:11.5px;color:#64748b;margin-top:1px;">
                            @if($gbItem->isHourly())
                                {{ $gbItem->hours_count }} hour(s)
                            @else
                                {{ $gbItem->nights_count ?? 1 }} {{ $bIsCottage ? 'day(s)' : 'night(s)' }}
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
                    <strong style="font-size:13.5px;font-weight:700;color:#0f172a;white-space:nowrap;">{{ $addon->lineTotal() > 0 ? '₱'.number_format($addon->lineTotal(), 2) : 'Included' }}</strong>
                </div>
            @endforeach
            @endif
            <div style="padding-top:9px;display:flex;flex-direction:column;gap:4px;font-size:12.5px;color:#334155;">
                <div style="display:flex;justify-content:space-between;">
                    <span>Subtotal</span>
                    <strong style="font-weight:600;color:#0f172a;">₱{{ number_format($subtotalBase, 2) }}</strong>
                </div>
                @if($promoDiscount > 0.009)
                    <div style="display:flex;justify-content:space-between;color:#047857;">
                        <span>Applied Promotion{{ $primary->discount_label ? ' (' . $primary->discount_label . ')' : '' }}</span>
                        <strong>−₱{{ number_format($promoDiscount, 2) }}</strong>
                    </div>
                @endif
                @if($taxExemption > 0.009)
                    <div style="display:flex;justify-content:space-between;color:#047857;">
                        <span>VAT Exemption</span>
                        <strong>−₱{{ number_format($taxExemption, 2) }}</strong>
                    </div>
                @elseif($vatWaived > 0.009)
                    <div style="display:flex;justify-content:space-between;color:#047857;">
                        <span>VAT Exemption (VAT-exclusive)</span>
                        <strong>₱{{ number_format($vatWaived, 2) }} waived</strong>
                    </div>
                @endif
                @if($statutoryDiscount > 0.009)
                    <div style="display:flex;justify-content:space-between;color:#047857;">
                        <span>Approved Statutory Discount</span>
                        <strong>−₱{{ number_format($statutoryDiscount, 2) }}</strong>
                    </div>
                @endif
                @if($vatExemptSales > 0.009)
                    <div style="display:flex;justify-content:space-between;">
                        <span>VAT-Exempt Sales</span>
                        <strong style="font-weight:600;color:#0f172a;">₱{{ number_format($vatExemptSales, 2) }}</strong>
                    </div>
                @endif
                @if($modFee > 0.009)
                    <div style="display:flex;justify-content:space-between;">
                        <span>Modification Fee</span>
                        <strong style="font-weight:600;color:#0f172a;">₱{{ number_format($modFee, 2) }}</strong>
                    </div>
                @endif
                @if($reschedFee > 0.009)
                    <div style="display:flex;justify-content:space-between;">
                        <span>Rescheduling Fee</span>
                        <strong style="font-weight:600;color:#0f172a;">₱{{ number_format($reschedFee, 2) }}</strong>
                    </div>
                @endif
                @if($taxAmt > 0.009)
                    <div style="display:flex;justify-content:space-between;">
                        <span>VATable Sales</span>
                        <strong style="font-weight:600;color:#0f172a;">₱{{ number_format($taxableAmt, 2) }}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;">
                        <span>VAT ({{ $taxRateLabel }}%){{ $taxIncludedLabel }}</span>
                        <strong style="font-weight:600;color:#0f172a;">₱{{ number_format($taxAmt, 2) }}</strong>
                    </div>
                @endif
                <div style="display:flex;justify-content:space-between;padding-top:4px;border-top:1px solid rgba(148,163,184,0.22);font-size:14px;">
                    <strong style="color:#0f172a;">Booking Total</strong>
                    <strong style="color:#0f172a;">₱{{ number_format($bookingTotal, 2) }}</strong>
                </div>
                <div style="display:flex;justify-content:space-between;color:#047857;font-weight:700;">
                    <span>Total Verified Payments</span>
                    <span>₱{{ number_format($verifiedPayments, 2) }}</span>
                </div>
                @if($completedRefunds > 0.009)
                    <div style="display:flex;justify-content:space-between;color:#334155;font-weight:700;">
                        <span>Completed Refunds</span>
                        <span>−₱{{ number_format($completedRefunds, 2) }}</span>
                    </div>
                @endif
                <div style="display:flex;justify-content:space-between;font-size:14.5px;font-weight:800;color:{{ $remainingBalance > 0.009 ? '#b45309' : '#047857' }};">
                    <span>Remaining Balance</span>
                    <span>₱{{ number_format($remainingBalance, 2) }}</span>
                </div>
                @if($overpayment > 0.009)
                    <div style="display:flex;justify-content:space-between;font-weight:800;color:#3730a3;">
                        <span>Overpayment</span>
                        <span>₱{{ number_format($overpayment, 2) }}</span>
                    </div>
                @endif
                @if(!empty($pendingDiscounts))
                    <div style="margin-top:6px;padding:8px 10px;border-radius:10px;border:1px solid #fde68a;background:#fffbeb;font-size:11.5px;color:#78350f;">
                        <div style="font-weight:800;color:#92400e;">Pending Discount (Under Review — Not Yet Applied)</div>
                        @foreach($pendingDiscounts as $pd)
                            @php
                                $pdSavings = isset($pd['additional_savings_centavos']) && $pd['additional_savings_centavos'] !== null
                                    ? round(((int) $pd['additional_savings_centavos']) / 100, 2)
                                    : null;
                                $pdClaim = isset($pd['claim_id']) ? $confirmClaimsById->get((int) $pd['claim_id']) : null;
                                $pdGuestRow = isset($pd['guest_id']) ? $confirmGuestsById->get((int) $pd['guest_id']) : null;
                                $pdBooking = isset($pd['booking_id']) ? $bookingsById->get((int) $pd['booking_id']) : null;
                                $pdTitle = $pdClaim ? ($pdClaim->discount_name . ' (' . $pdClaim->formattedValue() . ')') : ('Pending Discount Claim #' . ($pd['claim_id'] ?? ''));
                                $pdMeta = array_filter([
                                    $pdGuestRow ? $pdGuestRow['guest']->fullName() : ($pdClaim?->holder_name ?: null),
                                    $pdBooking ? $unitNameFor($pdBooking) : null,
                                ]);
                            @endphp
                            <div style="display:flex;justify-content:space-between;gap:8px;margin-top:3px;">
                                <span>{{ $pdTitle }}@if(!empty($pdMeta)) · {{ implode(' · ', $pdMeta) }}@endif</span>
                                <strong style="color:#92400e;text-align:right;">{{ $pdSavings !== null ? 'Est. −₱'.number_format($pdSavings, 2) : 'Under review — amount to be determined upon verification' }}</strong>
                            </div>
                        @endforeach
                        <div style="margin-top:4px;font-size:11px;color:#92400e;">
                            Projected Remaining Balance After Approval: <strong>{{ $projectedBalance !== null ? '₱'.number_format($projectedBalance, 2) : 'To be determined after verification' }}</strong>
                        </div>
                    </div>
                @endif
            </div>
        </div>

        @if($confirmGuestsWithUnit->isNotEmpty())
            <div style="margin-top:12px;padding:10px 12px;border-radius:10px;border:1px solid #e2e8f0;background:#f8fafc;">
                <div style="font-size:11.5px;font-weight:800;color:#0f172a;text-transform:uppercase;letter-spacing:.04em;margin-bottom:6px;">
                    Registered Guest List ({{ $confirmGuestsWithUnit->count() }})
                </div>
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:6px;font-size:12px;">
                    @foreach($confirmGuestsWithUnit as $gIdx => $gRow)
                        @php
                            $cg = $gRow['guest'];
                            $cgClaim = $cg->discountClaim;
                            $cgClaimStatus = $cgClaim ? strtolower((string) $cgClaim->status) : null;
                            $cgClaimAmt = $cgClaim ? round((float) ($cgClaim->computed_amount ?? 0), 2) : 0.0;
                        @endphp
                        <div style="padding:6px 8px;border-radius:8px;background:#fff;border:1px solid #e2e8f0;">
                            <div style="font-weight:700;color:#0f172a;">
                                #{{ $gIdx + 1 }} {{ $cg->fullName() }}
                                @if($cg->is_primary)
                                    <span style="font-size:10px;background:#e0f2fe;color:#0369a1;padding:1px 5px;border-radius:999px;font-weight:700;">Holder</span>
                                @endif
                            </div>
                            <div style="font-size:11px;color:#0369a1;font-weight:700;">{{ $gRow['unit_label'] }}</div>
                            <div style="font-size:11px;color:#64748b;">
                                {{ $cg->age !== null ? $cg->age . ' yrs · ' : '' }}{{ $cg->categoryLabel() }}
                                @if($cgClaim)
                                    @if($cgClaimStatus === 'approved')
                                        · <strong style="color:#047857;">{{ $cgClaim->discount_name }} (Approved{{ $cgClaimAmt > 0.009 ? ' −₱'.number_format($cgClaimAmt, 2) : '' }})</strong>
                                    @elseif($cgClaimStatus === 'pending')
                                        · <strong style="color:#92400e;">{{ $cgClaim->discount_name }} (Pending Discount · Under Review)</strong>
                                    @else
                                        · <strong style="color:#991b1b;">{{ $cgClaim->discount_name }} (Declined)</strong>
                                    @endif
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
                <i class="bi bi-receipt" style="font-size:15px;margin:0;display:inline;color:inherit;"></i> Open Printable Summary &amp; Receipt
            </a>
        </div>
    </article>
</div>
@endif
