<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\StaffPermission;
use App\Models\User;
use App\Services\BookingService;
use App\Services\RefundEligibilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentRefundEligibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\SeparatePortals::class);
    }

    private function makeStaff(array $permissions = []): User
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'is_active' => true,
            'account_status' => 'active',
        ]);

        $modules = empty($permissions) ? [
            'bookings' => ['view', 'create', 'edit', 'confirm', 'cancel'],
            'payments' => ['view', 'verify', 'refund'],
        ] : $permissions;

        foreach ($modules as $module => $actions) {
            StaffPermission::create([
                'user_id' => $staff->id,
                'module' => $module,
                'actions' => (array) $actions,
            ]);
        }

        return $staff;
    }

    private function makeUnit(array $overrides = []): AccommodationUnit
    {
        return AccommodationUnit::create(array_merge([
            'unit_number' => 'Cottage Cash',
            'unit_type' => 'cottage',
            'variant' => 'normal',
            'max_occupancy' => 6,
            'price_per_night' => 1500.00,
            'is_available' => true,
            'amenities' => ['Wi-Fi'],
            'description' => 'Cash test cottage',
        ], $overrides));
    }

    private function makeCashBooking(float $total = 1500.00, string $bookingStatus = 'pending', string $paymentStatus = 'pending'): array
    {
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit(['unit_number' => 'C-'.uniqid()]);
        $booking = Booking::create([
            'reference_no' => 'TBR-CASH'.rand(1000, 9999),
            'user_id' => $guest->id,
            'accommodation_unit_id' => $unit->id,
            'booking_date' => now()->addDays(5)->format('Y-m-d'),
            'check_in_date' => now()->addDays(5)->format('Y-m-d'),
            'check_out_date' => now()->addDays(6)->format('Y-m-d'),
            'nights_count' => 1,
            'guests_count' => 2,
            'status' => $bookingStatus,
            'total_amount' => $total,
        ]);
        $payment = Payment::create([
            'booking_id' => $booking->id,
            'amount' => $total,
            'gateway' => 'cash',
            'payment_channel' => 'cash',
            'status' => $paymentStatus,
            'is_cash_on_arrival' => true,
            'transaction_id' => 'CASH-PENDING',
            'metadata' => [
                'stay_total' => $total,
                'balance' => $total,
                'amount_collected' => 0,
                'paid_amount' => 0,
                'payment_plan' => 'full',
            ],
        ]);

        return [$guest, $booking, $payment];
    }

    public function test_unpaid_cash_on_arrival_cannot_be_refunded(): void
    {
        $this->actingAs($this->makeStaff());
        [, $booking, $payment] = $this->makeCashBooking();

        app(BookingService::class)->cancel($booking, 'Guest cancelled');
        $payment->refresh();

        $this->assertSame(0.0, $payment->amountCollected());
        $this->assertNull($payment->refundState());
        $this->assertSame('unpaid', $payment->metadata['refund_rule'] ?? null);

        $this->from(route('payments.show', $payment))
            ->post(route('payments.refund', $payment), ['refund_amount' => 1500])
            ->assertSessionHasErrors(['refund_amount' => RefundEligibilityService::MSG_NO_COLLECTION]);

        $this->assertNull($payment->fresh()->refundSent());
        $this->assertNotSame('refunded', $payment->fresh()->status);
    }

    public function test_check_in_does_not_invent_cash_collection_or_unlock_refund(): void
    {
        $this->actingAs($this->makeStaff());
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit(['unit_number' => 'C-TODAY']);
        $booking = Booking::create([
            'reference_no' => 'TBR-CASHIN',
            'user_id' => $guest->id,
            'accommodation_unit_id' => $unit->id,
            'booking_date' => now()->format('Y-m-d'),
            'check_in_date' => now()->format('Y-m-d'),
            'check_out_date' => now()->addDay()->format('Y-m-d'),
            'nights_count' => 1,
            'guests_count' => 2,
            'status' => 'paid',
            'total_amount' => 1500,
        ]);
        $payment = Payment::create([
            'booking_id' => $booking->id,
            'amount' => 1500,
            'gateway' => 'cash',
            'status' => 'pending',
            'is_cash_on_arrival' => true,
            'metadata' => ['stay_total' => 1500, 'amount_collected' => 0, 'paid_amount' => 0],
        ]);

        try {
            app(BookingService::class)->changeStatus($booking, Booking::STATUS_CHECKED_IN, ['audit_action' => 'test_check_in']);
            $this->fail('Expected check-in with zero payment to be blocked.');
        } catch (\App\Exceptions\InvalidBookingTransitionException $e) {
            $this->assertStringContainsString('partial or full payment', strtolower($e->getMessage()));
        }
        $payment->refresh();

        $this->assertSame('pending', $payment->status);
        $this->assertSame(0.0, $payment->amountCollected());

        app(BookingService::class)->cancel($booking->fresh(), 'No show cash');
        $payment->refresh();

        $this->assertNull($payment->refundState());
        $this->from(route('payments.show', $payment))
            ->post(route('payments.refund', $payment), ['refund_amount' => 500])
            ->assertSessionHasErrors(['refund_amount' => RefundEligibilityService::MSG_NO_COLLECTION]);
    }

    public function test_paid_cash_on_arrival_is_refundable_after_cancel(): void
    {
        $this->actingAs($this->makeStaff());
        [, $booking, $payment] = $this->makeCashBooking(1500);

        $this->post(route('payments.collect-cash', $payment), [
            'cash_amount' => 1500,
            'cash_reference' => 'OR-100',
            'cash_remarks' => 'Paid in full',
            'cash_received_confirm' => '1',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $payment->refresh();
        $this->assertSame('success', $payment->status);
        $this->assertSame(1500.0, $payment->amountCollected());
        $this->assertSame('paid', $booking->fresh()->status);

        app(BookingService::class)->cancel($booking->fresh(), 'Guest cancelled');
        $payment->refresh();

        $this->assertSame('due', $payment->refundState());
        $this->assertGreaterThan(0, $payment->suggestedRefund());

        $refund = $payment->suggestedRefund();
        $this->post(route('payments.refund', $payment), [
            'refund_amount' => $refund,
            'refund_reference' => 'REF-CASH-1',
            'refund_note' => 'Policy refund',
        ])->assertSessionHasNoErrors();

        $payment->refresh();
        $this->assertNotNull($payment->refundSent());
        $this->assertSame($refund, (float) $payment->refundSent()['amount']);
    }

    public function test_partial_cash_collection_caps_refundable_amount(): void
    {
        $this->actingAs($this->makeStaff());
        [, $booking, $payment] = $this->makeCashBooking(1500);

        $this->post(route('payments.collect-cash', $payment), [
            'cash_amount' => 500,
            'cash_received_confirm' => '1',
        ])->assertSessionHasNoErrors();

        $payment->refresh();
        $this->assertSame(500.0, $payment->amountCollected());
        $this->assertSame(1000.0, (float) ($payment->metadata['balance'] ?? 0));

        app(BookingService::class)->cancel($booking->fresh(), 'Partial cancel');
        $payment->refresh();

        $this->assertSame(500.0, $payment->refundableBalance());
        $this->from(route('payments.show', $payment))
            ->post(route('payments.refund', $payment), ['refund_amount' => 501])
            ->assertSessionHasErrors('refund_amount');

        $this->from(route('payments.show', $payment))
            ->post(route('payments.refund', $payment->fresh()), ['refund_amount' => 500])
            ->assertSessionHasNoErrors();
    }

    public function test_unpaid_and_failed_online_payments_reject_refund_without_evidence(): void
    {
        $this->actingAs($this->makeStaff());
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit(['unit_number' => 'Online-1']);
        $booking = Booking::create([
            'reference_no' => 'TBR-ONL1',
            'user_id' => $guest->id,
            'accommodation_unit_id' => $unit->id,
            'booking_date' => now()->addDays(3)->format('Y-m-d'),
            'check_in_date' => now()->addDays(3)->format('Y-m-d'),
            'check_out_date' => now()->addDays(4)->format('Y-m-d'),
            'nights_count' => 1,
            'guests_count' => 2,
            'status' => 'pending',
            'total_amount' => 1500,
        ]);
        $pending = Payment::create([
            'booking_id' => $booking->id,
            'amount' => 1500,
            'gateway' => 'gcash',
            'status' => 'pending',
        ]);

        app(BookingService::class)->cancel($booking, 'No pay');
        $pending->refresh();
        $this->from(route('payments.show', $pending))
            ->post(route('payments.refund', $pending), ['refund_amount' => 1500])
            ->assertSessionHasErrors(['refund_amount' => RefundEligibilityService::MSG_NO_COLLECTION]);

        $failedBooking = Booking::create([
            'reference_no' => 'TBR-ONL2',
            'user_id' => $guest->id,
            'accommodation_unit_id' => $this->makeUnit(['unit_number' => 'Online-2'])->id,
            'booking_date' => now()->addDays(4)->format('Y-m-d'),
            'check_in_date' => now()->addDays(4)->format('Y-m-d'),
            'check_out_date' => now()->addDays(5)->format('Y-m-d'),
            'nights_count' => 1,
            'guests_count' => 2,
            'status' => 'cancelled',
            'total_amount' => 1500,
            'cancelled_at' => now(),
        ]);
        $failed = Payment::create([
            'booking_id' => $failedBooking->id,
            'amount' => 1500,
            'gateway' => 'gcash',
            'status' => 'failed',
        ]);

        $this->assertNull($failed->refundState());
        $this->from(route('payments.show', $failed))
            ->post(route('payments.refund', $failed), ['refund_amount' => 1500])
            ->assertSessionHasErrors(['refund_amount' => RefundEligibilityService::MSG_NO_COLLECTION]);
    }

    public function test_excessive_and_duplicate_refunds_are_rejected(): void
    {
        $this->actingAs($this->makeStaff());
        [, $booking, $payment] = $this->makeCashBooking(1500);
        $this->post(route('payments.collect-cash', $payment), [
            'cash_amount' => 1500,
            'cash_received_confirm' => '1',
        ]);
        app(BookingService::class)->cancel($booking->fresh(), 'Cancel');
        $payment->refresh();

        // Force a partial prior refund ledger for the excess test.
        $payment->update([
            'metadata' => array_merge($payment->metadata ?? [], [
                'refund_sent' => [
                    'amount' => 500,
                    'reference' => 'P1',
                    'note' => null,
                    'by' => 'Staff',
                    'by_id' => null,
                    'at' => now()->toIso8601String(),
                ],
                'refund_amount' => 500,
            ]),
        ]);

        $this->from(route('payments.show', $payment))
            ->post(route('payments.refund', $payment->fresh()), ['refund_amount' => 1200])
            ->assertSessionHasErrors('refund_amount');

        // Fresh collected payment for duplicate completed refund.
        [, $booking2, $payment2] = $this->makeCashBooking(1500);
        $this->post(route('payments.collect-cash', $payment2), [
            'cash_amount' => 1500,
            'cash_received_confirm' => '1',
        ]);
        app(BookingService::class)->cancel($booking2->fresh(), 'Cancel 2');
        $payment2->refresh();
        $amount = $payment2->suggestedRefund() ?: $payment2->refundableBalance();

        $this->from(route('payments.show', $payment2))
            ->post(route('payments.refund', $payment2), ['refund_amount' => $amount])
            ->assertSessionHasNoErrors();
        $this->from(route('payments.show', $payment2))
            ->post(route('payments.refund', $payment2->fresh()), ['refund_amount' => 100])
            ->assertSessionHasErrors('refund_amount');
        $this->assertStringContainsString('already recorded', session('errors')->first('refund_amount'));
    }

    public function test_unauthorized_staff_cannot_record_cash_or_refund(): void
    {
        [, $booking, $payment] = $this->makeCashBooking(1500);

        $viewer = $this->makeStaff(['payments' => ['view'], 'bookings' => ['view']]);
        $this->actingAs($viewer);
        $this->from(route('payments.show', $payment))
            ->post(route('payments.collect-cash', $payment), [
                'cash_amount' => 1500,
                'cash_received_confirm' => '1',
            ]);
        $this->assertSame(0.0, $payment->fresh()->amountCollected());

        $this->actingAs($this->makeStaff());
        $this->post(route('payments.collect-cash', $payment), [
            'cash_amount' => 1500,
            'cash_received_confirm' => '1',
        ])->assertSessionHasNoErrors();
        app(BookingService::class)->cancel($booking->fresh(), 'Cancel');

        $noRefund = $this->makeStaff(['payments' => ['view', 'verify'], 'bookings' => ['view']]);
        $this->actingAs($noRefund);
        $before = $payment->fresh()->refundSent();
        $this->from(route('payments.show', $payment))
            ->post(route('payments.refund', $payment->fresh()), ['refund_amount' => 100]);
        $this->assertSame($before, $payment->fresh()->refundSent());
    }

    public function test_cash_collection_requires_physical_confirmation(): void
    {
        $this->actingAs($this->makeStaff());
        [, , $payment] = $this->makeCashBooking(1500);

        $this->post(route('payments.collect-cash', $payment), [
            'cash_amount' => 1500,
        ])->assertSessionHasErrors('cash_received_confirm');

        $this->assertSame(0.0, $payment->fresh()->amountCollected());
    }
}
