@php
    /** @var array|null $breakdown */
    $pbGroupSiblings = (isset($booking) && empty($singleUnitOnly) && method_exists($booking, 'groupSiblings'))
        ? $booking->groupSiblings()
        : (isset($booking) ? collect([$booking]) : collect());
    $pbIsMultiUnit = $pbGroupSiblings->count() > 1;

    $pbSynthesizeForBooking = function ($b) {
        $actLines = collect();
        $activitiesTotal = 0.0;
        foreach ($b->activities ?? [] as $act) {
            $actQty = max(1, (int) ($act->quantity ?? 1));
            $actUnit = (float) ($act->price ?? 0);
            $actSub = $act->lineTotal();
            $activitiesTotal += $actSub;
            $actLines->push([
                'description' => $act->title ?: __('Resort activity'),
                'quantity' => $actQty,
                'unit_price' => $actUnit,
                'line_subtotal' => $actSub,
            ]);
        }
        $bGrand = round((float) ($b->total_amount ?? 0), 2);
        $bDisc = round((float) ($b->discount_amount ?? 0), 2);
        $bSub = round($bGrand + $bDisc, 2);
        $stayAmount = max(0.0, round($bSub - $activitiesTotal, 2));

        $qty = $b->isHourly()
            ? max(1, (int) ($b->hours_count ?? 1))
            : max(1, (int) ($b->nights_count ?? 1));
        $isCottage = ! $b->isSpecialResort() && ($b->accommodationUnit?->unit_type === 'cottage');
        $unitSuffix = $b->isHourly()
            ? ($qty === 1 ? 'hour' : 'hours')
            : ($isCottage ? ($qty === 1 ? 'day' : 'days') : ($qty === 1 ? 'night' : 'nights'));

        $unitLine = collect();
        if ($stayAmount > 0 || $actLines->isEmpty()) {
            if ($b->isSpecialResort()) {
                $desc = __('Exclusive full-resort booking') . ' (' . $qty . ' ' . $unitSuffix . ')';
            } elseif ($b->accommodationUnit) {
                $unitLabel = $b->accommodationUnit->unit_number;
                if ($b->accommodationUnit->variant_label) {
                    $unitLabel .= ' · ' . $b->accommodationUnit->variant_label;
                }
                $desc = $unitLabel . ' — ' . $qty . ' ' . $unitSuffix;
            } else {
                $desc = __('Booking reservation') . ' (' . $qty . ' ' . $unitSuffix . ')';
            }
            $unitLine->push([
                'description' => $desc,
                'quantity' => $qty,
                'unit_price' => round($stayAmount / $qty, 2),
                'line_subtotal' => $stayAmount,
            ]);
        }

        return [
            'lines' => $unitLine->concat($actLines)->values(),
            'subtotal' => $bSub,
            'discount' => $bDisc,
            'grand' => $bGrand,
        ];
    };

    if (! isset($breakdown) && $pbGroupSiblings->isNotEmpty()) {
        $lines = collect();
        $subtotal = 0.0;
        $discount = 0.0;
        $taxable = 0.0;
        $taxAmount = 0.0;
        $grand = 0.0;
        $tax = [];
        $paymentSummary = [];
        $taxNote = null;

        foreach ($pbGroupSiblings as $sib) {
            $sb = $sib->price_breakdown ?? null;
            if ($sb instanceof \App\Support\Pricing\PriceBreakdown) {
                $sb = $sb->toArray();
            }
            $sLines = collect($sb['lines'] ?? [])->reject(fn($line) => ($line['item_category'] ?? '') === 'tax')->values();

            // Detect stale snapshot (e.g., room/cottage was changed or stay extended/rescheduled)
            $storedGrand = isset($sb['grand_total']) ? round((float) $sb['grand_total'], 2) : null;
            $liveGrand = round((float) ($sib->total_amount ?? 0), 2);
            $unitMismatch = false;
            if ($sib->accommodationUnit && $sLines->isNotEmpty()) {
                $firstDesc = (string) ($sLines->first()['description'] ?? '');
                if ($firstDesc !== '' && stripos($firstDesc, (string) $sib->accommodationUnit->unit_number) === false) {
                    $unitMismatch = true;
                }
            }
            $isStale = $sLines->isEmpty()
                || ($storedGrand !== null && abs($storedGrand - $liveGrand) > 0.05)
                || $unitMismatch;

            if ($isStale) {
                $synth = $pbSynthesizeForBooking($sib);
                $lines = $lines->concat($synth['lines']);
                $subtotal += $synth['subtotal'];
                $discount += $synth['discount'];
                $grand += $synth['grand'];
                $sRate = (float) ($sib->tax_rate_applied ?? ($sb['tax']['rate'] ?? 12)) ?: 12.0;
                $sMethod = (string) ($sib->tax_pricing_method ?? ($sb['tax']['pricing_method'] ?? 'inclusive'));
                if ($sMethod !== 'exclusive' && $synth['grand'] > 0) {
                    $sDiv = 1 + ($sRate / 100);
                    $sTaxable = round($synth['grand'] / $sDiv, 2);
                    $taxable += $sTaxable;
                    $taxAmount += round($synth['grand'] - $sTaxable, 2);
                } else {
                    $taxable += (float) ($sib->taxable_amount ?? 0);
                    $taxAmount += (float) ($sib->tax_amount ?? 0);
                }
            } else {
                // Ensure the first unit line includes its variant label for consistent display
                if ($sib->accommodationUnit && $sib->accommodationUnit->variant_label && $sLines->isNotEmpty()) {
                    $sLines = $sLines->map(function ($ln, $idx) use ($sib) {
                        if ($idx === 0 && isset($ln['description']) && stripos((string) $ln['description'], (string) $sib->accommodationUnit->variant_label) === false) {
                            $ln['description'] = str_replace(
                                $sib->accommodationUnit->unit_number,
                                $sib->accommodationUnit->unit_number . ' · ' . $sib->accommodationUnit->variant_label,
                                (string) $ln['description']
                            );
                        }
                        return $ln;
                    });
                }
                $lines = $lines->concat($sLines);
                $subtotal += (float) ($sb['subtotal'] ?? $sib->subtotal_amount ?? $sib->total_amount ?? 0);
                $discount += (float) ($sb['discount_amount'] ?? $sib->discount_amount ?? 0);
                $taxable += (float) ($sb['taxable_amount'] ?? $sib->taxable_amount ?? 0);
                $taxAmount += (float) ($sb['tax_amount'] ?? $sib->tax_amount ?? 0);
                $grand += (float) ($sb['grand_total'] ?? $sib->total_amount ?? 0);
            }

            if (empty($tax) && ! empty($sb['tax'])) {
                $tax = $sb['tax'];
            }
            if (empty($paymentSummary) && ! empty($sb['payment'])) {
                $paymentSummary = $sb['payment'];
            }
            if ($taxNote === null && ! empty($sb['tax_note'])) {
                $taxNote = $sb['tax_note'];
            }
        }
        $lines = $lines->values();
        $subtotal = round($subtotal, 2);
        $discount = round($discount, 2);
        $taxable = round($taxable, 2);
        $taxAmount = round($taxAmount, 2);
        $grand = round($grand, 2);

        // Final VAT sync guard: compute combined inclusive VAT directly from grand total so multi-unit totals match Receipt/Booking modal to the centavo
        $pbTaxMethod = (string) ($tax['pricing_method'] ?? $booking->tax_pricing_method ?? 'inclusive');
        if ($pbTaxMethod !== 'exclusive' && $grand > 0 && $taxAmount > 0) {
            $syncRate = (float) ($tax['rate'] ?? $booking->tax_rate_applied ?? 12) ?: 12.0;
            $taxable = round($grand / (1 + ($syncRate / 100)), 2);
            $taxAmount = round($grand - $taxable, 2);
        }
        if (empty($tax) && $taxAmount > 0) {
            $tax = [
                'charges_guest_vat' => true,
                'rate' => (float) ($booking->tax_rate_applied ?? 12) ?: 12.0,
                'name' => 'VAT',
                'pricing_method' => $pbTaxMethod ?: 'inclusive',
                'registration_label' => 'VAT registered',
            ];
        }

        if ($pbIsMultiUnit) {
            $paid = isset($amountPaid) ? (float) $amountPaid : (float) ($booking->payment?->groupAmountCollected() ?? $pbGroupSiblings->sum(fn($s) => $s->amountReceived()));
            $dueNow = isset($amountDue) ? (float) $amountDue : (float) ($booking->payment?->chargeAmount() ?? $grand);
            $balance = isset($remainingBalance) ? (float) $remainingBalance : (float) $booking->groupBalanceDue();
        } else {
            $paid = isset($amountPaid) ? (float) $amountPaid : (float) ($booking->amountReceived() ?? 0);
            $dueNow = isset($amountDue) ? (float) $amountDue : (float) ($booking->payment?->amount ?? $paymentSummary['amount_due'] ?? $grand);
            $balance = isset($remainingBalance) ? (float) $remainingBalance : max(0, round($grand - $paid, 2));
        }
    } else {
        if ($breakdown instanceof \App\Support\Pricing\PriceBreakdown) {
            $breakdown = $breakdown->toArray();
        }
        $lines = collect($breakdown['lines'] ?? [])->reject(fn($line) => ($line['item_category'] ?? '') === 'tax')->values();
        $tax = $breakdown['tax'] ?? [];
        $paymentSummary = $breakdown['payment'] ?? [];
        $taxNote = $breakdown['tax_note'] ?? null;
        $subtotal = (float) ($breakdown['subtotal'] ?? $booking->subtotal_amount ?? $booking->total_amount ?? 0);
        $discount = (float) ($breakdown['discount_amount'] ?? $booking->discount_amount ?? 0);
        $taxable = (float) ($breakdown['taxable_amount'] ?? $booking->taxable_amount ?? 0);
        $taxAmount = (float) ($breakdown['tax_amount'] ?? $booking->tax_amount ?? 0);
        $grand = (float) ($breakdown['grand_total'] ?? $booking->total_amount ?? 0);
        $paid = isset($amountPaid) ? (float) $amountPaid : (float) ($booking->amountReceived() ?? 0);
        $dueNow = isset($amountDue) ? (float) $amountDue : (float) ($paymentSummary['amount_due'] ?? $booking->payment?->amount ?? $grand);
        $balance = isset($remainingBalance) ? (float) $remainingBalance : max(0, round($grand - $paid, 2));
    }
    $showPayment = $showPayment ?? true;
    $title = $title ?? __('Price breakdown');

    if ($lines->isEmpty() && isset($booking)) {
        $synthesized = collect();
        $actLines = collect();
        $activitiesTotal = 0.0;
        foreach ($booking->activities ?? [] as $act) {
            $actQty = max(1, (int) ($act->quantity ?? 1));
            $actUnit = (float) ($act->price ?? 0);
            $actSub = $act->lineTotal();
            $activitiesTotal += $actSub;
            $actLines->push([
                'description' => $act->title ?: __('Resort activity'),
                'quantity' => $actQty,
                'unit_price' => $actUnit,
                'line_subtotal' => $actSub,
            ]);
        }

        $stayAmount = max(0.0, round($subtotal - $activitiesTotal, 2));
        if ($stayAmount > 0 || $actLines->isEmpty()) {
            $qty = $booking->isHourly()
                ? max(1, (int) ($booking->hours_count ?? 1))
                : max(1, (int) ($booking->nights_count ?? 1));
            $unitSuffix = $booking->isHourly()
                ? ($qty === 1 ? 'hour' : 'hours')
                : ($qty === 1 ? 'night' : 'nights');
            if ($booking->isSpecialResort()) {
                $desc = __('Exclusive full-resort booking') . ' (' . $qty . ' ' . $unitSuffix . ')';
            } elseif ($booking->accommodationUnit) {
                $unitLabel = $booking->accommodationUnit->unit_number;
                if ($booking->accommodationUnit->variant_label) {
                    $unitLabel .= ' · ' . $booking->accommodationUnit->variant_label;
                }
                $desc = $unitLabel . ' (' . $qty . ' ' . $unitSuffix . ')';
            } else {
                $desc = __('Booking reservation') . ' (' . $qty . ' ' . $unitSuffix . ')';
            }
            $synthesized->push([
                'description' => $desc,
                'quantity' => $qty,
                'unit_price' => round($stayAmount / $qty, 2),
                'line_subtotal' => $stayAmount,
            ]);
        }

        $lines = $synthesized->concat($actLines)->values();
    }

    if ($taxAmount <= 0 && empty($tax) && empty($booking->tax_registration_type) && $grand > 0) {
        $activeTax = \App\Models\TaxConfiguration::query()
            ->where('is_active', true)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
        if ($activeTax && $activeTax->chargesGuestVat()) {
            $fallbackRate = (float) $activeTax->vat_rate;
            $divisor = 1 + ($fallbackRate / 100);
            $taxable = round($grand / $divisor, 2);
            $taxAmount = round($grand - $taxable, 2);
            $tax = [
                'charges_guest_vat' => true,
                'rate' => $fallbackRate,
                'name' => $activeTax->tax_name ?: 'VAT',
                'pricing_method' => 'inclusive',
                'registration_label' => $activeTax->registrationLabel(),
            ];
        }
    }

    $pbMethod = $booking->payment?->gateway
        ? (\App\Models\PaymentMethod::lookup($booking->payment->gateway)?->name
            ?? (\App\Models\PaymentMethod::labels()[$booking->payment->gateway]
                ?? \Illuminate\Support\Str::headline((string) $booking->payment->gateway)))
        : '—';

    $pbIsCash = (bool) ($booking->payment?->isCashStyle() ?? false);
    $pbPayMeta = is_array($booking->payment?->metadata) ? $booking->payment->metadata : [];
    $pbPlan = $pbPayMeta['payment_plan'] ?? ($paymentSummary['payment_plan'] ?? null);
    $pbDownPct = (int) ($pbPayMeta['down_payment_percent'] ?? ($paymentSummary['down_payment_percent'] ?? 0));
    if ($pbDownPct <= 0 && $pbPlan === 'down' && $grand > 0 && $dueNow > 0 && $dueNow < $grand) {
        $pbDownPct = (int) round(($dueNow / $grand) * 100);
    }
    if ($pbDownPct <= 0) {
        $pbDownPct = 50;
    }

    if ($paid <= 0) {
        $paidStatusLabel = $pbIsCash ? __('Unpaid · pay at resort') : __('Unpaid');
    } elseif ($balance > 0) {
        $paidStatusLabel = __('Partially paid');
    } else {
        $paidStatusLabel = __('Fully paid');
    }
