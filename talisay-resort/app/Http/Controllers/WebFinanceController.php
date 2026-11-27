<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidBookingTransitionException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingPriceBreakdown;
use App\Models\CashFlowEntry;
use App\Models\ExpenseRecord;
use App\Models\Payment;
use App\Models\RefundRequest;
use App\Models\TaxConfiguration;
use App\Services\Finance\CashFlowService;
use App\Services\Finance\RefundRequestService;
use App\Services\Tax\TaxConfigurationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WebFinanceController extends Controller
{
    public function overview(Request $request, TaxConfigurationService $taxes)
    {
        $tab = in_array($request->get('tab'), ['tax', 'refunds'], true)
            ? $request->get('tab')
            : 'tax';

        [$from, $to, $period] = $this->resolveDates($request);

        $taxConfig = $taxes->current();
        $history = TaxConfiguration::query()->latest('id')->limit(20)->get();
        $itemOptions = [
            'accommodation' => 'Accommodation (rooms & cottages)',
            'activity' => 'Activities & packages',
            'fee' => 'Fees (extensions, early/late)',
            'extra_guest' => 'Additional guests',
            'service' => 'Additional services',
        ];

        $stats = [
            'total' => RefundRequest::count(),
            'pending' => RefundRequest::where('status', RefundRequest::STATUS_PENDING_REVIEW)->count(),
            'approved' => RefundRequest::where('status', RefundRequest::STATUS_APPROVED)->count(),
            'rejected' => RefundRequest::where('status', RefundRequest::STATUS_REJECTED)->count(),
            'completed' => RefundRequest::where('status', RefundRequest::STATUS_COMPLETED)->count(),
            'completed_amount' => (float) RefundRequest::where('status', RefundRequest::STATUS_COMPLETED)
                ->sum(DB::raw('COALESCE(approved_amount, requested_amount)')),
        ];

        $query = RefundRequest::query()->with(['booking', 'payment', 'reviewer', 'processor'])->latest('requested_at');
        if ($status = $request->get('status')) {
            $query->where('status', $status);
        }
        if ($from) {
            $query->whereDate('requested_at', '>=', $from);
        }
        if ($to) {
            $query->whereDate('requested_at', '<=', $to);
        }
        if ($search = trim((string) $request->get('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('reference_no', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhereHas('booking', fn ($b) => $b->where('reference_no', 'like', "%{$search}%"));
            });
        }
        $refunds = $query->paginate(20)->withQueryString();

        $eligiblePayments = Payment::query()
            ->with(['booking.user'])
            ->whereIn('status', ['success', 'failed', 'refunded'])
            ->latest()
            ->limit(80)
            ->get()
            ->filter(fn (Payment $p) => in_array($p->refundState(), ['due', 'available'], true) && $p->refundableBalance() > 0);

        return view('finance.hub', compact(
            'tab', 'taxConfig', 'history', 'itemOptions',
            'stats', 'refunds', 'from', 'to', 'period', 'eligiblePayments'
        ));
    }

    public function payments()
    {
        return redirect()->route('finance.overview', ['tab' => 'refunds']);
    }

    public function revenue()
    {
        return redirect()->route('finance.overview');
    }

    public function expenses()
    {
        return redirect()->route('finance.overview');
    }

    public function storeExpense()
    {
        return redirect()->route('finance.overview');
    }

    public function markExpensePaid()
    {
        return redirect()->route('finance.overview');
    }

    public function tax()
    {
        return redirect()->route('finance.overview', ['tab' => 'tax']);
    }

    public function saveTax(Request $request, TaxConfigurationService $taxes)
    {
        if (! $request->user()->isAdmin() && ! $request->user()->hasPermission('finance', 'manage_tax')) {
            abort(403, 'Only administrators can change tax configuration.');
        }

        $data = $request->validate([
            'tax_name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'registration_type' => ['required', 'in:vat,non_vat,other'],
            'vat_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'pricing_method' => ['required', 'in:inclusive,exclusive'],
            'effective_from' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
            'business_name' => ['nullable', 'string', 'max:180'],
            'business_address' => ['nullable', 'string', 'max:255'],
            'tin' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'taxable_items' => ['nullable', 'array'],
            'taxable_items.*' => ['string', 'max:40'],
            'exempt_items' => ['nullable', 'array'],
            'exempt_items.*' => ['string', 'max:40'],
            'zero_rated_items' => ['nullable', 'array'],
            'zero_rated_items.*' => ['string', 'max:40'],
        ]);

        if ($data['registration_type'] !== TaxConfiguration::TYPE_VAT) {
            $data['pricing_method'] = TaxConfiguration::METHOD_INCLUSIVE;
        }
        $data['is_active'] = $request->boolean('is_active', true);

        $taxes->save($data);

        return redirect()->route('finance.overview', ['tab' => 'tax'])->with('success', 'Tax settings saved. Past bookings keep their original tax snapshot.');
    }

    public function refunds(Request $request)
    {
        return redirect()->route('finance.overview', array_merge(
            ['tab' => 'refunds'],
            $request->only(['period', 'date_from', 'date_to', 'status', 'q'])
        ));
    }

    public function storeRefund(Request $request, RefundRequestService $refunds)
    {
        $user = $request->user();
        if (! $user->isAdmin()
            && ! $user->hasPermission('finance', 'request_refund')
            && ! $user->hasPermission('payments', 'refund')) {
            abort(403, 'You are not allowed to submit refund requests.');
        }

        $data = $request->validate([
            'payment_id' => ['required', 'exists:payments,id'],
            'requested_amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $payment = Payment::with('booking.user')->findOrFail($data['payment_id']);

        try {
            $refund = $refunds->submit($payment, (float) $data['requested_amount'], $data['reason'], $user);
        } catch (InvalidBookingTransitionException $e) {
            return back()->withErrors(['requested_amount' => $e->getMessage()])->withInput();
        }

        return redirect()->route('finance.refunds.show', $refund)->with('success', 'Refund request '.$refund->reference_no.' submitted.');
    }

    public function showRefund(RefundRequest $refund)
    {
        $refund->load(['booking.user', 'booking.accommodationUnit', 'payment', 'requester', 'reviewer', 'processor']);

        return view('finance.refund-show', compact('refund'));
    }

    public function approveRefund(Request $request, RefundRequest $refund, RefundRequestService $refunds)
    {
        $data = $request->validate([
            'approved_amount' => ['required', 'numeric', 'min:0.01'],
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $refunds->approve($refund, (float) $data['approved_amount'], $data['admin_notes'] ?? null, $request->user());
        } catch (InvalidBookingTransitionException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Refund approved. Complete processing to record the payout.');
    }

    public function rejectRefund(Request $request, RefundRequest $refund, RefundRequestService $refunds)
    {
        $data = $request->validate(['admin_notes' => ['nullable', 'string', 'max:1000']]);
        try {
            $refunds->reject($refund, $data['admin_notes'] ?? null, $request->user());
        } catch (InvalidBookingTransitionException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Refund request rejected.');
    }

    public function completeRefund(Request $request, RefundRequest $refund, RefundRequestService $refunds)
    {
        $data = $request->validate([
            'refund_reference' => ['nullable', 'string', 'max:100'],
            'refund_note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $refunds->complete(
                $refund,
                $data['refund_reference'] ?? null,
                $data['refund_note'] ?? null,
                $request->user()
            );
        } catch (InvalidBookingTransitionException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Refund completed and recorded in cash flow.');
    }

    public function cashFlow()
    {
        return redirect()->route('finance.overview');
    }

    public function storeCashFlow()
    {
        return redirect()->route('finance.overview');
    }

    public function reports()
    {
        return redirect()->route('finance.overview');
    }

    public function exportReport()
    {
        return redirect()->route('finance.overview');
    }

    public function invoices()
    {
        return redirect()->route('finance.overview');
    }

    public function settings()
    {
        return redirect()->route('finance.overview', ['tab' => 'tax']);
    }

    /** @return array{0:?string,1:?string,2:string} */
    private function resolveDates(Request $request): array
    {
        $period = $request->get('period', 'this_month');
        $today = now()->toDateString();

        return match ($period) {
            'today' => [$today, $today, $period],
            'yesterday' => [now()->subDay()->toDateString(), now()->subDay()->toDateString(), $period],
            'this_week' => [now()->startOfWeek()->toDateString(), $today, $period],
            'last_week' => [now()->subWeek()->startOfWeek()->toDateString(), now()->subWeek()->endOfWeek()->toDateString(), $period],
            'this_month' => [now()->startOfMonth()->toDateString(), $today, $period],
            'last_month' => [now()->subMonth()->startOfMonth()->toDateString(), now()->subMonth()->endOfMonth()->toDateString(), $period],
            'this_year' => [now()->startOfYear()->toDateString(), $today, $period],
            'custom' => [
                $request->get('date_from') ?: now()->startOfMonth()->toDateString(),
                $request->get('date_to') ?: $today,
                $period,
            ],
            default => [now()->startOfMonth()->toDateString(), $today, 'this_month'],
        };
    }

    private function collectedInRange(?string $from, ?string $to): float
    {
        $total = 0.0;
        $payments = Payment::query()
            ->whereIn('status', ['success', 'refunded'])
            ->get();

        foreach ($payments as $payment) {
            foreach ($payment->receipts() as [$date, $amount]) {
                $d = $date instanceof Carbon ? $date->toDateString() : Carbon::parse($date)->toDateString();
                if ($from && $d < $from) {
                    continue;
                }
                if ($to && $d > $to) {
                    continue;
                }
                $total += (float) $amount;
            }
        }

        return round($total, 2);
    }

    private function outstandingBalance(): float
    {
        return round((float) Booking::query()
            ->whereNotIn('status', [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED])
            ->with('payment')
            ->get()
            ->sum(fn (Booking $b) => max(0, $b->balanceDue())), 2);
    }

    private function revenueByUnitType(?string $from, ?string $to): array
    {
        $bookings = Booking::query()
            ->with('accommodationUnit')
            ->whereHas('payment', fn ($q) => $q->where('status', 'success'))
            ->when($from, fn ($q) => $q->whereDate('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('created_at', '<=', $to))
            ->get();

        $buckets = ['room' => 0.0, 'cottage' => 0.0, 'package' => 0.0, 'other' => 0.0];
        foreach ($bookings as $booking) {
            $type = $booking->accommodationUnit?->unit_type ?? 'other';
            if ($booking->booking_type === 'special_resort') {
                $type = 'package';
            }
            $paid = $booking->payment?->amountCollected() ?? 0;
            $buckets[$type] = ($buckets[$type] ?? 0) + $paid;
        }

        return array_map(fn ($v) => round($v, 2), $buckets);
    }

    private function dailyCollected(?string $from, ?string $to): array
    {
        $map = [];
        $payments = Payment::query()->whereIn('status', ['success', 'refunded'])->get();
        foreach ($payments as $payment) {
            foreach ($payment->receipts() as [$date, $amount]) {
                $d = $date instanceof Carbon ? $date->toDateString() : Carbon::parse($date)->toDateString();
                if ($from && $d < $from) {
                    continue;
                }
                if ($to && $d > $to) {
                    continue;
                }
                $map[$d] = ($map[$d] ?? 0) + (float) $amount;
            }
        }
        ksort($map);

        return $map;
    }

    private function buildReport(string $report, ?string $from, ?string $to, Request $request): array
    {
        $rangeLabel = ($from ?? '…').' to '.($to ?? '…');
        $generatedBy = auth()->user()->name ?? 'System';

        return match ($report) {
            'outstanding' => $this->reportOutstanding($from, $to, $rangeLabel, $generatedBy),
            'vat_tax' => $this->reportVat($from, $to, $rangeLabel, $generatedBy),
            'refunds' => $this->reportRefunds($from, $to, $rangeLabel, $generatedBy),
            'payment_methods' => $this->reportPaymentMethods($from, $to, $rangeLabel, $generatedBy),
            'expenses' => $this->reportExpenses($from, $to, $rangeLabel, $generatedBy),
            'cash_flow' => $this->reportCashFlow($from, $to, $rangeLabel, $generatedBy),
            'by_cottage' => $this->reportByUnit('cottage', $from, $to, $rangeLabel, $generatedBy),
            'by_room' => $this->reportByUnit('room', $from, $to, $rangeLabel, $generatedBy),
            'by_package' => $this->reportPackages($from, $to, $rangeLabel, $generatedBy),
            'services' => $this->reportServices($from, $to, $rangeLabel, $generatedBy),
            'profit_loss' => $this->reportProfitLoss($from, $to, $rangeLabel, $generatedBy),
            'booking_payments' => $this->reportBookingPayments($from, $to, $rangeLabel, $generatedBy),
            default => $this->reportRevenue($report, $from, $to, $rangeLabel, $generatedBy),
        };
    }

    private function reportRevenue(string $report, ?string $from, ?string $to, string $rangeLabel, string $generatedBy): array
    {
        $daily = $this->dailyCollected($from, $to);
        $rows = [];
        foreach ($daily as $date => $amount) {
            $rows[] = ['Date' => $date, 'Collected' => number_format($amount, 2, '.', '')];
        }
        $total = array_sum($daily);

        return [
            'title' => match ($report) {
                'weekly_revenue' => 'Weekly Revenue Report',
                'monthly_revenue' => 'Monthly Revenue Report',
                'annual_revenue' => 'Annual Revenue Report',
                default => 'Daily Revenue Report',
            },
            'range_label' => $rangeLabel,
            'generated_by' => $generatedBy,
            'summary' => [
                'Actual collected payments' => $total,
                'Confirmed booking value' => (float) Booking::query()
                    ->whereNotIn('status', [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED])
                    ->when($from, fn ($q) => $q->whereDate('created_at', '>=', $from))
                    ->when($to, fn ($q) => $q->whereDate('created_at', '<=', $to))
                    ->sum('total_amount'),
                'Outstanding balances' => $this->outstandingBalance(),
            ],
            'rows' => $rows,
        ];
    }

    private function reportOutstanding(?string $from, ?string $to, string $rangeLabel, string $generatedBy): array
    {
        $bookings = Booking::query()
            ->with(['user', 'payment', 'accommodationUnit'])
            ->whereNotIn('status', [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED])
            ->get()
            ->filter(fn (Booking $b) => $b->balanceDue() > 0);
        $rows = $bookings->map(fn (Booking $b) => [
            'Booking' => $b->reference_no,
            'Guest' => $b->user?->name ?? $b->guest_name_manual ?? 'Guest',
            'Total' => number_format((float) $b->total_amount, 2, '.', ''),
            'Collected' => number_format((float) ($b->payment?->amountCollected() ?? 0), 2, '.', ''),
            'Outstanding' => number_format($b->balanceDue(), 2, '.', ''),
            'Status' => $b->status,
        ])->values()->all();

        return [
            'title' => 'Outstanding Balance Report',
            'range_label' => $rangeLabel,
            'generated_by' => $generatedBy,
            'summary' => ['Total outstanding' => round($bookings->sum(fn ($b) => $b->balanceDue()), 2)],
            'rows' => $rows,
        ];
    }

    private function reportVat(?string $from, ?string $to, string $rangeLabel, string $generatedBy): array
    {
        $bookings = Booking::query()
            ->when($from, fn ($q) => $q->whereDate('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('created_at', '<=', $to))
            ->get();

        $taxable = (float) $bookings->sum('taxable_amount');
        $vat = (float) $bookings->sum('tax_amount');
        $exempt = (float) BookingPriceBreakdown::query()
            ->where('tax_type', 'exempt')
            ->whereIn('booking_id', $bookings->pluck('id'))
            ->sum('line_total');
        $zero = (float) BookingPriceBreakdown::query()
            ->where('tax_type', 'zero_rated')
            ->whereIn('booking_id', $bookings->pluck('id'))
            ->sum('line_total');

        $rows = $bookings->map(fn (Booking $b) => [
            'Date' => optional($b->created_at)->toDateString(),
            'Booking' => $b->reference_no,
            'Registration' => $b->tax_registration_type ?? 'n/a',
            'Taxable' => number_format((float) ($b->taxable_amount ?? 0), 2, '.', ''),
            'VAT' => number_format((float) ($b->tax_amount ?? 0), 2, '.', ''),
            'Total' => number_format((float) $b->total_amount, 2, '.', ''),
        ])->values()->all();

        return [
            'title' => 'VAT and Tax Summary Report',
            'range_label' => $rangeLabel,
            'generated_by' => $generatedBy,
            'summary' => [
                'Total taxable sales' => $taxable,
                'VAT collected / accounted' => $vat,
                'VAT-exempt sales' => $exempt,
                'Zero-rated sales' => $zero,
                'Total sales' => (float) $bookings->sum('total_amount'),
            ],
            'rows' => $rows,
        ];
    }

    private function reportRefunds(?string $from, ?string $to, string $rangeLabel, string $generatedBy): array
    {
        $items = RefundRequest::query()
            ->when($from, fn ($q) => $q->whereDate('requested_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('requested_at', '<=', $to))
            ->latest('requested_at')
            ->get();
        $rows = $items->map(fn (RefundRequest $r) => [
            'Refund ID' => $r->reference_no,
            'Customer' => $r->customer_name,
            'Requested' => number_format((float) $r->requested_amount, 2, '.', ''),
            'Approved' => number_format((float) ($r->approved_amount ?? 0), 2, '.', ''),
            'Status' => $r->statusLabel(),
            'Requested at' => optional($r->requested_at)->toDateTimeString(),
        ])->all();

        return [
            'title' => 'Refund Report',
            'range_label' => $rangeLabel,
            'generated_by' => $generatedBy,
            'summary' => [
                'Requests' => $items->count(),
                'Completed amount' => (float) $items->where('status', RefundRequest::STATUS_COMPLETED)
                    ->sum(fn ($r) => (float) ($r->approved_amount ?? $r->requested_amount)),
            ],
            'rows' => $rows,
        ];
    }

    private function reportPaymentMethods(?string $from, ?string $to, string $rangeLabel, string $generatedBy): array
    {
        $rows = [];
        $payments = Payment::query()->where('status', 'success')->get();
        $map = [];
        foreach ($payments as $payment) {
            foreach ($payment->receipts() as [$date, $amount]) {
                $d = $date instanceof Carbon ? $date->toDateString() : Carbon::parse($date)->toDateString();
                if ($from && $d < $from) {
                    continue;
                }
                if ($to && $d > $to) {
                    continue;
                }
                $gw = $payment->gateway ?: 'other';
                $map[$gw] = ($map[$gw] ?? 0) + (float) $amount;
            }
        }
        foreach ($map as $gw => $amt) {
            $rows[] = ['Payment method' => $gw, 'Collected' => number_format($amt, 2, '.', '')];
        }

        return [
            'title' => 'Payment Method Report',
            'range_label' => $rangeLabel,
            'generated_by' => $generatedBy,
            'summary' => ['Total collected' => round(array_sum($map), 2)],
            'rows' => $rows,
        ];
    }

    private function reportExpenses(?string $from, ?string $to, string $rangeLabel, string $generatedBy): array
    {
        $items = ExpenseRecord::query()
            ->when($from, fn ($q) => $q->whereDate('expense_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('expense_date', '<=', $to))
            ->orderBy('expense_date')
            ->get();
        $rows = $items->map(fn (ExpenseRecord $e) => [
            'Reference' => $e->reference_no,
            'Date' => optional($e->expense_date)->toDateString(),
            'Category' => $e->categoryLabel(),
            'Amount' => number_format((float) $e->amount, 2, '.', ''),
            'Status' => $e->status,
        ])->all();

        return [
            'title' => 'Expense Report',
            'range_label' => $rangeLabel,
            'generated_by' => $generatedBy,
            'summary' => ['Total expenses' => (float) $items->where('status', 'paid')->sum('amount')],
            'rows' => $rows,
        ];
    }

    private function reportCashFlow(?string $from, ?string $to, string $rangeLabel, string $generatedBy): array
    {
        $summary = app(CashFlowService::class)->summary(
            $from ? Carbon::parse($from)->startOfDay() : null,
            $to ? Carbon::parse($to)->endOfDay() : null
        );
        $entries = CashFlowEntry::query()
            ->when($from, fn ($q) => $q->whereDate('entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('entry_date', '<=', $to))
            ->orderBy('entry_date')
            ->get();
        $rows = $entries->map(fn (CashFlowEntry $e) => [
            'ID' => $e->reference_no,
            'Date' => optional($e->entry_date)->toDateString(),
            'Type' => $e->direction,
            'Category' => $e->category,
            'Amount' => number_format((float) $e->amount, 2, '.', ''),
            'Method' => $e->payment_method,
        ])->all();

        return [
            'title' => 'Cash Flow Report',
            'range_label' => $rangeLabel,
            'generated_by' => $generatedBy,
            'summary' => [
                'Opening balance' => $summary['opening'],
                'Money received' => $summary['inflow'],
                'Money spent' => $summary['outflow'],
                'Refunds paid' => $summary['refunds'],
                'Closing balance' => $summary['closing'],
            ],
            'rows' => $rows,
        ];
    }

    private function reportByUnit(string $type, ?string $from, ?string $to, string $rangeLabel, string $generatedBy): array
    {
        $bookings = Booking::query()
            ->with(['accommodationUnit', 'payment'])
            ->whereHas('accommodationUnit', fn ($q) => $q->where('unit_type', $type))
            ->when($from, fn ($q) => $q->whereDate('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('created_at', '<=', $to))
            ->get();
        $map = [];
        foreach ($bookings as $b) {
            $label = $b->accommodationUnit?->unit_number ?? 'Unknown';
            $map[$label] = ($map[$label] ?? 0) + (float) ($b->payment?->amountCollected() ?? 0);
        }
        $rows = [];
        foreach ($map as $label => $amt) {
            $rows[] = [ucfirst($type) => $label, 'Collected' => number_format($amt, 2, '.', '')];
        }

        return [
            'title' => 'Revenue by '.ucfirst($type).' Report',
            'range_label' => $rangeLabel,
            'generated_by' => $generatedBy,
            'summary' => ['Total collected' => round(array_sum($map), 2)],
            'rows' => $rows,
        ];
    }

    private function reportPackages(?string $from, ?string $to, string $rangeLabel, string $generatedBy): array
    {
        $bookings = Booking::query()
            ->with('payment')
            ->where('booking_type', 'special_resort')
            ->when($from, fn ($q) => $q->whereDate('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('created_at', '<=', $to))
            ->get();
        $rows = $bookings->map(fn (Booking $b) => [
            'Booking' => $b->reference_no,
            'Total' => number_format((float) $b->total_amount, 2, '.', ''),
            'Collected' => number_format((float) ($b->payment?->amountCollected() ?? 0), 2, '.', ''),
        ])->all();

        return [
            'title' => 'Revenue by Package Report',
            'range_label' => $rangeLabel,
            'generated_by' => $generatedBy,
            'summary' => ['Collected' => round($bookings->sum(fn ($b) => (float) ($b->payment?->amountCollected() ?? 0)), 2)],
            'rows' => $rows,
        ];
    }

    private function reportServices(?string $from, ?string $to, string $rangeLabel, string $generatedBy): array
    {
        $lines = BookingPriceBreakdown::query()
            ->whereIn('item_category', ['activity', 'service', 'fee', 'extra_guest'])
            ->whereHas('booking', function ($q) use ($from, $to) {
                $q->when($from, fn ($qq) => $qq->whereDate('created_at', '>=', $from))
                    ->when($to, fn ($qq) => $qq->whereDate('created_at', '<=', $to));
            })
            ->get();
        $map = [];
        foreach ($lines as $line) {
            $key = $line->item_category;
            $map[$key] = ($map[$key] ?? 0) + (float) $line->line_total;
        }
        $rows = [];
        foreach ($map as $cat => $amt) {
            $rows[] = ['Category' => $cat, 'Amount' => number_format($amt, 2, '.', '')];
        }

        return [
            'title' => 'Additional Services Revenue Report',
            'range_label' => $rangeLabel,
            'generated_by' => $generatedBy,
            'summary' => ['Total' => round(array_sum($map), 2)],
            'rows' => $rows,
        ];
    }

    private function reportProfitLoss(?string $from, ?string $to, string $rangeLabel, string $generatedBy): array
    {
        $collected = $this->collectedInRange($from, $to);
        $expenses = (float) ExpenseRecord::query()
            ->where('status', 'paid')
            ->when($from, fn ($q) => $q->whereDate('expense_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('expense_date', '<=', $to))
            ->sum('amount');
        $refunds = (float) RefundRequest::query()
            ->where('status', RefundRequest::STATUS_COMPLETED)
            ->when($from, fn ($q) => $q->whereDate('completed_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('completed_at', '<=', $to))
            ->sum(DB::raw('COALESCE(approved_amount, requested_amount)'));
        $vatDeducted = (float) Booking::query()
            ->whereIn('status', [Booking::STATUS_PAID, Booking::STATUS_CHECKED_IN, Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED])
            ->when($from, fn ($q) => $q->whereDate('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('created_at', '<=', $to))
            ->sum('tax_amount');
        $net = round($collected - $vatDeducted - $expenses - $refunds, 2);

        return [
            'title' => 'Profit and Loss Report',
            'range_label' => $rangeLabel,
            'generated_by' => $generatedBy,
            'summary' => [
                'Collected payments (gross)' => $collected,
                'Less: Auto-deducted VAT (12%)' => $vatDeducted,
                'Operating expenses' => $expenses,
                'Refunds paid' => $refunds,
                'Net operating result' => $net,
            ],
            'rows' => [
                ['Line' => 'Collected payments (gross)', 'Amount' => number_format($collected, 2, '.', '')],
                ['Line' => 'Less: Auto-deducted VAT (12%)', 'Amount' => number_format(-$vatDeducted, 2, '.', '')],
                ['Line' => 'Operating expenses', 'Amount' => number_format(-$expenses, 2, '.', '')],
                ['Line' => 'Refunds paid', 'Amount' => number_format(-$refunds, 2, '.', '')],
                ['Line' => 'Net operating result', 'Amount' => number_format($net, 2, '.', '')],
            ],
        ];
    }

    private function reportBookingPayments(?string $from, ?string $to, string $rangeLabel, string $generatedBy): array
    {
        $payments = Payment::query()
            ->with(['booking.user'])
            ->when($from, fn ($q) => $q->whereDate(DB::raw('COALESCE(paid_at, created_at)'), '>=', $from))
            ->when($to, fn ($q) => $q->whereDate(DB::raw('COALESCE(paid_at, created_at)'), '<=', $to))
            ->latest()
            ->limit(500)
            ->get();
        $rows = $payments->map(fn (Payment $p) => [
            'Booking' => $p->booking?->reference_no,
            'Guest' => $p->booking?->user?->name ?? $p->booking?->guest_name_manual,
            'Method' => $p->gateway,
            'Status' => $p->status,
            'Amount' => number_format((float) $p->amount, 2, '.', ''),
            'Collected' => number_format($p->amountCollected(), 2, '.', ''),
        ])->all();

        return [
            'title' => 'Booking Payment Report',
            'range_label' => $rangeLabel,
            'generated_by' => $generatedBy,
            'summary' => ['Payments listed' => count($rows)],
            'rows' => $rows,
        ];
    }
}
