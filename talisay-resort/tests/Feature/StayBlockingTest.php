<?php

namespace Tests\Feature;

use App\Exceptions\BookingConflictException;
use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StayBlockingTest extends TestCase
{
    use RefreshDatabase;

    private AccommodationUnit $room;
    private AccommodationUnit $other;
    private User $guest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-01 09:00:00');
        $this->guest = User::factory()->create(['role' => 'tourist']);
        $this->room = AccommodationUnit::create([
            'unit_number' => 'ROOM 1', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 4, 'price_per_night' => 1200, 'price_per_hour' => 150, 'is_available' => true,
        ]);
        $this->other = AccommodationUnit::create([
            'unit_number' => 'ROOM 2', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 4, 'price_per_night' => 1200, 'price_per_hour' => 150, 'is_available' => true,
        ]);
    }

    private function night(AccommodationUnit $unit, string $in, string $out): Booking
    {
        return app(BookingService::class)->createRegular([
            'unit' => $unit, 'check_in' => $in, 'check_out' => $out, 'guests_count' => 2,
            'payment_method' => 'cash', 'user_id' => $this->guest->id,
        ]);
    }

    private function hour(AccommodationUnit $unit, string $day, string $start, int $hours = 2): Booking
    {
        return app(BookingService::class)->createRegular([
            'unit' => $unit, 'check_in' => $day, 'stay_type' => 'hour', 'hours_count' => $hours, 'hour_start' => $start,
            'guests_count' => 2, 'payment_method' => 'cash', 'user_id' => $this->guest->id,
        ]);
    }

    private function refused(callable $book, string $message): void
    {
        try {
            $book();
            $this->fail('The booking should have been refused.');
        } catch (BookingConflictException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    public function test_a_room_booked_by_the_night_cannot_be_booked_by_the_hour_until_check_out(): void
    {
        $this->night($this->room, '2026-12-10', '2026-12-12');

        $this->refused(fn () => $this->hour($this->room, '2026-12-10', '08:00'), 'already booked by the night');
        $this->refused(fn () => $this->hour($this->room, '2026-12-11', '13:00'), 'already booked by the night');
        $this->refused(fn () => $this->hour($this->room, '2026-12-12', '09:00'), 'already booked by the night');

        $this->assertNotNull($this->hour($this->room, '2026-12-12', '13:00'));
        $this->assertNotNull($this->hour($this->other, '2026-12-11', '09:00'));
    }

    public function test_an_hourly_visit_on_the_last_morning_blocks_the_overnight_stay(): void
    {
        $this->hour($this->room, '2026-12-12', '08:00');

        $this->expectException(BookingConflictException::class);
        $this->night($this->room, '2026-12-10', '2026-12-12');
    }

    public function test_back_to_back_overnight_stays_still_share_the_changeover_day(): void
    {
        $this->night($this->room, '2026-12-10', '2026-12-12');

        $this->assertNotNull($this->night($this->room, '2026-12-12', '2026-12-14'));
    }

    public function test_a_full_resort_booking_closes_every_room_by_the_night_and_by_the_hour(): void
    {
        app(BookingService::class)->createSpecialResort([
            'check_in' => '2026-12-20', 'check_out' => '2026-12-22', 'guests_count' => 40,
            'payment_method' => 'cash', 'user_id' => $this->guest->id,
        ]);

        foreach ([$this->room, $this->other] as $unit) {
            $this->refused(fn () => $this->night($unit, '2026-12-21', '2026-12-23'), 'The full resort is booked');
            $this->refused(fn () => $this->hour($unit, '2026-12-20', '08:00'), 'The full resort is booked');
            $this->refused(fn () => $this->hour($unit, '2026-12-22', '10:00'), 'The full resort is booked');
        }
        $this->assertNotNull($this->night($this->room, '2026-12-18', '2026-12-20'));

        $this->get(route('public.booking'))
            ->assertOk()
            ->assertSee('const FULL_RESORT = [', false)
            ->assertSee('"check_in":"2026-12-20","check_out":"2026-12-22"', false);
    }
}
