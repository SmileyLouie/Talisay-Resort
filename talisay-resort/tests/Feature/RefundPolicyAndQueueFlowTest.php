<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\CashFlowEntry;
use App\Models\NotificationModel;
use App\Models\PaymentMethod;
use App\Models\RefundRequest;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RefundPolicyAndQueueFlowTest extends TestCase
{
    use RefreshDatabase;

    private function seedUsersAndUnit(): array
    {
        PaymentMethod::firstOrCreate(
            ['code' => 'gcash'],
            ['name' => 'GCash', 'icon' => 'bi-wallet2', 'is_active' => true, 'sort_order' => 1]
        );

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $guest = User::factory()->create(['role' => 'tourist', 'is_active' => true]);

        $unit = AccommodationUnit::create([
            'unit_number' => 'ROOM R1',
            'unit_type' => 'room',
            'variant' => 'deluxe',
            'max_adults' => 4,
            'max_children' => 2,
            'max_occupancy' => 6,
            'price_per_night' => 2000,
            'price_per_hour' => 300,
            'is_available' => true,
        ]);

        return [$admin, $guest, $unit];
    }

    public function test_admin_can_update_refund_policy_settings_and_sync_to_public_terms(): void
    {
        [$admin] = $this->seedUsersAndUnit();

        $this->actingAs($admin)
            ->post(route('maintenance.policies.settings'), [
                'cancellation_policy_applies_to' => 'both',
                'cancellation_window_days' => 3,
                'reschedule_enabled' => '1',
                'reschedule_min_days_before' => 3,
                'reschedule_applies_to' => 'both',
                'refund_processing_days' => '2–4 business days',
                'refund_admin_fee_percent' => 5,
                'modification_fee_percent' => '2.25',
                'reschedule_fee_percent' => '2.50',
                'cancellation_fee_percent' => '1.25',
                'modification_fee_types' => ['downgrade'],
                'refund_allow_force_majeure' => '1',
                'refund_methods_enabled' => ['gcash', 'gotyme', 'cash'],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('maintenance.section', 'policies'));

        $this->get(route('public.terms'))
            ->assertOk()
            ->assertSee('2–4 business days')
            ->assertSee('5% refund processing fee')
            ->assertSee('GCash, GoTyme, Cash at Front Desk');

        $this->assertSame(['downgrade'], json_decode(SystemSetting::get('modification_fee_types'), true));
        $this->post(route('maintenance.policies.settings'), [
            'cancellation_policy_applies_to' => 'both', 'cancellation_window_days' => 3,
            'reschedule_enabled' => '1', 'reschedule_min_days_before' => 1, 'reschedule_applies_to' => 'both',
            'modification_fee_percent' => '2.25', 'reschedule_fee_percent' => '2.50', 'cancellation_fee_percent' => '1.25',
        ])->assertSessionHasNoErrors();
        $this->assertSame([], json_decode(SystemSetting::get('modification_fee_types'), true));
    }

    public function test_guest_cancellation_creates_refund_request_and_admin_can_approve_and_mark_refunded_with_cashflow(): void
    {
        [$admin, $guest, $unit] = $this->seedUsersAndUnit();

        SystemSetting::set('refund_admin_fee_percent', '5');
        SystemSetting::set('refund_processing_days', '3–5 business days');

        $checkIn = now('Asia/Manila')->addDays(6)->toDateString();
        $checkOut = now('Asia/Manila')->addDays(7)->toDateString();

        $booking = app(BookingService::class)->createRegular([
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'unit' => $unit,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'guests_count' => 2,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
        ]);

        // Guest paid ₱1,000 downpayment
        $payment = $booking->payment()->firstOrFail();
        $payment->update(['status' => 'success']);

        // Guest cancels 6 days before arrival (>= 72 hrs -> 100% gross = ₱1,000, minus 5% fee = ₱50 -> ₱950 net refund)
        $this->actingAs($guest)
            ->post(route('tourist.bookings.cancel', $booking), [
                'cancellation_reason' => 'Family emergency',
                'refund_method' => 'gcash',
                'recipient_name' => 'Juan Dela Cruz',
                'recipient_account' => '09174829164',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('tourist.bookings'));

        $cancellation = $booking->cancellationRequest();
        $this->assertSame('pending_review', $cancellation->status);
        $this->assertNotSame('cancelled', $booking->fresh()->status);
        $this->assertDatabaseCount('refund_requests', 0);
        $this->postJson(route('tourist.bookings.cancel', $booking))
            ->assertAccepted()->assertJsonPath('cancellation_request.id', $cancellation->id);

        $this->actingAs($admin)->postJson(route('bookings.cancellation-requests.decline', [$booking, $cancellation]), [
            'reason' => 'Please verify booking changes first.',
        ])->assertOk()->assertJsonPath('cancellation_request.status', 'declined');
        $this->assertNotSame('cancelled', $booking->fresh()->status);
        $this->actingAs($guest)->postJson(route('tourist.bookings.cancel', $booking), [
            'cancellation_reason' => 'Family emergency',
            'refund_method' => 'gcash',
            'recipient_name' => 'Juan Dela Cruz',
            'recipient_account' => '09174829164',
        ])->assertAccepted();
        $cancellation = $booking->cancellationRequest();
        $this->assertNotNull(\App\Models\Booking::getConflictingBooking($unit->id, $checkIn, $checkOut));

        $this->actingAs($admin)->postJson(route('bookings.cancellation-requests.approve', [$booking, $cancellation]))
            ->assertOk()->assertJsonPath('cancellation_request.status', 'approved');
        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertNull(\App\Models\Booking::getConflictingBooking($unit->id, $checkIn, $checkOut));
        $this->assertSame(5000, $booking->fresh()->financialSummary()['financials']['cancellation_settlement_centavos']);
        $this->assertSame(95000, $booking->fresh()->financialSummary()['financials']['refund_due_centavos']);

        $refundReq = RefundRequest::where('booking_id', $booking->id)->firstOrFail();
        $this->assertSame(RefundRequest::STATUS_PENDING, $refundReq->status);
        $this->assertEquals(1000.0, (float) $refundReq->paid_amount);
        $this->assertEquals(100, (int) $refundReq->policy_percent);
        $this->assertEquals(50.0, (float) $refundReq->processing_fee);
        $this->assertEquals(950.0, (float) $refundReq->refund_amount);
        $this->assertSame('gcash', $refundReq->refund_method);
        $this->assertSame('Juan Dela Cruz', $refundReq->recipient_name);
        $this->assertSame('09174829164', $refundReq->recipient_account);

        // Admin sees it on /refunds queue
        $this->actingAs($admin)
            ->get(route('refunds.index'))
            ->assertOk()
            ->assertSee($booking->reference_no)
            ->assertSee('Juan Dela Cruz')
            ->assertSee('09174829164')
            ->assertSee('950.00');

        $this->actingAs($admin)
            ->post(route('refunds.mark-refunded', $refundReq), ['payout_reference' => 'GCASH-REF-7788'])
            ->assertSessionHasErrors('refund');
        $this->assertSame(RefundRequest::STATUS_PENDING, $refundReq->fresh()->status);
        $this->assertSame(0.0, $payment->fresh()->amountRefunded());

        $this->post(route('refunds.approve', $refundReq), ['approved_amount_centavos' => 95001])
            ->assertSessionHasErrors('approved_amount_centavos');
        $this->assertSame(RefundRequest::STATUS_PENDING, $refundReq->fresh()->status);

        // Admin approves then records the verified payout.
        $this->actingAs($admin)
            ->post(route('refunds.approve', $refundReq))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame(RefundRequest::STATUS_APPROVED, $refundReq->fresh()->status);
        $this->assertEquals(950.0, $refundReq->fresh()->approved_amount);
        $this->assertSame(0.0, $payment->fresh()->amountRefunded());
        $originalPaymentAmount = $payment->fresh()->amount;

        $this->actingAs($admin)
            ->post(route('refunds.mark-refunded', $refundReq), [
                'payout_reference' => 'GCASH-REF-7788',
                'admin_notes' => 'Sent via GCash Express Send',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $refundReq->refresh();
        $this->assertSame(RefundRequest::STATUS_REFUNDED, $refundReq->status);
        $this->assertSame('GCASH-REF-7788', $refundReq->payout_reference);
        $this->assertSame(1000.0, $payment->fresh()->amountCollected());
        $this->assertSame(950.0, $payment->fresh()->amountRefunded());
        $this->assertSame($originalPaymentAmount, $payment->fresh()->amount);

        $this->post(route('refunds.mark-refunded', $refundReq), ['payout_reference' => 'GCASH-REF-7788'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, CashFlowEntry::where('source_type', RefundRequest::class)
            ->where('source_id', $refundReq->id)->count());
        $this->assertSame(950.0, $payment->fresh()->amountRefunded());

        // CashFlowEntry outflow recorded for ₱950
        $this->assertTrue(
            CashFlowEntry::where('source_type', RefundRequest::class)
                ->where('source_id', $refundReq->id)
                ->where('direction', CashFlowEntry::DIRECTION_OUT)
                ->where('amount', 950.0)
                ->exists()
        );

        // Guest notified and sees Refund Tracker on My Bookings
        $this->assertTrue(
            NotificationModel::where('user_id', $guest->id)
                ->where('title', 'Refund Sent')
                ->exists()
        );

        $this->actingAs($guest)
            ->get(route('tourist.bookings'))
            ->assertOk()
            ->assertSee('Refund Tracking')
            ->assertSee('GCASH-REF-7788');
    }

    public function test_admin_can_apply_force_majeure_100_percent_override_and_reject_with_reason(): void
    {
        [$admin, $guest, $unit] = $this->seedUsersAndUnit();

        $checkIn = now('Asia/Manila')->addDays(2)->toDateString();
        $checkOut = now('Asia/Manila')->addDays(3)->toDateString();

        $booking = app(BookingService::class)->createRegular([
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'unit' => $unit,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'guests_count' => 2,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
        ]);
        $booking->payment->update(['status' => 'success']);

        // Create a 50%-tier pending refund request, then override to 100% Force Majeure
        $refundReq = RefundRequest::create([
            'booking_id' => $booking->id,
            'payment_id' => $booking->payment->id,
            'user_id' => $guest->id,
            'trigger_type' => RefundRequest::TRIGGER_CANCELLATION,
            'paid_amount' => 1000.0,
            'policy_percent' => 50,
            'processing_fee' => 0.0,
            'refund_amount' => 500.0,
            'kept_amount' => 500.0,
            'refund_method' => 'gcash',
            'recipient_name' => $guest->name,
            'recipient_account' => '09174829164',
            'status' => RefundRequest::STATUS_PENDING,
            'reason' => 'Typhoon warning',
        ]);

        $this->actingAs($admin)
            ->post(route('refunds.approve', $refundReq), [
                'force_majeure_override' => '1',
                'admin_notes' => 'Typhoon signal #2 in Baybay City',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $refundReq->refresh();
        $this->assertSame(RefundRequest::STATUS_APPROVED, $refundReq->status);
        $this->assertTrue($refundReq->is_force_majeure_override);
        $this->assertEquals(100, (int) $refundReq->policy_percent);
        $this->assertEquals(1000.0, (float) $refundReq->refund_amount);
        $this->assertEquals(0.0, (float) $refundReq->kept_amount);

        // Also test reject on a separate request
        $rejectReq = RefundRequest::create([
            'booking_id' => $booking->id,
            'payment_id' => $booking->payment->id,
            'user_id' => $guest->id,
            'trigger_type' => RefundRequest::TRIGGER_MANUAL,
            'paid_amount' => 1000.0,
            'policy_percent' => 0,
            'processing_fee' => 0.0,
            'refund_amount' => 0.0,
            'kept_amount' => 1000.0,
            'refund_method' => 'cash',
            'status' => RefundRequest::STATUS_PENDING,
        ]);

        $this->actingAs($admin)
            ->post(route('refunds.reject', $rejectReq), [
                'admin_notes' => 'Outside refund window with no weather advisory',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame(RefundRequest::STATUS_REJECTED, $rejectReq->fresh()->status);
        $originalReservationStatus = $booking->fresh()->status;
        $this->post(route('refunds.reopen', $rejectReq), ['admin_notes' => 'New evidence supplied'])
            ->assertSessionHasNoErrors();
        $this->assertSame(RefundRequest::STATUS_PENDING, $rejectReq->fresh()->status);
        $this->assertSame($originalReservationStatus, $booking->fresh()->status);

        $rejectReq->update(['status' => 'failed', 'payout_reference' => 'CHECK-PAYOUT-FIRST']);
        $this->post(route('refunds.reopen', $rejectReq), ['admin_notes' => 'Review retry'])
            ->assertSessionHasErrors('refund');
        $this->assertSame('failed', $rejectReq->fresh()->status);
        $rejectReq->update(['payout_reference' => null]);
        $this->post(route('refunds.reopen', $rejectReq), ['admin_notes' => 'No disbursement found'])
            ->assertSessionHasNoErrors();
        $this->assertSame(RefundRequest::STATUS_PENDING, $rejectReq->fresh()->status);
    }
}
