<?php

namespace App\Services\Pricing;

use App\Models\Booking;
use App\Models\BookingPriceBreakdown;
use App\Models\PaymentMethod;
use App\Models\TaxConfiguration;
use App\Services\Tax\TaxConfigurationService;
use App\Support\BookingRules;
use App\Support\Pricing\PriceBreakdown;

class PriceBreakdownService
{
    public function __construct(private TaxConfigurationService $taxes) {}

    /**
     * @param  array<int, array{
     *   key?: string,
     *   category: string,
     *   description: string,
     *   quantity?: float|int,
     *   unit_price: float|int,
     *   tax_class?: string
     * }>  $items
     * @param  array{amount?: float|int, percent?: float|int}|null  $discount
     * @param  array{payment_method?: string, payment_plan?: string, down_payment_percent?: int}|null  $payment
     * @param  TaxConfiguration|null  $config  Pass a frozen config for historical recalculation; null uses current.
     */
    public function calculate(array $items, ?array $discount = null, ?array $payment = null, ?TaxConfiguration $config = null): PriceBreakdown
    {
        $config ??= $this->taxes->current();
        $rate = max(0.0, (float) $config->vat_rate);
        $chargesVat = $config->chargesGuestVat();
        $inclusive = $config->pricing_method === TaxConfiguration::METHOD_INCLUSIVE;

        $prepared = [];
        $grossSubtotal = 0.0;

        foreach (array_values($items) as $index => $item) {
            $qty = round((float) ($item['quantity'] ?? 1), 2);
            $unit = round((float) ($item['unit_price'] ?? 0), 2);
            $line = round($qty * $unit, 2);
            $taxClass = $item['tax_class'] ?? 'standard';
            $prepared[] = [
                'item_key' => $item['key'] ?? ($item['category'].'_'.$index),
                'item_category' => $item['category'],
                'description' => $item['description'],
                'quantity' => $qty,
                'unit_price' => $unit,
                'line_subtotal' => $line,
                'tax_class' => $taxClass,
                'sort_order' => $index,
            ];
            $grossSubtotal = round($grossSubtotal + $line, 2);
        }

        $discountAmount = $this->resolveDiscount($grossSubtotal, $discount);
        $afterDiscount = max(0.0, round($grossSubtotal - $discountAmount, 2));

        // Allocate discount across lines by share of subtotal for tax base accuracy.
        $allocated = 0.0;
        $count = count($prepared);
        foreach ($prepared as $i => &$row) {
            if ($grossSubtotal <= 0 || $discountAmount <= 0) {
                $row['discount_amount'] = 0.0;
            } elseif ($i === $count - 1) {
                $row['discount_amount'] = round($discountAmount - $allocated, 2);
            } else {
                $share = round(($row['line_subtotal'] / $grossSubtotal) * $discountAmount, 2);
                $row['discount_amount'] = $share;
                $allocated = round($allocated + $share, 2);
            }
            $row['net_after_discount'] = max(0.0, round($row['line_subtotal'] - $row['discount_amount'], 2));
        }
        unset($row);

        $vatable = 0.0;
        $exempt = 0.0;
        $zeroRated = 0.0;
        $extractedVat = 0.0;
        $lines = [];

        foreach ($prepared as $row) {
            $net = $row['net_after_discount'];
            $taxType = 'none';
            $lineTax = 0.0;
            $taxable = 0.0;
            $lineTotal = $net;

            if ($chargesVat && $row['tax_class'] === 'standard') {
                $taxType = 'vat';
                if ($inclusive) {
                    $divisor = 1 + ($rate / 100);
                    $taxable = round($net / $divisor, 2);
                    $lineTax = round($net - $taxable, 2);
                    $lineTotal = $net; // already includes VAT
                    $extractedVat = round($extractedVat + $lineTax, 2);
                } else {
                    $taxable = $net;
                    $lineTax = round($net * ($rate / 100), 2);
                    $lineTotal = round($net + $lineTax, 2);
                }
                $vatable = round($vatable + $taxable, 2);
            } elseif ($row['tax_class'] === 'exempt') {
                $taxType = 'exempt';
                $exempt = round($exempt + $net, 2);
            } elseif ($row['tax_class'] === 'zero_rated') {
                $taxType = 'zero_rated';
                $zeroRated = round($zeroRated + $net, 2);
            } else {
                // non-VAT resort or unclassified: guest tax = 0
                $taxType = $chargesVat ? 'none' : 'none';
            }

            $lines[] = [
                'item_key' => $row['item_key'],
                'item_category' => $row['item_category'],
                'description' => $row['description'],
                'quantity' => $row['quantity'],
                'unit_price' => $row['unit_price'],
                'line_subtotal' => $row['line_subtotal'],
                'discount_amount' => $row['discount_amount'],
                'taxable_amount' => $taxable,
                'tax_type' => $taxType,
                'tax_rate' => $taxType === 'vat' ? $rate : null,
                'tax_amount' => $lineTax,
                'line_total' => $lineTotal,
                'sort_order' => $row['sort_order'],
            ];
        }

        if ($chargesVat && ! $inclusive) {
            $taxAmount = round(array_sum(array_column($lines, 'tax_amount')), 2);
            $grandTotal = round($afterDiscount + $taxAmount, 2);
            $taxableAmount = $vatable;
        } elseif ($chargesVat && $inclusive) {
            $taxAmount = $extractedVat;
            $grandTotal = $afterDiscount;
            $taxableAmount = $vatable;
        } else {
            $taxAmount = 0.0;
            $grandTotal = $afterDiscount;
            $taxableAmount = 0.0;
        }

        $paymentSummary = $this->paymentSummary($grandTotal, $payment ?? []);

        $taxNote = $this->taxNote($config, $chargesVat, $inclusive, $rate);

        return new PriceBreakdown(
            lines: $lines,
            subtotal: $grossSubtotal,
            discount: $discountAmount,
            taxable: $taxableAmount,
            taxAmount: $taxAmount,
            fees: 0.0,
            grandTotal: $grandTotal,
            tax: [
                'name' => $config->tax_name,
                'registration_type' => $config->registration_type,
                'registration_label' => $config->registrationLabel(),
                'pricing_method' => $config->pricing_method,
                'rate' => $chargesVat ? $rate : 0.0,
                'charges_guest_vat' => $chargesVat,
                'vatable_sales' => $vatable,
                'exempt_sales' => $exempt,
                'zero_rated_sales' => $zeroRated,
                'business_name' => $config->business_name,
                'business_address' => $config->business_address,
                'tin' => $config->tin,
                'vatable_formula' => $chargesVat
                    ? ($inclusive ? 'Total ÷ '.number_format(1 + ($rate / 100), 2) : 'Subtotal after discount')
                    : null,
                'vat_formula' => $chargesVat
                    ? rtrim(rtrim(number_format($rate, 2), '0'), '.').'% of VATable Sales'
                    : null,
            ],
            payment: $paymentSummary,
            taxNote: $taxNote,
        );
    }

