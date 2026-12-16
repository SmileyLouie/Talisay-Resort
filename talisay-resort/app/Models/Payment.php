<?php

// ============================================================
// Payment.php — Eloquent Model for the 'payments' Table
// ============================================================
// Tracks all payment transactions linked to bookings.
// Supports multiple gateways: Stripe (online) and manual (cash/GCash).
// Statuses: pending, success, failed, refunded.
// ============================================================

namespace App\Models;

// Import Fillable attribute for mass-assignment protection
use Illuminate\Database\Eloquent\Attributes\Fillable;

// Import HasFactory for testing and seeding
use Illuminate\Database\Eloquent\Factories\HasFactory;

// Import base Eloquent Model
use Illuminate\Database\Eloquent\Model;

// Declare mass-assignable columns (protects against mass-assignment attacks)
#[Fillable([
    'booking_id',          // FK — the booking this payment is for
    'amount',              // Amount paid in Philippine Pesos
    'gateway',             // Payment method: 'gcash', 'paypal', 'card', 'cash', etc.
    'payment_channel',     // 'gcash', 'paypal', 'card', 'cash'
    'transaction_id',      // Reference number (nullable)
    'paypal_order_id',     // PayPal Order ID (nullable)
    'card_last_four',      // Last 4 digits of card (nullable)
    'is_cash_on_arrival',  // Boolean flag for cash payments
    'status',              // Payment lifecycle: pending|success|failed|refunded
    'paid_at',             // When the resort confirmed the money (set automatically on success)
    'proof_path',          // Storage path to uploaded payment proof image (for manual payments)
    'metadata',            // JSON blob for extra data
])]

/**
 * Class Payment
 *
 * Represents a single payment transaction for a resort booking.
 *
 * @property int         $id             Auto-incrementing primary key
 * @property int         $booking_id     FK to the associated booking
 * @property float       $amount         Amount paid in PHP
 * @property string      $gateway        'stripe' or 'manual'
 * @property string|null $transaction_id External transaction identifier
 * @property string      $status         Payment status: pending|success|failed|refunded
 * @property string|null $proof_path     Path to proof-of-payment image for manual payments
 * @property array|null  $metadata       Additional payment metadata (JSON)
 */
class Payment extends Model
{
    // Enable factory support for generating test/seed data
    use HasFactory;

    /**
     * Define column type casts for automatic transformation.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Cast amount to 2-decimal-place float to prevent floating-point errors
            'amount'   => 'decimal:2',

            // Cast metadata JSON string to PHP array automatically
            // Allows: $payment->metadata['currency'] or $payment->metadata['paid_at']
            'metadata'            => 'array',
            'is_cash_on_arrival'  => 'boolean',
            'paid_at'             => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $payment) {
            if ($payment->status === 'success' && ! $payment->paid_at && ($payment->isDirty('status') || ! $payment->exists)) {
                $payment->paid_at = now();
            } elseif ($payment->status === 'pending' && $payment->isDirty('status')) {
                $payment->paid_at = null;
            }
        });
    }

    // ──────────────────────────────────────────────────────────
    // RELATIONSHIPS
    // ──────────────────────────────────────────────────────────

    /**
     * The booking that this payment is associated with (many-to-one).
     * Foreign key: payments.booking_id → bookings.id
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function booking()
    {
        // Each payment record belongs to exactly one booking.
        return $this->belongsTo(Booking::class);
    }

    public function guestReference(): ?string
    {
        $reference = trim((string) $this->transaction_id);
        if ($reference !== '' && ! preg_match('/^(TXN|CASH|MNL)-/', $reference)) {
            return $reference;
        }

        $metaRef = trim((string) ($this->metadata['guest_reference'] ?? ''));

        return $metaRef !== '' ? $metaRef : null;
    }

    public function proofUrl(): ?string
    {
        if (!$this->proof_path) {
            return null;
        }

        return '/storage/' . ltrim($this->proof_path, '/');
    }

    // ──────────────────────────────────────────────────────────
    // QUERY SCOPES
    // ──────────────────────────────────────────────────────────

    /**
     * Scope: Filter payments with 'success' status.
     * Used for revenue calculations and completed transaction reports.
     *
     * @param  \Illuminate\Database\Eloquent\Builder $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeSuccessful($query)
    {
        // Add WHERE status = 'success' to filter only confirmed payments
        return $query->where('status', 'success');
    }

    /**
     * Scope: Filter payments with 'refunded' status.
     * Used for tracking cancelled bookings that received refunds.
     *
     * @param  \Illuminate\Database\Eloquent\Builder $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeRefunded($query)
    {
        // Add WHERE status = 'refunded' to filter refunded payment records
        return $query->where('status', 'refunded');
    }

    /**
     * Payments for the other rooms and cottages booked in the same checkout.
     * The first booking's payment collects the money for all of them.
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public function groupPayments()
    {
        $ids = array_map('intval', (array) ($this->metadata['group_payment_ids'] ?? []));
        if ($ids !== []) {
            return static::with('booking')->whereIn('id', $ids)->orderBy('id')->get();
        }

        if ($this->booking && $this->booking->group_reference_no && $this->booking->isGroupLead()) {
            $siblingBookingIds = Booking::where('group_reference_no', $this->booking->group_reference_no)
                ->whereKeyNot($this->booking_id)
                ->pluck('id')
                ->all();
            if ($siblingBookingIds !== []) {
                return static::with('booking')->whereIn('booking_id', $siblingBookingIds)->orderBy('id')->get();
            }
        }

        return collect();
    }

    /** The payment that collects the money for this one, when it was booked together with others. */
    public function leadPayment(): ?self
    {
        $leadId = (int) ($this->metadata['paid_with'] ?? 0);

        return $leadId > 0 ? static::with('booking')->find($leadId) : null;
    }

