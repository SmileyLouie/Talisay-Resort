<?php

namespace Tests\Feature;

use App\Exceptions\InvalidBookingTransitionException;
use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\PaymentMethod;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResortPoliciesGovernanceTest extends TestCase
{
    use RefreshDatabase;

    private function seedBase(): array
    {
        PaymentMethod::firstOrCreate(
            ['code' => 'gcash'],
            ['name' => 'GCash', 'icon' => 'bi-wallet2', 'is_active' => true, 'sort_order' => 1]
        );

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $guest = User::factory()->create(['role' => 'tourist', 'is_active' => true]);

        $unit = AccommodationUnit::create([
            'unit_number' => 'ROOM P1',
            'unit_type' => 'room',
            'variant' => 'deluxe',
            'max_adults' => 4,
            'max_children' => 2,
            'max_occupancy' => 6,
            'price_per_night' => 2000,
            'price_per_hour' => 300,
            'is_available' => true,
        ]);

        return [$admin, $guest, $unit];
    }

    public function test_utilities_resort_policies_tab_loads_saves_and_syncs_to_terms(): void
    {
        [$admin] = $this->seedBase();

        $this->actingAs($admin)
            ->get(route('utilities.index', ['tab' => 'resort_policies']))
            ->assertOk()
            ->assertSee('Stay, House &amp; Data Privacy Policies', false)
            ->assertSee('RA 10173 ID photo retention');

        $this->actingAs($admin)
            ->put(route('settings.save'), [
                'tab' => 'resort_policies',
                'settings' => [
                    'late_checkout_grace_minutes' => '45',
                    'late_checkout_hourly_fee' => '300',
                    'late_checkout_full_night_after' => '17:00',
                    'extra_person_fee' => '250',
                    'exclusive_security_deposit' => '3000',
                    'policy_pets_allowed' => '0',
                    'policy_outside_food_allowed' => '1',
                    'policy_corkage_note' => 'No corkage fee for snacks',
                    'policy_quiet_hours' => '10:00 PM – 6:00 AM',
                    'id_proof_retention_days' => '15',
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('utilities.index', ['tab' => 'resort_policies']));

        $this->get(route('public.terms'))
            ->assertOk()
            ->assertSee('45-minute grace period')
            ->assertSee('300.00/hour')
            ->assertSee('250.00 per head')
            ->assertSee('3,000.00')
            ->assertSee('automatically deleted 15 days after check-out');
    }

    public function test_booking_captures_policy_snapshot_and_enforces_reschedule_anti_abuse_and_non_refundable_rule(): void
    {
        [, $guest, $unit] = $this->seedBase();

        SystemSetting::set('max_reschedules_per_booking', '1');
        SystemSetting::set('rescheduled_booking_refundable', '0');
        SystemSetting::set('reschedule_enabled', '1');
        SystemSetting::set('reschedule_min_days_before', '3');
        SystemSetting::set('reschedule_applies_to', 'both');

        $checkIn = now('Asia/Manila')->addDays(10)->toDateString();
        $checkOut = now('Asia/Manila')->addDays(11)->toDateString();

        $booking = app(BookingService::class)->createRegular([
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'unit' => $unit,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'guests_count' => 2,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
        ]);

        // Policy snapshot automatically saved
        $this->assertIsArray($booking->policy_snapshot);
        $this->assertSame(1, (int) ($booking->policy_snapshot['max_reschedules_per_booking'] ?? -1));
        $this->assertFalse((bool) ($booking->policy_snapshot['rescheduled_booking_refundable'] ?? true));

        $booking->payment->update(['status' => 'success']);

        // 1st reschedule succeeds
        $newIn = now('Asia/Manila')->addDays(15)->toDateString();
        $newOut = now('Asia/Manila')->addDays(16)->toDateString();
        app(BookingService::class)->rescheduleStay($booking, $newIn, $newOut, 'Moving trip');

        $booking->refresh();
        $this->assertSame(1, (int) $booking->reschedule_count);

        // Cancelling a rescheduled booking now yields 0% refund even though it is 15 days away
        $preview = app(BookingService::class)->previewCancellation($booking);
        $this->assertSame(0, (int) $preview['percent']);
        $this->assertEquals(0.0, (float) $preview['refund']);
        $this->assertStringContainsString('non-refundable', $preview['message']);

        // 2nd reschedule is blocked by max_reschedules_per_booking = 1
        $this->expectException(InvalidBookingTransitionException::class);
        app(BookingService::class)->rescheduleStay(
            $booking,
            now('Asia/Manila')->addDays(20)->toDateString(),
            now('Asia/Manila')->addDays(21)->toDateString(),
            'Second reschedule attempt'
        );
    }

    public function test_ra10173_privacy_purge_command_deletes_expired_id_photos_and_masks_id_number(): void
    {
        Storage::fake('public');
        [, $guest, $unit] = $this->seedBase();

        SystemSetting::set('id_proof_retention_days', '30');

        Storage::disk('public')->put('discount-proofs/old-id.jpg', 'fake-image');
        Storage::disk('public')->put('discount-proofs/recent-id.jpg', 'fake-image');

        $oldBooking = Booking::create([
            'reference_no' => 'TBR-OLD0001',
            'booking_type' => 'regular',
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'accommodation_unit_id' => $unit->id,
            'booking_date' => now('Asia/Manila')->subDays(45)->toDateString(),
            'check_in_date' => now('Asia/Manila')->subDays(45)->toDateString(),
            'check_out_date' => now('Asia/Manila')->subDays(44)->toDateString(),
            'nights_count' => 1,
            'guests_count' => 2,
            'total_amount' => 1600,
            'status' => Booking::STATUS_CHECKED_OUT,
            'checked_out_at' => now('Asia/Manila')->subDays(44),
            'discount_id_number' => 'OSCA-2026-0091',
            'discount_proof_path' => 'discount-proofs/old-id.jpg',
            'discount_verification_status' => 'approved',
        ]);

        $recentBooking = Booking::create([
            'reference_no' => 'TBR-NEW0002',
            'booking_type' => 'regular',
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'accommodation_unit_id' => $unit->id,
            'booking_date' => now('Asia/Manila')->subDays(5)->toDateString(),
            'check_in_date' => now('Asia/Manila')->subDays(5)->toDateString(),
            'check_out_date' => now('Asia/Manila')->subDays(4)->toDateString(),
            'nights_count' => 1,
            'guests_count' => 2,
            'total_amount' => 1600,
            'status' => Booking::STATUS_CHECKED_OUT,
            'checked_out_at' => now('Asia/Manila')->subDays(4),
            'discount_id_number' => 'OSCA-2026-8877',
            'discount_proof_path' => 'discount-proofs/recent-id.jpg',
            'discount_verification_status' => 'approved',
        ]);

        Artisan::call('privacy:purge-expired-id-proofs');

        $oldBooking->refresh();
        $recentBooking->refresh();

        $this->assertNull($oldBooking->discount_proof_path);
        $this->assertSame('****0091', $oldBooking->discount_id_number);
        $this->assertFalse(Storage::disk('public')->exists('discount-proofs/old-id.jpg'));

        // Recent booking within 30 days is untouched
        $this->assertSame('discount-proofs/recent-id.jpg', $recentBooking->discount_proof_path);
        $this->assertSame('OSCA-2026-8877', $recentBooking->discount_id_number);
        $this->assertTrue(Storage::disk('public')->exists('discount-proofs/recent-id.jpg'));
    }
}
