<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManualBookingCheckInMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private function seedAdminAndUnit(): array
    {
        PaymentMethod::firstOrCreate(
            ['code' => 'cash'],
            ['name' => 'Cash', 'icon' => 'bi-cash', 'is_active' => true, 'sort_order' => 1]
        );

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $unit = AccommodationUnit::create([
            'unit_number' => 'ROOM 01',
            'unit_type' => 'room',
            'variant' => 'normal',
            'max_adults' => 4,
            'max_children' => 2,
            'max_occupancy' => 6,
            'price_per_night' => 1500,
            'price_per_hour' => 250,
            'is_available' => true,
        ]);

        return [$admin, $unit];
    }

    public function test_manual_booking_for_today_with_check_in_now_appears_immediately_on_checkins_page(): void
    {
        [$admin, $unit] = $this->seedAdminAndUnit();

        $today = now('Asia/Manila')->toDateString();
        $tomorrow = now('Asia/Manila')->addDay()->toDateString();

        $this->actingAs($admin)
            ->post(route('bookings.manual-store'), [
                'guest_type' => 'walk_in',
                'first_name' => 'Louie',
                'last_name' => 'Calacat',
                'guest_phone' => '09631180498',
                'accommodation_unit_ids' => [$unit->id],
                'booking_date' => $today,
                'check_out_date' => $tomorrow,
                'stay_type' => 'night',
                'check_in_time' => '13:16',
                'adults' => 2,
                'children' => 0,
                'payment_method' => 'cash',
                'check_in_now' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('bookings.index'));

        $booking = Booking::latest('id')->firstOrFail();

        $this->assertSame(Booking::STATUS_CHECKED_IN, $booking->status);
        $this->assertSame(Booking::PAY_FULLY_PAID, $booking->payment_status);
        $this->assertSame(Booking::CHECKIN_CHECKED_IN, $booking->checkin_status);
        $this->assertNotNull($booking->checked_in_at);
        $this->assertSame($admin->id, (int) $booking->checked_in_by);

        $inLabel = now('Asia/Manila')->format('m/d/Y');
        $outLabel = now('Asia/Manila')->addDay()->format('m/d/Y');

        $this->actingAs($admin)
            ->get(route('bookings.checkins'))
            ->assertOk()
            ->assertSee($booking->reference_no)
            ->assertSee($inLabel)
            ->assertSee($outLabel)
            ->assertSee('Checked-in');
    }

    public function test_manual_booking_saved_as_paid_for_today_syncs_payment_status_and_can_check_in_from_checkins_page(): void
    {
        [$admin, $unit] = $this->seedAdminAndUnit();

        $today = now('Asia/Manila')->toDateString();
        $tomorrow = now('Asia/Manila')->addDay()->toDateString();

        $this->actingAs($admin)
            ->post(route('bookings.manual-store'), [
                'guest_type' => 'walk_in',
                'first_name' => 'Ana',
                'last_name' => 'Reyes',
                'guest_phone' => '09174829164',
                'accommodation_unit_ids' => [$unit->id],
                'booking_date' => $today,
                'check_out_date' => $tomorrow,
                'stay_type' => 'night',
                'adults' => 1,
                'children' => 0,
                'payment_method' => 'cash',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('bookings.index'));

        $booking = Booking::latest('id')->firstOrFail();
        $this->assertSame(Booking::STATUS_PAID, $booking->status);
        $this->assertSame(Booking::PAY_FULLY_PAID, $booking->payment_status);
        $this->assertSame(Booking::CHECKIN_WAITING, $booking->checkin_status);

        $this->actingAs($admin)
            ->get(route('bookings.checkins'))
            ->assertOk()
            ->assertSee($booking->reference_no)
            ->assertSee('Ready to Check-in')
            ->assertSee('Check In');

        $this->actingAs($admin)
            ->post(route('bookings.check-in', $booking))
            ->assertSessionHas('success');

        $booking->refresh();
        $this->assertSame(Booking::STATUS_CHECKED_IN, $booking->status);
        $this->assertNotNull($booking->checked_in_at);
    }

    public function test_future_manual_booking_stays_paid_even_if_check_in_now_sent_and_shows_on_selected_date(): void
    {
        [$admin, $unit] = $this->seedAdminAndUnit();

        $futureIn = now('Asia/Manila')->addDays(3)->toDateString();
        $futureOut = now('Asia/Manila')->addDays(4)->toDateString();

        $this->actingAs($admin)
            ->post(route('bookings.manual-store'), [
                'guest_type' => 'walk_in',
                'first_name' => 'Pedro',
                'last_name' => 'Cruz',
                'guest_phone' => '09185930274',
                'accommodation_unit_ids' => [$unit->id],
                'booking_date' => $futureIn,
                'check_out_date' => $futureOut,
                'stay_type' => 'night',
                'adults' => 2,
                'children' => 0,
                'payment_method' => 'cash',
                'check_in_now' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('bookings.index'));

        $booking = Booking::latest('id')->firstOrFail();
        $this->assertSame(Booking::STATUS_PAID, $booking->status);
        $this->assertSame(Booking::PAY_FULLY_PAID, $booking->payment_status);
        $this->assertNull($booking->checked_in_at);

        $this->actingAs($admin)
            ->get(route('bookings.checkins', ['scope' => 'date', 'date' => $futureIn]))
            ->assertOk()
            ->assertSee($booking->reference_no)
            ->assertSee(now('Asia/Manila')->addDays(3)->format('m/d/Y'));
    }
}
