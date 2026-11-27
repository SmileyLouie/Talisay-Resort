<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\BookingExtension;
use App\Models\Payment;
use App\Models\StaffPermission;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\BookingExtensionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingExtensionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\SeparatePortals::class);
        SystemSetting::set('extension_enabled', '1');
        SystemSetting::set('extension_requires_approval', '1');
        SystemSetting::set('max_extension_nights', '7');
        SystemSetting::set('min_extension_nights', '1');
        SystemSetting::set('extension_deadline_hours', '0');
        SystemSetting::set('extension_allow_same_day', '1');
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
            'reference_no' => 'TBR-EXT'.rand(1000, 9999),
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

    public function test_same_unit_extension_preview_and_approve_path(): void
    {
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit(['unit_number' => 'Room A', 'price_per_night' => 1200]);
        $booking = $this->makePaidBooking($guest, $unit);

        $this->actingAs($guest)
            ->postJson(route('tourist.bookings.extend.preview', $booking), [
                'new_check_out' => '2026-11-24',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('available', true)
            ->assertJsonPath('additional_nights', 2)
            ->assertJsonPath('amount_due', 2400)
            ->assertJsonPath('is_transfer', false);

        $this->actingAs($guest)
            ->post(route('tourist.bookings.extend', $booking), [
                'new_check_out' => '2026-11-24',
                'payment_method' => 'card',
                'reference_number' => 'CARDREF4242',
                'proof_image' => \Illuminate\Http\UploadedFile::fake()->image('receipt.jpg'),
            ])
            ->assertRedirect();

        $extension = BookingExtension::query()->where('booking_id', $booking->id)->first();
        $this->assertNotNull($extension);
        $this->assertSame(BookingExtension::STATUS_UNDER_REVIEW, $extension->status);
        $this->assertNotNull($extension->payment_id);
        $this->assertSame('2026-11-22', $booking->fresh()->check_out_date->format('Y-m-d'));

        $staff = $this->makeStaff();
        $this->actingAs($staff)
            ->post(route('bookings.extensions.approve', $extension))
            ->assertRedirect();

        $booking->refresh();
        $extension->refresh();
        $this->assertSame(BookingExtension::STATUS_CONFIRMED, $extension->status);
        $this->assertSame('2026-11-24', $booking->check_out_date->format('Y-m-d'));
        $this->assertEquals(4400.0, (float) $booking->total_amount);
    }

    public function test_conflict_returns_alternatives_and_transfer_can_be_confirmed(): void
    {
        $guest = User::factory()->create(['role' => 'tourist']);
        $unitA = $this->makeUnit(['unit_number' => 'Room A', 'price_per_night' => 1000]);
        $unitB = $this->makeUnit(['unit_number' => 'Room B', 'price_per_night' => 1500]);
        $booking = $this->makePaidBooking($guest, $unitA);

        $other = User::factory()->create(['role' => 'tourist']);
        $this->makePaidBooking($other, $unitA, '2026-11-22', '2026-11-25');

        $preview = $this->actingAs($guest)
            ->postJson(route('tourist.bookings.extend.preview', $booking), [
                'new_check_out' => '2026-11-24',
            ])
            ->assertOk()
            ->assertJsonPath('available', false)
            ->assertJsonPath('conflict', true)
            ->json();

        $this->assertNotEmpty($preview['alternatives']);
        $altIds = collect($preview['alternatives'])->pluck('id')->all();
        $this->assertContains($unitB->id, $altIds);

        $this->actingAs($guest)
            ->post(route('tourist.bookings.extend', $booking), [
                'new_check_out' => '2026-11-24',
                'requested_unit_id' => $unitB->id,
                'payment_method' => 'card',
                'reference_number' => 'CARDREF4242',
                'proof_image' => \Illuminate\Http\UploadedFile::fake()->image('receipt.jpg'),
                'confirm_transfer' => 1,
            ])
            ->assertRedirect();

        $extension = BookingExtension::query()->where('booking_id', $booking->id)->first();
        $this->assertTrue($extension->isTransfer());
        $this->assertSame($unitB->id, (int) $extension->requested_unit_id);

        $staff = $this->makeStaff();
        $this->actingAs($staff)->post(route('bookings.extensions.approve', $extension))->assertRedirect();

        $booking->refresh();
        $this->assertSame($unitA->id, (int) $booking->accommodation_unit_id);
        $this->assertSame('2026-11-24', $booking->check_out_date->format('Y-m-d'));
        $this->assertDatabaseHas('booking_allocations', [
            'booking_id' => $booking->id,
            'accommodation_unit_id' => $unitB->id,
            'allocation_type' => 'extension',
            'status' => 'active',
        ]);
    }

    public function test_reject_leaves_original_booking_intact(): void
    {
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit();
        $booking = $this->makePaidBooking($guest, $unit);

        app(BookingExtensionService::class)->submit(
            $booking,
            '2026-11-23',
            null,
            'cash',
            null,
            $guest
        );

        $extension = BookingExtension::query()->where('booking_id', $booking->id)->first();
        $staff = $this->makeStaff();
        $this->actingAs($staff)
            ->post(route('bookings.extensions.reject', $extension), [
                'rejection_reason' => 'Fully booked that weekend',
            ])
            ->assertRedirect();

        $extension->refresh();
        $booking->refresh();
        $this->assertSame(BookingExtension::STATUS_REJECTED, $extension->status);
        $this->assertSame('2026-11-22', $booking->check_out_date->format('Y-m-d'));
        $this->assertEquals(2000.0, (float) $booking->total_amount);
    }

    public function test_guest_can_cancel_open_extension(): void
    {
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit();
        $booking = $this->makePaidBooking($guest, $unit);
        $extension = app(BookingExtensionService::class)->submit(
            $booking,
            '2026-11-23',
            null,
            'cash',
            null,
            $guest
        );

        $this->actingAs($guest)
            ->post(route('tourist.extensions.cancel', $extension))
            ->assertRedirect();

        $this->assertSame(BookingExtension::STATUS_CANCELLED, $extension->fresh()->status);
    }

    public function test_unauthorized_guest_cannot_extend_another_booking(): void
    {
        $owner = User::factory()->create(['role' => 'tourist']);
        $intruder = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit();
        $booking = $this->makePaidBooking($owner, $unit);

        $this->actingAs($intruder)
            ->postJson(route('tourist.bookings.extend.preview', $booking), [
                'new_check_out' => '2026-11-23',
            ])
            ->assertForbidden();
    }

    public function test_excessive_nights_rejected_by_policy(): void
    {
        SystemSetting::set('max_extension_nights', '2');
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit();
        $booking = $this->makePaidBooking($guest, $unit);

        $this->actingAs($guest)
            ->postJson(route('tourist.bookings.extend.preview', $booking), [
                'new_check_out' => '2026-11-30',
            ])
            ->assertStatus(422);
    }

    public function test_double_submit_race_second_fails(): void
    {
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit();
        $booking = $this->makePaidBooking($guest, $unit);
        $service = app(BookingExtensionService::class);

        $first = $service->submit($booking, '2026-11-23', null, 'cash', null, $guest);
        $this->assertNotNull($first->id);

        $this->expectException(\App\Exceptions\InvalidBookingTransitionException::class);
        $service->submit($booking->fresh(), '2026-11-23', null, 'cash', null, $guest);
    }

    public function test_api_extension_endpoints(): void
    {
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit(['price_per_night' => 800]);
        $booking = $this->makePaidBooking($guest, $unit);

        Sanctum::actingAs($guest);

        $this->postJson("/api/bookings/{$booking->id}/extend/preview", [
            'new_check_out' => '2026-11-23',
        ])->assertOk()->assertJsonPath('available', true);

        $this->postJson("/api/bookings/{$booking->id}/extend", [
            'new_check_out' => '2026-11-23',
            'payment_method' => 'card',
            'reference_number' => 'CARDREF4242',
            'proof_image' => \Illuminate\Http\UploadedFile::fake()->image('receipt.jpg'),
        ])->assertCreated()->assertJsonPath('ok', true);

        $this->getJson("/api/bookings/{$booking->id}/extensions")
            ->assertOk()
            ->assertJsonPath('extensions.0.status', BookingExtension::STATUS_UNDER_REVIEW);

        $extensionId = BookingExtension::query()->where('booking_id', $booking->id)->value('id');
        $this->postJson("/api/extensions/{$extensionId}/cancel")
            ->assertOk()
            ->assertJsonPath('extension.status', BookingExtension::STATUS_CANCELLED);
    }
}
