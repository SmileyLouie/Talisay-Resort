<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingHoursTest extends TestCase
{
    use RefreshDatabase;

    public function test_booking_hours_follow_the_admin_settings(): void
    {
        SystemSetting::set('opening_time', '07:00');
        SystemSetting::set('closing_time', '16:30');

        $this->getJson(route('public.booking.hours'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['opening' => '07:00', 'closing' => '16:30']);

        SystemSetting::set('closing_time', '18:00');

        $this->getJson(route('public.booking.hours'))->assertJson(['closing' => '18:00']);
    }

    public function test_exclusive_calendar_greys_out_every_booked_date(): void
    {
        $this->travelTo('2026-11-13 09:00:00');
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = AccommodationUnit::create([
            'unit_number' => 'Room 09', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 2, 'price_per_night' => 1000, 'is_available' => true,
        ]);
        $book = fn (string $ref, string $in, string $out, string $status) => Booking::create([
            'reference_no' => $ref, 'booking_type' => 'regular', 'booking_source' => 'online',
            'user_id' => $guest->id, 'accommodation_unit_id' => $unit->id,
            'booking_date' => $in, 'check_in_date' => $in, 'check_out_date' => $out,
            'nights_count' => 1, 'guests_count' => 2, 'status' => $status, 'total_amount' => 1000,
        ]);
        $busy = $book('TBR-BUSY1', '2026-11-20', '2026-11-22', Booking::STATUS_PAID);
        $book('TBR-GONE1', '2026-11-25', '2026-11-26', 'cancelled');
        $book('TBR-PAST1', '2026-11-01', '2026-11-03', Booking::STATUS_PAID);

        $this->assertSame([['booking_id' => $busy->id, 'check_in' => '2026-11-20', 'check_out' => '2026-11-22']], Booking::exclusiveBlockedRanges());
        $this->assertTrue(Booking::hasSpecialResortConflict('2026-11-21', '2026-11-23'));
        $this->assertFalse(Booking::hasSpecialResortConflict('2026-11-22', '2026-11-24'));

        $this->get(route('public.booking'))
            ->assertOk()
            ->assertSee('EXCLUSIVE_BUSY', false)
            ->assertSee('2026-11-20', false);
    }

    public function test_booking_page_builds_the_hourly_times_from_live_hours(): void
    {
        $this->get(route('public.booking'))
            ->assertOk()
            ->assertSee('id="hourStart"', false)
            ->assertSee('id="hourEnd"', false)
            ->assertSee('booking\/hours', false);
    }
}
