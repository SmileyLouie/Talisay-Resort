@php
    /** @var array|null $breakdown */
    $breakdown = $breakdown
        ?? ($booking->price_breakdown ?? null)
        ?? null;
    if ($breakdown instanceof \App\Support\Pricing\PriceBreakdown) {
        $breakdown = $breakdown->toArray();
    }
    $lines = collect($breakdown['lines'] ?? [])->reject(fn ($line) => ($line['item_category'] ?? '') === 'tax');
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
@endphp

<section class="price-breakdown rpt-panel" style="margin-bottom:1rem;">
    <div class="rpt-panel-head">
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
        <table class="table-clean" style="margin:0;">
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
                        <td class="text-end">{{ rtrim(rtrim(number_format((float) ($line['quantity'] ?? 1), 2), '0'), '.') }}</td>
                        <td class="text-end">₱{{ number_format((float) ($line['unit_price'] ?? 0), 2) }}</td>
                        <td class="text-end">₱{{ number_format((float) ($line['line_subtotal'] ?? 0), 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="text-center text-slate-400">{{ __('No line items stored for this booking yet.') }}</td>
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
                    <td colspan="3" class="text-end">{{ __('Discount') }}</td>
                    <td class="text-end">-₱{{ number_format($discount, 2) }}</td>
                </tr>
                @endif
                @if(($tax['charges_guest_vat'] ?? false) && $taxAmount > 0)
                <tr>
                    <td colspan="3" class="text-end">{{ __('Taxable amount') }}</td>
                    <td class="text-end">₱{{ number_format($taxable, 2) }}</td>
                </tr>
                <tr>
                    <td colspan="3" class="text-end">
                        {{ $tax['name'] ?? 'VAT' }}
                        ({{ rtrim(rtrim(number_format((float) ($tax['rate'] ?? 0), 2), '0'), '.') }}%)
                        @if(($tax['pricing_method'] ?? '') === 'inclusive')
                            <span class="res-note">{{ __('included') }}</span>
                        @endif
                    </td>
                    <td class="text-end">₱{{ number_format($taxAmount, 2) }}</td>
                </tr>
                @endif
                <tr class="fw-bold">
                    <td colspan="3" class="text-end">{{ __('Total amount') }}</td>
                    <td class="text-end">₱{{ number_format($grand, 2) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>

    @if($showPayment)
    <div class="unit-stats dash-stats" style="margin:1rem;margin-top:.75rem;">
        <div>
            <span>{{ __('Amount due now') }}</span>
            <strong>₱{{ number_format($dueNow, 2) }}</strong>
            @if(!empty($paymentSummary['payment_plan']) && $paymentSummary['payment_plan'] === 'down')
                <em>{{ __('Down payment') }} {{ (int) ($paymentSummary['down_payment_percent'] ?? 0) }}%</em>
            @else
                <em>{{ __('Full amount') }}</em>
            @endif
        </div>
        <div>
            <span>{{ __('Amount paid') }}</span>
            <strong class="{{ $paid > 0 ? 'is-good' : '' }}">₱{{ number_format($paid, 2) }}</strong>
            <em>{{ ucfirst((string) ($booking->payment?->status ?? 'pending')) }}</em>
        </div>
        <div>
            <span>{{ __('Remaining balance') }}</span>
            <strong class="{{ $balance > 0 ? 'is-warn' : 'is-good' }}">₱{{ number_format($balance, 2) }}</strong>
            <em>{{ $booking->payment?->gateway ? strtoupper($booking->payment->gateway) : __('—') }}</em>
        </div>
    </div>
    @endif
</section>
