<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Pricing\BookingFinancials;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingChangeQuoteTest extends TestCase
{
    use RefreshDatabase;

    private function reservation(string $gateway): array
    {
        $user = User::factory()->create(['role' => 'tourist']);
        $units = collect([1000, 1500, 250])->map(fn (int $price, int $i) => AccommodationUnit::create([
            'unit_number' => 'Q-'.($i + 1), 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 4, 'price_per_night' => $price, 'is_available' => true,
        ]));
        $booking = app(BookingService::class)->createRegular([
            'unit' => $units[0], 'user_id' => $user->id, 'guests_count' => 2,
            'payment_method' => $gateway, 'payment_plan' => 'down',
            'check_in' => now()->addDays(15)->toDateString(), 'check_out' => now()->addDays(16)->toDateString(),
        ]);
        Sanctum::actingAs($user);

        return [$booking, $units[1], $units[2]];
    }

    public function test_stale_quote_requires_reconfirmation_and_committed_date_change_replays(): void
    {
        [$booking, $unit, $extra] = $this->reservation('cash');
        SystemSetting::set('reschedule_fee_percent', '5');
        $selection = [
            'new_accommodation_unit_id' => $unit->id, 'add_unit_ids' => [$extra->id],
            'reschedule_check_in' => now()->addDays(17)->toDateString(),
            'reschedule_check_out' => now()->addDays(18)->toDateString(),
        ];
        $endpoint = "/api/bookings/{$booking->id}/modify";
        $quote = $this->postJson("$endpoint/preview", $selection)
            ->assertOk()->assertJsonPath('proposed.financials.booking_total_centavos', 180000)->json('quote_token');
        $unit->update(['price_per_night' => 1600]);
        $this->postJson($endpoint, $selection + ['quote_token' => $quote], ['Idempotency-Key' => 'reschedule-1'])
            ->assertConflict()->assertJsonPath('code', 'stale_quote')->assertJsonPath('quote.proposed.financials.booking_total_centavos', 190000);
        $this->assertSame(0, (int) $booking->fresh()->reschedule_count);

        $quote = $this->postJson("$endpoint/preview", $selection)->assertOk()->json('quote_token');
        $this->postJson($endpoint, $selection + ['quote_token' => $quote], ['Idempotency-Key' => 'reschedule-2'])
            ->assertOk()->assertJsonPath('status', 'committed')->assertJsonPath('financials.booking_total_centavos', 190000);
        $this->postJson($endpoint, $selection + ['quote_token' => $quote], ['Idempotency-Key' => 'reschedule-2'])
            ->assertOk()->assertJsonPath('financials.reschedule_fee_centavos', 5000);
        $this->assertSame(1, $booking->fresh()->reschedule_count);
        $this->assertSame(2, Booking::count());
        SystemSetting::set('reschedule_fee_percent', '12.99');
        $this->assertSame(5000, $booking->fresh()->financialSummary()['financials']['reschedule_fee_centavos']);
        $this->assertSame('5', $booking->fresh()->policy_snapshot['change_fee_history'][0]['rate']);
    }

    public function test_change_requiring_deposit_stages_until_staff_verifies_it(): void
    {
        Storage::fake('public');
        [$booking, $unit] = $this->reservation('gcash');
        $original = $booking->payment;
        app(BookingService::class)->approvePayment($original);
        $selection = ['new_accommodation_unit_id' => $unit->id];
        $endpoint = "/api/bookings/{$booking->id}/modify";
        $quote = $this->postJson("$endpoint/preview", $selection)
            ->assertOk()->assertJsonPath('proposed.financials.additional_deposit_centavos', 25000)->json('quote_token');
        $paymentId = $this->postJson($endpoint, $selection + ['quote_token' => $quote])
            ->assertAccepted()->assertJsonPath('status', 'awaiting_payment')->json('payment_id');

        $newToken = $this->postJson("$endpoint/preview", $selection)->assertOk()->json('quote_token');
        $this->postJson($endpoint, $selection + ['quote_token' => $newToken])
            ->assertConflict()->assertJsonPath('code', 'duplicate_submission');
        $this->assertSame(2, Payment::count());
        $this->assertNotSame($unit->id, $booking->fresh()->accommodation_unit_id);
        $payment = Payment::findOrFail($paymentId);
        $this->actingAs($booking->user, 'web')
            ->get(route('tourist.payments.send', $payment))
            ->assertOk()
            ->assertSee('id="paysendProof"', false)
            ->assertDontSee('Pay with GCash Now (Open Screen)');
        $this->post(route('tourist.payments.upload-proof', $payment), [
            'from' => 'page',
            'amount_sent' => '250.00',
            'reference_number' => '0123456789012',
            'proof_image' => UploadedFile::fake()->image('deposit.jpg'),
        ])->assertSessionHasNoErrors()->assertRedirect(route('tourist.bookings.receipt', $booking));
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame(50000, $booking->fresh()->financialSummary()['financials']['verified_payments_centavos']);

        $staff = User::factory()->create(['role' => 'admin']);
        $this->actingAs($staff, 'web')->post(route('payments.approve', $payment))
            ->assertSessionHas('success', 'Payment approved successfully.');
        $this->assertSame($unit->id, $booking->fresh()->accommodation_unit_id);
        $this->assertSame(75000, $booking->fresh()->financialSummary()['financials']['verified_payments_centavos']);
        $this->assertSame(500.0, $original->fresh()->amountCollected());

        SystemSetting::set('cancellation_fee_percent', '1.25');
        $preview = app(BookingService::class)->previewCancellation($booking->fresh());
        $this->assertSame(18.75, $preview['cancellation_fee'], json_encode($preview));
        app(BookingService::class)->cancel($booking->fresh(), 'Guest cancelled amended stay');
        $summary = $booking->fresh()->financialSummary()['financials'];
        $this->assertSame(75000, $summary['verified_payments_centavos']);
        $this->assertSame(1875, $summary['cancellation_settlement_centavos'], json_encode($booking->fresh()->policy_snapshot['cancellation_fee_snapshot']));
        $this->assertSame(73125, $summary['refund_due_centavos']);
        $this->assertSame('731.25', $booking->refundRequests()->sole()->refund_amount);
        $this->assertSame(500.0, $original->fresh()->amountCollected());

        SystemSetting::set('cancellation_fee_percent', '0');
        $this->assertSame(1875, $booking->fresh()->policy_snapshot['cancellation_fee_snapshot']['amount_centavos']);
        $this->assertSame(1875, $booking->fresh()->financialSummary()['financials']['cancellation_settlement_centavos']);
    }

    public function test_downgrade_keeps_verified_collection_and_allows_one_overpayment_request(): void
    {
        [$booking, , $cheaper] = $this->reservation('gcash');
        $original = $booking->payment;
        app(BookingService::class)->approvePayment($original);
        $endpoint = "/api/bookings/{$booking->id}";
        $selection = ['new_accommodation_unit_id' => $cheaper->id];
        $quote = $this->postJson("$endpoint/modify/preview", $selection)->assertOk()->json('quote_token');
        $this->postJson("$endpoint/modify", $selection + ['quote_token' => $quote])
            ->assertOk()
            ->assertJsonPath('financials.overpayment_centavos', 25000)
            ->assertJsonPath('financials.remaining_balance_centavos', 0);
        $this->assertSame(500.0, $original->fresh()->amountCollected());
        $this->getJson("$endpoint/actions")->assertOk()->assertJsonPath('actions.request_refund.allowed', true);
        $id = $this->postJson("$endpoint/refund", ['refund_method' => 'gcash'])
            ->assertAccepted()->assertJsonPath('refund_request.eligible_amount_centavos', 25000)->json('refund_request.id');
        $this->postJson("$endpoint/refund", ['refund_method' => 'gcash'])
            ->assertAccepted()->assertJsonPath('refund_request.id', $id);
        $this->assertDatabaseCount('refund_requests', 1);
    }

    public function test_public_availability_and_owned_allocation_exclusion_agree(): void
    {
        [$booking] = $this->reservation('cash');
        $dateQuery = http_build_query([
            'check_in' => $booking->checkInDate()->toDateString(),
            'check_out' => $booking->checkOutDate()->toDateString(),
        ]);
        $unit = $booking->accommodation_unit_id;
        $this->getJson("/booking/availability?$dateQuery")
            ->assertOk()->assertJsonPath("availability.$unit.available", false)
            ->assertJsonMissingPath("units.$unit.0.booking_id")->assertJsonMissingPath("units.$unit.0.ref");
        $ownerEndpoint = "/tourist/accommodations/$unit/check-availability?$dateQuery&booking_id={$booking->id}";
        $this->getJson($ownerEndpoint)->assertOk()->assertJsonPath('available', true);

        Sanctum::actingAs(User::factory()->create(['role' => 'tourist']));
        $this->getJson($ownerEndpoint)->assertForbidden();
    }

    public function test_adding_multiple_rooms_and_a_cottage_then_removing_the_cottage_reconciles_the_group(): void
    {
        [$booking, $room, $extraRoom] = $this->reservation('cash');
        $cottage = AccommodationUnit::create([
            'unit_number' => 'Q-COTTAGE', 'unit_type' => 'cottage', 'variant' => 'normal',
            'max_occupancy' => 8, 'price_per_night' => 1234.56, 'is_available' => true,
        ]);

        $this->assertUnpaidChange($booking, ['add_unit_ids' => [$room->id, $extraRoom->id]], 275000);
        $this->assertSame(3, $booking->fresh()->groupSiblings()->count());

        $this->assertUnpaidChange($booking, ['add_unit_ids' => [$cottage->id]], 398456);
        $added = $booking->fresh()->groupSiblings()->sole('accommodation_unit_id', $cottage->id);
        $this->assertDatabaseHas('bookings', ['id' => $added->id, 'total_amount' => 1234.56]);

        $this->assertUnpaidChange($booking, ['remove_booking_ids' => [$added->id]], 275000);
        $this->assertSame(Booking::STATUS_CANCELLED, $added->fresh()->status);
        $this->assertSame(3, $booking->fresh()->groupSiblings()->count());
    }

    public function test_expired_free_reschedule_requires_a_new_quote_before_dates_change(): void
    {
        [$booking] = $this->reservation('cash');
        SystemSetting::set('reschedule_fee_percent', '0');
        $checkIn = now()->addDays(17)->toDateString();
        $selection = [
            'new_accommodation_unit_id' => $booking->accommodation_unit_id,
            'reschedule_check_in' => $checkIn,
            'reschedule_check_out' => now()->addDays(18)->toDateString(),
        ];
        $endpoint = "/api/bookings/{$booking->id}/modify";
        $quote = $this->postJson("$endpoint/preview", $selection)->assertOk()->json('quote_token');

        $this->travel(11)->minutes();
        $this->postJson($endpoint, $selection + ['quote_token' => $quote])
            ->assertConflict()->assertJsonPath('code', 'stale_quote');
        $this->assertSame(0, (int) $booking->fresh()->reschedule_count);
        $this->assertUnpaidChange($booking, $selection, 100000);
        $this->assertSame($checkIn, $booking->fresh()->checkInDate()->toDateString());
        $this->assertSame(1, (int) $booking->fresh()->reschedule_count);
    }

    private function assertUnpaidChange(Booking $booking, array $selection, int $total): void
    {
        $selection += ['new_accommodation_unit_id' => $booking->accommodation_unit_id];
        $endpoint = "/api/bookings/{$booking->id}/modify";
        $quote = $this->postJson("$endpoint/preview", $selection)->assertOk();
        $result = $this->postJson($endpoint, $selection + ['quote_token' => $quote->json('quote_token')])
            ->assertOk()->assertJsonPath('status', 'committed');

        $expected = [
            'booking_total_centavos' => $total,
            'verified_payments_centavos' => 0,
            'completed_refunds_centavos' => 0,
            'remaining_balance_centavos' => $total,
            'overpayment_centavos' => 0,
            'promotion_discount_centavos' => 0,
            'statutory_discount_centavos' => 0,
            'modification_fee_centavos' => 0,
            'reschedule_fee_centavos' => 0,
        ];
        $booking = $booking->fresh();
        foreach ($expected as $key => $value) {
            $quote->assertJsonPath("proposed.financials.$key", $value);
            $result->assertJsonPath("financials.$key", $value);
            $this->assertSame($value, $booking->financialSummary()['financials'][$key]);
        }
        $this->assertSame($total, $booking->groupSiblings()->sum(fn (Booking $item) => BookingFinancials::centavos($item->total_amount)));
        $this->assertSame(Booking::STATUS_PENDING, $booking->status);
        $this->assertSame('pending', $booking->payment->status);
        $this->assertFalse($booking->refundRequests()->exists());
    }
}
