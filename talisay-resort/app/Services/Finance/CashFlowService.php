<?php

namespace App\Services\Finance;

use App\Models\CashFlowEntry;
use App\Models\ExpenseRecord;
use App\Models\Payment;
use App\Models\RefundRequest;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CashFlowService
{
    public function recordInflow(array $data): CashFlowEntry
    {
        return $this->store(CashFlowEntry::DIRECTION_IN, $data);
    }

    public function recordOutflow(array $data): CashFlowEntry
    {
        return $this->store(CashFlowEntry::DIRECTION_OUT, $data);
    }

    /**
     * Avoid duplicate ledger rows for the same source document.
     */
    public function ensureFromPayment(Payment $payment, float $amount, string $description, string $category = 'booking_payment'): ?CashFlowEntry
    {
        if ($amount <= 0) {
            return null;
        }

        $existing = CashFlowEntry::query()
            ->where('source_type', 'payment')
            ->where('source_id', $payment->id)
            ->where('direction', CashFlowEntry::DIRECTION_IN)
            ->where('category', $category)
            ->first();
        if ($existing) {
            return $existing;
        }

        return $this->recordInflow([
            'entry_date' => optional($payment->paid_at)->toDateString() ?? now()->toDateString(),
            'category' => $category,
            'description' => $description,
            'amount' => $amount,
            'payment_method' => $payment->gateway,
            'source_type' => 'payment',
            'source_id' => $payment->id,
        ]);
    }

    public function ensureFromExpense(ExpenseRecord $expense): ?CashFlowEntry
    {
        if ($expense->status !== 'paid' || (float) $expense->amount <= 0) {
            return null;
        }

        $existing = CashFlowEntry::query()
            ->where('source_type', 'expense')
            ->where('source_id', $expense->id)
            ->first();
        if ($existing) {
            return $existing;
        }

        return $this->recordOutflow([
            'entry_date' => optional($expense->paid_at)->toDateString() ?? $expense->expense_date?->toDateString() ?? now()->toDateString(),
            'category' => $expense->category,
            'description' => $expense->description,
            'amount' => (float) $expense->amount,
            'payment_method' => $expense->payment_method,
            'source_type' => 'expense',
            'source_id' => $expense->id,
            'notes' => $expense->notes,
        ]);
    }

    public function ensureFromRefund(RefundRequest $refund): ?CashFlowEntry
    {
        if ($refund->status !== RefundRequest::STATUS_COMPLETED) {
            return null;
        }
        $amount = (float) ($refund->approved_amount ?? $refund->requested_amount);
        if ($amount <= 0) {
            return null;
        }

        $existing = CashFlowEntry::query()
            ->where('source_type', 'refund')
            ->where('source_id', $refund->id)
            ->first();
        if ($existing) {
            return $existing;
        }

        return $this->recordOutflow([
            'entry_date' => optional($refund->completed_at)->toDateString() ?? now()->toDateString(),
            'category' => 'refunds',
            'description' => 'Refund '.$refund->reference_no.' for booking '.$refund->booking?->reference_no,
            'amount' => $amount,
            'payment_method' => $refund->original_payment_method,
            'source_type' => 'refund',
            'source_id' => $refund->id,
        ]);
    }

    /**
     * @return array{opening: float, inflow: float, outflow: float, refunds: float, other_income: float, closing: float}
     */
    public function summary(?Carbon $from = null, ?Carbon $to = null): array
    {
        $openingQuery = CashFlowEntry::query();
        if ($from) {
            $openingQuery->whereDate('entry_date', '<', $from->toDateString());
        } else {
            $openingQuery->whereRaw('1 = 0');
        }
        $openingIn = (float) (clone $openingQuery)->where('direction', CashFlowEntry::DIRECTION_IN)->sum('amount');
        $openingOut = (float) (clone $openingQuery)->where('direction', CashFlowEntry::DIRECTION_OUT)->sum('amount');
        $opening = round($openingIn - $openingOut, 2);

        $period = CashFlowEntry::query();
        if ($from) {
            $period->whereDate('entry_date', '>=', $from->toDateString());
        }
        if ($to) {
            $period->whereDate('entry_date', '<=', $to->toDateString());
        }

        $inflow = round((float) (clone $period)->where('direction', CashFlowEntry::DIRECTION_IN)->sum('amount'), 2);
        $outflow = round((float) (clone $period)->where('direction', CashFlowEntry::DIRECTION_OUT)->sum('amount'), 2);
        $refunds = round((float) (clone $period)->where('direction', CashFlowEntry::DIRECTION_OUT)->where('category', 'refunds')->sum('amount'), 2);
        $otherIncome = round((float) (clone $period)->where('direction', CashFlowEntry::DIRECTION_IN)->where('category', 'other_income')->sum('amount'), 2);
        $bookingIn = round((float) (clone $period)->where('direction', CashFlowEntry::DIRECTION_IN)->whereIn('category', ['booking_payment', 'balance_payment', 'extension_payment'])->sum('amount'), 2);

        return [
            'opening' => $opening,
            'inflow' => $inflow,
            'booking_payments' => $bookingIn,
            'other_income' => $otherIncome,
            'outflow' => $outflow,
            'refunds' => $refunds,
            'expenses' => round($outflow - $refunds, 2),
            'closing' => round($opening + $inflow - $outflow, 2),
        ];
    }

    private function store(string $direction, array $data): CashFlowEntry
    {
        return DB::transaction(function () use ($direction, $data) {
            return CashFlowEntry::create([
                'reference_no' => CashFlowEntry::generateReference(),
                'entry_date' => $data['entry_date'] ?? now()->toDateString(),
                'direction' => $direction,
                'category' => $data['category'] ?? 'other',
                'description' => $data['description'] ?? 'Cash movement',
                'amount' => round((float) ($data['amount'] ?? 0), 2),
                'payment_method' => $data['payment_method'] ?? null,
                'source_type' => $data['source_type'] ?? 'manual',
                'source_id' => $data['source_id'] ?? null,
                'recorded_by' => $data['recorded_by'] ?? Auth::id(),
                'notes' => $data['notes'] ?? null,
            ]);
        });
    }
}
