<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class TouristPortalTest extends TestCase
{
    use RefreshDatabase;

    private function makeUnit(array $overrides = []): AccommodationUnit
    {
        return AccommodationUnit::create(array_merge([
            'unit_number'     => 'Room 01',
            'unit_type'       => 'room',
            'variant'         => 'normal',
            'max_occupancy'   => 4,
            'price_per_night' => 500.00,
            'is_available'    => true,
            'amenities'       => ['Air Conditioning', 'Free Wi-Fi'],
            'description'     => 'Test unit',
        ], $overrides));
    }

    private function makeBooking(User $tourist, AccommodationUnit $unit, array $overrides = []): Booking
    {
        return Booking::create(array_merge([
            'reference_no'          => 'TBR-TEST' . rand(1000, 9999),
            'user_id'               => $tourist->id,
            'accommodation_unit_id' => $unit->id,
            'booking_date'          => now()->addDays(3)->format('Y-m-d'),
            'check_in_date'         => now()->addDays(3)->format('Y-m-d'),
            'check_out_date'        => now()->addDays(4)->format('Y-m-d'),
            'nights_count'          => 1,
            'guests_count'          => 2,
            'status'                => 'pending',
            'total_amount'          => 500.00,
        ], $overrides));
    }

    public function test_tourist_can_login_and_access_tourist_dashboard(): void
    {
        $tourist = User::factory()->create([
            'role'     => 'tourist',
            'password' => bcrypt('password'),
        ]);

        $response = $this->post('/login', [
            'email'    => $tourist->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('home'));

        $this->actingAs($tourist);
        $dashboardResponse = $this->get('/tourist/dashboard');
        $dashboardResponse->assertRedirect(route('home'));
    }

    public function test_tourist_can_place_online_booking(): void
    {
        $tourist = User::factory()->create(['role' => 'tourist']);
        $unit    = $this->makeUnit(['unit_number' => 'Cottage 01', 'price_per_night' => 500.00]);

        $this->actingAs($tourist);

        $response = $this->post('/tourist/bookings', [
            'accommodation_unit_id' => $unit->id,
            'booking_date'          => now()->addDays(2)->format('Y-m-d'),
            'check_in_date'         => now()->addDays(2)->format('Y-m-d'),
            'check_out_date'        => now()->addDays(3)->format('Y-m-d'),
            'nights_count'          => 1,
            'guests_count'          => 2,
            'special_requests'      => 'Cottage near water',
            'payment_method'        => 'card',
            'reference_number'      => 'CARDREF4242',
            'proof_image'           => UploadedFile::fake()->image('receipt.jpg'),
            'agree_terms'           => '1',
        ]);

        $booking = \App\Models\Booking::where('user_id', $tourist->id)->first();
        $this->assertNotNull($booking);
        $response->assertRedirect(route('tourist.bookings.receipt', $booking));

        $this->assertDatabaseHas('bookings', [
            'user_id'               => $tourist->id,
            'accommodation_unit_id' => $unit->id,
            'guests_count'          => 2,
            'status'                => 'pending',
            'booking_source'        => 'online',
        ]);
        $this->assertDatabaseHas('payments', [
            'payment_channel' => 'card',
            'amount'          => 500.00,
        ]);
    }

    public function test_booking_requires_agreeing_to_the_terms(): void
    {
        $tourist = User::factory()->create(['role' => 'tourist']);
        $unit    = $this->makeUnit(['unit_number' => 'Cottage 03']);

        $this->actingAs($tourist)->post('/tourist/bookings', [
            'accommodation_unit_id' => $unit->id,
            'booking_date'          => now()->addDays(3)->format('Y-m-d'),
            'check_out_date'        => now()->addDays(4)->format('Y-m-d'),
            'guests_count'          => 2,
            'payment_method'        => 'card',
            'reference_number'      => 'CARDREF4242',
            'proof_image'           => UploadedFile::fake()->image('receipt.jpg'),
        ])->assertSessionHasErrors('agree_terms');

        $this->assertDatabaseMissing('bookings', ['user_id' => $tourist->id]);
    }

    public function test_terms_page_shows_the_saved_refund_rules_and_house_rules(): void
    {
        \App\Models\SystemSetting::set('full_refund_hours', '72');
        \App\Models\SystemSetting::set('late_refund_hours', '12');
        \App\Models\SystemSetting::set('late_cancellation_refund_percent', '30');
        \App\Models\SystemSetting::set('resort_policies', "No pets on the beach.\nQuiet hours start at 9:00 PM.");

        $this->get(route('public.terms'))
            ->assertOk()
            ->assertSee('Cancel 72 hours or more before your stay')
            ->assertSee('Between 12 and 72 hours before: 30%')
            ->assertSee('No pets on the beach.')
            ->assertSee('Quiet hours start at 9:00 PM.');
    }

    public function test_hourly_stay_must_end_by_closing_time(): void
    {
        \App\Models\SystemSetting::set('closing_time', '18:00');
        $tourist = User::factory()->create(['role' => 'tourist']);
        $unit    = $this->makeUnit(['unit_number' => 'Cottage 04']);
        $hourly  = fn (string $start) => [
            'accommodation_unit_id' => $unit->id,
            'booking_date'          => now()->addDays(2)->format('Y-m-d'),
            'stay_type'             => 'hour',
            'hour_start'            => $start,
            'hours_count'           => 3,
            'guests_count'          => 2,
            'payment_method'        => 'card',
            'reference_number'      => 'CARDREF4242',
            'proof_image'           => UploadedFile::fake()->image('receipt.jpg'),
            'agree_terms'           => '1',
        ];

        $this->actingAs($tourist)->post('/tourist/bookings', $hourly('16:00'))
            ->assertSessionHas('error', fn ($message) => str_contains($message, 'after closing time (6:00 PM)') && str_contains($message, 'Start by 3:00 PM'));
        $this->assertDatabaseMissing('bookings', ['user_id' => $tourist->id]);

        $this->actingAs($tourist)->post('/tourist/bookings', $hourly('15:00'))
            ->assertRedirect();
        $this->assertDatabaseHas('bookings', ['user_id' => $tourist->id, 'hour_start' => '15:00', 'hours_count' => 3]);
    }

    public function test_tourist_cannot_book_with_cash_on_arrival(): void
    {
        $tourist = User::factory()->create(['role' => 'tourist']);
        $unit    = $this->makeUnit(['unit_number' => 'Cottage 02', 'price_per_night' => 800.00]);

        $this->actingAs($tourist);

        $response = $this->from(route('tourist.bookings'))->post('/tourist/bookings', [
            'accommodation_unit_id' => $unit->id,
            'booking_date'          => now()->addDays(3)->format('Y-m-d'),
            'check_in_date'         => now()->addDays(3)->format('Y-m-d'),
            'check_out_date'        => now()->addDays(4)->format('Y-m-d'),
            'nights_count'          => 1,
            'guests_count'          => 3,
            'payment_method'        => 'cash',
            'agree_terms'           => '1',
        ]);

        $response->assertRedirect(route('tourist.bookings'));
        $response->assertSessionHasErrors('payment_method');
        $this->assertDatabaseMissing('bookings', ['user_id' => $tourist->id]);
    }

    public function test_tourist_can_modify_and_upgrade_booking(): void
    {
        $tourist = User::factory()->create(['role' => 'tourist']);
        $unit1   = $this->makeUnit(['unit_number' => 'Room 01', 'price_per_night' => 500.00]);
        $unit2   = $this->makeUnit(['unit_number' => 'Cottage 06', 'unit_type' => 'cottage', 'variant' => 'premium', 'price_per_night' => 1500.00]);

        $booking = $this->makeBooking($tourist, $unit1, [
            'reference_no' => 'TBR-MOD001',
            'status'       => 'paid',
            'total_amount' => 500.00,
        ]);

        $this->actingAs($tourist);

        $response = $this->post("/tourist/bookings/{$booking->id}/modify", [
            'new_accommodation_unit_id' => $unit2->id,
            'modification_notes'        => 'Upgraded to cottage for family comfort',
            'payment_method'            => 'card',
            'reference_number'          => 'CARDREF4242',
            'proof_image'               => UploadedFile::fake()->image('receipt.jpg'),
        ]);

        $response->assertRedirect(route('tourist.bookings'));

        $this->assertDatabaseHas('bookings', [
            'id'                         => $booking->id,
            'accommodation_unit_id'      => $unit2->id,
            'modification_notes'         => 'Upgraded to cottage for family comfort',
        ]);
    }

    public function test_tourist_cannot_modify_pending_booking(): void
    {
        $tourist = User::factory()->create(['role' => 'tourist']);
        $unit1   = $this->makeUnit(['unit_number' => 'Room 01', 'price_per_night' => 500.00]);
        $unit2   = $this->makeUnit(['unit_number' => 'Cottage 06', 'unit_type' => 'cottage', 'variant' => 'premium', 'price_per_night' => 1500.00]);

        $booking = $this->makeBooking($tourist, $unit1, [
            'reference_no' => 'TBR-MODPEND',
            'status'       => 'pending',
            'total_amount' => 500.00,
        ]);

        $this->actingAs($tourist);

        $response = $this->from(route('tourist.bookings'))->post("/tourist/bookings/{$booking->id}/modify", [
            'new_accommodation_unit_id' => $unit2->id,
            'modification_notes'        => 'Should not work while unpaid',
        ]);

        $response->assertRedirect(route('tourist.bookings'));
        $response->assertSessionHas('error');

        $this->assertDatabaseHas('bookings', [
            'id'                    => $booking->id,
            'accommodation_unit_id' => $unit1->id,
            'status'                => 'pending',
        ]);
    }

    public function test_tourist_can_request_special_full_resort_booking(): void
    {
        $tourist = User::factory()->create(['role' => 'tourist']);
        // Controller needs at least one available unit to calculate pricing
        $this->makeUnit(['unit_number' => 'Room 01', 'price_per_night' => 1500.00]);

        $this->actingAs($tourist);

        $response = $this->post('/tourist/bookings/special-resort', [
            'check_in_date'    => now()->addDays(10)->format('Y-m-d'),
            'check_out_date'   => now()->addDays(12)->format('Y-m-d'),
            'guests_count'     => 100,
            'special_requests' => 'Private wedding reception and catering setup',
            'payment_method'        => 'card',
            'reference_number'      => 'CARDREF4242',
            'proof_image'           => UploadedFile::fake()->image('receipt.jpg'),
            'agree_terms'      => '1',
        ]);

        $exclusive = \App\Models\Booking::where('user_id', $tourist->id)->where('booking_type', 'special_resort')->first();
        $this->assertNotNull($exclusive);
        $response->assertRedirect(route('tourist.bookings.receipt', $exclusive));

        $this->assertDatabaseHas('bookings', [
            'user_id'               => $tourist->id,
            'booking_type'          => 'special_resort',
            'admin_approval_status' => 'pending',
            'nights_count'          => 2,
        ]);
    }

    public function test_tourist_can_browse_and_view_accommodation_units(): void
    {
        $tourist = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit([
            'unit_number'     => 'Room 01',
            'variant'         => 'premium',
            'max_occupancy'   => 2,
            'price_per_night' => 2500.00,
            'amenities'       => ['Air-conditioning', 'Bathtub', 'Smart TV'],
            'description'     => 'Luxury room with 360 tour',
        ]);

        $this->actingAs($tourist);

        $indexRes = $this->get('/tourist/accommodations');
        $indexRes->assertStatus(200);
        $indexRes->assertSee('Room 01');

        $detailRes = $this->get("/tourist/accommodations/{$unit->id}");
        $detailRes->assertStatus(200);
        $detailRes->assertSee('Room 01');
        $detailRes->assertSee('Air-conditioning');
    }

    public function test_tourist_can_submit_review(): void
    {
        $tourist = User::factory()->create(['role' => 'tourist']);
        $unit    = $this->makeUnit(['unit_number' => 'Room 03']);
        $booking = $this->makeBooking($tourist, $unit, [
            'reference_no' => 'TBR-TEST123',
            'status'       => 'completed',
            'booking_date' => now()->subDays(2)->format('Y-m-d'),
            'check_in_date'  => now()->subDays(2)->format('Y-m-d'),
            'check_out_date' => now()->subDays(1)->format('Y-m-d'),
        ]);

        $this->actingAs($tourist);

        $response = $this->post('/tourist/reviews', [
            'booking_id' => $booking->id,
            'rating'     => 5,
            'comment'    => 'Amazing resort stay! Friendly staff and clean beach.',
        ]);

        $response->assertRedirect(route('tourist.reviews'));

        $this->assertDatabaseHas('reviews', [
            'user_id'    => $tourist->id,
            'booking_id' => $booking->id,
            'rating'     => 5,
            'comment'    => 'Amazing resort stay! Friendly staff and clean beach.',
        ]);
    }

    public function test_tourist_cannot_submit_duplicate_review(): void
    {
        $tourist = User::factory()->create(['role' => 'tourist']);
        $unit    = $this->makeUnit(['unit_number' => 'Room 04']);
        $booking = $this->makeBooking($tourist, $unit, [
            'reference_no' => 'TBR-DUP001',
            'status'       => 'completed',
            'total_amount' => 500.00,
            'booking_date' => now()->subDays(2)->format('Y-m-d'),
            'check_in_date'  => now()->subDays(2)->format('Y-m-d'),
            'check_out_date' => now()->subDays(1)->format('Y-m-d'),
        ]);

        $this->actingAs($tourist);

        // Submit first review
        $this->post('/tourist/reviews', [
            'booking_id' => $booking->id,
            'rating'     => 5,
            'comment'    => 'First review',
        ]);

        // Submit duplicate review
        $response = $this->post('/tourist/reviews', [
            'booking_id' => $booking->id,
            'rating'     => 4,
            'comment'    => 'Duplicate review attempt',
        ]);

        $response->assertSessionHas('error', 'You have already submitted a review for this booking.');
        $this->assertEquals(1, \App\Models\Review::where('booking_id', $booking->id)->count());
    }

    public function test_tourist_cannot_modify_booking_to_same_unit(): void
    {
        $tourist = User::factory()->create(['role' => 'tourist']);
        $unit    = $this->makeUnit(['unit_number' => 'Room 05']);

        $booking = $this->makeBooking($tourist, $unit, [
            'reference_no' => 'TBR-SAME01',
            'status'       => 'paid',
        ]);

        $this->actingAs($tourist);

        $response = $this->from(route('tourist.bookings'))->post("/tourist/bookings/{$booking->id}/modify", [
            'new_accommodation_unit_id' => $unit->id,
        ]);

        $response->assertRedirect(route('tourist.bookings'));
        $response->assertSessionHas('error');
    }
}
