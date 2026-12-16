<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\BookingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnifiedMultiUnitBookingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $guest;
    private AccommodationUnit $room1;
    private AccommodationUnit $room2;
    private AccommodationUnit $cottage1;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00', 'Asia/Manila'));

        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'account_status' => 'active']);
        $this->guest = User::factory()->create(['role' => 'tourist', 'is_active' => true, 'account_status' => 'active', 'name' => 'Elena Group']);

        $this->room1 = AccommodationUnit::create([
            'unit_number' => 'Room 101', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 2, 'price_per_night' => 1500, 'is_available' => true,
        ]);
        $this->room2 = AccommodationUnit::create([
            'unit_number' => 'Room 102', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 2, 'price_per_night' => 1500, 'is_available' => true,
        ]);
        $this->cottage1 = AccommodationUnit::create([
            'unit_number' => 'Cottage 101', 'unit_type' => 'cottage', 'variant' => 'deluxe',
            'max_occupancy' => 6, 'price_per_night' => 3500, 'is_available' => true,
        ]);

        PaymentMethod::updateOrCreate(['code' => 'gcash'], [
            'name' => 'GCash', 'kind' => 'ewallet', 'account_name' => 'Talisay Resort',
            'account_number' => '09170000000', 'is_active' => true, 'sort_order' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_multi_room_and_cottage_booking_shares_one_reference_and_unified_lifecycle(): void
    {
        $group = app(BookingService::class)->createGroup(
            [$this->room1, $this->room2, $this->cottage1],
            [
                'check_in' => '2026-12-20',
                'check_out' => '2026-12-21',
                'guests_count' => 6,
                'adults' => 6,
                'children' => 0,
                'user_id' => $this->guest->id,
                'payment_method' => 'gcash',
                'payment_plan' => 'full',
                'booking_source' => 'online',
            ]
        );

        $this->assertCount(3, $group);
        [$lead, $sib2, $sib3] = $group;
        $sharedRef = $lead->reference_no;

        // 1. All 3 units share the exact same displayReference() and group_reference_no
        $this->assertSame($sharedRef, $lead->group_reference_no);
        $this->assertSame($sharedRef, $sib2->group_reference_no);
        $this->assertSame($sharedRef, $sib3->group_reference_no);
        $this->assertSame($sharedRef, $sib2->displayReference());
        $this->assertSame($sharedRef, $sib3->displayReference());
        $this->assertSame('Room 101, Room 102, Cottage 101', $lead->groupUnitsLabel());
        $this->assertSame(6500.0, $lead->groupTotalAmount());
        $this->assertSame(1, Booking::leadOnly()->count());

        // 2. Admin Bookings table shows ONE unified row (not 3 separate rows) with comma-separated units & variants
        $expectedVariants = implode(', ', [
            $this->room1->variant_label,
            $this->room2->variant_label,
            $this->cottage1->variant_label,
        ]);
        $bookingsHtml = $this->actingAs($this->admin)
            ->get(route('bookings.index'))
            ->assertOk()
            ->assertSee($sharedRef)
            ->assertSee('3 Units')
            ->assertSee('Room 101, Room 102, Cottage 101')
            ->assertSee($expectedVariants)
            ->assertSee('₱6,500.00', false)
            ->getContent();
        $this->assertSame(1, substr_count($bookingsHtml, 'class="booking-row"'));

        // 3. Guest My Bookings shows ONE unified card under the single reference (1 Modify Booking button, not 3)
        $myHtml = $this->actingAs($this->guest)
            ->get(route('tourist.bookings'))
            ->assertOk()
            ->assertSee($sharedRef)
            ->assertSee('3 Units')
            ->assertSee('₱6,500.00', false)
            ->getContent();
        $this->assertSame(1, substr_count($myHtml, 'onclick="openModifyModal('));

        // 4. Global Search returns 1 unified booking result
        $this->actingAs($this->admin)
            ->getJson(route('admin.global-search', ['q' => $sharedRef]))
            ->assertOk()
            ->assertJsonPath('groups.0.items.0.title', $sharedRef)
            ->assertJsonCount(1, 'groups.0.items');

        // 5. Approve payment -> confirms all 3 units; Check-in on arrival day cascades to all 3 units
        app(BookingService::class)->approvePayment($lead->payment);
        $this->assertSame(['paid', 'paid', 'paid'], Booking::orderBy('id')->pluck('status')->all());

        Carbon::setTestNow(Carbon::parse('2026-12-20 09:00', 'Asia/Manila'));
        app(BookingService::class)->changeStatus($lead->fresh(), Booking::STATUS_CHECKED_IN);
        $this->assertSame(['checked_in', 'checked_in', 'checked_in'], Booking::orderBy('id')->pluck('status')->all());

        // 6. Check-In & Out Monitoring shows ONE unified row for the checked-in group
        $ciHtml = $this->actingAs($this->admin)
            ->get(route('bookings.checkins'))
            ->assertOk()
            ->assertSee($sharedRef)
            ->assertSee('Room 101, Room 102, Cottage 101')
            ->getContent();
        preg_match('/<tbody[^>]*>(.*?)<\/tbody>/s', $ciHtml, $ciBody);
        $this->assertSame(1, substr_count($ciBody[1] ?? '', '<tr'));

        // 7. Check-out cascades to all 3 units together
        app(BookingService::class)->changeStatus($lead->fresh(), Booking::STATUS_CHECKED_OUT);
        $this->assertSame(['checked_out', 'checked_out', 'checked_out'], Booking::orderBy('id')->pluck('status')->all());
    }

    public function test_cancelling_lead_group_booking_cancels_all_units_together(): void
    {
        $group = app(BookingService::class)->createGroup(
            [$this->room1, $this->cottage1],
            [
                'check_in' => '2026-12-22',
                'check_out' => '2026-12-23',
                'guests_count' => 4,
                'adults' => 4,
                'children' => 0,
                'user_id' => $this->guest->id,
                'payment_method' => 'gcash',
                'payment_plan' => 'full',
                'booking_source' => 'online',
            ]
        );

        app(BookingService::class)->cancel($group[0], 'Guest cancelled trip');

        $this->assertSame(['cancelled', 'cancelled'], Booking::orderBy('id')->pluck('status')->all());
    }
}