    /**
     * Persist line items for a booking (replaces prior lines for the same source).
     */
    public function persist(Booking $booking, PriceBreakdown $breakdown, string $sourceType = 'booking', ?int $sourceId = null): void
    {
        // Preserve an immutable 'original_booking' breakdown copy the first time this booking is persisted.
        if ($sourceType === 'booking' && $sourceId === null
            && ! BookingPriceBreakdown::query()->where('booking_id', $booking->id)->where('source_type', 'original_booking')->exists()) {
            $this->persist($booking, $breakdown, 'original_booking', null);
        }

        BookingPriceBreakdown::query()
            ->where('booking_id', $booking->id)
            ->where('source_type', $sourceType)
            ->when($sourceId !== null, fn ($q) => $q->where('source_id', $sourceId))
            ->when($sourceId === null && $sourceType === 'booking', fn ($q) => $q->whereNull('source_id'))
            ->delete();

        foreach ($breakdown->lines as $line) {
            BookingPriceBreakdown::create([
                'booking_id' => $booking->id,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'item_key' => $line['item_key'],
                'item_category' => $line['item_category'],
                'description' => $line['description'],
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'line_subtotal' => $line['line_subtotal'],
                'discount_amount' => $line['discount_amount'],
                'taxable_amount' => $line['taxable_amount'],
                'tax_type' => $line['tax_type'],
                'tax_rate' => $line['tax_rate'],
                'tax_amount' => $line['tax_amount'],
                'line_total' => $line['line_total'],
                'sort_order' => $line['sort_order'],
            ]);
        }

        // Tax summary row for exclusive VAT clarity on receipts (display helper, not double-counted in grand total).
        if (($breakdown->tax['charges_guest_vat'] ?? false) && $breakdown->taxAmount > 0) {
            BookingPriceBreakdown::create([
                'booking_id' => $booking->id,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'item_key' => 'tax_summary',
                'item_category' => 'tax',
                'description' => ($breakdown->tax['name'] ?? 'VAT')
                    .' ('.rtrim(rtrim(number_format((float) ($breakdown->tax['rate'] ?? 0), 2), '0'), '.').'%)',
                'quantity' => 1,
                'unit_price' => $breakdown->taxAmount,
                'line_subtotal' => $breakdown->taxAmount,
                'discount_amount' => 0,
                'taxable_amount' => $breakdown->taxable,
                'tax_type' => 'vat',
                'tax_rate' => $breakdown->tax['rate'] ?? null,
                'tax_amount' => $breakdown->taxAmount,
                'line_total' => $breakdown->taxAmount,
                'sort_order' => 900,
            ]);
        }
    }

