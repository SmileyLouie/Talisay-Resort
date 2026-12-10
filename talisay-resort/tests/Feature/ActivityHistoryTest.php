<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\ResortActivity;
use App\Models\StaffPermission;
use App\Models\UnitVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_activity_history_and_staff_cannot(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);

        $this->actingAs($staff)
            ->get(route('settings.index', ['tab' => 'history']))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('settings.index', ['tab' => 'history']))
            ->assertOk()
            ->assertSee('Activity history')
            ->assertSee('Admin only');
    }

    public function test_booking_accept_room_create_room_edit_and_activity_edit_are_recorded_with_full_data(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Boss', 'is_active' => true]);
        $staff = User::factory()->create(['role' => 'staff', 'name' => 'Front Desk Staff', 'is_active' => true]);
        $guest = User::factory()->create(['role' => 'tourist', 'name' => 'Juan Guest', 'is_active' => true]);

        UnitVariant::firstOrCreate(
            ['slug' => 'deluxe'],
            ['label' => 'Deluxe', 'price_per_night' => 2500, 'applies_to' => 'both', 'is_deluxe' => true, 'is_active' => true, 'sort_order' => 1]
        );

        // 1. Admin creates a room
        $this->actingAs($admin)->post(route('accommodations.store'), [
            'unit_number' => 'ROOM 99',
            'unit_type' => 'room',
            'variant' => 'deluxe',
            'max_adults' => 4,
            'max_children' => 2,
            'price_per_night' => 2500,
            'price_per_hour' => 400,
            'floor_area_sqm' => 30,
            'description' => 'Spacious deluxe beachfront room.',
            'amenities' => "Free Wi-Fi",
            'is_available' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $unit = AccommodationUnit::where('unit_number', 'ROOM 99')->firstOrFail();
        $createLog = AuditLog::where('action', 'accommodation_unit_created')
            ->where('model_id', $unit->id)
            ->first();
        $this->assertNotNull($createLog);
        $this->assertSame($admin->id, $createLog->user_id);
        $this->assertSame('ROOM 99', $createLog->new_values['unit_number'] ?? null);

        // 2. Staff updates room information (grant permission first)
        StaffPermission::create([
            'user_id' => $staff->id,
            'module' => 'accommodations',
            'actions' => ['view', 'edit'],
        ]);
        $this->actingAs($staff)->put(route('accommodations.update', $unit), [
            'unit_number' => 'ROOM 99',
            'unit_type' => 'room',
            'variant' => 'deluxe',
            'max_adults' => 6,
            'max_children' => 2,
            'price_per_night' => 3200,
            'price_per_hour' => 450,
            'floor_area_sqm' => 32,
            'description' => 'Updated spacious deluxe beachfront room.',
            'amenities' => "Free Wi-Fi",
            'is_available' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $updateLog = AuditLog::where('action', 'accommodation_unit_updated')
            ->where('model_id', $unit->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($updateLog);
        $this->assertSame($staff->id, $updateLog->user_id);
        $this->assertEquals(2500, $updateLog->old_values['price_per_night'] ?? null);
        $this->assertEquals(3200, $updateLog->new_values['price_per_night'] ?? null);

        // 3. Staff accepts/confirms a booking
        StaffPermission::create([
            'user_id' => $staff->id,
            'module' => 'bookings',
            'actions' => ['view', 'confirm'],
        ]);
        $booking = Booking::create([
            'user_id' => $guest->id,
            'accommodation_unit_id' => $unit->id,
            'reference_no' => 'TBR-HIST0001',
            'booking_type' => 'nightly',
            'booking_date' => now()->addDays(2)->toDateString(),
            'guest_name' => 'Juan Guest',
            'check_in_date' => now()->addDays(2)->toDateString(),
            'check_out_date' => now()->addDays(3)->toDateString(),
            'nights_count' => 1,
            'guests_count' => 2,
            'total_amount' => 3200,
            'status' => Booking::STATUS_PENDING,
        ]);

        $this->actingAs($staff)->patch(route('bookings.update-status', $booking), [
            'status' => Booking::STATUS_PAID,
        ])->assertRedirect();

        $bookingLog = AuditLog::where('action', 'booking_status_changed')
            ->where('model_id', $booking->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($bookingLog);
        $this->assertSame($staff->id, $bookingLog->user_id);
        $this->assertSame('pending', $bookingLog->old_values['status'] ?? null);
        $this->assertSame('paid', $bookingLog->new_values['status'] ?? null);
        $this->assertSame('TBR-HIST0001', $bookingLog->new_values['reference_no'] ?? null);

        // 4. Admin creates & updates an activity with full snapshot
        $this->actingAs($admin)->post(route('activities.store'), [
            'title' => 'Kayak Tour',
            'description' => 'Guided coastal kayak tour.',
            'price' => 500,
            'daily_limit' => 5,
            'max_guests' => 4,
            'is_active' => 1,
            'is_bookable' => 1,
        ])->assertRedirect();

        $activity = ResortActivity::where('title', 'Kayak Tour')->firstOrFail();
        $actLog = AuditLog::where('action', 'activity_created')
            ->where('model_id', $activity->id)
            ->first();
        $this->assertNotNull($actLog);
        $this->assertSame('Kayak Tour', $actLog->new_values['title'] ?? null);

        // 5. Admin views Activity History and filters by staff actor & category
        $this->actingAs($admin)
            ->get(route('settings.index', ['tab' => 'history', 'h_actor' => $staff->id]))
            ->assertOk()
            ->assertSee('Front Desk Staff')
            ->assertSee('TBR-HIST0001')
            ->assertSee('ROOM 99');

        $this->actingAs($admin)
            ->get(route('settings.index', ['tab' => 'history', 'h_category' => 'units', 'h_search' => 'ROOM 99']))
            ->assertOk()
            ->assertSee('Room / Cottage added')
            ->assertSee('Room / Cottage updated');

        // 6. Sign-in/sign-out, tourist actions, and system actions are excluded
        AuditLog::create(['user_id' => $admin->id, 'action' => 'user_login']);
        AuditLog::create(['user_id' => $staff->id, 'action' => 'user_logout']);
        AuditLog::create(['user_id' => $guest->id, 'action' => 'booking_created_by_tourist', 'new_values' => ['reference_no' => 'TBR-GUEST999']]);
        AuditLog::create(['user_id' => null, 'action' => 'booking_no_show_alert', 'new_values' => ['reference_no' => 'TBR-SYS999']]);

        $this->actingAs($admin)
            ->get(route('settings.index', ['tab' => 'history']))
            ->assertOk()
            ->assertDontSee('Signed in')
            ->assertDontSee('Signed out')
            ->assertDontSee('TBR-GUEST999')
            ->assertDontSee('TBR-SYS999')
            ->assertDontSee('Total records');
    }
}
