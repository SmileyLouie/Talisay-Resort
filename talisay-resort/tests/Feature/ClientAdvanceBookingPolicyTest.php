<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\Discount;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClientAdvanceBookingPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function seedUnitAndCash(): AccommodationUnit
    {
        PaymentMethod::firstOrCreate(
            ['code' => 'gcash'],
            [
                'name' => 'GCash',
                'icon' => 'bi-wallet2',
                'is_active' => true,
                'account_name' => 'Talisay Resort',
                'account_number' => '09171234567',
                'sort_order' => 1,
            ]
        );

        return AccommodationUnit::create([
            'unit_number' => 'ROOM 10',
            'unit_type' => 'room',
            'variant' => 'normal',
            'max_adults' => 4,
            'max_children' => 2,
            'max_guests' => 6,
            'price_per_night' => 1800,
            'price_per_hour' => 300,
            'is_available' => true,
        ]);
    }

    public function test_public_booking_page_shows_advance_booking_and_arrival_policy(): void
    {
        $this->seedUnitAndCash();
        $tomorrow = now()->addDay()->format('m/d/Y');

        $this->get('/booking')
            ->assertOk()
            ->assertSee('Booking &amp; Arrival Policy', false)
            ->assertSee($tomorrow)
            ->assertSee('1 year in advance')
            ->assertSee(\App\Support\BookingRules::maxBookingDateDisplay())
            ->assertSee('Standard check-in starts at');
    }

    public function test_client_cannot_book_today_but_can_book_tomorrow(): void
    {
        $unit = $this->seedUnitAndCash();
        $guest = User::factory()->create(['role' => 'tourist', 'is_active' => true]);

        // Booking for today is rejected on client portal
        $this->actingAs($guest)
            ->post(route('tourist.bookings.store'), [
                'accommodation_unit_id' => $unit->id,
                'booking_date' => now()->toDateString(),
                'check_out_date' => now()->addDay()->toDateString(),
                'stay_type' => 'night',
                'guests_count' => 2,
                'payment_method' => 'gcash',
                'proof_later' => '1',
                'agree_terms' => '1',
            ])
            ->assertSessionHasErrors('booking_date');

        // Exclusive booking for today is also rejected on client portal
        $this->actingAs($guest)
            ->post(route('tourist.bookings.special-resort'), [
                'check_in_date' => now()->toDateString(),
                'check_out_date' => now()->addDay()->toDateString(),
                'guests_count' => 10,
                'payment_method' => 'cash',
                'agree_terms' => '1',
            ])
            ->assertSessionHasErrors('check_in_date');

        // Booking for tomorrow succeeds on client portal
        Storage::fake('public');
        $this->actingAs($guest)
            ->post(route('tourist.bookings.store'), [
                'accommodation_unit_id' => $unit->id,
                'booking_date' => now()->addDay()->toDateString(),
                'check_out_date' => now()->addDays(2)->toDateString(),
                'stay_type' => 'night',
                'guests_count' => 2,
                'payment_method' => 'gcash',
                'payment_plan' => 'full',
                'reference_number' => 'GCASH998877',
                'proof_image' => UploadedFile::fake()->image('receipt.jpg'),
                'agree_terms' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }

    public function test_admin_manual_booking_allows_today_right_now_and_auto_calculates_checkout_time(): void
    {
        $unit = $this->seedUnitAndCash();
        PaymentMethod::firstOrCreate(
            ['code' => 'cash'],
            ['name' => 'Cash', 'icon' => 'bi-cash', 'is_active' => true, 'sort_order' => 2]
        );
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        // 1. Per-night walk-in booking for today with custom arrival time 15:30 -> auto checkout 13:30 (22h)
        $this->actingAs($admin)
            ->post(route('bookings.manual-store'), [
                'guest_type' => 'walk_in',
                'first_name' => 'Juan',
                'last_name' => 'Dela Cruz',
                'guest_phone' => '09174829103',
                'accommodation_unit_ids' => [$unit->id],
                'booking_date' => now()->toDateString(),
                'check_out_date' => now()->addDay()->toDateString(),
                'stay_type' => 'night',
                'check_in_time' => '15:30',
                'adults' => 2,
                'children' => 0,
                'payment_method' => 'cash',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $nightBooking = Booking::where('accommodation_unit_id', $unit->id)->latest('id')->firstOrFail();
        $this->assertSame('15:30', $nightBooking->effective_check_in_time);
        $this->assertSame('13:30', $nightBooking->effective_check_out_time);

        // 2. Per-hour walk-in booking for right now on a second room
        $unit2 = AccommodationUnit::create([
            'unit_number' => 'ROOM 11',
            'unit_type' => 'room',
            'variant' => 'normal',
            'max_adults' => 4,
            'max_children' => 2,
            'max_guests' => 6,
            'price_per_night' => 1800,
            'price_per_hour' => 300,
            'is_available' => true,
        ]);

        $nowClock = now()->format('H:i');
        $this->actingAs($admin)
            ->post(route('bookings.manual-store'), [
                'guest_type' => 'walk_in',
                'first_name' => 'Maria',
                'last_name' => 'Santos',
                'guest_phone' => '09185930241',
                'accommodation_unit_ids' => [$unit2->id],
                'booking_date' => now()->toDateString(),
                'stay_type' => 'hour',
                'hour_start' => $nowClock,
                'hours_count' => 3,
                'adults' => 2,
                'children' => 0,
                'payment_method' => 'cash',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $hourBooking = Booking::where('accommodation_unit_id', $unit2->id)->latest('id')->firstOrFail();
        $this->assertSame($nowClock, substr((string) $hourBooking->hour_start, 0, 5));
        $this->assertSame(3, (int) $hourBooking->hours_count);
    }

    public function test_reservations_beyond_one_year_are_rejected_across_client_and_manual_booking(): void
    {
        $unit = $this->seedUnitAndCash();
        PaymentMethod::firstOrCreate(
            ['code' => 'cash'],
            ['name' => 'Cash', 'icon' => 'bi-cash', 'is_active' => true, 'sort_order' => 2]
        );
        $guest = User::factory()->create(['role' => 'tourist', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $beyondOneYear = now()->addYear()->addDay()->toDateString();
        $beyondOneYearOut = now()->addYear()->addDays(2)->toDateString();

        // Client booking > 1 year ahead rejected
        Storage::fake('public');
        $this->actingAs($guest)
            ->post(route('tourist.bookings.store'), [
                'accommodation_unit_id' => $unit->id,
                'booking_date' => $beyondOneYear,
                'check_out_date' => $beyondOneYearOut,
                'stay_type' => 'night',
                'guests_count' => 2,
                'payment_method' => 'gcash',
                'payment_plan' => 'full',
                'reference_number' => 'GCASH554433',
                'proof_image' => UploadedFile::fake()->image('receipt.jpg'),
                'agree_terms' => '1',
            ])
            ->assertSessionHasErrors('booking_date');

        // Client booking starting tomorrow but checking out > 1 year from today rejected
        $this->actingAs($guest)
            ->post(route('tourist.bookings.store'), [
                'accommodation_unit_id' => $unit->id,
                'booking_date' => now()->addDay()->toDateString(),
                'check_out_date' => $beyondOneYear,
                'stay_type' => 'night',
                'guests_count' => 2,
                'payment_method' => 'gcash',
                'payment_plan' => 'full',
                'reference_number' => 'GCASH554434',
                'proof_image' => UploadedFile::fake()->image('receipt.jpg'),
                'agree_terms' => '1',
            ])
            ->assertSessionHasErrors('check_out_date');

        // Admin manual booking > 1 year ahead also rejected
        $this->actingAs($admin)
            ->post(route('bookings.manual-store'), [
                'guest_type' => 'walk_in',
                'first_name' => 'Pedro',
                'last_name' => 'Reyes',
                'guest_phone' => '09174829103',
                'accommodation_unit_ids' => [$unit->id],
                'booking_date' => now()->toDateString(),
                'check_out_date' => $beyondOneYear,
                'stay_type' => 'night',
                'adults' => 2,
                'children' => 0,
                'payment_method' => 'cash',
            ])
            ->assertSessionHasErrors('check_out_date');

        // Booking within 1 year (check-out exactly 1 year from today) succeeds
        $this->actingAs($guest)
            ->post(route('tourist.bookings.store'), [
                'accommodation_unit_id' => $unit->id,
                'booking_date' => now()->addYear()->subDay()->toDateString(),
                'check_out_date' => now()->addYear()->toDateString(),
                'stay_type' => 'night',
                'guests_count' => 2,
                'payment_method' => 'gcash',
                'payment_plan' => 'full',
                'reference_number' => 'GCASH554435',
                'proof_image' => UploadedFile::fake()->image('receipt.jpg'),
                'agree_terms' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }

    public function test_manual_booking_supports_optional_discount_with_accurate_calculation(): void
    {
        $unit = $this->seedUnitAndCash();
        $unit->update(['price_per_night' => 2000]);
        PaymentMethod::firstOrCreate(
            ['code' => 'cash'],
            ['name' => 'Cash', 'icon' => 'bi-cash', 'is_active' => true, 'sort_order' => 2]
        );
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        // Even with zero promotions in DB, the optional Reservation Promotions dropdown is visible
        $this->actingAs($admin)
            ->get(route('bookings.index'))
            ->assertOk()
            ->assertSee('manualDiscountSelect')
            ->assertSee('Reservation Promotions (Optional)')
            ->assertSee('No promotion');

        // Create a 20% reservation-wide commercial promotion and apply it to a Manual Booking
        $discount = Discount::create([
            'name' => 'Early Bird Promo',
            'type' => Discount::TYPE_PERCENT,
            'value' => 20,
            'applies_to' => 'all',
            'min_amount' => 0,
            'requires_id' => false,
            'discount_scope' => Discount::SCOPE_ENTIRE_BOOKING,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->post(route('bookings.manual-store'), [
                'guest_type' => 'walk_in',
                'first_name' => 'Lola',
                'last_name' => 'Maria',
                'guest_phone' => '09174829103',
                'accommodation_unit_ids' => [$unit->id],
                'booking_date' => now()->toDateString(),
                'check_out_date' => now()->addDay()->toDateString(),
                'stay_type' => 'night',
                'adults' => 2,
                'children' => 0,
                'payment_method' => 'cash',
                'discount_id' => $discount->id,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $booking = Booking::where('accommodation_unit_id', $unit->id)->latest('id')->firstOrFail();
        $this->assertSame($discount->id, (int) $booking->discount_id);
        $this->assertEquals(400.00, (float) $booking->discount_amount);
        $this->assertEquals(1600.00, (float) $booking->total_amount);
    }
}