    public function applySnapshot(Booking $booking, PriceBreakdown $breakdown): void
    {
        $booking->fill($breakdown->snapshotColumns());
        $booking->save();
    }

    /**
     * @param  array{amount?: float|int, percent?: float|int}|null  $discount
     */
    private function resolveDiscount(float $subtotal, ?array $discount): float
    {
        if (! $discount || $subtotal <= 0) {
            return 0.0;
        }
        if (isset($discount['type'], $discount['value'])) {
            if ($discount['type'] === 'fixed') {
                return min($subtotal, max(0.0, round((float) $discount['value'], 2)));
            }
            $pct = max(0.0, min(100.0, (float) $discount['value']));

            return round($subtotal * ($pct / 100), 2);
        }
        if (isset($discount['amount'])) {
            return min($subtotal, max(0.0, round((float) $discount['amount'], 2)));
        }
        if (isset($discount['percent'])) {
            $pct = max(0.0, min(100.0, (float) $discount['percent']));

            return round($subtotal * ($pct / 100), 2);
        }

        return 0.0;
    }

    /**
     * @param  array{payment_method?: string, payment_plan?: string, down_payment_percent?: int}  $payment
     * @return array<string, mixed>
     */
    private function paymentSummary(float $grandTotal, array $payment): array
    {
        $method = $payment['payment_method'] ?? 'cash';
        $category = isset($payment['booking_category']) ? (string) $payment['booking_category'] : null;
        $plan = 'full';
        if (BookingRules::downPaymentEnabled($category)
            && PaymentMethod::allowsDownPayment($method)
            && ($payment['payment_plan'] ?? 'full') === 'down') {
            $plan = 'down';
        }
        $percent = (int) ($payment['down_payment_percent'] ?? BookingRules::downPaymentPercentFor($category));
        $minDue = $plan === 'down' ? BookingRules::downPaymentDue($grandTotal, $percent) : $grandTotal;
        $due = $minDue;
        $customUsed = false;
        $effectivePercent = $percent;

        if ($plan === 'down'
            && BookingRules::downPaymentAllowCustom()
            && array_key_exists('custom_downpayment_amount', $payment)
            && $payment['custom_downpayment_amount'] !== null && $payment['custom_downpayment_amount'] !== '') {
            $custom = round((float) $payment['custom_downpayment_amount'], 2);
            if ($grandTotal > 0 && $custom < $minDue - 0.005) {
                throw new \App\Exceptions\BookingConflictException(
                    "Downpayment cannot be less than the {$percent}% minimum (₱" . number_format($minDue, 2) . ').'
                );
            }
            if ($grandTotal > 0 && $custom >= $grandTotal - 0.005) {
                if (! empty($payment['lock_downpayment_only'])) {
                    // Pending ID discount: keep at least 20% remaining balance so approval never needs a refund
                    $maxAllowed = max($minDue, round($grandTotal * 0.80, 2));
                    $due = min($custom, $maxAllowed);
                    $customUsed = abs($due - $minDue) > 0.005;
                    $effectivePercent = (int) round(($due / $grandTotal) * 100);
                } else {
                    $plan = 'full';
                    $due = $grandTotal;
                }
            } elseif ($custom > 0) {
                $due = min($grandTotal, $custom);
                $customUsed = abs($due - $minDue) > 0.005;
                $effectivePercent = $grandTotal > 0 ? (int) round(($due / $grandTotal) * 100) : $percent;
            }
        }

        $balance = max(0.0, round($grandTotal - $due, 2));

        return [
            'payment_plan' => $plan,
            'down_payment_percent' => $plan === 'down' ? $effectivePercent : null,
            'custom_downpayment' => $customUsed,
            'min_down_payment' => $plan === 'down' ? $minDue : null,
            'amount_due' => $due,
            'remaining_balance' => $balance,
            'grand_total' => $grandTotal,
        ];
    }

    private function taxNote(TaxConfiguration $config, bool $chargesVat, bool $inclusive, float $rate): string
    {
        if (! $chargesVat) {
            return 'This resort is '.$config->registrationLabel().'. No VAT is added to guest charges.';
        }

        $pct = rtrim(rtrim(number_format($rate, 2), '0'), '.');

        return $inclusive
            ? "Advertised prices include {$pct}% {$config->tax_name}. VAT is shown for transparency and is not added again."
            : "Advertised prices exclude {$pct}% {$config->tax_name}. VAT is calculated on the taxable amount.";
    }
}
