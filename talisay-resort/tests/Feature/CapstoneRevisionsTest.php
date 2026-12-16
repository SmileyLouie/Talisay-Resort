<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\Discount;
use App\Models\NotificationModel;
use App\Models\ResortActivity;
use App\Models\TaxConfiguration;
use App\Models\User;
use App\Services\BookingService;
use App\Services\Pricing\PriceBreakdownService;
use App\Support\BookingRules;
use App\Support\ResortPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CapstoneRevisionsTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    private function touristUser(): User
    {
        return User::factory()->create(['role' => 'tourist', 'is_active' => true]);
    }

    public function test_discounts_file_maintenance_crud_and_vat_math(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->post('/file-maintenance/discounts', [
                'name' => 'Senior Citizen Discount',
                'code' => 'SENIOR20',
                'type' => 'percent',
                'value' => 20,
                'applies_to' => 'all',
                'min_amount' => 500,
                'requires_id' => 1,
                'is_active' => 1,
            ])
            ->assertRedirect('/file-maintenance/discounts');

        $discount = Discount::where('code', 'SENIOR20')->first();
        $this->assertNotNull($discount);

        TaxConfiguration::create([
            'tax_name' => 'VAT',
            'registration_type' => TaxConfiguration::TYPE_VAT,
            'vat_rate' => 12.00,
            'pricing_method' => TaxConfiguration::METHOD_INCLUSIVE,
            'is_active' => true,
            'effective_from' => now()->toDateString(),
        ]);

        // 2000 subtotal - 20% discount (400) = 1600 net -> VATable = 1428.57, 12% VAT = 171.43
        $pb = app(PriceBreakdownService::class)->calculate([
            ['category' => 'accommodation', 'description' => 'Room 1', 'quantity' => 1, 'unit_price' => 2000],
        ], $discount->toBreakdownParam(2000));

        $this->assertEquals(400.00, $pb->discount);
        $this->assertEquals(1600.00, $pb->grandTotal);
        $this->assertEquals(1428.57, $pb->taxable);
        $this->assertEquals(171.43, $pb->taxAmount);
        $this->assertEquals(1600.00, round($pb->taxable + $pb->taxAmount, 2));
    }

    public function test_vat_update_records_visible_change_summary_and_actor(): void
    {
        $admin = $this->adminUser();

        TaxConfiguration::create([
            'tax_name' => 'VAT',
            'registration_type' => TaxConfiguration::TYPE_VAT,
            'vat_rate' => 12.00,
            'pricing_method' => TaxConfiguration::METHOD_INCLUSIVE,
            'is_active' => true,
            'effective_from' => now()->toDateString(),
        ]);

        $response = $this->actingAs($admin)
            ->put(route('settings.tax.save'), [
                'return_to' => 'maintenance',
                'tax_name' => 'VAT',
                'registration_type' => 'vat',
                'vat_rate' => 12,
                'pricing_method' => 'exclusive',
                'effective_from' => now()->toDateString(),
                'notes' => 'Switched to exclusive for demo',
            ]);

        $response->assertRedirect('/file-maintenance/vat');
        $response->assertSessionHas('vat_update_summary');

        $latest = TaxConfiguration::query()->where('is_active', true)->latest('id')->first();
        $this->assertEquals($admin->id, $latest->created_by);
        $this->assertStringContainsString('VAT-inclusive → VAT-exclusive', (string) $latest->change_summary);
    }

    private function makeUnit(array $overrides = []): AccommodationUnit
    {
        static $n = 1;
        $num = $n++;

        return AccommodationUnit::create(array_merge([
            'unit_number' => 'Room '.$num,
            'unit_type' => 'room',
            'variant' => 'normal',
            'max_occupancy' => 4,
            'max_adults' => 2,
            'max_children' => 2,
            'price_per_night' => 1500,
            'price_per_hour' => 150,
            'is_available' => true,
            'status' => AccommodationUnit::STATUS_AVAILABLE,
        ], $overrides));
    }

    public function test_guest_cannot_cancel_once_check_in_date_arrives(): void
    {
        $guest = $this->touristUser();
        $unit = $this->makeUnit(['is_available' => true, 'price_per_night' => 1500]);

        $booking = app(BookingService::class)->createRegular([
            'unit' => $unit,
            'check_in' => now()->toDateString(),
            'check_out' => now()->addDay()->toDateString(),
            'guests_count' => 2,
            'user_id' => $guest->id,
            'payment_method' => 'gcash',
            'status' => Booking::STATUS_PAID,
        ]);

        $gate = ResortPolicy::canGuestCancelBooking($booking);
        $this->assertFalse($gate['allowed']);
        $this->assertStringContainsString('no longer cancel', strtolower((string) $gate['reason']));

        $this->actingAs($guest)
            ->post(route('tourist.bookings.cancel', $booking))
            ->assertSessionHas('error');

        $this->assertEquals(Booking::STATUS_PAID, $booking->fresh()->status);
    }

    public function test_booked_room_cannot_be_marked_unavailable_under_maintenance_or_deleted(): void
    {
        $admin = $this->adminUser();
        $guest = $this->touristUser();
        $unit = $this->makeUnit(['is_available' => true, 'price_per_night' => 1500]);

        app(BookingService::class)->createRegular([
            'unit' => $unit,
            'check_in' => now()->addDays(2)->toDateString(),
            'check_out' => now()->addDays(4)->toDateString(),
            'guests_count' => 2,
            'user_id' => $guest->id,
            'payment_method' => 'gcash',
            'status' => Booking::STATUS_PAID,
        ]);

        $this->actingAs($admin)
            ->post(route('accommodations.toggle-availability', $unit), [
                'status' => AccommodationUnit::STATUS_UNDER_MAINTENANCE,
                'status_reason' => 'AC repair',
            ])
            ->assertSessionHas('error');

        $this->assertTrue($unit->fresh()->is_available);

        $this->actingAs($admin)
            ->delete(route('accommodations.destroy', $unit), [
                'deleted_reason' => 'Renovation',
            ])
            ->assertSessionHas('error');

        $this->assertNull($unit->fresh()->deleted_at);

        // Unbooked unit CAN be placed under maintenance with a reason shown on /rooms
        $freeUnit = $this->makeUnit([
            'unit_number' => 'Room 99',
            'unit_type' => 'room',
            'is_available' => true,
        ]);

        $this->actingAs($admin)
            ->post(route('accommodations.toggle-availability', $freeUnit), [
                'status' => AccommodationUnit::STATUS_UNDER_MAINTENANCE,
                'status_reason' => 'Air-conditioning repair',
            ])
            ->assertSessionHas('success');

        $freeUnit->refresh();
        $this->assertFalse($freeUnit->is_available);
        $this->assertEquals('under_maintenance', $freeUnit->status);
        $this->assertEquals('Air-conditioning repair', $freeUnit->status_reason);

        $this->get('/rooms')
            ->assertOk()
            ->assertSee('Under Maintenance')
            ->assertSee('Air-conditioning repair');
    }

    public function test_admin_extend_time_upgrade_room_and_status_notifications(): void
    {
        $admin = $this->adminUser();
        $guest = $this->touristUser();
        $std = $this->makeUnit([
            'unit_number' => 'Room 1',
            'variant' => 'normal',
            'price_per_night' => 1500,
            'price_per_hour' => 150,
            'is_available' => true,
        ]);
        $deluxe = $this->makeUnit([
            'unit_number' => 'Room 2',
            'variant' => 'premium',
            'price_per_night' => 2500,
            'price_per_hour' => 250,
            'is_available' => true,
        ]);

        $booking = app(BookingService::class)->createRegular([
            'unit' => $std,
            'check_in' => now()->toDateString(),
            'check_out' => now()->addDay()->toDateString(),
            'guests_count' => 2,
            'user_id' => $guest->id,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
            'status' => Booking::STATUS_PENDING,
        ]);

        // Payment coverage & timing status
        $this->assertStringContainsString('Downpayment', $booking->paymentCoverageStatus()['label']);
        $this->assertStringContainsString('Pay Later', $booking->paymentTimingStatus()['label']);

        // Approve status -> Booking Approved notification
        $this->actingAs($admin)
            ->patch(route('bookings.update-status', $booking), ['status' => Booking::STATUS_PAID])
            ->assertSessionHas('success');

        $this->assertTrue(
            NotificationModel::where('user_id', $guest->id)->where('title', 'Booking Approved')->exists()
        );

        // Admin extends extra date + 2 extra hours + upgrades Standard -> Deluxe
        $this->actingAs($admin)
            ->put(route('bookings.update', $booking), [
                'accommodation_unit_id' => $deluxe->id,
                'check_in' => now()->toDateString(),
                'check_out' => now()->addDays(2)->toDateString(),
                'extra_hours' => 2,
                'effective_check_out_time' => '14:00',
                'guests_count' => 2,
            ])
            ->assertSessionHas('success');

        $booking->refresh();
        $this->assertEquals($deluxe->id, $booking->accommodation_unit_id);
        $this->assertEquals(2, $booking->extra_hours);
        $this->assertEquals('14:00', $booking->effective_check_out_time);
        $this->assertTrue(
            NotificationModel::where('user_id', $guest->id)->where('title', 'Room Upgraded')->exists()
        );

        // Check-in & Check-out notifications (authorizing receivable override for the unpaid upgrade balance)
        $this->actingAs($admin)
            ->patch(route('bookings.update-status', $booking), ['status' => Booking::STATUS_CHECKED_IN])
            ->assertSessionHas('success');
        $this->actingAs($admin)
            ->patch(route('bookings.update-status', $booking), [
                'status' => Booking::STATUS_CHECKED_OUT,
                'allow_unpaid_checkout' => true,
                'override_reason' => 'Approved front-desk receivable settlement',
            ])
            ->assertSessionHas('success');

        $this->assertTrue(
            NotificationModel::where('user_id', $guest->id)->where('title', 'like', 'Checked In%')->exists()
        );
        $this->assertTrue(
            NotificationModel::where('user_id', $guest->id)->where('title', 'like', 'Checked Out%')->exists()
        );
    }

    public function test_downpayment_utilities_child_age_and_activities_crud(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->put(route('settings.save'), [
                'tab' => 'property',
                'settings' => [
                    'check_in_time' => '14:00',
                    'check_out_time' => '12:00',
                    'child_free_max_age' => 6,
                ],
            ])
            ->assertRedirect(route('utilities.index', ['tab' => 'property']));

        $this->assertEquals(6, BookingRules::childFreeMaxAge());
        $this->assertStringContainsString('6 years old and below', BookingRules::childFreePolicyText());

        // Admin edits Payment & Downpayment Policy in Settings -> reflected on /terms, /booking, /payments
        $this->actingAs($admin)
            ->put(route('settings.save'), [
                'tab' => 'downpayment',
                'settings' => [
                    'down_payment_required' => '1',
                    'down_payment_percent' => '50',
                    'down_payment_policy_title' => 'Talisay Downpayment Policy',
                    'down_payment_policy_notice' => 'Pay {percent}% online to hold your room.',
                    'down_payment_balance_rule' => 'Pay the other half in cash at check-in.',
                    'down_payment_policy_rules' => "Minimum {percent}% downpayment is required.\nBalance must be paid upon arrival.",
                ],
            ])
            ->assertRedirect(route('utilities.index', ['tab' => 'downpayment']));

        $this->get('/terms')
            ->assertOk()
            ->assertSee('Talisay Downpayment Policy')
            ->assertSee('Pay 50% online to hold your room.')
            ->assertSee('Minimum 50% downpayment is required.')
            ->assertSee('Balance must be paid upon arrival.');

        $this->actingAs($admin)
            ->get('/payments')
            ->assertOk()
            ->assertSee('Talisay Downpayment Policy')
            ->assertSee('Edit in Utilities');

        $this->actingAs($admin)
            ->post(route('activities.store'), [
                'title' => 'Sunset Kayaking',
                'description' => 'Guided sunset kayak tour along Talisay shoreline.',
                'price' => 350,
                'schedule' => 'Daily 4:00 PM',
                'duration' => '1 hour',
                'is_active' => 1,
            ])
            ->assertRedirect(route('activities.manage'));

        $activity = ResortActivity::where('title', 'Sunset Kayaking')->first();
        $this->assertNotNull($activity);

        $this->actingAs($admin)
            ->put(route('activities.update', $activity), [
                'title' => 'Sunset Kayaking Deluxe',
                'description' => 'Updated guided sunset kayak tour with snacks.',
                'price' => 450,
                'is_active' => 1,
            ])
            ->assertRedirect(route('activities.manage'));

        $this->assertEquals(450.0, (float) $activity->fresh()->price);

        $this->actingAs($admin)
            ->delete(route('activities.destroy', $activity))
            ->assertRedirect(route('activities.manage'));

        $this->assertNull(ResortActivity::find($activity->id));
    }

    public function test_merged_vat_discounts_page_and_full_system_calculations(): void
    {
        $admin = $this->adminUser();
        $tourist = $this->touristUser();

        TaxConfiguration::create([
            'tax_name' => 'VAT',
            'registration_type' => TaxConfiguration::TYPE_VAT,
            'vat_rate' => 12.00,
            'pricing_method' => TaxConfiguration::METHOD_INCLUSIVE,
            'is_active' => true,
            'effective_from' => now()->toDateString(),
        ]);

        $fixedDisc = Discount::create([
            'name' => 'Promo 500 Off',
            'code' => 'PROMO500',
            'type' => 'fixed',
            'value' => 500,
            'applies_to' => 'all',
            'min_amount' => 2000,
            'is_active' => true,
        ]);

        $pctDisc = Discount::create([
            'name' => 'Senior 20%',
            'code' => 'SC20',
            'type' => 'percent',
            'value' => 20,
            'applies_to' => 'all',
            'min_amount' => 0,
            'is_active' => true,
        ]);

        // 1. Both /file-maintenance/vat and /file-maintenance/discounts render the VAT / Tax & Discounts maintenance sections
        $this->actingAs($admin)
            ->get('/file-maintenance/vat')
            ->assertOk()
            ->assertSee('VAT / Tax', false)
            ->assertSee('Promo 500 Off')
            ->assertSee('Senior 20%');

        $this->actingAs($admin)
            ->get('/file-maintenance/discounts')
            ->assertOk()
            ->assertSee('Discounts', false)
            ->assertSee('Promo 500 Off');

        // 2. Multi-unit group booking with fixed ₱500 discount allocates ₱500 once (never double-counted)
        $u1 = $this->makeUnit(['unit_number' => 'Room A', 'price_per_night' => 1500]);
        $u2 = $this->makeUnit(['unit_number' => 'Room B', 'price_per_night' => 1500]);
        $checkIn = now()->addDays(10)->toDateString();
        $checkOut = now()->addDays(11)->toDateString();

        $group = app(BookingService::class)->createGroup([$u1, $u2], [
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'guests_count' => 2,
            'adults' => 2,
            'children' => 0,
            'user_id' => $tourist->id,
            'payment_method' => 'cash',
            'discount_id' => $fixedDisc->id,
            'status' => Booking::STATUS_PAID,
            'booking_source' => 'manual',
        ]);

        $this->assertCount(2, $group);
        $totalDiscount = round($group[0]->discount_amount + $group[1]->discount_amount, 2);
        $totalGrand = round($group[0]->total_amount + $group[1]->total_amount, 2);
        $totalTaxable = round($group[0]->taxable_amount + $group[1]->taxable_amount, 2);
        $totalVat = round($group[0]->tax_amount + $group[1]->tax_amount, 2);

        $this->assertEquals(500.00, $totalDiscount);
        $this->assertEquals(2500.00, $totalGrand);
        $this->assertEquals(2500.00, round($totalTaxable + $totalVat, 2));

        // 3. Exclusive booking with 20% discount + 12% VAT-inclusive
        $exIn = now()->addDays(20)->toDateString();
        $exOut = now()->addDays(21)->toDateString();
        $exBooking = app(BookingService::class)->createSpecialResort([
            'check_in' => $exIn,
            'check_out' => $exOut,
            'guests_count' => 10,
            'user_id' => $tourist->id,
            'payment_method' => 'cash',
            'discount_id' => $pctDisc->id,
        ]);

        $exSub = (float) $exBooking->subtotal_amount;
        $this->assertEquals($pctDisc->id, $exBooking->discount_id);
        $this->assertEquals(round($exSub * 0.20, 2), (float) $exBooking->discount_amount);
        $this->assertEquals(round($exSub * 0.80, 2), (float) $exBooking->total_amount);
        $this->assertEquals((float) $exBooking->total_amount, round((float) $exBooking->taxable_amount + (float) $exBooking->tax_amount, 2));
    }

    public function test_utilities_menu_holds_property_tabs_and_settings_keeps_the_rest(): void
    {
        $admin = $this->adminUser();

        foreach (['resort', 'property', 'downpayment', 'hours', 'arrivals', 'holds'] as $tab) {
            // Old Settings links now open the same tab under Utilities.
            $this->actingAs($admin)
                ->get(route('settings.index', ['tab' => $tab]))
                ->assertRedirect(route('utilities.index', ['tab' => $tab]));

            $this->actingAs($admin)
                ->get(route('utilities.index', ['tab' => $tab]))
                ->assertOk()
                ->assertSee('utSidebarMenu', false)
                ->assertSee('href="'.route('utilities.index', ['tab' => $tab]).'" class="sidebar-sublink active', false);
        }

        // Settings no longer lists the moved tabs.
        $html = $this->actingAs($admin)->get(route('settings.index'))->assertOk()->getContent();
        $this->assertStringContainsString('name="settings[ui_locale]"', $html);
        foreach (['resort', 'property', 'downpayment', 'hours', 'arrivals', 'holds'] as $tab) {
            $this->assertStringNotContainsString('href="'.route('settings.index', ['tab' => $tab]).'"', $html);
        }
        $this->actingAs($admin)->get(route('settings.index', ['tab' => 'policies']))->assertOk();

        // Saving a Utilities tab returns to Utilities.
        $this->actingAs($admin)
            ->put(route('settings.save'), ['tab' => 'hours', 'settings' => ['opening_time' => '06:00', 'closing_time' => '22:00']])
            ->assertRedirect(route('utilities.index', ['tab' => 'hours']));
    }

    public function test_utilities_downpayment_changes_propagate_live_across_system(): void
    {
        $admin = $this->adminUser();

        // 1. Update downpayment percentage to 30% in Utilities
        $this->actingAs($admin)
            ->put(route('settings.save'), [
                'tab' => 'downpayment',
                'settings' => [
                    'down_payment_required' => '1',
                    'down_payment_percent' => '30',
                    'down_payment_policy_title' => 'Talisay 30% Policy',
                    'down_payment_policy_notice' => 'Pay {percent}% now to confirm.',
                ],
            ])
            ->assertRedirect(route('utilities.index', ['tab' => 'downpayment']));

        // Live availability API reflects 30% immediately
        $this->getJson(route('public.booking.availability'))
            ->assertOk()
            ->assertJsonPath('policy.down_payment_enabled', true)
            ->assertJsonPath('policy.down_payment_percent', 30)
            ->assertJsonPath('policy.down_payment_title', 'Talisay 30% Policy')
            ->assertJsonPath('policy.down_payment_notice', 'Pay 30% now to confirm.');

        // PriceBreakdownService calculates 30% downpayment (₱600 due, ₱1,400 balance on ₱2,000)
        $pb = app(PriceBreakdownService::class)->calculate([
            ['category' => 'accommodation', 'description' => 'Room 1', 'quantity' => 1, 'unit_price' => 2000],
        ], null, ['payment_method' => 'gcash', 'payment_plan' => 'down']);
        $this->assertEquals(30, $pb->payment['down_payment_percent']);
        $this->assertEquals(600.00, $pb->payment['amount_due']);
        $this->assertEquals(1400.00, $pb->payment['remaining_balance']);

        // Terms page reflects 30% immediately
        $this->get('/terms')->assertOk()->assertSee('Pay 30% now to confirm.');

        // 2. Disable downpayment in Utilities -> live API immediately disables it
        $this->actingAs($admin)
            ->put(route('settings.save'), [
                'tab' => 'downpayment',
                'settings' => [
                    'down_payment_required' => '0',
                    'down_payment_percent' => '30',
                ],
            ])
            ->assertRedirect(route('utilities.index', ['tab' => 'downpayment']));

        $this->getJson(route('public.booking.availability'))
            ->assertOk()
            ->assertJsonPath('policy.down_payment_enabled', false)
            ->assertJsonPath('policy.down_payment_percent', 0);
    }

    public function test_unit_scheduled_unavailability_reschedule_and_calendar_endpoint(): void
    {
        $admin = $this->adminUser();
        $tourist = $this->touristUser();
        $unit = $this->makeUnit(['unit_number' => 'Room Cal 1']);

        $bookedIn = now()->addDays(5)->toDateString();
        $bookedOut = now()->addDays(7)->toDateString();
        $booking = app(BookingService::class)->createRegular([
            'unit' => $unit,
            'check_in' => $bookedIn,
            'check_out' => $bookedOut,
            'guests_count' => 2,
            'adults' => 2,
            'children' => 0,
            'user_id' => $tourist->id,
            'payment_method' => 'cash',
            'status' => Booking::STATUS_PAID,
            'booking_source' => 'online',
        ]);

        // 1. Scheduling unavailability on overlapping dates is blocked
        $this->actingAs($admin)
            ->post(route('accommodations.toggle-availability', $unit), [
                'status' => 'under_maintenance',
                'unavailable_mode' => 'scheduled',
                'unavailable_from' => $bookedIn,
                'unavailable_until' => $bookedIn,
                'status_reason' => 'AC servicing',
            ])
            ->assertSessionHas('error');

        // 2. Scheduling unavailability on open dates succeeds even though another booking exists
        $blockFrom = now()->addDays(12)->toDateString();
        $blockUntil = now()->addDays(13)->toDateString();
        $this->actingAs($admin)
            ->post(route('accommodations.toggle-availability', $unit), [
                'status' => 'unavailable',
                'unavailable_mode' => 'scheduled',
                'unavailable_from' => $blockFrom,
                'unavailable_until' => $blockUntil,
                'status_reason' => 'Deep cleaning & repainting',
            ])
            ->assertSessionHas('success');

        $unit->refresh();
        $this->assertTrue($unit->is_available);
        $this->assertEquals($blockFrom, $unit->unavailable_from->toDateString());
        $this->assertEquals($blockUntil, $unit->unavailable_until->toDateString());

        // 3. Calendar schedule JSON returns both the booking details (guest + kind) and unavailable block
        $this->actingAs($admin)
            ->getJson(route('accommodations.schedule', $unit))
            ->assertOk()
            ->assertJsonPath('bookings.0.reference_no', $booking->reference_no)
            ->assertJsonPath('bookings.0.guest_name', $tourist->name)
            ->assertJsonPath('bookings.0.kind', 'Nightly')
            ->assertJsonPath('unavailable_block.from', $blockFrom)
            ->assertJsonPath('unavailable_block.until', $blockUntil);

        // 4. Booking on scheduled unavailable dates is rejected, while other dates remain open
        $this->expectException(\App\Exceptions\BookingConflictException::class);
        app(BookingService::class)->createRegular([
            'unit' => $unit,
            'check_in' => $blockFrom,
            'check_out' => now()->addDays(14)->toDateString(),
            'guests_count' => 2,
            'adults' => 2,
            'children' => 0,
            'user_id' => $tourist->id,
            'payment_method' => 'cash',
            'status' => Booking::STATUS_PAID,
            'booking_source' => 'online',
        ]);
    }
}
