<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\HousekeepingRequest;
use App\Models\HousekeepingTask;
use App\Models\StaffPermission;
use App\Models\User;
use App\Services\BookingService;
use App\Services\HousekeepingService;
use App\Support\HousekeepingStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HousekeepingModuleTest extends TestCase
{
    use RefreshDatabase;

    private function makeUnit(): AccommodationUnit
    {
        return AccommodationUnit::create([
            'unit_number' => 'ROOM 9',
            'unit_type' => 'room',
            'variant' => 'Standard',
            'max_occupancy' => 2,
            'price_per_night' => 1500,
            'is_available' => true,
            'housekeeping_status' => HousekeepingStatus::CLEAN,
            'sort_order' => 1,
        ]);
    }

    private function makeCheckedInBooking(User $guest, AccommodationUnit $unit): Booking
    {
        $booking = Booking::create([
            'user_id' => $guest->id,
            'accommodation_unit_id' => $unit->id,
            'reference_no' => 'TBR-HK'.strtoupper(substr(uniqid(), -6)),
            'booking_type' => 'regular',
            'status' => Booking::STATUS_CHECKED_IN,
            'check_in_date' => now()->toDateString(),
            'check_out_date' => now()->addDay()->toDateString(),
            'guests_count' => 2,
            'total_amount' => 1500,
            'booking_date' => now()->toDateString(),
        ]);

        \App\Models\Payment::create([
            'booking_id' => $booking->id,
            'amount' => 1500,
            'gateway' => 'cash',
            'status' => 'success',
            'metadata' => ['payment_plan' => 'full', 'amount_collected' => 1500],
        ]);

        return $booking;
    }

    public function test_housekeeping_dashboard_requires_permission(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'is_active' => true, 'account_status' => 'active']);

        $this->actingAs($staff)->get(route('housekeeping.index'))
            ->assertRedirect();

        StaffPermission::create([
            'user_id' => $staff->id,
            'module' => 'housekeeping',
            'actions' => ['view', 'manage_tasks'],
        ]);

        $this->actingAs($staff)->get(route('housekeeping.index'))
            ->assertOk()
            ->assertSee('Housekeeping');
    }

    public function test_checked_in_guest_can_request_housekeeping_via_api(): void
    {
        $guest = User::factory()->create(['role' => 'tourist', 'is_active' => true]);
        $unit = $this->makeUnit();
        $booking = $this->makeCheckedInBooking($guest, $unit);

        $response = $this->actingAs($guest, 'sanctum')->postJson('/api/housekeeping/requests', [
            'booking_id' => $booking->id,
            'service_type' => 'replace_towels',
            'priority' => 'normal',
            'notes' => 'Extra towels please',
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('housekeeping_requests', [
            'booking_id' => $booking->id,
            'service_type' => 'replace_towels',
            'status' => 'pending',
        ]);
        $this->assertSame(HousekeepingStatus::REQUESTED, $unit->fresh()->housekeeping_status);
    }

    public function test_checked_in_guest_can_request_housekeeping_from_my_bookings(): void
    {
        $guest = User::factory()->create(['role' => 'tourist', 'is_active' => true]);
        $unit = $this->makeUnit();
        $booking = $this->makeCheckedInBooking($guest, $unit);

        $this->actingAs($guest)
            ->get(route('tourist.bookings'))
            ->assertOk()
            ->assertSee('Request housekeeping');

        $this->actingAs($guest)
            ->post(route('tourist.bookings.housekeeping', $booking), [
                'service_type' => 'replace_towels',
                'priority' => 'high',
                'notes' => 'Need fresh towels',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('housekeeping_requests', [
            'booking_id' => $booking->id,
            'user_id' => $guest->id,
            'service_type' => 'replace_towels',
            'status' => 'pending',
        ]);
    }

    public function test_guest_cannot_request_for_someone_elses_booking(): void
    {
        $owner = User::factory()->create(['role' => 'tourist']);
        $intruder = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit();
        $booking = $this->makeCheckedInBooking($owner, $unit);

        $this->actingAs($intruder, 'sanctum')->postJson('/api/housekeeping/requests', [
            'booking_id' => $booking->id,
            'service_type' => 'general_cleaning',
        ])->assertStatus(422);
    }

    public function test_admin_can_assign_and_staff_can_complete_task(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $staff = User::factory()->create([
            'role' => 'staff',
            'is_active' => true,
            'account_status' => 'active',
            'department' => 'Housekeeping',
            'position' => 'Housekeeping Attendant',
        ]);
        StaffPermission::create([
            'user_id' => $staff->id,
            'module' => 'housekeeping',
            'actions' => ['view', 'manage_tasks'],
        ]);

        $unit = $this->makeUnit();
        $service = app(HousekeepingService::class);
        $task = $service->createManualTask($admin, [
            'accommodation_unit_id' => $unit->id,
            'assigned_to' => $staff->id,
            'category' => 'general_cleaning',
            'title' => 'Clean ROOM 9',
            'priority' => 'high',
            'requires_inspection' => false,
        ]);

        $this->assertSame('pending', $task->status);

        $updated = $service->updateTaskStatus($task, 'accepted', $staff);
        $updated = $service->updateTaskStatus($updated, 'in_progress', $staff);
        $updated = $service->updateTaskStatus($updated, 'completed', $staff);

        $this->assertSame('completed', $updated->status);
        $this->assertSame(HousekeepingStatus::CLEAN, $unit->fresh()->housekeeping_status);
    }

    public function test_checkout_marks_unit_dirty_and_creates_task(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit();
        $booking = $this->makeCheckedInBooking($guest, $unit);

        $this->actingAs($admin);
        app(BookingService::class)->changeStatus($booking, Booking::STATUS_CHECKED_OUT);

        $this->assertSame(HousekeepingStatus::DIRTY, $unit->fresh()->housekeeping_status);
        $this->assertTrue(
            HousekeepingTask::where('accommodation_unit_id', $unit->id)->exists()
        );
    }

    public function test_staff_mobile_login_requires_housekeeping_access(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email' => 'hk@talisayresort.com',
            'password' => bcrypt('password'),
            'is_active' => true,
            'account_status' => 'active',
        ]);

        $this->postJson('/api/mobile/staff/login', [
            'login' => 'hk@talisayresort.com',
            'password' => 'password',
        ])->assertStatus(422);

        StaffPermission::create([
            'user_id' => $staff->id,
            'module' => 'housekeeping',
            'actions' => ['view', 'manage_tasks'],
        ]);

        $this->postJson('/api/mobile/staff/login', [
            'login' => 'hk@talisayresort.com',
            'password' => 'password',
        ])->assertOk()->assertJsonStructure(['token', 'user', 'modules']);
    }
}
