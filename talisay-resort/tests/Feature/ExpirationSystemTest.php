<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\BookingExtension;
use App\Models\ExpirationEvent;
use App\Models\Payment;
use App\Models\ReservationHold;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\BookingExtensionService;
use App\Services\ExpirationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpirationSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\SeparatePortals::class);
        SystemSetting::set('auto_expiration_enabled', '1');
        SystemSetting::set('booking_payment_deadline_minutes', '30');
        SystemSetting::set('extension_payment_deadline_minutes', '30');
        SystemSetting::set('extension_approval_deadline_minutes', '60');
        SystemSetting::set('temporary_hold_minutes', '30');
        SystemSetting::set('expiration_grace_minutes', '0');
        SystemSetting::set('expiration_reminder_minutes', '15');
        SystemSetting::set('expiration_final_reminder_minutes', '5');
        SystemSetting::set('extension_requires_approval', '1');
        SystemSetting::set('hold_minutes', '30');
        Carbon::setTestNow('2026-11-20 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function unit(): AccommodationUnit
    {
        return AccommodationUnit::create([
            'unit_number' => 'Room '.uniqid(),
            'unit_type' => 'room',
            'variant' => 'normal',
            'max_occupancy' => 4,
            'price_per_night' => 1000,
            'is_available' => true,
        ]);
    }

    private function pendingOnline(User $guest, AccommodationUnit $unit): Booking
    {
        $booking = Booking::create([
            'reference_no' => 'TBR-EXP'.rand(1000, 9999),
            'booking_type' => 'regular',
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'accommodation_unit_id' => $unit->id,
            'booking_date' => '2026-11-25',
            'check_in_date' => '2026-11-25',
            'check_out_date' => '2026-11-26',
            'nights_count' => 1,
            'guests_count' => 2,
            'status' => Booking::STATUS_PENDING,
            'total_amount' => 1000,
            'hold_expires_at' => now()->addMinutes(30),
        ]);
        Payment::create([
            'booking_id' => $booking->id,
            'amount' => 1000,
            'gateway' => 'gcash',
            'payment_channel' => 'gcash',
            'status' => 'pending',
            'is_cash_on_arrival' => false,
            'transaction_id' => 'TXN-'.$booking->id,
        ]);
        ReservationHold::create([
            'booking_id' => $booking->id,
            'accommodation_unit_id' => $unit->id,
            'hold_type' => ReservationHold::TYPE_BOOKING_PAYMENT,
            'hold_start' => now(),
            'hold_expiration' => now()->addMinutes(30),
            'status' => ReservationHold::STATUS_ACTIVE,
        ]);

        return $booking->fresh(['payment']);
    }

    private function paidBooking(User $guest, AccommodationUnit $unit): Booking
    {
        $booking = Booking::create([
            'reference_no' => 'TBR-PAD'.rand(1000, 9999),
            'booking_type' => 'regular',
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'accommodation_unit_id' => $unit->id,
            'booking_date' => '2026-11-22',
            'check_in_date' => '2026-11-22',
            'check_out_date' => '2026-11-24',
            'nights_count' => 2,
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
            'metadata' => ['paid_amount' => 2000, 'amount_collected' => 2000],
        ]);

        return $booking->fresh(['payment', 'accommodationUnit']);
    }

    public function test_pending_extension_expires_without_payment_and_releases_hold(): void
    {
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->unit();
        $booking = $this->paidBooking($guest, $unit);
        $extension = app(BookingExtensionService::class)->submit(
            $booking,
            '2026-11-26',
            null,
            'gcash',
            null,
            $guest
        );
        $this->assertSame(BookingExtension::STATUS_AWAITING_PAYMENT, $extension->status);
        $this->assertNotNull($extension->hold_expires_at);
        $this->assertDatabaseHas('reservation_holds', [
            'extension_id' => $extension->id,
            'status' => ReservationHold::STATUS_ACTIVE,
        ]);

        Carbon::setTestNow(now()->addMinutes(35));
        $result = app(ExpirationService::class)->processDue();
        $this->assertGreaterThanOrEqual(1, $result['extensions']);

        $extension->refresh();
        $booking->refresh();
        $this->assertSame(BookingExtension::STATUS_EXPIRED, $extension->status);
        $this->assertSame('2026-11-24', $booking->check_out_date->format('Y-m-d'));
        $this->assertEquals(2000.0, (float) $booking->total_amount);
        $this->assertDatabaseHas('reservation_holds', [
            'extension_id' => $extension->id,
            'status' => ReservationHold::STATUS_EXPIRED,
        ]);
        $this->assertDatabaseHas('expiration_events', ['extension_id' => $extension->id]);
    }

    public function test_cash_on_arrival_booking_does_not_expire_for_online_deadline(): void
    {
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->unit();
        $booking = Booking::create([
            'reference_no' => 'TBR-CASH1',
            'booking_type' => 'regular',
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'accommodation_unit_id' => $unit->id,
            'booking_date' => '2026-11-25',
            'check_in_date' => '2026-11-25',
            'check_out_date' => '2026-11-26',
            'nights_count' => 1,
            'guests_count' => 2,
            'status' => Booking::STATUS_PENDING,
            'total_amount' => 1000,
            'hold_expires_at' => now()->subMinutes(5),
        ]);
        Payment::create([
            'booking_id' => $booking->id,
            'amount' => 1000,
            'gateway' => 'cash',
            'payment_channel' => 'cash',
            'status' => 'pending',
            'is_cash_on_arrival' => true,
            'transaction_id' => 'CASH-WAIT',
        ]);

        Carbon::setTestNow(now()->addHour());
        app(ExpirationService::class)->processDue();
        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
    }

    public function test_paid_extension_awaiting_approval_is_not_expired(): void
    {
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->unit();
        $booking = $this->paidBooking($guest, $unit);
        $extension = BookingExtension::create([
            'booking_id' => $booking->id,
            'user_id' => $guest->id,
            'original_unit_id' => $unit->id,
            'requested_unit_id' => $unit->id,
            'original_check_out' => '2026-11-24',
            'requested_check_out' => '2026-11-26',
            'extension_start' => '2026-11-24',
            'extension_end' => '2026-11-26',
            'additional_nights' => 2,
            'amount_due' => 2000,
            'status' => BookingExtension::STATUS_UNDER_REVIEW,
            'hold_expires_at' => now()->subMinutes(5),
        ]);
        $payment = Payment::create([
            'booking_id' => $booking->id,
            'amount' => 2000,
            'gateway' => 'gcash',
            'payment_channel' => 'gcash',
            'status' => 'success',
            'is_cash_on_arrival' => false,
            'transaction_id' => 'TXN-EXT-PAID',
            'metadata' => ['is_extension_charge' => true, 'extension_id' => $extension->id],
        ]);
        $extension->update(['payment_id' => $payment->id]);

        Carbon::setTestNow(now()->addHour());
        app(ExpirationService::class)->processDue();
        $this->assertSame(BookingExtension::STATUS_UNDER_REVIEW, $extension->fresh()->status);
    }

    public function test_scheduler_is_idempotent_for_expired_extension(): void
    {
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->unit();
        $booking = $this->paidBooking($guest, $unit);
        $extension = app(BookingExtensionService::class)->submit($booking, '2026-11-26', null, 'gcash', null, $guest);

        Carbon::setTestNow(now()->addMinutes(40));
        app(ExpirationService::class)->processDue();
        $first = ExpirationEvent::query()->where('extension_id', $extension->id)->count();
        app(ExpirationService::class)->processDue();
        $second = ExpirationEvent::query()->where('extension_id', $extension->id)->count();

        $this->assertSame(1, $first);
        $this->assertSame(1, $second);
        $this->assertSame(BookingExtension::STATUS_EXPIRED, $extension->fresh()->status);
    }

    public function test_pending_online_booking_expires_and_frees_unit(): void
    {
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->unit();
        $booking = $this->pendingOnline($guest, $unit);

        Carbon::setTestNow(now()->addMinutes(35));
        $result = app(ExpirationService::class)->processDue();
        $this->assertGreaterThanOrEqual(1, $result['bookings']);
        $this->assertSame(Booking::STATUS_EXPIRED, $booking->fresh()->status);
        $this->assertFalse(Booking::hasConflict($unit->id, '2026-11-25', '2026-11-26'));
    }

    public function test_new_extension_allowed_after_previous_expired(): void
    {
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = $this->unit();
        $booking = $this->paidBooking($guest, $unit);
        $first = app(BookingExtensionService::class)->submit($booking, '2026-11-26', null, 'gcash', null, $guest);
        Carbon::setTestNow(now()->addMinutes(40));
        app(ExpirationService::class)->processDue();
        $this->assertSame(BookingExtension::STATUS_EXPIRED, $first->fresh()->status);

        $second = app(BookingExtensionService::class)->submit($booking->fresh(), '2026-11-25', null, 'cash', null, $guest);
        $this->assertNotSame($first->id, $second->id);
        $this->assertTrue($second->isOpen());
    }
}
