<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\CashFlowEntry;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\RefundRequest;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\BookingService;
use App\Services\RefundEligibilityService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnifiedPaymentAndRefundFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $guest;
    private AccommodationUnit $room1;
    private AccommodationUnit $room2;
    private AccommodationUnit $cottage1;
    private AccommodationUnit $cheaperRoom;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00', 'Asia/Manila'));

        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'account_status' => 'active']);
        $this->guest = User::factory()->create(['role' => 'tourist', 'is_active' => true, 'account_status' => 'active', 'name' => 'Elena Refund']);

        $this->room1 = AccommodationUnit::create([
            'unit_number' => 'Room 301', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 2, 'price_per_night' => 1500, 'is_available' => true,
        ]);
        $this->room2 = AccommodationUnit::create([
            'unit_number' => 'Room 302', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 2, 'price_per_night' => 1500, 'is_available' => true,
        ]);
        $this->cottage1 = AccommodationUnit::create([
            'unit_number' => 'Cottage 301', 'unit_type' => 'cottage', 'variant' => 'deluxe',
            'max_occupancy' => 6, 'price_per_night' => 3500, 'is_available' => true,
        ]);
        $this->cheaperRoom = AccommodationUnit::create([
            'unit_number' => 'Room 300', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 2, 'price_per_night' => 1000, 'is_available' => true,
        ]);

        PaymentMethod::updateOrCreate(['code' => 'gcash'], [
            'name' => 'GCash', 'kind' => 'ewallet', 'account_name' => 'Talisay Resort',
            'account_number' => '09170000000', 'is_active' => true, 'sort_order' => 1,
        ]);
        PaymentMethod::updateOrCreate(['code' => 'cash'], [
            'name' => 'Cash on arrival', 'kind' => 'cash', 'is_active' => true, 'sort_order' => 2,
        ]);

        // Deterministic policy: 100% refund >= 7 days before check-in, 50% >= 2 days, 0% admin fee
        SystemSetting::set('refund_full_days', '7');
        SystemSetting::set('refund_partial_days', '2');
        SystemSetting::set('refund_partial_percent', '50');
        SystemSetting::set('refund_admin_fee_percent', '0');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_multi_unit_paid_cancellation_creates_one_unified_refund_and_marks_all_payments_refunded(): void
    {
        $svc = app(BookingService::class);
        $group = $svc->createGroup(
            [$this->room1, $this->room2, $this->cottage1],
            [
                'check_in' => '2026-12-30', // 14 days away -> 100% refund tier
                'check_out' => '2026-12-31',
                'guests_count' => 6,
                'adults' => 6,
                'children' => 0,
                'user_id' => $this->guest->id,
                'payment_method' => 'gcash',
                'payment_plan' => 'down',
                'booking_source' => 'online',
            ]
        );

        [$lead, $sib2, $sib3] = $group;
        $svc->approvePayment($lead->payment);

        // Confirm combined collected is ₱3,250.00 (50% of ₱6,500.00)
        $this->assertSame(3250.0, $lead->payment->fresh()->groupAmountCollected());

        // Preview cancellation sees full group collected ₱3,250.00
        $preview = $svc->previewCancellation($lead->fresh(['payment']));
        $this->assertSame(3250.0, $preview['paid']);
        $this->assertSame(3250.0, $preview['refund']);
        $this->assertSame(100, $preview['percent']);

        // Cancel lead booking -> cascades to all 3 units and creates ONE unified RefundRequest for ₱3,250.00
        $svc->cancel($lead->fresh(['payment']), 'Change of plans', 'booking_cancelled', [
            'refund_method' => 'gcash',
            'recipient_name' => 'Elena Refund',
            'recipient_account' => '09171234567',
        ]);

        $this->assertSame(['cancelled', 'cancelled', 'cancelled'], Booking::orderBy('id')->pluck('status')->all());
        $this->assertSame(1, RefundRequest::count());

        $req = RefundRequest::first();
        $this->assertSame($lead->id, $req->booking_id);
        $this->assertSame(3250.0, round((float) $req->paid_amount, 2));
        $this->assertSame(3250.0, round((float) $req->refund_amount, 2));

        // Admin approves and marks refunded via /refunds
        $this->actingAs($this->admin)
            ->post(route('refunds.approve', $req))
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->post(route('refunds.mark-refunded', $req), [
                'payout_reference' => 'GCASH-REF-9988',
                'admin_notes' => 'Sent via GCash',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame(RefundRequest::STATUS_REFUNDED, $req->fresh()->status);
        $this->assertSame(['refunded', 'refunded', 'refunded'], Payment::orderBy('id')->pluck('status')->all());
        $this->assertSame(3250.0, $lead->payment->fresh()->groupAmountRefunded());
        $this->assertSame(0.0, $lead->payment->fresh()->groupRefundableBalance());
        $summary = $lead->fresh()->financialSummary();
        $financials = $summary['financials'];
        $this->assertSame('cancelled', $summary['reservation_status']);
        $this->assertSame(0, $financials['booking_total_centavos']);
        $this->assertSame(325000, $financials['verified_payments_centavos']);
        $this->assertSame(325000, $financials['completed_refunds_centavos']);
        $this->assertSame(0, $financials['remaining_balance_centavos']);
        $this->assertSame(0, $financials['overpayment_centavos']);
        $this->assertSame(0, $financials['promotion_discount_centavos'] + $financials['statutory_discount_centavos']);
        $this->assertSame(0, $financials['cancellation_settlement_centavos']);
        $this->assertSame(0, $financials['refund_due_centavos']);

        // CashFlow outflow recorded for ₱3,250.00
        $outflow = CashFlowEntry::where('source_type', RefundRequest::class)->where('source_id', $req->id)->first();
        $this->assertNotNull($outflow);
        $this->assertSame(3250.0, round((float) $outflow->amount, 2));

        // Payments index and show display the unified refunded amount
        $this->actingAs($this->admin)
            ->get(route('payments.show', $lead->payment))
            ->assertOk()
            ->assertSee('₱3,250.00 refunded', false);
    }

    public function test_partial_group_payouts_reserve_and_preserve_prior_refund_amounts(): void
    {
        $service = app(BookingService::class);
        [$lead, $cottage] = $service->createGroup([$this->room1, $this->cottage1], [
            'check_in' => '2026-12-30',
            'check_out' => '2026-12-31',
            'guests_count' => 4,
            'adults' => 4,
            'user_id' => $this->guest->id,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
            'booking_source' => 'online',
        ]);
        $service->approvePayment($lead->payment);
        $service->cancel($lead->fresh(), 'Guest cancelled');

        $first = RefundRequest::sole();
        $second = $first->replicate(['reference_no']);
        $second->save();

        $this->actingAs($this->admin)
            ->post(route('refunds.approve', $first), ['approved_amount_centavos' => 125000])
            ->assertSessionHasNoErrors();
        $this->post(route('refunds.approve', $second), ['approved_amount_centavos' => 125001])
            ->assertSessionHasErrors('approved_amount_centavos');
        $this->post(route('refunds.approve', $second), ['approved_amount_centavos' => 125000])
            ->assertSessionHasNoErrors();

        $this->post(route('refunds.mark-refunded', $first), ['payout_reference' => 'GCASH-PART-001'])
            ->assertSessionHasNoErrors();
        $this->assertSame(375.0, $lead->payment->fresh()->amountRefunded());
        $this->assertSame(875.0, $cottage->payment->fresh()->amountRefunded());
        $this->assertSame(1250.0, $lead->payment->fresh()->groupRefundableBalance());

        $this->post(route('refunds.mark-refunded', $second), ['payout_reference' => 'GCASH-PART-001'])
            ->assertSessionHasErrors('payout_reference');
        $this->post(route('refunds.mark-refunded', $second), ['payout_reference' => 'GCASH-PART-002'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2500.0, $lead->payment->fresh()->groupAmountRefunded());
        $this->assertSame(0.0, $lead->payment->fresh()->groupRefundableBalance());
        $this->assertCount(2, $lead->payment->fresh()->refundHistory());
    }

    public function test_unpaid_cash_on_arrival_cancellation_produces_zero_refund_and_blocks_eligibility(): void
    {
        $svc = app(BookingService::class);
        $booking = $svc->createRegular([
            'unit' => $this->room1,
            'check_in' => '2026-12-30',
            'check_out' => '2026-12-31',
            'guests_count' => 2,
            'adults' => 2,
            'children' => 0,
            'user_id' => $this->guest->id,
            'payment_method' => 'cash',
            'payment_plan' => 'full',
            'booking_source' => 'online',
        ]);

        $svc->cancel($booking->fresh(['payment']), 'Cancelled before arrival');

        $this->assertSame(0, RefundRequest::count());
        $eval = app(RefundEligibilityService::class)->evaluate($booking->payment->fresh());
        $this->assertFalse($eval['eligible']);
        $this->assertSame(0.0, $eval['collected']);
    }

    public function test_paid_booking_downgrade_creates_overpayment_refund_request(): void
    {
        $svc = app(BookingService::class);
        $booking = $svc->createRegular([
            'unit' => $this->room1, // ₱1,500
            'check_in' => '2026-12-28',
            'check_out' => '2026-12-29',
            'guests_count' => 2,
            'adults' => 2,
            'children' => 0,
            'user_id' => $this->guest->id,
            'payment_method' => 'gcash',
            'payment_plan' => 'full',
            'booking_source' => 'online',
        ]);
        $svc->approvePayment($booking->payment);

        // Downgrade from Room 301 (₱1,500) to Room 300 (₱1,000) -> ₱500 overpayment refund
        $result = $svc->changeUnit($booking->fresh(['payment', 'accommodationUnit']), $this->cheaperRoom);
        $this->assertSame(-500.0, $result['price_diff']);

        $req = RefundRequest::where('booking_id', $booking->id)->first();
        $this->assertNotNull($req);
        $this->assertSame(500.0, round((float) $req->refund_amount, 2));
        $this->assertSame(1000.0, round((float) $req->kept_amount, 2));
    }
}
