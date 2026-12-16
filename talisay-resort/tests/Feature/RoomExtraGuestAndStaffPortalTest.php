<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\StaffPermission;
use App\Models\User;
use App\Exceptions\BookingConflictException;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoomExtraGuestAndStaffPortalTest extends TestCase
{
    use RefreshDatabase;

    private function makeKidAddonRoom(float $extraFee = 0.0): AccommodationUnit
    {
        return AccommodationUnit::create([
            'unit_number' => 'ROOM TEST-' . random_int(1000, 9999),
            'unit_type' => 'room',
            'variant' => 'standard',
            'max_adults' => 2,
            'max_children' => 0,
            'max_occupancy' => 2,
            'extra_guests_allowed' => 2,
            'extra_guest_max_age' => 3,
            'extra_guest_fee' => $extraFee,
            'price_per_night' => 2000.00,
            'price_per_hour' => 250.00,
            'is_available' => true,
            'status' => AccommodationUnit::STATUS_AVAILABLE,
        ]);
    }

    public function test_room_kid_addon_allows_two_adults_plus_two_kids_aged_three_and_below(): void
    {
        $unit = $this->makeKidAddonRoom(0.0);
        $tourist = User::where('role', 'tourist')->first() ?? User::factory()->create(['role' => 'tourist']);

        $checkIn = now('Asia/Manila')->addDays(15)->format('Y-m-d');
        $checkOut = now('Asia/Manila')->addDays(16)->format('Y-m-d');

        $bookings = app(BookingService::class)->createGroup([$unit], [
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'stay_type' => 'night',
            'adults' => 2,
            'children' => 2,
            'guests_count' => 4,
            'user_id' => $tourist->id,
            'booking_source' => 'online',
            'payment_method' => 'gcash',
            'guest_manifest' => [
                ['first_name' => 'Ana', 'last_name' => 'Santos', 'age' => 32],
                ['first_name' => 'Ben', 'last_name' => 'Santos', 'age' => 34],
                ['first_name' => 'Mia', 'last_name' => 'Santos', 'age' => 3],
                ['first_name' => 'Leo', 'last_name' => 'Santos', 'age' => 1],
            ],
        ]);

        $this->assertCount(1, $bookings);
        $booking = $bookings[0];
        $this->assertEquals(4, $booking->guests_count);
        $this->assertEquals(2000.00, (float) $booking->total_amount);
        $this->assertStringContainsString('+2 extra kids (age 3 & below · Free)', $unit->partyLabel());
    }

    public function test_room_kid_addon_rejects_extra_adults(): void
    {
        $unit = $this->makeKidAddonRoom(0.0);
        $tourist = User::where('role', 'tourist')->first() ?? User::factory()->create(['role' => 'tourist']);

        $this->expectException(BookingConflictException::class);

        app(BookingService::class)->createGroup([$unit], [
            'check_in' => now('Asia/Manila')->addDays(18)->format('Y-m-d'),
            'check_out' => now('Asia/Manila')->addDays(19)->format('Y-m-d'),
            'stay_type' => 'night',
            'adults' => 3,
            'children' => 0,
            'guests_count' => 3,
            'user_id' => $tourist->id,
            'booking_source' => 'online',
            'payment_method' => 'gcash',
        ]);
    }

    public function test_room_kid_addon_rejects_over_age_child_in_manifest(): void
    {
        $unit = $this->makeKidAddonRoom(0.0);
        $tourist = User::where('role', 'tourist')->first() ?? User::factory()->create(['role' => 'tourist']);

        $this->expectException(BookingConflictException::class);

        app(BookingService::class)->createGroup([$unit], [
            'check_in' => now('Asia/Manila')->addDays(20)->format('Y-m-d'),
            'check_out' => now('Asia/Manila')->addDays(21)->format('Y-m-d'),
            'stay_type' => 'night',
            'adults' => 2,
            'children' => 1,
            'guests_count' => 3,
            'user_id' => $tourist->id,
            'booking_source' => 'online',
            'payment_method' => 'gcash',
            'guest_manifest' => [
                ['first_name' => 'Ana', 'last_name' => 'Santos', 'age' => 32],
                ['first_name' => 'Ben', 'last_name' => 'Santos', 'age' => 34],
                ['first_name' => 'Carlo', 'last_name' => 'Santos', 'age' => 8],
            ],
        ]);
    }

    public function test_paid_extra_guest_fee_adds_to_total_and_price_breakdown(): void
    {
        $unit = $this->makeKidAddonRoom(300.00);
        $tourist = User::where('role', 'tourist')->first() ?? User::factory()->create(['role' => 'tourist']);

        $bookings = app(BookingService::class)->createGroup([$unit], [
            'check_in' => now('Asia/Manila')->addDays(22)->format('Y-m-d'),
            'check_out' => now('Asia/Manila')->addDays(23)->format('Y-m-d'),
            'stay_type' => 'night',
            'adults' => 2,
            'children' => 2,
            'guests_count' => 4,
            'user_id' => $tourist->id,
            'booking_source' => 'online',
            'payment_method' => 'gcash',
            'guest_manifest' => [
                ['first_name' => 'Ana', 'last_name' => 'Santos', 'age' => 32],
                ['first_name' => 'Ben', 'last_name' => 'Santos', 'age' => 34],
                ['first_name' => 'Mia', 'last_name' => 'Santos', 'age' => 3],
                ['first_name' => 'Leo', 'last_name' => 'Santos', 'age' => 2],
            ],
        ]);

        // Base 2000 + (2 extra kids * 300 * 1 night) = 2600 (VAT-inclusive)
        $this->assertEquals(2600.00, (float) $bookings[0]->total_amount);
    }

    public function test_staff_portal_all_assigned_routes_return_200_with_synced_ui(): void
    {
        $staff = User::create([
            'name' => 'QA Staff Officer',
            'email' => 'qa-staff-' . random_int(1000, 9999) . '@talisayresort.test',
            'password' => bcrypt('password'),
            'role' => 'staff',
            'is_active' => true,
            'account_status' => 'active',
            'staff_id' => 'STF-QA01',
            'position' => 'Front Desk Officer',
            'department' => 'Front Office',
        ]);

        foreach (StaffPermission::MODULES as $modKey => $meta) {
            StaffPermission::updateOrCreate(
                ['user_id' => $staff->id, 'module' => $modKey],
                ['actions' => array_values($meta['actions'] ?? ['view'])]
            );
        }
        foreach (['reviews' => ['view', 'approve', 'reject', 'block_comment'], 'tour' => ['view', 'manage'], 'chatbot' => ['view', 'manage']] as $extraMod => $extraActs) {
            StaffPermission::updateOrCreate(
                ['user_id' => $staff->id, 'module' => $extraMod],
                ['actions' => $extraActs]
            );
        }

        $routes = [
            '/staff/dashboard',
            '/bookings',
            '/bookings/check-ins',
            '/payments',
            '/refunds',
            '/accommodations',
            '/accommodations/cottages',
            '/notifications',
            '/reviews',
            '/activities-manage',
            '/tour-manage',
            '/chatbot',
            '/housekeeping',
            '/reports',
            '/admin/global-search?q=t',
        ];

        foreach ($routes as $uri) {
            $resp = $this->actingAs($staff)->get($uri);
            $resp->assertStatus(200);
        }

        // Verify Staff Dashboard contains upgraded Check-In & Out + Refunds links
        $dash = $this->actingAs($staff)->get('/staff/dashboard');
        $dash->assertSee('Check-In', false);
        $dash->assertSee('Refunds', false);
    }
}