    /** Where the guest should pay: the lead payment while it is still waiting, otherwise this one. */
    public function payer(): self
    {
        $lead = $this->leadPayment();
        if ($lead && $this->status === 'pending' && $lead->status === 'pending' && $lead->booking?->status === Booking::STATUS_PENDING) {
            return $lead;
        }

        return $this;
    }

    /**
     * Exclude secondary sibling payments of a multi-unit group so /payments lists
     * ONE unified payment row per multi-room/cottage booking.
     */
    public function scopeLeadOnly($query)
    {
        return $query
            ->where(function ($q) {
                $q->whereNull('metadata')
                  ->orWhere('metadata', 'not like', '%"paid_with":%');
            })
            ->whereHas('booking', fn ($bq) => $bq->leadOnly());
    }

    /** Combined verified money collected across lead + sibling payments in a multi-unit group. */
    public function groupAmountCollected(): float
    {
        $payer = $this->leadPayment() ?? $this;
        $leadCancelled = $payer->booking && $payer->booking->status === Booking::STATUS_CANCELLED;
        $total = $payer->amountCollected();
        foreach ($payer->groupPayments() as $other) {
            if ($other->booking && ($leadCancelled || $other->booking->status !== Booking::STATUS_CANCELLED)) {
                $total += $other->amountCollected();
            }
        }

        return round($total, 2);
    }

    /** Combined money already refunded across lead + sibling payments in a multi-unit group. */
    public function groupAmountRefunded(): float
    {
        $payer = $this->leadPayment() ?? $this;
        $total = $payer->amountRefunded();
        foreach ($payer->groupPayments() as $other) {
            $total += $other->amountRefunded();
        }

        return round($total, 2);
    }

    /** Combined remaining refundable balance across lead + sibling payments. */
    public function groupRefundableBalance(): float
    {
        return max(0.0, round($this->groupAmountCollected() - $this->groupAmountRefunded(), 2));
    }

    /** Combined suggested refund amount across lead + sibling payments. */
    public function groupSuggestedRefund(): float
    {
        $payer = $this->leadPayment() ?? $this;
        $siblings = $payer->groupPayments();
        if ($siblings->isEmpty()) {
            return $payer->suggestedRefund();
        }

        $state = $payer->refundState();
        if ($state === 'due') {
            $metaDue = round((float) ($payer->metadata['group_refund_amount'] ?? 0), 2);
            if ($metaDue > 0) {
                return min($metaDue, $payer->groupRefundableBalance());
            }
            $sumDue = round((float) ($payer->metadata['refund_amount'] ?? 0), 2);
            foreach ($siblings as $other) {
                $sumDue += round((float) ($other->metadata['refund_amount'] ?? 0), 2);
            }
            return min(round($sumDue, 2), $payer->groupRefundableBalance());
        }

        if ($state === 'available') {
            return $payer->groupRefundableBalance();
        }

        return 0.0;
    }

    /** Combined stay total across all units in this payment's booking group. */
    public function groupStayTotal(): float
    {
        if (! $this->booking) {
            return round((float) $this->amount, 2);
        }

        return $this->booking->groupTotalAmount();
    }

    /** Combined remaining balance due across all units in this payment's booking group. */
    public function groupBalanceDue(): float
    {
        if (! $this->booking) {
            return 0.0;
        }

        return $this->booking->groupBalanceDue();
    }

