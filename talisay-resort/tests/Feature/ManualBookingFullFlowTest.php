<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\Discount;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManualBookingFullFlowTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function makeCottage(float $rate = 3500.0): AccommodationUnit
    {
        return AccommodationUnit::create([
            'unit_number' => 'COTTAGE MAN-' . random_int(100, 999),
            'unit_type' => 'cottage',
            'variant' => 'deluxe',
            'max_adults' => 20,
            'max_children' => 0,
            'max_occupancy' => 20,
            'price_per_night' => $rate,
            'is_available' => true,
            'status' => AccommodationUnit::STATUS_AVAILABLE,
        ]);
    }

    public function test_manual_walk_in_cottage_with_guest_roster_per_guest_discounts_and_partial_cash_payment(): void
    {
        $admin = $this->makeAdmin();
        $cottage = $this->makeCottage(3500.0);

        $senior = Discount::create([
            'name' => 'Senior Citizen Discount',
            'code' => 'SC20',
            'type' => Discount::TYPE_PERCENT,
            'value' => 20,
            'applies_to' => 'all',
            'requires_id' => true,
            'is_active' => true,
        ]);
        $student = Discount::create([
            'name' => 'Student Discount',
            'code' => 'STU10',
            'type' => Discount::TYPE_PERCENT,
            'value' => 10,
            'applies_to' => 'all',
            'requires_id' => true,
            'is_active' => true,
        ]);

        $checkIn = now('Asia/Manila')->addDays(10)->format('Y-m-d');
        $checkOut = now('Asia/Manila')->addDays(11)->format('Y-m-d');

        $resp = $this->actingAs($admin)->post(route('bookings.manual-store'), [
            'guest_type' => 'walk_in',
            'first_name' => 'Roberto',
            'middle_name' => 'Cruz',
            'last_name' => 'Mendoza',
            'guest_phone' => '09178426391',
            'accommodation_unit_ids' => [$cottage->id],
            'booking_date' => $checkIn,
            'check_out_date' => $checkOut,
            'stay_type' => 'night',
            'adults' => 3,
            'children' => 2,
            'payment_method' => 'cash',
            'manual_payment_plan' => 'partial',
            'manual_amount_paid' => '2000',
            'cash_tendered' => '2500',
            'guests' => [
                ['first_name' => 'Roberto', 'middle_name' => 'Cruz', 'last_name' => 'Mendoza', 'age' => 42],
                ['first_name' => 'Lola Elena', 'last_name' => 'Mendoza', 'age' => 68, 'discount_id' => $senior->id, 'id_number' => 'OSCA-8812', 'verified_in_person' => '1'],
                ['first_name' => 'Marco', 'last_name' => 'Mendoza', 'age' => 19, 'discount_id' => $student->id, 'id_number' => 'STU-4421', 'verified_in_person' => '1'],
                ['first_name' => 'Anna', 'last_name' => 'Mendoza', 'age' => 12],
                ['first_name' => 'Baby Mia', 'last_name' => 'Mendoza', 'age' => 2],
            ],
        ]);

        $resp->assertSessionHasNoErrors();
        $resp->assertRedirect(route('bookings.index'));

        $booking = Booking::with(['guests', 'discountClaims', 'payment'])->latest('id')->firstOrFail();
        $this->assertEquals(5, $booking->guests->count());
        $this->assertEquals(2, $booking->discountClaims->count());
        $this->assertTrue($booking->discountClaims->every(fn ($c) => $c->status === 'approved'));

        // Proportional share for 5 guests on ₱3,500 cottage: ₱700/guest
        // Senior 20% of ₱700 = ₱140; Student 10% of ₱700 = ₱70; Total discount = ₱210; Net total = ₱3,290
        $this->assertEquals(210.00, round((float) $booking->discount_amount, 2));
        $this->assertEquals(3290.00, round((float) $booking->total_amount, 2));

        // Partial payment verification
        $pay = $booking->payment;
        $this->assertNotNull($pay);
        $this->assertEquals('success', $pay->status);
        $this->assertEquals(2000.00, round((float) $pay->amount, 2));
        $this->assertEquals(2000.00, round((float) $pay->amountCollected(), 2));
        $this->assertEquals(1290.00, round((float) $booking->balanceDue(), 2));
        $this->assertEquals(2500.00, round((float) ($pay->metadata['cash_tendered'] ?? 0), 2));
        $this->assertEquals(500.00, round((float) ($pay->metadata['cash_change'] ?? 0), 2));

        // Connected across Bookings & Payment Detail pages
        $this->actingAs($admin)->get(route('bookings.index'))
            ->assertOk()
            ->assertSee('Lola Elena Mendoza')
            ->assertSee('OSCA-8812');

        $this->actingAs($admin)->get(route('payments.show', $pay))
            ->assertOk()
            ->assertSee('2,500.00')
            ->assertSee('500.00')
            ->assertSee('Lola Elena Mendoza');
    }

    public function test_manual_booking_room_kid_addon_rejects_over_age_child_in_roster(): void
    {
        $admin = $this->makeAdmin();
        $room = AccommodationUnit::create([
            'unit_number' => 'ROOM KID-2',
            'unit_type' => 'room',
            'variant' => 'standard',
            'max_adults' => 2,
            'max_children' => 0,
            'max_occupancy' => 2,
            'extra_guests_allowed' => 2,
            'extra_guest_max_age' => 3,
            'extra_guest_fee' => 0,
            'price_per_night' => 2000,
            'price_per_hour' => 250,
            'is_available' => true,
            'status' => AccommodationUnit::STATUS_AVAILABLE,
        ]);

        $resp = $this->actingAs($admin)->post(route('bookings.manual-store'), [
            'guest_type' => 'walk_in',
            'first_name' => 'Carlos',
            'last_name' => 'Reyes',
            'guest_phone' => '09178426392',
            'accommodation_unit_ids' => [$room->id],
            'booking_date' => now('Asia/Manila')->addDays(12)->format('Y-m-d'),
            'check_out_date' => now('Asia/Manila')->addDays(13)->format('Y-m-d'),
            'stay_type' => 'night',
            'adults' => 2,
            'children' => 1,
            'payment_method' => 'cash',
            'manual_payment_plan' => 'full',
            'guests' => [
                ['first_name' => 'Carlos', 'last_name' => 'Reyes', 'age' => 35],
                ['first_name' => 'Maria', 'last_name' => 'Reyes', 'age' => 33],
                ['first_name' => 'Toby', 'last_name' => 'Reyes', 'age' => 8],
            ],
        ]);

        $resp->assertSessionHas('error');
        $this->assertEquals(0, Booking::count());
    }

    public function test_manual_booking_pay_later_sets_pending_status_and_full_balance(): void
    {
        $admin = $this->makeAdmin();
        $cottage = $this->makeCottage(3000.0);

        $resp = $this->actingAs($admin)->post(route('bookings.manual-store'), [
            'guest_type' => 'walk_in',
            'first_name' => 'Dante',
            'last_name' => 'Lopez',
            'guest_phone' => '09178426393',
            'accommodation_unit_ids' => [$cottage->id],
            'booking_date' => now('Asia/Manila')->addDays(14)->format('Y-m-d'),
            'check_out_date' => now('Asia/Manila')->addDays(15)->format('Y-m-d'),
            'stay_type' => 'night',
            'adults' => 2,
            'children' => 0,
            'payment_method' => 'cash',
            'manual_payment_plan' => 'pay_later',
        ]);

        $resp->assertSessionHasNoErrors();
        $booking = Booking::with('payment')->latest('id')->firstOrFail();
        $this->assertEquals(Booking::STATUS_PENDING, $booking->status);
        $this->assertEquals('pending', $booking->payment->status);
        $this->assertEquals(0.00, round((float) $booking->payment->amountCollected(), 2));
        $this->assertEquals(3000.00, round((float) $booking->payment->amount, 2));
        $this->assertEquals(3000.00, round((float) $booking->paymentCoverageStatus()['balance'], 2));
    }

    public function test_manual_booking_full_gcash_records_reference_and_zero_balance(): void
    {
        $admin = $this->makeAdmin();
        $cottage = $this->makeCottage(2500.0);

        $resp = $this->actingAs($admin)->post(route('bookings.manual-store'), [
            'guest_type' => 'walk_in',
            'first_name' => 'Grace',
            'last_name' => 'Diaz',
            'guest_phone' => '09178426394',
            'accommodation_unit_ids' => [$cottage->id],
            'booking_date' => now('Asia/Manila')->addDays(16)->format('Y-m-d'),
            'check_out_date' => now('Asia/Manila')->addDays(17)->format('Y-m-d'),
            'stay_type' => 'night',
            'adults' => 2,
            'children' => 0,
            'payment_method' => 'gcash',
            'manual_payment_plan' => 'full',
            'payment_reference' => 'GCASH-DESK-9981',
        ]);

        $resp->assertSessionHasNoErrors();
        $booking = Booking::with('payment')->latest('id')->firstOrFail();
        $this->assertEquals(Booking::STATUS_PAID, $booking->status);
        $this->assertEquals('success', $booking->payment->status);
        $this->assertEquals(2500.00, round((float) $booking->payment->amountCollected(), 2));
        $this->assertEquals(0.00, round((float) $booking->balanceDue(), 2));
        $this->assertEquals('GCASH-DESK-9981', $booking->payment->guestReference());
    }
}
