<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\NotificationModel;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestAutomaticNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeUnit(string $name = 'ROOM 3'): AccommodationUnit
    {
        return AccommodationUnit::create([
            'unit_number' => $name,
            'unit_type' => 'room',
            'variant' => 'normal',
            'max_adults' => 4,
            'max_children' => 2,
            'max_guests' => 6,
            'price_per_night' => 2000,
            'price_per_hour' => 300,
            'is_available' => true,
        ]);
    }

    public function test_guest_pulse_automatically_sends_tomorrow_and_balance_reminders_without_duplicates(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00', config('app.timezone')));

        $guest = User::factory()->create(['role' => 'tourist', 'is_active' => true]);
        $unit = $this->makeUnit('ROOM 5');

        $booking = Booking::create([
            'user_id' => $guest->id,
            'accommodation_unit_id' => $unit->id,
            'reference_no' => 'TBR-TOMORROW1',
            'booking_type' => 'nightly',
            'booking_date' => '2026-12-10',
            'check_in_date' => '2026-12-10',
            'check_out_date' => '2026-12-11',
            'nights_count' => 1,
            'guests_count' => 2,
            'total_amount' => 2000,
            'status' => Booking::STATUS_PAID,
        ]);

        Payment::create([
            'booking_id' => $booking->id,
            'user_id' => $guest->id,
            'amount' => 1000,
            'gateway' => 'gcash',
            'status' => 'success',
            'transaction_id' => 'GCASH-12345',
            'metadata' => [
                'payment_plan' => 'down',
                'amount_collected' => 1000,
                'balance' => 1000,
            ],
        ]);

        $res = $this->actingAs($guest)
            ->getJson(route('notifications.pulse'))
            ->assertOk();

        $titles = collect($res->json('items'))->pluck('title')->all();
        $this->assertContains('Your reservation is tomorrow', $titles);
        $this->assertContains('Remaining balance due at check-in', $titles);
        $this->assertSame(2, NotificationModel::where('user_id', $guest->id)->count());

        // Second poll must not duplicate notifications
        $this->actingAs($guest)->getJson(route('notifications.pulse'))->assertOk();
        $this->assertSame(2, NotificationModel::where('user_id', $guest->id)->count());
    }

    public function test_guest_pulse_automatically_sends_today_now_payment_checkout_and_review_notifications(): void
    {
        $tz = config('app.timezone');
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00', $tz));

        $guest = User::factory()->create(['role' => 'tourist', 'is_active' => true]);
        $unit = $this->makeUnit('ROOM 3');

        // 1. Booking today before check-in (2:00 PM)
        Booking::create([
            'user_id' => $guest->id,
            'accommodation_unit_id' => $unit->id,
            'reference_no' => 'TBR-TODAY001',
            'booking_type' => 'nightly',
            'booking_date' => '2026-12-09',
            'check_in_date' => '2026-12-09',
            'check_out_date' => '2026-12-10',
            'nights_count' => 1,
            'guests_count' => 2,
            'total_amount' => 2000,
            'status' => Booking::STATUS_PAID,
        ]);

        // 2. Pending online booking whose hold expires in 1 hour
        $pendingBooking = Booking::create([
            'user_id' => $guest->id,
            'accommodation_unit_id' => $unit->id,
            'reference_no' => 'TBR-HOLD0001',
            'booking_type' => 'nightly',
            'booking_date' => '2026-12-10',
            'check_in_date' => '2026-12-10',
            'check_out_date' => '2026-12-11',
            'nights_count' => 1,
            'guests_count' => 2,
            'total_amount' => 2000,
            'status' => Booking::STATUS_PENDING,
            'hold_expires_at' => now()->addHour(),
        ]);
        Payment::create([
            'booking_id' => $pendingBooking->id,
            'user_id' => $guest->id,
            'amount' => 1000,
            'gateway' => 'gcash',
            'status' => 'pending',
            'transaction_id' => 'TXN-HOLD1',
        ]);

        // 3. Checked-in booking checking out in 2 hours (12:00 PM)
        Booking::create([
            'user_id' => $guest->id,
            'accommodation_unit_id' => $unit->id,
            'reference_no' => 'TBR-OUT00001',
            'booking_type' => 'nightly',
            'booking_date' => '2026-12-08',
            'check_in_date' => '2026-12-08',
            'check_out_date' => '2026-12-09',
            'nights_count' => 1,
            'guests_count' => 2,
            'total_amount' => 2000,
            'status' => Booking::STATUS_CHECKED_IN,
        ]);

        // 4. Completed stay eligible for review invite
        Booking::create([
            'user_id' => $guest->id,
            'accommodation_unit_id' => $unit->id,
            'reference_no' => 'TBR-DONE0001',
            'booking_type' => 'nightly',
            'booking_date' => '2026-12-06',
            'check_in_date' => '2026-12-06',
            'check_out_date' => '2026-12-07',
            'nights_count' => 1,
            'guests_count' => 2,
            'total_amount' => 2000,
            'status' => Booking::STATUS_COMPLETED,
        ]);

        $res = $this->actingAs($guest)
            ->getJson(route('notifications.pulse'))
            ->assertOk();

        $titles = collect($res->json('items'))->pluck('title')->all();
        $this->assertContains('Your reservation is today', $titles);
        $this->assertContains('Complete your payment to keep your reservation', $titles);
        $this->assertContains('Check-out reminder', $titles);
        $this->assertContains('How was your stay at Talisay Beach Resort?', $titles);

        // Advance time to 2:15 PM (past check-in time) -> "Your reservation is starting now" triggers
        Carbon::setTestNow(Carbon::parse('2026-12-09 14:15:00', $tz));

        $res2 = $this->actingAs($guest)
            ->getJson(route('notifications.pulse'))
            ->assertOk();

        $titles2 = collect($res2->json('items'))->pluck('title')->all();
        $this->assertContains('Your reservation is starting now', $titles2);
    }
}
