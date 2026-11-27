<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\BookingScheduleRequest;
use App\Models\Payment;
use App\Models\StaffPermission;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\BookingScheduleRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingScheduleRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\SeparatePortals::class);
        SystemSetting::set('schedule_requests_enabled', '1');
        SystemSetting::set('schedule_requires_approval', '1');
        SystemSetting::set('check_in_time', '14:00');
        SystemSetting::set('check_out_time', '12:00');
        SystemSetting::set('earliest_check_in_time', '08:00');
        SystemSetting::set('latest_check_out_time', '18:00');
        SystemSetting::set('early_check_in_hourly_rate', '100');
        SystemSetting::set('late_check_out_hourly_rate', '100');
        SystemSetting::set('schedule_min_chargeable_hours', '1');
        SystemSetting::set('schedule_max_extra_hours', '6');
        SystemSetting::set('schedule_prep_hours', '2');
        SystemSetting::set('schedule_deadline_hours', '0');
        $this->travelTo('2026-11-10 10:00:00');
    }

    private function makeUnit(array $overrides = []): AccommodationUnit
    {
        return AccommodationUnit::create(array_merge([
            'unit_number' => 'Room '.uniqid(),
            'unit_type' => 'room',
            'variant' => 'normal',
            'max_occupancy' => 4,
            'price_per_night' => 1000,
            'is_available' => true,
        ], $overrides));
    }

    private function makePaidBooking(User $guest, AccommodationUnit $unit, string $in = '2026-11-20', string $out = '2026-11-22'): Booking
    {
        $booking = Booking::create([
            'reference_no' => 'TBR-SCH'.rand(1000, 9999),
            'booking_type' => 'regular',
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'accommodation_unit_id' => $unit->id,
            'booking_date' => $in,
            'check_in_date' => $in,
            'check_out_date' => $out,
            'nights_count' => max(1, (int) \Carbon\Carbon::parse($in)->diffInDays(\Carbon\Carbon::parse($out))),
            'guests_count' => 2,
            'status' => Booking::STATUS_PAID,
            'total_amount' => 2000,
            'stay_type' => 'night',
        ]);

        Payment::create([
            'booking_id' => $booking->id,
            'amount' => 2000,
            'gateway' => 'cash',
            'payment_channel' => 'cash',
            'status' => 'success',
            'is_cash_on_arrival' => true,
            'transaction_id' => 'CASH-'.$booking->id,
            'metadata' => ['stay_total' => 2000, 'paid_amount' => 2000, 'amount_collected' => 2000],
        ]);

        return $booking->fresh(['payment', 'accommodationUnit']);
    }

    private function makeStaff(): User
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        StaffPermission::create([
            'user_id' => $staff->id,
            'module' => 'bookings',
            'actions' => ['view', 'create', 'edit', 'confirm', 'cancel'],
        ]);

        return $staff;
    }

    public function test_early_check_in_preview_pricing_and_approve(): void
    {
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit();
        $booking = $this->makePaidBooking($guest, $unit);

        $this->actingAs($guest)
            ->postJson(route('tourist.bookings.schedule.preview', $booking), [
                'request_type' => 'early_check_in',
                'requested_time' => '10:00',
            ])
            ->assertOk()
            ->assertJsonPath('available', true)
            ->assertJsonPath('additional_hours', 4)
            ->assertJsonPath('amount_due', 400);

        $this->actingAs($guest)
            ->post(route('tourist.bookings.schedule', $booking), [
                'request_type' => 'early_check_in',
                'requested_time' => '10:00',
                'payment_method' => 'card',
                'reference_number' => 'CARDREF4242',
                'proof_image' => \Illuminate\Http\UploadedFile::fake()->image('receipt.jpg'),
            ])
            ->assertRedirect(route('tourist.bookings'));

        $request = BookingScheduleRequest::query()->where('booking_id', $booking->id)->first();
        $this->assertSame(BookingScheduleRequest::STATUS_UNDER_REVIEW, $request->status);
        $this->assertNotNull($request->payment_id);

        $staff = $this->makeStaff();
        $this->actingAs($staff)
            ->post(route('bookings.schedule-requests.approve', $request))
            ->assertRedirect();

        $booking->refresh();
        $request->refresh();
        $this->assertSame(BookingScheduleRequest::STATUS_CONFIRMED, $request->status);
        $this->assertSame('10:00', $booking->effective_check_in_time);
        $this->assertEquals(2400.0, (float) $booking->total_amount);
    }

    public function test_late_check_out_conflict_with_next_guest(): void
    {
        $guest = User::factory()->create(['role' => 'tourist']);
        $nextGuest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit(['unit_number' => 'Room Conflict']);
        $booking = $this->makePaidBooking($guest, $unit, '2026-11-20', '2026-11-22');
        $this->makePaidBooking($nextGuest, $unit, '2026-11-22', '2026-11-24');

        // Next guest arrives 14:00, prep 2h => must leave by 12:00. Late to 16:00 conflicts.
        $this->actingAs($guest)
            ->postJson(route('tourist.bookings.schedule.preview', $booking), [
                'request_type' => 'late_check_out',
                'requested_time' => '16:00',
            ])
            ->assertOk()
            ->assertJsonPath('available', false)
            ->assertJsonFragment(['conflict' => true]);
    }

    public function test_reject_leaves_original_times_intact(): void
    {
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit();
        $booking = $this->makePaidBooking($guest, $unit);
        $service = app(BookingScheduleRequestService::class);
        $request = $service->submit($booking, 'late_check_out', '15:00', 'cash', null, $guest);

        $staff = $this->makeStaff();
        $this->actingAs($staff)
            ->post(route('bookings.schedule-requests.reject', $request), [
                'rejection_reason' => 'Housekeeping cannot finish in time',
            ])
            ->assertRedirect();

        $booking->refresh();
        $this->assertSame(BookingScheduleRequest::STATUS_REJECTED, $request->fresh()->status);
        $this->assertNull($booking->effective_check_out_time);
        $this->assertEquals(2000.0, (float) $booking->total_amount);
    }

    public function test_unauthorized_guest_cannot_request_schedule(): void
    {
        $owner = User::factory()->create(['role' => 'tourist']);
        $intruder = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit();
        $booking = $this->makePaidBooking($owner, $unit);

        $this->actingAs($intruder)
            ->postJson(route('tourist.bookings.schedule.preview', $booking), [
                'request_type' => 'early_check_in',
                'requested_time' => '10:00',
            ])
            ->assertForbidden();
    }

    public function test_api_schedule_endpoints(): void
    {
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit();
        $booking = $this->makePaidBooking($guest, $unit);
        Sanctum::actingAs($guest);

        $this->postJson("/api/bookings/{$booking->id}/schedule/preview", [
            'request_type' => 'late_check_out',
            'requested_time' => '14:00',
        ])->assertOk()->assertJsonPath('available', true);

        $this->postJson("/api/bookings/{$booking->id}/schedule", [
            'request_type' => 'late_check_out',
            'requested_time' => '14:00',
            'payment_method' => 'card',
            'reference_number' => 'CARDREF4242',
            'proof_image' => \Illuminate\Http\UploadedFile::fake()->image('receipt.jpg'),
        ])->assertCreated()->assertJsonPath('ok', true);

        $this->getJson("/api/bookings/{$booking->id}/schedule-requests")
            ->assertOk()
            ->assertJsonPath('schedule_requests.0.request_type', 'late_check_out');

        $id = BookingScheduleRequest::query()->where('booking_id', $booking->id)->value('id');
        $this->postJson("/api/schedule-requests/{$id}/cancel")
            ->assertOk()
            ->assertJsonPath('schedule_request.status', BookingScheduleRequest::STATUS_CANCELLED);
    }
}
