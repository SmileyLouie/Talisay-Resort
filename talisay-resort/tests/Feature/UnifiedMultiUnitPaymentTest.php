<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\BookingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnifiedMultiUnitPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $guest;
    private AccommodationUnit $room1;
    private AccommodationUnit $room2;
    private AccommodationUnit $cottage1;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00', 'Asia/Manila'));

        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'account_status' => 'active']);
        $this->guest = User::factory()->create(['role' => 'tourist', 'is_active' => true, 'account_status' => 'active', 'name' => 'Carlos Group']);

        $this->room1 = AccommodationUnit::create([
            'unit_number' => 'Room 201', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 2, 'price_per_night' => 1500, 'is_available' => true,
        ]);
        $this->room2 = AccommodationUnit::create([
            'unit_number' => 'Room 202', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 2, 'price_per_night' => 1500, 'is_available' => true,
        ]);
        $this->cottage1 = AccommodationUnit::create([
            'unit_number' => 'Cottage 201', 'unit_type' => 'cottage', 'variant' => 'deluxe',
            'max_occupancy' => 6, 'price_per_night' => 3500, 'is_available' => true,
        ]);

        PaymentMethod::updateOrCreate(['code' => 'gcash'], [
            'name' => 'GCash', 'kind' => 'ewallet', 'account_name' => 'Talisay Resort',
            'account_number' => '09170000000', 'is_active' => true, 'sort_order' => 1,
        ]);
        PaymentMethod::updateOrCreate(['code' => 'cash'], [
            'name' => 'Cash on arrival', 'kind' => 'cash', 'is_active' => true, 'sort_order' => 2,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_multi_unit_downpayment_shows_as_one_row_with_comma_units_variants_and_collects_group_balance(): void
    {
        $group = app(BookingService::class)->createGroup(
            [$this->room1, $this->room2, $this->cottage1],
            [
                'check_in' => '2026-12-20',
                'check_out' => '2026-12-21',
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
        $sharedRef = $lead->displayReference();
        $expectedVariants = implode(', ', [
            $this->room1->variant_label,
            $this->room2->variant_label,
            $this->cottage1->variant_label,
        ]);

        // 1. /payments displays ONE unified row with comma-separated units, comma-separated variants, and combined 50% downpayment (₱3,250.00)
        $listHtml = $this->actingAs($this->admin)
            ->get(route('payments.index'))
            ->assertOk()
            ->assertSee($sharedRef)
            ->assertSee('3 Units')
            ->assertSee('Room 201, Room 202, Cottage 201')
            ->assertSee($expectedVariants)
            ->assertSee('₱3,250.00', false)
            ->getContent();

        preg_match('/<tbody[^>]*>(.*?)<\/tbody>/s', $listHtml, $tbody);
        $this->assertSame(1, substr_count($tbody[1] ?? '', '<tr'));

        // 2. Opening a sibling payment URL redirects cleanly to the lead payment detail page
        $this->actingAs($this->admin)
            ->get(route('payments.show', $sib2->payment))
            ->assertRedirect(route('payments.show', $lead->payment));

        // 3. Lead payment detail page shows all 3 units, variants, combined total ₱6,500.00
        $this->actingAs($this->admin)
            ->get(route('payments.show', $lead->payment))
            ->assertOk()
            ->assertSee($sharedRef)
            ->assertSee('3 Units')
            ->assertSee('Room 201, Room 202, Cottage 201')
            ->assertSee($expectedVariants)
            ->assertSee('6 guests');

        // 4. Approve lead payment -> confirms all 3 units; remaining group balance is ₱3,250.00
        $this->actingAs($this->admin)
            ->post(route('payments.approve', $lead->payment))
            ->assertRedirect();

        $this->assertSame(['paid', 'paid', 'paid'], Booking::orderBy('id')->pluck('status')->all());
        $this->assertSame(3250.0, $lead->fresh()->groupBalanceDue());
        $this->assertGroupCollections($lead, 'partially_paid', 325000, 325000);

        // 5. Collect the combined remaining balance (₱3,250.00) on the lead payment -> entire group becomes Fully Paid
        $this->actingAs($this->admin)
            ->post(route('payments.collect-balance', $lead->payment), [
                'balance_amount' => 3250.00,
                'balance_method' => 'cash',
                'balance_reference' => 'OR-GRP-01',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame(0.0, $lead->fresh()->groupBalanceDue());
        $this->assertSame(6500.0, $lead->payment->fresh()->groupAmountCollected());
        $this->assertGroupCollections($lead, 'fully_paid', 650000, 0);
    }

    private function assertGroupCollections(Booking $lead, string $paymentStatus, int $paid, int $balance): void
    {
        $summary = $lead->fresh()->financialSummary();
        $financials = $summary['financials'];
        $this->assertSame('confirmed', $summary['reservation_status']);
        $this->assertSame($paymentStatus, $summary['payment_status']);
        $this->assertSame(650000, $financials['booking_total_centavos']);
        $this->assertSame($paid, $financials['verified_payments_centavos']);
        $this->assertSame(0, $financials['completed_refunds_centavos']);
        $this->assertSame($balance, $financials['remaining_balance_centavos']);
        $this->assertSame(0, $financials['overpayment_centavos']);
        $this->assertSame(0, $financials['promotion_discount_centavos'] + $financials['statutory_discount_centavos']);
        $this->assertSame(0, $financials['modification_fee_centavos'] + $financials['reschedule_fee_centavos']);
        $this->assertFalse($lead->refundRequests()->exists());
    }

    public function test_multi_unit_cash_on_arrival_collects_group_cash_across_all_units(): void
    {
        $group = app(BookingService::class)->createGroup(
            [$this->room1, $this->cottage1],
            [
                'check_in' => '2026-12-22',
                'check_out' => '2026-12-23',
                'guests_count' => 4,
                'adults' => 4,
                'children' => 0,
                'user_id' => $this->guest->id,
                'payment_method' => 'cash',
                'payment_plan' => 'full',
                'booking_source' => 'online',
            ]
        );

        [$lead, $sib2] = $group;

        // Collect ₱5,000.00 (₱1,500 Room 201 + ₱3,500 Cottage 201) via lead payment
        $this->actingAs($this->admin)
            ->post(route('payments.collect-cash', $lead->payment), [
                'cash_amount' => 5000.00,
                'cash_reference' => 'OR-CASH-GRP',
                'cash_remarks' => 'Paid in full at desk',
                'cash_received_confirm' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame(['paid', 'paid'], Booking::whereIn('id', [$lead->id, $sib2->id])->orderBy('id')->pluck('status')->all());
        $this->assertSame(5000.0, $lead->payment->fresh()->groupAmountCollected());
        $this->assertSame(0.0, $lead->fresh()->groupBalanceDue());
    }

    public function test_payment_detail_breakdown_stays_synced_after_room_change(): void
    {
        \App\Models\TaxConfiguration::create([
            'tax_name' => 'VAT',
            'registration_type' => \App\Models\TaxConfiguration::TYPE_VAT,
            'vat_rate' => 12.00,
            'pricing_method' => \App\Models\TaxConfiguration::METHOD_INCLUSIVE,
            'is_active' => true,
            'effective_from' => now()->toDateString(),
        ]);

        $upgradedRoom = AccommodationUnit::create([
            'unit_number' => 'Room 999', 'unit_type' => 'room', 'variant' => 'deluxe',
            'max_occupancy' => 4, 'price_per_night' => 2000, 'is_available' => true,
        ]);

        $group = app(BookingService::class)->createGroup(
            [$this->room1, $this->room2],
            [
                'check_in' => '2026-12-26',
                'check_out' => '2026-12-27',
                'guests_count' => 2,
                'adults' => 2,
                'children' => 0,
                'user_id' => $this->guest->id,
                'payment_method' => 'cash',
                'payment_plan' => 'down',
                'booking_source' => 'online',
            ]
        );

        [$lead] = $group;

        // Change Unit 1 from Room 201 (₱1,500) to Room 999 (₱2,000) -> combined total becomes ₱3,500.00
        app(BookingService::class)->changeUnit($lead->fresh(['accommodationUnit', 'payment']), $upgradedRoom);

        $this->actingAs($this->admin)
            ->get(route('payments.show', $lead->payment))
            ->assertOk()
            ->assertSee('Room 999')
            ->assertDontSee('Room 201')
            ->assertSee('₱3,500.00', false)
            ->assertSee('₱3,125.00', false)
            ->assertSee('₱375.00', false);
    }
}
