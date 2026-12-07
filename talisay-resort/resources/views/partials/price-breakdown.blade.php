@php
    /** @var array|null $breakdown */
    $breakdown = $breakdown
        ?? ($booking->price_breakdown ?? null)
        ?? null;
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
    $pbPlan = $paymentSummary['payment_plan'] ?? ($booking->payment?->metadata['payment_plan'] ?? null);
    $pbDownPct = (int) ($paymentSummary['down_payment_percent'] ?? ($booking->payment?->metadata['down_payment_percent'] ?? 50));

    if ($paid <= 0) {
        $paidStatusLabel = $pbIsCash ? __('Unpaid · pay at resort') : __('Unpaid');
    } elseif ($balance > 0) {
        $paidStatusLabel = __('Partially paid');
    } else {
        $paidStatusLabel = __('Fully paid');
    }
@endphp

<section class="price-breakdown rpt-panel" style="margin-bottom:1rem;">
    <div class="rpt-panel-head price-breakdown-head">
        <div>
            <h2 style="margin:0;font-size:1rem;">{{ $title }}</h2>
            @if($taxNote)
                <p style="margin:.25rem 0 0;font-size:.8rem;color:#64748b;">{{ $taxNote }}</p>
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
        <div class="unit-stats price-breakdown-stats">
            <div>
                <span>{{ __('Amount due now') }}</span>
                <strong>₱{{ number_format($dueNow, 2) }}</strong>
                @if($pbPlan === 'down')
                    <em>{{ $pbDownPct }}% {{ __('downpayment') }}</em>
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
                <span>{{ __('Remaining balance') }}</span>
                <strong class="{{ $balance > 0 ? 'is-warn' : 'is-good' }}">₱{{ number_format($balance, 2) }}</strong>
                <em>{{ $balance > 0 ? $pbMethod : __('Settled') }}</em>
            </div>
        </div>
    @endif
</section>