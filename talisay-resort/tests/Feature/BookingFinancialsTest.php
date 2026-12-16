<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingFinancialsTest extends TestCase
{
    use RefreshDatabase;

    public function test_centavo_conversion_keeps_fractional_pesos_for_decimal_and_float_inputs(): void
    {
        $financials = \App\Services\Pricing\BookingFinancials::class;
        $this->assertSame(1875, $financials::centavos(18.75));
        $this->assertSame(1875, $financials::centavos('18.75'));
        $this->assertSame(101, $financials::centavos(1.005));
        $this->assertSame(-101, $financials::centavos(-1.005));
    }

    public function test_group_summary_reconciles_verified_money_and_ignores_pending_receipts(): void
    {
        $user = User::factory()->create(['role' => 'tourist']);
        $unit = AccommodationUnit::create([
            'unit_number' => 'FIN-1', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 2, 'price_per_night' => 5000, 'is_available' => true,
        ]);
        $lead = Booking::create([
            'user_id' => $user->id, 'accommodation_unit_id' => $unit->id, 'group_reference_no' => 'FIN-TEST',
            'reference_no' => 'FIN-LEAD', 'booking_date' => '2027-01-01',
            'check_in_date' => '2027-01-01', 'check_out_date' => '2027-01-02', 'nights_count' => 1,
            'status' => 'paid', 'guests_count' => 2, 'total_amount' => 5000,
        ]);
        $item = $lead->replicate(['reference_no']);
        $item->reference_no = 'FIN-OTHER';
        $item->save();
        Payment::create([
            'booking_id' => $lead->id, 'gateway' => 'gcash', 'status' => 'success', 'amount' => 3500,
            'metadata' => ['amount_collected' => 3500, 'payment_plan' => 'down', 'down_payment_percent' => 50,
                'refund_sent' => ['amount' => 500]],
        ]);
        Payment::create([
            'booking_id' => $item->id, 'gateway' => 'gcash', 'status' => 'pending', 'amount' => 2500,
            'transaction_id' => '0123456789012',
            'metadata' => ['payment_plan' => 'down', 'down_payment_percent' => 50],
        ]);

        Sanctum::actingAs($user);
        $this->getJson("/api/bookings/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('reservation_status', 'confirmed')
            ->assertJsonPath('payment_status', 'partially_paid')
            ->assertJsonPath('financials.booking_total_centavos', 1000000)
            ->assertJsonPath('financials.verified_payments_centavos', 350000)
            ->assertJsonPath('financials.completed_refunds_centavos', 50000)
            ->assertJsonPath('financials.net_payments_centavos', 300000)
            ->assertJsonPath('financials.remaining_balance_centavos', 700000)
            ->assertJsonPath('financials.required_deposit_centavos', 500000)
            ->assertJsonPath('financials.additional_deposit_centavos', 200000);

        $receipt = $this->getJson("/api/bookings/{$lead->id}/receipt?format=financials")
            ->assertOk()->assertJsonPath('financials.remaining_balance_centavos', 700000);
        $this->assertSame('PHP', $receipt->json('financials.currency'));
        $this->getJson("/api/bookings/{$lead->id}/receipt")
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertSame(500000, $item->financialSummary(false)['financials']['booking_total_centavos']);
    }
}
