<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
    }

    public function test_change_requiring_deposit_stages_until_staff_verifies_it(): void
    {
        [$booking, $unit] = $this->reservation('gcash');
        $original = $booking->payment;
        app(BookingService::class)->approvePayment($original);
        $selection = ['new_accommodation_unit_id' => $unit->id];
        $endpoint = "/api/bookings/{$booking->id}/modify";
        $quote = $this->postJson("$endpoint/preview", $selection)
            ->assertOk()->assertJsonPath('proposed.financials.additional_deposit_centavos', 25000)->json('quote_token');
        $paymentId = $this->postJson($endpoint, $selection + ['quote_token' => $quote])
            ->assertAccepted()->assertJsonPath('status', 'awaiting_payment')->json('payment_id');

        $this->assertNotSame($unit->id, $booking->fresh()->accommodation_unit_id);
        $payment = Payment::findOrFail($paymentId);
        $payment->update(['proof_path' => 'payments/test-receipt.jpg', 'transaction_id' => '0123456789012']);
        app(BookingService::class)->approvePayment($payment);
        $this->assertSame($unit->id, $booking->fresh()->accommodation_unit_id);
        $this->assertSame(75000, $booking->fresh()->financialSummary()['financials']['verified_payments_centavos']);
        $this->assertSame(500.0, $original->fresh()->amountCollected());
    }
}
