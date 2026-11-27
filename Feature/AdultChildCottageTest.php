<?php

namespace Tests\Feature;

use App\Exceptions\BookingConflictException;
use App\Models\AccommodationUnit;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdultChildCottageTest extends TestCase
{
    use RefreshDatabase;

    private function cottage(array $extra = []): AccommodationUnit
    {
        return AccommodationUnit::create($extra + [
            'unit_number' => 'COTTAGE 1', 'unit_type' => 'cottage', 'variant' => 'normal',
            'max_adults' => 4, 'max_children' => 2, 'max_occupancy' => 6,
            'price_per_night' => 2500, 'is_available' => true,
        ]);
    }

    public function test_admin_saves_a_guest_total_for_cottages_and_cottages_get_no_hourly_rate(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->post('/accommodations', [
            'unit_number' => 'COTTAGE 1', 'unit_type' => 'cottage', 'variant' => 'normal',
            'price_per_night' => 2500, 'price_per_hour' => 300, 'max_guests' => 6,
        ])->assertSessionHasNoErrors();

        $cottage = AccommodationUnit::where('unit_type', 'cottage')->firstOrFail();
        $this->assertSame(6, (int) $cottage->max_adults);
        $this->assertSame(0, (int) $cottage->max_children);
        $this->assertSame(6, (int) $cottage->max_occupancy);
        $this->assertNull($cottage->price_per_hour);
        $this->assertFalse($cottage->allowsHourly());
        $this->assertSame('6 guests', $cottage->partyLabel());

        $this->post('/accommodations', [
            'unit_number' => 'COTTAGE 2', 'unit_type' => 'cottage', 'variant' => 'normal',
            'price_per_night' => 2500, 'max_adults' => 4, 'max_children' => 2,
        ])->assertSessionHasErrors('max_guests');

        $this->put('/accommodations/'.$cottage->id, [
            'unit_number' => 'COTTAGE 1', 'unit_type' => 'cottage', 'variant' => 'premium',
            'price_per_night' => 2600, 'max_guests' => 9,
        ])->assertSessionHasNoErrors();
        $this->assertSame(9, (int) $cottage->fresh()->max_occupancy);
        $this->assertSame(0, (int) $cottage->fresh()->max_children);

        $this->post('/accommodations', [
            'unit_number' => 'ROOM 2', 'unit_type' => 'room', 'variant' => 'normal',
            'price_per_night' => 1500, 'price_per_hour' => 125, 'max_adults' => 2, 'max_children' => 1,
        ])->assertSessionHasNoErrors();
        $room = AccommodationUnit::where('unit_number', 'ROOM 2')->firstOrFail();
        $this->assertSame('2 adults · 1 child', $room->partyLabel());

        $this->post('/accommodations', [
            'unit_number' => 'ROOM 1', 'unit_type' => 'room', 'variant' => 'normal',
            'price_per_night' => 1500, 'max_adults' => 2,
        ])->assertSessionHasErrors('price_per_hour');

        $this->post('/accommodations', [
            'unit_number' => 'ROOM 1', 'unit_type' => 'room', 'variant' => 'normal',
            'price_per_night' => 1500, 'price_per_hour' => 125, 'max_children' => 1,
        ])->assertSessionHasErrors('max_adults');
    }

    public function test_cottages_count_every_guest_together_and_rooms_keep_child_places(): void
    {
        $cottage = $this->cottage();

        $this->assertSame('6 guests', $cottage->partyLabel());
        $this->assertNull($cottage->partyProblem(4, 2));
        $this->assertNull($cottage->partyProblem(6, 0));
        $this->assertNull($cottage->partyProblem(1, 5));
        $this->assertSame('COTTAGE 1 fits up to 6 guests.', $cottage->partyProblem(7, 0));
        $this->assertNotNull($cottage->partyProblem(4, 3));

        $room = AccommodationUnit::create([
            'unit_number' => 'ROOM 9', 'unit_type' => 'room', 'variant' => 'normal',
            'max_adults' => 2, 'max_children' => 1, 'max_occupancy' => 3, 'price_per_night' => 1000, 'is_available' => true,
        ]);
        $this->assertNull($room->partyProblem(1, 2));
        $this->assertNotNull($room->partyProblem(3, 0));

        $old = AccommodationUnit::create([
            'unit_number' => 'ROOM 1', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 3, 'price_per_night' => 1000, 'is_available' => true,
        ]);
        $this->assertSame(3, $old->adultLimit());
        $this->assertSame(0, $old->childLimit());
        $this->assertTrue($old->allowsHourly());
    }

    public function test_cottages_cannot_be_booked_by_the_hour(): void
    {
        $this->travelTo('2026-11-14 08:00:00');
        $cottage = $this->cottage();

        $this->expectException(BookingConflictException::class);
        $this->expectExceptionMessage('Cottages are booked by the night only.');

        app(BookingService::class)->createRegular([
            'unit' => $cottage, 'check_in' => '2026-11-20', 'stay_type' => 'hour',
            'hours_count' => 3, 'hour_start' => '10:00', 'guests_count' => 2,
            'payment_method' => 'cash', 'user_id' => User::factory()->create(['role' => 'tourist'])->id,
        ]);
    }

    public function test_booking_rejects_more_adults_than_the_unit_allows(): void
    {
        $this->travelTo('2026-11-14 08:00:00');
        $cottage = $this->cottage();

        $this->expectException(BookingConflictException::class);
        $this->expectExceptionMessage('capacity limit of 6 guests for COTTAGE 1');

        app(BookingService::class)->createRegular([
            'unit' => $cottage, 'check_in' => '2026-11-20', 'check_out' => '2026-11-21',
            'guests_count' => 7, 'adults' => 6, 'children' => 1,
            'payment_method' => 'cash', 'user_id' => User::factory()->create(['role' => 'tourist'])->id,
        ]);
    }

    public function test_app_api_marks_cottages_as_nightly_only(): void
    {
        $this->travelTo('2026-11-14 08:00:00');
        $cottage = $this->cottage();

        $this->getJson('/api/mobile/units')
            ->assertOk()
            ->assertJsonPath('units.0.max_adults', 6)
            ->assertJsonPath('units.0.max_children', 0)
            ->assertJsonPath('units.0.allows_hourly', false)
            ->assertJsonPath('units.0.hourly_rate', null);

        $this->getJson('/api/mobile/units/'.$cottage->id.'/availability?check_in=2026-11-20&stay_type=hour&hours_count=2&hour_start=10:00')
            ->assertStatus(422)
            ->assertJsonValidationErrors('stay_type');
    }
}
