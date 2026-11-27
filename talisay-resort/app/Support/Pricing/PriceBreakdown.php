<?php

namespace App\Support\Pricing;

class PriceBreakdown
{
    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @param  array<string, mixed>  $tax
     * @param  array<string, mixed>  $payment
     */
    public function __construct(
        public readonly array $lines,
        public readonly float $subtotal,
        public readonly float $discount,
        public readonly float $taxable,
        public readonly float $taxAmount,
        public readonly float $fees,
        public readonly float $grandTotal,
        public readonly array $tax,
        public readonly array $payment,
        public readonly string $taxNote,
    ) {}

    public function toArray(): array
    {
        return [
            'lines' => $this->lines,
            'subtotal' => $this->subtotal,
            'discount_amount' => $this->discount,
            'taxable_amount' => $this->taxable,
            'tax_amount' => $this->taxAmount,
            'fees' => $this->fees,
            'grand_total' => $this->grandTotal,
            'tax' => $this->tax,
            'payment' => $this->payment,
            'tax_note' => $this->taxNote,
        ];
    }

    public function snapshotColumns(): array
    {
        return [
            'subtotal_amount' => $this->subtotal,
            'discount_amount' => $this->discount,
            'taxable_amount' => $this->taxable,
            'tax_amount' => $this->taxAmount,
            'tax_registration_type' => $this->tax['registration_type'] ?? null,
            'tax_pricing_method' => $this->tax['pricing_method'] ?? null,
            'tax_rate_applied' => $this->tax['rate'] ?? null,
            'price_breakdown' => $this->toArray(),
            'total_amount' => $this->grandTotal,
        ];
    }
}