    /** The amount the guest is charged now: this payment plus the open payments booked with it. */
    public function chargeAmount(): float
    {
        $total = (float) $this->amount;
        foreach ($this->groupPayments() as $other) {
            if ($other->status !== 'failed' && $other->booking && $other->booking->status !== Booking::STATUS_CANCELLED) {
                $total += (float) $other->amount;
            }
        }

        return round($total, 2);
    }

    /** Cash / cash-on-arrival — the invoice amount is never treated as collected by itself. */
    public function isCashStyle(): bool
    {
        return (bool) $this->is_cash_on_arrival || PaymentMethod::isCash($this->gateway);
    }

    /**
     * Money the resort has actually verified as collected (never the unpaid booking total).
     */
    public function amountCollected(): float
    {
        $meta = is_array($this->metadata) ? $this->metadata : [];
        $cashSum = round(collect($meta['cash_collections'] ?? [])->sum(fn ($row) => (float) ($row['amount'] ?? 0)), 2);
        $balanceSum = round(collect($meta['balance_payments'] ?? [])->sum(fn ($row) => (float) ($row['amount'] ?? 0)), 2);

        // Explicit ledger wins when present (set by cash collection / settlement).
        if (array_key_exists('amount_collected', $meta) && is_numeric($meta['amount_collected'])) {
            $explicit = round(max(0, (float) $meta['amount_collected']), 2);
            // Declined online payments may be settled as "unpaid" while still holding a guest
            // receipt — keep the evidence path available for a discretionary refund.
            if ($explicit > 0 || ! ($this->status === 'failed' && ($this->proof_path || $this->guestReference()))) {
                return $explicit;
            }
        }

        if ($this->isCashStyle()) {
            // Cash: only recorded collections count — never the invoice `amount` alone.
            if ($cashSum + $balanceSum > 0) {
                return round($cashSum + $balanceSum, 2);
            }
            // Legacy cash that was collected at booking creation without a cash_collections row:
            // only accept paid_amount when cash_collected_at marks a real desk collection.
            if (! empty($meta['cash_collected_at']) && isset($meta['paid_amount']) && is_numeric($meta['paid_amount'])) {
                return round(max(0, (float) $meta['paid_amount']), 2);
            }

            return 0.0;
        }

        if (array_key_exists('paid_amount', $meta) && is_numeric($meta['paid_amount'])) {
            return round(max(0, (float) $meta['paid_amount']), 2);
        }

        if (in_array($this->status, ['success', 'refunded'], true)) {
            $refundedMeta = round((float) ($meta['refund_amount'] ?? 0), 2);
            // After a recorded refund, `amount` is the kept portion; restore original collected.
            if ($this->refundSent() || ($this->status === 'refunded' && $refundedMeta > 0)) {
                return round(max(0, (float) $this->amount + $refundedMeta), 2);
            }

            return round(max(0, (float) $this->amount), 2);
        }

        // Declined online payment that still has a guest receipt — money may have arrived.
        if ($this->status === 'failed' && ($this->proof_path || $this->guestReference())) {
            return round(max(0, (float) $this->amount), 2);
        }

        return round(max(0, $cashSum + $balanceSum), 2);
    }

    /** What the guest originally paid / what was collected (alias used across the app). */
    public function paidAmount(): float
    {
        return $this->amountCollected();
    }

    /** Money already returned to the guest (completed refund only). */
    public function amountRefunded(): float
    {
        $sent = $this->refundSent();
        if ($sent) {
            return round(max(0, (float) ($sent['amount'] ?? 0)), 2);
        }

        if ($this->status === 'refunded' && empty($this->metadata['refund_sent'])) {
            // Settled as fully refundable but not yet marked sent — nothing returned yet.
            return 0.0;
        }

        return 0.0;
    }

    /** Remaining amount that can still be refunded: collected − already refunded. */
    public function refundableBalance(): float
    {
        return max(0.0, round($this->amountCollected() - $this->amountRefunded(), 2));
    }

    /** @return array{amount: float, reference: ?string, note: ?string, by: ?string, by_id: ?int, at: string}|null */
    public function refundSent(): ?array
    {
        return $this->metadata['refund_sent'] ?? null;
    }