@endphp

<section class="price-breakdown rpt-panel">
    <div class="rpt-panel-head price-breakdown-head">
        <div>
            <h2>{{ $title }}</h2>
            @if($taxNote)
                <p>{{ $taxNote }}</p>
            @endif
        </div>
        @if(!empty($tax['registration_label']))
            <span class="rpt-chip">{{ $tax['registration_label'] }}</span>
        @endif
    </div>

    <div class="table-responsive">
        <table class="table-clean price-breakdown-table">
            <colgroup>
                <col class="col-desc">
                <col class="col-qty">
                <col class="col-unit">
                <col class="col-amount">
            </colgroup>
            <thead>
                <tr>
                    <th>{{ __('Description') }}</th>
                    <th class="text-end">{{ __('Qty') }}</th>
                    <th class="text-end">{{ __('Unit') }}</th>
                    <th class="text-end">{{ __('Amount') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($lines as $line)
                    <tr>
                        <td>{{ $line['description'] ?? '' }}</td>
                        <td class="text-end">
                            {{ rtrim(rtrim(number_format((float) ($line['quantity'] ?? 1), 2), '0'), '.') }}
                        </td>
                        <td class="text-end">₱{{ number_format((float) ($line['unit_price'] ?? 0), 2) }}</td>
                        <td class="text-end">₱{{ number_format((float) ($line['line_subtotal'] ?? 0), 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="text-center text-slate-400">{{ __('No charges recorded for this booking.') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" class="text-end">{{ __('Subtotal') }}</td>
                    <td class="text-end">₱{{ number_format($subtotal, 2) }}</td>
                </tr>
                @if($discount > 0)
                    <tr>
                        <td colspan="3" class="text-end">
                            {{ __('Discount') }}
                            @if(!empty($booking->discount_label))
                                <span class="res-note">({{ $booking->discount_label }})</span>
                            @endif
                        </td>
                        <td class="text-end">-₱{{ number_format($discount, 2) }}</td>
                    </tr>
                @endif
                @if(($tax['charges_guest_vat'] ?? false) && $taxAmount > 0)
                    @php
                        $pbRate = (float) ($tax['rate'] ?? 12);
                        $pbRateClean = rtrim(rtrim(number_format($pbRate, 2), '0'), '.');
                        $pbInclusive = ($tax['pricing_method'] ?? '') === 'inclusive';
                    @endphp
                    <tr>
                        <td colspan="3" class="text-end">
                            {{ __('VATable Sales') }}
                            <span
                                class="res-note">({{ $pbInclusive ? __('Total ÷ ') . number_format(1 + ($pbRate / 100), 2) : __('Subtotal') }})</span>
                        </td>
                        <td class="text-end">₱{{ number_format($taxable, 2) }}</td>
                    </tr>
                    <tr>
                        <td colspan="3" class="text-end">
                            {{ $tax['name'] ?? 'VAT' }}
                            ({{ $pbRateClean }}% {{ __('of VATable Sales') }})
                            @if($pbInclusive)
                                <span class="res-note">{{ __('included') }}</span>
                            @endif
                        </td>
                        <td class="text-end">₱{{ number_format($taxAmount, 2) }}</td>
                    </tr>
                @endif
                <tr class="pb-total-row">
                    <td colspan="3" class="text-end">{{ __('Total amount') }}</td>
                    <td class="text-end">₱{{ number_format($grand, 2) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>

    @if($showPayment)
        @php
            $pbIsDownPlan = $pbPlan === 'down' && $dueNow > 0 && $dueNow < $grand;
            $pbCheckInBalance = ($pbIsDownPlan && $paid <= 0)
                ? max(0.0, round($grand - $dueNow, 2))
                : $balance;
        @endphp
        <div class="unit-stats price-breakdown-stats">
            <div>
                <span>{{ $pbIsDownPlan ? __('Downpayment') . ' (' . $pbDownPct . '%)' : __('Amount due now') }}</span>
                <strong>₱{{ number_format($dueNow, 2) }}</strong>
                @if($pbIsDownPlan)
                    <em>{{ $paid >= $dueNow - 0.01 ? __('Paid') : ($pbIsCash ? __('Due at resort') : __('Due now')) }}</em>
                @elseif($pbIsCash)
                    <em>{{ __('Full amount · Cash on arrival') }}</em>
                @else
                    <em>{{ __('Full amount') }}</em>
                @endif
            </div>
            <div>
                <span>{{ __('Amount paid') }}</span>
                <strong class="{{ $paid > 0 ? 'is-good' : '' }}">₱{{ number_format($paid, 2) }}</strong>
                <em>{{ $paidStatusLabel }}</em>
            </div>
            <div>
                <span>{{ $pbIsDownPlan ? __('Balance at check-in') : __('Remaining balance') }}</span>
                <strong class="{{ $pbCheckInBalance > 0 ? 'is-warn' : 'is-good' }}">₱{{ number_format($pbCheckInBalance, 2) }}</strong>
                @if($pbIsDownPlan && $paid <= 0 && $balance > $pbCheckInBalance + 0.01)
                    <em>{{ __('Total unpaid') }} ₱{{ number_format($balance, 2) }}</em>
                @else
                    <em>{{ $pbCheckInBalance > 0 ? $pbMethod : __('Settled') }}</em>
                @endif
            </div>
        </div>
    @endif
</section>