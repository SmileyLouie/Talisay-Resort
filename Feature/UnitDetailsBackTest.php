<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnitDetailsBackTest extends TestCase
{
    use RefreshDatabase;

    private function unit(): AccommodationUnit
    {
        return AccommodationUnit::create([
            'unit_number' => 'ROOM 3', 'unit_type' => 'room', 'variant' => 'deluxe',
            'max_occupancy' => 2, 'price_per_night' => 2000, 'is_available' => true,
        ]);
    }

    public function test_back_to_booking_only_shows_when_opened_from_the_booking_list(): void
    {
        $unit = $this->unit();

        $this->get(route('public.unit', $unit))
            ->assertOk()
            ->assertDontSee('Back to booking')
            ->assertSee('Book or Reserve');

        $back = '/booking?check_in=2027-01-05&stay=night&kind=room&check_out=2027-01-07&room_style=deluxe';
        $this->get(route('public.unit', [$unit, 'back' => $back]))
            ->assertOk()
            ->assertSee('Back to booking')
            ->assertSee('href="'.e($back).'"', false)
            ->assertSee('Book this for my dates')
            ->assertSee(e('/booking?check_in=2027-01-05&stay=night&check_out=2027-01-07&unit='.$unit->id), false);
    }

    public function test_back_link_ignores_addresses_outside_the_booking_page(): void
    {
        $unit = $this->unit();

        foreach (['https://evil.example/booking', '//evil.example', '/booking//evil', '/login', 'javascript:alert(1)'] as $back) {
            $this->get(route('public.unit', [$unit, 'back' => $back]))
                ->assertOk()
                ->assertDontSee('Back to booking');
        }
    }
}