    /**
     * Where this payment stands on refunds:
     *  - 'sent'      the resort recorded returning money to the guest,
     *  - 'due'       the booking was cancelled and the policy owes the guest money,
     *  - 'available' the guest may have paid (declined with a receipt, or a cancelled stay
     *                the policy keeps), so staff can still return money if they choose,
     *  - null        nothing to refund (including unpaid cash on arrival).
     */
    public function refundState(): ?string
    {
        if ($this->refundSent()) {
            return 'sent';
        }

        // Never offer a refund when nothing was collected.
        if ($this->amountCollected() <= 0) {
            return null;
        }

        if ($this->status === 'failed') {
            return ($this->proof_path || $this->guestReference()) ? 'available' : null;
        }

        $cancelled = $this->booking && $this->booking->status === Booking::STATUS_CANCELLED;
        if ($cancelled && in_array($this->status, ['success', 'refunded'], true)) {
            $policyDue = round((float) ($this->metadata['refund_amount'] ?? 0), 2);
            if (($this->metadata['refund_rule'] ?? null) === 'unpaid') {
                return null;
            }

            return $policyDue > 0 ? 'due' : 'available';
        }

        if (in_array($this->status, ['success', 'refunded'], true)) {
            $overpaidDue = round((float) ($this->metadata['refund_amount'] ?? 0), 2);
            if ($overpaidDue > 0 && in_array($this->metadata['refund_reason'] ?? null, ['downgrade_auto', 'room_downgrade', 'stay_change_overpayment'], true)) {
                return 'due';
            }
        }

        return null;
    }

    public function suggestedRefund(): float
    {
        return match ($this->refundState()) {
            'due' => min(
                round((float) ($this->metadata['refund_amount'] ?? 0), 2),
                $this->refundableBalance()
            ),
            'available' => $this->status === 'failed' ? $this->refundableBalance() : 0.0,
            default => 0.0,
        };
    }

    /** @return array<int, array{amount: float, reference: ?string, remarks: ?string, by: ?string, by_id: ?int, at: string}> */
    public function cashCollections(): array
    {
        return $this->metadata['cash_collections'] ?? [];
    }

    /** @return array<int, array{amount: float, method: ?string, reference: ?string, by: ?string, at: string}> */
    public function balancePayments(): array
    {
        return $this->metadata['balance_payments'] ?? [];
    }

    /**
     * Money the resort received on this payment, each part on the day it came in:
     * the first payment when it was confirmed, then any balance collected later.
     *
     * @return array<int, array{0: \Carbon\Carbon, 1: float}>
     */
    public function receipts(): array
    {
        if ($this->status !== 'success') {
            return [];
        }

        $later = collect($this->balancePayments());
        $firstAt = ($this->paid_at ?? $this->created_at)->copy();
        $first = round((float) $this->amount - (float) $later->sum('amount'), 2);

        if ($first < 0) {
            return [[$firstAt, round((float) $this->amount, 2)]];
        }

        $rows = $first > 0 ? [[$firstAt, $first]] : [];
        foreach ($later as $part) {
            $rows[] = [\Carbon\Carbon::parse($part['at'])->timezone(config('app.timezone')), round((float) $part['amount'], 2)];
        }

        return $rows;
    }

    /**
     * Every receipt dated between $from and $to (either may be null for an open range).
     *
     * @return \Illuminate\Support\Collection<int, array{0: \Carbon\Carbon, 1: float}>
     */
    public static function receiptsBetween($from = null, $to = null)
    {
        return static::where('status', 'success')->get()
            ->flatMap(fn (self $payment) => $payment->receipts())
            ->filter(fn (array $row) => (! $from || $row[0]->gte($from)) && (! $to || $row[0]->lte($to)))
            ->values();
    }

    public static function revenueBetween($from = null, $to = null): float
    {
        return round(static::receiptsBetween($from, $to)->sum(fn (array $row) => $row[1]), 2);
    }

    /**
     * Money the resort has to return: full refunds plus partial refunds
     * recorded on a payment the resort still partly keeps.
     */
    public static function refundedTotal(): float
    {
        $full = (float) static::where('status', 'refunded')->sum('amount');
        $partial = (float) static::where('status', 'success')->get()
            ->sum(fn (self $payment) => (float) ($payment->metadata['refund_amount'] ?? 0));

        return round($full + $partial, 2);
    }

    /** Human-readable payment method name (e.g. "Cash", "GCash", "Credit/Debit Card"). */
    public function gatewayLabel(): string
    {
        $code = strtolower(trim((string) ($this->gateway ?: $this->payment_channel ?: '')));
        if ($code === '') {
            return '—';
        }

        $labels = PaymentMethod::labels();

        return $labels[$code] ?? \Illuminate\Support\Str::headline($code);
    }
}
